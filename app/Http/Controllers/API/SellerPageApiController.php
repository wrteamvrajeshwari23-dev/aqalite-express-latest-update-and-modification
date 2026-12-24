<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Helpers\HomeLayoutResolver;
use App\Http\Controllers\Controller;
use App\Models\Seller;
use App\Models\SellerPage;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Seller panel > Store pages (api/seller/page_builder/*): a seller's own Page Builder pages. Every read and write is
 * scoped to the signed-in seller (seller users act for their seller; permissions seller_page_builder_*).
 *
 * Pages use the Home Builder sections except "Nearby stores", and only links that stay in the store (product, category,
 * filtered list, another store page). Products, categories, brands and countries are always this seller's
 * (HomeLayoutResolver::forSeller), whatever ids a request sends.
 */
class SellerPageApiController extends Controller
{
    private const COLOR = 'regex:/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6}|[0-9a-fA-F]{8})$/';
    /** Section types a store page may use. */
    public const SECTION_TYPES = ['banner_slider', 'category_section', 'product_slider', 'product_tabs', 'brand_section',
        'grid_banner', 'title_image', 'text_section', 'country_section'];
    /** Link types a store page may use (category / filtered list open the store's own product list). */
    public const REDIRECT_TYPES = ['none', 'product', 'category', 'products', 'page'];

    private function seller(): ?Seller
    {
        $user = auth()->user();
        if (!$user || !$user->seller
            || !((int) $user->role_id === \App\Models\Role::$roleSeller || (method_exists($user, 'isSellerUser') && $user->isSellerUser()))) {
            return null;
        }
        return $user->seller;
    }

    private function page($id, Seller $seller): ?SellerPage
    {
        return SellerPage::where('seller_id', $seller->id)->whereKey((int) $id)->first();
    }

    private function noSeller()
    {
        return CommonHelper::responseError('seller_not_found');
    }

    /** Builder uploads of this seller only (page_builder/seller_<id>/...), the only files its pages may clean up. */
    private static function ownFiles(SellerPage $page, Seller $seller): array
    {
        $prefix = 'page_builder/seller_' . $seller->id . '/';
        return array_values(array_filter(HomeLayoutApiController::builderFiles($page), fn($f) => str_starts_with($f, $prefix)));
    }

    private static function utc($value): ?Carbon
    {
        return ($value === null || $value === '') ? null : Carbon::parse($value, 'UTC')->setTimezone('UTC');
    }

    private static function iso(?Carbon $c): ?string
    {
        return $c ? $c->copy()->setTimezone('UTC')->format('Y-m-d\TH:i:s\Z') : null;
    }

    /** Schedule fields of a page as the panel reads them (UTC ISO times, state, alternate's name). */
    private static function scheduleFields(SellerPage $page, array $states, $names): array
    {
        return [
            'scheduled_publish_at' => self::iso($page->scheduled_publish_at),
            'starts_at' => self::iso($page->starts_at),
            'ends_at' => self::iso($page->ends_at),
            'fallback_page_id' => $page->fallback_page_id,
            'fallback_page' => $page->fallback_page_id && isset($names[$page->fallback_page_id])
                ? ['id' => $page->fallback_page_id, 'name' => $names[$page->fallback_page_id]] : null,
            'schedule_state' => $states[$page->id] ?? 'inactive',
        ];
    }

    public function index()
    {
        if (!$seller = $this->seller()) {
            return $this->noSeller();
        }
        $states = SellerPage::scheduleStates((int) $seller->id);
        $names = SellerPage::where('seller_id', $seller->id)->pluck('name', 'id');
        $pages = SellerPage::where('seller_id', $seller->id)->orderByDesc('is_default')->orderByDesc('id')
            ->get(['id', 'name', 'slug', 'title', 'status', 'is_active', 'is_default', 'published_at', 'updated_at',
                'scheduled_publish_at', 'starts_at', 'ends_at', 'fallback_page_id'])
            ->map(function (SellerPage $page) use ($states, $names) {
                $row = array_merge($page->toArray(), self::scheduleFields($page, $states, $names));
                $raw = $page->getAttributes()['published_at'] ?? null;
                $row['published_at_formatted'] = $raw ? CommonHelper::formatDateTime($raw) : '';
                return $row;
            });
        return CommonHelper::responseWithData($pages);
    }

    /** Own pages, for "link to another page". */
    public function options()
    {
        if (!$seller = $this->seller()) {
            return $this->noSeller();
        }
        return CommonHelper::responseWithData(SellerPage::where('seller_id', $seller->id)->orderBy('name')
            ->get(['id', 'name', 'slug', 'status', 'is_active', 'is_default']));
    }

    /** The seller's products, the categories / brands / countries they are in: the editor's pickers and preview. */
    public function pickerData()
    {
        if (!$seller = $this->seller()) {
            return $this->noSeller();
        }
        $moduleId = (int) $seller->module_id ?: 1;
        $img = fn($path) => $path ? \App\Helpers\MediaStorage::url($path) : '';
        $variants = DB::table('product_variants')
            ->select('product_id', DB::raw('MIN(price) as price'), DB::raw('MIN(NULLIF(discounted_price,0)) as discounted_price'))
            ->whereNull('deleted_at')->groupBy('product_id');
        $products = DB::table('products as p')
            ->leftJoinSub($variants, 'v', 'v.product_id', '=', 'p.id')
            ->whereNull('p.deleted_at')->where('p.seller_id', $seller->id)->where('p.module_id', $moduleId)
            ->where('p.status', 1)->where('p.is_approved', 1)
            ->orderByDesc('p.id')->limit(2000)
            ->get(['p.id', 'p.name', 'p.image', 'p.category_id', 'p.brand_id', 'p.made_in', 'p.created_at', 'v.price', 'v.discounted_price'])
            ->map(fn($p) => [
                'id' => $p->id, 'name' => $p->name, 'image_url' => $img($p->image),
                'price' => (float) ($p->price ?? 0), 'discounted_price' => (float) ($p->discounted_price ?? 0),
                'category_id' => (int) $p->category_id, 'brand_id' => (int) ($p->brand_id ?: 0), 'seller_id' => (int) $seller->id,
                'made_in' => (int) ($p->made_in ?: 0), 'created_at' => $p->created_at,
            ]);

        $categoryIds = (new HomeLayoutResolver($moduleId))->forSeller((int) $seller->id)->sellerCategoryIds();
        $categories = empty($categoryIds) ? collect() : DB::table('categories')->whereIn('id', $categoryIds)->where('status', 1)
            ->orderBy('row_order')->get(['id', 'name', 'parent_id', 'image', 'row_order'])
            ->map(fn($c) => ['id' => $c->id, 'name' => $c->name, 'parent_id' => (int) $c->parent_id, 'image_url' => $img($c->image), 'row_order' => (int) $c->row_order]);

        $brandIds = $products->pluck('brand_id')->filter()->unique()->values();
        $brands = $brandIds->isEmpty() ? collect() : DB::table('brands')->whereIn('id', $brandIds)->where('status', 1)->orderBy('name')
            ->get(['id', 'name', 'image'])->map(fn($b) => ['id' => $b->id, 'name' => $b->name, 'image_url' => $img($b->image)]);

        $countryIds = $products->pluck('made_in')->filter()->unique()->values();
        $countries = $countryIds->isEmpty() ? collect() : DB::table('countries')->whereIn('id', $countryIds)->where('status', 1)
            ->get(['id', 'name', 'logo'])->map(fn($c) => ['id' => $c->id, 'name' => $c->name, 'image_url' => $img($c->logo)]);

        return CommonHelper::responseWithData([
            'products' => $products->values(),
            'categories' => $categories->values(),
            'brands' => $brands->values(),
            'sellers' => [],
            'countries' => $countries->values(),
            'store' => [
                'id' => (int) $seller->id,
                'store_name' => (string) $seller->store_name,
                'slug' => (string) $seller->slug,
                'logo_url' => (string) ($seller->logo_url ?? ''),
            ],
        ]);
    }

    public function edit($id)
    {
        if (!$seller = $this->seller()) {
            return $this->noSeller();
        }
        $page = $this->page($id, $seller);
        if (!$page) {
            return CommonHelper::responseError('page_not_found');
        }
        $data = array_merge($page->toArray(), self::scheduleFields($page, SellerPage::scheduleStates((int) $seller->id),
            SellerPage::where('seller_id', $seller->id)->pluck('name', 'id')));
        $data['settings'] = $page->headerSettings();
        return CommonHelper::responseWithData(HomeLayoutResolver::absolutizeImageUrls($data));
    }

    /**
     * Error key when a section tree uses something a store page may not (a section type, a link type, a product or
     * page of someone else), else null. Manual product lists are trimmed to the seller's own products.
     */
    private function sanitizeTree(?array &$tree, Seller $seller): ?string
    {
        if (!is_array($tree)) {
            return null;
        }
        $own = DB::table('products')->where('seller_id', $seller->id)->whereNull('deleted_at')->pluck('id')->map(fn($v) => (int) $v)->flip();
        $ownPages = SellerPage::where('seller_id', $seller->id)->pluck('id')->map(fn($v) => (int) $v)->flip();
        foreach ($tree['sections'] ?? [] as $section) {
            if (!in_array($section['type'] ?? '', self::SECTION_TYPES, true)) {
                return 'section_not_allowed_on_store_page';
            }
        }
        $error = null;
        $walk = function (&$node) use (&$walk, &$error, $own, $ownPages) {
            if (!is_array($node) || $error) {
                return;
            }
            if (array_key_exists('redirect_type', $node)) {
                $type = (string) ($node['redirect_type'] ?: 'none');
                $id = (int) ($node['redirect_id'] ?? 0);
                if (!in_array($type, self::REDIRECT_TYPES, true)) {
                    $error = 'link_not_allowed_on_store_page';
                    return;
                }
                if ($type === 'product' && $id && !isset($own[$id])) {
                    $error = 'link_to_another_sellers_product';
                    return;
                }
                if ($type === 'page' && $id && !isset($ownPages[$id])) {
                    $error = 'link_to_another_sellers_page';
                    return;
                }
                $node['redirect_url'] = ''; // no outside links
            }
            if (isset($node['manual_product_ids']) && is_array($node['manual_product_ids'])) {
                $node['manual_product_ids'] = array_values(array_filter($node['manual_product_ids'], fn($pid) => isset($own[(int) $pid])));
            }
            foreach ($node as &$child) {
                $walk($child);
            }
            unset($child);
        };
        $walk($tree);
        return $error;
    }

    public function save(Request $request)
    {
        if (!$seller = $this->seller()) {
            return $this->noSeller();
        }
        $validator = Validator::make($request->all(), [
            'id' => 'nullable|integer',
            'name' => 'required|string|max:191',
            'slug' => 'nullable|string|max:191',
            'title' => 'nullable|array',
            'settings' => 'nullable|array',
            'is_active' => 'nullable|boolean',
            'draft_json' => 'nullable',
            'published_json' => 'nullable',
            'header_color' => ['nullable', self::COLOR],
            'title_color' => ['nullable', self::COLOR],
            'header_color_dark' => ['nullable', self::COLOR],
            'title_color_dark' => ['nullable', self::COLOR],
        ]);
        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }

        if ($request->filled('id')) {
            $page = $this->page($request->id, $seller);
            if (!$page) {
                return CommonHelper::responseError('page_not_found');
            }
        } else {
            $page = new SellerPage(['seller_id' => $seller->id, 'module_id' => (int) $seller->module_id ?: 1]);
        }

        $filesBefore = $page->exists ? self::ownFiles($page, $seller) : [];
        $slug = Str::slug($request->filled('slug') ? $request->slug : ($page->slug ?: $request->name)) ?: 'page';
        $slug = substr($slug, 0, 180);
        if (!$request->filled('slug') && !$page->exists) {
            $base = $slug;
            $n = 1;
            while (SellerPage::where('seller_id', $seller->id)->where('slug', $slug)->exists()) {
                $slug = $base . '-' . (++$n);
            }
        } elseif (SellerPage::where('seller_id', $seller->id)->where('slug', $slug)->where('id', '!=', $page->id ?? 0)->exists()) {
            return CommonHelper::responseError('slug_already_exists');
        }

        $page->name = $request->name;
        $page->slug = $slug;
        if ($request->has('title')) {
            $page->title = $request->input('title');
        }
        if ($request->has('settings')) {
            $settings = [];
            foreach (SellerPage::SETTINGS as $key => $default) {
                $settings[$key] = filter_var($request->input('settings.' . $key, $default), FILTER_VALIDATE_BOOLEAN);
            }
            $page->settings = $settings;
        } elseif (!$page->exists) {
            $page->settings = SellerPage::SETTINGS;
        }
        if ($request->has('is_active')) {
            if ($page->is_default && !$request->boolean('is_active')) {
                return CommonHelper::responseError('store_page_must_stay_active');
            }
            $page->is_active = $request->boolean('is_active');
        }
        foreach (['header_color', 'title_color', 'header_color_dark', 'title_color_dark'] as $color) {
            if ($request->has($color)) {
                $page->{$color} = $request->filled($color) ? $request->input($color) : null;
            }
        }
        foreach (['draft_json', 'published_json'] as $field) {
            if ($request->has($field)) {
                $value = $request->input($field);
                if (is_string($value)) {
                    $value = json_decode($value, true);
                }
                if (CommonHelper::containsUnsafeUrl($value)) {
                    return CommonHelper::responseError('layout_contains_an_unsafe_link');
                }
                if ($error = $this->sanitizeTree($value, $seller)) {
                    return response()->json(['status' => 0, 'message' => __($error), 'error_code' => $error], 422);
                }
                $page->{$field} = HomeLayoutResolver::normalizeImagePaths($value);
            }
        }
        if (!$page->exists) {
            $page->status = 'draft';
            $page->is_default = false;
        }
        $page->save();
        HomeLayoutApiController::cleanupSwappedImages($filesBefore, $page);

        return CommonHelper::responseSuccessWithData('page_saved_successfully', $page->fresh());
    }

    public function publish(Request $request)
    {
        if (!$seller = $this->seller()) {
            return $this->noSeller();
        }
        $page = $this->page($request->id, $seller);
        if (!$page) {
            return CommonHelper::responseError('page_not_found');
        }
        $filesBefore = self::ownFiles($page, $seller);
        if ($request->input('from') !== 'published') {
            $page->published_json = $page->draft_json;
        }
        $page->status = 'published';
        $page->published_at = now();
        $page->scheduled_publish_at = null;
        $page->save();
        HomeLayoutApiController::cleanupSwappedImages($filesBefore, $page->fresh());
        return CommonHelper::responseSuccessWithData('page_published_successfully', $page->fresh());
    }

    public function clone(Request $request)
    {
        if (!$seller = $this->seller()) {
            return $this->noSeller();
        }
        $source = $this->page($request->id, $seller);
        if (!$source) {
            return CommonHelper::responseError('page_not_found');
        }
        $copy = $source->replicate(['published_json', 'published_at']);
        $copy->name = mb_substr($source->name, 0, 184) . ' (copy)';
        $base = substr(Str::slug($copy->name) ?: 'page', 0, 180);
        $slug = $base;
        $n = 1;
        while (SellerPage::where('seller_id', $seller->id)->where('slug', $slug)->exists()) {
            $slug = $base . '-' . (++$n);
        }
        $copy->slug = $slug;
        $copy->status = 'draft';
        $copy->is_default = false;
        $copy->draft_json = $source->published_json ?? $source->draft_json;
        $copy->published_json = null;
        $copy->published_at = null;
        $copy->scheduled_publish_at = null;
        $copy->starts_at = null;
        $copy->ends_at = null;
        $copy->fallback_page_id = null;
        $copy->save();
        return CommonHelper::responseWithData(['id' => $copy->id, 'message' => __('page_cloned_successfully')]);
    }

    public function toggleActive(Request $request)
    {
        if (!$seller = $this->seller()) {
            return $this->noSeller();
        }
        $page = $this->page($request->id, $seller);
        if (!$page) {
            return CommonHelper::responseError('page_not_found');
        }
        if ($page->is_default && !$request->boolean('is_active')) {
            return CommonHelper::responseError('store_page_must_stay_active');
        }
        $page->is_active = $request->boolean('is_active');
        $page->save();
        return CommonHelper::responseSuccess('page_status_updated');
    }

    /** Make a published page the store page (the one opened from the store card). */
    public function setDefault(Request $request)
    {
        if (!$seller = $this->seller()) {
            return $this->noSeller();
        }
        $page = $this->page($request->id, $seller);
        if (!$page) {
            return CommonHelper::responseError('page_not_found');
        }
        if ($page->status !== 'published' || !$page->is_active) {
            return CommonHelper::responseError('only_live_page_can_be_store_page');
        }
        DB::transaction(function () use ($page, $seller) {
            SellerPage::where('seller_id', $seller->id)->where('id', '!=', $page->id)->update(['is_default' => 0]);
            // The store page is always on: no live window, nothing to hand over to.
            $page->is_default = true;
            $page->starts_at = null;
            $page->ends_at = null;
            $page->fallback_page_id = null;
            $page->save();
        });
        return CommonHelper::responseSuccess('store_page_updated');
    }

    public function delete(Request $request)
    {
        if (!$seller = $this->seller()) {
            return $this->noSeller();
        }
        $page = $this->page($request->id, $seller);
        if (!$page) {
            return CommonHelper::responseError('page_not_found');
        }
        if ($page->is_default) {
            return CommonHelper::responseError('store_page_cannot_be_deleted');
        }
        $files = self::ownFiles($page, $seller);
        // Pages that handed over to this one fall back to the store page instead.
        SellerPage::where('seller_id', $seller->id)->where('fallback_page_id', $page->id)->update(['fallback_page_id' => null]);
        $page->delete();
        HomeLayoutApiController::deleteUnusedBuilderFiles($files, ['seller_pages' => ['id', [$page->id]]]);
        return CommonHelper::responseSuccess('page_deleted_successfully');
    }

    /** Publish the draft at a given time (UTC); empty cancels. */
    public function schedule(Request $request)
    {
        if (!$seller = $this->seller()) {
            return $this->noSeller();
        }
        $page = $this->page($request->id, $seller);
        if (!$page) {
            return CommonHelper::responseError('page_not_found');
        }
        $dates = Validator::make($request->all(), ['scheduled_publish_at' => 'nullable|date']);
        if ($dates->fails()) {
            return CommonHelper::responseError($dates->errors()->first());
        }
        $at = self::utc($request->input('scheduled_publish_at'));
        if ($at && $at->lte(Carbon::now('UTC'))) {
            return CommonHelper::responseError('schedule_time_must_be_in_future');
        }
        $page->scheduled_publish_at = $at;
        $page->save();
        $data = array_merge($page->fresh()->toArray(), ['scheduled_publish_at' => self::iso($at)]);
        return CommonHelper::responseSuccessWithData($at ? 'page_publish_scheduled' : 'page_schedule_cancelled', $data);
    }

    /**
     * Live window: starts_at (null = as soon as it is published and on), ends_at (optional closing time) and
     * fallback_page_id (page that takes over when it closes; else the store page). While open, the page is the store
     * page. Not for the store page itself.
     */
    public function setSchedule(Request $request)
    {
        if (!$seller = $this->seller()) {
            return $this->noSeller();
        }
        $page = $this->page($request->id, $seller);
        if (!$page) {
            return CommonHelper::responseError('page_not_found');
        }
        if ($page->is_default && ($request->filled('starts_at') || $request->filled('ends_at'))) {
            return CommonHelper::responseError('store_page_cannot_be_scheduled');
        }
        $dates = Validator::make($request->all(), ['starts_at' => 'nullable|date', 'ends_at' => 'nullable|date']);
        if ($dates->fails()) {
            return CommonHelper::responseError($dates->errors()->first());
        }
        $starts = self::utc($request->input('starts_at'));
        $ends = self::utc($request->input('ends_at'));
        if ($starts && $ends && $ends->lte($starts)) {
            return CommonHelper::responseError('closing_time_must_be_after_start_time');
        }
        if ($ends && $ends->lte(Carbon::now('UTC')) && (!$page->ends_at || !$page->ends_at->eq($ends))) {
            return CommonHelper::responseError('closing_time_must_be_in_future');
        }

        $fallbackId = $request->filled('fallback_page_id') ? (int) $request->fallback_page_id : null;
        if ($fallbackId) {
            if (!$ends) {
                return CommonHelper::responseError('set_a_closing_time_to_choose_alternate_page');
            }
            $pages = SellerPage::where('seller_id', $seller->id)->get()->keyBy('id');
            $fallback = $pages->get($fallbackId);
            if (!$fallback || $fallback->id === $page->id) {
                return CommonHelper::responseError('invalid_alternate_page');
            }
            // No loops: following the alternates must never come back here.
            $seen = [$page->id => true];
            $next = $fallback;
            while ($next) {
                if (isset($seen[$next->id])) {
                    return CommonHelper::responseError('alternate_page_loop');
                }
                $seen[$next->id] = true;
                $next = $next->fallback_page_id ? $pages->get($next->fallback_page_id) : null;
            }
        }

        $page->starts_at = $starts;
        $page->ends_at = $ends;
        $page->fallback_page_id = $ends ? $fallbackId : null;
        if ($starts || $ends) {
            $page->is_active = true;
        }
        $page->save();

        $fresh = $page->fresh();
        $data = array_merge($fresh->toArray(), self::scheduleFields($fresh, SellerPage::scheduleStates((int) $seller->id),
            SellerPage::where('seller_id', $seller->id)->pluck('name', 'id')));
        return CommonHelper::responseSuccessWithData('page_schedule_saved', $data);
    }

    /** Images go to page_builder/seller_<id>/ (no SVG: it can carry script). */
    public function uploadImage(Request $request)
    {
        if (!$seller = $this->seller()) {
            return $this->noSeller();
        }
        $validator = Validator::make($request->all(), [
            'image' => 'required|file|mimes:jpeg,jpg,png,gif,webp|max:10240',
        ]);
        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }
        $file = $request->file('image');
        $name = \App\Helpers\SafeUpload::imageName($file);
        $path = \App\Helpers\MediaStorage::disk()->putFileAs('page_builder/seller_' . $seller->id, $file, $name);
        return CommonHelper::responseWithData(['path' => $path, 'url' => \App\Helpers\MediaStorage::url($path)]);
    }
}
