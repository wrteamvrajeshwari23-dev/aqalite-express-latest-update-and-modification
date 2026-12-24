<?php

namespace App\Http\Controllers;

use App\Helpers\CommonHelper;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatusList;
use App\Models\Setting;
use App\Models\Transaction;
use App\Models\User;
use App\Models\SubscriptionPlan;
use App\Models\UserSubscription;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller as BaseController;
use Illuminate\Support\Facades\Log;
use App\Jobs\SendEmailJob;

class StripeController extends BaseController
{

    /** A failed run gives its claims back, so Stripe's retry can finish the job instead of being skipped as "already done". */
    public function stripeWebhook(Request $request)
    {
        try {
            return $this->processStripeWebhook($request);
        } catch (\Throwable $e) {
            \App\Services\PaymentGuard::releaseClaims();
            throw $e;
        }
    }

    private function stripeReply(bool $error, string $eventType, string $message): void
    {
        echo json_encode(['error' => $error, 'transaction_status' => $eventType, 'message' => $message]);
    }

    public function processStripeWebhook(Request $request)
    {

        $stripe_secret_key = Setting::get_value('stripe_secret_key');

        if(!$stripe_secret_key){
            Log::info("Stripe Webhook : stripe_secret_key no found! Skip.");
            return;
        }

        \Stripe\Stripe::setApiKey($stripe_secret_key);
        $endpoint_secret = Setting::get_value('stripe_webhook_secret_key');

        $payload = @file_get_contents('php://input');
        $sig_header = (string) $request->header('Stripe-Signature', '');
        // No signing secret saved, or no signature sent: nothing can be verified, so nothing is processed.
        if (empty($endpoint_secret) || $sig_header === '') {
            Log::warning('Stripe Webhook : missing signing secret or signature header, ignored.');
            http_response_code(400);
            return;
        }
        $event = null;

        try {
            $event = \Stripe\Webhook::constructEvent(
                $payload, $sig_header, $endpoint_secret
            );

        } catch(\UnexpectedValueException $e) {
            http_response_code(400);
            exit();
        } catch(\Stripe\Exception\SignatureVerificationException $e) {
            http_response_code(400);
            exit();
        }

        // Resolve metadata - for charge events, metadata lives on the payment intent, not the charge
        $metadata = $event->data->object->metadata ?? null;
        $txn_id = "";
        $order_id = 0;
        $user_id = 0;
        $amount = 0;
        $currency = "";
        $balance_transaction = 0;
        $transaction = null;
        $subscription_plan_id = 0;

        if (!empty($event->data->object)) {
            $txn_id = $event->data->object->payment_intent ?? $event->data->object->id ?? "";
            $amount = $event->data->object->amount ?? 0;
            $currency = $event->data->object->currency ?? "";
            $balance_transaction = $event->data->object->balance_transaction ?? 0;

            // For charge events, metadata is on the payment intent - fetch it via Stripe API
            if (!empty($txn_id) && (empty($metadata) || count((array)$metadata) === 0) && isset($event->data->object->payment_intent)) {
                try {
                    $stripe_secret_key = Setting::get_value('stripe_secret_key');
                    $stripe = new \Stripe\StripeClient(['api_key' => $stripe_secret_key, 'stripe_version' => \App\Helpers\TransactionHelper::STRIPE_API_VERSION]);
                    $paymentIntent = $stripe->paymentIntents->retrieve($txn_id);
                    $metadata = $paymentIntent->metadata ?? null;
                } catch (\Exception $e) {
                    Log::error('Stripe Webhook: Failed to fetch payment intent metadata: ' . $e->getMessage());
                }
            }

            // Try to find existing transaction by txn_id
            if (!empty($txn_id)) {
                $transaction = Transaction::where('txn_id', $txn_id)->first();
                if ($transaction) {
                    $order_id = $transaction['order_id'];
                    $user_id = $transaction['user_id'];
                }
            }

            // If no transaction found, extract from metadata
            if (!$transaction && !empty($metadata)) {
                $order_id = $metadata->order_id ?? 0;
                $user_id = $metadata->user_id ?? 0;
                $subscription_plan_id = $metadata->subscription_plan_id ?? 0;

                // If order_id is numeric and we don't have user_id, look it up from the order
                if (!empty($order_id) && is_numeric($order_id) && empty($user_id)) {
                    $order_data = Order::withoutGlobalScope('module')->where('id', $order_id)->first();
                    $user_id = $order_data['user_id'] ?? 0;
                }
            }
        }

        // Handle wallet refill pattern: wallet-refill-user-{user_id}-{timestamp}-{random}
        if (!empty($order_id) && !is_numeric($order_id) && strpos($order_id, "wallet-refill-user") !== false) {
            $temp = explode("-", $order_id);
            if (isset($temp[3]) && is_numeric($temp[3]) && !empty($temp[3])) {
                $user_id = $temp[3];
            }
        }

        // Handle subscription pattern: subscription-{plan_id}-{user_id}
        if ($subscription_plan_id == 0 && !empty($order_id) && !is_numeric($order_id) && strpos($order_id, "subscription") !== false) {
            $temp = explode("-", $order_id);
            if (isset($temp[1]) && is_numeric($temp[1]) && !empty($temp[1])) {
                $subscription_plan_id = $temp[1];
            }
            if (isset($temp[2]) && is_numeric($temp[2]) && !empty($temp[2])) {
                $user_id = $temp[2];
            }
        }

        // The charge was created in stripe_currency_code (TransactionHelper); with that unset, the store currency. Amounts are
        // compared in that currency's minor units (zero- and three-decimal currencies are not cents).
        $stripeCurrency = strtolower((string) (Setting::get_value('stripe_currency_code') ?: Setting::get_value('currency_code')));
        $expectCurrency = $stripeCurrency !== '' ? $stripeCurrency : strtolower((string) $currency);

        if ($event->type == 'charge.succeeded'){
            // Handle subscription payment
            if ($subscription_plan_id > 0 && $user_id > 0) {
                $subscriptionPlan = SubscriptionPlan::where('id', $subscription_plan_id)
                    ->where('status', 1)
                    ->first();
                
                if ($subscriptionPlan) {
                    $subscription_amount = $subscriptionPlan->discounted_price ?? $subscriptionPlan->price;

                    // Charged amount must be the plan price (Stripe amounts are in cents), and a charge starts the plan once.
                    if ((int) $amount !== \App\Helpers\CommonHelper::toMinorUnits(\App\Services\PaymentGuard::planAmount($subscriptionPlan), $expectCurrency)
                        || strtolower((string) $currency) !== $expectCurrency) {
                        Log::warning('Stripe Webhook rejected: amount does not match the plan', ['plan' => $subscriptionPlan->id, 'amount' => $amount]);
                        $this->stripeReply(true, $event->type, 'Payment does not match the plan');
                        return false;
                    }
                    if (!\App\Services\PaymentGuard::claim('stripe', (string) $txn_id)) {
                        $this->stripeReply(false, $event->type, 'Already processed');
                        return false;
                    }

                    // Transaction record and subscription together: either both exist or neither. A failure gives the claim
                    // back and rethrows, so Stripe's retry can complete the plan.
                    try {
                    \Illuminate\Support\Facades\DB::transaction(function () use (&$transaction, $user_id, $txn_id, $subscription_amount, $subscriptionPlan) {
                    // Create or update transaction record
                    if (isset($transaction) && !empty($transaction)) {
                        $transaction->status = Transaction::$statusSuccess;
                        $transaction->save();
                    } else {
                        $transactionData = array();
                        $transactionData['user_id'] = $user_id;
                        $transactionData['order_id'] = 0; // No order for subscription
                        $transactionData['type'] = Transaction::$typeStripe;
                        $transactionData['txn_id'] = $txn_id;
                        $transactionData['payu_txn_id'] = "";
                        $transactionData['amount'] = $subscription_amount;
                        $transactionData['status'] = Transaction::$statusSuccess;
                        $transactionData['message'] = 'txn_subscription_payment';
                        $transactionData['transaction_date'] = date('Y-m-d H:i:s');
                        $transaction = Transaction::create($transactionData);
                    }
                    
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
                    } catch (\Throwable $e) {
                        \App\Services\PaymentGuard::releaseClaims();
                        throw $e;
                    }
                    
                }
            } elseif (!empty($order_id)) {
                /* To do the wallet recharge if the order id is set in the above mentioned pattern */
                if (strpos($order_id, "wallet-refill-user") !== false){
                    
                } else {
                    /* process the order and mark it as received */
                    // withTrashed (EM-142): a payment for a deleted order is found, refused and recorded for refund below.
                    $order = Order::withoutGlobalScope('module')->withTrashed()->where('id',$order_id)->first();
                    // Only an order waiting for this payment, for this customer and this amount, is settled.
                    // (A repeated or late event must not reset a paid / delivered order back to "received".)
                    // The charge was created in stripe_currency_code (TransactionHelper); with that unset, the store currency.
                    if (!\App\Helpers\PaymentGuard::orderPayable($order)
                        || ($order && $order->trashed())
                        || (!empty($user_id) && (int) $user_id !== (int) $order->user_id)
                        || (int) $amount !== \App\Helpers\CommonHelper::toMinorUnits($order->final_total, $expectCurrency)
                        || strtolower((string) $currency) !== $expectCurrency) {
                        Log::warning("Stripe Webhook: charge.succeeded does not match a pending order. Ignored.", ['order_id' => $order_id, 'txn' => $txn_id]);
                        // A payment for an order that is already paid / cancelled: keep a row so the money can be refunded.
                        if ($order && ($order->trashed() || !\App\Helpers\PaymentGuard::orderPayable($order))) {
                            \App\Services\PaymentGuard::recordDuplicatePayment(Transaction::$typeStripe, (string) $txn_id, $order, \App\Helpers\CommonHelper::fromMinorUnits($amount, $expectCurrency), $user_id ?: null);
                        }
                        $order = null;
                    }
                    if (isset($order['user_id'])) {

                        // The charge must be for this order's price and owner; one delivery pays it, a repeat does nothing.
                        if ((int) $amount !== \App\Helpers\CommonHelper::toMinorUnits(\App\Services\PaymentGuard::orderAmount($order), $expectCurrency)
                            || ($user_id && (int) $user_id !== (int) $order->user_id)) {
                            Log::warning('Stripe Webhook rejected: amount or owner does not match the order', ['order' => $order->id, 'amount' => $amount]);
                            $this->stripeReply(true, $event->type, 'Payment does not match the order');
                            return false;
                        }

                        // Debit, ledger rows, order and items are one unit: a failure half way used to leave a paid order with no
                        // ledger row or no debit, and the claim stuck so Stripe's retry stopped at "Already processed". On any
                        // error everything is rolled back, the order goes back to payment pending and the claim is released.
                        // The wallet part must really be there (all or nothing, row lock): it was clamped to zero after the
                        // order was already paid, so one balance could back the wallet part of several pending online orders.
                        \Illuminate\Support\Facades\DB::beginTransaction();
                        try {
                        if (!\App\Services\PaymentGuard::claim('stripe', (string) $txn_id)
                            || !\App\Services\PaymentGuard::markOrderPaid($order->id, \App\Services\PaymentGuard::paidStatus($order))) {
                            \Illuminate\Support\Facades\DB::rollBack(); // the claim and the paid mark were made in this transaction: nothing stays
                            $this->stripeReply(false, $event->type, 'Already processed');
                            return false;
                        }
                            if (!\App\Services\PaymentGuard::debitWallet((int) $order->user_id, (float) ($order->wallet_balance ?? 0))) {
                                \Illuminate\Support\Facades\DB::rollBack();
                                \App\Services\PaymentGuard::undoPaid((int) $order->id);
                                Log::warning('Stripe Webhook: wallet balance cannot cover the wallet part, order left unpaid', ['order' => $order->id]);
                                $this->stripeReply(true, $event->type, 'Wallet balance cannot cover this order');
                                return false;
                            }

                            if (!$transaction) {
                                $transactionData = array();
                                $transactionData['user_id'] = $order->user_id;
                                $transactionData['order_id'] = $order->id;
                                $transactionData['type'] = Transaction::$typeStripe;
                                $transactionData['txn_id'] = $txn_id;
                                $transactionData['payu_txn_id'] = "";
                                $transactionData['amount'] = \App\Helpers\CommonHelper::fromMinorUnits($amount, $expectCurrency); // what Stripe took
                                $transactionData['status'] = Transaction::$statusSuccess;
                                $transactionData['message'] = 'txn_order_payment';
                                $transactionData['transaction_date'] = date('Y-m-d H:i:s');
                                $transaction = Transaction::create($transactionData);
                            } else {
                                $transaction->status = Transaction::$statusSuccess;
                                $transaction->save();
                            }

                            $order->active_status = $order->order_type == 'selfpickup' ? OrderStatusList::$selfPickupPending : OrderStatusList::$received;
                            $order->transaction_id = $transaction->id ?? 0;

                            if (isset($order->wallet_balance) && $order->wallet_balance > 0) {
                                // The balance was taken above (PaymentGuard::debitWallet); record the ledger row.
                                CommonHelper::addWalletTransaction($order->id, 0, $order->user_id, 'debit', $order->wallet_balance, 'wallet_used_against_order_placement', 1, Transaction::$paymentTypeStripe);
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

                        if ($transaction) {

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
                        }
                    }
                }
            } else {
                Log::info('Stripe Webhook Order id not found (event ' . ($event->id ?? '') . ')');
            }
            $response['error'] = false;
            $response['transaction_status'] = $event->type;
            $response['message'] = "Transaction successfully done";
            echo json_encode($response);
            return false;
            exit();

        }elseif ($event->type == 'charge.failed'){
            // A failed attempt is not the end of the payment: the customer can retry the card on the same order, and a
            // later success is only applied to an order still waiting for payment. Cancelling here lost those orders.
            // Abandoned orders are cancelled, with their stock returned, by orders:expire-pending.

            $response['error'] = true;
            $response['transaction_status'] = $event->type;
            $response['message'] = "Transaction is failed. ";
            Log::info('Stripe Webhook | Transaction is failed -->  (event ' . ($event->id ?? '') . ')');
            echo json_encode($response);
            return false;
            exit();

        }elseif($event->type == 'charge.pending'){
            $response['error'] = false;
            $response['transaction_status'] = $event->type;
            $response['message'] = "Waiting customer to finish transaction ";
            Log::info('Stripe Webhook | Waiting customer to finish transaction -->  (event ' . ($event->id ?? '') . ')');
            echo json_encode($response);
            return false;
            exit();
        }elseif($event->type == 'charge.expired'){
            if (!empty($order_id) && is_numeric($order_id)) {
               \App\Services\OrderStockService::cancelOrder((int) $order_id, [OrderStatusList::$paymentPending], 'payment_not_completed');
            }

            $response['error'] = true;
            $response['transaction_status'] = $event->type;
            $response['message'] = "Transaction is expired.";
            Log::info('Stripe Webhook | Transaction is expired -->  (event ' . ($event->id ?? '') . ')');
            echo json_encode($response);
            return false;
            exit();

        }elseif ($event->type == 'charge.refunded'){
            // SB-59: a refund cancels an order only when it is a FULL refund of an order that has not been
            // processed yet. Anything else (partial refund, shipped or delivered order) is left for the admin.
            $fullRefund = !empty($event->data->object->refunded);
            if (!empty($order_id) && !is_numeric($order_id) && strpos((string) $order_id, 'wallet-refill-user') !== false && !empty($txn_id)) {
                // A refunded wallet top-up takes the refunded money back out of the wallet (never below zero;
                // a shortfall is logged for the admin). The cumulative refunded amount makes repeats harmless.
                \Illuminate\Support\Facades\DB::transaction(function () use ($event, $txn_id) {
                    $credit = \App\Models\WalletTransaction::where('txn_id', $txn_id)->where('type', 'credit')
                        ->where('status', \App\Models\WalletTransaction::$statusSuccess)->lockForUpdate()->first();
                    if (!$credit) {
                        Log::warning('Stripe Webhook | Refund for a wallet top-up that was never credited. Ignored.', ['txn' => $txn_id]);
                        return;
                    }
                    $refundedTotal = min(\App\Helpers\CommonHelper::fromMinorUnits($event->data->object->amount_refunded ?? 0, $event->data->object->currency ?? \App\Models\Setting::get_value('stripe_currency_code')), (float) $credit->amount);
                    $alreadyTaken = (float) \App\Models\WalletTransaction::where('payment_type', 'refund:' . $txn_id)->sum('amount');
                    $delta = round($refundedTotal - $alreadyTaken, 2);
                    if ($delta <= 0) {
                        return;
                    }
                    $user = User::where('id', $credit->user_id)->lockForUpdate()->first();
                    if (!$user) {
                        return;
                    }
                    $debit = min($delta, max(0, (float) $user->balance));
                    if ($debit < $delta) {
                        Log::warning('Stripe Webhook | Wallet balance is lower than the refunded top-up. Admin action needed.', ['user_id' => $user->id, 'short_by' => $delta - $debit]);
                    }
                    if ($debit > 0) {
                        \App\Services\PaymentGuard::debitWalletUpTo((int) $user->id, (float) $debit);
                        $row = new \App\Models\WalletTransaction();
                        $row->order_id = '';
                        $row->user_id = $user->id;
                        $row->type = 'debit';
                        $row->amount = $debit;
                        $row->message = 'wallet_top_up_refunded';
                        $row->status = \App\Models\WalletTransaction::$statusSuccess;
                        $row->payment_type = 'refund:' . $txn_id;
                        $row->txn_id = 'refund-' . $txn_id . '-' . time();
                        $row->transaction_date = date('Y-m-d H:i:s');
                        $row->save();
                    }
                });
            } elseif (!empty($order_id) && is_numeric($order_id) && $fullRefund) {
                $refundOrder = Order::withoutGlobalScope('module')->where('id', $order_id)->first();
                // Only the payment that settled this order may cancel it: a refunded duplicate or late payment of the
                // same order is a different payment intent and must leave the paid order alone.
                $settlingTxn = $refundOrder ? Transaction::where('id', $refundOrder->transaction_id)->value('txn_id') : null;
                if ($refundOrder && (string) $settlingTxn !== (string) $txn_id) {
                    Log::warning('Stripe Webhook | Refund is not for the payment behind this order. Ignored.', ['order_id' => $order_id, 'txn' => $txn_id]);
                } elseif ($refundOrder && in_array((int) $refundOrder->active_status, [(int) OrderStatusList::$received, (int) OrderStatusList::$selfPickupPending], true)) {
                    \Illuminate\Support\Facades\DB::transaction(function () use ($refundOrder) {
                        $items = OrderItem::where('order_id', $refundOrder->id)
                            ->whereNotIn('active_status', [OrderStatusList::$cancelled, OrderStatusList::$returned])->get();
                        foreach ($items as $item) {
                            \App\Services\OrderStockService::restoreItem($item);
                            $item->active_status = OrderStatusList::$cancelled;
                            $item->canceled_at = now();
                            $item->save();
                        }
                        $refundOrder->active_status = OrderStatusList::$cancelled;
                        $refundOrder->save();
                    });
                } else {
                    Log::warning('Stripe Webhook | Refund not applied to the order (state not cancellable). Admin action needed.', ['order_id' => $order_id]);
                }
            } elseif (!empty($order_id)) {
                Log::warning('Stripe Webhook | Partial or unmatched refund ignored. Admin action needed.', ['order_id' => $order_id]);
            }

            $response['error'] = true;
            $response['transaction_status'] = $event->type;
            $response['message'] = "Transaction is refunded.";
            Log::info('Stripe Webhook | Transaction is refunded -->  (event ' . ($event->id ?? '') . ')');
            echo json_encode($response);
            return false;
            exit();
        } elseif (in_array($event->type, ['payment_intent.requires_action', 'payment_intent.succeeded', 'payment_intent.created', 'charge.updated'])) {
            // Informational events - no action needed
            Log::info('Stripe Webhook | Acknowledged event: ' . $event->type);
            $response['error'] = false;
            $response['transaction_status'] = $event->type;
            $response['message'] = "Event acknowledged.";
            echo json_encode($response);
            return false;
            exit();
        } else {
            $response['error'] = true;
            $response['transaction_status'] = $event->type;
            $response['message'] = "Transaction could not be detected.";
            Log::info('Stripe Webhook | Unhandled event type: ' . $event->type);
            echo json_encode($response);
            return false;
            exit();
        }

        http_response_code(200);
    }
}
