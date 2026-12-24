<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Role;
use App\Models\UberDelivery;
use App\Services\Uber\UberDirectClient;
use App\Services\Uber\UberDirectService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/** Admin panel and seller app: book, follow and cancel an Uber courier for an order. */
class UberDirectApiController extends Controller
{
    public function __construct(private UberDirectService $uber, private UberDirectClient $client) {}

    /** Runs $action for [order, seller]. A seller only ever reaches their own items; delivery boys nothing. */
    private function forOrder(Request $request, callable $action)
    {
        $request->validate(['order_id' => 'required|integer', 'seller_id' => 'nullable|integer', 'quote_id' => 'nullable|string|max:100']);
        $user = auth()->user();
        if ((int) $user->role_id === (int) Role::$roleDeliveryBoy) {
            return CommonHelper::responseError('you_are_not_allowed_to_update_this_order');
        }
        $order = Order::find($request->order_id);
        if (!$order) {
            return CommonHelper::responseError('order_not_found_4');
        }
        $sellers = OrderItem::where('order_id', $order->id)->distinct()->pluck('seller_id')->map(fn ($id) => (int) $id);
        $own = $user->seller->id ?? null;
        $sellerId = (int) ($own ?: ($request->seller_id ?: ($sellers->count() === 1 ? $sellers->first() : 0)));
        if (!$sellers->contains($sellerId)) {
            return CommonHelper::responseError('order_not_found_4');
        }
        try {
            return $action($order, $sellerId);
        } catch (\RuntimeException $e) {
            Log::warning('Uber Direct: ' . $e->getMessage(), ['order' => $order->id]);
            return CommonHelper::responseError($e->getMessage());
        }
    }

    private function latest(Order $order, int $sellerId): ?UberDelivery
    {
        return UberDelivery::where('order_id', $order->id)->where('seller_id', $sellerId)->latest('id')->first();
    }

    public function show(Request $request)
    {
        return $this->forOrder($request, fn ($order, $sellerId) => CommonHelper::responseWithData([
            'enabled' => $this->client->configured(),
            'delivery' => $this->latest($order, $sellerId),
        ]));
    }

    public function quote(Request $request)
    {
        return $this->forOrder($request, fn ($order, $sellerId) => CommonHelper::responseWithData($this->uber->quote($order, $sellerId)));
    }

    public function dispatchDelivery(Request $request)
    {
        return $this->forOrder($request, fn ($order, $sellerId) => CommonHelper::responseWithData(
            $this->uber->dispatch($order, $sellerId, $request->quote_id)
        ));
    }

    public function cancel(Request $request)
    {
        return $this->forOrder($request, function ($order, $sellerId) {
            $delivery = $this->latest($order, $sellerId);
            if (!$delivery || in_array($delivery->status, UberDelivery::FINISHED, true)) {
                return CommonHelper::responseError('There is no Uber delivery to cancel.');
            }
            return CommonHelper::responseWithData($this->uber->cancel($delivery));
        });
    }

    public function refresh(Request $request)
    {
        return $this->forOrder($request, function ($order, $sellerId) {
            $delivery = $this->latest($order, $sellerId);
            if (!$delivery) {
                return CommonHelper::responseError('There is no Uber delivery for this order.');
            }
            return CommonHelper::responseWithData($this->uber->refresh($delivery));
        });
    }
}
