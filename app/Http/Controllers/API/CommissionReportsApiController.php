<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Models\AdminCommissionTransaction;
use App\Models\Category;
use App\Models\Seller;
use Carbon\Carbon;
use Illuminate\Http\Request;

class CommissionReportsApiController extends Controller
{
    // Category of a commission line: the one saved on the transaction, else the product's category (ADMIN-94).
    private const CATEGORY_SQL = 'COALESCE(NULLIF(admin_commission_transactions.category_id, 0), cp.category_id)';

    public function getCommissionReport(Request $request)
    {
        $moduleId = request()->header('X-Module-Id') ?: 1;
        $startDate = $request->filled('startDate') ? Carbon::parse($request->input('startDate'))->startOfDay() : null;
        $endDate = $request->filled('endDate') ? Carbon::parse($request->input('endDate'))->endOfDay() : null;
        $seller = $request->input('seller');

        // The seller picker needs a name, not the whole row (tax / PAN numbers, identity documents, balance ...).
        $sellers = Seller::where('module_id', $moduleId)->orderBy('id', 'DESC')->get(['id', 'name', 'store_name'])
            ->each->setAppends([])->toArray();

        $query = AdminCommissionTransaction::select(
            'admin_commission_transactions.id',
            'admin_commission_transactions.order_id',
            'admin_commission_transactions.order_item_id',
            'admin_commission_transactions.seller_id',
            'sellers.name as seller_name',
            'admin_commission_transactions.seller_commission_percentage',
            'admin_commission_transactions.order_item_amount',
            'admin_commission_transactions.amount as commission_amount',
            'admin_commission_transactions.type',
            // Older transactions were saved without a category: use the product's category then.
            \DB::raw(self::CATEGORY_SQL . ' as category_id'),
            'admin_commission_transactions.commission_source',
            'admin_commission_transactions.created_at'
        )
            ->join('sellers', 'sellers.id', '=', 'admin_commission_transactions.seller_id')
            ->leftJoin('order_items as ci', 'ci.id', '=', 'admin_commission_transactions.order_item_id')
            ->leftJoin('products as cp', 'cp.id', '=', 'ci.product_id')
            ->where('sellers.module_id', $moduleId);

        if ($startDate && $endDate) {
            $query->whereBetween('admin_commission_transactions.created_at', [$startDate, $endDate]);
        }

        if (!empty($seller)) {
            $query->where('admin_commission_transactions.seller_id', $seller);
        }
        // Optional ?search= (panel list): order id / order item id, seller name or store name. Totals follow it.
        $search = trim((string) $request->input('search', ''));
        $applySearch = function ($q) use ($search) {
            if ($search === '') return;
            $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $search) . '%';
            $q->where(function ($w) use ($search, $like) {
                if (ctype_digit($search)) {
                    $w->orWhere('admin_commission_transactions.order_id', (int) $search)
                        ->orWhere('admin_commission_transactions.order_item_id', (int) $search);
                }
                $w->orWhere('sellers.name', 'like', $like)->orWhere('sellers.store_name', 'like', $like);
            });
        };
        $applySearch($query);

        // Total commission over ALL matching rows, not just the current page
        $totalCommission = (float) (clone $query)->sum('admin_commission_transactions.amount');

        $perPage = min(100, max(1, (int) $request->input('per_page', 10)));
        $paginator = $query->orderBy('admin_commission_transactions.id', 'DESC')->paginate($perPage);

        // Commission per category over ALL matching rows (reversal rows are negative, so this is net of returns).
        $byCategoryQuery = AdminCommissionTransaction::query()
            ->join('sellers', 'sellers.id', '=', 'admin_commission_transactions.seller_id')
            ->leftJoin('order_items as ci', 'ci.id', '=', 'admin_commission_transactions.order_item_id')
            ->leftJoin('products as cp', 'cp.id', '=', 'ci.product_id')
            ->where('sellers.module_id', $moduleId);
        if ($startDate && $endDate) {
            $byCategoryQuery->whereBetween('admin_commission_transactions.created_at', [$startDate, $endDate]);
        }
        if (!empty($seller)) {
            $byCategoryQuery->where('admin_commission_transactions.seller_id', $seller);
        }
        $applySearch($byCategoryQuery);
        $byCategory = $byCategoryQuery
            ->selectRaw(self::CATEGORY_SQL . ' as category_id, SUM(admin_commission_transactions.amount) as commission_amount, SUM(admin_commission_transactions.order_item_amount) as order_item_amount')
            ->groupByRaw(self::CATEGORY_SQL)->get();
        $categoryNames = Category::withoutGlobalScopes()
            ->whereIn('id', $byCategory->pluck('category_id')->merge($paginator->getCollection()->pluck('category_id'))->filter()->unique())
            ->get()->mapWithKeys(fn ($c) => [$c->id => (string) $c->name]);

        $commissionReports = $paginator->getCollection()->map(function ($item) use ($categoryNames) {
            $item->added_date = CommonHelper::formatDate($item->created_at);
            $item->type_label = __($item->type === 'reversal' ? 'commission_reversal' : 'commission');
            $item->category_name = $item->category_id ? ($categoryNames[$item->category_id] ?? '#' . $item->category_id) : 'Uncategorised';
            return $item;
        });
        $byCategory = $byCategory->map(fn ($r) => [
            'category_name' => $r->category_id ? ($categoryNames[$r->category_id] ?? '#' . $r->category_id) : 'Uncategorised',
            'order_item_amount' => round((float) $r->order_item_amount, 2),
            'commission_amount' => round((float) $r->commission_amount, 2),
        ])->sortByDesc('commission_amount')->values();

        return response()->json([
            'error' => false,
            'total' => $paginator->total(),
            'data' => [
                'sellers' => $sellers,
                'commissionReports' => $commissionReports,
                'total_commission' => $totalCommission,
                'by_category' => $byCategory,
            ]
        ]);
    }
}
