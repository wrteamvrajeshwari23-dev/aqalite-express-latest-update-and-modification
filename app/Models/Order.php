<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Casts\Attribute;
use App\Traits\HasModuleContext;

class Order extends Model
{
    use HasFactory, SoftDeletes, HasModuleContext, \App\Traits\ScopedToAdminZone;

    public static $activeType = 1;
    public static $previousType = 0;
    protected $casts = [
        'additional_charges' => 'array',
        'prescription_images' => 'array',
    ];

    protected $appends = ['prescription_images_urls', 'delivery_mode'];

    /** True when the admin/seller entered external courier details (parcel tracking) for this order. */
    public function hasParcelTracking(): bool
    {
        return !empty($this->courier_name) || !empty($this->tracking_number) || !empty($this->tracking_url);
    }

    /** 'parcel' (external courier), 'partner' (delivery partner assigned) or 'none'. Apps read this instead of guessing. */
    public function getDeliveryModeAttribute(): string
    {
        if (!empty($this->attributes['courier_name']) || !empty($this->attributes['tracking_number']) || !empty($this->attributes['tracking_url'])) {
            return 'parcel';
        }
        return (int) ($this->attributes['delivery_boy_id'] ?? 0) > 0 ? 'partner' : 'none';
    }

    public function getPrescriptionImagesUrlsAttribute()
    {
        $urls = [];
        if (!empty($this->prescription_images)) {
            $images = is_array($this->prescription_images) ? $this->prescription_images : json_decode($this->prescription_images, true);
            if (is_array($images)) {
                foreach ($images as $img) {
                    $urls[] = \App\Helpers\MediaStorage::url($img);
                }
            }
        }
        return $urls;
    }

    public static $previousTypeStatus = 0;

    public static function boot()
    {
        parent::boot();
        static::deleting(function ($data) { // before delete() method call this
            $data->items()->delete();
        });

        static::saved(function ($order) {
            if ($order->wasRecentlyCreated || $order->wasChanged('active_status')) {
                $newStatus = $order->active_status;
                
                $userId = 0;
                $userType = \App\Models\OrderStatus::$userTypeScript; // Default to script/system
                
                if (auth()->check()) {
                    $user = auth()->user();
                    $userId = $user->id;
                    $userType = isset($user->role_id) ? $user->role_id : \App\Models\OrderStatus::$userTypeUser;
                } else {
                    $userId = $order->user_id;
                    $userType = \App\Models\OrderStatus::$userTypeUser;
                }
                
                $orderStatus = [
                    'order_id' => $order->id,
                    'order_item_id' => 0,
                    'status' => $newStatus,
                    'created_by' => $userId,
                    'user_type' => $userType,
                ];
                \App\Helpers\CommonHelper::setOrderStatus($orderStatus);

                // Auto-assign delivery boy (docs/auto-assign-delivery-boy-plan.md). Fully
                // guarded inside the service itself (no-op unless the order's module has
                // explicitly turned auto_assign_enabled on) and wrapped here so any
                // exception in it can never break saving the order/its status.
                try {
                    \App\Support\Background::call(function () use ($order) {
                        \App\Services\AutoAssignDeliveryBoyService::maybeStart($order->id);
                    }, \App\Support\Background::HIGH);
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::error('[AutoAssign] maybeStart dispatch failed: ' . $e->getMessage());
                }
            }
        });
    }

    function getActiveStatusNameAttribute()
    {

    }

    public function items()
    {
        return $this->hasMany(OrderItem::class, 'order_id', 'id');
    }

    public function user()
    {
        return $this->hasOne(User::class, 'id', 'user_id');
    }

    public function orderStatus()
    {
        return $this->hasMany(OrderStatus::class, 'order_id', 'id');
    }

    // Relationship: Order belongs to a user subscription (if applicable)
    public function subscription()
    {
        return $this->belongsTo(UserSubscription::class, 'subscription_id', 'id');
    }

    public function setDeliveryBoyBonusDetailsAttribute($value)
    {
        $this->attributes['delivery_boy_bonus_details'] = json_encode($value);
    }

    public function getDeliveryBoyBonusDetailsAttribute($value)
    {
        return json_decode($value, true);
    }

    /** Zone Super Admins: orders delivered to an address in their zones, or with an item from a seller of their zones. */
    protected static function applyAdminZone(\Illuminate\Database\Eloquent\Builder $query, array $ids): void
    {
        $table = $query->getModel()->getTable();
        $query->where(function ($q) use ($ids, $table) {
            $q->whereExists(fn ($s) => $s->selectRaw('1')->from('user_addresses as zua')
                ->whereColumn('zua.id', "{$table}.address_id")->whereIn('zua.city_id', $ids))
              ->orWhereExists(function ($s) use ($ids, $table) {
                  $s->selectRaw('1')->from('order_items as zoi')->join('sellers as zs', 'zs.id', '=', 'zoi.seller_id')
                    ->whereColumn('zoi.order_id', "{$table}.id")
                    ->where(function ($w) use ($ids) {
                        foreach ($ids as $id) {
                            $w->orWhereRaw("FIND_IN_SET(?, REPLACE(zs.city_id, ' ', ''))", [(int) $id]);
                        }
                    });
              });
        });
    }
}
