<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class OrderStatusList extends Model
{
    use HasFactory;

    public $timestamps = false;

    public static $paymentPending = 1;
    public static $received = 2;
    public static $processed = 3;
    public static $shipped = 4;
    public static $outForDelivery = 5;
    public static $delivered = 6;
    public static $cancelled = 7;
    public static $returned = 8;

    // Self Pickup Statuses
    public static $selfPickupPending = 9;
    public static $selfPickupReady = 10;
    public static $selfPickupPicked = 11;

    public static $orderPaymentPending = "Payment Pending";
    public static $orderReceived = "Received";
    public static $orderProcessed = "Processed";
    public static $orderShipped = "Shipped";
    public static $orderOutForDelivery = "Out For Delivery";
    public static $orderDelivered = "Delivered";
    public static $orderCancelled = "Cancelled";
    public static $orderReturned = "Returned";

    // Self Pickup Status Names
    public static $orderSelfPickupPending = "Pending";
    public static $orderSelfPickupReady = "Ready for Pickup";
    public static $orderSelfPickupPicked = "Picked Up";

    /** orders.slot_type value for orders placed under Quick Delivery. */
    public static $slotTypeExpress = 'express';

    /**
     * Statuses after which an order (or item) can no longer be moved from the status dropdown.
     * Cancelled and Returned are reached only through the cancel / return flows.
     */
    public static function finalStatuses(): array
    {
        return [self::$delivered, self::$cancelled, self::$returned, self::$selfPickupPicked];
    }

    /** The normal forward flow of an order, in order. Payment Pending comes before it and is left by payment. */
    public static function flow(bool $selfPickup): array
    {
        return $selfPickup
            ? [self::$selfPickupPending, self::$selfPickupReady, self::$selfPickupPicked]
            : [self::$received, self::$processed, self::$shipped, self::$outForDelivery, self::$delivered];
    }

    /**
     * The one place that decides which statuses an order may move to from the status dropdown / status APIs.
     *
     * - Forward only; final statuses (Delivered, Picked Up, Cancelled, Returned) allow nothing.
     * - Payment Pending allows nothing here (the payment confirms the order).
     * - Admin and seller panels: only the next step of the flow (no skipping).
     * - A rider (doorstep only) keeps the rider app's flow: Shipped, Out For Delivery or Delivered, forward,
     *   Delivered only once the order is Shipped, and a Quick Delivery order not past Shipped before it is Shipped.
     *
     * @return int[]
     */
    public static function allowedNextStatuses(int $current, bool $selfPickup, ?int $roleId = null, bool $express = false): array
    {
        if (in_array($current, self::finalStatuses(), true) || $current === self::$paymentPending) {
            return [];
        }
        $flow = self::flow($selfPickup);
        $pos = array_search($current, $flow, true);
        if ($pos === false) {
            return [];
        }
        if (!$selfPickup && $roleId !== null && $roleId === (int) Role::$roleDeliveryBoy) {
            $next = [];
            foreach ([self::$shipped, self::$outForDelivery, self::$delivered] as $target) {
                if ($target <= $current) {
                    continue;
                }
                if ($target === self::$delivered && $current < self::$shipped) {
                    continue;
                }
                if ($express && $current < self::$shipped && $target > self::$shipped) {
                    continue;
                }
                $next[] = $target;
            }
            return $next;
        }
        return isset($flow[$pos + 1]) ? [$flow[$pos + 1]] : [];
    }

    /** Clear message for a status change that allowedNextStatuses() does not allow. */
    public static function transitionError(int $orderId, int $current, int $target, array $allowed): string
    {
        $from = self::where('id', $current)->value('status') ?? (string) $current;
        $to = self::where('id', $target)->value('status') ?? (string) $target;
        if ($current === self::$paymentPending) {
            return "Order #{$orderId} is waiting for payment; its status can not be changed yet.";
        }
        if (empty($allowed)) {
            return "Order #{$orderId} is {$from} and its status can no longer be changed.";
        }
        $names = self::whereIn('id', $allowed)->orderBy('id')->pluck('status')->implode(', ');
        return "Order #{$orderId} can not move from {$from} to {$to}. Allowed next status: {$names}.";
    }

    public static function getTranslationKey(int $statusId): string
    {
        $statusKeys = [
            self::$paymentPending     => 'payment_pending',      // ID 1
            self::$received           => 'received',             // ID 2
            self::$processed          => 'processed',            // ID 3
            self::$shipped            => 'shipped',              // ID 4
            self::$outForDelivery     => 'outForDelivery',       // ID 5
            self::$delivered          => 'delivered',            // ID 6
            self::$cancelled          => 'cancelled',            // ID 7
            self::$returned           => 'returned',             // ID 8
            self::$selfPickupPending  => 'pending',              // ID 9
            self::$selfPickupReady    => 'ready_for_pickup',     // ID 10
            self::$selfPickupPicked   => 'picked_up',            // ID 11
        ];

        return $statusKeys[$statusId] ?? '';
    }

    public static function getTranslatedName(int $statusId): string
    {
        $key = self::getTranslationKey($statusId);

        // Return empty string if no key found
        if (empty($key)) {
            return '';
        }

        return __($key);
    }
}
