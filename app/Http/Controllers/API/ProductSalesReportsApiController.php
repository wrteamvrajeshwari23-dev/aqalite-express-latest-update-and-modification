<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Models\OrderStatusList;
use Illuminate\Http\Request;
use DB;
use Carbon\Carbon;

class ProductSalesReportsApiController extends Controller
{
    /**
     * Units and sales per product variant, from the same order lines as Reports > Product Performance
     * (ADMIN-91): lines that were delivered / picked up (cancelled and returned lines are left out),
     * of orders of this module in the date range. total_sales = units sold, total_price = what those
     * lines were sold for (incl. tax, order_items.sub_total).
     */
    public function getProductSalesReport(Request $request)
    {
        $moduleId = (int) (request()->header('X-Module-Id') ?: 1);
        $query = DB::table('order_items as oi')
            ->join('orders as o', 'o.id', '=', 'oi.order_id')
            ->leftJoin('product_variants as pv', 'pv.id', '=', 'oi.product_variant_id')
            ->leftJoin('products as p', 'p.id', '=', 'oi.product_id')
            ->leftJoin('sellers as s', 's.id', '=', 'oi.seller_id')
            ->where('o.module_id', $moduleId)
            ->whereIn('oi.active_status', [OrderStatusList::$delivered, OrderStatusList::$selfPickupPicked]);

        if ($request->filled('startDate') && $request->filled('endDate')) {
            $startDate = Carbon::parse($request->input('startDate'))->startOfDay();
            $endDate = Carbon::parse($request->input('endDate'))->endOfDay();
            $query->whereBetween('o.created_at', [$startDate, $endDate]);
        }

        // Optional ?search= (panel list): product name, variant, seller / store name, product id.
        $search = trim((string) $request->input('search', ''));
        if ($search !== '') {
            $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $search) . '%';
            $query->where(function ($w) use ($search, $like) {
                if (ctype_digit($search)) {
                    $w->orWhere('oi.product_id', (int) $search);
                }
                $w->orWhere('p.name', 'like', $like)->orWhere('oi.product_name', 'like', $like)
                    ->orWhere('oi.variant_name', 'like', $like)
                    ->orWhere('s.name', 'like', $like)->orWhere('s.store_name', 'like', $like);
            });
        }

        $total = (clone $query)->distinct()->count('oi.product_variant_id');
        $perPage = min(100, max(1, (int) $request->input('per_page', 10)));
        $rows = $query->selectRaw('oi.product_variant_id, MAX(oi.product_id) product_id,
                MAX(COALESCE(p.name, oi.product_name)) product_name, MAX(oi.seller_id) seller_id,
                MAX(COALESCE(NULLIF(s.store_name, \'\'), s.name)) seller_name, MAX(oi.variant_name) variant_name,
                MAX(pv.measurement) measurement, SUM(oi.quantity) total_sales, ROUND(SUM(oi.sub_total), 2) total_price,
                MAX(oi.id) last_item_id')
            ->groupBy('oi.product_variant_id')
            ->orderByDesc('last_item_id')
            ->forPage(max(1, (int) $request->input('page', 1)), $perPage)
            ->get()
            ->map(function ($r) {
                $r->total_sales = (int) $r->total_sales;
                $r->total_price = (float) $r->total_price;
                return $r;
            });

        return CommonHelper::responseWithData($rows, $total);
    }
}
