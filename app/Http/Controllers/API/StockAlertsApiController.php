<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Helpers\SmsHelper;
use App\Http\Controllers\Controller;
use App\Models\ProductStockAlert;
use App\Models\Role;
use App\Models\Setting;
use App\Services\CartReminderService;
use App\Services\StockAlertService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Customers > Stock Alerts (admin) and Stock Alerts (seller panel, own products only).
 *   GET  stock_alerts              summary, top requested products, alert rows (filters: type, status, seller_id,
 *                                  product_id, search, startDate/endDate, limit/offset)
 *   GET  stock_alerts/settings     POST stock_alerts/settings (admin)
 *   POST stock_alerts/send_now     product_variant_id: send that variant's due alerts now (else every due alert)
 *   POST stock_alerts/cancel       ids[] (admin)
 * A sale counts as "from an alert" when the customer orders that variant within CONVERSION_DAYS of the alert.
 */
class StockAlertsApiController extends Controller
{
    public const CONVERSION_DAYS = 14;

    private const SETTINGS = [
        'stock_alerts_enabled', 'price_drop_alerts_enabled', 'price_drop_for_favorites', 'price_drop_min_percent',
        'stock_alert_push', 'stock_alert_sms', 'stock_alert_mail',
    ];

    /** Seller panel: the seller's id; admin: null. */
    private function sellerScope(): ?int
    {
        $user = auth()->user();
        if ((int) ($user->role_id ?? 0) === Role::$roleSeller || request()->is('api/seller/*')) {
            $id = optional($user->seller)->id;
            return $id ? (int) $id : -1; // -1: a seller account without a store sees nothing
        }
        return null;
    }

    private function baseQuery(Request $request, ?int $sellerId)
    {
        $moduleId = (int) ($request->header('X-Module-Id') ?: 0);
        $q = DB::table('product_stock_alerts as a')
            ->join('products as p', 'p.id', '=', 'a.product_id')
            ->when($moduleId > 0, fn ($q) => $q->where('p.module_id', $moduleId))
            ->when($sellerId !== null, fn ($q) => $q->where('a.seller_id', $sellerId))
            ->when($sellerId === null && $request->filled('seller_id'), fn ($q) => $q->where('a.seller_id', (int) $request->seller_id))
            ->when(in_array($request->input('type'), StockAlertService::TYPES, true), fn ($q) => $q->where('a.type', $request->input('type')));
        if ($request->filled('startDate') && $request->filled('endDate')) {
            $q->whereBetween('a.created_at', [$request->startDate . ' 00:00:00', $request->endDate . ' 23:59:59']);
        }
        return $q;
    }

    /** "Ordered within N days of the alert" for alias a (SQL EXISTS). */
    private static function convertedSql(): string
    {
        return 'EXISTS (SELECT 1 FROM order_items oi WHERE oi.user_id = a.user_id AND oi.product_variant_id = a.product_variant_id'
            . ' AND oi.deleted_at IS NULL AND oi.active_status NOT IN (1, 7) AND a.notified_at IS NOT NULL'
            . ' AND oi.created_at >= a.notified_at AND oi.created_at <= DATE_ADD(a.notified_at, INTERVAL ' . self::CONVERSION_DAYS . ' DAY))';
    }

    public function list(Request $request)
    {
        $sellerId = $this->sellerScope();
        $base = $this->baseQuery($request, $sellerId);

        $summary = (clone $base)->selectRaw('SUM(a.status = 1) as waiting, SUM(a.status = 2) as notified, SUM(a.status = 0) as cancelled,'
            . ' SUM(a.status = 2 AND ' . self::convertedSql() . ') as converted, COUNT(DISTINCT a.product_variant_id) as variants,'
            . ' COUNT(DISTINCT CASE WHEN a.status = 1 THEN a.user_id END) as customers_waiting')->first();
        $sales = (float) (clone $base)->where('a.status', ProductStockAlert::STATUS_NOTIFIED)
            ->join('order_items as oi', function ($j) {
                $j->on('oi.user_id', '=', 'a.user_id')->on('oi.product_variant_id', '=', 'a.product_variant_id');
            })
            ->whereNull('oi.deleted_at')->whereNotIn('oi.active_status', [1, 7])
            ->whereRaw('oi.created_at >= a.notified_at AND oi.created_at <= DATE_ADD(a.notified_at, INTERVAL ' . self::CONVERSION_DAYS . ' DAY)')
            ->sum('oi.sub_total');
        $notified = (int) ($summary->notified ?? 0);
        $converted = (int) ($summary->converted ?? 0);

        // Most requested: waiting alerts per variant, with whether it can be ordered now
        $top = (clone $base)->where('a.status', ProductStockAlert::STATUS_WAITING)
            ->join('product_variants as v', 'v.id', '=', 'a.product_variant_id')
            ->leftJoin('attribute_values as av', 'av.id', '=', 'v.attribute_value_id')
            ->groupBy('a.product_variant_id', 'a.product_id', 'p.name', 'p.image', 'av.value', 'v.measurement', 'v.stock', 'v.status', 'p.status', 'p.is_unlimited_stock', 'v.deleted_at', 'p.deleted_at')
            ->selectRaw('a.product_variant_id, a.product_id, p.name as product_name, p.image, COALESCE(NULLIF(av.value, ""), v.measurement) as variant_name,'
                . ' v.stock, ' . StockAlertService::inStockSql('v', 'p') . ' as in_stock, SUM(a.type = "back_in_stock") as back_in_stock,'
                . ' SUM(a.type = "price_drop") as price_drop, COUNT(*) as waiting, MIN(a.created_at) as oldest_request')
            ->orderByDesc('waiting')->limit(10)->get()
            ->map(function ($r) {
                $r->image_url = $r->image ? CommonHelper::getImage($r->image) : '';
                unset($r->image);
                $r->in_stock = (int) $r->in_stock === 1;
                return $r;
            });

        // Alert rows
        $rows = (clone $base)
            ->leftJoin('product_variants as v', 'v.id', '=', 'a.product_variant_id')
            ->leftJoin('attribute_values as av', 'av.id', '=', 'v.attribute_value_id')
            ->leftJoin('users as u', 'u.id', '=', 'a.user_id')
            ->leftJoin('sellers as s', 's.id', '=', 'a.seller_id')
            ->when($request->filled('status') && in_array((int) $request->status, [0, 1, 2], true), fn ($q) => $q->where('a.status', (int) $request->status))
            ->when($request->filled('product_variant_id'), fn ($q) => $q->where('a.product_variant_id', (int) $request->product_variant_id))
            ->when(trim((string) $request->input('search')) !== '', function ($q) use ($request, $sellerId) {
                $term = '%' . trim((string) $request->search) . '%';
                $q->where(function ($w) use ($term, $sellerId) {
                    $w->where('p.name', 'like', $term)->orWhere('u.name', 'like', $term);
                    if ($sellerId === null) {
                        $w->orWhere('u.email', 'like', $term)->orWhere('u.mobile', 'like', $term)->orWhere('s.store_name', 'like', $term);
                    }
                });
            });
        $total = (clone $rows)->count();
        $limit = min(max((int) $request->input('limit', 10), 1), 500);
        $offset = max((int) $request->input('offset', 0), 0);
        $demo = filter_var(isDemoMode(), FILTER_VALIDATE_BOOLEAN);
        $alerts = $rows->orderByDesc('a.id')->offset($offset)->limit($limit)
            ->selectRaw('a.id, a.type, a.source, a.status, a.user_id, a.product_id, a.product_variant_id, a.seller_id, a.price_at_request,'
                . ' a.notified_price, a.notified_at, a.created_at, p.name as product_name, p.image,'
                . ' COALESCE(NULLIF(av.value, ""), v.measurement) as variant_name, ' . StockAlertService::priceSql('v') . ' as current_price,'
                . ' u.name as customer_name, u.email as customer_email, u.mobile as customer_mobile,'
                . ' COALESCE(NULLIF(s.store_name, ""), s.name) as store_name, (a.status = 2 AND ' . self::convertedSql() . ') as converted')
            ->get()
            ->map(function ($r) use ($sellerId, $demo) {
                $r->image_url = $r->image ? CommonHelper::getImage($r->image) : '';
                unset($r->image);
                $r->converted = (int) $r->converted === 1;
                // a seller sees the customer's name only; demo mode hides contact details
                if ($sellerId !== null || $demo) {
                    $r->customer_email = $r->customer_email ? self::mask($r->customer_email) : '';
                    $r->customer_mobile = $r->customer_mobile ? str_repeat('*', max(strlen($r->customer_mobile) - 4, 0)) . substr($r->customer_mobile, -4) : '';
                }
                return $r;
            });

        return CommonHelper::responseWithData([
            'summary' => [
                'waiting' => (int) ($summary->waiting ?? 0),
                'notified' => $notified,
                'cancelled' => (int) ($summary->cancelled ?? 0),
                'converted' => $converted,
                'conversion_rate' => $notified ? round($converted * 100 / $notified, 1) : 0,
                'sales' => round($sales, 2),
                'variants' => (int) ($summary->variants ?? 0),
                'customers_waiting' => (int) ($summary->customers_waiting ?? 0),
                'conversion_days' => self::CONVERSION_DAYS,
            ],
            'top_products' => $top,
            'alerts' => $alerts,
            'enabled' => [
                'back_in_stock' => StockAlertService::enabled(ProductStockAlert::BACK_IN_STOCK),
                'price_drop' => StockAlertService::enabled(ProductStockAlert::PRICE_DROP),
            ],
        ], $total);
    }

    private static function mask(string $email): string
    {
        [$name, $domain] = array_pad(explode('@', $email, 2), 2, '');
        return mb_substr($name, 0, 2) . str_repeat('*', max(mb_strlen($name) - 2, 1)) . ($domain !== '' ? '@' . $domain : '');
    }

    public function settings()
    {
        $values = [];
        foreach (self::SETTINGS as $key) {
            $values[$key] = (string) Setting::get_value($key);
        }
        return CommonHelper::responseWithData([
            'settings' => $values,
            'available' => ['push' => true, 'sms' => SmsHelper::enabled(), 'email' => CartReminderService::mailReady()],
        ]);
    }

    public function saveSettings(Request $request)
    {
        $request->validate([
            'price_drop_min_percent' => 'nullable|numeric|min:1|max:90',
        ]);
        foreach (self::SETTINGS as $key) {
            if (!$request->has($key)) {
                continue;
            }
            $value = $key === 'price_drop_min_percent'
                ? (string) round((float) $request->input($key), 1)
                : ($request->boolean($key) ? '1' : '0');
            Setting::set_value($key, $value);
        }
        Setting::flushCache();
        return CommonHelper::responseSuccessWithData('settings_saved_successfully', $this->settings()->getData(true)['data']);
    }

    /** Sends the due alerts now (one variant, or all) instead of waiting for the 5-minute check. */
    public function sendNow(Request $request)
    {
        $sellerId = $this->sellerScope();
        $variantId = (int) $request->input('product_variant_id', 0);
        if ($sellerId !== null) {
            // a seller: only its own variant, and one at a time
            $own = $variantId && DB::table('product_variants')->join('products', 'products.id', '=', 'product_variants.product_id')
                ->where('product_variants.id', $variantId)->where('products.seller_id', $sellerId)->exists();
            if (!$own) {
                return CommonHelper::responseError('unauthorized_access_2');
            }
        }
        if (!$variantId) {
            StockAlertService::syncFavorites();
        }
        $count = StockAlertService::scan($variantId ?: null);
        return CommonHelper::responseSuccessWithData($count ? 'stock_alerts_queued' : 'no_stock_alerts_due', ['queued' => $count]);
    }

    public function cancel(Request $request)
    {
        $ids = array_values(array_filter(array_map('intval', (array) $request->input('ids', []))));
        if (!$ids) {
            return CommonHelper::responseError('please_select_at_least_one');
        }
        $n = ProductStockAlert::whereIn('id', $ids)->where('status', ProductStockAlert::STATUS_WAITING)
            ->update(['status' => ProductStockAlert::STATUS_CANCELLED, 'updated_at' => now()]);
        return CommonHelper::responseSuccessWithData('stock_alerts_cancelled', ['cancelled' => $n]);
    }
}
