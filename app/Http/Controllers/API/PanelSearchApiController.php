<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Product;
use App\Models\Seller;
use App\Support\PanelUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Record search for the command palette (Cmd / Ctrl + K): orders, products, sellers and customers in one call.
 * Each group needs its list permission. Zone logins see their zones only (the models' admin_zone scope), the active
 * module applies like on the lists, and a seller panel searches only its own orders and products.
 * Few columns and few rows per group, all on indexed or short columns, so it answers while the user types.
 */
class PanelSearchApiController extends Controller
{
    private const PER_GROUP = 5;

    public function search(Request $request)
    {
        $q = trim((string) $request->input('q', ''));
        if (mb_strlen($q) < 2) {
            return CommonHelper::responseWithData(['groups' => []]);
        }
        $q = mb_substr($q, 0, 60);
        $like = '%' . addcslashes($q, '%_\\') . '%';
        $number = ctype_digit(ltrim($q, '#')) ? (int) ltrim($q, '#') : null;
        $sellerId = PanelUser::sellerId();
        $prefix = $sellerId ? '/seller' : '';

        $groups = [];
        if (PanelUser::can('order_list')) {
            $groups[] = ['type' => 'orders', 'items' => $this->orders($like, $number, $sellerId, $prefix)];
        }
        if (PanelUser::can('product_list')) {
            $groups[] = ['type' => 'products', 'items' => $this->products($like, $number, $sellerId, $prefix)];
        }
        if (!$sellerId && PanelUser::can('seller_list')) {
            $groups[] = ['type' => 'sellers', 'items' => $this->sellers($like, $number)];
        }
        if (!$sellerId && PanelUser::can('customer_list')) {
            $groups[] = ['type' => 'customers', 'items' => $this->customers($like, $number)];
        }

        return CommonHelper::responseWithData(['groups' => array_values(array_filter($groups, fn ($g) => $g['items']))]);
    }

    private function orders(string $like, ?int $number, ?int $sellerId, string $prefix): array
    {
        $query = Order::query()->select('orders.id', 'orders.mobile', 'orders.final_total', 'orders.active_status', 'orders.created_at', 'orders.user_id')
            ->with('user:id,name')
            ->when($sellerId, fn ($b) => $b->whereExists(fn ($s) => $s->select(DB::raw(1))->from('order_items')
                ->whereColumn('order_items.order_id', 'orders.id')->where('order_items.seller_id', $sellerId)))
            ->where(function ($b) use ($like, $number) {
                if ($number !== null) {
                    $b->orWhere('orders.id', $number);
                }
                $b->orWhere('orders.mobile', 'like', $like)
                    ->orWhereIn('orders.user_id', DB::table('users')->select('id')->where('name', 'like', $like));
            })
            ->orderByDesc('orders.id')->limit(self::PER_GROUP);

        $rows = $query->get();
        // active_status is an order_status_lists id; one small lookup for the names, only when there are rows.
        $names = $rows->isEmpty() ? collect() : DB::table('order_status_lists')->pluck('status', 'id');
        return $rows->map(fn ($o) => [
            'id' => $o->id,
            'title' => '#' . $o->id . ($o->user ? ' · ' . $o->user->name : ''),
            'subtitle' => trim(($names[$o->active_status] ?? '') . ' · ' . number_format((float) $o->final_total, 2), ' ·'),
            'url' => $prefix . '/orders/view/' . $o->id,
        ])->all();
    }

    private function products(string $like, ?int $number, ?int $sellerId, string $prefix): array
    {
        return Product::query()->select('id', 'name', 'seller_id', 'status')
            ->when($sellerId, fn ($b) => $b->where('seller_id', $sellerId))
            ->where(fn ($b) => $b->where('name', 'like', $like)->orWhere('barcode', 'like', $like)
                ->when($number !== null, fn ($x) => $x->orWhere('id', $number)))
            ->orderByDesc('id')->limit(self::PER_GROUP)->get()
            ->map(fn ($p) => [
                'id' => $p->id,
                'title' => (string) $p->name,
                'subtitle' => '#' . $p->id,
                'url' => $prefix . '/manage_products/view/' . $p->id,
            ])->all();
    }

    private function sellers(string $like, ?int $number): array
    {
        return Seller::query()->select('id', 'name', 'store_name', 'mobile')
            ->where(fn ($b) => $b->where('name', 'like', $like)->orWhere('store_name', 'like', $like)->orWhere('mobile', 'like', $like)
                ->when($number !== null, fn ($x) => $x->orWhere('id', $number)))
            ->orderByDesc('id')->limit(self::PER_GROUP)->get()
            ->map(fn ($s) => [
                'id' => $s->id,
                'title' => (string) ($s->store_name ?: $s->name),
                'subtitle' => trim($s->name . ' · ' . $s->mobile, ' ·'),
                'url' => '/sellers/view/' . $s->id,
            ])->all();
    }

    private function customers(string $like, ?int $number): array
    {
        return DB::table('users')->select('id', 'name', 'email', 'mobile')->whereNull('deleted_at')
            ->where(fn ($b) => $b->where('name', 'like', $like)->orWhere('email', 'like', $like)->orWhere('mobile', 'like', $like)
                ->when($number !== null, fn ($x) => $x->orWhere('id', $number)))
            ->orderByDesc('id')->limit(self::PER_GROUP)->get()
            ->map(fn ($u) => [
                'id' => $u->id,
                'title' => (string) $u->name,
                'subtitle' => trim(($u->mobile ?: '') . ' · ' . ($u->email ?: ''), ' ·'),
                'url' => '/users/view/' . $u->id,
            ])->all();
    }
}
