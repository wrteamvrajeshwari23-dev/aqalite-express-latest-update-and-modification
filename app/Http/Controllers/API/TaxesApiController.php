<?php

namespace App\Http\Controllers\API;

use App\Services\LanguageService;
use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Models\Tax;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class TaxesApiController extends Controller
{
    protected $languageService;

    public function __construct(LanguageService $languageService)
    {
        $this->languageService = $languageService;
    }

    /** The signed-in seller's id, or null for an admin role. */
    private function callerSellerId(): ?int
    {
        $user = auth()->user();
        return $user && (int) $user->role_id === \App\Models\Role::$roleSeller ? (int) optional($user->seller)->id : null;
    }

    /**
     * Admin roles may change any tax. A seller only a tax it added itself, and only while no OTHER seller's product charges
     * it (a tax percentage prices every product that uses it).
     */
    private function callerMayChange(Tax $tax): bool
    {
        $sellerId = $this->callerSellerId();
        if ($sellerId === null) {
            return true;
        }
        if ((int) $tax->seller_id === 0 || (int) $tax->seller_id !== $sellerId) {
            return false;
        }
        return !\DB::table('products')->where('tax_id', $tax->id)->where('seller_id', '!=', $sellerId)->exists();
    }

    public function getTaxes(Request $request)
    {
        $useContentLanguage = $request->header('Content-Language') !== null
            && trim((string) $request->header('Content-Language')) !== '';

        if ($request->filled('id')) {
            $tax = $useContentLanguage
                ? Tax::query()->where('id', $request->id)->first()
                : Tax::with('translations')->where('id', $request->id)->first();

            return CommonHelper::responseWithData($tax);
        }

        $limit  = (int) $request->get('limit', 10);
        $offset = (int) $request->get('offset', 0);

        $query = $useContentLanguage
            ? Tax::query()->orderBy('id', 'ASC')
            : Tax::with('translations')->orderBy('id', 'ASC');
        $query->select('taxes.*')->withCount(['rules'])
            ->addSelect(['products_count' => \DB::table('products')->selectRaw('count(*)')->whereColumn('products.tax_id', 'taxes.id')]);
        if ($request->filled('status') && $request->status !== 'all') {
            $query->where('status', (int) $request->status);
        }
        if ($request->filled('search')) {
            $q = '%' . $request->search . '%';
            $query->where(fn ($w) => $w->where('title', 'like', $q)->orWhere('code', 'like', $q));
        }

        $total = $query->count();

        if ($limit > 0) {
            $query->skip($offset)->take($limit);
        }

        $taxes = $query->get();

        return CommonHelper::responseWithData($taxes, $total);
    }

    public function index()
    {
        $taxes = Tax::with('translations')->orderBy('id', 'DESC')->get();

        return CommonHelper::responseWithData($taxes);
    }
    public function save(Request $request)
    {
        try {
            $defaultLanguage = $this->languageService->getDefaultLanguage();
            if (!$defaultLanguage) {
                return CommonHelper::responseError('default_language_not_found');
            }
            // Loose comparison so string "5" from FormData matches int 5 – same as BrandsApiController
            $isDefaultLanguage = $request->language_id == $defaultLanguage->id;

            // Default language: title and percentage required. Non-default: optional (translation only).
            $rules = [
                'language_id' => 'required|exists:languages,id',
            ];
            if ($isDefaultLanguage) {
                $rules['title']      = 'required|string';
                $rules['percentage'] = 'nullable|numeric|min:0|max:100';
                $rules['code']       = ['required', 'regex:/^[A-Za-z0-9_]+$/', \Illuminate\Validation\Rule::unique('taxes', 'code')->ignore($request->id)];
            } else {
                $rules['title']      = 'nullable|string';
                $rules['percentage'] = 'nullable|numeric|min:0|max:100';
            }

            $validator = Validator::make($request->all(), $rules);

            if ($validator->fails()) {
                return CommonHelper::responseError($validator->errors()->first());
            }

            if (!$isDefaultLanguage && !$request->filled('id')) {
                return CommonHelper::responseError('default_language_required');
            }

            if (!$request->filled('id')) {
                $moduleId = request()->header('X-Module-Id') ?: 1;
                $tax = new Tax();
                $tax->module_id  = $moduleId;
                if ($ownSellerId = $this->callerSellerId()) {
                    $tax->seller_id = $ownSellerId; // a tax a seller adds belongs to that seller
                }
                $tax->title      = $request->title ?? '';
                $tax->code       = $request->code;
                $tax->description = $request->description;
                $tax->percentage = $request->percentage ?? 0;
                $tax->status     = $request->has('status') ? (int) $request->status : 1;
                $tax->save();
            } else {
                $tax = Tax::find($request->id);
                if (!$tax) {
                    return CommonHelper::responseError('tax_not_found');
                }
                if (!$this->callerMayChange($tax)) {
                    return CommonHelper::responseError('unauthorized_access_2');
                }
                // Update main tax record when saving in default language (so title/percentage persist)
                if ($isDefaultLanguage) {
                    $moduleId = request()->header('X-Module-Id') ?: 1;
                    $tax->module_id  = $moduleId;
                    $tax->title      = $request->title;
                    if ($request->has('code')) $tax->code = $request->code;
                    if ($request->has('description')) $tax->description = $request->description;
                    if ($request->has('percentage')) $tax->percentage = $request->percentage;
                    if ($request->has('status')) $tax->status = $request->status;
                    $tax->save();
                }
            }

            $tax->saveTranslation($request->language_id, [
                'title' => $request->input('title', ''),
            ]);

            return CommonHelper::responseSuccessWithData('tax_saved_successfully', $tax->fresh());
        } catch (\Exception $e) {
            return CommonHelper::responseException($e);
        }
    }

    public function update(Request $request)
    {
        try {
            $defaultLanguage = $this->languageService->getDefaultLanguage();
            $isDefaultLanguage = $defaultLanguage && $request->language_id == $defaultLanguage->id;

            $rules = [
                'id'          => 'required|exists:taxes,id',
                'language_id' => 'required|exists:languages,id',
            ];
            $rules['title'] = $isDefaultLanguage ? 'required|string' : 'nullable|string';
            // Same rules as save(): a percentage between 0 and 100 (a negative rate would price products below cost) and a
            // plain, unique code.
            $rules['percentage'] = 'nullable|numeric|min:0|max:100';
            if ($isDefaultLanguage && $request->has('code')) {
                $rules['code'] = ['required', 'regex:/^[A-Za-z0-9_]+$/', \Illuminate\Validation\Rule::unique('taxes', 'code')->ignore($request->id)];
            }

            $validator = Validator::make($request->all(), $rules);

            if ($validator->fails()) {
                return CommonHelper::responseError($validator->errors()->first());
            }

            $tax = Tax::find($request->id);
            if (!$tax) {
                return CommonHelper::responseError('tax_not_found');
            }
            if (!$this->callerMayChange($tax)) {
                return CommonHelper::responseError('unauthorized_access_2');
            }

            if ($isDefaultLanguage) {
                $moduleId = request()->header('X-Module-Id') ?: 1;
                $tax->module_id = $moduleId;
                if ($request->has('percentage')) {
                    $tax->percentage = $request->percentage;
                }

                if ($request->has('status')) {
                    $tax->status = $request->status;
                }

                $tax->title = $request->title ?? '';
                if ($request->has('code')) $tax->code = $request->code;
                if ($request->has('description')) $tax->description = $request->description;
                $tax->save();
            }

            $tax->saveTranslation($request->language_id, [
                'title' => $request->input('title', ''),
            ]);

            return CommonHelper::responseSuccess('tax_updated_successfully');
        } catch (\Exception $e) {
            return CommonHelper::responseException($e);
        }
    }

    public function delete(Request $request)
    {
        try {
            $tax = Tax::find($request->id);

            if (!$tax) {
                return CommonHelper::responseError('tax_not_found');
            }
            if (!$this->callerMayChange($tax)) {
                return CommonHelper::responseError('unauthorized_access_2');
            }

            // In use: products charge this tax category. Never delete then; the products must change category first.
            $productCount = \DB::table('products')->where('tax_id', $tax->id)->count();
            if ($productCount > 0) {
                return CommonHelper::responseError(__('tax_category_used_by_products_cannot_be_deleted', ['count' => $productCount]));
            }
            $ruleIds = \App\Models\TaxRule::where('tax_id', $tax->id)->pluck('id');
            \App\Models\TaxRuleComponent::whereIn('tax_rule_id', $ruleIds)->delete();
            \App\Models\TaxRule::whereIn('id', $ruleIds)->delete();
            $tax->delete();
            return CommonHelper::responseSuccess('tax_deleted_successfully');
        } catch (\Exception $e) {
            return CommonHelper::responseException($e);
        }
    }
}
