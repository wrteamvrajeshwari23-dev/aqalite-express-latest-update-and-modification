<?php

namespace App\Http\Middleware;

use App\Helpers\CommonHelper;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;

/**
 * A customer token only works while the account is active. The status used to be read at login and register only, so a
 * customer the admin deactivated kept a working token until it expired. Every request on the customer guard checks it now
 * and the token is revoked on the spot.
 */
class ActiveCustomerOnly
{
    public function handle(Request $request, Closure $next)
    {
        $user = auth('api-customers')->user();
        if ($user && (int) $user->status === (int) User::$deactive) {
            CommonHelper::revokeUserTokens($user);
            return response()->json([
                'status' => 0,
                'message' => __('this_customer_account_is_deactivated_kindly_contact_admin'),
                'data' => [],
            ], 401);
        }

        return $next($request);
    }
}
