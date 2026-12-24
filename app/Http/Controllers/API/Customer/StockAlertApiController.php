<?php

namespace App\Http\Controllers\API\Customer;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Models\ProductStockAlert;
use App\Services\StockAlertService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Customer: "Notify me" (back in stock) and price drop alerts on a product variant.
 *   POST stock_alerts/add     product_variant_id, type (back_in_stock | price_drop, default back_in_stock)
 *   POST stock_alerts/remove  product_variant_id, type
 *   GET  stock_alerts         the customer's waiting alerts (type filter optional)
 * Product details carry is_notify_requested / is_price_alert per variant.
 */
class StockAlertApiController extends Controller
{
    private function input(Request $request)
    {
        return Validator::make($request->all(), [
            'product_variant_id' => 'required|integer|min:1',
            'type' => 'nullable|in:back_in_stock,price_drop',
        ]);
    }

    public function add(Request $request)
    {
        $validator = $this->input($request);
        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }
        $type = $request->input('type') ?: ProductStockAlert::BACK_IN_STOCK;
        [$ok, $message, $row] = StockAlertService::subscribe((int) auth()->id(), (int) $request->product_variant_id, $type);
        if (!$ok) {
            return CommonHelper::responseError($message);
        }
        return CommonHelper::responseSuccessWithData($message, [
            'id' => $row->id, 'product_variant_id' => (int) $row->product_variant_id, 'type' => $type,
            'is_notify_requested' => $type === ProductStockAlert::BACK_IN_STOCK ? 1 : null,
            'is_price_alert' => $type === ProductStockAlert::PRICE_DROP ? 1 : null,
            'price_at_request' => $row->price_at_request,
        ]);
    }

    public function remove(Request $request)
    {
        $validator = $this->input($request);
        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }
        $type = $request->input('type') ?: ProductStockAlert::BACK_IN_STOCK;
        StockAlertService::unsubscribe((int) auth()->id(), (int) $request->product_variant_id, $type);
        return CommonHelper::responseSuccessWithData($type === ProductStockAlert::PRICE_DROP ? 'price_drop_alert_removed' : 'notify_me_removed', [
            'product_variant_id' => (int) $request->product_variant_id, 'type' => $type,
            'is_notify_requested' => $type === ProductStockAlert::BACK_IN_STOCK ? 0 : null,
            'is_price_alert' => $type === ProductStockAlert::PRICE_DROP ? 0 : null,
        ]);
    }

    /** Waiting alerts the customer asked for (favourites' automatic price alerts are not listed). */
    public function list(Request $request)
    {
        $limit = min(max((int) $request->input('limit', 20), 1), 100);
        $offset = max((int) $request->input('offset', 0), 0);
        $q = DB::table('product_stock_alerts as a')
            ->join('product_variants as v', 'v.id', '=', 'a.product_variant_id')
            ->join('products as p', 'p.id', '=', 'v.product_id')
            ->leftJoin('attribute_values as av', 'av.id', '=', 'v.attribute_value_id')
            ->where('a.user_id', auth()->id())->where('a.status', ProductStockAlert::STATUS_WAITING)->where('a.source', 'request')
            ->whereNull('p.deleted_at')
            ->when(in_array($request->input('type'), StockAlertService::TYPES, true), fn ($q) => $q->where('a.type', $request->input('type')))
            ->when($request->header('X-Module-Id'), fn ($q, $m) => $q->where('p.module_id', (int) $m));
        $total = (clone $q)->count();
        $rows = $q->orderByDesc('a.id')->offset($offset)->limit($limit)
            ->selectRaw('a.id, a.type, a.product_id, a.product_variant_id, a.price_at_request, a.created_at, p.name as product_name, p.slug, p.image,'
                . ' COALESCE(NULLIF(av.value, ""), v.measurement) as variant_name, ' . StockAlertService::priceSql('v') . ' as price')
            ->get()
            ->map(function ($r) {
                $r->image_url = $r->image ? CommonHelper::getImage($r->image) : '';
                unset($r->image);
                return $r;
            });
        return CommonHelper::responseWithData($rows, $total);
    }
}
