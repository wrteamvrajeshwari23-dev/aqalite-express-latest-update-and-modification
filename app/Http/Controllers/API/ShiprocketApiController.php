<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Role;
use App\Models\ShippingConfiguration;
use App\Plugins\PluginManifest;
use App\Services\Shipping\CourierShipping;
use Illuminate\Http\Request;

/**
 * Shiprocket in the panels.
 *  - GET  shiprocket/status                      mode + add-on state (menus, order page)
 *  - orders/shiprocket/*                         one seller's shipment of an order: context, quote, book, waybill,
 *                                                pickup, label, cancel, refresh, pickup_address, register_pickup
 *                                                (admin panel: any seller of the order; seller panel: own items only)
 *  - seller/shiprocket/*                         the seller's page: own Shiprocket account (seller mode only) and
 *                                                pickup address registration (admin and seller mode)
 */
class ShiprocketApiController extends Controller
{
    public function __construct(private CourierShipping $shipping) {}

    private function role(): int
    {
        return (int) (auth()->user()->role_id ?? 0);
    }

    private function ownSellerId(): ?int
    {
        $id = optional(auth()->user()->seller)->id;
        return $id ? (int) $id : null;
    }

    public function status()
    {
        $status = $this->shipping->status();
        $status['own_account'] = $status['mode'] === 'seller';
        return CommonHelper::responseWithData($status);
    }

    /* ------------------------------------------------------------------------------- order shipment */

    /** [order, sellerId] the caller may act on, or an error response. */
    private function target(Request $request)
    {
        if ($this->role() === Role::$roleDeliveryBoy) {
            return CommonHelper::responseError('unauthorized_access_2');
        }
        $order = Order::withoutGlobalScopes()->find((int) $request->input('order_id'));
        if (!$order) {
            return CommonHelper::responseError('order_not_found_4');
        }
        if ($this->role() === Role::$roleSeller) {
            $sellerId = $this->ownSellerId();
        } else {
            $sellerId = (int) $request->input('seller_id') ?: null;
            if (!$sellerId) {
                $sellers = array_keys($this->shipping->sellersOf($order));
                $sellerId = count($sellers) === 1 ? (int) $sellers[0] : null;
            }
        }
        if (!$sellerId || !OrderItem::where('order_id', $order->id)->where('seller_id', $sellerId)->exists()) {
            return CommonHelper::responseError('order_not_found_4');
        }
        return [$order, $sellerId];
    }

    private function run(Request $request, callable $action, string $successKey = 'shiprocket_updated')
    {
        $target = $this->target($request);
        if (!is_array($target)) {
            return $target;
        }
        [$order, $sellerId] = $target;
        try {
            $data = $action($order, $sellerId);
        } catch (\RuntimeException $e) {
            return CommonHelper::responseErrorWithData($e->getMessage(), $this->safeContext($order, $sellerId));
        } catch (\Throwable $e) {
            return CommonHelper::responseException($e, 'Shiprocket');
        }
        return CommonHelper::responseSuccessWithData($successKey, $data);
    }

    private function safeContext(Order $order, int $sellerId): ?array
    {
        try {
            return $this->shipping->context($order, $sellerId);
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** Shiprocket card of the order page: one entry per seller the caller may see. */
    public function context(Request $request)
    {
        if ($this->role() === Role::$roleDeliveryBoy) {
            return CommonHelper::responseError('unauthorized_access_2');
        }
        $order = Order::withoutGlobalScopes()->find((int) $request->input('order_id'));
        if (!$order) {
            return CommonHelper::responseError('order_not_found_4');
        }
        $status = $this->shipping->status();
        if ($status['mode'] === 'disabled') {
            return CommonHelper::responseWithData(['status' => $status, 'shipments' => []]);
        }
        $sellers = $this->shipping->sellersOf($order);
        if ($this->role() === Role::$roleSeller) {
            $own = $this->ownSellerId();
            $sellers = array_intersect_key($sellers, [$own => 1]);
        }
        // Sellers whose items are all gone but were booked still show (to cancel / track).
        $shipments = [];
        foreach ($sellers as $sellerId => $storeName) {
            $shipments[] = ['store_name' => $storeName] + $this->shipping->context($order, (int) $sellerId);
        }
        return CommonHelper::responseWithData(['status' => $status, 'shipments' => $shipments]);
    }

    public function quote(Request $request)
    {
        return $this->run($request, fn ($o, $s) => $this->shipping->quote($o, $s, (array) $request->input('parcel', [])), 'shiprocket_rates_loaded');
    }

    public function book(Request $request)
    {
        return $this->run($request, function ($o, $s) use ($request) {
            $result = $this->shipping->book($o, $s, (array) $request->input('parcel', []), trim((string) $request->input('courier_id')) ?: null);
            return $result + ['context' => $this->shipping->context($o, $s)];
        }, 'shiprocket_shipment_created');
    }

    public function waybill(Request $request)
    {
        return $this->run($request, fn ($o, $s) => ['booking' => $this->shipping->requestWaybill($o, $s), 'context' => $this->shipping->context($o, $s)], 'shiprocket_awb_assigned');
    }

    public function pickup(Request $request)
    {
        return $this->run($request, fn ($o, $s) => ['booking' => $this->shipping->schedulePickup($o, $s), 'context' => $this->shipping->context($o, $s)], 'shiprocket_pickup_requested');
    }

    public function label(Request $request)
    {
        return $this->run($request, fn ($o, $s) => ['url' => $this->shipping->label($o, $s)], 'shiprocket_label_ready');
    }

    public function cancel(Request $request)
    {
        return $this->run($request, function ($o, $s) {
            $this->shipping->cancel($o, $s);
            return ['context' => $this->shipping->context($o, $s)];
        }, 'shiprocket_shipment_cancelled');
    }

    public function refresh(Request $request)
    {
        return $this->run($request, function ($o, $s) {
            $result = $this->shipping->refresh($o, $s);
            return $result + ['context' => $this->shipping->context($o, $s)];
        }, 'shiprocket_tracking_refreshed');
    }

    /** Pickup address of the order's seller (to fill in before registering). */
    public function pickupAddress(Request $request)
    {
        return $this->run($request, fn ($o, $s) => $this->shipping->pickupStatus($s, true), 'ok');
    }

    public function registerPickup(Request $request)
    {
        return $this->run($request, function ($o, $s) use ($request) {
            $this->shipping->registerPickup($s, (array) $request->input('address', []));
            return ['context' => $this->shipping->context($o, $s)];
        }, 'shiprocket_pickup_registered');
    }

    /* ------------------------------------------------------------------------------ seller's page */

    private function sellerOnly()
    {
        if ($this->role() !== Role::$roleSeller || !$this->ownSellerId()) {
            return CommonHelper::responseError('unauthorized_access_2');
        }
        return null;
    }

    private function sellerPayload(int $sellerId): array
    {
        $status = $this->shipping->status();
        $data = ['status' => $status, 'enabled' => false, 'account' => null, 'pickup' => null];
        if ($status['mode'] === 'disabled' || !$status['addon_ready']) {
            return $data;
        }
        // The seller's own switch: off = nothing to set up (and no Shiprocket on the seller's orders)
        $data['enabled'] = $this->shipping->sellerEnabled($sellerId);
        if (!$data['enabled']) {
            return $data;
        }
        if ($status['mode'] === 'seller') {
            $manifest = PluginManifest::read(CourierShipping::PROVIDER);
            $data['account'] = $manifest ? PluginApiController::settingsPayload(CourierShipping::PROVIDER, $manifest, ShippingConfiguration::forProvider(CourierShipping::PROVIDER, $sellerId)) : null;
        }
        $data['pickup'] = $this->shipping->pickupStatus($sellerId, true);
        return $data;
    }

    public function sellerSettings()
    {
        if ($deny = $this->sellerOnly()) {
            return $deny;
        }
        return CommonHelper::responseWithData($this->sellerPayload($this->ownSellerId()));
    }

    /** The seller's "Use Shiprocket" switch. Body: enabled (1 / 0). */
    public function sellerToggle(Request $request)
    {
        if ($deny = $this->sellerOnly()) {
            return $deny;
        }
        if (CourierShipping::effectiveMode() === 'disabled' || !$this->shipping->addonReady()) {
            return CommonHelper::responseError('shiprocket_is_disabled');
        }
        $on = $request->boolean('enabled');
        $this->shipping->setSellerEnabled($this->ownSellerId(), $on);
        return CommonHelper::responseSuccessWithData($on ? 'shiprocket_turned_on' : 'shiprocket_turned_off', $this->sellerPayload($this->ownSellerId()));
    }

    /** The seller's own Shiprocket login (only in "Seller own account" mode, which needs One Seller Cart). */
    public function sellerSaveSettings(Request $request)
    {
        if ($deny = $this->sellerOnly()) {
            return $deny;
        }
        if (!$this->shipping->sellerEnabled($this->ownSellerId())) {
            return CommonHelper::responseError('shiprocket_off_for_this_seller');
        }
        if (CourierShipping::effectiveMode() !== 'seller') {
            return CommonHelper::responseError('shiprocket_seller_accounts_are_off');
        }
        $manifest = PluginManifest::read(CourierShipping::PROVIDER);
        if (!$manifest || !$this->shipping->addonReady()) {
            return CommonHelper::responseError('shiprocket_addon_is_not_active');
        }
        $config = ShippingConfiguration::forProvider(CourierShipping::PROVIDER, $this->ownSellerId());
        if ($error = PluginApiController::applySettings($manifest, $config, (array) $request->input('settings', []))) {
            return CommonHelper::responseError($error);
        }
        return CommonHelper::responseSuccessWithData('settings_saved_successfully', $this->sellerPayload($this->ownSellerId()));
    }

    public function sellerRegisterPickup(Request $request)
    {
        if ($deny = $this->sellerOnly()) {
            return $deny;
        }
        if (!$this->shipping->sellerEnabled($this->ownSellerId())) {
            return CommonHelper::responseError('shiprocket_off_for_this_seller');
        }
        if (!$this->shipping->active()) {
            return CommonHelper::responseError('shiprocket_is_disabled');
        }
        try {
            $this->shipping->registerPickup($this->ownSellerId(), (array) $request->input('address', []));
        } catch (\RuntimeException $e) {
            return CommonHelper::responseErrorWithData($e->getMessage(), $this->sellerPayload($this->ownSellerId()));
        }
        return CommonHelper::responseSuccessWithData('shiprocket_pickup_registered', $this->sellerPayload($this->ownSellerId()));
    }

    public function sellerSavePickup(Request $request)
    {
        if ($deny = $this->sellerOnly()) {
            return $deny;
        }
        if (!$this->shipping->sellerEnabled($this->ownSellerId())) {
            return CommonHelper::responseError('shiprocket_off_for_this_seller');
        }
        $this->shipping->savePickupAddress($this->ownSellerId(), (array) $request->input('address', []));
        return CommonHelper::responseSuccessWithData('settings_saved_successfully', $this->sellerPayload($this->ownSellerId()));
    }
}
