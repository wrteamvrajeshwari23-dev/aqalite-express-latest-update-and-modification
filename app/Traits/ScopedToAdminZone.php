<?php

namespace App\Traits;

use App\Support\AdminZones;
use Illuminate\Database\Eloquent\Builder;

/**
 * Zone Super Admins (admins.zone_ids): while such a login uses the admin panel, every Eloquent query of the model is
 * limited to its zones (global scope "admin_zone"), so lists, edit pages, lookups by id, exports and counts all follow.
 * Nobody else is affected: the main Super Admin, other admin roles, sellers, delivery boys, customers (another guard),
 * queued jobs and the scheduler (no panel login) see everything as before.
 * Raw DB::table() queries are not covered by an Eloquent scope.
 */
trait ScopedToAdminZone
{
    public static function bootScopedToAdminZone(): void
    {
        static::addGlobalScope('admin_zone', function (Builder $query) {
            $ids = AdminZones::ids();
            if ($ids !== null) {
                static::applyAdminZone($query, $ids);
            }
        });
    }

    /** Limit $query to rows that belong to any of the zone (city) ids. */
    abstract protected static function applyAdminZone(Builder $query, array $ids): void;
}
