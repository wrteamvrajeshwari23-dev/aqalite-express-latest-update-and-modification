<?php

namespace App\Http\Middleware;

use App\Helpers\CommonHelper;
use Closure;
use Illuminate\Http\Request;

/** Usage: ->middleware('permission.any:language_create,language_update'). Super Admin always passes. */
class RequireAnyPermission
{
    public function handle(Request $request, Closure $next, string ...$permissions)
    {
        $user = auth()->user();
        if (!$user) {
            return CommonHelper::responseError('unauthorized_access_2');
        }
        if ((int) $user->role_id === 1 || array_intersect($permissions, (array) $user->allPermissions)) {
            return $next($request);
        }
        return CommonHelper::responseError('unauthorized_access_2');
    }
}
