<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Role;
use App\Support\AdminZones;
use App\Models\Setting;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Mpdf\Mpdf;

/**
 * Admin and seller reports (Reports > Sales, Orders, Products, …).
 *
 * Every figure is built from the seller's own order lines (order_items.seller_id), because sellers own
 * the products and one order can hold several sellers' items. "All sellers" (admin only) is the sum of
 * every seller. A seller login is always locked to its own seller; delivery boys get nothing.
 *
 * GET  reports/{type}            ?period=&start_date=&end_date=&order_type=&seller_id=
 * GET  reports/{type}/export     same filters + format=csv|pdf
 * (the seller panel uses seller/reports/{type} with the same handler)
 */
class ReportsApiController extends Controller
{
    /** type => [method, title translation key] */
    public const REPORTS = [
        'sales'      => ['sales', 'sales_report'],
        'orders'     => ['ordersByStatus', 'orders_report'],
        'products'   => ['products', 'product_performance'],
        'customers'  => ['customers', 'customer_report'],
        'inventory'  => ['inventory', 'inventory_report'],
        'returns'    => ['returns', 'returns_refunds'],
        'delivery'   => ['delivery', 'delivery_boy_report'],
        'payment'    => ['payment', 'payment_report'],
        'category'   => ['category', 'category_report'],
        'promo'      => ['promo', 'promo_report'],
        'tax'        => ['tax', 'tax_report'],
        'tax_orders' => ['taxOrders', 'order_wise_tax_report'],
    ];

    private const COMPLETED = [6, 11];     // Delivered, Picked Up
    private const RETURN_REFUNDED = [2, 8]; // Approved, Returned to Seller
    private const CANCELLED = 7;
    private const RETURNED = 8;
    private const PAYMENT_PENDING = 1;
    private const COD_OPEN = [2, 3, 4, 5, 9, 10]; // Received, Processed, Shipped, Out For Delivery, Pickup pending / ready: COD not collected yet
    private const RETURN_STATUS = [
        1 => 'Pending', 2 => 'Approved', 3 => 'Rejected', 4 => 'Delivery Boy Assigned',
        5 => 'Out for Pickup', 6 => 'Received from Customer', 7 => 'Cancelled', 8 => 'Returned to Seller',
    ];

    /* ===================================================================== entry points */

    public function show(Request $request, string $type)
    {
        if (!isset(self::REPORTS[$type])) {
            return CommonHelper::responseError(__('invalid_report_type'));
        }
        $sc = $this->scope($request);
        if (isset($sc['error'])) {
            return response()->json(['status' => 0, 'message' => $sc['error'], 'data' => []], 403);
        }
        $payload = $this->{self::REPORTS[$type][0]}($request, $sc);
        return CommonHelper::responseWithData($this->envelope($sc, $type, $payload));
    }

    public function export(Request $request, string $type)
    {
        if (!isset(self::REPORTS[$type])) {
            return CommonHelper::responseError(__('invalid_report_type'));
        }
        $sc = $this->scope($request);
        if (isset($sc['error'])) {
            return response()->json(['status' => 0, 'message' => $sc['error'], 'data' => []], 403);
        }
        $format = strtolower((string) $request->input('format', 'csv'));
        if (!in_array($format, ['csv', 'pdf'], true)) {
            return CommonHelper::responseError(__('invalid_export_format'));
        }

        $data = $this->envelope($sc, $type, $this->{self::REPORTS[$type][0]}($request, $sc));
        $columns = $this->exportColumns($request);
        $title = $this->label(self::REPORTS[$type][1]);
        $file = str_replace(' ', '-', strtolower($title)) . '-' . now()->format('Y-m-d');

        return $format === 'pdf'
            ? $this->pdf($title, $data, $columns, $file)
            : $this->csv($title, $data, $columns, $file);
    }

    /* ===================================================================== scope & filters */

    /**
     * Module, seller, date range (+ previous range for trends) and order type for this request.
     */
    private function scope(Request $request): array
    {
        $user = auth()->user();
        $sellerId = null;
        if ((int) $user->role_id === Role::$roleSeller) {
            $sellerId = optional($user->seller)->id;
            if (!$sellerId) {
                return ['error' => __('unauthorized')];
            }
        } elseif ((int) $user->role_id === Role::$roleDeliveryBoy) {
            return ['error' => __('unauthorized')];
        } elseif ((int) $request->input('seller_id') > 0) {
            $sellerId = (int) $request->input('seller_id');
        }

        $moduleId = (int) ($request->header('X-Module-Id') ?: 1);
        [$period, $s, $e, $notice] = array_pad($this->range($request), 4, null);
        [$ps, $pe] = ($s && $e) ? [$s->copy()->subDays($s->diffInDays($e) + 1)->startOfDay(), $s->copy()->subSecond()] : [null, null];

        $orderType = $request->input('order_type', 'all');
        if (!in_array($orderType, ['all', 'doorstep', 'express', 'selfpickup'], true)) {
            $orderType = 'all';
        }

        return [
            'module' => $moduleId, 'seller' => $sellerId, 'is_seller_user' => (int) $user->role_id === Role::$roleSeller,
            'period' => $period, 's' => $s, 'e' => $e, 'ps' => $ps, 'pe' => $pe, 'order_type' => $orderType,
            'notice' => $notice,
        ];
    }

    private function range(Request $request): array
    {
        $period = $request->input('period', 'last_30_days');
        $now = Carbon::now();
        switch ($period) {
            case 'today': return [$period, $now->copy()->startOfDay(), $now->copy()->endOfDay()];
            case 'yesterday': return [$period, $now->copy()->subDay()->startOfDay(), $now->copy()->subDay()->endOfDay()];
            case 'last_7_days': return [$period, $now->copy()->subDays(6)->startOfDay(), $now->copy()->endOfDay()];
            case 'this_month': return [$period, $now->copy()->startOfMonth(), $now->copy()->endOfDay()];
            case 'last_month': return [$period, $now->copy()->subMonthNoOverflow()->startOfMonth(), $now->copy()->subMonthNoOverflow()->endOfMonth()];
            case 'this_year': return [$period, $now->copy()->startOfYear(), $now->copy()->endOfDay()];
            case 'all': return [$period, null, null];
            case 'custom':
                try {
                    if ($request->filled('start_date') && $request->filled('end_date')) {
                        $s = Carbon::parse($request->input('start_date'))->startOfDay();
                        $e = Carbon::parse($request->input('end_date'))->endOfDay();
                        if ($s->lte($e)) {
                            return [$period, $s, $e];
                        }
                        // End before start: swap them, as the calendar picker does, and say so (ADMIN-66).
                        return [$period, $e->copy()->startOfDay(), $s->copy()->endOfDay(), 'report_dates_swapped'];
                    }
                } catch (\Throwable $ex) {
                }
                // Missing or unreadable dates: show the default range and say so.
                return ['last_30_days', $now->copy()->subDays(29)->startOfDay(), $now->copy()->endOfDay(), 'report_dates_invalid'];
            default: return ['last_30_days', $now->copy()->subDays(29)->startOfDay(), $now->copy()->endOfDay()];
        }
    }

    /** Order lines of this module (and seller), in the range, of the chosen order type. */
    private function items(array $sc, bool $previous = false)
    {
        $q = DB::table('order_items as oi')
            ->join('orders as o', 'o.id', '=', 'oi.order_id')
            ->where('o.module_id', $sc['module']);
        if ($sc['seller']) {
            $q->where('oi.seller_id', $sc['seller']);
        }
        $this->limitToZones($q);
        [$s, $e] = $previous ? [$sc['ps'], $sc['pe']] : [$sc['s'], $sc['e']];
        if ($s && $e) {
            $q->whereBetween('o.created_at', [$s, $e]);
        }
        $this->applyOrderType($q, $sc['order_type']);
        return $q;
    }

    /** Orders of this module in the range that contain at least one of the seller's lines. */
    private function ordersQuery(array $sc)
    {
        $q = DB::table('orders as o')->where('o.module_id', $sc['module']);
        $this->limitToZones($q);
        if ($sc['s'] && $sc['e']) {
            $q->whereBetween('o.created_at', [$sc['s'], $sc['e']]);
        }
        if ($sc['seller']) {
            $q->whereExists(fn ($w) => $w->select(DB::raw(1))->from('order_items as si')
                ->whereColumn('si.order_id', 'o.id')->where('si.seller_id', $sc['seller']));
        }
        $this->applyOrderType($q, $sc['order_type']);
        return $q;
    }

    /** Zone logins: only orders the Order model's zone scope allows (same rule as the order lists). */
    private function limitToZones($q): void
    {
        if (AdminZones::ids()) {
            $q->whereIn('o.id', Order::withoutGlobalScope('module')->select('orders.id'));
        }
    }

    private function applyOrderType($q, string $type): void
    {
        if ($type === 'selfpickup') {
            $q->where('o.order_type', 'selfpickup');
        } elseif ($type === 'express') {
            $q->where('o.slot_type', 'express');
        } elseif ($type === 'doorstep') {
            $q->where('o.order_type', '!=', 'selfpickup')->where(fn ($w) => $w->whereNull('o.slot_type')->orWhere('o.slot_type', '!=', 'express'));
        }
    }

    private function completed($q)
    {
        return $q->whereIn('oi.active_status', self::COMPLETED);
    }

    /** Inventory: a unit price above this is treated as a typing error and left out of the stock value. */
    private const MAX_SANE_PRICE = 100000000;

    private const UNIT = 'IF(oi.discounted_price > 0, oi.discounted_price, oi.price)';

    /*
     * One money rule for every report (ADMIN-73/89/93), each part rounded once per order line so rows add up:
     *   revenue (incl. tax) = order_items.sub_total = (unit price + unit tax) x qty
     *   tax                 = order_items.tax_amount x qty
     *   net revenue         = (unit price + add-on price) x qty   (= revenue - tax; the add-ons picked on the line are in
     *                         order_items.sub_total, so they are in the net too)
     *   cost                = purchase price x qty
     *   profit              = net revenue - cost;   margin % = profit / net revenue
     */
    private const LINE_NET = 'ROUND((' . self::UNIT . ' + COALESCE(oi.addon_price, 0)) * oi.quantity, 2)';
    private const LINE_TAX = 'ROUND(oi.tax_amount * oi.quantity, 2)';
    private const LINE_COST = 'ROUND(COALESCE(pv.purchase_price,0) * oi.quantity, 2)';

    /* ===================================================================== 1. sales */

    private function sales(Request $request, array $sc): array
    {
        $tot = fn ($prev) => $this->completed($this->items($sc, $prev))
            ->selectRaw('COALESCE(SUM(oi.sub_total),0) revenue, COUNT(DISTINCT oi.order_id) orders, COALESCE(SUM(oi.quantity),0) units')->first();
        $cur = $tot(false);
        $prev = $sc['ps'] ? $tot(true) : null;

        $money = $this->completed($this->items($sc))
            ->leftJoin('product_variants as pv', 'pv.id', '=', 'oi.product_variant_id')
            ->selectRaw('COALESCE(SUM(' . self::LINE_TAX . '),0) tax, COALESCE(SUM(' . self::LINE_NET . '),0) net,
                COALESCE(SUM(' . self::LINE_NET . ' - ' . self::LINE_COST . '),0) profit')->first();
        $refunds = (float) $this->items($sc)->sum('oi.refund_amount');

        $fmt = $this->bucketFormat($sc);
        $series = $this->completed($this->items($sc))
            ->selectRaw("DATE_FORMAT(o.created_at, '{$fmt}') period, COUNT(DISTINCT oi.order_id) orders, SUM(oi.sub_total) revenue")
            ->groupBy('period')->orderBy('period')->get()->keyBy('period');
        $rows = [];
        foreach ($this->buckets($sc, $series->keys()->all()) as $period) {
            $r = $series[$period] ?? null;
            $orders = (int) ($r->orders ?? 0);
            $revenue = round((float) ($r->revenue ?? 0), 2);
            $rows[] = ['period' => $period, 'orders' => $orders, 'revenue' => $revenue, 'aov' => $orders ? round($revenue / $orders, 2) : 0];
        }

        $modes = [];
        foreach (['doorstep' => 'home_delivery', 'express' => 'quick_delivery', 'selfpickup' => 'self_pickup'] as $mode => $label) {
            $m = $this->completed($this->items(array_merge($sc, ['order_type' => $mode])))
                ->selectRaw('COALESCE(SUM(oi.sub_total),0) revenue, COUNT(DISTINCT oi.order_id) orders')->first();
            $modes[] = ['mode' => $mode, 'label' => $label, 'revenue' => round((float) $m->revenue, 2), 'orders' => (int) $m->orders];
        }

        $summary = [
            $this->kpi('revenue_incl_tax', round($cur->revenue, 2), 'money', $this->trend($cur->revenue, $prev->revenue ?? null)),
            $this->kpi('completed_orders', (int) $cur->orders, 'number', $this->trend($cur->orders, $prev->orders ?? null)),
            $this->kpi('average_order_value', $cur->orders ? round($cur->revenue / $cur->orders, 2) : 0, 'money'),
            $this->kpi('units_sold', (int) $cur->units),
            $this->kpi('tax_collected', round($money->tax, 2), 'money'),
            $this->kpi('net_revenue_excl_tax', round($money->net, 2), 'money'),
            $this->kpi('gross_profit', round($money->profit, 2), 'money'),
            $this->kpi('margin', $this->share($money->profit, $money->net), 'percent'),
            $this->kpi('refunds', round($refunds, 2), 'money'),
        ];
        if (!$sc['seller']) {
            // Whole-order amounts are only exact when no seller is picked.
            $orderMoney = $this->ordersQuery($sc)->whereIn('o.active_status', self::COMPLETED)
                ->selectRaw('COALESCE(SUM(o.delivery_charge),0) delivery, COALESCE(SUM(o.promo_discount),0) + COALESCE(SUM(o.discount),0) discount')->first();
            $summary[] = $this->kpi('delivery_charges', round($orderMoney->delivery, 2), 'money');
            $summary[] = $this->kpi('discount_given', round($orderMoney->discount, 2), 'money');
        }

        return ['summary' => $summary, 'rows' => $rows, 'mode_breakdown' => $modes];
    }

    /* ===================================================================== 2. orders by status */

    private function ordersByStatus(Request $request, array $sc): array
    {
        $names = $this->statusNames();
        $byStatus = $this->items($sc)
            ->selectRaw('oi.active_status status_id, COUNT(DISTINCT oi.order_id) orders, COUNT(*) items')
            ->groupBy('oi.active_status')->get();
        $totalItems = (int) $byStatus->sum('items');
        $totalOrders = (int) $this->items($sc)->distinct()->count('oi.order_id');

        $rows = $byStatus->map(fn ($r) => [
            'status_id' => (int) $r->status_id,
            'status' => $names[$r->status_id] ?? ('#' . $r->status_id),
            'orders' => (int) $r->orders,
            'items' => (int) $r->items,
            'share' => $this->share($r->items, $totalItems),
        ])->sortByDesc('items')->values()->all();

        $items = fn (array $ids) => (int) $byStatus->filter(fn ($r) => in_array((int) $r->status_id, $ids, true))->sum('items');
        $delivered = $items(self::COMPLETED);
        $cancelled = $items([self::CANCELLED]);
        $returned = $items([self::RETURNED]);

        $prevOrders = $sc['ps'] ? (int) $this->items($sc, true)->distinct()->count('oi.order_id') : null;

        return [
            'summary' => [
                $this->kpi('total_orders', $totalOrders, 'number', $this->trend($totalOrders, $prevOrders)),
                $this->kpi('total_items', $totalItems),
                $this->kpi('delivered_items', $delivered),
                $this->kpi('in_progress', max($totalItems - $delivered - $cancelled - $returned, 0)),
                $this->kpi('cancelled', $cancelled),
                $this->kpi('returned', $returned),
                $this->kpi('fulfilment_rate', $this->share($delivered, $totalItems), 'percent'),
            ],
            'rows' => $rows,
        ];
    }

    /* ===================================================================== 3. product performance */

    private function products(Request $request, array $sc): array
    {
        $rows = $this->completed($this->items($sc))
            ->leftJoin('product_variants as pv', 'pv.id', '=', 'oi.product_variant_id')
            ->leftJoin('products as p', 'p.id', '=', 'oi.product_id')
            ->leftJoin('sellers as sl', 'sl.id', '=', 'oi.seller_id')
            ->selectRaw('oi.product_variant_id, MAX(oi.product_id) product_id, MAX(oi.product_name) product_name,
                MAX(oi.variant_name) variant_name, MAX(p.image) image, MAX(COALESCE(sl.store_name, sl.name)) seller,
                SUM(oi.quantity) units, COUNT(DISTINCT oi.order_id) orders, SUM(oi.sub_total) revenue,
                SUM(' . self::LINE_TAX . ') tax, SUM(' . self::LINE_NET . ') net_sales, SUM(' . self::LINE_COST . ') cost')
            ->groupBy('oi.product_variant_id')->orderByDesc('revenue')->get();

        // revenue - tax = net revenue; net revenue - cost = profit (ADMIN-73).
        $list = $rows->map(function ($r) {
            $net = round((float) $r->net_sales, 2);
            $cost = round((float) $r->cost, 2);
            return [
                'link_id' => (int) $r->product_id,
                'name' => trim($r->product_name . ($r->variant_name ? ' (' . $r->variant_name . ')' : '')),
                'image' => $r->image ? \App\Helpers\MediaStorage::url($r->image) : null,
                'seller' => $r->seller,
                'units' => (int) $r->units,
                'orders' => (int) $r->orders,
                'revenue' => round((float) $r->revenue, 2),
                'tax' => round((float) $r->tax, 2),
                'net_revenue' => $net,
                'cost' => $cost,
                'profit' => round($net - $cost, 2),
                'margin' => $this->share($net - $cost, $net),
            ];
        })->all();

        $revenue = array_sum(array_column($list, 'revenue'));
        $profit = array_sum(array_column($list, 'profit'));
        $net = array_sum(array_column($list, 'net_revenue'));
        return [
            'summary' => [
                $this->kpi('products_sold', count($list)),
                $this->kpi('units_sold', array_sum(array_column($list, 'units'))),
                $this->kpi('revenue_incl_tax', round($revenue, 2), 'money'),
                $this->kpi('tax', round(array_sum(array_column($list, 'tax')), 2), 'money'),
                $this->kpi('net_revenue_excl_tax', round($net, 2), 'money'),
                $this->kpi('gross_profit', round($profit, 2), 'money'),
                $this->kpi('margin', $this->share($profit, $net), 'percent'),
            ],
            'rows' => $list,
        ];
    }

    /* ===================================================================== 4. customers */

    private function customers(Request $request, array $sc): array
    {
        $rows = $this->completed($this->items($sc))
            ->leftJoin('users as u', 'u.id', '=', 'o.user_id')
            ->selectRaw('o.user_id, MAX(u.name) name, MAX(COALESCE(u.mobile, o.mobile)) mobile, MAX(u.email) email,
                COUNT(DISTINCT oi.order_id) orders, SUM(oi.sub_total) spent, MAX(o.created_at) last_order')
            ->groupBy('o.user_id')->orderByDesc('spent')->get();

        // A seller whose "customer details" switch is off gets no name, mobile or email here, as on the orders screens.
        $hideCustomer = !CommonHelper::sellerMaySeeCustomerDetails();
        $list = $rows->map(fn ($r) => [
            'link_id' => (int) $r->user_id,
            'name' => $hideCustomer ? '#' . $r->user_id : ($r->name ?: ('#' . $r->user_id)),
            'mobile' => $hideCustomer ? null : $r->mobile,
            'email' => $hideCustomer ? null : $r->email,
            'orders' => (int) $r->orders,
            'spent' => round((float) $r->spent, 2),
            'aov' => $r->orders ? round($r->spent / $r->orders, 2) : 0,
            'last_order' => $r->last_order ? substr($r->last_order, 0, 10) : null,
        ])->all();

        $spent = array_sum(array_column($list, 'spent'));
        $orders = array_sum(array_column($list, 'orders'));
        $newCustomers = (int) DB::table('users')->when($sc['s'], fn ($q) => $q->whereBetween('created_at', [$sc['s'], $sc['e']]))
            ->whereIn('id', $rows->pluck('user_id'))->count();
        return [
            'summary' => [
                $this->kpi('customers', count($list)),
                $this->kpi('total_spent', round($spent, 2), 'money'),
                $this->kpi('average_order_value', $orders ? round($spent / $orders, 2) : 0, 'money'),
                $this->kpi('orders_per_customer', count($list) ? round($orders / count($list), 1) : 0),
                $this->kpi('new_customers', $newCustomers),
            ],
            'rows' => $list,
        ];
    }

    /* ===================================================================== 5. inventory (right now) */

    private function inventory(Request $request, array $sc): array
    {
        $limit = (int) (Setting::get_value('low_stock_limit') ?: 0);
        $q = DB::table('product_variants as pv')
            ->join('products as p', 'p.id', '=', 'pv.product_id')
            ->leftJoin('sellers as sl', 'sl.id', '=', 'p.seller_id')
            ->leftJoin('attribute_values as av', 'av.id', '=', 'pv.attribute_value_id')
            ->where('p.module_id', $sc['module'])
            ->whereNull('p.deleted_at')->whereNull('pv.deleted_at');
        if ($sc['seller']) {
            $q->where('p.seller_id', $sc['seller']);
        }
        $rows = $q->selectRaw('pv.id, p.id product_id, p.name, p.image, pv.measurement, av.value variant_title, p.is_unlimited_stock, pv.stock,
                pv.price, pv.discounted_price, pv.purchase_price, COALESCE(sl.store_name, sl.name) seller')
            ->orderBy('p.name')->get();

        $counts = ['in_stock' => 0, 'low_stock' => 0, 'out_of_stock' => 0, 'unlimited' => 0];
        $value = 0;
        $skipped = 0;
        $list = [];
        foreach ($rows as $r) {
            $stock = (float) $r->stock;
            $state = (int) $r->is_unlimited_stock === 1 ? 'unlimited'
                : ($stock <= 0 ? 'out_of_stock' : ($stock <= $limit ? 'low_stock' : 'in_stock'));
            $counts[$state]++;
            $unit = (float) ($r->discounted_price > 0 ? $r->discounted_price : $r->price);
            // Stock is valued at cost (purchase price); the selling price when no cost is set (ADMIN-79).
            $cost = round((float) $r->purchase_price > 0 ? (float) $r->purchase_price : $unit, 2);
            $stockValue = $state === 'unlimited' ? 0 : round(max($stock, 0) * $cost, 2);
            // Guard: a price typed by mistake (e.g. 1e25) must not blow up the total; such rows are
            // still listed but left out of the Stock value card.
            if ($cost > self::MAX_SANE_PRICE || $unit > self::MAX_SANE_PRICE) {
                $skipped++;
            } else {
                $value += $stockValue;
            }
            // Variant title as on the Sales / Product reports ("Alphonso Mango (2 kg)"), ADMIN-78.
            $variant = $r->variant_title ?: ($r->measurement ? rtrim(rtrim(number_format((float) $r->measurement, 3, '.', ''), '0'), '.') : '');
            $list[] = [
                'link_id' => (int) $r->product_id,
                'name' => trim($r->name . ($variant !== '' ? ' (' . $variant . ')' : '')),
                'image' => $r->image ? \App\Helpers\MediaStorage::url($r->image) : null,
                'seller' => $r->seller,
                'stock' => $state === 'unlimited' ? null : $stock + 0,
                'min_alert' => $limit,
                'state' => $state,
                'unit_price' => round($unit, 2),
                'cost_price' => $cost,
                'stock_value' => $stockValue,
            ];
        }
        $state = $request->input('state');
        if ($state && isset($counts[$state])) {
            $list = array_values(array_filter($list, fn ($r) => $r['state'] === $state));
        }

        return [
            'summary' => array_merge([
                $this->kpi('total_stock_items', count($rows)),
                $this->kpi('in_stock', $counts['in_stock']),
                $this->kpi('low_stock', $counts['low_stock']),
                $this->kpi('out_of_stock', $counts['out_of_stock']),
                $this->kpi('stock_value_at_cost', round($value, 2), 'money'),
            ], $skipped ? [$this->kpi('left_out_price_check', $skipped)] : []),
            'rows' => $list,
            'states' => $counts,
        ];
    }

    /* ===================================================================== 6. returns & refunds */

    private function returns(Request $request, array $sc): array
    {
        $q = DB::table('return_requests as rr')
            ->join('order_items as oi', 'oi.id', '=', 'rr.order_item_id')
            ->join('orders as o', 'o.id', '=', 'oi.order_id')
            ->leftJoin('users as u', 'u.id', '=', 'rr.user_id')
            ->where('o.module_id', $sc['module']);
        $this->limitToZones($q);
        if ($sc['seller']) {
            $q->where('oi.seller_id', $sc['seller']);
        }
        if ($sc['s']) {
            $q->whereBetween('rr.created_at', [$sc['s'], $sc['e']]);
        }
        $this->applyOrderType($q, $sc['order_type']);
        $rows = $q->selectRaw('rr.id, rr.order_id, rr.order_item_id, rr.user_id, u.name customer, oi.product_id, oi.product_name, oi.variant_name,
                oi.quantity, rr.reason, rr.status, oi.refund_amount, rr.created_at')
            ->orderByDesc('rr.id')->get();

        // Refunded amount (ADMIN-83): what was saved on the line, else the wallet credit for the returned
        // item, else (approved / returned to seller with nothing recorded) the refund the item is due.
        $credits = DB::table('wallet_transactions')->whereIn('order_item_id', $rows->pluck('order_item_id')->filter())
            ->where('type', 'credit')->groupBy('order_item_id')->selectRaw('order_item_id, SUM(amount) amount')->pluck('amount', 'order_item_id');
        $refundOf = function ($r) use ($credits) {
            if ((float) $r->refund_amount > 0) {
                return (float) $r->refund_amount;
            }
            if (isset($credits[$r->order_item_id])) {
                return (float) $credits[$r->order_item_id];
            }
            if (in_array((int) $r->status, self::RETURN_REFUNDED, true)) {
                $item = \App\Models\OrderItem::find($r->order_item_id);
                $order = $item ? \App\Models\Order::find($item->order_id) : null;
                return (float) CommonHelper::calculateRefundAmountForOrderItem($order, $item);
            }
            return 0.0;
        };

        $hideCustomer = !CommonHelper::sellerMaySeeCustomerDetails();
        $list = $rows->map(fn ($r) => [
            'id' => (int) $r->id,
            'order_id' => (int) $r->order_id,
            'customer' => $hideCustomer ? '#' . $r->user_id : $r->customer,
            'customer_id' => (int) $r->user_id,
            'product' => trim($r->product_name . ($r->variant_name ? ' (' . $r->variant_name . ')' : '')),
            'product_id' => (int) $r->product_id,
            'quantity' => (int) $r->quantity,
            'reason' => $r->reason,
            'status_id' => (int) $r->status,
            'status' => self::RETURN_STATUS[(int) $r->status] ?? ('#' . $r->status),
            'refund_amount' => round($refundOf($r), 2),
            'date' => substr((string) $r->created_at, 0, 10),
        ])->all();

        $by = collect($list)->groupBy('status');
        $statusChart = $by->map(fn ($g, $name) => ['status' => $name, 'count' => $g->count()])->values()->all();
        $completedItems = (int) $this->completed($this->items($sc))->count();
        $sum = fn (array $ids) => collect($list)->whereIn('status_id', $ids)->count();
        return [
            'summary' => [
                $this->kpi('total_returns', count($list)),
                // Pending = waiting for a decision; pickups under way are counted on their own.
                $this->kpi('pending', $sum([1])),
                $this->kpi('pickup_in_progress', $sum([4, 5, 6])),
                $this->kpi('approved', $sum(self::RETURN_REFUNDED)),
                $this->kpi('rejected', $sum([3, 7])),
                $this->kpi('refund_amount', round(array_sum(array_column($list, 'refund_amount')), 2), 'money'),
                $this->kpi('return_rate', $this->share(count($list), $completedItems + count($list)), 'percent'),
            ],
            'rows' => $list,
            'chart_rows' => $statusChart,
        ];
    }

    /* ===================================================================== 7. delivery boys */

    private function delivery(Request $request, array $sc): array
    {
        $orders = $this->ordersQuery($sc)->whereNotNull('o.delivery_boy_id')->where('o.delivery_boy_id', '>', 0)
            ->selectRaw('o.delivery_boy_id, COUNT(*) assigned,
                SUM(o.active_status IN (6, 11)) delivered,
                SUM(CASE WHEN o.active_status IN (6, 11) THEN COALESCE(o.delivery_boy_bonus_amount,0) ELSE 0 END) earnings')
            ->groupBy('o.delivery_boy_id')->get()->keyBy('delivery_boy_id');

        $cash = DB::table('delivery_boy_transactions as t')
            ->whereIn('t.order_id', $this->ordersQuery($sc)->select('o.id'))
            ->where('t.type', 'COD')
            ->selectRaw('t.delivery_boy_id, SUM(t.amount) collected')->groupBy('t.delivery_boy_id')->pluck('collected', 'delivery_boy_id');

        $returnsQ = DB::table('return_requests as rr')->join('order_items as oi', 'oi.id', '=', 'rr.order_item_id')
            ->join('orders as o', 'o.id', '=', 'oi.order_id')->where('o.module_id', $sc['module'])->where('rr.delivery_boy_id', '>', 0);
        $this->limitToZones($returnsQ);
        if ($sc['seller']) {
            $returnsQ->where('oi.seller_id', $sc['seller']);
        }
        if ($sc['s']) {
            $returnsQ->whereBetween('rr.created_at', [$sc['s'], $sc['e']]);
        }
        $returns = $returnsQ->selectRaw('rr.delivery_boy_id, COUNT(*) n')->groupBy('rr.delivery_boy_id')->pluck('n', 'delivery_boy_id');

        $ids = collect($orders->keys())->merge($returns->keys())->unique()->values();
        $boys = DB::table('delivery_boys')->whereIn('id', $ids)->get(['id', 'name', 'mobile', 'cash_received'])->keyBy('id');

        $list = $ids->map(function ($id) use ($orders, $cash, $returns, $boys) {
            $o = $orders[$id] ?? null;
            $b = $boys[$id] ?? null;
            $assigned = (int) ($o->assigned ?? 0);
            $delivered = (int) ($o->delivered ?? 0);
            return [
                'link_id' => (int) $id,
                'name' => $b->name ?? ('#' . $id),
                'mobile' => $b->mobile ?? null,
                'assigned' => $assigned,
                'delivered' => $delivered,
                'success_rate' => $this->share($delivered, $assigned),
                'returns' => (int) ($returns[$id] ?? 0),
                'earnings' => round((float) ($o->earnings ?? 0), 2),
                'cash_collected' => round((float) ($cash[$id] ?? 0), 2),
                'cash_in_hand' => round((float) ($b->cash_received ?? 0), 2),
            ];
        })->sortByDesc('delivered')->values()->all();

        $assigned = array_sum(array_column($list, 'assigned'));
        $delivered = array_sum(array_column($list, 'delivered'));
        return [
            'summary' => [
                $this->kpi('delivery_staff', count($list)),
                $this->kpi('orders_assigned', $assigned),
                $this->kpi('orders_delivered', $delivered),
                $this->kpi('success_rate', $this->share($delivered, $assigned), 'percent'),
                $this->kpi('total_earnings', round(array_sum(array_column($list, 'earnings')), 2), 'money'),
                $this->kpi('cash_collected', round(array_sum(array_column($list, 'cash_collected')), 2), 'money'),
            ],
            'rows' => $list,
        ];
    }

    /* ===================================================================== 8. payment methods */

    private function payment(Request $request, array $sc): array
    {
        // Collected money: online / wallet orders are paid when placed; a COD order is collected only once it is Delivered or
        // Picked Up. COD that is still on its way (Received ... Out For Delivery, Ready for Pickup) is shown apart as "To be collected".
        $rows = $this->items($sc)->whereNotIn('oi.active_status', [self::CANCELLED, self::PAYMENT_PENDING, self::RETURNED])
            ->where(fn ($w) => $w->whereRaw("LOWER(COALESCE(o.payment_method, '')) != 'cod'")->orWhereIn('oi.active_status', self::COMPLETED))
            ->selectRaw("COALESCE(NULLIF(o.payment_method, ''), 'Unknown') method, COUNT(DISTINCT oi.order_id) orders, SUM(oi.sub_total) revenue")
            ->groupBy('method')->orderByDesc('revenue')->get();
        $rowsTotal = (float) $rows->sum('revenue');
        $toCollect = (float) $this->items($sc)->whereRaw("LOWER(COALESCE(o.payment_method, '')) = 'cod'")
            ->whereIn('oi.active_status', self::COD_OPEN)->sum('oi.sub_total');
        // A COD order that is still on its way may already be partly paid from the wallet (the whole-order amount, so only without a
        // seller filter). That part is money received: it counts as collected and is not left to collect. Without this it showed in
        // neither "Total collected" nor "To be collected".
        $openWallet = 0.0;
        if (!$sc['seller'] && $toCollect > 0) {
            $openWallet = min((float) $this->ordersQuery($sc)->whereRaw("LOWER(COALESCE(o.payment_method, '')) = 'cod'")
                ->whereIn('o.active_status', self::COD_OPEN)->sum('o.wallet_balance'), $toCollect);
        }
        $toCollect -= $openWallet;
        $total = $rowsTotal + $openWallet;
        // Same display name as the Orders list (txn_type_<method>, e.g. "PhonePe"), ADMIN-69.
        $list = $rows->map(fn ($r) => [
            'method' => $this->methodName($r->method),
            'orders' => (int) $r->orders,
            'revenue' => round((float) $r->revenue, 2),
            'share' => $this->share($r->revenue, $rowsTotal),
        ])->all();

        $of = fn (string $m) => $rows->first(fn ($r) => strtolower($r->method) === $m);
        $cod = $of('cod');
        $wallet = $of('wallet');
        // Wallet used = orders paid by wallet + the wallet part of orders paid partly by wallet (whole-order
        // amount, so only without a seller filter). Online = everything that is neither COD nor wallet.
        $walletUsed = (float) ($wallet->revenue ?? 0);
        if (!$sc['seller']) {
            $walletUsed += (float) $this->ordersQuery($sc)->whereNotIn('o.active_status', [self::CANCELLED, self::PAYMENT_PENDING])
                ->whereRaw('LOWER(o.payment_method) != ?', ['wallet'])->sum('o.wallet_balance');
        }
        $summary = [
            $this->kpi('total_orders', (int) $rows->sum('orders')),
            $this->kpi('total_collected', round($total, 2), 'money'),
            $this->kpi('cod_orders', (int) ($cod->orders ?? 0)),
            $this->kpi('cod_value', round((float) ($cod->revenue ?? 0), 2), 'money'),
            $this->kpi('to_be_collected', round($toCollect, 2), 'money'),
            $this->kpi('online_value', round(max($total - (float) ($cod->revenue ?? 0) - $walletUsed, 0), 2), 'money'),
            $this->kpi('wallet_used', round($walletUsed, 2), 'money'),
        ];
        return ['summary' => $summary, 'rows' => $list];
    }

    /* ===================================================================== 9. category */

    private function category(Request $request, array $sc): array
    {
        $rows = $this->completed($this->items($sc))
            ->leftJoin('products as p', 'p.id', '=', 'oi.product_id')
            ->leftJoin('categories as c', 'c.id', '=', 'p.category_id')
            ->leftJoin('product_variants as pv', 'pv.id', '=', 'oi.product_variant_id')
            ->selectRaw("COALESCE(c.name, 'Uncategorised') category, COUNT(DISTINCT oi.order_id) orders, SUM(oi.quantity) units,
                COUNT(DISTINCT oi.product_id) products, SUM(oi.sub_total) revenue,
                SUM(" . self::LINE_NET . ') net_revenue, SUM(' . self::LINE_NET . ' - ' . self::LINE_COST . ') profit')
            ->groupBy('category')->orderByDesc('revenue')->get();
        $total = (float) $rows->sum('revenue');
        $list = $rows->map(fn ($r) => [
            'category' => $r->category,
            'orders' => (int) $r->orders,
            'units' => (int) $r->units,
            'products' => (int) $r->products,
            'revenue' => round((float) $r->revenue, 2),
            'net_revenue' => round((float) $r->net_revenue, 2),
            'profit' => round((float) $r->profit, 2),
            'margin' => $this->share($r->profit, $r->net_revenue),
            'share' => $this->share($r->revenue, $total),
        ])->all();
        return [
            'summary' => [
                $this->kpi('categories_sold', count($list)),
                $this->kpi('revenue_incl_tax', round($total, 2), 'money'),
                $this->kpi('units_sold', (int) $rows->sum('units')),
                $this->kpi('top_category', $list[0]['category'] ?? '-', 'text'),
            ],
            'rows' => $list,
        ];
    }

    /* ===================================================================== 10. promo codes */

    private function promo(Request $request, array $sc): array
    {
        $orders = $this->ordersQuery($sc)->whereNotIn('o.active_status', [self::CANCELLED, self::PAYMENT_PENDING]);
        $ordersInPeriod = (int) (clone $orders)->count();

        // orders.promo_code is saved as "CODE(discount)" (e.g. WELCOME15(39.375)): grouping by that text listed one coupon once
        // per amount. The code is the coupon's own (promo_codes.promo_code), or the text before "(" for an old order without an id.
        $rows = (clone $orders)->where(fn ($w) => $w->where('o.promo_code_id', '>', 0)->orWhere('o.promo_code', '!=', ''))
            ->leftJoin('promo_codes as pc', 'pc.id', '=', 'o.promo_code_id')
            ->selectRaw("COALESCE(pc.promo_code, TRIM(SUBSTRING_INDEX(o.promo_code, '(', 1))) code, MAX(pc.id) promo_id, MAX(pc.message) message,
                MAX(pc.discount_type) discount_type, MAX(pc.status) status, MAX(pc.end_date) end_date,
                COUNT(*) uses, COUNT(DISTINCT o.user_id) users, SUM(o.promo_discount) discount, SUM(o.final_total) order_value")
            ->groupBy('code')->orderByDesc('discount')->get();

        $today = now()->toDateString();
        $list = $rows->map(fn ($r) => [
            'code' => $r->code,
            'title' => $r->message,
            'discount_type' => $r->discount_type ?: '-',
            'uses' => (int) $r->uses,
            'users' => (int) $r->users,
            'discount' => round((float) $r->discount, 2),
            'avg_discount' => $r->uses ? round($r->discount / $r->uses, 2) : 0,
            'order_value' => round((float) $r->order_value, 2),
            'active' => $r->promo_id && (int) $r->status === 1 && (!$r->end_date || substr($r->end_date, 0, 10) >= $today) ? 'active' : 'inactive',
        ])->all();

        $uses = array_sum(array_column($list, 'uses'));
        $discount = array_sum(array_column($list, 'discount'));
        return [
            'summary' => [
                $this->kpi('coupons_used', count($list)),
                $this->kpi('total_redemptions', $uses),
                $this->kpi('total_discount', round($discount, 2), 'money'),
                $this->kpi('average_discount', $uses ? round($discount / $uses, 2) : 0, 'money'),
                $this->kpi('orders_with_coupon', $this->share($uses, $ordersInPeriod), 'percent'),
            ],
            'rows' => $list,
        ];
    }

    /* ===================================================================== 11. tax summary */

    /**
     * Tax lines of completed (and returned) order items: one entry per tax component, from the
     * order_items.tax_breakdown snapshot, or the legacy tax_percentage/tax_amount when there is none.
     */
    private function taxLines(array $sc, ?callable $each = null): void
    {
        $q = $this->items($sc)->whereIn('oi.active_status', array_merge(self::COMPLETED, [self::RETURNED]))
            ->select('oi.id', 'oi.order_id', 'oi.quantity', 'oi.price', 'oi.discounted_price', 'oi.addon_price', 'oi.tax_amount',
                'oi.tax_percentage', 'oi.tax_breakdown', 'oi.sub_total', 'oi.active_status', 'o.created_at', 'o.user_id',
                'o.order_type', 'o.slot_type', 'o.active_status as order_status')
            ->orderBy('oi.id');
        foreach ($q->cursor() as $r) {
            $unit = (float) ($r->discounted_price > 0 ? $r->discounted_price : $r->price) + (float) ($r->addon_price ?? 0);   // add-ons are part of the line total
            $qty = (float) $r->quantity;
            // The line's tax is order_items.tax_amount x qty, rounded once (as on the Sales report). The
            // breakdown only splits it between its heads: its per-head amounts were each rounded (CGST 15.18 +
            // SGST 15.18 = 30.36 on a 30.35 tax), so taxable + tax did not equal the line total (ADMIN-89).
            $lineTax = round((float) $r->tax_amount * $qty, 2);
            $parts = [];
            $breakdown = $r->tax_breakdown ? json_decode($r->tax_breakdown, true) : null;
            if (is_array($breakdown) && $breakdown) {
                $weights = array_map(fn ($c) => (float) ($c['percentage'] ?? 0), $breakdown);
                if (array_sum($weights) <= 0) {
                    $weights = array_map(fn ($c) => (float) ($c['amount'] ?? 0), $breakdown);
                }
                $sumW = array_sum($weights);
                foreach (array_values($breakdown) as $i => $c) {
                    $share = $sumW > 0 ? $weights[$i] / $sumW : 1 / count($breakdown);
                    $parts[] = ['name' => (string) ($c['name'] ?? 'Tax'), 'rate' => round((float) ($c['percentage'] ?? 0), 3), 'tax' => $lineTax * $share];
                }
            } elseif ((float) $r->tax_amount > 0 || (float) $r->tax_percentage > 0) {
                $parts[] = ['name' => 'Tax', 'rate' => round((float) $r->tax_percentage, 3), 'tax' => $lineTax];
            }
            if ($parts) {
                $each($r, round($unit * $qty, 2), $parts, (int) $r->active_status === self::RETURNED);
            }
        }
    }

    private function tax(Request $request, array $sc): array
    {
        $heads = [];
        $series = [];
        $orders = [];
        $taxable = $collected = $reversed = 0.0;
        $fmt = $this->bucketFormat($sc) === '%Y-%m-%d' ? 'Y-m-d' : 'Y-m';

        $this->taxLines($sc, function ($r, $lineTaxable, $parts, $isReturned) use (&$heads, &$series, &$orders, &$taxable, &$collected, &$reversed, $fmt) {
            if (!$isReturned) {
                $taxable += $lineTaxable;
                $orders[$r->order_id] = true;
            }
            foreach ($parts as $p) {
                $key = $p['name'] . '|' . $p['rate'];
                $heads[$key] ??= ['tax_head' => $p['name'], 'rate' => $p['rate'], 'taxable_value' => 0, 'total_tax' => 0, 'reversed' => 0, 'orders' => []];
                if ($isReturned) {
                    $heads[$key]['reversed'] += $p['tax'];
                    $reversed += $p['tax'];
                    continue;
                }
                $heads[$key]['taxable_value'] += $lineTaxable;
                $heads[$key]['total_tax'] += $p['tax'];
                $heads[$key]['orders'][$r->order_id] = true;
                $collected += $p['tax'];
                $bucket = Carbon::parse($r->created_at)->format($fmt);
                $series[$bucket] = ($series[$bucket] ?? 0) + $p['tax'];
            }
        });

        $rows = array_values(array_map(fn ($h) => [
            'tax_head' => $h['tax_head'],
            'rate' => $h['rate'],
            'taxable_value' => round($h['taxable_value'], 2),
            'total_tax' => round($h['total_tax'], 2),
            'reversed' => round($h['reversed'], 2),
            'net_tax' => round($h['total_tax'] - $h['reversed'], 2),
            'orders' => count($h['orders']),
        ], $heads));
        usort($rows, fn ($a, $b) => $b['total_tax'] <=> $a['total_tax']);

        $chart = [];
        foreach ($this->buckets($sc, array_keys($series)) as $b) {
            $chart[] = ['period' => $b, 'tax' => round($series[$b] ?? 0, 2)];
        }
        ksort($series);
        $net = $collected - $reversed;
        return [
            'summary' => [
                $this->kpi('taxable_value', round($taxable, 2), 'money'),
                $this->kpi('tax_collected', round($collected, 2), 'money'),
                $this->kpi('tax_reversed', round($reversed, 2), 'money'),
                $this->kpi('net_tax_payable', round($net, 2), 'money'),
                $this->kpi('orders_with_tax', count($orders)),
                $this->kpi('effective_tax_rate', $taxable > 0 ? round(($net / $taxable) * 100, 2) : 0, 'percent'),
            ],
            'rows' => $rows,
            'chart_rows' => $chart,
        ];
    }

    /* ===================================================================== 12. order-wise tax */

    private function taxOrders(Request $request, array $sc): array
    {
        $filterName = (string) $request->input('tax_head', '');
        $filterRate = $request->filled('rate') ? round((float) $request->input('rate'), 3) : null;
        $names = $this->statusNames();
        $byOrder = [];

        $this->taxLines($sc, function ($r, $lineTaxable, $parts, $isReturned) use (&$byOrder, $names) {
            $o = &$byOrder[$r->order_id];
            $o ??= ['order_id' => (int) $r->order_id, 'date' => substr((string) $r->created_at, 0, 10), 'user_id' => (int) $r->user_id,
                'channel' => $r->order_type === 'selfpickup' ? 'self_pickup' : ($r->slot_type === 'express' ? 'quick_delivery' : 'home_delivery'),
                'taxable_value' => 0, 'total_tax' => 0, 'reversed_tax' => 0, 'line_total' => 0, 'components' => [],
                'status' => $names[$r->order_status] ?? ('#' . $r->order_status)];
            foreach ($parts as $p) {
                $label = $p['name'] . ' ' . rtrim(rtrim(number_format($p['rate'], 3, '.', ''), '0'), '.') . '%';
                $o['components'][$p['name'] . '|' . $p['rate']] = $label;
                if ($isReturned) {
                    $o['reversed_tax'] += $p['tax'];
                } else {
                    $o['total_tax'] += $p['tax'];
                }
            }
            if (!$isReturned) {
                $o['taxable_value'] += $lineTaxable;
                $o['line_total'] += (float) $r->sub_total;
            }
            unset($o);
        });

        if ($filterName !== '' || $filterRate !== null) {
            $byOrder = array_filter($byOrder, function ($o) use ($filterName, $filterRate) {
                foreach (array_keys($o['components']) as $key) {
                    [$n, $rate] = explode('|', $key);
                    if (($filterName === '' || $n === $filterName) && ($filterRate === null || abs((float) $rate - $filterRate) < 0.0005)) {
                        return true;
                    }
                }
                return false;
            });
        }

        $customers = DB::table('users')->whereIn('id', array_column($byOrder, 'user_id'))->pluck('name', 'id');
        $rows = array_map(fn ($o) => [
            'order_id' => $o['order_id'],
            'date' => $o['date'],
            'customer' => $customers[$o['user_id']] ?? null,
            'customer_id' => $o['user_id'],
            'channel' => $o['channel'],
            'components' => implode(' · ', array_values($o['components'])),
            'taxable_value' => round($o['taxable_value'], 2),
            'total_tax' => round($o['total_tax'], 2),
            'reversed_tax' => round($o['reversed_tax'], 2),
            'line_total' => round($o['line_total'], 2),
            'status' => $o['status'],
        ], array_values($byOrder));
        usort($rows, fn ($a, $b) => $b['order_id'] <=> $a['order_id']);

        $taxable = array_sum(array_column($rows, 'taxable_value'));
        $tax = array_sum(array_column($rows, 'total_tax'));
        $rev = array_sum(array_column($rows, 'reversed_tax'));
        return [
            'summary' => [
                $this->kpi('orders_with_tax', count($rows)),
                $this->kpi('taxable_value', round($taxable, 2), 'money'),
                $this->kpi('tax_collected', round($tax, 2), 'money'),
                $this->kpi('tax_reversed', round($rev, 2), 'money'),
                $this->kpi('net_tax_payable', round($tax - $rev, 2), 'money'),
            ],
            'rows' => $rows,
            'filter' => ['tax_head' => $filterName ?: null, 'rate' => $filterRate],
        ];
    }

    /* ===================================================================== helpers for shapes */

    private function kpi(string $label, $value, string $type = 'number', ?array $trend = null): array
    {
        return array_filter(['label' => $label, 'value' => $value, 'type' => $type, 'trend' => $trend], fn ($v) => $v !== null);
    }

    private function trend($cur, $prev): ?array
    {
        if ($prev === null) {
            return null;
        }
        $cur = (float) $cur;
        $prev = (float) $prev;
        if ($prev == 0.0) {
            return $cur == 0.0 ? ['pct' => 0, 'up' => true] : null;
        }
        $pct = round((($cur - $prev) / $prev) * 100, 1);
        return ['pct' => abs($pct), 'up' => $pct >= 0];
    }

    private function share($part, $whole): float
    {
        return $whole > 0 ? round(($part / $whole) * 100, 1) : 0;
    }

    /** Group by day for ranges up to ~2 months, otherwise by month. */
    private function bucketFormat(array $sc): string
    {
        return ($sc['s'] && $sc['e'] && $sc['s']->diffInDays($sc['e']) <= 62) ? '%Y-%m-%d' : '%Y-%m';
    }

    /** Every bucket in the range (so the chart has no gaps); "all time" uses the buckets that have data. */
    private function buckets(array $sc, array $present): array
    {
        if (!$sc['s'] || !$sc['e']) {
            return $present;
        }
        $daily = $this->bucketFormat($sc) === '%Y-%m-%d';
        $out = [];
        $cursor = $sc['s']->copy()->startOfDay();
        if (!$daily) {
            $cursor->startOfMonth();
        }
        while ($cursor->lte($sc['e'])) {
            $out[] = $cursor->format($daily ? 'Y-m-d' : 'Y-m');
            $daily ? $cursor->addDay() : $cursor->addMonthNoOverflow();
        }
        return $out;
    }

    /** Payment method as the Orders list shows it ("PhonePe", "COD"), from the txn_type_<method> texts. */
    private function methodName(string $method): string
    {
        $key = 'txn_type_' . strtolower($method);
        $t = __($key);
        return $t !== $key ? $t : ucwords(str_replace('_', ' ', $method));
    }

    private function statusNames(): array
    {
        return DB::table('order_status_lists')->pluck('status', 'id')->map(fn ($v) => (string) $v)->all();
    }

    private function sellerOptions(array $sc): array
    {
        return DB::table('sellers')->where('module_id', $sc['module'])->whereNull('deleted_at')
            ->orderBy('store_name')->get(['id', 'name', 'store_name'])
            ->map(fn ($s) => ['id' => $s->id, 'name' => $s->store_name ?: $s->name])->all();
    }

    private function envelope(array $sc, string $type, array $payload): array
    {
        $seller = $sc['seller'] ? DB::table('sellers')->where('id', $sc['seller'])->first(['id', 'name', 'store_name']) : null;
        return array_merge([
            'type' => $type,
            'currency' => Setting::get_value('currency'),
            'decimal_point' => (int) (Setting::get_value('decimal_point') !== '' ? Setting::get_value('decimal_point') : 2),
            'period' => $sc['period'],
            'order_type' => $sc['order_type'],
            'range' => ['start' => optional($sc['s'])->toDateString(), 'end' => optional($sc['e'])->toDateString()],
            'notice' => $sc['notice'] ?? null,
            'seller' => $seller ? ['id' => $seller->id, 'name' => $seller->store_name ?: $seller->name] : null,
            'sellers' => $sc['is_seller_user'] ? [] : $this->sellerOptions($sc),
            'summary' => [],
            'rows' => [],
        ], $payload);
    }

    private function label(string $key): string
    {
        $t = __($key);
        return $t !== $key ? $t : ucwords(str_replace('_', ' ', $key));
    }

    /* ===================================================================== export */

    /** Columns the page shows: [{key,label,format}] sent by the page (labels already translated). */
    private function exportColumns(Request $request): array
    {
        $cols = json_decode((string) $request->input('columns', '[]'), true);
        return is_array($cols) ? array_values(array_filter($cols, fn ($c) => isset($c['key'], $c['label']))) : [];
    }

    /**
     * One value as text. $raw (CSV): money and percent as plain numbers (8930.64, 23.8) so a spreadsheet
     * can sum them; the currency / % sign goes into the column header instead (ADMIN-67).
     */
    private function cell($value, ?string $format, array $data, bool $raw = false): string
    {
        if ($value === null || $value === '') {
            return '';
        }
        if (is_array($value)) {
            return implode(', ', $value);
        }
        $dp = $data['decimal_point'];
        if ($raw && in_array($format, ['money', 'percent', 'number'], true) && is_numeric($value)) {
            return $format === 'number' ? (string) ($value + 0) : number_format((float) $value, $format === 'money' ? $dp : 1, '.', '');
        }
        return match ($format) {
            'money' => trim(($data['currency'] ?? '') . ' ' . number_format((float) $value, $dp)),
            'percent' => number_format((float) $value, 1) . '%',
            'number' => (string) $value,
            default => (string) $value,
        };
    }

    private function csv(string $title, array $data, array $columns, string $file)
    {
        return response()->streamDownload(function () use ($title, $data, $columns) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel shows ₹ and other symbols
            fputcsv($out, [$title]);
            fputcsv($out, [$this->rangeText($data)]);
            fputcsv($out, []);
            foreach ($data['summary'] as $k) {
                fputcsv($out, [$this->csvLabel($this->label($k['label']), $k['type'] ?? null, $data), $this->cell($k['value'], $k['type'] ?? null, $data, true)]);
            }
            fputcsv($out, []);
            fputcsv($out, array_map(fn ($c) => CommonHelper::csvSafe($this->csvLabel($c['label'], $c['format'] ?? null, $data)), $columns));
            foreach ($data['rows'] as $row) {
                fputcsv($out, array_map(fn ($c) => CommonHelper::csvSafe($this->cell($row[$c['key']] ?? '', $c['format'] ?? null, $data, true)), $columns));
            }
            fclose($out);
        }, $file . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** CSV header: "Revenue (₹)", "Margin (%)". */
    private function csvLabel(string $label, ?string $format, array $data): string
    {
        $currency = trim((string) ($data['currency'] ?? ''));
        return match ($format) {
            'money' => $currency !== '' ? $label . ' (' . $currency . ')' : $label,
            'percent' => $label . ' (%)',
            default => $label,
        };
    }

    private function pdf(string $title, array $data, array $columns, string $file)
    {
        $html = view('reports.pdf', [
            'title' => $title,
            'rangeText' => $this->rangeText($data),
            'summary' => array_map(fn ($k) => ['label' => $this->label($k['label']), 'value' => $this->cell($k['value'], $k['type'] ?? null, $data)], $data['summary']),
            'columns' => $columns,
            'rows' => array_map(fn ($row) => array_map(fn ($c) => $this->cell($row[$c['key']] ?? '', $c['format'] ?? null, $data), $columns), $data['rows']),
            'appName' => Setting::get_value('app_name') ?: config('app.name'),
        ])->render();

        $tmp = storage_path('app/mpdf');
        if (!is_dir($tmp)) {
            @mkdir($tmp, 0775, true);
        }
        $mpdf = new Mpdf(['tempDir' => $tmp, 'orientation' => count($columns) > 6 ? 'L' : 'P', 'margin_top' => 12, 'margin_bottom' => 12]);
        $mpdf->autoScriptToLang = true;
        $mpdf->autoLangToFont = true;
        $mpdf->WriteHTML($html);
        return response($mpdf->Output($file . '.pdf', 'S'), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="' . $file . '.pdf"',
        ]);
    }

    private function rangeText(array $data): string
    {
        $range = $data['range']['start'] ? ($data['range']['start'] . ' – ' . $data['range']['end']) : $this->label('all_time');
        $seller = $data['seller']['name'] ?? $this->label('all_sellers');
        return $range . ' · ' . $seller;
    }

    /**
     * Admin POS Orders Report: the POS orders of the selected module's stores (newest first), optionally filtered by
     * store (seller id), date range and payment method. Admins only.
     */
    public function posOrders(Request $request)
    {
        $roleId = (int) (auth()->user()->role_id ?? 0);
        if (in_array($roleId, [\App\Models\Role::$roleSeller, \App\Models\Role::$roleDeliveryBoy], true)) {
            return CommonHelper::responseError('unauthorized_access_2');
        }

        $query = DB::table('pos_orders')
            ->select(
                'pos_orders.*',
                DB::raw('COALESCE(NULLIF(sellers.store_name, ""), sellers.name) as store_name'),
                DB::raw('CASE
                    WHEN pos_orders.pos_user_id IS NOT NULL THEN pos_users.name
                    WHEN pos_orders.user_id IS NOT NULL THEN users.name
                    ELSE "Cash Sale"
                END as customer_name'),
                DB::raw('CASE
                    WHEN pos_orders.pos_user_id IS NOT NULL THEN pos_users.phone
                    WHEN pos_orders.user_id IS NOT NULL THEN users.mobile
                    ELSE NULL
                END as customer_mobile')
            )
            ->leftJoin('sellers', 'pos_orders.store_id', '=', 'sellers.id')
            ->leftJoin('pos_users', 'pos_orders.pos_user_id', '=', 'pos_users.id')
            ->leftJoin('users', 'pos_orders.user_id', '=', 'users.id');

        // Module wise like every other report: a POS order belongs to the module of its store.
        $query->where('sellers.module_id', request()->header('X-Module-Id') ?: 1);
        if ((int) $request->input('store_id') > 0) {
            $query->where('pos_orders.store_id', (int) $request->input('store_id'));
        }
        if ($request->filled('startDate') && $request->filled('endDate')) {
            $query->whereBetween('pos_orders.created_at', [$request->input('startDate') . ' 00:00:00', $request->input('endDate') . ' 23:59:59']);
        }
        if ($request->filled('payment_method')) {
            $query->where('pos_orders.payment_method', $request->input('payment_method'));
        }

        $orders = $query->orderByDesc('pos_orders.id')->limit(5000)->get();
        return CommonHelper::responseWithData($orders, $orders->count());
    }

    /** Stores (sellers) for the POS report filter. Admins only. */
    public function posStores()
    {
        $roleId = (int) (auth()->user()->role_id ?? 0);
        if (in_array($roleId, [\App\Models\Role::$roleSeller, \App\Models\Role::$roleDeliveryBoy], true)) {
            return CommonHelper::responseError('unauthorized_access_2');
        }
        // Only the stores of the selected module (the zone limit of a zone login still applies).
        $stores = \App\Models\Seller::withoutGlobalScope('module')->where('module_id', request()->header('X-Module-Id') ?: 1)
            ->orderBy('store_name')->get(['id', 'name', 'store_name'])
            ->map(fn ($s) => ['id' => $s->id, 'name' => $s->store_name ?: $s->name])->values();
        return CommonHelper::responseWithData($stores);
    }

    /**
     * Dashboard: every active module side by side for the selected dates. Orders, revenue
     * (payment pending, cancelled and returned excluded, as elsewhere on the dashboard), average order value,
     * cancelled orders, products (as the Products page lists them) and active sellers. Admins only.
     * GET api/dashboard/module_comparison?startDate=Y-m-d&endDate=Y-m-d
     */
    public function moduleComparison(Request $request)
    {
        $roleId = (int) (auth()->user()->role_id ?? 0);
        if (in_array($roleId, [Role::$roleSeller, Role::$roleDeliveryBoy], true)) {
            return CommonHelper::responseError('unauthorized_access_2');
        }
        $start = $request->filled('startDate') ? Carbon::parse($request->input('startDate'))->startOfDay() : now()->subDays(29)->startOfDay();
        $end = $request->filled('endDate') ? Carbon::parse($request->input('endDate'))->endOfDay() : now()->endOfDay();

        $modules = DB::table('modules')->where('status', 1)->orderBy('row_order')->orderBy('id')->get(['id', 'name']);
        $orders = DB::table('orders')->whereBetween('created_at', [$start, $end])
            ->when(AdminZones::ids(), fn ($q) => $q->whereIn('id', Order::withoutGlobalScope('module')->select('orders.id')))
            ->select('module_id',
                DB::raw('COUNT(*) AS orders'),
                // 1 = Payment Pending: never paid, left out like on the Reports pages
                DB::raw('SUM(CASE WHEN active_status NOT IN (1, 7, 8) THEN final_total ELSE 0 END) AS revenue'),
                DB::raw('SUM(CASE WHEN active_status NOT IN (1, 7, 8) THEN 1 ELSE 0 END) AS paid_orders'),
                DB::raw('SUM(CASE WHEN active_status = 7 THEN 1 ELSE 0 END) AS cancelled'))
            ->groupBy('module_id')->get()->keyBy('module_id');
        // Products the way the Products page and the dashboard card list them: each product once, with its seller and at least
        // one variant that is not deleted (a product without a variant is not listed there), so the three numbers match.
        $products = DB::table('products as p')
            ->join('sellers as s', 'p.seller_id', '=', 's.id')
            ->join('product_variants as pv', 'p.id', '=', 'pv.product_id')
            ->whereNull('pv.deleted_at')
            ->groupBy('p.module_id')->selectRaw('p.module_id as module_id, COUNT(DISTINCT p.id) as total')->pluck('total', 'module_id');
        $sellers = DB::table('sellers')->where('status', 1)->groupBy('module_id')->pluck(DB::raw('COUNT(*)'), 'module_id');

        $rows = $modules->map(function ($m) use ($orders, $products, $sellers) {
            $o = $orders->get($m->id);
            $revenue = round((float) ($o->revenue ?? 0), 2);
            $paid = (int) ($o->paid_orders ?? 0);
            return [
                'id' => $m->id,
                'name' => $m->name,
                // Orders that make the revenue (not cancelled or returned): orders x avg_order_value = revenue.
                // Cancelled orders have their own column.
                'orders' => $paid,
                'revenue' => $revenue,
                'avg_order_value' => $paid ? round($revenue / $paid, 2) : 0,
                'cancelled' => (int) ($o->cancelled ?? 0),
                'products' => (int) ($products[$m->id] ?? 0),
                'sellers' => (int) ($sellers[$m->id] ?? 0),
            ];
        })->values();

        return CommonHelper::responseWithData([
            'start' => $start->toDateString(),
            'end' => $end->toDateString(),
            'modules' => $rows,
            'totals' => [
                'orders' => $rows->sum('orders'),
                'revenue' => round($rows->sum('revenue'), 2),
            ],
        ]);
    }
}
