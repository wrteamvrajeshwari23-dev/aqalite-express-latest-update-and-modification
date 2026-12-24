<?php

namespace App\Services\Shipping;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatusList;
use App\Models\Seller;
use App\Models\Setting;
use App\Models\ShippingConfiguration;
use App\Plugins\PluginManifest;
use App\Plugins\PluginRegistry;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Shiprocket in eMarket, on top of the Shiprocket add-on (app/Modules/shiprocket).
 *
 * Mode (Store Settings > Seller Settings > Shiprocket configuration, setting `shiprocket_mode`):
 *  - disabled: no Shiprocket anywhere (default);
 *  - admin:    the admin's Shiprocket account ships every seller's parcels; each seller's pickup address is registered
 *              on that account as EM-SELLER-<id>;
 *  - seller:   each seller ships with their own Shiprocket account (seller panel > Shiprocket). Needs One Seller Cart
 *              (one seller per order); with One Seller Cart off it counts as disabled.
 *
 * A shipment is one seller's live items of an order (cancelled, returned and payment-pending items excluded). It is
 * recorded on those order_items (courier_* columns) and, the first time, as the order's parcel tracking (courier name,
 * tracking number, link) the customer already sees. Courier statuses move the order forward through
 * CourierStatusService. Checkout prices follow the store's own rules, except in a city whose delivery method is
 * "Courier charges" (see checkoutRate()).
 */
class CourierShipping
{
    public const PROVIDER = 'shiprocket';
    public const MODES = ['disabled', 'admin', 'seller'];

    private const LIVE_EXCLUDED = [7, 8, 1]; // cancelled, returned, payment pending
    public const DEFAULT_ITEM_WEIGHT = 0.5;  // kg per unit when nothing better is known
    public const DEFAULT_BOX = [10, 10, 10];  // cm

    public function __construct(private PluginRegistry $registry) {}

    /* ------------------------------------------------------------------------------------------ mode */

    public static function savedMode(): string
    {
        $mode = (string) (Setting::where('variable', 'shiprocket_mode')->value('value') ?? 'disabled');
        return in_array($mode, self::MODES, true) ? $mode : 'disabled';
    }

    /** The mode in force: seller mode needs One Seller Cart. */
    public static function effectiveMode(): string
    {
        $mode = self::savedMode();
        if ($mode === 'seller' && (int) (Setting::where('variable', 'one_seller_cart')->value('value') ?? 0) !== 1) {
            return 'disabled';
        }
        return $mode;
    }

    public function addonReady(): bool
    {
        return $this->registry->runnable(self::PROVIDER);
    }

    public function active(): bool
    {
        return $this->addonReady() && self::effectiveMode() !== 'disabled';
    }

    public function status(): array
    {
        $row = $this->registry->row(self::PROVIDER);
        return [
            'mode' => self::effectiveMode(),
            'saved_mode' => self::savedMode(),
            'addon_installed' => (bool) $row,
            'addon_ready' => $this->addonReady(),
            'addon_problem' => $row ? ($row->enabled ? $this->registry->problem(self::PROVIDER) : 'plugin_is_switched_off') : 'plugin_is_not_installed',
            'buy_url' => $row ? '' : $this->buyUrl(),
        ];
    }

    /** "Buy now" link while the add-on is not installed (Validator catalog, else config). */
    private function buyUrl(): string
    {
        try {
            foreach (app(\App\Services\Plugin\PluginCatalog::class)->available()['plugins'] ?? [] as $p) {
                if (($p['slug'] ?? '') === self::PROVIDER && ($p['buy_url'] ?? '') !== '') {
                    return (string) $p['buy_url'];
                }
            }
        } catch (\Throwable $e) {
            // Validator unreachable: fall back to the built-in link.
        }
        return \App\Services\Plugin\PluginCatalog::buyUrl([], (array) config('plugins.catalog.' . self::PROVIDER, []));
    }

    /* --------------------------------------------------------------------------------------- accounts */

    /**
     * The seller's own "Use Shiprocket" switch (seller panel > Settings > Shiprocket), kept in that seller's row
     * (extra.seller_enabled). Not set yet: on with the admin's account (shipping that worked keeps working); in
     * "Seller own account" mode on only when the seller already saved its own login, else off until turned on.
     */
    public function sellerEnabled(int $sellerId): bool
    {
        $config = ShippingConfiguration::forProvider(self::PROVIDER, $sellerId);
        $value = $config->policy('seller_enabled');
        if ($value === null) {
            // never switched: a seller that already saved its own login keeps shipping
            return self::effectiveMode() !== 'seller' || trim((string) $config->username) !== '';
        }
        return (bool) $value;
    }

    public function setSellerEnabled(int $sellerId, bool $on): void
    {
        $config = ShippingConfiguration::forProvider(self::PROVIDER, $sellerId);
        $config->setPolicy('seller_enabled', $on ? 1 : 0);
        $config->save();
    }

    /** Account used for a seller's parcels in the current mode (seller_id 0 = the admin's). */
    public function configFor(int $sellerId): ShippingConfiguration
    {
        return ShippingConfiguration::forProvider(self::PROVIDER, self::effectiveMode() === 'seller' ? $sellerId : 0);
    }

    /** The add-on's carrier object for an account, or null when the add-on is not running. */
    public function provider(ShippingConfiguration $config): ?ShippingInterface
    {
        $manifest = $this->registry->manifest(self::PROVIDER);
        $class = $manifest ? PluginManifest::mainClass($manifest) : null;
        if (!$class || !class_exists($class)) {
            return null;
        }
        $instance = new $class($config);
        return $instance instanceof ShippingInterface ? $instance : null;
    }

    public function configured(ShippingConfiguration $config): bool
    {
        $provider = $config->exists ? $this->provider($config) : null;
        return $provider && method_exists($provider, 'isConfigured') && $provider->isConfigured() && $config->status;
    }

    /** Provider for the account a shipment was booked on (tracking / cancel keep using that account). */
    public function providerForItem(OrderItem $item): ?ShippingInterface
    {
        $config = $item->courier_config_id ? ShippingConfiguration::find($item->courier_config_id) : null;
        return $config ? $this->provider($config) : null;
    }

    /* --------------------------------------------------------------------------------------- pickup */

    public static function nickname(int $sellerId): string
    {
        return 'EM-SELLER-' . $sellerId;
    }

    /** The seller's pickup address: saved one, else filled from the seller's profile. */
    public function pickupAddress(int $sellerId): array
    {
        $seller = Seller::withoutGlobalScopes()->find($sellerId);
        $saved = DB::table('seller_pickup_addresses')->where('seller_id', $sellerId)->first();
        $city = $seller && $seller->city_id ? DB::table('cities')->where('id', $seller->city_id)->first(['name', 'state']) : null;
        $default = [
            'name' => (string) ($seller->name ?? ''),
            'email' => (string) ($seller->email ?? ''),
            'phone' => (string) ($seller->mobile ?? ''),
            'address' => (string) ($seller->street ?: ($seller->formatted_address ?? '')),
            'address_2' => '',
            'city' => (string) ($city->name ?? ''),
            'state' => (string) (($seller->state ?? '') ?: ($city->state ?? '')),
            'pincode' => '',
            'country' => 'India',
        ];
        $out = $default;
        if ($saved) {
            foreach (array_keys($default) as $key) {
                $out[$key] = (string) ($saved->{$key} ?? '');
            }
        }
        // map location from the seller's profile (Shiprocket asks for lat / long for hyperlocal pickups)
        $out['lat'] = is_numeric($seller->latitude ?? null) ? (float) $seller->latitude : null;
        $out['long'] = is_numeric($seller->longitude ?? null) ? (float) $seller->longitude : null;
        $out['saved'] = (bool) $saved;
        $out['nickname'] = self::nickname($sellerId);
        $out['store_name'] = (string) ($seller->store_name ?? '');
        return $out;
    }

    public function savePickupAddress(int $sellerId, array $data): array
    {
        $fields = ['name', 'email', 'phone', 'address', 'address_2', 'city', 'state', 'pincode', 'country'];
        $row = ['updated_at' => now()];
        foreach ($fields as $field) {
            $row[$field] = trim((string) ($data[$field] ?? '')) ?: null;
        }
        DB::table('seller_pickup_addresses')->updateOrInsert(['seller_id' => $sellerId], $row + ['created_at' => now()]);
        return $this->pickupAddress($sellerId);
    }

    /** First problem of a pickup address for Shiprocket (translation key), or null. */
    public static function pickupAddressError(array $a): ?string
    {
        foreach (['name', 'phone', 'address', 'city', 'state', 'pincode'] as $field) {
            if (trim((string) ($a[$field] ?? '')) === '') {
                return 'shiprocket_pickup_address_is_incomplete';
            }
        }
        if (!preg_match('/^\d{6}$/', trim((string) $a['pincode']))) {
            return 'shiprocket_pickup_pincode_must_be_6_digits';
        }
        if (strlen(preg_replace('/\D/', '', (string) $a['phone'])) < 10) {
            return 'shiprocket_store_needs_a_ten_digit_phone';
        }
        if (mb_strlen(trim((string) $a['address'])) < 10) {
            return 'shiprocket_pickup_address_too_short';
        }
        return null;
    }

    /** Pickup locations of an account (cached 10 minutes). */
    public function pickupLocations(ShippingConfiguration $config, bool $fresh = false): array
    {
        $provider = $this->provider($config);
        if (!$provider || !method_exists($provider, 'pickupLocations')) {
            return [];
        }
        $key = 'shiprocket_pickups:' . $config->id;
        if ($fresh) {
            Cache::forget($key);
        }
        return Cache::remember($key, 600, fn () => (array) $provider->pickupLocations());
    }

    /** Is the seller's pickup address on the account used for them? */
    public function pickupStatus(int $sellerId, bool $fresh = false): array
    {
        $config = $this->configFor($sellerId);
        $address = $this->pickupAddress($sellerId);
        $out = ['configured' => $this->configured($config), 'registered' => false, 'nickname' => $address['nickname'], 'pincode' => null, 'address' => $address];
        if (!$out['configured']) {
            return $out;
        }
        $locations = $this->pickupLocations($config, $fresh);
        if (isset($locations[$address['nickname']])) {
            $out['registered'] = true;
            $out['pincode'] = $locations[$address['nickname']]['pincode'] ?? null;
            $out['switched_off'] = ($locations[$address['nickname']]['verified'] ?? null) === false;
        }
        return $out;
    }

    /** Saves the address and adds it to the Shiprocket account as EM-SELLER-<id>. */
    public function registerPickup(int $sellerId, array $data): array
    {
        $address = $this->savePickupAddress($sellerId, $data);
        if ($error = self::pickupAddressError($address)) {
            throw new RuntimeException($error);
        }
        $config = $this->configFor($sellerId);
        $provider = $this->configured($config) ? $this->provider($config) : null;
        if (!$provider || !method_exists($provider, 'registerPickup')) {
            throw new RuntimeException('shiprocket_is_not_configured');
        }
        $result = $provider->registerPickup(['nickname' => $address['nickname'], 'contact_name' => $address['name']] + $address);
        Cache::forget('shiprocket_pickups:' . $config->id);
        $message = (string) ($result['message'] ?? '');
        if (empty($result['ok'])) {
            // Already on the account (same nickname): treat as registered.
            if (stripos($message, 'already') !== false && isset($this->pickupLocations($config, true)[$address['nickname']])) {
                return $this->pickupStatus($sellerId);
            }
            throw new RuntimeException($message ?: 'shiprocket_pickup_was_rejected');
        }
        return $this->pickupStatus($sellerId, true);
    }

    /* ----------------------------------------------------------------------------------- consignment */

    /** Live items of the order that belong to the seller. */
    public function items(Order $order, int $sellerId)
    {
        return OrderItem::where('order_id', $order->id)->where('seller_id', $sellerId)
            ->whereNotIn('active_status', self::LIVE_EXCLUDED)->get();
    }

    /** Sellers with live items in the order (id => store name). */
    public function sellersOf(Order $order): array
    {
        $ids = OrderItem::where('order_id', $order->id)->whereNotIn('active_status', self::LIVE_EXCLUDED)->distinct()->pluck('seller_id')->all();
        return Seller::withoutGlobalScopes()->whereIn('id', $ids)->pluck('store_name', 'id')->all();
    }

    /** Booked shipment of the seller's items in this order (from the first booked item), or null. */
    public function booking(Order $order, int $sellerId): ?array
    {
        $item = OrderItem::where('order_id', $order->id)->where('seller_id', $sellerId)
            ->where('courier_provider', self::PROVIDER)->whereNotNull('courier_shipment_id')->orderBy('id')->first();
        if (!$item) {
            return null;
        }
        return [
            'order_id' => $item->courier_order_id,
            'shipment_id' => $item->courier_shipment_id,
            'awb' => $item->courier_awb,
            'courier_name' => $item->courier_name,
            'tracking_url' => $item->courier_tracking_url,
            'label_url' => $item->courier_label_url,
            'status' => $item->courier_status,
            'status_text' => $item->courier_status_text,
            'synced_at' => optional($item->courier_synced_at)->toIso8601String(),
            'config_id' => $item->courier_config_id,
            'item_ids' => OrderItem::where('order_id', $order->id)->where('seller_id', $sellerId)
                ->where('courier_shipment_id', $item->courier_shipment_id)->pluck('id')->all(),
        ];
    }

    /** Customer delivery address of the order. */
    public function consignee(Order $order): array
    {
        $address = $order->address_id ? DB::table('user_addresses')->where('id', $order->address_id)->first() : null;
        $user = DB::table('users')->where('id', $order->user_id)->first(['name', 'email', 'mobile']);
        $line = $address ? trim(implode(', ', array_filter([$address->house_no ?? null, $address->address ?? null]))) : (string) $order->address;
        return [
            'name' => (string) (($address->name ?? '') ?: ($user->name ?? '')),
            'phone' => (string) (($address->mobile ?? '') ?: ($order->mobile ?: ($user->mobile ?? ''))),
            'email' => (string) ($user->email ?? ''),
            'address' => $line,
            'address_2' => trim(implode(', ', array_filter([$address->landmark ?? null, $address->area ?? null]))),
            'city' => (string) ($address->city ?? ''),
            'state' => (string) ($address->state ?? ''),
            'pincode' => (string) ($address->pincode ?? ''),
            'country' => (string) (($address->country ?? '') ?: 'India'),
        ];
    }

    /** Default parcel: 0.5 kg per unit, a 10 cm box. */
    public function defaultParcel($items): array
    {
        $units = max(1, (int) $items->sum('quantity'));
        return ['weight' => round($units * self::DEFAULT_ITEM_WEIGHT, 2), 'length' => self::DEFAULT_BOX[0], 'breadth' => self::DEFAULT_BOX[1], 'height' => self::DEFAULT_BOX[2]];
    }

    public static function cleanParcel(array $parcel, array $fallback): array
    {
        $out = [];
        foreach (['weight', 'length', 'breadth', 'height'] as $key) {
            $value = (float) ($parcel[$key] ?? 0);
            $out[$key] = ($value > 0 && $value <= 300) ? round($value, 2) : $fallback[$key];
        }
        return $out;
    }

    /** Order of one seller only (One Seller Cart orders always are). */
    private function singleSeller(Order $order, int $sellerId): bool
    {
        return !OrderItem::where('order_id', $order->id)->where('seller_id', '!=', $sellerId)->whereNotIn('active_status', [7, 8])->exists();
    }

    private function cod(Order $order): bool
    {
        return strtoupper((string) $order->payment_method) === 'COD';
    }

    /** Amount the shipment is worth / to collect. */
    private function value(Order $order, int $sellerId, $items): float
    {
        if ($this->singleSeller($order, $sellerId)) {
            return (float) ($order->remaining_final ?? $order->final_total ?? 0);
        }
        return (float) $items->sum('sub_total');
    }

    /**
     * Everything the order page shows for one seller's shipment: mode, account state, pickup, customer, parcel,
     * booking (when booked) and blocking reasons (translation keys).
     */
    public function context(Order $order, int $sellerId): array
    {
        $items = $this->items($order, $sellerId);
        $config = $this->configFor($sellerId);
        $configured = $this->configured($config);
        $booking = $this->booking($order, $sellerId);
        $consignee = $this->consignee($order);
        $blocking = [];

        if (!$this->addonReady()) {
            $blocking[] = 'shiprocket_addon_is_not_active';
        } elseif (self::effectiveMode() === 'disabled') {
            $blocking[] = 'shiprocket_is_disabled';
        } elseif (!$booking && !$this->sellerEnabled($sellerId)) {
            $blocking[] = 'shiprocket_off_for_this_seller';
        } elseif (!$configured) {
            $blocking[] = self::effectiveMode() === 'seller' ? 'shiprocket_seller_account_is_not_set_up' : 'shiprocket_is_not_configured';
        }
        if ($order->order_type === 'selfpickup') {
            $blocking[] = 'shiprocket_not_for_self_pickup_orders';
        }
        if ((int) $order->active_status === OrderStatusList::$paymentPending) {
            $blocking[] = 'payment_is_pending_without_payment_order_can_not_receive';
        }
        if ((int) $order->delivery_boy_id > 0) {
            $blocking[] = 'shiprocket_delivery_partner_assigned';
        }
        if ($items->isEmpty() && !$booking) {
            $blocking[] = 'shiprocket_no_items_to_ship';
        }
        if (!preg_match('/^\d{6}$/', $consignee['pincode'])) {
            $blocking[] = 'shiprocket_customer_pincode_missing';
        }

        $pickup = $configured ? $this->pickupStatus($sellerId) : ['configured' => false, 'registered' => false, 'address' => $this->pickupAddress($sellerId), 'nickname' => self::nickname($sellerId)];
        if ($configured && !$pickup['registered']) {
            $blocking[] = 'shiprocket_store_has_no_pickup_location';
        }

        $provider = $configured ? $this->provider($config) : null;
        return [
            'seller_id' => $sellerId,
            'mode' => self::effectiveMode(),
            'seller_enabled' => $this->sellerEnabled($sellerId),
            'configured' => $configured,
            'pickup' => $pickup,
            'consignee' => $consignee,
            'items' => $items->map(fn ($i) => ['id' => $i->id, 'name' => $i->product_name, 'variant' => $i->variant_name, 'quantity' => (int) $i->quantity])->values(),
            'parcel' => $this->defaultParcel($items),
            'cod' => $this->cod($order),
            'value' => round($this->value($order, $sellerId, $items), 2),
            'booking' => $booking,
            'blocking' => array_values(array_unique($blocking)),
            'can_book' => !$booking && !$blocking,
            'auto_awb' => (bool) $config->policy('auto_awb', 1),
            'can_print' => $provider instanceof PrintsShippingDocuments,
            'balance' => $provider instanceof ReportsAccountBalance ? $this->balance($config, $provider) : null,
        ];
    }

    private function balance(ShippingConfiguration $config, ReportsAccountBalance $provider): ?array
    {
        return Cache::remember('shiprocket_balance:' . $config->id, 600, function () use ($provider) {
            try {
                $b = $provider->accountBalance();
                return !empty($b['ok']) ? ['amount' => (float) $b['balance'], 'currency' => (string) ($b['currency'] ?? 'INR')] : null;
            } catch (\Throwable $e) {
                return null;
            }
        });
    }

    /* ---------------------------------------------------------------------------------------- actions */

    private function requireBookable(Order $order, int $sellerId): array
    {
        $context = $this->context($order, $sellerId);
        if ($context['booking']) {
            throw new RuntimeException('shiprocket_already_booked');
        }
        if ($context['blocking']) {
            throw new RuntimeException($context['blocking'][0]);
        }
        return $context;
    }

    /**
     * Courier charge for one seller's parcel at checkout (city delivery method "Courier charges"): the cheapest
     * courier's rate for the seller's pickup pincode to the customer's pincode. Null = no usable rate (add-on off,
     * Shiprocket disabled, seller off / not set up, no pincode, route not served, Shiprocket not answering): the caller
     * then charges the city's Fixed charge. Cached 10 minutes so cart and order placement agree.
     */
    public function checkoutRate(int $sellerId, string $toPincode, int $units): ?float
    {
        try {
            if (!$this->active() || !$this->sellerEnabled($sellerId) || !preg_match('/^\d{6}$/', $toPincode)) {
                return null;
            }
            $config = $this->configFor($sellerId);
            if (!$this->configured($config)) {
                return null;
            }
            $address = $this->pickupAddress($sellerId);
            $from = (string) $address['pincode'];
            $provider = $this->provider($config);
            if (!$provider || !preg_match('/^\d{6}$/', $from)) {
                return null;
            }
            $parcel = $this->defaultParcel(collect([(object) ['quantity' => max(1, $units)]]));
            $key = 'shiprocket_checkout_rate:' . $config->id . ':' . $from . ':' . $toPincode . ':' . $parcel['weight'];
            $rate = Cache::get($key);
            if ($rate === null) {
                $quotes = $provider->quote([
                    'from_pincode' => $from, 'to_pincode' => $toPincode,
                    'weight' => $parcel['weight'], 'length' => $parcel['length'], 'breadth' => $parcel['breadth'], 'height' => $parcel['height'],
                    'cod' => false, 'declared_value' => 0,
                ]);
                $rates = array_filter(array_map(fn ($q) => isset($q['rate']) && is_numeric($q['rate']) ? (float) $q['rate'] : null, $quotes), fn ($r) => $r !== null && $r > 0);
                $rate = $rates ? min($rates) : -1; // -1: route not served (remembered, so every cart view does not ask again)
                Cache::put($key, $rate, 600);
            }
            return $rate > 0 ? (float) $rate : null;
        } catch (\Throwable $e) {
            Log::warning('Shiprocket checkout rate failed: ' . $e->getMessage());
            return null;
        }
    }

    /** Courier rates for the parcel (cheapest first). */
    public function quote(Order $order, int $sellerId, array $parcel): array
    {
        $context = $this->requireBookable($order, $sellerId);
        $parcel = self::cleanParcel($parcel, $context['parcel']);
        $provider = $this->provider($this->configFor($sellerId));
        $quotes = $provider->quote([
            'from_pincode' => (string) ($context['pickup']['pincode'] ?: $context['pickup']['address']['pincode']),
            'to_pincode' => $context['consignee']['pincode'],
            'weight' => $parcel['weight'], 'length' => $parcel['length'], 'breadth' => $parcel['breadth'], 'height' => $parcel['height'],
            'cod' => $context['cod'],
            'declared_value' => $context['value'],
        ]);
        $message = !$quotes && $provider instanceof ReportsQuoteFailure ? $provider->lastQuoteMessage() : null;
        return [
            'parcel' => $parcel,
            'quotes' => array_map(fn ($q) => array_diff_key($q, ['raw' => 1]), $quotes),
            'message' => $message ? __($message) : null,
        ];
    }

    /** Books the shipment (optionally with a chosen courier), records it, asks for the waybill and pickup. */
    public function book(Order $order, int $sellerId, array $parcel, ?string $courierId = null): array
    {
        $lock = Cache::lock('shiprocket_book:' . $order->id . ':' . $sellerId, 120);
        if (!$lock->get()) {
            throw new RuntimeException('shiprocket_booking_in_progress');
        }
        try {
            $context = $this->requireBookable($order, $sellerId);
            $parcel = self::cleanParcel($parcel, $context['parcel']);
            $config = $this->configFor($sellerId);
            $provider = $this->provider($config);
            $items = $this->items($order, $sellerId);

            $reference = ($order->orders_id ?: $order->id) . '-' . $order->id . '-S' . $sellerId;
            $result = $provider->createShipment([
                'reference' => $reference,
                'order_date' => optional($order->created_at)->format('Y-m-d H:i') ?: now()->format('Y-m-d H:i'),
                'comment' => (string) ($order->order_note ?? ''),
                'pickup_location' => self::nickname($sellerId),
                'consignee' => $context['consignee'],
                'billing' => $context['consignee'],
                'items' => $items->map(fn ($i) => [
                    'name' => trim($i->product_name . ($i->variant_name ? ' ' . $i->variant_name : '')),
                    'order_item_id' => $i->id,
                    'sku' => 'EM-' . $i->product_variant_id,
                    'units' => (int) $i->quantity,
                    'selling_price' => round((float) ($i->discounted_price > 0 ? $i->discounted_price : $i->price), 2),
                    'discount' => 0,
                    'tax' => (float) ($i->tax_percentage ?? 0),
                ])->values()->all(),
                'weight' => $parcel['weight'], 'length' => $parcel['length'], 'breadth' => $parcel['breadth'], 'height' => $parcel['height'],
                'sub_total' => $context['value'],
                'cod' => $context['cod'],
                'cod_amount' => $context['cod'] ? $context['value'] : 0,
                'shipping_charges' => 0,
                'courier_id' => $courierId,
            ]);
            if (empty($result['ok'])) {
                throw new RuntimeException((string) ($result['message'] ?? '') ?: 'shiprocket_order_was_rejected');
            }

            $record = [
                'courier_provider' => self::PROVIDER,
                'courier_config_id' => $config->id,
                'courier_order_id' => (string) $result['provider_order_id'] ?: null,
                'courier_shipment_id' => (string) $result['provider_shipment_id'],
                'courier_awb' => (string) ($result['awb'] ?? '') ?: null,
                'courier_name' => (string) ($result['courier_name'] ?? '') ?: null,
                'courier_tracking_url' => (string) ($result['tracking_url'] ?? '') ?: null,
                'courier_label_url' => (string) ($result['label_url'] ?? '') ?: null,
                'courier_status' => ShippingInterface::CREATED,
                'courier_status_text' => null,
                'courier_synced_at' => now(),
            ];
            OrderItem::whereIn('id', $items->pluck('id'))->update($record);

            $notes = [];
            // Waybill: Shiprocket assigns it on request (with the chosen courier, else its own pick).
            $autoAwb = (bool) $config->policy('auto_awb', 1);
            if ($record['courier_awb'] === null && ($autoAwb || $courierId) && method_exists($provider, 'assignWaybill')) {
                $awb = $provider->assignWaybill($record['courier_shipment_id'], $courierId ?: null);
                if (!empty($awb['ok']) && !empty($awb['awb'])) {
                    OrderItem::whereIn('id', $items->pluck('id'))->update([
                        'courier_awb' => $awb['awb'],
                        'courier_name' => (string) ($awb['courier_name'] ?? '') ?: $record['courier_name'],
                        'courier_tracking_url' => (string) ($awb['tracking_url'] ?? '') ?: $record['courier_tracking_url'],
                    ]);
                } else {
                    $notes[] = __((string) ($awb['message'] ?? '') ?: 'shiprocket_awb_was_not_assigned');
                }
            }

            $booking = $this->booking($order, $sellerId);
            if ($booking['awb'] && (bool) $config->policy('auto_pickup', 0) && method_exists($provider, 'schedulePickup')) {
                if ($provider->schedulePickup($booking['shipment_id'])) {
                    $this->setCourierStatus($booking['item_ids'], ShippingInterface::PICKUP_SCHEDULED, null);
                } else {
                    $notes[] = __('shiprocket_pickup_request_failed');
                }
            }

            $this->copyToOrderTracking($order, $sellerId);
            // Booked = being processed: Received orders move to Processed.
            app(CourierStatusService::class)->apply($order, $booking['item_ids'], ShippingInterface::CREATED);

            return ['booking' => $this->booking($order, $sellerId), 'notes' => $notes];
        } finally {
            $lock->release();
        }
    }

    public function requestWaybill(Order $order, int $sellerId): array
    {
        $booking = $this->requireBooking($order, $sellerId);
        $provider = $this->providerForBooking($booking);
        $awb = $provider && method_exists($provider, 'assignWaybill') ? $provider->assignWaybill((string) $booking['shipment_id']) : ['ok' => false];
        if (empty($awb['ok']) || empty($awb['awb'])) {
            throw new RuntimeException((string) ($awb['message'] ?? '') ?: 'shiprocket_awb_was_not_assigned');
        }
        OrderItem::whereIn('id', $booking['item_ids'])->update([
            'courier_awb' => $awb['awb'],
            'courier_name' => (string) ($awb['courier_name'] ?? '') ?: $booking['courier_name'],
            'courier_tracking_url' => (string) ($awb['tracking_url'] ?? '') ?: $booking['tracking_url'],
        ]);
        $this->copyToOrderTracking($order, $sellerId);
        return $this->booking($order, $sellerId);
    }

    public function schedulePickup(Order $order, int $sellerId): array
    {
        $booking = $this->requireBooking($order, $sellerId);
        if (!$booking['awb']) {
            throw new RuntimeException('shiprocket_awb_was_not_assigned');
        }
        $provider = $this->providerForBooking($booking);
        if (!$provider || !method_exists($provider, 'schedulePickup') || !$provider->schedulePickup((string) $booking['shipment_id'])) {
            throw new RuntimeException('shiprocket_pickup_request_failed');
        }
        if (in_array($booking['status'], [null, '', ShippingInterface::CREATED], true)) {
            $this->setCourierStatus($booking['item_ids'], ShippingInterface::PICKUP_SCHEDULED, null);
        }
        return $this->booking($order, $sellerId);
    }

    public function label(Order $order, int $sellerId): string
    {
        $booking = $this->requireBooking($order, $sellerId);
        if ($booking['label_url']) {
            return $booking['label_url'];
        }
        $provider = $this->providerForBooking($booking);
        $url = $provider instanceof PrintsShippingDocuments ? $provider->labelsUrl([(string) $booking['shipment_id']]) : null;
        if (!$url) {
            throw new RuntimeException('shiprocket_label_is_not_ready');
        }
        OrderItem::whereIn('id', $booking['item_ids'])->update(['courier_label_url' => $url]);
        return $url;
    }

    /** Cancels with Shiprocket and clears the shipment from the items (and the order's tracking when it was this one). */
    public function cancel(Order $order, int $sellerId): void
    {
        $booking = $this->requireBooking($order, $sellerId);
        if (in_array($booking['status'], [ShippingInterface::IN_TRANSIT, ShippingInterface::OUT_FOR_DELIVERY, ShippingInterface::DELIVERED], true)) {
            throw new RuntimeException('shiprocket_shipment_can_not_be_cancelled_now');
        }
        $provider = $this->providerForBooking($booking);
        if (!$provider || !method_exists($provider, 'cancelShipment') || !$provider->cancelShipment((string) ($booking['order_id'] ?: $booking['shipment_id']))) {
            throw new RuntimeException('shiprocket_cancel_failed');
        }
        $clear = array_fill_keys(['courier_provider', 'courier_config_id', 'courier_order_id', 'courier_shipment_id', 'courier_awb', 'courier_name',
            'courier_tracking_url', 'courier_label_url', 'courier_status', 'courier_status_text', 'courier_synced_at'], null);
        OrderItem::whereIn('id', $booking['item_ids'])->update($clear);

        $fresh = Order::withoutGlobalScopes()->find($order->id);
        if ($fresh && $booking['awb'] && $fresh->tracking_number === $booking['awb']) {
            $next = OrderItem::where('order_id', $order->id)->where('courier_provider', self::PROVIDER)->whereNotNull('courier_awb')->first();
            $fresh->courier_name = $next ? ($next->courier_name ?: 'Shiprocket') : null;
            $fresh->tracking_number = $next->courier_awb ?? null;
            $fresh->tracking_url = $next->courier_tracking_url ?? null;
            $fresh->save();
        }
    }

    /** Asks Shiprocket for the latest status now and applies it. */
    public function refresh(Order $order, int $sellerId): array
    {
        $booking = $this->requireBooking($order, $sellerId);
        if (!$booking['awb']) {
            throw new RuntimeException('shiprocket_awb_was_not_assigned');
        }
        $provider = $this->providerForBooking($booking);
        $update = $provider ? $provider->track((string) $booking['awb']) : [];
        if ($update) {
            app(CourierStatusService::class)->applyUpdate($update);
        } else {
            OrderItem::whereIn('id', $booking['item_ids'])->update(['courier_synced_at' => now()]);
        }
        return ['booking' => $this->booking($order, $sellerId), 'scans' => $update['scans'] ?? []];
    }

    private function requireBooking(Order $order, int $sellerId): array
    {
        $booking = $this->booking($order, $sellerId);
        if (!$booking) {
            throw new RuntimeException('shiprocket_shipment_not_found');
        }
        if (!$this->addonReady()) {
            throw new RuntimeException('shiprocket_addon_is_not_active');
        }
        return $booking;
    }

    private function providerForBooking(array $booking): ?ShippingInterface
    {
        $config = $booking['config_id'] ? ShippingConfiguration::find($booking['config_id']) : null;
        return $config ? $this->provider($config) : null;
    }

    public function setCourierStatus(array $itemIds, string $status, ?string $text): void
    {
        OrderItem::whereIn('id', $itemIds)->update(['courier_status' => $status, 'courier_status_text' => $text ? mb_substr($text, 0, 191) : null, 'courier_synced_at' => now()]);
    }

    /** The order's parcel tracking (what the customer sees) takes the first Shiprocket waybill. */
    public function copyToOrderTracking(Order $order, int $sellerId): void
    {
        $booking = $this->booking($order, $sellerId);
        $fresh = Order::withoutGlobalScopes()->find($order->id);
        if (!$booking || !$booking['awb'] || !$fresh) {
            return;
        }
        if ($fresh->tracking_number && $fresh->tracking_number !== $booking['awb']) {
            return; // another seller's shipment already fills it
        }
        $changed = $fresh->tracking_number !== $booking['awb'];
        $fresh->courier_name = $booking['courier_name'] ? 'Shiprocket (' . $booking['courier_name'] . ')' : 'Shiprocket';
        $fresh->tracking_number = $booking['awb'];
        $fresh->tracking_url = $booking['tracking_url'];
        $fresh->save();
        if ($changed) {
            try {
                \App\Helpers\CommonHelper::sendParcelTrackingNotification($fresh);
            } catch (\Throwable $e) {
                Log::warning('[Shiprocket] tracking notification: ' . $e->getMessage());
            }
        }
    }
}
