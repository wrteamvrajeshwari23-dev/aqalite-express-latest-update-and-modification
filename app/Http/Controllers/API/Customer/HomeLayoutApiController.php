<?php

namespace App\Http\Controllers\API\Customer;

use App\Helpers\CommonHelper;
use App\Helpers\HomeLayoutResolver;
use App\Http\Controllers\Controller;
use App\Models\PageLayout;
use App\Models\Seller;
use App\Models\SellerPage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * Customer Home Builder endpoints. The module comes from X-Module-Id; the live layout is chosen per
 * request by HomeLayoutResolver::pickLayout (schedule window -> alternate -> module default), so
 * scheduled switches happen on time without waiting for the scheduler.
 */
class HomeLayoutApiController extends Controller
{
    private function userId(): int
    {
        $user = auth('api-customers')->user();
        return $user ? (int) $user->id : 0;
    }

    /**
     * GET customer/home_layout
     * latitude, longitude (required), category_id (category-wise tab key), device (app|tablet|web),
     * offset, limit (section paging; 0 = all).
     */
    public function home(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'latitude' => 'required|numeric',
            'longitude' => 'required|numeric',
            'device' => 'nullable|in:app,tablet,web',
            'offset' => 'nullable|integer|min:0',
            'limit' => 'nullable|integer|min:0',
        ]);
        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }

        $resolver = (new HomeLayoutResolver())
            ->forDevice($request->input('device'))
            ->sectionWindow((int) $request->input('offset', 0), (int) $request->input('limit', 0))
            ->forLocation($request->latitude, $request->longitude, $this->userId());

        $data = $resolver->resolveHome($request->input('category_id'));
        $data['is_deliverable'] = $resolver->hasDeliverableSellers();

        return CommonHelper::responseWithData($data);
    }

    /** GET customer/page_builder?slug= | id=  (latitude/longitude optional: without them product blocks are empty). */
    public function page(Request $request)
    {
        if (!$request->filled('slug') && !$request->filled('id')) {
            return CommonHelper::responseError('slug_or_id_required');
        }
        $page = PageLayout::servable()
            ->when($request->filled('id'), fn($q) => $q->whereKey((int) $request->id), fn($q) => $q->where('slug', $request->slug))
            ->first();
        if (!$page) {
            return CommonHelper::responseError('page_not_found');
        }

        $resolver = (new HomeLayoutResolver())
            ->forDevice($request->input('device'))
            ->sectionWindow((int) $request->input('offset', 0), (int) $request->input('limit', 0))
            ->forLocation($request->input('latitude'), $request->input('longitude'), $this->userId());

        return CommonHelper::responseWithData($resolver->resolvePage($page));
    }

    /** Approved store from seller_id or seller_slug (any module: a store page shows that store's module). */
    private function storeFrom(Request $request): ?Seller
    {
        if (!$request->filled('seller_id') && !$request->filled('seller_slug')) {
            return null;
        }
        return Seller::withoutGlobalScopes()->whereNull('deleted_at')->where('status', Seller::$statusActive)
            ->when($request->filled('seller_id'), fn($q) => $q->whereKey((int) $request->seller_id), fn($q) => $q->where('slug', (string) $request->seller_slug))
            ->first();
    }

    /**
     * GET customer/seller_page?seller_id= | seller_slug=  [&slug= | &id=]  A store's own page (seller Page Builder); without
     * slug / id its store page (the default one). Only that store's products, categories and brands. latitude/longitude
     * optional: is_deliverable says whether the store delivers there.
     */
    public function sellerPage(Request $request)
    {
        $seller = $this->storeFrom($request);
        if (!$seller) {
            return CommonHelper::responseError('seller_not_found');
        }
        if ($request->filled('id') || $request->filled('slug')) {
            // A page by link: published, on and inside its live window (when it has one).
            $page = SellerPage::where('seller_id', $seller->id)
                ->when($request->filled('id'), fn($q) => $q->whereKey((int) $request->id), fn($q) => $q->where('slug', (string) $request->slug))
                ->first();
            $page = $page && $page->isOpen() ? $page : null;
            [$live] = $page ? SellerPage::pickLive((int) $seller->id) : [null];
            $isStorePage = $page && $live && $live->id === $page->id;
        } else {
            // The store page now: a page inside its live window, else the alternate of a closed one, else the default.
            [$page] = SellerPage::pickLive((int) $seller->id);
            $isStorePage = true;
        }
        if (!$page) {
            return CommonHelper::responseError('page_not_found');
        }
        // A store page is always in the store's module (product cards and lookups read the module from the request).
        $request->headers->set('X-Module-Id', (string) ((int) $seller->module_id ?: 1));

        $resolver = (new HomeLayoutResolver((int) $seller->module_id ?: null))
            ->forDevice($request->input('device'))
            ->sectionWindow((int) $request->input('offset', 0), (int) $request->input('limit', 0))
            ->forLocation($request->input('latitude'), $request->input('longitude'), $this->userId());
        $data = $resolver->resolveSellerPage($page, $seller, $isStorePage);

        $data['is_deliverable'] = null; // unknown without a location
        if (is_numeric($request->input('latitude')) && is_numeric($request->input('longitude'))) {
            $ids = CommonHelper::getSellerIds((float) $request->latitude, (float) $request->longitude);
            $ids = is_array($ids) ? $ids : (method_exists($ids, 'toArray') ? $ids->toArray() : (array) $ids);
            $data['is_deliverable'] = in_array((int) $seller->id, array_map('intval', $ids), true);
        }
        return CommonHelper::responseWithData($data);
    }

    /** GET customer/seller_pages?seller_id= | seller_slug=  The store's live pages (store page first). */
    public function sellerPages(Request $request)
    {
        $seller = $this->storeFrom($request);
        if (!$seller) {
            return CommonHelper::responseError('seller_not_found');
        }
        $resolver = new HomeLayoutResolver((int) $seller->module_id ?: null);
        $storeName = (string) ($seller->getTranslatedAttribute('store_name', app()->bound('lang_id') ? app('lang_id') : null) ?: $seller->store_name);
        $all = SellerPage::where('seller_id', $seller->id)->get()->keyBy('id');
        [$live] = SellerPage::pickLive((int) $seller->id, null, $all);
        $liveId = $live ? $live->id : 0;
        // Open pages only (published, on, inside their window); the store page now (is_default) first.
        $pages = $all->filter(fn(SellerPage $p) => $p->isOpen())
            ->sortBy(fn(SellerPage $p) => [$p->id === $liveId ? 0 : 1, $p->id])
            ->map(function (SellerPage $p) use ($resolver, $storeName, $liveId) {
                $title = $resolver->flattenText($p->title ?? '');
                return ['id' => $p->id, 'slug' => $p->slug, 'name' => $p->name, 'title' => $title !== '' ? $title : $storeName,
                    'is_default' => $p->id === $liveId, 'ends_at' => $p->ends_at ? $p->ends_at->copy()->setTimezone('UTC')->format('Y-m-d\TH:i:s\Z') : null];
            });
        return CommonHelper::responseWithData(['seller_id' => (int) $seller->id, 'pages' => $pages->values()]);
    }
}
