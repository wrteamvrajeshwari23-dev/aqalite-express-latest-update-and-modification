<?php

namespace App\Helpers;

use App\Models\Cart;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Support\Facades\DB;

class ProductHelper
{

    public static function isItemAvailable($product_id, $product_variant_id)
    {

        $variant = ProductVariant::where('product_id', $product_id)->where('id', $product_variant_id)->first();
        if ($variant) {
            $product = Product::where('id', $product_id)->where('status', 1)->first();
            return !empty($product);
        } else {
            return false;
        }
    }

    public static function isItemAvailableWithStock($product_id = null, $product_variant_id, $qty)
    {
        // Fetch the variant first
        $variant = ProductVariant::where('id', $product_variant_id)
            ->where('status', 1)
            ->first();

        if (!$variant) {
            return false;
        }

        // Use product_id from the variant if not provided
        $product_id = $product_id ?? $variant->product_id;

        // Fetch the product
        $product = Product::where('id', $product_id)->where('status', 1)->first();

        if (!$product) {
            return false;
        }

        // If is_unlimited_stock is enabled, return true immediately
        if ($product->is_unlimited_stock == 1) {
            return true;
        }

        // Ensure stock is enough for the requested qty
        if ($product->type == 'packet') {
            return $variant->stock >= $qty;
        } elseif ($product->type == 'loose') {

            return $variant->stock >= $variant->measurement * $qty;
        }
    }
    public static function isItemAvailableWithStockWithProductName($product_variant_id, $qty)
    {
        // Fetch the variant first
        $variant = ProductVariant::where('id', $product_variant_id)
            ->where('status', 1)
            ->first();

        // Check if the variant exists
        if (!$variant) {
            return ['status' => false, 'message' => __('product_variant_not_found')];
        }

        // Fetch the associated product
        $product = Product::where('id', $variant->product_id)
            ->where('status', 1)
            ->first();

        if (!$product) {
            return ['status' => false, 'message' => __('product_not_found_2')];
        }

        // If unlimited stock is enabled, return true immediately
        if ($product->is_unlimited_stock == 1) {
            return ['status' => true, 'message' => __('unlimited_stock_available')];
        }

        // Check if the requested quantity is available
        if ($variant->stock >= $qty) {
            return ['status' => true, 'message' => __('stock_is_sufficient')];
        }

        // If stock is less than requested quantity, return low stock message
        return [
            'status' => false,
            'message' => __('low_stock_only_available_for', ['stock' => $variant->stock, 'product' => $product->name])
        ];
    }


    public static function isItemAvailableInUserCart($user_id, $product_variant_id = "")
    {
        $moduleId = request()->header('X-Module-Id') ?: 1;
        $cart = Cart::where('user_id', $user_id)
            ->whereHas('products', function($query) use ($moduleId) {
                $query->where('module_id', $moduleId);
            });
        if ($product_variant_id != '') {
            $cart->where('product_variant_id', $product_variant_id);
        }
        return $cart->exists();
    }

    public static function getTaxableAmount($product_variant_id)
    {
        return self::getTaxableAmountsBatch([(int) $product_variant_id])->get((int) $product_variant_id);
    }

    /**
     * Taxed prices for N variants in one query. The rate comes from the tax rules for the customer's
     * region (see TaxService; ?address_id= on the request), else the default region. Returns a
     * collection keyed by variant id: id, price, discounted_price, percentage, taxable_amount,
     * taxable_discounted_price, taxable_price, tax_title, tax_breakdown.
     *
     * @param bool $withContext false = ignore the customer's region (default-region rate).
     */
    public static function getTaxableAmountsBatch(array $variantIds, bool $withContext = true)
    {
        if (empty($variantIds)) {
            return collect();
        }
        if ($withContext) {
            \App\Services\TaxService::ensureContext();
        }

        $rows = DB::table('product_variants as pv')
            ->leftJoin('products as p', 'pv.product_id', '=', 'p.id')
            ->whereIn('pv.id', $variantIds)
            ->select('pv.id', 'pv.price', 'pv.discounted_price', 'p.tax_id', 'p.seller_id')
            ->get();

        return $rows->keyBy('id')->map(function ($row) use ($withContext) {
            $rate = \App\Services\TaxService::rateFor((int) $row->tax_id, (int) $row->seller_id, $withContext);
            $pct = (float) $rate['total'];
            $price = (float) $row->price;
            $dp = (float) $row->discounted_price;
            $with = fn ($v) => $v + $v * $pct / 100;

            $result = new \stdClass();
            $result->id = $row->id;
            $result->price = $row->price;
            $result->discounted_price = $row->discounted_price;
            $result->percentage = $pct > 0 ? $pct : null;
            $result->taxable_discounted_price = $dp != 0 ? $with($dp) : $row->discounted_price;
            $result->taxable_price = $price != 0 ? $with($price) : $row->price;
            $result->taxable_amount = $dp != 0 ? $with($dp) : $with($price);
            $result->tax_title = \App\Services\TaxService::titleOf($rate['components']);
            $result->tax_breakdown = $rate['components'];
            return $result;
        });
    }
}
