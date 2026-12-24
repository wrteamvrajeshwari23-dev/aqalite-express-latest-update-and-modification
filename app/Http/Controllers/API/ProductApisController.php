<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Models\Seller;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImages;
use App\Models\ProductVariant;
use App\Models\Attribute;
use App\Models\AttributeValue;
use App\Models\Setting;
use App\Models\Tax;
use App\Models\Tag;
use App\Models\Role;
use App\Services\LanguageService;
use App\Models\Country;
use App\Models\Language;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\IOFactory;

class ProductApisController extends Controller
{
    /**
     * Decode custom_field_values (JSON string or array keyed by custom_field_id) coming from the
     * admin panel product create/edit forms, store any uploaded files for 'file' type custom
     * fields (same time()_rand().ext + Storage::putFileAs pattern used for the product image in
     * this controller), and return a plain array ready to be stored as JSON. Purely additive to
     * the existing Attribute/AttributeValue/ProductVariant system - not related to it.
     */
    private function normalizeCustomFieldValues(Request $request, $existing = [])
    {
        $values = $request->input('custom_field_values');
        if (is_string($values)) {
            $decoded = json_decode($values, true);
            $values = json_last_error() === JSON_ERROR_NONE && is_array($decoded) ? $decoded : [];
        }
        if (!is_array($values)) {
            $values = is_array($existing) ? $existing : [];
        }

        $fileFields = \App\Models\CustomField::where('module', 'product')->where('type', 'file')->get();
        foreach ($fileFields as $field) {
            // EM-114: a file field holds only what is already stored or a new upload. A path string typed into the
            // request is dropped (it could name another stored file, which a later replace / delete would remove).
            if (is_array($existing) && array_key_exists($field->id, $existing)) {
                $values[$field->id] = $existing[$field->id];
            } else {
                unset($values[$field->id]);
            }
            if ($request->hasFile('custom_field_file_' . $field->id)) {
                $file = $request->file('custom_field_file_' . $field->id);
                \App\Helpers\SafeUpload::checkDocument($file); // picture or PDF, 5 MB, by content
                $fileName = time() . '_' . random_int(1111, 99999) . '.' . (strtolower((string) $file->guessExtension()) ?: 'bin');
                $values[$field->id] = \App\Helpers\MediaStorage::disk()->putFileAs('products/custom_fields', $file, $fileName);
            }
        }

        return $values;
    }

    /**
     * indicator was dropped as a products column in version_4_0_1 - it now lives in
     * custom_field_values under the module=product "Product Type" CustomField for the given
     * module_id (Pharmacy has no such field, so it always falls back to 0, matching the old
     * forced-0 behaviour). Raw query-builder selects (bypassing Eloquent, so Product's
     * indicator accessor doesn't apply) use this to keep returning the same numeric 0/1/2
     * "p.indicator" column they always did.
     */
    private function indicatorSelectExpression($moduleId, $tableAlias = 'p')
    {
        $fieldId = Product::resolveCustomFieldId('Product Type', $moduleId);
        if (!$fieldId) {
            return DB::raw('0 as indicator');
        }

        $path = '$."' . (int) $fieldId . '"';

        return DB::raw("(CASE JSON_UNQUOTE(JSON_EXTRACT({$tableAlias}.custom_field_values, '{$path}')) WHEN 'Veg' THEN 1 WHEN 'Non-veg' THEN 2 ELSE 0 END) as indicator");
    }

    /**
     * Variant label for list rows, e.g. "250 g" or "500 g / Pouch": every attribute value of the variant's combo
     * (product_variant_attribute_values), else its single attribute value, else the legacy measurement.
     */
    private function variantLabelSelectExpression()
    {
        return DB::raw("COALESCE("
            . "(select GROUP_CONCAT(vav.value ORDER BY pvav.id SEPARATOR ' / ') from product_variant_attribute_values pvav"
            . " join attribute_values vav on vav.id = pvav.attribute_value_id where pvav.product_variant_id = pv.id),"
            . " (select value from attribute_values where attribute_values.id = pv.attribute_value_id limit 1),"
            . " NULLIF(TRIM(CONCAT(pv.measurement + 0, ' ', COALESCE((select short_code from attribute_values where attribute_values.attribute_id = pv.stock_unit_id limit 1), ''))), '0')"
            . ") as variant_label");
    }

    public function getProducts(Request $request)
    {
        // Seller logins (products/, seller/products/) only ever list their own products.
        if ($sellerScope = $this->currentSellerIdOrNull()) {
            $request->merge(['seller' => $sellerScope]);
        }
        $limit = (int) $request->input('per_page') > 0 ? min((int) $request->input('per_page'), 1000) : null; // a given value is clamped; none = the whole list // Default items per page
        $offset = ((int) $request->input('page') - 1) * (int) $limit; // Default page
        $filter = $request->input('filter', ''); // Filter query

        if (!isset($request->type)) {
            $sellers = Seller::where('status', 1)
                ->select('id', 'name')
                ->with('translations')
                ->orderBy('id', 'DESC')
                ->get()
                ->makeHidden(['logo_url', 'national_identity_card_url', 'address_proof_url', 'categories_array', 'translations'])
                ->map(function ($seller) {
                    $sellerArray = $seller->toArray();
                    // Add translations from relation (not accessor)
                    $sellerArray['translations'] = $seller->getRelation('translations')->toArray();
                    return $sellerArray;
                })
                ->toArray();
        }

        // Load categories with ALL translations
        $categories = Category::where('status', 1)
            ->select('id', 'name')
            ->with('translations')
            ->orderBy('id', 'DESC')
            ->get()
            ->makeHidden(['image_url', 'has_child', 'has_active_child', 'translations'])
            ->map(function ($category) {
                $categoryArray = $category->toArray();
                // Add translations from relation (not accessor)
                $categoryArray['translations'] = $category->getRelation('translations')->toArray();
                return $categoryArray;
            })
            ->toArray();

        // Initialize an array to hold the where conditions
        $where = [];

        if (isset($request->is_approved) && $request->is_approved !== "") {
            $where[] = ['p.is_approved', '=', $request->is_approved];
        }

        if (isset($request->seller) && $request->seller !== "") {
            $where[] = ['p.seller_id', '=', $request->seller];
            // Get the assigned categories from the seller table
            // Categories the seller may use (Seller::allowedCategoryIds: 'all' or the list + sub-categories).
            $categoryIds = Seller::allowedCategoryIdsFor($request->seller);

            // Query the categories based on the assigned categories from the seller with ALL translations
            $categories = Category::whereIn('id', $categoryIds)
                ->with('translations')
                ->orderBy('id', 'DESC')
                ->get()
                ->makeHidden(['translations'])
                ->map(function ($category) {
                    $categoryArray = $category->toArray();
                    // Add translations from relation (not accessor)
                    $categoryArray['translations'] = $category->getRelation('translations')->toArray();
                    return $categoryArray;
                })
                ->toArray();
        }

        if (isset($request->category) && $request->category !== "") {
            $where[] = ['p.category_id', '=', $request->category];
        }

        // Packet products
        if (isset($request->type) && $request->type === 'packet_products') {
            $where[] = ['p.type', '=', 'packet'];
        }

        // Loose products
        if (isset($request->type) && $request->type === 'loose_products') {
            $where[] = ['p.type', '=', 'loose'];
        }

        // Sold Out
        if (isset($request->type) && $request->type === 'sold_out') {

            $where[] = ['pv.stock', '<=', 0];
            $where[] = ['pv.status', '=', 0];

            $where[] = ['p.is_unlimited_stock', '=', 0];
        }

        // Low Stock
        if (isset($request->type) && $request->type === 'low_stock') {
            $low_stock_limit = Setting::where('variable', 'low_stock_limit')->first();
            if ($low_stock_limit) {
                $where[] = ['pv.stock', '<=', $low_stock_limit['value']];
                $where[] = ['pv.status', '=', '1'];
                $where[] = ['p.is_unlimited_stock', '!=', '1'];
            }
        }

        $moduleId = request()->header('X-Module-Id') ?: 1;

        $products = DB::table('products as p')->select(
            'p.id as id',
            'p.id as product_id',
            'p.name',
            'p.seller_id',
            'p.status',
            'p.tax_id',
            DB::raw("(CASE WHEN p.image IS NOT NULL AND p.image != '' THEN p.image ELSE (SELECT image FROM product_images WHERE product_images.product_id = p.id ORDER BY id ASC LIMIT 1) END) as image"),
            's.name as seller_name',
            's.id as seller_id',
            $this->indicatorSelectExpression($moduleId),
            'p.is_approved',
            'p.manufacturer',
            'p.made_in',
            'p.return_status',
            'p.cancelable_status',
            'p.till_status',
            'p.is_unlimited_stock',
            'pv.id as product_variant_id',
            'pv.price',
            'pv.discounted_price',
            'pv.status as pv_status',
            'pv.stock',
            'pv.stock_unit_id',
            DB::raw('(select short_code from attribute_values where attribute_values.attribute_id = pv.stock_unit_id limit 1) as short_code'),
            DB::raw('(select value from attribute_values where attribute_values.id = pv.attribute_value_id limit 1) as value'),
            $this->variantLabelSelectExpression()
        )
            ->join('sellers as s', 'p.seller_id', '=', 's.id')
            ->join('product_variants as pv', 'p.id', '=', 'pv.product_id')
            ->where('p.module_id', $moduleId);

        // Add where conditions if any
        if (!empty($where)) {
            foreach ($where as $condition) {
                $products->where($condition[0], $condition[1], $condition[2]);
            }
        }
        $products = $products->orderBy('pv.id', 'desc');

        // group=product (panel product list): one row per product, each carrying all of its variants.
        $grouped = $request->input('group') === 'product';
        if ($grouped) {
            $products->whereNull('pv.deleted_at');
            $allVariants = clone $products; // before the search, so a match shows every variant of its product
        }

        // Apply filter to all columns in all joined tables
        if ($filter) {
            $columns = [
                'p.id',
                'pv.id',
                'p.name',
                's.name',
                'pv.price',
                'pv.discounted_price',
                'pv.measurement',
                'pv.stock',
            ];

            $products = $products->where(function ($query) use ($filter, $columns) {
                foreach ($columns as $column) {
                    $query->orWhere($column, 'like', "%{$filter}%");
                }
            });
        }
        if ($grouped) {
            $matches = (clone $products)->reorder();
            $total = (clone $matches)->distinct()->count('p.id');
            $matches->select('p.id')->groupBy('p.id')->orderByRaw('MAX(pv.id) desc');
            if (isset($limit)) {
                $matches->limit($limit)->offset($offset);
            }
            $pageIds = $matches->pluck('id');
            $products = $allVariants->whereIn('p.id', $pageIds)->get();
        } else {
            $total = $products->count();
            if (isset($limit)) {
                $products->limit($limit)->offset($offset);
            }
            $products = $products->get();
        }

        // Load translations for products
        if ($products->isNotEmpty()) {
            $productIds = $products->pluck('product_id')->unique()->toArray();
            $productsWithTranslations = Product::whereIn('id', $productIds)
                ->with('translations')
                ->get()
                ->keyBy('id');

            $variantIds = $products->pluck('product_variant_id')->unique()->filter()->toArray();
            $variantImagesByVariantId = ProductImages::whereIn('product_variant_id', $variantIds)
                ->orderBy('id')
                ->get()
                ->groupBy('product_variant_id');

            // Attach translations to each product in the results
            $products = $products->map(function ($product) use ($productsWithTranslations, $variantImagesByVariantId) {
                $productModel = $productsWithTranslations->get($product->product_id);

                if ($productModel && $productModel->relationLoaded('translations')) {
                    $product->translations = $productModel->getRelation('translations')->toArray();
                } else {
                    $product->translations = [];
                }

                $variantImage = $variantImagesByVariantId->get($product->product_variant_id)?->first();
                if ($variantImage) {
                    $product->image = $variantImage->image;
                }

                return $product;
            });
        }

        if ($grouped) {
            $byProduct = $products->groupBy('product_id');
            $products = $pageIds->map(function ($id) use ($byProduct) {
                $rows = $byProduct->get($id)?->sortBy('product_variant_id')->values();
                if (!$rows) {
                    return null;
                }
                $card = clone $rows->first();
                $card->variants = $rows->map(fn ($row) => [
                    'product_variant_id' => $row->product_variant_id,
                    'label' => $row->variant_label,
                    'image' => $row->image,
                    'price' => $row->price,
                    'discounted_price' => $row->discounted_price,
                    'stock' => $row->stock,
                    'status' => $row->pv_status,
                ])->all();

                return $card;
            })->filter()->values();
        }

        $data = array(
            "categories" => $categories,
            "products" => $products,

        );
        if (!isset($request->type)) {
            $data["sellers"] = $sellers;
        }

        return CommonHelper::responseWithData($data, $total);
    }

    public function getProducts_sellerapp(Request $request)
    {
        try {

            $currency = Setting::get_value('currency');
            $user_id = $request->user('api-customers') ? $request->user('api-customers')->id : '';

            $limit = min(max((int) ($request->limit ?? 10), 1), 1000); // clamped: a caller cannot ask for every row
            $offset = ($request->offset) ?? 0;

            $sort = ($request->sort) ?? 'row_order';
            $order = ($request->order) ?? 'asc';

            if ($sort == 'new') {
                $sort = 'created_at DESC';
                $price = 'MIN(discounted_price)';
                $price_sort = 'pv.discounted_price  ASC';
            } elseif ($sort == 'old') {
                $sort = 'created_at ASC';
                $price = 'MIN(discounted_price)';
                $price_sort = 'pv.discounted_price  ASC';
            } elseif ($sort == 'high') {

                $sort = 'max_price DESC';

                $price = 'MAX(if(pv.discounted_price > 0 && pv.discounted_price != 0, pv.discounted_price, pv.price))';
                $price_sort = 'if(pv.discounted_price > 0 && pv.discounted_price != 0, pv.discounted_price, pv.price) DESC';
            } elseif ($sort == 'low') {
                $sort = 'min_price ASC';

                $price = 'MIN(if(pv.discounted_price > 0 && pv.discounted_price != 0, pv.discounted_price, pv.price))';
                $price_sort = 'if(pv.discounted_price > 0 && pv.discounted_price != 0, pv.discounted_price, pv.price) ASC';
            } elseif ($sort == 'discount') {
                $sort = 'cal_discount_percentage DESC';
                $price = 'MIN(if(pv.discounted_price > 0 && pv.discounted_price != 0, pv.discounted_price, pv.price))';
                $price_sort = 'cal_discount_percentage DESC';
            } elseif ($sort == 'popular') {
                $sort = 'order_counter DESC';
                $price = 'MIN(pv.discounted_price)';
                $price_sort = 'order_counter DESC';
            } else {
                $sort = 'p.row_order ASC';
                $price = 'MIN(pv.discounted_price)';
                $price_sort = 'pv.id  ASC';
            }

            $category_id = $request->get('category_id');

            $seller_id = auth()->user()->seller->id;
            $brand_id = $request->get('brand_id');
            $seller_slug = '';
            $where = "";
            if (isset($request['search']) && $request['search'] != '') {
                $search = $request['search'];
                $where .= " AND ( p.`name` like '%" . $search . "%' OR p.`slug` like '%" . $search . "%' OR p.`tags` like '%" . $search . "%') ";
            }

            if (isset($request->section_id) && $request->section_id != "") {
                $section_id = $request->section_id;
                $sectionIds = (new \App\Helpers\HomeLayoutResolver())
                    ->withoutSellerRestriction()
                    ->sectionProductIds($section_id) ?? [];
                $product_ids = implode(',', array_map('intval', $sectionIds));
                $where .= $product_ids !== "" ? " AND p.id IN ($product_ids)" : " AND 1 = 0";
            }


            if (isset($request['seller_slug']) && !empty($request['seller_slug'])) {
                $seller_slug = $request['seller_slug'];
                if (isset($request['category_id']) && !empty($request['category_id']) && is_numeric($request['category_id'])) {
                    $sellerAllowedIds = Seller::allowedCategoryIdsForSlug($seller_slug);

                    if ($sellerAllowedIds !== null) {
                        // Seller::allowedCategoryIds() already holds the sub-categories of the chosen ones.
                        $sellerCategoryIdsExpanded = array_map('strval', $sellerAllowedIds);
                        $search = (in_array((string) $category_id, $sellerCategoryIdsExpanded, TRUE)) ? 1 : 2;
                        if ($search == 2) {
                            return CommonHelper::responseError('no_products_found');
                        } else {
                            $where .= " AND s.`slug` = '$seller_slug' AND p.`category_id` IN (" . $category_id . ") ";
                        }
                    } else {
                        return CommonHelper::responseError('no_products_found');
                    }
                } else {
                    $sellerAllowedIds = Seller::allowedCategoryIdsForSlug($seller_slug);
                    if ($sellerAllowedIds !== null) {
                        $category = $sellerAllowedIds ? implode(',', array_map('intval', $sellerAllowedIds)) : '0';
                        $where .= " AND s.`slug` =  '$seller_slug' AND p.category_id IN (" . $category . " )";
                    } else {
                        return CommonHelper::responseError('no_products_found');
                    }
                }
            }

            if (isset($request['slug']) && !empty($request['slug'])) {
                $slug = $request['slug'];
                $where .= " AND p.`slug` =  '$slug' ";
            }

            if (isset($seller_id) && !empty($seller_id) && is_numeric($seller_id)) {

                if (isset($request['category_id']) && !empty($request['category_id']) && is_numeric($request['category_id'])) {
                    $seller_category = Seller::where('id', $seller_id)->first(['id', 'module_id', 'categories', 'category_access']);
                    if (!empty($seller_category)) {
                        // Seller::allowedCategoryIds() already holds the sub-categories of the chosen ones.
                        $sellerCategoryIdsExpanded = array_map('strval', $seller_category->allowedCategoryIds());
                        $search = (in_array((string) $category_id, $sellerCategoryIdsExpanded, TRUE)) ? 1 : 2;
                        if ($search == 2) {
                            return CommonHelper::responseError('no_products_found');
                        } else {
                            $where .= " AND p.`seller_id` = " . $seller_id . " AND p.`category_id` IN (" . $category_id . ") ";
                        }
                    } else {
                        return CommonHelper::responseError('no_products_found');
                    }
                } else {

                    $seller_category = Seller::where('id', $seller_id)->first(['id', 'module_id', 'categories', 'category_access']);
                    if (!empty($seller_category)) {
                        $category = implode(',', array_map('intval', $seller_category->allowedCategoryIds()));
                        if (!empty($category)) {
                            $where .= " AND p.`seller_id` = " . $seller_id . " AND p.category_id IN (" . $category . ")";
                        }
                    } else {
                        return CommonHelper::responseError('no_products_found');
                    }
                }
            }

            if (isset($request['category_id']) && !empty($request['category_id']) && is_numeric($request['category_id'])) {
                if (!isset($seller_id) && empty($seller_id) && !isset($request['seller_slug']) && empty($request['seller_slug'])) {
                    $where .= " AND p.`category_id`=" . $category_id;
                }
            }

            if (isset($request['category_id']) && !empty($request['category_id']) && is_numeric($request['category_id'])) {
                $where .= " AND p.`category_id`=" . $category_id;
            }

            if (isset($request['brand_id']) && !empty($request['brand_id']) && is_numeric($request['brand_id'])) {
                $where .= " AND p.`brand_id`=" . $brand_id;
            }

            $seller_id = $seller_id;

            $products = array();
            $i = 0;

            $products = Product::select('p.*', 'p.type as d_type', 's.store_name as seller_name', 's.slug as seller_slug', 's.status as seller_status')
                ->from('products as p')
                ->leftJoin('sellers as s', 'p.seller_id', '=', 's.id')
                ->leftJoin('categories as c', 'p.category_id', '=', 'c.id')
                ->whereIn('s.status', [1, 3])
                ->where('p.seller_id', $seller_id)

                ->groupBy("p.id");
            //  Safe category filter - sellers only ever have parent categories assigned, but
            // products can be filed under a child category, so expand to the full descendant
            // tree before restricting, otherwise a seller's own child-category products would
            // be excluded from their own product list.
            $seller_category = Seller::where('id', $seller_id)->first(['id', 'module_id', 'categories', 'category_access']);
            // Seller::allowedCategoryIds(): 'all' = every active category of the module, 'selected' = list + sub-categories.
            $sellerAllowedCategoryIds = $seller_category ? $seller_category->allowedCategoryIds() : [];

            if (!empty($sellerAllowedCategoryIds)) {
                $products->whereIn('p.category_id', $sellerAllowedCategoryIds);
            }

            // Narrow down to the specific requested category (already validated above to be
            // within the seller's own category tree) instead of showing every category.
            if (isset($request['category_id']) && !empty($request['category_id']) && is_numeric($request['category_id'])) {
                $requestedCategoryTree = Category::with('catActiveChilds')
                    ->where('status', 1)
                    ->whereIn('id', [$category_id])
                    ->get()
                    ->toArray();
                $products->whereIn('p.category_id', CommonHelper::getCategoryChildIds($requestedCategoryTree));
            }

            if (isset($request->min_price) && isset($request->max_price) && intval($request->max_price)) {
                $products = $products->havingRaw(" min_price > " . intval(intval($request->min_price) - 1) . " and max_price < " . intval(intval($request->max_price) + 1));
            }
            if (isset($request->search) && $request->search != '') {
                $search = $request->search;

                $products = $products->where(function ($query) use ($search) {
                    $query->where('p.name', 'like', '%' . $search . '%')
                        ->orWhere('p.slug', 'like', '%' . $search . '%')
                        ->orWhere('p.tags', 'like', '%' . $search . '%');
                });
            }

            if (isset($request->brand_ids) && $request->brand_ids != "") {
                $brand_ids = explode(",", $request->brand_ids);
                $products = $products->whereIn('p.brand_id', $brand_ids);
            }
            if (isset($request->sizes) && $request->sizes != "" && isset($request->unit_ids) && $request->unit_ids != "") {
                $sizes = explode(",", $request->sizes);
                $unit_ids = explode(",", $request->unit_ids);
                $products = $products->whereIn('pv.measurement', $sizes)->whereIn('pv.stock_unit_id', $unit_ids);
            }
            if (isset($request->is_approved) && $request->is_approved !== "") {
                $products = $products->where('p.is_approved', $request->is_approved);
            }

            $products_total = $products->get()->count();

            $products = $products->orderByRaw($sort)->skip($offset)->take($limit)->get();

            $products = $products->makeHidden([
                'seller_id',
                'row_order',
                'return_status',
                'cancelable_status',
                'till_status',
                'description',
                'status',
                'return_days',
                'pincodes',
                'cod_allowed',
                'pickup_location',
                'tags',
                'd_type',
                'seller_name',
                'seller_slug',
                'seller_status',
                'created_at',
                'updated_at',
                'deleted_at',
                'image',
                'other_images'
            ]);

            $useContentLanguage = $request->header('Content-Language') !== null
                && trim((string) $request->header('Content-Language')) !== '';
            if ($useContentLanguage) {
                $langCode = trim($request->header('Content-Language'));
                $language = app(LanguageService::class)->getLanguageByCode($langCode);
                if ($language) {
                    app()->instance('lang_id', $language->id);
                    app()->setLocale($langCode);
                }
            }

            $productIds = $products->pluck('id')->toArray();

            $i = 0;

            foreach ($products as $row) {

                $sql = ProductVariant::select(
                    '*',
                    DB::raw("(SELECT short_code FROM attribute_values av WHERE av.id=pv.attribute_value_id) as short_code")
                )
                    ->from('product_variants as pv')
                    ->where('pv.product_id', '=', $row['id'])
                    ->orderBy('pv.status', 'ASC');
                $variants = $sql->get();
                $variants = $variants->makeHidden(['product_id', 'status', 'measurement_unit_id', 'stock_unit_id', 'deleted_at']);
                if (empty($variants)) {
                    continue;
                }

                CommonHelper::getProductDetails($row['id'], $user_id, false);
                $variantArray = array();
                for ($k = 0; $k < count($variants); $k++) {
                    $variantData = CommonHelper::getProductVariant($variants[$k]['id'], $user_id);
                    $variantData['attribute_values'] = ProductVariant::find($variants[$k]['id'])
                        ->attributeValues()->with('attribute.translations')->get();
                    array_push($variantArray, $variantData);
                }
                $products[$i]['variants'] = $variantArray;
                $i++;
            }
            $productSql = Product::from('products as p')->select(
                DB::raw('COUNT(p.id) AS total'),
                DB::raw('MIN((select MIN(if(discounted_price > 0, discounted_price, price)) from product_variants where product_variants.product_id = p.id)) as min_price'),
                DB::raw('MAX((select MAX(if(discounted_price > 0, discounted_price, price)) from product_variants where product_variants.product_id = p.id)) as max_price')
            )->leftJoin('product_variants as pv', 'pv.product_id', '=', 'p.id')->where('p.seller_id', $seller_id);
            // Safe category filter for stats query - expand to descendants for the same reason
            // as the products query above.
            if (!empty($sellerAllowedCategoryIds)) {
                $productSql->whereIn('p.category_id', $sellerAllowedCategoryIds);
            }

            if (isset($request['category_id']) && !empty($request['category_id']) && is_numeric($request['category_id'])) {
                $requestedCategoryTree = Category::with('catActiveChilds')
                    ->where('status', 1)
                    ->whereIn('id', [$category_id])
                    ->get()
                    ->toArray();
                $productSql->whereIn('p.category_id', CommonHelper::getCategoryChildIds($requestedCategoryTree));
            }

            if (isset($request->min_price) && isset($request->max_price) && intval($request->max_price)) {
                $productSql = $productSql->havingRaw(" min_price > " . intval(intval($request->min_price) - 1) . " and max_price < " . intval(intval($request->max_price) + 1));
            }

            if (isset($request->brand_ids) && $request->brand_ids != "") {
                $brand_ids = explode(",", $request->brand_ids);
                $productSql = $productSql->whereIn('p.brand_id', $brand_ids);
            }
            if (isset($request->sizes) && $request->sizes != "" && isset($request->unit_ids) && $request->unit_ids != "") {
                $sizes = explode(",", $request->sizes);
                $unit_ids = explode(",", $request->unit_ids);
                $productSql = $productSql->whereIn('pv.measurement', $sizes)->whereIn('pv.stock_unit_id', $unit_ids);
            }

            // if ($where != "") {
            //     $productSql = $productSql->whereRaw(substr($where, 4));
            // }
            // if ($where != "") {

            //     //prevent empty IN ()
            //     if (strpos($where, 'IN ()') !== false) {
            //         // skip adding this condition
            //     } else {
            //         $productSql = $productSql->whereRaw(substr($where, 4));
            //     }
            // }
            //dd($productSql->toSql(), $productSql->getBindings());
            $productResult = $productSql->first();
            $total_min_price = $productResult->min_price;
            $total_max_price = $productResult->max_price;
            $total = $productResult->total;

            if (!empty($products)) {
                $brands = CommonHelper::getBrandsHavingProducts();
                return CommonHelper::responseWithData($products, $products_total);
            } else {
                return CommonHelper::responseError('no_products_found');
            }
        } catch (\Exception $e) {
            Log::info("Products Error : " . $e->getMessage());
            throw $e;
            return CommonHelper::responseError('something_went_wrong');
        }
    }

    public function getActiveProducts()
    {
        $moduleId = request()->header('X-Module-Id') ?: 1;

        $query = DB::table('products as p')
            ->select(
                'p.id as id',
                'p.id as product_id',
                'p.name',
                'p.seller_id',
                'p.status',
                'p.slug',
                'p.tax_id',
                'p.image',
                's.name as seller_name',
                's.id as seller_id',
                $this->indicatorSelectExpression($moduleId),
                'p.manufacturer',
                'p.made_in',
                'p.return_status',
                'p.cancelable_status',
                'p.till_status',
                'pv.id as product_variant_id',
                'pv.price',
                'pv.discounted_price',
                'pv.status as pv_status',
                'pv.stock',
                'pv.stock_unit_id',
                DB::raw('(select short_code from attribute_values where attribute_values.attribute_id = pv.stock_unit_id limit 1) as short_code'),
                DB::raw('(select value from attribute_values where attribute_values.id = pv.attribute_value_id limit 1) as value')
            )
            ->join('sellers as s', 'p.seller_id', '=', 's.id')
            ->join('product_variants as pv', 'p.id', '=', 'pv.product_id')
            ->where('p.status', 1)
            ->where('p.module_id', $moduleId);

        // Check role and filter by seller if applicable
        if (auth()->user()->role_id == Role::$roleSeller) {
            $query->where('p.seller_id', auth()->user()->seller->id);
        }

        $products = $query->orderBy('p.id', 'DESC')->get();

        // Load translations for products
        if ($products->isNotEmpty()) {
            $productIds = $products->pluck('product_id')->unique()->toArray();
            $productsWithTranslations = Product::whereIn('id', $productIds)
                ->with('translations')
                ->get()
                ->keyBy('id');

            // Attach translations to each product in the results
            $products = $products->map(function ($product) use ($productsWithTranslations) {
                $productModel = $productsWithTranslations->get($product->product_id);

                if ($productModel && $productModel->relationLoaded('translations')) {
                    $product->translations = $productModel->getRelation('translations')->toArray();
                } else {
                    $product->translations = [];
                }

                return $product;
            });
        }

        return CommonHelper::responseWithData($products);
    }

    public function save(Request $request)
    {
        if ($request->hasFile('image')) {
            $imageRule = 'required|image|mimes:jpeg,png,jpg,gif,webp|max:2048';
        } elseif ($request->id || $request->image_mode === 'variant' || $request->filled('image')) {
            $imageRule = 'nullable';
        } else {
            $imageRule = 'required|image|mimes:jpeg,png,jpg,gif,webp|max:2048';
        }

        $validator = Validator::make($request->all(), [
            'name' => [
                'required',
                'max:191',
                Rule::unique('products')->where(function ($query) use ($request) {
                    $query->where('seller_id', $request->seller_id);
                })
            ],
            'seller_id' => 'required',
            // A seller's product may use the platform's brand / tax or its own, never another seller's.
            'brand_id' => ['nullable', $this->ownedOrSharedRule('brands')],
            'tax_id' => ['nullable', $this->ownedOrSharedRule('taxes')],

            'id' => 'nullable|integer',
            'image' => $imageRule,
            'description' => 'required',
            'schema_markup' => ['nullable', function ($attribute, $value, $fail) {
                if (\App\Helpers\HtmlSanitizer::schemaMarkup($value) === null) {
                    $fail('invalid_schema_markup');
                }
            }],

            'type' => 'required|in:packet,loose,attribute',
            'is_unlimited_stock' => 'required',

            'attribute_value_id' => ['required_if:type,attribute', 'array', 'min:1'],
            'attribute_value_id.*' => ['required_if:type,attribute', 'exists:attribute_values,id', $this->attributeValueOwnedRule()],

            'packet_measurement.*' => ['required_if:type,packet', 'numeric', Rule::notIn([0]),],
            'packet_price.*' => ['required_if:type,packet,attribute', 'numeric', 'min:0', 'max:99999999.99'],
            'discounted_price.*' => ['nullable', 'numeric', 'min:0', 'max:99999999.99', $this->discountNotAbovePrice($request, 'packet_price')],
            'packet_stock.*' => [
                Rule::requiredIf(fn() => in_array($request->input('type'), ['packet', 'attribute']) && $request->input('is_unlimited_stock') != 1),
                'nullable',
                'numeric',
                'min:0',
                function ($attribute, $value, $fail) use ($request) {
                    $index = explode('.', $attribute)[1];
                    $status = $request->input("packet_status.{$index}", 1);

                    if ($request->input('is_unlimited_stock') == 0 && $value == 0 && in_array($request->input('type'), ['packet', 'attribute']) && $status != 0) {
                        $fail($attribute . ' must be greater than 0 when is_unlimited_stock is 0 and status is not "Sold Out".');
                    }
                },
            ],
            'packet_stock_unit_id.*' => ['required_if:type,packet', 'numeric'],

            'loose_measurement.*' => ['required_if:type,loose', 'numeric', Rule::notIn([0]),],
            'loose_price.*' => ['required_if:type,loose', 'numeric', 'min:0', 'max:99999999.99'],
            'loose_discounted_price.*' => ['nullable', 'numeric', 'min:0', 'max:99999999.99', $this->discountNotAbovePrice($request, 'loose_price')],
            'loose_stock.*' => [
                Rule::requiredIf(fn() => $request->input('type') == 'loose' && $request->input('is_unlimited_stock') != 1),
                'nullable',
                'numeric',
                'min:0',
                function ($attribute, $value, $fail) use ($request) {
                    $index = explode('.', $attribute)[1];
                    $status = $request->input('status', $request->input("loose_status.{$index}", 1));

                    if ($request->input('is_unlimited_stock') == 0 && strval($value) === '0' && $request->input('type') == 'loose' && intval($status) !== 0) {
                        $fail($attribute . ' must be greater than 0 when is_unlimited_stock is 0 and status is not "Sold Out".');
                    }
                },
            ],
            'loose_stock_unit_id' => ['required_if:type,loose', 'nullable', 'numeric'],
            'category_id' => 'required',
            'barcode' => 'nullable',
        ], [
            'name.unique' => __('the_product_name_has_already_been_taken'),
            'seller_id.required' => __('the_seller_name_field_is_required'),
            'is_unlimited_stock.required' => __('the_stock_limit_field_is_required'),
            'category_id.required' => __('the_category_name_field_is_required'),
            'packet_measurement.*.required_if' => __('the_packet_measurement_is_required_when_the_type_is_packet'),
            'packet_measurement.*.numeric' => __('the_packet_measurement_must_be_a_number'),
            'packet_measurement.*.not_in' => __('the_packet_measurement_must_not_be_zero'),
            'packet_stock.*.required_if' => __('the_packet_stock_is_required_when_the_type_is_packet'),
            'packet_stock.*.not_in' => __('the_packet_stock_must_not_be_zero'),
            'packet_stock_unit_id.*.required_if' => __('the_packet_stock_unit_is_required_when_the_type_is_packet'),

            'loose_measurement.*.required_if' => __('the_loose_measurement_is_required_when_the_type_is_loose'),
            'loose_measurement.*.numeric' => __('the_loose_measurement_must_be_a_number'),
            'loose_measurement.*.not_in' => __('the_loose_measurement_must_not_be_zero'),
            'loose_stock_unit_id.required_if' => __('the_loose_stock_unit_is_required_when_the_type_is_loose'),
            'loose_stock_unit_id.numeric' => __('the_loose_stock_unit_must_be_a_number'),

        ]);
        if ($validator->fails()) {
            \Log::info('product save validation failed', [
                'has_id' => $request->id,
                'has_file_image' => $request->hasFile('image'),
                'image_input' => $request->input('image'),
                'type' => $request->type,
                'errors' => $validator->errors()->toArray(),
            ]);
            return CommonHelper::responseError($validator->errors()->first());
        }

        // The product must land in a real category and (admin form) a real seller, or it is saved as an orphan nobody sees.
        if (!DB::table('categories')->where('id', (int) $request->category_id)->exists()) {
            return CommonHelper::responseError('the_selected_category_is_invalid');
        }
        if (!$this->currentSellerIdOrNull() && !DB::table('sellers')->where('id', (int) $request->seller_id)->exists()) {
            return CommonHelper::responseError('the_selected_seller_is_invalid');
        }
        // Sellers may only use categories assigned to them (or below one).
        if (!$this->sellerMayUseCategory($request->category_id)) {
            return CommonHelper::responseError('the_selected_category_is_invalid');
        }

        if (Setting::get_value('allow_all_category_level') == 0) {
            $category = Category::find($request->category_id);
            if ($category && $category->has_active_child) {
                return CommonHelper::responseError('please_select_an_end_level_category_last_node_only');
            }
        }

        $variations = array();
        if ($request->type == "attribute") {
            /* Each variant is identified by its full combo of attribute values (not just the
               primary attribute_value_id), otherwise multi-attribute combos collapse to false
               duplicates whenever the primary value repeats across rows. */
            foreach ($request->attribute_value_id as $index => $item) {
                $combo = $request->input('combo_attribute_value_ids.' . $index, [$item]);
                sort($combo);
                $variations[] = ['combo_attribute_value_id' => implode('-', $combo)];
            }
        } elseif ($request->type == "packet") {
            foreach ($request->packet_measurement as $index => $item) {
                $data = array();
                $data['measurement'] = $request->packet_measurement[$index];
                $data['price'] = $request->packet_price[$index];
                $data['discounted_price'] = $request->discounted_price[$index];
                $data['status'] = $request->packet_status[$index];
                $data['stock'] = ($request->is_unlimited_stock == 0) ? $request->packet_stock[$index] : 0;

                $data['stock_unit_id'] = $request->packet_stock_unit_id[$index];
                $variations[] = $data;
            }
        } else {
            foreach ($request->loose_measurement as $index => $item) {
                $data = array();
                $data['measurement'] = $request->loose_measurement[$index];
                $data['price'] = $request->loose_price[$index];
                $data['discounted_price'] = $request->loose_discounted_price[$index];
                $variations[] = $data;
            }
        }
        if (count($variations) !== count(array_unique($variations, SORT_REGULAR))) {
            \Log::info('product save variations duplicate', [
                'type' => $request->type,
                'variations' => $variations,
                'attribute_value_id_input' => $request->input('attribute_value_id'),
            ]);
            return CommonHelper::responseError('variations_are_duplicate');
        }

        if ($request->max_allowed_quantity == "" || $request->max_allowed_quantity == 0) {
            $max_allowed_quantity = Setting::get_value('max_cart_items_count');
            if ($max_allowed_quantity == "" || $max_allowed_quantity == 0) {
                return CommonHelper::responseError('maximum_items_allowed_in_cart_in_empty_in_store_settings');
            }
        } else {
            $max_allowed_quantity = $request->max_allowed_quantity;
        }

        DB::beginTransaction();

        try {
            $slug = $request->slug ?: preg_replace(
                '/\s+/',
                '-',
                trim(
                    preg_replace('/[^\p{L}\p{N} ]/u', '', $request->name)
                )
            );

            $count = Product::where('slug', 'LIKE', "{$slug}%")->count();

            $row_order = Product::max('row_order') + 1;
            $product = new Product();
            $product->name = $request->name;
            $product->slug = $this->uniqueProductSlug($slug, $count);
            $product->row_order = $row_order;
            $product->tax_id = $request->tax_id ?? "";
            $product->brand_id = $request->brand_id ?? "";
            $product->seller_id = auth()->user()->role_id == Role::$roleSeller
                ? auth()->user()->seller->id
                : $request->seller_id;
            $product->tags = $request->tags ?? "";
            /* Attribute-driven variants keep the "packet" stock semantics (stock >= qty). The cart,
               POS and few-quantity-left checks only understand packet/loose, so never store "attribute". */
            $product->type = ($request->type == "attribute") ? "packet" : $request->type;
            $product->category_id = $request->category_id;
            $product->custom_field_values = $this->normalizeCustomFieldValues($request);
            $product->manufacturer = $request->manufacturer;
            $product->made_in = $request->made_in;
            $product->tax_included_in_price = $request->tax_included_in_price ?? 0;
            $product->return_status = $request->return_status;
            $product->require_prescription = $request->require_prescription ?? 0;
            $product->return_days = $request->return_days ?? 0;
            $product->cancelable_status = $request->cancelable_status;
            $product->till_status = $request->till_status;
            $product->cod_allowed = $request->cod_allowed_status ?? 0;
            $product->total_allowed_quantity = $max_allowed_quantity;
            $product->description = \App\Helpers\HtmlSanitizer::clean($request->description);
            $product->is_unlimited_stock = $request->is_unlimited_stock;
            $require_products_approval = Seller::where('id', $product->seller_id)->pluck('require_products_approval')->first();
            if ($require_products_approval == 1) {
                $product->is_approved = 0;
            } elseif ($require_products_approval == 0) {
                $product->is_approved = 1;
            }   
            $product->status = 1;
            $product->brand_id = $request->brand_id;
            $product->barcode = $request->barcode ?? "";
            if ($request->barcode != null) {
                $pattern = '/^[a-zA-Z0-9-]+$/';
                if (preg_match($pattern, $request->barcode)) {
                } else {
                    DB::rollBack();
                    return CommonHelper::responseError('please_enter_valid_barcode');
                }
            }
            $product->meta_title = $request->meta_title ?? "";
            $product->meta_keywords = $request->meta_keywords ?? "";
            $product->schema_markup = \App\Helpers\HtmlSanitizer::schemaMarkup($request->schema_markup ?? "") ?? "";
            $product->meta_description = $request->meta_description ?? "";
            // Clone: the images kept on the form are copied from the source product (a seller only from its own).
            $cloneSource = $request->filled('clone_from') ? Product::find((int) $request->clone_from) : null;
            if ($cloneSource && $this->currentSellerIdOrNull() && (int) $cloneSource->seller_id !== $this->currentSellerIdOrNull()) {
                $cloneSource = null;
            }
            $image = '';
            if ($request->hasFile('image')) {
                $file = $request->file('image');
                $fileName = \App\Helpers\SafeUpload::imageName($file);
                $image = \App\Helpers\MediaStorage::disk()->putFileAs('products', $file, $fileName);
            } elseif ($cloneSource && $cloneSource->image && $request->image === $cloneSource->image) {
                $image = $this->copyProductFile($cloneSource->image);
            } elseif ($request->image && is_string($request->image) && $this->bulkImagePathExists($request->image)) {
                // A path from the media library only: any other string could name somebody else's file,
                // and deleting this product would then delete that file.
                $image = trim($request->image);
            }
            $product->image = $image;
            $product->save();

            if ($cloneSource) {
                $this->copyProductImages($cloneSource->id, (array) $request->input('copy_image_ids', []), $product->id);
            }
            if ($request->hasFile('other_images')) {
                CommonHelper::uploadProductImages($request->file('other_images'), $product->id);
            }

            /*Variance*/
            $variantIds = []; // by form row, for the variant videos uploaded after this request
            if ($request->type == "attribute") {

                foreach ($request->attribute_value_id as $index => $item) {

                    $data = array();
                    $data['product_id'] = $product->id;
                    $data['price'] = $request->packet_price[$index];
                    $data['purchase_price'] = isset($request->packet_purchase_price[$index]) ? $request->packet_purchase_price[$index] : 0;
                    $data['discounted_price'] = isset($request->discounted_price[$index]) ? $request->discounted_price[$index] : 0;
                    $data['status'] = $request->packet_status[$index] ?? 1;
                    $data['stock'] = ($request->is_unlimited_stock == 0) ? $request->packet_stock[$index] : 0;

                    $data = $this->applyAttributeValueToVariant($data, $request->attribute_value_id[$index]);

                    ProductVariant::insert($data);
                    $variant_id = DB::getPdo()->lastInsertId();
                    $variantIds[$index] = (int) $variant_id;
                    $this->syncVariantComboAttributeValues($variant_id, $request->input('combo_attribute_value_ids.' . $index, []));
                    if ($request->hasFile('packet_variant_images_' . $index)) {
                        CommonHelper::uploadProductImages($request->file('packet_variant_images_' . $index), $product->id, $variant_id);
                    }
                }
            }

            if ($request->type == "packet") {

                foreach ($request->packet_measurement as $index => $item) {

                    $data = array();
                    $data['product_id'] = $product->id;
                    $data['type'] = $request->type;
                    $data['measurement'] = $request->packet_measurement[$index];
                    $data['price'] = $request->packet_price[$index];
                    $data['purchase_price'] = isset($request->packet_purchase_price[$index]) ? $request->packet_purchase_price[$index] : 0;
                    $data['discounted_price'] = isset($request->discounted_price[$index]) ? $request->discounted_price[$index] : 0;
                    $data['status'] = $request->packet_status[$index] ?? 1;
                    $data['stock'] = ($request->is_unlimited_stock == 0) ? $request->packet_stock[$index] : 0;
                    $data['stock_unit_id'] = isset($request->packet_stock_unit_id[$index]) ? $request->packet_stock_unit_id[$index] : 0;

                    ProductVariant::insert($data);
                    $variant_id = DB::getPdo()->lastInsertId();
                    $variantIds[$index] = (int) $variant_id;
                    if ($request->hasFile('packet_variant_images_' . $index)) {
                        CommonHelper::uploadProductImages($request->file('packet_variant_images_' . $index), $product->id, $variant_id);
                    }
                }
            }

            if ($request->type == "loose") {
                foreach ($request->loose_measurement as $index => $item) {

                    if ($request->is_unlimited_stock == 0 && $request->loose_measurement[$index] > $request->loose_stock) {
                        return CommonHelper::responseError(__('variant_measurement_cannot_exceed_total_stock', ['number' => $index + 1]));
                    }

                    $data = array();
                    $data['product_id'] = $product->id;
                    $data['type'] = $request->type;
                    $data['stock'] = ($request->is_unlimited_stock == 0) ? $request->loose_stock[$index] : 0;
                    $data['stock_unit_id'] = $request->loose_stock_unit_id;
                    $data['status'] = $request->status;
                    $data['measurement'] = $request->loose_measurement[$index];
                    $data['price'] = $request->loose_price[$index];
                    $purchasePrice = $request->loose_purchase_price ?? 0;
                    if (is_array($purchasePrice)) {
                        $purchasePrice = $purchasePrice[$index] ?? 0;
                    }
                    $data['purchase_price'] = $purchasePrice;
                    $data['discounted_price'] = isset($request->loose_discounted_price[$index]) ? $request->loose_discounted_price[$index] : 0;

                    ProductVariant::insert($data);
                    $variant_id = DB::getPdo()->lastInsertId();
                    $variantIds[$index] = (int) $variant_id;
                    if ($request->hasFile('loose_variant_images_' . $index)) {
                        CommonHelper::uploadProductImages($request->file('loose_variant_images_' . $index), $product->id, $variant_id);
                    }
                }
            }
            if ($cloneSource) {
                foreach ((array) $request->input('copy_variant_image_ids', []) as $index => $imageIds) {
                    if (isset($variantIds[$index])) {
                        $this->copyProductImages($cloneSource->id, (array) $imageIds, $product->id, $variantIds[$index]);
                    }
                }
            }
            $tagIds = array_filter(array_map('trim', explode(',', $request->tag_ids)), function ($value) {
                return $value !== '';
            });

            $product = Product::find($product->id);

            if ($product) {
                $existingTagIds = [];
                $newTagNames = [];

                // Separate integer IDs (existing tags) from string names (new tags)
                foreach ($tagIds as $tagId) {
                    if (is_numeric($tagId)) {
                        $existingTagIds[] = (int) $tagId;
                    } else {
                        $newTagNames[] = $tagId;
                    }
                }

                // Create new tags and get their IDs
                $newTagIds = [];
                foreach ($newTagNames as $tagName) {
                    $newTag = Tag::firstOrCreate(['name' => $tagName]);
                    $newTagIds[] = $newTag->id;
                }

                // Combine existing and new tag IDs
                $allTagIds = array_merge($existingTagIds, $newTagIds);

                // Sync the tags with the product
                $product->tags()->sync($allTagIds);
            }

            // Save translations using HasTranslations trait
            if ($request->has('translations')) {
                $translations = $request->translations;

                // If translations is a JSON string, decode it
                if (is_string($translations)) {
                    $translations = json_decode($translations, true);
                }

                // Multiple translations sent as array
                if (is_array($translations)) {
                    foreach ($translations as $translation) {
                        if (isset($translation['language_id'])) {
                            $translationData = [
                                'name' => $translation['name'] ?? '',
                                'tags' => $translation['tags'] ?? '',
                                'manufacturer' => $translation['manufacturer'] ?? '',
                                'description' => \App\Helpers\HtmlSanitizer::clean($translation['description'] ?? ''),
                                'meta_title' => $translation['meta_title'] ?? '',
                                'meta_keywords' => $translation['meta_keywords'] ?? '',
                                'schema_markup' => \App\Helpers\HtmlSanitizer::schemaMarkup($translation['schema_markup'] ?? '') ?? '',
                                'meta_description' => $translation['meta_description'] ?? '',
                            ];
                            $product->saveTranslation($translation['language_id'], $translationData);
                        }
                    }
                }
            }

            if ($request->has('addon_group_ids')) {
                $product->addonGroups()->sync($this->allowedAddonGroupIds($request->input('addon_group_ids', []), $product)); // an empty value clears them
            }

            DB::commit();
        } catch (\Exception $e) {
            Log::info("Error : " . $e->getMessage());
            DB::rollBack();
            // throw $e;
            return CommonHelper::responseException($e);
        }

        // The new id lets the form upload the product's videos right after the first save.
        return CommonHelper::responseSuccessWithData('product_saved_successfully', ['id' => $product->id, 'variant_ids' => (object) $variantIds]);
    }

    public function edit($id)
    {
        $product = Product::with([
            'seller',
            'images',
            'variants.images',
            'variants.attributeValues.attribute',
            'category',
            'tax',
            'madeInCountry',
            'brand',
            'tags',
            'translations',
            'addonGroups.translations',
            'addonGroups.options.translations'
        ])
            ->where('id', $id)->first();
        if (!$product) {
            return CommonHelper::responseError('product_not_found');
        }
        $sellerId = $this->currentSellerIdOrNull();
        if ($sellerId && (int) $product->seller_id !== $sellerId) {
            return CommonHelper::responseError('product_not_found');
        }

        if ($product->relationLoaded('category') && $product->category) {
            $product->category->makeHidden(['catActiveChilds', 'cat_active_childs']);
        }

        if (isset($product->description)) {
            $product->description = CommonHelper::fixAdminImagePaths($product->description);
        }

        $product->translations = $this->buildProductTranslationsForEdit($product);

        return CommonHelper::responseWithData($product);
    }

    /**
     * Build translations array for edit form from translations relation.
     * Includes default language fallback from base table when no translation exists.
     */
    private function buildProductTranslationsForEdit(Product $product): array
    {
        $defaultLang = app(LanguageService::class)->getDefaultLanguage();
        $defaultLangId = $defaultLang ? $defaultLang->id : null;

        $translationsArray = [];
        $loadedTranslations = $product->relationLoaded('translations')
            ? $product->getRelation('translations')
            : $product->translations()->get();

        foreach ($loadedTranslations as $trans) {
            $translationsArray[] = [
                'language_id' => $trans->language_id,
                'name' => $trans->name ?? '',
                'tags' => $trans->tags ?? '',
                'manufacturer' => $trans->manufacturer ?? '',
                'description' => CommonHelper::fixAdminImagePaths($trans->description ?? ''),
                'meta_keywords' => $trans->meta_keywords ?? '',
                'schema_markup' => $trans->schema_markup ?? '',
                'meta_description' => $trans->meta_description ?? '',
            ];
        }

        // Add default language from base table if no translation exists
        $hasDefaultTranslation = collect($translationsArray)->contains('language_id', $defaultLangId);
        if ($defaultLangId && !$hasDefaultTranslation) {
            array_unshift($translationsArray, [
                'language_id' => $defaultLangId,
                'name' => $product->name ?? '',
                'tags' => '',
                'manufacturer' => $product->manufacturer ?? '',
                'description' => \App\Helpers\CommonHelper::fixAdminImagePaths($product->description ?? ''),
                'meta_title' => $product->meta_title ?? '',
                'meta_keywords' => $product->meta_keywords ?? $product->meta_keyword ?? '',
                'schema_markup' => $product->schema_markup ?? '',
                'meta_description' => $product->meta_description ?? '',
            ]);
        }

        return $translationsArray;
    }

    public function update(Request $request)
    {

        $validator = Validator::make($request->all(), [
            'name' => [
                'required',
                'max:191',
                Rule::unique('products')->where(function ($query) use ($request) {
                    $query->where('seller_id', $request->seller_id)->where('id', '!=', $request->id);
                })
            ],

            'seller_id' => 'required',
            'brand_id' => ['nullable', $this->ownedOrSharedRule('brands')],
            'tax_id' => ['nullable', $this->ownedOrSharedRule('taxes')],
            'description' => 'required',
            'schema_markup' => ['nullable', function ($attribute, $value, $fail) {
                if (\App\Helpers\HtmlSanitizer::schemaMarkup($value) === null) {
                    $fail('invalid_schema_markup');
                }
            }],
            'type' => 'required|in:packet,loose,attribute',
            'is_unlimited_stock' => 'required',

            'attribute_value_id' => ['required_if:type,attribute', 'array', 'min:1'],
            'attribute_value_id.*' => ['required_if:type,attribute', 'exists:attribute_values,id', $this->attributeValueOwnedRule()],

            'packet_measurement.*' => ['required_if:type,packet', 'numeric', Rule::notIn([0]),],
            'packet_price.*' => ['required_if:type,packet,attribute', 'numeric', 'min:0', 'max:99999999.99'],
            'discounted_price.*' => ['nullable', 'numeric', 'min:0', 'max:99999999.99', $this->discountNotAbovePrice($request, 'packet_price')],
            'packet_stock.*' => [
                Rule::requiredIf(fn() => in_array($request->input('type'), ['packet', 'attribute']) && $request->input('is_unlimited_stock') != 1),
                'nullable',
                'numeric',
                'min:0',
                function ($attribute, $value, $fail) use ($request) {
                    $index = explode('.', $attribute)[1];
                    $status = $request->input("packet_status.{$index}", 1);

                    if (in_array($request->input('type'), ['packet', 'attribute']) && $request->input('is_unlimited_stock') == 0 && $value == 0 && $status != 0) {
                        $fail('The Packet Stock must be greater than 0 when Limited Stock Limit and status is not "Sold Out".');
                    }
                },
            ],
            'packet_stock_unit_id.*' => ['required_if:type,packet', 'numeric'],

            'loose_measurement.*' => ['required_if:type,loose', 'numeric', Rule::notIn([0]),],
            'loose_price.*' => ['required_if:type,loose', 'numeric', 'min:0', 'max:99999999.99'],
            'loose_discounted_price.*' => ['nullable', 'numeric', 'min:0', 'max:99999999.99', $this->discountNotAbovePrice($request, 'loose_price')],
            'loose_stock.*' => [
                Rule::requiredIf(fn() => $request->input('type') == 'loose' && $request->input('is_unlimited_stock') != 1),
                'nullable',
                'numeric',
                'min:0',
                function ($attribute, $value, $fail) use ($request) {
                    $index = explode('.', $attribute)[1];
                    $status = $request->input('status', $request->input("loose_status.{$index}", 1));

                    if ($request->input('is_unlimited_stock') == 0 && strval($value) === '0' && $request->input('type') == 'loose' && intval($status) !== 0) {
                        $fail($attribute . ' must be greater than 0 when is_unlimited_stock is 0 and status is not "Sold Out".');
                    }
                },
            ],
            'loose_stock_unit_id' => ['required_if:type,loose', 'nullable', 'numeric'],

            'category_id' => 'required',

            'barcode' => 'nullable',

        ], [
            'name.unique' => __('the_product_name_has_already_been_taken'),
            'seller_id.required' => __('the_seller_name_field_is_required'),
            'is_unlimited_stock.required' => __('the_stock_limit_field_is_required'),
            'category_id.required' => __('the_category_name_field_is_required'),
            'packet_measurement.*.required_if' => __('the_packet_measurement_is_required_when_the_type_is_packet'),
            'packet_measurement.*.numeric' => __('the_packet_measurement_must_be_a_number'),
            'packet_measurement.*.not_in' => __('the_packet_measurement_must_not_be_zero'),
            'packet_stock.*.required_if' => __('the_packet_stock_is_required_when_the_type_is_packet'),
            'packet_stock.*.not_in' => __('the_packet_stock_must_not_be_zero'),
            'packet_stock_unit_id.*.required_if' => __('the_packet_stock_unit_is_required_when_the_type_is_packet'),
            'loose_measurement.*.required_if' => __('the_loose_measurement_is_required_when_the_type_is_loose'),
            'loose_measurement.*.numeric' => __('the_loose_measurement_must_be_a_number'),
            'loose_measurement.*.not_in' => __('the_loose_measurement_must_not_be_zero'),
            'loose_stock_unit_id.required_if' => __('the_loose_stock_unit_is_required_when_the_type_is_loose'),
            'loose_stock_unit_id.numeric' => __('the_loose_stock_unit_must_be_a_number'),
        ]);
        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }

        // The product must land in a real category and (admin form) a real seller, or it is saved as an orphan nobody sees.
        if (!DB::table('categories')->where('id', (int) $request->category_id)->exists()) {
            return CommonHelper::responseError('the_selected_category_is_invalid');
        }
        if (!$this->currentSellerIdOrNull() && !DB::table('sellers')->where('id', (int) $request->seller_id)->exists()) {
            return CommonHelper::responseError('the_selected_seller_is_invalid');
        }
        // Sellers may only move a product into a category assigned to them (or below one).
        if ((int) optional(Product::find($request->id))->category_id !== (int) $request->category_id
            && !$this->sellerMayUseCategory($request->category_id)) {
            return CommonHelper::responseError('the_selected_category_is_invalid');
        }

        if (Setting::get_value('allow_all_category_level') == 0) {
            $category = Category::find($request->category_id);
            if ($category && $category->has_active_child) {
                return CommonHelper::responseError('please_select_an_end_level_category_last_node_only');
            }
        }

        $variations = array();
        if ($request->type == "attribute") {
            /* Each variant is identified by its full combo of attribute values (not just the
               primary attribute_value_id), otherwise multi-attribute combos collapse to false
               duplicates whenever the primary value repeats across rows. */
            foreach ($request->attribute_value_id as $index => $item) {
                $combo = $request->input('combo_attribute_value_ids.' . $index, [$item]);
                sort($combo);
                $variations[] = ['combo_attribute_value_id' => implode('-', $combo)];
            }
        } elseif ($request->type == "packet") {
            foreach ($request->packet_measurement as $index => $item) {
                $data = array();
                $data['measurement'] = $request->packet_measurement[$index];
                $data['price'] = $request->packet_price[$index];
                $data['discounted_price'] = $request->discounted_price[$index];
                $data['status'] = $request->packet_status[$index];
                $data['stock'] = $request->packet_stock[$index];
                $data['stock_unit_id'] = $request->packet_stock_unit_id[$index];
                $variations[] = $data;
            }
        } else {
            foreach ($request->loose_measurement as $index => $item) {
                if ($request->is_unlimited_stock == 0 && $request->loose_measurement[$index] > $request->loose_stock) {
                    return CommonHelper::responseError(__('variant_measurement_cannot_exceed_total_stock', ['number' => $index + 1]));
                }
                $data = array();
                $data['measurement'] = $request->loose_measurement[$index];
                $data['price'] = $request->loose_price[$index];
                $data['discounted_price'] = $request->loose_discounted_price[$index];
                $variations[] = $data;
            }
        }
        if (count($variations) !== count(array_unique($variations, SORT_REGULAR))) {
            return CommonHelper::responseError('variations_are_duplicate');
        }

        if ($request->max_allowed_quantity == "" || $request->max_allowed_quantity == 0) {
            $max_allowed_quantity = Setting::get_value('max_cart_items_count');
            if ($max_allowed_quantity == " " || $max_allowed_quantity == 0) {
                return CommonHelper::responseError('maximum_items_allowed_in_cart_in_empty_in_store_settings');
            }
        } else {
            $max_allowed_quantity = $request->max_allowed_quantity;
        }

        // Sellers may only change their own products (the update below would otherwise move it to them).
        $currentSellerId = $this->currentSellerIdOrNull();
        if ($currentSellerId) {
            $ownedProduct = Product::find($request->id);
            if ($ownedProduct && (int) $ownedProduct->seller_id !== $currentSellerId) {
                return CommonHelper::responseError('not_authorized');
            }
        }

        // Files this edit replaces or removes; cleaned up after the commit (see MediaUsageService::deleteReplaced).
        $replacedFiles = [];
        $oldCustomValues = [];
        DB::beginTransaction();
        try {
            $product_image_ids = (array) json_decode((string) $request->deleteImageIds, true);
            if (count($product_image_ids) !== 0) {
                foreach ($product_image_ids as $index => $product_image_id) {
                    // Only images of the product being edited.
                    $image = ProductImages::where('id', $product_image_id)->where('product_id', (int) $request->id)->first();
                    if ($image) {
                        $replacedFiles[] = $image->getRawOriginal('image');
                        $image->delete();
                    }
                }
            }
            $this->reorderProductImages((int) $request->id, (array) json_decode((string) $request->imageOrder, true));

            $product = Product::find($request->id);
            if (!$product) {
                DB::rollBack();
                return CommonHelper::responseError('this_product_has_been_deleted_please_add_it_as_a_new_product');
            }
            // Editing keeps the product's place in the manual sort order (Product Order page).

            if ($product->name !== $request->name) {
                $slug = $request->slug ?: preg_replace(
                    '/\s+/',
                    '-',
                    trim(
                        preg_replace('/[^\p{L}\p{N} ]/u', '', $request->name)
                    )
                );
                $count = Product::where('slug', 'LIKE', "{$slug}%")->where('id', '!=', $request->id)->count();
                $product->slug = $this->uniqueProductSlug($slug, $count, (int) $request->id);
            }

            $product->name = $request->name;

            $product->tax_id = $request->tax_id;
            $product->brand_id = $request->brand_id;
            $product->seller_id = auth()->user()->role_id == Role::$roleSeller
                ? auth()->user()->seller->id
                : $request->seller_id;
            /* Attribute-driven variants keep the "packet" stock semantics (stock >= qty). The cart,
               POS and few-quantity-left checks only understand packet/loose, so never store "attribute". */
            $product->type = ($request->type == "attribute") ? "packet" : $request->type;
            $product->category_id = $request->category_id;
            $oldCustomValues = $product->custom_field_values ?? [];
            $product->custom_field_values = $this->normalizeCustomFieldValues($request, $product->custom_field_values ?? []);
            $product->manufacturer = $request->manufacturer;
            $product->made_in = $request->made_in;
            $product->tax_included_in_price = $request->tax_included_in_price ?? 0;
            $product->return_status = $request->return_status;
            $product->require_prescription = $request->require_prescription ?? 0;
            $product->return_days = $request->return_days ?? 0;
            $product->cancelable_status = $request->cancelable_status;
            $product->till_status = $request->till_status;
            $product->cod_allowed = $request->cod_allowed_status ?? 0;
            $product->total_allowed_quantity = $max_allowed_quantity;
            $product->description = \App\Helpers\HtmlSanitizer::clean($request->description);
            $product->is_unlimited_stock = $request->is_unlimited_stock;
            // Approval is the admin's call: a seller's form posts it back too, but must not approve itself.
            if (isset($request->is_approved) && auth()->user()->role_id != Role::$roleSeller) {
                $product->is_approved = $request->is_approved;
            }
            $product->barcode = $request->barcode ?? "";
            if ($request->barcode != null) {
                $pattern = '/^[a-zA-Z0-9-]+$/';
                // Check if the FSSAI number matches the pattern
                if (preg_match($pattern, $request->barcode)) {
                } else {
                    DB::rollBack();
                    return CommonHelper::responseError('please_enter_valid_barcode');
                }
            }
            $product->meta_title = $request->meta_title ?? "";
            $product->meta_keywords = $request->meta_keywords ?? "";
            $product->schema_markup = \App\Helpers\HtmlSanitizer::schemaMarkup($request->schema_markup ?? "") ?? "";
            $product->meta_description = $request->meta_description ?? "";
            $product->tags = $request->tags ?? "";

            if ($request->hasFile('image')) {
                $replacedFiles[] = $product->getRawOriginal('image');
                $file = $request->file('image');
                $fileName = \App\Helpers\SafeUpload::imageName($file);
                $image = \App\Helpers\MediaStorage::disk()->putFileAs('products', $file, $fileName);
                $product->image = $image;
            }
            if ($request->hasFile('other_images')) {
                CommonHelper::uploadProductImages($request->file('other_images'), $request->id);
            }



            if ($request->type == 'loose') {
                if ($request->status == 0) {
                    $product->status = 0; // here status 0 => "Sold Out" & 1 => "Available"

                } else {
                    $product->status = 1; // here status 0 => "Sold Out" & 1 => "Available"

                }
            }

            $product->save();

            //Variance
            $keptVariantLabels = [];
            $variantIds = []; // by form row, for the variant videos uploaded after this request
            if ($request->type == "attribute") {
                $keepVariantIds = [];
                foreach ($request->attribute_value_id as $index => $item) {
                    $variant = ProductVariant::where('product_id', $product->id)->find($request->input("variant_id.{$index}")); // only this product's own variants
                    if (!$variant) {
                        $variant = new ProductVariant();
                    }
                    $variant->product_id = $product->id;
                    $variant->price = $request->packet_price[$index];
                    $variant->purchase_price = isset($request->packet_purchase_price[$index]) ? $request->packet_purchase_price[$index] : 0;
                    $variant->discounted_price = isset($request->discounted_price[$index]) ? $request->discounted_price[$index] : 0;
                    $variant->status = $request->packet_status[$index] ?? 1;
                    $variant->stock = ($request->is_unlimited_stock == 0) ? $request->packet_stock[$index] : 0;

                    $derived = $this->applyAttributeValueToVariant([], $request->attribute_value_id[$index]);
                    $variant->attribute_value_id = $derived['attribute_value_id'] ?? null;
                    $variant->measurement = $derived['measurement'] ?? 1;
                    $variant->stock_unit_id = $derived['stock_unit_id'] ?? 0;
                    $variant->type = $derived['type'] ?? 'packet';

                    $variant->save();
                    $variantIds[$index] = (int) $variant->id;
                    $keepVariantIds[] = $variant->id;
                    $this->syncVariantComboAttributeValues($variant->id, $request->input('combo_attribute_value_ids.' . $index, []));
                    if ($request->hasFile('packet_variant_images_' . $index)) {
                        CommonHelper::uploadProductImages($request->file('packet_variant_images_' . $index), $product->id, $variant->id);
                    }
                }

                // Any attribute-driven variant that isn't part of this submission (e.g. its combo
                // was unchecked in the Variant Matrix) no longer belongs to the product and must be
                // removed, otherwise it becomes a permanent orphan row (see EGR-variant-matrix bug:
                // unchecked combos kept surviving in the DB / "Manage Products" list forever).
                // $keepVariantIds is built from the ids actually saved above (not the raw submitted
                // variant_id[]), because brand-new variants are submitted with a blank/null id and
                // would otherwise get swept up as "not part of this submission" and deleted right
                // after being created.
                $variantsToRemove = ProductVariant::with('attributeValue')
                    ->where('product_id', $product->id)
                    ->whereNotNull('attribute_value_id')
                    ->whereNotIn('id', $keepVariantIds)
                    ->get();
                foreach ($variantsToRemove as $variantToRemove) {
                    // deleteProductVariantWithRelations() silently no-ops (returns false) for a
                    // variant tied to any order - report those back instead of pretending they
                    // were removed, otherwise a seller who unchecked/removed a combo believes
                    // it's gone while it keeps reappearing on every reload.
                    if (!$this->deleteProductVariantWithRelations($variantToRemove)) {
                        $keptVariantLabels[] = optional($variantToRemove->attributeValue)->value ?? ('#' . $variantToRemove->id);
                    }
                }
            }

            if ($request->type == "packet") {
                foreach ($request->packet_measurement as $index => $item) {
                    $variant = ProductVariant::where('product_id', $product->id)->find($request->input("variant_id.{$index}")); // only this product's own variants
                    if (!$variant) {
                        $variant = new ProductVariant();
                    }
                    $variant->product_id = $product->id;
                    $variant->type = $request->type;
                    $variant->measurement = $request->packet_measurement[$index];
                    $variant->price = $request->packet_price[$index];
                    $variant->purchase_price = isset($request->packet_purchase_price[$index]) ? $request->packet_purchase_price[$index] : 0;
                    $variant->discounted_price = isset($request->discounted_price[$index]) ? $request->discounted_price[$index] : 0;
                    $variant->status = $request->packet_status[$index];
                    $variant->stock = ($request->is_unlimited_stock == 0) ? $request->packet_stock[$index] : 0;
                    $variant->stock_unit_id = isset($request->packet_stock_unit_id[$index]) ? $request->packet_stock_unit_id[$index] : 0;
                    $variant->save();
                    $variantIds[$index] = (int) $variant->id;
                    if ($request->hasFile('packet_variant_images_' . $index)) {
                        CommonHelper::uploadProductImages($request->file('packet_variant_images_' . $index), $product->id, $variant->id);
                    }
                }
            }

            if ($request->type == "loose") {
                foreach ($request->loose_measurement as $index => $item) {
                    $variant = ProductVariant::where('product_id', $product->id)->find($request->input("variant_id.{$index}")); // only this product's own variants
                    if (!$variant) {
                        $variant = new ProductVariant();
                    }
                    $variant->product_id = $product->id;
                    $variant->type = $request->type;
                    $variant->stock = ($request->is_unlimited_stock == 0) ? $request->loose_stock : 0;
                    $variant->stock_unit_id = $request->loose_stock_unit_id;
                    $variant->status = $request->status;
                    $variant->measurement = $request->loose_measurement[$index];
                    $variant->price = $request->loose_price[$index];
                    // Since loose_purchase_price is now a scalar global value, just read it directly
                    $purchasePrice = $request->loose_purchase_price ?? 0;

                    if (is_array($purchasePrice)) {
                        $purchasePrice = $purchasePrice[$index] ?? 0;
                    }

                    $variant->purchase_price = (float) $purchasePrice;
                    $variant->discounted_price = isset($request->loose_discounted_price[$index]) ? $request->loose_discounted_price[$index] : 0;
                    $variant->save();
                    $variantIds[$index] = (int) $variant->id;
                    if ($request->hasFile('loose_variant_images_' . $index)) {
                        CommonHelper::uploadProductImages($request->file('loose_variant_images_' . $index), $product->id, $variant->id);
                    }
                }
            }
            $tagIds = array_filter(array_map('trim', explode(',', $request->tag_ids)), function ($value) {
                return $value !== '';
            });

            $product = Product::find($product->id);

            if ($product) {
                $existingTagIds = [];
                $newTagNames = [];

                // Separate integer IDs (existing tags) from string names (new tags)
                foreach ($tagIds as $tagId) {
                    if (is_numeric($tagId)) {
                        $existingTagIds[] = (int) $tagId;
                    } else {
                        $newTagNames[] = $tagId;
                    }
                }

                // Create new tags and get their IDs
                $newTagIds = [];
                foreach ($newTagNames as $tagName) {
                    $newTag = Tag::firstOrCreate(['name' => $tagName]);
                    $newTagIds[] = $newTag->id;
                }

                // Combine existing and new tag IDs
                $allTagIds = array_merge($existingTagIds, $newTagIds);

                // Sync the tags with the product
                $product->tags()->sync($allTagIds);
            }

            // Save/update translations using HasTranslations trait
            if ($request->has('translations')) {
                $translations = $request->translations;

                // If translations is a JSON string, decode it
                if (is_string($translations)) {
                    $translations = json_decode($translations, true);
                }

                // Multiple translations sent as array
                if (is_array($translations)) {
                    foreach ($translations as $translation) {
                        if (isset($translation['language_id'])) {
                            $translationData = [
                                'name' => $translation['name'] ?? '',
                                'tags' => $translation['tags'] ?? '',
                                'manufacturer' => $translation['manufacturer'] ?? '',
                                'description' => \App\Helpers\HtmlSanitizer::clean($translation['description'] ?? ''),
                                'meta_title' => $translation['meta_title'] ?? '',
                                'meta_keywords' => $translation['meta_keywords'] ?? '',
                                'schema_markup' => \App\Helpers\HtmlSanitizer::schemaMarkup($translation['schema_markup'] ?? '') ?? '',
                                'meta_description' => $translation['meta_description'] ?? '',
                            ];
                            $product->saveTranslation($translation['language_id'], $translationData);
                        }
                    }
                }
            }

            if ($request->has('addon_group_ids')) {
                $product->addonGroups()->sync($this->allowedAddonGroupIds($request->input('addon_group_ids', []), $product)); // an empty value clears them
            }

            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            Log::info("Error : " . $e->getMessage());
            throw $e;
            return CommonHelper::responseError('something_went_wrong');
        }
        // Replaced main image, removed gallery/variant images and replaced custom field files: old files go unless
        // still used elsewhere (Media library files are kept).
        \App\Services\MediaUsageService::deleteReplaced($replacedFiles);
        if (isset($product) && $product) {
            \App\Services\MediaUsageService::deleteReplacedCustomFiles('product', $oldCustomValues, $product->custom_field_values);
        }
        if (!empty($keptVariantLabels)) {
            return CommonHelper::responseSuccessWithData('product_updated_successfully', [
                'kept_variants' => $keptVariantLabels,
                'variant_ids' => (object) $variantIds,
            ]);
        }

        return CommonHelper::responseSuccessWithData('product_updated_successfully', ['variant_ids' => (object) $variantIds]);
    }

    /**
     * A variant is defined by its attribute value (which replaced the old measurement + unit pair).
     * measurement / stock_unit_id / type are still written as a compatibility mirror: the cart stock
     * math, order history and every report read them. Because an attribute carries the id of the unit
     * it was migrated from, stock_unit_id keeps resolving against that attribute id.
     */
    private function applyAttributeValueToVariant(array $data, $attributeValueId): array
    {
        $attributeValue = AttributeValue::find($attributeValueId);

        if (!$attributeValue) {
            return $data;
        }

        $data['attribute_value_id'] = $attributeValue->id;
        $data['measurement'] = is_numeric($attributeValue->value) ? (float) $attributeValue->value : 1;
        $data['stock_unit_id'] = $attributeValue->attribute_id;
        $data['type'] = 'packet';

        return $data;
    }

    /**
     * "Attribute Value IDs" cell is a comma-separated list of EXISTING attribute_values.id, e.g.
     * "512,456" for a Litters=500 + colors=Black combo - same combo_value_ids array the Variant
     * Matrix in Add/Edit Product generates (first id is primary). Deliberately does NOT create
     * new attribute values: earlier the bulk importer free-created a value from whatever number
     * was typed, which silently produced bogus "1"/"2"/"3" values disconnected from the real
     * Attributes list. Returns null if the cell is empty or any id in it doesn't exist.
     */
    private function parseAttributeValueIdsCell(string $cell): ?array
    {
        $ids = array_values(array_filter(array_map(fn ($v) => (int) trim($v), explode(',', $cell)), fn ($id) => $id > 0));

        if (empty($ids)) {
            return null;
        }
        

        $existingCount = AttributeValue::whereIn('id', $ids)->count();
        if ($existingCount !== count(array_unique($ids))) {
            return null;
        }

        return $ids;
    }

    /**
     * Sets attribute_value_id plus the legacy measurement/stock_unit_id/type mirror on a variant
     * from the primary (first) id - object-based twin of applyAttributeValueToVariant() above,
     * for the bulk import's ProductVariant model instance instead of an array destined for
     * ProductVariant::insert(). Caller is responsible for saving the variant and syncing the
     * remaining ids via syncVariantComboAttributeValues().
     */
    private function applyAttributeValueIdsToVariant(ProductVariant $variant, array $attributeValueIds): void
    {
        $primary = AttributeValue::find($attributeValueIds[0]);
        if (!$primary) {
            return;
        }

        $variant->attribute_value_id = $primary->id;
        $variant->measurement = is_numeric($primary->value) ? (float) $primary->value : 1;
        $variant->stock_unit_id = $primary->attribute_id;
        $variant->type = 'packet';
    }

    /**
     * Main Image is only required when at least one variant would otherwise have no image to
     * fall back to. Variant blocks in the bulk-upload row start at index 26, 6 columns each,
     * with Variant Image as the 6th (offset 5). Empty row / no variants => false (Main Image
     * stays required, since there'd be nothing to show at all).
     */
    private function rowVariantsAllHaveImages(array $products): bool
    {
        $index = 26;
        $columnsPerVariant = 6;
        $variantCount = 0;
        $allHaveImages = true;

        for ($j = 0; $j < 50; $j++) {
            if (isset($products[$index]) && $products[$index] !== '') {
                $variantCount++;
                $imagePath = isset($products[$index + 5]) ? trim($products[$index + 5]) : '';
                if ($imagePath === '') {
                    $allHaveImages = false;
                }
            }
            $index += $columnsPerVariant;
        }

        return $variantCount > 0 && $allHaveImages;
    }

    /**
     * Same rule as rowVariantsAllHaveImages(), for bulkUpdate's column-name-keyed row
     * ("Product Variant ID {n}" / "Variant Image {n}") instead of bulkUpload's index-keyed row.
     */
    private function rowVariantsAllHaveImagesAssoc(array $rd): bool
    {
        $variantIndex = 1;
        $variantCount = 0;
        $allHaveImages = true;

        while (!empty($rd["Product Variant ID {$variantIndex}"])) {
            $variantCount++;
            if (trim($rd["Variant Image {$variantIndex}"] ?? '') === '') {
                $allHaveImages = false;
            }
            $variantIndex++;
        }

        return $variantCount > 0 && $allHaveImages;
    }

    /**
     * Same existence check bulk import already uses for Main Image, reused for the optional
     * per-variant "Variant Image" column. Bulk Excel only ever carries a storage path (copied
     * from the Media module), never an uploaded file, so this is a path lookup, not an upload.
     */
    private function bulkImagePathExists(string $path): bool
    {
        $normalized = str_replace(' ', '-', strtolower(trim($path)));
        // No directory climbing or odd bytes: a path may only point inside the storage folder.
        if (str_contains($normalized, '..') || str_contains($normalized, "\0") || str_contains($normalized, '\\')) {
            return false;
        }
        // Only picture files, and only from the product / media-library folders: not other users' photos, receipts,
        // documents or any other stored file that a sheet cell happens to name.
        if (!preg_match('/\.(jpe?g|png|gif|webp)(\?[^\s]*)?$/i', $normalized)) {
            return false;
        }
        if (preg_match('/^https?:\/\//i', $normalized)) {
            return true;
        }
        if (!preg_match('#^(?:storage/)?products/(?!custom_fields/)[^/]#i', ltrim($normalized, '/'))) {
            return false;
        }

        return \App\Helpers\MediaStorage::exists($normalized)
            || file_exists(public_path('storage/' . ltrim($normalized, '/')));
    }

    /**
     * 
     * Splits the Variant Image cell into a clean list of paths - same comma-separated convention
     * the Other Images column already uses. Empty entries (blank cell, stray commas) are dropped.
     */
    private function splitBulkImagePaths(string $cellValue): array
    {
        return array_values(array_filter(array_map('trim', explode(',', $cellValue)), fn ($p) => $p !== ''));
    }

    /**
     * Extra attribute values beyond the primary one (e.g. Length alongside a Size-driven variant).
     * Purely descriptive combo labeling - never touches measurement/stock_unit_id/type.
     */
    private function syncVariantComboAttributeValues($variantId, $attributeValueIds): void
    {
        $variant = ProductVariant::find($variantId);
        if (!$variant) {
            return;
        }

        $ids = (array) $attributeValueIds;
        if ($variant->attribute_value_id) {
            $ids[] = $variant->attribute_value_id;
        }
        $ids = array_values(array_unique(array_filter($ids)));

        $variant->attributeValues()->sync($ids);
    }

    /**
     * Shared single-variant cleanup path: drops variant images (disk + row), detaches the
     * combo attribute-value pivot rows, then deletes the variant itself. Reused wherever a
     * product_variant row needs to be removed (manual delete, multi-delete, and the automatic
     * "combo unchecked in the Variant Matrix" cleanup in update()) so every deletion path stays
     * consistent and never leaves orphaned images/pivot rows behind.
     *
     * Deletion is allowed even while orders (delivered or not) still reference this variant:
     * order_items.product_variant_id has no DB-level FK (plain integer column, see
     * 2014_10_12_000000_create_base_tables.php, step create_order_items_table) and each order_item already snapshots its
     * own product_name/variant_name/price for display, so a deleted variant only drops
     * supplementary live details (attribute chips, measurement unit) on old orders via a LEFT
     * JOIN - it never breaks their display. The caller can inspect the boolean return to know
     * whether the row was actually removed.
     */
    private function deleteProductVariantWithRelations(ProductVariant $productVariant): bool
    {
        foreach ($productVariant->images as $image) {
            $imagePath = (string) $image->getRawOriginal('image');
            $image->delete();
            // The row goes either way; the file only when no other record still names it.
            if ($imagePath !== '' && !\App\Services\ProductDeletionService::fileStillReferenced($imagePath, 0)) {
                \App\Services\ProductDeletionService::deleteFiles([$imagePath]);
            }
        }
        foreach (\App\Models\ProductVideo::where('product_variant_id', $productVariant->id)->get() as $video) {
            $video->delete();
            \App\Services\ProductVideoService::deleteFiles($video);
        }
        $productVariant->attributeValues()->detach();
        $productVariant->delete();

        return true;
    }

    /**
     * Admins: any category. Sellers: one of Seller::allowedCategoryIds() - every active category of the module for
     * "All categories", else a chosen category or one below it.
     */
    private function sellerMayUseCategory($categoryId): bool
    {
        $sellerId = $this->currentSellerIdOrNull();
        if (!$sellerId) {
            return true;
        }
        return in_array((int) $categoryId, Seller::allowedCategoryIdsFor($sellerId), true);
    }

    /** Addon groups a product may use: sellers only their own and the global (admin) ones. */
    private function allowedAddonGroupIds($ids, $product): array
    {
        // Add-ons belong to the Food Delivery module (id 4) only.
        if ((int) $product->module_id !== 4) {
            return [];
        }
        $ids = array_filter((array) $ids);
        $sellerId = $this->currentSellerIdOrNull();
        if (!$sellerId || empty($ids)) {
            return $ids;
        }
        return \App\Models\AddonGroup::whereIn('id', $ids)
            ->where(fn ($q) => $q->where('seller_id', $sellerId)->orWhereNull('seller_id'))
            ->pluck('id')->all();
    }

    /** Logged-in seller id, or null for admin users. */
    /** Validation rule: for a seller login, an attribute value must belong to a shared attribute (no owner) or the seller's own. */
    private function attributeValueOwnedRule(): \Closure
    {
        return function ($attribute, $value, $fail) {
            $sellerId = $this->currentSellerIdOrNull();
            if (!$sellerId || $value === null || $value === '') {
                return;
            }
            if (!\Illuminate\Support\Facades\Schema::hasColumn('attributes', 'seller_id')) {
                return;
            }
            $owner = DB::table('attribute_values')->join('attributes', 'attributes.id', '=', 'attribute_values.attribute_id')
                ->where('attribute_values.id', (int) $value)->value('attributes.seller_id');
            if (!empty($owner) && (int) $owner !== $sellerId) {
                $fail('invalid_attribute_value');
            }
        };
    }

    /** Validation rule: for a seller login, the brand / tax id must be a shared one (no owner) or the seller's own. */
    private function ownedOrSharedRule(string $table): \Closure
    {
        return function ($attribute, $value, $fail) use ($table) {
            if (!$this->brandOrTaxAllowed($table, $value)) {
                $fail($table === 'taxes' ? 'invalid_tax' : 'invalid_brand');
            }
        };
    }

    /**
     * EM-139: one rule for save, update and both bulk sheets. A seller (or seller staff) may use the platform's brand /
     * tax (no seller_id) or its own, never another seller's. Admin, empty and 0 are always allowed.
     */
    private function brandOrTaxAllowed(string $table, $value): bool
    {
        $sellerId = $this->currentSellerIdOrNull();
        if (!$sellerId || $value === null || $value === '' || (string) $value === '0') {
            return true;
        }
        if (!\Illuminate\Support\Facades\Schema::hasColumn($table, 'seller_id')) {
            return true; // ownership columns not migrated yet
        }
        $row = DB::table($table)->where('id', (int) $value)->first(['id', 'seller_id']);
        return !($row && !empty($row->seller_id) && (int) $row->seller_id !== $sellerId);
    }

    /** Clone: gives the new product its own copies of the chosen images of the source product, in the order sent. */
    private function copyProductImages(int $sourceProductId, array $imageIds, int $productId, int $variantId = 0): void
    {
        $imageIds = array_values(array_map('intval', array_filter($imageIds, 'is_scalar')));
        if (!$imageIds) {
            return;
        }
        $rows = ProductImages::where('product_id', $sourceProductId)->whereIn('id', $imageIds)->get()
            ->sortBy(fn ($row) => array_search((int) $row->id, $imageIds));
        foreach ($rows as $row) {
            $path = $this->copyProductFile($row->image);
            if ($path === '') {
                continue;
            }
            $copy = new ProductImages();
            $copy->product_id = $productId;
            $copy->product_variant_id = $variantId;
            $copy->image = $path;
            $copy->save();
        }
    }

    /**
     * A new file with the same picture, so deleting one product never removes the other's image.
     * Returns '' when the source file is missing; a web address is kept as it is.
     */
    private function copyProductFile(?string $path): string
    {
        $path = (string) $path;
        if (preg_match('#^https?://#i', $path)) {
            return $path;
        }
        if (!\App\Helpers\MediaStorage::exists($path) || \App\Helpers\MediaStorage::isPrivate($path)) {
            return '';
        }
        try {
            $from = \App\Helpers\MediaStorage::local()->exists($path)
                ? \App\Helpers\MediaStorage::local()
                : \App\Helpers\MediaStorage::external();
            $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION)) ?: 'jpg';
            $target = 'products/' . time() . '_' . random_int(11111, 99999999) . '.' . $extension;

            return \App\Helpers\MediaStorage::disk()->put($target, $from->get($path)) ? $target : '';
        } catch (\Throwable $e) {
            report($e);

            return '';
        }
    }

    private function currentSellerIdOrNull(): ?int
    {
        $user = auth()->user();
        $seller = $user && method_exists($user, 'seller') ? $user->seller : null;
        return $seller ? (int) $seller->id : null;
    }

    /** Validation rule: a variant's discounted price (0 = none) may not be higher than the same row's price. */
    private function discountNotAbovePrice(Request $request, string $priceField): \Closure
    {
        return function ($attribute, $value, $fail) use ($request, $priceField) {
            $index = explode('.', $attribute)[1] ?? null;
            $price = $request->input("{$priceField}.{$index}");
            if (is_numeric($value) && is_numeric($price) && (float) $value > 0 && (float) $value > (float) $price) {
                $fail(__('discounted_price_cannot_be_higher_than_price'));
            }
        };
    }

    /**
     * "{slug}" or "{slug}-{n}" (n starts at the LIKE count, as before) that no other product uses yet. The count alone
     * could repeat a slug once a product in between was deleted, e.g. "milk" gone, "milk-1" left -> "milk-1" again.
     */
    private function uniqueProductSlug(string $slug, int $count, int $exceptId = 0): string
    {
        $candidate = $count ? "{$slug}-{$count}" : $slug;
        $n = $count;
        while (Product::where('slug', $candidate)->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))->exists()) {
            $n++;
            $candidate = "{$slug}-{$n}";
        }
        return $candidate;
    }

    /** Whole-product delete, shared with category deletes (see ProductDeletionService). */
    private function deleteProductCompletely(Product $product): void
    {
        \App\Services\ProductDeletionService::deleteCompletely($product);
    }

    public function delete(Request $request)
    {
        // Whole product (products list, product page, approval list): product + variants + all images.
        if ($request->filled('product_id')) {
            $product = Product::find($request->product_id);
            if (!$product) {
                return CommonHelper::responseError('product_already_deleted');
            }
            $sellerId = $this->currentSellerIdOrNull();
            if ($sellerId && (int) $product->seller_id !== $sellerId) {
                return CommonHelper::responseError('not_authorized');
            }
            $this->deleteProductCompletely($product);
            return CommonHelper::responseSuccessWithData('product_deleted_successfully', ['product_deleted' => true]);
        }

        // One variant (Edit product form). The product goes with its last variant.
        if (isset($request->id)) {
            $productVariant = ProductVariant::find($request->id);

            if ($productVariant) {
                $product_id = $productVariant->product_id;
                $sellerId = $this->currentSellerIdOrNull();
                if ($sellerId && (int) optional(Product::find($product_id))->seller_id !== $sellerId) {
                    return CommonHelper::responseError('not_authorized');
                }

                $variantDeleteStatus = $this->deleteProductVariantWithRelations($productVariant);

                if (!$variantDeleteStatus) {
                    return CommonHelper::responseError('this_product_variant_cannot_be_deleted_as_it_exists_in_orders');
                }

                $variants = ProductVariant::where('product_id', $product_id)->get();

                $productDeleted = false;
                if ($variantDeleteStatus == true && $variants->count() == 0) {
                    $product = Product::find($product_id);
                    if ($product) {
                        $this->deleteProductCompletely($product); // also its own images, carts, favourites
                        $productDeleted = true;
                    }
                }

                return CommonHelper::responseSuccessWithData('product_deleted_successfully', ['product_deleted' => $productDeleted]);
            } else {
                return CommonHelper::responseError('product_already_deleted');
            }
        }

        return CommonHelper::responseError('invalid_request');
    }

    /** Bulk delete from the products list: the products behind the selected rows, completely (see delete). */
    public function multipleDelete(Request $request)
    {
        if (!isset($request->ids) && !isset($request->product_ids)) {
            return CommonHelper::responseError('invalid_request');
        }
        $productIds = $request->filled('product_ids')
            ? array_filter(explode(',', (string) $request->product_ids))
            : ProductVariant::whereIn('id', array_filter(explode(',', (string) $request->ids)))->pluck('product_id')->unique()->all();

        $sellerId = $this->currentSellerIdOrNull();
        foreach (Product::whereIn('id', $productIds)->get() as $product) {
            if ($sellerId && (int) $product->seller_id !== $sellerId) {
                continue; // sellers only delete their own products
            }
            $this->deleteProductCompletely($product);
        }
        return CommonHelper::responseSuccess('selected_all_product_deleted_successfully');
    }

    public function changeStatus(Request $request)
    {
        if (isset($request->id)) {
            $product = Product::find($request->id);
            $sellerId = $this->currentSellerIdOrNull();
            if ($product && $sellerId && (int) $product->seller_id !== $sellerId) {
                return CommonHelper::responseError('not_authorized');
            }
            if ($product) {
                $product->status = ($product->status == 1) ? 0 : 1;
                $product->save();
                return CommonHelper::responseSuccess('products_status_updated_successfully');
            } else {
                return CommonHelper::responseSuccess('products_record_not_found');
            }
        }
    }

    /**
     * POST products/approval { ids: [product ids], is_approved: 1 (approve) | 2 (reject) }
     * Approve Requests page and Product View: sets products.is_approved. 0 = waiting for approval,
     * 1 = approved (shown to customers), 2 = rejected (stays hidden, leaves the approval queue).
     * Admin panel only (sellers cannot approve their own products); the route needs product_update
     * like products/change (PanelPermissionMap).
     */
    public function changeApproval(Request $request)
    {
        $roleId = (int) (auth()->user()->role_id ?? 0);
        if ($this->currentSellerIdOrNull() || in_array($roleId, [Role::$roleSeller, Role::$roleDeliveryBoy], true)) {
            return CommonHelper::responseError('unauthorized_access_2');
        }
        $validator = Validator::make($request->all(), [
            'ids' => 'required|array|min:1|max:200',
            'ids.*' => 'integer|min:1',
            'is_approved' => 'required|in:1,2',
            // Optional reason for a rejection (Approve Requests asks for it); sent to the seller as a panel notification.
            'remark' => 'nullable|string|max:500',
        ]);
        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }
        $target = (int) $request->input('is_approved');
        $remark = trim((string) $request->input('remark', ''));
        $rejected = []; // products to tell their seller about (only when a remark was given)
        $ids = array_values(array_unique(array_map('intval', $request->input('ids'))));
        $done = 0;
        $errors = [];
        foreach ($ids as $id) {
            $product = Product::find($id); // current module scope applies
            if (!$product) {
                $errors[] = ['id' => $id, 'message' => __('product_not_found_2')];
                continue;
            }
            if ((int) $product->is_approved === $target) {
                $errors[] = ['id' => $id, 'message' => $target === 1 ? 'Already approved' : 'Already rejected'];
                continue;
            }
            $product->is_approved = $target;
            $product->save();
            $done++;
            if ($target === 2 && $remark !== '' && $product->seller_id) {
                $rejected[] = $product;
            }
        }
        if ($rejected) {
            $this->notifySellersOfRejection($rejected, $remark);
        }
        $skipped = count($errors);
        $message = $done . ' ' . ($target === 1 ? 'approved' : 'rejected') . ($skipped ? ', ' . $skipped . ' skipped' : '');
        return response()->json(['status' => $done > 0 ? 1 : 0, 'message' => $message,
            'data' => ['done' => $done, 'skipped' => $skipped, 'errors' => $errors]]);
    }

    /**
     * Panel notification to each rejected product's seller (its owner login), with the admin's reason. A failure here
     * never undoes the rejection.
     */
    /**
     * GET products/review_status/{id} (admin) | GET seller/products/review_status/{id} (seller, own product only)
     * Panel only (routes/panel/product_review.php). The product's approval state for the edit / view pages:
     * { is_approved: 0|1|2, remark: string|null, rejected_at: datetime|null }. The rejection reason is not a product
     * column: it lives in the seller's ProductApprovalNotification (database notification) sent by changeApproval(),
     * so the latest one for this product is read. A rejection without a reason gives remark null.
     */
    public function reviewStatus($id)
    {
        $product = $this->reviewProductOrNull((int) $id);
        if (!$product) {
            return CommonHelper::responseError('product_not_found_2');
        }
        $remark = null;
        $rejectedAt = null;
        if ((int) $product->is_approved === 2) {
            $row = DB::table('panel_notifications')
                ->where('type', \App\Notifications\ProductApprovalNotification::class)
                ->where('data->type', 'product_rejected')
                ->where('data->product_id', (int) $product->id)
                ->orderByDesc('created_at')
                ->first(['data', 'created_at']);
            if ($row) {
                $data = json_decode((string) $row->data, true) ?: [];
                $remark = trim((string) ($data['remark'] ?? '')) ?: null;
                $rejectedAt = $row->created_at;
            }
        }
        return CommonHelper::responseWithData([
            'id' => (int) $product->id,
            'is_approved' => (int) $product->is_approved,
            'remark' => $remark,
            'rejected_at' => $rejectedAt,
        ]);
    }

    /**
     * POST seller/products/resubmit { id } — panel only. A seller sends its own rejected product (is_approved 2) back to
     * the approval queue (is_approved 0), usually after fixing it. The admin sees it again in Approve Requests and in
     * the pending counts (PendingCountsApiController); there is no separate admin notification for new products.
     */
    public function resubmitForReview(Request $request)
    {
        $sellerId = $this->currentSellerIdOrNull();
        if (!$sellerId) {
            return CommonHelper::responseError('unauthorized_access_2');
        }
        $validator = Validator::make($request->all(), ['id' => 'required|integer|min:1']);
        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }
        $product = $this->reviewProductOrNull((int) $request->input('id'));
        if (!$product) {
            return CommonHelper::responseError('product_not_found_2');
        }
        if ((int) $product->is_approved !== 2) {
            return CommonHelper::responseError('product_not_rejected');
        }
        $product->is_approved = 0;
        $product->save();
        return CommonHelper::responseSuccessWithData('product_resubmitted_for_review',
            ['id' => (int) $product->id, 'is_approved' => 0]);
    }

    /** The product for the review routes: a seller only reaches its own, an admin any (current module scope applies). */
    private function reviewProductOrNull(int $id): ?Product
    {
        $query = Product::where('id', $id);
        $sellerId = $this->currentSellerIdOrNull();
        if ($sellerId) {
            $query->where('seller_id', $sellerId);
        }
        return $query->first();
    }

    private function notifySellersOfRejection(array $products, string $remark): void
    {
        try {
            $owners = Seller::withoutGlobalScopes()
                ->whereIn('id', array_unique(array_map(fn ($p) => (int) $p->seller_id, $products)))
                ->whereNotNull('admin_id')->pluck('admin_id', 'id');
            $logins = \App\Models\Admin::whereIn('id', $owners->values()->unique())->get()->keyBy('id');
            foreach ($products as $product) {
                $login = $logins->get($owners->get((int) $product->seller_id));
                if (!$login) {
                    continue;
                }
                $text = 'Your product "' . ($product->name ?? ('#' . $product->id)) . '" was rejected: ' . $remark;
                $login->notify(new \App\Notifications\ProductApprovalNotification($text, (int) $product->id, $remark));
            }
        } catch (\Throwable $e) {
            Log::warning('Product rejection notification failed: ' . $e->getMessage());
        }
    }

    public function getProductsOrderList(Request $request)
    {

        $validator = Validator::make($request->all(), [
            'category_id' => 'required',
        ]);
        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }

        $products = Product::where('category_id', $request->category_id)
            ->with('translations')
            ->orderBy('row_order', 'ASC')
            ->get()
            ->makeHidden(['translations'])
            ->map(function ($product) {
                $productArray = $product->toArray();
                // Add translations from relation (not accessor)
                $productArray['translations'] = $product->getRelation('translations')->toArray();
                return $productArray;
            })
            ->toArray();

        return CommonHelper::responseWithData($products);
    }
    public function updateProductsOrder(Request $request)
    {
        $products = $request->all();
        foreach ($products as $key => $product) {
            $data = is_array($product) && isset($product["id"]) ? Product::find($product["id"]) : null;
            if (!$data) {
                continue; // deleted meanwhile (or not a product row): nothing to reorder
            }
            $data->row_order = $product["row_order"];
            $data->save();
        }
        return CommonHelper::responseSuccess('product_order_updated_successfully');
    }

    /** Bulk import limits: file size (KB), rows and columns of the first sheet. Checked before the sheet is loaded into memory. */
    private const IMPORT_MAX_KB = 5120;
    private const IMPORT_MAX_ROWS = 2000;
    private const IMPORT_MAX_COLUMNS = 100;

    /** Error key when the sheet has more rows or columns than an import may carry, else null. */
    private function importSizeError(string $path): ?string
    {
        try {
            $reader = IOFactory::createReaderForFile($path);
            $reader->setReadDataOnly(true);
            $sheets = $reader->listWorksheetInfo($path);
        } catch (\Throwable $e) {
            return 'invalid_excel_file';
        }
        if (!$sheets) {
            return 'invalid_excel_file';
        }
        // Every worksheet counts, not only the first: the import loads the ACTIVE sheet, so a small decoy sheet first used
        // to let a huge one through.
        foreach ($sheets as $info) {
            if ((int) $info['totalRows'] > self::IMPORT_MAX_ROWS + 1 || (int) $info['totalColumns'] > self::IMPORT_MAX_COLUMNS) {
                return 'import_file_too_large_max_' . self::IMPORT_MAX_ROWS . '_rows';
            }
        }
        return null;
    }

    public function bulkUpload(Request $request)
    {
        try {
            DB::beginTransaction();
            $validator = Validator::make($request->all(), [
                'file' => 'required|file|mimes:xlsx,xls|max:' . self::IMPORT_MAX_KB
            ]);
            if ($validator->fails()) {
                DB::rollBack();
                return CommonHelper::responseError($validator->errors()->first());
            }

            $filename = $_FILES["file"]["tmp_name"];
            $fileExtension = strtolower(pathinfo($_FILES["file"]["name"], PATHINFO_EXTENSION));

            // Validate file extension (only Excel files allowed)
            if ($fileExtension != 'xlsx' && $fileExtension != 'xls') {
                DB::rollBack();
                return CommonHelper::responseError('only_excel_files_xlsx_xls_are_allowed');
            }

            if ($_FILES["file"]["size"] > 0) {
                $errors = [];

                $dataRows = [];
                // Read Excel file
                if ($fileExtension == 'xlsx' || $fileExtension == 'xls') {
                    if ($limitError = $this->importSizeError($filename)) {
                        DB::rollBack();
                        return CommonHelper::responseError($limitError);
                    }
                    $spreadsheet = IOFactory::load($filename);
                    $sheet = $spreadsheet->getActiveSheet();
                    $highestRow = $sheet->getHighestRow();

                    $headerRow = [];
                    $highestColumnIndex = $sheet->getHighestColumn();
                    $highestColumnNum = Coordinate::columnIndexFromString($highestColumnIndex);

                    // Read header row (row 1)
                    for ($colIndex = 1; $colIndex <= $highestColumnNum; $colIndex++) {
                        $colLetter = Coordinate::stringFromColumnIndex($colIndex);
                        $cellValue = $sheet->getCell($colLetter . 1)->getValue();
                        $headerRow[] = $cellValue !== null ? (string) $cellValue : '';
                    }
                    $expectedColumnCount = count($headerRow);
                    $dataRows[] = $headerRow;

                    // Note: Only read rows that actually have data (at least Product Name should be filled)
                    for ($row = 2; $row <= $highestRow; $row++) {
                        $rowData = [];
                        for ($colIndex = 1; $colIndex <= $expectedColumnCount; $colIndex++) {
                            $colLetter = Coordinate::stringFromColumnIndex($colIndex);
                            $cellValue = $sheet->getCell($colLetter . $row)->getValue();
                            $rowData[] = $cellValue !== null ? (string) $cellValue : '';
                        }
                        while (count($rowData) < $expectedColumnCount) {
                            $rowData[] = '';
                        }

                        // Skip rows with empty Product Name, but keep reading remaining rows
                        if (!empty(trim($rowData[0]))) {
                            $dataRows[] = $rowData;
                        }
                    }
                } else {
                    return CommonHelper::responseError('only_excel_files_xlsx_xls_are_allowed');
                }

                // dataRows[0] is the header row, so we need at least 2 entries for 1 product row
                if (count($dataRows) <= 1) {
                    DB::rollBack();
                    return CommonHelper::responseError('no_valid_product_data_found_in_the_file');
                }

                $count = 0;
                foreach ($dataRows as $products) {
                    if ($count != 0) {
                        if (!is_array($products)) {
                            $errors[] = [
                                'row' => $count,
                                'errors' => ['Invalid row format.']
                            ];
                            $count++;
                            continue;
                        }

                        // Pad the array to ensure we have at least the minimum required base columns
                        // 26 base columns + at least 7 for one variant = 33 minimum
                        while (count($products) < 26) {
                            $products[] = '';
                        }

                        $rowErrors = [];

                        // --- Required field: Product Name ---
                        if (empty($products[0])) {
                            $rowErrors[] = 'Product Name is required';
                        } else {
                            // Product Name must be unique - check against existing products in DB
                            $nameExists = Product::where('name', trim($products[0]))->exists();
                            if ($nameExists) {
                                $rowErrors[] = 'Product Name "' . trim($products[0]) . '" already exists. Product names must be unique.';
                            }
                        }

                        if (empty($products[2])) {
                            $rowErrors[] = 'Category ID is empty or invalid';
                        }
                        if (empty($products[1])) {
                            $rowErrors[] = 'Seller ID is empty or invalid';
                        } else {
                            if (auth()->user()->role_id == Role::$roleSeller && $products[1] != auth()->user()->seller->id) {
                                $rowErrors[] = 'Seller ID in the file (' . $products[1] . ') does not match your Seller ID (' . auth()->user()->seller->id . ').';
                            } else {
                                $seller = Seller::select('id', 'module_id', 'name', 'categories', 'category_access', 'require_products_approval')->where('id', $products[1])->first();
                                if (empty($seller)) {
                                    $rowErrors[] = 'Seller does not exist (check seller_id)';
                                } else {
                                    // Seller::allowedCategoryIds(): 'all' = every active category of the module, 'selected' = list + sub-categories.
                                    if (!empty($products[2])) {
                                        $categoryId = (int) $products[2];
                                        $isCategoryValid = in_array($categoryId, $seller->allowedCategoryIds(), true);

                                        if (!$isCategoryValid) {
                                            $rowErrors[] = 'Category ID is not assigned to seller (category or its parent category must be assigned)';
                                        }
                                    }
                                }
                            }
                        }
                        // Validate Is Returnable [6] - accept 0/1 or No/Yes (case-insensitive)
                        // Use preg_replace to strip any invisible/non-printable characters Excel may add
                        if (isset($products[6]) && trim($products[6]) !== '') {
                            $returnNorm = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $products[6]));
                            if (!in_array($returnNorm, ['0', '1', 'no', 'yes'])) {
                                $rowErrors[] = 'Is Returnable must be 0/1 or No/Yes (got: "' . trim($products[6]) . '")';
                            }
                        }

                        // Validate Is cancel-able [8] - accept 0/1 or No/Yes (case-insensitive)
                        if (isset($products[8]) && trim($products[8]) !== '') {
                            $cancelNorm = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $products[8]));
                            if (!in_array($cancelNorm, ['0', '1', 'no', 'yes'])) {
                                $rowErrors[] = 'Is cancel-able must be 0/1 or No/Yes (got: "' . trim($products[8]) . '")';
                            }
                        }

                        // Till status validation [9]: accept numeric values 1-5 or descriptive labels
                        $tillStatus = '';
                        $tillStatusLower = '';
                        if (isset($products[8]) && !empty($products[8])) {
                            // Use same normalization as the cancel-able validation above
                            $cancelNorm2 = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $products[8]));
                            $isCancelable = in_array($cancelNorm2, ['1', 'yes']);
                            if ($isCancelable) {
                                $tillStatus = isset($products[9]) ? $products[9] : '';
                                // Strip invisible/non-printable chars but keep spaces (for "Payment Pending", "Out for Delivery")
                                $tillStatusLower = strtolower(trim(preg_replace('/[^a-zA-Z0-9 ]/', '', $tillStatus)));
                                $validTillStatus = [
                                    '1',
                                    '2',
                                    '3',
                                    '4',
                                    '5',
                                    'payment pending',
                                    'received',
                                    'processed',
                                    'shipped',
                                    'out for delivery'
                                ];

                                if (empty($tillStatusLower) || !in_array($tillStatusLower, $validTillStatus)) {
                                    $rowErrors[] = 'Till status is empty or invalid (must be: Payment Pending, Received, Processed, Shipped, or Out for Delivery) (got: "' . trim($tillStatus) . '")';
                                }
                            }
                        }
                        if ((!isset($products[8]) || trim($products[8]) === '') && isset($products[9]) && !empty($products[9])) {
                            $rowErrors[] = 'Till status provided but Is cancel-able is empty';
                        }
                        // --- Required field: Description [10] ---
                        if (!isset($products[10]) || empty($products[10])) {
                            $rowErrors[] = 'Description is required';
                        }
                        // --- Main Image [11] - required UNLESS every variant already has its own
                        //     Variant Image (variant blocks start at index 26, image is the 7th
                        //     column of each 7-column block; see $this->rowVariantsAllHaveImages()) ---
                        if (!isset($products[11]) || empty($products[11])) {
                            if (!$this->rowVariantsAllHaveImages($products)) {
                                $rowErrors[] = 'Main Image is required (or give every variant its own Variant Image)';
                            }
                        } else {
                            $imgPathOriginal = isset($products[11]) ? trim($products[11]) : '';
                            if (!$this->bulkImagePathExists($imgPathOriginal)) {
                                $rowErrors[] = 'Image file not found: ' . $imgPathOriginal;
                            }
                        }
                        // Other Images [12]: same check as the main and variant images. Unchecked, a cell could name another
                        // seller's file, a shop logo or a customer photo, and deleting the product later removed that file.
                        foreach ($this->splitBulkImagePaths((string) ($products[12] ?? '')) as $otherImgPath) {
                            if (!$this->bulkImagePathExists($otherImgPath)) {
                                $rowErrors[] = 'Other image file not found: ' . $otherImgPath;
                            }
                        }
                        // Product Status (Is approved?) [13] - strip invisible chars before comparing
                        if (isset($products[13]) && trim($products[13]) !== '') {
                            $approvedNorm = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $products[13]));
                            if (!in_array($approvedNorm, ['0', '1', 'no', 'yes'])) {
                                $rowErrors[] = 'Is_approved must be 0/1 or No/Yes (got: "' . trim($products[13]) . '")';
                            }
                        }

                        // Tax ID [15]
                        if (isset($products[15]) && !empty($products[15])) {
                            $tax = Tax::where('id', $products[15])->first();
                            if (empty($tax)) {
                                $rowErrors[] = 'Tax ID is invalid';
                            }
                        }

                        // Each variant has 6 columns: attribute_value_ids, price, discounted_price,
                        // serve_for, stock, variant_image (attribute_value_ids is a comma-separated
                        // list of EXISTING attribute_values.id - first one is primary, rest are the
                        // combo, e.g. "512,456" for Litters=500 + colors=Black; variant_image is optional)
                        // Variants now start at index 26 (base columns are 26)
                        $columnsPerVariant = 6;
                        $index1 = 26;
                        $total_variants = 0;
                        for ($j = 0; $j < 50; $j++) {
                            if (isset($products[$index1]) && $products[$index1] !== '') {
                                $total_variants++;
                            }
                            $index1 = $index1 + $columnsPerVariant;
                        }
                        if ($total_variants == 0) {
                            $rowErrors[] = 'At least one variant required';
                        }

                        $index1 = 26; // Variants start at index 26 (after 26 base columns)

                        // Check if stock is unlimited — if so, skip stock required validation in variants
                        $stockLimitNorm = isset($products[19]) ? strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $products[19])) : '';
                        $isUnlimitedStock = in_array($stockLimitNorm, ['unlimited', 'yes', '1']);

                        // Collect all variant combos for cross-variant uniqueness validation
                        $variantCombos = [];

                        for ($z = 0; $z < $total_variants; $z++) {
                            // --- Attribute Value IDs (must resolve to existing attribute values, unique combo) ---
                            $comboIds = isset($products[$index1]) ? $this->parseAttributeValueIdsCell((string) $products[$index1]) : null;
                            if ($comboIds === null) {
                                $rowErrors[] = 'Variant ' . ($z + 1) . ': Attribute Value IDs is empty or contains an id that does not exist (got: "' . trim($products[$index1] ?? '') . '")';
                            } else {
                                $comboKey = implode(',', $comboIds);
                                if (in_array($comboKey, $variantCombos, true)) {
                                    $rowErrors[] = 'Variant ' . ($z + 1) . ': Attribute combo "' . $comboKey . '" is already used by another variant. Each variant must have a unique combo.';
                                } else {
                                    $variantCombos[] = $comboKey;
                                }
                            }
                            $index1++;

                            // --- Price (required) ---
                            $priceVal = isset($products[$index1]) && is_numeric($products[$index1]) ? (float) $products[$index1] : null;
                            if ($priceVal === null || $products[$index1] === '' || $priceVal < 0 || $priceVal > 99999999.99) {
                                $rowErrors[] = 'Variant ' . ($z + 1) . ': Price is empty or invalid';
                            }
                            $index1++;

                            // --- Discounted Price (optional) ---
                            // If filled: must be numeric AND less than price
                            $discountedVal = isset($products[$index1]) && $products[$index1] !== '' ? $products[$index1] : null;
                            if ($discountedVal !== null) {
                                if (!is_numeric($discountedVal)) {
                                    $rowErrors[] = 'Variant ' . ($z + 1) . ': Discounted Price must be a number';
                                } elseif ($priceVal !== null && (float) $discountedVal >= $priceVal) {
                                    $rowErrors[] = 'Variant ' . ($z + 1) . ': Discounted Price (' . $discountedVal . ') must be less than Price (' . $priceVal . ')';
                                }
                            }
                            $index1++;

                            // --- Variant Status ---
                            if (isset($products[$index1]) && trim($products[$index1]) !== '') {
                                $serveNorm = strtolower(trim(preg_replace('/[^a-zA-Z0-9 ]/', '', $products[$index1])));
                                if (!in_array($serveNorm, ['0', '1', 'available', 'sold out'])) {
                                    $rowErrors[] = 'Variant ' . ($z + 1) . ': Variant Status is invalid (must be Available or Sold Out) (got: "' . trim($products[$index1]) . '")';
                                }
                            } else {
                                $rowErrors[] = 'Variant ' . ($z + 1) . ': Variant Status is empty (must be Available or Sold Out)';
                            }
                            $index1++;

                            // --- Stock (only required when stock limit is NOT unlimited) ---
                            if (!$isUnlimitedStock) {
                                if (!isset($products[$index1]) || $products[$index1] === '' || !is_numeric($products[$index1]) || (float) $products[$index1] < 0 || (float) $products[$index1] > 999999999) {
                                    $rowErrors[] = 'Variant ' . ($z + 1) . ': Stock is empty or invalid';
                                }
                            }
                            $index1++;

                            // --- Variant Image (optional, comma-separated for multiple) ---
                            $variantImageCell = isset($products[$index1]) ? trim($products[$index1]) : '';
                            foreach ($this->splitBulkImagePaths($variantImageCell) as $variantImagePath) {
                                if (!$this->bulkImagePathExists($variantImagePath)) {
                                    $rowErrors[] = 'Variant ' . ($z + 1) . ': Image file not found: ' . $variantImagePath;
                                }
                            }
                            $index1++;
                        }

                        if (!empty($rowErrors)) {
                            $errors[] = [
                                'row' => $count,
                                'errors' => $rowErrors
                            ];
                        }
                    }
                    $count++;
                }

                // If any validation errors, return them all at once
                if (!empty($errors)) {
                    DB::rollBack();
                    return CommonHelper::responseErrorWithData('validation_failed_for_some_rows', $errors);
                }

                // Fetch countries for name-to-ID lookup
                $countriesMap = Country::all()->pluck('id', 'name')->mapWithKeys(function ($id, $name) {
                    return [strtolower(trim($name)) => $id];
                })->toArray();

                // Proceed with insert when no errors - reuse the same dataRows array
                $count1 = 0;
                foreach ($dataRows as $emapData) {
                    if ($count1 != 0) {

                        // Seller_id is now at index 1
                        $seller_id_check = isset($emapData[1]) ? $emapData[1] : null;
                        $seller = null;
                        if ($seller_id_check) {
                            $seller = Seller::select('name', 'require_products_approval')->where('id', $seller_id_check)->first();
                        }
                        $is_approved_by_seller = ($seller && isset($seller->require_products_approval) && $seller->require_products_approval == 0) ? 1 : 0;

                        $product_name = isset($emapData[0]) ? $emapData[0] : '';
                        $seller_id    = isset($emapData[1]) ? $emapData[1] : '';   // [1] Seller_id
                        $category_id  = isset($emapData[2]) ? $emapData[2] : '';   // [2] Category ID

                        // Convert Indicator from descriptive label to numeric value
                        // Column index [3]: Indicator — strip invisible chars before lookup
                        // "Empty" → 0, "Veg" → 1, "Non-veg" → 2; default to 0 if not matched
                        $indicatorRaw = isset($emapData[3]) ? strtolower(preg_replace('/[^a-zA-Z0-9 ]/', '', $emapData[3])) : '';
                        $indicatorMap = ['empty' => 0, 'veg' => 1, 'nonveg' => 2, 'non veg' => 2, '0' => 0, '1' => 1, '2' => 2];
                        $indicator = isset($indicatorMap[trim($indicatorRaw)]) ? $indicatorMap[trim($indicatorRaw)] : 0;

                        $manufacturer = isset($emapData[4]) ? $emapData[4] : '';  // [4] Manufacturer
                        $made_in_name = isset($emapData[5]) ? $emapData[5] : '';  // [5] Made in
                        $made_in = isset($countriesMap[strtolower(trim($made_in_name))]) ? $countriesMap[strtolower(trim($made_in_name))] : $made_in_name;

                        // Convert Is Returnable from descriptive label to numeric value
                        // Column index [6]: Is Returnable?
                        // Strip any invisible characters Excel may embed before comparing
                        $returnRaw = isset($emapData[6]) ? strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $emapData[6])) : '';
                        $returnMap = ['no' => 0, 'yes' => 1, '0' => 0, '1' => 1];
                        $return_status = isset($returnMap[$returnRaw]) ? $returnMap[$returnRaw] : 0;

                        // Max Return Days is now at index [7] (moved next to Is Returnable)
                        $return_days = (isset($emapData[7]) && $emapData[7] != "") ? $emapData[7] : "0";

                        // Convert Is cancel-able from descriptive label to numeric value
                        // Column index [8]: Is cancel-able
                        // Strip any invisible characters before comparing
                        $cancelRaw = isset($emapData[8]) ? strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $emapData[8])) : '';
                        $cancelMap = ['no' => 0, 'yes' => 1, '0' => 0, '1' => 1];
                        $cancel_status = isset($cancelMap[$cancelRaw]) ? $cancelMap[$cancelRaw] : 0;

                        // Convert Till which status from descriptive label to numeric value
                        // Column index [9]: Till which status
                        // Strip invisible/non-printable chars but keep spaces for multi-word values
                        $tillStatusValue = isset($emapData[9]) ? strtolower(trim(preg_replace('/[^a-zA-Z0-9 ]/', '', $emapData[9]))) : '';
                        $tillStatusMap = [
                            'payment pending' => 1,
                            'received'        => 2,
                            'processed'       => 3,
                            'shipped'         => 4,
                            'out for delivery' => 5,
                            '1' => 1,
                            '2' => 2,
                            '3' => 3,
                            '4' => 4,
                            '5' => 5,
                        ];
                        $till_status = isset($tillStatusMap[$tillStatusValue]) ? $tillStatusMap[$tillStatusValue] : $tillStatusValue;

                        $description = isset($emapData[10]) ? $emapData[10] : '';  // [10] Description
                        // Main Image can be left blank when every variant carries its own Variant
                        // Image (validated above). Left as '' rather than backfilled - the admin
                        // panel treats an empty product image as the signal that this product uses
                        // variant-wise images (EditProduct.vue), and listings/search already fall
                        // back to a variant's own image when the product has none (see getProducts).
                        $image = isset($emapData[11]) ? str_replace(' ', '-', strtolower($emapData[11])) : ''; // [11] Main Image

                        // Other Images is now at index [12] (moved next to Main Image)
                        $other_images = (isset($emapData[12])) ? $emapData[12] : "";

                        // Convert Is_approved (Product Status) from descriptive label to numeric value
                        // Column index [13]: Product Status (Is approved?) — strip invisible chars before lookup
                        $approvedRaw = isset($emapData[13]) ? strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $emapData[13])) : '';
                        $approvedMap = ['no' => 0, 'yes' => 1, '0' => 0, '1' => 1];
                        // If value matched in map use it; otherwise fall back to seller's approval setting
                        $is_approved = isset($approvedMap[$approvedRaw]) ? $approvedMap[$approvedRaw] : $is_approved_by_seller;
                        // A seller (or seller staff) cannot approve through the sheet: the seller's own setting decides.
                        if (auth()->user()->role_id == Role::$roleSeller || $this->currentSellerIdOrNull()) {
                            $is_approved = $is_approved_by_seller;
                        }

                        $brand_id = (isset($emapData[14]) && $emapData[14] != "") ? $emapData[14] : 0; // [14] Brand_id
                        $tax_id   = (isset($emapData[15]) && $emapData[15] != "") ? $emapData[15] : "0"; // [15] tax_id
                        // EM-139: another seller's brand / tax in the sheet is dropped (0 = none).
                        if (!$this->brandOrTaxAllowed('brands', $brand_id)) {
                            $brand_id = 0;
                        }
                        if (!$this->brandOrTaxAllowed('taxes', $tax_id)) {
                            $tax_id = "0";
                        }
                        $fssai_lic_no = (isset($emapData[16]) && $emapData[16] != "") ? $emapData[16] : ""; // [16]
                        $barcode  = (isset($emapData[17]) && $emapData[17] != "") ? $emapData[17] : ""; // [17]
                        $tags     = (isset($emapData[18]) && $emapData[18] != "") ? $emapData[18] : $emapData[0]; // [18]
                        // Strip invisible chars before checking stock limit type (same fix as other dropdowns)
                        $stockLimitValue = isset($emapData[19]) ? strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $emapData[19])) : ''; // [19]
                        $is_unlimited_stock = in_array($stockLimitValue, ['unlimited', 'yes', '1']) ? 1 : 0;
                        $cod_allowed = (isset($emapData[20]) && strtolower(trim($emapData[20])) == 'no') ? 0 : 1; // [20]
                        $max_allowed_quantity = (isset($emapData[21]) && $emapData[21] !== "") ? $emapData[21] : null; // [21]

                        // Active Status column has been removed; product status defaults to 1 (active)
                        $status = 1;

                        $meta_title       = (isset($emapData[22])) ? $emapData[22] : ""; // [22]
                        $meta_keyword     = (isset($emapData[23])) ? $emapData[23] : ""; // [23]
                        $schema_markup    = (isset($emapData[24])) ? $emapData[24] : ""; // [24]
                        $meta_description = (isset($emapData[25])) ? $emapData[25] : ""; // [25]

                        // Variants start at index 26. Variants are attribute-driven now (no more
                        // packet/loose choice); the cart/report code still reads product->type so
                        // it's always written as "packet" - same as the normal Add Product form.
                        $row_order = Product::max('row_order') + 1;

                        $product = new Product();
                        $product->name = $product_name;
                        $product->row_order = $row_order;
                        $slug = preg_replace(
                            '/\s+/',
                            '-',
                            trim(
                                preg_replace('/[^\p{L}\p{N} ]/u', '', $emapData[0])
                            )
                        );
                        $count = Product::where('slug', 'LIKE', "{$slug}%")->count();
                        $product->slug = $count ? "{$slug}-{$count}" : $slug;
                        $product->tags = $tags;
                        $product->status = $status;
                        $product->cod_allowed = $cod_allowed;
                        $product->is_unlimited_stock = $is_unlimited_stock;
                        $product->total_allowed_quantity = $max_allowed_quantity;
                        $product->category_id = $category_id;
                        $product->indicator = (\App\Models\Product::getCurrentModuleId() == 2) ? 0 : $indicator;
                        $product->manufacturer = $manufacturer;
                        $product->made_in = $made_in;
                        $product->return_status = $return_status;
                        $product->return_days = $return_days;
                        $product->cancelable_status = $cancel_status;
                        $product->till_status = $till_status;
                        $product->description = \App\Helpers\HtmlSanitizer::clean($description);
                        $product->image = $image;
                        $product->seller_id = $seller_id;
                        $product->is_approved = $is_approved;
                        $product->brand_id = $brand_id;
                        $product->tax_id = $tax_id;
                        $product->fssai_lic_no = $fssai_lic_no;
                        $product->barcode = $barcode;
                        $product->meta_title = $meta_title;
                        $product->meta_keywords = $meta_keyword;
                        $product->schema_markup = \App\Helpers\HtmlSanitizer::schemaMarkup($schema_markup) ?? "";
                        $product->meta_description = $meta_description;
                        $product->type = 'packet';
                        $product->save();

                        // Save default language translation for product (using base row values)
                        // Default language assumed to be admin panel default (system_type = 4)
                        $defaultLang = Language::where('system_type', 4)->where('is_default', 1)->first();
                        if ($defaultLang) {
                            $product->saveTranslation($defaultLang->id, [
                                'name'            => $product_name,
                                'tags'            => $tags,
                                'manufacturer'    => $manufacturer,
                                // Same cleaning as the product row above: the translation copy was stored raw.
                                'description'     => \App\Helpers\HtmlSanitizer::clean($description),
                                'meta_title'      => $meta_title,
                                'meta_keywords'   => $meta_keyword,
                                'schema_markup'   => \App\Helpers\HtmlSanitizer::schemaMarkup($schema_markup) ?? '',
                                'meta_description' => $meta_description,
                            ]);
                        }

                        // Sync tags to tags table and product_tag pivot
                        if (!empty($tags)) {
                            $tagNames = array_filter(array_map('trim', explode(',', (string) $tags)));
                            if (!empty($tagNames)) {
                                $existing = Tag::whereIn('name', $tagNames)->pluck('id', 'name')->toArray();
                                $tagIds = [];
                                foreach ($tagNames as $tagName) {
                                    if ($tagName === '') {
                                        continue;
                                    }
                                    if (isset($existing[$tagName])) {
                                        $tagIds[] = $existing[$tagName];
                                    } else {
                                        $tag = Tag::create(['name' => $tagName]);
                                        $tagIds[] = $tag->id;
                                        $existing[$tagName] = $tag->id;
                                    }
                                }
                                if (!empty($tagIds)) {
                                    $product->tags()->syncWithoutDetaching($tagIds);
                                }
                            }
                        }

                        // Process Other Images
                        if ($other_images != "") {
                            $images = explode(',', $other_images);
                            foreach ($images as $img) {
                                if (!$this->bulkImagePathExists(trim($img))) {
                                    continue;
                                }
                                $productImage = new ProductImages();
                                $productImage->product_id = $product->id;
                                $productImage->product_variant_id = 0;
                                $productImage->image = trim($img);
                                $productImage->save();
                            }
                        }

                        // Variants start at index 26 (26 base columns)
                        $index1 = 26;
                        $total_variants = 0;
                        // Same 6-column layout as validation loop
                        $columnsPerVariant = 6;
                        for ($j = 0; $j < 50; $j++) {
                            if (!empty($emapData[$index1])) {
                                $total_variants++;
                            }
                            $index1 = $index1 + $columnsPerVariant;
                        }

                        // Insert variants (starting at index 26)
                        $index = 26;
                        for ($i = 0; $i < $total_variants; $i++) {
                            // Check if we have enough columns in the row
                            if (!isset($emapData[$index])) {
                                break; // Not enough columns, skip remaining variants
                            }

                            $comboIds = $this->parseAttributeValueIdsCell(trim($emapData[$index] ?? ''));
                            $index++;

                            $variant = new ProductVariant();
                            $variant->product_id = $product->id;
                            $variant->price = isset($emapData[$index]) ? $emapData[$index] : 0;
                            $index++;
                            // Discounted price is optional — store 0 if not filled
                            $discountedRaw = isset($emapData[$index]) && $emapData[$index] !== '' ? $emapData[$index] : null;
                            $variant->discounted_price = ($discountedRaw !== null && is_numeric($discountedRaw)) ? (float) $discountedRaw : 0;
                            $index++;
                            // Strip invisible chars from Variant Status, keep spaces for "sold out"
                            $serveNorm = isset($emapData[$index]) ? strtolower(trim(preg_replace('/[^a-zA-Z0-9 ]/', '', $emapData[$index]))) : '';
                            $serveForMap = ['available' => 1, 'sold out' => 0, '1' => 1, '0' => 0];
                            $variant->status = isset($serveForMap[$serveNorm]) ? $serveForMap[$serveNorm] : 1;
                            $index++;
                            // If stock limit is unlimited, always store 0 for stock regardless of cell value
                            if ($is_unlimited_stock) {
                                $variant->stock = 0;
                            } else {
                                $variant->stock = isset($emapData[$index]) ? $emapData[$index] : 0;
                            }
                            $index++;
                            $variantImagePaths = $this->splitBulkImagePaths(isset($emapData[$index]) ? trim($emapData[$index]) : '');
                            $index++;

                            if ($comboIds === null) {
                                continue; // Already caught by validation pass - defensive only.
                            }
                            $this->applyAttributeValueIdsToVariant($variant, $comboIds);

                            $variant->save();

                            // Without this the Variant Matrix in Edit Product shows the variant as
                            // "Unmapped" - it matches variants to attribute swatches via this pivot,
                            // not attribute_value_id directly (same call the normal Add Product flow makes).
                            $this->syncVariantComboAttributeValues($variant->id, $comboIds);

                            foreach ($variantImagePaths as $variantImagePath) {
                                $productImage = new ProductImages();
                                $productImage->product_id = $product->id;
                                $productImage->product_variant_id = $variant->id;
                                $productImage->image = str_replace(' ', '-', strtolower($variantImagePath));
                                $productImage->save();
                            }
                        }
                    }
                    $count1++;
                }
                // commit transaction
                DB::commit();
                return CommonHelper::responseSuccess('all_products_imported_successfully');
            }
        } catch (\Exception $e) {
            DB::rollBack();
            return CommonHelper::responseException($e);
        }
    }

    public function getProduct(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'product_id' => 'required|integer',
        ]);
        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }

        $product_id = $request->product_id;

        $product = Product::withAllTranslations()
            ->with('seller', 'images', 'variants.images', 'variants.attributeValues.attribute', 'category.catActiveChilds', 'tax', 'madeInCountry', 'brand', 'tags')
            ->where('id', $product_id)
            ->first();

        $sellerId = $this->currentSellerIdOrNull();
        if (!$product || ($sellerId && (int) $product->seller_id !== $sellerId)) {
            return CommonHelper::responseError('product_not_found');
        }

        $productArray = $product->toArray();

        // Keep product-level translations
        $productArray['translations'] = collect($product->getAllActiveLanguageTranslations())
            ->keyBy('language_code')
            ->toArray();

        // Add is_unlimited_stock to each variant
        if (isset($productArray['variants']) && count($productArray['variants'])) {
            foreach ($productArray['variants'] as &$variant) {
                // Copy from product level
                $variant['is_unlimited_stock'] = $productArray['is_unlimited_stock'] ?? 0;
            }
        }

        // `tags` is both a translatable field and a relation, so HasTranslations::toArray() drops it
        // from the top level in optimized (Content-Language) responses. Put the relation back in the
        // same {id, name} shape as GET /seller/products/tags.
        $productArray['tags'] = $product->getRelation('tags')->map(fn($tag) => ['id' => $tag->id, 'name' => $tag->name])->values()->all();

        return CommonHelper::responseWithData($productArray);
    }

    /**
     * Download sample Excel file for bulk upload (template with dropdowns)
     * This is for users to download a blank template to fill in
     */
    public function downloadSampleFileExcel(Request $request)
    {
        // Create new Spreadsheet object
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();

        // Base header fields matching the Excel template structure
        $header = [
            'Product Name',           // index 0
            'Seller_id',              // index 1 (moved here from index 10)
            'Category ID',            // index 2
            'Indicator',              // index 3
            'Manufacturer',           // index 4
            'Made in',                // index 5
            'Is Returnable?',         // index 6
            'Max Return Days',        // index 7 (moved here from index 13, next to Is Returnable)
            'Is cancel-able',         // index 8
            'Till which status',      // index 9
            'Description',            // index 10
            'Main Image',             // index 11
            'Other Images',           // index 12 (moved here from index 26, next to Main Image)
            'Product Status (Is approved?)', // index 13
            'Brand_id',               // index 14
            'tax_id',                 // index 15
            'FSSAI Lic. No.',         // index 16
            'Barcode',                // index 17
            'Tags',                   // index 18
            'Stock Limit Type (Limited/Unlimited)', // index 19
            'Is COD allowed?',        // index 20
            'Total allowed quantity', // index 21
            'SEO Meta Title',         // index 22
            'SEO Meta Keywords',      // index 23
            'Schema Markup',          // index 24
            'Meta Description',       // index 25
        ];

        // Add variant columns (3 variants as per Excel template). No more Type (packet/loose) -
        // a variant is a combo of EXISTING attribute values, given as a comma-separated list of
        // attribute_values.id (e.g. "512,456" for Litters=500 + colors=Black). Use the Variant
        // Combo Generator on this page to pick a category/attributes and get these ids without
        // guessing - typing an id that doesn't exist rejects the row instead of creating one.
        for ($i = 1; $i <= 3; $i++) {
            $header[] = "Attribute Value IDs";
            $header[] = "Price";
            $header[] = "Discounted Price";
            $header[] = "Variant Status";
            $header[] = "Stock";
            $header[] = "Variant Image";
        }

        // Set headers in first row
        $colIndex = 1;
        foreach ($header as $headerValue) {
            $colLetter = Coordinate::stringFromColumnIndex($colIndex);
            $sheet->setCellValue($colLetter . '1', $headerValue);
            $colIndex++;
        }

        // Style header row
        $sheet->getStyle('A1:' . Coordinate::stringFromColumnIndex(count($header)) . '1')
            ->getFont()->setBold(true);
        $sheet->getRowDimension(1)->setRowHeight(20);

        // Add one example row matching the new column order
        $exampleRow = [
            'Patanjali Biscuits',               // Product Name [0]
            1,                                   // Seller_id [1]
            30,                                  // Category ID [2]
            'Veg',                               // Indicator (Empty, Veg, or Non-veg) [3]
            'Patanjali',                         // Manufacturer [4]
            '1',                                 // Made in (Country ID) [5]
            'No',                                // Is Returnable? (No or Yes) [6]
            2,                                   // Max Return Days [7]
            'Yes',                               // Is cancel-able (No or Yes) [8]
            'Received',                          // Till which status [9]
            'Made with Pure Wheat Flour',        // Description [10]
            'upload/images/slider_(12).jpg',     // Main Image [11]
            'upload/images/other_1.jpg,upload/images/other_2.jpg', // Other Images [12]
            'Yes',                               // Product Status / Is_approved? (No or Yes) [13]
            0,                                   // Brand_id [14]
            0,                                   // tax_id [15]
            '12345678901234',                    // FSSAI Lic. No. [16]
            'B123C456',                          // Barcode [17]
            'biscuit,snack',                     // Tags [18]
            'Unlimited',                         // Stock Limit Type (Limited/Unlimited) [19]
            'Yes',                               // Is COD allowed? [20]
            '5',                                 // Total allowed quantity [21]
            'Delicious Patanjali Biscuits',      // SEO Meta Title [22]
            'biscuits, patanjali, wheat',        // SEO Meta Keywords [23]
            '{}',                                // Schema Markup [24]
            'Buy healthy Patanjali biscuits online.', // Meta Description [25]
            // Variant 1 - replace with real attribute_values.id from the Variant Combo Generator below
            '1', // Attribute Value IDs (comma-separated, e.g. "512,456" for a 2-attribute combo)
            100, // Price
            91, // Discounted Price
            'Available', // Serve For (will show as Available or Sold Out)
            10, // Stock
            '', // Variant Image (optional - leave blank to reuse Main Image)
            // Variant 2
            '2', // Attribute Value IDs
            200, // Price
            92, // Discounted Price
            'Available', // Serve For (will show as Available or Sold Out)
            10, // Stock
            '', // Variant Image (optional)
            // Variant 3
            '3', // Attribute Value IDs
            300, // Price
            93, // Discounted Price
            'Available', // Serve For (will show as Available or Sold Out)
            13, // Stock
            '', // Variant Image (optional)
        ];

        $rowIndex = 2;
        $colIndex = 1;
        foreach ($exampleRow as $cellValue) {
            $colLetter = Coordinate::stringFromColumnIndex($colIndex);
            $sheet->setCellValue($colLetter . $rowIndex, $cellValue);
            $colIndex++;
        }


        $this->addDropdownValidation($sheet, 'D', 'D', "Empty,Veg,Non-veg", 1000);          // Indicator
        $this->addDropdownValidation($sheet, 'G', 'G', "No,Yes", 1000);                      // Is Returnable?
        $this->addDropdownValidation($sheet, 'I', 'I', "No,Yes", 1000);                      // Is cancel-able
        $this->addDropdownValidation($sheet, 'J', 'J', "Payment Pending,Received,Processed,Shipped,Out for Delivery", 1000); // Till which status
        $this->addDropdownValidation($sheet, 'N', 'N', "No,Yes", 1000);                      // Product Status (Is approved?)
        $this->addDropdownValidation($sheet, 'T', 'T', "Limited,Unlimited", 1000);           // Stock Limit Type
        $this->addDropdownValidation($sheet, 'U', 'U', "No,Yes", 1000);                      // Is COD Allowed

        // Compute variant dropdown columns dynamically based on new base header count
        // Base columns: 26 (Active Status removed; Seller_id, Max Return Days, Other Images reordered)
        // Each variant block has 6 columns: Attribute Value IDs, Price, Discounted Price,
        // Variant Status, Stock, Variant Image (optional)
        $baseHeaderCount = 26; // number of non-variant columns (1-based: columns A..Z)
        $columnsPerVariant = 6;

        // Variant Status (Serve For) columns for 3 variants (offset 3 inside each block)
        $serveForCols = [];
        for ($i = 0; $i < 3; $i++) {
            $serveForCols[] = $baseHeaderCount + 1 + 3 + ($i * $columnsPerVariant);
        }
        foreach ($serveForCols as $colIndex) {
            $colLetter = Coordinate::stringFromColumnIndex($colIndex);
            $this->addDropdownValidation($sheet, $colLetter, $colLetter, "Available,Sold Out", 1000);
        }

        // Auto-size columns, but constrain long text columns
        $lastColumnIndex = count($header);
        for ($col = 1; $col <= $lastColumnIndex; $col++) {
            $colLetter = Coordinate::stringFromColumnIndex($col);

            // Constrain specific columns that can be very long
            // Description is now at column K (index 11, 1-based); Schema Markup at Y; Meta Description at Z
            if ($colLetter == 'K') { // Description
                $sheet->getColumnDimension($colLetter)->setAutoSize(false);
                $sheet->getColumnDimension($colLetter)->setWidth(50);
                $sheet->getStyle($colLetter . '1:' . $colLetter . $sheet->getHighestRow())
                    ->getAlignment()->setWrapText(true);
            } elseif ($colLetter == 'Y' || $colLetter == 'Z') { // Schema Markup, Meta Description
                $sheet->getColumnDimension($colLetter)->setAutoSize(false);
                $sheet->getColumnDimension($colLetter)->setWidth(40);
                $sheet->getStyle($colLetter . '1:' . $colLetter . $sheet->getHighestRow())
                    ->getAlignment()->setWrapText(true);
            } else {
                $sheet->getColumnDimension($colLetter)->setAutoSize(true);
            }
        }

        // Create Excel writer and save to temporary file
        $writer = new Xlsx($spreadsheet);
        $filename = "products_sample.xlsx";

        // Save to a temporary file first, then return as download response
        $tempFile = tempnam(sys_get_temp_dir(), 'products_sample_');
        $writer->save($tempFile);

        // Return the file as a download response
        return response()->download($tempFile, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    /**
     * Download existing products data for bulk update
     * This downloads all existing products with their data
     */
    public function downloadProductDataExcel(Request $request)
    {
        // Get products data
        $products = Product::with(['variants.attributeValues', 'images'])->get();
        if (auth()->user()->role_id == Role::$roleSeller) {
            $products = Product::with(['variants.attributeValues', 'images'])->where('seller_id', auth()->user()->seller->id)->get();
        }

        // Create new Spreadsheet object
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();

        // Base header fields — same column order as downloadSampleFileExcel, plus ID as first column
        // Note: Active Status removed; Seller_id next to Product Name; Max Return Days next to
        //       Is Returnable; Other Images next to Main Image; Measurement Unit ID removed from variants
        $header = [
            'ID',                                   // A  (1)
            'Product Name',                         // B  (2)
            'Seller_id',                            // C  (3)
            'Category ID',                          // D  (4)
            'Indicator',                            // E  (5)  → dropdown
            'Manufacturer',                         // F  (6)
            'Made in',                              // G  (7)
            'Is Returnable?',                       // H  (8)  → dropdown
            'Max Return Days',                      // I  (9)
            'Is cancel-able',                       // J  (10) → dropdown
            'Till which status',                    // K  (11) → dropdown
            'Description',                          // L  (12)
            'Main Image',                           // M  (13)
            'Other Images',                         // N  (14)
            'Product Status (Is approved?)',        // O  (15) → dropdown
            'Brand_id',                             // P  (16)
            'tax_id',                               // Q  (17)
            'FSSAI Lic. No.',                       // R  (18)
            'Barcode',                              // S  (19)
            'Tags',                                 // T  (20)
            'Stock Limit Type (Limited/Unlimited)', // U  (21) → dropdown
            'Is COD allowed?',                      // V  (22) → dropdown
            'Total allowed quantity',               // W  (23)
            'SEO Meta Title',                       // X  (24)
            'SEO Meta Keywords',                    // Y  (25)
            'Schema Markup',                        // Z  (26)
            'Meta Description',                     // AA (27)
        ];

        // Determine the maximum number of variants across all products
        $maxVariants = $products->map(function ($product) {
            return $product->variants->count();
        })->max();

        // Generate dynamic headers for variants (7 cols each — no more Type/packet-loose column;
        // a variant is a combo of EXISTING attribute values, comma-separated attribute_values.id)
        // AB onwards: Product Variant ID, Attribute Value IDs, Price, Discounted Price,
        //             Variant Status, Stock, Variant Image
        for ($i = 1; $i <= $maxVariants; $i++) {
            $header[] = "Product Variant ID $i";
            $header[] = "Attribute Value IDs $i";
            $header[] = "Price $i";
            $header[] = "Discounted Price $i";
            $header[] = "Variant Status $i";
            $header[] = "Stock $i";
            $header[] = "Variant Image $i";
        }

        // Set headers in first row
        $colIndex = 1;
        foreach ($header as $headerValue) {
            $colLetter = Coordinate::stringFromColumnIndex($colIndex);
            $sheet->setCellValue($colLetter . '1', $headerValue);
            $colIndex++;
        }

        // Style header row
        $lastColLetter = Coordinate::stringFromColumnIndex(count($header));
        $sheet->getStyle('A1:' . $lastColLetter . '1')
            ->getFont()->setBold(true);
        $sheet->getRowDimension(1)->setRowHeight(20);

        // Generate rows for each product
        $rowIndex = 2;
        foreach ($products as $product) {
            $description = str_replace(["\r", "\n"], ' ', $product->description);

            $colIndex = 1;
            // Base product fields
            $indicatorLabel = '';
            switch ((int) $product->indicator) {
                case 0:
                    $indicatorLabel = 'Empty';
                    break;
                case 1:
                    $indicatorLabel = 'Veg';
                    break;
                case 2:
                    $indicatorLabel = 'Non-veg';
                    break;
                default:
                    $indicatorLabel = $product->indicator;
            }
            // Is Returnable: 0=No, 1=Yes
            $returnLabel = ((int) $product->return_status == 1) ? 'Yes' : 'No';
            // Is cancel-able: 0=No, 1=Yes
            $cancelLabel = ((int) $product->cancelable_status == 1) ? 'Yes' : 'No';
            // Till which status: 1=Payment Pending, 2=Received, 3=Processed, 4=Shipped, 5=Out for Delivery
            $tillStatusLabels = [
                1 => 'Payment Pending',
                2 => 'Received',
                3 => 'Processed',
                4 => 'Shipped',
                5 => 'Out for Delivery'
            ];
            $tillStatusLabel = isset($tillStatusLabels[(int) $product->till_status]) ? $tillStatusLabels[(int) $product->till_status] : $product->till_status;
            // Is_approved: 0=No, 1=Yes
            $approvedLabel = ((int) $product->is_approved == 1) ? 'Yes' : 'No';

            // Stock limit as "Unlimited"/"Limited" to match the dropdown values in the sheet
            $isUnlimitedStock = ((int) $product->is_unlimited_stock == 1) ? 'Unlimited' : 'Limited';
            $isCodAllowed     = ((int) $product->cod_allowed == 1) ? 'Yes' : 'No';
            $otherImages      = $product->images->pluck('image')->implode(',');

            // Row data follows the same column order as the header above
            $rowData = [
                $product->id,                        // A  ID
                $product->name,                      // B  Product Name
                $product->seller_id,                 // C  Seller_id
                $product->category_id,               // D  Category ID
                $indicatorLabel,                     // E  Indicator
                $product->manufacturer,              // F  Manufacturer
                $product->made_in,                   // G  Made in
                $returnLabel,                        // H  Is Returnable?
                $product->return_days,               // I  Max Return Days
                $cancelLabel,                        // J  Is cancel-able
                $tillStatusLabel,                    // K  Till which status
                $description,                        // L  Description
                $product->image,                     // M  Main Image
                $otherImages,                        // N  Other Images
                $approvedLabel,                      // O  Product Status (Is approved?)
                $product->brand_id,                  // P  Brand_id
                $product->tax_id,                    // Q  tax_id
                $product->fssai_lic_no,              // R  FSSAI Lic. No.
                $product->barcode,                   // S  Barcode
                $product->tags,                      // T  Tags
                $isUnlimitedStock,                   // U  Stock Limit Type (Limited/Unlimited)
                $isCodAllowed,                       // V  Is COD allowed?
                $product->total_allowed_quantity,    // W  Total allowed quantity
                $product->meta_title,                // X  SEO Meta Title
                $product->meta_keyword,              // Y  SEO Meta Keywords
                $product->schema_markup,             // Z  Schema Markup
                $product->meta_description,          // AA Meta Description
                // NOTE: Active Status column removed
            ];

            foreach ($rowData as $cellValue) {
                $colLetter = Coordinate::stringFromColumnIndex($colIndex);
                $sheet->setCellValue($colLetter . $rowIndex, $cellValue);
                $colIndex++;
            }

            // Add variant data to the row (7 cols per variant: no Type/packet-loose column)
            foreach ($product->variants as $variant) {
                $serveForLabel = ((int) $variant->status == 1) ? 'Available' : 'Sold Out';
                $variantImages = $product->images->where('product_variant_id', $variant->id)->pluck('image')->implode(',');
                // Primary id first, so re-importing this exact cell resolves back to the same
                // measurement/stock_unit_id mirror via applyAttributeValueIdsToVariant().
                $comboIds = collect([$variant->attribute_value_id])
                    ->merge($variant->attributeValues->pluck('id'))
                    ->filter()
                    ->unique()
                    ->implode(',');

                $variantCells = [
                    $variant->id,               // Product Variant ID
                    $comboIds,                  // Attribute Value IDs, comma-separated
                    $variant->price,            // Price
                    $variant->discounted_price, // Discounted Price
                    $serveForLabel,             // Variant Status
                    $variant->stock,            // Stock
                    $variantImages,             // Variant Image(s), comma-separated
                ];

                foreach ($variantCells as $cellValue) {
                    $colLetter = Coordinate::stringFromColumnIndex($colIndex);
                    $sheet->setCellValue($colLetter . $rowIndex, $cellValue);
                    $colIndex++;
                }
            }

            // Pad remaining variant columns with empty cells so all rows have the same width
            $remainingColumns = ($maxVariants - $product->variants->count()) * 7;
            for ($i = 0; $i < $remainingColumns; $i++) {
                $colLetter = Coordinate::stringFromColumnIndex($colIndex);
                $sheet->setCellValue($colLetter . $rowIndex, '');
                $colIndex++;
            }

            $rowIndex++;
        }

        // Dropdown validations matching the new column layout:
        // E(5)=Indicator, H(8)=Is Returnable?, J(10)=Is cancel-able, K(11)=Till which status,
        // O(15)=Product Status, U(21)=Stock Limit Type, V(22)=Is COD allowed?
        $this->addDropdownValidation($sheet, 'E', 'E', "Empty,Veg,Non-veg", 1000);
        $this->addDropdownValidation($sheet, 'H', 'H', "No,Yes", 1000);
        $this->addDropdownValidation($sheet, 'J', 'J', "No,Yes", 1000);
        $this->addDropdownValidation($sheet, 'K', 'K', "Payment Pending,Received,Processed,Shipped,Out for Delivery", 1000);
        $this->addDropdownValidation($sheet, 'O', 'O', "No,Yes", 1000);
        $this->addDropdownValidation($sheet, 'U', 'U', "Limited,Unlimited", 1000);
        $this->addDropdownValidation($sheet, 'V', 'V', "No,Yes", 1000);

        // Variant dropdown columns (base = 27 cols including ID; 7 cols per variant, no Type)
        // Variant 1 starts at col 28; Variant Status is offset +5 = col 32
        $baseHeaderCount = 27;
        $columnsPerVariant = 7;

        $serveForColStart = $baseHeaderCount + 5; // Variant Status is 5th col of each variant block

        for ($i = 0; $i < $maxVariants; $i++) {
            $serveForColLetter = Coordinate::stringFromColumnIndex($serveForColStart + ($i * $columnsPerVariant));
            $this->addDropdownValidation($sheet, $serveForColLetter, $serveForColLetter, "Available,Sold Out", 1000);
        }

        // Auto-size columns, but constrain long text columns
        $lastColumnIndex = count($header);
        for ($col = 1; $col <= $lastColumnIndex; $col++) {
            $colLetter = Coordinate::stringFromColumnIndex($col);

            // Constrain specific columns that can be very long
            // Description is now at L(12); Schema Markup at Z(26); Meta Description at AA(27)
            if ($colLetter == 'L') { // Description
                $sheet->getColumnDimension($colLetter)->setAutoSize(false);
                $sheet->getColumnDimension($colLetter)->setWidth(50);
                $sheet->getStyle($colLetter . '1:' . $colLetter . $sheet->getHighestRow())
                    ->getAlignment()->setWrapText(true);
            } elseif ($colLetter == 'Z' || $colLetter == 'AA') { // Schema Markup, Meta Description
                $sheet->getColumnDimension($colLetter)->setAutoSize(false);
                $sheet->getColumnDimension($colLetter)->setWidth(40);
                $sheet->getStyle($colLetter . '1:' . $colLetter . $sheet->getHighestRow())
                    ->getAlignment()->setWrapText(true);
            } else {
                $sheet->getColumnDimension($colLetter)->setAutoSize(true);
            }
        }

        // Create Excel writer and save to temporary file
        $writer = new Xlsx($spreadsheet);
        $filename = "products_sample.xlsx";

        // Save to a temporary file first, then return as download response
        $tempFile = tempnam(sys_get_temp_dir(), 'products_');
        $writer->save($tempFile);

        // Return the file as a download response
        return response()->download($tempFile, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    private function addDropdownValidation($sheet, $colStart, $colEnd, $formulaList, $maxRow = 1000)
    {
        // Convert comma-separated values to Excel formula format: "value1","value2","value3"
        $values = explode(',', $formulaList);
        $formula = '"' . implode('","', $values) . '"';

        // Apply validation to all rows from row 2 to maxRow (skip header row 1)
        // This ensures dropdowns work even when users add new rows
        for ($row = 2; $row <= $maxRow; $row++) {
            // Handle single column or column range
            if ($colStart == $colEnd) {
                // Single column - apply validation directly to each cell
                $cell = $sheet->getCell($colStart . $row);
                $validation = $cell->getDataValidation();
                $validation->setType(DataValidation::TYPE_LIST);
                $validation->setErrorStyle(DataValidation::STYLE_STOP);
                $validation->setAllowBlank(true);
                $validation->setShowInputMessage(true);
                $validation->setShowErrorMessage(true);
                $validation->setShowDropDown(true);
                $validation->setFormula1($formula);
            } else {
                // Column range - apply to each column in the range
                $startColIndex = Coordinate::columnIndexFromString($colStart);
                $endColIndex = Coordinate::columnIndexFromString($colEnd);

                for ($col = $startColIndex; $col <= $endColIndex; $col++) {
                    $colLetter = Coordinate::stringFromColumnIndex($col);
                    $cell = $sheet->getCell($colLetter . $row);
                    $validation = $cell->getDataValidation();
                    $validation->setType(DataValidation::TYPE_LIST);
                    $validation->setErrorStyle(DataValidation::STYLE_STOP);
                    $validation->setAllowBlank(true);
                    $validation->setShowInputMessage(true);
                    $validation->setShowErrorMessage(true);
                    $validation->setShowDropDown(true);
                    $validation->setFormula1($formula);
                }
            }
        }
    }
    public function bulkUpdate(Request $request)
    {
        try {
            DB::beginTransaction();

            $validator = Validator::make($request->all(), [
                'file' => 'required|file|mimes:xlsx,xls|max:' . self::IMPORT_MAX_KB
            ]);
            if ($validator->fails()) {
                DB::rollBack();
                return CommonHelper::responseError($validator->errors()->first());
            }

            $filename = $_FILES["file"]["tmp_name"];
            $fileExtension = strtolower(pathinfo($_FILES["file"]["name"], PATHINFO_EXTENSION));

            // Validate file extension (only Excel files allowed)
            if ($fileExtension != 'xlsx' && $fileExtension != 'xls') {
                DB::rollBack();
                return CommonHelper::responseError('only_excel_files_xlsx_xls_are_allowed');
            }

            if ($_FILES["file"]["size"] > 0) {
                // Read data from Excel file
                $dataRows = [];
                if ($fileExtension == 'xlsx' || $fileExtension == 'xls') {
                    // Read Excel file
                    if ($limitError = $this->importSizeError($filename)) {
                        DB::rollBack();
                        return CommonHelper::responseError($limitError);
                    }
                    $spreadsheet = IOFactory::load($filename);
                    $sheet = $spreadsheet->getActiveSheet();
                    $highestRow = $sheet->getHighestRow();
                    $highestColumnIndex = $sheet->getHighestColumn();
                    $highestColumnNum = Coordinate::columnIndexFromString($highestColumnIndex);

                    // Read header row (row 1)
                    $headerRow = [];
                    for ($colIndex = 1; $colIndex <= $highestColumnNum; $colIndex++) {
                        $colLetter = Coordinate::stringFromColumnIndex($colIndex);
                        $cellValue = $sheet->getCell($colLetter . 1)->getValue();
                        $headerRow[] = $cellValue !== null ? (string) $cellValue : '';
                    }
                    $expectedColumnCount = count($headerRow);
                    $dataRows[] = $headerRow;

                    // Read data rows
                    // Note: Only read rows that actually have data (at least Product ID should be filled)
                    for ($row = 2; $row <= $highestRow; $row++) {
                        $rowData = [];
                        for ($colIndex = 1; $colIndex <= $expectedColumnCount; $colIndex++) {
                            $colLetter = Coordinate::stringFromColumnIndex($colIndex);
                            $cellValue = $sheet->getCell($colLetter . $row)->getValue();
                            $rowData[] = $cellValue !== null ? (string) $cellValue : '';
                        }
                        // Ensure row has same number of columns as header
                        while (count($rowData) < $expectedColumnCount) {
                            $rowData[] = '';
                        }

                        // Skip empty rows - check if ID (first column) is empty
                        if (!empty(trim($rowData[0]))) {
                            $dataRows[] = $rowData;
                        } else {
                            // If we encounter an empty row, stop reading further rows
                            break;
                        }
                    }
                } else {
                    return CommonHelper::responseError('only_excel_files_xlsx_xls_are_allowed');
                }

                // Get headers from the first row
                $headers = array_shift($dataRows);

                // Fetch countries for name-to-ID lookup
                $countriesMap = Country::all()->pluck('id', 'name')->mapWithKeys(function ($id, $name) {
                    return [strtolower(trim($name)) => $id];
                })->toArray();

                // ── VALIDATION PASS ────────────────────────────────────────────────────────
                // Validate all rows first before doing any DB writes (same approach as bulkUpload)
                $updateErrors = [];
                $rowNum = 2; // Excel row number (row 1 = header)
                foreach ($dataRows as $row) {
                    $rowNum++;
                    if (count($headers) !== count($row)) {
                        continue;
                    }
                    $rd = array_combine($headers, $row);
                    if (empty($rd['ID'])) {
                        continue;
                    }
                    $rowErrs = [];

                    // --- Validate Product ID existence and ownership ---
                    $productId = (int) ($rd['ID'] ?? 0);
                    $dbProduct = Product::find($productId);
                    if (!$dbProduct) {
                        $rowErrs[] = 'Product ID ' . $productId . ' does not exist';
                    } else {
                        if (auth()->user()->role_id == Role::$roleSeller && $dbProduct->seller_id != auth()->user()->seller->id) {
                            $rowErrs[] = 'Product ID ' . $productId . ' does not belong to you';
                        }
                    }

                    // --- Required: Product Name ---
                    if (empty(trim($rd['Product Name'] ?? ''))) {
                        $rowErrs[] = 'Product Name is required';
                    } else {
                        // Must be unique, but allow keeping the same name for THIS product
                        $nameExists = Product::where('name', trim($rd['Product Name']))->where('id', '!=', $productId)->exists();
                        if ($nameExists) {
                            $rowErrs[] = 'Product Name "' . trim($rd['Product Name']) . '" already belongs to another product';
                        }
                    }

                    // --- Required: Seller ID (must be numeric, must exist) ---
                    $rdSellerId = trim($rd['Seller_id'] ?? '');
                    $rdCategoryId = trim($rd['Category ID'] ?? '');
                    if (empty($rdSellerId) || !is_numeric($rdSellerId)) {
                        $rowErrs[] = 'Seller ID is required and must be a valid number';
                    } else {
                        if (auth()->user()->role_id == Role::$roleSeller && $rdSellerId != auth()->user()->seller->id) {
                            $rowErrs[] = 'Seller ID in the file (' . $rdSellerId . ') does not match your Seller ID (' . auth()->user()->seller->id . ').';
                        } else {
                            // Check seller exists and that category belongs to the seller
                            $rdSeller = Seller::select('id', 'module_id', 'name', 'categories', 'category_access', 'require_products_approval')
                                ->where('id', (int) $rdSellerId)->first();
                            if (empty($rdSeller)) {
                                $rowErrs[] = 'Seller does not exist (check Seller_id)';
                            } elseif (!empty($rdCategoryId) && is_numeric($rdCategoryId)) {
                                // Seller::allowedCategoryIds(): 'all' = every active category of the module, 'selected' = list + sub-categories.
                                $rdCatId = (int) $rdCategoryId;
                                $isCatValid = in_array($rdCatId, $rdSeller->allowedCategoryIds(), true);

                                if (!$isCatValid) {
                                    $rowErrs[] = 'Category ID "' . $rdCategoryId . '" is not assigned to this seller (category or its parent must be assigned to the seller)';
                                }
                            }
                        }
                    }

                    // --- Required: Category ID ---
                    if (empty($rdCategoryId) || !is_numeric($rdCategoryId)) {
                        $rowErrs[] = 'Category ID is required and must be a valid number';
                    }

                    // --- Required: Description ---
                    if (empty(trim($rd['Description'] ?? ''))) {
                        $rowErrs[] = 'Description is required';
                    }

                    // --- Main Image - required UNLESS every variant already has its own Variant Image ---
                    if (empty(trim($rd['Main Image'] ?? '')) && !$this->rowVariantsAllHaveImagesAssoc($rd)) {
                        $rowErrs[] = 'Main Image is required (or give every variant its own Variant Image)';
                    }

                    // --- Is Returnable ---
                    $retNorm = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $rd['Is Returnable?'] ?? ''));
                    if ($retNorm !== '' && !in_array($retNorm, ['0', '1', 'no', 'yes'])) {
                        $rowErrs[] = 'Is Returnable must be 0/1 or No/Yes (got: "' . trim($rd['Is Returnable?']) . '")';
                    }

                    // --- Is cancel-able & Till which status ---
                    $cancelNorm = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $rd['Is cancel-able'] ?? ''));
                    if ($cancelNorm !== '' && !in_array($cancelNorm, ['0', '1', 'no', 'yes'])) {
                        $rowErrs[] = 'Is cancel-able must be 0/1 or No/Yes (got: "' . trim($rd['Is cancel-able']) . '")';
                    }
                    if (in_array($cancelNorm, ['1', 'yes'])) {
                        $tillNorm = strtolower(trim(preg_replace('/[^a-zA-Z0-9 ]/', '', $rd['Till which status'] ?? '')));
                        $validTill = ['1', '2', '3', '4', '5', 'payment pending', 'received', 'processed', 'shipped', 'out for delivery'];
                        if (empty($tillNorm) || !in_array($tillNorm, $validTill)) {
                            $rowErrs[] = 'Till which status is empty or invalid (must be: Payment Pending, Received, Processed, Shipped, or Out for Delivery) (got: "' . trim($rd['Till which status'] ?? '') . '")';
                        }
                    }

                    // --- Product Status (Is approved?) ---
                    $appNorm = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $rd['Product Status (Is approved?)'] ?? ''));
                    if ($appNorm !== '' && !in_array($appNorm, ['0', '1', 'no', 'yes'])) {
                        $rowErrs[] = 'Product Status must be 0/1 or No/Yes (got: "' . trim($rd['Product Status (Is approved?)'] ?? '') . '")';
                    }

                    // --- Stock Limit Type ---
                    $stockNorm = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $rd['Stock Limit Type (Limited/Unlimited)'] ?? ''));
                    $rowIsUnlimited = in_array($stockNorm, ['unlimited', 'yes', '1']);

                    // --- Variant validations ---
                    // No more Type (packet/loose) column - a variant is an attribute value combo,
                    // given as a comma-separated list of EXISTING attribute_values.id.
                    foreach ($this->splitBulkImagePaths((string) ($rd['Other Images'] ?? '')) as $otherImgPath) {
                        if (!$this->bulkImagePathExists($otherImgPath)) {
                            $rowErrs[] = 'Other image file not found: ' . $otherImgPath;
                        }
                    }
                    $vIdx = 1;
                    while (!empty($rd["Product Variant ID {$vIdx}"])) {
                        // Attribute Value IDs must all resolve to existing attribute values
                        if ($this->parseAttributeValueIdsCell((string) ($rd["Attribute Value IDs {$vIdx}"] ?? '')) === null) {
                            $rowErrs[] = "Variant {$vIdx}: Attribute Value IDs is empty or contains an id that does not exist";
                        }

                        // The variant must be one of this product's own (else updateOrCreate moves it here).
                        $vOwner = ProductVariant::where('id', (int) $rd["Product Variant ID {$vIdx}"])->value('product_id');
                        if ($vOwner !== null && (int) $vOwner !== $productId) {
                            $rowErrs[] = "Variant {$vIdx}: Product Variant ID " . (int) $rd["Product Variant ID {$vIdx}"] . " belongs to another product";
                        }

                        // Price required
                        $pVal = $rd["Price {$vIdx}"] ?? '';
                        if ($pVal === '' || !is_numeric($pVal) || (float) $pVal < 0 || (float) $pVal > 99999999.99) {
                            $rowErrs[] = "Variant {$vIdx}: Price is empty or invalid";
                        }

                        // Discounted Price optional — if filled must be numeric and < price
                        $dpVal = $rd["Discounted Price {$vIdx}"] ?? '';
                        if ($dpVal !== '') {
                            if (!is_numeric($dpVal)) {
                                $rowErrs[] = "Variant {$vIdx}: Discounted Price must be a number";
                            } elseif (is_numeric($pVal) && (float) $dpVal >= (float) $pVal) {
                                $rowErrs[] = "Variant {$vIdx}: Discounted Price ({$dpVal}) must be less than Price ({$pVal})";
                            }
                        }

                        // Variant Status
                        $vsNorm = strtolower(trim(preg_replace('/[^a-zA-Z0-9 ]/', '', $rd["Variant Status {$vIdx}"] ?? '')));
                        if (empty($vsNorm) || !in_array($vsNorm, ['0', '1', 'available', 'sold out'])) {
                            $rowErrs[] = "Variant {$vIdx}: Variant Status is empty or invalid (must be Available or Sold Out) (got: \"" . trim($rd["Variant Status {$vIdx}"] ?? '') . '")';
                        }

                        // Stock required only when not unlimited
                        if (!$rowIsUnlimited) {
                            $stVal = $rd["Stock {$vIdx}"] ?? '';
                            if ($stVal === '' || !is_numeric($stVal) || (float) $stVal < 0 || (float) $stVal > 999999999) {
                                $rowErrs[] = "Variant {$vIdx}: Stock is empty or invalid";
                            }
                        }

                        // Variant Image (optional, comma-separated for multiple)
                        $viVal = trim($rd["Variant Image {$vIdx}"] ?? '');
                        foreach ($this->splitBulkImagePaths($viVal) as $viPath) {
                            if (!$this->bulkImagePathExists($viPath)) {
                                $rowErrs[] = "Variant {$vIdx}: Image file not found: {$viPath}";
                            }
                        }

                        $vIdx++;
                    }

                    if (!empty($rowErrs)) {
                        $updateErrors[] = ['row' => $rowNum, 'errors' => $rowErrs];
                    }
                }

                // Return all validation errors at once before touching the DB
                if (!empty($updateErrors)) {
                    DB::rollBack();
                    return CommonHelper::responseErrorWithData('validation_failed_for_some_rows', $updateErrors);
                }

                // ── PROCESSING LOOP ─────────────────────────────────────────────────────────
                foreach ($dataRows as $row) {
                    if (count($headers) !== count($row)) {
                        continue;
                    }
                    $rowData = array_combine($headers, $row);

                    // Skip if ID is empty
                    if (empty($rowData['ID'])) {
                        continue;
                    }

                    // Indicator — strip invisible chars; "Empty"→0, "Veg"→1, "Non-veg"→2; default 0
                    $indicatorRaw = strtolower(preg_replace('/[^a-zA-Z0-9 ]/', '', $rowData['Indicator'] ?? ''));
                    $indicatorMap = ['empty' => 0, 'veg' => 1, 'nonveg' => 2, 'non veg' => 2, '0' => 0, '1' => 1, '2' => 2];
                    $indicator = isset($indicatorMap[trim($indicatorRaw)]) ? $indicatorMap[trim($indicatorRaw)] : 0;

                    // Is Returnable — strip invisible chars
                    $returnRaw = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $rowData['Is Returnable?'] ?? ''));
                    $returnMap = ['no' => 0, 'yes' => 1, '0' => 0, '1' => 1];
                    $return_status = isset($returnMap[$returnRaw]) ? $returnMap[$returnRaw] : 0;

                    // Is cancel-able — strip invisible chars
                    $cancelRaw = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $rowData['Is cancel-able'] ?? ''));
                    $cancelMap = ['no' => 0, 'yes' => 1, '0' => 0, '1' => 1];
                    $cancel_status = isset($cancelMap[$cancelRaw]) ? $cancelMap[$cancelRaw] : 0;

                    // Till which status — keep spaces for multi-word values
                    $tillRaw = strtolower(trim(preg_replace('/[^a-zA-Z0-9 ]/', '', $rowData['Till which status'] ?? '')));
                    $tillStatusMap = [
                        'payment pending' => 1,
                        'received' => 2,
                        'processed' => 3,
                        'shipped' => 4,
                        'out for delivery' => 5,
                        '1' => 1,
                        '2' => 2,
                        '3' => 3,
                        '4' => 4,
                        '5' => 5,
                    ];
                    $till_status = isset($tillStatusMap[$tillRaw]) ? $tillStatusMap[$tillRaw] : $tillRaw;

                    // Product Status (Is approved?) — strip invisible chars
                    $approvedRaw = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $rowData['Product Status (Is approved?)'] ?? ''));
                    $approvedMap = ['no' => 0, 'yes' => 1, '0' => 0, '1' => 1];
                    $is_approved = isset($approvedMap[$approvedRaw]) ? $approvedMap[$approvedRaw] : 0;

                    // Made in — country name to ID lookup
                    $madeInValue = $rowData['Made in'] ?? '';
                    $made_in = isset($countriesMap[strtolower(trim($madeInValue))]) ? $countriesMap[strtolower(trim($madeInValue))] : $madeInValue;

                    // Active Status removed — default to 1 (active)
                    $status = 1;

                    // Stock Limit Type — strip invisible chars
                    $unlimitedStockValue = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $rowData['Stock Limit Type (Limited/Unlimited)'] ?? 'limited'));
                    $is_unlimited_stock = in_array($unlimitedStockValue, ['unlimited', 'yes', '1']) ? 1 : 0;

                    // Is COD allowed — strip invisible chars
                    $codRaw = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $rowData['Is COD allowed?'] ?? 'yes'));
                    $cod_allowed = ($codRaw === 'no' || $codRaw === '0') ? 0 : 1;

                    $other_images = isset($rowData['Other Images']) ? $rowData['Other Images'] : '';

                    // Main Image can be left blank when every variant carries its own Variant
                    // Image (validation above already guarantees one or the other). Left as '' -
                    // the admin panel treats an empty product image as the signal that this
                    // product uses variant-wise images (EditProduct.vue), and listings/search
                    // already fall back to a variant's own image when the product has none.
                    $mainImage = trim($rowData['Main Image'] ?? '');
                    // Same check as bulk upload: only a picture path in the product / media folders, else a later
                    // delete of this product would remove a file that belongs to somebody else.
                    if ($mainImage !== '' && !$this->bulkImagePathExists($mainImage)) {
                        $mainImage = (string) (Product::where('id', $rowData['ID'])->value('image') ?? '');
                    }

                    // Seller and seller staff cannot approve products through the sheet: an existing product keeps its
                    // stored value, a new one follows the seller's own approval setting.
                    if (auth()->user()->role_id == Role::$roleSeller || $this->currentSellerIdOrNull()) {
                        $existingApproval = Product::where('id', $rowData['ID'])->value('is_approved');
                        if ($existingApproval !== null) {
                            $is_approved = (int) $existingApproval;
                        } else {
                            $rowSellerId = $this->currentSellerIdOrNull() ?: (int) ($rowData['Seller_id'] ?? 0);
                            $is_approved = Seller::where('id', $rowSellerId)->value('require_products_approval') == 0 ? 1 : 0;
                        }
                    }

                    // EM-139: another seller's brand / tax in the sheet is not applied; the stored value stays (0 for a new row).
                    $sheetBrandId = $rowData['Brand_id'] ?? 0;
                    $sheetTaxId = $rowData['tax_id'] ?? 0;
                    if (!$this->brandOrTaxAllowed('brands', $sheetBrandId)) {
                        $sheetBrandId = Product::where('id', $rowData['ID'])->value('brand_id') ?? 0;
                    }
                    if (!$this->brandOrTaxAllowed('taxes', $sheetTaxId)) {
                        $sheetTaxId = Product::where('id', $rowData['ID'])->value('tax_id') ?? 0;
                    }

                    // Update product data
                    $product = Product::updateOrCreate(
                        ['id' => $rowData['ID']],
                        [
                            'name' => $rowData['Product Name'],
                            'category_id' => $rowData['Category ID'],
                            'indicator' => (\App\Models\Product::getCurrentModuleId() == 2) ? 0 : $indicator,
                            'manufacturer' => $rowData['Manufacturer'] ?? '',
                            'made_in' => $made_in,
                            'return_status' => $return_status,
                            'cancelable_status' => $cancel_status,
                            'till_status' => $till_status,
                            'description' => \App\Helpers\HtmlSanitizer::clean($rowData['Description'] ?? ''),
                            'image' => $mainImage,
                            'seller_id' => !empty($rowData['Seller_id']) && is_numeric($rowData['Seller_id']) ? (int) $rowData['Seller_id'] : null,
                            'is_approved' => $is_approved,
                            'brand_id' => $sheetBrandId,
                            'return_days' => $rowData['Max Return Days'] ?? 0,
                            'tax_id' => $sheetTaxId,
                            'fssai_lic_no' => $rowData['FSSAI Lic. No.'] ?? '',
                            'barcode' => $rowData['Barcode'] ?? '',
                            'tags' => $rowData['Tags'] ?? '',
                            'is_unlimited_stock' => $is_unlimited_stock,
                            'cod_allowed' => $cod_allowed,
                            'total_allowed_quantity' => ($rowData['Total allowed quantity'] !== "") ? $rowData['Total allowed quantity'] : null,
                            'status' => $status,
                            'meta_title' => $rowData['SEO Meta Title'] ?? '',
                            'meta_keywords' => $rowData['SEO Meta Keywords'] ?? '',
                            'schema_markup' => \App\Helpers\HtmlSanitizer::schemaMarkup($rowData['Schema Markup'] ?? '') ?? '',
                            'meta_description' => $rowData['Meta Description'] ?? '',
                        ]
                    );

                    // Save default language translation for updated product fields
                    // Uses admin panel default language (system_type = 4), same as bulkUpload
                    $defaultLang = Language::where('system_type', 4)->where('is_default', 1)->first();
                    if ($defaultLang) {
                        $product->saveTranslation($defaultLang->id, [
                            'name'             => $rowData['Product Name'] ?? '',
                            'tags'             => $rowData['Tags'] ?? '',
                            'manufacturer'     => $rowData['Manufacturer'] ?? '',
                            'description'      => \App\Helpers\HtmlSanitizer::clean($rowData['Description'] ?? ''),
                            'meta_title'       => $rowData['SEO Meta Title'] ?? '',
                            'meta_keywords'    => $rowData['SEO Meta Keywords'] ?? '',
                            'schema_markup'    => \App\Helpers\HtmlSanitizer::schemaMarkup($rowData['Schema Markup'] ?? '') ?? '',
                            'meta_description' => $rowData['Meta Description'] ?? '',
                        ]);
                    }

                    // Sync tags to the tags table and product_tag pivot (same as bulkUpload)
                    $tagsRaw = $rowData['Tags'] ?? '';
                    if (!empty($tagsRaw)) {
                        $tagNames = array_filter(array_map('trim', explode(',', (string) $tagsRaw)));
                        if (!empty($tagNames)) {
                            $existing = Tag::whereIn('name', $tagNames)->pluck('id', 'name')->toArray();
                            $tagIds = [];
                            foreach ($tagNames as $tagName) {
                                if ($tagName === '') {
                                    continue;
                                }
                                if (isset($existing[$tagName])) {
                                    $tagIds[] = $existing[$tagName];
                                } else {
                                    $tag = Tag::create(['name' => $tagName]);
                                    $tagIds[] = $tag->id;
                                    $existing[$tagName] = $tag->id;
                                }
                            }
                            if (!empty($tagIds)) {
                                $product->tags()->syncWithoutDetaching($tagIds);
                            }
                        }
                    }

                    // Process Other Images
                    if ($other_images != "") {
                        // Replace existing images with the ones from Excel
                        ProductImages::where('product_id', $product->id)->where('product_variant_id', 0)->delete();
                        $images = explode(',', $other_images);
                        foreach ($images as $img) {
                            if (!$this->bulkImagePathExists(trim($img))) {
                                continue;
                            }
                            $productImage = new ProductImages();
                            $productImage->product_id = $product->id;
                            $productImage->product_variant_id = 0;
                            $productImage->image = trim($img);
                            $productImage->save();
                        }
                    }

                    // Variants are attribute-driven now (no more packet/loose choice); the cart/
                    // report code still reads product->type so it's always written as "packet" -
                    // same as the normal Add/Edit Product form.
                    if ($product->type !== 'packet') {
                        $product->type = 'packet';
                        $product->save();
                    }

                    // Update product variants
                    $variantsData = [];
                    $variantIndex = 1;

                    while (isset($rowData["Product Variant ID {$variantIndex}"]) && !empty($rowData["Product Variant ID {$variantIndex}"])) {
                        // Fetch the variant data from $rowData and assign default values if necessary
                        $id = isset($rowData["Product Variant ID {$variantIndex}"]) ? (int) $rowData["Product Variant ID {$variantIndex}"] : null;
                        $comboIds = $this->parseAttributeValueIdsCell((string) ($rowData["Attribute Value IDs {$variantIndex}"] ?? ''));
                        $price = is_numeric($rowData["Price {$variantIndex}"] ?? '') ? (float) $rowData["Price {$variantIndex}"] : 0;

                        // Discounted Price optional — store 0 if empty
                        $dpRaw = $rowData["Discounted Price {$variantIndex}"] ?? '';
                        $discounted_price = ($dpRaw !== '' && is_numeric($dpRaw)) ? (float) $dpRaw : 0;

                        // Variant Status — strip invisible chars
                        $serveNorm = strtolower(trim(preg_replace('/[^a-zA-Z0-9 ]/', '', $rowData["Variant Status {$variantIndex}"] ?? '')));
                        $serveForMap = ['available' => 1, 'sold out' => 0, '1' => 1, '0' => 0];
                        $status = isset($serveForMap[$serveNorm]) ? $serveForMap[$serveNorm] : 1;

                        // Stock: if unlimited, always store 0 regardless of cell value
                        if ($is_unlimited_stock) {
                            $stock = 0;
                        } else {
                            $stock = isset($rowData["Stock {$variantIndex}"]) ? (int) $rowData["Stock {$variantIndex}"] : 0;
                        }

                        $variantImagePath = trim($rowData["Variant Image {$variantIndex}"] ?? '');

                        // Skip if ID, or the attribute combo, is invalid (already caught by validation pass)
                        if ($id === null || $id <= 0 || $comboIds === null) {
                            $variantIndex++;
                            continue;
                        }

                        $primary = AttributeValue::find($comboIds[0]);

                        // Add the validated data to the variantsData array
                        $variantsData[] = [
                            'id' => $id,
                            'product_id' => $product->id,
                            'type' => 'packet',
                            'measurement' => $primary ? (is_numeric($primary->value) ? (float) $primary->value : 1) : 0,
                            'price' => $price,
                            'discounted_price' => $discounted_price,
                            'status' => $status,
                            'stock' => $stock,
                            'stock_unit_id' => $primary ? $primary->attribute_id : 0,
                            'attribute_value_id' => $primary ? $primary->id : null,
                            'combo_ids' => $comboIds, // stripped before ProductVariant::updateOrCreate below
                            'variant_image' => $variantImagePath, // stripped before ProductVariant::updateOrCreate below
                        ];

                        $variantIndex++;
                    }

                    foreach ($variantsData as $variantData) {
                        $variantImagePath = $variantData['variant_image'];
                        $comboIds = $variantData['combo_ids'];
                        unset($variantData['variant_image'], $variantData['combo_ids']);

                        $savedVariant = ProductVariant::updateOrCreate(
                            ['id' => $variantData['id']],
                            $variantData
                        );

                        // Without this the Variant Matrix in Edit Product shows the variant as
                        // "Unmapped" - it matches variants to attribute swatches via this pivot,
                        // not attribute_value_id directly (same call the normal Add Product flow makes).
                        $this->syncVariantComboAttributeValues($savedVariant->id, $comboIds);

                        // Only replace the variant images when new ones were provided - leave the
                        // existing images alone if the cell was left blank on re-upload.
                        $variantImagePaths = $this->splitBulkImagePaths($variantImagePath);
                        if (!empty($variantImagePaths)) {
                            ProductImages::where('product_id', $variantData['product_id'])
                                ->where('product_variant_id', $variantData['id'])
                                ->delete();

                            foreach ($variantImagePaths as $path) {
                                $productImage = new ProductImages();
                                $productImage->product_id = $variantData['product_id'];
                                $productImage->product_variant_id = $variantData['id'];
                                $productImage->image = str_replace(' ', '-', strtolower($path));
                                $productImage->save();
                            }
                        }
                    }
                }

                DB::commit();
                return CommonHelper::responseSuccess('products_and_variants_updated_successfully');
            } else {
                return CommonHelper::responseError('file_is_empty');
            }
        } catch (\Exception $e) {
            // Rollback transaction on error
            DB::rollBack();
            // The detail stays in the log: the exception text can carry SQL and table names.
            Log::error('Bulk update failed: ' . $e->getMessage());

            return CommonHelper::responseError(__('products_and_variants_not_updated_error', ['error' => __('something_went_wrong')]));
        }
    }

    public function getProductVariants(Request $request)
    {
        // Set default values for pagination
        $limit = min(max((int) $request->input('per_page', 10), 1), 1000); // clamped: a caller cannot ask for every row
        $page = $request->input('page', 1); // Default to the first page if not provided
        $offset = ($page - 1) * $limit;

        if ($request->has('limit')) {
            $limit = (int) $request->input('limit') > 0 ? min((int) $request->input('limit'), 1000) : null; // a given value is clamped; none = the whole list
            $offset = $request->offset;
        }

        $moduleId = request()->header('X-Module-Id') ?: 1;

        // Step 1: Query the database and retrieve the raw data
        $rawProducts = DB::table('products as p')
            ->select(
                'p.id as id',
                'p.id as product_id',
                'p.name',
                'p.seller_id',
                'p.status',
                'p.tax_id',
                'p.image',
                's.name as seller_name',
                's.id as seller_id',
                $this->indicatorSelectExpression($moduleId),
                'p.manufacturer',
                'p.made_in',
                'pv.id as product_variant_id',
                'pv.type',
                'pv.price',
                'pv.discounted_price',
                'pv.status as pv_status',
                'pv.stock',
                'pv.stock_unit_id',
                'pv.low_stock_limit',
                DB::raw('(select short_code from attribute_values where attribute_values.attribute_id = pv.stock_unit_id limit 1) as short_code'),
                DB::raw('(select value from attribute_values where attribute_values.id = pv.attribute_value_id limit 1) as value'),
                $this->variantLabelSelectExpression()
            )
            ->join('sellers as s', 'p.seller_id', '=', 's.id')
            ->join('product_variants as pv', 'p.id', '=', 'pv.product_id')
            ->leftJoin('product_translations as pt', 'p.id', '=', 'pt.product_id')
            ->whereNull('pv.deleted_at')->whereNull('p.deleted_at')
            ->where('p.module_id', $moduleId);
        if (!$request->has('include_unlimited') || $request->include_unlimited == 0) {
            $rawProducts = $rawProducts->where('p.is_unlimited_stock', 0);
        }

        $searchTerm = $request->input('search') ?? $request->input('filter');
        $searchTerm = trim($searchTerm);

        if (!empty($searchTerm)) {
            $rawProducts = $rawProducts->where(function ($query) use ($searchTerm) {
                $noSpaceSearch = str_replace(' ', '', $searchTerm);

                $query->where('p.name', 'LIKE', "%$searchTerm%")
                    ->orWhere('p.description', 'LIKE', "%$searchTerm%")
                    ->orWhere('s.name', 'LIKE', "%$searchTerm%")
                    ->orWhere('pv.id', 'LIKE', "%$searchTerm%")
                    ->orWhere('pv.stock', 'LIKE', "%$searchTerm%")
                    ->orWhere('pv.measurement', 'LIKE', "%$searchTerm%")
                    ->orWhere('pv.type', 'LIKE', "%$searchTerm%")
                    ->orWhere('pt.name', 'LIKE', "%$searchTerm%")
                    // Space-insensitive searches
                    ->orWhere(DB::raw("REPLACE(CONCAT((pv.measurement + 0), (select short_code from attribute_values where attribute_values.attribute_id = pv.stock_unit_id limit 1)), ' ', '')"), 'LIKE', "%$noSpaceSearch%");

                $lowerFilter = strtolower($searchTerm);
                if (str_contains($lowerFilter, 'sold') || str_contains($lowerFilter, 'out') || $searchTerm === '0') {
                    $query->orWhere('pv.status', 0);
                } elseif (str_contains($lowerFilter, 'avail') || $searchTerm === '1') {
                    $query->orWhere('pv.status', 1);
                }
            });
        }

        if (auth()->user()->role_id == Role::$roleSeller) {
            $rawProducts = $rawProducts->where('p.seller_id', auth()->user()->seller->id);
        }

        // Stock Management filter: low = above 0 and at or below the variant's own low stock limit (empty = the store default),
        // out = no stock left. The low stock alert notification links here with stock_status=low.
        $lowStockDefault = (int) (Setting::where('variable', 'low_stock_limit')->value('value') ?? 0);
        $stockStatus = (string) $request->input('stock_status', '');
        if ($stockStatus === 'low') {
            // Sold out variants (no stock) are listed under "out" only.
            $rawProducts = $rawProducts->where('pv.stock', '>', 0)->whereRaw('pv.stock <= COALESCE(pv.low_stock_limit, ?)', [$lowStockDefault]);
        } elseif ($stockStatus === 'out') {
            $rawProducts = $rawProducts->where('pv.stock', '<=', 0);
        }

        $rawProducts = $rawProducts->distinct()
            ->orderBy('p.id', 'DESC')
            ->orderBy('pv.id', 'DESC')
            ->get();

        // Step 2: Load translations for products and units (Content-Language = single lang, else all)
        $useContentLanguage = $request->header('Content-Language') !== null
            && trim((string) $request->header('Content-Language')) !== '';
        if ($useContentLanguage) {
            $langCode = app()->has('lang_code') ? app('lang_code') : 'en';
            app()->setLocale($langCode);
        }

        $productIds = collect($rawProducts)->pluck('product_id')->unique()->toArray();
        $unitIds = collect($rawProducts)->pluck('stock_unit_id')->unique()->filter()->toArray();
        $variantIds = collect($rawProducts)->pluck('product_variant_id')->unique()->filter()->toArray();

        $productsWithTranslations = Product::whereIn('id', $productIds)
            ->when($useContentLanguage, fn($q) => $q->withTranslation(), fn($q) => $q->with('translations'))
            ->get()
            ->keyBy('id');

        $variantImagesByVariantId = ProductImages::whereIn('product_variant_id', $variantIds)
            ->orderBy('id')
            ->get()
            ->groupBy('product_variant_id');

        $unitsWithTranslations = Attribute::whereIn('id', $unitIds)
            ->when($useContentLanguage, fn($q) => $q->withTranslation(), fn($q) => $q->with('translations'))
            ->get()
            ->keyBy('id');

        $langId = $useContentLanguage ? app(LanguageService::class)->getCurrentId() : null;

        // Step 3: Group the products and handle loose variants
        $groupedProducts = [];
        foreach ($rawProducts as $product) {
            // Manually append the image_url using the product model accessor
            $productModel = $productsWithTranslations->get($product->product_id);
            if ($productModel) {
                $variantImage = $variantImagesByVariantId->get($product->product_variant_id)?->first();
                $product->image_url = $variantImage ? $variantImage->image_url : $productModel->image_url;
                $productFields = (function () {
                    return $this->getTranslatableAttributes();
                })->call($productModel);

                if ($useContentLanguage) {
                    $translation = $productModel->getRelation('translations')->where('language_id', $langId)->first();
                    $transData = ['language_id' => $langId];
                    foreach ($productFields as $field) {
                        $transData[$field] = ($translation && !empty($translation->$field))
                            ? $translation->$field
                            : ($productModel->getAttributeValue($field) ?? '');
                    }
                    $product->product_translations = $transData;
                } else {
                    // All languages: patch each row's empty fields from main table
                    // Returns indexed array → JSON array [{},...]
                    $transArray = $productModel->getRelation('translations')->toArray();
                    foreach ($transArray as &$transData) {
                        foreach ($productFields as $field) {
                            if (empty($transData[$field])) {
                                $transData[$field] = $productModel->getAttributeValue($field) ?? '';
                            }
                        }
                    }
                    $product->product_translations = $transArray;
                }
            } else {
                $product->image_url = null;
                $product->product_translations = $useContentLanguage ? (object) [] : [];
            }

            // Attach unit translations
            $unitModel = $unitsWithTranslations->get($product->stock_unit_id);
            if ($unitModel) {
                $unitFields = (function () {
                    return $this->getTranslatableAttributes();
                })->call($unitModel);

                if ($useContentLanguage) {
                    $translation = $unitModel->getRelation('translations')->where('language_id', $langId)->first();
                    $transData = ['language_id' => $langId];
                    foreach ($unitFields as $field) {
                        $transData[$field] = ($translation && !empty($translation->$field))
                            ? $translation->$field
                            : ($unitModel->getAttributeValue($field) ?? '');
                    }
                    $product->unit_translations = $transData;
                } else {
                    $transArray = $unitModel->getRelation('translations')->toArray();
                    foreach ($transArray as &$transData) {
                        foreach ($unitFields as $field) {
                            if (empty($transData[$field])) {
                                $transData[$field] = $unitModel->getAttributeValue($field) ?? '';
                            }
                        }
                    }
                    $product->unit_translations = $transArray;
                }
            } else {
                $product->unit_translations = $useContentLanguage ? (object) [] : [];
            }

            if (strtolower($product->type) == 'loose') {
                // Group loose type products into a single entry by product_id
                if (isset($groupedProducts[$product->product_id])) {
                    // Concatenate fields for loose products when multiple variants exist
                    $groupedProducts[$product->product_id]['value'] .= ', ' . $product->value;
                    $groupedProducts[$product->product_id]['variant_label'] .= ', ' . $product->variant_label;
                    $groupedProducts[$product->product_id]['price'] .= ',' . $product->price;
                    $groupedProducts[$product->product_id]['discounted_price'] .= ',' . $product->discounted_price;
                    $groupedProducts[$product->product_id]['stock_unit_id'] .= ',' . $product->stock_unit_id;
                    $groupedProducts[$product->product_id]['stock'] += $product->stock;
                } else {
                    // Initialize the first loose variant entry
                    $groupedProducts[$product->product_id] = [
                        'id' => $product->product_id,
                        'product_id' => $product->product_id,
                        'name' => $product->name,
                        'seller_id' => $product->seller_id,
                        'seller_name' => $product->seller_name,
                        'status' => $product->status,
                        'tax_id' => $product->tax_id,
                        'image' => $product->image,
                        'image_url' => $product->image_url,
                        'indicator' => $product->indicator,
                        'manufacturer' => $product->manufacturer,
                        'made_in' => $product->made_in,
                        'product_variant_id' => $product->product_variant_id,
                        'type' => $product->type,
                        'price' => $product->price,
                        'discounted_price' => $product->discounted_price,
                        'pv_status' => $product->pv_status,
                        'stock' => $product->stock,
                        'stock_unit_id' => $product->stock_unit_id,
                        'low_stock_limit' => $product->low_stock_limit,
                        'low_stock_default' => $lowStockDefault,
                        'short_code' => $product->short_code,
                        'value' => $product->value,
                        'variant_label' => $product->variant_label,
                        'translations' => $product->product_translations ?? [],
                        'unit_translations' => $product->unit_translations ?? []
                    ];
                }
            } else {
                // For non-loose variants (packet type), add them as they are
                $groupedProducts[$product->product_variant_id] = [
                    'id' => $product->product_variant_id,
                    'product_id' => $product->product_id,
                    'name' => $product->name,
                    'seller_id' => $product->seller_id,
                    'seller_name' => $product->seller_name,
                    'status' => $product->status,
                    'tax_id' => $product->tax_id,
                    'image' => $product->image,
                    'image_url' => $product->image_url,
                    'indicator' => $product->indicator,
                    'manufacturer' => $product->manufacturer,
                    'made_in' => $product->made_in,
                    'product_variant_id' => $product->product_variant_id,
                    'type' => $product->type,
                    'price' => $product->price,
                    'discounted_price' => $product->discounted_price,
                    'pv_status' => $product->pv_status,
                    'stock' => $product->stock,
                    'stock_unit_id' => $product->stock_unit_id,
                    'low_stock_limit' => $product->low_stock_limit,
                    'low_stock_default' => $lowStockDefault,
                    'short_code' => $product->short_code,
                    'value' => $product->value,
                    'variant_label' => $product->variant_label,
                    'translations' => $product->product_translations ?? [],
                    'unit_translations' => $product->unit_translations ?? []
                ];
            }
        }

        // Step 4: Apply limit and offset after grouping
        $groupedProducts = array_values($groupedProducts); // Ensure it's indexed
        $totalCount = count($groupedProducts);
        $groupedProducts = array_slice($groupedProducts, $offset, $limit);

        return CommonHelper::responseWithData($groupedProducts, $totalCount);
    }

    public function updateVariantStock(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required|integer|exists:product_variants,id',
            'stock' => 'required|integer|min:0|max:100000',
        ], [
            'id.required' => __('the_product_variant_id_is_required'),
            'id.integer' => __('the_product_variant_id_must_be_a_valid_integer'),
            'id.exists' => __('the_selected_product_variant_does_not_exist'),

            'stock.required' => __('the_stock_quantity_must_be_a_valid_integer'),
            'stock.integer' => __('the_stock_quantity_must_be_a_valid_integer'),
            'stock.min' => __('the_stock_quantity_cannot_be_less_than_0')
        ]);

        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }

        $variant = ProductVariant::findOrFail($request->id);
        $sellerId = $this->currentSellerIdOrNull();
        if ($sellerId && (int) optional(Product::find($variant->product_id))->seller_id !== $sellerId) {
            return CommonHelper::responseError('not_authorized');
        }
        if ($variant->type == 'packet') {

            $variant->stock = $request->stock;
            $variant->save();

            if ($variant->stock <= 0) {
                $variant->status = 0; // here status 0 => "Sold Out" & 1 => "Available"
                $variant->save();
            } else {
                $variant->status = 1; // here status 0 => "Sold Out" & 1 => "Available"
                $variant->save();
            }
        } else if ($variant->type == 'loose') {
            // Update stock value
            $product_id = $variant->product_id;
            $product = Product::find($product_id); // Use find() for a single record

            // Check if product is found
            if ($product) {
                // Update product status based on request stock
                $product->status = $request->stock <= 0 ? 0 : 1; // 0 => "Sold Out", 1 => "Available"
                $product->save(); // Save the product status

                // Fetch all loose variants for the product
                $loose_variants = ProductVariant::where('product_id', $product_id)->get();

                foreach ($loose_variants as $loose_variant) {
                    // Update stock for each loose variant
                    $loose_variant->stock = $request->stock;
                    $loose_variant->status = $request->stock <= 0 ? 0 : 1; // Set status based on stock
                    $loose_variant->save(); // Save each loose variant
                }
            }
        }

        return CommonHelper::responseSuccess('stock_updated_successfully');
    }

    /**
     * Admin product ratings list (all products): filters by category / brand / product / search,
     * sorts by id, product, rating or date, and returns the total count and average rating of the
     * filtered set. With ?options=1 it returns the categories, brands and products that have
     * ratings, for the filter dropdowns. Names follow ?lang (panel locale), else the default.
     */
    public function ratings(Request $request)
    {
        $languageService = new LanguageService();
        $language = $request->filled('lang') ? $languageService->getLanguageByCode((string) $request->input('lang')) : null;
        $langId = ($language ?: $languageService->getDefaultLanguage())?->id;
        $defaultLangId = $languageService->getDefaultLanguage()?->id;
        $nameOf = function ($model) use ($langId, $defaultLangId) {
            if (!$model) return null;
            $name = $langId ? $model->getTranslatedAttribute('name', $langId) : null;
            if ((!is_string($name) || trim($name) === '') && $defaultLangId && $defaultLangId !== $langId) {
                $name = $model->getTranslatedAttribute('name', $defaultLangId);
            }
            return (is_string($name) && trim($name) !== '') ? $name : $model->getRawOriginal('name');
        };

        // Rated products of the current module (ProductRating carries the module scope).
        // A seller sees only the ratings of its own products (this list used to cover every seller's, with the reviewers'
        // names, emails and mobile numbers).
        $ratingSellerId = $this->currentSellerIdOrNull();
        $ownProducts = fn () => Product::withoutGlobalScopes()->where('seller_id', $ratingSellerId)->select('id');
        $ratedProductIds = \App\Models\ProductRating::query()
            ->when($ratingSellerId, fn ($q) => $q->whereIn('product_ratings.product_id', $ownProducts()))
            ->distinct()->pluck('product_id');

        if ($request->boolean('options')) {
            $products = Product::withoutGlobalScopes()->with('translations')->whereIn('id', $ratedProductIds)
                ->get(['id', 'name', 'category_id', 'brand_id']);
            $categories = Category::withoutGlobalScopes()->with('translations')
                ->whereIn('id', $products->pluck('category_id')->filter()->unique())->get(['id', 'name']);
            $brands = \App\Models\Brand::withoutGlobalScopes()->with('translations')
                ->whereIn('id', $products->pluck('brand_id')->filter()->unique())->get(['id', 'name']);
            $pack = fn ($rows, $extra = []) => $rows->map(fn ($r) => array_merge(['id' => $r->id, 'name' => $nameOf($r)],
                    array_intersect_key($r->getAttributes(), array_flip($extra))))
                ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values();
            return CommonHelper::responseWithData([
                'categories' => $pack($categories),
                'brands' => $pack($brands),
                'products' => $pack($products, ['category_id', 'brand_id']),
            ]);
        }

        $query = \App\Models\ProductRating::query()
            ->when($ratingSellerId, fn ($q) => $q->whereIn('product_ratings.product_id', $ownProducts()));
        $productScope = fn () => Product::withoutGlobalScopes()->select('id');
        if ((int) $request->input('product_id') > 0) {
            $query->where('product_ratings.product_id', (int) $request->input('product_id'));
        }
        if ((int) $request->input('category_id') > 0) {
            $query->whereIn('product_ratings.product_id', $productScope()->where('category_id', (int) $request->input('category_id')));
        }
        if ((int) $request->input('brand_id') > 0) {
            $query->whereIn('product_ratings.product_id', $productScope()->where('brand_id', (int) $request->input('brand_id')));
        }
        // Optional star / photo filters (panel chips): ?rate=1..5, ?with_images=1.
        $rateFilter = (int) $request->input('rate');
        if ($rateFilter >= 1 && $rateFilter <= 5) {
            $query->where('product_ratings.rate', $rateFilter);
        }
        if ($request->boolean('with_images')) {
            $query->whereExists(fn ($q) => $q->select(DB::raw(1))->from('rating_images')
                ->whereColumn('rating_images.product_rating_id', 'product_ratings.id'));
        }
        $search = trim((string) $request->input('search', ''));
        if ($search !== '') {
            $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $search) . '%';
            $query->where(function ($q) use ($search, $like, $ratingSellerId) {
                if (ctype_digit($search)) $q->orWhere('product_ratings.id', (int) $search);
                $q->orWhere('product_ratings.review', 'like', $like)
                    ->when(!$ratingSellerId, fn ($w) => $w->orWhereIn('product_ratings.user_id', \App\Models\User::withTrashed()->select('id')
                        ->where(fn ($u) => $u->where('name', 'like', $like)->orWhere('email', 'like', $like)->orWhere('mobile', 'like', $like))))
                    ->orWhereIn('product_ratings.product_id', Product::withoutGlobalScopes()->select('id')->where('name', 'like', $like))
                    ->orWhereIn('product_ratings.product_id', DB::table('product_translations')->select('product_id')->where('name', 'like', $like));
            });
        }

        $total = (clone $query)->count();
        $average = round((float) ((clone $query)->avg('product_ratings.rate') ?? 0), 2);

        $direction = strtolower((string) $request->input('order', 'asc')) === 'desc' ? 'desc' : 'asc';
        switch ($request->input('sort', 'id')) {
            case 'product':
                $query->orderBy(Product::withoutGlobalScopes()->select('name')->whereColumn('products.id', 'product_ratings.product_id'), $direction);
                break;
            case 'rate':
                $query->orderBy('product_ratings.rate', $direction);
                break;
            case 'date':
                $query->orderBy('product_ratings.updated_at', $direction);
                break;
            default:
                $query->orderBy('product_ratings.id', $direction);
        }
        $limit = max(1, min(100, (int) $request->input('limit', 10)));
        $offset = max(0, (int) $request->input('offset', 0));
        $rows = $query->with('images')->skip($offset)->take($limit)->get();

        $products = Product::withoutGlobalScopes()->with('translations')->whereIn('id', $rows->pluck('product_id')->unique())
            ->get(['id', 'name', 'image'])->keyBy('id');
        $users = \App\Models\User::withTrashed()->whereIn('id', $rows->pluck('user_id')->unique())
            ->get(['id', 'name', 'email', 'country_code', 'mobile', 'profile'])->keyBy('id');
        // A seller gets the reviewer's name and photo with a masked email / mobile, as in demo mode.
        $demo = filter_var(isDemoMode(), FILTER_VALIDATE_BOOLEAN) || (bool) $ratingSellerId;
        $maskEmail = function ($email) use ($demo) {
            if (!$demo || !$email) return $email;
            [$name, $domain] = array_pad(explode('@', $email, 2), 2, '');
            return substr($name, 0, 2) . str_repeat('*', max(3, strlen($name) - 4)) . substr($name, -2) . ($domain ? '@' . $domain : '');
        };
        $maskMobile = function ($mobile) use ($demo) {
            if (!$demo || !$mobile) return $mobile;
            $m = (string) $mobile;
            return strlen($m) > 5 ? substr($m, 0, 2) . str_repeat('*', strlen($m) - 5) . substr($m, -3) : '****';
        };

        $list = $rows->map(function ($r) use ($products, $users, $nameOf, $maskEmail, $maskMobile) {
            $product = $products->get($r->product_id);
            $user = $users->get($r->user_id);
            return [
                'id' => $r->id,
                'rate' => (int) $r->rate,
                'review' => $r->review,
                'status' => $r->status,
                'date' => CommonHelper::formatDateTime($r->updated_at ?: $r->created_at),
                'product' => $product ? ['id' => $product->id, 'name' => $nameOf($product), 'image_url' => $product->image_url] : null,
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $maskEmail($user->email),
                    'country_code' => $user->country_code,
                    'mobile' => $maskMobile($user->mobile),
                    'profile' => $user->profile,
                    'deleted' => $user->trashed(),
                ] : null,
                'images' => $r->images->map(fn ($i) => ['id' => $i->id, 'image_url' => $i->image_url])->values(),
            ];
        })->values();

        return CommonHelper::responseWithData(['rating_list' => $list, 'average_rating' => $average], $total);
    }
    /**
     * Saves the dragged image order. Images are shown by id everywhere, so the files move between the existing rows
     * instead of keeping a separate sort column. Each list holds the image ids of the product or of one variant.
     */
    private function reorderProductImages(int $productId, array $lists): void
    {
        foreach ($lists as $ids) {
            $ids = array_values(array_unique(array_map('intval', (array) $ids)));
            // Only images of the product being edited.
            $rows = ProductImages::where('product_id', $productId)->whereIn('id', $ids)->orderBy('id')->get();
            if ($rows->count() < 2 || $rows->pluck('product_variant_id')->unique()->count() !== 1) {
                continue;
            }
            $files = $rows->mapWithKeys(fn ($row) => [$row->id => $row->getRawOriginal('image')]);
            $ordered = array_values(array_filter(array_map(fn ($id) => $files->get($id), $ids)));
            foreach ($rows->values() as $position => $row) {
                if ($row->getRawOriginal('image') !== $ordered[$position]) {
                    $row->image = $ordered[$position];
                    $row->save();
                }
            }
        }
    }
}
