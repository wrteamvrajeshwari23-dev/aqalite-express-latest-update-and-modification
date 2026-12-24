<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\CommissionRule;
use App\Models\Role;
use App\Models\Seller;
use App\Services\CommissionResolver;
use Illuminate\Http\Request;

/**
 * A seller's own commission % per category (read side). Rates are saved together with the seller form
 * (SellerApiController::save / update, `category_commissions`); this controller only reads them.
 */
class CommissionDealsApiController extends Controller
{
    private function adminOnly()
    {
        $user = auth()->user();
        return (!$user || (int) $user->role_id === Role::$roleSeller)
            ? CommonHelper::responseError('you_dont_have_permission_to_update_to_this_status')
            : null;
    }

    // No parameter: the base Controller declares index() without one, and a typed parameter is a PHP fatal error.
    public function index()
    {
        if ($denied = $this->adminOnly()) {
            return $denied;
        }
        $seller = Seller::withoutGlobalScopes()->find((int) request()->seller_id);
        if (!$seller) {
            return CommonHelper::responseError('seller_not_found');
        }

        $categories = $this->categoryRates($seller);
        $names = $categories->pluck('name', 'id');

        $deals = CommissionRule::where('seller_id', $seller->id)->whereNotNull('category_id')->orderBy('id')->get()
            ->map(fn ($r) => ['id' => $r->id, 'category_id' => $r->category_id, 'category_name' => $names[$r->category_id] ?? ('#' . $r->category_id), 'rate_percent' => $r->rate_percent]);

        return CommonHelper::responseWithData([
            'default_rate' => (float) $seller->commission,
            'deals' => $deals,
            'categories' => $categories,
        ]);
    }

    /** Every category of the seller's module with the rate that would apply to this seller, and where it comes from. */
    private function categoryRates(Seller $seller)
    {
        $resolver = new CommissionResolver();
        return Category::withoutGlobalScope('module')
            ->where('module_id', $seller->module_id)->get()
            ->map(function ($c) use ($resolver, $seller) {
                $r = $resolver->resolve($seller->id, $c->id);
                return [
                    'id' => $c->id,
                    'name' => (string) $c->name,
                    'parent_id' => (int) $c->parent_id,
                    'rate' => $r['rate'],
                    'source' => $r['source'], // seller_category | category | seller | global
                ];
            })->values();
    }

    /** Seller panel: the logged-in seller's own rate per category (read only). */
    public function sellerRates()
    {
        // The login's seller: a seller user's employer too (App\Models\Admin::seller).
        $seller = auth()->user()->seller;
        if (!$seller) {
            return CommonHelper::responseError('seller_not_found');
        }
        return CommonHelper::responseWithData(
            $this->categoryRates($seller)->mapWithKeys(fn ($c) => [$c['id'] => ['rate' => $c['rate'], 'source' => $c['source']]])
        );
    }
}
