<?php

namespace App\Services;

use App\Support\RequestMemo;
use App\Models\Country;
use App\Models\Seller;
use App\Models\Tax;
use App\Models\TaxRule;
use Illuminate\Support\Facades\DB;

/**
 * Advanced tax: resolves the rule that applies to (tax category, customer region, branch region).
 *
 * A rule matches when its country matches, its state is empty or equals the customer's state, and
 * its place of supply is "any", or "same"/"different" according to whether the seller's state equals
 * the customer's state. The most specific match wins (state set > whole country, same/different > any).
 * No matching rule means no tax. All components of one rule are added together.
 */
class TaxService
{
    /** Customer region for the current request (set at checkout). */
    private static ?array $context = null;

    public static function setContext(?string $country, ?string $state): void
    {
        self::$context = ['country' => $country, 'state' => $state];
    }

    public static function clearContext(): void
    {
        self::$context = null;
    }

    public static function hasContext(): bool
    {
        return self::$context !== null;
    }

    /**
     * Region from the request when the app sends ?address_id= (cart, product and checkout APIs).
     * Only the signed-in customer's own address is used. No address means the default-region rate.
     */
    public static function ensureContext(): void
    {
        if (self::$context !== null) {
            return;
        }
        $addressId = request()->input('address_id');
        if (!$addressId || !is_numeric($addressId)) {
            return;
        }
        // Customer routes use the api-customers guard (works with or without the auth middleware).
        try {
            $user = auth('api-customers')->user() ?? auth()->user();
        } catch (\Throwable $e) {
            $user = null;
        }
        if (!$user) {
            return;
        }
        $address = \App\Models\UserAddress::where('id', $addressId)->where('user_id', $user->id)->first();
        if ($address) {
            self::setContext($address->country, $address->state);
        }
    }

    /**
     * Rate for one product: the customer's region when known, else the default region.
     * Cached per request. Same shape as resolve().
     */
    public static function rateFor(int $taxId, ?int $sellerId, bool $withContext = true): array
    {
        static $sellerStates = [];
        static $cache = [];
        $useCtx = $withContext && self::$context !== null;
        $key = $taxId . '|' . (int) $sellerId . '|' . ($useCtx ? self::$context['country'] . '/' . self::$context['state'] : 'default');
        if (isset($cache[$key])) {
            return $cache[$key];
        }
        if ($taxId <= 0) {
            return $cache[$key] = ['components' => [], 'total' => 0.0, 'rule_id' => null];
        }
        if (!$useCtx) {
            return $cache[$key] = self::defaultRate($taxId);
        }
        if ($sellerId && !array_key_exists($sellerId, $sellerStates)) {
            $sellerStates[$sellerId] = Seller::where('id', $sellerId)->value('state');
        }
        return $cache[$key] = self::resolve($taxId, self::$context['country'], self::$context['state'], $sellerStates[$sellerId] ?? null);
    }

    public static function titleOf(array $components): string
    {
        return implode(' + ', array_column($components, 'name'));
    }

    public static function norm(?string $v): string
    {
        return mb_strtolower(trim((string) $v));
    }

    /** Store default country (settings.country_code is its dial code). */
    public static function defaultCountry(): ?Country
    {
        static $cache = false;
        if ($cache === false) {
            $dial = DB::table('settings')->where('variable', 'country_code')->value('value');
            $cache = ($dial ? Country::where('dial_code', $dial)->first() : null) ?: Country::orderBy('id')->first();
        }
        return $cache;
    }

    /**
     * @return array{components: array<int, array{name: string, percentage: float}>, total: float, rule_id: ?int}
     */
    public static function resolve(int $taxId, ?string $country, ?string $state, ?string $sellerState): array
    {
        $none = ['components' => [], 'total' => 0.0, 'rule_id' => null];
        if ($taxId <= 0) {
            return $none;
        }

        // Same tax on many products: load its rules once per read-only request (see RequestMemo); only read below.
        $rules = RequestMemo::remember('tax_rules', $taxId, fn () => TaxRule::with(['components', 'country'])
            ->where('tax_id', $taxId)->where('status', 1)->get());

        $c = self::norm($country);
        $s = self::norm($state);
        $ss = self::norm($sellerState);
        $known = $s !== '' && $ss !== '';
        $same = $known && $s === $ss;

        $best = null;
        $bestScore = -1;
        foreach ($rules as $rule) {
            $rc = self::norm(optional($rule->country)->name);
            if ($c !== '' && $rc !== $c && self::norm(optional($rule->country)->code) !== $c) {
                continue;
            }
            $score = 0;
            if ($rule->state !== null && $rule->state !== '') {
                if (self::norm($rule->state) !== $s) {
                    continue;
                }
                $score += 2;
            }
            if ($rule->place_of_supply === 'same') {
                if (!$same) continue;
                $score += 1;
            } elseif ($rule->place_of_supply === 'different') {
                if (!$known || $same) continue;
                $score += 1;
            }
            if ($score > $bestScore) {
                $best = $rule;
                $bestScore = $score;
            }
        }

        if (!$best) {
            return $none;
        }
        $components = $best->components->map(fn ($x) => [
            'name' => $x->name, 'percentage' => (float) $x->percentage,
        ])->values()->all();

        return [
            'components' => $components,
            'total'      => round(array_sum(array_column($components, 'percentage')), 3),
            'rule_id'    => $best->id,
        ];
    }

    /** Rate shown when no address is known: default country, whole-country, any place of supply. */
    public static function defaultRate(int $taxId): array
    {
        $country = self::defaultCountry();
        $r = self::resolve($taxId, $country?->name, null, null);
        if ($r['rule_id']) {
            return $r;
        }
        // Only same/different rules exist: show the whole-country one with the lowest id.
        $rule = TaxRule::with('components')->where('tax_id', $taxId)->where('status', 1)
            ->when($country, fn ($q) => $q->where('country_id', $country->id))
            ->where(fn ($q) => $q->whereNull('state')->orWhere('state', ''))
            ->orderBy('id')->first();
        if (!$rule) {
            return $r;
        }
        $components = $rule->components->map(fn ($x) => ['name' => $x->name, 'percentage' => (float) $x->percentage])->all();
        return ['components' => $components, 'total' => round(array_sum(array_column($components, 'percentage')), 3), 'rule_id' => $rule->id];
    }

    /**
     * Keeps taxes.percentage (read by catalog / cart price queries) in step with the rules:
     * it holds the default-region rate. Call after any rule or category change.
     */
    public static function syncCategoryRate(int $taxId): void
    {
        $r = self::defaultRate($taxId);
        Tax::where('id', $taxId)->update(['percentage' => $r['total']]);
    }

    /**
     * Re-prices the tax of checkout line items (rows from CommonHelper::getProductByVariantId)
     * for the customer's region. Sets tax_percentage, tax_title and tax_breakdown on each row.
     */
    public static function applyToItems($items): void
    {
        self::ensureContext();
        if (self::$context === null || empty($items)) {
            return;
        }
        $taxIds = DB::table('products')->whereIn('id', collect($items)->pluck('product_id'))->pluck('tax_id', 'id');
        $sellerStates = Seller::whereIn('id', collect($items)->pluck('seller_id')->filter())->pluck('state', 'id');

        foreach ($items as $item) {
            $taxId = (int) ($taxIds[$item->product_id] ?? 0);
            $r = self::resolve($taxId, self::$context['country'], self::$context['state'], $sellerStates[$item->seller_id] ?? null);
            $item->tax_percentage = $r['total'];
            $item->tax_title = self::titleOf($r['components']);
            $item->tax_breakdown = $r['components'];
        }
    }

    /** Per-unit component amounts for one line, ready for order_items.tax_breakdown. */
    public static function breakdownAmounts(?array $components, float $unitPrice): array
    {
        return array_map(fn ($c) => [
            'name'       => $c['name'],
            'percentage' => $c['percentage'],
            'amount'     => round($unitPrice * $c['percentage'] / 100, 2),
        ], $components ?? []);
    }
}
