<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class LiveTracking extends Model
{
    use HasFactory; // Define the table name if it's not the default plural form
    protected $table = 'live_tracking';

    // Define the fillable attributes to allow mass assignment
    protected $fillable = [
        'order_id',
        'latitude',
        'longitude',
        'tracked_at',
    ];

    // Specify the type of the columns
    protected $casts = [
        'latitude' => 'float',
        'longitude' => 'float',
        'tracked_at' => 'datetime',
    ];

    /**
     * The one write path for a rider's position on an order - update_location saves it here, so
     * live_tracking, the rider's own position and the driver_location push always carry the same
     * latest value.
     */
    public static function record(Order $order, DeliveryBoy $driver, $latitude, $longitude): self
    {
        $tracking = static::updateOrCreate(
            ['order_id' => $order->id],
            ['latitude' => $latitude, 'longitude' => $longitude]
        );
        $tracking->touch(); // updated_at is the "tracked at" time even when the coordinates repeat

        $driver->current_latitude = $latitude;
        $driver->current_longitude = $longitude;
        $driver->location_updated_at = $tracking->updated_at;
        $driver->save();

        try {
            broadcast(new \App\Events\DriverLocationUpdated($order->id, (float) $latitude, (float) $longitude));
        } catch (\Throwable $e) {
            // Every location ping of every order out for delivery lands here, so a broken Pusher /
            // Reverb setup would write the same line many times a second. Log it once per 5 minutes.
            if (\Illuminate\Support\Facades\Cache::add('driver_location_broadcast_failed_logged', 1, now()->addMinutes(5))) {
                \Illuminate\Support\Facades\Log::error('DriverLocationUpdated broadcast failed (repeats suppressed for 5 minutes): ' . $e->getMessage());
            }
        }

        return $tracking;
    }

    /** Most orders that get a driver_location push per ping: the ones nearest the rider. */
    private const PUSH_LIMIT = 20;

    /**
     * The same write as record() for all of a rider's open orders, in a fixed number of queries (one save and
     * one push per order took over 20 seconds with a thousand open orders). The rider's own position is saved
     * by the caller. $orders need id, latitude and longitude.
     */
    public static function recordMany(\Illuminate\Support\Collection $orders, $latitude, $longitude): void
    {
        if ($orders->isEmpty()) {
            return;
        }
        $ids = $orders->pluck('id');
        $now = now();
        $have = static::whereIn('order_id', $ids)->pluck('order_id')->flip();
        if ($have->isNotEmpty()) {
            static::whereIn('order_id', $have->keys())->update(['latitude' => $latitude, 'longitude' => $longitude, 'updated_at' => $now]);
        }
        $new = $ids->reject(fn($id) => $have->has($id))->map(fn($id) => [
            'order_id' => $id, 'latitude' => $latitude, 'longitude' => $longitude, 'created_at' => $now, 'updated_at' => $now,
        ]);
        foreach ($new->chunk(500) as $rows) {
            static::insert($rows->values()->all());
        }

        // Straight-line comparison is enough to pick who is watching the rider come closer.
        $near = $orders->sortBy(fn($o) => (((float) $o->latitude - (float) $latitude) ** 2)
            + (((float) $o->longitude - (float) $longitude) ** 2))->take(self::PUSH_LIMIT);
        try {
            foreach ($near as $order) {
                broadcast(new \App\Events\DriverLocationUpdated($order->id, (float) $latitude, (float) $longitude));
            }
        } catch (\Throwable $e) {
            // A broken Pusher / Reverb setup: one line per 5 minutes, and no further tries for this ping.
            if (\Illuminate\Support\Facades\Cache::add('driver_location_broadcast_failed_logged', 1, now()->addMinutes(5))) {
                \Illuminate\Support\Facades\Log::error('DriverLocationUpdated broadcast failed (repeats suppressed for 5 minutes): ' . $e->getMessage());
            }
        }
    }

    /**
     * Latest known rider position for an order: the live_tracking row, or the assigned rider's
     * own position when that is newer (e.g. only update_location has been sent lately).
     * Returns an unsaved/in-memory row; null when nothing is known.
     */
    public static function freshestFor(?Order $order): ?self
    {
        if (!$order) {
            return null;
        }
        $tracking = static::where('order_id', $order->id)->orderBy('id', 'desc')->first();

        $driver = $order->delivery_boy_id ? DeliveryBoy::find($order->delivery_boy_id) : null;
        if (!$driver || $driver->current_latitude === null || $driver->current_longitude === null || !$driver->location_updated_at) {
            return $tracking;
        }
        if ($tracking && $tracking->updated_at && $driver->location_updated_at->lessThanOrEqualTo($tracking->updated_at)) {
            return $tracking;
        }

        $fresh = $tracking ?: new static(['order_id' => $order->id]);
        $fresh->latitude = $driver->current_latitude;
        $fresh->longitude = $driver->current_longitude;
        $fresh->updated_at = $driver->location_updated_at;
        return $fresh;
    }

    /**
     * Reply of customer/live_tracking_route and delivery_boy/live_tracking_route: rider position, destination,
     * road path and time. Null when no rider position is known.
     *
     * A rider out with several orders delivers them one after another (App\Services\RiderRouteService), so the
     * time counts the deliveries before this one. The customer gets only their number: no road and no point of
     * anyone else, and no road to their own address until they are next. The rider also gets every stop.
     */
    public static function routePayload(Order $order, bool $forRider = false): ?array
    {
        $tracking = static::freshestFor($order);
        if (!$tracking) {
            return null;
        }
        $lat = (float) $tracking->latitude;
        $lng = (float) $tracking->longitude;

        $routes = app(\App\Services\RiderRouteService::class);
        $stops = $order->delivery_boy_id ? $routes->stops((int) $order->delivery_boy_id, $lat, $lng) : [];
        $position = array_search((int) $order->id, array_column($stops, 'order_id'), true);
        $before = $position === false ? 0 : $position;
        $legs = $position === false ? [] : $routes->legs($lat, $lng, $stops, $forRider ? null : $position + 1);

        if ($before === 0) {
            $route = $legs[0]['route'] ?? \App\Helpers\CommonHelper::getRoutePath($lat, $lng, $order->latitude, $order->longitude);
        } else {
            // Same keys as a road path, so apps already showing `duration` show the right time.
            $route = ['is_road_path' => false, 'distance' => $legs[$position]['distance'],
                'duration' => $legs[$position]['duration'], 'coordinates' => []];
        }
        $minutes = fn(int $seconds) => $seconds > 0 ? max(1, (int) round($seconds / 60)) : null;

        $payload = [
            'driver' => ['latitude' => $tracking->latitude, 'longitude' => $tracking->longitude, 'tracked_at' => $tracking->updated_at],
            'destination' => ['latitude' => (float) $order->latitude, 'longitude' => (float) $order->longitude],
            'route' => $route,
            'stops_before_you' => $before,
            'eta_minutes' => $minutes((int) $route['duration']),
        ];
        if ($forRider) {
            // Only the next stops, the first order of each further place on the road, and the opened order are sent:
            // the map cannot draw hundreds.
            $payload['stops_total'] = count($stops);
            $shown = array_values(array_filter($legs, fn(array $leg, int $i) => $i < \App\Services\RiderRouteService::ROAD_LEGS
                || $leg['new_place'] || $i === $position, ARRAY_FILTER_USE_BOTH));
            $payload['stops'] = array_map(fn(array $leg) => [
                'sequence' => $leg['sequence'],
                'order_id' => $leg['order_id'],
                'latitude' => $leg['latitude'],
                'longitude' => $leg['longitude'],
                'eta_minutes' => $minutes($leg['duration']),
                'coordinates' => $leg['route']['coordinates'],
            ], $shown);
        }

        return $payload;
    }

    /**
     * Define the relationship to the Order model
     * Assuming LiveTracking is related to an Order
     */
    public function order()
    {
        return $this->belongsTo(Order::class);
    }
}