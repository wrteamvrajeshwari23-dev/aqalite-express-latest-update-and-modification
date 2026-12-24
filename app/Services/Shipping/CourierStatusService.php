<?php

namespace App\Services\Shipping;

use App\Http\Controllers\API\OrdersApiController;
use App\Models\Admin;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatusList;
use App\Models\Role;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/**
 * Moves orders along with their courier (Shiprocket webhook, scheduled tracking sync, "Refresh tracking", booking).
 *
 *   created / pickup_scheduled -> Processed      in_transit -> Shipped
 *   out_for_delivery           -> Out For Delivery   delivered  -> Delivered
 *   undelivered, rto, rto_completed, cancelled, unknown: recorded on the items only (staff decide what to do).
 *
 * Forward only. When the shipment holds every live item of the order (always with One Seller Cart) the order is moved
 * through OrdersApiController::updateStatus acting as the Super Admin, so a courier update does exactly what the same
 * change in the panel does (status history, customer push / email / SMS, referral bonus on delivery). In an order of
 * several sellers only that seller's items move; the order follows once every live item has reached the status.
 */
class CourierStatusService
{
    public const ORDER_STATUS = [
        ShippingInterface::CREATED => 3,
        ShippingInterface::PICKUP_SCHEDULED => 3,
        ShippingInterface::IN_TRANSIT => 4,
        ShippingInterface::OUT_FOR_DELIVERY => 5,
        ShippingInterface::DELIVERED => 6,
    ];

    /** Courier update (shape of ShippingInterface::track / parseWebhook) for the items holding its waybill. */
    public function applyUpdate(array $update): int
    {
        $awb = trim((string) ($update['awb'] ?? ''));
        $status = (string) ($update['status'] ?? ShippingInterface::UNKNOWN);
        if ($awb === '') {
            return 0;
        }
        $items = OrderItem::where('courier_awb', $awb)->where('courier_provider', CourierShipping::PROVIDER)->get();
        foreach ($items->groupBy('order_id') as $orderId => $group) {
            $fields = ['courier_status' => $status, 'courier_status_text' => mb_substr((string) ($update['carrier_status'] ?? ''), 0, 191) ?: null, 'courier_synced_at' => now()];
            if (!empty($update['courier_name'])) {
                $fields['courier_name'] = mb_substr((string) $update['courier_name'], 0, 191);
            }
            OrderItem::whereIn('id', $group->pluck('id'))->update($fields);
            $order = Order::withoutGlobalScopes()->find($orderId);
            if ($order) {
                $this->apply($order, $group->pluck('id')->all(), $status);
            }
        }
        return $items->count();
    }

    /** Moves the items (and the order when it can) to the eMarket status of a courier status. */
    public function apply(Order $order, array $itemIds, string $courierStatus): void
    {
        $target = self::ORDER_STATUS[$courierStatus] ?? null;
        if (!$target || $order->order_type === 'selfpickup') {
            return;
        }
        $live = OrderItem::where('order_id', $order->id)->whereNotIn('active_status', [7, 8])->get();
        $shipment = $live->whereIn('id', $itemIds);
        if ($shipment->isEmpty()) {
            return;
        }
        $wholeOrder = $live->count() === $shipment->count();

        try {
            if (!$wholeOrder) {
                // Only this seller's items; forward only.
                $move = $shipment->filter(fn ($i) => (int) $i->active_status < $target && (int) $i->active_status !== 1)->pluck('id');
                if ($move->isNotEmpty()) {
                    OrderItem::whereIn('id', $move)->update(['active_status' => $target] + ($target === 6 ? ['delivered_at' => now()] : []));
                    foreach ($move as $id) {
                        \App\Helpers\CommonHelper::setOrderStatus(['order_id' => $order->id, 'order_item_id' => $id, 'status' => $target, 'created_by' => $this->systemAdmin()?->id ?? 0, 'user_type' => Role::$roleSuperAdmin]);
                    }
                }
                $behind = OrderItem::where('order_id', $order->id)->whereNotIn('active_status', [7, 8])->where('active_status', '<', $target)->exists();
                if ($behind) {
                    return;
                }
            }
            $this->moveOrder($order, $target);
        } catch (\Throwable $e) {
            Log::error('[Shiprocket] status ' . $courierStatus . ' for order ' . $order->id . ' not applied: ' . $e->getMessage());
        }
    }

    /** Order to $target through the panel's own status change, step by step where a jump is not allowed. */
    private function moveOrder(Order $order, int $target): void
    {
        $admin = $this->systemAdmin();
        if (!$admin) {
            Log::warning('[Shiprocket] no active Super Admin to apply courier statuses as');
            return;
        }
        $previousUser = Auth::guard()->user();
        $request = request();
        $previousModule = $request->headers->get('X-Module-Id');
        $request->headers->set('X-Module-Id', (string) ($order->module_id ?: 1));
        Auth::guard()->setUser($admin);
        try {
            for ($guard = 0; $guard < 5; $guard++) {
                $current = (int) Order::withoutGlobalScopes()->where('id', $order->id)->value('active_status');
                if ($current >= $target) {
                    return;
                }
                $allowed = OrderStatusList::allowedNextStatuses($current, false, Role::$roleSuperAdmin, $order->slot_type === OrderStatusList::$slotTypeExpress);
                if (!$allowed) {
                    return;
                }
                $next = in_array($target, $allowed, true) ? $target : (collect($allowed)->filter(fn ($s) => $s > $current && $s < $target)->min());
                if (!$next) {
                    return;
                }
                $response = app(OrdersApiController::class)->updateStatus(new Request(['order_id' => $order->id, 'status_id' => $next]));
                $data = method_exists($response, 'getData') ? (array) $response->getData(true) : [];
                if ((int) ($data['status'] ?? 0) !== 1) {
                    Log::info('[Shiprocket] order ' . $order->id . ' not moved to ' . $next . ': ' . ($data['message'] ?? ''));
                    return;
                }
            }
        } finally {
            if ($previousUser) {
                Auth::guard()->setUser($previousUser);
            } else {
                Auth::guard()->forgetUser();
            }
            if ($previousModule === null) {
                $request->headers->remove('X-Module-Id');
            } else {
                $request->headers->set('X-Module-Id', $previousModule);
            }
        }
    }

    private function systemAdmin(): ?Admin
    {
        static $admin = false;
        if ($admin === false) {
            $admin = Admin::where('role_id', Role::$roleSuperAdmin)->where('status', 1)->orderBy('id')->first();
        }
        return $admin;
    }
}
