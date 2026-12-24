<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Setting;
use App\Services\LanguageService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class CategoryApiController extends Controller
{
    protected $languageService;

    public function __construct(LanguageService $languageService)
    {
        $this->languageService = $languageService;
    }

    public function getCategories(Request $request)
    {
        try {

            $useContentLanguage = $request->header('Content-Language') !== null
                && trim((string) $request->header('Content-Language')) !== '';

            if (isset(auth()->user()->seller->id) && auth()->user()->seller->id != null && auth()->user()->role_id == 3) {
                $limit = (int) $request->input('limit') > 0 ? min((int) $request->input('limit'), 1000) : null; // a given value is clamped; none = the whole list
                $offset = $request->input('offset', 0);
                $filter = $request->input('search', '');

                $category_id = $request->get('category_id', 0);
                $category_slug = $request->get('slug');

                $seller = auth()->user()->seller;
                // Seller::allowedCategoryIds(): 'all' = every active category of the module, 'selected' = list + sub-categories.
                $sellerCategoryIds = $seller->allowedCategoryIds();

                if (isset($category_slug) && !empty($category_slug)) {
                    $category = Category::where('status', 1)->where('slug', $category_slug)->whereIn('id', $sellerCategoryIds)->first();
                    if (!$category) {
                        return CommonHelper::responseError('no_category_found');
                    }
                    $categories = Category::where('status', 1)->where('parent_id', $category->id);
                } else {
                    if ($category_id > 0) {
                        // allowedCategoryIds() already holds every sub-category of the chosen ones.
                        $hasAccess = in_array((int) $category_id, $sellerCategoryIds, true);

                        if (!$hasAccess) {
                            return CommonHelper::responseError('no_category_found');
                        }

                        $categories = Category::where('status', 1)
                            ->where('parent_id', $category_id);
                    } else {
                        $categories = Category::where('status', 1)->whereIn('id', $seller->allowedRootCategoryIds());
                    }
                }

                if ($filter) {
                    $categories = $categories->where(function ($query) use ($filter) {
                        $query->where('name', 'like', "%{$filter}%")
                            ->orWhere('subtitle', 'like', "%{$filter}%");
                    });
                }

                $total = $categories->count();

                if (!$useContentLanguage) {
                    $categories = $categories->with('translations');
                }
                if (isset($limit) && $limit > 0) {
                    $categories = $categories->orderBy('row_order', 'ASC')
                        ->offset($offset)
                        ->limit($limit)
                        ->get(['id', 'name', 'subtitle', 'slug', 'image', 'parent_id', 'status']);
                } else {
                    $categories = $categories->orderBy('row_order', 'ASC')
                        ->get(['id', 'name', 'subtitle', 'slug', 'image', 'parent_id', 'status']);
                }

                // For specific category tree (when category_id is passed), keep has_child / has_active_child
                if ($category_id == 0) {
                } else {

                    $categories = $categories->makeHidden(['image']);

                    $categories = $categories->map(function ($category) {
                        $hasActiveChild = Category::where('status', 1)
                            ->where('parent_id', $category->id)
                            ->exists();

                        $categoryArray = $category->toArray();
                        $categoryArray['has_child'] = $hasActiveChild;
                        $categoryArray['has_active_child'] = $hasActiveChild;

                        return $categoryArray;
                    });
                }

                if (count($categories) > 0) {
                    return CommonHelper::responseWithData($categories, $total);
                } else {
                    return CommonHelper::responseError('no_category_found');
                }
            } else {
                $limit = (int) $request->input('limit') > 0 ? min((int) $request->input('limit'), 1000) : null; // a given value is clamped; none = the whole list
                $offset = ((int) ($request->input('offset') ?? 1) - 1) * (int) ($limit ?? 25);
                $filter = $request->input('filter', '');
                $categoryId = $request->input('id');
                $statusFilter = $request->input('status');

                $sort = $request->input('sort', 'row_order');
                $order = strtolower($request->input('order', 'asc')) === 'desc' ? 'DESC' : 'ASC';

                if ($sort === 'row_order') {
                    $categoriesQuery = Category::orderByRaw('CASE WHEN row_order = 0 OR row_order IS NULL THEN 999999 ELSE row_order END ASC')->orderBy('id', 'DESC');
                } else {
                    $categoriesQuery = Category::orderBy($sort, $order);
                }

                // Optionally filter by status (e.g. status=1 for active-only dropdowns)
                if (!is_null($statusFilter)) {
                    $categoriesQuery = $categoriesQuery->where('status', $statusFilter);
                }

                // Filter by id if provided (for edit modal)
                if ($categoryId) {
                    $categoriesQuery = $categoriesQuery->where('id', $categoryId);
                    // Edit form needs the attributes linked to this category
                    $categoriesQuery = $categoriesQuery->with('attributes');
                }

                if ($filter) {
                    $categoriesQuery = $categoriesQuery->where(function ($query) use ($filter) {
                        $query->where('name', 'like', "%{$filter}%")
                            ->orWhere('subtitle', 'like', "%{$filter}%");
                    });
                }
                $total = $categoriesQuery->count();
                if (!$useContentLanguage) {
                    $categoriesQuery = $categoriesQuery->with('translations');
                }
                if (isset($limit) && !is_null($limit)) {
                    $categories = $categoriesQuery->skip($offset)->take($limit)->get();
                } else {
                    $categories = $categoriesQuery->get();
                }

                if ($categories->isEmpty()) {
                    return CommonHelper::responseWithData([], 0);
                }

                $categories->makeHidden(['has_child', 'has_active_child']);
                $categoryArrayRepresentation = $categories->toArray();


                return CommonHelper::responseWithData($categories, $total);
            }
        } catch (\Throwable $e) {
            return CommonHelper::responseException($e);
        }
    }

    public function getMainCategories(Request $request)
    {
        $categories = CommonHelper::getMainCategories($request);
        $total = $categories->count();
        if (empty($categories)) {
            return CommonHelper::responseError('category_not_found');
        }
        return CommonHelper::responseWithData($categories, $total);
    }
    public function getCategoriesByRowOrder()
    {
        $categories = Category::where('parent_id', 0)
            ->where('status', 1)
            ->with('translations')
            ->orderBy('row_order', 'ASC')
            ->get();
        $categories->makeHidden(['has_child', 'has_active_child']);
        return CommonHelper::responseWithData($categories);
    }
    public function save(Request $request)
    {
        // Get default language to check if this is default language save
        $defaultLanguage = $this->languageService->getDefaultLanguage();
        $isDefaultLanguage = ($request->language_id == $defaultLanguage->id);

        $rules = [
            'name' => 'required|string|max:255',
            'subtitle' => 'required',
            'language_id' => 'required|exists:languages,id',
            'parent_id' => ['nullable', 'integer', 'min:0', function ($attribute, $value, $fail) {
                if ((int) $value > 0 && !Category::where('id', (int) $value)->exists()) {
                    $fail('category_not_found'); // a parent that does not exist would hide the category from every list
                }
            }],
            'status' => 'nullable|in:0,1',
        ];
        if ($isDefaultLanguage) {
            $rules['name'] = 'required';
            $rules['subtitle'] = 'required';
            $rules['image'] = 'required|mimes:jpeg,jpg,png,gif,webp,svg';
        } else {
            $rules['name'] = 'nullable';
            $rules['subtitle'] = 'nullable';
            $rules['image'] = 'nullable|mimes:jpeg,jpg,png,gif,webp,svg';
        }

        $validator = Validator::make($request->all(), $rules);
        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }

        if ($request->has('slug') && !empty($request->slug)) {
            $slug = $request->slug;
        } else {
            // Generate slug from name
            $slug = preg_replace('/\s+/', '-', trim(
                preg_replace('/[^A-Za-z0-9 ]/', '', $request->name)
            ));

            // Ensure slug uniqueness
            $count = Category::where('slug', $slug)->count();
            if ($count > 0) {
                $slug .= '-' . ($count + 1);
            }
        }

        // A new category (default language) must not reuse another category's slug in this module.
        // Other languages legitimately re-post the same slug to add their translation, so only
        // the default-language save is checked.
        if ($isDefaultLanguage && Category::where('slug', $slug)->exists()) {
            return CommonHelper::responseError('category_slug_already_exists');
        }

        $category = Category::where('slug', $slug)->first();

        if (!$category) {
            $category = new Category();
            $category->slug = $slug;
            $category->status = 1;
            $category->parent_id = $request->parent_id ?? 0;
            $category->web_image = '';

            $image = '';
            if ($request->hasFile('image')) {
                $file = $request->file('image');
                $fileName = \App\Helpers\SafeUpload::imageName($file);
                $image = \App\Helpers\MediaStorage::disk()->putFileAs('categories', $file, $fileName);
            }
            $category->image = $image;

            $category->name = $request->name;
            $category->subtitle = $request->subtitle;
            $category->meta_title = $request->meta_title ?? "";
            $category->meta_keywords = $request->meta_keywords ?? "";
            $category->schema_markup = \App\Helpers\HtmlSanitizer::schemaMarkup($request->schema_markup ?? "") ?? "";
            $category->meta_description = $request->meta_description ?? "";
            $categoryMode = \App\Models\Setting::moduleValue('category_background_color_mode') ?: 'global';
            if ($categoryMode === 'global') {
                $category->background_color_for_light_theme = \App\Models\Setting::moduleValue('category_background_color_light_theme') ?: '';
                $category->background_color_for_dark_theme = \App\Models\Setting::moduleValue('category_background_color_dark_theme') ?: '';
            } else {
                $category->background_color_for_light_theme = $request->background_color_for_light_theme ?? (\App\Models\Setting::moduleValue('category_background_color_light_theme') ?: '');
                $category->background_color_for_dark_theme = $request->background_color_for_dark_theme ?? (\App\Models\Setting::moduleValue('category_background_color_dark_theme') ?: '');
            }

            $category->save();
        }

        $this->syncAttributes($category, $request, $isDefaultLanguage);
        $this->assignToSeller($category, $request, $isDefaultLanguage);

        $translationData = [
            'name' => $request->name,
            'subtitle' => $request->subtitle,
            'meta_title' => $request->meta_title ?? "",
            'meta_keywords' => $request->meta_keywords ?? "",
            'schema_markup' => \App\Helpers\HtmlSanitizer::schemaMarkup($request->schema_markup ?? "") ?? "",
            'meta_description' => $request->meta_description ?? "",
        ];

        $category->saveTranslation($request->language_id, $translationData);

        return CommonHelper::responseWithData([
            'id' => $category->id,
            'message' => __('category_saved_successfully'),
            // Sellers with "All categories" in this category's module get it automatically (shown as a note in the panel).
            // Only an active category reaches them; new categories are always created active.
            'all_access_sellers' => (int) $category->status === 1 && (int) (auth()->user()->role_id ?? 0) !== \App\Models\Role::$roleSeller
                ? \App\Models\Seller::countWithAllCategories((int) $category->module_id) : 0,
        ]);
    }

    /**
     * Category created from the product form (admin): make it pickable for the product's seller.
     * Sellers' category lists cover each assigned category and everything below it, so the new
     * category is added to `sellers.categories` only when none of its parents is already there.
     * Sellers themselves cannot assign categories this way.
     */
    private function assignToSeller(Category $category, Request $request, bool $isDefaultLanguage): void
    {
        $sellerId = (int) $request->input('assign_seller_id');
        $user = auth()->user();
        if (!$isDefaultLanguage || $sellerId <= 0 || !$user || (int) $user->role_id === \App\Models\Role::$roleSeller) {
            return;
        }
        $seller = \App\Models\Seller::find($sellerId);
        // A seller with "All categories" gets every new category automatically: nothing to store.
        if (!$seller || $seller->hasAllCategories()) {
            return;
        }
        $assigned = array_values(array_filter(array_map('intval', explode(',', (string) $seller->categories))));

        // Walk up the parent chain (bounded) and stop if an ancestor is already assigned.
        $parentId = (int) $category->parent_id;
        for ($depth = 0; $parentId > 0 && $depth < 20; $depth++) {
            if (in_array($parentId, $assigned, true)) {
                return;
            }
            $parentId = (int) Category::where('id', $parentId)->value('parent_id');
        }
        if (!in_array((int) $category->id, $assigned, true)) {
            $assigned[] = (int) $category->id;
            $seller->categories = implode(',', $assigned);
            $seller->save();
        }
    }

    /**
     * Attributes that apply to this category (optional). Sent as a JSON array of ids so an
     * empty selection can be distinguished from "not sent" in a multipart request.
     */
    private function syncAttributes(Category $category, Request $request, bool $isDefaultLanguage): void
    {
        if (!$isDefaultLanguage || !$request->has('attribute_ids')) {
            return;
        }

        $ids = json_decode($request->input('attribute_ids'), true);
        $category->attributes()->sync(is_array($ids) ? $ids : []);
    }
    public function update(Request $request)
    {
        $defaultLanguage = $this->languageService->getDefaultLanguage();
        $isDefaultLanguage = ($request->language_id == $defaultLanguage->id);

        $rules = [
            'id' => 'required|exists:categories,id',
            'language_id' => 'required|exists:languages,id',
            // Not its own parent (a loop) and an existing one.
            'parent_id' => ['nullable', 'integer', 'min:0', function ($attribute, $value, $fail) use ($request) {
                if ((int) $value > 0 && ((int) $value === (int) $request->id || !Category::where('id', (int) $value)->exists())) {
                    $fail('category_not_found');
                }
            }],
            'status' => 'nullable|in:0,1',
        ];
        if ($isDefaultLanguage) {
            $rules['name'] = 'required';
            $rules['subtitle'] = 'required';
        } else {
            $rules['name'] = 'nullable';
            $rules['subtitle'] = 'nullable';
        }

        $validator = Validator::make($request->all(), $rules);
        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }

        $category = Category::find($request->id);
        if (!$category) {
            return CommonHelper::responseError('category_not_found');
        }

        if ($isDefaultLanguage && $request->has('slug')) {
            // Only a changed slug is checked, so categories that already share a slug can still be
            // edited without touching it.
            if ($request->slug !== $category->slug
                && Category::where('slug', $request->slug)->where('id', '!=', $category->id)->exists()) {
                return CommonHelper::responseError('category_slug_already_exists');
            }
            $category->slug = $request->slug;
        }

        if ($isDefaultLanguage) {
            // A category cannot become a child of itself or of one of its own sub-categories (that would
            // detach the whole branch from the tree in a parent loop).
            if ($request->filled('parent_id') && (int) $request->parent_id !== (int) $category->parent_id
                && in_array((int) $request->parent_id, $this->categoryTreeIds((int) $category->id), true)) {
                return CommonHelper::responseError('a_category_cannot_be_moved_under_itself_or_one_of_its_sub_categories');
            }
            $category->status = $request->status ?? $category->status;
            $category->parent_id = $request->parent_id ?? $category->parent_id;
        }

        if ($request->hasFile('image')) {
            // Delete old image
            @\App\Helpers\MediaStorage::delete($category->image);

            // Upload new image
            $file = $request->file('image');
            $fileName = \App\Helpers\SafeUpload::imageName($file);
            $image = \App\Helpers\MediaStorage::disk()->putFileAs('categories', $file, $fileName);
            $category->image = $image;
        }

        if ($isDefaultLanguage) {
            $category->name = $request->name;
            $category->subtitle = $request->subtitle;
            $category->meta_title = $request->meta_title ?? "";
            $category->meta_keywords = $request->meta_keywords ?? "";
            $category->schema_markup = \App\Helpers\HtmlSanitizer::schemaMarkup($request->schema_markup ?? "") ?? "";
            $category->meta_description = $request->meta_description ?? "";
            $categoryMode = \App\Models\Setting::moduleValue('category_background_color_mode') ?: 'global';
            if ($categoryMode === 'global') {
                $category->background_color_for_light_theme = \App\Models\Setting::moduleValue('category_background_color_light_theme') ?: '';
                $category->background_color_for_dark_theme = \App\Models\Setting::moduleValue('category_background_color_dark_theme') ?: '';
            } else {
                $category->background_color_for_light_theme = $request->background_color_for_light_theme ?? $category->background_color_for_light_theme;
                $category->background_color_for_dark_theme = $request->background_color_for_dark_theme ?? $category->background_color_for_dark_theme;
            }
        }

        $category->save();

        $this->syncAttributes($category, $request, $isDefaultLanguage);

        // Save/update translation for the specified language
        $translationData = [
            'name' => $request->name,
            'subtitle' => $request->subtitle,
            'meta_title' => $request->meta_title ?? "",
            'meta_keywords' => $request->meta_keywords ?? "",
            'schema_markup' => \App\Helpers\HtmlSanitizer::schemaMarkup($request->schema_markup ?? "") ?? "",
            'meta_description' => $request->meta_description ?? "",
        ];

        $category->saveTranslation($request->language_id, $translationData);

        return CommonHelper::responseSuccess('category_updated_successfully');
    }
    /** The category and every category below it, at any depth (ids, the given one first). */
    private function categoryTreeIds(int $id): array
    {
        $ids = [$id];
        $level = [$id];
        while ($level) {
            $level = Category::whereIn('parent_id', $level)->pluck('id')->all();
            $level = array_values(array_diff($level, $ids)); // guard against a broken parent loop
            $ids = array_merge($ids, $level);
        }
        return $ids;
    }

    /** Logged-in seller id, or null for admin users. */
    private function currentSellerIdOrNull(): ?int
    {
        $user = auth()->user();
        $seller = $user && method_exists($user, 'seller') ? $user->seller : null;
        return $seller ? (int) $seller->id : null;
    }

    /** What deleting this category takes with it, and (for a seller) why it is not allowed. */
    private function deleteImpact(Category $category): array
    {
        $ids = $this->categoryTreeIds($category->id);
        $productIds = DB::table('products')->whereIn('category_id', $ids)->pluck('id');
        $images = DB::table('product_images')->whereIn('product_id', $productIds)->count()
            + DB::table('products')->whereIn('id', $productIds)->whereNotNull('image')->where('image', '!=', '')->count()
            + DB::table('categories')->whereIn('id', $ids)->whereNotNull('image')->where('image', '!=', '')->count()
            + DB::table('categories')->whereIn('id', $ids)->whereNotNull('web_image')->where('web_image', '!=', '')->count();
        $impact = [
            'id' => $category->id,
            'name' => $category->name,
            'sub_categories' => count($ids) - 1,
            'products' => $productIds->count(),
            'variants' => DB::table('product_variants')->whereIn('product_id', $productIds)->count(),
            'images' => $images,
            'blocked' => '',
        ];
        // Categories are shared: a seller may only delete a branch that holds nothing of anyone else.
        $sellerId = $this->currentSellerIdOrNull();
        if ($sellerId) {
            $others = DB::table('products')->whereIn('id', $productIds)->where('seller_id', '!=', $sellerId)->count();
            $usedByOthers = DB::table('sellers')->where('id', '!=', $sellerId)
                ->where(function ($q) use ($ids) {
                    foreach ($ids as $id) {
                        $q->orWhereRaw('FIND_IN_SET(?, categories)', [$id]);
                    }
                })->count();
            if ($others > 0 || $usedByOthers > 0) {
                $impact['blocked'] = __('category_used_by_other_sellers_cannot_be_deleted');
            }
        }
        return $impact;
    }

    /** Counts for the delete dialog: sub-categories, products, variants and images that would be deleted. */
    public function deletePreview(Request $request)
    {
        $category = Category::find($request->id);
        if (!$category) {
            return CommonHelper::responseError('category_already_deleted');
        }
        return CommonHelper::responseWithData($this->deleteImpact($category));
    }

    /**
     * Delete a category with everything under it: all nested sub-categories, every product in any of them (with
     * variants, images, cart lines and favourites; see ProductDeletionService) and the category images. Needs an
     * explicit confirm=1 (the dialog's checkbox). Files are removed from this server and the external bucket.
     */
    public function delete(Request $request)
    {
        if (!isset($request->id)) {
            return CommonHelper::responseError('invalid_request');
        }
        $category = Category::find($request->id);
        if (!$category) {
            return CommonHelper::responseSuccess('category_already_deleted');
        }
        if ((int) $request->input('confirm') !== 1) {
            return CommonHelper::responseError('category_delete_confirm_required');
        }
        $impact = $this->deleteImpact($category);
        if ($impact['blocked'] !== '') {
            return CommonHelper::responseError($impact['blocked']);
        }

        $ids = $this->categoryTreeIds($category->id);

        // Products, categories and the seller lists go in ONE transaction; the files are deleted only after it commits, so a
        // failure half way leaves everything as it was (the products used to be gone before the categories were touched).
        $files = [];
        DB::transaction(function () use ($ids, &$files) {
            foreach (\App\Models\Product::whereIn('category_id', $ids)->get() as $product) {
                $files = array_merge($files, \App\Services\ProductDeletionService::deleteCompletely($product, true));
            }
            foreach (Category::whereIn('id', $ids)->get() as $cat) {
                $files[] = $cat->image;
                $files[] = $cat->web_image;
            }
            // Drop the ids from every seller's category list (comma-separated column).
            foreach (DB::table('sellers')->whereNotNull('categories')->where('categories', '!=', '')->get(['id', 'categories']) as $seller) {
                $list = array_filter(explode(',', $seller->categories), fn ($c) => !in_array((int) $c, $ids, true));
                $new = implode(',', $list);
                if ($new !== $seller->categories) {
                    DB::table('sellers')->where('id', $seller->id)->update(['categories' => $new]);
                }
            }
            // Deepest first, so no row ever points at a parent that is already gone.
            foreach (array_reverse($ids) as $id) {
                Category::where('id', $id)->delete();
            }
        });
        \App\Services\ProductDeletionService::deleteUnreferencedFiles($files);

        return CommonHelper::responseSuccess('category_deleted_successfully');
    }

    public function getOptions(Request $request)
    {
        echo "<option value='0' selected >" . __('select_category') . "</option>";
        $onlyLastSelectable = Setting::get_value('allow_all_category_level') == 0;
        $options = CommonHelper::categoryTree(0, '', null, array(), $onlyLastSelectable, array(), $request->exclude_id, 0);
    }

    // New method to return categories as JSON with translations for ProductOrder
    public function getOptionsJson(Request $request)
    {
        $categories = Category::where('status', 1)
            ->with('translations')
            ->orderBy('row_order', 'ASC')
            ->get()
            ->makeHidden(['image_url', 'has_child', 'has_active_child', 'translations'])
            ->map(function ($category) {
                $categoryArray = $category->toArray();
                // Add translations from relation (not accessor)
                $categoryArray['translations'] = $category->getRelation('translations')->toArray();
                return $categoryArray;
            })
            ->toArray();

        return CommonHelper::responseWithData($categories);
    }

    public function getActiveCategories()
    {
        $categories = Category::where('status', 1)
            ->with('translations')
            ->orderBy('id', 'ASC')
            ->get();
        $categories->makeHidden(['has_child', 'has_active_child']);

        return CommonHelper::responseWithData($categories);
    }

    public function updateCategoriesOrder(Request $request)
    {
        $categories = $request->all();
        foreach ($categories as $key => $category) {
            $data = is_array($category) && isset($category["id"]) ? Category::find($category["id"]) : null;
            if (!$data) {
                continue; // deleted meanwhile (or not a category row): nothing to reorder
            }
            $data->row_order = $category["row_order"];
            $data->save();
        }
        return CommonHelper::responseSuccess('category_order_updated_successfully');
    }
    public function countProductCategoryWise()
    {
        $rows = Category::query()
            ->select('categories.id', 'categories.name', DB::raw('COUNT(products.id) AS product_count'))
            ->leftJoin('products', 'products.category_id', '=', 'categories.id')
            ->where('categories.status', 1)
            ->groupBy('categories.id', 'categories.name')
            ->orderBy('categories.id', 'ASC')
            ->get();

        // Add category name as all-language translations (keyed by language code); fallback to default lang if missing
        $defaultLang = $this->languageService->getDefaultLanguage();
        $defaultCode = $defaultLang ? $this->languageService->getLanguageCode($defaultLang->id) : 'en';
        $activeLangCodes = collect($this->languageService->getActiveLanguages())->pluck('code')->filter()->values()->all();

        $categoriesWithTranslations = Category::whereIn('id', $rows->pluck('id'))->with('translations')->get()->keyBy('id');

        $categories = $rows->map(function ($c) use ($categoriesWithTranslations, $defaultCode, $activeLangCodes) {
            $nameByCode = [];
            $category = $categoriesWithTranslations->get($c->id);
            if ($category) {
                foreach ($category->getAllActiveLanguageTranslations() as $t) {
                    $code = $t['language_code'] ?? '';
                    if ($code !== '') {
                        $nameByCode[$code] = trim((string) ($t['name'] ?? ''));
                    }
                }
            }
            $defaultName = $nameByCode[$defaultCode] ?? $c->name ?? '';
            $name = (object) [];
            foreach ($activeLangCodes as $code) {
                $name->{$code} = ($nameByCode[$code] ?? '') !== '' ? $nameByCode[$code] : $defaultName;
            }
            if ((array) $name === []) {
                $name = (object) ['en' => $c->name ?? ''];
            }
            return [
                'id' => $c->id,
                'name' => $name,
                'product_count' => (int) $c->product_count,
            ];
        })->values();

        return CommonHelper::responseWithData($categories);
    }

    public function getSellerCategories(Request $request)
    {
        try {
            $sellerId = $request->input('seller_id');
            // A seller (or its staff) gets its own category list only; the id from the request is for the admin.
            $ownSeller = auth()->user() && method_exists(auth()->user(), 'seller') ? auth()->user()->seller : null;
            if ($ownSeller) {
                $sellerId = $ownSeller->id;
            }
            if (!$sellerId || (int) $sellerId === 0) {
                return CommonHelper::responseWithData('no_seller_found');
            }
            $onlyLastSelectable = Setting::get_value('allow_all_category_level') == 0;
            $html = CommonHelper::getSellerCategoriesOptionsHtml((int) $sellerId, $onlyLastSelectable);

            return CommonHelper::responseWithData($html);
        } catch (\Exception $e) {

            return CommonHelper::responseException($e);
        }
    }
    public function checkSlug($slug)
    {
        try {
            // Query the database to count the documents that match the slug pattern
            $existingDocumentCount = Category::where('slug', 'like', $slug . '%')->count();

            // Construct the response data
            $responseData = [
                'unique' => $existingDocumentCount === 0,
                'count' => $existingDocumentCount
            ];

            return response()->json($responseData);
        } catch (\Exception $e) {
            return response()->json(['error' => __('an_error_occurred_while_checking_slug_uniqueness')], 500);
        }
    }
}
