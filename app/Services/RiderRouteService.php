<?php

namespace App\Services;

use App\Helpers\CommonHelper;
use App\Models\Order;
use App\Models\OrderStatusList;
use Illuminate\Support\Facades\Cache;

/**
 * The stops of a rider who is out with several orders: a suggested visiting order (shortest way from where the
 * rider is now) and the travel time to each. Only a suggestion, worked out again on every request, so a rider
 * who goes another way just gets a new one. Time spent at a stop is not counted.
 */
class RiderRouteService
{
    /** Up to this many stops every visiting order is compared; above it, nearest next stop. */
    private const EXACT_LIMIT = 7;
    /** Legs that get a road from the router and are drawn; later ones are straight-line estimates. */
    public const ROAD_LEGS = 10;
    /** Speed assumed for a leg the router gives no road for. */
    private const FALLBACK_KMH = 25;

    /** The rider's out-for-delivery orders that have a delivery point, in the suggested order. */
    public function stops(int $deliveryBoyId, float $lat, float $lng): array
    {
        $orders = Order::withoutGlobalScopes()->whereNull('deleted_at')
            ->where('delivery_boy_id', $deliveryBoyId)
            ->where('active_status', OrderStatusList::$outForDelivery)
            ->orderBy('id')->get(['id', 'latitude', 'longitude']);

        $stops = [];
        foreach ($orders as $order) {
            if ((float) $order->latitude && (float) $order->longitude) {
                $stops[] = ['order_id' => (int) $order->id, 'latitude' => (float) $order->latitude, 'longitude' => (float) $order->longitude];
            }
        }

        return $this->sort([$lat, $lng], $stops);
    }

    /**
     * Road legs along the stops, from the rider to the first, then stop to stop, up to $count stops.
     * Each: the stop, its path, the metres / seconds from the rider to it and whether it is a new place on the
     * drawn road. Only the first ROAD_LEGS places ask the router (orders for the same place are one): a rider with
     * hundreds of open orders used to make one router call per order on every refresh.
     */
    public function legs(float $lat, float $lng, array $stops, ?int $count = null): array
    {
        $from = [$lat, $lng];
        $distance = $duration = 0;
        $legs = [];
        $places = 0;
        foreach (array_slice($stops, 0, $count) as $i => $stop) {
            $to = [$stop['latitude'], $stop['longitude']];
            // Stop-to-stop roads do not move, unlike the leg from the rider: keep them for an hour.
            $newPlace = $i === 0 || $this->place($from) !== $this->place($to);
            $drawn = $newPlace && $places < self::ROAD_LEGS;
            $places += (int) $drawn;
            $path = match (true) {
                $i === 0 => CommonHelper::getRoutePath(...$from, ...$to),
                !$newPlace => ['is_road_path' => true, 'distance' => 0, 'duration' => 0, 'coordinates' => []],
                $drawn => $this->fixedPath($from, $to),
                default => ['is_road_path' => false, 'distance' => 0, 'duration' => 0, 'coordinates' => []],
            };
            $metres = $path['is_road_path'] ? $path['distance'] : (int) round($this->metres($from, $to));
            $distance += $metres;
            $duration += $path['is_road_path'] ? $path['duration'] : (int) round($metres / (self::FALLBACK_KMH / 3.6));
            $legs[] = $stop + ['sequence' => $i + 1, 'distance' => $distance, 'duration' => $duration, 'route' => $path, 'new_place' => $drawn];
            $from = $to;
        }

        return $legs;
    }

    /** Delivery points closer than about 10 metres are one place. */
    public function place(array $point): string
    {
        return round((float) $point[0], 4) . ',' . round((float) $point[1], 4);
    }

    private function fixedPath(array $from, array $to): array
    {
        $key = 'rider_leg_' . implode('_', array_map(fn($v) => round($v, 5), [...$from, ...$to]));
        if ($path = Cache::get($key)) {
            return $path;
        }
        $path = CommonHelper::getRoutePath(...$from, ...$to);
        if ($path['is_road_path']) {
            Cache::put($key, $path, 3600);
        }

        return $path;
    }

    private function sort(array $start, array $stops): array
    {
        if (count($stops) < 2) {
            return $stops;
        }
        $point = fn(array $s) => [$s['latitude'], $s['longitude']];

        if (count($stops) > self::EXACT_LIMIT) {
            $sorted = [];
            $from = $start;
            while ($stops) {
                $near = null;
                $nearest = INF;
                foreach ($stops as $i => $s) {
                    $metres = $this->metres($from, $point($s));
                    if ($metres < $nearest) {
                        [$near, $nearest] = [$i, $metres];
                    }
                }
                $from = $point($stops[$near]);
                $sorted[] = $stops[$near];
                unset($stops[$near]);
            }

            return $sorted;
        }

        $best = [];
        $bestLength = INF;
        $walk = function (array $from, array $left, array $done, float $length) use (&$walk, &$best, &$bestLength, $point) {
            if ($length >= $bestLength) {
                return;
            }
            if (!$left) {
                [$best, $bestLength] = [$done, $length];
                return;
            }
            foreach ($left as $i => $s) {
                $rest = $left;
                unset($rest[$i]);
                $walk($point($s), $rest, [...$done, $s], $length + $this->metres($from, $point($s)));
            }
        };
        $walk($start, $stops, [], 0.0);

        return $best;
    }

    /** Straight-line metres, used only to compare visiting orders and when the router gives no road. */
    private function metres(array $a, array $b): float
    {
        $dLat = deg2rad($b[0] - $a[0]);
        $dLng = deg2rad($b[1] - $a[1]);
        $h = sin($dLat / 2) ** 2 + cos(deg2rad($a[0])) * cos(deg2rad($b[0])) * sin($dLng / 2) ** 2;

        return 6371000 * 2 * atan2(sqrt($h), sqrt(1 - $h));
    }
}
