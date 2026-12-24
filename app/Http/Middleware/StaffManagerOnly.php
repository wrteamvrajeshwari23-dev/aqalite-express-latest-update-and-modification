<?php

namespace App\Http\Middleware;

use App\Helpers\CommonHelper;
use Closure;
use Illuminate\Http\Request;

/**
 * Roles and staff accounts are managed by the Super Admin only (the panel menu already shows them to nobody else).
 * Any other role, the built-in Admin included, could otherwise open /role by URL and edit roles and permissions.
 * Sellers and delivery boys never reach these routes either (EnsurePanelAccess).
 * Roles work in every zone, so only the main Super Admin manages them. With the "zone" parameter (system users) a zone
 * Super Admin (role 1 with admins.zone_ids) is let in too: SystemUsersApiController keeps it to the users of its zones.
 */
class StaffManagerOnly
{
    public function handle(Request $request, Closure $next, ?string $scope = null)
    {
        $user = auth()->user();
        $allowed = $user && (\App\Support\AdminZones::isMainSuperAdmin($user)
            || ($scope === 'zone' && \App\Support\AdminZones::isZoneSuperAdmin($user)));
        if (!$allowed) {
            return CommonHelper::responseError('unauthorized_access_2');
        }

        return $next($request);
    }
}
