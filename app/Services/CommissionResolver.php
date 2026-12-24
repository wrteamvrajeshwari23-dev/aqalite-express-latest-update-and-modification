<?php

namespace App\Services;

use App\Models\Category;
use App\Models\CommissionRule;
use App\Models\Seller;

/**
 * Finds the commission % (of the taxable value) for one order line. Each seller is on one of two types
 * (sellers.commission_type, set by the admin):
 *   'seller'   one rate for every item: sellers.commission (0 = no commission, e.g. offline deals)  (source: seller)
 *   'category' the seller's own rate per category (one for every category the seller sells in). The rate of the
 *              product's category, or of the closest parent category that has one, applies    (source: seller_category)
 *              Safety net if none matches: sellers.commission.                                  (source: seller)
 * There is no store-wide or category-wide rate. With no seller given the rate is 0 (global).
 */
class CommissionResolver
{
    /** @var array<int, int[]> */
    private array $chains = [];

    /**
     * @return array{rate: float, source: string, category_id: int|null, rule_id: int|null}
     */
    public function resolve(?int $sellerId, ?int $categoryId): array
    {
        $seller = $sellerId
            ? Seller::withoutGlobalScopes()->where('id', $sellerId)->first(['id', 'commission', 'commission_type'])
            : null;

        if (!$seller) {
            return $this->hit(0.0, 'global', null, null);
        }
        if (($seller->commission_type ?? 'seller') !== 'category') {
            return $this->hit((float) $seller->commission, 'seller', null, null);
        }

        $chain = $this->categoryChain((int) $categoryId);
        $rules = CommissionRule::query()
            ->where('status', 1)->where('seller_id', (int) $sellerId)
            ->whereIn('category_id', $chain ?: [0])
            ->get();

        foreach ($chain as $cid) {
            $r = $rules->first(fn ($r) => (int) $r->category_id === $cid);
            if ($r) {
                return $this->hit($r->rate_percent, 'seller_category', $cid, $r->id);
            }
        }

        return $this->hit((float) $seller->commission, 'seller', null, null);
    }

    /** Commission amount for a base, rounded half-up to 2 places and never above the base. */
    public static function fee(float $base, float $ratePercent): float
    {
        return round(min($base * $ratePercent / 100, $base), 2, PHP_ROUND_HALF_UP);
    }

    /** [leaf, parent, ..., root] */
    public function categoryChain(int $categoryId): array
    {
        if (!$categoryId) {
            return [];
        }
        if (isset($this->chains[$categoryId])) {
            return $this->chains[$categoryId];
        }
        $chain = [];
        $id = $categoryId;
        for ($i = 0; $id > 0 && $i < 20 && !in_array($id, $chain, true); $i++) {
            $chain[] = $id;
            $id = (int) Category::withoutGlobalScopes()->where('id', $id)->value('parent_id');
        }
        return $this->chains[$categoryId] = $chain;
    }

    /** The category plus all its descendants (they inherit the category rate). */
    public static function descendantIds(int $categoryId): array
    {
        $ids = [$categoryId];
        $frontier = [$categoryId];
        for ($i = 0; $i < 20 && $frontier; $i++) {
            $frontier = Category::withoutGlobalScopes()->whereIn('parent_id', $frontier)->pluck('id')->map(fn ($v) => (int) $v)->diff($ids)->all();
            $ids = array_merge($ids, $frontier);
        }
        return $ids;
    }

    private function hit(float $rate, string $source, ?int $categoryId, ?int $ruleId): array
    {
        return ['rate' => (float) $rate, 'source' => $source, 'category_id' => $categoryId, 'rule_id' => $ruleId];
    }
}
