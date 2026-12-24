<?php

namespace App\Support;

use App\Models\Role;

/**
 * Small helpers about the panel login of this request (admin panel staff, seller owner or seller user), shared by the
 * panel usability features (search, preferences, staff notes, scheduled reports).
 */
class PanelUser
{
    /** The store id when the login works in a seller panel (owner or seller user), else null. */
    public static function sellerId($user = null): ?int
    {
        $user = $user ?? auth()->user();
        if (!$user || (int) $user->role_id !== Role::$roleSeller) {
            return null;
        }
        $seller = $user->seller;
        return $seller ? (int) $seller->id : null;
    }

    /** Admin panel staff (any admin role): not a seller, seller user or delivery boy. */
    public static function isAdminStaff($user = null): bool
    {
        $user = $user ?? auth()->user();
        return $user && !in_array((int) $user->role_id, [Role::$roleSeller, Role::$roleDeliveryBoy], true);
    }

    /**
     * May the login use a panel permission? Super Admin: always. The built-in Admin without permission rows: always
     * (same rule as EnforcePanelPermissions). Seller owner: always (its own store). Others: the permission list.
     */
    public static function can(string $permission, $user = null): bool
    {
        $user = $user ?? auth()->user();
        if (!$user) {
            return false;
        }
        $roleId = (int) $user->role_id;
        $held = (array) ($user->allPermissions ?? []);
        if ($roleId === Role::$roleSuperAdmin || ($roleId === Role::$roleAdmin && !$held)) {
            return true;
        }
        if ($roleId === Role::$roleSeller && !(method_exists($user, 'isSellerUser') && $user->isSellerUser())) {
            return true;
        }
        return in_array($permission, $held, true);
    }
}
