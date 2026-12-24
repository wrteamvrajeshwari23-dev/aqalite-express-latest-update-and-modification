<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Log;
use App\Models\Category;
use App\Services\PosContext;
use App\Services\PosMoney;
use App\Services\PosStock;
use App\Services\TaxService;

class SellerPosController extends Controller
{
    /** POS "Low stock" filter: sellable variants with 1..this many left. */
    private const POS_LOW_STOCK = 10;

    public function getUsersList(Request $request)
    {
        try {
            $search = $request->input('search', '');
            $limit = max((int) $request->input('limit', 0), 0); // 0 = the default page size below

            // This store's own till customers
            $posUsers = $this->ownPosUsers((int) $this->posSellerId())
                ->select('id', 'name', 'phone as mobile', DB::raw("'pos' as user_type"), DB::raw("NULL as email"));

            // Apply search if provided
            if (!empty($search)) {
                $posUsers->where(function ($query) use ($search) {
                    $query->where('name', 'like', '%' . $search . '%')
                        ->orWhere('phone', 'like', '%' . $search . '%');
                });
            }

            $posUsers->orderBy('id', 'DESC');

            // Registered customers are platform-wide (every seller's customers), so a seller only finds one by typing
            // at least 3 characters of the name / mobile / email, and never gets more than 20 rows. Without a search
            // term only the POS walk-in customers load (the screen's first list). It used to return every customer
            // of the platform with name, mobile and email.
            $limit = ($limit > 0 && $limit < 20) ? (int) $limit : 20;
            $query = $posUsers;

            if (mb_strlen(trim((string) $search)) >= 3) {
                $posSellerId = (int) $this->posSellerId();
                $term = trim($search);
                $regUsers = DB::table('users')
                    ->select('id', 'name', 'mobile', DB::raw("'user' as user_type"), 'email')
                    ->where(function ($q) use ($term, $posSellerId) {
                        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term) . '%';
                        // A customer of another store is found only by the exact mobile or email (the cashier has it in hand);
                        // a partial text finds this store's own customers only, never a browse through the platform's.
                        $q->where('mobile', $term)->orWhere('email', $term)
                            ->orWhere(function ($own) use ($like, $posSellerId) {
                                $own->where(function ($m) use ($like) {
                                    $m->where('name', 'like', $like)->orWhere('mobile', 'like', $like)->orWhere('email', 'like', $like);
                                })->where(function ($bought) use ($posSellerId) {
                                    $bought->whereExists(function ($sub) use ($posSellerId) {
                                        $sub->select(DB::raw(1))->from('order_items')->whereColumn('order_items.user_id', 'users.id')
                                            ->where('order_items.seller_id', $posSellerId);
                                    })->orWhereExists(function ($sub) use ($posSellerId) {
                                        $sub->select(DB::raw(1))->from('pos_orders')->whereColumn('pos_orders.user_id', 'users.id')
                                            ->where('pos_orders.store_id', $posSellerId);
                                    });
                                });
                            });
                    })
                    ->orderBy('id', 'DESC');
                $query = $posUsers->union($regUsers);
            }

            $users = $query->limit($limit)->get();

            return CommonHelper::responseWithData($users);
        } catch (\Exception $e) {
            return CommonHelper::responseException($e);
        }
    }

    public function registerUser(Request $request)
    {
        // The POS sends the mobile as typed (a number or text); check it as text: optional, 7-15 digits, optional "+".
        $mobile = $request->input('mobile');
        $request->merge([
            'name' => trim((string) $request->input('name', '')),
            'mobile' => ($mobile === null || trim((string) $mobile) === '') ? null : preg_replace('/[\s-]/', '', (string) $mobile),
        ]);
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|min:2|max:191',
            'mobile' => ['nullable', 'string', 'regex:/^\+?[0-9]{7,15}$/'],
        ], [
            'mobile.regex' => __('pos_mobile_invalid'),
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'message' => __('validation_error'),
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            $posSellerId = (int) $this->posSellerId();

            // Check if this store already has a customer with the same mobile (other stores keep their own list)
            if (!empty($request->mobile)) {
                $existingUser = $this->ownPosUsers($posSellerId)->where('phone', $request->mobile)->first();
                if ($existingUser) {
                    // errors.mobile: the screen shows it under the Mobile field (in any language).
                    return response()->json([
                        'status' => false,
                        'message' => __('user_with_this_phone_number_already_exists'),
                        'errors' => ['mobile' => [__('user_with_this_phone_number_already_exists')]],
                    ], 422);
                }
            }

            // Create new user in pos_users table
            $userId = DB::table('pos_users')->insertGetId(($this->posUsersHaveSeller() ? ['seller_id' => $posSellerId ?: null] : []) + [
                'name' => $request->name,
                'phone' => $request->mobile ?? null,
                'created_at' => now(),
                'updated_at' => now()
            ]);

            $user = DB::table('pos_users')->find($userId);

            return response()->json([
                'status' => true,
                'message' => __('user_registered_successfully'),
                'data' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'mobile' => $user->phone,
                    'user_type' => 'pos', // the bill links a till customer only when user_type is "pos"
                ]
            ]);
        } catch (\Exception $e) {
            Log::error("Error registering user: " . $e->getMessage());
            return response()->json([
                'status' => false,
                'message' => __('something_went_wrong_please_try_again')
            ], 500);
        }
    }

    public function placeOrder(Request $request)
    {
        $validator = Validator::make($request->all(), $this->billRules() + [
            'total' => 'required|numeric',
            'client_ref' => 'nullable|string|max:64',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'message' => __('validation_error'),
                'errors' => $validator->errors()
            ], 422);
        }

        // Store of this login (seller, or the employer of a seller user) and the session the sale belongs to.
        $posSellerId = $this->posSellerId();
        if (!$posSellerId) {
            return response()->json(['status' => false, 'message' => __('pos_store_not_found')], 403);
        }
        $posRegisterId = $this->posOpenRegisterId($posSellerId);
        if (!$posRegisterId && PosContext::requiresOpenRegister(auth()->user(), $posSellerId)) {
            return response()->json(['status' => false, 'message' => __('pos_open_register_first')], 422);
        }
        // One key per payment attempt: a retry after a timeout returns the bill already made (migration step 32).
        $clientRef = $this->posHasClientRef() ? (trim((string) $request->input('client_ref', '')) ?: null) : null;
        if ($clientRef && ($done = $this->posDuplicate($posSellerId, $clientRef))) {
            return $done;
        }

        DB::beginTransaction();
        try {
            $items = array_values($request->items);
            // The register row is locked before the stock (same order as returns and bill edits): closing it waits for
            // this sale, and a register closed a moment ago is not used any more.
            if ($posRegisterId) {
                $register = DB::table('pos_registers')->where('id', $posRegisterId)->lockForUpdate()->first(['id', 'closed_at']);
                if (!$register || $register->closed_at !== null) {
                    $posRegisterId = null;
                    if (PosContext::requiresOpenRegister(auth()->user(), $posSellerId)) {
                        DB::rollBack();
                        return response()->json(['status' => false, 'message' => __('pos_open_register_first')], 422);
                    }
                }
            }
            // Lock the stock of every product on the bill (two tills cannot sell the same units).
            $stock = PosStock::lock(array_column($items, 'product_variant_id'));
            // A retried payment that waited for the stock lock: the first attempt may have saved the bill meanwhile.
            if ($clientRef && ($done = $this->posDuplicate($posSellerId, $clientRef))) {
                DB::rollBack();
                return $done;
            }
            [$error, $quote] = $this->posQuote($items, $request, $stock, $posSellerId, []);
            if ($error) {
                DB::rollBack();
                return $error;
            }
            $updatedVariants = $stock->apply($quote['changes']);

            // Generate unique order ID (returned for older clients; not stored)
            $orders_id = 'POS' . date('YmdHis') . random_int(10, 99);

            $orderData = [
                'pos_user_id' => ($request->user_type === 'pos') ? $request->user_id : null,
                'user_id' => ($request->user_type === 'user') ? $request->user_id : null,
                'store_id' => $posSellerId,
                'total_amount' => $quote['total'],
                'discount_amount' => round(max(0, (float) $request->discount_amount), 2),
                'discount_percentage' => round(max(0, (float) $request->discount_percentage), 2),
                'payment_method' => $request->payment_method,
                'created_at' => now(),
                'updated_at' => now()
            ] + ($this->posTaxReady() ? ['tax_amount' => $quote['tax_total']] : []) + $this->posBusinessColumns($request);
            // Who sold it, in which cash register session (migration step 30).
            if ($this->posOrdersTrackLogin()) {
                $orderData['admin_id'] = $this->posAdminId();
                $orderData['pos_register_id'] = $posRegisterId;
            }
            if ($clientRef) {
                $orderData['client_ref'] = $clientRef;
            }

            $posOrderId = DB::table('pos_orders')->insertGetId($orderData);
            $this->posSaveCharges($posOrderId, $request);

            $itemIds = [];
            foreach ($quote['lines'] as $line) {
                $itemIds[] = DB::table('pos_order_items')->insertGetId($this->posItemRow($line) + [
                    'pos_order_id' => $posOrderId,
                    'created_at' => now(),
                ]);
            }

            try {
                CommonHelper::sendLowStockNotification($updatedVariants);
            } catch (\Exception $e) {
                Log::channel('low_stock_mail')->info("Low stock notification error: " . $e->getMessage());
            }

            DB::commit();

            return response()->json([
                'status' => true,
                'message' => __('order_placed_successfully'),
                'data' => [
                    'pos_order_id' => $posOrderId,
                    'order_number' => $orders_id,
                    'status' => 'completed',
                    'total_amount' => $quote['total'],
                    'items' => $this->posItemsOut($quote['lines'], $itemIds),
                ]
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            // The same client_ref saved by a parallel request in the meantime: answer with that bill.
            if ($clientRef && ($done = $this->posDuplicate($posSellerId, $clientRef))) {
                return $done;
            }
            Log::error("Error placing order: " . $e->getMessage());
            return response()->json([
                'status' => false,
                'message' => __('something_went_wrong_please_try_again'),
            ], 500);
        }
    }

    /** Request rules shared by place_order and update_order (items, payment, discount, charges, total). */
    /** Till customers of one store: registered by it, or billed by it before. */
    private function ownPosUsers(int $sellerId): \Illuminate\Database\Query\Builder
    {
        return DB::table('pos_users')->where(function ($query) use ($sellerId) {
            $query->whereExists(function ($sub) use ($sellerId) {
                $sub->select(DB::raw(1))->from('pos_orders')->whereColumn('pos_orders.pos_user_id', 'pos_users.id')
                    ->where('pos_orders.store_id', $sellerId);
            });
            if ($this->posUsersHaveSeller()) {
                $query->orWhere('pos_users.seller_id', $sellerId);
            }
        });
    }

    /** True once the migration added pos_users.seller_id. */
    private function posUsersHaveSeller(): bool
    {
        static $ready = null;
        return $ready ??= \Illuminate\Support\Facades\Schema::hasColumn('pos_users', 'seller_id');
    }

    private function billRules(): array
    {
        // A till customer on a bill must be one of this store's.
        $ownTillCustomer = function ($attribute, $value, $fail) {
            if (request()->input('user_type') === 'pos' && $value
                && !$this->ownPosUsers((int) $this->posSellerId())->where('pos_users.id', (int) $value)->exists()) {
                $fail(__('user_not_found'));
            }
        };

        return [
            // The customer must exist in the table of its type (pos_users for "pos", users for "user").
            'user_id' => array_merge(['nullable', 'integer'], in_array(request()->input('user_type'), ['pos', 'user'], true)
                ? ['exists:' . (request()->input('user_type') === 'pos' ? 'pos_users' : 'users') . ',id', $ownTillCustomer] : []),
            'user_type' => 'nullable|in:pos,user',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|integer|exists:products,id',
            'items.*.product_variant_id' => 'required|integer|exists:product_variants,id',
            'items.*.quantity' => 'required|integer|min:1|max:1000000',
            'items.*.selected_addon_ids' => 'nullable|array',
            'items.*.selected_addon_ids.*' => 'integer',
            'payment_method' => 'required|in:cash,card,upi',
            'final_total' => 'required|numeric',
            'discount_amount' => 'nullable|numeric|min:0|max:99999999.99',
            'discount_percentage' => 'nullable|numeric|min:0|max:100',
            'additional_charges' => 'nullable|array',
            'additional_charges.*.charge_name' => 'required|string|max:191',
            'additional_charges.*.amount' => 'required_with:additional_charges|numeric|min:0|max:99999999.99',
            // Company invoice (optional): both are required once the switch is on.
            'use_business_details' => 'nullable|boolean',
            'business_legal_name' => 'nullable|required_if_accepted:use_business_details|string|max:191',
            'business_tax_id' => 'nullable|required_if_accepted:use_business_details|string|max:30',
        ];
    }

    /** True once the migration added pos_orders.business_legal_name / business_tax_id. */
    private function posBusinessReady(): bool
    {
        static $ready = null;
        return $ready ??= \Illuminate\Support\Facades\Schema::hasColumns('pos_orders', ['business_legal_name', 'business_tax_id']);
    }

    /** Company name + tax ID of the bill (cleaned), or nulls when the switch is off. */
    private function posBusinessColumns(Request $request): array
    {
        if (!$this->posBusinessReady()) {
            return [];
        }
        // Only when the seller switched "Company invoice" on in POS settings.
        $on = $request->boolean('use_business_details') && PosContext::companyInvoiceEnabled((int) $this->posSellerId());
        $name = $on ? \App\Services\BusinessDetailsService::cleanName($request->input('business_legal_name')) : '';
        $taxId = $on ? \App\Services\BusinessDetailsService::cleanTaxId($request->input('business_tax_id')) : '';
        return [
            'business_legal_name' => $name !== '' ? $name : null,
            'business_tax_id' => $taxId !== '' ? $taxId : null,
        ];
    }

    /**
     * The bill as the server works it out, before anything is saved. Checks every line (variant of the product, the
     * store's product, add-ons of the product; active product and stock for every quantity that goes up compared with
     * $oldQty = variant id => quantity already on the bill) and the screen's final_total.
     *
     * Money: subtotal = sum of (unit price + add-on prices) x quantity; discount = PosMoney::discount; each line's tax
     * on its share after the discount, rounded to 2 places; total = subtotal - discount + tax added + charges.
     *
     * $saved (bill edit): item index => the saved pos_order_items row of a line sent unchanged (same id, variant and
     * add-ons). Such a line keeps its saved unit price, add-on price and tax rate (only its quantity may change); new and
     * changed lines use today's prices, add-on rules and tax.
     *
     * Returns [error response, null] or [null, ['lines', 'changes' (variant id => quantity to take), 'subtotal',
     * 'discount', 'tax_added', 'tax_included', 'tax_total', 'charges', 'total']].
     */
    private function posQuote(array $items, Request $request, PosStock $stock, int $sellerId, array $oldQty, array $saved = []): array
    {
        $refuse = fn (string $message, int $code = 422) => [response()->json(['status' => false, 'message' => $message], $code), null];
        $addonOptions = PosMoney::addonOptions($items);
        $addonGroups = PosMoney::addonGroupRules(array_column($items, 'product_id'));

        $lines = [];
        $newQty = [];
        foreach ($items as $index => $item) {
            $keep = $saved[$index] ?? null;
            $variant = $stock->variant((int) $item['product_variant_id']);
            // The variant must belong to the given product.
            if (!$variant || (int) $variant->product_id !== (int) $item['product_id']) {
                return $refuse(__('product_variant_not_found'), 404);
            }
            $product = $stock->product((int) $item['product_id']);
            // A seller's POS only sells that seller's own products.
            if (!$product || (int) $product->seller_id !== (int) $sellerId) {
                return $refuse(__('product_name_is_not_available', ['name' => $product->name ?? '']));
            }
            // The same add-on sent twice counts once.
            $addonIds = array_values(array_unique(array_map('intval', (array) ($item['selected_addon_ids'] ?? []))));
            $addonPrice = 0.0;
            if ($keep) {
                $addonPrice = (float) $keep->addon_price;
            } else {
                $chosen = [];
                foreach ($addonIds as $optionId) {
                    $option = $addonOptions->get($product->id . ':' . $optionId);
                    if (!$option) {
                        return $refuse(__('invalid_addon_selection'));
                    }
                    $chosen[] = $option;
                    $addonPrice += PosMoney::addonPrice($option);
                }
                if ($addonError = PosMoney::addonError((string) $product->name, $chosen, $addonGroups->get($product->id))) {
                    return $refuse($addonError);
                }
            }
            $qty = (int) $item['quantity'];
            $unit = $keep ? (float) $keep->unit_price : PosMoney::variantPrice($variant);
            $newQty[$variant->id] = ($newQty[$variant->id] ?? 0) + $qty;
            $lines[$index] = [
                'pos_order_item_id' => !empty($item['pos_order_item_id']) ? (int) $item['pos_order_item_id'] : null,
                'product' => $product,
                'product_id' => (int) $product->id,
                'product_variant_id' => (int) $variant->id,
                'quantity' => $qty,
                'selected_addon_ids' => $addonIds,
                'unit_price' => $unit,
                'addon_price' => round($addonPrice, 2),
                'total_price' => round(($unit + $addonPrice) * $qty, 2),
                'saved' => $keep,
            ];
        }

        // Quantity changes per variant: more of a variant needs an active product and enough stock (never clamped).
        $changes = [];
        foreach (array_unique(array_merge(array_keys($newQty), array_keys($oldQty))) as $variantId) {
            $change = ($newQty[$variantId] ?? 0) - ($oldQty[$variantId] ?? 0);
            if ($change === 0) {
                continue;
            }
            $changes[$variantId] = $change;
            if ($change > 0) {
                $variant = $stock->variant((int) $variantId);
                $product = $variant ? $stock->product((int) $variant->product_id) : null;
                if (!$product || (int) $product->status !== 1 || !empty($variant->deleted_at)) {
                    return $refuse(__('product_name_is_not_available', ['name' => $product->name ?? '']));
                }
            }
        }
        if ($short = $stock->shortage($changes)) {
            return $refuse(__('not_enough_stock_for_name', ['name' => $short->name]));
        }

        $subtotal = round(array_sum(array_column($lines, 'total_price')), 2);
        $discount = round(PosMoney::discount($subtotal, $request->discount_amount, $request->discount_percentage), 2);
        $kept = $subtotal > 0 ? ($subtotal - $discount) / $subtotal : 1.0;
        $taxAdded = 0.0;
        $taxIncluded = 0.0;
        $rates = [];
        foreach ($lines as $index => $line) {
            $product = $line['product'];
            $tax = ['tax_title' => null, 'tax_percentage' => 0.0, 'tax_amount' => 0.0, 'tax_included' => 0, 'tax_breakdown' => null];
            if ($this->posTaxReady()) {
                $keep = $line['saved'];
                if ($keep && $keep->tax_percentage !== null) {
                    // A line kept from the saved bill: its saved rate, title and tax parts.
                    $pct = (float) $keep->tax_percentage;
                    $included = (int) $keep->tax_included === 1;
                    $components = json_decode((string) ($keep->tax_breakdown ?? ''), true) ?: [];
                    $title = $pct > 0 ? ($keep->tax_title ?: null) : null;
                } else {
                    $rate = $rates[$product->id] ??= TaxService::rateFor((int) $product->tax_id, (int) $product->seller_id, false);
                    $pct = (float) $rate['total'];
                    $included = (int) $product->tax_included_in_price === 1;
                    $components = $rate['components'] ?? [];
                    $title = $pct > 0 ? TaxService::titleOf($rate['components']) : null;
                }
                $amount = PosMoney::lineTax($line['total_price'] * $kept, $pct, $included);
                // Each tax part's share of the line tax (CGST / SGST ...), for the invoice's tax summary. The last part
                // takes the remainder, so the parts always add up to the line tax.
                $parts = [];
                foreach ($components as $c) {
                    $cp = (float) ($c['percentage'] ?? 0);
                    if ($cp > 0 && $pct > 0) {
                        $parts[] = ['name' => (string) ($c['name'] ?? ''), 'percentage' => $cp, 'amount' => round($amount * $cp / $pct, 2)];
                    }
                }
                if (count($parts) > 1) {
                    $last = count($parts) - 1;
                    $parts[$last]['amount'] = round($amount - array_sum(array_column(array_slice($parts, 0, $last), 'amount')), 2);
                }
                $tax = [
                    'tax_title' => $title,
                    'tax_percentage' => $pct,
                    'tax_amount' => $amount,
                    'tax_included' => $included ? 1 : 0,
                    'tax_breakdown' => $parts ? json_encode($parts) : null,
                ];
                if ($included) {
                    $taxIncluded += $amount;
                } else {
                    $taxAdded += $amount;
                }
            }
            $lines[$index] += $tax;
        }
        $charges = round(array_sum(array_map(fn ($c) => max(0, (float) ($c['amount'] ?? 0)), (array) ($request->additional_charges ?? []))), 2);
        $total = round($subtotal - $discount + $taxAdded + $charges, 2);

        // The screen works the total out with the same steps and rounding: the two must be equal to the paisa.
        if ((int) round((float) $request->final_total * 100) !== (int) round($total * 100)) {
            return [response()->json([
                'status' => false,
                'message' => __('pos_total_changed'),
                'data' => [
                    'expected_total' => $total,
                    'subtotal' => $subtotal,
                    'discount' => $discount,
                    'tax_added' => round($taxAdded, 2),
                    'tax_included' => round($taxIncluded, 2),
                    'charges' => $charges,
                    'lines' => array_map(fn ($l) => [
                        'product_id' => $l['product_id'],
                        'product_variant_id' => $l['product_variant_id'],
                        'selected_addon_ids' => $l['selected_addon_ids'],
                        'unit_price' => $l['unit_price'],
                        'addon_price' => $l['addon_price'],
                        'tax_percentage' => $l['tax_percentage'],
                        'tax_included' => $l['tax_included'],
                    ], array_values($lines)),
                ],
            ], 422), null];
        }

        return [null, [
            'lines' => $lines,
            'changes' => $changes,
            'subtotal' => $subtotal,
            'discount' => $discount,
            'tax_added' => round($taxAdded, 2),
            'tax_included' => round($taxIncluded, 2),
            'tax_total' => round($taxAdded + $taxIncluded, 2),
            'charges' => $charges,
            'total' => $total,
        ]];
    }

    /** pos_order_items columns of a quoted line (tax columns once migration step 31 ran). */
    private function posItemRow(array $line): array
    {
        $row = [
            'product_id' => $line['product_id'],
            'product_variant_id' => $line['product_variant_id'],
            'quantity' => $line['quantity'],
            'unit_price' => $line['unit_price'],
            'selected_addon_ids' => $line['selected_addon_ids'] ? json_encode($line['selected_addon_ids']) : null,
            'addon_price' => $line['addon_price'],
            'total_price' => $line['total_price'],
            'updated_at' => now(),
        ];
        if ($this->posTaxReady()) {
            $row += [
                'tax_title' => $line['tax_title'],
                'tax_percentage' => $line['tax_percentage'],
                'tax_amount' => $line['tax_amount'],
                'tax_included' => $line['tax_included'],
            ];
            static $hasBreakdown = null;
            if ($hasBreakdown ??= \Illuminate\Support\Facades\Schema::hasColumn('pos_order_items', 'tax_breakdown')) {
                $row['tax_breakdown'] = $line['tax_breakdown'];
            }
        }
        return $row;
    }

    /** The bill's lines for the response: {pos_order_item_id, product_id, product_variant_id, selected_addon_ids}. */
    private function posItemsOut(array $lines, array $itemIds): array
    {
        $out = [];
        foreach (array_values($lines) as $i => $line) {
            $out[] = [
                'pos_order_item_id' => (int) $itemIds[$i],
                'product_id' => $line['product_id'],
                'product_variant_id' => $line['product_variant_id'],
                'selected_addon_ids' => $line['selected_addon_ids'],
            ];
        }
        return $out;
    }

    private function posSaveCharges(int $orderId, Request $request): void
    {
        foreach ((array) ($request->additional_charges ?? []) as $charge) {
            DB::table('pos_additional_charges')->insert([
                'pos_order_id' => $orderId,
                'charge_name' => $charge['charge_name'],
                'amount' => round(max(0, (float) $charge['amount']), 2),
                'created_at' => now(),
                'updated_at' => now()
            ]);
        }
    }

    /** The bill already made with this client_ref (a retried payment), as place_order answers it; null when none. */
    private function posDuplicate(int $sellerId, string $clientRef)
    {
        $order = DB::table('pos_orders')->where('store_id', $sellerId)->where('client_ref', $clientRef)->sharedLock()->first(['id', 'total_amount']);
        if (!$order) {
            return null;
        }
        $items = DB::table('pos_order_items')->where('pos_order_id', $order->id)->orderBy('id')
            ->get(['id', 'product_id', 'product_variant_id', 'selected_addon_ids'])
            ->map(fn ($i) => [
                'pos_order_item_id' => (int) $i->id,
                'product_id' => (int) $i->product_id,
                'product_variant_id' => (int) $i->product_variant_id,
                'selected_addon_ids' => array_map('intval', json_decode($i->selected_addon_ids ?? '[]', true) ?: []),
            ])->values();
        return response()->json([
            'status' => true,
            'message' => __('order_placed_successfully'),
            'data' => [
                'pos_order_id' => (int) $order->id,
                'status' => 'completed',
                'total_amount' => round((float) $order->total_amount, 2),
                'items' => $items,
                'duplicate' => true,
            ]
        ]);
    }

    public function getProducts(Request $request)
    {
        try {
            $perPage = min(max((int) ($request->per_page ?? 9), 1), 100);
            $page = $request->page ?? 1;

            $productQuery = $this->posProductQuery();

            // Apply category filter if provided
            if ($request->category_id) {
                $productQuery->where('category_id', $request->category_id);
            }

            // Apply search filter if provided
            if ($request->search) {
                $search = $request->search;
                $productQuery->where(function ($query) use ($search) {
                    $query->where('products.barcode', $search)
                        ->orWhere('products.name', 'like', '%' . $search . '%')
                        ->orWhere('products.slug', 'like', '%' . $search . '%')
                        ->orWhere('products.tags', 'like', '%' . $search . '%');
                });
            }

            // Optional POS filters: stock = in | low | out (by the product's sellable variants), sort.
            $stock = $request->query('stock');
            if (in_array($stock, ['in', 'low', 'out'], true)) {
                $sellable = function ($q) {
                    $q->select(DB::raw(1))->from('product_variants as psv')->whereColumn('psv.product_id', 'products.id')
                        ->whereNull('psv.deleted_at')->where('psv.status', '!=', 0);
                };
                if ($stock === 'out') {
                    $productQuery->where('products.is_unlimited_stock', 0)->whereNotExists(function ($q) use ($sellable) {
                        $sellable($q);
                        $q->where('psv.stock', '>', 0);
                    });
                } else {
                    $productQuery->where(function ($q) use ($sellable, $stock) {
                        if ($stock === 'in') {
                            $q->where('products.is_unlimited_stock', 1);
                        }
                        $q->orWhereExists(function ($sub) use ($sellable, $stock) {
                            $sellable($sub);
                            $sub->where('psv.stock', '>', 0);
                            if ($stock === 'low') {
                                $sub->where('psv.stock', '<=', self::POS_LOW_STOCK);
                            }
                        });
                    });
                    if ($stock === 'low') {
                        $productQuery->where('products.is_unlimited_stock', 0);
                    }
                }
            }

            $totalProducts = $productQuery->count();
            $sort = $request->query('sort');
            if (in_array($sort, ['name_asc', 'name_desc'], true)) {
                $productQuery->orderBy('products.name', $sort === 'name_asc' ? 'ASC' : 'DESC');
            } elseif (in_array($sort, ['price_asc', 'price_desc'], true)) {
                $productQuery->orderBy(DB::raw('(SELECT MIN(IF(pv.discounted_price > 0, pv.discounted_price, pv.price)) FROM product_variants pv WHERE pv.product_id = products.id AND pv.deleted_at IS NULL)'), $sort === 'price_asc' ? 'ASC' : 'DESC');
            }
            $products = $productQuery->orderBy('id', 'DESC')
                ->paginate($perPage, ['*'], 'page', $page);

            // Transform products for POS display
            $transformedProducts = $products->map(fn ($product) => $this->posProduct($product));

            $response = [
                'status' => true,
                'data' => $transformedProducts,
                'meta' => [
                    'total' => $totalProducts,
                    'current_page' => $products->currentPage(),
                    'last_page' => $products->lastPage(),
                    'per_page' => $products->perPage(),
                    'from' => $products->firstItem() ?? 0,
                    'to' => $products->lastItem() ?? 0
                ]
            ];

            return response()->json($response);
        } catch (\Exception $e) {
            Log::error("Error fetching products: " . $e->getMessage());
            return response()->json([
                'status' => false,
                'message' => __('something_went_wrong_while_fetching_products'),
            ], 500);
        }
    }

    /** A product as the POS shows it (product list and barcode scan return the same shape). */
    private function posProduct(Product $product): array
    {
        $variant = $product->variants->isNotEmpty() ? $product->variants[0] : null;

        return [
            'id' => $product->id,
            'name' => $product->name,
            'description' => $product->description,
            'image_url' => $product->image_url,
            'is_unlimited_stock' => (bool)$product->is_unlimited_stock,
            'barcode' => (string) ($product->barcode ?? ''),
            'category_id' => $product->category_id,
            'is_new' => $product->created_at && $product->created_at->gt(now()->subDays(14)),
        ] + $this->posTaxInfo($product) + [
            // Only active add-on groups and options (the sale refuses inactive ones, PosMoney::addonError).
            'addon_groups' => $product->addonGroups->where('status', 1)->values()->map(function ($group) {
                return [
                    'id' => $group->id,
                    'name' => $group->name,
                    'selection_type' => $group->selection_type,
                    'is_required' => (bool) $group->is_required,
                    'min_select' => $group->min_select,
                    'max_select' => $group->max_select,
                    'options' => $group->options->where('status', 1)->values()->map(function ($option) {
                        // price = what the sale charges (PosMoney::addonPrice); original_price = the option's price.
                        return [
                            'id' => $option->id,
                            'name' => $option->name,
                            'price' => PosMoney::addonPrice($option),
                            'original_price' => (float) $option->price,
                        ];
                    }),
                ];
            }),
            'variants' => $product->variants->map(function ($variant) use ($product) {
                return [
                    'id' => $variant->id,
                    'measurement' => $variant->measurement,
                    'measurement_unit_name' => $variant->attributeValue ? $variant->attributeValue->short_code : '',
                    'price' => $variant->price,
                    'discounted_price' => $variant->discounted_price,
                    'stock' => $variant->stock,
                    'status' => $variant->status
                ];
            })
        ];
    }

    /** Product query for the signed-in seller's active products, with what the POS card needs. */
    private function posProductQuery()
    {
        return Product::select('products.*')
            ->where('products.seller_id', (int) $this->posSellerId())
            ->where('products.status', 1)
            ->with(['variants' => function ($query) {
                $query->with('attributeValue'); // all variants, sold out ones too
            }, 'addonGroups.options']);
    }

    /**
     * GET seller/pos/scan?code=... : the seller's active product whose barcode is exactly the scanned code (as the
     * POS product list shows it), so a barcode scanner can add it straight to the bill.
     */
    public function scan(Request $request)
    {
        $code = trim((string) $request->query('code', ''));
        if ($code === '' || mb_strlen($code) > 64) {
            return CommonHelper::responseError('product_not_found');
        }
        try {
            $product = $this->posProductQuery()->where('products.barcode', $code)->orderBy('products.id', 'DESC')->first();
            if (!$product) {
                return CommonHelper::responseError('product_not_found');
            }

            return CommonHelper::responseWithData($this->posProduct($product));
        } catch (\Exception $e) {
            Log::error('POS scan: ' . $e->getMessage());
            return CommonHelper::responseError('something_went_wrong_while_fetching_products');
        }
    }

    public function getSellerCategories()
    {
        try {
            $seller = PosContext::seller(auth()->user());

            if (!$seller) {
                return response()->json([
                    'status' => false,
                    'message' => __('seller_profile_not_found')
                ], 404);
            }

            // Seller::allowedCategoryIds(): 'all' = every active category of the module, 'selected' = list + sub-categories.
            // How many active products the store has per category (POS category chips).
            $counts = Product::where('seller_id', $seller->id)->where('status', 1)
                ->selectRaw('category_id, COUNT(*) as c')->groupBy('category_id')->pluck('c', 'category_id');
            $categories = Category::whereIn('id', $seller->allowedCategoryIds())
                ->where('status', 1)
                ->orderBy('name', 'ASC')
                ->get()
                ->map(function ($category) use ($counts) {
                    return [
                        'id' => $category->id,
                        'name' => $category->name,
                        'image' => CommonHelper::getImage($category->image),
                        'product_count' => (int) ($counts[$category->id] ?? 0),
                    ];
                });

            return response()->json([
                'status' => true,
                'data' => $categories
            ]);
        } catch (\Exception $e) {
            Log::error("Error fetching categories: " . $e->getMessage());
            return response()->json([
                'status' => false,
                'message' => __('something_went_wrong_while_fetching_categories'),
            ], 500);
        }
    }

    /**
     * POST seller/pos/update_order : change a bill. Lines are matched on items.*.pos_order_item_id (a line of this
     * bill); lines without one are new; lines not sent are removed (stock given back). Older clients that send no ids
     * at all are matched on product + variant, one line each. The bill keeps who sold it and its register session.
     * Refused when the bill has a return, when its register session is closed, and (seller users) when it is not
     * their own bill.
     */
    public function updateOrder(Request $request)
    {
        $validator = Validator::make($request->all(), $this->billRules() + [
            'order_id' => 'required|integer|exists:pos_orders,id',
            'items.*.pos_order_item_id' => 'nullable|integer',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'message' => __('validation_error'),
                'errors' => $validator->errors()
            ], 422);
        }

        $posSellerId = $this->posSellerId();
        if (!$posSellerId) {
            return response()->json(['status' => false, 'message' => __('pos_store_not_found')], 403);
        }
        $posRegisterId = $this->posOpenRegisterId($posSellerId);
        if (!$posRegisterId && PosContext::requiresOpenRegister(auth()->user(), $posSellerId)) {
            return response()->json(['status' => false, 'message' => __('pos_open_register_first')], 422);
        }
        $orderId = (int) $request->order_id;
        $refuse = function (string $message, int $code) {
            DB::rollBack();
            return response()->json(['status' => false, 'message' => $message], $code);
        };

        DB::beginTransaction();
        try {
            // The bill row is locked first: a return or another edit of it waits until this one is done.
            $order = DB::table('pos_orders')->where('id', $orderId)->lockForUpdate()->first();
            if (!$order) {
                return $refuse(__('order_not_found_3'), 404);
            }
            if ((int) $order->store_id !== (int) $posSellerId) {
                return $refuse(__('unauthorized_access_to_this_order'), 403);
            }
            // Seller users edit only their own bills; the seller edits any bill of the store.
            if (PosContext::isSellerUser(auth()->user()) && (int) ($order->admin_id ?? 0) !== $this->posAdminId()) {
                return $refuse(__('pos_bill_not_yours'), 403);
            }
            // A bill with a return cannot be edited any more (the returned lines and refunds are based on it).
            static $hasReturns = null;
            if (($hasReturns ??= \Illuminate\Support\Facades\Schema::hasTable('pos_returns')) && DB::table('pos_returns')->where('pos_order_id', $orderId)->exists()) {
                return $refuse(__('pos_order_has_returns'), 422);
            }
            // A closed register session is counted and final: its bills cannot change any more. Its row is locked
            // (before the stock, as in a sale), so the register cannot close while this edit is being saved.
            $billRegister = null;
            if (!empty($order->pos_register_id)) {
                $billRegister = DB::table('pos_registers')->where('id', $order->pos_register_id)->lockForUpdate()->first();
                if ($billRegister && $billRegister->closed_at !== null) {
                    return $refuse(__('pos_bill_register_closed'), 422);
                }
            }

            $existing = DB::table('pos_order_items')->where('pos_order_id', $orderId)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $items = array_values($request->items);

            // Which existing line each sent line changes (null = a new line).
            $matched = [];
            $used = [];
            $withIds = collect($items)->contains(fn ($i) => !empty($i['pos_order_item_id']));
            foreach ($items as $index => $item) {
                $lineId = null;
                if ($withIds) {
                    if (!empty($item['pos_order_item_id'])) {
                        $lineId = (int) $item['pos_order_item_id'];
                        if (!$existing->has($lineId) || isset($used[$lineId])) {
                            return $refuse(__('pos_order_item_not_in_bill'), 422);
                        }
                    }
                } else {
                    // Older clients: the first unused line of the same product + variant.
                    $found = $existing->first(fn ($e) => !isset($used[$e->id]) && (int) $e->product_id === (int) $item['product_id']
                        && (int) $e->product_variant_id === (int) $item['product_variant_id']);
                    $lineId = $found ? (int) $found->id : null;
                }
                if ($lineId) {
                    $used[$lineId] = true;
                }
                $matched[$index] = $lineId;
            }

            // Lines sent back unchanged (same id, variant and add-ons; the quantity may differ) keep their saved prices
            // and tax rate, so a price change since the sale does not re-price them.
            $saved = [];
            foreach ($items as $index => $item) {
                $row = ($withIds && $matched[$index]) ? $existing->get($matched[$index]) : null;
                if (!$row || (int) $row->product_id !== (int) $item['product_id'] || (int) $row->product_variant_id !== (int) $item['product_variant_id']) {
                    continue;
                }
                $sent = array_values(array_unique(array_map('intval', (array) ($item['selected_addon_ids'] ?? []))));
                $had = array_values(array_unique(array_map('intval', json_decode((string) ($row->selected_addon_ids ?? ''), true) ?: [])));
                sort($sent);
                sort($had);
                if ($sent === $had) {
                    $saved[$index] = $row;
                }
            }

            // Quantity on the bill before the edit, per variant: only the difference is checked and moved in stock.
            $oldQty = [];
            foreach ($existing as $line) {
                if ($line->product_variant_id) {
                    $oldQty[(int) $line->product_variant_id] = ($oldQty[(int) $line->product_variant_id] ?? 0) + (int) $line->quantity;
                }
            }
            $stock = PosStock::lock(array_merge(array_keys($oldQty), array_column($items, 'product_variant_id')));
            [$error, $quote] = $this->posQuote($items, $request, $stock, $posSellerId, $oldQty, $saved);
            if ($error) {
                DB::rollBack();
                return $error;
            }
            // Cash given back by lowering a cash bill (or moving it off cash) leaves the bill's register drawer: never
            // more than the drawer holds (the register row is locked above).
            $cashBack = round(($order->payment_method === 'cash' ? (float) $order->total_amount : 0.0)
                - ($request->payment_method === 'cash' ? $quote['total'] : 0.0), 2);
            if ($cashBack > 0 && $billRegister) {
                $inDrawer = round(\App\Services\PosRegisterService::expectedCash($billRegister), 2);
                if ($cashBack > $inDrawer + 0.001) {
                    DB::rollBack();
                    $currency = \App\Models\Setting::get_value('currency') ?: '';
                    return response()->json([
                        'status' => false,
                        'message' => __('pos_edit_exceeds_drawer', ['amount' => $currency . number_format(max(0, $inDrawer), 2)]),
                        'data' => ['in_drawer' => max(0, $inDrawer), 'cash_difference' => $cashBack],
                    ], 422);
                }
            }
            $updatedVariants = $stock->apply($quote['changes']);

            $removed = $existing->keys()->diff(array_keys($used))->all();
            if ($removed) {
                DB::table('pos_order_items')->whereIn('id', $removed)->delete();
            }
            $itemIds = [];
            foreach ($quote['lines'] as $index => $line) {
                if ($matched[$index]) {
                    DB::table('pos_order_items')->where('id', $matched[$index])->update($this->posItemRow($line));
                    $itemIds[] = $matched[$index];
                } else {
                    $itemIds[] = DB::table('pos_order_items')->insertGetId($this->posItemRow($line) + [
                        'pos_order_id' => $orderId,
                        'created_at' => now(),
                    ]);
                }
            }

            // Bill money, payment and customer. Who sold it and its register session stay as they are.
            $updateData = [
                'total_amount' => $quote['total'],
                'discount_amount' => round(max(0, (float) $request->discount_amount), 2),
                'discount_percentage' => round(max(0, (float) $request->discount_percentage), 2),
                'payment_method' => $request->payment_method,
                'updated_at' => now()
            ] + ($this->posTaxReady() ? ['tax_amount' => $quote['tax_total']] : []) + $this->posBusinessColumns($request);

            // Update user information if provided
            if ($request->has('user_id') && $request->has('user_type')) {
                if ($request->user_type === 'pos') {
                    $updateData['pos_user_id'] = $request->user_id;
                    $updateData['user_id'] = null;
                } else {
                    $updateData['user_id'] = $request->user_id;
                    $updateData['pos_user_id'] = null;
                }
            } else if ($request->has('user_id') === false && $request->has('user_type') === false) {
                // If no user is selected (cash sale), clear both user fields
                $updateData['user_id'] = null;
                $updateData['pos_user_id'] = null;
            }

            DB::table('pos_orders')->where('id', $orderId)->update($updateData);

            DB::table('pos_additional_charges')->where('pos_order_id', $orderId)->delete();
            $this->posSaveCharges($orderId, $request);

            try {
                CommonHelper::sendLowStockNotification($updatedVariants);
            } catch (\Exception $e) {
                Log::channel('low_stock_mail')->info("Low stock notification error: " . $e->getMessage());
            }

            DB::commit();

            return response()->json([
                'status' => true,
                'message' => __('order_updated_successfully_2'),
                'data' => [
                    'pos_order_id' => $orderId,
                    'total_amount' => $quote['total'],
                    'items' => $this->posItemsOut($quote['lines'], $itemIds),
                ]
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Error updating order: " . $e->getMessage());
            Log::error($e->getTraceAsString());
            return response()->json([
                'status' => false,
                'message' => __('something_went_wrong_please_try_again'),
            ], 500);
        }
    }

    /**
     * Short-lived signed link to a POS invoice. The invoice page opens in an iframe / print window
     * that cannot send the API token, so access is granted by a signed URL instead: admins get any
     * order, a seller only orders of their own store. GET api/pos/invoice_link/{id}
     */
    public function invoiceLink($id)
    {
        $user = auth()->user();
        $order = DB::table('pos_orders')->where('id', (int) $id)->first(['id', 'store_id']);
        if (!$order) {
            return CommonHelper::responseError('pos_order_not_found');
        }
        $roleId = (int) ($user->role_id ?? 0);
        if ($roleId === \App\Models\Role::$roleDeliveryBoy) {
            return CommonHelper::responseError('unauthorized_access_2');
        }
        if ($roleId === \App\Models\Role::$roleSeller && (int) optional($user->seller)->id !== (int) $order->store_id) {
            return CommonHelper::responseError('unauthorized_access_2');
        }
        // The POS invoice page has no panel headers: the document language travels in the signed link.
        $url = \Illuminate\Support\Facades\URL::temporarySignedRoute('pos.invoice', now()->addMinutes(10), array_filter(['id' => $order->id, 'a' => (int) ($user->id ?? 0), 'lang' => \App\Helpers\CommonHelper::documentLocale()]));
        return CommonHelper::responseWithData(['url' => $url]);
    }

    public function showInvoice($id)
    {
        // Document language from the signed link (set by invoice_link / thermal print): RTL languages mirror the page.
        $lang = strtolower((string) request()->query('lang', ''));
        if ($lang !== '' && preg_match('/^[a-z]{2,3}([_-][a-z]{2,4})?$/', $lang) && is_file(resource_path('lang/' . $lang . '.json'))) {
            \Illuminate\Support\Facades\App::setLocale($lang);
        }
        try {

            // Get the order
            $order = DB::table('pos_orders')
                ->select('pos_orders.*')
                ->where('pos_orders.id', $id)
                ->first();

            if (!$order) {
                Log::error("POS Order not found for ID: " . $id);
                return response(e(__('pos_order_not_found')), 404);
            }

            // The login that made the link (`a`, part of the signature) must still be an active login that may see this
            // order: a disabled or deleted login, or one of another store, makes the link useless at once.
            $issuer = \App\Models\Admin::find((int) request()->query('a'));
            $issuerIsPlatformAdmin = $issuer && (int) $issuer->role_id !== \App\Models\Role::$roleSeller
                && !PosContext::isSellerUser($issuer) && (int) $issuer->role_id !== \App\Models\Role::$roleDeliveryBoy;
            if (!$issuer || (int) $issuer->status !== 1
                || (PosContext::isSellerUser($issuer) && \App\Support\SellerUserAccess::blockReason($issuer) !== null)
                || (!$issuerIsPlatformAdmin && (int) PosContext::sellerId($issuer) !== (int) $order->store_id)) {
                return response(e(__('pos_order_not_found')), 404);
            }

            // Get order items
            $order_items = DB::table('pos_order_items')
                ->select(
                    'pos_order_items.*',
                    'products.name as product_name'
                )
                ->leftJoin('products', 'pos_order_items.product_id', '=', 'products.id')
                ->where('pos_order_items.pos_order_id', $id)
                ->get();

            // Variant names of all lines in one query
            $variantNames = SellerPosOperationsController::variantNames($order_items->pluck('product_variant_id')->all());
            foreach ($order_items as $item) {
                $item->variant_name = (string) ($variantNames[$item->product_variant_id] ?? '');
            }

            // Resolve selected addon names for display - one batched query for the whole
            // invoice, matching CommonHelper::getOrderDetails' approach for the regular invoice.
            $allAddonOptionIds = collect($order_items)
                ->flatMap(fn($item) => json_decode($item->selected_addon_ids ?? '[]', true) ?: [])
                ->unique()
                ->values();
            $addonOptionsById = $allAddonOptionIds->isEmpty()
                ? collect()
                : \App\Models\AddonOption::whereIn('id', $allAddonOptionIds)->select('id', 'name')->get()->keyBy('id');

            foreach ($order_items as $item) {
                $addonIds = json_decode($item->selected_addon_ids ?? '[]', true) ?: [];
                $item->addon_names = collect($addonIds)
                    ->map(fn($id) => optional($addonOptionsById->get($id))->name)
                    ->filter()
                    ->values()
                    ->all();
            }

            // Get user details
            if ($order->user_id) {
                $user = DB::table('users')->select('id', 'name', 'email', 'mobile')->where('id', $order->user_id)->first();
                if ($user) {
                    $order->user_name = $user->name;
                    $order->user_email = $user->email;
                    $order->mobile = $user->mobile;
                }
            } elseif ($order->pos_user_id) {
                $posUser = DB::table('pos_users')->select('id', 'name', 'phone')->where('id', $order->pos_user_id)->first();
                if ($posUser) {
                    $order->user_name = $posUser->name;
                    $order->mobile = $posUser->phone;
                }
            } else {
                // If no user or POS user is associated, set as Cash Sale
                $order->user_name = "Cash Sale";
            }

            // The link is a bearer URL: the customer's mobile and email are masked, not printed in full.
            if (!empty($order->mobile)) {
                $digits = preg_replace('/\D/', '', (string) $order->mobile);
                $order->mobile = strlen($digits) > 4 ? str_repeat('*', strlen($digits) - 4) . substr($digits, -4) : $order->mobile;
            }
            if (!empty($order->user_email)) {
                $parts = explode('@', (string) $order->user_email, 2);
                $order->user_email = isset($parts[1]) ? mb_substr($parts[0], 0, 1) . '***@' . $parts[1] : '******';
            }

            // Get seller details - using direct DB query to avoid relationship issues
            try {
                $seller = DB::table('sellers')->where('id', $order->store_id)->first();
                if ($seller) {
                    $order->store_name = $seller->name;
                    $order->seller_name = $seller->name;
                    $order->seller_email = $seller->email;
                    $order->seller_mobile = $seller->mobile;
                }
            } catch (\Exception $e) {
                Log::warning("Error getting seller details: " . $e->getMessage());
                // Continue without seller details
            }

            // Get additional charges
            $additional_charges = DB::table('pos_additional_charges')
                ->where('pos_order_id', $id)
                ->get();

            // Check if view exists
            if (!view()->exists('pos_invoice')) {
                return response(e(__('invoice_template_not_found')), 404);
            }


            // Look and lines follow the seller's POS invoice settings (Invoice & Receipt settings, POS Invoice tab).
            $sellerId = (int) $order->store_id;
            $cfg = \App\Services\InvoiceSettingsService::posConfigForSeller($sellerId);
            return response(\App\Services\InvoiceSettingsService::posInvoiceHtml(compact('order', 'order_items', 'additional_charges'), $cfg, $sellerId));
        } catch (\Exception $e) {
            Log::error("Error showing POS invoice: " . $e->getMessage());
            return response(e(__('error_generating_invoice')), 500);
        }
    }

    public function getSellerStoreName()
    {
        try {
            // The seller of this login (a seller user: its employer's store)
            $seller = DB::table('sellers')
                ->where('id', (int) $this->posSellerId())
                ->select('name as store_name')
                ->first();

            if (!$seller) {
                return response()->json([
                    'status' => false,
                    'message' => __('seller_not_found_for_this_user')
                ], 404);
            }

            return response()->json([
                'status' => true,
                'data' => [
                    'store_name' => $seller->store_name
                ]
            ]);
        } catch (\Exception $e) {
            Log::error('Error fetching store name: ' . $e->getMessage());
            return response()->json([
                'status' => false,
                'message' => __('something_went_wrong')
            ], 500);
        }
    }

    /** Tax rate of a product for the POS screen (store default region). */
    private function posTaxInfo(Product $product): array
    {
        // Before migration step 31 the sale cannot store tax: the screen adds none either.
        if (!$this->posTaxReady()) {
            return ['tax_percentage' => 0.0, 'tax_title' => '', 'tax_included' => false];
        }
        $rate = TaxService::rateFor((int) $product->tax_id, (int) $product->seller_id, false);
        $pct = (float) $rate['total'];
        return [
            'tax_percentage' => $pct,
            'tax_title' => $pct > 0 ? TaxService::titleOf($rate['components']) : '',
            'tax_included' => (int) $product->tax_included_in_price === 1,
        ];
    }

    /**
     * Store (seller id) this login's POS works for: a seller login => its own seller id (as before);
     * a seller user => its employer (seller users, role and seller active). Null for anyone else.
     */
    private function posSellerId(): ?int
    {
        return PosContext::sellerId(auth()->user());
    }

    /** The login (admins.id) using the POS: the seller itself or a seller user. */
    private function posAdminId(): int
    {
        return (int) auth()->id();
    }

    /** This login's open cash register session in the store, or null (none open / step 30 not run yet). */
    private function posOpenRegisterId(int $sellerId): ?int
    {
        if (!$this->posOrdersTrackLogin()) {
            return null;
        }
        $register = SellerPosOperationsController::openRegister($sellerId, $this->posAdminId());
        return $register ? (int) $register->id : null;
    }

    /** Cached posTaxReady() answer (once per request / worker). */
    private static ?bool $taxReady = null;

    /** True once migration step 31 added the tax columns of POS bills. */
    private function posTaxReady(): bool
    {
        return self::$taxReady ??= \Illuminate\Support\Facades\Schema::hasColumn('pos_orders', 'tax_amount')
            && \Illuminate\Support\Facades\Schema::hasColumns('pos_order_items', ['tax_title', 'tax_percentage', 'tax_amount', 'tax_included']);
    }

    /** True once migration step 32 added pos_orders.client_ref. */
    private function posHasClientRef(): bool
    {
        static $ready = null;
        return $ready ??= \Illuminate\Support\Facades\Schema::hasColumn('pos_orders', 'client_ref');
    }

    /** True once migration step 30 added pos_orders.admin_id / pos_register_id and the pos_registers table. */
    private function posOrdersTrackLogin(): bool
    {
        static $ready = null;
        if ($ready === null) {
            $ready = \Illuminate\Support\Facades\Schema::hasTable('pos_registers')
                && \Illuminate\Support\Facades\Schema::hasColumns('pos_orders', ['admin_id', 'pos_register_id']);
        }
        return $ready;
    }
}
