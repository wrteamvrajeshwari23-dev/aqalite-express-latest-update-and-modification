<?php

namespace App\Helpers;

use App\Models\Order;
use App\Models\OrderStatusList;
use App\Models\Transaction;

/**
 * Checks shared by the payment-gateway callbacks, so a (signed or verified) callback can only settle an order
 * that is really waiting for this payment, for the right amount, once.
 */
class PaymentGuard
{
    /** Money amounts agree to the cent, and the expected amount is a real, positive value. */
    public static function amountMatches($paid, $expected): bool
    {
        return is_numeric($paid) && is_numeric($expected) && (float) $expected > 0
            && abs((float) $paid - (float) $expected) < 0.01;
    }

    /** The order exists, is not deleted and is still waiting for payment. */
    public static function orderPayable(?Order $order): bool
    {
        return $order !== null && !$order->trashed()
            && (int) $order->active_status === (int) OrderStatusList::$paymentPending;
    }

    /** This gateway transaction id was already settled. */
    public static function alreadySettled(string $txnId): bool
    {
        // Only a SUCCESSFUL row counts: a failed row stored earlier (for example by the app's add_transaction call under
        // a chosen id) made the later genuine notification look "already settled" and dropped it.
        return $txnId !== '' && Transaction::where('txn_id', $txnId)->where('status', Transaction::$statusSuccess)->exists();
    }
}
