<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\PosContext;
use App\Services\PosMoney;
use App\Services\PosRegisterService;
use App\Services\PosStock;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Validator;

/**
 * Point of Sale operations (seller panel, api/seller/pos/...): cash register sessions, cash in / out, the POS sales
 * list, returns / refunds with restock, the per-login (seller + seller users) report and the seller's POS settings.
 *
 * Works for a seller login (its own store) and for a seller user (the store of its employer, see PosContext).
 * A seller sees everything of the store; seller users list only what they did themselves (own sales, returns, registers) but
 * may return any bill of the store.
 * Writes run inside PanelWriteGuard's transaction too; each write here also opens its own (nested) transaction and
 * locks the rows it changes.
 */
class SellerPosOperationsController extends Controller
{
    /* ------------------------------------------------------------------ context */

    private function sellerId(): ?int
    {
        return PosContext::sellerId(auth()->user());
    }

    private function adminId(): int
    {
        return (int) auth()->id();
    }

    private function isSellerUser(): bool
    {
        return PosContext::isSellerUser(auth()->user());
    }

    /** Open register of this login in this store, or null. */
    public static function openRegister(int $sellerId, int $adminId, bool $lock = false): ?object
    {
        $q = DB::table('pos_registers')->where('seller_id', $sellerId)->where('admin_id', $adminId)->whereNull('closed_at')->orderByDesc('id');
        if ($lock) {
            $q->lockForUpdate();
        }
        return $q->first();
    }

    /** Display names of logins (see PosRegisterService::loginNames). */
    private function loginNames(array $adminIds): array
    {
        return PosRegisterService::loginNames($adminIds);
    }

    private function perPage(Request $request): int
    {
        return max(1, min(100, (int) ($request->input('per_page') ?: 10)));
    }

    private function validDate($value): ?string
    {
        $value = trim((string) $value);
        if ($value === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }
        try {
            return \Carbon\Carbon::createFromFormat('Y-m-d', $value)->format('Y-m-d');
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function noStore()
    {
        return CommonHelper::responseError('pos_store_not_found');
    }

    /* ------------------------------------------------------------------ registers */

    /** Totals of one register session (cash part drives expected_cash; closed: the figures saved at closing). */
    private function registerSummary(object $register): array
    {
        return PosRegisterService::summary($register);
    }

    /** GET seller/pos/register/current : this login's open register (or null). */
    public function currentRegister()
    {
        $sellerId = $this->sellerId();
        if (!$sellerId) {
            return $this->noStore();
        }
        $register = self::openRegister($sellerId, $this->adminId());
        return CommonHelper::responseWithData($register ? $this->registerSummary($register) : null);
    }

    /** POST seller/pos/register/open {opening_cash, note?} */
    public function openRegisterSession(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'opening_cash' => 'required|numeric|min:0|max:99999999.99',
            'note' => 'nullable|string|max:500',
        ]);
        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }
        $sellerId = $this->sellerId();
        if (!$sellerId) {
            return $this->noStore();
        }
        if (!PosContext::registerEnabled($sellerId)) {
            return CommonHelper::responseError('pos_register_disabled');
        }
        $adminId = $this->adminId();

        // The opening float raises the drawer figure that caps cash refunds and cash out, so a staff login is held to the
        // same limit as cash in (setting `pos_staff_cash_in_limit`, default 5000); a larger float is entered by the owner.
        if ($this->isSellerUser()) {
            $limit = (float) (\App\Models\Setting::get_value('pos_staff_cash_in_limit') ?: 5000);
            if ((float) $request->opening_cash > $limit + 0.001) {
                return CommonHelper::responseError(__('pos_cash_in_limit_reached', ['amount' => number_format($limit, 2)]));
            }
        }

        return DB::transaction(function () use ($request, $sellerId, $adminId) {
            // One open register per login: the login row is the lock, so two quick clicks cannot open two.
            DB::table('admins')->where('id', $adminId)->lockForUpdate()->first();
            if (self::openRegister($sellerId, $adminId)) {
                return CommonHelper::responseError('pos_register_already_open');
            }
            $id = DB::table('pos_registers')->insertGetId([
                'seller_id' => $sellerId,
                'admin_id' => $adminId,
                'opened_at' => now(),
                'opening_cash' => round((float) $request->opening_cash, 2),
                'opening_note' => $request->note ?: null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            return CommonHelper::responseSuccessWithData('pos_register_opened', $this->registerSummary(DB::table('pos_registers')->find($id)));
        });
    }

    /** POST seller/pos/register/cash_movement {type in|out, amount > 0, reason?} */
    public function cashMovement(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'type' => 'required|in:in,out',
            'amount' => 'required|numeric|gt:0|max:99999999.99',
            // Cash in raises the drawer figure that caps cash refunds and cash out, so it always needs a reason.
            'reason' => ($request->input('type') === 'in' ? 'required' : 'nullable') . '|string|max:500',
        ]);
        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }
        $sellerId = $this->sellerId();
        if (!$sellerId) {
            return $this->noStore();
        }
        return DB::transaction(function () use ($request, $sellerId) {
            $register = self::openRegister($sellerId, $this->adminId(), true);
            if (!$register) {
                return CommonHelper::responseError('pos_open_register_first');
            }
            // Cash out can never take more than the drawer holds (opening + cash sales + cash in - refunds - cash out).
            // The register row is locked (openRegister(..., true)), so two cash outs at once cannot both pass.
            $amount = round((float) $request->amount, 2);
            // A staff login cannot lift the drawer without limit by writing cash in: the cash in of one register is capped
            // (setting `pos_staff_cash_in_limit`, default 5000); more is entered by the owner login.
            if ($request->type === 'in' && $this->isSellerUser()) {
                $limit = (float) (\App\Models\Setting::get_value('pos_staff_cash_in_limit') ?: 5000);
                $already = (float) DB::table('pos_cash_movements')->where('pos_register_id', $register->id)->where('type', 'in')->sum('amount');
                if ($already + $amount > $limit + 0.001) {
                    return CommonHelper::responseError(__('pos_cash_in_limit_reached', ['amount' => number_format(max(0, $limit - $already), 2)]));
                }
            }
            if ($request->type === 'out') {
                $inDrawer = round((float) $this->registerSummary($register)['expected_cash'], 2);
                if ($amount > $inDrawer) {
                    $currency = \App\Models\Setting::get_value('currency') ?: '';
                    return CommonHelper::responseError(__('pos_cash_out_exceeds_drawer', ['amount' => $currency . number_format(max(0, $inDrawer), 2)]));
                }
            }
            DB::table('pos_cash_movements')->insert([
                'pos_register_id' => $register->id,
                'type' => $request->type,
                'amount' => round((float) $request->amount, 2),
                'reason' => $request->reason ?: null,
                'admin_id' => $this->adminId(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            return CommonHelper::responseSuccessWithData('pos_cash_movement_saved', $this->registerSummary($register));
        });
    }

    /** POST seller/pos/register/close {counted_cash >= 0, note?} */
    public function closeRegister(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'counted_cash' => 'required|numeric|min:0|max:99999999.99',
            'note' => 'nullable|string|max:500',
        ]);
        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }
        $sellerId = $this->sellerId();
        if (!$sellerId) {
            return $this->noStore();
        }
        return DB::transaction(function () use ($request, $sellerId) {
            $register = self::openRegister($sellerId, $this->adminId(), true);
            if (!$register) {
                return CommonHelper::responseError('pos_open_register_first');
            }
            $expected = $this->registerSummary($register)['expected_cash'];
            $counted = round((float) $request->counted_cash, 2);
            DB::table('pos_registers')->where('id', $register->id)->update([
                'closed_at' => now(),
                'closed_by' => $this->adminId(),
                'counted_cash' => $counted,
                'expected_cash' => $expected,
                'difference' => round($counted - $expected, 2),
                'closing_note' => $request->note ?: null,
                'updated_at' => now(),
            ]);
            return CommonHelper::responseSuccessWithData('pos_register_closed', $this->registerSummary(DB::table('pos_registers')->find($register->id)));
        });
    }

    /** GET seller/pos/registers {page, per_page, admin_id?, from?, to?} : newest first. Seller users: own only. */
    public function registers(Request $request)
    {
        $sellerId = $this->sellerId();
        if (!$sellerId) {
            return $this->noStore();
        }
        $q = DB::table('pos_registers')->where('seller_id', $sellerId);
        if ($this->isSellerUser()) {
            $q->where('admin_id', $this->adminId());
        } elseif ($request->filled('admin_id')) {
            $q->where('admin_id', (int) $request->admin_id);
        }
        if ($from = $this->validDate($request->from)) {
            $q->where('opened_at', '>=', $from . ' 00:00:00');
        }
        if ($to = $this->validDate($request->to)) {
            $q->where('opened_at', '<=', $to . ' 23:59:59');
        }
        // Optional search: register number, opening / closing note or the name of the login that opened it.
        if (($search = trim((string) $request->input('search'))) !== '') {
            $like = '%' . addcslashes($search, '%_\\') . '%';
            $q->where(function ($w) use ($search, $like) {
                $w->where('opening_note', 'like', $like)->orWhere('closing_note', 'like', $like)
                    ->orWhereIn('admin_id', DB::table('admins')->where('username', 'like', $like)->select('id'))
                    ->orWhereIn('admin_id', DB::table('sellers')->where('id', $this->sellerId())->where('name', 'like', $like)->select('admin_id'))
                    ->orWhereIn('admin_id', DB::table('seller_users')->where('seller_id', $this->sellerId())->where('name', 'like', $like)->select('admin_id'));
                if (ctype_digit(ltrim($search, '#'))) {
                    $w->orWhere('id', (int) ltrim($search, '#'));
                }
            });
        }
        $total = (clone $q)->count();
        $page = max(1, (int) $request->input('page', 1));
        $perPage = $this->perPage($request);
        $rows = $q->orderByDesc('opened_at')->orderByDesc('id')->forPage($page, $perPage)->get();
        $data = PosRegisterService::summaries($rows); // grouped queries for the whole page

        return CommonHelper::responseWithData($data, $total);
    }

    /* ------------------------------------------------------------------ orders */

    /** Base query of this store's POS orders (seller users: own sales only). */
    private function ordersQuery(int $sellerId, bool $ownOnly)
    {
        $q = DB::table('pos_orders')->where('pos_orders.store_id', $sellerId);
        if ($ownOnly) {
            $q->where('pos_orders.admin_id', $this->adminId());
        }
        return $q;
    }

    private function customerName(object $order, $users, $posUsers): string
    {
        if ($order->user_id && isset($users[$order->user_id])) {
            return (string) $users[$order->user_id];
        }
        if ($order->pos_user_id && isset($posUsers[$order->pos_user_id])) {
            return (string) $posUsers[$order->pos_user_id];
        }
        return __('cash_sale');
    }

    /**
     * GET seller/pos/orders {page, per_page, date?, search?, admin_id? (owner: one login's sales),
     * register_id? (the bills of one cash register session, from open to close; adds a session summary)}
     */
    public function orders(Request $request)
    {
        $sellerId = $this->sellerId();
        if (!$sellerId) {
            return $this->noStore();
        }
        $sellerUser = $this->isSellerUser();
        $q = $this->ordersQuery($sellerId, $sellerUser);
        if (!$sellerUser && $request->filled('admin_id')) {
            // Owner: one login's sales (the seller's own include older bills without admin_id)
            $filterId = (int) $request->admin_id;
            $sellerAdmin = (int) DB::table('sellers')->where('id', $sellerId)->value('admin_id');
            $q->where(function ($w) use ($filterId, $sellerAdmin) {
                $w->where('pos_orders.admin_id', $filterId);
                if ($filterId === $sellerAdmin) {
                    $w->orWhereNull('pos_orders.admin_id');
                }
            });
        }

        // One register session of this store (POS "Previous bills" dialog): every bill between its open and close.
        // Seller users: only one of their own sessions.
        $registerId = (int) $request->input('register_id', 0);
        if ($registerId > 0) {
            $own = DB::table('pos_registers')->where('id', $registerId)->where('seller_id', $sellerId);
            if ($sellerUser) {
                $own->where('admin_id', $this->adminId());
            }
            if (!$own->exists()) {
                return CommonHelper::responseError('pos_register_not_found');
            }
            $q->where('pos_orders.pos_register_id', $registerId);
        }

        $date = $this->validDate($request->date);
        if (!$date && $sellerUser && !$request->filled('search') && $registerId <= 0) {
            $date = now()->format('Y-m-d'); // seller users see today's sales unless they pick a day or search
        }
        if ($date) {
            $q->whereBetween('pos_orders.created_at', [$date . ' 00:00:00', $date . ' 23:59:59']);
        }
        $search = trim((string) $request->input('search', ''));
        if ($search !== '') {
            $like = '%' . addcslashes($search, '%_\\') . '%';
            $digits = preg_replace('/^#?(POS)?/i', '', $search);
            $q->where(function ($w) use ($like, $digits) {
                if (ctype_digit($digits)) {
                    $w->orWhere('pos_orders.id', (int) $digits);
                }
                $w->orWhereIn('pos_orders.pos_user_id', DB::table('pos_users')->where('name', 'like', $like)->orWhere('phone', 'like', $like)->select('id'))
                  ->orWhereIn('pos_orders.user_id', DB::table('users')->where('name', 'like', $like)->orWhere('mobile', 'like', $like)->select('id'));
            });
        }

        $total = (clone $q)->count();
        $summary = null;
        if ($registerId > 0) {
            $ids = (clone $q)->pluck('pos_orders.id')->all();
            $summary = [
                'bills' => $total,
                'sales' => round((float) (clone $q)->sum('pos_orders.total_amount'), 2),
                'returned' => round((float) ($ids ? DB::table('pos_returns')->whereIn('pos_order_id', $ids)->sum('refund_amount') : 0), 2),
            ];
        }
        $page = max(1, (int) $request->input('page', 1));
        $rows = $q->orderByDesc('pos_orders.id')->forPage($page, $this->perPage($request))
            ->get(['pos_orders.id', 'pos_orders.created_at', 'pos_orders.user_id', 'pos_orders.pos_user_id', 'pos_orders.payment_method',
                'pos_orders.total_amount', 'pos_orders.discount_amount', 'pos_orders.admin_id', 'pos_orders.pos_register_id']
                + (self::ordersHaveTax() ? [99 => 'pos_orders.tax_amount'] : []));

        $ids = $rows->pluck('id')->all();
        $itemStats = $ids ? DB::table('pos_order_items')->whereIn('pos_order_id', $ids)
            ->selectRaw('pos_order_id, COUNT(*) as lines_count, COALESCE(SUM(quantity), 0) as qty')->groupBy('pos_order_id')->get()->keyBy('pos_order_id') : collect();
        $returned = $ids ? DB::table('pos_returns')->whereIn('pos_order_id', $ids)->selectRaw('pos_order_id, COALESCE(SUM(refund_amount), 0) as amount')
            ->groupBy('pos_order_id')->pluck('amount', 'pos_order_id') : collect();
        $users = DB::table('users')->whereIn('id', $rows->pluck('user_id')->filter()->all())->pluck('name', 'id');
        $posUsers = DB::table('pos_users')->whereIn('id', $rows->pluck('pos_user_id')->filter()->all())->pluck('name', 'id');
        $sellerAdminId = (int) DB::table('sellers')->where('id', $sellerId)->value('admin_id');
        $names = $this->loginNames(array_merge($rows->pluck('admin_id')->all(), [$sellerAdminId]));

        $data = $rows->map(function ($o) use ($itemStats, $returned, $users, $posUsers, $names, $sellerAdminId) {
            $soldBy = $o->admin_id ? (int) $o->admin_id : $sellerAdminId; // older bills (before step 30) were the seller's
            return [
                'id' => (int) $o->id,
                'created_at' => $o->created_at,
                'customer_name' => $this->customerName($o, $users, $posUsers),
                'payment_method' => $o->payment_method,
                'total_amount' => round((float) $o->total_amount, 2),
                'tax_amount' => round((float) ($o->tax_amount ?? 0), 2),
                'returned_amount' => round((float) ($returned[$o->id] ?? 0), 2),
                'items_count' => (int) optional($itemStats->get($o->id))->lines_count,
                'total_quantity' => (float) optional($itemStats->get($o->id))->qty,
                'pos_register_id' => $o->pos_register_id ? (int) $o->pos_register_id : null,
                'sold_by' => ['id' => $soldBy, 'name' => $names[$soldBy] ?? ''],
            ];
        })->values();

        if ($summary !== null) {
            return response()->json(['status' => 1, 'message' => __('success'), 'total' => $total, 'summary' => $summary, 'data' => $data]);
        }
        return CommonHelper::responseWithData($data, $total);
    }

    /** True once migration step 31 added pos_orders.tax_amount (checked once per request). */
    private static function ordersHaveTax(): bool
    {
        static $ready = null;
        return $ready ??= \Illuminate\Support\Facades\Schema::hasColumn('pos_orders', 'tax_amount');
    }

    /** Tax added on top of a whole bill line (migration step 31); 0 for "tax included" prices and older bills. */
    private static function lineTaxAdded(object $item): float
    {
        return !empty($item->tax_included) ? 0.0 : (float) ($item->tax_amount ?? 0);
    }

    /** Share of each line kept after the bill discount (PosMoney::discount, the same rule as the sale and the invoice). */
    private function keptShare(object $order, float $itemsSubtotal): float
    {
        return PosMoney::keptShare($itemsSubtotal, $order->discount_amount, $order->discount_percentage);
    }

    /** What a whole bill line was paid: its price after the discount share, plus the tax added on top. */
    private static function linePaid(object $item, float $kept): float
    {
        return (float) $item->total_price * $kept + self::lineTaxAdded($item);
    }

    /** Variant display name, as the POS invoice prints it. */
    public static function variantNames(array $variantIds): array
    {
        $out = [];
        foreach (ProductVariant::with('attributeValue')->whereIn('id', array_filter($variantIds))->get() as $v) {
            $out[$v->id] = optional($v->attributeValue)->value ?? (string) $v->measurement;
        }
        return $out;
    }

    /** GET seller/pos/orders/{id} : the bill with returned / returnable quantity per line. */
    public function orderDetail($id)
    {
        $sellerId = $this->sellerId();
        if (!$sellerId) {
            return $this->noStore();
        }
        // Policy: seller users may open (and return) any bill of their store (returns desk); they edit only their own.
        $order = DB::table('pos_orders')->where('id', (int) $id)->where('store_id', $sellerId)->first();
        if (!$order) {
            return CommonHelper::responseError('pos_order_not_found');
        }
        $items = DB::table('pos_order_items')
            ->leftJoin('products', 'products.id', '=', 'pos_order_items.product_id')
            ->where('pos_order_items.pos_order_id', $order->id)
            ->orderBy('pos_order_items.id')
            ->get(['pos_order_items.*', 'products.name as product_name', 'products.is_unlimited_stock', 'products.type as product_type']);
        $returnedQty = DB::table('pos_return_items')->whereIn('pos_order_item_id', $items->pluck('id')->all() ?: [0])
            ->selectRaw('pos_order_item_id, COALESCE(SUM(quantity), 0) as qty')->groupBy('pos_order_item_id')->pluck('qty', 'pos_order_item_id');
        $variants = $this->variantNames($items->pluck('product_variant_id')->all());
        $subtotal = (float) $items->sum('total_price');
        $kept = $this->keptShare($order, $subtotal);

        $users = DB::table('users')->where('id', (int) $order->user_id)->pluck('name', 'id');
        $posUsers = DB::table('pos_users')->where('id', (int) $order->pos_user_id)->pluck('name', 'id');
        $sellerAdminId = (int) DB::table('sellers')->where('id', $sellerId)->value('admin_id');
        $soldBy = $order->admin_id ? (int) $order->admin_id : $sellerAdminId;
        $names = $this->loginNames([$soldBy]);

        $lines = $items->map(function ($it) use ($returnedQty, $variants, $kept) {
            $unit = (float) $it->unit_price + (float) $it->addon_price;
            $returned = (int) ($returnedQty[$it->id] ?? 0);
            return [
                'id' => (int) $it->id,
                'product_id' => (int) $it->product_id,
                'product_variant_id' => $it->product_variant_id ? (int) $it->product_variant_id : null,
                'product_name' => (string) ($it->product_name ?? ''),
                'variant_name' => (string) ($variants[$it->product_variant_id] ?? ''),
                'unit_price' => round($unit, 2),
                'unit_refund' => (int) $it->quantity > 0 ? round(self::linePaid($it, $kept) / (int) $it->quantity, 2) : 0.0,
                'quantity' => (int) $it->quantity,
                'total_price' => round((float) $it->total_price, 2),
                'returned_quantity' => $returned,
                'returnable_quantity' => max(0, (int) $it->quantity - $returned),
            ];
        })->values();

        return CommonHelper::responseWithData([
            'id' => (int) $order->id,
            'created_at' => $order->created_at,
            'customer_name' => $this->customerName($order, $users, $posUsers),
            'payment_method' => $order->payment_method,
            'items_subtotal' => round($subtotal, 2),
            'discount_amount' => round((float) $order->discount_amount, 2),
            'discount_percentage' => (float) $order->discount_percentage,
            'additional_charges' => DB::table('pos_additional_charges')->where('pos_order_id', $order->id)->get(['charge_name', 'amount'])
                ->map(fn ($c) => ['charge_name' => $c->charge_name, 'amount' => round((float) $c->amount, 2)])->values(),
            'total_amount' => round((float) $order->total_amount, 2),
            'returned_amount' => round((float) DB::table('pos_returns')->where('pos_order_id', $order->id)->sum('refund_amount'), 2),
            'sold_by' => ['id' => $soldBy, 'name' => $names[$soldBy] ?? ''],
            'pos_register_id' => $order->pos_register_id ? (int) $order->pos_register_id : null,
            'items' => $lines,
        ]);
    }

    /* ------------------------------------------------------------------ returns */

    /**
     * POST seller/pos/returns {pos_order_id, items:[{pos_order_item_id, quantity}], refund_method? (default: how the bill
     * was paid), reason?, restock?}. Each line refunds its paid share (after discount, with the tax added) and never more
     * than that line was paid minus its earlier refunds; a cash refund cannot be more than the register's drawer holds.
     * The return that leaves every line of the bill fully returned also refunds the bill's additional charges
     * (charges_refunded in the answer, included in refund_amount); earlier part returns refund no charges. The refund
     * never passes what the bill was paid minus earlier refunds; when that cap cuts it, the cut comes off the last
     * line(s), so the receipt lines (plus the charges) add up to refund_amount.
     */
    public function createReturn(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'pos_order_id' => 'required|integer',
            'items' => 'required|array|min:1',
            'items.*.pos_order_item_id' => 'required|integer',
            'items.*.quantity' => 'required|integer|min:1',
            'refund_method' => 'nullable|in:cash,card,upi',
            'reason' => 'nullable|string|max:500',
            'restock' => 'nullable|boolean',
        ]);
        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }
        $sellerId = $this->sellerId();
        if (!$sellerId) {
            return $this->noStore();
        }
        $adminId = $this->adminId();
        // Only the owner chooses whether the goods go back to stock; a staff login always restocks (the default).
        $restock = (!$this->isSellerUser() && $request->has('restock')) ? $request->boolean('restock') : true;

        // Same line sent twice: one line with the summed quantity.
        $wanted = [];
        foreach ($request->items as $line) {
            $wanted[(int) $line['pos_order_item_id']] = ($wanted[(int) $line['pos_order_item_id']] ?? 0) + (int) $line['quantity'];
        }

        try {
            return DB::transaction(function () use ($request, $sellerId, $adminId, $restock, $wanted) {
                // Policy: seller users may return any bill of their store (returns desk); they edit only their own.
                $order = DB::table('pos_orders')->where('id', (int) $request->pos_order_id)->where('store_id', $sellerId)->lockForUpdate()->first();
                if (!$order) {
                    return CommonHelper::responseError('pos_order_not_found');
                }
                $register = self::openRegister($sellerId, $adminId, true);
                if (!$register && PosContext::requiresOpenRegister(auth()->user(), $sellerId)) {
                    return CommonHelper::responseError('pos_open_register_first');
                }

                $items = DB::table('pos_order_items')->where('pos_order_id', $order->id)->lockForUpdate()->get()->keyBy('id');
                $already = DB::table('pos_return_items')->whereIn('pos_order_item_id', $items->keys()->all() ?: [0])
                    ->selectRaw('pos_order_item_id, COALESCE(SUM(quantity), 0) as qty, COALESCE(SUM(total_refund), 0) as amount')
                    ->groupBy('pos_order_item_id')->get()->keyBy('pos_order_item_id');
                $kept = $this->keptShare($order, (float) $items->sum('total_price'));
                // The refund goes back the way the bill was paid. Only the owner may choose another method; a staff login
                // cannot turn a card / upi bill into a cash refund (cash leaves the drawer).
                $original = in_array($order->payment_method, ['cash', 'card', 'upi'], true) ? $order->payment_method : 'cash';
                $method = (!$this->isSellerUser() && $request->input('refund_method')) ? $request->input('refund_method') : $original;

                $lines = [];
                $refund = 0.0;
                foreach ($wanted as $itemId => $qty) {
                    $item = $items->get($itemId);
                    if (!$item) {
                        return CommonHelper::responseError('pos_return_item_not_in_order');
                    }
                    $before = $already->get($itemId);
                    $left = (int) $item->quantity - (int) optional($before)->qty;
                    if ($qty > $left) {
                        return CommonHelper::responseError('pos_return_quantity_too_high');
                    }
                    // Share of the line paid for these units, rounded once; capped at what the line has left to refund.
                    // The rest of a line refunds exactly what is left of it, so the rounding of earlier parts evens out.
                    $paid = self::linePaid($item, $kept);
                    $leftToRefund = round($paid, 2) - (float) optional($before)->amount;
                    $lineTotal = $qty === $left ? $leftToRefund : min(round($paid * $qty / max(1, (int) $item->quantity), 2), $leftToRefund);
                    $lineTotal = round(max(0.0, $lineTotal), 2);
                    $unit = round($lineTotal / $qty, 2);
                    $refund += $lineTotal;
                    $lines[] = [$item, $qty, $unit, $lineTotal];
                }
                // Every line fully returned after this one: the bill's additional charges are refunded too.
                $fullReturn = $items->every(fn ($it) => (int) optional($already->get($it->id))->qty + ($wanted[$it->id] ?? 0) >= (int) $it->quantity);
                $charges = $fullReturn ? round((float) DB::table('pos_additional_charges')->where('pos_order_id', $order->id)->sum('amount'), 2) : 0.0;
                // Never refund more than the bill was paid for (rounding on the last lines of a full return).
                $previous = (float) DB::table('pos_returns')->where('pos_order_id', $order->id)->sum('refund_amount');
                $wantedRefund = round($refund + $charges, 2);
                $refund = round(max(0.0, min($wantedRefund, (float) $order->total_amount - $previous)), 2);
                // A cut by that cap comes off the last line(s) first, then off the charges.
                $cut = round($wantedRefund - $refund, 2);
                for ($n = count($lines) - 1; $n >= 0 && $cut > 0; $n--) {
                    [$item, $qty, , $lineTotal] = $lines[$n];
                    $take = min($cut, $lineTotal);
                    $lineTotal = round($lineTotal - $take, 2);
                    $cut = round($cut - $take, 2);
                    $lines[$n] = [$item, $qty, round($lineTotal / $qty, 2), $lineTotal];
                }
                $charges = round(max(0.0, $charges - $cut), 2);
                // Cash goes out of this register's drawer: never more than it holds (the register row is locked).
                if ($method === 'cash' && $register) {
                    $inDrawer = round(PosRegisterService::expectedCash($register), 2);
                    if ($refund > $inDrawer + 0.001) {
                        $currency = \App\Models\Setting::get_value('currency') ?: '';
                        return CommonHelper::responseErrorWithData(__('pos_refund_exceeds_drawer', ['amount' => $currency . number_format(max(0, $inDrawer), 2)]), ['in_drawer' => max(0, $inDrawer), 'refund_amount' => $refund]);
                    }
                }

                // The unique index on return_number is the check: a collision retries with a new number (a read-then-insert
                // check let two returns in the same second fail with a generic error).
                $returnId = null;
                $number = null;
                for ($i = 0; $i < 6 && $returnId === null; $i++) {
                    $number = 'RET' . date('YmdHis') . random_int(10, $i < 3 ? 99 : 9999);
                    try {
                        $returnId = DB::table('pos_returns')->insertGetId([
                            'return_number' => $number,
                            'pos_order_id' => $order->id,
                            'seller_id' => $sellerId,
                            'admin_id' => $adminId,
                            'pos_register_id' => $register->id ?? null,
                            'refund_amount' => $refund,
                            'refund_method' => $method,
                            'reason' => $request->reason ?: null,
                            'restocked' => $restock ? 1 : 0,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    } catch (\Illuminate\Database\QueryException $e) {
                        if (($e->errorInfo[1] ?? null) !== 1062 || $i === 5) {
                            throw $e;
                        }
                    }
                }
                $back = [];
                foreach ($lines as [$item, $qty, $unit, $lineTotal]) {
                    DB::table('pos_return_items')->insert([
                        'pos_return_id' => $returnId,
                        'pos_order_item_id' => $item->id,
                        'product_id' => $item->product_id,
                        'product_variant_id' => $item->product_variant_id,
                        'quantity' => $qty,
                        'unit_refund' => $unit,
                        'total_refund' => $lineTotal,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                    if ($restock && $item->product_variant_id) {
                        $back[(int) $item->product_variant_id] = ($back[(int) $item->product_variant_id] ?? 0) - $qty;
                    }
                }
                // Put the stock back: every variant locked once, in id order (as a sale locks them), then given back.
                if ($back) {
                    PosStock::lock(array_keys($back))->apply($back);
                }

                return CommonHelper::responseSuccessWithData('pos_return_saved', [
                    'id' => (int) $returnId,
                    'return_number' => $number,
                    'refund_amount' => $refund,
                    'charges_refunded' => $charges,
                    'refund_method' => $method,
                ]);
            });
        } catch (\Throwable $e) {
            Log::error('POS return: ' . $e->getMessage());
            return CommonHelper::responseError('something_went_wrong_please_try_again');
        }
    }

    /**
     * GET seller/pos/returns (and seller/pos_reports/returns for the POS returns report)
     * {page, per_page, date? | from?, to?, pos_order_id?, refund_method?, search? (return no. or bill no.), admin_id? (owner)}
     * Seller users: own returns only. Adds a summary of every return matching the filters (not only this page).
     */
    public function returns(Request $request)
    {
        $sellerId = $this->sellerId();
        if (!$sellerId) {
            return $this->noStore();
        }
        $q = DB::table('pos_returns')->where('seller_id', $sellerId);
        if ($this->isSellerUser()) {
            $q->where('admin_id', $this->adminId());
        } elseif ($request->filled('admin_id')) {
            $q->where('admin_id', (int) $request->admin_id);
        }
        if ($date = $this->validDate($request->date)) {
            $q->whereBetween('created_at', [$date . ' 00:00:00', $date . ' 23:59:59']);
        } else {
            $from = $this->validDate($request->from);
            $to = $this->validDate($request->to);
            if ($from) {
                $q->where('created_at', '>=', $from . ' 00:00:00');
            }
            if ($to) {
                $q->where('created_at', '<=', $to . ' 23:59:59');
            }
        }
        if (in_array($request->refund_method, ['cash', 'card', 'upi'], true)) {
            $q->where('refund_method', $request->refund_method);
        }
        $search = trim((string) $request->input('search', ''));
        if ($search !== '') {
            $digits = preg_replace('/^#?(POS)?/i', '', $search);
            $q->where(function ($w) use ($search, $digits) {
                $w->where('return_number', 'like', '%' . addcslashes($search, '%_\\') . '%');
                if (ctype_digit($digits)) {
                    $w->orWhere('pos_order_id', (int) $digits);
                }
            });
        }
        if ($request->filled('pos_order_id')) {
            $q->where('pos_order_id', (int) $request->pos_order_id);
        }
        $total = (clone $q)->count();
        $allIds = (clone $q)->pluck('id')->all();
        $summary = [
            'returns' => $total,
            'refund_total' => round((float) (clone $q)->sum('refund_amount'), 2),
            'items_returned' => $allIds ? (int) DB::table('pos_return_items')->whereIn('pos_return_id', $allIds)->sum('quantity') : 0,
            'restocked' => (int) (clone $q)->where('restocked', 1)->count(),
            'by_method' => collect(['cash', 'card', 'upi'])->mapWithKeys(fn ($m) => [$m => 0.0])
                ->merge((clone $q)->selectRaw('refund_method, COALESCE(SUM(refund_amount), 0) as amount')->groupBy('refund_method')->pluck('amount', 'refund_method')->map(fn ($v) => round((float) $v, 2))),
        ];
        $page = max(1, (int) $request->input('page', 1));
        $rows = $q->orderByDesc('id')->forPage($page, $this->perPage($request))->get();
        $ids = $rows->pluck('id')->all();
        $qty = $ids ? DB::table('pos_return_items')->whereIn('pos_return_id', $ids)->selectRaw('pos_return_id, COUNT(*) as lines_count, COALESCE(SUM(quantity), 0) as qty')
            ->groupBy('pos_return_id')->get()->keyBy('pos_return_id') : collect();
        $names = $this->loginNames($rows->pluck('admin_id')->all());

        $data = $rows->map(fn ($r) => [
            'id' => (int) $r->id,
            'return_number' => $r->return_number,
            'pos_order_id' => (int) $r->pos_order_id,
            'created_at' => $r->created_at,
            'refund_amount' => round((float) $r->refund_amount, 2),
            'refund_method' => $r->refund_method,
            'reason' => $r->reason,
            'restocked' => (bool) $r->restocked,
            'items_count' => (int) optional($qty->get($r->id))->lines_count,
            'total_quantity' => (int) optional($qty->get($r->id))->qty,
            'pos_register_id' => $r->pos_register_id ? (int) $r->pos_register_id : null,
            'processed_by' => ['id' => (int) $r->admin_id, 'name' => $names[$r->admin_id] ?? ''],
        ])->values();

        return response()->json(['status' => 1, 'message' => __('success'), 'total' => $total, 'summary' => $summary, 'data' => $data]);
    }

    /** One return with its lines (null when not in this store / not the seller user's own). */
    private function returnData(int $id, int $sellerId, ?int $ownAdminId): ?array
    {
        $q = DB::table('pos_returns')->where('id', $id)->where('seller_id', $sellerId);
        if ($ownAdminId) {
            $q->where('admin_id', $ownAdminId);
        }
        $ret = $q->first();
        if (!$ret) {
            return null;
        }
        $items = DB::table('pos_return_items')
            ->leftJoin('products', 'products.id', '=', 'pos_return_items.product_id')
            ->leftJoin('pos_order_items', 'pos_order_items.id', '=', 'pos_return_items.pos_order_item_id')
            ->where('pos_return_items.pos_return_id', $ret->id)->orderBy('pos_return_items.id')
            ->get(['pos_return_items.*', 'products.name as product_name', 'pos_order_items.selected_addon_ids']);
        $variants = $this->variantNames($items->pluck('product_variant_id')->all());
        $addonIds = $items->flatMap(fn ($i) => json_decode($i->selected_addon_ids ?? '[]', true) ?: [])->unique()->values();
        $addons = $addonIds->isEmpty() ? collect() : \App\Models\AddonOption::whereIn('id', $addonIds)->pluck('name', 'id');
        $order = DB::table('pos_orders')->where('id', $ret->pos_order_id)->first();
        $names = $this->loginNames([$ret->admin_id]);

        return [
            'id' => (int) $ret->id,
            'return_number' => $ret->return_number,
            'pos_order_id' => (int) $ret->pos_order_id,
            'order_created_at' => optional($order)->created_at,
            'order_payment_method' => optional($order)->payment_method,
            'order_total_amount' => $order ? round((float) $order->total_amount, 2) : null,
            'created_at' => $ret->created_at,
            'refund_amount' => round((float) $ret->refund_amount, 2),
            // Additional charges refunded with the return that completed the bill: the refund beyond its lines.
            'charges_refunded' => round(max(0.0, (float) $ret->refund_amount - (float) $items->sum('total_refund')), 2),
            'refund_method' => $ret->refund_method,
            'reason' => $ret->reason,
            'restocked' => (bool) $ret->restocked,
            'pos_register_id' => $ret->pos_register_id ? (int) $ret->pos_register_id : null,
            'processed_by' => ['id' => (int) $ret->admin_id, 'name' => $names[$ret->admin_id] ?? ''],
            'items' => $items->map(fn ($i) => [
                'id' => (int) $i->id,
                'pos_order_item_id' => (int) $i->pos_order_item_id,
                'product_id' => (int) $i->product_id,
                'product_variant_id' => $i->product_variant_id ? (int) $i->product_variant_id : null,
                'product_name' => (string) ($i->product_name ?? ''),
                'variant_name' => (string) ($variants[$i->product_variant_id] ?? ''),
                'addon_names' => collect(json_decode($i->selected_addon_ids ?? '[]', true) ?: [])->map(fn ($a) => $addons[$a] ?? null)->filter()->values()->all(),
                'quantity' => (int) $i->quantity,
                'unit_refund' => round((float) $i->unit_refund, 2),
                'total_refund' => round((float) $i->total_refund, 2),
            ])->values()->all(),
        ];
    }

    /** GET seller/pos/returns/{id} */
    public function returnDetail($id)
    {
        $sellerId = $this->sellerId();
        if (!$sellerId) {
            return $this->noStore();
        }
        $data = $this->returnData((int) $id, $sellerId, $this->isSellerUser() ? $this->adminId() : null);
        return $data ? CommonHelper::responseWithData($data) : CommonHelper::responseError('pos_return_not_found');
    }

    /** GET seller/pos/returns/invoice_link/{id} : 10-minute signed link to the printable return receipt. */
    public function returnInvoiceLink($id)
    {
        $sellerId = $this->sellerId();
        if (!$sellerId) {
            return $this->noStore();
        }
        $q = DB::table('pos_returns')->where('id', (int) $id)->where('seller_id', $sellerId);
        if ($this->isSellerUser()) {
            $q->where('admin_id', $this->adminId());
        }
        $ret = $q->first(['id']);
        if (!$ret) {
            return CommonHelper::responseError('pos_return_not_found');
        }
        $url = URL::temporarySignedRoute('pos.return_invoice', now()->addMinutes(10), array_filter(['id' => $ret->id, 'a' => $this->adminId(), 'lang' => CommonHelper::documentLocale()]));
        return CommonHelper::responseWithData(['url' => $url]);
    }

    /** GET pos/return_invoice/{id} (web, signed): the return / refund receipt, printed like the POS bill. */
    public function showReturnInvoice($id)
    {
        $lang = strtolower((string) request()->query('lang', ''));
        if ($lang !== '' && preg_match('/^[a-z]{2,3}([_-][a-z]{2,4})?$/', $lang) && is_file(resource_path('lang/' . $lang . '.json'))) {
            \Illuminate\Support\Facades\App::setLocale($lang);
        }
        try {
            $sellerId = (int) DB::table('pos_returns')->where('id', (int) $id)->value('seller_id');
            // The link is only as good as the login that made it (`a` is part of the signature): a login that was disabled,
            // deleted or whose store is no longer active since makes the link useless at once, not after its 10 minutes.
            $issuer = \App\Models\Admin::find((int) request()->query('a'));
            if (!$issuer || (int) $issuer->status !== 1
                || (PosContext::isSellerUser($issuer) && \App\Support\SellerUserAccess::blockReason($issuer) !== null)
                || (int) PosContext::sellerId($issuer) !== $sellerId) {
                return response(e(__('pos_return_not_found')), 404);
            }
            $data = $sellerId ? $this->returnData((int) $id, $sellerId, null) : null;
            if (!$data) {
                return response(e(__('pos_return_not_found')), 404);
            }
            // Look and lines: the seller's POS return receipt settings (Invoice & Receipt settings, POS Return Invoice tab).
            $cfg = \App\Services\InvoiceSettingsService::forSeller($sellerId)['return'];
            if (!empty($cfg['show_customer'])) {
                $data += $this->returnCustomer((int) $data['pos_order_id']);
            }
            return response(\App\Services\InvoiceSettingsService::posReturnInvoiceHtml($data, $cfg, $sellerId));
        } catch (\Throwable $e) {
            Log::error('POS return receipt: ' . $e->getMessage());
            return response(e(__('error_generating_invoice')), 500);
        }
    }

    private function maskMobile(string $mobile): string
    {
        $digits = preg_replace('/\D/', '', $mobile);
        return strlen($digits) > 4 ? str_repeat('*', strlen($digits) - 4) . substr($digits, -4) : $mobile;
    }

    /** Customer of the bill a return belongs to: name and mobile (registered user or POS customer), else Cash Sale. */
    private function returnCustomer(int $posOrderId): array
    {
        $order = DB::table('pos_orders')->where('id', $posOrderId)->first(['user_id', 'pos_user_id']);
        $person = null;
        if ($order && $order->user_id) {
            $person = DB::table('users')->where('id', $order->user_id)->first(['name', 'mobile']);
        } elseif ($order && $order->pos_user_id) {
            $person = DB::table('pos_users')->where('id', $order->pos_user_id)->first(['name', 'phone as mobile']);
        }
        return [
            'customer_name' => $person ? (string) $person->name : __('cash_sale'),
            // The link is a bearer URL: the number is masked (last 4 digits), not printed in full.
            'customer_mobile' => $person ? $this->maskMobile((string) ($person->mobile ?? '')) : '',
        ];
    }

    /* ------------------------------------------------------------------ owner only: settings, report */

    /** The seller of a seller (owner) login, or a 403 for anyone else (seller users, admins). */
    public static function ownerSeller()
    {
        $user = auth()->user();
        if (!$user || (int) ($user->role_id ?? 0) !== \App\Models\Role::$roleSeller || PosContext::isSellerUser($user) || !$user->seller) {
            return [null, response()->json(['status' => 0, 'message' => __('unauthorized_access_2')], 403)];
        }
        return [$user->seller, null];
    }

    /** GET seller/pos/settings (seller and seller users) : {register_enabled} */
    public function settings()
    {
        $sellerId = $this->sellerId();
        if (!$sellerId) {
            return $this->noStore();
        }
        return CommonHelper::responseWithData(['register_enabled' => PosContext::registerEnabled($sellerId), 'company_invoice' => PosContext::companyInvoiceEnabled($sellerId)]);
    }

    /** POST seller/pos/settings {register_enabled 0|1} (seller only) */
    public function saveSettings(Request $request)
    {
        [$seller, $error] = self::ownerSeller();
        if ($error) {
            return $error;
        }
        $validator = Validator::make($request->all(), [
            'register_enabled' => 'sometimes|in:0,1,true,false',
            'company_invoice' => 'sometimes|in:0,1,true,false',
        ]);
        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }
        $update = [];
        if ($request->has('register_enabled')) {
            $update['pos_register_enabled'] = filter_var($request->register_enabled, FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
        }
        if ($request->has('company_invoice') && \Illuminate\Support\Facades\Schema::hasColumn('sellers', 'pos_company_invoice')) {
            $update['pos_company_invoice'] = filter_var($request->company_invoice, FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
        }
        if ($update) {
            DB::table('sellers')->where('id', $seller->id)->update($update + ['updated_at' => now()]);
        }
        return CommonHelper::responseSuccessWithData('pos_settings_saved', [
            'register_enabled' => PosContext::registerEnabled((int) $seller->id),
            'company_invoice' => PosContext::companyInvoiceEnabled((int) $seller->id),
        ]);
    }

    /** GET seller/pos/reports/users {from, to} : per login (the seller + each seller user). Seller login only. */
    public function usersReport(Request $request)
    {
        [$seller, $error] = self::ownerSeller();
        if ($error) {
            return $error;
        }
        $from = $this->validDate($request->from) ?? now()->format('Y-m-d');
        $to = $this->validDate($request->to) ?? $from;
        if ($to < $from) {
            [$from, $to] = [$to, $from];
        }
        $range = [$from . ' 00:00:00', $to . ' 23:59:59'];
        $sellerAdminId = (int) $seller->admin_id;
        $who = "COALESCE(admin_id, {$sellerAdminId})"; // older bills (no admin_id) are the seller's

        $sales = DB::table('pos_orders')->where('store_id', $seller->id)->whereBetween('created_at', $range)
            ->selectRaw("{$who} as login_id, payment_method, COUNT(*) as orders, COALESCE(SUM(total_amount), 0) as amount")
            ->groupByRaw("{$who}, payment_method")->get();
        $returns = DB::table('pos_returns')->where('seller_id', $seller->id)->whereBetween('created_at', $range)
            ->selectRaw('admin_id as login_id, COUNT(*) as returns_count, COALESCE(SUM(refund_amount), 0) as amount')
            ->groupBy('admin_id')->get()->keyBy('login_id');
        $registers = DB::table('pos_registers')->where('seller_id', $seller->id)->whereBetween('opened_at', $range)
            ->selectRaw('admin_id as login_id, COUNT(*) as opened, COALESCE(SUM(difference), 0) as diff')
            ->groupBy('admin_id')->get()->keyBy('login_id');

        $sellerUsers = DB::table('seller_users')->leftJoin('admins', 'admins.id', '=', 'seller_users.admin_id')
            ->leftJoin('roles', 'roles.id', '=', 'admins.role_id')
            ->where('seller_users.seller_id', $seller->id)->get(['seller_users.admin_id', 'seller_users.status', 'roles.name as role_name']);
        $logins = collect([$sellerAdminId])->merge($sellerUsers->pluck('admin_id'))
            ->merge($sales->pluck('login_id'))->merge($returns->keys())->merge($registers->keys())
            ->map(fn ($v) => (int) $v)->unique()->values();
        $names = $this->loginNames($logins->all());
        $userById = $sellerUsers->keyBy('admin_id');

        $rows = $logins->map(function ($id) use ($sales, $returns, $registers, $names, $sellerAdminId, $userById) {
            $mine = $sales->where('login_id', $id);
            $byMethod = [];
            foreach (['cash', 'card', 'upi'] as $m) {
                $byMethod[$m] = round((float) $mine->where('payment_method', $m)->sum('amount'), 2);
            }
            $gross = round((float) $mine->sum('amount'), 2);
            $retAmount = round((float) optional($returns->get($id))->amount, 2);
            $isSeller = $id === $sellerAdminId;
            return [
                'admin_id' => $id,
                'name' => $names[$id] ?? '',
                'type' => $isSeller ? 'seller' : 'seller_user',
                'role_name' => $isSeller ? null : optional($userById->get($id))->role_name,
                'status' => $isSeller ? 1 : (int) optional($userById->get($id))->status,
                'orders_count' => (int) $mine->sum('orders'),
                'gross_sales' => $gross,
                'sales_by_method' => $byMethod,
                'returns_count' => (int) optional($returns->get($id))->returns_count,
                'returns_amount' => $retAmount,
                'net_sales' => round($gross - $retAmount, 2),
                'registers_opened' => (int) optional($registers->get($id))->opened,
                'cash_difference' => round((float) optional($registers->get($id))->diff, 2),
            ];
        })->values();

        return CommonHelper::responseWithData(['from' => $from, 'to' => $to, 'rows' => $rows], $rows->count());
    }
}
