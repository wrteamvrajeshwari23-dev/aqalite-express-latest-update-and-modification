<?php

namespace App\Services\Uber;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatusList;
use App\Models\Seller;
use App\Models\Setting;
use App\Models\UberDelivery;
use App\Services\Shipping\CourierStatusService;
use App\Services\Shipping\ShippingInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/** Books an Uber courier for one seller's items of an order and keeps the order in step with it. */
class UberDirectService
{
    public const STATUS_MAP = [
        'pending' => ShippingInterface::CREATED,
        'pickup' => ShippingInterface::PICKUP_SCHEDULED,
        'pickup_complete' => ShippingInterface::IN_TRANSIT,
        'dropoff' => ShippingInterface::OUT_FOR_DELIVERY,
        'delivered' => ShippingInterface::DELIVERED,
        'canceled' => ShippingInterface::CANCELLED,
        'returned' => ShippingInterface::RTO,
    ];

    /** Progress order, so a late or repeated webhook never moves a delivery backwards. */
    private const RANK = ['pending' => 0, 'pickup' => 1, 'pickup_complete' => 2, 'dropoff' => 3, 'delivered' => 4, 'canceled' => 4, 'returned' => 5];

    public function __construct(private UberDirectClient $client, private CourierStatusService $orderStatus) {}

    private function items(Order $order, int $sellerId)
    {
        return OrderItem::where('order_id', $order->id)->where('seller_id', $sellerId)
            ->whereNotIn('active_status', [1, OrderStatusList::$cancelled, OrderStatusList::$returned])->get();
    }

    public static function phone(string $number): string
    {
        $code = '+' . preg_replace('/\D/', '', UberDirectClient::setting('dial_code') ?: '44');
        $plus = str_starts_with(trim($number), '+');
        $digits = preg_replace('/\D/', '', $number);
        if ($digits === '') {
            throw new RuntimeException('A phone number is missing.');
        }
        return $plus ? '+' . $digits : $code . ltrim($digits, '0');
    }

    private function address(string $street, string $city, string $state, string $zip): string
    {
        return json_encode([
            'street_address' => [$street],
            'city' => $city,
            'state' => $state,
            'zip_code' => $zip,
            'country' => UberDirectClient::setting('country') ?: 'GB',
        ], JSON_UNESCAPED_UNICODE);
    }

    /** The delivery charge at checkout follows Uber's quote (on unless switched off on the Uber settings screen). */
    public static function chargesAtCheckout(): bool
    {
        return UberDirectClient::mode() !== 'disabled' && Setting::get_value('uber_checkout_charge') !== '0';
    }

    /**
     * Uber's fee from a seller's store to one of the signed-in customer's saved addresses, or null when Uber cannot
     * quote it (the city's own charge applies then). The app only sends coordinates, so the address is matched on them.
     * Kept for 15 minutes (a quote's lifetime) so the cart and place_order see the same price.
     */
    public function checkoutRate(int $sellerId, float $latitude, float $longitude): ?float
    {
        $userId = auth('api-customers')->id();
        if (!$userId || !$this->client->enabled() || !self::chargesAtCheckout()) {
            return null;
        }
        $drop = DB::table('user_addresses')->where('user_id', $userId)
            // Coordinates are stored as text: compare them as numbers, not strings.
            ->whereRaw('ABS(CAST(latitude AS DECIMAL(11,7)) - ?) <= 0.0001', [$latitude])
            ->whereRaw('ABS(CAST(longitude AS DECIMAL(11,7)) - ?) <= 0.0001', [$longitude])
            ->orderByDesc('id')->first();
        if (!$drop) {
            return null;
        }
        $key = 'uber_checkout:' . $sellerId . ':' . md5(json_encode([$drop->id, $drop->address, $drop->pincode, $drop->latitude, $drop->longitude]));
        $cached = Cache::get($key);
        if ($cached !== null) {
            return $cached === false ? null : (float) $cached;
        }
        try {
            $body = $this->route(Seller::withoutGlobalScopes()->findOrFail($sellerId), $drop);
            $quote = $this->client->quote($body);
            if (!isset($quote['fee'])) {
                throw new RuntimeException('Uber returned no fee.');
            }
            $rate = round($quote['fee'] / 100, 2);
            Cache::put($key, $rate, now()->addMinutes(15));
            return $rate;
        } catch (\Throwable $e) {
            Log::warning('Uber checkout quote failed: ' . $e->getMessage(), ['seller' => $sellerId]);
            Cache::put($key, false, now()->addMinute()); // do not ask again on every cart view
            return null;
        }
    }

    /** Addresses and coordinates of a store-to-customer trip. */
    private function route(Seller $seller, object $drop): array
    {
        $pickup = DB::table('seller_pickup_addresses')->where('seller_id', $seller->id)->first();
        $city = $seller->city_id ? DB::table('cities')->where('id', $seller->city_id)->first(['name', 'state']) : null;
        $body = [
            'pickup_address' => $this->address(
                (string) ($pickup->address ?? '') ?: (string) ($seller->street ?: $seller->formatted_address),
                (string) ($pickup->city ?? '') ?: (string) ($city->name ?? ''),
                (string) ($pickup->state ?? '') ?: (string) ($seller->state ?: ($city->state ?? '')),
                (string) ($pickup->pincode ?? '')
            ),
            'dropoff_address' => $this->address(
                trim(implode(', ', array_filter([$drop->house_no ?? null, $drop->address, $drop->area ?? null]))),
                (string) $drop->city, (string) $drop->state, (string) $drop->pincode
            ),
        ];
        foreach (['pickup' => $seller, 'dropoff' => $drop] as $side => $place) {
            if (is_numeric($place->latitude) && is_numeric($place->longitude) && (float) $place->latitude != 0) {
                $body[$side . '_latitude'] = (float) $place->latitude;
                $body[$side . '_longitude'] = (float) $place->longitude;
            }
        }
        return $body;
    }

    /** Request fields shared by the quote and the delivery, or the reason this order cannot go by Uber. */
    private function shipment(Order $order, int $sellerId): array
    {
        if (!$this->client->enabled()) {
            throw new RuntimeException('Uber Direct is turned off.');
        }
        if ($order->order_type === 'selfpickup') {
            throw new RuntimeException('Self pickup orders are not delivered.');
        }
        if (strtoupper((string) $order->payment_method) === 'COD') {
            throw new RuntimeException('Uber couriers do not collect cash. Cash on delivery orders need your own delivery partner.');
        }
        if ((int) $order->delivery_boy_id > 0) {
            throw new RuntimeException('A delivery partner is already assigned to this order.');
        }
        if (in_array((int) $order->active_status, [1, 6, OrderStatusList::$cancelled, OrderStatusList::$returned], true)) {
            throw new RuntimeException('This order cannot be dispatched in its current status.');
        }
        if ($this->items($order, $sellerId)->isEmpty()) {
            throw new RuntimeException('No items to deliver for this seller.');
        }

        $seller = Seller::withoutGlobalScopes()->findOrFail($sellerId);
        $pickup = DB::table('seller_pickup_addresses')->where('seller_id', $sellerId)->first();
        $drop = $order->address_id ? DB::table('user_addresses')->where('id', $order->address_id)->first() : null;
        $user = DB::table('users')->where('id', $order->user_id)->first(['name', 'mobile']);
        if (!$drop) {
            throw new RuntimeException('The delivery address of this order no longer exists.');
        }

        $body = $this->route($seller, $drop) + [
            'pickup_name' => (string) ($seller->store_name ?: $seller->name),
            'pickup_phone_number' => self::phone((string) (($pickup->phone ?? '') ?: $seller->mobile)),
            'dropoff_name' => (string) (($drop->name ?? '') ?: ($user->name ?? 'Customer')),
            'dropoff_phone_number' => self::phone((string) (($drop->mobile ?? '') ?: ($order->mobile ?: ($user->mobile ?? '')))),
        ];
        return $body;
    }

    public function quote(Order $order, int $sellerId): array
    {
        $body = $this->shipment($order, $sellerId);
        $quote = $this->client->quote(array_intersect_key($body, array_flip([
            'pickup_address', 'dropoff_address', 'pickup_latitude', 'pickup_longitude',
            'dropoff_latitude', 'dropoff_longitude', 'pickup_phone_number', 'dropoff_phone_number',
        ])));

        return array_intersect_key($quote, array_flip(['id', 'fee', 'currency', 'expires', 'dropoff_eta', 'duration', 'pickup_duration']));
    }

    public function dispatch(Order $order, int $sellerId, ?string $quoteId = null): UberDelivery
    {
        return Cache::lock('uber_dispatch:' . $order->id . ':' . $sellerId, 60)->block(5, function () use ($order, $sellerId, $quoteId) {
            $existing = UberDelivery::where('order_id', $order->id)->where('seller_id', $sellerId)
                ->whereNotIn('status', ['canceled', 'returned'])->first();
            if ($existing) {
                throw new RuntimeException('An Uber delivery is already booked for this order.');
            }

            $body = $this->shipment($order, $sellerId);
            $attempt = UberDelivery::where('order_id', $order->id)->where('seller_id', $sellerId)->count() + 1;
            $body['manifest_items'] = $this->items($order, $sellerId)->map(fn ($i) => [
                'name' => (string) ($i->product_name ?: 'Item'),
                'quantity' => max(1, (int) $i->quantity),
            ])->values()->all();
            $body['external_id'] = $order->id . '-' . $sellerId;
            $body['idempotency_key'] = 'order-' . $order->id . '-s' . $sellerId . '-' . $attempt;
            if ($quoteId) {
                $body['quote_id'] = $quoteId;
            }
            if (filter_var(UberDirectClient::setting('robo_courier'), FILTER_VALIDATE_BOOLEAN)) {
                $body['test_specifications'] = ['robo_courier_specification' => ['mode' => 'auto']];
            }

            $result = $this->client->createDelivery($body);
            if (empty($result['id'])) {
                throw new RuntimeException('Uber did not return a delivery.');
            }
            $delivery = UberDelivery::create([
                'order_id' => $order->id,
                'seller_id' => $sellerId,
                'delivery_id' => $result['id'],
                'status' => $result['status'] ?? 'pending',
                'fee' => $result['fee'] ?? null,
                'currency' => $result['currency'] ?? null,
                'tracking_url' => $result['tracking_url'] ?? null,
            ]);
            $this->showTracking($order, $delivery);
            return $delivery;
        });
    }

    public function cancel(UberDelivery $delivery): UberDelivery
    {
        $this->client->cancelDelivery($delivery->delivery_id);
        $this->apply($delivery, ['status' => 'canceled']);
        return $delivery->refresh();
    }

    public function refresh(UberDelivery $delivery): UberDelivery
    {
        $this->apply($delivery, $this->client->getDelivery($delivery->delivery_id));
        return $delivery->refresh();
    }

    /** $data: an Uber delivery object (API response or webhook "data"). */
    public function apply(UberDelivery $delivery, array $data): void
    {
        $status = (string) ($data['status'] ?? '');
        $changes = [];
        if (!empty($data['courier'])) {
            $changes['courier'] = array_intersect_key($data['courier'], array_flip(['name', 'phone_number', 'vehicle_type', 'location', 'img_href']));
        }
        if (!empty($data['tracking_url'])) {
            $changes['tracking_url'] = $data['tracking_url'];
        }
        $forward = isset(self::RANK[$status]) && self::RANK[$status] > (self::RANK[$delivery->status] ?? -1);
        if ($forward) {
            $changes['status'] = $status;
        }
        if ($changes) {
            $delivery->update($changes);
        }
        if (!$forward) {
            return;
        }

        $order = Order::withoutGlobalScopes()->find($delivery->order_id);
        if (!$order) {
            return;
        }
        if (in_array($status, ['canceled', 'returned'], true)) {
            $this->clearTracking($order, $delivery);
            return;
        }
        $items = $this->items($order, (int) $delivery->seller_id);
        $this->orderStatus->apply($order, $items->pluck('id')->all(), self::STATUS_MAP[$status]);
    }

    /** The order's parcel tracking is what the customer app already shows. It holds one link: single-seller orders only. */
    private function showTracking(Order $order, UberDelivery $delivery): void
    {
        if (OrderItem::where('order_id', $order->id)->distinct()->count('seller_id') !== 1) {
            return;
        }
        DB::table('orders')->where('id', $order->id)->update([
            'courier_name' => 'Uber Direct',
            'tracking_number' => $delivery->delivery_id,
            'tracking_url' => $delivery->tracking_url,
        ]);
    }

    private function clearTracking(Order $order, UberDelivery $delivery): void
    {
        DB::table('orders')->where('id', $order->id)->where('tracking_number', $delivery->delivery_id)
            ->update(['courier_name' => null, 'tracking_number' => null, 'tracking_url' => null]);
    }
}
