<?php

namespace App\Services;

use App\Models\OrderItem;
use App\Models\OrderStatusList;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Setting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/** Gives back to stock exactly what placeOrder took, and expires abandoned payment-pending orders. */
class OrderStockService
{
    /**
     * Nothing for unlimited stock, quantity for a packet, measurement x quantity for a loose item (and the same
     * stock on its sibling variants of that unit), mirroring OrderApiController::placeOrder.
     */
    public static function restoreItem(OrderItem $item): void
    {
        $variant = ProductVariant::where('id', $item->product_variant_id)->lockForUpdate()->first();
        $unlimited = Product::where('id', $item->product_id)->value('is_unlimited_stock');
        if (!$variant || (int) $unlimited === 1) {
            return;
        }
        if ($variant->type === 'loose') {
            $stock = $variant->stock + ($variant->measurement * $item->quantity);
            ProductVariant::where('product_id', $variant->product_id)
                ->where('stock_unit_id', $variant->stock_unit_id)
                ->update(['stock' => $stock, 'status' => 1]);
        } else {
            $variant->stock += $item->quantity;
            $variant->status = 1;
            $variant->save();
        }
    }

    /**
     * Cancel one order from a gateway callback: only when it is in one of $fromStatuses (and, if given, the $userId's),
     * under a row lock, with every item cancelled and its stock given back (a status flip alone left the items live and
     * the stock taken). False when nothing was cancelled.
     */
    public static function cancelOrder(int $orderId, array $fromStatuses, string $reason, ?int $userId = null): bool
    {
        return (bool) DB::transaction(function () use ($orderId, $fromStatuses, $reason, $userId) {
            $q = \App\Models\Order::withoutGlobalScope('module')->where('id', $orderId)->lockForUpdate();
            if ($userId !== null) {
                $q->where('user_id', $userId);
            }
            $order = $q->first();
            if (!$order || !in_array((int) $order->active_status, array_map('intval', $fromStatuses), true)) {
                return false;
            }
            $items = OrderItem::where('order_id', $order->id)
                ->whereNotIn('active_status', [OrderStatusList::$cancelled, OrderStatusList::$returned])->get();
            foreach ($items as $item) {
                self::restoreItem($item);
                $item->active_status = OrderStatusList::$cancelled;
                $item->canceled_at = now();
                $item->cancellation_reason = $reason;
                $item->save();
            }
            $order->active_status = OrderStatusList::$cancelled;
            $order->save();
            return true;
        });
    }

    /**
     * Cancel payment-pending orders older than the expiry (setting pending_order_expiry_minutes, default 1440 = 24 h,
     * 0 = never) that have no successful payment, and give their stock back. Returns how many were expired.
     */
    public static function expirePendingOrders(): int
    {
        $minutes = (int) (Setting::get_value('pending_order_expiry_minutes') ?? 1440);
        if ($minutes <= 0) {
            return 0;
        }

        $ids = \App\Models\Order::withoutGlobalScope('module')
            ->where('active_status', OrderStatusList::$paymentPending)
            ->where('created_at', '<', now()->subMinutes($minutes))
            ->limit(200)->pluck('id');

        $expired = 0;
        foreach ($ids as $id) {
            try {
                // EchoPay has no webhook: ask it before cancelling. If it cannot be asked, keep the order for the next run.
                if (\App\Models\EchoPayPayment::where('type', 'order')->where('ref_id', $id)->whereNull('settled_at')->exists()) {
                    app(\App\Services\EchoPay\EchoPayService::class)->syncOrder((int) $id);
                }
                DB::transaction(function () use ($id, &$expired) {
                    $order = \App\Models\Order::withoutGlobalScope('module')->where('id', $id)->lockForUpdate()->first();
                    if (!$order || (int) $order->active_status !== (int) OrderStatusList::$paymentPending) {
                        return;
                    }
                    // A payment that did succeed (callback still on its way) must not be cancelled here.
                    if (\App\Models\Transaction::where('order_id', $order->id)->where('status', \App\Models\Transaction::$statusSuccess)->exists()) {
                        return;
                    }
                    $items = OrderItem::where('order_id', $order->id)
                        ->whereNotIn('active_status', [OrderStatusList::$cancelled, OrderStatusList::$returned])->get();
                    foreach ($items as $item) {
                        self::restoreItem($item);
                        $item->active_status = OrderStatusList::$cancelled;
                        $item->canceled_at = now();
                        $item->cancellation_reason = 'payment_not_completed';
                        $item->save();
                    }
                    $order->active_status = OrderStatusList::$cancelled;
                    $order->save();
                    $expired++;
                });
            } catch (\Throwable $e) {
                Log::error('Expire pending order failed: ' . $e->getMessage(), ['order_id' => $id]);
            }
        }
        return $expired;
    }
}
