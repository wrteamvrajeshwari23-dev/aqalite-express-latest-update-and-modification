<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Support\Collection;

/**
 * Stock of POS sales, bill edits and returns. lock() locks every variant of the products involved (SELECT ... FOR
 * UPDATE, in id order) for the rest of the transaction, so two tills cannot sell the same units.
 *
 *  - packet: each variant has its own stock, counted in units (quantity).
 *  - loose: the variants of a product with the same stock unit share one stock, counted in that unit
 *    (measurement x quantity); every variant of the pool gets the new figure.
 *  - unlimited stock products are never counted.
 *
 * A sale is refused when the stock cannot cover it (never clamped to 0).
 */
class PosStock
{
    /** @var Collection<int, ProductVariant> locked variants by id */
    private Collection $variants;
    /** @var Collection<int, Product> */
    private Collection $products;

    private function __construct(Collection $variants, Collection $products)
    {
        $this->variants = $variants;
        $this->products = $products;
    }

    /** Lock the variants of every product these variant ids belong to (call inside a transaction). */
    public static function lock(array $variantIds): self
    {
        $variantIds = array_values(array_unique(array_filter(array_map('intval', $variantIds))));
        $productIds = $variantIds ? ProductVariant::whereIn('id', $variantIds)->pluck('product_id')->unique()->values()->all() : [];
        $variants = $productIds
            ? ProductVariant::whereIn('product_id', $productIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id')
            : collect();
        $products = $productIds ? Product::withoutGlobalScopes()->whereIn('id', $productIds)->get()->keyBy('id') : collect();
        return new self($variants, $products);
    }

    public function variant(int $id): ?ProductVariant
    {
        return $this->variants->get($id);
    }

    public function product(int $id): ?Product
    {
        return $this->products->get($id);
    }

    private function counted(?ProductVariant $v, ?Product $p): bool
    {
        return $v && $p && (int) $p->is_unlimited_stock !== 1 && in_array($p->type, ['packet', 'loose'], true);
    }

    private function poolKey(ProductVariant $v, Product $p): string
    {
        return $p->type === 'loose' ? 'l:' . $p->id . ':' . (int) $v->stock_unit_id : 'v:' . $v->id;
    }

    /** Stock units a quantity of this variant uses: packet = quantity, loose = measurement x quantity. */
    private function units(ProductVariant $v, Product $p, int $qty): float
    {
        return $p->type === 'loose' ? (float) $v->measurement * $qty : (float) $qty;
    }

    /**
     * The first product whose stock cannot cover these changes, or null when all fit.
     * $changes: variant id => quantity to take (negative = given back, e.g. a lower quantity on a bill edit).
     */
    public function shortage(array $changes): ?Product
    {
        $need = [];
        $have = [];
        $who = [];
        foreach ($changes as $variantId => $qty) {
            $v = $this->variant((int) $variantId);
            $p = $v ? $this->product((int) $v->product_id) : null;
            if (!$this->counted($v, $p)) {
                continue;
            }
            $key = $this->poolKey($v, $p);
            $need[$key] = ($need[$key] ?? 0) + $this->units($v, $p, (int) $qty);
            $have[$key] = (float) $v->stock;
            $who[$key] = $p;
        }
        foreach ($need as $key => $units) {
            if ($units > 0 && $units > $have[$key] + 1e-9) {
                return $who[$key];
            }
        }
        return null;
    }

    /**
     * Take (positive) or give back (negative) stock: variant id => quantity. Returns the variants whose stock went
     * down (for the low stock notification). Check shortage() first: this does not refuse.
     */
    public function apply(array $changes): array
    {
        $lowered = [];
        foreach ($changes as $variantId => $qty) {
            $qty = (int) $qty;
            $v = $this->variant((int) $variantId);
            $p = $v ? $this->product((int) $v->product_id) : null;
            if ($qty === 0 || !$this->counted($v, $p)) {
                continue;
            }
            $stock = (float) $v->stock - $this->units($v, $p, $qty);
            $pool = $p->type === 'loose'
                ? $this->variants->filter(fn ($x) => (int) $x->product_id === (int) $p->id && (int) $x->stock_unit_id === (int) $v->stock_unit_id)
                : collect([$v]);
            foreach ($pool as $x) {
                $x->stock = $stock;
                if ($stock <= 0) {
                    $x->status = ProductVariant::$statusSoldOut;
                } elseif ((int) $x->status === ProductVariant::$statusSoldOut) {
                    $x->status = ProductVariant::$statusAvailable;
                }
                $x->save();
            }
            if ($qty > 0) {
                $lowered[$v->id] = $v;
            }
        }
        return array_values($lowered);
    }

    /** Put stock back (a return or a removed line): the reverse of a sale. */
    public static function restore(int $variantId, int $qty): void
    {
        if ($qty > 0) {
            self::lock([$variantId])->apply([$variantId => -$qty]);
        }
    }
}
