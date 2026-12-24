<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Jobs\SendCartRemindersJob;
use App\Models\Cart;
use App\Services\CartReminderService;
use App\Support\Background;
use Illuminate\Http\Request;

class CartsApiController extends Controller
{
    /**
     * Seller panel: abandoned carts for this seller's own products only.
     */
    public function getSellerCarts(Request $request)
    {
        $seller = auth()->user()->seller ?? null;
        if (!$seller) {
            return CommonHelper::responseError('seller_not_found');
        }
        return $this->listCarts($request, $seller->id);
    }

    private function listCarts(Request $request, $sellerId = null)
    {
        $limit = min(max((int) $request->get('limit', 10), 1), 1000); // clamped: a caller cannot ask for every row
        $offset = $request->get('offset', 0);

        $query = Cart::select(
            'carts.id',
            'carts.qty',
            'carts.created_at',
            // The Cart image_url accessor looks the picture up from these two ids - without them
            // it finds nothing and image_url comes back empty. They are removed from the reply below.
            'carts.product_id',
            'carts.product_variant_id',
            'products.image as image', // the product's main picture, tried first by the accessor
            'users.name as user_name',
            'products.name as product_name',
            'product_variants.measurement',
            'units.short_code as unit_code',
            'sellers.name as store_name',
            'modules.name as channel_name'
        )
        ->leftJoin('users', 'carts.user_id', '=', 'users.id')
        ->leftJoin('products', 'carts.product_id', '=', 'products.id')
        ->leftJoin('product_variants', 'carts.product_variant_id', '=', 'product_variants.id')
        ->leftJoin('attribute_values as units', 'product_variants.stock_unit_id', '=', 'units.id')
        ->leftJoin('sellers', 'products.seller_id', '=', 'sellers.id')
        ->leftJoin('modules', 'products.module_id', '=', 'modules.id')
        ->when(request()->header('X-Module-Id'), function ($q, $moduleId) {
            $q->where('products.module_id', $moduleId);
        })
        ->when($sellerId, function ($q, $sellerId) {
            $q->where('products.seller_id', $sellerId);
        });

        if ($request->has('search') && $request->input('search') != '') {
            $searchTerm = $request->input('search');
            $query->where(function ($q) use ($searchTerm) {
                $q->where('users.name', 'like', '%' . $searchTerm . '%')
                    ->orWhere('products.name', 'like', '%' . $searchTerm . '%')
                    ->orWhere('sellers.name', 'like', '%' . $searchTerm . '%')
                    ->orWhere('modules.name', 'like', '%' . $searchTerm . '%');
            });
        }

        if ($request->has('sort_by') && $request->input('sort_by') != '') {
            $sortColumn = $request->input('sort_by', 'carts.id');
            $sortDirection = strtolower((string) $request->input('sort_dir', 'desc')) === 'asc' ? 'asc' : 'desc';
            
            // Map frontend sort keys to database columns
            if ($sortColumn == 'id') {
                $sortColumn = 'carts.id';
            } elseif ($sortColumn == 'user_name') {
                $sortColumn = 'users.name';
            } elseif ($sortColumn == 'product_name') {
                $sortColumn = 'products.name';
            } elseif ($sortColumn == 'store_name') {
                $sortColumn = 'sellers.name';
            } elseif ($sortColumn == 'channel_name') {
                $sortColumn = 'modules.name';
            } elseif ($sortColumn == 'qty') {
                $sortColumn = 'carts.qty';
            } elseif ($sortColumn == 'created_at') {
                $sortColumn = 'carts.created_at';
            }
            // Only the columns the screen can sort by (a free name could order by a joined user's password or balance).
            if (!in_array($sortColumn, ['carts.id', 'users.name', 'products.name', 'sellers.name', 'modules.name', 'carts.qty', 'carts.created_at'], true)) {
                $sortColumn = 'carts.id';
            }

            $query->orderBy($sortColumn, $sortDirection);
        } else {
            $query->orderBy('carts.id', 'desc');
        }

        $total = $query->count();
        $carts = $query->skip($offset)->take($limit)->get();

        $cartsForResponse = $carts->map(function ($cart) {
            $row = $cart->toArray();
            unset($row['product_id'], $row['product_variant_id'], $row['image']); // used only for image_url, keeps the reply shape unchanged
            $row['variant_name'] = $cart->measurement . ' ' . $cart->unit_code;
            
            $rawCreated = $cart->getAttributes()['created_at'] ?? null;
            if ($rawCreated !== null && $rawCreated !== '') {
                $row['created_at'] = CommonHelper::formatDateTime($rawCreated);
            }
            return $row;
        });

        return CommonHelper::responseWithData($cartsForResponse, $total);
    }

    /** Channels the page can offer: push always, SMS when an SMS gateway is on, e-mail when SMTP is set up. */
    public function sellerReminderChannels()
    {
        if (!(auth()->user()->seller ?? null)) {
            return CommonHelper::responseError('seller_not_found');
        }
        return CommonHelper::responseWithData(CartReminderService::availability());
    }

    /**
     * Queue reminders about this seller's products. Body: channels[] (push / sms / email) and either ids[] (cart row ids)
     * or all=1 (every customer with this seller's products in the cart, current module). One reminder per customer.
     */
    public function sellerRemind(Request $request)
    {
        $seller = auth()->user()->seller ?? null;
        if (!$seller) {
            return CommonHelper::responseError('seller_not_found');
        }
        $channels = CartReminderService::usable((array) $request->input('channels', []));
        if (!$channels) {
            return CommonHelper::responseError('select_at_least_one_channel');
        }
        $moduleId = (int) ($request->header('X-Module-Id') ?: 0) ?: null;

        $userIds = Cart::join('products', 'carts.product_id', '=', 'products.id')
            ->where('products.seller_id', $seller->id)
            ->where('carts.save_for_later', 0)
            ->when($moduleId, fn ($q) => $q->where('products.module_id', $moduleId))
            ->when(!$request->boolean('all'), fn ($q) => $q->whereIn('carts.id', array_slice(array_map('intval', (array) $request->input('ids', [])), 0, 1000)))
            ->distinct()->pluck('carts.user_id')->filter()->values();
        if ($userIds->isEmpty()) {
            return CommonHelper::responseError('no_abandoned_carts');
        }

        $targets = $userIds->map(fn ($id) => [(int) $id, (int) $seller->id])->all();
        foreach (array_chunk($targets, 200) as $chunk) {
            Background::job(new SendCartRemindersJob($chunk, $channels, $moduleId), Background::NOTIFICATIONS);
        }
        return CommonHelper::responseSuccessWithData(__('cart_reminders_queued', ['count' => count($targets)]),
            ['customers' => count($targets), 'channels' => $channels]);
    }

    public function sellerDeleteCart($id)
    {
        $seller = auth()->user()->seller ?? null;
        if (!$seller) {
            return CommonHelper::responseError('seller_not_found');
        }

        $cart = Cart::select('carts.*')
            ->join('products', 'carts.product_id', '=', 'products.id')
            ->where('carts.id', $id)
            ->where('products.seller_id', $seller->id)
            ->first();

        if ($cart) {
            $cart->delete();
            return CommonHelper::responseSuccess('cart_item_deleted_successfully');
        }
        return CommonHelper::responseError('cart_item_not_found');
    }
}
