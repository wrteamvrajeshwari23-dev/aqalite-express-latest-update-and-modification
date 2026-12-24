<?php

namespace App\Http\Controllers;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderStatusList;
use App\Models\Setting;
use App\Models\Transaction;
use App\Models\WalletTransaction;
use App\Models\User;
use App\Models\SubscriptionPlan;
use App\Models\UserSubscription;
use Illuminate\Support\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use App\Models\Admin;
use App\Notifications\OrderNotification;
use App\Jobs\SendEmailJob;
use App\Models\OrderItem;

class CashfreeController extends Controller
{

    public function cashfreeWebhook(Request $request)
    {

        if (!\App\Helpers\WebhookSignature::cashfree($request)) {
            return response()->json(['status' => 0, 'message' => 'Invalid signature'], 403);
        }

        $notification = $request->all();

        Log::info("Cashfree Callback received");

        try {
            // Strict: only a successful payment. (The old expression was true for any non-empty transaction_status,
            // so a FAILED or USER_DROPPED notification settled the order.)
            $cashfreeStatus = strtoupper((string) ($notification['data']['payment']['payment_status'] ?? $notification['data']['order']['transaction_status'] ?? ''));
            if (in_array($cashfreeStatus, ['SUCCESS', 'PAID'], true)) {
                // transaction
                $order_id = $notification['data']['link_id'] ?? $notification['data']['order']['order_tags']['link_id'] ?? $notification['data']['order']['order_id'] ?? '';
                
                Log::info("Cashfree Callback - link_id/order_id: " . $order_id);
                
                $explode = explode('-', $order_id);
                if ($explode[0] == 'order') {
                     Log::info("Cashfree Callback: order payment");

                     $txn_id = $notification['data']['order']['transaction_id'] ?? $notification['data']['payment']['cf_payment_id'] ?? '';
                     if (!empty($txn_id)) {
                         $existingTransaction = Transaction::where('txn_id', $txn_id)->first();
                         if ($existingTransaction) {
                             Log::info("Cashfree Callback - Transaction " . $txn_id . " already exists. Skipping duplicate processing.");
                             return response()->json(['status' => 'success', 'message' => 'Already processed']);
                         }
                     }

                     $order = Order::withoutGlobalScope('module')->withTrashed()->where('id', $explode[1])->first();
                     $user = User::where('id', $explode[2])->first();
                     if (!$order) {
                         return CommonHelper::responseError('invalid_order_id');
                     }

                     $cfPaid = $notification['data']['payment']['payment_amount'] ?? $notification['data']['order']['order_amount'] ?? null;
                     if ($order->trashed() || (int) $order->user_id !== (int) ($explode[2] ?? 0)
                         || !\App\Helpers\PaymentGuard::amountMatches($cfPaid, $order->final_total)
                         || !\App\Services\PaymentGuard::currencyMatches($notification['data']['payment']['payment_currency'] ?? ($notification['data']['order']['order_currency'] ?? ''), Setting::get_value('currency_code') ?? 'INR')) {
                         Log::warning("Cashfree Callback - payment does not match order " . $order->id . ". Ignored.");
                         return response()->json(['status' => 'success', 'message' => 'Ignored']);
                     }

                     if ($order->active_status != OrderStatusList::$paymentPending) {
                         Log::info("Cashfree Callback - Order " . $order->id . " is not in payment pending status (current status: " . $order->active_status . "). Skipping duplicate processing.");
                         \App\Services\PaymentGuard::recordDuplicatePayment(Transaction::$typeCashfree, (string) $txn_id, $order, $cfPaid, $explode[2] ?? null);
                         return response()->json(['status' => 'success', 'message' => 'Already processed']);
                     }

                     // The order must belong to the user in the link id and cost what Cashfree took.
                     $cashfreePaid = $notification['data']['order']['order_amount'] ?? $notification['data']['payment']['payment_amount'] ?? null;
                     if ((int) $order->user_id !== (int) ($explode[2] ?? 0) || !\App\Services\PaymentGuard::amountMatches($cashfreePaid, \App\Services\PaymentGuard::orderAmount($order))) {
                         Log::warning('Cashfree Callback rejected: amount or owner does not match the order', ['order' => $order->id, 'paid' => $cashfreePaid]);
                         return response()->json(['status' => 0, 'message' => 'Payment does not match the order'], 403);
                     }

                     // One delivery wins; a parallel or replayed callback stops here.

                    // The wallet part of the order must really be there: all or nothing. Otherwise the order stays unpaid
                    // (back to payment pending, claim released) instead of being settled with an emptied wallet.
                    // Debit, ledger rows, order and items are one unit: a failure half way used to leave a paid order with
                    // no ledger row or no debit (and the claim stuck). On any error everything is rolled back, the order
                    // goes back to payment pending and the claim is released, so the gateway's retry can settle it.
                    \Illuminate\Support\Facades\DB::beginTransaction();
                    try {
                     if (!\App\Services\PaymentGuard::claim('cashfree', (string) ($txn_id !== '' ? $txn_id : $order_id)) || !\App\Services\PaymentGuard::markOrderPaid($order->id, \App\Services\PaymentGuard::paidStatus($order))) {
                         \Illuminate\Support\Facades\DB::rollBack(); // the claim and the paid mark were made in this transaction: nothing stays
                         return response()->json(['status' => 'success', 'message' => 'Already processed']);
                     }
                    if (!\App\Services\PaymentGuard::debitWallet((int) $order->user_id, (float) ($order->wallet_balance ?? 0))) {
                        \Illuminate\Support\Facades\DB::rollBack();
                        \App\Services\PaymentGuard::undoPaid((int) $order->id);
                        Log::warning('Cashfree Callback: wallet balance cannot cover the wallet part, order left unpaid', ['order' => $order->id]);
                        return response()->json(['status' => 0, 'message' => 'Wallet balance cannot cover this order'], 409);
                    }

                     $transactionData = array();
                     $transactionData['user_id'] = $explode[2];
                     $transactionData['order_id'] = $explode[1];
                     $transactionData['type'] = Transaction::$typeCashfree;
                     $transactionData['txn_id'] = $txn_id;
                     $transactionData['payu_txn_id'] = "";
                     $transactionData['amount'] = $notification['data']['order']['order_amount'] ?? $notification['data']['payment']['payment_amount'];
                     $transactionData['status'] = Transaction::$statusSuccess;
                     $transactionData['message'] = 'txn_order_payment';
                     $transactionData['transaction_date'] = now();

                     $transaction = Transaction::create($transactionData);
                    $order = Order::withoutGlobalScope('module')->withTrashed()->where('id', $explode[1])->first();
                    $user = User::where('id', $explode[2])->first();
                     $user_wallet_balance = $user->balance;

                    if ($order->order_type == 'selfpickup') {
                        $order->active_status = OrderStatusList::$selfPickupPending;
                    } else {
                        $order->active_status = OrderStatusList::$received;
                    }
                    $order->transaction_id = $transaction->id ?? 0;

                    if (isset($order->wallet_balance) && $order->wallet_balance > 0) {
                        // The balance was already taken above (PaymentGuard::debitWallet); record the wallet transaction.
                        CommonHelper::addWalletTransaction($explode[1], 0, $user->id, 'debit', $order->wallet_balance, 'wallet_used_against_order_placement', 1, Transaction::$paymentTypeCashfree);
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
                        \App\Services\PaymentGuard::undoPaid((int) $order->id);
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

                } elseif ($explode[0] == 'wallet') {
                    Log::info("Cashfree Callbackwallet");

                    $txn_id = $notification['data']['order']['transaction_id'] ?? $notification['data']['payment']['cf_payment_id'] ?? '';
                    if (!empty($txn_id)) {
                        $existingWalletTxn = WalletTransaction::where('txn_id', $txn_id)->first();
                        if ($existingWalletTxn) {
                            Log::info("Cashfree Callback - Wallet Transaction " . $txn_id . " already exists. Skipping duplicate recharge.");
                            return response()->json(['status' => 'success', 'message' => 'Already processed']);
                        }
                    }

                    $paidWallet = $notification['data']['payment']['payment_amount'] ?? $notification['data']['order']['order_amount'] ?? null;
                    if (!is_numeric($paidWallet) || (float) $paidWallet <= 0) {
                        Log::warning('Cashfree Callback - wallet payment has no positive paid amount. Ignored.');
                        return response()->json(['status' => 'success', 'message' => 'Ignored']);
                    }
                    // One delivery wins (the exists-check above is not atomic: two parallel deliveries both passed it).
                    if (!\App\Services\PaymentGuard::claim('cashfree', 'wallet:' . $txn_id)) {
                        return response()->json(['status' => 'success', 'message' => 'Already processed']);
                    }
                    $dateTime = Carbon::createFromFormat('YmdHis', $explode[1]);
                    $formattedDateTime = $dateTime->format('Y-m-d H:i:s');
                    $walletTransactionData = array();
                    $walletTransactionData['user_id'] = $explode[2];
                    $walletTransactionData['order_id'] = '';
                    $walletTransactionData['type'] = 'credit';
                    $walletTransactionData['payment_type'] = Transaction::$paymentTypeCashfree;
                    $walletTransactionData['txn_id'] = $txn_id;
                    // Credit what was actually paid (payment_amount), never the link's nominal order_amount.
                    $walletTransactionData['amount'] = $notification['data']['payment']['payment_amount'] ?? $notification['data']['order']['order_amount'];
                    $walletTransactionData['status'] = Transaction::$statusSuccess;
                    $walletTransactionData['message'] = 'wallet_successfully_recharged';
                    $walletTransactionData['transaction_date'] = $formattedDateTime;
                    // Ledger row and balance together (the row used to be written first and the balance after).
                    \Illuminate\Support\Facades\DB::transaction(function () use ($walletTransactionData, $explode) {
                        CommonHelper::addUserWalletBalance($walletTransactionData['amount'], $explode[2]);
                        WalletTransaction::create($walletTransactionData);
                    });

                } elseif ($explode[0] == 'subscription') {
                    // Handle subscription payment for Cashfree
                    Log::info("Cashfree Callback Subscription");

                    $txn_id = $notification['data']['order']['transaction_id'] ?? $notification['data']['payment']['cf_payment_id'] ?? '';
                    if (!empty($txn_id)) {
                        $existingTxn = Transaction::where('txn_id', $txn_id)->first();
                        if ($existingTxn) {
                            Log::info("Cashfree Callback - Subscription Transaction " . $txn_id . " already exists. Skipping duplicate activation.");
                            return response()->json(['status' => 'success', 'message' => 'Already processed']);
                        }
                    }

                    // Format: subscription-{plan_id}-{user_id}-{uniqueString}
                    $subscription_plan_id = isset($explode[1]) && is_numeric($explode[1]) ? (int)$explode[1] : 0;
                    $user_id = isset($explode[2]) && is_numeric($explode[2]) ? (int)$explode[2] : 0;
                    
                    // Try to get plan_id from link_notes if available
                    if ($subscription_plan_id == 0) {
                        // Check order_tags for link_notes
                        $order_tags = $notification['data']['order']['order_tags'] ?? [];
                        $link_notes = $order_tags['link_notes'] ?? null;
                        
                        if ($link_notes) {
                            $notes = [];
                            
                            // link_notes should be a map[string]string (array/object)
                            if (is_array($link_notes)) {
                                $notes = $link_notes;
                            } elseif (is_string($link_notes)) {
                                // Try to parse as JSON (for backward compatibility)
                                $decoded = json_decode($link_notes, true);
                                if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                                    $notes = $decoded;
                                }
                            }
                            
                            // First try subscription_plan_id from link_notes
                            if (isset($notes['subscription_plan_id']) && is_numeric($notes['subscription_plan_id']) && $notes['subscription_plan_id'] > 0) {
                                $subscription_plan_id = (int)$notes['subscription_plan_id'];
                                Log::info("Cashfree Subscription - Got plan_id from link_notes.subscription_plan_id: $subscription_plan_id");
                            } elseif (isset($notes['plan_id']) && is_numeric($notes['plan_id']) && $notes['plan_id'] > 0) {
                                // Try plan_id (current format)
                                $subscription_plan_id = (int)$notes['plan_id'];
                                Log::info("Cashfree Subscription - Got plan_id from link_notes.plan_id: $subscription_plan_id");
                            } elseif (isset($notes['original_order_id']) && is_numeric($notes['original_order_id']) && $notes['original_order_id'] > 0) {
                                // Fallback to original_order_id (old format)
                                $subscription_plan_id = (int)$notes['original_order_id'];
                                Log::info("Cashfree Subscription - Got plan_id from link_notes.original_order_id: $subscription_plan_id");
                            } elseif (isset($notes['order_id']) && is_numeric($notes['order_id']) && $notes['order_id'] > 0) {
                                // Try order_id (current format)
                                $subscription_plan_id = (int)$notes['order_id'];
                                Log::info("Cashfree Subscription - Got plan_id from link_notes.order_id: $subscription_plan_id");
                            }
                        }
                        
                        // Also check if subscription_plan_id is directly in order_tags
                        if ($subscription_plan_id == 0 && isset($order_tags['subscription_plan_id']) && is_numeric($order_tags['subscription_plan_id'])) {
                            $subscription_plan_id = (int)$order_tags['subscription_plan_id'];
                            Log::info("Cashfree Subscription - Got plan_id from order_tags.subscription_plan_id: $subscription_plan_id");
                        }
                    }
                    
                    Log::info("Cashfree Subscription - Final plan_id: $subscription_plan_id, user_id: $user_id");
                    
                    if ($subscription_plan_id > 0 && $user_id > 0) {
                        $subscriptionPlan = SubscriptionPlan::where('id', $subscription_plan_id)
                            ->where('status', 1)
                            ->first();
                        
                        $cfSubPaid = $notification['data']['payment']['payment_amount'] ?? $notification['data']['order']['order_amount'] ?? null;
                        if ($subscriptionPlan && (!\App\Services\PaymentGuard::amountMatches($cfSubPaid, \App\Services\PaymentGuard::planAmount($subscriptionPlan))
                            || empty($txn_id) || !\App\Services\PaymentGuard::claim('cashfree', 'subscription:' . $txn_id))) {
                            // The money must be the plan's price, and one payment starts one plan (claim).
                            Log::warning('Cashfree | Subscription payment refused: amount does not match the plan or already processed', ['plan' => $subscription_plan_id, 'paid' => $cfSubPaid]);
                            $subscriptionPlan = null;
                        }
                        if ($subscriptionPlan) {
                            $subscription_amount = $subscriptionPlan->discounted_price ?? $subscriptionPlan->price;
                            
                            // Create transaction record
                            $transactionData = array();
                            $transactionData['user_id'] = $user_id;
                            $transactionData['order_id'] = 0; // No order for subscription
                            $transactionData['type'] = Transaction::$typeCashfree;
                            $transactionData['txn_id'] = $notification['data']['order']['transaction_id'] ?? $notification['data']['payment']['cf_payment_id'];
                            $transactionData['payu_txn_id'] = "";
                            $transactionData['amount'] = $subscription_amount;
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
                            
                            Log::info("Cashfree | Subscription activated successfully for user: " . $user_id);
                        } else {
                            Log::error("Cashfree | Subscription plan not found or inactive: " . $subscription_plan_id);
                        }
                    } else {
                        Log::error("Cashfree | Invalid subscription payment data - plan_id: $subscription_plan_id, user_id: $user_id");
                    }
                }
            } else {
                // A failed attempt does not cancel the order: the customer can retry, and a later success must still
                // settle it. Abandoned orders are cancelled (stock returned) by orders:expire-pending.
                Log::info('Cashfree | Payment attempt not successful; order left pending', ['link_id' => $notification['data']['order']['order_tags']['link_id'] ?? null]);
            }
        } catch (\Exception $e) {
            // Give the claim back so the gateway's retry can finish the job.
            \App\Services\PaymentGuard::releaseClaims();
            Log::error("Error processing Cashfree callback: " . $e->getMessage());
            return CommonHelper::responseError('an_error_occurred_while_processing_the_callback');
        }
    }

    public function cashfreeRedirect(Request $request)
    {
        // The status is shown only for a return URL we signed when the payment started (see PaymentGuard::redirectSignature):
        // the references in it are sequential, so without this anyone could read any customer's payment status.
        if (!\App\Services\PaymentGuard::validRedirectSignature((string) $request->order, (string) $request->sig)) {
            $neutralUrl = trim((string) \App\Models\Setting::get_value('website_url'));
            return redirect($neutralUrl !== '' ? $neutralUrl : '/');
        }
       
      
        $order_id = $request->order;
        $explode = explode('-', $order_id);
    if ($explode[0] == 'order') {
        
        $order_status = Order::withoutGlobalScope('module')->where('id', $explode[1])->where('user_id', $explode[2])->value('active_status');
        
        if($order_status != OrderStatusList::$cancelled){
             $status = Transaction::where('order_id', $explode[1])->where('user_id', $explode[2])->value('status');
        }else{
           $status =  Transaction::$statusFailed;
        }
               

    }elseif($explode[0] == 'wallet'){
        $dateTime = Carbon::createFromFormat('YmdHis', $explode[1]);
        $formattedDateTime = $dateTime->format('Y-m-d H:i:s');

        $status = WalletTransaction::where('transaction_date', $formattedDateTime)->where('user_id', $explode[2])->value('status') ?? 'failed';
      
    }elseif($explode[0] == 'subscription'){
        // Check subscription transaction status
        $subscription_plan_id = isset($explode[1]) && is_numeric($explode[1]) ? (int)$explode[1] : 0;
        $user_id = isset($explode[2]) && is_numeric($explode[2]) ? (int)$explode[2] : 0;
        
        if ($subscription_plan_id > 0 && $user_id > 0) {
            // Check if user has active subscription for this plan
            $userSubscription = UserSubscription::where('user_id', $user_id)
                ->where('plan_id', $subscription_plan_id)
                ->where('status', 'active')
                ->first();
            
            if ($userSubscription) {
                $status = Transaction::$statusSuccess;
            } else {
                // Check transaction table
                $transaction = Transaction::where('user_id', $user_id)
                    ->where('order_id', 0)
                    ->where('type', Transaction::$typeCashfree)
                    ->orderBy('created_at', 'desc')
                    ->first();
                
                $status = $transaction ? $transaction->status : Transaction::$statusFailed;
            }
        } else {
            $status = Transaction::$statusFailed;
        }
    }
    
  
  
        $website_url = Setting::get_value('website_url') ?? "";
        if (isset($website_url) && !empty($website_url)) {
            $redirect_url = $website_url . '/web-payment-status?status=' . $status . '&type='.$explode[0].'&order_id='.$explode[1].'&payment_method=Cashfree';
            return redirect($redirect_url);
        } else {
            return redirect('/');
        }
    }

}