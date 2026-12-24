<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Models\DeliveryBoy;
use App\Models\Seller;
use App\Models\Setting;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Admin "View" dashboards for one customer, delivery boy or seller.
 *
 *   GET customers/view/{id}            header + KPI tiles + tab counts
 *   GET customers/view/{id}/{tab}      one page of a tab (?page=&limit=&search=&module_id=)
 *   (same for delivery_boys and sellers)
 *
 * Queries use the query builder so the request-module global scope never applies; per-module data
 * (orders, products, favourites, cart, ratings) is filtered by the explicit `module_id` parameter
 * instead, where `all` (or empty) means every module. Money and counts are summed in SQL.
 */
class UserDashboardApiController extends Controller
{
    /** Order statuses that count as "still to deliver" for a delivery boy. */
    private const OPEN_STATUSES = [2, 3, 4, 5, 9, 10];
    private const DELIVERED = 6;
    private const CANCELLED_OR_RETURNED = [7, 8];

    /* ------------------------------------------------------------------ */
    /* Customers                                                            */
    /* ------------------------------------------------------------------ */

    public function customer(Request $request, $id)
    {
        if ($deny = $this->deny('customer_list')) return $deny;

        $user = DB::table('users')->where('id', $id)->whereNull('deleted_at')
            ->first(['id', 'name', 'email', 'profile', 'country_code', 'mobile', 'balance', 'referral_code', 'type', 'status', 'created_at']);
        if (!$user) return CommonHelper::responseError('user_not_found');

        $user->profile_url = $user->profile ? \App\Helpers\MediaStorage::url($user->profile) : null;
        $this->maskContact($user);

        $orders = $this->moduleFilter(DB::table('orders')->where('user_id', $id)->whereNull('deleted_at'), $request, 'orders');
        $agg = (clone $orders)->selectRaw(
            'COUNT(*) total_orders,
             SUM(active_status = ?) delivered,
             SUM(CASE WHEN active_status NOT IN (7, 8) THEN final_total ELSE 0 END) total_spent,
             SUM(active_status NOT IN (7, 8)) paid_orders,
             MAX(created_at) last_order_at', [self::DELIVERED]
        )->first();

        $paid = (int) $agg->paid_orders;
        $stats = [
            'total_orders' => (int) $agg->total_orders,
            'delivered' => (int) $agg->delivered,
            'total_spent' => round((float) $agg->total_spent, 2),
            'avg_order_value' => $paid ? round((float) $agg->total_spent / $paid, 2) : 0,
            'wallet_balance' => round((float) $user->balance, 2),
            'last_order_at' => $agg->last_order_at,
        ];

        $counts = [
            'orders' => $stats['total_orders'],
            'addresses' => DB::table('user_addresses')->where('user_id', $id)->count(),
            'transactions' => DB::table('transactions')->where('user_id', $id)->count(),
            'wallet' => DB::table('wallet_transactions')->where('user_id', $id)->count(),
            'cart' => $this->moduleFilter(DB::table('carts')->join('products', 'products.id', '=', 'carts.product_id')->where('carts.user_id', $id), $request, 'products')->count(),
            'favourites' => $this->moduleFilter(DB::table('favorites')->where('user_id', $id), $request, 'favorites')->count(),
            'requests' => $this->moduleFilter(DB::table('user_product_requests')->where('customer_id', $id), $request, 'user_product_requests')->count(),
        ];

        return CommonHelper::responseWithData([
            'user' => $user,
            // Saved legal company name / tax ID for invoices (the customer edits them; each order keeps its own copy).
            'business_details' => \App\Services\BusinessDetailsService::forUser((int) $user->id),
            'business_tax_id_label' => \App\Services\BusinessDetailsService::taxIdLabel(),
            'stats' => $stats,
            'counts' => $counts,
            'currency' => $this->currency(),
            'permissions' => [
                'update' => $this->can('customer_update'),
                'orders' => $this->can('order_list'),
                'wallet' => $this->can('manage_customer_wallet') || $this->can('transaction_list'),
                'transactions' => $this->can('transaction_list'),
                'favourites' => $this->can('manage_wishlists') || $this->can('customer_list'),
            ],
        ]);
    }

    public function customerTab(Request $request, $id, $tab)
    {
        if ($deny = $this->deny('customer_list')) return $deny;

        switch ($tab) {
            case 'orders':
                if ($deny = $this->deny('order_list')) return $deny;
                $q = $this->moduleFilter($this->ordersQuery()->where('orders.user_id', $id), $request, 'orders');
                return $this->page($request, $q, ['orders.orders_id', 'orders.id', 'orders.payment_method'], 'orders.id', fn ($r) => $this->orderRow($r));

            case 'addresses':
                // Exact coordinates and the alternate number are for a role that may edit customers; the list permission
                // alone sees the address text with a masked mobile.
                $mayEdit = $this->can('customer_update');
                $q = DB::table('user_addresses')->where('user_id', $id)->orderByDesc('is_default')
                    ->select('id', 'type', 'name', 'mobile', 'alternate_mobile', 'house_no', 'address', 'landmark', 'area', 'pincode', 'city', 'state', 'country', 'is_default', 'latitude', 'longitude');
                return $this->page($request, $q, ['address', 'city', 'area', 'name'], 'id', function ($r) use ($mayEdit) {
                    $r->mobile = $this->maskMobile($r->mobile);
                    if (!$mayEdit) {
                        $r->alternate_mobile = $this->maskAlways($r->alternate_mobile);
                        $r->latitude = null;
                        $r->longitude = null;
                    }
                    return $r;
                });

            case 'transactions':
                if ($deny = $this->deny('transaction_list')) return $deny;
                $q = DB::table('transactions')->where('transactions.user_id', $id)
                    ->leftJoin('orders', 'orders.id', '=', 'transactions.order_id')
                    ->select('transactions.id', 'transactions.order_id', 'orders.orders_id as order_number', 'transactions.type', 'transactions.txn_id',
                        'transactions.amount', 'transactions.status', 'transactions.message', DB::raw('COALESCE(transactions.transaction_date, transactions.created_at) as date'));
                return $this->page($request, $q, ['transactions.txn_id', 'transactions.type', 'transactions.message', 'orders.orders_id'], 'transactions.id');

            case 'wallet':
                // The wallet ledger needs its own permission (the same pair the tab's visibility uses), not only customer_list.
                if (!$this->can('manage_customer_wallet') && !$this->can('transaction_list')) return CommonHelper::responseError('unauthorized');
                $q = DB::table('wallet_transactions')->where('wallet_transactions.user_id', $id)
                    ->leftJoin('orders', 'orders.id', '=', 'wallet_transactions.order_id')
                    ->select('wallet_transactions.id', 'wallet_transactions.order_id', 'orders.orders_id as order_number', 'wallet_transactions.type',
                        'wallet_transactions.amount', 'wallet_transactions.payment_type', 'wallet_transactions.status', 'wallet_transactions.message',
                        DB::raw('COALESCE(wallet_transactions.transaction_date, wallet_transactions.created_at) as date'));
                return $this->page($request, $q, ['wallet_transactions.message', 'wallet_transactions.type', 'wallet_transactions.txn_id'], 'wallet_transactions.id');

            case 'cart':
                $q = $this->moduleFilter(DB::table('carts')->where('carts.user_id', $id)
                    ->join('products', 'products.id', '=', 'carts.product_id')
                    ->leftJoin('product_variants', 'product_variants.id', '=', 'carts.product_variant_id')
                    ->leftJoin('sellers', 'sellers.id', '=', 'products.seller_id')
                    ->select('carts.id', 'carts.qty', 'carts.save_for_later', 'carts.created_at', 'products.id as product_id', 'products.name as product_name',
                        'products.image', 'product_variants.measurement', 'product_variants.price', 'product_variants.discounted_price',
                        'product_variants.stock', 'products.is_unlimited_stock', 'sellers.store_name as seller_name'), $request, 'products');
                return $this->page($request, $q, ['products.name', 'sellers.store_name'], 'carts.id', fn ($r) => $this->productRow($r));

            case 'favourites':
                $q = $this->moduleFilter(DB::table('favorites')->where('favorites.user_id', $id)
                    ->join('products', 'products.id', '=', 'favorites.product_id')
                    ->leftJoin('sellers', 'sellers.id', '=', 'products.seller_id')
                    ->select('favorites.id', 'favorites.created_at', 'products.id as product_id', 'products.name as product_name', 'products.image',
                        'products.is_unlimited_stock', 'sellers.store_name as seller_name',
                        DB::raw('(SELECT MIN(IF(pv.discounted_price > 0, pv.discounted_price, pv.price)) FROM product_variants pv WHERE pv.product_id = products.id AND pv.deleted_at IS NULL) as price'),
                        DB::raw('(SELECT SUM(pv.stock) FROM product_variants pv WHERE pv.product_id = products.id AND pv.deleted_at IS NULL) as stock')), $request, 'favorites');
                return $this->page($request, $q, ['products.name', 'sellers.store_name'], 'favorites.id', fn ($r) => $this->productRow($r));

            case 'requests':
                if ($deny = $this->deny('product_request_list')) return $deny;
                $q = $this->moduleFilter(DB::table('user_product_requests')->where('user_product_requests.customer_id', $id)
                    ->leftJoin('products', 'products.id', '=', 'user_product_requests.product_id')
                    ->select('user_product_requests.id', 'user_product_requests.description', 'user_product_requests.status', 'user_product_requests.admin_notes',
                        'user_product_requests.created_at', 'products.name as product_name'), $request, 'user_product_requests');
                return $this->page($request, $q, ['user_product_requests.description', 'products.name'], 'user_product_requests.id');

            case 'analytics':
                if ($deny = $this->deny('order_list')) return $deny;
                $orders = $this->moduleFilter(DB::table('orders')->where('orders.user_id', $id)->whereNull('orders.deleted_at'), $request, 'orders');
                return CommonHelper::responseWithData([
                    'monthly' => $this->monthly(clone $orders, 'orders.created_at', 'orders.final_total', 'COUNT(*)'),
                    'status_breakdown' => $this->statusBreakdown(clone $orders),
                    'top_products' => $this->topProducts(DB::table('order_items')->join('orders', 'orders.id', '=', 'order_items.order_id')
                        ->where('order_items.user_id', $id)->whereNull('order_items.deleted_at'), $request),
                    'top_categories' => $this->topCategories(DB::table('order_items')->join('orders', 'orders.id', '=', 'order_items.order_id')
                        ->where('order_items.user_id', $id)->whereNull('order_items.deleted_at'), $request),
                ]);
        }

        return CommonHelper::responseError('invalid_request');
    }

    /* ------------------------------------------------------------------ */
    /* Delivery boys                                                        */
    /* ------------------------------------------------------------------ */

    public function deliveryBoy(Request $request, $id)
    {
        if ($deny = $this->deny('delivery_boy_list')) return $deny;

        $boy = DeliveryBoy::with(['admin:id,email,username', 'city:id,name', 'seller' => fn ($q) => $q->withoutGlobalScope('module')->select('id', 'store_name', 'name', 'module_id')])
            ->find($id);
        if (!$boy) return CommonHelper::responseError('delivery_boy_not_found');

        $profile = [
            'id' => $boy->id,
            'name' => $boy->name,
            'email' => $boy->admin->email ?? null,
            'mobile' => $boy->mobile,
            'status' => (int) $boy->status,
            'remark' => $boy->remark,
            'city' => $boy->city->name ?? null,
            'cities' => $boy->cities()->pluck('cities.name')->all(),
            'dob' => $boy->dob,
            'is_online' => (int) $boy->is_online,
            'is_available' => (int) $boy->is_available,
            'bonus_type' => (int) $boy->bonus_type,
            'bonus_percentage' => (float) $boy->bonus_percentage,
            'bonus_min_amount' => (float) $boy->bonus_min_amount,
            'bonus_max_amount' => (float) $boy->bonus_max_amount,
            // Identity documents only for a role that may edit riders (the list permission alone must not open them).
            'driving_license_url' => $this->can('delivery_boy_update') ? $boy->driving_license_url : null,
            'national_identity_card_url' => $this->can('delivery_boy_update') ? $boy->national_identity_card_url : null,
            // Bank details only for a role that may edit riders (the list permission alone must not read an account number).
            'bank' => $this->can('delivery_boy_update') ? [
                'bank_name' => $boy->bank_name,
                'account_name' => $boy->account_name,
                'account_number' => $boy->bank_account_number,
                'ifsc' => $boy->ifsc_code,
            ] : null,
            'owner_seller' => $boy->seller ? ['id' => $boy->seller->id, 'store_name' => $boy->seller->store_name, 'name' => $boy->seller->name] : null,
            'created_at' => $boy->created_at,
        ];
        $profile = (object) $profile;
        $this->maskContact($profile);

        $credits = DB::table('fund_transfers')->where('delivery_boy_id', $id)->selectRaw(
            "SUM(CASE WHEN type = 'credit' THEN amount ELSE 0 END) earned, COUNT(*) total"
        )->first();
        $withdrawals = DB::table('withdrawal_requests')->where('type', 'delivery_boy')->where('type_id', $id)->selectRaw(
            'SUM(CASE WHEN status = 0 THEN amount ELSE 0 END) pending, SUM(CASE WHEN status = 1 THEN amount ELSE 0 END) withdrawn, COUNT(*) total'
        )->first();
        $cash = DB::table('delivery_boy_transactions')->where('delivery_boy_id', $id)->selectRaw(
            "SUM(CASE WHEN type = 'COD' THEN amount ELSE 0 END) collected,
             SUM(CASE WHEN type = 'delivery_boy_cash_collection' THEN amount ELSE 0 END) deposited, COUNT(*) total"
        )->first();
        $salary = DB::table('delivery_boy_salary')->where('delivery_boy_id', $id)->selectRaw('SUM(amount) total, COUNT(*) cnt')->first();
        $orders = DB::table('orders')->where('delivery_boy_id', $id)->whereNull('deleted_at')->selectRaw(
            'COUNT(*) total, SUM(active_status IN (' . implode(',', self::OPEN_STATUSES) . ')) remaining, SUM(active_status = 6) delivered'
        )->first();
        $returns = DB::table('return_requests')->where('delivery_boy_id', $id)->selectRaw(
            'COUNT(*) assigned, SUM(status IN (6, 8)) completed'
        )->first();

        return CommonHelper::responseWithData([
            'profile' => $profile,
            'stats' => [
                'wallet_balance' => round((float) $boy->balance, 2),
                'pending_withdrawals' => round((float) $withdrawals->pending, 2),
                'total_earned' => round((float) $credits->earned, 2),
                'salary_total' => round((float) $salary->total, 2),
                'total_withdrawn' => round((float) $withdrawals->withdrawn, 2),
                'cash_in_hand' => round((float) $boy->cash_received, 2),
                'cash_collected' => round((float) $cash->collected, 2),
                'cash_deposited' => round((float) $cash->deposited, 2),
                'remaining_to_deliver' => (int) $orders->remaining,
                'delivered' => (int) $orders->delivered,
                'returns_completed' => (int) $returns->completed,
                'returns_assigned' => (int) $returns->assigned,
            ],
            'counts' => [
                'settlements' => (int) $credits->total,
                'cash' => (int) $cash->total,
                'withdrawals' => (int) $withdrawals->total,
                'salary' => (int) $salary->cnt,
                'orders' => (int) $orders->total,
            ],
            'currency' => $this->currency(),
            'permissions' => [
                'update' => $this->can('delivery_boy_update'),
                'settlements' => $this->can('fund_transfers_list'),
                'cash' => $this->can('cash_collection_list'),
                'withdrawals' => $this->can('withdrawal_request_list'),
                'salary' => $this->can('salary_list'),
                'orders' => $this->can('order_list'),
            ],
        ]);
    }

    public function deliveryBoyTab(Request $request, $id, $tab)
    {
        if ($deny = $this->deny('delivery_boy_list')) return $deny;

        switch ($tab) {
            case 'settlements':
                if ($deny = $this->deny('fund_transfers_list')) return $deny;
                $q = DB::table('fund_transfers')->where('delivery_boy_id', $id)
                    ->select('id', 'type', 'opening_balance', 'closing_balance', 'amount', 'status', 'message', 'created_at');
                return $this->page($request, $q, ['message', 'type'], 'id');

            case 'cash':
                if ($deny = $this->deny('cash_collection_list')) return $deny;
                $q = DB::table('delivery_boy_transactions')->where('delivery_boy_transactions.delivery_boy_id', $id)
                    ->leftJoin('orders', 'orders.id', '=', 'delivery_boy_transactions.order_id')
                    ->select('delivery_boy_transactions.id', 'delivery_boy_transactions.order_id', 'orders.orders_id as order_number',
                        'delivery_boy_transactions.type', 'delivery_boy_transactions.amount', 'delivery_boy_transactions.status', 'delivery_boy_transactions.message',
                        DB::raw('COALESCE(delivery_boy_transactions.transaction_date, delivery_boy_transactions.created_at) as date'));
                return $this->page($request, $q, ['delivery_boy_transactions.message', 'orders.orders_id'], 'delivery_boy_transactions.id');

            case 'withdrawals':
                if ($deny = $this->deny('withdrawal_request_list')) return $deny;
                return $this->withdrawalsPage($request, 'delivery_boy', $id);

            case 'salary':
                if ($deny = $this->deny('salary_list')) return $deny;
                $q = DB::table('delivery_boy_salary')->where('delivery_boy_id', $id)->select('id', 'amount', 'message', 'paid_on', 'created_at');
                return $this->page($request, $q, ['message'], 'id');

            case 'orders':
                if ($deny = $this->deny('order_list')) return $deny;
                $q = $this->ordersQuery()->where('orders.delivery_boy_id', $id)
                    ->leftJoin('users', 'users.id', '=', 'orders.user_id')->addSelect('users.name as customer_name', 'orders.address', 'orders.delivery_boy_bonus_amount');
                return $this->page($request, $q, ['orders.orders_id', 'orders.id', 'users.name'], 'orders.id', fn ($r) => $this->orderRow($r));
        }

        return CommonHelper::responseError('invalid_request');
    }

    /* ------------------------------------------------------------------ */
    /* Sellers                                                              */
    /* ------------------------------------------------------------------ */

    public function seller(Request $request, $id)
    {
        if ($deny = $this->deny('seller_list')) return $deny;

        $seller = Seller::withoutGlobalScope('module')->with(['admin:id,email,username', 'module:id,name'])->find($id);
        if (!$seller) return CommonHelper::responseError('seller_not_found');

        $city = is_numeric($seller->city_id) ? DB::table('cities')->where('id', $seller->city_id)->value('name') : $seller->city_id;
        $profile = (object) [
            'id' => $seller->id,
            'name' => $seller->name,
            'store_name' => $seller->store_name,
            'slug' => $seller->slug,
            'email' => $seller->email ?: ($seller->admin->email ?? null),
            'mobile' => $seller->mobile,
            'status' => (int) $seller->status,
            'remark' => $seller->remark,
            'logo_url' => $seller->logo ? $seller->logo_url : null,
            'city' => $city,
            'address' => $seller->formatted_address ?: $seller->place_name,
            'module' => $seller->module->name ?? null,
            'module_id' => $seller->module_id,
            'commission' => (float) $seller->commission,
            // 'all' = every category of the module (new ones included), 'selected' = the chosen list (+ sub-categories).
            'category_access' => $seller->category_access,
            'selected_categories_count' => count($seller->selectedCategoryIds()),
            'require_products_approval' => (int) $seller->require_products_approval,
            'delivery_boy_source' => $seller->delivery_boy_source,
            'uses_own_fleet' => $seller->usesOwnFleet(),
            'fssai_lic_no' => $seller->fssai_lic_no,
            // Tax / PAN numbers and identity documents only for a role that may edit sellers (the list permission alone must
            // not read them).
            'tax_name' => $this->can('seller_update') ? $seller->tax_name : null,
            'tax_number' => $this->can('seller_update') ? $seller->tax_number : null,
            'pan_number' => $this->can('seller_update') ? $seller->pan_number : null,
            'national_identity_card_url' => $this->can('seller_update') ? $seller->national_identity_card_url : null,
            'address_proof_url' => $this->can('seller_update') ? $seller->address_proof_url : null,
            'store_url' => $seller->slug ? rtrim((string) Setting::get_value('website_url') ?: url('/'), '/') . '/seller/' . $seller->slug : null,
            'created_at' => $seller->created_at,
        ];
        $this->maskContact($profile);

        $items = DB::table('order_items')->where('seller_id', $id)->whereNull('deleted_at')->selectRaw(
            'COUNT(DISTINCT order_id) orders,
             COUNT(DISTINCT CASE WHEN active_status = 6 THEN order_id END) delivered,
             SUM(CASE WHEN active_status NOT IN (7, 8) THEN sub_total ELSE 0 END) sales'
        )->first();
        $products = DB::table('products')->where('seller_id', $id)->whereNull('deleted_at')->selectRaw(
            'COUNT(*) total, SUM(status = 1 AND is_approved = 1) active'
        )->first();
        $rating = DB::table('product_ratings')->join('products', 'products.id', '=', 'product_ratings.product_id')
            ->where('products.seller_id', $id)->selectRaw('AVG(product_ratings.rate) avg_rate, COUNT(*) cnt')->first();
        $withdrawals = DB::table('withdrawal_requests')->where('type', 'seller')->where('type_id', $id)->selectRaw(
            'SUM(CASE WHEN status = 0 THEN amount ELSE 0 END) pending, COUNT(*) total'
        )->first();

        return CommonHelper::responseWithData([
            'profile' => $profile,
            'stats' => [
                'wallet_balance' => round((float) $seller->balance, 2),
                'total_sales' => round((float) $items->sales, 2),
                'admin_commission' => round((float) DB::table('admin_commission_transactions')->where('seller_id', $id)->sum('amount'), 2),
                'total_orders' => (int) $items->orders,
                'delivered_orders' => (int) $items->delivered,
                'products_total' => (int) $products->total,
                'products_active' => (int) $products->active,
                'avg_rating' => $rating->cnt ? round((float) $rating->avg_rate, 1) : 0,
                'ratings_count' => (int) $rating->cnt,
                'pending_withdrawals' => round((float) $withdrawals->pending, 2),
            ],
            'counts' => [
                'orders' => (int) $items->orders,
                'products' => (int) $products->total,
                'wallet' => DB::table('seller_wallet_transactions')->where('seller_id', $id)->count(),
                'withdrawals' => (int) $withdrawals->total,
                'returns' => DB::table('return_requests')->join('order_items', 'order_items.id', '=', 'return_requests.order_item_id')->where('order_items.seller_id', $id)->count(),
                'ratings' => (int) $rating->cnt,
                'fleet' => DB::table('delivery_boys')->where('seller_id', $id)->count(),
            ],
            'currency' => $this->currency(),
            'permissions' => [
                'update' => $this->can('seller_update'),
                'orders' => $this->can('order_list'),
                'products' => $this->can('product_list'),
                'wallet' => $this->can('seller_wallet_transactions'),
                'withdrawals' => $this->can('withdrawal_request_list'),
                'returns' => $this->can('return_request_list'),
                'ratings' => $this->can('product_ratings'),
                'fleet' => $this->can('seller_delivery_boys') || $this->can('delivery_boy_list'),
            ],
        ]);
    }

    public function sellerTab(Request $request, $id, $tab)
    {
        if ($deny = $this->deny('seller_list')) return $deny;

        switch ($tab) {
            case 'orders':
                if ($deny = $this->deny('order_list')) return $deny;
                // One row per order holding this seller's items; amount = the seller's share of it.
                $q = DB::table('order_items')->where('order_items.seller_id', $id)->whereNull('order_items.deleted_at')
                    ->join('orders', 'orders.id', '=', 'order_items.order_id')
                    ->leftJoin('users', 'users.id', '=', 'orders.user_id')
                    ->groupBy('orders.id', 'orders.orders_id', 'orders.payment_method', 'orders.active_status', 'orders.created_at', 'orders.module_id', 'users.name')
                    ->select('orders.id', 'orders.orders_id as order_number', 'orders.payment_method', 'orders.active_status', 'orders.created_at', 'orders.module_id',
                        'users.name as customer_name', DB::raw('SUM(order_items.sub_total) as final_total'), DB::raw('SUM(order_items.quantity) as items_count'),
                        DB::raw("GROUP_CONCAT(order_items.product_name SEPARATOR ', ') as items_preview"));
                return $this->page($request, $q, ['orders.orders_id', 'orders.id', 'users.name'], 'orders.id', fn ($r) => $this->orderRow($r), true);

            case 'products':
                if ($deny = $this->deny('product_list')) return $deny;
                $q = DB::table('products')->where('products.seller_id', $id)->whereNull('products.deleted_at')
                    ->leftJoin('categories', 'categories.id', '=', 'products.category_id')
                    ->select('products.id', 'products.id as product_id', 'products.name as product_name', 'products.image', 'products.status', 'products.is_approved',
                        'products.is_unlimited_stock', 'products.created_at', 'categories.name as category_name',
                        DB::raw('(SELECT MIN(IF(pv.discounted_price > 0, pv.discounted_price, pv.price)) FROM product_variants pv WHERE pv.product_id = products.id AND pv.deleted_at IS NULL) as price'),
                        DB::raw('(SELECT SUM(pv.stock) FROM product_variants pv WHERE pv.product_id = products.id AND pv.deleted_at IS NULL) as stock'),
                        DB::raw('(SELECT COUNT(*) FROM product_variants pv WHERE pv.product_id = products.id AND pv.deleted_at IS NULL) as variants'));
                return $this->page($request, $q, ['products.name', 'categories.name'], 'products.id', fn ($r) => $this->productRow($r));

            case 'wallet':
                if ($deny = $this->deny('seller_wallet_transactions')) return $deny;
                $q = DB::table('seller_wallet_transactions')->where('seller_wallet_transactions.seller_id', $id)
                    ->leftJoin('orders', 'orders.id', '=', 'seller_wallet_transactions.order_id')
                    ->select('seller_wallet_transactions.id', 'seller_wallet_transactions.order_id', 'orders.orders_id as order_number', 'seller_wallet_transactions.type',
                        'seller_wallet_transactions.amount', 'seller_wallet_transactions.status', 'seller_wallet_transactions.is_commission',
                        'seller_wallet_transactions.message', 'seller_wallet_transactions.created_at as date');
                return $this->page($request, $q, ['seller_wallet_transactions.message', 'orders.orders_id'], 'seller_wallet_transactions.id');

            case 'withdrawals':
                if ($deny = $this->deny('withdrawal_request_list')) return $deny;
                return $this->withdrawalsPage($request, 'seller', $id);

            case 'returns':
                if ($deny = $this->deny('return_request_list')) return $deny;
                $q = DB::table('return_requests')
                    ->join('order_items', 'order_items.id', '=', 'return_requests.order_item_id')
                    ->where('order_items.seller_id', $id)
                    ->leftJoin('orders', 'orders.id', '=', 'return_requests.order_id')
                    ->leftJoin('users', 'users.id', '=', 'return_requests.user_id')
                    ->leftJoin('delivery_boys', 'delivery_boys.id', '=', 'return_requests.delivery_boy_id')
                    ->select('return_requests.id', 'return_requests.order_id', 'orders.orders_id as order_number', 'order_items.product_name', 'order_items.variant_name',
                        'order_items.quantity', 'order_items.sub_total', 'return_requests.reason', 'return_requests.status', 'return_requests.remarks',
                        'users.name as customer_name', 'delivery_boys.name as delivery_boy_name', 'return_requests.created_at');
                return $this->page($request, $q, ['order_items.product_name', 'orders.orders_id', 'users.name', 'return_requests.reason'], 'return_requests.id');

            case 'ratings':
                if ($deny = $this->deny('product_ratings')) return $deny;
                $q = DB::table('product_ratings')->join('products', 'products.id', '=', 'product_ratings.product_id')
                    ->where('products.seller_id', $id)
                    ->leftJoin('users', 'users.id', '=', 'product_ratings.user_id')
                    ->select('product_ratings.id', 'product_ratings.rate', 'product_ratings.review', 'product_ratings.status', 'product_ratings.created_at',
                        'products.id as product_id', 'products.name as product_name', 'products.image', 'users.name as customer_name');
                return $this->page($request, $q, ['products.name', 'product_ratings.review', 'users.name'], 'product_ratings.id', fn ($r) => $this->productRow($r));

            case 'fleet':
                $q = DB::table('delivery_boys')->where('delivery_boys.seller_id', $id)
                    ->leftJoin('cities', 'cities.id', '=', 'delivery_boys.city_id')
                    ->select('delivery_boys.id', 'delivery_boys.name', 'delivery_boys.mobile', 'delivery_boys.status', 'delivery_boys.is_online',
                        'delivery_boys.is_available', 'delivery_boys.balance', 'delivery_boys.cash_received', 'cities.name as city', 'delivery_boys.created_at');
                return $this->page($request, $q, ['delivery_boys.name', 'delivery_boys.mobile'], 'delivery_boys.id', function ($r) {
                    $r->mobile = $this->maskMobile($r->mobile);
                    return $r;
                });

            case 'analytics':
                $items = DB::table('order_items')->where('order_items.seller_id', $id)->whereNull('order_items.deleted_at')
                    ->whereNotIn('order_items.active_status', self::CANCELLED_OR_RETURNED);
                return CommonHelper::responseWithData([
                    'monthly' => $this->monthly(clone $items, 'order_items.created_at', 'order_items.sub_total', 'COUNT(DISTINCT order_items.order_id)'),
                    'status_breakdown' => $this->statusBreakdown(
                        DB::table('order_items')->where('order_items.seller_id', $id)->whereNull('order_items.deleted_at'), 'order_items.active_status', 'DISTINCT order_items.order_id'
                    ),
                    'top_products' => $this->topProducts(clone $items, $request, false),
                    'top_categories' => $this->topCategories(clone $items, $request, false),
                ]);
        }

        return CommonHelper::responseError('invalid_request');
    }

    /* ------------------------------------------------------------------ */
    /* Shared helpers                                                       */
    /* ------------------------------------------------------------------ */

    private ?array $permissions = null;

    /** Only panel admins (not seller / delivery-boy accounts) with the permission may read these. */
    private function can(string $permission): bool
    {
        $admin = auth()->user();
        if (!$admin || in_array((int) ($admin->role_id ?? 0), [3, 4], true)) {
            return false;
        }
        if ($this->permissions === null) {
            $this->permissions = (array) $admin->allPermissions;
        }
        return in_array($permission, $this->permissions, true);
    }

    private function deny(string $permission)
    {
        return $this->can($permission) ? null : CommonHelper::responseError('unauthorized');
    }

    /** `module_id` = id → that module only; empty / `all` → every module. */
    private function moduleFilter(Builder $q, Request $request, string $table): Builder
    {
        $module = $request->input('module_id');
        if ($module !== null && $module !== '' && $module !== 'all' && (int) $module > 0) {
            $q->where($table . '.module_id', (int) $module);
        }
        return $q;
    }

    /**
     * One page of a tab: search across $searchCols, newest first, `limit` (≤100) per page.
     * $grouped: the query has GROUP BY, so it is counted as a sub-query.
     */
    private function page(Request $request, Builder $q, array $searchCols, string $orderCol, ?callable $map = null, bool $grouped = false)
    {
        $search = trim((string) $request->input('search', ''));
        if ($search !== '') {
            $q->where(function ($w) use ($searchCols, $search) {
                foreach ($searchCols as $col) {
                    $w->orWhere($col, 'like', '%' . $search . '%');
                }
            });
        }

        $total = $grouped ? DB::query()->fromSub((clone $q), 't')->count() : (clone $q)->count();
        $limit = min(100, max(1, (int) $request->input('limit', 10)));
        $page = max(1, (int) $request->input('page', 1));

        $sortDir = strtolower((string) $request->input('sort_dir')) === 'asc' ? 'asc' : 'desc';
        $rows = $q->orderBy($orderCol, $sortDir)->offset(($page - 1) * $limit)->limit($limit)->get();
        if ($map) {
            $rows = $rows->map($map)->values();
        }

        return CommonHelper::responseWithData($rows, $total);
    }

    private function ordersQuery(): Builder
    {
        return DB::table('orders')->whereNull('orders.deleted_at')
            ->leftJoin('modules', 'modules.id', '=', 'orders.module_id')
            ->select('orders.id', 'orders.orders_id as order_number', 'orders.final_total', 'orders.payment_method', 'orders.active_status',
                'orders.order_type', 'orders.created_at', 'orders.module_id', 'modules.name as module_name',
                DB::raw('(SELECT SUM(oi.quantity) FROM order_items oi WHERE oi.order_id = orders.id AND oi.deleted_at IS NULL) as items_count'),
                DB::raw("(SELECT GROUP_CONCAT(oi.product_name SEPARATOR ', ') FROM order_items oi WHERE oi.order_id = orders.id AND oi.deleted_at IS NULL) as items_preview"));
    }

    private function orderRow($r)
    {
        $r->final_total = round((float) $r->final_total, 2);
        $r->items_count = (int) ($r->items_count ?? 0);
        $r->active_status = (int) $r->active_status;
        return $r;
    }

    private function productRow($r)
    {
        if (property_exists($r, 'image')) {
            $r->image_url = $r->image ? (preg_match('#^https?://#', $r->image) ? $r->image : \App\Helpers\MediaStorage::url($r->image)) : null;
        }
        foreach (['price', 'discounted_price'] as $k) {
            if (property_exists($r, $k) && $r->$k !== null) $r->$k = round((float) $r->$k, 2);
        }
        if (property_exists($r, 'stock')) {
            $r->stock = (int) ($r->is_unlimited_stock ?? 0) ? null : (int) $r->stock; // null = unlimited
        }
        return $r;
    }

    private function withdrawalsPage(Request $request, string $type, $id)
    {
        $q = DB::table('withdrawal_requests')->where('type', $type)->where('type_id', $id)
            ->select('id', 'amount', 'message', 'status', 'remark', 'device_type', 'receipt_image', 'created_at', 'updated_at');
        return $this->page($request, $q, ['message', 'remark'], 'id', function ($r) {
            $r->receipt_url = $r->receipt_image ? \App\Helpers\MediaStorage::url($r->receipt_image) : null;
            return $r;
        });
    }

    /** Last 12 months: labels, count and amount per month (zero-filled). */
    private function monthly(Builder $q, string $dateCol, string $amountCol, string $countExpr): array
    {
        $from = Carbon::now()->startOfMonth()->subMonths(11);
        $rows = $q->where($dateCol, '>=', $from)
            ->selectRaw("DATE_FORMAT($dateCol, '%Y-%m') ym, $countExpr cnt, SUM($amountCol) amt")
            ->groupBy('ym')->get()->keyBy('ym');

        $out = ['labels' => [], 'counts' => [], 'amounts' => []];
        for ($i = 0; $i < 12; $i++) {
            $m = $from->copy()->addMonths($i);
            $row = $rows->get($m->format('Y-m'));
            $out['labels'][] = $m->format('M y');
            $out['counts'][] = (int) ($row->cnt ?? 0);
            $out['amounts'][] = round((float) ($row->amt ?? 0), 2);
        }
        return $out;
    }

    private function statusBreakdown(Builder $q, string $col = 'active_status', string $countExpr = '*'): array
    {
        $names = DB::table('order_status_lists')->pluck('status', 'id');
        return $q->selectRaw("$col sid, COUNT($countExpr) cnt")->groupBy('sid')->orderBy('sid')->get()
            ->map(fn ($r) => ['id' => (int) $r->sid, 'name' => $names[(int) $r->sid] ?? (string) $r->sid, 'count' => (int) $r->cnt])
            ->values()->all();
    }

    private function topProducts(Builder $items, Request $request, bool $moduleFilter = true): array
    {
        if ($moduleFilter) $this->moduleFilter($items, $request, 'orders');
        return $items->selectRaw('order_items.product_id, MAX(order_items.product_name) name, SUM(order_items.quantity) qty, SUM(order_items.sub_total) amount')
            ->groupBy('order_items.product_id')->orderByDesc('qty')->limit(5)->get()
            ->map(fn ($r) => ['product_id' => (int) $r->product_id, 'name' => $r->name, 'qty' => (int) $r->qty, 'amount' => round((float) $r->amount, 2)])
            ->all();
    }

    private function topCategories(Builder $items, Request $request, bool $moduleFilter = true): array
    {
        if ($moduleFilter) $this->moduleFilter($items, $request, 'orders');
        return $items->join('products', 'products.id', '=', 'order_items.product_id')
            ->join('categories', 'categories.id', '=', 'products.category_id')
            ->selectRaw('categories.id, MAX(categories.name) name, SUM(order_items.quantity) qty, SUM(order_items.sub_total) amount')
            ->groupBy('categories.id')->orderByDesc('qty')->limit(5)->get()
            ->map(fn ($r) => ['id' => (int) $r->id, 'name' => $r->name, 'qty' => (int) $r->qty, 'amount' => round((float) $r->amount, 2)])
            ->all();
    }

    private function currency(): string
    {
        return (string) (Setting::get_value('currency') ?? '$');
    }

    private function maskContact(object $o): void
    {
        if (!isDemoMode()) return;
        if (!empty($o->mobile)) $o->mobile = $this->maskMobile($o->mobile);
        if (!empty($o->email)) {
            [$name, $domain] = array_pad(explode('@', $o->email, 2), 2, '');
            $o->email = substr($name, 0, 2) . str_repeat('*', max(3, strlen($name) - 2)) . ($domain ? '@' . $domain : '');
        }
    }

    /** Always masked (not only in demo mode): last 4 digits stay. */
    private function maskAlways($mobile)
    {
        $m = (string) $mobile;
        if ($m === '') return $mobile;
        return strlen($m) > 4 ? str_repeat('*', strlen($m) - 4) . substr($m, -4) : '****';
    }

    private function maskMobile($mobile)
    {
        if (!isDemoMode() || !$mobile) return $mobile;
        $m = (string) $mobile;
        return strlen($m) > 4 ? str_repeat('*', strlen($m) - 4) . substr($m, -4) : '****';
    }
}
