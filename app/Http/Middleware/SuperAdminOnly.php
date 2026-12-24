<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** Allows the request only for a logged-in panel user with the Super Admin role. */
class SuperAdminOnly
{
    public function handle(Request $request, Closure $next)
    {
        $user = auth()->user();
        // role_id 1 is the Super Admin row RoleSeeder inserts first; accounts created by older versions
        // may not have the Spatie role assignment, so accept either.
        $isSuperAdmin = $user && ((int) $user->role_id === 1 || $user->hasRole('Super Admin'));
        // Maintenance affects every zone: a zone Super Admin (admins.zone_ids) may not run it.
        abort_unless($isSuperAdmin && !\App\Support\AdminZones::isZoneAdmin($user), 403);

        return $next($request);
    }
}
