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

class MidtransController extends Controller
{
    public function midtransWebhook(Request $request)
    {
        $notification = $request->all();

        if (!\App\Helpers\WebhookSignature::midtrans($notification)) {
            return response()->json(['status' => 0, 'message' => 'Invalid signature'], 403);
        }

        Log::info("Midtrans Callback: order_id=" . ($notification['order_id'] ?? '') . " status=" . ($notification['transaction_status'] ?? ''));
        
        // Only a settled payment counts. The signature covers status_code and amount but not the status
        // text, so read it here: pending / deny / expire / refund must never settle an order or credit a wallet.
        $txStatus = strtolower((string) ($notification['transaction_status'] ?? ''));
        $isPaid = ($txStatus === 'settlement')
            || ($txStatus === 'capture' && strtolower((string) ($notification['fraud_status'] ?? 'accept')) === 'accept');

        try {
            if ($isPaid && (int) ($notification['status_code'] ?? 0) === 200) {
                // gross_amount is signed by Midtrans (checked above) and is sent as amount x 1000 (whole Rupiah).
                $paidAmount = ((float) ($notification['gross_amount'] ?? 0)) / 1000;

                // Transaction
                $order_id = $notification['order_id'];
                $explode = explode('-', $order_id);
                
                if (\App\Helpers\PaymentGuard::alreadySettled((string) ($notification['transaction_id'] ?? ''))
                    || ($explode[0] == 'wallet' && WalletTransaction::where('txn_id', $notification['transaction_id'] ?? '')->exists())) {
                    Log::info("Midtrans Callback: transaction already processed. Ignored.");
                    return response()->json(['status' => 1, 'message' => 'Already processed']);
                }

                if ($explode[0] == 'order') {
                    $guardOrder = Order::withoutGlobalScope('module')->withTrashed()->where('id', $explode[1] ?? 0)->first();
                    if (!$guardOrder) {
                        return CommonHelper::responseError('invalid_order_id');
                    }
                    if ($guardOrder->trashed()) {
                        Log::warning('Midtrans Callback: payment for a deleted order, not settled (refund it at the gateway)', ['order' => $guardOrder->id]);
                        // EM-142: keep a refundable row (once per gateway transaction) instead of only a log line.
                        PaymentGuard::recordDuplicatePayment(Transaction::$typeMidtrans, (string) ($notification['transaction_id'] ?? ''), $guardOrder, $paidAmount, $explode[2] ?? null);
                        return CommonHelper::responseError('invalid_order_id');
                    }
                    if ((int) $guardOrder->user_id !== (int) ($explode[2] ?? 0) || !PaymentGuard::amountMatches($paidAmount, PaymentGuard::orderAmount($guardOrder))) {
                        Log::warning('Midtrans Callback rejected: amount or owner does not match the order', ['order' => $guardOrder->id, 'paid' => $paidAmount]);
                        return response()->json(['status' => 0, 'message' => 'Payment does not match the order'], 403);
                    }
                    // Midtrans re-sends notifications: one delivery wins, an order that is not waiting for payment is left alone.

                    // The wallet part of the order must really be there: all or nothing. Otherwise the order stays unpaid
                    // (back to payment pending, claim released) instead of being settled with an emptied wallet.
                    // Debit, ledger rows, order and items are one unit; on any error everything rolls back, the order goes
                    // back to payment pending and the claim is released so Midtrans' retry can settle it.
                    \Illuminate\Support\Facades\DB::beginTransaction();
                    try {
                    if (!PaymentGuard::claim('midtrans', (string) $notification['transaction_id']) || !PaymentGuard::markOrderPaid($guardOrder->id, PaymentGuard::paidStatus($guardOrder))) {
                        \Illuminate\Support\Facades\DB::rollBack(); // the claim and the paid mark were made in this transaction: nothing stays
                        return CommonHelper::responseSuccess('already_processed');
                    }
                    if (!PaymentGuard::debitWallet((int) $guardOrder->user_id, (float) ($guardOrder->wallet_balance ?? 0))) {
                        \Illuminate\Support\Facades\DB::rollBack();
                        PaymentGuard::undoPaid((int) $guardOrder->id);
                        Log::warning('Midtrans Callback: wallet balance cannot cover the wallet part, order left unpaid', ['order' => $guardOrder->id]);
                        return response()->json(['status' => 0, 'message' => 'Wallet balance cannot cover this order'], 409);
                    }

                    $transactionData = [
                        'user_id' => $explode[2],
                        'order_id' => $explode[1],
                        'type' => Transaction::$typeMidtrans,
                        'txn_id' => $notification['transaction_id'],
                        'payu_txn_id' => "",
                        'amount' => $notification['gross_amount'] / 1000,
                        // `capture` (a card payment) and `settlement` are both a paid payment here: the raw word was stored,
                        // so a captured payment never counted as a success anywhere else.
                        'status' => Transaction::$statusSuccess,
                        'message' => $notification['status_message'],
                        'transaction_date' => $notification['transaction_time'],
                    ];

                    $transaction = Transaction::create($transactionData);
                    $order = Order::withoutGlobalScope('module')->withTrashed()->where('id', $explode[1])->first();
                    $user = User::where('id', $explode[2])->first();
                    $user_wallet_balance = $user->balance;

                    if (!$order) {
                        throw new \RuntimeException('Midtrans order vanished during settlement');
                    }

                    if ($order->order_type == 'selfpickup') {
                        $order->active_status = OrderStatusList::$selfPickupPending;
                    } else {
                        $order->active_status = OrderStatusList::$received;
                    }
                    $order->transaction_id = $transaction->id ?? 0;

                    if (isset($order->wallet_balance) && $order->wallet_balance > 0) {
                        // The balance was already taken above (PaymentGuard::debitWallet); record the wallet transaction.
                        CommonHelper::addWalletTransaction($order->id, 0, $user->id, 'debit', $order->wallet_balance, 'wallet_used_against_order_placement', 1, Transaction::$paymentTypeMidtrans);
                    }

                    $order->save();
                    $excludedStatuses = [OrderStatusList::$cancelled, OrderStatusList::$returned];

                    // Update the order items
                    OrderItem::where("order_id", $order->id)
                    ->whereNotIn("active_status", $excludedStatuses)
                    ->update(['active_status' => $order->active_status]);
                    \Illuminate\Support\Facades\DB::commit();
                    } catch (\Throwable $settleError) {
                        \Illuminate\Support\Facades\DB::rollBack();
                        PaymentGuard::undoPaid((int) $guardOrder->id);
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

                    return CommonHelper::responseSuccess('order_placed_successfully_2');
                } elseif ($explode[0] == 'wallet') {
                    Log::info("Midtrans Callback wallet");

                    if (!is_numeric($paidAmount) || $paidAmount <= 0 || !PaymentGuard::claim('midtrans', (string) $notification['transaction_id'])) {
                        return CommonHelper::responseSuccess('already_processed');
                    }

                    $walletTransactionData = [
                        'user_id' => $explode[2],
                        'order_id' => '',
                        'type' => 'credit',
                        'payment_type' => 'Midtrans',
                        'txn_id' => $notification['transaction_id'],
                        'amount' => $notification['gross_amount'] / 1000,
                        'status' => WalletTransaction::$statusSuccess, // settlement and capture both mean paid
                        'message' => 'wallet_successfully_recharged',
                        'transaction_date' => $notification['transaction_time'],
                    ];

                    // Ledger row and balance together, balance added under a row lock.
                    \Illuminate\Support\Facades\DB::transaction(function () use ($walletTransactionData, $explode) {
                        CommonHelper::addUserWalletBalance($walletTransactionData['amount'], $explode[2]);
                        WalletTransaction::create($walletTransactionData);
                    });
                    $newBalance = User::where('id', $explode[2])->value('balance');
                    $data = ['user_balance' => $newBalance];

                    return CommonHelper::responseSuccessWithData('amount_added_in_wallet_successfully', $data);
                } elseif ($explode[0] == 'subscription') {
                    // Handle subscription payment for Midtrans
                    Log::info("Midtrans Callback Subscription");
                    
                    $subscription_plan_id = isset($explode[1]) && is_numeric($explode[1]) ? $explode[1] : 0;
                    $user_id = isset($explode[2]) && is_numeric($explode[2]) ? $explode[2] : 0;
                    
                    if ($subscription_plan_id > 0 && $user_id > 0) {
                        $subscriptionPlan = SubscriptionPlan::where('id', $subscription_plan_id)
                            ->where('status', 1)
                            ->first();
                        
                        if ($subscriptionPlan) {
                            $subscription_amount = $subscriptionPlan->discounted_price ?? $subscriptionPlan->price;

                            if (!PaymentGuard::amountMatches($paidAmount, PaymentGuard::planAmount($subscriptionPlan))) {
                                Log::warning('Midtrans Callback rejected: amount does not match the plan', ['plan' => $subscriptionPlan->id, 'paid' => $paidAmount]);
                                return response()->json(['status' => 0, 'message' => 'Payment does not match the plan'], 403);
                            }
                            if (!PaymentGuard::claim('midtrans', (string) $notification['transaction_id'])) {
                                return CommonHelper::responseSuccess('already_processed');
                            }

                            // Create transaction record
                            $transactionData = array();
                            $transactionData['user_id'] = $user_id;
                            $transactionData['order_id'] = 0; // No order for subscription
                            $transactionData['type'] = 'Midtrans';
                            $transactionData['txn_id'] = $notification['transaction_id'];
                            $transactionData['payu_txn_id'] = "";
                            $transactionData['amount'] = $notification['gross_amount'] / 1000;
                            // A card payment arrives as `capture`, a bank / wallet one as `settlement`: both are paid (the
                            // callback only reaches here when it is). `capture` used to burn the claim and start no plan.
                            $transactionData['status'] = Transaction::$statusSuccess;
                            $transactionData['message'] = 'txn_subscription_successfully_activated';
                            $transactionData['transaction_date'] = $notification['transaction_time'];
                            // Transaction row and subscription together: either both exist or neither.
                            \Illuminate\Support\Facades\DB::transaction(function () use ($transactionData, $subscriptionPlan, $user_id, $subscription_amount) {
                                Transaction::create($transactionData);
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

                            Log::info("Midtrans | Subscription activated successfully for user: " . $user_id);
                            return CommonHelper::responseSuccess('subscription_activated_successfully_2');
                        } else {
                            return CommonHelper::responseError('subscription_plan_not_found_or_inactive');
                        }
                    } else {
                        return CommonHelper::responseError('invalid_subscription_payment_data');
                    }
                }
            } else {
                $order_id = $notification['order_id'];
                $explode = explode('-', $order_id);
                // Only a failed / cancelled / expired payment cancels an order, and only an unpaid one.
                if ($explode[0] == 'order' && in_array($txStatus, ['deny', 'cancel', 'expire', 'failure'], true)) {
                    \App\Services\OrderStockService::cancelOrder((int) $explode[1], [OrderStatusList::$paymentPending], 'payment_not_completed');
                }
            }
        } catch (\Exception $e) {
            PaymentGuard::releaseClaims(); // let Midtrans' retry succeed
            Log::error("Error processing Midtrans callback: " . $e->getMessage());
            return CommonHelper::responseError('an_error_occurred_while_processing_the_callback');
        }
    }
}