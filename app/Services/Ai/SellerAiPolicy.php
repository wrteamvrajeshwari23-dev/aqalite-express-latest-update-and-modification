<?php

namespace App\Services\Ai;

use App\Models\Role;
use App\Models\Setting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What sellers (owners and their staff) may do with AI. Settings > AI Settings > Seller AI access, one row for all
 * sellers (`ai_seller_access`, JSON):
 *
 *   enabled         sellers may use AI at all
 *   monthly_tokens  tokens one seller may use per calendar month over every feature (null = no limit)
 *   features.chat     {enabled, monthly_tokens}  chat: suggested reply, summary, improve my message
 *   features.product  {enabled, monthly_tokens}  product add / edit: AI writer, description, translations
 *
 * AiManager calls check() before every request made by a seller login and logs the tokens with the seller id, so a
 * seller's staff share their seller's allowance. Admin and delivery boy use is never limited here.
 */
final class SellerAiPolicy
{
    public const KEY = 'ai_seller_access';
    public const FEATURES = ['chat', 'product'];

    /** AiManager feature names -> seller feature group. Anything else counts only toward the overall limit. */
    private const GROUPS = [
        'chat' => 'chat',
        'chat_tags' => 'chat',
        'product_writer' => 'product',
        'prompt_web' => 'product',
        'prompt_app' => 'product',
        'translate' => 'product',
    ];

    public static function defaults(): array
    {
        return [
            'enabled' => 1,
            'monthly_tokens' => null,
            'features' => [
                'chat' => ['enabled' => 1, 'monthly_tokens' => null],
                'product' => ['enabled' => 1, 'monthly_tokens' => null],
            ],
        ];
    }

    public static function get(): array
    {
        $raw = json_decode((string) Setting::get_value(self::KEY), true);
        return self::normalize(is_array($raw) ? $raw : []);
    }

    public static function normalize(array $in): array
    {
        $limit = function ($v) {
            if ($v === null || $v === '' || !is_numeric($v)) {
                return null;
            }
            $v = (int) $v;
            return $v > 0 ? min($v, 1000000000) : null;
        };
        $bool = fn ($v, $default) => $v === null ? $default : (filter_var($v, FILTER_VALIDATE_BOOLEAN) ? 1 : 0);
        $d = self::defaults();
        $out = [
            'enabled' => $bool($in['enabled'] ?? null, $d['enabled']),
            'monthly_tokens' => $limit($in['monthly_tokens'] ?? null),
            'features' => [],
        ];
        foreach (self::FEATURES as $f) {
            $row = is_array($in['features'][$f] ?? null) ? $in['features'][$f] : [];
            $out['features'][$f] = [
                'enabled' => $bool($row['enabled'] ?? null, $d['features'][$f]['enabled']),
                'monthly_tokens' => $limit($row['monthly_tokens'] ?? null),
            ];
        }
        return $out;
    }

    public static function save(array $in): array
    {
        $policy = self::normalize($in);
        Setting::set_value(self::KEY, json_encode($policy));
        Setting::flushCache();
        return $policy;
    }

    public static function group(string $feature): ?string
    {
        return self::GROUPS[$feature] ?? null;
    }

    /** The seller behind the current panel login (owner or staff), or null for admin, delivery boy, customer, CLI. */
    public static function currentSellerId(): ?int
    {
        try {
            $user = auth('api')->user();
        } catch (\Throwable $e) {
            return null;
        }
        if (!$user) {
            return null;
        }
        $isSeller = (int) ($user->role_id ?? 0) === Role::$roleSeller || (method_exists($user, 'isSellerUser') && $user->isSellerUser());
        if (!$isSeller) {
            return null;
        }
        $seller = method_exists($user, 'seller') ? $user->seller : null;
        $id = $seller ? (int) $seller->id : (int) ($user->seller_id ?? 0);
        return $id > 0 ? $id : null;
    }

    /** Tokens a seller used this calendar month: ['total' => n, 'chat' => n, 'product' => n]. */
    public static function usage(int $sellerId): array
    {
        $out = ['total' => 0] + array_fill_keys(self::FEATURES, 0);
        if (!Schema::hasColumn('ai_usage_logs', 'seller_id')) {
            return $out;
        }
        $rows = DB::table('ai_usage_logs')->where('seller_id', $sellerId)->where('created_at', '>=', now()->startOfMonth())
            ->groupBy('feature')->select('feature', DB::raw('COALESCE(SUM(input_tokens),0) + COALESCE(SUM(output_tokens),0) as tokens'))->get();
        foreach ($rows as $r) {
            $out['total'] += (int) $r->tokens;
            if ($g = self::group((string) $r->feature)) {
                $out[$g] += (int) $r->tokens;
            }
        }
        return $out;
    }

    /** Error key when this seller may not run $feature now, else null. */
    public static function denial(int $sellerId, string $feature): ?string
    {
        $p = self::get();
        if (!$p['enabled']) {
            return 'ai_not_enabled_for_sellers';
        }
        $group = self::group($feature);
        if ($group && !$p['features'][$group]['enabled']) {
            return $group === 'chat' ? 'ai_chat_not_enabled_for_sellers' : 'ai_products_not_enabled_for_sellers';
        }
        if ($p['monthly_tokens'] === null && (!$group || $p['features'][$group]['monthly_tokens'] === null)) {
            return null;
        }
        $used = self::usage($sellerId);
        if ($p['monthly_tokens'] !== null && $used['total'] >= $p['monthly_tokens']) {
            return 'ai_monthly_limit_reached';
        }
        if ($group && $p['features'][$group]['monthly_tokens'] !== null && $used[$group] >= $p['features'][$group]['monthly_tokens']) {
            return 'ai_monthly_limit_reached';
        }
        return null;
    }

    /** Whether sellers may use a feature group at all (switches only; limits are checked per request). */
    public static function allows(string $group): bool
    {
        $p = self::get();
        return (bool) $p['enabled'] && (bool) ($p['features'][$group]['enabled'] ?? true);
    }

    /** For the seller panel: whether each AI feature can be used now, and the usage against the limits. */
    public static function forSeller(int $sellerId): array
    {
        $p = self::get();
        $used = self::usage($sellerId);
        $features = [];
        foreach (self::FEATURES as $f) {
            $features[$f] = [
                'allowed' => self::denial($sellerId, $f === 'chat' ? 'chat' : 'product_writer') === null,
                'used' => $used[$f],
                'limit' => $p['features'][$f]['monthly_tokens'],
            ];
        }
        return ['enabled' => (bool) $p['enabled'], 'used' => $used['total'], 'limit' => $p['monthly_tokens'], 'features' => $features];
    }
}
