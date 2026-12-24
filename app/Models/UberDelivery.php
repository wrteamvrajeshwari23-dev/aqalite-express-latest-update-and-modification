<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UberDelivery extends Model
{
    public const FINISHED = ['delivered', 'canceled', 'returned'];

    protected $table = 'uber_deliveries';

    protected $guarded = ['id'];

    protected $casts = ['courier' => 'array', 'fee' => 'integer'];

    /** A courier is (still) booked for this order: our own delivery boys must not be assigned. */
    public static function activeFor(int $orderId): bool
    {
        try {
            return static::where('order_id', $orderId)->whereNotIn('status', ['canceled', 'returned'])->exists();
        } catch (\Illuminate\Database\QueryException $e) {
            return false; // migration not run yet
        }
    }
}
