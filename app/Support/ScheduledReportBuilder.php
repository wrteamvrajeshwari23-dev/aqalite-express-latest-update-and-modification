<?php

namespace App\Support;

use App\Helpers\CommonHelper;
use App\Http\Controllers\API\CommissionReportsApiController;
use App\Http\Controllers\API\ReportsApiController;
use App\Models\Admin;
use App\Models\Order;
use App\Models\Seller;
use App\Models\Setting;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Builds one scheduled report (Reports > Scheduled reports, command panel:send-scheduled-reports): a small summary for
 * the e-mail body and the rows as CSV text.
 *
 * The figures come from the report pages' own code, run as the login that owns the schedule:
 *   sales / orders / low_stock -> ReportsApiController (reports/sales, reports/orders, reports/inventory?state=low_stock)
 *   commission (admin only)    -> CommissionReportsApiController (total + commission by category)
 * A seller schedule runs as the store owner, so the reports keep to the seller's own items, as on the seller panel.
 *
 * Zone logins (admins.zone_ids): those report controllers read with DB::table() and do not follow zones, so a zone
 * login's report is built here with the same rules (completed = Delivered / Picked Up lines, revenue = line sub_total,
 * low stock = 0 < stock <= the low stock limit) limited to the zone's orders and sellers through the Order / Seller models.
 */
class ScheduledReportBuilder
{
    /**
     * report => permission the login needs (the report page's own), in the Reports menu's topic order: the 12 report
     * pages (ReportsApiController::REPORTS), then Commission (admin). low_stock: schedules made before every report
     * could be chosen (the Inventory report now covers it); still sent, no longer offered.
     */
    public const PERMISSIONS = [
        'sales' => 'report_sales',
        'orders' => 'report_orders',
        'payment' => 'report_payment',
        'products' => 'report_products',
        'category' => 'report_category',
        'inventory' => 'report_inventory',
        'customers' => 'report_customers',
        'delivery' => 'report_delivery',
        'returns' => 'report_returns',
        'promo' => 'report_promo',
        'tax' => 'report_tax',
        'tax_orders' => 'report_tax_orders',
        'commission' => 'commission_reports',
        'low_stock' => 'report_inventory',
    ];

    /** Kept working for old schedules, not offered for new ones. */
    public const RETIRED = ['low_stock'];

    /** Report title keys (as the report pages use them). */
    public const TITLES = [
        'sales' => 'sales_report', 'orders' => 'orders_report', 'payment' => 'payment_report', 'products' => 'product_performance',
        'category' => 'category_report', 'inventory' => 'inventory_report', 'customers' => 'customer_report',
        'delivery' => 'delivery_boy_report', 'returns' => 'returns_refunds', 'promo' => 'promo_report', 'tax' => 'tax_report',
        'tax_orders' => 'order_wise_tax_report', 'commission' => 'commission_reports', 'low_stock' => 'low_stock',
    ];

    /**
     * CSV columns per report: [row key, label key, format, admin only], the same as the page (reportConfig.js), so the
     * e-mailed file matches the page's own export.
     */
    private const COLUMNS = [
        'payment' => [['method', 'payment_method', 'text'], ['orders', 'orders', 'number'], ['revenue', 'revenue', 'money'], ['share', 'share', 'percent']],
        'products' => [['name', 'product', 'text'], ['seller', 'seller', 'text', true], ['units', 'units_sold', 'number'], ['orders', 'orders', 'number'],
            ['revenue', 'revenue_incl_tax', 'money'], ['tax', 'tax', 'money'], ['net_revenue', 'net_revenue_excl_tax', 'money'], ['cost', 'cost', 'money'],
            ['profit', 'profit', 'money'], ['margin', 'margin', 'percent']],
        'category' => [['category', 'category', 'text'], ['orders', 'orders', 'number'], ['units', 'units_sold', 'number'], ['products', 'products', 'number'],
            ['revenue', 'revenue_incl_tax', 'money'], ['net_revenue', 'net_revenue_excl_tax', 'money'], ['profit', 'profit', 'money'],
            ['margin', 'margin', 'percent'], ['share', 'share', 'percent']],
        'inventory' => [['name', 'product', 'text'], ['seller', 'seller', 'text', true], ['stock', 'stock', 'number'], ['min_alert', 'low_stock_limit', 'number'],
            ['state', 'status', 'text'], ['unit_price', 'selling_price', 'money'], ['cost_price', 'cost_price', 'money'], ['stock_value', 'stock_value_at_cost', 'money']],
        'customers' => [['name', 'customer', 'text'], ['mobile', 'mobile', 'text'], ['orders', 'orders', 'number'], ['spent', 'total_spent', 'money'],
            ['aov', 'average_order_value', 'money'], ['last_order', 'last_order', 'text']],
        'delivery' => [['name', 'delivery_boy', 'text'], ['mobile', 'mobile', 'text'], ['assigned', 'assigned', 'number'], ['delivered', 'delivered', 'number'],
            ['success_rate', 'success_rate', 'percent'], ['returns', 'returns', 'number'], ['earnings', 'earnings', 'money'],
            ['cash_collected', 'cash_collected', 'money'], ['cash_in_hand', 'cash_in_hand', 'money']],
        'returns' => [['id', 'id', 'number'], ['order_id', 'order_id', 'number'], ['customer', 'customer', 'text'], ['product', 'product', 'text'],
            ['quantity', 'quantity', 'number'], ['reason', 'reason', 'text'], ['status', 'status', 'text'], ['refund_amount', 'refund_amount', 'money'], ['date', 'date', 'text']],
        'promo' => [['code', 'promo_code', 'text'], ['title', 'title', 'text'], ['discount_type', 'discount_type', 'text'], ['uses', 'redemptions', 'number'],
            ['users', 'customers', 'number'], ['discount', 'total_discount', 'money'], ['avg_discount', 'average_discount', 'money'],
            ['order_value', 'order_value', 'money'], ['active', 'status', 'text']],
        'tax' => [['tax_head', 'tax_head', 'text'], ['rate', 'rate', 'percent'], ['taxable_value', 'taxable_value', 'money'], ['total_tax', 'tax_collected', 'money'],
            ['reversed', 'tax_reversed', 'money'], ['net_tax', 'net_tax_payable', 'money'], ['orders', 'orders', 'number']],
        'tax_orders' => [['order_id', 'order_id', 'number'], ['date', 'date', 'text'], ['customer', 'customer', 'text'], ['channel', 'order_type', 'text'],
            ['components', 'tax_components', 'text'], ['taxable_value', 'taxable_value', 'money'], ['total_tax', 'tax_collected', 'money'],
            ['reversed_tax', 'tax_reversed', 'money'], ['line_total', 'total', 'money'], ['status', 'status', 'text']],
    ];

    public const ADMIN_ONLY = ['commission'];

    private const COMPLETED = [6, 11];
    private const CANCELLED = 7;
    private const RETURNED = 8;

    /** Reports this login may schedule. */
    public static function allowedReports($user): array
    {
        $seller = PanelUser::sellerId($user) !== null;
        $out = [];
        foreach (self::PERMISSIONS as $report => $permission) {
            if (in_array($report, self::RETIRED, true)) {
                continue;
            }
            if ($seller) {
                if (!in_array($report, self::ADMIN_ONLY, true) && PanelUser::can('sales_reports', $user)) {
                    $out[] = $report;
                }
            } elseif (PanelUser::can($permission, $user)) {
                $out[] = $report;
            }
        }
        return $out;
    }

    /** [start, end] of the period a schedule covers: yesterday (daily) or the last 7 full days (weekly). */
    public static function range(string $frequency, ?Carbon $now = null): array
    {
        $now = $now ?? Carbon::now();
        $end = $now->copy()->subDay()->endOfDay();
        $start = $frequency === 'weekly' ? $now->copy()->subDays(7)->startOfDay() : $now->copy()->subDay()->startOfDay();
        return [$start, $end];
    }

    /**
     * The login a schedule runs as: the admin of an admin schedule, the store owner of a seller schedule.
     * Null when it no longer exists, is not active or lost the report's permission.
     */
    public static function owner(object $schedule): ?Admin
    {
        if ($schedule->seller_id) {
            $seller = Seller::withoutGlobalScopes()->whereNull('deleted_at')->find($schedule->seller_id);
            $user = $seller ? Admin::find($seller->admin_id) : null;
        } else {
            $user = $schedule->admin_id ? Admin::find($schedule->admin_id) : null;
        }
        if (!$user || (isset($user->status) && (int) $user->status !== 1)) {
            return null;
        }
        return in_array($schedule->report, self::allowedReports($user), true) ? $user : null;
    }

    /**
     * @return array{title:string, range:string, summary:array<int,array{label:string,value:string}>, csv:string, filename:string, rows:int}
     */
    public static function build(object $schedule, Admin $user, ?Carbon $now = null, ?array $period = null): array
    {
        // $period: [start, end] of the run (ReportRecurrence::period); without it the old daily / weekly range.
        [$start, $end] = $period ?: self::range((string) $schedule->frequency, $now);
        $module = self::moduleFor($schedule);

        // Run as the owner: auth (permission checks, seller scope, zone scopes) and the request the report code reads.
        $request = Request::create('/api/reports', 'GET', [
            'period' => 'custom', 'start_date' => $start->toDateString(), 'end_date' => $end->toDateString(),
            'startDate' => $start->toDateString(), 'endDate' => $end->toDateString(),
        ]);
        $request->headers->set('X-Module-Id', (string) $module);
        $previousRequest = app('request');
        app()->instance('request', $request);
        auth()->shouldUse('api');
        auth('api')->setUser($user);

        try {
            $zone = PanelUser::sellerId($user) === null && AdminZones::ids($user) !== null;
            // Zone logins: the three original reports keep their zone builder; the others use the report code,
            // which limits orders to the login's zones itself (ReportsApiController::limitToZones).
            $data = $zone && in_array($schedule->report, ['sales', 'orders', 'low_stock'], true) ? self::zoneReport($schedule->report, $module, $start, $end)
                : self::reuseReport($schedule->report, $request);
        } finally {
            app()->instance('request', $previousRequest);
        }

        $currency = (string) Setting::get_value('currency');
        $dp = (int) (Setting::get_value('decimal_point') !== '' && Setting::get_value('decimal_point') !== null ? Setting::get_value('decimal_point') : 2);
        $title = self::label(self::TITLES[$schedule->report] ?? $schedule->report);
        $rangeText = $start->toDateString() === $end->toDateString() ? $start->format('d M Y')
            : $start->format('d M Y') . ' - ' . $end->format('d M Y');
        if (in_array($schedule->report, ['low_stock', 'inventory'], true)) { // live stock: no period
            $rangeText = self::label('as_of') . ' ' . Carbon::now()->format('d M Y H:i');
        }

        $summary = array_map(fn ($k) => [
            'label' => self::label($k['label']),
            'value' => self::cell($k['value'], $k['type'] ?? 'number', $currency, $dp, false),
        ], $data['summary']);

        // CSV: title, period, the summary, then the rows (money / percent as plain numbers, the sign in the header).
        $out = fopen('php://temp', 'w+');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, [$title]);
        fputcsv($out, [$rangeText]);
        fputcsv($out, []);
        foreach ($data['summary'] as $k) {
            fputcsv($out, [self::csvLabel(self::label($k['label']), $k['type'] ?? null, $currency), self::cell($k['value'], $k['type'] ?? 'number', $currency, $dp, true)]);
        }
        fputcsv($out, []);
        fputcsv($out, array_map(fn ($c) => CommonHelper::csvSafe(self::csvLabel(self::label($c[1]), $c[2], $currency)), $data['columns']));
        foreach ($data['rows'] as $row) {
            fputcsv($out, array_map(fn ($c) => CommonHelper::csvSafe(self::cell($row[$c[0]] ?? '', $c[2], $currency, $dp, true)), $data['columns']));
        }
        rewind($out);
        $csv = stream_get_contents($out);
        fclose($out);

        return [
            'title' => $title,
            'range' => $rangeText,
            'summary' => $summary,
            'csv' => $csv,
            'rows' => count($data['rows']),
            'filename' => str_replace(' ', '-', strtolower($schedule->report)) . '-report-' . $end->format('Y-m-d') . '.csv',
        ];
    }

    /** Module a schedule reports on: the seller's own; for admins the saved one (module_id column, if added), else 1. */
    private static function moduleFor(object $schedule): int
    {
        if ($schedule->seller_id) {
            $module = (int) DB::table('sellers')->where('id', $schedule->seller_id)->value('module_id');
            return $module ?: 1;
        }
        return (int) ($schedule->module_id ?? 0) ?: 1;
    }

    /* ============================================================ the report pages' own code */

    private static function reuseReport(string $report, Request $request): array
    {
        if ($report === 'commission') {
            $request->query->set('per_page', 1);
            $payload = app(CommissionReportsApiController::class)->getCommissionReport($request)->getData(true)['data'] ?? [];
            $byCategory = $payload['by_category'] ?? [];
            return [
                'summary' => [
                    ['label' => 'total_commission', 'value' => round((float) ($payload['total_commission'] ?? 0), 2), 'type' => 'money'],
                    ['label' => 'order_item_amount', 'value' => round(array_sum(array_column($byCategory, 'order_item_amount')), 2), 'type' => 'money'],
                ],
                'columns' => [['category_name', 'category', 'text'], ['order_item_amount', 'order_item_amount', 'money'], ['commission_amount', 'commission', 'money']],
                'rows' => $byCategory,
            ];
        }

        $type = $report === 'low_stock' ? 'inventory' : $report;
        if ($report === 'low_stock') {
            $request->query->set('state', 'low_stock');
        }
        $response = app(ReportsApiController::class)->show($request, $type);
        $payload = $response->getData(true);
        if ((int) ($payload['status'] ?? 0) !== 1) {
            throw new \RuntimeException('Report failed: ' . ($payload['message'] ?? 'unknown error'));
        }
        $data = $payload['data'];
        $seller = !empty($data['seller']);

        if (isset(self::COLUMNS[$report])) {
            $columns = array_values(array_filter(self::COLUMNS[$report], fn ($c) => !($seller && !empty($c[3]))));
            return ['summary' => $data['summary'] ?? [], 'columns' => $columns, 'rows' => $data['rows'] ?? []];
        }
        $columns = match ($report) {
            'sales' => [['period', 'period', 'text'], ['orders', 'orders', 'number'], ['revenue', 'revenue', 'money'], ['aov', 'average_order_value', 'money']],
            'orders' => [['status', 'status', 'text'], ['orders', 'orders', 'number'], ['items', 'items', 'number'], ['share', 'share', 'percent']],
            default => array_values(array_filter([['name', 'product', 'text'], $seller ? null : ['seller', 'seller', 'text'],
                ['stock', 'stock', 'number'], ['min_alert', 'low_stock_limit', 'number']])),
        };
        $summary = $data['summary'] ?? [];
        if ($report === 'low_stock') {
            // The inventory KPIs are the whole catalogue: keep the stock counts, drop the money totals.
            $summary = array_values(array_filter($summary, fn ($k) => in_array($k['label'], ['total_stock_items', 'in_stock', 'low_stock', 'out_of_stock'], true)));
        }
        return ['summary' => $summary, 'columns' => $columns, 'rows' => $data['rows'] ?? []];
    }

    /* ============================================================ zone logins */

    private static function zoneReport(string $report, int $module, Carbon $start, Carbon $end): array
    {
        $zoneOrders = Order::withoutGlobalScope('module')->select('orders.id');
        $zoneSellers = Seller::withoutGlobalScope('module')->select('sellers.id');
        $items = fn () => DB::table('order_items as oi')->join('orders as o', 'o.id', '=', 'oi.order_id')
            ->where('o.module_id', $module)
            ->whereBetween('o.created_at', [$start, $end])
            ->whereIn('oi.order_id', $zoneOrders);

        if ($report === 'sales') {
            $tot = $items()->whereIn('oi.active_status', self::COMPLETED)
                ->selectRaw('COALESCE(SUM(oi.sub_total),0) revenue, COUNT(DISTINCT oi.order_id) orders, COALESCE(SUM(oi.quantity),0) units')->first();
            $byDay = $items()->whereIn('oi.active_status', self::COMPLETED)
                ->selectRaw("DATE_FORMAT(o.created_at, '%Y-%m-%d') period, COUNT(DISTINCT oi.order_id) orders, SUM(oi.sub_total) revenue")
                ->groupBy('period')->orderBy('period')->get()->keyBy('period');
            $rows = [];
            for ($d = $start->copy(); $d->lte($end); $d->addDay()) {
                $r = $byDay[$d->toDateString()] ?? null;
                $orders = (int) ($r->orders ?? 0);
                $revenue = round((float) ($r->revenue ?? 0), 2);
                $rows[] = ['period' => $d->toDateString(), 'orders' => $orders, 'revenue' => $revenue, 'aov' => $orders ? round($revenue / $orders, 2) : 0];
            }
            return [
                'summary' => [
                    ['label' => 'revenue_incl_tax', 'value' => round((float) $tot->revenue, 2), 'type' => 'money'],
                    ['label' => 'completed_orders', 'value' => (int) $tot->orders, 'type' => 'number'],
                    ['label' => 'average_order_value', 'value' => $tot->orders ? round($tot->revenue / $tot->orders, 2) : 0, 'type' => 'money'],
                    ['label' => 'units_sold', 'value' => (int) $tot->units, 'type' => 'number'],
                ],
                'columns' => [['period', 'period', 'text'], ['orders', 'orders', 'number'], ['revenue', 'revenue', 'money'], ['aov', 'average_order_value', 'money']],
                'rows' => $rows,
            ];
        }

        if ($report === 'orders') {
            $names = DB::table('order_status_lists')->pluck('status', 'id')->all();
            $byStatus = $items()->selectRaw('oi.active_status status_id, COUNT(DISTINCT oi.order_id) orders, COUNT(*) items')
                ->groupBy('oi.active_status')->get();
            $totalItems = (int) $byStatus->sum('items');
            $count = fn (array $ids) => (int) $byStatus->filter(fn ($r) => in_array((int) $r->status_id, $ids, true))->sum('items');
            $rows = $byStatus->map(fn ($r) => [
                'status' => (string) ($names[$r->status_id] ?? '#' . $r->status_id), 'orders' => (int) $r->orders, 'items' => (int) $r->items,
                'share' => $totalItems ? round($r->items / $totalItems * 100, 1) : 0,
            ])->sortByDesc('items')->values()->all();
            $delivered = $count(self::COMPLETED);
            return [
                'summary' => [
                    ['label' => 'total_orders', 'value' => (int) $items()->distinct()->count('oi.order_id'), 'type' => 'number'],
                    ['label' => 'total_items', 'value' => $totalItems, 'type' => 'number'],
                    ['label' => 'delivered_items', 'value' => $delivered, 'type' => 'number'],
                    ['label' => 'cancelled', 'value' => $count([self::CANCELLED]), 'type' => 'number'],
                    ['label' => 'returned', 'value' => $count([self::RETURNED]), 'type' => 'number'],
                    ['label' => 'fulfilment_rate', 'value' => $totalItems ? round($delivered / $totalItems * 100, 1) : 0, 'type' => 'percent'],
                ],
                'columns' => [['status', 'status', 'text'], ['orders', 'orders', 'number'], ['items', 'items', 'number'], ['share', 'share', 'percent']],
                'rows' => $rows,
            ];
        }

        if ($report === 'commission') {
            $category = 'COALESCE(NULLIF(act.category_id, 0), cp.category_id)';
            $byCategory = DB::table('admin_commission_transactions as act')
                ->join('sellers', 'sellers.id', '=', 'act.seller_id')
                ->leftJoin('order_items as ci', 'ci.id', '=', 'act.order_item_id')
                ->leftJoin('products as cp', 'cp.id', '=', 'ci.product_id')
                ->where('sellers.module_id', $module)
                ->whereIn('act.seller_id', $zoneSellers)
                ->whereBetween('act.created_at', [$start, $end])
                ->selectRaw("$category category_id, SUM(act.amount) commission_amount, SUM(act.order_item_amount) order_item_amount")
                ->groupByRaw($category)->get();
            $names = \App\Models\Category::withoutGlobalScopes()->whereIn('id', $byCategory->pluck('category_id')->filter())->get()
                ->mapWithKeys(fn ($c) => [$c->id => (string) $c->name]);
            $rows = $byCategory->map(fn ($r) => [
                'category_name' => $r->category_id ? ($names[$r->category_id] ?? '#' . $r->category_id) : 'Uncategorised',
                'order_item_amount' => round((float) $r->order_item_amount, 2),
                'commission_amount' => round((float) $r->commission_amount, 2),
            ])->sortByDesc('commission_amount')->values()->all();
            return [
                'summary' => [
                    ['label' => 'total_commission', 'value' => round((float) $byCategory->sum('commission_amount'), 2), 'type' => 'money'],
                    ['label' => 'order_item_amount', 'value' => round((float) $byCategory->sum('order_item_amount'), 2), 'type' => 'money'],
                ],
                'columns' => [['category_name', 'category', 'text'], ['order_item_amount', 'order_item_amount', 'money'], ['commission_amount', 'commission', 'money']],
                'rows' => $rows,
            ];
        }

        // low_stock: the same states as the inventory report, limited to the zone's sellers.
        $limit = (int) (Setting::get_value('low_stock_limit') ?: 0);
        $variants = DB::table('product_variants as pv')->join('products as p', 'p.id', '=', 'pv.product_id')
            ->leftJoin('sellers as sl', 'sl.id', '=', 'p.seller_id')
            ->leftJoin('attribute_values as av', 'av.id', '=', 'pv.attribute_value_id')
            ->where('p.module_id', $module)->whereNull('p.deleted_at')->whereNull('pv.deleted_at')
            ->whereIn('p.seller_id', $zoneSellers);
        $counts = (clone $variants)->selectRaw("COUNT(*) total,
            SUM(CASE WHEN p.is_unlimited_stock = 1 THEN 0 WHEN pv.stock <= 0 THEN 0 WHEN pv.stock <= ? THEN 0 ELSE 1 END) in_stock,
            SUM(CASE WHEN p.is_unlimited_stock != 1 AND pv.stock > 0 AND pv.stock <= ? THEN 1 ELSE 0 END) low_stock,
            SUM(CASE WHEN p.is_unlimited_stock != 1 AND pv.stock <= 0 THEN 1 ELSE 0 END) out_of_stock", [$limit, $limit])->first();
        $rows = (clone $variants)->where('p.is_unlimited_stock', '!=', 1)->where('pv.stock', '>', 0)->where('pv.stock', '<=', $limit)
            ->orderBy('p.name')->limit(5000)
            ->get(['p.name', 'pv.measurement', 'av.value as variant_title', 'pv.stock', DB::raw('COALESCE(sl.store_name, sl.name) seller')])
            ->map(function ($r) use ($limit) {
                $variant = $r->variant_title ?: ($r->measurement ? rtrim(rtrim(number_format((float) $r->measurement, 3, '.', ''), '0'), '.') : '');
                return ['name' => trim($r->name . ($variant !== '' ? ' (' . $variant . ')' : '')), 'seller' => $r->seller, 'stock' => (float) $r->stock + 0, 'min_alert' => $limit];
            })->all();
        return [
            'summary' => [
                ['label' => 'total_stock_items', 'value' => (int) $counts->total, 'type' => 'number'],
                ['label' => 'in_stock', 'value' => (int) $counts->in_stock, 'type' => 'number'],
                ['label' => 'low_stock', 'value' => (int) $counts->low_stock, 'type' => 'number'],
                ['label' => 'out_of_stock', 'value' => (int) $counts->out_of_stock, 'type' => 'number'],
            ],
            'columns' => [['name', 'product', 'text'], ['seller', 'seller', 'text'], ['stock', 'stock', 'number'], ['min_alert', 'low_stock_limit', 'number']],
            'rows' => $rows,
        ];
    }

    /* ============================================================ formatting */

    private static function label(string $key): string
    {
        $t = __($key);
        return is_string($t) && $t !== $key ? $t : ucfirst(str_replace('_', ' ', $key));
    }

    private static function csvLabel(string $label, ?string $format, string $currency): string
    {
        return match ($format) {
            'money' => trim($currency) !== '' ? $label . ' (' . trim($currency) . ')' : $label,
            'percent' => $label . ' (%)',
            default => $label,
        };
    }

    private static function cell($value, ?string $format, string $currency, int $dp, bool $raw): string
    {
        if ($value === null || $value === '') {
            return '';
        }
        if (is_array($value)) {
            return implode(', ', $value);
        }
        if ($raw && in_array($format, ['money', 'percent', 'number'], true) && is_numeric($value)) {
            return $format === 'number' ? (string) ($value + 0) : number_format((float) $value, $format === 'money' ? $dp : 1, '.', '');
        }
        return match ($format) {
            'money' => trim($currency . ' ' . number_format((float) $value, $dp)),
            'percent' => number_format((float) $value, 1) . '%',
            'number' => is_numeric($value) ? number_format((float) $value, floor((float) $value) == (float) $value ? 0 : 2) : (string) $value,
            default => (string) $value,
        };
    }
}
