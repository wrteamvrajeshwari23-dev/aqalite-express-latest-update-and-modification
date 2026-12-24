<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Models\Cart;
use App\Models\Role;
use App\Jobs\SendCartRemindersJob;
use App\Services\CartReminderService;
use App\Support\Background;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Admin panel: abandoned carts across every seller of the current module.
 *
 * Same definition as the seller panel (CartsApiController): every row in `carts` is an item a
 * customer added and has not ordered yet. Here the rows are grouped per customer + store, so one
 * line = one customer's cart at one store, with item count, cart value and last activity.
 * "Send reminder" (remind) queues a push / SMS / e-mail reminder for the chosen rows or every row of the current filter;
 * the scheduled `cart:notification` command sends the automatic ones with the same templates (CartReminderService).
 */
class AdminCartsApiController extends Controller
{
    private function denied()
    {
        $roleId = (int) (auth()->user()->role_id ?? 0);
        return in_array($roleId, [Role::$roleSeller, Role::$roleDeliveryBoy], true);
    }

    /** Cart rows of the current module, joined to product, variant, customer and store. */
    private function baseQuery(Request $request)
    {
        $moduleId = (int) ($request->header('X-Module-Id') ?: 0);

        return DB::table('carts')
            ->join('products', 'products.id', '=', 'carts.product_id')
            ->leftJoin('product_variants', 'product_variants.id', '=', 'carts.product_variant_id')
            ->leftJoin('users', 'users.id', '=', 'carts.user_id')
            ->leftJoin('sellers', 'sellers.id', '=', 'products.seller_id')
            ->when($moduleId > 0, fn ($q) => $q->where('products.module_id', $moduleId))
            ->whereNull('products.deleted_at');
    }

    /** Unit price of a cart row: discounted price when set, else price, plus add-ons. */
    private function lineValueSql(): string
    {
        return '(COALESCE(NULLIF(product_variants.discounted_price, 0), product_variants.price, 0) + COALESCE(carts.addon_price, 0)) * carts.qty';
    }

    /** One row per customer + store, with the page's filters (store, search, last-activity dates). */
    private function groupedQuery(Request $request)
    {
        $query = $this->baseQuery($request);

        if ((int) $request->input('seller_id') > 0) {
            $query->where('products.seller_id', (int) $request->input('seller_id'));
        }

        $search = trim((string) $request->input('search', ''));
        if ($search !== '') {
            $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $search) . '%';
            // Match the customer, or any product in that customer's cart at that store.
            $query->where(function ($q) use ($like) {
                $q->where('users.name', 'like', $like)
                    ->orWhere('users.email', 'like', $like)
                    ->orWhere('users.mobile', 'like', $like)
                    ->orWhere('sellers.store_name', 'like', $like)
                    ->orWhereExists(function ($sub) use ($like) {
                        $sub->select(DB::raw(1))
                            ->from('carts as c2')
                            ->join('products as p2', 'p2.id', '=', 'c2.product_id')
                            ->whereColumn('c2.user_id', 'carts.user_id')
                            ->whereColumn('p2.seller_id', 'products.seller_id')
                            ->where('p2.name', 'like', $like);
                    });
            });
        }

        $grouped = $query
            ->groupBy('carts.user_id', 'products.seller_id', 'users.name', 'users.email', 'users.mobile', 'users.country_code', 'sellers.store_name', 'sellers.name')
            ->select(
                'carts.user_id',
                'products.seller_id',
                'users.name as customer_name',
                'users.email as customer_email',
                'users.mobile as customer_mobile',
                'users.country_code',
                DB::raw('COALESCE(NULLIF(sellers.store_name, ""), sellers.name) as store_name'),
                // ADMIN-62: items saved for later are not in the cart: they are counted apart and left out
                // of the item count, quantity and cart value.
                DB::raw('SUM(CASE WHEN carts.save_for_later = 0 THEN 1 ELSE 0 END) as items'),
                DB::raw('SUM(CASE WHEN carts.save_for_later = 0 THEN carts.qty ELSE 0 END) as quantity'),
                DB::raw('ROUND(SUM(CASE WHEN carts.save_for_later = 0 THEN ' . $this->lineValueSql() . ' ELSE 0 END), 2) as cart_value'),
                DB::raw('SUM(CASE WHEN carts.save_for_later = 1 THEN 1 ELSE 0 END) as saved_items'),
                // Older rows were saved without updated_at: fall back to when they were added.
                DB::raw('MAX(COALESCE(carts.updated_at, carts.created_at)) as last_updated'),
                DB::raw('MIN(carts.created_at) as first_added')
            );

        // A customer with only saved-for-later items has no cart to abandon.
        $grouped->havingRaw('SUM(CASE WHEN carts.save_for_later = 0 THEN 1 ELSE 0 END) > 0');

        // Date range applies to the cart's last activity.
        if ($request->filled('startDate') && $request->filled('endDate')) {
            $grouped->havingRaw('MAX(COALESCE(carts.updated_at, carts.created_at)) BETWEEN ? AND ?', [
                $request->input('startDate') . ' 00:00:00',
                $request->input('endDate') . ' 23:59:59',
            ]);
        }

        return $grouped;
    }

    public function list(Request $request)
    {
        if ($this->denied()) {
            return CommonHelper::responseError('unauthorized_access_2');
        }

        $grouped = $this->groupedQuery($request);

        $wrapped = DB::query()->fromSub($grouped, 'g');
        $summary = (clone $wrapped)->selectRaw('COUNT(*) as carts, COALESCE(SUM(cart_value), 0) as value, COALESCE(SUM(items), 0) as items')->first();

        $sorts = [
            'last_updated' => 'last_updated',
            'cart_value' => 'cart_value',
            'items' => 'items',
            'customer_name' => 'customer_name',
            'store_name' => 'store_name',
        ];
        $sortBy = $sorts[$request->input('sort_by')] ?? 'last_updated';
        $sortDir = strtolower((string) $request->input('sort_dir')) === 'asc' ? 'asc' : 'desc';

        $limit = max(1, min(100, (int) $request->input('limit', 10)));
        $offset = max(0, (int) $request->input('offset', 0));

        $rows = (clone $wrapped)->orderBy($sortBy, $sortDir)->orderByDesc('user_id')
            ->skip($offset)->take($limit)->get()
            ->map(function ($r) {
                return [
                    'id' => $r->user_id . '-' . $r->seller_id,
                    'user_id' => (int) $r->user_id,
                    'seller_id' => (int) $r->seller_id,
                    'customer_name' => $r->customer_name,
                    'customer_email' => $this->maskEmail($r->customer_email),
                    'customer_mobile' => $this->maskMobile($r->customer_mobile),
                    'country_code' => $r->country_code,
                    // one display format for every row: "+91 7099538938" (codes are stored as "91" or "+91")
                    'customer_phone' => $this->formatPhone($r->country_code, $this->maskMobile($r->customer_mobile)),
                    'store_name' => $r->store_name,
                    'items' => (int) $r->items,
                    'quantity' => (int) $r->quantity,
                    'saved_items' => (int) $r->saved_items,
                    'cart_value' => (float) $r->cart_value,
                    'last_updated' => CommonHelper::formatDateTime($r->last_updated),
                    'first_added' => CommonHelper::formatDateTime($r->first_added),
                ];
            })->values();

        return CommonHelper::responseWithData([
            'carts' => $rows,
            'summary' => [
                'carts' => (int) ($summary->carts ?? 0),
                'items' => (int) ($summary->items ?? 0),
                'value' => round((float) ($summary->value ?? 0), 2),
            ],
        ], (int) ($summary->carts ?? 0));
    }

    /** Items in one customer's cart at one store (for the detail popup). */
    public function items(Request $request)
    {
        if ($this->denied()) {
            return CommonHelper::responseError('unauthorized_access_2');
        }
        $userId = (int) $request->input('user_id');
        $sellerId = (int) $request->input('seller_id');
        if ($userId <= 0 || $sellerId <= 0) {
            return CommonHelper::responseError('user_id_and_seller_id_are_required');
        }
        $moduleId = (int) ($request->header('X-Module-Id') ?: 0);

        $items = Cart::select(
            'carts.id',
            'carts.qty',
            'carts.save_for_later',
            DB::raw('COALESCE(carts.updated_at, carts.created_at) as updated_at'),
            'carts.product_id',
            'carts.product_variant_id',
            'products.image as image',
            'products.name as product_name',
            'product_variants.measurement',
            'units.short_code as unit_code',
            DB::raw('COALESCE(NULLIF(product_variants.discounted_price, 0), product_variants.price, 0) + COALESCE(carts.addon_price, 0) as unit_price')
        )
            ->join('products', 'products.id', '=', 'carts.product_id')
            ->leftJoin('product_variants', 'product_variants.id', '=', 'carts.product_variant_id')
            ->leftJoin('attribute_values as units', 'product_variants.stock_unit_id', '=', 'units.id')
            ->where('carts.user_id', $userId)
            ->where('products.seller_id', $sellerId)
            ->when($moduleId > 0, fn ($q) => $q->where('products.module_id', $moduleId))
            ->orderByDesc(DB::raw('COALESCE(carts.updated_at, carts.created_at)'))
            ->get()
            ->map(function ($c) {
                $unit = round((float) $c->unit_price, 2);
                return [
                    'id' => $c->id,
                    'product_name' => $c->product_name,
                    'variant' => trim($c->measurement . ' ' . $c->unit_code),
                    'image_url' => $c->image_url,
                    'qty' => (int) $c->qty,
                    'unit_price' => $unit,
                    'line_total' => round($unit * (int) $c->qty, 2),
                    'saved_for_later' => (int) $c->save_for_later === 1,
                    'updated_at' => CommonHelper::formatDateTime($c->getAttributes()['updated_at'] ?? null),
                ];
            })->values();

        return CommonHelper::responseWithData($items, $items->count());
    }

    /** Stores that have at least one cart item in the current module (seller filter). */
    public function sellers(Request $request)
    {
        if ($this->denied()) {
            return CommonHelper::responseError('unauthorized_access_2');
        }
        $sellers = $this->baseQuery($request)
            ->whereNotNull('products.seller_id')
            ->groupBy('products.seller_id', 'sellers.store_name', 'sellers.name')
            ->select('products.seller_id as id', DB::raw('COALESCE(NULLIF(sellers.store_name, ""), sellers.name) as name'))
            ->orderBy('name')
            ->get();
        return CommonHelper::responseWithData($sellers);
    }

    /** Channels the page can offer: push always, SMS when an SMS gateway is on, e-mail when SMTP is set up. */
    public function reminderChannels()
    {
        if ($this->denied()) {
            return CommonHelper::responseError('unauthorized_access_2');
        }
        return CommonHelper::responseWithData(CartReminderService::availability());
    }

    /**
     * Queue reminders. Body: channels[] (push / sms / email) and either ids[] ("<user_id>-<seller_id>" row ids) or
     * all=1 with the list filters (seller_id, search, startDate, endDate). One reminder per customer.
     */
    public function remind(Request $request)
    {
        if ($this->denied()) {
            return CommonHelper::responseError('unauthorized_access_2');
        }
        $channels = CartReminderService::usable((array) $request->input('channels', []));
        if (!$channels) {
            return CommonHelper::responseError('select_at_least_one_channel');
        }

        if ($request->boolean('all')) {
            $pairs = DB::query()->fromSub($this->groupedQuery($request), 'g')->select('user_id', 'seller_id')->get()
                ->map(fn ($r) => [(int) $r->user_id, (int) $r->seller_id])->all();
        } else {
            $pairs = collect((array) $request->input('ids', []))->map(function ($id) {
                [$u, $s] = array_pad(explode('-', (string) $id, 2), 2, 0);
                return [(int) $u, (int) $s];
            })->filter(fn ($p) => $p[0] > 0 && $p[1] > 0)->take(1000)->all();
        }
        $targets = CartReminderService::mergePerCustomer($pairs);
        if (!$targets) {
            return CommonHelper::responseError('no_abandoned_carts');
        }

        $moduleId = (int) ($request->header('X-Module-Id') ?: 0) ?: null;
        foreach (array_chunk($targets, 200) as $chunk) {
            Background::job(new SendCartRemindersJob($chunk, $channels, $moduleId), Background::NOTIFICATIONS);
        }
        return CommonHelper::responseSuccessWithData(__('cart_reminders_queued', ['count' => count($targets)]),
            ['customers' => count($targets), 'channels' => $channels]);
    }

    private function formatPhone($countryCode, $mobile)
    {
        $mobile = trim((string) $mobile);
        if ($mobile === '') {
            return '';
        }
        $code = preg_replace('/\D/', '', (string) $countryCode);
        return $code !== '' ? '+' . $code . ' ' . $mobile : $mobile;
    }

    // Contact details are masked only in demo mode, like the other admin lists.
    private function maskEmail($email)
    {
        if (!filter_var(isDemoMode(), FILTER_VALIDATE_BOOLEAN) || !$email) {
            return $email;
        }
        [$name, $domain] = array_pad(explode('@', $email, 2), 2, '');
        return substr($name, 0, 2) . str_repeat('*', max(3, strlen($name) - 2)) . ($domain ? '@' . $domain : '');
    }

    private function maskMobile($mobile)
    {
        if (!filter_var(isDemoMode(), FILTER_VALIDATE_BOOLEAN) || !$mobile) {
            return $mobile;
        }
        $m = (string) $mobile;
        return strlen($m) > 4 ? str_repeat('*', strlen($m) - 4) . substr($m, -4) : '****';
    }
}
