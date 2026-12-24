<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Models\Favorite;
use Illuminate\Support\Facades\DB;

class WishlistsApiController extends Controller
{
    /**
     * One row per wishlisted product: how many customers saved it and who they are.
     * `search` (ADMIN-154/160) runs on the server over all pages: product name or id, seller name,
     * customer name / mobile / email, or a wishlist row id.
     */
    public function index()
    {
        $wishlists = Favorite::select(
            'favorites.product_id',
            'products.name as product_name',
            'sellers.name as seller_name',
            DB::raw('MAX(favorites.id) as id'),
            DB::raw('MAX(favorites.created_at) as created_at'),
            DB::raw('COUNT(*) as total_qty'),
            DB::raw("GROUP_CONCAT(DISTINCT users.name ORDER BY users.name SEPARATOR '||') as customer_names")
        )
            ->leftJoin('users', 'favorites.user_id', '=', 'users.id')
            ->leftJoin('products', 'favorites.product_id', '=', 'products.id')
            ->leftJoin('sellers', 'products.seller_id', '=', 'sellers.id')
            ->groupBy('favorites.product_id', 'products.name', 'sellers.name');

        $search = trim((string) request()->input('search', ''));
        if ($search !== '') {
            $like = '%' . addcslashes($search, '%_\\') . '%';
            $wishlists->where(function ($q) use ($search, $like) {
                $q->where('products.name', 'like', $like)
                    ->orWhere('sellers.name', 'like', $like)
                    // a customer match keeps the whole product row (all its customers), not only that customer
                    ->orWhereIn('favorites.product_id', function ($sub) use ($search, $like) {
                        $sub->select('f2.product_id')->from('favorites as f2')
                            ->leftJoin('users as u2', 'f2.user_id', '=', 'u2.id')
                            ->where(function ($w) use ($search, $like) {
                                $w->where('u2.name', 'like', $like)
                                    ->orWhere('u2.mobile', 'like', $like)
                                    ->orWhere('u2.email', 'like', $like);
                                if (ctype_digit($search)) {
                                    $w->orWhere('f2.id', (int) $search);
                                }
                            });
                    });
                if (ctype_digit($search)) {
                    $q->orWhere('favorites.product_id', (int) $search);
                }
            });
        }

        $wishlists->orderByDesc(DB::raw('MAX(favorites.id)'));

        $total = null;
        if (request()->has('limit')) {
            // Count the groups directly: paginate() would wrap the grouped select in a subquery.
            $total = (clone $wishlists)->toBase()->cloneWithout(['columns', 'groups', 'orders'])
                ->cloneWithoutBindings(['select', 'order'])->distinct()->count('favorites.product_id');
            $wishlists->forPage(max(1, (int) request()->input('page', 1)), max(1, (int) request()->input('limit')));
        }
        $rows = $wishlists->get()->map(function ($row) {
            $out = $row->toArray();
            $names = array_values(array_filter(explode('||', (string) ($row->customer_names ?? ''))));
            $out['customers'] = $names;
            unset($out['customer_names']);
            return $out;
        });
        return CommonHelper::responseWithData($rows, $total);
    }
}
