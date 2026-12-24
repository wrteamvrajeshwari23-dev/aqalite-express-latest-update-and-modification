<?php

namespace App\Services;

use App\Helpers\CommonHelper;
use App\Helpers\SmsHelper;
use App\Jobs\SendStockAlertsJob;
use App\Models\ProductStockAlert;
use App\Models\Setting;
use App\Models\UserToken;
use App\Support\Background;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Back-in-stock and price-drop alerts.
 *
 * Stock and prices are changed in many places (orders, cancels, returns, POS, product forms, bulk edits, imports), so
 * alerts are not hooked into each of them: `stock-alerts:scan` (every 5 minutes) finds the waiting alerts whose variant is
 * available again, or whose price fell far enough, claims them (status 1 -> 2 in one UPDATE, so nothing is sent twice) and
 * queues the messages. Push uses the notification templates back_in_stock / price_drop (tap opens the product), SMS the
 * SMS templates of the same name, e-mail the notification template text.
 */
class StockAlertService
{
    public const TYPES = [ProductStockAlert::BACK_IN_STOCK, ProductStockAlert::PRICE_DROP];

    public static function enabled(string $type): bool
    {
        $key = $type === ProductStockAlert::PRICE_DROP ? 'price_drop_alerts_enabled' : 'stock_alerts_enabled';
        return (string) Setting::get_value($key) === '1';
    }

    /** Channels the store has switched on and can send on now. */
    public static function channels(): array
    {
        return [
            'push' => (string) Setting::get_value('stock_alert_push') !== '0',
            'sms' => (string) Setting::get_value('stock_alert_sms') === '1' && SmsHelper::enabled(),
            'email' => (string) Setting::get_value('stock_alert_mail') === '1' && CartReminderService::mailReady(),
        ];
    }

    public static function minDropPercent(): float
    {
        $p = (float) Setting::get_value('price_drop_min_percent');
        return $p > 0 ? min($p, 90) : 5.0;
    }

    /** SQL for "the customer pays this": the discounted price when set, else the price. */
    public static function priceSql(string $v = 'product_variants'): string
    {
        return "(CASE WHEN {$v}.discounted_price > 0 AND {$v}.discounted_price < {$v}.price THEN {$v}.discounted_price ELSE {$v}.price END)";
    }

    /** SQL for "can be ordered now": live product and variant, unlimited stock or stock left (as the product page shows it). */
    public static function inStockSql(string $v = 'product_variants', string $p = 'products'): string
    {
        return "({$v}.status = 1 AND {$v}.deleted_at IS NULL AND {$p}.status = 1 AND {$p}.deleted_at IS NULL"
            . " AND ({$p}.is_unlimited_stock = 1 OR {$v}.stock > 0))";
    }

    /** One variant with what an alert needs (null when gone). */
    public static function variant(int $variantId): ?object
    {
        return DB::table('product_variants')
            ->join('products', 'products.id', '=', 'product_variants.product_id')
            ->leftJoin('attribute_values', 'attribute_values.id', '=', 'product_variants.attribute_value_id')
            ->leftJoin('sellers', 'sellers.id', '=', 'products.seller_id')
            ->where('product_variants.id', $variantId)
            ->selectRaw('product_variants.id, product_variants.product_id, products.seller_id, products.module_id, products.name as product_name,'
                . ' products.slug, products.image, COALESCE(NULLIF(attribute_values.value, ""), product_variants.measurement) as variant_name,'
                . ' COALESCE(NULLIF(sellers.store_name, ""), sellers.name) as store_name,'
                . ' ' . self::priceSql() . ' as price, ' . self::inStockSql() . ' as in_stock')
            ->first();
    }

    /* ------------------------------------------------------------------------------------------- customer */

    /**
     * Ask for an alert. Back in stock: only for a variant that is out of stock now. Price drop: remembers today's price.
     * Asking again re-opens a notified or cancelled alert. Returns [ok, message key, row|null].
     */
    public static function subscribe(int $userId, int $variantId, string $type): array
    {
        if (!in_array($type, self::TYPES, true)) {
            return [false, 'invalid_alert_type', null];
        }
        if (!self::enabled($type)) {
            return [false, $type === ProductStockAlert::PRICE_DROP ? 'price_drop_alerts_are_off' : 'stock_alerts_are_off', null];
        }
        $v = self::variant($variantId);
        if (!$v) {
            return [false, 'product_not_found', null];
        }
        if ($type === ProductStockAlert::BACK_IN_STOCK && (int) $v->in_stock === 1) {
            return [false, 'product_already_in_stock', null];
        }
        $row = ProductStockAlert::updateOrCreate(
            ['user_id' => $userId, 'product_variant_id' => $variantId, 'type' => $type],
            [
                'product_id' => $v->product_id, 'seller_id' => (int) $v->seller_id, 'module_id' => (int) $v->module_id,
                'source' => 'request', 'status' => ProductStockAlert::STATUS_WAITING,
                'price_at_request' => round((float) $v->price, 2), 'notified_price' => null, 'notified_at' => null,
            ]
        );
        return [true, $type === ProductStockAlert::PRICE_DROP ? 'price_drop_alert_saved' : 'notify_me_saved', $row];
    }

    public static function unsubscribe(int $userId, int $variantId, string $type): int
    {
        return ProductStockAlert::where('user_id', $userId)->where('product_variant_id', $variantId)->where('type', $type)
            ->where('status', ProductStockAlert::STATUS_WAITING)->update(['status' => ProductStockAlert::STATUS_CANCELLED, 'updated_at' => now()]);
    }

    /** Waiting alerts of one customer on these variants: [variant_id => ['back_in_stock' => true, 'price_drop' => true]]. */
    public static function flagsFor(int $userId, array $variantIds): array
    {
        if (!$userId || !$variantIds) {
            return [];
        }
        $out = [];
        ProductStockAlert::waiting()->where('user_id', $userId)->whereIn('product_variant_id', $variantIds)
            ->where('source', 'request')->get(['product_variant_id', 'type'])
            ->each(function ($r) use (&$out) {
                $out[$r->product_variant_id][$r->type] = true;
            });
        return $out;
    }

    /* ----------------------------------------------------------------------------------------------- scan */

    /**
     * Favourites get price-drop alerts without asking (setting price_drop_for_favorites): one alert per variant of a
     * favourite product, remembering today's price. An alert already sent is re-armed a week later at the price it was
     * sent at, so a further drop is announced again.
     */
    public static function syncFavorites(): int
    {
        if (!self::enabled(ProductStockAlert::PRICE_DROP) || (string) Setting::get_value('price_drop_for_favorites') !== '1') {
            return 0;
        }
        $added = 0;
        DB::table('favorites')
            ->join('products', 'products.id', '=', 'favorites.product_id')
            ->join('product_variants', 'product_variants.product_id', '=', 'products.id')
            ->leftJoin('product_stock_alerts as a', function ($j) {
                $j->on('a.user_id', '=', 'favorites.user_id')->on('a.product_variant_id', '=', 'product_variants.id')
                    ->where('a.type', '=', ProductStockAlert::PRICE_DROP);
            })
            ->whereNull('a.id')->whereNull('products.deleted_at')->whereNull('product_variants.deleted_at')
            ->selectRaw('favorites.user_id, product_variants.id as variant_id, products.id as product_id, products.seller_id, products.module_id, '
                . self::priceSql() . ' as price')
            ->orderBy('favorites.id')
            ->chunk(500, function ($rows) use (&$added) {
                $insert = [];
                foreach ($rows as $r) {
                    $insert[] = [
                        'user_id' => $r->user_id, 'product_id' => $r->product_id, 'product_variant_id' => $r->variant_id,
                        'seller_id' => (int) $r->seller_id, 'module_id' => (int) $r->module_id, 'type' => ProductStockAlert::PRICE_DROP,
                        'source' => 'favorite', 'status' => ProductStockAlert::STATUS_WAITING, 'price_at_request' => round((float) $r->price, 2),
                        'created_at' => now(), 'updated_at' => now(),
                    ];
                }
                $added += DB::table('product_stock_alerts')->insertOrIgnore($insert);
            });

        // re-arm favourites a week after their last alert (the new price is the one to beat)
        ProductStockAlert::where('type', ProductStockAlert::PRICE_DROP)->where('source', 'favorite')
            ->where('status', ProductStockAlert::STATUS_NOTIFIED)->where('notified_at', '<', now()->subDays(7))
            ->update(['status' => ProductStockAlert::STATUS_WAITING, 'price_at_request' => DB::raw('notified_price'), 'updated_at' => now()]);
        // a favourite removed: its waiting alert goes
        ProductStockAlert::where('type', ProductStockAlert::PRICE_DROP)->where('source', 'favorite')->where('status', ProductStockAlert::STATUS_WAITING)
            ->whereNotExists(fn ($q) => $q->from('favorites')->whereColumn('favorites.user_id', 'product_stock_alerts.user_id')
                ->whereColumn('favorites.product_id', 'product_stock_alerts.product_id'))
            ->update(['status' => ProductStockAlert::STATUS_CANCELLED, 'updated_at' => now()]);
        return $added;
    }

    /** Waiting alerts that are due now, as a query on product_stock_alerts (optionally for one variant). */
    public static function dueQuery(string $type, ?int $variantId = null)
    {
        $q = DB::table('product_stock_alerts')
            ->join('product_variants', 'product_variants.id', '=', 'product_stock_alerts.product_variant_id')
            ->join('products', 'products.id', '=', 'product_variants.product_id')
            ->where('product_stock_alerts.status', ProductStockAlert::STATUS_WAITING)
            ->where('product_stock_alerts.type', $type)
            ->whereRaw(self::inStockSql())
            ->when($variantId, fn ($q) => $q->where('product_stock_alerts.product_variant_id', $variantId));
        if ($type === ProductStockAlert::PRICE_DROP) {
            $factor = 1 - self::minDropPercent() / 100;
            $q->whereNotNull('product_stock_alerts.price_at_request')
                ->whereRaw(self::priceSql() . ' <= ROUND(product_stock_alerts.price_at_request * ?, 2)', [$factor]);
        }
        return $q;
    }

    /**
     * Claims the due alerts (status 1 -> 2, with the price at this moment) and queues their messages in batches of 200.
     * Returns how many were claimed.
     */
    public static function scan(?int $variantId = null): int
    {
        $claimed = 0;
        foreach (self::TYPES as $type) {
            if (!self::enabled($type)) {
                continue;
            }
            self::dueQuery($type, $variantId)->orderBy('product_stock_alerts.id')
                ->select('product_stock_alerts.id', DB::raw(self::priceSql() . ' as price'))
                ->chunkById(200, function ($rows) use (&$claimed) {
                    $ids = [];
                    foreach ($rows as $r) {
                        // claim one by one so the price stored is the one announced; a parallel run claims nothing twice
                        $ok = ProductStockAlert::where('id', $r->id)->where('status', ProductStockAlert::STATUS_WAITING)->update([
                            'status' => ProductStockAlert::STATUS_NOTIFIED, 'notified_price' => round((float) $r->price, 2),
                            'notified_at' => now(), 'updated_at' => now(),
                        ]);
                        if ($ok) {
                            $ids[] = $r->id;
                        }
                    }
                    if ($ids) {
                        $claimed += count($ids);
                        Background::job(new SendStockAlertsJob($ids), Background::NOTIFICATIONS);
                    }
                }, 'product_stock_alerts.id', 'id');
        }
        return $claimed;
    }

    /* --------------------------------------------------------------------------------------------- sending */

    /** Sends the claimed alerts. Returns the number of messages per channel. */
    public static function send(array $alertIds): array
    {
        $count = ['push' => 0, 'sms' => 0, 'email' => 0];
        $channels = self::channels();
        $currency = (string) Setting::get_value('currency');
        $appName = (string) Setting::get_value('app_name');
        $alerts = ProductStockAlert::whereIn('id', $alertIds)->where('status', ProductStockAlert::STATUS_NOTIFIED)->get();
        $users = DB::table('users')->whereIn('id', $alerts->pluck('user_id')->unique())->get()->keyBy('id');
        $variants = [];

        foreach ($alerts as $alert) {
            try {
                $user = $users[$alert->user_id] ?? null;
                if (!$user || (isset($user->status) && (int) $user->status !== 1)) {
                    continue;
                }
                $v = $variants[$alert->product_variant_id] ??= self::variant((int) $alert->product_variant_id);
                if (!$v) {
                    continue;
                }
                $price = self::money($alert->notified_price ?? $v->price);
                $old = self::money($alert->price_at_request ?? $v->price);
                $values = [
                    'customer_name' => (string) ($user->name ?? ''), 'product_name' => (string) $v->product_name,
                    'variant_name' => (string) $v->variant_name, 'price' => $price, 'old_price' => $old, 'currency' => $currency,
                    'store_name' => (string) ($v->store_name ?: $appName), 'app_name' => $appName,
                ];
                $type = $alert->type;

                if ($channels['push']) {
                    $tokens = UserToken::where('user_id', $user->id)->where('type', 'customer')->get();
                    if ($tokens->isNotEmpty()) {
                        $image = $v->image ? (string) CommonHelper::getImage($v->image) : '';
                        CommonHelper::sendNotificationByTemplate($tokens, $type, $values, 'product', $v->product_id, $image,
                            null, null, 'product', $v->product_id, $v->slug, '', $v->module_id ?: null);
                        $count['push']++;
                    }
                }
                if ($channels['sms'] && trim((string) ($user->mobile ?? '')) !== '') {
                    $sms = [
                        '[Customer Name]' => $values['customer_name'], '[Product Name]' => $values['product_name'],
                        '[Variant]' => $values['variant_name'], '[Price]' => $currency . $price, '[Old Price]' => $currency . $old,
                        '[Store Name]' => $appName,
                    ];
                    $message = SmsHelper::render($type, $sms);
                    if ($message !== '') {
                        SmsHelper::queue(trim((string) ($user->country_code ?? '') . $user->mobile), $message, ['type' => $type, 'values' => $sms]);
                        $count['sms']++;
                    }
                }
                if ($channels['email'] && filter_var((string) ($user->email ?? ''), FILTER_VALIDATE_EMAIL)) {
                    $content = CommonHelper::getNotificationTemplateContent($type, (int) CommonHelper::getDefaultLanguageId());
                    $subject = CommonHelper::replacePlaceholders((string) ($content['title'] ?? ''), $values);
                    $body = CommonHelper::replacePlaceholders((string) ($content['message'] ?? ''), $values);
                    if (trim($subject . $body) !== '') {
                        CommonHelper::queueMail($user->email, $subject !== '' ? $subject : $appName, [
                            'name' => $user->name, 'type' => 'promotional_mail', 'content' => nl2br(e($body)),
                            'notify_event' => $type, 'notify_audience' => 'customer',
                        ]);
                        $count['email']++;
                    }
                }
            } catch (\Throwable $e) {
                Log::error('[StockAlert] alert ' . $alert->id . ': ' . $e->getMessage());
            }
        }
        return $count;
    }

    private static function money($value): string
    {
        return number_format((float) $value, 2, '.', '');
    }
}
