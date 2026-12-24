<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Passport\Contracts\OAuthenticatable;
use Laravel\Passport\HasApiTokens;
use Spatie\Permission\Models\Role as SpatieRole;
use Spatie\Permission\Traits\HasRoles;
/**
 * A panel login: admins, sellers, delivery boys and seller users share this table.
 *
 * Seller users (migration step 30): a login a seller created for one of its people. `admins.seller_id` holds the employer
 * seller and the `role_id` column one of that seller's own roles (roles.seller_id). For the rest of the app a seller user
 * IS that seller: `role_id` reads as the Seller role (3) and `seller` is the employer, so every existing seller check
 * (role_id === Role::$roleSeller, auth()->user()->seller->id) scopes a seller user to its employer's store unchanged.
 * What a seller user may do is limited by its own role: sellerRoleId() / allPermissions (App\Support\SellerUserAccess).
 */
class Admin extends Authenticatable implements OAuthenticatable
{
    use HasApiTokens, HasFactory, Notifiable,HasRoles;

    protected $appends = ['allPermissions','seller_status','delivery_boy_status','profile_image_url'];
    protected $hidden = ['password'];

    protected $fillable = ['username','email','password','role_id','created_by','zone_ids'];

    /** Zone Super Admins: the city ids they work in (null = every zone). See App\Support\AdminZones. */
    protected $casts = ['zone_ids' => 'array'];

    /**
     * allPermissions, read once per login object (it is asked several times per request). Kept with the role_id /
     * seller_id it was read for: a change of either reads it again; refresh() forgets it.
     */
    private ?array $permissionNames = null;
    private ?string $permissionNamesFor = null;

    /** notificationOwnerId(), remembered with the seller_id it was found for. */
    private ?array $notificationOwner = null;

    /** Own profile picture URL (Settings > Profile picture); null when none is set (the panel logo is shown then). */
    public function getProfileImageUrlAttribute(): ?string
    {
        $path = $this->attributes['profile_image'] ?? null;
        return $path ? \App\Helpers\MediaStorage::url($path) : null;
    }

    public function role(){
        return $this->hasOne(SpatieRole::class,'id','role_id');
    }

    /** Seller user login (admins.seller_id set): works for that seller with one of the seller's own roles. */
    public function isSellerUser(): bool
    {
        return !empty($this->attributes['seller_id'] ?? null);
    }

    /** The role a seller user really has (the stored role_id column); null for every other login. */
    public function sellerRoleId(): ?int
    {
        return $this->isSellerUser() ? (int) ($this->attributes['role_id'] ?? 0) : null;
    }

    /** Seller users read as the Seller role everywhere (see the class comment); everyone else: the stored value. */
    public function getRoleIdAttribute($value)
    {
        return $this->isSellerUser() ? Role::$roleSeller : $value;
    }

    public function getAllPermissionsAttribute()
    {
        $for = ($this->attributes['role_id'] ?? '') . '|' . ($this->attributes['seller_id'] ?? '');
        if ($this->permissionNames !== null && $this->permissionNamesFor === $for) {
            return $this->permissionNames;
        }
        $this->permissionNamesFor = $for;
        // The role relation may have been loaded for the old role_id.
        if ($this->relationLoaded('role') && (int) optional($this->getRelation('role'))->id !== (int) $this->role_id) {
            $this->unsetRelation('role');
        }
        $permissions = [];
        // Seller users: the permissions of their own (seller-made) role, not the Seller role's. `role` is read for everyone
        // so it is loaded (and serialised, e.g. in the login answer: user.role.name) as before.
        $role = $this->role;
        $roleId = $this->isSellerUser() ? $this->sellerRoleId() : optional($role)->id;
        if ($roleId) {
            $rolePermissions = \DB::table('role_has_permissions')
                ->where('role_id', $roleId)
                ->get()->pluck('permission_id')->toArray();
            $permissions = Permission::whereIn('id', $rolePermissions)->get()->pluck('name')->toArray();
        }
        // A seller user can never hold more than the Seller role (and the matrix) offers NOW: a permission removed from
        // the Seller role or the plan after a role was saved stops working at once, not only at the next role save.
        if ($this->isSellerUser() && class_exists(\App\Support\SellerUserAccess::class)) {
            $permissions = array_intersect($permissions, \App\Support\SellerUserAccess::assignableNames());
        }
        return $this->permissionNames = array_values($permissions);
    }

    /** Reload from the database and forget what was remembered for the old values. */
    public function refresh()
    {
        $this->permissionNames = null;
        $this->permissionNamesFor = null;
        $this->notificationOwner = null;
        return parent::refresh();
    }

    /**
     * Whose panel notifications this login READS: its own; a seller user its employer's login (orders notify the
     * seller's own login, so a seller user's own list would always be empty). Only for reading
     * (App\Support\PanelNotificationAccess): notifications() stays this login's own, so nothing is ever written twice.
     */
    public function notificationOwnerId(): int
    {
        if (!$this->isSellerUser()) {
            return (int) $this->id;
        }
        $sellerId = (int) $this->attributes['seller_id'];
        if ($this->notificationOwner === null || $this->notificationOwner[0] !== $sellerId) {
            $ownerId = (int) (Seller::withoutGlobalScopes()->where('id', $sellerId)->value('admin_id') ?? 0);
            $this->notificationOwner = [$sellerId, $ownerId ?: (int) $this->id];
        }
        return $this->notificationOwner[1];
    }

    /**
     * This login's own notifications. Laravel's database channel writes through this relation, so it must never point
     * at another login (a seller user used to be redirected to its seller: every order was stored once per user).
     */
    public function notifications()
    {
        return $this->morphMany(PanelNotification::class, 'notifiable')->orderBy('created_at', 'desc');
    }

    /**
     * The seller of this login: a seller login's own seller row; a seller user's employer (admins.seller_id).
     * Read it as $admin->seller (lazy). Do NOT eager load it (Admin::with('seller')): that builds the relation on an empty
     * model, so a seller user's `seller` comes back null. To eager load a seller user's employer use employer().
     */
    public function seller(){
        if ($this->isSellerUser()) {
            return $this->belongsTo(Seller::class, 'seller_id', 'id')->withoutGlobalScope('module');
        }
        return $this->belongsTo(Seller::class,'id','admin_id')->withoutGlobalScope('module');
    }

    /** A seller user's employer (admins.seller_id); safe to eager load. Null for every other login. */
    public function employer()
    {
        return $this->belongsTo(Seller::class, 'seller_id', 'id')->withoutGlobalScope('module');
    }

    public function getSellerStatusAttribute()
    {
        $status = 0;
        if($this->seller){
            $status = $this->seller->status;
        }
        return $status;
    }

    public function deliveryBoy(){
        return $this->belongsTo(DeliveryBoy::class,'id','admin_id');
    }

    public function getDeliveryBoyStatusAttribute()
    {
        $status = 0;
        if($this->deliveryBoy){
            $status = $this->deliveryBoy->status;
        }
        return $status;
    }
}
