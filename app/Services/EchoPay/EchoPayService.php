<?php

namespace App\Services\EchoPay;

use App\Helpers\CommonHelper;
use App\Jobs\SendEmailJob;
use App\Models\EchoPayPayment;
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
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * EchoPay has no webhook, so a payment is only ever believed after asking EchoPay for the link's status
 * (return page, app status check, scheduled sync, and before an unpaid order expires).
 */
class EchoPayService
{
    public function __construct(private EchoPayClient $client) {}

    /**
     * Creates the hosted payment link. $type: order | wallet | subscription; $refId: order id / plan id / 0.
     * Returns {payment_url, link_id, return_url}.
     */
    public function initiate(string $type, int $refId, float $amount, User $user): array
    {
        $amount = round($amount, 2);
        $minutes = (int) (Setting::get_value('pending_order_expiry_minutes') ?? 1440);
        $expiresAt = now()->addMinutes($minutes > 0 ? $minutes : 1440);
        $linkType = (string) Setting::get_value('echopay_link_type');
        $reference = ['order' => 'Order ', 'wallet' => 'Wallet ', 'subscription' => 'Plan '][$type] . ($refId ?: $user->id);
        // Signed with a random nonce: the link id does not exist yet when the return URL is needed.
        $nonce = bin2hex(random_bytes(8));
        $returnUrl = route('echopay.return', ['n' => $nonce, 'sig' => PaymentGuard::redirectSignature('echopay-' . $nonce)]);

        $link = $this->client->createLink([
            'accountNumber' => 'C' . $user->id,
            'amount' => $amount,
            'linkType' => in_array($linkType, ['echopay', 'card', 'echopay-card'], true) ? $linkType : 'echopay-card',
            'reference' => substr($reference, 0, 16),
            'callbackUrl' => $returnUrl,
            'metadata' => ['type' => $type, 'ref_id' => (string) $refId, 'user_id' => (string) $user->id, 'nonce' => $nonce],
            'expiresAt' => $expiresAt->toIso8601ZuluString(),
        ]);

        if (empty($link['id']) || empty($link['url'])) {
            throw new \RuntimeException('EchoPay returned no payment link.');
        }

        EchoPayPayment::create([
            'link_id' => $link['id'],
            'user_id' => $user->id,
            'type' => $type,
            'ref_id' => $refId,
            'amount' => $amount,
            'expires_at' => $expiresAt,
        ]);
        \Illuminate\Support\Facades\Cache::put('echopay_nonce:' . $nonce, $link['id'], $expiresAt);

        return ['payment_url' => $link['url'], 'link_id' => $link['id'], 'return_url' => url('echopay/return')];
    }

    /** Asks EchoPay for the link status and settles a successful one. Returns the status. */
    public function sync(EchoPayPayment $payment): string
    {
        if ($payment->settled_at) {
            return 'SUCCESS';
        }
        $link = $this->client->getLink($payment->link_id);
        $status = (string) ($link['status'] ?? 'PENDING');

        if ($status !== 'SUCCESS') {
            $payment->update(['status' => $status]);
            return $status;
        }
        if (($link['currency'] ?? 'GBP') !== 'GBP' || !PaymentGuard::amountMatches($link['amount'] ?? 0, $payment->amount)) {
            Log::warning('EchoPay: paid amount does not match the link we created', ['link' => $payment->link_id]);
            return 'FAILED';
        }

        try {
            $this->settle($payment);
        } catch (\Throwable $e) {
            PaymentGuard::releaseClaims();
            throw $e;
        }
        return 'SUCCESS';
    }

    /** Syncs every unsettled link of an order (used before the order expires). */
    public function syncOrder(int $orderId): void
    {
        EchoPayPayment::where('type', 'order')->where('ref_id', $orderId)->whereNull('settled_at')->get()
            ->each(fn (EchoPayPayment $p) => $this->sync($p));
    }

    private function settle(EchoPayPayment $payment): void
    {
        match ($payment->type) {
            'order' => $this->settleOrder($payment),
            'wallet' => $this->settleWallet($payment),
            'subscription' => $this->settleSubscription($payment),
        };
    }

    private function transactionRow(EchoPayPayment $payment, int $orderId, string $message): array
    {
        return [
            'user_id' => $payment->user_id,
            'order_id' => $orderId,
            'type' => Transaction::$typeEchoPay,
            'txn_id' => $payment->link_id,
            'payu_txn_id' => $payment->link_id,
            'amount' => $payment->amount,
            'status' => Transaction::$statusSuccess,
            'message' => $message,
            'transaction_date' => now(),
        ];
    }

    private function markSettled(EchoPayPayment $payment): void
    {
        $payment->update(['status' => 'SUCCESS', 'settled_at' => now()]);
    }

    private function settleOrder(EchoPayPayment $payment): void
    {
        $order = Order::withoutGlobalScope('module')->withTrashed()->find($payment->ref_id);
        if (!$order) {
            return;
        }
        if ($order->trashed() || (int) $order->user_id !== (int) $payment->user_id
            || !PaymentGuard::amountMatches($payment->amount, PaymentGuard::orderAmount($order))) {
            Log::warning('EchoPay: payment not applied (deleted order or changed amount), refund it', ['order' => $order->id, 'link' => $payment->link_id]);
            PaymentGuard::recordDuplicatePayment(Transaction::$typeEchoPay, $payment->link_id, $order, $payment->amount, $payment->user_id);
            $this->markSettled($payment);
            return;
        }

        $settled = DB::transaction(function () use ($payment, $order) {
            if (!PaymentGuard::claim('echopay', $payment->link_id)) {
                return false;
            }
            if (!PaymentGuard::markOrderPaid($order->id, PaymentGuard::paidStatus($order))) {
                // Already paid by another link / method, or cancelled: keep a refundable record.
                PaymentGuard::recordDuplicatePayment(Transaction::$typeEchoPay, $payment->link_id, $order, $payment->amount, $payment->user_id);
                $this->markSettled($payment);
                return false;
            }
            if (!PaymentGuard::debitWallet((int) $order->user_id, (float) ($order->wallet_balance ?? 0))) {
                throw new \RuntimeException('Wallet balance cannot cover the wallet part of order ' . $order->id);
            }

            $transaction = Transaction::create($this->transactionRow($payment, $order->id, 'txn_order_payment'));
            $order->refresh();
            $order->active_status = PaymentGuard::paidStatus($order);
            $order->transaction_id = $transaction->id;
            if ((float) ($order->wallet_balance ?? 0) > 0) {
                CommonHelper::addWalletTransaction($order->id, 0, $order->user_id, 'debit', $order->wallet_balance,
                    'wallet_used_against_order_placement', 1, Transaction::$paymentTypeEchoPay);
            }
            $order->save();
            OrderItem::where('order_id', $order->id)
                ->whereNotIn('active_status', [OrderStatusList::$cancelled, OrderStatusList::$returned])
                ->update(['active_status' => $order->active_status]);
            $this->markSettled($payment);
            return true;
        });

        if (!$settled) {
            return;
        }
        try {
            dispatch(function () use ($order) {
                CommonHelper::sendNotificationOrderStatus($order);
                CommonHelper::sendOrderNotificationsToAdmins($order, 'new_order', $order->delivery_boy_id ?? null);
            })->afterResponse();
            dispatch(new SendEmailJob($order))->afterResponse();
            CommonHelper::sendSmsOrderStatus($order, $order->active_status);
        } catch (\Exception $e) {
            Log::error('EchoPay: post-payment notifications failed: ' . $e->getMessage());
        }
    }

    private function settleWallet(EchoPayPayment $payment): void
    {
        DB::transaction(function () use ($payment) {
            if (!PaymentGuard::claim('echopay', $payment->link_id)) {
                return;
            }
            WalletTransaction::create([
                'user_id' => $payment->user_id,
                'order_id' => '',
                'type' => 'credit',
                'payment_type' => Transaction::$paymentTypeEchoPay,
                'txn_id' => $payment->link_id,
                'amount' => $payment->amount,
                'status' => Transaction::$statusSuccess,
                'message' => 'wallet_successfully_recharged',
                'transaction_date' => Carbon::now()->format('Y-m-d H:i:s'),
            ]);
            CommonHelper::addUserWalletBalance($payment->amount, $payment->user_id);
            $this->markSettled($payment);
        });
    }

    private function settleSubscription(EchoPayPayment $payment): void
    {
        $plan = SubscriptionPlan::find($payment->ref_id);
        if (!$plan || !PaymentGuard::amountMatches($payment->amount, PaymentGuard::planAmount($plan))) {
            Log::warning('EchoPay: subscription payment does not match the plan price, refund it', ['link' => $payment->link_id]);
            return;
        }
        DB::transaction(function () use ($payment, $plan) {
            if (!PaymentGuard::claim('echopay', $payment->link_id)) {
                return;
            }
            Transaction::create($this->transactionRow($payment, 0, 'txn_subscription_payment'));
            UserSubscription::create([
                'user_id' => $payment->user_id,
                'plan_id' => $plan->id,
                'plan_name' => $plan->name,
                'price_paid' => $payment->amount,
                'discounted_price' => $plan->discounted_price,
                'free_delivery_above' => $plan->free_delivery_above,
                'start_date' => now()->toDateString(),
                'end_date' => now()->addDays($plan->days - 1)->toDateString(),
                'status' => 'active',
            ]);
            $this->markSettled($payment);
        });
    }
}
