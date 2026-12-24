<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Models\OrderStatusList;
use App\Models\Seller;
use App\Models\Category;
use App\Models\OrderItem;
use App\Models\DeliveryBoy;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
class SalesReportsApiController extends Controller
{
    // The JOIN_ORDER hint (MySQL 8; ignored as a comment elsewhere) starts from the few delivered
    // orders and pulls their items via order_items.order_id - without it the optimizer picked a
    // ~500k-row cross product (30s+).
    // Per unit: the price (or discounted price) plus the add-ons picked on the line, as order_items.sub_total includes them
    private const SELL_PRICE_SQL = '(IF(order_items.discounted_price > 0, order_items.discounted_price, order_items.price) + COALESCE(order_items.addon_price, 0))';
    private const COST_SQL = 'COALESCE(product_variants.purchase_price, 0)';

    // Sortable columns the table sends (b-table sort key => SQL expression).
    private function sortExpressions(): array
    {
        $sell = self::SELL_PRICE_SQL;
        $cost = self::COST_SQL;
        return [
            'id' => 'order_items.id',
            'user_name' => 'users.name',
            'product_name' => 'products.name',
            'mobile' => 'orders.mobile',
            'quantity' => 'order_items.quantity',
            'sub_total' => 'order_items.sub_total',
            'tax_total' => '(order_items.tax_amount * order_items.quantity)',
            'net_revenue' => "($sell * order_items.quantity)",
            'cost_price' => $cost,
            'cost_total' => "($cost * order_items.quantity)",
            'margin_amount' => "(($sell - $cost) * order_items.quantity)",
            'margin_pct' => "IF($sell > 0, ($sell - $cost) / $sell, 0)",
            'added_date' => 'order_items.created_at',
        ];
    }

    // Filtered base query shared by the page rows and the totals. No select, no order, no limit.
    private function salesReportBaseQuery(Request $request, $moduleId)
    {
        $startDate = $request->filled('startDate') ? Carbon::parse($request->input('startDate'))->startOfDay() : null;
        $endDate = $request->filled('endDate') ? Carbon::parse($request->input('endDate'))->endOfDay() : null;

        $query = DB::table('order_items')
            ->leftJoin('users', 'order_items.user_id', '=', 'users.id')
            ->leftJoin('product_variants', 'order_items.product_variant_id', '=', 'product_variants.id')
            ->leftJoin('products', 'product_variants.product_id', '=', 'products.id')
            ->leftJoin('orders', 'order_items.order_id', '=', 'orders.id')
            // Same lines as Reports > Sales / Product Performance (ADMIN-93): the line itself was delivered or
            // picked up (a cancelled or returned line of a delivered order is not a sale), orders of this module.
            ->whereIn('order_items.active_status', [OrderStatusList::$delivered, OrderStatusList::$selfPickupPicked])
            ->where('orders.module_id', $moduleId);

        if ($startDate && $endDate) {
            $query->whereBetween('orders.created_at', [$startDate, $endDate]);
        }
        if ($request->filled('seller')) {
            $query->where('order_items.seller_id', $request->seller);
        }
        if ($request->filled('category')) {
            $query->where('products.category_id', $request->category);
        }
        if ($request->filled('deliveryBoy')) {
            $query->where('orders.delivery_boy_id', $request->deliveryBoy);
        }
        if ($request->filled('payment_type')) {
            if ($request->payment_type == "1") {
                $query->where('orders.payment_method', "COD");
            } else {
                $query->where('orders.payment_method', '!=', "COD");
            }
        }
        if ($request->filled('search')) {
            $like = '%' . addcslashes(trim($request->input('search')), '%_\\') . '%';
            $query->where(function ($q) use ($like) {
                $q->where('products.name', 'like', $like)
                    ->orWhere('users.name', 'like', $like)
                    ->orWhere('orders.mobile', 'like', $like)
                    ->orWhere('order_items.id', 'like', $like);
            });
        }

        return $query;
    }

    public function getSalesReport(Request $request){
        $moduleId = request()->header('X-Module-Id') ?: 1;

        $page = max(1, (int) $request->input('page', 1));
        $perPage = min(100, max(1, (int) $request->input('per_page', 10)));

        // The filter dropdowns only use id + name. Going through the models ran their appended
        // accessors per row (pending_order_count, has_child, has_active_child, translations),
        // i.e. hundreds of extra queries per request.
        $sellers = DB::table('sellers')->where('module_id', $moduleId)->orderByDesc('id')->get(['id', 'name'])->map(fn ($r) => (array) $r)->all();
        $categories = DB::table('categories')->where('module_id', $moduleId)->orderByDesc('id')->get(['id', 'name'])->map(fn ($r) => (array) $r)->all();
        $deliveryBoys = DB::table('delivery_boys')->orderByDesc('id')->get(['id', 'name'])->map(fn ($r) => (array) $r)->all();

        $filterInputs = [
            $moduleId,
            $request->input('startDate'), $request->input('endDate'),
            $request->input('seller'), $request->input('category'),
            $request->input('deliveryBoy'), $request->input('payment_type'),
            $request->input('search'),
        ];

        // Row count + summary totals are one SQL aggregate over all matching items (nothing
        // loaded into PHP); page rows below only fetch one page.
        $sell = self::SELL_PRICE_SQL;
        $cost = self::COST_SQL;
        $summary = (function () use ($request, $moduleId, $sell, $cost) {
            $row = $this->salesReportBaseQuery($request, $moduleId)
                ->selectRaw("
                    /*+ JOIN_ORDER(orders, order_items, product_variants, products, users) */ COUNT(*) as total_rows,
                    COALESCE(SUM(order_items.sub_total), 0) as total_revenue,
                    COALESCE(SUM(ROUND(order_items.tax_amount * order_items.quantity, 2)), 0) as total_tax,
                    COALESCE(SUM(ROUND($sell * order_items.quantity, 2)), 0) as total_net,
                    COALESCE(SUM(ROUND($cost * order_items.quantity, 2)), 0) as total_cost,
                    COALESCE(SUM(ROUND($sell * order_items.quantity, 2) - ROUND($cost * order_items.quantity, 2)), 0) as total_margin
                ")->first();
            return [
                'total_rows' => (int) $row->total_rows,
                'total_revenue' => (float) $row->total_revenue,
                'total_tax' => (float) $row->total_tax,
                'total_net' => (float) $row->total_net,
                'total_cost' => (float) $row->total_cost,
                'total_margin' => (float) $row->total_margin,
            ];
        })();

        $sorts = $this->sortExpressions();
        $sortBy = $sorts[$request->input('sort_by')] ?? 'order_items.id';
        $sortDir = $request->boolean('sort_desc', true) ? 'desc' : 'asc';

        $rows = $this->salesReportBaseQuery($request, $moduleId)
            ->select(
                DB::raw('/*+ JOIN_ORDER(orders, order_items, product_variants, products, users) */ order_items.id'),
                'orders.total',
                'order_items.seller_id',
                'order_items.sub_total',
                'order_items.price',
                'order_items.discounted_price',
                'order_items.addon_price',
                'order_items.quantity',
                'order_items.tax_amount',
                'orders.user_id',
                'orders.mobile',
                'products.name as product_name',
                'orders.final_total',
                'orders.address',
                'users.name as user_name',
                'order_items.status',
                'product_variants.purchase_price',
                DB::raw('DATE_FORMAT(order_items.created_at,"%d-%m-%Y") as added_date')
            )
            ->orderByRaw("$sortBy $sortDir")
            ->orderBy('order_items.id', 'desc')
            ->offset(($page - 1) * $perPage)
            ->limit($perPage)
            ->get();

        // One rule for every report (ADMIN-73/93): revenue (incl. tax) - tax = net revenue (excl. tax);
        // margin = net revenue - cost; margin % = margin / net revenue. Rounded per line so each row adds up.
        $formattedDates = [];
        $rows = $rows->map(function ($oi) use (&$formattedDates) {
            $row = (array) $oi;

            $rawAddedDate = $row['added_date'] ?? null;
            if ($rawAddedDate !== null && $rawAddedDate !== '') {
                $row['added_date'] = $formattedDates[$rawAddedDate] ??= CommonHelper::formatDate($rawAddedDate);
            }

            $sell_price    = (float)($oi->discounted_price > 0 ? $oi->discounted_price : $oi->price) + (float)($oi->addon_price ?? 0);
            $cost_price    = (float)($oi->purchase_price ?? 0);
            $qty           = (int)($oi->quantity ?? 1);
            $net = round($sell_price * $qty, 2);
            $row['sub_total']     = round((float) $oi->sub_total, 2);
            $row['tax_total']     = round((float) $oi->tax_amount * $qty, 2);
            $row['net_revenue']   = $net;
            $row['cost_price']    = $cost_price;
            $row['cost_total']    = round($cost_price * $qty, 2);
            $row['margin_amount'] = round($net - $row['cost_total'], 2);
            $row['margin_pct']    = $net > 0 ? round(($row['margin_amount'] / $net) * 100, 2) : 0;

            return $row;
        });

        $total_revenue = $summary['total_revenue'];
        // Margin % on net revenue (excl. tax), like Reports > Product Performance.
        $overall_margin_pct = $summary['total_net'] > 0
            ? round(($summary['total_margin'] / $summary['total_net']) * 100, 2)
            : 0;

        $data = array(
            "sellers"            => $sellers,
            "categories"         => $categories,
            "deliveryBoys"       => $deliveryBoys,
            "salesReports"       => $rows,
            "total_rows"         => $summary['total_rows'],
            "page"               => $page,
            "per_page"           => $perPage,
            "total_revenue"      => round($total_revenue, 2),
            "total_tax"          => round($summary['total_tax'], 2),
            "total_net"          => round($summary['total_net'], 2),
            "total_cost"         => round($summary['total_cost'], 2),
            "total_margin"       => round($summary['total_margin'], 2),
            "overall_margin_pct" => $overall_margin_pct,
        );
        return CommonHelper::responseWithData($data);
    }

    public function excelSalesReport(Request $request){
        $moduleId = request()->header('X-Module-Id') ?: 1;
        $startDate = Carbon::parse($request->input('startDate'))->startOfDay();
        $endDate = Carbon::parse($request->input('endDate'))->endOfDay();
    
        $sellers = Seller::where('module_id', $moduleId)->orderBy('id','DESC')->get()->toArray();
        $categories = Category::where('module_id', $moduleId)->orderBy('id','DESC')->get()->toArray();
    
        $SalesReports = OrderItem::select('order_items.id','orders.total',
            'order_items.seller_id','order_items.sub_total','orders.user_id','orders.mobile',
            'products.name as product_name','orders.final_total','orders.address',
            'users.name as user_name','order_items.status',
    
            DB::raw('DATE_FORMAT(order_items.created_at,"%d-%m-%Y") as added_date'))
            ->leftJoin('users', 'order_items.user_id', '=', 'users.id')
            ->leftJoin('product_variants', 'order_items.product_variant_id', '=', 'product_variants.id')
            ->leftJoin('products', 'product_variants.product_id', '=', 'products.id')
            ->leftJoin('orders', 'order_items.order_id', '=', 'orders.id')
            ->where(function ($query) {
                $query->where('orders.active_status', OrderStatusList::$delivered)
                    ->orWhere('orders.active_status', OrderStatusList::$selfPickupPicked);
            })
            ->where('products.module_id', $moduleId);

        if(isset($request->startDate) && $request->startDate != "" && isset($request->endDate) && $request->endDate != "") {
            $startDate = Carbon::parse($request->input('startDate'))->startOfDay();
            $endDate = Carbon::parse($request->input('endDate'))->endOfDay();
            $SalesReports = $SalesReports->whereBetween('order_items.created_at', [$startDate, $endDate]);
        }
    
        if(isset($request->seller) && $request->seller != ""){
            $SalesReports = $SalesReports->where('order_items.seller_id', $request->seller);
        }
    
        if(isset($request->category) && $request->category != ""){
            $SalesReports = $SalesReports->where('products.category_id', $request->category);
        }
    
        $SalesReports = $SalesReports->orderBy('order_items.id','DESC')->get();
    
        // Generate CSV content
        $csvData = [];
        $csvData[] = ['Product Name', 'Total']; // Add headers
        foreach ($SalesReports as $row) {
            $csvData[] = [\App\Helpers\CommonHelper::csvSafe($row->product_name), $row->total]; // Add data
        }
    
        // Generate CSV file
        $csvFileName = 'export_' . Str::random(10) . '.csv';
        $csvFile = fopen('php://temp', 'w');
        foreach ($csvData as $csvRow) {
            fputcsv($csvFile, $csvRow);
        }
        rewind($csvFile);
        $csvContent = stream_get_contents($csvFile);
        fclose($csvFile);
    
        // Return the file as a downloadable response
        return response()->streamDownload(function () use ($csvContent) {
            echo $csvContent;
        }, $csvFileName);
    }
}
