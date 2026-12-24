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
use App\Jobs\SendEmailJob;
use App\Models\OrderItem;

class PaytabsController extends Controller
{

    public function paytabsWebhook(Request $request)
    {
        Log::info('PayTabs webhook hit', [
            'ip' => $request->ip(),
            'method' => $request->method(),
            'cart_id' => $request->input('cart_id'),
            'tran_ref' => $request->input('tran_ref'),
            'response_status' => $request->input('payment_result.response_status'),
            'response_message' => $request->input('payment_result.response_message'),
        ]);

        if (!\App\Helpers\WebhookSignature::paytabs($request)) {
            return response()->json(['status' => 0, 'message' => 'Invalid signature'], 403);
        }

        $notification = $request->all();
        $website_url = Setting::get_value('website_url') ?? "";
 
        try {
            if ($notification['payment_result']['response_status'] == 'A') {
                // transaction
                $order_id = $notification['cart_id']  ;
                
                $explode = explode('-', $order_id);
                if ($explode[0] == 'order') {
                    $txn_id = $notification['tran_ref'] ?? '';
                    $order = Order::withoutGlobalScope('module')->withTrashed()->where('id', $explode[1])->first();
                    // Raw table read (no model scopes) so the log shows whether the row exists at all.
                    try {
                        $raw = \Illuminate\Support\Facades\DB::table('orders')->where('id', $explode[1])
                            ->first(['id', 'module_id', 'user_id', 'active_status', 'deleted_at']);
                        Log::info('PayTabs webhook raw order row', [
                            'code_version' => 'scope-fix-v2',
                            'db_name' => \Illuminate\Support\Facades\DB::connection()->getDatabaseName(),
                            'row' => $raw,
                            'request_module_id_header' => $request->header('X-Module-Id'),
                            'current_module_id' => \App\Models\Order::getCurrentModuleId(),
                            'model_scopes' => array_keys((new \App\Models\Order)->getGlobalScopes()),
                        ]);
                    } catch (\Throwable $e) {
                        Log::warning('PayTabs raw order lookup failed: ' . $e->getMessage());
                    }

                    Log::info('PayTabs webhook order lookup', [
                        'order_id' => $explode[1] ?? null,
                        'found' => (bool) $order,
                        'active_status' => $order->active_status ?? null,
                        'expected_pending_status' => OrderStatusList::$paymentPending,
                        'order_user_id' => $order->user_id ?? null,
                        'cart_user_id' => $explode[2] ?? null,
                        'tran_total' => $notification['tran_total'] ?? null,
                    ]);
                    if (!$order) {
                        return CommonHelper::responseError('invalid_order_id');
                    }

                    // Duplicate check 1: Has this transaction already been saved?
                    $existingTransaction = Transaction::where('txn_id', $txn_id)->first();
                    if ($existingTransaction) {
                        Log::info("Paytabs Webhook - Order Transaction " . $txn_id . " already exists. Skipping duplicate processing.");
                        if (isset($website_url) && !empty($website_url)) { 
                            $redirect_url = $website_url . '/web-payment-status?status=' . $notification['payment_result']['response_status'] . '&type=order&payment_method=Phonepe';
                            return redirect($redirect_url);
                        } else {
                            return redirect()->route('phonepe.redirect', ['status' => $notification['payment_result']['response_status']]);
                        }
                    }

                    // The paid amount must be the order's amount, for the customer who placed it.
                    if ($order->trashed() || (int) $order->user_id !== (int) ($explode[2] ?? 0)
                        || !\App\Helpers\PaymentGuard::amountMatches($notification['tran_total'] ?? null, $order->final_total)
                        || !\App\Services\PaymentGuard::currencyMatches($notification['cart_currency'] ?? ($notification['tran_currency'] ?? ''), 'INR')) {
                        Log::warning("Paytabs Webhook - payment does not match order " . $order->id . ". Ignored.");
                        return response()->json(['status' => 0, 'message' => 'Amount mismatch'], 403);
                    }

                    // Duplicate check 2: Has this order already been paid / active status updated?
                    if ($order->active_status != OrderStatusList::$paymentPending) {
                        Log::info("Paytabs Webhook - Order " . $order->id . " is not in payment pending status (current status: " . $order->active_status . "). Skipping duplicate processing.");
                        \App\Services\PaymentGuard::recordDuplicatePayment(Transaction::$typePaytabs, (string) $txn_id, $order, $notification['tran_total'] ?? null, $explode[2] ?? null);
                        if (isset($website_url) && !empty($website_url)) { 
                            $redirect_url = $website_url . '/web-payment-status?status=' . $notification['payment_result']['response_status'] . '&type=order&payment_method=Phonepe';
                            return redirect($redirect_url);
                        } else {
                            return redirect()->route('phonepe.redirect', ['status' => $notification['payment_result']['response_status']]);
                        }
                    }

                    // The order must belong to the user in the cart id and cost what PayTabs took.
                    if ((int) $order->user_id !== (int) ($explode[2] ?? 0) || !\App\Services\PaymentGuard::amountMatches($notification['tran_total'] ?? null, \App\Services\PaymentGuard::orderAmount($order))) {
                        Log::warning('Paytabs Webhook rejected: amount or owner does not match the order', ['order' => $order->id, 'paid' => $notification['tran_total'] ?? null]);
                        return response()->json(['status' => 0, 'message' => 'Payment does not match the order'], 403);
                    }

                    // One delivery wins; a parallel or replayed webhook stops here.

                    // The wallet part of the order must really be there: all or nothing. Otherwise the order stays unpaid
                    // (back to payment pending, claim released) instead of being settled with an emptied wallet.
                    // Debit, ledger rows, order and items are one unit; on any error everything rolls back, the order goes
                    // back to payment pending and the claim is released so the gateway's retry can settle it.
                    \Illuminate\Support\Facades\DB::beginTransaction();
                    try {
                    if (!\App\Services\PaymentGuard::claim('paytabs', (string) $txn_id) || !\App\Services\PaymentGuard::markOrderPaid($order->id, \App\Services\PaymentGuard::paidStatus($order))) {
                        \Illuminate\Support\Facades\DB::rollBack(); // the claim and the paid mark were made in this transaction: nothing stays
                        return response()->json(['status' => 1, 'message' => 'Already processed']);
                    }
                    if (!\App\Services\PaymentGuard::debitWallet((int) $order->user_id, (float) ($order->wallet_balance ?? 0))) {
                        \Illuminate\Support\Facades\DB::rollBack();
                        \App\Services\PaymentGuard::undoPaid((int) $order->id);
                        Log::warning('Paytabs Webhook: wallet balance cannot cover the wallet part, order left unpaid', ['order' => $order->id]);
                        return response()->json(['status' => 0, 'message' => 'Wallet balance cannot cover this order'], 409);
                    }

                    $transactionData = array();
                    $transactionData['user_id'] = $explode[2];
                    $transactionData['order_id'] = $explode[1];
                    $transactionData['type'] = Transaction::$typePaytabs;
                    $transactionData['txn_id'] = $txn_id;
                    $transactionData['payu_txn_id'] = "";
                    $transactionData['amount'] = $notification['tran_total'];
                    $transactionData['status'] = Transaction::$statusSuccess;
                    $transactionData['message'] = 'txn_order_payment';
                    $transactionData['transaction_date'] = now();

                    $transaction = Transaction::create($transactionData);
                    Log::info('PayTabs webhook transaction saved', ['transaction_id' => $transaction->id ?? null, 'txn_id' => $txn_id]);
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
                        CommonHelper::addWalletTransaction($order->id, 0, $user->id, 'debit', $order->wallet_balance, 'wallet_used_against_order_placement', 1, Transaction::$paymentTypePaytabs);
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

                    if (isset($website_url) && !empty($website_url)) { 
                        $redirect_url = $website_url . '/web-payment-status?status=' . $notification['payment_result']['response_status'] . '&type=order&payment_method=Phonepe';
                        return redirect($redirect_url);
                    } else {
                        return redirect()->route('phonepe.redirect', ['status' => $notification['payment_result']['response_status']]);
                    }

                } elseif ($explode[0] == 'wallet') {
                    $txn_id = $notification['tran_ref'] ?? '';
                    if (!is_numeric($notification['tran_total'] ?? null) || (float) $notification['tran_total'] <= 0) {
                        Log::warning('Paytabs Webhook - wallet payment has no positive paid amount. Ignored.');
                        return response()->json(['status' => 0, 'message' => 'Invalid amount'], 403);
                    }
                    $dateTime = Carbon::createFromFormat('YmdHis', $explode[1]);
                    $formattedDateTime = $dateTime->format('Y-m-d H:i:s');

                    // Duplicate check: Has this wallet recharge transaction already been saved?
                    $existingWalletTxn = WalletTransaction::where('txn_id', $txn_id)->first();
                    if ($existingWalletTxn) {
                        Log::info("Paytabs Webhook - Wallet Transaction " . $txn_id . " already exists. Skipping duplicate processing.");
                        if (isset($website_url) && !empty($website_url)) {
                            $redirect_url = $website_url . '/web-payment-status?status=' . $notification['payment_result']['response_status'] . '&type=wallet&payment_method=Paytabs';
                            return redirect($redirect_url);
                        } else {
                            return redirect()->route('paytabs.redirect', ['order' => $order_id, 'sig' => \App\Services\PaymentGuard::redirectSignature((string) $order_id)]);
                        }
                    }

                    // One delivery wins (the exists-check above is not atomic: two parallel deliveries both passed it).
                    if (empty($txn_id) || !\App\Services\PaymentGuard::claim('paytabs', 'wallet:' . $txn_id)) {
                        return response()->json(['status' => 1, 'message' => 'Already processed']);
                    }

                    $walletTransactionData = array();
                    $walletTransactionData['user_id'] = $explode[2];
                    $walletTransactionData['order_id'] = '';
                    $walletTransactionData['type'] = 'credit';
                    $walletTransactionData['payment_type'] = Transaction::$paymentTypePaytabs;
                    $walletTransactionData['txn_id'] = $txn_id;
                    $walletTransactionData['amount'] = $notification['tran_total'];
                    $walletTransactionData['status'] = Transaction::$statusSuccess;
                    $walletTransactionData['message'] = 'wallet_successfully_recharged';
                    $walletTransactionData['transaction_date'] = $formattedDateTime;
                    // Balance and ledger row together (the row used to be written first and the balance after).
                    \Illuminate\Support\Facades\DB::transaction(function () use ($walletTransactionData, $explode) {
                        CommonHelper::addUserWalletBalance($walletTransactionData['amount'], $explode[2]);
                        WalletTransaction::create($walletTransactionData);
                    });

                    if (isset($website_url) && !empty($website_url)) {
                        $redirect_url = $website_url . '/web-payment-status?status=' . $notification['payment_result']['response_status'] . '&type=wallet&payment_method=Paytabs';
                        return redirect($redirect_url);
                    } else {
                        return redirect()->route('paytabs.redirect', ['order' => $order_id, 'sig' => \App\Services\PaymentGuard::redirectSignature((string) $order_id)]);
                    }
                } elseif ($explode[0] == 'subscription') {
                    // Handle subscription payment for Paytabs
                    $subscription_plan_id = isset($explode[1]) && is_numeric($explode[1]) ? (int)$explode[1] : 0;
                    $user_id = isset($explode[2]) && is_numeric($explode[2]) ? (int)$explode[2] : 0;
                    
                    if ($subscription_plan_id > 0 && $user_id > 0) {
                        $subscriptionPlan = SubscriptionPlan::where('id', $subscription_plan_id)
                            ->where('status', 1)
                            ->first();
                        
                        if ($subscriptionPlan) {
                            $txn_id = $notification['tran_ref'] ?? '';
                            
                            // Duplicate check: Has this subscription transaction already been saved?
                            $existingSubscriptionTxn = Transaction::where('txn_id', $txn_id)->first();
                            if ($existingSubscriptionTxn) {
                                Log::info("Paytabs Webhook - Subscription Transaction " . $txn_id . " already exists. Skipping duplicate processing.");
                                if (isset($website_url) && !empty($website_url)) {
                                    $redirect_url = $website_url . '/web-payment-status?status=' . $notification['payment_result']['response_status'] . '&subscription_plan_id='.$subscription_plan_id.'&type=subscription&payment_method=Paytabs';
                                    return redirect($redirect_url);
                                } else {
                                    return redirect()->route('paytabs.redirect', ['order' => $order_id, 'sig' => \App\Services\PaymentGuard::redirectSignature((string) $order_id)]);
                                }
                            }

                            $subscription_amount = $subscriptionPlan->discounted_price ?? $subscriptionPlan->price;

                            // The money must be the plan's price, and one payment starts one plan.
                            if (!\App\Services\PaymentGuard::amountMatches($notification['tran_total'] ?? null, \App\Services\PaymentGuard::planAmount($subscriptionPlan))
                                || empty($txn_id) || !\App\Services\PaymentGuard::claim('paytabs', 'subscription:' . $txn_id)) {
                                Log::warning('Paytabs Webhook - subscription payment refused: amount does not match the plan or already processed', ['plan' => $subscription_plan_id, 'paid' => $notification['tran_total'] ?? null]);
                                return response()->json(['status' => 0, 'message' => 'Payment does not match the plan'], 403);
                            }

                            // Create transaction record
                            $transactionData = array();
                            $transactionData['user_id'] = $user_id;
                            $transactionData['order_id'] = 0; // No order for subscription
                            $transactionData['type'] = Transaction::$typePaytabs;
                            $transactionData['txn_id'] = $txn_id;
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
                                                         
                            if (isset($website_url) && !empty($website_url)) {
                                $redirect_url = $website_url . '/web-payment-status?status=' . $notification['payment_result']['response_status'] . '&subscription_plan_id='.$subscription_plan_id.'&type=subscription&payment_method=Paytabs';
                                return redirect($redirect_url);
                            } else {
                                return redirect()->route('paytabs.redirect', ['order' => $order_id, 'sig' => \App\Services\PaymentGuard::redirectSignature((string) $order_id)]);
                            }
                        } else {
                            Log::error("Paytabs | Subscription plan not found or inactive: " . $subscription_plan_id);
                        }
                    } else {
                        Log::error("Paytabs | Invalid subscription payment data - plan_id: $subscription_plan_id, user_id: $user_id");
                    }
                }
            } else {
                // PayTabs sends our reference as top-level cart_id (same key the approved branch uses).
                $order_id = $notification['cart_id'] ?? ($notification['data']['order']['order_tags']['link_id'] ?? '');
                // A declined attempt does not cancel the order: the customer can retry and a later approval must settle
                // it. Abandoned orders are cancelled (stock returned) by orders:expire-pending.
                Log::info('Paytabs | Payment attempt not approved; order left pending', ['cart_id' => $order_id]);
            }
        } catch (\Throwable $e) {
            \App\Services\PaymentGuard::releaseClaims(); // so the gateway's retry can finish the job
            Log::error("Error processing Paytabs callback: " . $e->getMessage(), ['file' => $e->getFile(), 'line' => $e->getLine()]);
            return CommonHelper::responseError('an_error_occurred_while_processing_the_callback');
        }
    }

    public function paytabsRedirect(Request $request)
    {
        // The status is shown only for a return URL we signed when the payment started (see PaymentGuard::redirectSignature):
        // the references in it are sequential, so without this anyone could read any customer's payment status.
        if (!\App\Services\PaymentGuard::validRedirectSignature((string) $request->order, (string) $request->sig)) {
            $neutralUrl = trim((string) \App\Models\Setting::get_value('website_url'));
            return redirect($neutralUrl !== '' ? $neutralUrl : '/');
        }
        Log::info('PayTabs redirect hit', [
            'order' => $request->order,
            'query_keys' => array_keys($request->query()),
            'post_keys' => array_keys($request->post()),
            'respStatus' => $request->input('respStatus'),
        ]);
       
        $order_id = $request->order;
        $explode = explode('-', $order_id);
    if ($explode[0] == 'order') {
        
        $order_status = Order::withoutGlobalScope('module')->where('id', $explode[1])->where('user_id', $explode[2])->value('active_status');
        
        if($order_status != OrderStatusList::$cancelled){
             $status = Transaction::where('order_id', $explode[1])->where('user_id', $explode[2])->value('status');

             // PayTabs sends the customer back about a second before its server callback is processed, so the row may
             // not exist yet: the page shows "confirming" and the website asks again. One read only: this public route
             // used to sleep up to 5 seconds per request (10 half-second waits), which tied up a worker per call.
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
                    ->where('type', Transaction::$typePaytabs)
                    ->orderBy('created_at', 'desc')
                    ->first();
                
                $status = $transaction ? $transaction->status : Transaction::$statusFailed;
            }
        } else {
            $status = Transaction::$statusFailed;
        }
    }
  
        Log::info('PayTabs redirect result', ['order' => $order_id, 'status_found' => $status ?? null]);

        $website_url = Setting::get_value('website_url') ?? "";
        if (isset($website_url) && !empty($website_url)) {
            $redirect_url = $website_url . '/web-payment-status?status=' . $status . '&type='.$explode[0].'&payment_method=Paytabs&order_id='.$explode[1];
            return redirect($redirect_url);
        } else {
            return redirect('/');
        }
    }

}