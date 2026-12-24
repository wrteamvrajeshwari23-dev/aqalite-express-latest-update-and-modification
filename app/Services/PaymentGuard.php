<?php

namespace App\Services;

use App\Models\Order;
use App\Models\OrderStatusList;
use App\Models\Transaction;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Rules every payment gateway callback must follow before it gives anything away:
 *
 *  1. claim(): the same gateway payment is processed ONCE. Gateways re-send callbacks (retries, duplicates, a replayed
 *     body); a plain "does a transaction exist" read-then-write lets two parallel deliveries both pass.
 *     claim() is one atomic INSERT on a unique key, so exactly one delivery wins.
 *  2. markOrderPaid(): an order moves from "payment pending" to "received" once, by one conditional UPDATE. A callback
 *     can never re-open, re-pay or re-process an order that is already past that state.
 *  3. amountMatches(): the money the gateway says it took must equal what the order / plan costs.
 */
class PaymentGuard
{
    /** References claimed during this request, so a failed callback can give them back (gateway retries then work). */
    private static array $claimed = [];

    /** True for the first caller of ($gateway, $reference); false when this payment was already processed. */
    public static function claim(string $gateway, string $reference): bool
    {
        $reference = trim($reference);
        if ($reference === '') {
            return false; // nothing to key the payment on: never process it
        }
        $gateway = strtolower($gateway);
        try {
            $new = DB::table('payment_claims')->insertOrIgnore([
                'gateway' => $gateway,
                'reference' => substr($reference, 0, 190),
                'created_at' => now(),
            ]) === 1;
        } catch (\Throwable $e) {
            // Migration not run yet: fall back to an atomic cache lock so payments keep working (and stay guarded).
            $new = Cache::add('payment_claim:' . $gateway . ':' . substr($reference, 0, 190), 1, now()->addDays(30));
        }
        if ($new) {
            self::$claimed[] = [$gateway, substr($reference, 0, 190)];
        } else {
            Log::info("PaymentGuard: {$gateway} payment {$reference} was already processed, skipping.");
        }
        return $new;
    }

    /** Give back the claims of this request (call when processing failed half way, so the gateway's retry can succeed). */
    public static function releaseClaims(): void
    {
        foreach (self::$claimed as [$gateway, $reference]) {
            try {
                DB::table('payment_claims')->where('gateway', $gateway)->where('reference', $reference)->delete();
            } catch (\Throwable $e) {
                Cache::forget('payment_claim:' . $gateway . ':' . $reference);
            }
        }
        self::$claimed = [];
    }

    /** payment pending -> $paidStatus, once. False when the order is not waiting for payment (already paid / cancelled). */
    public static function markOrderPaid(int $orderId, int $paidStatus): bool
    {
        // A deleted order is never marked paid (its payment is left for a refund).
        $paid = Order::withoutGlobalScope('module')
            ->where('id', $orderId)
            ->where('active_status', OrderStatusList::$paymentPending)
            ->update(['active_status' => $paidStatus]) === 1;
        if ($paid) {
            // Rewards (spin / scratch card) only once the payment really stuck: after the commit, and not when the
            // surrounding transaction put the order back to payment pending or cancelled it.
            DB::afterCommit(function () use ($orderId) {
                $order = Order::withoutGlobalScopes()->find($orderId);
                if ($order && !in_array((int) $order->active_status, [OrderStatusList::$paymentPending, OrderStatusList::$cancelled], true)) {
                    app(\App\Services\RewardService::class)->onOrderPlaced($order);
                }
            });
        }
        return $paid;
    }

    /**
     * Takes the wallet part of an order out of the customer's balance, all or nothing, under a row lock.
     * False when the balance cannot cover it (nothing is taken). Before this the balance was just emptied (clamped to 0)
     * and the order settled anyway, so one balance could "pay" for several pending online orders.
     */
    public static function debitWallet(int $userId, float $amount): bool
    {
        if ($amount <= 0) {
            return true;
        }
        return (bool) DB::transaction(function () use ($userId, $amount) {
            $user = \App\Models\User::where('id', $userId)->lockForUpdate()->first();
            if (!$user || round((float) $user->balance, 2) < round($amount, 2)) {
                return false;
            }
            $user->balance = round((float) $user->balance - $amount, 2);
            $user->save();
            return true;
        });
    }

    /**
     * Debit as much of $amount as the balance holds, under a row lock (never below 0, never a negative balance). Returns
     * what was really taken. For the settlements that cannot refuse any more (the order is already paid); a shortfall is
     * logged. Before, each caller read the balance, subtracted and wrote it back, so two writers lost one update.
     */
    public static function debitWalletUpTo(int $userId, float $amount): float
    {
        if ($amount <= 0) {
            return 0.0;
        }
        return (float) DB::transaction(function () use ($userId, $amount) {
            $user = \App\Models\User::where('id', $userId)->lockForUpdate()->first();
            if (!$user) {
                return 0.0;
            }
            $taken = round(min($amount, max(0.0, (float) $user->balance)), 2);
            if ($taken < round($amount, 2)) {
                Log::warning('PaymentGuard: wallet balance is lower than the amount to debit', ['user' => $userId, 'wanted' => $amount, 'taken' => $taken]);
            }
            $user->balance = round((float) $user->balance - $taken, 2);
            $user->save();
            return $taken;
        });
    }

    /** Add money to a customer's wallet under a row lock (a refund, a referral bonus, a top-up). */
    public static function creditWallet(int $userId, float $amount): bool
    {
        if ($amount <= 0) {
            return true;
        }
        return (bool) DB::transaction(function () use ($userId, $amount) {
            $user = \App\Models\User::where('id', $userId)->lockForUpdate()->first();
            if (!$user) {
                return false;
            }
            $user->balance = round((float) $user->balance + $amount, 2);
            $user->save();
            return true;
        });
    }

    /**
     * A settlement that could not be completed (the wallet part was not covered): the order goes back to "payment pending"
     * and the claim of this request is given back, so the gateway's retry (or the customer) can settle it later.
     */
    public static function undoPaid(int $orderId): void
    {
        Order::withoutGlobalScope('module')->withTrashed()->where('id', $orderId)
            ->whereIn('active_status', [OrderStatusList::$received, OrderStatusList::$selfPickupPending])
            ->update(['active_status' => OrderStatusList::$paymentPending]);
        self::releaseClaims();
    }

    /** Status an order gets once paid online. */
    public static function paidStatus(Order $order): int
    {
        return $order->order_type == 'selfpickup' ? OrderStatusList::$selfPickupPending : OrderStatusList::$received;
    }

    /**
     * Signature for the return URL we hand to a gateway (Cashfree, Paytabs, DPO). Their redirect pages answer with the payment
     * status of the order / wallet / plan named in the URL; the references are sequential and guessable, so anyone could read
     * the status of any customer's payment. The signature is made when the payment starts and checked when the customer comes back.
     */
    public static function redirectSignature(string $reference): string
    {
        return substr(hash_hmac('sha256', 'payment-redirect|' . $reference, (string) config('app.key')), 0, 32);
    }

    public static function validRedirectSignature($reference, $signature): bool
    {
        return is_string($reference) && $reference !== '' && is_string($signature) && $signature !== ''
            && hash_equals(self::redirectSignature($reference), $signature);
    }

    /** Same money (within one cent). */
    public static function amountMatches($paid, $expected): bool
    {
        return is_numeric($paid) && is_numeric($expected) && abs((float) $paid - (float) $expected) < 0.01;
    }

    /** The gateway's currency is the one the charge was created in. A gateway that names no currency is not held to it. */
    public static function currencyMatches($paid, $expected): bool
    {
        $paid = strtoupper(trim((string) $paid));
        return $paid === '' || $paid === strtoupper(trim((string) $expected));
    }

    /**
     * A second payment for an order that is no longer waiting for one (already paid, or cancelled): the money is with the
     * gateway and nothing was booked for it. A row with status `duplicate` is stored so the admin can find it in the
     * transactions list and refund it at the gateway. Only when the order belongs to the payer and the amount is the
     * order's own, and only once per gateway transaction id. It never settles anything (alreadySettled counts successes only).
     */
    public static function recordDuplicatePayment(string $type, string $txnId, ?Order $order, $paid, $payerId = null): void
    {
        try {
            if ($txnId === '' || !$order || ($payerId !== null && (int) $payerId !== (int) $order->user_id)
                || !self::amountMatches($paid, self::orderAmount($order)) || Transaction::where('txn_id', $txnId)->exists()) {
                return;
            }
            Transaction::create([
                'user_id' => $order->user_id, 'order_id' => $order->id, 'type' => $type, 'txn_id' => $txnId, 'payu_txn_id' => '',
                'amount' => (float) $paid, 'status' => 'duplicate', 'message' => 'txn_duplicate_payment_needs_refund',
                'transaction_date' => date('Y-m-d H:i:s'),
            ]);
            \Illuminate\Support\Facades\Log::warning('Duplicate payment recorded for refund', ['type' => $type, 'order' => $order->id, 'txn' => $txnId]);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Duplicate payment could not be recorded: ' . $e->getMessage());
        }
    }

    /** What the customer has to pay online for this order. */
    public static function orderAmount(Order $order): float
    {
        return (float) $order->final_total;
    }

    /** Price of a subscription plan (discounted price when there is one). */
    public static function planAmount($plan): float
    {
        return (float) ($plan->discounted_price ?: $plan->price);
    }
}
