<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\DatabaseNotification;
class PanelNotification extends DatabaseNotification
{
    use HasFactory;

    protected $table = 'panel_notifications';

    /**
     * Only the notifications of the given module: an order notification belongs to the module of its order, so the
     * bell and the notification page of one module no longer link to orders another module cannot open ("Order Not
     * found!"). Notifications without an order are not module specific and stay.
     * A deleted order (soft delete) no longer shows its notifications either: the order lists hide it, so the
     * notification led nowhere.
     */
    public function scopeForModule($query, $moduleId)
    {
        return $query->where(function ($q) use ($moduleId) {
            $q->whereRaw("JSON_EXTRACT(data, '$.order_id') IS NULL")
                ->orWhereRaw("CAST(JSON_UNQUOTE(JSON_EXTRACT(data, '$.order_id')) AS UNSIGNED) IN (SELECT id FROM orders WHERE module_id = ? AND deleted_at IS NULL)", [(int) $moduleId]);
        });
    }

    /**
     * A seller's order notifications only while the seller still has an item in that order (an item removed from the
     * order, or moved to another seller, made the notification point to an order the seller's lists do not show).
     */
    public function scopeForSellerOrders($query, int $sellerId)
    {
        $t = $this->getTable();
        return $query->where(function ($q) use ($sellerId, $t) {
            $q->whereRaw("JSON_EXTRACT($t.data, '$.order_id') IS NULL")
                ->orWhereRaw("EXISTS (SELECT 1 FROM order_items oi WHERE oi.order_id = CAST(JSON_UNQUOTE(JSON_EXTRACT($t.data, '$.order_id')) AS UNSIGNED) AND oi.seller_id = ?)", [$sellerId]);
        });
    }
}
