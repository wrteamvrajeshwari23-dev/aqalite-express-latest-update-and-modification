<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Helpers\HomeLayoutResolver;
use App\Http\Controllers\Controller;
use App\Models\PageLayout;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Validator;

/** Admin API for Page Builder pages (module-scoped via HasModuleContext). */
class PageLayoutApiController extends Controller
{
    private const COLOR = 'regex:/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6}|[0-9a-fA-F]{8})$/';

    public function getPages()
    {
        $pages = PageLayout::orderByDesc('id')->get(['id', 'name', 'slug', 'title', 'status', 'is_active', 'published_at', 'updated_at'])
            ->map(function (PageLayout $page) {
                $row = $page->toArray();
                // The panel's common date-time format ("16 Nov 2026 08:17 AM"), like the other lists (ADMIN-152).
                $raw = $page->getAttributes()['published_at'] ?? null;
                $row['published_at_formatted'] = $raw ? CommonHelper::formatDateTime($raw) : '';
                return $row;
            });
        return CommonHelper::responseWithData($pages);
    }

    public function options()
    {
        return CommonHelper::responseWithData(PageLayout::orderBy('name')->get(['id', 'name', 'slug', 'status', 'is_active']));
    }

    public function edit($id)
    {
        $page = PageLayout::find($id);
        if (!$page) {
            return CommonHelper::responseError('page_not_found');
        }
        return CommonHelper::responseWithData(HomeLayoutResolver::absolutizeImageUrls($page->toArray()));
    }

    public function save(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'nullable|integer',
            'name' => 'required|string|max:191',
            'slug' => 'nullable|string|max:191',
            'title' => 'nullable|array',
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

        $page = $request->filled('id') ? PageLayout::find($request->id) : new PageLayout();
        if (!$page) {
            return CommonHelper::responseError('page_not_found');
        }

        // `seller` redirects must point at an approved seller of the page's module.
        $moduleId = $page->exists ? (int) $page->module_id : (int) ($request->header('X-Module-Id') ?: 1);
        $sellerError = HomeLayoutApiController::sellerRedirectError($request, $moduleId, ['draft_json', 'published_json']);
        if ($sellerError !== null) {
            return response()->json(['status' => 0, 'message' => $sellerError, 'errors' => ['redirect_id' => $sellerError]], 422);
        }

        $filesBefore = $page->exists ? HomeLayoutApiController::builderFiles($page) : [];
        $slug = $request->filled('slug') ? Str::slug($request->slug) : ($page->slug ?: Str::slug($request->name));
        $slug = $slug ?: 'page';
        if (!$request->filled('slug') && !$page->exists) {
            $base = substr($slug, 0, 180); // room for the -N suffix in varchar(191)
            $n = 1;
            while (PageLayout::where('slug', $slug)->exists()) {
                $slug = $base . '-' . (++$n);
            }
        } elseif (PageLayout::where('slug', $slug)->where('id', '!=', $page->id ?? 0)->exists()) {
            return CommonHelper::responseError('slug_already_exists');
        }

        $page->name = $request->name;
        $page->slug = $slug;
        if ($request->has('title')) {
            $page->title = $request->input('title');
        }
        if ($request->has('is_active')) {
            $page->is_active = $request->boolean('is_active');
        }
        $page->header_color = $request->filled('header_color') ? $request->header_color : ($page->header_color ?: '#FFFFFF');
        if ($request->has('title_color')) {
            $page->title_color = $request->filled('title_color') ? $request->title_color : null;
        }
        foreach (['header_color_dark', 'title_color_dark'] as $darkField) {
            if ($request->has($darkField)) {
                $page->{$darkField} = $request->filled($darkField) ? $request->input($darkField) : null;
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
                $page->{$field} = HomeLayoutResolver::normalizeImagePaths($value);
            }
        }
        if (!$page->exists) {
            $page->status = 'draft';
            $page->module_id = (int) ($request->header('X-Module-Id') ?: 1);
        }
        $page->save();
        HomeLayoutApiController::cleanupSwappedImages($filesBefore, $page);

        return CommonHelper::responseSuccessWithData('page_saved_successfully', $page->fresh());
    }

    public function publish(Request $request)
    {
        $page = PageLayout::find($request->id);
        if (!$page) {
            return CommonHelper::responseError('page_not_found');
        }
        $filesBefore = HomeLayoutApiController::builderFiles($page);
        $request->input('from') === 'published' ? $page->markPublished() : $page->publishDraft();
        HomeLayoutApiController::cleanupSwappedImages($filesBefore, $page->fresh());
        return CommonHelper::responseSuccessWithData('page_published_successfully', $page->fresh());
    }

    public function clone(Request $request)
    {
        $source = PageLayout::find($request->id);
        if (!$source) {
            return CommonHelper::responseError('page_not_found');
        }
        $nameCheck = Validator::make($request->all(), ['name' => 'nullable|string|max:191']);
        if ($nameCheck->fails()) {
            return CommonHelper::responseError($nameCheck->errors()->first());
        }
        $copy = $source->replicate(['published_json', 'published_at']);
        // name is varchar(191): a long name plus " (copy)" no longer overflows it.
        $copy->name = $request->filled('name') ? $request->name : mb_substr($source->name, 0, 184) . ' (copy)';
        $slug = Str::slug($copy->name) ?: 'page';
        $base = substr($slug, 0, 180); // room for the -N suffix in varchar(191)
        $n = 1;
        while (PageLayout::where('slug', $slug)->exists()) {
            $slug = $base . '-' . (++$n);
        }
        $copy->slug = $slug;
        $copy->status = 'draft';
        $copy->draft_json = $source->published_json ?? $source->draft_json;
        $copy->published_json = null;
        $copy->published_at = null;
        $copy->save();
        return CommonHelper::responseWithData(['id' => $copy->id, 'message' => __('page_cloned_successfully')]);
    }

    public function toggleActive(Request $request)
    {
        $page = PageLayout::find($request->id);
        if (!$page) {
            return CommonHelper::responseError('page_not_found');
        }
        $page->is_active = $request->boolean('is_active');
        $page->save();
        return CommonHelper::responseSuccess('page_status_updated');
    }

    public function delete(Request $request)
    {
        $page = PageLayout::find($request->id);
        if (!$page) {
            return CommonHelper::responseError('page_not_found');
        }
        if (!$request->boolean('force')) {
            $usedBy = $page->referencedBy();
            if (!empty($usedBy)) {
                return CommonHelper::responseWithData(['in_use' => true, 'used_by' => $usedBy]);
            }
        }
        // Images uploaded in the page builder for this page go with it, unless something else still uses the file.
        $files = HomeLayoutApiController::builderFiles($page);
        $page->delete();
        HomeLayoutApiController::deleteUnusedBuilderFiles($files, ['page_layouts' => ['id', [$page->id]]]);
        return CommonHelper::responseSuccess('page_deleted_successfully');
    }

    public function uploadImage(Request $request)
    {
        return HomeLayoutApiController::storeImage($request, 'page_builder');
    }
}
