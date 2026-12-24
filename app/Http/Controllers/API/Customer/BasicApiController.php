<?php

namespace App\Http\Controllers\API\Customer;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Http\Repository\CategoryRepository;
use App\Http\Repository\ProductRepository;
use App\Models\Admin;
use App\Models\Blog;
use App\Models\BlogCategory;
use App\Models\BlogTag;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Country;
use App\Models\City;
use App\Models\DeliveryBoy;
use App\Models\Faq;
use App\Models\Favorite;
use App\Models\Notification;
use App\Models\OrderStatusList;
use App\Models\PromoCode;
use App\Models\Seller;
use App\Models\Product;
use App\Models\Setting;
use App\Models\SocialMedia;
use App\Models\SubscriptionFaq;
use App\Models\SubscriptionPlan;
use App\Models\Transaction;
use App\Models\WalletTransaction;
use App\Models\ProductVariant;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use App\Models\User;
use mysql_xdevapi\Exception;

class BasicApiController extends Controller
{
    public $productRepository;
    public $categoryRepository;

    public function __construct(ProductRepository $productRepository, CategoryRepository $categoryRepository)
    {
        $this->productRepository = $productRepository;
        $this->categoryRepository = $categoryRepository;
    }

    public function getCategories(Request $request)
    {
        // Sent paging values are numbers in a range (no limit = the whole level, as the website expects).
        $limit = $request->limit !== null && $request->limit !== '' ? min(max((int) $request->limit, 1), 500) : null;
        $offset = max((int) $request->offset, 0);
        $moduleId = request()->header('X-Module-Id') ?: 1;

        $category_id = $request->get('category_id', 0);

        $category_slug = $request->get('slug');

        $is_own_data = (int) $request->get('is_own_data', 0); // used in website for breadcrum translate

        if ($is_own_data === 1) {
            if (empty($category_slug)) {
                return CommonHelper::responseError(__('no_category_found'));
            }
            $category = Category::where('status', 1)->where('module_id', $moduleId)->where('slug', $category_slug)->first();
            if (!$category) {
                return CommonHelper::responseError(__('no_category_found'));
            }
            $category->setRelation('catActiveChilds', collect());
            $category->makeHidden(['image']);
            $this->resolveItemColors($category, 'category');
            $response = [
                'status' => 1,
                'message' => __('success'),
                'total' => 1,
                'data' => collect([$category])
            ];
            
            $mode = Setting::moduleValue('category_background_color_mode') ?: 'global';
            if ($mode === 'global') {
                $lightColor = Setting::moduleValue('category_background_color_light_theme') ?? '';
                $darkColor = Setting::moduleValue('category_background_color_dark_theme') ?? '';
                $response['category_background_color_light_theme'] = $lightColor === 'transparent' ? '#00000000' : $lightColor;
                $response['category_background_color_dark_theme'] = $darkColor === 'transparent' ? '#00000000' : $darkColor;
            }
            
            return response()->json($response);
        }

        if (isset($category_slug) && !empty($category_slug)) {
            $category = Category::where('status', 1)->where('module_id', $moduleId)->where('slug', $category_slug)->first();
            if (!$category) {
                // Unknown, inactive or other-module slug (stale link, wrong module) - not a server error.
                return CommonHelper::responseError(__('no_category_found'));
            }

            $categories = Category::where('status', 1)->where('module_id', $moduleId)->where('parent_id', $category->id);
        } else {
            $categories = Category::where('status', 1)->where('module_id', $moduleId)->where('parent_id', $category_id);
        }

        // One store (seller_id): only the categories that store may sell in.
        if ($request->filled('seller_id')) {
            $categories->whereIn('id', \App\Models\Seller::allowedCategoryIdsFor((int) $request->input('seller_id')) ?: [0]);
        }

        $total = $categories->count();

        $categories = $categories->with(['allActiveChilds']);

        if (isset($limit) && $limit > 0) {
            $categories = $categories->orderBy('row_order', 'ASC')->offset($offset)->limit($limit)->get();
        } else {
            $categories = $categories->orderBy('row_order', 'ASC')->get();
        }
        $categories = $categories->makeHidden(['image']);


        if (count($categories) > 0) {
            $formattedCategories = $categories->map(function ($category) {
                return $this->formatCategoryRecursive($category, true);
            });

            $response = [
                'status' => 1,
                'message' => __('success'),
                'total' => $total,
                'data' => $formattedCategories
            ];
            
            $mode = Setting::moduleValue('category_background_color_mode') ?: 'global';
            if ($mode === 'global') {
                $lightColor = Setting::moduleValue('category_background_color_light_theme') ?? '';
                $darkColor = Setting::moduleValue('category_background_color_dark_theme') ?? '';
                $response['category_background_color_light_theme'] = $lightColor === 'transparent' ? '#00000000' : $lightColor;
                $response['category_background_color_dark_theme'] = $darkColor === 'transparent' ? '#00000000' : $darkColor;
            }
            
            return response()->json($response);
        } else {
            return CommonHelper::responseError(__('no_category_found'));
        }
    }

    private function resolveItemColors($item, $type)
    {
        $item->makeVisible(['background_color_for_light_theme', 'background_color_for_dark_theme']);
        if ($item->background_color_for_light_theme === 'transparent') {
            $item->background_color_for_light_theme = '#00000000';
        }
        if ($item->background_color_for_dark_theme === 'transparent') {
            $item->background_color_for_dark_theme = '#00000000';
        }
    }

    private function formatCategoryRecursive($category, $isRoot = false)
    {
        if ($category->relationLoaded('translations')) {
            $category->unsetRelation('translations');
        }

        $this->resolveItemColors($category, 'category');

        $categoryArray = $category->toArray();

        $activeChilds = null;
        if ($category->relationLoaded('allActiveChilds')) {
            $activeChilds = $category->getRelation('allActiveChilds');
        } elseif ($category->relationLoaded('activeChilds')) {
            $activeChilds = $category->getRelation('activeChilds');
        } else {
            $activeChilds = $category->activeChilds;
        }

        if ($activeChilds && $activeChilds->isNotEmpty()) {
            $formattedChildren = $activeChilds->map(function ($child) {
                return $this->formatCategoryRecursive($child, false);
            })->toArray();
        } else {
            $formattedChildren = [];
        }

        $categoryArray['cat_active_childs'] = $formattedChildren;

        if ($isRoot) {
            $categoryArray['childs'] = [];
            $categoryArray['subcategories'] = [];
        } else {
            unset($categoryArray['childs']);
            unset($categoryArray['subcategories']);
        }
        unset($categoryArray['subcat']);

        return $categoryArray;
    }

    public function getUserTransactions(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'type' => 'required|string|max:50',
        ]);

        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }

        $user_id = auth()->user()->id;
        $type = $request->type;

        $limit = min(max((int) $request->get('limit', 10), 1), 1000); // clamped: a caller cannot ask for every row
        $offset = $request->get('offset', 0);
        $total = Transaction::where('user_id', $user_id)->get();

        if ($type == "transactions") {
            $transactions = Transaction::where('user_id', $user_id)
                ->where('type', '!=', 'delivery_boy_cash_collection')
                ->orderBy('created_at', 'DESC');
            $total = $transactions->count();
            $transactions = $transactions->offset($offset)->limit($limit)->get();
            $transactions = $transactions->makeHidden(['user_id', 'order_id', 'payu_txn_id', 'updated_at', 'transaction_date']);
            foreach ($transactions as $t) {
                $t->message = CommonHelper::translateTransactionMessage($t->message);
                $t->type = CommonHelper::translateTransactionMessage($t->type);
            }
            $transactions = $transactions->map(function (Transaction $t) {
                $row = $t->toArray();
                $rawCreatedAt = $t->getAttributes()['created_at'] ?? null;
                if ($rawCreatedAt !== null && $rawCreatedAt !== '') {
                    $row['created_at'] = CommonHelper::formatDateTime($rawCreatedAt);
                }
                return $row;
            });
            return CommonHelper::responseWithData($transactions, $total);
        } elseif ($type == "wallet") {
            $wallet_transactions = WalletTransaction::where('user_id', $user_id)
                ->orderBy('created_at', 'DESC');
            $total = $wallet_transactions->count();
            $wallet_transactions = $wallet_transactions->offset($offset)->limit($limit)->get();
            for ($i = 0; $i < count($wallet_transactions); $i++) {
                $wallet_transactions[$i]['last_updated'] = (isset($wallet_transactions[$i]['last_updated']) == null) ? "" : $wallet_transactions[$i]['last_updated'];
                $wallet_transactions[$i]['status'] = $wallet_transactions[$i]['type'];
                $wallet_transactions[$i]['message'] = CommonHelper::translateTransactionMessage($wallet_transactions[$i]['message']);
            }
            $wallet_transactions = $wallet_transactions->map(function (WalletTransaction $wt) {
                $row = $wt->toArray();
                $rawCreatedAt = $wt->getAttributes()['created_at'] ?? null;
                if ($rawCreatedAt !== null && $rawCreatedAt !== '') {
                    $row['created_at'] = CommonHelper::formatDateTime($rawCreatedAt);
                }
                return $row;
            });
            return CommonHelper::responseWithData($wallet_transactions, $total);
        }
    }

    public function addWalletBalance(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'type' => 'required|string|max:50',
            'amount' => 'required|numeric',
        ]);

        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }

        // The ledger text is the server's, not a free string from the app (it is shown to admins in the wallet history).
        $message = 'Transaction by user';
        $amount = $request->amount;
        $type = $request->type;

        // Wallet credits come only from verified payments/refunds on the server, never from a client call.
        if ($type !== 'debit' || !is_numeric($amount) || $amount <= 0) {
            return CommonHelper::responseError('invalid_wallet_transaction');
        }
        if ($amount > (float) auth()->user()->balance) {
            return CommonHelper::responseError('insufficient_wallet_balance');
        }
        $user = auth()->user();
        // Only the caller's own order / item can be named on the row; anything else is stored as none.
        $order_id = 0;
        $order_item_id = null;
        if (is_numeric($request->get('order_id')) && \App\Models\Order::withoutGlobalScope('module')->where('id', (int) $request->order_id)->where('user_id', $user->id)->exists()) {
            $order_id = (int) $request->order_id;
            if (is_numeric($request->order_item_id) && \App\Models\OrderItem::where('id', (int) $request->order_item_id)->where('order_id', $order_id)->exists()) {
                $order_item_id = (int) $request->order_item_id;
            }
        }

        // Locked check-and-debit: the balance check above is a pre-check only; two requests at once cannot both pass.
        if (!\App\Services\PaymentGuard::debitWallet((int) $user->id, (float) $amount)) {
            return CommonHelper::responseError('insufficient_wallet_balance');
        }
        $newBalance = (float) User::where('id', $user->id)->value('balance');

        WalletTransaction::insert([
            'order_id' => $order_id,
            'order_item_id' => $order_item_id,
            'user_id' => $user->id,
            'type' => $type,
            'amount' => $amount,
            'message' => $message,
            'status' => 1,
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now()
        ]);

        $walletTransaction = WalletTransaction::where('user_id', $user->id)->orderBy('updated_at', 'DESC')->first();

        $data = array();
        $data['new_balance'] = $newBalance;
        $data['message'] = __('wallet_recharged_successfully');
        return CommonHelper::responseWithData($data);
    }

    // Favorites
    public function getFavorites(Request $request)
    {

        $validator = Validator::make($request->all(), [
            'latitude' => 'required',
            'longitude' => 'required',
        ], [
            'latitude.required' => __('the_latitude_field_is_required'),
            'longitude.required' => __('the_longitude_field_is_required')
        ]);
        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }


        $user_id = auth()->user()->id;
        $limit = min(max((int) ($request->limit ?? 10), 1), 1000); // clamped: a caller cannot ask for every row
        $offset = ($request->offset) ?? 0;

        $total = Favorite::select(DB::raw('COUNT(favorites.id) AS total'))->from('favorites')->Join('products', 'favorites.product_id', '=', 'products.id')->where('favorites.user_id', '=', $user_id)->first();

        // indicator was dropped as a products column in version_4_0_1 - it now lives in
        // custom_field_values under the module=product "Product Type" CustomField.
        $indicatorFieldId = Product::resolveCustomFieldId('Product Type');
        $indicatorSql = $indicatorFieldId
            ? "(CASE JSON_UNQUOTE(JSON_EXTRACT(products.custom_field_values, '\$.\"{$indicatorFieldId}\"')) WHEN 'Veg' THEN 1 WHEN 'Non-veg' THEN 2 ELSE 0 END)"
            : '0';

        try {
            $products = Favorite::select(
                'favorites.id',
                'favorites.user_id',
                'favorites.product_id',
                'products.tax_id',
                'products.row_order',
                'products.name',
                'products.slug',
                'products.category_id',
                DB::raw("{$indicatorSql} as indicator"),
                'products.manufacturer',
                'products.made_in',
                'products.return_status',
                'products.cancelable_status',
                'products.till_status',
                'products.image',
                'products.seller_id',
                'taxes.percentage as tax_percentage',
                'taxes.title as tax_title',
                'products.description',
                'products.status',
                'products.created_at',
                'cities.boundary_points',
                'co.name as country_made_in'
            )
                ->Join('products', 'favorites.product_id', '=', 'products.id')
                ->leftJoin("countries as co", "products.made_in", "=", "co.id")
                ->leftJoin('sellers', 'products.seller_id', '=', 'sellers.id')
                ->leftJoin('cities', 'sellers.city_id', '=', 'cities.id')
                ->leftJoin('taxes', 'products.tax_id', '=', 'taxes.id')
                ->where('favorites.user_id', '=', $user_id)
                ->orderBy('favorites.created_at', 'DESC')
                ->skip($offset)->take($limit)->get();
        } catch (\Exception $e) {
            Log::info("Favorites Error : " . $e->getMessage());
            throw $e;
            return CommonHelper::responseError('something_went_wrong_2');
        }
        $productArray = array();
        foreach ($products as $key => $row) {
            array_push($productArray, CommonHelper::getProductDetails($row->product_id, $user_id, true, $request));
        }

        foreach ($productArray as $product) {
            if (empty($product->variants) || !is_array($product->variants)) {
                continue;
            }
            foreach ($product->variants as $variant) {
                $variantId = is_object($variant) ? $variant->id : ($variant['id'] ?? null);
                if (!$variantId) {
                    continue;
                }
                $attributeValues = ProductVariant::find($variantId)?->attributeValues()->with('attribute.translations')->get();
                if (is_object($variant)) {
                    $variant->attribute_values = $attributeValues;
                } else {
                    $variant['attribute_values'] = $attributeValues ? $attributeValues->toArray() : [];
                }
            }
        }

        if (!empty($productArray)) {
            return CommonHelper::responseWithData($productArray, $total->total);
        } else {
            return CommonHelper::responseError('no_items_found');
        }
    }

    public function addToFavorite(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'product_id' => 'required|integer',
        ]);
        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }
        $favorite = Favorite::where('user_id', auth()->user()->id)->where('product_id', $request->product_id)->first();
        if ($favorite) {
            return CommonHelper::responseError('product_already_added_as_favorite');
        } else {
            $product = Product::where('id', $request->product_id)->first();
            if (!empty($product)) {
                $favorite = new Favorite();
                $favorite->user_id = auth()->user()->id;
                $favorite->product_id = $request->product_id;
                $favorite->save();
                return CommonHelper::responseSuccess('item_added_in_users_favorite_list_successfully');
            } else {
                return CommonHelper::responseError('no_products_found');
            }
        }
    }
    public function removeFromFavorite(Request $request)
    {
        $favorite = Favorite::where('user_id', auth()->user()->id);
        if (isset($request->product_id)) {
            $favorite->where('product_id', $request->product_id)->first();
            if ($favorite) {
                $favorite->delete();
                return CommonHelper::responseSuccess('item_removed_from_users_favorite_list_successfully');
            } else {
                return CommonHelper::responseError('no_product_found');
            }
        } else {
            $favorite->get();
            if (count($favorite) > 0) {
                $favorite->delete();
                return CommonHelper::responseSuccess('all_items_removed_from_users_favorite_list_successfully');
            } else {
                return CommonHelper::responseError('no_product_found');
            }
        }
    }

    // Faqs
    public function getFaqs(Request $request)
    {
        $limit = min(max((int) ($request->limit ?? 10), 1), 1000); // clamped: a caller cannot ask for every row
        $offset = ($request->offset) ?? 0;
        $total = Faq::count();
        $faqs = Faq::orderBy('id', 'DESC')->offset($offset)->limit($limit)->get();
        if ($faqs->count() > 0) {
            return CommonHelper::responseWithData($faqs, $total);
        } else {
            return CommonHelper::responseError('no_faq_found');
        }
    }

    /**
     * GET customer/offers and customer/sliders: legacy lists, now read from the module's live
     * Home Builder layout (banner grids / banner sliders). Optional latitude/longitude.
     */
    private function legacyHomeLists(Request $request): array
    {
        $resolver = new \App\Helpers\HomeLayoutResolver();
        if ($request->filled('latitude') && $request->filled('longitude')) {
            $resolver->forLocation($request->latitude, $request->longitude);
        }
        return $resolver->legacyShop();
    }

    public function getOffers(Request $request)
    {
        $limit = (int) ($request->limit ?? 10);
        $offset = (int) ($request->offset ?? 0);
        $offers = $this->legacyHomeLists($request)['offers'] ?? [];
        if (empty($offers)) {
            return CommonHelper::responseError('no_offer_found');
        }
        return CommonHelper::responseWithData(array_slice($offers, $offset, $limit), count($offers));
    }

    public function getSliders(Request $request)
    {
        $limit = (int) ($request->limit ?? 10);
        $offset = (int) ($request->offset ?? 0);
        $sliders = $this->legacyHomeLists($request)['sliders'] ?? [];
        if (empty($sliders)) {
            return CommonHelper::responseError('no_slider_found');
        }
        return CommonHelper::responseWithData(array_slice($sliders, $offset, $limit), count($sliders));
    }

    // Promo Code
    public function validatePromoCode(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'promo_code' => 'required',
            'total' => 'required'
        ]);

        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }

        $user_id = auth()->user()->id;
        $promo_code = $request->promo_code;
        $total = $request->total;
        $response = CommonHelper::validatePromoCode($user_id, $promo_code, $total);
        if ($response['is_applicable'] == 0) {
            return CommonHelper::responseError($response['message']);
        } else {
            return CommonHelper::responseWithData($response);
        }
    }
    // public function getPromoCode(Request $request)
    // {
    //     $user_id = auth()->user()->id;
    //     $limit = ($request->limit) ?? 10;
    //     $offset = ($request->offset) ?? 0;
    //     $sort = ($request->sort) ?? 'id';
    //     $order = ($request->order) ?? 'DESC';
    //     if (!isset($request->amount) || empty($request->amount)) {
    //         return CommonHelper::responseError('please_pass_user_id_and_amount');
    //     }
    //     $amount = $request->amount;

    //     $query = PromoCode::select('id', 'message', 'promo_code', 'image', 'end_date', 'minimum_order_amount')
    //         ->where('status', '=', 1)
    //         ->whereRaw('CURDATE() between start_date and end_date');
    //     $total = $query->count();
    //     $codeModels = $query->orderBy($sort, $order)->skip($offset)->take($limit)->get();

    //     if ($codeModels->isNotEmpty()) {
    //         $decimalPoint = (int) (Setting::get_value('decimal_point') ?? 2);
    //         if ($decimalPoint < 0) {
    //             $decimalPoint = 2;
    //         }

    //         $codes = [];
    //         foreach ($codeModels as $key => $model) {
    //             $promo_code = $model->promo_code;
    //             $codes[$key] = CommonHelper::validatePromoCode($user_id, $promo_code, $amount);
    //             $codes[$key]['id'] = !empty($codes[$key]['id']) ? $codes[$key]['id'] : $model->id;
    //             $codes[$key]['promo_code'] = !empty($codes[$key]['promo_code']) ? $codes[$key]['promo_code'] : $model->promo_code;
    //             $codes[$key]['image_url'] = !empty($codes[$key]['image_url']) ? $codes[$key]['image_url'] : $model->image_url;
    //             $codes[$key]['total'] = (isset($codes[$key]['total']) && $codes[$key]['total'] > 0) ? $codes[$key]['total'] : 0;
    //             $codes[$key]['available_till'] = $model->end_date;
    //             $codes[$key]['min_order_amount'] = $model->minimum_order_amount;

    //             $discount = (isset($codes[$key]['discount']) && $codes[$key]['discount'] > 0) ? (float) $codes[$key]['discount'] : 0;
    //             $discountedAmount = (isset($codes[$key]['discounted_amount']) && $codes[$key]['discounted_amount'] > 0) ? (float) $codes[$key]['discounted_amount'] : 0;
    //             $codes[$key]['discount'] = round($discount, $decimalPoint);
    //             $codes[$key]['discounted_amount'] = round($discountedAmount, $decimalPoint);

    //             $codes[$key]['translations'] = $model->translations;
    //             unset($codes[$key]['promo_code_message']);
    //         }
    //         return CommonHelper::responseWithData($codes, $total);
    //     } else {
    //         return CommonHelper::responseError('data_not_found_2');
    //     }
    // }
   public function getPromoCode(Request $request)
    {
        $user_id = auth()->user()->id;
        $limit = min(100, max(1, (int) ($request->limit ?? 10)));
        $offset = max(0, (int) ($request->offset ?? 0));
        // The sort column is named by the client: only these are allowed (it went straight into ORDER BY).
        $sort = in_array((string) $request->sort, ['id', 'promo_code', 'end_date', 'minimum_order_amount', 'start_date'], true) ? (string) $request->sort : 'id';
        $order = strtoupper((string) $request->order) === 'ASC' ? 'ASC' : 'DESC';
        if (!isset($request->amount) || empty($request->amount)) {
            return CommonHelper::responseError('please_pass_user_id_and_amount');
        }
        $amount = $request->amount;

        $query = PromoCode::select('id', 'message', 'promo_code', 'image', 'end_date', 'minimum_order_amount')
            ->where('status', '=', 1)
            ->where('is_hidden', 0)
            ->whereRaw('CURDATE() between start_date and end_date')
            ->whereRaw("(promo_codes.applicable_type = 'all' or exists (select 1 from promo_code_users where promo_code_users.promo_code_id = promo_codes.id and promo_code_users.user_id = ?))", [$user_id])
            ->whereRaw("(promo_codes.user_limit_type = 'unlimited' or (select count(distinct user_id) from orders where orders.promo_code_id = promo_codes.id) < promo_codes.no_of_users)")
            ->whereRaw('(
                (promo_codes.repeat_usage = 1 and (promo_codes.no_of_repeat_usage = 0 or (select count(*) from orders where orders.promo_code_id = promo_codes.id and orders.user_id = ?) < promo_codes.no_of_repeat_usage))
                or
                (promo_codes.repeat_usage = 0 and (select count(*) from orders where orders.promo_code_id = promo_codes.id and orders.user_id = ?) = 0)
            )', [$user_id, $user_id]);
        $total = $query->count();
        $codeModels = $query->orderBy($sort, $order)->skip($offset)->take($limit)->get();

        if ($codeModels->isNotEmpty()) {
            $decimalPoint = (int) (Setting::get_value('decimal_point') ?? 2);
            if ($decimalPoint < 0) {
                $decimalPoint = 2;
            }

            $codes = [];
            foreach ($codeModels as $key => $model) {
                $promo_code = $model->promo_code;
                $codes[$key] = CommonHelper::validatePromoCode($user_id, $promo_code, $amount);
                $codes[$key]['id'] = !empty($codes[$key]['id']) ? $codes[$key]['id'] : $model->id;
                $codes[$key]['promo_code'] = !empty($codes[$key]['promo_code']) ? $codes[$key]['promo_code'] : $model->promo_code;
                $codes[$key]['image_url'] = !empty($codes[$key]['image_url']) ? $codes[$key]['image_url'] : $model->image_url;
                $codes[$key]['total'] = (isset($codes[$key]['total']) && $codes[$key]['total'] > 0) ? $codes[$key]['total'] : 0;
                $codes[$key]['available_till'] = $model->end_date;
                $codes[$key]['min_order_amount'] = $model->minimum_order_amount;

                $discount = (isset($codes[$key]['discount']) && $codes[$key]['discount'] > 0) ? (float) $codes[$key]['discount'] : 0;
                $discountedAmount = (isset($codes[$key]['discounted_amount']) && $codes[$key]['discounted_amount'] > 0) ? (float) $codes[$key]['discounted_amount'] : 0;
                $codes[$key]['discount'] = round($discount, $decimalPoint);
                $codes[$key]['discounted_amount'] = round($discountedAmount, $decimalPoint);

                $codes[$key]['translations'] = $model->translations;
                unset($codes[$key]['promo_code_message']);
            }
            return CommonHelper::responseWithData($codes, $total);
        } else {
            return CommonHelper::responseError('data_not_found_2');
        }
    }
    public function getSocialMedia()
    {
        $socialMedia = SocialMedia::orderBy('id', 'DESC')->get();
        if (count($socialMedia)) {
            return CommonHelper::responseWithData($socialMedia);
        } else {
            return CommonHelper::responseError('no_offer_found_2');
        }
    }
    public function getCities(Request $request)
    {
        $limit = min(max((int) ($request->limit ?? 10), 1), 1000); // clamped: a caller cannot ask for every row
        $offset = $request->offset ?? 0;

        if (isset($request->search) && $request->search != '') {
            $search = '%' . $request->search . '%';
        }
        $total = City::count();
        $sql = City::select("*");
        if (isset($search)) {
            $sql = $sql->where(function ($q) use ($search) {
                $q->where('id', 'like', $search)->orWhere('name', 'like', $search);
            });
        }
        $city = $sql->orderBy("id", "DESC")->skip($offset)->take($limit)->get();
        $city = $city->makeHidden(['range_wise_charges', 'geolocation_type', 'radius', 'boundary_points']);
        if (count($city)) {
            return CommonHelper::responseWithData($city, $total);
        } else {
            return CommonHelper::responseError('no_city_found');
        }
    }

    public function getCity(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'latitude' => 'required',
            'longitude' => 'required',
        ], [
            'required' => 'The city :attribute field is required.'
        ]);
        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }

        $city = CommonHelper::getDeliverableCity($request->latitude, $request->longitude);

        if (empty($city) && isDemoMode()) {
            $city = CommonHelper::getDefaultCity();
        }

        if (empty($city)) {
            return CommonHelper::responseError('we_doesnt_delivery_at_selected_city');
        }

        // Convert city object to array to modify specific fields
        $cityArray = $city->toArray();

        // Decode range_wise_charges from JSON string to array
        if (isset($cityArray['range_wise_charges']) && !empty($cityArray['range_wise_charges'])) {
            $cityArray['range_wise_charges'] = json_decode($cityArray['range_wise_charges'], true);
        } else {
            $cityArray['range_wise_charges'] = [];
        }

        // Decode boundary_points from JSON string to array
        if (isset($cityArray['boundary_points']) && !empty($cityArray['boundary_points'])) {
            $cityArray['boundary_points'] = json_decode($cityArray['boundary_points'], true);
        } else {
            $cityArray['boundary_points'] = [];
        }

        return CommonHelper::responseWithData($cityArray);
    }

    public function getSeller(Request $request)
    {

        if (!isset($request->product_id) && !isset($request->seller_id)) {
            return CommonHelper::responseError('something_is_missing');
        }

        if (
            isset($request->product_id) && !empty(isset($request->product_id)) &&
            $request->product_id !== 0
        ) {
            $product = Product::where("id", $request->product_id)->first();
            if ($product) {
                $seller_id = $product->seller_id;
            } else {
                return CommonHelper::responseError('seller_not_found');
            }
        } else {
            $seller_id = $request->seller_id;
        }
        $moduleId = request()->header('X-Module-Id') ?: 1;
        $seller = Seller::select('id', 'name', 'store_name', 'email', 'mobile', 'store_url', 'logo')
            ->where("id", $seller_id)
            ->withCount(['products as total_products' => function ($query) use ($moduleId) {
                $query->where('status', 1)
                      ->where('is_approved', 1)
                      ->where('module_id', $moduleId)
                      ->whereHas('category', function ($q) {
                          $q->where('status', 1)
                            ->whereRaw('(FIND_IN_SET(categories.id, (SELECT categories FROM sellers WHERE sellers.id = products.seller_id)) OR FIND_IN_SET(categories.parent_id, (SELECT categories FROM sellers WHERE sellers.id = products.seller_id)))');
                      });
            }])
            ->first();
        $seller = $seller->makeHidden(['logo']);
        if ($seller) {
            return CommonHelper::responseWithData($seller);
        } else {
            return CommonHelper::responseError('seller_not_found');
        }
    }

    public function getSellers(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'latitude' => 'required',
            'longitude' => 'required',
        ], [
            'latitude.required' => __('the_latitude_field_is_required'),
            'longitude.required' => __('the_longitude_field_is_required')
        ]);
        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }
        $moduleId = request()->header('X-Module-Id') ?: 1;

        $reqLat = (float) $request->latitude;
        $reqLng = (float) $request->longitude;
        $sellers = Seller::select('sellers.id', 'sellers.name', 'sellers.store_name', 'sellers.slug', 'sellers.logo', DB::raw("ROUND(6371 * acos(cos(radians(" . $reqLat . "))
                                * cos(radians(sellers.latitude)) * cos(radians(sellers.longitude) - radians(" . $reqLng . "))
                                + sin(radians(" . $reqLat . ")) * sin(radians(sellers.latitude))), 2) AS distance"), 'cities.max_deliverable_distance')
            ->leftJoin("cities", "sellers.city_id", "cities.id")
            ->where('status', Seller::$statusActive)
            ->where('sellers.module_id', $moduleId)
            ->when(trim((string) $request->search) !== '', function ($query) use ($request) {
                // Optional store search: by store name or seller name
                $like = '%' . addcslashes(trim((string) $request->search), '%_\\') . '%';
                $query->where(fn ($q) => $q->where('sellers.store_name', 'like', $like)->orWhere('sellers.name', 'like', $like));
            })
            ->whereExists(function ($query) {
                $query->select(DB::raw(1))
                    ->from('products')
                    ->whereColumn('products.seller_id', 'sellers.id');
            })
            ->withCount(['products as total_products' => function ($query) use ($moduleId) {
                $query->where('status', 1)
                      ->where('is_approved', 1)
                      ->where('module_id', $moduleId)
                      ->whereHas('category', function ($q) {
                          $q->where('status', 1)
                            ->whereRaw('(FIND_IN_SET(categories.id, (SELECT categories FROM sellers WHERE sellers.id = products.seller_id)) OR FIND_IN_SET(categories.parent_id, (SELECT categories FROM sellers WHERE sellers.id = products.seller_id)))');
                      });
            }])
            ->orderBy('distance', 'asc')
            ->get();

        $sellers = $sellers->makeHidden(['national_identity_card_url', 'address_proof_url', 'logo']);
        $total = $sellers->count();
        if (count($sellers) > 0) {
            return CommonHelper::responseWithData($sellers, $total);
        } else {
            return CommonHelper::responseError('seller_not_found');
        }
    }

    public function getNotifications(Request $request)
    {
        $limit = min(max((int) ($request->limit ?? 10), 1), 1000); // clamped: a caller cannot ask for every row
        $offset = ($request->offset) ?? 0;
        $sort = in_array($request->sort, ['id', 'title', 'date_sent'], true) ? $request->sort : 'id';
        $order = strtolower((string) $request->order) === 'asc' ? 'asc' : 'desc';
        $search = trim((string) $request->search);

        $authUser = $request->user('api-customers');
        $user_id = $authUser ? $authUser->id : '';
        if ($user_id) {
            $sql = Notification::where(function ($q) use ($user_id) {
                $q->where(function ($inner) use ($user_id) {
                    $inner->where('type', 'user')->where('type_id', $user_id);
                })->orWhereIn('type', ['default', 'category', 'product', 'store', 'url']);
            });
            if ($authUser->created_at) {
                $sql = $sql->where('date_sent', '>=', $authUser->created_at);
            }
        } else {
            $sql = Notification::whereIn('type', ['default', 'category', 'product', 'store', 'url']);
        }
        if ($search !== '') {
            $like = '%' . $search . '%';
            $sql = $sql->where(function ($q) use ($like) {
                $q->where('id', 'like', $like)->orWhere('title', 'like', $like)->orWhere('message', 'like', $like)
                    ->orWhere('image', 'like', $like)->orWhere('date_sent', 'like', $like);
            });
        }
        $total = $sql->count();
        $notifications = $sql->orderBy($sort, $order)->skip($offset)->take($limit)->get();

        if (!empty($notifications)) {
            $rows = array();
            foreach ($notifications as $row) {
                $tempRow = array();
                $tempRow['id'] = $row->id;
                $tempRow['title'] = $row->title;
                $tempRow['message'] = $row->message;
                $tempRow['type'] = $row->type;
                $tempRow['type_id'] = $row->type_id;
                $tempRow['image_url'] = CommonHelper::getImage($row->image);
                $tempRow['link_url'] = $row->type_link;
                $tempRow['date_sent'] = CommonHelper::formatDateTime($row->date_sent);
                $rows[] = $tempRow;
            }
            return CommonHelper::responseWithData($rows, $total);
        } else {
            return CommonHelper::responseError('no_notification_found');
        }
    }

    public function getBrands(Request $request)
    {
        $offset = $request->get('offset', 0);
        $limit = min(max((int) $request->get('limit', 10), 1), 1000); // clamped: a caller cannot ask for every row
        $latitude = $request->get('latitude');
        $longitude = $request->get('longitude');
        $moduleId = request()->header('X-Module-Id') ?: 1;

        // One store (seller_id): its own products decide, no location needed.
        $storeId = (int) $request->input('seller_id', 0);

        // Validate if latitude & longitude are provided
        if (!$storeId && (!$latitude || !$longitude)) {
            return CommonHelper::responseError('latitude_and_longitude_are_required');
        }

        // Get seller IDs based on location
        $seller_ids = $storeId ? [$storeId] : CommonHelper::getSellerIds($latitude, $longitude);

        // If no sellers found in the area, return error
        if (empty($seller_ids)) {
            return CommonHelper::responseError('no_sellers_found_in_this_area');
        }

        // Fetch brands with products sold by sellers in the area
        $brands = Brand::where('status', 1)
            ->where('module_id', $moduleId)
            ->whereHas('products', function ($query) use ($seller_ids) {
                $query->whereIn('products.seller_id', $seller_ids)
                    ->where('products.status', 1)
                    ->where('products.is_approved', 1)
                    ->whereExists(function ($categoryQuery) {
                        $categoryQuery->select(DB::raw(1))
                            ->from('categories')
                            ->whereColumn('categories.id', 'products.category_id')
                            ->where('categories.status', 1);
                    });
            })
            ->orderBy('id', 'ASC');

        // Get total count before applying pagination
        $total = $brands->count();

        // Apply pagination
        $brands = $brands->offset($offset)->limit($limit)->get();
        $brands = $brands->makeHidden(['created_at', 'updated_at', 'image', 'status']);

        if ($brands->isNotEmpty()) {
            $brands->each(function ($brand) {
                $this->resolveItemColors($brand, 'brand');
            });
            $response = [
                'status' => 1,
                'message' => __('success'),
                'total' => $total,
                'data' => $brands
            ];
            
            $mode = Setting::moduleValue('brand_background_color_mode') ?: 'global';
            if ($mode === 'global') {
                $lightColor = Setting::moduleValue('brand_background_color_light_theme') ?? '';
                $darkColor = Setting::moduleValue('brand_background_color_dark_theme') ?? '';
                $response['brand_background_color_light_theme'] = $lightColor === 'transparent' ? '#00000000' : $lightColor;
                $response['brand_background_color_dark_theme'] = $darkColor === 'transparent' ? '#00000000' : $darkColor;
            }
            
            return response()->json($response);
        } else {
            return CommonHelper::responseError('no_brands_found_in_this_area');
        }
    }
    public function getCountries(Request $request)
    {
        $offset = $request->get('offset', 0);
        $limit = min(max((int) $request->get('limit', 10), 1), 1000); // clamped: a caller cannot ask for every row
        $latitude = $request->get('latitude');
        $longitude = $request->get('longitude');
        $moduleId = request()->header('X-Module-Id') ?: 1;

        // One store (seller_id): its own products decide, no location needed.
        $storeId = (int) $request->input('seller_id', 0);
        $seller_ids = $storeId ? [$storeId] : CommonHelper::getSellerIds($latitude, $longitude);

        // If no sellers found in the area, return error
        if (empty($seller_ids)) {
            return CommonHelper::responseError('no_sellers_found_in_this_area');
        }

        $countries = Country::orderBy('id', 'ASC')
            ->where('status', 1)
            ->whereExists(function ($query) use ($seller_ids, $moduleId) {
                $query->select(DB::raw(1))
                    ->from('products')
                    ->whereColumn('products.made_in', 'countries.id')
                    ->whereIn('products.seller_id', $seller_ids)  // Check seller_id
                    ->where('products.status', 1)                // Product status = 1
                    ->where('products.module_id', $moduleId)     // Filter by module
                    ->where('products.is_approved', 1)           // Product is approved
                    ->whereExists(function ($subQuery) {
                        $subQuery->select(DB::raw(1))
                            ->from('categories')
                            ->whereColumn('categories.id', 'products.category_id')
                            ->where('categories.status', 1);   // Category status = 1
                    });
            });

        $total = $countries->count();
        $countries = $countries->offset($offset)->limit($limit)->get();
        $countries = $countries->makeHidden(['created_at', 'updated_at', 'status']);
        if (!empty($countries)) {
            $countries->each(function ($country) {
                $this->resolveItemColors($country, 'country');
            });
            $response = [
                'status' => 1,
                'message' => __('success'),
                'total' => $total,
                'data' => $countries
            ];
            
            $mode = Setting::moduleValue('country_background_color_mode') ?: 'global';
            if ($mode === 'global') {
                $lightColor = Setting::moduleValue('country_background_color_light_theme') ?? '';
                $darkColor = Setting::moduleValue('country_background_color_dark_theme') ?? '';
                $response['country_background_color_light_theme'] = $lightColor === 'transparent' ? '#00000000' : $lightColor;
                $response['country_background_color_dark_theme'] = $darkColor === 'transparent' ? '#00000000' : $darkColor;
            }
            
            return response()->json($response);
        } else {
            return CommonHelper::responseError('no_countries_found');
        }
    }

    public function getOrderStatusLists()
    {
        $statuses = OrderStatusList::orderBy('id', 'ASC')->get();
        $total = $statuses->count();
        if (!empty($statuses)) {
            return CommonHelper::responseWithData($statuses, $total);
        } else {
            return CommonHelper::responseError('status_not_found');
        }
    }

    public function getMailSetting()
    {
        $user_id = auth()->user()->id;
        $user_type = 0;
        $setting = CommonHelper::getMailSetting($user_type, $user_id);

        // Get all order statuses to map status names
        $orderStatuses = OrderStatusList::get()->keyBy('id');

        $langCode = app('lang_code') ?? 'en';
        app()->setLocale($langCode);

        // Add order status name to each setting
        $setting = $setting->map(function ($item) use ($orderStatuses) {
            $statusId = (int) $item->order_status_id;
            $orderStatus = $orderStatuses->get($statusId);
            $translated = OrderStatusList::getTranslatedName($statusId);
            $item->status_name = $translated !== '' ? $translated : ($orderStatus ? $orderStatus->status : null);

            return $item;
        });

        $setting = $setting->makeHidden(['user_id', 'user_type', 'created_at', 'updated_at']);
        return CommonHelper::responseWithData($setting);
    }
    public function saveMailSetting(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'status_ids' => 'required',
            'mail_statuses' => 'required',
            'mobile_statuses' => 'required'
        ]);
        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }
        $user_id = auth()->user()->id;
        $user_type = 0;
        $status_ids = is_array($request->status_ids) ? $request->status_ids : explode(",", $request->status_ids);
        $mail_statuses = is_array($request->mail_statuses) ? $request->mail_statuses : explode(",", $request->mail_statuses);
        $mobile_statuses = is_array($request->mobile_statuses) ? $request->mobile_statuses : explode(",", $request->mobile_statuses);

        $order_status_ids = OrderStatusList::get()->pluck('id')->toArray();
        if (array_intersect($status_ids, $order_status_ids) != $status_ids) {
            return CommonHelper::responseError('status_ids_is_not_belongs_to_order_status_list_id');
        }

        CommonHelper::saveMailSetting($user_id, $user_type, $status_ids, $mail_statuses, $mobile_statuses, [0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0]);
        return CommonHelper::responseSuccess('notification_settings_saved_successfully');
    }

    /** Counts for the seller's own "delete account" dialog. */
    public function deleteSellerAccountPreview(Request $request)
    {
        $seller = Seller::where('admin_id', auth()->user()->id)->first();
        if (!$seller) {
            return CommonHelper::responseError('seller_not_found');
        }
        return CommonHelper::responseWithData(\App\Services\SellerDeletionService::impact($seller));
    }

    public function deleteSellerAccount(Request $request)
    {
        try {
            $seller_admin_id = auth()->user()->id;
            $seller = Seller::where('admin_id', $seller_admin_id)->first();
            if (!$seller) { // already deleted / not a seller: clean error instead of a 500
                return CommonHelper::responseError('seller_not_found');
            }

            if ($seller->email == 'seller@gmail.com' && isDemoMode()) {
                return CommonHelper::responseError('this_function_is_not_available_in_demo_mode');
            }
            // Wallet balance does not block: the app's dialog warns that any remaining balance is lost.
            // Agreement box: apps send agreement=1 (panel: confirm=1); nothing is deleted without it.
            if (!\App\Services\DeliveryBoyDeletionService::agreed($request)) {
                return CommonHelper::responseError('seller_delete_confirm_required');
            }
            // Same as an admin delete: all products (with variants and images) go, the seller is soft-deleted and
            // the login released, so the same email can register again.
            \App\Services\SellerDeletionService::softDelete($seller);
            return CommonHelper::responseSuccess('your_seller_account_deleted_successfully');
        } catch (\Exception $e) {
            Log::error('Login : ' . $e->getMessage());
            return CommonHelper::responseException($e);
        }
    }

    /** Dialog data for the delivery boy's own "delete account" (wallet balance, agreement text). */
    public function deleteDeliveryBoyAccountPreview(Request $request)
    {
        $deliveryBoy = DeliveryBoy::where('admin_id', auth()->user()->id)->first();
        if (!$deliveryBoy) {
            return CommonHelper::responseError('delivery_boy_not_found');
        }
        return CommonHelper::responseWithData(\App\Services\DeliveryBoyDeletionService::impact($deliveryBoy));
    }

    public function deleteDeliveryBoyAccount(Request $request)
    {
        try {
            $delivery_boy_admin_id = auth()->user()->id;
            $delivery_boy = DeliveryBoy::where('admin_id', $delivery_boy_admin_id)->first();
            if (!$delivery_boy) { // already deleted / not a delivery boy: clean error instead of a 500
                return CommonHelper::responseError('delivery_boy_not_found');
            }

            if ($delivery_boy->email == 'delivery@gmail.com' && isDemoMode()) {
                return CommonHelper::responseError('this_function_is_not_available_in_demo_mode_2');
            }
            // Wallet balance does not block: the app's dialog warns that any remaining balance is lost.
            // Agreement box: apps send agreement=1 (panel: confirm=1); nothing is deleted without it.
            if (!\App\Services\DeliveryBoyDeletionService::agreed($request)) {
                return CommonHelper::responseError('delivery_boy_delete_agreement_required');
            }
            // Soft delete: login released (the email can register again), orders and cash history kept.
            \App\Services\DeliveryBoyDeletionService::softDelete($delivery_boy);
            return CommonHelper::responseSuccess('your_delivery_boy_account_deleted_successfully');
        } catch (\Exception $e) {
            Log::error('Login : ' . $e->getMessage());
            return CommonHelper::responseException($e);
        }
    }

    public function getSeoThings(Request $request)
    {
        $slug = $request->input('slug');

        $category = Category::where('slug', $slug)
            ->with('translations')
            ->first();

        if (!$category) {
            return CommonHelper::responseError('category_not_available');
        }
        $seoThings = [];
        $seoThings['meta_title'] = $category->meta_title;
        $seoThings['meta_keywords'] = $category->meta_keywords;
        $seoThings['meta_description'] = $category->meta_description;
        $seoThings['schema_markup'] = $category->schema_markup;
        $seoThings['og_image'] = $category->image_url;
        $seoThings['favicon'] = Setting::get_value('favicon') ? \App\Helpers\MediaStorage::url(Setting::get_value('favicon')) : '';

        $seoThings['translations'] = $category->translations;

        return CommonHelper::responseWithData($seoThings);
    }

    public function getBlogCategories(Request $request)
    {
        try {
            $limit = (int) $request->input('limit', 50);
            $offset = (int) $request->input('offset', 0);
            $search = $request->input('search');
            $moduleId = $request->header('X-Module-Id') ?: 1;

            $query = BlogCategory::where('status', 1)
                ->where('module_id', $moduleId)
                ->withCount(['activeBlogs'])
                ->orderByDesc('id');

            if ($search && trim($search) !== '') {
                $query->where('name', 'like', '%' . trim($search) . '%');
            }

            $total = (clone $query)->count();
            $categories = $query->offset($offset)->limit($limit)->get();

            return CommonHelper::responseWithData($categories, $total);
        } catch (\Throwable $e) {
            return CommonHelper::responseError('something_went_wrong');
        }
    }

    public function getBlogs(Request $request)
    {
        try {
            $moduleId = $request->header('X-Module-Id') ?: 1;
            $limit = (int) $request->input('limit', 10);
            $offset = $request->has('offset')
                ? max(0, (int) $request->input('offset'))
                : (max(1, (int) $request->input('page', 1)) - 1) * $limit;
            $search = $request->input('search');
            $categoryId = $request->input('category_id');
            $slug = $request->input('slug');
            $tagId = $request->input('tag_id');

            $query = Blog::with(['category'])
                ->where('status', 1)
                ->whereHas('category', fn($q) => $q->where('status', 1)->where('module_id', $moduleId));

            if ($search && trim($search) !== '') {
                $query->search($search);
            }
            if ($slug && trim($slug) !== '') {
                $query->where('slug', $slug);
            }
            if ($categoryId && (int) $categoryId > 0) {
                $query->where('category_id', (int) $categoryId);
            }
            if ($tagId && (int) $tagId > 0) {
                $query->whereRaw('FIND_IN_SET(?, COALESCE(tags, ""))', [(int) $tagId]);
            }

            $total = (clone $query)->count();
            $blogs = $query->orderByDesc('id')->offset($offset)->limit($limit)->get();
            // First apply your custom logic 
            $blogs = $this->appendTagsMetadata($blogs);
            // Then format date 

            $blogs = $blogs->map(function ($blog) {
                $blogArray = $blog->toArray();

                $blogArray['created_at'] = CommonHelper::formatDateTime($blog->created_at);

                return $blogArray;
            });
            return CommonHelper::responseWithData($blogs, $total);
        } catch (\Throwable $e) {
            return CommonHelper::responseError('something_went_wrong');
        }
    }

    private function appendTagsMetadata($blogs)
    {
        $tagIds = $blogs->pluck('tags')
            ->filter()
            ->flatMap(fn($v) => explode(',', $v))
            ->unique()
            ->values();

        $langId = app()->has('lang_id') ? app('lang_id') : null;
        $query = BlogTag::whereIn('id', $tagIds);
        if ($langId) {
            $query->where('language_id', $langId);
        }
        $tagMap = $query->pluck('name', 'id')->toArray();

        foreach ($blogs as $blog) {
            $blog->tag_names = collect(explode(',', $blog->tags ?? ''))
                ->map(fn($id) => $tagMap[$id] ?? null)
                ->filter()
                ->values()
                ->all();
        }

        return $blogs;
    }

    public function getPlans()
    {
        try {
            $plans = SubscriptionPlan::where('status', 1)
                ->orderBy('id', 'desc')
                ->get();

            if ($plans->isEmpty()) {
                return CommonHelper::responseError('no_subscription_plan_found');
            }
            $total = $plans->count();
            $subscriptionNameSetting = Setting::where('variable', 'subscription_name')->first();
            $subscriptionName = $subscriptionNameSetting ? $subscriptionNameSetting->value : '';

            $responseData = [
                'plans' => $plans,
                'subscription_name' => $subscriptionName
            ];

            return CommonHelper::responseWithData($responseData, $total);
        } catch (\Exception $e) {
            return CommonHelper::responseError('something_went_wrong');
        }
    }

    public function getSubscriptionFaqs()
    {
        try {
            $faqs = SubscriptionFaq::where('status', 1)
                ->orderBy('id', 'desc')
                ->get();

            if ($faqs->isEmpty()) {
                return CommonHelper::responseError('no_faq_found');
            }

            return CommonHelper::responseWithData($faqs, $faqs->count());
        } catch (\Exception $e) {
            return CommonHelper::responseError('something_went_wrong');
        }
    }
}
