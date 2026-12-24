<?php

namespace App\Services;

use App\Models\DeliveryBoy;
use App\Models\Order;
use App\Models\OrderStatusList;
use App\Models\Seller;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Suggested order groups: unassigned home-delivery orders for the same delivery date and slot, with no limit on
 * their number. Stores that use the admin's delivery boys are grouped together; orders of a store with its own
 * delivery boys are grouped only on that store's page. Cities stay apart. Nothing is stored: the groups are worked out on every request, and
 * an order leaves them as soon as it has a delivery boy. Assigning uses the normal orders/assign_delivery_boy
 * call, once per order.
 */
class OrderGroupingService
{
    /**
     * A seller using the admin's delivery boys gets the admin's groups, cut down to the orders holding its own
     * items; a seller with its own gets groups of its own orders. Another store's customers and addresses are
     * never sent to a seller.
     *
     * @param int|null $sellerId set for the seller panel
     */
    public static function groups(?int $sellerId = null): array
    {
        // Order's own scopes apply: current module, the admin's zones, not deleted.
        $base = fn() => Order::query()
            ->where('order_type', 'doorstep')
            // External parcel tracking and a delivery boy are alternatives.
            ->where(fn($q) => $q->whereNull('courier_name')->orWhere('courier_name', ''))
            ->where(fn($q) => $q->whereNull('tracking_number')->orWhere('tracking_number', ''))
            ->where(fn($q) => $q->whereNull('tracking_url')->orWhere('tracking_url', ''));
        // Plain rows: model attribute reads made the visiting-order loop of a large group take seconds.
        $columns = ['id', 'module_id', 'address', 'address_id', 'latitude', 'longitude', 'delivery_time', 'slot_type', 'final_total', 'active_status', 'created_at'];

        $orders = $base()
            ->whereIn('active_status', [OrderStatusList::$received, OrderStatusList::$processed, OrderStatusList::$shipped])
            ->where(fn($q) => $q->whereNull('delivery_boy_id')->orWhere('delivery_boy_id', 0))
            ->orderBy('id')->toBase()->get($columns);

        if ($orders->isEmpty()) {
            return [];
        }

        [$buckets, $sellersOf, $sellers] = self::bucket($orders, $sellerId);

        // A single order is no group, unless it is what is left of one: others of its date and slot already have a
        // delivery boy (a group can be split between several).
        $single = array_filter($buckets, fn($members) => count($members) === 1);
        $split = [];
        if ($single) {
            $left = collect($single)->map(fn($members) => $members[0]);
            $slots = $left->map(fn($o) => self::chosenSlot($o))->filter()->unique()->values();
            $days = $left->reject(fn($o) => self::chosenSlot($o))->map(fn($o) => substr((string) $o->created_at, 0, 10))->unique()->values();
            $assigned = $base()
                ->whereIn('active_status', [OrderStatusList::$received, OrderStatusList::$processed, OrderStatusList::$shipped,
                    OrderStatusList::$outForDelivery, OrderStatusList::$delivered])
                ->where('delivery_boy_id', '>', 0)
                ->where(function ($q) use ($slots, $days) {
                    $q->whereIn('delivery_time', $slots->all());
                    if ($days->isNotEmpty()) {
                        $q->orWhere(fn($q) => $q->where(fn($q) => $q->whereNull('delivery_time')->orWhereIn('delivery_time', ['', 'N/A']))
                            ->whereIn(DB::raw('DATE(created_at)'), $days->all()));
                    }
                })
                ->toBase()->get($columns);
            if ($assigned->isNotEmpty()) {
                $split = self::bucket($assigned, $sellerId)[0];
            }
        }

        $groups = [];
        foreach ($buckets as $key => $members) {
            if (!$members || (count($members) < 2 && empty($split[$key]))) {
                continue;
            }
            $storeIds = collect($members)->flatMap(fn($o) => $sellersOf[$o->id])->unique();
            // A seller sees its own name only, also on an order shared with another store.
            if ($sellerId) {
                $storeIds = collect([$sellerId]);
            }
            $name = fn($id) => $sellers[$id]->store_name ?? $sellers[$id]->name ?? null;
            $members = self::visitingOrder($sellers[$storeIds->first()] ?? null, $members);
            $slot = self::slotOf($members[0]);
            $groups[] = [
                'key' => md5($key),
                'date' => preg_match('/^(\d{2})-(\d{2})-(\d{4})/', (string) $slot, $d) ? $d[3] . $d[2] . $d[1] : '',
                'stores' => $storeIds->map($name)->filter()->values(),
                'delivery_time' => $slot,
                'total' => round((float) array_sum(array_map(fn($o) => $o->final_total, $members)), 2),
                'orders' => array_map(fn($o) => [
                    'id' => $o->id,
                    'store' => $sellerId ? '' : collect($sellersOf[$o->id])->map($name)->filter()->join(', '),
                    'address' => $o->address,
                    'total' => round((float) $o->final_total, 2),
                ], $members),
                'address_ids' => array_values(array_filter(array_map(fn($o) => (int) $o->address_id, $members))),
            ];
        }

        // Latest delivery date first.
        return collect($groups)->sortByDesc('date')->values()->all();
    }

    /** The delivery slot the customer chose; '' for quick delivery, which is stored empty or as "N/A". */
    private static function chosenSlot(object $order): string
    {
        return $order->delivery_time === 'N/A' ? '' : (string) $order->delivery_time;
    }

    /** Orders without a chosen slot go by the day they were placed. */
    private static function slotOf(object $order): string
    {
        return self::chosenSlot($order) ?: date('d-m-Y', strtotime((string) $order->created_at));
    }

    /**
     * Orders by city, slot type and date / slot, with the seller of $sellerId seeing only buckets holding its own
     * orders. Returns [bucket key => orders, order id => seller ids, sellers by id].
     */
    private static function bucket(Collection $orders, ?int $sellerId): array
    {
        $sellersOf = DB::table('order_items')->whereIn('order_id', $orders->pluck('id'))
            ->get(['order_id', 'seller_id'])->groupBy('order_id')
            ->map(fn($rows) => $rows->pluck('seller_id')->unique()->sort()->values()->all());
        $sellers = Seller::whereIn('id', $sellersOf->flatten()->unique())->get()->keyBy('id');
        $cities = DB::table('user_addresses')->whereIn('id', $orders->pluck('address_id')->filter()->unique())->pluck('city_id', 'id');

        // Asked once per store, not once per order.
        $ownFleetSellers = $sellers->filter->usesOwnFleet();

        $buckets = [];
        foreach ($orders as $order) {
            $ids = $sellersOf[$order->id] ?? [];
            if (!$ids || ($sellerId && !in_array($sellerId, $ids))) {
                continue;
            }
            $ownFleet = collect($ids)->contains(fn($id) => $ownFleetSellers->has($id));
            // A store with its own delivery boys assigns them itself: its orders (shared ones too) are left out of
            // the admin's groups and of other stores' groups, and are grouped only on its own page.
            if ($ownFleet && !($sellerId && $ownFleetSellers->has($sellerId))) {
                continue;
            }
            $key = ($ownFleet ? 'own' : 'pool') . '|' . ($cities[$order->address_id] ?? 0) . '|' . $order->slot_type . '|' . self::slotOf($order);
            $buckets[$key][] = $order;
        }

        return [$buckets, $sellersOf, $sellers];
    }

    /**
     * Delivery boys who may take a group, by the same rules as orders/assign_delivery_boy: active, of the
     * caller's fleet (a seller's own, else the admin's pool), and for the pool serving the orders' cities.
     */
    public static function riders(?Seller $seller, array $addressIds): array
    {
        $own = $seller && $seller->usesOwnFleet();
        $cityIds = DB::table('user_addresses')->whereIn('id', $addressIds)->pluck('city_id')->filter()->unique()->values();

        $query = DeliveryBoy::query()->where('status', DeliveryBoy::$statusActive)
            ->when($own, fn($q) => $q->where('seller_id', $seller->id), fn($q) => $q->whereNull('seller_id'));
        if (!$own) {
            foreach ($cityIds as $cityId) {
                $query->servingCity($cityId);
            }
        }

        return $query->orderBy('name')->get(['id', 'name'])->map(fn($r) => ['id' => $r->id, 'name' => $r->name])->all();
    }

    /** Nearest next stop, starting at the store; orders without a map location come last. */
    private static function visitingOrder(?Seller $store, array $orders): array
    {
        $located = array_filter($orders, fn($o) => (float) $o->latitude && (float) $o->longitude);
        $unlocated = array_values(array_diff_key($orders, $located));
        if (!$located) {
            return $unlocated;
        }
        $from = $store && (float) $store->latitude && (float) $store->longitude ? $store : reset($located);
        $sorted = [];
        while ($located) {
            $next = null;
            $nearest = INF;
            foreach ($located as $i => $order) {
                $metres = self::metres($from, $order);
                if ($metres < $nearest) {
                    [$next, $nearest] = [$i, $metres];
                }
            }
            $sorted[] = $from = $located[$next];
            unset($located[$next]);
        }

        return array_merge($sorted, $unlocated);
    }

    private static function metres(object $a, object $b): float
    {
        $lat1 = deg2rad((float) $a->latitude);
        $lat2 = deg2rad((float) $b->latitude);
        $h = sin(($lat2 - $lat1) / 2) ** 2
            + cos($lat1) * cos($lat2) * sin(deg2rad((float) $b->longitude - (float) $a->longitude) / 2) ** 2;

        return 6371000 * 2 * atan2(sqrt($h), sqrt(1 - $h));
    }
}
