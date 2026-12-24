<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * The rider's new position on one order, sent at once (a queued position would be stale).
 * Channel private-order-tracking.{order id}, event driver_location (routes/channels.php: that order's customer
 * and rider).
 */
class DriverLocationUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(public int $orderId, public float $latitude, public float $longitude)
    {
    }

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel('order-tracking.' . $this->orderId);
    }

    public function broadcastAs(): string
    {
        return 'driver_location';
    }

    public function broadcastWith(): array
    {
        return ['order_id' => $this->orderId, 'latitude' => $this->latitude, 'longitude' => $this->longitude,
            'tracked_at' => now()->toIso8601String()];
    }
}
