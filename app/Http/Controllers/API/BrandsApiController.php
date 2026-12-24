<?php

namespace App\Http\Controllers\API;

use App\Services\LanguageService;
use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Models\Brand;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class BrandsApiController extends Controller
{

    protected $languageService;

    public function __construct(LanguageService $languageService)
    {
        $this->languageService = $languageService;
    }

    public function list(Request $request)
    {
        if ($request->filled('id')) {
            $brand = Brand::withAllTranslations()
                ->where('id', $request->id)
                ->first();

            return CommonHelper::responseWithData($brand);
        }

        $limit = min(max((int) $request->input('per_page', 10), 1), 1000); // clamped: a caller cannot ask for every row
        $page = max((int) $request->input('page', 1), 1);
        $offset = ($page - 1) * $limit;
        $filter = $request->input('filter', '');

        $query = Brand::withAllTranslations()->orderBy('id', 'DESC');

        if ($filter) {
            $query->where(function ($q) use ($filter) {
                $q->where('id', 'like', "%{$filter}%")
                  ->orWhere('name', 'like', "%{$filter}%");

                $lowerFilter = strtolower($filter);
                if (str_contains($lowerFilter, 'deac') || str_contains($lowerFilter, 'inac') || $filter === '0') {
                    $q->orWhere('status', 0);
                } elseif (str_contains($lowerFilter, 'act') || $filter === '1') {
                    $q->orWhere('status', 1);
                }
            });
        }

        $total = $query->count();
        $brands = $query->skip($offset)->take($limit)->get();

        return CommonHelper::responseWithData($brands, $total);
    }

    /** The signed-in seller's id, or null for an admin role. */
    private function callerSellerId(): ?int
    {
        $user = auth()->user();
        return $user && (int) $user->role_id === \App\Models\Role::$roleSeller ? (int) optional($user->seller)->id : null;
    }

    /** Admin roles may change any brand; a seller only the brands it added itself (brands have no other owner). */
    private function callerMayChange(Brand $brand): bool
    {
        $sellerId = $this->callerSellerId();
        return $sellerId === null || ((int) $brand->seller_id !== 0 && (int) $brand->seller_id === $sellerId);
    }

    public function save(Request $request)
    {
        $defaultLanguage = $this->languageService->getDefaultLanguage();
        $isDefaultLang = $request->language_id == $defaultLanguage->id;

        $validator = Validator::make($request->all(), [
            'name' => 'required|string',
            'language_id' => 'required|exists:languages,id',
            'image' => 'nullable|image',
        ]);

        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }

        if (!$isDefaultLang) {
            return CommonHelper::responseError('default_language_required');
        }

        $moduleId = request()->header('X-Module-Id') ?: 1;

        $brand = new Brand();
        $brand->module_id = $moduleId;
        // A brand a seller adds belongs to that seller (only the owner or an admin may change it later).
        if ($ownSellerId = $this->callerSellerId()) {
            $brand->seller_id = $ownSellerId;
        }
        $brand->name = \App\Helpers\HtmlSanitizer::plainText($request->name);
        $brand->status = 1;


        if ($request->hasFile('image')) {
            $file = $request->file('image');
            $fileName = \App\Helpers\SafeUpload::imageName($file);
            $brand->image = \App\Helpers\MediaStorage::disk()->putFileAs('brand', $file, $fileName);
        }
        $brandMode = \App\Models\Setting::moduleValue('brand_background_color_mode') ?: 'global';
        if ($brandMode === 'global') {
            $brand->background_color_for_light_theme = \App\Models\Setting::moduleValue('brand_background_color_light_theme') ?: '';
            $brand->background_color_for_dark_theme = \App\Models\Setting::moduleValue('brand_background_color_dark_theme') ?: '';
        } else {
            $brand->background_color_for_light_theme = $request->background_color_for_light_theme ?? (\App\Models\Setting::moduleValue('brand_background_color_light_theme') ?: '');
            $brand->background_color_for_dark_theme = $request->background_color_for_dark_theme ?? (\App\Models\Setting::moduleValue('brand_background_color_dark_theme') ?: '');
        }
        $brand->save();

        $brand->saveTranslation($request->language_id, [
            'name' => \App\Helpers\HtmlSanitizer::plainText($request->name),
        ]);
        return CommonHelper::responseWithData([
            'id' => $brand->id,
            'message' => __('brand_saved_successfully'),
        ]);
    }

    public function update(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required|exists:brands,id',
            'name' => 'required|string',
            'language_id' => 'required|exists:languages,id',
            'image' => 'nullable|image',
        ]);

        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }

        $brand = Brand::find($request->id);
        if (!$brand) {
            return CommonHelper::responseError('brand_not_found');
        }
        if (!$this->callerMayChange($brand)) {
            return CommonHelper::responseError('unauthorized_access_2');
        }

        $defaultLanguage = $this->languageService->getDefaultLanguage();
        $isDefaultLang = $request->language_id == $defaultLanguage->id;

        /* UPDATE MAIN TABLE ONLY FOR DEFAULT LANGUAGE */
        if ($isDefaultLang) {
            $moduleId = request()->header('X-Module-Id') ?: 1;
            $brand->module_id = $moduleId;
            $brand->name = \App\Helpers\HtmlSanitizer::plainText($request->name);
            $brand->status = $request->status ?? $brand->status;

            if ($request->hasFile('image')) {
                if ($brand->image) {
                    \App\Helpers\MediaStorage::delete($brand->image);
                }

                $file = $request->file('image');
                $fileName = \App\Helpers\SafeUpload::imageName($file);
                $brand->image = \App\Helpers\MediaStorage::disk()->putFileAs('brand', $file, $fileName);
            }

            $brandMode = \App\Models\Setting::moduleValue('brand_background_color_mode') ?: 'global';
            if ($brandMode === 'global') {
                $brand->background_color_for_light_theme = \App\Models\Setting::moduleValue('brand_background_color_light_theme') ?: '';
                $brand->background_color_for_dark_theme = \App\Models\Setting::moduleValue('brand_background_color_dark_theme') ?: '';
            } else {
                $brand->background_color_for_light_theme = $request->background_color_for_light_theme ?? $brand->background_color_for_light_theme;
                $brand->background_color_for_dark_theme = $request->background_color_for_dark_theme ?? $brand->background_color_for_dark_theme;
            }

            $brand->save();
        }

        /* SAVE / UPDATE TRANSLATION */
        $brand->saveTranslation($request->language_id, [
            'name' => \App\Helpers\HtmlSanitizer::plainText($request->name),
        ]);

        return CommonHelper::responseSuccess('brand_updated_successfully');
    }
    public function delete(Request $request)
    {
        $brand = Brand::find($request->id);

        if (!$brand) {
            return CommonHelper::responseError('brand_not_found');
        }
        if (!$this->callerMayChange($brand)) {
            return CommonHelper::responseError('unauthorized_access_2');
        }

        if ($brand->image) {
            \App\Helpers\MediaStorage::delete($brand->image);
        }

        $brand->delete();

        return CommonHelper::responseSuccess('brand_deleted_successfully');
    }

    public function getBrands(Request $request)
    {
        $limit = (int) $request->input('limit') > 0 ? min((int) $request->input('limit'), 1000) : null; // a given value is clamped; none = the whole list
        $offset = $request->get('offset');

        $contentLanguage = $request->header('Content-Language');
        $useContentLanguage = $contentLanguage !== null && trim((string) $contentLanguage) !== '';

        $query = $useContentLanguage
            ? Brand::where('status', 1)->orderBy('id', 'ASC')
            : Brand::withAllTranslations()->where('status', 1)->orderBy('id', 'ASC');

        $total = $query->count();

        if ($limit > 0) {
            $query->skip($offset)->take($limit);
        }

        return CommonHelper::responseWithData($query->get(), $total);
    }
}
