<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Order;
use App\Models\Seller;
use App\Models\Product;
use App\Models\Setting;
use App\Models\Category;
use App\Models\Brand;
use App\Models\HomeLayout;
use App\Models\City;
use App\Models\OrderItem;
use App\Models\AdminToken;
use Illuminate\Http\Request;
use App\Helpers\CommonHelper;
use App\Models\ProductVariant;
use App\Models\OrderStatusList;
use App\Models\PanelNotification;
use App\Models\SellerWalletTransaction;
use App\Services\LanguageService;
use App\Models\UserSubscription;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Session;
use Carbon\Carbon;
use Illuminate\Routing\Controller as BaseController;

class Controller extends BaseController
{
    public function index()
    {
        return CommonHelper::responseWithData($this->buildDashboardData());
    }

    private function buildDashboardData()
    {
        $moduleId = request()->header('X-Module-Id') ?: 1;

        //for dashboard stats
        $data = array();

        // ?skip=platform,top_sellers,... : parts the dashboard does not show (widgets hidden in its Customize menu) are not
        // computed; their keys come back empty. Without the parameter everything is built, as before.
        $skip = array_filter(array_map('trim', explode(',', (string) request('skip', ''))));
        $want = fn (string $section) => !in_array($section, $skip, true);

        // Zone logins (admins.zone_ids): the Order / Seller models already limit themselves (global scope admin_zone);
        // the joined / raw queries below are limited with these id subqueries, built on the same models so the zone
        // rules stay in one place. Other logins: both stay null and every query is exactly as before.
        $zoneIds = \App\Support\AdminZones::ids();
        $zoneOrders = $zoneIds === null ? null : Order::withoutGlobalScope('module')->select('orders.id');
        $zoneSellers = $zoneIds === null ? null : Seller::withoutGlobalScope('module')->select('sellers.id');

        // Helper function for percentage trend calculation
        $calculateTrend = function ($current, $previous) {
            if ($previous == 0) {
                return $current > 0 ? 100.0 : 0.0;
            }
            return round((($current - $previous) / $previous) * 100, 1);
        };

        // One conditional-aggregate query over `orders` replaces ~20 separate count/sum queries
        // (trends, totals, today's numbers). Each SUM(CASE ...) below is one of those old queries.
        $now = Carbon::now();
        $d30 = $now->copy()->subDays(30)->toDateTimeString();
        $d60 = $now->copy()->subDays(60)->toDateTimeString();
        $todayStart = Carbon::today()->toDateTimeString();
        $tomorrowStart = Carbon::tomorrow()->toDateTimeString();
        $cancelled = (int) OrderStatusList::$cancelled;
        $returned = (int) OrderStatusList::$returned;
        $unpaid = (int) OrderStatusList::$paymentPending;   // never paid: left out of the order counts and the revenue, as on the Reports pages
        $pendingIds = implode(',', array_map('intval', [OrderStatusList::$paymentPending, OrderStatusList::$received, OrderStatusList::$selfPickupPending]));
        $deliveredIds = implode(',', array_map('intval', [OrderStatusList::$delivered, OrderStatusList::$selfPickupPicked]));
        $cur = "created_at >= '$d30'";
        $prev = "created_at BETWEEN '$d60' AND '$d30'";
        $notCancelled = "active_status NOT IN ($cancelled, $unpaid)";
        $counted = "active_status NOT IN ($cancelled, $returned, $unpaid)";
        $placed = "active_status != $unpaid";
        $pending = "active_status IN ($pendingIds)";
        $delivered = "active_status IN ($deliveredIds)";
        $today = "created_at >= '$todayStart' AND created_at < '$tomorrowStart'";
        $o = Order::where('module_id', $moduleId)->selectRaw("
            SUM(CASE WHEN $placed THEN 1 ELSE 0 END) AS total,
            SUM(CASE WHEN $cur AND $placed THEN 1 ELSE 0 END) AS cur_orders,
            SUM(CASE WHEN $prev AND $placed THEN 1 ELSE 0 END) AS prev_orders,
            COALESCE(SUM(CASE WHEN $cur AND $notCancelled THEN final_total END), 0) AS cur_rev,
            COALESCE(SUM(CASE WHEN $prev AND $notCancelled THEN final_total END), 0) AS prev_rev,
            SUM(CASE WHEN $cur AND $pending THEN 1 ELSE 0 END) AS cur_pending,
            SUM(CASE WHEN $prev AND $pending THEN 1 ELSE 0 END) AS prev_pending,
            SUM(CASE WHEN $cur AND $delivered THEN 1 ELSE 0 END) AS cur_delivered,
            SUM(CASE WHEN $prev AND $delivered THEN 1 ELSE 0 END) AS prev_delivered,
            COALESCE(SUM(CASE WHEN $counted THEN final_total END), 0) AS revenue,
            SUM(CASE WHEN $counted THEN 1 ELSE 0 END) AS revenue_orders,
            SUM(CASE WHEN $pending THEN 1 ELSE 0 END) AS pending_total,
            SUM(CASE WHEN $delivered THEN 1 ELSE 0 END) AS delivered_total,
            SUM(CASE WHEN $today AND $placed THEN 1 ELSE 0 END) AS today_orders,
            COALESCE(SUM(CASE WHEN $today AND $notCancelled THEN final_total END), 0) AS today_rev,
            SUM(CASE WHEN $today AND active_status = $cancelled THEN 1 ELSE 0 END) AS today_cancelled
        ")->first();

        $trend = function ($key, $cur, $prev) use (&$data, $calculateTrend) {
            $val = $calculateTrend((float) $cur, (float) $prev);
            $data[$key . '_trend_up'] = $val >= 0;
            $data[$key . '_trend'] = abs($val) . '%';
        };
        $trend('total_orders', $o->cur_orders, $o->prev_orders);
        $trend('revenue', $o->cur_rev, $o->prev_rev);

        // Trend 3: Active Customers (users table, one query)
        $u = User::where('status', '!=', 2)->selectRaw("
            SUM(CASE WHEN created_at >= '$d30' THEN 1 ELSE 0 END) AS cur_users,
            SUM(CASE WHEN created_at BETWEEN '$d60' AND '$d30' THEN 1 ELSE 0 END) AS prev_users,
            COUNT(*) AS total
        ")->first();
        $trend('customers', $u->cur_users, $u->prev_users);
        $trend('pending_orders', $o->cur_pending, $o->prev_pending);
        $trend('delivered_orders', $o->cur_delivered, $o->prev_delivered);

        $data['order_count'] = (int) $o->total;
        $data['revenue'] = round((float) $o->revenue, 2);
        $data['revenue_order_count'] = (int) $o->revenue_orders;
        $data['pending_orders'] = (int) $o->pending_total;
        $data['delivered_orders'] = (int) $o->delivered_total;
        $data['today_order_count'] = (int) $o->today_orders;
        $data['today_revenue'] = (float) $o->today_rev;
        $data['today_cancelled_count'] = (int) $o->today_cancelled;
        $data['today_return_count'] = \App\Models\ReturnRequest::join('product_variants', 'return_requests.product_variant_id', '=', 'product_variants.id')
            ->join('products', 'product_variants.product_id', '=', 'products.id')
            ->where('products.module_id', $moduleId)
            ->whereDate('return_requests.created_at', Carbon::today())
            ->when($zoneOrders, fn ($q) => $q->whereIn('return_requests.order_id', $zoneOrders))
            ->count();
        // Products, not variants: one per product (a product with 3 variants is 1), counted the way the Products page lists them
        // (its sellers, its variants that are not deleted), so the card and the page show the same number.
        $data['product_count'] = DB::table('products as p')
            ->join('sellers as s', 'p.seller_id', '=', 's.id')
            ->join('product_variants as pv', 'p.id', '=', 'pv.product_id')
            ->whereNull('pv.deleted_at')
            ->where('p.module_id', $moduleId)
            ->when($zoneSellers, fn ($q) => $q->whereIn('p.seller_id', $zoneSellers))
            ->distinct()->count('p.id');
        $data['customer_count'] = (int) $u->total;

        $data['platform_usage'] = ['web' => 0, 'android' => 0, 'ios' => 0, 'unknown' => 0];
        $data['platform_total_customers'] = 0;
        if ($want('platform')) {
            $platformPeriod = request('platformPeriod', 'yearly');
            $platformDays = $platformPeriod === 'monthly' ? 30 : 365;
            $platformDateLimit = Carbon::now()->subDays($platformDays);

            // Customers by platform: customers who signed up in the period, each counted once under the platform of their
            // app (latest device token: android / ios / web), else of their latest order's device, else "unknown". It used to
            // count app_usages rows (one per order), which is empty on many installs, so the card showed 0 customers.
            $customers = DB::table('users')->where('created_at', '>=', $platformDateLimit);
            if (\Illuminate\Support\Facades\Schema::hasColumn('users', 'deleted_at')) {
                $customers->whereNull('deleted_at');
            }
            $customerIds = $customers->pluck('id')->all();

            $platformOf = [];
            if (!empty($customerIds)) {
                // Latest device token per customer (ids grow, so the highest id is the latest).
                foreach (DB::table('user_tokens')->whereIn('user_id', $customerIds)->whereNotNull('platform')
                    ->orderBy('id')->get(['user_id', 'platform']) as $token) {
                    $platformOf[$token->user_id] = strtolower(trim((string) $token->platform));
                }
                // Customers without a token: the device of their latest order.
                $missing = array_values(array_diff($customerIds, array_keys($platformOf)));
                if (!empty($missing)) {
                    foreach (DB::table('app_usages')->join('orders', 'orders.id', '=', 'app_usages.order_id')
                        ->whereIn('orders.user_id', $missing)->orderBy('app_usages.id')
                        ->get(['orders.user_id', 'app_usages.device_type']) as $usage) {
                        $platformOf[$usage->user_id] = strtolower(trim((string) $usage->device_type));
                    }
                }
            }

            $platformCounts = ['web' => 0, 'android' => 0, 'ios' => 0, 'unknown' => 0];
            foreach ($customerIds as $customerId) {
                $platform = $platformOf[$customerId] ?? 'unknown';
                $platformCounts[isset($platformCounts[$platform]) ? $platform : 'unknown']++;
            }
            $data['platform_usage'] = $platformCounts;
            $data['platform_total_customers'] = count($customerIds);
        }

        $data['seller_count'] = Seller::where('status', 1)->count();
        $data['category_count'] = Category::where('module_id', $moduleId)->where('status', 1)->count();
        $data['brand_count'] = Brand::where('status', 1)->count();
        $data['section_count'] = HomeLayout::count();
        $data['city_count'] = City::count();
        $data['packet_products'] = ProductVariant::leftJoin('products', 'product_variants.product_id', '=', 'products.id')->where('products.type', 'packet')->where('products.module_id', $moduleId)
            ->when($zoneSellers, fn ($q) => $q->whereIn('products.seller_id', $zoneSellers))->count();
        $data['loose_products'] = ProductVariant::leftJoin('products', 'product_variants.product_id', '=', 'products.id')->where('products.type', 'loose')->where('products.module_id', $moduleId)
            ->when($zoneSellers, fn ($q) => $q->whereIn('products.seller_id', $zoneSellers))->count();

        // Same rule as the Stock Management list (ProductApisController::stockManagement): every variant of a limited-stock product of the
        // module; out = no stock left, low = stock above 0 and at or below the variant's own low stock limit (empty = the store default).
        $lowStockDefault = (int) (Setting::where('variable', 'low_stock_limit')->value('value') ?? 0);
        $stockBase = fn () => DB::table('product_variants as pv')
            ->join('products as p', 'p.id', '=', 'pv.product_id')
            ->join('sellers as s', 's.id', '=', 'p.seller_id')
            ->whereNull('pv.deleted_at')->whereNull('p.deleted_at')
            ->where('p.module_id', $moduleId)->where('p.is_unlimited_stock', 0)
            ->when($zoneSellers, fn ($q) => $q->whereIn('p.seller_id', $zoneSellers));
        $data['sold_out_count'] = $stockBase()->where('pv.stock', '<=', 0)->count();
        $data['low_stock_count'] = $stockBase()->where('pv.stock', '>', 0)->whereRaw('pv.stock <= COALESCE(pv.low_stock_limit, ?)', [$lowStockDefault])->count();

        $data['top_sellers'] = [];
        if ($want('top_sellers')) {
            $sellerPeriod = request('sellerPeriod', 'yearly');
            $sellerDays = $sellerPeriod === 'monthly' ? 30 : 365;
            $sellerDateLimit = Carbon::now()->subDays($sellerDays);

            $data['top_sellers'] = OrderItem::select(
                DB::raw("ROUND(SUM(order_items.sub_total),2) as total_revenue"),
                DB::raw("COUNT(DISTINCT order_items.order_id) as order_count"),
                'order_items.seller_id',
                'sellers.name as seller_name',
                'sellers.store_name',
                'sellers.logo'
            )
                ->leftJoin('sellers', 'order_items.seller_id', '=', 'sellers.id')
                ->leftJoin('orders', 'order_items.order_id', '=', 'orders.id')
                ->where('sellers.status', 1)
                ->where('orders.module_id', $moduleId)
                ->whereIn('orders.active_status', [OrderStatusList::$delivered, OrderStatusList::$selfPickupPicked])
                ->where('orders.created_at', '>=', $sellerDateLimit)
                ->when($zoneOrders, fn ($q) => $q->whereIn('order_items.order_id', $zoneOrders))
                ->groupBy('order_items.seller_id')
                ->orderBy('total_revenue', 'DESC')
                ->where('sellers.name', '!=', null)
                ->get();

            // Add seller name and store_name as all-language translations (keyed by language code); fallback to default lang if missing
            if ($data['top_sellers']->isNotEmpty()) {
                $languageService = app(LanguageService::class);
                $defaultLang = $languageService->getDefaultLanguage();
                $defaultCode = $defaultLang ? $languageService->getLanguageCode($defaultLang->id) : 'en';
                $activeLangCodes = collect($languageService->getActiveLanguages())->pluck('code')->filter()->values()->all();

                $sellerIds = $data['top_sellers']->pluck('seller_id')->unique()->filter()->values();
                $sellers = Seller::whereIn('id', $sellerIds)->with('translations')->get()->keyBy('id');
                foreach ($data['top_sellers'] as $row) {
                    $origStoreName = $row->store_name ?? '';
                    $seller = $sellers->get($row->seller_id);
                    $nameByCode = [];
                    $storeNameByCode = [];
                    if ($seller) {
                        $all = $seller->getAllActiveLanguageTranslations();
                        foreach ($all as $t) {
                            $code = $t['language_code'] ?? '';
                            if ($code !== '') {
                                $nameByCode[$code] = trim((string) ($t['name'] ?? ''));
                                $storeNameByCode[$code] = trim((string) ($t['store_name'] ?? ''));
                            }
                        }
                    }
                    $defaultName = $nameByCode[$defaultCode] ?? $row->seller_name ?? '';
                    $defaultStoreName = $storeNameByCode[$defaultCode] ?? $origStoreName;
                    $row->name = (object) [];
                    $row->store_name = (object) [];
                    foreach ($activeLangCodes as $code) {
                        $row->name->{$code} = ($nameByCode[$code] ?? '') !== '' ? $nameByCode[$code] : $defaultName;
                        $row->store_name->{$code} = ($storeNameByCode[$code] ?? '') !== '' ? $storeNameByCode[$code] : $defaultStoreName;
                    }
                    if ((array) $row->name === []) {
                        $row->name = (object) ['en' => $row->seller_name ?? ''];
                        $row->store_name = (object) ['en' => $origStoreName];
                    }

                    if (!empty($row->logo)) {
                        $row->logo_url = \App\Helpers\MediaStorage::url($row->logo);
                    } else {
                        $row->logo_url = null;
                    }
                }
            }
        }

        $data['top_selling_products'] = collect();
        if ($want('top_selling')) {
            $sellingPeriod = request('sellingPeriod', 'yearly');
            $sellingDays = $sellingPeriod === 'monthly' ? 30 : 365;
            $sellingDateLimit = Carbon::now()->subDays($sellingDays);

            // Ratings (average_rating/review_count) are only needed for the final top-10 rows,
            // so fetch the top-10-by-revenue first (no correlated subqueries), then look up
            // ratings for just those 10 products - instead of computing ratings for every
            // distinct product sold in the period before the LIMIT could trim it down.
            //
            // STRAIGHT_JOIN forces the join order to follow this clause order (order_items ->
            // orders -> product_variants -> products -> sellers -> categories) instead of
            // letting the optimizer start from `products` with a full table scan - its cost
            // estimator picks that plan regardless of JOIN vs LEFT JOIN, so this is the only
            // reliable way to keep it on the indexed order_items/orders path.
            $zoneSql = '';
            $zoneBindings = [];
            if ($zoneOrders) {
                $zoneSql = ' AND order_items.order_id IN (' . $zoneOrders->toSql() . ')';
                $zoneBindings = $zoneOrders->getBindings();
            }
            $data['top_selling_products'] = collect(DB::select("
                SELECT STRAIGHT_JOIN
                    product_variants.product_id,
                    product_variants.id,
                    products.name as product_name,
                    products.image,
                    products.category_id,
                    products.seller_id,
                    categories.name as category_name,
                    product_variants.measurement,
                    order_items.product_name,
                    order_items.variant_name,
                    ROUND(SUM(order_items.sub_total),2) as total_revenue,
                    SUM(order_items.quantity) as total_quantity
                FROM order_items
                JOIN orders ON order_items.order_id = orders.id
                LEFT JOIN product_variants ON order_items.product_variant_id = product_variants.id
                JOIN products ON product_variants.product_id = products.id
                JOIN sellers ON products.seller_id = sellers.id
                JOIN categories ON products.category_id = categories.id
                WHERE sellers.status = 1
                  AND orders.module_id = ?
                  AND products.module_id = ?
                  AND orders.created_at >= ?
                  AND orders.active_status IN (?, ?)
                  AND categories.status = 1
                  $zoneSql
                GROUP BY product_variants.product_id
                ORDER BY total_revenue DESC
                LIMIT 10
            ", array_merge([$moduleId, $moduleId, $sellingDateLimit->toDateTimeString(), OrderStatusList::$delivered, OrderStatusList::$selfPickupPicked], $zoneBindings)));

            if ($data['top_selling_products']->isNotEmpty()) {
                $topSellingProductIds = $data['top_selling_products']->pluck('product_id')->unique()->values();
                $ratingsByProductId = \App\Models\ProductRating::select('product_id')
                    ->selectRaw('ROUND(AVG(rate), 1) as average_rating')
                    ->selectRaw('COUNT(id) as review_count')
                    ->whereIn('product_id', $topSellingProductIds)
                    ->groupBy('product_id')
                    ->get()
                    ->keyBy('product_id');

                foreach ($data['top_selling_products'] as $row) {
                    $rating = $ratingsByProductId->get($row->product_id);
                    $row->average_rating = $rating->average_rating ?? null;
                    $row->review_count = $rating->review_count ?? 0;
                }
            }
        }

        $data['top_rated_products'] = collect();
        if ($want('top_rated')) {
            $ratedPeriod = request('ratedPeriod', 'yearly');
            $ratedDays = $ratedPeriod === 'monthly' ? 30 : 365;
            $ratedDateLimit = Carbon::now()->subDays($ratedDays);

            $data['top_rated_products'] = Product::select(
                'products.id as product_id',
                'products.name as product_name',
                'products.image',
                'products.category_id',
                'products.seller_id',
                'categories.name as category_name',
                DB::raw("ROUND(AVG(product_ratings.rate), 1) as average_rating"),
                DB::raw("COUNT(product_ratings.id) as review_count")
            )
                ->join('product_ratings', 'products.id', '=', 'product_ratings.product_id')
                ->leftJoin('sellers', 'products.seller_id', '=', 'sellers.id')
                ->leftJoin('categories', 'products.category_id', '=', 'categories.id')
                ->where('sellers.status', 1)
                ->where('products.module_id', $moduleId)
                ->where('product_ratings.created_at', '>=', $ratedDateLimit)
                ->where('categories.status', 1)
                ->when($zoneSellers, fn ($q) => $q->whereIn('products.seller_id', $zoneSellers))
                ->groupBy('products.id')
                ->orderBy('average_rating', 'DESC')
                ->orderBy('review_count', 'DESC')
                ->limit(10)
                ->get();
        }

        $translateProducts = function ($items) {
            if ($items->isEmpty()) {
                return;
            }
            $languageService = app(LanguageService::class);
            $defaultLang = $languageService->getDefaultLanguage();
            $defaultCode = $defaultLang ? $languageService->getLanguageCode($defaultLang->id) : 'en';
            $activeLangCodes = collect($languageService->getActiveLanguages())->pluck('code')->filter()->values()->all();

            $categoryIds = $items->pluck('category_id')->unique()->filter()->values();
            $productIds = $items->pluck('product_id')->unique()->filter()->values();
            $categories = Category::whereIn('id', $categoryIds)->with('translations')->get()->keyBy('id');
            $products = Product::whereIn('id', $productIds)->with('translations')->get()->keyBy('id');

            // products.image only holds the primary image - many products only ever get a
            // gallery image instead (same fallback Product::getImageUrlAttribute() already uses
            // for every other product listing), so without this a product with a gallery-only
            // image shows no image here even though it displays fine everywhere else.
            $missingImageProductIds = $items->filter(fn($row) => empty($row->image))->pluck('product_id')->unique()->filter()->values();
            $galleryImageByProductId = $missingImageProductIds->isEmpty()
                ? collect()
                : DB::table('product_images')
                    ->whereIn('product_id', $missingImageProductIds)
                    ->orderBy('id')
                    ->get(['product_id', 'image'])
                    ->unique('product_id')
                    ->keyBy('product_id');
            foreach ($items as $row) {
                $origCategoryName = $row->category_name ?? '';
                $origProductName = $row->product_name ?? '';
                $categoryNameByCode = [];
                $productNameByCode = [];
                $category = $categories->get($row->category_id);
                if ($category) {
                    $all = $category->getAllActiveLanguageTranslations();
                    foreach ($all as $t) {
                        $code = $t['language_code'] ?? '';
                        if ($code !== '') {
                            $categoryNameByCode[$code] = trim((string) ($t['name'] ?? ''));
                        }
                    }
                }
                $product = $products->get($row->product_id);
                if ($product) {
                    $all = $product->getAllActiveLanguageTranslations();
                    foreach ($all as $t) {
                        $code = $t['language_code'] ?? '';
                        if ($code !== '') {
                            $productNameByCode[$code] = trim((string) ($t['name'] ?? ''));
                        }
                    }
                }
                $defaultCategoryName = $categoryNameByCode[$defaultCode] ?? $origCategoryName;
                $defaultProductName = $productNameByCode[$defaultCode] ?? $origProductName;
                $row->category_name = (object) [];
                $row->product_name = (object) [];
                foreach ($activeLangCodes as $code) {
                    $row->category_name->{$code} = ($categoryNameByCode[$code] ?? '') !== '' ? $categoryNameByCode[$code] : $defaultCategoryName;
                    $row->product_name->{$code} = ($productNameByCode[$code] ?? '') !== '' ? $productNameByCode[$code] : $defaultProductName;
                }
                if ((array) $row->category_name === []) {
                    $row->category_name = (object) ['en' => $origCategoryName];
                }
                if ((array) $row->product_name === []) {
                    $row->product_name = (object) ['en' => $origProductName];
                }

                if (!empty($row->image)) {
                    $row->image_url = \App\Helpers\MediaStorage::url($row->image);
                } else {
                    $gallery = $galleryImageByProductId->get($row->product_id);
                    $row->image_url = $gallery ? \App\Helpers\MediaStorage::url($gallery->image) : null;
                }
            }
        };

        $translateProducts($data['top_selling_products']);
        $translateProducts($data['top_rated_products']);
        $data['top_categories_sales'] = [];
        if ($want('top_categories')) {
            $categoryPeriod = request('categoryPeriod', 'yearly');
            $categoryDays = $categoryPeriod === 'monthly' ? 30 : 365;
            $categoryDateLimit = Carbon::now()->subDays($categoryDays);

            $data['top_categories_sales'] = OrderItem::select(
                'products.category_id',
                'categories.name as category_name',
                DB::raw("ROUND(SUM(order_items.sub_total), 2) as total_revenue")
            )
                ->leftJoin('orders', 'order_items.order_id', '=', 'orders.id')
                ->leftJoin('product_variants', 'order_items.product_variant_id', '=', 'product_variants.id')
                ->leftJoin('products', 'product_variants.product_id', '=', 'products.id')
                ->leftJoin('categories', 'products.category_id', '=', 'categories.id')
                ->where('orders.module_id', $moduleId)
                ->where('products.module_id', $moduleId)
                ->whereIn('orders.active_status', [OrderStatusList::$delivered, OrderStatusList::$selfPickupPicked])
                ->where('categories.status', 1)
                ->where('orders.created_at', '>=', $categoryDateLimit)
                ->when($zoneOrders, fn ($q) => $q->whereIn('order_items.order_id', $zoneOrders))
                ->groupBy('products.category_id')
                ->orderBy('total_revenue', 'DESC')
                ->limit(5)
                ->get();

            if ($data['top_categories_sales']->isNotEmpty()) {
                $languageService = app(LanguageService::class);
                $defaultLang = $languageService->getDefaultLanguage();
                $defaultCode = $defaultLang ? $languageService->getLanguageCode($defaultLang->id) : 'en';
                $activeLangCodes = collect($languageService->getActiveLanguages())->pluck('code')->filter()->values()->all();

                $categoryIds = $data['top_categories_sales']->pluck('category_id')->unique()->filter()->values();
                $categories = Category::whereIn('id', $categoryIds)->with('translations')->get()->keyBy('id');
                foreach ($data['top_categories_sales'] as $row) {
                    $origCategoryName = $row->category_name ?? '';
                    $categoryNameByCode = [];
                    $category = $categories->get($row->category_id);
                    if ($category) {
                        $all = $category->getAllActiveLanguageTranslations();
                        foreach ($all as $t) {
                            $code = $t['language_code'] ?? '';
                            if ($code !== '') {
                                $categoryNameByCode[$code] = trim((string) ($t['name'] ?? ''));
                            }
                        }
                    }
                    $defaultCategoryName = $categoryNameByCode[$defaultCode] ?? $origCategoryName;
                    $row->category_name = (object) [];
                    foreach ($activeLangCodes as $code) {
                        $row->category_name->{$code} = ($categoryNameByCode[$code] ?? '') !== '' ? $categoryNameByCode[$code] : $defaultCategoryName;
                    }
                    if ((array) $row->category_name === []) {
                        $row->category_name = (object) ['en' => $origCategoryName];
                    }
                }
            }
        }

        $data['status_order_count'] = $want('status_counts') ? CommonHelper::getStatusOrderCount() : [];
        if ($zoneOrders && $want('status_counts')) {
            // getStatusOrderCount() counts with raw SQL (no zone scope): recount per status through the Order model with
            // the same period and module rules.
            $days = ['monthly' => 30, 'weekly' => 7, 'yearly' => 365][request('orderStatusPeriod', 'yearly')] ?? null;
            $counts = Order::withoutGlobalScope('module')->where('module_id', $moduleId)
                ->when($days, fn ($q) => $q->where('created_at', '>=', Carbon::now()->subDays($days)->toDateTimeString()))
                ->groupBy('active_status')->selectRaw('active_status, COUNT(*) AS c')->pluck('c', 'active_status');
            foreach ($data['status_order_count'] as $row) {
                $row->order_count = (int) ($counts[$row->id] ?? 0);
            }
        }

        return $data;
    }
    public function doLanguageChange(Request $request)
    {
        Session::put('lang', $request->language);
        Session::put('app_locale', $request->language);
        return response()->json(['status' => true]);
    }

    public function clearLanguageSession()
    {
        Session::forget('lang');
        Session::forget('app_locale');
        return response()->json(['status' => true, 'message' => __('language_session_cleared')]);
    }
    public function createSlug($text)
    {
        $slug = CommonHelper::slugify($text);
        return CommonHelper::responseWithData($slug);
    }

    public function getTopNotifications()
    {
        // Seller users: their seller's, filtered by their permissions, with their own read state; this module's only.
        $user = auth()->user();
        $notificationsQuery = \App\Support\PanelNotificationAccess::query($user);
        $unReadCount = \App\Support\PanelNotificationAccess::unreadCount($user);
        $notifications = $notificationsQuery->orderBy('panel_notifications.created_at', 'DESC')->limit(10)->get();

        $orderIds = $notifications->map(function ($notification) {
            return $notification->data['order_id'] ?? null;
        })->filter()->unique()->values()->all();

        $orders = [];
        if (!empty($orderIds)) {
            $orders = Order::with(['user', 'items.seller.translations'])->withoutGlobalScope('module')->whereIn('id', $orderIds)->get()->keyBy('id');
        }

        $currency = Setting::get_value('currency') ?? '₹';
        // Without eager-loading translations, Module's translated-name accessor re-queries
        // module_translations fresh every time it's read later in this method - and it gets
        // read once per notification below, so the same module_id repeats identically.
        $modules = \App\Models\Module::with('translations')->get()->keyBy('id');

        // Enrich notifications with real order details
        $notifications->map(function ($notification) use ($orders, $currency, $modules) {
            $data = $notification->data;
            if (isset($data['order_id'])) {
                $orderId = $data['order_id'];
                $order = $orders[$orderId] ?? null;
                if ($order) {
                    $customerName = $order->user ? $order->user->name : 'Customer';
                    $storeName = 'Store';
                    if ($order->items->isNotEmpty() && $order->items->first()->seller) {
                        $storeName = $order->items->first()->seller->store_name;
                    }
                    $data['customer_name'] = $customerName;
                    $data['store_name'] = $storeName;
                    $data['total'] = $order->total;
                    $data['currency'] = $currency;
                    $data['module_name'] = isset($modules[$order->module_id]) ? strtolower($modules[$order->module_id]->name) : 'grocery';
                }
            }
            $notification->data = $data;
            return $notification;
        });

        $data = array();
        $data['unread'] = $unReadCount;
        $data['notifications'] = $notifications;
        return CommonHelper::responseWithData($data);
    }

    public function markAsReadNotifications(Request $request)
    {
        // Seller users mark only their own read state (never their seller's).
        \App\Support\PanelNotificationAccess::markRead(auth()->user(), $request->input('id'));
        return CommonHelper::responseWithData("Notification Mark as Read Successfully!");
    }

    public function updateToken(Request $request)
    {
        AdminToken::firstOrCreate([
            'user_id' => auth()->user()->id,
            'type' => auth()->user()->role->name,
            'fcm_token' => $request->token
        ]);

        return response()->json(['success' => true]);
    }

    /**
     * Credit delivered order items to seller wallets (after the return window) and expire user
     * subscriptions. Runs from the scheduler every 15 minutes (php artisan sellers:credit-earnings);
     * a lock lets only one run at a time, and each item is credited inside its own transaction.
     */
    public function setSellerWalletTransaction()
    {
        // The scheduler runs this with no logged-in user. Over HTTP only admin roles may trigger it
        // (sellers and delivery boys could otherwise force an early run).
        $caller = auth()->user();
        if ($caller && in_array((int) $caller->role_id, [\App\Models\Role::$roleSeller, \App\Models\Role::$roleDeliveryBoy], true)) {
            return CommonHelper::responseError('you_dont_have_permission_to_update_to_this_status');
        }
        $lock = \Illuminate\Support\Facades\Cache::lock('seller-wallet-credit', 600);
        if (!$lock->get()) {
            return CommonHelper::responseSuccess('seller_earnings_are_already_being_credited');
        }
        try {
            $this->runSellerWalletCredit();
        } finally {
            $lock->release();
        }
        return CommonHelper::responseSuccess('seller_earnings_credited');
    }

    private function runSellerWalletCredit()
    {
        try {

            $this->expireUserSubscriptions();

            // Seller and Product are module-scoped (HasModuleContext). The scheduler has no module header, so the
            // scope falls back to module 1 (Grocery): sellers/products of every other module came back empty,
            // which credited them 100% (commission 0) and skipped the return window. This job covers all modules.
            $items = OrderItem::with(['productVariant', 'seller' => fn($q) => $q->withoutGlobalScope('module')])
                ->where('active_status', 6)->where('is_credited', 0)
                ->get();
            $productIds = $items->pluck('productVariant.product_id')->unique();
            $productInfo = Product::withoutGlobalScope('module')->whereIn('id', $productIds)
                ->select('id', 'return_status', 'return_days', 'seller_id', 'category_id')
                ->get()
                ->keyBy('id');

            // Items with a return still in progress are not paid yet: they wait for the return to finish
            // (approved returns turn the item into Returned, so it never reaches this job again).
            $itemsWithOpenReturn = \App\Models\ReturnRequest::whereIn('order_item_id', $items->pluck('id'))
                ->whereNotIn('status', [\App\Models\ReturnStatusList::$rApproved, \App\Models\ReturnStatusList::$rRejected, \App\Models\ReturnStatusList::$rCancelled])
                ->pluck('order_item_id')->flip();

            foreach ($items as $item) {
                try {
                    if ($itemsWithOpenReturn->has($item->id)) {
                        continue;
                    }

                    if (is_object($item->productVariant)) {

                        $productId = $item->productVariant->product_id;
                        $product_info = $productInfo->get($productId);

                        // The return policy saved on the order item wins; older rows fall back to the product.
                        $returnStatus = $item->return_status ?? $product_info?->return_status;
                        $returnDays = $item->return_days ?? $product_info?->return_days;
                        if ($product_info && $returnStatus == 1) {
                            // The window counts from delivery; rows without delivered_at (older data) keep counting from the order date.
                            if (today() > ($item->delivered_at ?? $item->created_at)->copy()->addDays((int) $returnDays)) {
                                $this->processSellerTransaction($item, $product_info);
                            }
                        } else {
                            $this->processSellerTransaction($item, $product_info);
                        }
                    }
                } catch (\Exception $e) {
                    Log::error("Set seller wallet transaction :", [$e->getMessage()]);
                }
            }
        } catch (\Exception $e) {

            Log::error("Set seller wallet transactions :", [$e->getMessage()]);
        }
    }

    private function processSellerTransaction($item, $product_info)
    {
        try {
          DB::transaction(function () use ($item) {
            // Re-check under row locks: another run may have credited this item meanwhile.
            $locked = OrderItem::where('id', $item->id)->lockForUpdate()->first(['id', 'is_credited']);
            \App\Models\Seller::withoutGlobalScopes()->where('id', $item->seller_id)->lockForUpdate()->first(['id']);
            $existsInSellerWalletTransaction = !$locked || (int) $locked->is_credited === 1
                || SellerWalletTransaction::where('order_item_id', $item->id)->exists();

            if (!$existsInSellerWalletTransaction) {

                // Never guess 0% commission: when the seller cannot be found, leave the item uncredited for the next run.
                $seller = \App\Models\Seller::withoutGlobalScopes()->find($item->seller_id);
                if (!$seller) {
                    Log::warning('Seller wallet credit skipped: seller not found', ['order_item_id' => $item->id, 'seller_id' => $item->seller_id]);
                    return;
                }
                // Use the % stored when the order was placed; rows without one fall back to the seller's current rate.
                $commission = $item->commission_percentage !== null
                    ? (float) $item->commission_percentage
                    : (float) $seller->commission;

                // Orders placed after category-wise commission carry the exact amount (% of the taxable value,
                // rounded half-up). Older rows keep the previous rule: % of the line total.
                $admin_commission_amount = ($item->commission_base !== null && $item->commission_amount !== null)
                    ? (float) $item->commission_amount
                    : round($item->sub_total * $commission / 100, 2);
                $seller_amount = round($item->sub_total - $admin_commission_amount, 2);
                $seller_id = $item->seller_id;

                // Locked add: the earnings job and a manual adjustment could otherwise overwrite each other.
                CommonHelper::creditSellerWallet($seller_id, $seller_amount);
                CommonHelper::addSellerWalletTransaction($item->order_id, $item->id, $seller_id, 'credit', $seller_amount, 'seller_wallet_order_item_commission');

                CommonHelper::addAdminCommissionTransaction($item->order_id, $item->id, $seller_id, $commission, $admin_commission_amount, $item->sub_total, 1, $item->commission_category_id, $item->commission_source);

                SellerWalletTransaction::where('order_item_id', $item->id)->update(['is_commission' => 1]);

                OrderItem::where('id', $item->id)->update(['is_credited' => 1]);
            }
          });
        } catch (\Exception $e) {

            Log::error("Process seller transaction :", [$e->getMessage()]);
        }
    }

    private function expireUserSubscriptions()
    {
        try {
            $now = now()->toDateString();

            UserSubscription::where('status', 'active')
                ->whereDate('end_date', '<', $now)
                ->update([
                    'status' => 'expired',
                    'updated_at' => $now
                ]);
        } catch (\Exception $e) {
            Log::error("Expire user subscriptions :", [$e->getMessage()]);
        }
    }

    public function unauthorized()
    {
        $data = [];
        $invoice = view('unauthorized', $data)->render();
        return $invoice;
    }
    /**
     * Public (no token) settings for the partner apps (seller / delivery boy) to read
     * before login. Keep this to non-sensitive flags only.
     */
    public function getPublicSettings()
    {
        return CommonHelper::responseWithData([
            'is_demo_mode_on' => isDemoModeOn(),
            'announcement_setting' => $this->announcementSetting(),
        ]);
    }

    /**
     * Panel announcement banner (Settings > System > Announcement Banner), in the same language-wise
     * shape as other APIs: translated fields sit in "translations" with the request language
     * (Content-Language header) and fall back to the default language, then to any saved language.
     * Never saved = off with no message: the text is always entered by the admin, not a language key.
     */
    private function announcementSetting(): array
    {
        $langCode = \App\Services\LanguageService::getCurrentCode() ?: 'en';
        $languageService = app(\App\Services\LanguageService::class);
        $default = $languageService->getDefaultLanguage();
        $defaultCode = ($default ? $languageService->getLanguageCode($default->id) : null) ?: 'en';

        $enabledRaw = Setting::get_value('panel_announcement_enabled');
        if ($enabledRaw === '' || $enabledRaw === null) {
            return [
                'is_enabled' => 0,
                'translations' => ['lang' => $langCode, 'message' => ''],
            ];
        }

        $messages = json_decode((string) Setting::get_value('panel_announcement_message'), true);
        $messages = is_array($messages) ? array_filter($messages, fn ($m) => is_string($m) && trim($m) !== '') : [];
        $message = $messages[$langCode] ?? $messages[$defaultCode] ?? (reset($messages) ?: '');

        return [
            'is_enabled' => (string) $enabledRaw === '1' ? 1 : 0,
            'translations' => ['lang' => $langCode, 'message' => (string) $message],
        ];
    }

    public function getAdminSettings()
    {
        $logo = "";
        $app_name = "";
        $support_email = "";
        $support_number = "";
        $google_place_api_key = "";
        $google_map_api_key = "";
        $googleMapApiKey = "";
        $currency = "";
        $purchase_code = "";
        $logo_full_path = "";
        $delivery_boy_bonus_settings = 0;
        $isDemoMode = 0;

        $website_url = "";
        $copyright_details = "";

        // Firebase keys
        $apiKey = "";
        $authDomain = "";
        $projectId = "";
        $storageBucket = "";
        $messagingSenderId = "";
        $appId = "";
        $measurementId = "";


        $app_name = Setting::get_value('app_name') ?? "eMarket";
        $support_email = Setting::get_value('support_email') ?? "";
        $support_number = Setting::get_value('support_number') ?? "";

        $logo = Setting::get_value('logo') ?? "";
        if ($logo !== "") {
            $logo_full_path = \App\Helpers\MediaStorage::url($logo);
        } else {
            $logo_full_path = asset('images/favicon.png');
        }

        $panel_login_background_img = Setting::get_value('panel_login_background_img') ?? "";
        $panel_login_background_img_full_path = '';
        if ($panel_login_background_img !== "") {
            $panel_login_background_img_full_path = \App\Helpers\MediaStorage::url($panel_login_background_img);
        } else {
            $panel_login_background_img_full_path = asset('images/panel_login_background_img.jpg');
        }

        $google_place_api_key = Setting::get_value('google_place_api_key') ?? "";
        $google_map_api_key = Setting::get_value('google_map_api_key') ?? "";
        $apiKey = Setting::get_value('firebase_apiKey') ?? "";
        $googleMapApiKey = Setting::get_value('googleMapApiKey') ?? "";
        $currency = Setting::get_value('currency') ?? "$";
        $purchase_code = Setting::get_value('purchase_code') ?? "";

        $website_url = Setting::get_value('website_url') ?? "";
        $copyright_details = \App\Helpers\CommonHelper::resolveCopyrightYear(Setting::get_value('copyright_details') ?? "");

        $delivery_boy_bonus_settings = Setting::get_value('delivery_boy_bonus_settings') ?? 0;

        // Firebase keys
        $authDomain = Setting::get_value('authDomain') ?? "";
        $projectId = Setting::get_value('projectId') ?? "";
        $storageBucket = Setting::get_value('storageBucket') ?? "";
        $messagingSenderId = Setting::get_value('messagingSenderId') ?? "";
        $appId = Setting::get_value('appId') ?? "";
        $measurementId = Setting::get_value('measurementId') ?? "";

        $isDemoMode = isDemoMode() ?? 0;

        // The purchase code and the Google keys (they spend the shop's quota) go only to the Super Admin and to roles
        // that may open Store Settings, the same rule as StoreSettingsApiController::canSeeSecrets. Sellers, delivery
        // boys and roles without that permission used to read them too.
        $me = auth()->user();
        $myRole = (int) ($me->role_id ?? 0);
        $held = (array) ($me->allPermissions ?? []);
        $canSeeSecrets = $myRole === \App\Models\Role::$roleSuperAdmin
            || (!in_array($myRole, [\App\Models\Role::$roleSeller, \App\Models\Role::$roleDeliveryBoy], true)
                && (in_array('manage_store_settings', $held, true) || ($myRole === \App\Models\Role::$roleAdmin && empty($held))));
        if (!$canSeeSecrets) {
            $purchase_code = '';
            $google_place_api_key = '';
            $google_map_api_key = '';
            $googleMapApiKey = '';
        }

        return response()->json([
            'app_name' => $app_name,
            'support_email' => $support_email,
            'support_number' => $support_number,
            'logo_full_path' => $logo_full_path,
            'panel_login_background_img_full_path' => $panel_login_background_img_full_path,
            'google_place_api_key' => $google_place_api_key,
            'google_map_api_key' => $google_map_api_key,
            'googleMapApiKey' => $googleMapApiKey,
            'currency' => $currency,
            'purchase_code' => $purchase_code,
            'website_url' => $website_url,
            'copyright_details' => $copyright_details,
            'delivery_boy_bonus_settings' => $delivery_boy_bonus_settings,
            'firebase' => [
                'apiKey' => $apiKey,
                'authDomain' => $authDomain,
                'projectId' => $projectId,
                'storageBucket' => $storageBucket,
                'messagingSenderId' => $messagingSenderId,
                'appId' => $appId,
                'measurementId' => $measurementId,
            ],
            'isDemoMode' => $isDemoMode,
        ]);
    }
}
