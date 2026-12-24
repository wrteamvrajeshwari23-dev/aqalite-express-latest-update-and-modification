<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Models\DeliveryBoy;
use App\Models\OrderStatusList;
use App\Models\ReturnStatusList;
use App\Models\Seller;
use App\Models\UserProductRequest;
use App\Models\WithdrawalRequest;
use Illuminate\Support\Facades\DB;

/**
 * Counts of items waiting for an admin - drive the count badges in the admin sidebar (and its old red dots).
 * Orders and returns count for the active module (X-Module-Id), like their list pages.
 */
class PendingCountsApiController extends Controller
{
    public function index()
    {
        $moduleId = request()->header('X-Module-Id') ?: 1;

        // Same scope as the Approve Requests list (ProductApisController::getProducts): the active
        // module only, and only products that still have a seller and at least one variant - so
        // the dot is never lit when that page is empty.
        $productApprovals = DB::table('products as p')
            ->join('sellers as s', 'p.seller_id', '=', 's.id')
            ->where('p.module_id', $moduleId)
            ->where('p.is_approved', 0)
            ->whereNull('p.deleted_at')
            ->whereExists(function ($q) {
                $q->select(DB::raw(1))
                    ->from('product_variants as pv')
                    ->whereColumn('pv.product_id', 'p.id')
                    ->whereNull('pv.deleted_at');
            })
            ->count('p.id');

        // Through the model (soft deletes, and a zone Super Admin's zones, as on the order lists).
        $orders = \App\Models\Order::query()->where('orders.module_id', $moduleId);

        return CommonHelper::responseWithData([
            // New orders nobody has processed yet, and self-pickup orders not yet made ready.
            // Same split as the lists: Orders shows doorstep orders, Self Pickup Orders the self-pickup ones.
            'new_orders' => (clone $orders)->where('order_type', 'doorstep')->where('active_status', OrderStatusList::$received)->count(),
            'self_pickup_pending' => (clone $orders)->where('order_type', 'selfpickup')->where('active_status', OrderStatusList::$selfPickupPending)->count(),
            'return_requests' => DB::table('return_requests as r')
                ->join('orders as o', 'o.id', '=', 'r.order_id')
                ->where('o.module_id', $moduleId)
                ->where('r.status', ReturnStatusList::$rPending)
                ->count('r.id'),
            // Same rule as the Withdrawal Requests list: sellers of the active module, plus every delivery boy request.
            'withdrawal_requests' => WithdrawalRequest::where('status', WithdrawalRequest::$statusPending)
                ->where(fn ($q) => $q->where('type', '!=', WithdrawalRequest::$typeSeller)
                    ->orWhereIn('type_id', DB::table('sellers')->where('module_id', $moduleId)->select('id')))
                ->count(),
            'seller_requests' => Seller::where('status', Seller::$statusRegistered)->count(),
            // Admin fleet only, like Delivery Boy Requests: sellers' own drivers (seller_id set) are approved in the seller panel.
            'delivery_boy_requests' => DeliveryBoy::where('status', DeliveryBoy::$statusRegistered)->whereNull('seller_id')->count(),
            'product_approvals' => $productApprovals,
            'product_requests' => UserProductRequest::where('status', UserProductRequest::STATUS_PENDING)->count(),
            // Open customer reports on reels of this module (Products > Reels).
            'reel_reports' => \Illuminate\Support\Facades\Schema::hasTable('reel_reports')
                ? DB::table('reel_reports as rr')->join('reels as r', 'r.id', '=', 'rr.reel_id')
                    ->where('r.module_id', $moduleId)->whereNull('r.deleted_at')->where('rr.status', 'pending')->count('rr.id')
                : 0,
        ]);
    }
}
