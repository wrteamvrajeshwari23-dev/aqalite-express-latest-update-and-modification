<?php

namespace App\Support;

use App\Models\Role;

/**
 * Zone logins: an admin-side login (any admin role, not a seller, seller user or delivery boy) with admins.zone_ids set
 * works only in those zones (cities). ids() is what list / detail queries filter by: null = every zone, [] never
 * happens for a zone login (saving requires at least one zone).
 *
 * A zone Super Admin (role 1 with zones) may create, edit and delete the admin users of its own zones (never a Super
 * Admin); every user it makes is limited to its zones. Only the main Super Admin (role 1 without zones) manages roles,
 * Super Admin logins, logins without zones, and opens Logs (system logs and admin activity).
 */
class AdminZones
{
    /** City ids the login is limited to, or null for every zone. */
    public static function ids($user = null): ?array
    {
        $user = $user ?? auth('api')->user();
        if (!$user || !self::isAdminSide($user)) {
            return null;
        }
        $ids = self::decode($user->zone_ids ?? null);
        return $ids ?: null;
    }

    /** Any admin-side login limited to zones (zone Super Admin or a user of another role with zones). */
    public static function isZoneAdmin($user = null): bool
    {
        return self::ids($user) !== null;
    }

    /** A Super Admin limited to zones: manages the admin users of its zones only. */
    public static function isZoneSuperAdmin($user = null): bool
    {
        $user = $user ?? auth('api')->user();
        return $user && (int) $user->role_id === Role::$roleSuperAdmin && self::ids($user) !== null;
    }

    public static function isMainSuperAdmin($user = null): bool
    {
        $user = $user ?? auth('api')->user();
        return $user && (int) $user->role_id === Role::$roleSuperAdmin && !self::decode($user->zone_ids ?? null);
    }

    /** True when every zone of $zones is one of $allowed (an empty $zones = every zone, never inside a limit). */
    public static function within(array $zones, array $allowed): bool
    {
        return $zones !== [] && !array_diff($zones, $allowed);
    }

    /** zone_ids as stored (JSON text, array or null) -> sorted unique positive ints. */
    public static function decode($value): array
    {
        if (is_string($value)) {
            $value = json_decode($value, true);
        }
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) $value), fn ($id) => $id > 0)));
        sort($ids);
        return $ids;
    }

    /** Admin panel staff: not a seller, a seller user (reads as Seller) or a delivery boy. */
    private static function isAdminSide($user): bool
    {
        return !in_array((int) ($user->role_id ?? 0), [Role::$roleSeller, Role::$roleDeliveryBoy], true);
    }
}
