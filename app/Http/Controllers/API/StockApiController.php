<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Role;
use App\Support\PanelUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Stock Management list: inline edit of one value of one variant (stock, price, discounted price, low stock limit).
 * Admin panel: POST stock/inline_update. Seller panel: POST seller/stock/inline_update (own products only).
 */
class StockApiController extends Controller
{
    private const FIELDS = ['stock', 'price', 'discounted_price', 'low_stock_limit'];

    public function inlineUpdate(Request $request)
    {
        $user = auth()->user();
        $isSellerRoute = str_starts_with(ltrim($request->path(), '/'), 'api/seller/');
        $sellerId = PanelUser::sellerId($user);

        // Seller panel route only for seller logins, admin route only for admin staff.
        if ($isSellerRoute ? !$sellerId : !PanelUser::isAdminStaff($user)) {
            return response()->json(['status' => 0, 'message' => __('unauthorized_access_2')], 403);
        }

        $field = (string) $request->input('field');
        if (!in_array($field, self::FIELDS, true)) {
            return CommonHelper::responseError('Unknown field.');
        }

        // Stock and the low stock limit: stock rights. Prices: product edit rights.
        $isPrice = in_array($field, ['price', 'discounted_price'], true);
        $allowed = $sellerId
            ? ($isPrice ? PanelUser::can('product_update') : (PanelUser::can('seller_stock_update') || PanelUser::can('product_update')))
            : ($isPrice ? PanelUser::can('product_update') : (PanelUser::can('stock_management') || PanelUser::can('product_update')));
        if (!$allowed) {
            return response()->json(['status' => 0, 'message' => __('unauthorized_access_2')], 403);
        }

        $variantId = (int) $request->input('variant_id');
        $variant = $variantId > 0 ? ProductVariant::find($variantId) : null;
        if (!$variant || !empty($variant->deleted_at)) {
            return CommonHelper::responseError(__('the_selected_product_variant_does_not_exist'));
        }
        $product = Product::withoutGlobalScopes()->select(['id', 'seller_id', 'is_unlimited_stock'])->find($variant->product_id);
        if (!$product || ($sellerId && (int) $product->seller_id !== $sellerId)) {
            return response()->json(['status' => 0, 'message' => __('unauthorized_access_2')], 403);
        }

        $raw = $request->input('value');
        $raw = is_string($raw) ? trim($raw) : $raw;

        if ($field === 'low_stock_limit') {
            // Empty = use the store default.
            if ($raw === null || $raw === '') {
                $value = null;
            } elseif (!is_numeric($raw) || floor((float) $raw) != (float) $raw || (int) $raw < 0 || (int) $raw > 1000000) {
                return CommonHelper::responseError('The low stock limit must be a whole number from 0 to 1000000, or empty for the store default.');
            } else {
                $value = (int) $raw;
            }
        } elseif ($field === 'stock') {
            if ($raw === null || $raw === '' || !is_numeric($raw) || floor((float) $raw) != (float) $raw) {
                return CommonHelper::responseError(__('the_stock_quantity_must_be_a_valid_integer'));
            }
            $value = (int) $raw;
            if ($value < 0) {
                return CommonHelper::responseError(__('the_stock_quantity_cannot_be_less_than_0'));
            }
            if ($value > 100000) {
                return CommonHelper::responseError('The stock may not be greater than 100000.');
            }
        } else {
            if ($raw === null || $raw === '' || !is_numeric($raw)) {
                return CommonHelper::responseError('Enter a valid amount.');
            }
            $value = round((float) $raw, 2);
            if ($value < 0 || $value > 99999999) {
                return CommonHelper::responseError('The amount must be 0 or more.');
            }
            if ($field === 'price' && $value <= 0) {
                return CommonHelper::responseError('The price must be greater than 0.');
            }
            if ($field === 'discounted_price' && $value > (float) $variant->price) {
                return CommonHelper::responseError('The discounted price may not be higher than the price.');
            }
            if ($field === 'price' && (float) $variant->discounted_price > $value) {
                return CommonHelper::responseError('The price may not be lower than the discounted price.');
            }
            if (strtolower((string) $variant->type) === 'loose') {
                return CommonHelper::responseError('Edit the prices of a loose product on the product page.');
            }
        }

        $isLoose = strtolower((string) $variant->type) === 'loose';

        DB::transaction(function () use ($field, $value, $variant, $isLoose) {
            if ($field === 'stock') {
                // Same rules as products/update_variant_stock: status follows stock; loose variants share one stock.
                $status = $value <= 0 ? ProductVariant::$statusSoldOut : ProductVariant::$statusAvailable;
                if ($isLoose) {
                    ProductVariant::where('product_id', $variant->product_id)->update(['stock' => $value, 'status' => $status]);
                    Product::withoutGlobalScopes()->where('id', $variant->product_id)->update(['status' => $value <= 0 ? 0 : 1]);
                } else {
                    ProductVariant::where('id', $variant->id)->update(['stock' => $value, 'status' => $status]);
                }
            } elseif ($field === 'low_stock_limit') {
                ProductVariant::when($isLoose, fn ($q) => $q->where('product_id', $variant->product_id), fn ($q) => $q->where('id', $variant->id))
                    ->update(['low_stock_limit' => $value]);
            } else {
                ProductVariant::where('id', $variant->id)->update([$field => $value]);
            }
        });

        $fresh = ProductVariant::select(['id', 'stock', 'status', 'price', 'discounted_price', 'low_stock_limit'])->find($variant->id);

        return CommonHelper::responseSuccessWithData('updated_successfully', [
            'variant_id' => (int) $fresh->id,
            'stock' => $fresh->stock,
            'pv_status' => (int) $fresh->status,
            'price' => $fresh->price,
            'discounted_price' => $fresh->discounted_price,
            'low_stock_limit' => $fresh->low_stock_limit,
        ]);
    }
}
