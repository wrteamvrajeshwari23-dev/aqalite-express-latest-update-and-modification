<?php

namespace App\Http\Controllers;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderStatusList;
use App\Models\Transaction;
use App\Models\WalletTransaction;
use App\Models\User;
use App\Models\SubscriptionPlan;
use App\Models\UserSubscription;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use App\Jobs\SendEmailJob;
use App\Models\OrderItem;
use App\Services\PaymentGuard;

class PhonepeController extends Controller
{

    /**
     * Landing page after a Phonepe / Paytabs payment is settled. The route existed with no method (a 500). The result is
     * never shown from the query string: the customer goes back to the website, which reads the order's own status.
     */
    public function phonepeRedirect(Request $request)
    {
        $neutralUrl = trim((string) \App\Models\Setting::get_value('website_url'));
        return redirect($neutralUrl !== '' ? $neutralUrl : '/');
    }

    public function phonepeWebhook(Request $request)
    {
        $notification = $request->all();
        $website_url = \App\Models\Setting::get_value('website_url') ?? "";

        // Log the notification for debugging
        Log::info("Phonepe Callback: transactionId=" . ($notification['transactionId'] ?? '') . " code=" . ($notification['code'] ?? ''));

        try {
            if (($notification['code'] ?? '') == 'PAYMENT_SUCCESS') {
                // This route is public and every call below asks PhonePe over the network, so a body that cannot be one of
                // our payments is dropped first: the transaction id must have our shape, and an order payment must name an
                // order that is waiting for payment.
                $preParts = explode('-', (string) ($notification['transactionId'] ?? ''));
                if (count($preParts) < 4) {
                    return response()->json(['status' => 0, 'message' => 'Invalid transaction id'], 400);
                }
                if (($preParts[1] ?? '') === 'order'
                    && !Order::withoutGlobalScope('module')->where('id', (int) ($preParts[2] ?? 0))->where('active_status', OrderStatusList::$paymentPending)->exists()
                    && !Transaction::where('txn_id', (string) $notification['transactionId'])->exists()) {
                    return response()->json(['status' => 1, 'message' => 'Ignored']);
                }
                // This route is public, so the posted "success" is only a hint: PhonePe must confirm it.
                $verified = \App\Helpers\TransactionHelper::verifyPhonepeOrder((string) ($notification['transactionId'] ?? ''));
                if (!$verified || $verified['state'] !== 'COMPLETED') {
                    Log::warning('Phonepe Callback rejected: PhonePe did not confirm the payment', ['verified' => $verified]);
                    return response()->json(['status' => 0, 'message' => 'Payment not verified'], 403);
                }

                // The amount is what PhonePe says it took, never the amount in the posted body.
                $paidAmount = ((int) $verified['amount']) / 100;

                // transaction
                $order_id = $notification['transactionId'];
                $explode = explode('-', $order_id);
                if (count($explode) < 4) {
                    return response()->json(['status' => 0, 'message' => 'Invalid transaction id'], 400);
                }
                if ($explode[1] == 'order') {
                    $txn_id = $notification['transactionId'] ?? '';
                    if (!empty($txn_id)) {
                        $existingTransaction = Transaction::where('txn_id', $txn_id)->first();
                        if ($existingTransaction) {
                            Log::info("Phonepe Callback - Transaction " . $txn_id . " already exists. Skipping duplicate processing.");
                            if (isset($website_url) && !empty($website_url)) {
                                $redirect_url = $website_url . '/web-payment-status?status=' . $notification['code'] . '&order_id='.$explode[2].'&type=order&payment_method=Phonepe';
                                return redirect($redirect_url);
                            } else {
                                return redirect()->route('phonepe.redirect', ['status' => $notification['code']]);
                            }
                        }
                    }

                    $order = Order::withoutGlobalScope('module')->withTrashed()->where('id', $explode[2])->first();
                    $user = User::where('id', $explode[3])->first();
                    if (!$order) {
                        return CommonHelper::responseError('invalid_order_id');
                    }

                    // PhonePe settles in INR; when its answer names a currency, it must be that one.
                    if (($verified['currency'] ?? '') !== '' && $verified['currency'] !== 'INR') {
                        Log::warning("Phonepe Callback - unexpected currency for order " . $order->id . ". Ignored.");
                        return response()->json(['status' => 0, 'message' => 'Currency mismatch'], 403);
                    }
                    // The order must belong to the user in the transaction id and cost what PhonePe took.
                    if ($order->trashed() || (int) $order->user_id !== (int) $explode[3] || !PaymentGuard::amountMatches($paidAmount, PaymentGuard::orderAmount($order))) {
                        Log::warning('Phonepe Callback rejected: amount or owner does not match the order', ['order' => $order->id, 'paid' => $paidAmount]);
                        return response()->json(['status' => 0, 'message' => 'Payment does not match the order'], 403);
                    }

                    if ($order->active_status != OrderStatusList::$paymentPending) {
                        Log::info("Phonepe Callback - Order " . $order->id . " is not in payment pending status (current status: " . $order->active_status . "). Skipping duplicate processing.");
                        PaymentGuard::recordDuplicatePayment(Transaction::$typePhonepe, (string) $txn_id, $order, $paidAmount, $explode[3] ?? null);
                        if (isset($website_url) && !empty($website_url)) {
                            $redirect_url = $website_url . '/web-payment-status?status=' . $notification['code'] . '&order_id='.$explode[2].'&type=order&payment_method=Phonepe';
                            return redirect($redirect_url);
                        } else {
                            return redirect()->route('phonepe.redirect', ['status' => $notification['code']]);
                        }
                    }

                    // One delivery wins; a parallel or replayed callback stops here.

                    // The wallet part of the order must really be there: all or nothing. Otherwise the order stays unpaid
                    // (back to payment pending, claim released) instead of being settled with an emptied wallet.
                    // Debit, ledger rows, order and items are one unit; on any error everything rolls back, the order goes
                    // back to payment pending and the claim is released so the gateway's retry can settle it.
                    \Illuminate\Support\Facades\DB::beginTransaction();
                    try {
                    if (!PaymentGuard::claim('phonepe', (string) $notification['transactionId']) || !PaymentGuard::markOrderPaid($order->id, PaymentGuard::paidStatus($order))) {
                        \Illuminate\Support\Facades\DB::rollBack(); // the claim and the paid mark were made in this transaction: nothing stays
                        return response()->json(['status' => 1, 'message' => 'Already processed']);
                    }
                    if (!PaymentGuard::debitWallet((int) $order->user_id, (float) ($order->wallet_balance ?? 0))) {
                        \Illuminate\Support\Facades\DB::rollBack();
                        PaymentGuard::undoPaid((int) $order->id);
                        Log::warning('Phonepe Callback: wallet balance cannot cover the wallet part, order left unpaid', ['order' => $order->id]);
                        return response()->json(['status' => 0, 'message' => 'Wallet balance cannot cover this order'], 409);
                    }

                    $transactionData = array();
                    $transactionData['user_id'] = $explode[3];
                    $transactionData['order_id'] = $explode[2];
                    $transactionData['type'] = Transaction::$typePhonepe;
                    $transactionData['txn_id'] = $notification['transactionId'];
                    $transactionData['payu_txn_id'] = "";
                    $transactionData['amount'] = $paidAmount;
                    $transactionData['status'] = Transaction::$statusSuccess;
                    $transactionData['message'] = 'txn_order_payment';
                    $transactionData['transaction_date'] = now();

                    $transaction = Transaction::create($transactionData);
                    $user_wallet_balance = $user->balance;

                    if ($order->order_type == 'selfpickup') {
                        $order->active_status = OrderStatusList::$selfPickupPending;
                    } else {
                        $order->active_status = OrderStatusList::$received;
                    }
                    $order->transaction_id = $transaction->id ?? 0;

                    if (isset($order->wallet_balance) && $order->wallet_balance > 0) {
                        // The balance was already taken above (PaymentGuard::debitWallet); record the wallet transaction.
                        CommonHelper::addWalletTransaction($order->id, 0, $user->id, 'debit', $order->wallet_balance, 'wallet_used_against_order_placement', 1, Transaction::$paymentTypePhonepe);
                    }

                    $order->save();
                    $excludedStatuses = [OrderStatusList::$cancelled, OrderStatusList::$returned];
Log::info("Phonepe Callback Order Update: Order ID " . $order->id . " updated to status " . $order->active_status);
                    // Update the order items
                    OrderItem::where("order_id", $order->id)
                    ->whereNotIn("active_status", $excludedStatuses)
                    ->update(['active_status' => $order->active_status]);
                    \Illuminate\Support\Facades\DB::commit();
                    } catch (\Throwable $settleError) {
                        \Illuminate\Support\Facades\DB::rollBack();
                        PaymentGuard::undoPaid((int) $order->id);
                        throw $settleError;
                    }

                    try {
                        dispatch(function () use ($order) {
                            CommonHelper::sendNotificationOrderStatus($order);
                            CommonHelper::sendOrderNotificationsToAdmins($order, 'new_order', $order->delivery_boy_id ?? null);
                        })->afterResponse();
                    } catch (\Exception $e) {
                        Log::error("Place orderNotification error :",[$e->getMessage()] );
                    }
                    try {

                        Log::info("Place order send mail :",[$order] );
                        dispatch(new SendEmailJob($order))->afterResponse();
                    }catch ( \Exception $e){
                        Log::error("Place order Send mail error :",[$e->getMessage()] );
                    }

                    //Place Order Send SMS
                    try {
                        CommonHelper::sendSmsOrderStatus($order, $order->active_status);
                    }catch ( \Exception $e){
                        Log::error("Place order SMS error :",[$e->getMessage()] );
                    }

                    //CommonHelper::addSellerWiseOrder($order->id);
                    if (isset($website_url) && !empty($website_url)) {
                        $redirect_url = $website_url . '/web-payment-status?status=' . $notification['code'] . '&order_id='.$explode[2].'&type=order&payment_method=Phonepe';
                        return redirect($redirect_url);
                    } else {
                        return redirect()->route('phonepe.redirect', ['status' => $notification['code']]);
                    }

                } elseif ($explode[1] == 'wallet') {
                    Log::info("Phonepe Callbackwallet");

                    $txn_id = $notification['transactionId'] ?? '';
                    if (!empty($txn_id)) {
                        $existingWalletTxn = WalletTransaction::where('txn_id', $txn_id)->first();
                        if ($existingWalletTxn) {
                            Log::info("Phonepe Callback - Wallet Transaction " . $txn_id . " already exists. Skipping duplicate recharge.");
                            if (isset($website_url) && !empty($website_url)) {
                                $redirect_url = $website_url . '/web-payment-status?status=' . $notification['code'] . '&order_id='.$explode[2].'&type=wallet&payment_method=Phonepe';
                                return redirect($redirect_url);
                            } else {
                                return redirect()->route('phonepe.redirect', ['status' => $notification['code']]);
                            }
                        }
                    }

                    if (!PaymentGuard::claim('phonepe', (string) $notification['transactionId'])) {
                        return response()->json(['status' => 1, 'message' => 'Already processed']);
                    }

                    $walletTransactionData = array();
                    $walletTransactionData['user_id'] = $explode[3];
                    $walletTransactionData['order_id'] = 0;
                    $walletTransactionData['type'] = 'credit';
                    $walletTransactionData['payment_type'] = Transaction::$paymentTypePhonepe;
                    $walletTransactionData['txn_id'] = $notification['transactionId'];
                    $walletTransactionData['amount'] = $paidAmount; // what PhonePe took
                    $walletTransactionData['status'] = Transaction::$statusSuccess;
                    $walletTransactionData['message'] = 'wallet_successfully_recharged';
                    $walletTransactionData['transaction_date'] = now();
                    // Balance (added under a row lock) and ledger row together.
                    \Illuminate\Support\Facades\DB::transaction(function () use ($walletTransactionData, $explode) {
                        CommonHelper::addUserWalletBalance($walletTransactionData['amount'], $explode[3]);
                        WalletTransaction::create($walletTransactionData);
                    });

                    if (isset($website_url) && !empty($website_url)) {
                        $redirect_url = $website_url . '/web-payment-status?status=' . $notification['code'] . '&order_id='.$explode[2].'&type=wallet&payment_method=Phonepe';
                        return redirect($redirect_url);
                    } else {
                        return redirect()->route('phonepe.redirect', ['status' => $notification['code']]);
                    }

                } elseif ($explode[1] == 'subscription') {
                    // Handle subscription payment for Phonepe
                    Log::info("Phonepe Callback Subscription");

                    $txn_id = $notification['transactionId'] ?? '';
                    if (!empty($txn_id)) {
                        $existingTxn = Transaction::where('txn_id', $txn_id)->first();
                        if ($existingTxn) {
                            Log::info("Phonepe Callback - Subscription Transaction " . $txn_id . " already exists. Skipping duplicate activation.");
                            if (isset($website_url) && !empty($website_url)) {
                                $redirect_url = $website_url . '/web-payment-status?status=' . $notification['code'] . '&subscription_plan_id='.$explode[2].'&type=subscription&payment_method=Phonepe';
                                return redirect($redirect_url);
                            } else {
                                return redirect()->route('phonepe.redirect', ['status' => $notification['code']]);
                            }
                        }
                    }
                    
                    $subscription_plan_id = isset($explode[2]) && is_numeric($explode[2]) ? $explode[2] : 0;
                    $user_id = isset($explode[3]) && is_numeric($explode[3]) ? $explode[3] : 0;
                    
                    if ($subscription_plan_id > 0 && $user_id > 0) {
                        $subscriptionPlan = SubscriptionPlan::where('id', $subscription_plan_id)
                            ->where('status', 1)
                            ->first();
                        
                        if ($subscriptionPlan) {
                            $subscription_amount = $subscriptionPlan->discounted_price ?? $subscriptionPlan->price;

                            if (!PaymentGuard::amountMatches($paidAmount, PaymentGuard::planAmount($subscriptionPlan))) {
                                Log::warning('Phonepe Callback rejected: amount does not match the plan', ['plan' => $subscriptionPlan->id, 'paid' => $paidAmount]);
                                return response()->json(['status' => 0, 'message' => 'Payment does not match the plan'], 403);
                            }
                            if (!PaymentGuard::claim('phonepe', (string) $notification['transactionId'])) {
                                return response()->json(['status' => 1, 'message' => 'Already processed']);
                            }

                            // Create transaction record
                            $transactionData = array();
                            $transactionData['user_id'] = $user_id;
                            $transactionData['order_id'] = 0; // No order for subscription
                            $transactionData['type'] = Transaction::$paymentTypePhonepe;
                            $transactionData['txn_id'] = $notification['transactionId'];
                            $transactionData['payu_txn_id'] = "";
                            $transactionData['amount'] = $paidAmount;
                            $transactionData['status'] = Transaction::$statusSuccess;
                            $transactionData['message'] = 'txn_subscription_payment';
                            $transactionData['transaction_date'] = now();
                            // Transaction row and subscription together: either both exist or neither.
                            \Illuminate\Support\Facades\DB::transaction(function () use ($transactionData, $subscriptionPlan, $user_id, $subscription_amount) {
                            $transaction = Transaction::create($transactionData);
                            
                            // Create user subscription
                            $startDate = now()->toDateString();
                            $endDate = now()->addDays($subscriptionPlan->days - 1)->toDateString();
                            
                            UserSubscription::create([
                                'user_id' => $user_id,
                                'plan_id' => $subscriptionPlan->id,
                                'plan_name' => $subscriptionPlan->name,
                                'price_paid' => $subscription_amount,
                                'discounted_price' => $subscriptionPlan->discounted_price,
                                'free_delivery_above' => $subscriptionPlan->free_delivery_above,
                                'start_date' => $startDate,
                                'end_date' => $endDate,
                                'status' => 'active'
                            ]);
                            });
                            
                            Log::info("Phonepe | Subscription activated successfully for user: " . $user_id);
                            
                            if (isset($website_url) && !empty($website_url)) {
                                $redirect_url = $website_url . '/web-payment-status?status=' . $notification['code'] . '&subscription_plan_id='.$subscription_plan_id.'&type=subscription&payment_method=Phonepe';
                                return redirect($redirect_url);
                            } else {
                                return redirect()->route('phonepe.redirect', ['status' => $notification['code']]);
                            }
                        } else {
                            return CommonHelper::responseError('subscription_plan_not_found_or_inactive');
                        }
                    } else {
                        return CommonHelper::responseError('invalid_subscription_payment_data');
                    }
                }
            } else {
                $order_id = (string) ($notification['transactionId'] ?? '');
                $explode = explode('-', $order_id);
                // A posted "failure" is only a hint: PhonePe must say FAILED, and only an unpaid order is cancelled.
                if (($explode[1] ?? '') == 'order' && !empty($explode[2])) {
                    $failed = \App\Helpers\TransactionHelper::verifyPhonepeOrder($order_id);
                    if ($failed && $failed['state'] === 'FAILED') {
                        \App\Services\OrderStockService::cancelOrder((int) $explode[2], [OrderStatusList::$paymentPending], 'payment_not_completed');
                    }
                }
            }
        } catch (\Exception $e) {
            PaymentGuard::releaseClaims(); // let PhonePe's retry succeed
            Log::error("Error processing Phonepe callback: " . $e->getMessage());
            return CommonHelper::responseError('an_error_occurred_while_processing_the_callback');
        }
    }

}
