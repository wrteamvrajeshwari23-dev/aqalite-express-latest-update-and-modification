<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Services\OrderGroupingService;

/** Suggested order groups for the Orders page of the admin and seller panels (OrderGroupingService). */
class OrderGroupsApiController extends Controller
{
    public function admin()
    {
        $user = auth()->user();
        // Admin permissions live in allPermissions (Laravel's can() refuses even the Super Admin).
        $allowed = (int) $user->role_id === Role::$roleSuperAdmin || in_array('order_list', (array) $user->allPermissions, true);
        if (in_array((int) $user->role_id, [Role::$roleSeller, Role::$roleDeliveryBoy], true) || !$allowed) {
            return CommonHelper::responseError('unauthorized_access_2');
        }

        return $this->respond(OrderGroupingService::groups(), null);
    }

    public function seller()
    {
        $seller = auth()->user()->seller ?? null;
        if (!$seller) {
            return CommonHelper::responseError('seller_not_found');
        }

        return $this->respond(OrderGroupingService::groups((int) $seller->id), $seller);
    }

    /** One page of groups (`page`, `per_page`); the reply's total is the number of groups. */
    private function respond(array $groups, $seller)
    {
        $total = count($groups);
        $perPage = min(max((int) request('per_page', 12), 1), 100);
        $page = max((int) request('page', 1), 1); // a page past the end is empty
        $groups = array_map(function ($group) use ($seller) {
            $group['riders'] = OrderGroupingService::riders($seller, $group['address_ids']);
            unset($group['address_ids']);

            return $group;
        }, array_slice($groups, ($page - 1) * $perPage, $perPage));

        return CommonHelper::responseWithData($groups, $total);
    }
}
