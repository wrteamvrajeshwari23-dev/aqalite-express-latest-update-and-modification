<?php

namespace App\Http\Controllers;

use App\Helpers\CommonHelper;
use App\Http\Controllers\API\OrderStatusApiController;
use App\Models\Category;
use App\Models\City;
use App\Models\DeliveryBoy;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatusList;
use App\Models\PanelNotification;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ReturnRequest;
use App\Models\Seller;
use App\Models\Setting;
use App\Models\UserAddress;
use App\Services\LanguageService;
use Illuminate\Support\Facades\Validator;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller as BaseController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Session;

class SellerController extends BaseController
{
    public function index(Request $request)
    {
        $contentLanguage = $request->header('Content-Language');
        $useContentLanguage = $contentLanguage !== null && trim((string) $contentLanguage) !== '';

        if ($useContentLanguage) {
            $langCode = app()->has('lang_code') ? app('lang_code') : 'en';
            app()->setLocale($langCode);
        }

        $seller_id = auth()->user()->seller->id;
        $orderIds = OrderItem::where('seller_id', $seller_id)->get()->pluck('order_id')->toArray() ?? [];
        $productsIds = Product::where('seller_id', $seller_id)->get()->pluck('id')->toArray() ?? [];
        $productsIds_stock = Product::where('seller_id', $seller_id)->where('is_unlimited_stock', 0)->get()->pluck('id')->toArray() ?? [];

        $data = array();

        $data['order_count'] = Order::whereIn('id', $orderIds)->count() ?? 0;

        $ignoreStatus = array(
            OrderStatusList::$paymentPending,
            OrderStatusList::$delivered,
            OrderStatusList::$cancelled,
            OrderStatusList::$returned,
        );
        $data['pending_order_count'] = Order::whereIn('id', $orderIds)->whereNotIn('active_status', $ignoreStatus)->count() ?? 0;

        $data['product_count'] = Product::where('seller_id', $seller_id)->get()->count() ?? 0;

        // Seller::allowedCategoryIds(): 'all' = every active category of the module, 'selected' = list + sub-categories.
        $sellerForCategories = Seller::withoutGlobalScopes()->select('id', 'module_id', 'categories', 'category_access')->find($seller_id);
        $allowedCategoryIds = $sellerForCategories ? $sellerForCategories->allowedCategoryIds() : [];
        // The count stays "categories the seller was given" (the list for 'selected', every category for 'all').
        $countedCategoryIds = $sellerForCategories && !$sellerForCategories->hasAllCategories()
            ? $sellerForCategories->selectedCategoryIds() : $allowedCategoryIds;
        $data['category_count'] = $countedCategoryIds ? (Category::whereIn('id', $countedCategoryIds)->count() ?? 0) : 0;
        // Same rule as the Stock Management list: out = no stock left, low = stock at or below the variant's own limit (empty = store default).
        $lowStockDefault = (int) (Setting::where('variable', 'low_stock_limit')->value('value') ?? 0);
        $stockBase = fn () => ProductVariant::whereIn('product_id', $productsIds_stock);
        $data['sold_out_count'] = $stockBase()->where('stock', '<=', 0)->count();
        $data['low_stock_count'] = $stockBase()->where('stock', '>', 0)->whereRaw('stock <= COALESCE(low_stock_limit, ?)', [$lowStockDefault])->count();


        $balance = (float) Seller::where('id', $seller_id)->value('balance') ?? 0;

        $pendingWithdrawals = (float) DB::table('withdrawal_requests')
            ->where('type', 'seller')
            ->where('type_id', $seller_id)
            ->where('status', 0)
            ->sum('amount') ?? 0;

        $data['balance'] = number_format($balance - $pendingWithdrawals, 2);

        if (!empty($allowedCategoryIds)) {
            $finalCategoryIds = $allowedCategoryIds;

            $countRows = DB::table('categories')
                ->join('products', 'products.category_id', '=', 'categories.id')
                ->whereIn('categories.id', $finalCategoryIds)
                ->where('products.seller_id', $seller_id)
                ->select('categories.id', DB::raw('COUNT(products.id) AS product_count'))
                ->groupBy('categories.id')
                ->orderBy('categories.id')
                ->get();

            $categoryIdsFromRows = $countRows->pluck('id')->toArray();
            $categoriesWithName = Category::whereIn('id', $categoryIdsFromRows)->with('translations')->get()->keyBy('id');

            if ($useContentLanguage) {
                // App: single language name (locale already set above)
                $category_product_count = $countRows->map(function ($row) use ($categoriesWithName) {
                    $cat = $categoriesWithName->get($row->id);
                    return [
                        'id' => $row->id,
                        'name' => $cat ? $cat->name : '',
                        'product_count' => (int) $row->product_count,
                    ];
                })->values();
            } else {
                // Panel: all translations for category name (keyed by language code)
                $category_product_count = $countRows->map(function ($row) use ($categoriesWithName) {
                    $cat = $categoriesWithName->get($row->id);
                    $names = (object) [];
                    if ($cat) {
                        $allTranslations = $cat->getAllActiveLanguageTranslations();
                        foreach ($allTranslations as $trans) {
                            $code = $trans['language_code'] ?? '';
                            if ($code !== '') {
                                $names->{$code} = $trans['name'] ?? '';
                            }
                        }
                    }
                    return [
                        'id' => $row->id,
                        'name' => $names,
                        'product_count' => (int) $row->product_count,
                    ];
                })->values();
            }
        } else {
            $category_product_count = collect([]);
        }

        $data['category_product_count'] = $category_product_count;

        $year = date("Y");
        $curdate = date('Y-m-d');

        $data['weekly_sales'] = DB::table(function ($query) use ($seller_id, $year, $curdate) {
            $query->select('orders.id', 'orders.remaining_final', 'orders.created_at')
                ->from('orders')
                ->whereExists(function ($q) use ($seller_id) {
                    $q->select(DB::raw(1))
                        ->from('order_items')
                        ->whereColumn('order_items.order_id', 'orders.id')
                        ->where('order_items.seller_id', $seller_id);
                })
                ->where('orders.active_status', '!=', OrderStatusList::$cancelled)
                ->where(DB::raw('YEAR(orders.created_at)'), '=', $year)
                ->where(DB::raw('DATE(orders.created_at)'), '<=', $curdate);
        }, 'seller_orders')
            ->select(DB::raw('ROUND(SUM(seller_orders.remaining_final), 2) AS total_sale'), DB::raw('DATE(seller_orders.created_at) AS order_date'))
            ->groupBy(DB::raw('DATE(seller_orders.created_at)'))
            ->orderBy(DB::raw('DATE(seller_orders.created_at)'), 'DESC')
            ->limit(7)->get();

        $orderIdsString = '0';
        if (count($orderIds) > 0) {
            $orderIdsString = implode(',', array_map('intval', array_unique($orderIds)));
        }
        $statusOrderCount = OrderStatusList::select(
            'order_status_lists.id',
            'order_status_lists.status',
            DB::raw('(SELECT COUNT(orders.id) FROM orders WHERE orders.active_status = order_status_lists.id AND orders.id IN (' . $orderIdsString . ') AND orders.deleted_at IS NULL) AS order_count')
        )
            ->orderBy('order_status_lists.id', 'asc')
            ->get();

        $languageService = app(LanguageService::class);
        if ($useContentLanguage) {
            $data['status_order_count'] = $statusOrderCount->map(function ($row) {
                return [
                    'id' => $row->id,
                    'status' => $row->status,
                    'order_count' => (int) $row->order_count,
                    'status_name' => OrderStatusList::getTranslatedName($row->id),
                ];
            })->values();
        } else {
            // Panel: status name in all active languages (keyed by language code)
            $activeLanguages = $languageService->getActiveLanguages();
            $data['status_order_count'] = $statusOrderCount->map(function ($row) use ($activeLanguages) {
                $statusNames = (object) [];
                $key = OrderStatusList::getTranslationKey($row->id);
                foreach ($activeLanguages as $lang) {
                    $code = $lang->code ?? '';
                    if ($code !== '' && $key !== '') {
                        app()->setLocale($code);
                        $statusNames->{$code} = __($key);
                    }
                }
                return [
                    'id' => $row->id,
                    'status' => $row->status,
                    'order_count' => (int) $row->order_count,
                    'status_name' => $statusNames,
                ];
            })->values();
        }

        return CommonHelper::responseWithData($data);
    }

    public function getProducts(Request $request)
    {
        $limit = (int) $request->input('limit') > 0 ? min((int) $request->input('limit'), 1000) : null; // a given value is clamped; none = the whole list
        $offset = $request->offset;
        $seller_id = auth()->user()->seller->id;
        $sellerModuleId = auth()->user()->seller->module_id ?? 1;
        // indicator was dropped as a products column in version_4_0_1 - it now lives in
        // custom_field_values under the module=product "Product Type" CustomField. No field for
        // this seller's module (e.g. Pharmacy) means indicator always resolves to 0, matching
        // the old forced-0 behaviour for that module.
        $indicatorFieldId = Product::resolveCustomFieldId('Product Type', $sellerModuleId);
        $indicatorSql = $indicatorFieldId
            ? "(CASE JSON_UNQUOTE(JSON_EXTRACT(p.custom_field_values, '\$.\"{$indicatorFieldId}\"')) WHEN 'Veg' THEN 1 WHEN 'Non-veg' THEN 2 ELSE 0 END)"
            : '0';

        $join = "LEFT JOIN `categories` c ON c.id = p.category_id
        LEFT JOIN `product_variants` pv ON pv.product_id = p.id

        LEFT JOIN `sellers` s ON s.id = p.seller_id
            LEFT JOIN `order_status_lists` osl ON osl.id = p.till_status
            ";
        $where = " WHERE p.seller_id=" . $seller_id;

        //here Sold Out as 0
        if (isset($request->type) && $request->type === 'sold_out') {
            $where .= empty($where) ? " WHERE pv.stock <=0 AND pv.status = '0' AND p.is_unlimited_stock = '0' " : " AND pv.stock <=0 AND pv.status = '0' AND p.is_unlimited_stock = '0'";
        }
        //here Available as 1, low_stock_limit
        if (isset($request->type) && $request->type === 'low_stock') {
            // Cast to a whole number: the setting is written into the SQL text below.
            $lowStockLimit = (int) Setting::where('variable', 'low_stock_limit')->value('value');
            $where .= empty($where) ? " WHERE pv.stock <= " . $lowStockLimit . " AND pv.status = '1' AND p.is_unlimited_stock = '0'" : " AND pv.stock <= " . $lowStockLimit . " AND pv.status = '1' AND p.is_unlimited_stock = '0'";
        }
        $limitSql = '';
        $rowTotal = 0;
        if (isset($request->limit)) {
            $rowTotal = (int) DB::selectOne("SELECT COUNT(*) AS c FROM `products` p $join $where")->c;
            $limitSql = ' LIMIT ' . max(1, (int) $limit) . ' OFFSET ' . max(0, (int) $offset);
        }
        $products = DB::select("SELECT p.id AS product_id, p.*, p.name, p.seller_id, p.status, p.tax_id, p.image,
            CONCAT('" . \App\Helpers\MediaStorage::baseUrl() . "/', p.image) as image_url,
            s.name as seller_name, {$indicatorSql} as indicator, p.manufacturer, p.made_in, p.return_status,
            p.cancelable_status, p.till_status, osl.status as till_status_name, p.description,
            pv.id as product_variant_id, pv.price, pv.discounted_price,
            pv.status as pv_status, pv.stock, pv.stock_unit_id,
            (select short_code from attribute_values where attribute_values.attribute_id = pv.stock_unit_id limit 1) as short_code,
            (select value from attribute_values where attribute_values.id = pv.attribute_value_id limit 1) as value
            FROM `products` p $join $where
            ORDER BY p.id DESC, pv.id ASC" . $limitSql);
        if (isset($request->limit)) {
            // paginated in SQL (rows are product variants), so the total is the row count
            $total = $rowTotal;
        } else {
            $total = count(array_unique(array_column($products, 'product_id')));
        }
        $data = array(
            "products" => $products
        );

        return CommonHelper::responseWithData($data, $total);
    }

    public function getWeeklySales(Request $request)
    {
        $seller_id = auth()->user()->seller->id;
        $period = $request->input('period', 'weekly');
        $year = date("Y");
        $curdate = date('Y-m-d');

        if ($period === 'yearly') {
            $orders = Order::select(
                DB::raw('ROUND(SUM(order_items.sub_total), 2) AS total_sale'),
                DB::raw('COUNT(DISTINCT orders.id) AS total_orders'),
                DB::raw('MONTH(orders.created_at) AS order_month')
            )
                ->leftJoin('order_items', 'order_items.order_id', '=', 'orders.id')
                ->where('order_items.seller_id', $seller_id)
                ->where(DB::raw('YEAR(orders.created_at)'), '=', $year)
                ->whereIn('orders.active_status', [OrderStatusList::$delivered, OrderStatusList::$selfPickupPicked])   // completed = Delivered or Picked Up
                ->groupBy(DB::raw('MONTH(orders.created_at)'))
                ->orderBy(DB::raw('MONTH(orders.created_at)'), 'ASC')
                ->get();
        } elseif ($period === 'monthly') {
            $startDate = Carbon::now()->subDays(30)->format('Y-m-d');
            $orders = Order::select(
                DB::raw('ROUND(SUM(order_items.sub_total), 2) AS total_sale'),
                DB::raw('COUNT(DISTINCT orders.id) AS total_orders'),
                DB::raw('DATE(orders.created_at) AS order_date')
            )
                ->leftJoin('order_items', 'order_items.order_id', '=', 'orders.id')
                ->where('order_items.seller_id', $seller_id)
                ->where('orders.created_at', '>=', $startDate)
                ->whereIn('orders.active_status', [OrderStatusList::$delivered, OrderStatusList::$selfPickupPicked])   // completed = Delivered or Picked Up
                ->groupBy(DB::raw('DATE(orders.created_at)'))
                ->orderBy(DB::raw('DATE(orders.created_at)'), 'ASC')
                ->get();
        } else {
            // Weekly
            $startDate = Carbon::now()->subDays(7)->format('Y-m-d');
            $orders = Order::select(
                DB::raw('ROUND(SUM(order_items.sub_total), 2) AS total_sale'),
                DB::raw('COUNT(DISTINCT orders.id) AS total_orders'),
                DB::raw('DATE(orders.created_at) AS order_date')
            )
                ->leftJoin('order_items', 'order_items.order_id', '=', 'orders.id')
                ->where('order_items.seller_id', $seller_id)
                ->where('orders.created_at', '>=', $startDate)
                ->whereIn('orders.active_status', [OrderStatusList::$delivered, OrderStatusList::$selfPickupPicked])   // completed = Delivered or Picked Up
                ->groupBy(DB::raw('DATE(orders.created_at)'))
                ->orderBy(DB::raw('DATE(orders.created_at)'), 'ASC')
                ->get();
        }

        return CommonHelper::responseWithData($orders);
    }


    public function countProductCategoryWise()
    {
        $sellerCategoryIds = auth()->user()->seller->allowedRootCategoryIds();
        $categories = Category::select('name', DB::raw('(SELECT count(id) from `products` WHERE products.category_id = categories.id) AS product_count'))
            ->whereIn('id', $sellerCategoryIds)
            ->orderBy('id', 'ASC')->get();
        return CommonHelper::responseWithData($categories);
    }

    public function doLanguageChange(Request $request)
    {
        Session::put('lang', $request->language);

        return response()->json(['status' => true]);
    }

    public function createSlug($text)
    {
        $slug = CommonHelper::slugify($text);
        return CommonHelper::responseWithData($slug);
    }

    public function getTopNotifications()
    {
        // Seller users: their seller's, filtered by their permissions, with their own read state.
        $user = auth()->user();
        $unReadCount = \App\Support\PanelNotificationAccess::unreadCount($user);
        $notifications = \App\Support\PanelNotificationAccess::query($user)->orderBy('panel_notifications.created_at', 'DESC')->get();

        $data = array();
        $data['unread'] = $unReadCount;
        $data['notifications'] = $notifications;
        return CommonHelper::responseWithData($data);
    }

    public function markAsReadNotifications(Request $request)
    {
        // Seller users mark only their own read state (never their seller's).
        \App\Support\PanelNotificationAccess::markRead(auth()->user(), $request->input('id'));
        return CommonHelper::responseWithData('notification_mark_as_read_successfully');
    }

    public function getOrders(Request $request)
    {
        $seller_id = auth()->user()->seller->id;

        $useContentLanguage = $request->header('Content-Language') !== null
            && trim((string) $request->header('Content-Language')) !== '';
        if ($useContentLanguage) {
            $langCode = app()->has('lang_code') ? app('lang_code') : 'en';
            app()->setLocale($langCode);
        }

        $limit = (int) $request->input('limit') > 0 ? min((int) $request->input('limit'), 1000) : null; // a given value is clamped; none = the whole list
        $offset = ($request->offset) ?? 0;
        $filter = $request->search; // Filter query

        $startDate = Carbon::parse($request->input('startDate'))->startOfDay();
        $endDate = Carbon::parse($request->input('endDate'))->endOfDay();

        $startDeliveryDate = Carbon::parse($request->input('startDeliveryDate'))->startOfDay();
        $endDeliveryDate = Carbon::parse($request->input('endDeliveryDate'))->endOfDay();

        $orders = Order::select(
            'orders.*',
            'orders.id as order_id',
            'delivery_boys.name as delivery_boy_name',
            'sellers.name as seller_name',
            'users.name as user_name',
            'order_items.active_status as order_status'
        )
            ->leftJoin('order_items', 'order_items.order_id', '=', 'orders.id')
            ->leftJoin('user_addresses as address', 'orders.address_id', '=', 'address.id')
            ->leftJoin('users', 'orders.user_id', '=', 'users.id')
            ->leftJoin('product_variants', 'order_items.product_variant_id', '=', 'product_variants.id')
            ->leftJoin('products', 'product_variants.product_id', '=', 'products.id')
            ->leftJoin('delivery_boys', 'orders.delivery_boy_id', '=', 'delivery_boys.id')
            ->leftJoin('sellers', 'order_items.seller_id', '=', 'sellers.id')
            ->where('order_items.seller_id', $seller_id)
            ->where('orders.order_type', 'doorstep');

        if (isset($request->startDate) && $request->startDate != "" && isset($request->endDate) && $request->endDate != "") {
            $orders = $orders->whereBetween('order_items.created_at', [$startDate, $endDate]);
        }

        if (isset($request->startDeliveryDate) && $request->startDeliveryDate != "" && isset($request->endDeliveryDate) && $request->endDeliveryDate != "") {
            // Convert start and end dates from request to Y-m-d format
            $startDeliveryDate = date('Y-m-d', strtotime($request->startDeliveryDate));
            $endDeliveryDate = date('Y-m-d', strtotime($request->endDeliveryDate));

            // Define a callback function to extract and format the delivery_time date
            $orders = $orders->where(function ($query) use ($startDeliveryDate, $endDeliveryDate) {
                $query->whereRaw("STR_TO_DATE(SUBSTRING_INDEX(orders.delivery_time, ' ', 1), '%d-%m-%Y') BETWEEN ? AND ?", [$startDeliveryDate, $endDeliveryDate]);
            });
        }

        if (isset($request->status) && $request->status != "" && $request->status != 0) {
            $orders = $orders->where('orders.active_status', $request->status);
        }

        // Apply filter to all columns in all joined tables
        if ($filter) {
            $columns = [
                'orders.payment_method',
                'orders.id',
                'orders.mobile',
                'delivery_boys.name',
                'orders.delivery_charge',
                'orders.wallet_balance',
                'orders.remaining_final',
                'orders.total',
                'orders.delivery_time',
                'sellers.name',
                'users.name',
                'order_items.active_status',
                'products.name'
                // Add more columns as needed
            ];

            $orders = $orders->where(function ($query) use ($filter, $columns) {
                foreach (CommonHelper::searchableOrderColumns($columns) as $column) {
                    $query->orWhere($column, 'like', "%{$filter}%");
                }
            });
        }

        $totalOrder = $orders->groupBy('orders.id')->get()->count();

        if (isset($limit) && $limit > 0) {
            $orders = $orders->groupBy('orders.id')->orderBy('orders.id', 'DESC')->skip($offset)->take($limit)->get();
        } else {
            $orders = $orders->groupBy('orders.id')->orderBy('orders.id', 'DESC')->get();
        }
        // Add OTP value dynamically based on setting
        $generate_otp = Setting::get_value("generate_otp");
        foreach ($orders as $order) {
            // The seller never sees the delivery OTP: they type the one the customer reads out to mark Delivered.
            $order->otp_required = ($generate_otp == 1 && !empty($order->otp)) ? 1 : 0;
            $order->otp = 0;
            if (!CommonHelper::sellerMaySeeCustomerDetails()) {
                CommonHelper::maskCustomerDetails($order); // the admin's per-seller "customer details" switch is off
            }
            $order->order_status_name = OrderStatusList::getTranslatedName((int) $order->active_status);
        }
        $item_limit = ($request->item_limit);
        $item_offset = ($request->item_offset) ?? 0;
        $order_items = Order::select(
            'order_items.*',
            DB::raw('(SELECT short_code FROM attribute_values WHERE attribute_values.attribute_id = product_variants.stock_unit_id LIMIT 1) AS short_code'),
            DB::raw('(SELECT value FROM attribute_values WHERE attribute_values.id = product_variants.attribute_value_id LIMIT 1) AS value'),
            'orders.mobile',
            'orders.total',
            'orders.delivery_charge',
            'orders.discount',
            'orders.promo_code',
            'orders.promo_discount',
            'orders.wallet_balance',
            'orders.final_total',
            'remaining_final',
            'orders.payment_method',
            'orders.address',
            'orders.delivery_time',
            'users.name as user_name',
            'order_items.status as order_status',
            'sellers.name as seller_name'
        )
            ->leftJoin('order_items', 'order_items.order_id', '=', 'orders.id')
            ->leftJoin('users', 'orders.user_id', '=', 'users.id')
            ->leftJoin('product_variants', 'order_items.product_variant_id', '=', 'product_variants.id')
            ->leftJoin('products', 'product_variants.product_id', '=', 'products.id')
            ->leftJoin('delivery_boys', 'orders.delivery_boy_id', '=', 'delivery_boys.id')
            ->leftJoin('sellers', 'order_items.seller_id', '=', 'sellers.id')
            ->where('order_items.seller_id', $seller_id);

        if (isset($request->startDate) && $request->startDate != "" && isset($request->endDate) && $request->endDate != "") {
            $order_items = $order_items->whereBetween('order_items.created_at', [$startDate, $endDate]);
        }

        if (isset($request->startDeliveryDate) && $request->startDeliveryDate != "" && isset($request->endDeliveryDate) && $request->endDeliveryDate != "") {
            // Convert start and end dates from request to Y-m-d format
            $startDeliveryDate = date('Y-m-d', strtotime($request->startDeliveryDate));
            $endDeliveryDate = date('Y-m-d', strtotime($request->endDeliveryDate));

            // Define a callback function to extract and format the delivery_time date
            $order_items = $order_items->where(function ($query) use ($startDeliveryDate, $endDeliveryDate) {
                $query->whereRaw("STR_TO_DATE(SUBSTRING_INDEX(orders.delivery_time, ' ', 1), '%d-%m-%Y') BETWEEN ? AND ?", [$startDeliveryDate, $endDeliveryDate]);
            });
        }

        if (isset($request->status) && $request->status != "" && $request->status != 0) {
            $order_items = $order_items->where('orders.active_status', $request->status);
        }
        // Apply filter to all columns in all joined tables
        if ($filter) {
            $columns = [
                'orders.payment_method',
                'orders.id',
                'orders.mobile',
                'delivery_boys.name',
                'orders.delivery_charge',
                'orders.wallet_balance',
                'orders.remaining_final',
                'orders.total',
                'orders.delivery_time',
                'sellers.name',
                'users.name',
                'order_items.active_status',
                'products.name',
                'order_items.id',
                'order_items.is_credited'
            ];

            $order_items = $order_items->where(function ($query) use ($filter, $columns) {
                foreach (CommonHelper::searchableOrderColumns($columns) as $column) {
                    $query->orWhere($column, 'like', "%{$filter}%");
                }
                $loweredFilter = strtolower($filter);
                if ($loweredFilter == "credited") {
                    $query->orWhere('order_items.is_credited', 1);
                } elseif ($loweredFilter == "not credited" || $loweredFilter == "not_credited" || $loweredFilter == "notcredited") {
                    $query->orWhere('order_items.is_credited', 0);
                }
            });
        }

        $totalOrderItem = $order_items->count();
        if (isset($item_limit) && $item_limit > 0) {
            $order_items = $order_items->orderBy('order_items.id', 'DESC')->skip($item_offset)->take($item_limit)->get();
        } else {
            $order_items = $order_items->orderBy('order_items.id', 'DESC')->get();
        }

        $hideCustomer = !CommonHelper::sellerMaySeeCustomerDetails(); // the admin's per-seller "customer details" switch
        foreach ($order_items as $item) {
            $item->order_status_name = OrderStatusList::getTranslatedName((int) $item->active_status);
            if ($hideCustomer) {
                CommonHelper::maskCustomerDetails($item);
            }
        }

        $statusOrderCount = CommonHelper::getStatusOrderCount($seller_id, 'doorstep')->toArray() ?? [];
        array_unshift($statusOrderCount, array("id" => 0, "status" => "All Orders", "order_count" => $totalOrder));

        if ($useContentLanguage) {
            $statusOrderCount = array_map(function ($row) {
                $statusName = ($row['id'] ?? null) === 0 ? __('all_orders') : OrderStatusList::getTranslatedName((int) $row['id']);
                return array_merge($row, ['status_name' => $statusName]);
            }, $statusOrderCount);
        }

        if ($orders) {
            $data = array(
                "status_order_count" => $statusOrderCount,
                "orders" => $orders,
                "total_order_item" => $totalOrderItem,
                "order_items" => $order_items
            );
            return CommonHelper::responseWithData($data, $totalOrder);
        } else {
            return CommonHelper::responseSuccess('order_not_found_3');
        }
    }

    public function getSelfPickupOrders(Request $request)
    {
        $seller_id = auth()->user()->seller->id;

        $useContentLanguage = $request->header('Content-Language') !== null
            && trim((string) $request->header('Content-Language')) !== '';
        if ($useContentLanguage) {
            $langCode = app()->has('lang_code') ? app('lang_code') : 'en';
            app()->setLocale($langCode);
        }

        $limit = min(max((int) $request->input('per_page', 10), 1), 1000); // clamped: a caller cannot ask for every row
        $offset = (($request->input('page', 1)) - 1) * $limit;
        $filter = $request->input('search', '');

        $startDate = Carbon::parse($request->input('startDate'))->startOfDay();
        $endDate = Carbon::parse($request->input('endDate'))->endOfDay();

        $orders = Order::select(
            'orders.*',
            'orders.id as order_id',
            'orders.active_status',
            'orders.additional_charges',
            'sellers.name as seller_name',
            'users.name as user_name',
            'order_items.active_status as order_status'
        )
            ->leftJoin('order_items', 'order_items.order_id', '=', 'orders.id')
            ->leftJoin('users', 'orders.user_id', '=', 'users.id')
            ->leftJoin('product_variants', 'order_items.product_variant_id', '=', 'product_variants.id')
            ->leftJoin('products', 'product_variants.product_id', '=', 'products.id')
            ->leftJoin('sellers', 'order_items.seller_id', '=', 'sellers.id')
            ->where('order_items.seller_id', $seller_id)
            ->where('orders.order_type', 'selfpickup');

        if (isset($request->startDate) && $request->startDate != "" && isset($request->endDate) && $request->endDate != "") {
            $orders = $orders->whereBetween('order_items.created_at', [$startDate, $endDate]);
        }

        if (isset($request->status) && $request->status != "" && $request->status != 0) {
            $orders = $orders->where('orders.active_status', $request->status);
        }

        if ($filter) {
            $columns = [
                'orders.payment_method',
                'orders.id',
                'orders.mobile',
                'orders.delivery_charge',
                'orders.wallet_balance',
                'orders.remaining_final',
                'orders.total',
                'orders.delivery_time',
                'sellers.name',
                'users.name',
                'order_items.active_status',
                'products.name'
            ];

            $orders = $orders->where(function ($query) use ($filter, $columns) {
                foreach (CommonHelper::searchableOrderColumns($columns) as $column) {
                    $query->orWhere($column, 'like', "%{$filter}%");
                }
            });
        }

        $orders = $orders->orderBy('orders.id', 'DESC')->groupBy('orders.id');

        $totalOrder = $orders->get()->count();
        $generate_otp = Setting::get_value("generate_otp");
        $orders = $orders->skip($offset)->take($limit)->get()->map(function ($order) use ($generate_otp, $seller_id) {
            $orderStatusName = OrderStatusList::getTranslatedName((int)($order->active_status ?? 0));
            $order = $order->toArray(); // important

            $order['created_at'] = CommonHelper::formatDateTime($order['created_at']);
            $order['updated_at'] = CommonHelper::formatDateTime($order['updated_at']);
            $order['otp_required'] = ($generate_otp == 1 && !empty($order['otp'])) ? 1 : 0; // the seller never sees the delivery OTP
            $order['otp'] = 0;
            $order['order_status_name'] = $orderStatusName;
            $order['total_items'] = OrderItem::where('order_id', $order['id'])->where('seller_id', $seller_id)->count();

            if (!empty($order['additional_charges'])) {
                if (is_string($order['additional_charges'])) {
                    $decoded = json_decode($order['additional_charges'], true);
                    $order['additional_charges'] = (is_array($decoded)) ? $decoded : [];
                } elseif (!is_array($order['additional_charges'])) {
                    $order['additional_charges'] = [];
                }
            } else {
                $order['additional_charges'] = [];
            }
            if (!CommonHelper::sellerMaySeeCustomerDetails()) {
                $order = CommonHelper::maskCustomerArray($order); // customer details switch is off
            }
            return $order;
        });

        $item_limit = $request->input('item_per_page', 10);
        $item_offset = (($request->input('item_page', 1)) - 1) * $item_limit;

        $order_items = Order::select(
            'order_items.*',
            'orders.mobile',
            'orders.total',
            'orders.delivery_charge',
            'orders.discount',
            'orders.promo_code',
            'orders.promo_discount',
            'orders.wallet_balance',
            'orders.final_total',
            'remaining_final',
            'orders.payment_method',
            'orders.delivery_time',
            'users.name as user_name',
            'order_items.status as order_status',
            'sellers.name as seller_name'
        )
            ->leftJoin('order_items', 'order_items.order_id', '=', 'orders.id')
            ->leftJoin('users', 'orders.user_id', '=', 'users.id')
            ->leftJoin('product_variants', 'order_items.product_variant_id', '=', 'product_variants.id')
            ->leftJoin('products', 'product_variants.product_id', '=', 'products.id')
            ->leftJoin('sellers', 'order_items.seller_id', '=', 'sellers.id')
            ->where('order_items.seller_id', $seller_id)
            ->where('orders.order_type', 'selfpickup');

        if (isset($request->startDate) && $request->startDate != "" && isset($request->endDate) && $request->endDate != "") {
            $order_items = $order_items->whereBetween('order_items.created_at', [$startDate, $endDate]);
        }

        if (isset($request->status) && $request->status != "" && $request->status != 0) {
            $order_items = $order_items->where('orders.active_status', $request->status);
        }

        if ($filter) {
            $columns = [
                'orders.payment_method',
                'orders.id',
                'orders.mobile',
                'orders.delivery_charge',
                'orders.wallet_balance',
                'orders.remaining_final',
                'orders.total',
                'orders.delivery_time',
                'sellers.name',
                'users.name',
                'order_items.active_status',
                'products.name',
                'order_items.id',
                'order_items.is_credited'
            ];

            $order_items = $order_items->where(function ($query) use ($filter, $columns) {
                foreach (CommonHelper::searchableOrderColumns($columns) as $column) {
                    $query->orWhere($column, 'like', "%{$filter}%");
                }
                $loweredFilter = strtolower($filter);
                if ($loweredFilter == "credited") {
                    $query->orWhere('order_items.is_credited', 1);
                } elseif ($loweredFilter == "not credited" || $loweredFilter == "not_credited" || $loweredFilter == "notcredited") {
                    $query->orWhere('order_items.is_credited', 0);
                }
            });
        }

        $totalOrderItem = $order_items->count();
        $order_items = $order_items->orderBy('order_items.id', 'DESC')->skip($item_offset)->take($item_limit)->get();
        $order_items = $order_items->map(function ($item) {
            $orderStatusName = OrderStatusList::getTranslatedName((int)($item->active_status ?? 0));
            $item = $item->toArray(); // important

            $item['created_at'] = CommonHelper::formatDateTime($item['created_at']);
            $item['updated_at'] = CommonHelper::formatDateTime($item['updated_at']);
            $item['order_status_name'] = $orderStatusName;

            if (!CommonHelper::sellerMaySeeCustomerDetails()) {
                $item = CommonHelper::maskCustomerArray($item); // customer details switch is off
            }
            return $item;
        });

        $statusOrderCount = CommonHelper::getStatusOrderCount($seller_id, 'selfpickup')->toArray() ?? [];
        array_unshift($statusOrderCount, array("id" => 0, "status" => "All Orders", "order_count" => $totalOrder));

        if ($useContentLanguage) {
            $statusOrderCount = array_map(function ($row) {
                $statusName = ($row['id'] ?? null) === 0 ? __('all_orders') : OrderStatusList::getTranslatedName((int) $row['id']);
                return array_merge($row, ['status_name' => $statusName]);
            }, $statusOrderCount);
        }

        if ($orders) {
            $data = array(
                "status_order_count" => $statusOrderCount,
                "orders" => $orders,
                "total_order_item" => $totalOrderItem,
                "order_items" => $order_items,
                "orders_total" => $totalOrder
            );
            return CommonHelper::responseWithData($data, $totalOrder);
        } else {
            return CommonHelper::responseSuccess('order_not_found_3');
        }
    }

    public function getOrder(Request $request)
    {
        // A seller may open an order only when it holds at least one of this seller's items.
        $sellerId = auth()->user()->seller->id ?? 0;
        if (!OrderItem::where('order_id', $request->order_id)->where('seller_id', $sellerId)->exists()) {
            return CommonHelper::responseError('order_not_found_3');
        }
        $data = CommonHelper::getOrderDetails($request->order_id);
        // The delivery OTP proves the customer is receiving the parcel: this view returned it to the seller. Only a seller
        // the admin gave the "view order OTP" switch sees it; the others get otp_required (as the orders list does).
        // Items are already limited to this seller's by getOrderDetails.
        if (!empty($data['order']) && !CommonHelper::sellerMaySeeCustomerDetails()) {
            CommonHelper::maskCustomerDetails($data['order']);
            foreach (($data['order_items'] ?? []) as $maskedItem) {
                CommonHelper::maskCustomerDetails($maskedItem);
            }
        }
        if (!empty($data['order'])) {
            $sellerMayViewOtp = (int) (optional(auth()->user()->seller)->view_order_otp ?? 0) === 1;
            if (!$sellerMayViewOtp) {
                $data['order']->otp_required = (Setting::get_value('generate_otp') == 1 && !empty($data['order']->otp)) ? 1 : 0;
                $data['order']->otp = 0;
            }
        }
        return CommonHelper::responseWithData($data);
    }

    public function getOrderStatus(Request $request)
    {
        return app(OrderStatusApiController::class)->getOrderStatus($request);
    }

    public function getCategories(Request $request)
    {
        $seller = auth()->user()->seller;
        $category_id = $request->get('category_id', 0);
        if (isset($request->category_id)) {
            // Sub-categories: only those the seller may use (Seller::allowedCategoryIds).
            $categories = Category::where('parent_id', $category_id)->whereIn('id', $seller->allowedCategoryIds())->orderBy('name', 'ASC')->get();
        } else {
            $categories = Category::whereIn('id', $seller->allowedCategoryIds())->where('parent_id', $category_id)->orderBy('name', 'ASC')->get();
        }
        return CommonHelper::responseWithData($categories);
    }

    public function getReturnRequests()
    {
        $seller_id = auth()->user()->seller->id;
        $ReturnRequests = ReturnRequest::select(
            'return_requests.*',
            'users.name',
            'order_items.product_variant_id',
            'order_items.quantity',
            'order_items.price',
            'order_items.discounted_price',
            'order_items.product_name',
            'order_items.variant_name'
        )
            ->leftJoin('users', 'return_requests.user_id', '=', 'users.id')
            ->leftJoin('order_items', 'return_requests.order_item_id', '=', 'order_items.id')
            ->leftJoin('products', 'return_requests.product_id', '=', 'products.id')
            ->leftJoin('product_variants', 'return_requests.product_variant_id', '=', 'product_variants.id')
            ->where('products.seller_id', $seller_id)
            ->orderBy('return_requests.id', 'DESC')
            ->get();
        if (!CommonHelper::sellerMaySeeCustomerDetails()) {
            foreach ($ReturnRequests as $returnRequest) {
                CommonHelper::maskCustomerDetails($returnRequest); // customer details switch is off
            }
        }
        return CommonHelper::responseWithData($ReturnRequests);
    }

    public function getProductSalesReport(Request $request)
    {
        $seller_id = auth()->user()->seller->id;
        $startDate = Carbon::parse($request->input('startDate'))->startOfDay();
        $endDate = Carbon::parse($request->input('endDate'))->endOfDay();
        $productSalesQuery = OrderItem::select(
            'product_variants.product_id',
            'products.name as product_name',
            'sellers.name as seller_name',
            'product_variants.measurement',
            DB::raw('(SELECT short_code FROM attribute_values WHERE attribute_values.attribute_id = product_variants.stock_unit_id LIMIT 1) AS unit_name'),
            'order_items.*',
            'orders.*',
            DB::raw('(SELECT COUNT(order_items.product_variant_id) FROM order_items WHERE product_variants.id = order_items.product_variant_id) as total_sales'),
            DB::raw('(SELECT SUM(order_items.sub_total) FROM `order_items` WHERE product_variants.id = order_items.product_variant_id) as total_price')
        )
            ->leftJoin('orders', 'order_items.order_id', '=', 'orders.id')
            ->leftJoin('product_variants', 'order_items.product_variant_id', '=', 'product_variants.id')
            ->leftJoin('products', 'product_variants.product_id', '=', 'products.id')
            ->leftJoin('sellers', 'products.seller_id', '=', 'sellers.id')
            ->where('products.seller_id', $seller_id)
            ->whereIn('orders.active_status', [OrderStatusList::$delivered, OrderStatusList::$selfPickupPicked])
            ->whereBetween('order_items.created_at', [$startDate, $endDate])
            ->orderBy('order_items.id', 'DESC')
            ->groupBy('product_variants.id');
        // paginate() would count via a subquery of the grouped select, which has duplicate column
        // names (order_items.* + orders.*), so count the grouped rows directly.
        $total = (clone $productSalesQuery)->toBase()->cloneWithout(['columns', 'groups', 'orders'])
            ->cloneWithoutBindings(['select'])->distinct()->count('product_variants.id');
        $ProductSalesReports = $productSalesQuery
            ->forPage(max(1, (int) $request->input('page', 1)), min(100, max(1, (int) $request->input('per_page', 10))))
            ->get();
        foreach ($ProductSalesReports as $reportRow) {
            $reportRow->otp = 0; // the row carries orders.*: the delivery OTP is never the seller's to see
        }
        if (!CommonHelper::sellerMaySeeCustomerDetails()) {
            foreach ($ProductSalesReports as $reportRow) {
                CommonHelper::maskCustomerDetails($reportRow); // the row carries orders.* (mobile, address, ...)
            }
        }
        return CommonHelper::responseWithData($ProductSalesReports, $total);
    }

    public function getSalesReport(Request $request)
    {
        $seller_id = auth()->user()->seller->id;

        $startDate = $request->filled('startDate')
            ? Carbon::parse($request->input('startDate'))->startOfDay()
            : null;
        $endDate = $request->filled('endDate')
            ? Carbon::parse($request->input('endDate'))->endOfDay()
            : null;

        $categories = CommonHelper::getSellerCategories($seller_id);

        $SalesReports = OrderItem::select(
            'order_items.id',
            'order_items.sub_total as total', // this seller's own line, not the whole (maybe multi-seller) order
            'order_items.seller_id',
            'order_items.sub_total',
            'orders.user_id',
            'orders.mobile',
            'products.name as product_name',
            'order_items.sub_total as final_total',
            'orders.address',
            'users.name as user_name',
            'order_items.status',
            DB::raw('DATE_FORMAT(order_items.created_at,"%d-%m-%Y") as added_date')
        )
            ->leftJoin('users', 'order_items.user_id', '=', 'users.id')
            ->leftJoin('product_variants', 'order_items.product_variant_id', '=', 'product_variants.id')
            ->leftJoin('products', 'product_variants.product_id', '=', 'products.id')
            ->leftJoin('orders', 'order_items.order_id', '=', 'orders.id')
            ->where('products.seller_id', $seller_id)
            ->where(function ($query) {
                $query->where('orders.active_status', OrderStatusList::$delivered)
                    ->orWhere('orders.active_status', OrderStatusList::$selfPickupPicked);
            });

        if ($startDate && $endDate) {
            $SalesReports = $SalesReports->whereBetween('order_items.created_at', [$startDate, $endDate]);
        }

        if (isset($request->category) && $request->category != "") {
            $SalesReports = $SalesReports->where('products.category_id', $request->category);
        }

        // Sum over ALL matching rows, not just the current page
        $finalTotalSum = (float) (clone $SalesReports)->sum('order_items.sub_total');
        $SalesReports = $SalesReports->orderBy('order_items.id', 'DESC')
            ->paginate(min(100, max(1, (int) $request->input('per_page', 10))));
        $total = $SalesReports->total();

        $hideCustomer = !CommonHelper::sellerMaySeeCustomerDetails();
        $SalesReports = $SalesReports->getCollection()->map(function (OrderItem $oi) use ($hideCustomer) {
            if ($hideCustomer) {
                CommonHelper::maskCustomerDetails($oi); // customer details switch is off
            }
            $row = $oi->toArray();
            $rawAddedDate = $oi->getAttributes()['added_date'] ?? null;
            if ($rawAddedDate !== null && $rawAddedDate !== '') {
                $row['added_date'] = CommonHelper::formatDate($rawAddedDate);
            }
            return $row;
        });

        $data = [
            "categories"   => $categories,
            "salesReports" => $SalesReports,
            "final_total_sum" => $finalTotalSum
        ];

        return CommonHelper::responseWithData($data, $total);
    }

    public function getReports(Request $request)
    {
        try {
            $sellerId = auth()->user()->seller->id;

            // Build query with joins to get customer information
            $query = DB::table('pos_orders')
                ->select(
                    'pos_orders.*',
                    DB::raw('CASE
                        WHEN pos_orders.pos_user_id IS NOT NULL THEN pos_users.name
                        WHEN pos_orders.user_id IS NOT NULL THEN users.name
                        ELSE "Cash Sale"
                    END as customer_name'),
                    DB::raw('CASE
                        WHEN pos_orders.pos_user_id IS NOT NULL THEN pos_users.phone
                        WHEN pos_orders.user_id IS NOT NULL THEN users.mobile
                        ELSE NULL
                    END as customer_mobile')
                )
                ->leftJoin('pos_users', 'pos_orders.pos_user_id', '=', 'pos_users.id')
                ->leftJoin('users', 'pos_orders.user_id', '=', 'users.id')
                ->where('pos_orders.store_id', $sellerId);

            // Seller users: only their own bills (pos_orders.admin_id; older bills without one are the owner's).
            $user = auth()->user();
            if (method_exists($user, 'isSellerUser') && $user->isSellerUser()) {
                $query->where('pos_orders.admin_id', $user->id);
            }

            // Search: bill number, customer name or mobile.
            $search = trim((string) $request->input('search', ''));
            if ($search !== '') {
                $like = '%' . CommonHelper::escapeLike($search) . '%';
                $billNo = preg_replace('/^(pos|#)\s*/i', '', $search);
                $query->where(function ($q) use ($like, $billNo) {
                    if (ctype_digit($billNo)) {
                        $q->orWhere('pos_orders.id', (int) $billNo);
                    }
                    $q->orWhere('pos_users.name', 'like', $like)->orWhere('pos_users.phone', 'like', $like)
                        ->orWhere('users.name', 'like', $like)->orWhere('users.mobile', 'like', $like);
                });
            }

            // Apply date range filter if provided
            if ($request->has('startDate') && $request->has('endDate') && !empty($request->startDate) && !empty($request->endDate)) {
                $startDate = $request->startDate . ' 00:00:00';
                $endDate = $request->endDate . ' 23:59:59';
                $query->whereBetween('pos_orders.created_at', [$startDate, $endDate]);
            }

            // Apply payment method filter if provided
            if ($request->has('payment_method') && !empty($request->payment_method)) {
                $query->where('pos_orders.payment_method', $request->payment_method);
            }

            // Summary covers ALL matching orders (not just the current page), so compute it in SQL
            $totals = (clone $query)->reorder()->select(
                DB::raw('COUNT(*) as total_orders'),
                DB::raw('COALESCE(SUM(pos_orders.total_amount), 0) as total_amount'),
                DB::raw("COALESCE(SUM(CASE WHEN pos_orders.payment_method = 'cash' THEN pos_orders.total_amount END), 0) as cash_payments"),
                DB::raw("COALESCE(SUM(CASE WHEN pos_orders.payment_method = 'card' THEN pos_orders.total_amount END), 0) as card_payments"),
                DB::raw("COALESCE(SUM(CASE WHEN pos_orders.payment_method = 'upi' THEN pos_orders.total_amount END), 0) as upi_payments")
            )->first();

            // One page at a time; newest first unless sort_by (id | created_at | total_amount | payment_method) / sort_dir.
            $perPage = min(100, max(1, (int) $request->input('per_page', 10)));
            $sortBy = in_array($request->input('sort_by'), ['id', 'created_at', 'total_amount', 'payment_method'], true)
                ? $request->input('sort_by') : 'created_at';
            $sortDir = strtolower((string) $request->input('sort_dir')) === 'asc' ? 'asc' : 'desc';
            $orders = $query->orderBy('pos_orders.' . $sortBy, $sortDir)->orderBy('pos_orders.id', $sortDir)
                ->forPage(max(1, (int) $request->input('page', 1)), $perPage)
                ->get();

            // Transform data to include order information
            $orders = $orders->map(function ($order) {
                return [
                    'id' => $order->id,
                    'pos_user_id' => $order->pos_user_id,
                    'user_id' => $order->user_id,
                    'store_id' => $order->store_id,
                    'customer_name' => $order->customer_name,
                    'customer_mobile' => $order->customer_mobile,
                    'total_amount' => $order->total_amount,
                    'payment_method' => $order->payment_method,
                    'created_at' => CommonHelper::formatDate($order->created_at),
                    'updated_at' => $order->updated_at
                ];
            });

            // Add summary data
            $summary = [
                'total_orders' => (int) $totals->total_orders,
                'total_amount' => $totals->total_amount,
                'cash_payments' => $totals->cash_payments,
                'card_payments' => $totals->card_payments,
                'upi_payments' => $totals->upi_payments,
            ];

            return response()->json([
                'status' => true,
                'total' => (int) $totals->total_orders,
                'data' => $orders,
                'summary' => $summary
            ]);
        } catch (\Exception $e) {
            Log::error("Error fetching POS reports: " . $e->getMessage());
            return response()->json([
                'status' => false,
                'message' => __('something_went_wrong_while_fetching_pos_reports'),
            ], 500);
        }
    }

    /* thermal print */
    public function thermalPrint(Request $request)
    {
        try {

            $seller = auth()->user()->seller;
            $sellerId = $seller->id;

            // order_id required
            if (!$request->order_id) {
                return response()->json([
                    'status' => false,
                    'message' => __('order_id_is_required_for_printing')
                ], 422);
            }

            $orderId = $request->order_id;


            //ORDER DATA
            $order = DB::table('pos_orders')
                ->where('id', $orderId)
                ->where('store_id', $sellerId)
                ->first();

            if (!$order) {
                return response()->json([
                    'status' => false,
                    'message' => __('order_not_found_3')
                ], 404);
            }

            // ORDER ITEMS
            $items = DB::table('pos_order_items as items')
                ->join('products', 'items.product_id', '=', 'products.id')
                ->select(
                    'products.name as product_name',
                    'items.unit_price',
                    'items.quantity',
                    'items.total_price'
                )
                ->where('items.pos_order_id', $orderId)
                ->get();

            //ADDITIONAL CHARGES

            $charges = DB::table('pos_additional_charges')
                ->where('pos_order_id', $orderId)
                ->select('charge_name', 'amount')
                ->get();


            //  RESPONSE FORMAT
            $orderData = [
                'order_id' => $order->id,
                'created_at' => $order->created_at,
                'payment_method' => $order->payment_method,

                'discount_amount' => $order->discount_amount,
                'discount_percentage' => $order->discount_percentage,

                'items' => $items->map(function ($i) {
                    return [
                        'name' => $i->product_name,
                        'unit_price' => $i->unit_price,
                        'qty' => $i->quantity,
                        'subtotal' => $i->total_price,
                    ];
                })->values(),

                'total_qty' => $items->sum('quantity'),
                'items_total' => $items->sum('total_price'),

                'additional_charges' => $charges,

                'grand_total' =>
                $items->sum('total_price')
                    - $order->discount_amount
                    + $charges->sum('amount'),
            ];

            // Logo and paper width come from the seller's POS invoice settings (same keys as before). `pos_settings`
            // (added) carries the other POS options; `invoice_url` is a signed link to the printable POS invoice.
            $raw = \App\Services\InvoiceSettingsService::sellerRaw((int) $sellerId);
            $pos = \App\Services\InvoiceSettingsService::posConfigForSeller((int) $sellerId);
            $posLogo = (string) ($raw['pos_logo'] ?? '');
            return response()->json([
                'status' => true,
                'seller' => [
                    'name' => $seller->store_name ?? $seller->name,
                    'email' => $seller->email,
                    'mobile' => $seller->mobile,
                    'invoice_logo' => $posLogo !== '' ? \App\Helpers\MediaStorage::url($posLogo) : null,
                    'thermal_paper_width' => (int) $pos['width'],
                ],
                'pos_settings' => array_merge(array_diff_key($pos, ['logo' => 1]), [
                    'logo_url' => !empty($pos['show_logo']) ? \App\Services\InvoiceSettingsService::screenUrl($pos['logo']) : null,
                ]),
                'invoice_url' => \Illuminate\Support\Facades\URL::temporarySignedRoute('pos.invoice', now()->addMinutes(10), array_filter(['id' => $order->id, 'a' => (int) (auth()->id() ?? 0), 'lang' => \App\Helpers\CommonHelper::documentLocale()])),
                'order' => $orderData
            ]);
        } catch (\Exception $e) {

            Log::error('Thermal Print Error: ' . $e->getMessage());

            return response()->json([
                'status' => false,
                'message' => __('thermal_print_failed'),
            ], 500);
        }
    }

    /**
     * Get items for a specific POS order
     */
    public function getOrderItems($orderId)
    {
        try {
            $sellerId = auth()->user()->seller->id;

            // Check if the order belongs to this seller
            $order = DB::table('pos_orders')
                ->where('id', $orderId)
                ->where('store_id', $sellerId)
                ->first();

            if (!$order) {
                return response()->json([
                    'status' => false,
                    'message' => __('order_not_found_or_does_not_belong_to_this_seller')
                ], 404);
            }

            // Get order items
            $orderItems = DB::table('pos_order_items')
                ->select(
                    'pos_order_items.*',
                    'products.name as product_name'
                )
                ->leftJoin('products', 'pos_order_items.product_id', '=', 'products.id')
                ->where('pos_order_items.pos_order_id', $orderId)
                ->get();

            return response()->json([
                'status' => true,
                'data' => $orderItems
            ]);
        } catch (\Exception $e) {
            Log::error("Error fetching order items: " . $e->getMessage());
            return response()->json([
                'status' => false,
                'message' => __('something_went_wrong_while_fetching_order_items'),
            ], 500);
        }
    }

    public function getSettings()
    {
        $variables = array(
            "app_name",
            "support_number",
            "support_email",
            "current_version",
            "minimum_version_required",
            "is_version_system_on",
            "ios_is_version_system_on",
            "currency",
            "currency_code",
            "decimal_point",
            "low_stock_limit",
            "app_mode_seller",
            "privacy_policy_seller",
            "terms_conditions_seller",
            "google_place_api_key",
            "app_mode_seller",
            "app_mode_seller_remark",
            "self_pickup_mode"
        );
        $settings = CommonHelper::getSettings($variables);
        $settings = CommonHelper::resolveTranslatedSettings($settings);
        $settings["allPermissions"] = auth()->user()->allPermissions;
        // The store's Maps key goes only to the owner and to staff who can edit the store settings.
        if (auth()->user()->isSellerUser() && !in_array('seller_settings_update', (array) $settings["allPermissions"], true)) {
            $settings["google_place_api_key"] = '';
        }
        // The login's seller (a seller user's employer, see App\Models\Admin::seller), read once.
        $seller = auth()->user()->seller;
        $settings["view_customer_detail"] = $seller->customer_privacy ?? null;
        $settings["assign_delivery_boy"] = $seller->assign_delivery_boy ?? null;
        $settings["view_order_otp"] = $seller->view_order_otp ?? null;
        $settings["change_order_status_delivered"] = $seller->change_order_status_delivered ?? null;
        $settings["map_provider"] = CommonHelper::activeMapProvider(); // 'google' or 'osm'
        $settings["demo_mode"] = (config('runtime.demo_mode') ?? 0);
        $settings["is_demo_mode_on"] = isDemoModeOn();
        if (!empty($settings)) {
            $payload = CommonHelper::responseWithData($settings)->getData(true);
            $payload['realtime'] = \App\Support\Realtime::forPartner();
            return response()->json($payload);
        } else {
            return CommonHelper::responseError('no_settings_found_2');
        }
    }
    public function getPrivacyPolicy()
    {
        $variables = array(
            "privacy_policy_seller",
            "terms_conditions_seller",
        );
        $settings = CommonHelper::getSettings($variables);
        $settings = CommonHelper::resolveTranslatedSettings($settings);
        if (!empty($settings)) {
            return CommonHelper::responseWithData($settings);
        } else {
            return CommonHelper::responseError('no_settings_found_2');
        }
    }

    public function getPolicies(Request $request)
    {
        $request->validate([
            'is_seller' => 'required|in:0,1'
        ]);

        if ($request->is_seller == 1) {
            $variables = array(
                "privacy_policy_seller",
                "terms_conditions_seller",
                "app_mode_seller_remark"
            );
        } else {
            $variables = array(
                "privacy_policy_delivery_boy",
                "terms_conditions_delivery_boy",
                "app_mode_delivery_boy_remark"
            );
        }
        $settings = CommonHelper::getSettings($variables);
        $settings = CommonHelper::resolveTranslatedSettings($settings);

        unset($settings['currency'], $settings['currency_code'], $settings['decimal_point']);

        if (!empty($settings)) {
            return CommonHelper::responseWithData($settings);
        } else {
            return CommonHelper::responseError('no_settings_found_2');
        }
    }
    public function getDeliveryBoys(Request $request)
    {
        $limit = min(max((int) ($request->limit ?? 10), 1), 1000); // clamped: a caller cannot ask for every row
        $offset = ($request->offset) ?? 0;

        $seller = auth()->user()->seller;
        // sellers.city_id is a comma-separated list of the seller's cities.
        $cityIds = array_values(array_filter(array_map('intval', explode(',', (string) $seller->city_id))));

        if ($request->order_id) {
            $order = Order::find($request->order_id);
            // The order's delivery city is used only for an order that holds this seller's items (else the list would
            // tell which city another seller's order ships to).
            if ($order && !OrderItem::where('order_id', $order->id)->where('seller_id', $seller->id)->exists()) {
                $order = null;
            }
            if ($order && $order->address_id) {
                $address = UserAddress::find($order->address_id);
                if ($address && $address->city_id) {
                    $cityIds = [(int) $address->city_id];
                }
            }
        }

        // Separate fleets: a seller running their own fleet sees only their own drivers, otherwise
        // the admin's shared pool - never another seller's drivers.
        $deliveryBoys = DeliveryBoy::select('id', 'name', 'custom_field_values')
            ->servingAnyCity($cityIds)
            ->where('status', 1)
            ->when(
                $seller->usesOwnFleet(),
                fn ($q) => $q->where('seller_id', $seller->id),
                fn ($q) => $q->whereNull('seller_id')
            );

        $totalDeliveryBoys = clone $deliveryBoys;
        $totalDeliveryBoys = $totalDeliveryBoys->count();

        $deliveryBoys = $deliveryBoys->orderBy('id', 'DESC')->skip($offset)->take($limit)->get();
        return CommonHelper::responseWithData($deliveryBoys, $totalDeliveryBoys);
    }

    public function getCities()
    {
        $cities = City::select('id', 'name', 'state', 'formatted_address', 'latitude', 'longitude')->orderBy('id', 'DESC')->get();
        if (empty($cities)) {
            return CommonHelper::responseError('cities_not_found');
        }
        return CommonHelper::responseWithData($cities);
    }
    public function getMainCategories(Request $request)
    {
        $seller_id = auth()->user()->seller->id;
        $seller = Seller::where('id', $seller_id)->first();

        $query = Category::orderBy('name', 'ASC');

        if (isset($request->category_id) && $request->category_id !== 0) {
            $query->where("parent_id", $request->category_id);
        } else {
            $query->whereIn('id', $seller->allowedRootCategoryIds());
        }

        if (isset($request->search) && !empty($request->search)) {
            $searchTerm = $request->search;
            $query->where('name', 'LIKE', '%' . $searchTerm . '%');
        }

        $userCategories = $query->get();
        $total = $userCategories->count();

        return CommonHelper::responseWithData($userCategories, $total);
    }
}
