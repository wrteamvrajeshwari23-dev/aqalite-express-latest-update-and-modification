<?php

namespace App\Http\Controllers;

use App\Helpers\CommonHelper;
use App\Helpers\WebhookSignature;
use App\Jobs\SendEmailJob;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatusList;
use App\Models\Setting;
use App\Models\SubscriptionPlan;
use App\Models\Transaction;
use App\Models\User;
use App\Models\UserSubscription;
use App\Models\WalletTransaction;
use App\Services\PaymentGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Razorpay\Api\Api;

/**
 * Razorpay webhook: settles a captured payment even when the app or website never calls add_transaction
 * (closed, lost network). Shares the ('razorpay', payment id) claim with add_transaction, so whichever
 * arrives first settles and the other does nothing.
 *
 * Responses: 200 = nothing more to do; any error status makes Razorpay deliver the event again.
 */
class RazorpayController extends Controller
{
    public function razorpayWebhook(Request $request)
    {
        if (!WebhookSignature::razorpay($request)) {
            return response()->json(['status' => 0, 'message' => 'Invalid signature'], 403);
        }

        $event = (string) $request->input('event');
        if (!in_array($event, ['payment.captured', 'order.paid'], true)) {
            // A failed attempt does not cancel the order: the customer can retry.
            return $this->done('Event ignored');
        }

        $payment = (array) $request->input('payload.payment.entity', []);
        $paymentId = (string) ($payment['id'] ?? '');
        $rzpOrderId = (string) ($payment['order_id'] ?? '');
        if ($paymentId === '' || $rzpOrderId === '' || ($payment['status'] ?? '') !== 'captured') {
            return $this->done('Not a captured order payment');
        }

        try {
            // Receipt and notes were set on the Razorpay order by createOrderonRazorpay: read them from Razorpay.
            $rzpOrder = $this->fetchOrder($rzpOrderId);
            $receipt = (string) ($rzpOrder['receipt'] ?? '');
            $notes = (array) ($rzpOrder['notes'] ?? []);
            $currency = (string) (Setting::get_value('currency_code') ?: 'INR');

            if ((int) ($payment['amount'] ?? 0) !== (int) ($rzpOrder['amount'] ?? -1)
                || !PaymentGuard::currencyMatches($payment['currency'] ?? '', $currency)) {
                Log::warning('Razorpay webhook: amount or currency does not match the Razorpay order', ['payment' => $paymentId]);
                return $this->done('Ignored');
            }

            $userId = (int) ($notes['user_id'] ?? 0);
            $paid = CommonHelper::fromMinorUnits((int) $payment['amount'], $currency);

            switch ((string) ($notes['type'] ?? '')) {
                case 'order':
                    return $this->settleOrder((int) $receipt, $userId, $paymentId, (int) $payment['amount'], $currency, $paid);
                case 'wallet':
                    return $this->settleWallet($userId, $paymentId, $paid);
                case 'subscription':
                    return $this->settleSubscription((int) ($notes['subscription_plan_id'] ?? 0), $userId, $paymentId, $paid);
                default:
                    return $this->done('Not a payment of this store');
            }
        } catch (\Throwable $e) {
            PaymentGuard::releaseClaims();
            Log::error('Razorpay webhook failed: ' . $e->getMessage(), ['payment' => $paymentId]);
            return response()->json(['status' => 0, 'message' => 'Processing failed'], 500);
        }
    }

    protected function fetchOrder(string $rzpOrderId): array
    {
        $api = new Api(Setting::get_value('razorpay_key'), Setting::get_value('razorpay_secret_key'));
        return $api->order->fetch($rzpOrderId)->toArray();
    }

    private function settleOrder(int $orderId, int $userId, string $paymentId, int $paidMinor, string $currency, float $paid)
    {
        if (Transaction::where('txn_id', $paymentId)->where('status', Transaction::$statusSuccess)->exists()) {
            return $this->done('Already processed');
        }

        $order = Order::withoutGlobalScope('module')->withTrashed()->where('id', $orderId)->first();
        if (!$order || (int) $order->user_id !== $userId
            || CommonHelper::toMinorUnits(PaymentGuard::orderAmount($order), $currency) !== $paidMinor) {
            Log::warning('Razorpay webhook: payment does not match an order', ['order' => $orderId, 'payment' => $paymentId]);
            return $this->done('Ignored');
        }

        // Cancelled (for example expired), deleted or already paid by another payment: keep it for a refund.
        if ($order->trashed() || (int) $order->active_status !== (int) OrderStatusList::$paymentPending) {
            PaymentGuard::recordDuplicatePayment(Transaction::$typeRazorpay, $paymentId, $order, $paid, $userId);
            return $this->done('Order is not waiting for payment');
        }

        // Paid mark, wallet part, transaction row, order and items together.
        DB::beginTransaction();
        try {
            if (!PaymentGuard::claim('razorpay', $paymentId) || !PaymentGuard::markOrderPaid($order->id, PaymentGuard::paidStatus($order))) {
                DB::rollBack();
                return $this->done('Already processed');
            }
            if (!PaymentGuard::debitWallet((int) $order->user_id, (float) ($order->wallet_balance ?? 0))) {
                DB::rollBack();
                PaymentGuard::releaseClaims();
                Log::warning('Razorpay webhook: wallet balance cannot cover the wallet part, order left unpaid', ['order' => $order->id]);
                return response()->json(['status' => 0, 'message' => 'Wallet balance cannot cover this order'], 409);
            }

            $transaction = Transaction::create([
                'user_id' => $order->user_id,
                'order_id' => $order->id,
                'type' => Transaction::$typeRazorpay,
                'txn_id' => $paymentId,
                'payu_txn_id' => '',
                'amount' => $order->final_total,
                'status' => Transaction::$statusSuccess,
                'message' => 'txn_order_payment',
                'transaction_date' => date('Y-m-d H:i:s'),
            ]);

            $order->active_status = PaymentGuard::paidStatus($order);
            $order->transaction_id = $transaction->id;
            $order->save();

            OrderItem::where('order_id', $order->id)
                ->whereNotIn('active_status', [OrderStatusList::$cancelled, OrderStatusList::$returned])
                ->update(['active_status' => $order->active_status]);

            if ($order->wallet_balance > 0) {
                CommonHelper::addWalletTransaction($order->id, 0, $order->user_id, 'debit', $order->wallet_balance, 'wallet_used_against_order_placement', 1, Transaction::$paymentTypeRazorpay);
            }
            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }

        $this->notifyOrderPlaced($order);
        return $this->done('Order placed');
    }

    private function settleWallet(int $userId, string $paymentId, float $paid)
    {
        if ($paid <= 0 || !User::where('id', $userId)->exists()
            || WalletTransaction::where('txn_id', $paymentId)->where('status', WalletTransaction::$statusSuccess)->exists()) {
            return $this->done('Nothing to credit');
        }

        DB::transaction(function () use ($userId, $paymentId, $paid) {
            if (!PaymentGuard::claim('razorpay', $paymentId)) {
                return;
            }
            CommonHelper::addUserWalletBalance($paid, $userId);
            WalletTransaction::create([
                'user_id' => $userId,
                'order_id' => '',
                'type' => 'credit',
                'payment_type' => Transaction::$paymentTypeRazorpay,
                'txn_id' => $paymentId,
                'amount' => $paid,
                'status' => WalletTransaction::$statusSuccess,
                'message' => 'wallet_successfully_recharged',
                'transaction_date' => date('Y-m-d H:i:s'),
            ]);
        });

        return $this->done('Wallet credited');
    }

    private function settleSubscription(int $planId, int $userId, string $paymentId, float $paid)
    {
        if (Transaction::where('txn_id', $paymentId)->where('status', Transaction::$statusSuccess)->exists()) {
            return $this->done('Already processed');
        }

        $plan = SubscriptionPlan::where('id', $planId)->where('status', 1)->first();
        if (!$plan || !User::where('id', $userId)->exists() || !PaymentGuard::amountMatches($paid, PaymentGuard::planAmount($plan))) {
            Log::warning('Razorpay webhook: payment does not match a subscription plan', ['plan' => $planId, 'payment' => $paymentId]);
            return $this->done('Ignored');
        }

        DB::transaction(function () use ($plan, $userId, $paymentId, $paid) {
            if (!PaymentGuard::claim('razorpay', $paymentId)) {
                return;
            }
            Transaction::create([
                'user_id' => $userId,
                'order_id' => 0,
                'type' => Transaction::$typeRazorpay,
                'txn_id' => $paymentId,
                'payu_txn_id' => '',
                'amount' => $paid,
                'status' => Transaction::$statusSuccess,
                'message' => 'txn_subscription_payment',
                'transaction_date' => date('Y-m-d H:i:s'),
            ]);
            UserSubscription::create([
                'user_id' => $userId,
                'plan_id' => $plan->id,
                'plan_name' => $plan->name,
                'price_paid' => $paid,
                'discounted_price' => $plan->discounted_price,
                'free_delivery_above' => $plan->free_delivery_above,
                'start_date' => now()->toDateString(),
                'end_date' => now()->addDays($plan->days - 1)->toDateString(),
                'status' => 'active',
            ]);
        });

        return $this->done('Subscription activated');
    }

    /** Same notices an order gets when the app confirms it; a failing one never undoes the payment. */
    private function notifyOrderPlaced(Order $order): void
    {
        try {
            dispatch(function () use ($order) {
                try {
                    CommonHelper::sendOrderNotificationsToAdmins($order, 'new_order', $order->delivery_boy_id ?? null);
                } catch (\Throwable $e) {
                    Log::error('Razorpay webhook panel notification error: ' . $e->getMessage());
                }
                try {
                    CommonHelper::sendNotificationOrderStatus($order);
                } catch (\Throwable $e) {
                    Log::error('Razorpay webhook push notification error: ' . $e->getMessage());
                }
            })->afterResponse();
            dispatch(new SendEmailJob($order))->afterResponse();
            CommonHelper::sendSmsOrderStatus($order, $order->active_status);
        } catch (\Throwable $e) {
            Log::error('Razorpay webhook notification error: ' . $e->getMessage());
        }
    }

    private function done(string $message)
    {
        return response()->json(['status' => 'success', 'message' => $message]);
    }
}
