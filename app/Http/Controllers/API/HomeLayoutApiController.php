<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Helpers\HomeLayoutResolver;
use App\Http\Controllers\Controller;
use App\Models\HomeLayout;
use App\Support\HomeBuilder\HeaderGradient;
use App\Support\HomeBuilder\ModuleButtonColors;
use App\Support\HomeBuilder\SellerRedirects;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Admin API for the Home Builder. Every query is scoped to the current module (X-Module-Id) by the
 * HasModuleContext global scope on HomeLayout, so each module keeps its own home pages.
 */
class HomeLayoutApiController extends Controller
{
    private const META_FIELDS = ['name', 'home_type', 'is_active'];
    private const JSON_FIELDS = [
        'category_ids', 'draft_json', 'published_json',
        'category_layouts_draft', 'category_layouts_published', 'category_tabs_draft', 'category_tabs_published',
    ];

    private function moduleId(): int
    {
        return (int) (request()->header('X-Module-Id') ?: 1);
    }

    /** UTC "Y-m-d H:i:s" (or ISO) -> Carbon UTC, '' / null -> null. */
    private static function utc($value): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }
        return Carbon::parse($value, 'UTC')->setTimezone('UTC');
    }

    private static function iso(?Carbon $c): ?string
    {
        return $c ? $c->copy()->setTimezone('UTC')->format('Y-m-d\TH:i:s\Z') : null;
    }

    private function present(HomeLayout $l, array $states, $names): array
    {
        return [
            'id' => $l->id,
            'module_id' => $l->module_id,
            'name' => $l->name,
            'home_type' => $l->home_type,
            'status' => $l->status,
            'is_active' => (bool) $l->is_active,
            'is_default' => (bool) $l->is_default,
            'published_at' => self::iso($l->published_at),
            'scheduled_publish_at' => self::iso($l->scheduled_publish_at),
            'starts_at' => self::iso($l->starts_at),
            'ends_at' => self::iso($l->ends_at),
            'fallback_layout_id' => $l->fallback_layout_id,
            'fallback_layout' => $l->fallback_layout_id && isset($names[$l->fallback_layout_id])
                ? ['id' => $l->fallback_layout_id, 'name' => $names[$l->fallback_layout_id]] : null,
            'schedule_state' => $states[$l->id]['state'] ?? 'inactive',
            'is_live' => $states[$l->id]['is_live'] ?? false,
            'updated_at' => self::iso($l->updated_at),
        ];
    }

    public function getLayouts()
    {
        $rows = HomeLayout::orderByDesc('is_default')->orderByDesc('id')
            ->get(['id', 'module_id', 'name', 'home_type', 'status', 'is_active', 'is_default', 'published_at', 'scheduled_publish_at', 'starts_at', 'ends_at', 'fallback_layout_id', 'updated_at']);
        $states = HomeLayoutResolver::scheduleStates($this->moduleId());
        $names = $rows->pluck('name', 'id');
        return CommonHelper::responseWithData($rows->map(fn($l) => $this->present($l, $states, $names))->values());
    }

    /** Light list for pickers (alternate home page). */
    /**
     * The floating spin wheel button the customer app draws on the home screen, for the builder's preview: shown when the module
     * has a live spin the wheel campaign (active, in its dates, enough prizes) with "Floating button" on. Colours are the
     * wheel's segment colours; position is the campaign's (left / right).
     */
    public function spinButton(Request $request)
    {
        $moduleId = (int) ($request->input('module_id') ?: $request->header('X-Module-Id') ?: 1);
        $c = \App\Services\SpinWheelService::live($moduleId);
        $placement = $c ? \App\Services\SpinWheelService::placement($c->placement) : null;
        if (!$c || empty($placement['floating_button'])) {
            return CommonHelper::responseWithData(['enabled' => false]);
        }
        return CommonHelper::responseWithData([
            'enabled' => true,
            'position' => $placement['floating_position'],
            'colors' => array_values(\App\Services\SpinWheelService::segmentColors($c)),
        ]);
    }

    public function options()
    {
        return CommonHelper::responseWithData(
            HomeLayout::orderByDesc('is_default')->orderBy('name')->get(['id', 'name', 'status', 'is_default', 'home_type'])
        );
    }

    /**
     * Picker + live-preview data for the current module in one call:
     * products (one row per product with its first variant's price), categories, brands, sellers, countries.
     */
    public function pickerData()
    {
        $moduleId = $this->moduleId();
        $img = fn($path) => $path ? \App\Helpers\MediaStorage::url($path) : '';

        $variants = DB::table('product_variants')
            ->select('product_id', DB::raw('MIN(price) as price'), DB::raw('MIN(NULLIF(discounted_price,0)) as discounted_price'))
            ->groupBy('product_id');
        $products = DB::table('products as p')
            ->leftJoinSub($variants, 'v', 'v.product_id', '=', 'p.id')
            ->whereNull('p.deleted_at')->where('p.module_id', $moduleId)->where('p.status', 1)->where('p.is_approved', 1)
            ->orderByDesc('p.id')->limit(2000)
            ->get(['p.id', 'p.name', 'p.image', 'p.category_id', 'p.brand_id', 'p.seller_id', 'p.made_in', 'p.created_at', 'v.price', 'v.discounted_price'])
            ->map(fn($p) => [
                'id' => $p->id, 'name' => $p->name, 'image_url' => $img($p->image),
                'price' => (float) ($p->price ?? 0), 'discounted_price' => (float) ($p->discounted_price ?? 0),
                'category_id' => (int) $p->category_id, 'brand_id' => (int) ($p->brand_id ?: 0), 'seller_id' => (int) $p->seller_id,
                'made_in' => (int) ($p->made_in ?: 0), 'created_at' => $p->created_at,
            ]);

        $categories = DB::table('categories')->where('module_id', $moduleId)->where('status', 1)->orderBy('row_order')
            ->get(['id', 'name', 'parent_id', 'image', 'row_order'])
            ->map(fn($c) => ['id' => $c->id, 'name' => $c->name, 'parent_id' => (int) $c->parent_id, 'image_url' => $img($c->image), 'row_order' => (int) $c->row_order]);

        $brands = DB::table('brands')->where('module_id', $moduleId)->where('status', 1)->orderBy('name')
            ->get(['id', 'name', 'image'])->map(fn($b) => ['id' => $b->id, 'name' => $b->name, 'image_url' => $img($b->image)]);

        // The module's approved sellers only (status 1, not deleted): the live-preview seller row and the
        // `seller` redirect picker. Pending / rejected / deactivated / blocked / removed sellers are left out.
        $sellers = collect(SellerRedirects::options($moduleId));

        $countryIds = $products->pluck('made_in')->filter()->unique()->values();
        $countries = $countryIds->isEmpty() ? collect() : DB::table('countries')->whereIn('id', $countryIds)->where('status', 1)
            ->get(['id', 'name', 'logo'])->map(fn($c) => ['id' => $c->id, 'name' => $c->name, 'image_url' => $img($c->logo)]);

        return CommonHelper::responseWithData([
            'products' => $products->values(),
            'categories' => $categories->values(),
            'brands' => $brands->values(),
            'sellers' => $sellers->values(),
            'countries' => $countries->values(),
        ]);
    }

    public function edit($id)
    {
        $layout = HomeLayout::find($id);
        if (!$layout) {
            return CommonHelper::responseError('home_layout_not_found');
        }
        $states = HomeLayoutResolver::scheduleStates($this->moduleId());
        $names = HomeLayout::pluck('name', 'id');
        $data = array_merge($layout->toArray(), $this->present($layout, $states, $names));
        // Header gradient keys on every config (older layouts were saved before they existed).
        foreach (['draft_json', 'published_json'] as $k) {
            $data[$k] = HeaderGradient::withDefaults($data[$k] ?? null);
        }
        foreach (['category_layouts_draft', 'category_layouts_published'] as $k) {
            $data[$k] = HeaderGradient::mapWithDefaults($data[$k] ?? null);
        }
        return CommonHelper::responseWithData(HomeLayoutResolver::absolutizeImageUrls($data));
    }

    public function save(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'nullable|integer',
            'name' => 'required_without:id|string|max:191',
            'home_type' => 'nullable|in:module,category',
            'is_active' => 'nullable|boolean',
        ]);
        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }

        // Header module button colours: required + valid colours while switched on (every config sent). Checked
        // before anything is written, so a refused save changes nothing.
        $colorErrors = $this->moduleColorErrors($request);
        if (!empty($colorErrors)) {
            return response()->json([
                'status' => 0,
                'message' => reset($colorErrors),
                'errors' => $colorErrors,
            ], 422);
        }

        $layout = $request->filled('id') ? HomeLayout::find($request->id) : new HomeLayout();
        if (!$layout) {
            return CommonHelper::responseError('home_layout_not_found');
        }
        $isNew = !$layout->exists;

        // `seller` redirects must point at an approved seller of the layout's module.
        $sellerError = self::sellerRedirectError($request, $isNew ? $this->moduleId() : (int) $layout->module_id);
        if ($sellerError !== null) {
            return response()->json(['status' => 0, 'message' => $sellerError, 'errors' => ['redirect_id' => $sellerError]], 422);
        }

        $filesBefore = $isNew ? [] : self::builderFiles($layout);

        foreach (self::META_FIELDS as $field) {
            if ($request->has($field)) {
                $layout->{$field} = $field === 'is_active' ? (bool) $request->boolean('is_active') : $request->input($field);
            }
        }
        foreach (self::JSON_FIELDS as $field) {
            if ($request->has($field)) {
                $value = $request->input($field);
                if (is_string($value)) {
                    $decoded = json_decode($value, true);
                    $value = json_last_error() === JSON_ERROR_NONE ? $decoded : null;
                }
                if (CommonHelper::containsUnsafeUrl($value)) {
                    return CommonHelper::responseError('layout_contains_an_unsafe_link');
                }
                $layout->{$field} = self::cleanModuleColors($field, HomeLayoutResolver::normalizeImagePaths($value));
            }
        }

        if ($isNew) {
            $layout->module_id = $this->moduleId();
            $layout->home_type = $layout->home_type ?: HomeLayout::TYPE_MODULE;
            $layout->status = 'draft';
            $layout->is_active = $request->has('is_active') ? $layout->is_active : true;
            // The first layout of a module becomes its default.
            $layout->is_default = !HomeLayout::where('is_default', 1)->exists();
        }
        $layout->save();
        self::cleanupSwappedImages($filesBefore, $layout);

        return CommonHelper::responseSuccessWithData('home_layout_saved_successfully', $layout->fresh());
    }

    /** First refused `seller` redirect among the layout trees in the request (null when all are fine). */
    public static function sellerRedirectError(Request $request, int $moduleId, array $fields = ['draft_json', 'published_json', 'category_layouts_draft', 'category_layouts_published']): ?string
    {
        foreach ($fields as $field) {
            if (!$request->has($field)) {
                continue;
            }
            $value = $request->input($field);
            if (is_string($value)) {
                $value = json_decode($value, true);
            }
            if ($error = SellerRedirects::error($value, $moduleId)) {
                return $error;
            }
        }
        return null;
    }

    /** Header configs in a saved field: [label => config]. Module layouts hold one, category layouts one per tab. */
    private static function headerConfigs(string $field, $value): array
    {
        if (!is_array($value)) {
            return [];
        }
        if (in_array($field, ['draft_json', 'published_json'], true)) {
            return ['' => $value];
        }
        if (!in_array($field, ['category_layouts_draft', 'category_layouts_published'], true)) {
            return [];
        }
        $out = [];
        $walk = function ($map, $path) use (&$walk, &$out) {
            foreach ($map as $key => $cfg) {
                if (!is_array($cfg)) {
                    continue;
                }
                if (isset($cfg['sections']) || isset($cfg['background_theme']) || isset($cfg['module_colors_enabled'])) {
                    $out[$path . $key] = $cfg;
                } else {
                    $walk($cfg, $path . $key . '/'); // older per-channel split: channel => { tabKey: config }
                }
            }
        };
        $walk($value, '');
        return $out;
    }

    /** Validation errors of the module button colours of every header config in the request ([field => message]). */
    private function moduleColorErrors(Request $request): array
    {
        $tabNames = [];
        foreach (['category_tabs_draft', 'category_tabs_published'] as $tf) {
            $tabs = $request->input($tf);
            if (is_string($tabs)) {
                $tabs = json_decode($tabs, true);
            }
            foreach ((array) $tabs as $tab) {
                if (is_array($tab)) {
                    $key = (string) ($tab['key'] ?? ($tab['category_id'] ?? ''));
                    $name = $tab['name'] ?? '';
                    if (is_array($name)) {
                        $name = reset($name) ?: '';
                    }
                    if ($key !== '' && is_string($name) && trim($name) !== '') {
                        $tabNames[$key] = trim($name);
                    }
                }
            }
        }
        $errors = [];
        foreach (['draft_json', 'published_json', 'category_layouts_draft', 'category_layouts_published'] as $field) {
            if (!$request->has($field)) {
                continue;
            }
            $value = $request->input($field);
            if (is_string($value)) {
                $value = json_decode($value, true);
            }
            foreach (self::headerConfigs($field, $value) as $key => $cfg) {
                $where = $key === '' ? '' : __('category') . ' "' . ($tabNames[(string) $key] ?? $key) . '"';
                foreach (ModuleButtonColors::errors($cfg, $where) as $k => $msg) {
                    $errors[$field . ($key === '' ? '' : '.' . $key) . '.' . $k] = $msg;
                }
            }
        }
        return $errors;
    }

    /** Stored shape of the module button colours on every header config of a saved field. */
    private static function cleanModuleColors(string $field, $value)
    {
        if (!is_array($value) || empty($value)) {
            return $value;
        }
        if (in_array($field, ['draft_json', 'published_json'], true)) {
            return ModuleButtonColors::clean($value);
        }
        if (!in_array($field, ['category_layouts_draft', 'category_layouts_published'], true)) {
            return $value;
        }
        $walk = function ($map) use (&$walk) {
            foreach ($map as $key => $cfg) {
                if (!is_array($cfg)) {
                    continue;
                }
                $map[$key] = (isset($cfg['sections']) || isset($cfg['background_theme']) || isset($cfg['module_colors_enabled']))
                    ? ModuleButtonColors::clean($cfg) : $walk($cfg);
            }
            return $map;
        };
        return $walk($value);
    }

    public function publish(Request $request)
    {
        $layout = HomeLayout::find($request->id);
        if (!$layout) {
            return CommonHelper::responseError('home_layout_not_found');
        }
        $filesBefore = self::builderFiles($layout);
        $request->input('from') === 'published' ? $layout->markPublished() : $layout->publishDraft();
        self::cleanupSwappedImages($filesBefore, $layout->fresh());
        return CommonHelper::responseSuccessWithData('home_layout_published_successfully', $layout->fresh());
    }

    /** Publish the draft at a given time (UTC); empty cancels. */
    public function schedule(Request $request)
    {
        $layout = HomeLayout::find($request->id);
        if (!$layout) {
            return CommonHelper::responseError('home_layout_not_found');
        }
        // An unreadable date used to throw a 500 from Carbon::parse.
        $dates = Validator::make($request->all(), ['scheduled_publish_at' => 'nullable|date']);
        if ($dates->fails()) {
            return CommonHelper::responseError($dates->errors()->first());
        }
        $at = self::utc($request->input('scheduled_publish_at'));
        if ($at && $at->lte(Carbon::now('UTC'))) {
            return CommonHelper::responseError('schedule_time_must_be_in_future');
        }
        $layout->scheduled_publish_at = $at;
        $layout->save();
        return CommonHelper::responseSuccessWithData($at ? 'home_layout_publish_scheduled' : 'home_layout_schedule_cancelled', $layout->fresh());
    }

    /**
     * Live window + alternate home page.
     * starts_at: go live from (null = immediately once published); ends_at: closing time (optional);
     * fallback_layout_id: home page that takes over when this one closes (optional; default otherwise).
     */
    public function setSchedule(Request $request)
    {
        $layout = HomeLayout::find($request->id);
        if (!$layout) {
            return CommonHelper::responseError('home_layout_not_found');
        }
        if ($layout->is_default && ($request->filled('starts_at') || $request->filled('ends_at'))) {
            return CommonHelper::responseError('default_home_page_cannot_be_scheduled');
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
        if ($ends && $ends->lte(Carbon::now('UTC')) && (!$layout->ends_at || !$layout->ends_at->eq($ends))) {
            return CommonHelper::responseError('closing_time_must_be_in_future');
        }

        $fallbackId = $request->filled('fallback_layout_id') ? (int) $request->fallback_layout_id : null;
        if ($fallbackId) {
            if (!$ends) {
                return CommonHelper::responseError('set_a_closing_time_to_choose_alternate');
            }
            $fallback = HomeLayout::find($fallbackId);
            if (!$fallback || $fallback->id === $layout->id) {
                return CommonHelper::responseError('invalid_alternate_home_page');
            }
            // No loops: following the alternate chain must never come back here.
            $seen = [$layout->id => true];
            $next = $fallback;
            while ($next) {
                if (isset($seen[$next->id])) {
                    return CommonHelper::responseError('alternate_home_page_loop');
                }
                $seen[$next->id] = true;
                $next = $next->fallback_layout_id ? HomeLayout::find($next->fallback_layout_id) : null;
            }
        }

        $layout->starts_at = $starts;
        $layout->ends_at = $ends;
        $layout->fallback_layout_id = $ends ? $fallbackId : null;
        if ($starts || $ends) {
            $layout->is_active = true;
        }
        $layout->save();

        return CommonHelper::responseSuccessWithData('home_page_schedule_saved', $layout->fresh());
    }

    /** Make a published layout the module's default (always-on base home page). */
    public function setDefault(Request $request)
    {
        $layout = HomeLayout::find($request->id);
        if (!$layout) {
            return CommonHelper::responseError('home_layout_not_found');
        }
        if ($layout->status !== 'published') {
            return CommonHelper::responseError('publish_before_making_default');
        }
        DB::transaction(function () use ($layout) {
            HomeLayout::where('id', '!=', $layout->id)->update(['is_default' => 0]);
            $layout->is_default = true;
            $layout->is_active = true;
            // The default is always on: no window.
            $layout->starts_at = null;
            $layout->ends_at = null;
            $layout->fallback_layout_id = null;
            $layout->save();
        });
        return CommonHelper::responseSuccess('default_home_page_updated');
    }

    public function toggleActive(Request $request)
    {
        $layout = HomeLayout::find($request->id);
        if (!$layout) {
            return CommonHelper::responseError('home_layout_not_found');
        }
        $active = $request->boolean('is_active');
        if ($layout->is_default && !$active) {
            return CommonHelper::responseError('default_home_page_cannot_be_deactivated');
        }
        if ($active && $layout->status !== 'published') {
            return CommonHelper::responseError('publish_before_activating');
        }
        $layout->is_active = $active;
        $layout->save();
        return CommonHelper::responseSuccess($active ? 'home_layout_activated' : 'home_layout_deactivated');
    }

    public function clone(Request $request)
    {
        $source = HomeLayout::find($request->id);
        if (!$source) {
            return CommonHelper::responseError('home_layout_not_found');
        }
        $nameCheck = Validator::make($request->all(), ['name' => 'nullable|string|max:191']);
        if ($nameCheck->fails()) {
            return CommonHelper::responseError($nameCheck->errors()->first());
        }
        $copy = new HomeLayout();
        $copy->module_id = $source->module_id;
        // name is varchar(191): a long name plus " (copy)" no longer overflows it.
        $copy->name = $request->filled('name') ? $request->name : (mb_substr($source->name, 0, 184) . ' (copy)');
        $copy->home_type = $source->home_type;
        $copy->status = 'draft';
        $copy->is_active = true;
        $copy->is_default = false;
        $copy->category_ids = $source->category_ids;
        $copy->draft_json = $source->published_json ?? $source->draft_json;
        $copy->category_layouts_draft = $source->category_layouts_published ?? $source->category_layouts_draft;
        $copy->category_tabs_draft = $source->category_tabs_published ?? $source->category_tabs_draft;
        $copy->save();
        return CommonHelper::responseWithData(['id' => $copy->id, 'message' => __('home_layout_cloned_successfully')]);
    }

    public function delete(Request $request)
    {
        $layout = HomeLayout::find($request->id);
        if (!$layout) {
            return CommonHelper::responseError('home_layout_not_found');
        }
        if ($layout->is_default) {
            return CommonHelper::responseError('default_home_page_cannot_be_deleted');
        }
        // Layouts that switched to this one when closing fall back to the default instead.
        HomeLayout::where('fallback_layout_id', $layout->id)->update(['fallback_layout_id' => null]);
        // Images uploaded in the builder for this page (draft and published, every section) go with it, unless another
        // page, template or record still uses the same file (duplicated pages share images).
        $files = self::builderFiles($layout);
        $layout->delete();
        $this->deleteUnusedBuilderFiles($files, ['home_layouts' => ['id', [$layout->id]]]);
        return CommonHelper::responseSuccess('home_layout_deleted_successfully');
    }

    public function uploadImage(Request $request)
    {
        return self::storeImage($request, 'home_builder');
    }

    /** Builder uploads (home_builder/..., page_builder/...) referenced anywhere in a layout row. */
    public static function builderFiles($model): array
    {
        $text = json_encode($model->getAttributes(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        return \App\Services\MediaUsageService::pathsIn((string) $text, ['home_builder', 'page_builder']);
    }

    /**
     * Images swapped out in the builder: files the page referenced before a save/publish but no longer does are
     * deleted when nothing else (its other draft/published copy, another page, a template...) still uses them.
     */
    public static function cleanupSwappedImages(array $filesBefore, $model): void
    {
        if (!$filesBefore || !$model) {
            return;
        }
        $gone = array_values(array_diff($filesBefore, self::builderFiles($model)));
        if ($gone) {
            \App\Services\MediaUsageService::deleteReplaced($gone);
        }
    }

    /** Delete builder files nothing else references (server, external storage, Media library). */
    public static function deleteUnusedBuilderFiles(array $files, array $exclude): int
    {
        if (!$files) {
            return 0;
        }
        $files = array_values(array_diff($files, \App\Services\MediaUsageService::stillUsed($files, $exclude)));
        \App\Services\ProductDeletionService::deleteFiles($files);
        return count($files);
    }

    public static function storeImage(Request $request, string $dir)
    {
        $validator = Validator::make($request->all(), [
            'image' => 'required|file|mimes:jpeg,jpg,png,gif,webp,svg|max:10240',
        ]);
        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }
        $file = $request->file('image');
        $name = \App\Helpers\SafeUpload::imageName($file);
        $path = \App\Helpers\MediaStorage::disk()->putFileAs($dir, $file, $name);
        return CommonHelper::responseWithData(['path' => $path, 'url' => \App\Helpers\MediaStorage::url($path)]);
    }
}
