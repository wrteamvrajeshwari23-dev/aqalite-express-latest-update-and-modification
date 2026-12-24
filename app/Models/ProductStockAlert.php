<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A customer's alert on one product variant (Customers > Stock Alerts):
 *   back_in_stock - "Notify me" on an out-of-stock variant; sent once when it is available again.
 *   price_drop    - sent when the price falls at least price_drop_min_percent below price_at_request. Asked for by the
 *                   customer (source request) or created for favourites (source favorite, re-armed after each alert).
 */
class ProductStockAlert extends Model
{
    protected $table = 'product_stock_alerts';
    protected $guarded = [];

    public const STATUS_CANCELLED = 0;
    public const STATUS_WAITING = 1;
    public const STATUS_NOTIFIED = 2;

    public const BACK_IN_STOCK = 'back_in_stock';
    public const PRICE_DROP = 'price_drop';

    protected $casts = [
        'status' => 'integer',
        'price_at_request' => 'float',
        'notified_price' => 'float',
        'notified_at' => 'datetime',
    ];

    public function scopeWaiting($query)
    {
        return $query->where('status', self::STATUS_WAITING);
    }
}
