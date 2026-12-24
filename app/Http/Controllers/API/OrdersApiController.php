<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Services\LanguageService;
use App\Jobs\ProcessReferralBonusAfterReturnPeriod;
use App\Jobs\SendEmailJob;
use App\Models\DeliveryBoy;
use App\Models\FundTransfer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatus;
use App\Models\OrderStatusList;
use App\Models\Role;
use App\Models\Seller;
use App\Models\Setting;
use App\Models\Transaction;
use App\Models\User;
use App\Models\DeliveryBoyTransaction;
use App\Models\ProductVariant;
use App\Models\PromoCode;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

class OrdersApiController extends Controller
{
    public function getOrders(Request $request)
    {
        $limit = min(max((int) $request->input('per_page', 10), 1), 1000); // clamped: a caller cannot ask for every row
        $offset = (($request->input('page', 0)) - 1) * $limit;
        $search = $request->input('search', '');

        // Seller logins only ever list their own orders.
        if ((int) auth()->user()->role_id === Role::$roleSeller) {
            $request->merge(['seller' => (int) optional(auth()->user()->seller)->id]);
        }

        $sellers = $this->getSellersWithTranslations();

        $sellerId = (isset($request->seller) && $request->seller != '') ? (int) $request->seller : null;

        $sellerNameSubquery = $sellerId
            ? DB::raw("(SELECT s.name FROM sellers s INNER JOIN order_items oi ON s.id = oi.seller_id WHERE oi.order_id = orders.id AND oi.seller_id = {$sellerId} LIMIT 1) as seller_name")
            : DB::raw('(SELECT s.name FROM sellers s INNER JOIN order_items oi ON s.id = oi.seller_id WHERE oi.order_id = orders.id LIMIT 1) as seller_name');

        $sellerIdSubquery = $sellerId
            ? DB::raw("(SELECT s.id FROM sellers s INNER JOIN order_items oi ON s.id = oi.seller_id WHERE oi.order_id = orders.id AND oi.seller_id = {$sellerId} LIMIT 1) as seller_id")
            : DB::raw('(SELECT s.id FROM sellers s INNER JOIN order_items oi ON s.id = oi.seller_id WHERE oi.order_id = orders.id LIMIT 1) as seller_id');

        $ordersQuery = Order::select(
            'orders.id',
            'orders.mobile',
            'orders.total',
            'orders.delivery_charge',
            'orders.wallet_balance',
            'orders.final_total',
            'orders.remaining_final',
            'orders.promo_code',
            'orders.promo_discount',
            'orders.payment_method',
            'orders.delivery_time',
            'orders.additional_charges',
            'orders.active_status',
            'orders.slot_type',
            'orders.order_type',
            'orders.created_at',
            'orders.business_legal_name',
            'orders.business_tax_id',
            'orders.delivery_boy_id',
            'users.name as user_name',
            DB::raw('(SELECT db.name FROM delivery_boys db WHERE db.id = orders.delivery_boy_id LIMIT 1) as delivery_boy_name'),
            $sellerNameSubquery,
            $sellerIdSubquery,
            DB::raw('(SELECT COUNT(*) FROM order_items WHERE order_items.order_id = orders.id) as total_items')
        )
            ->leftJoin('users', 'orders.user_id', '=', 'users.id')
            ->where('orders.order_type', 'doorstep');

        // Only parse dates when actually provided
        if (isset($request->startDate) && $request->startDate != "" && isset($request->endDate) && $request->endDate != "") {
            $startDate = Carbon::parse($request->startDate)->startOfDay();
            $endDate = Carbon::parse($request->endDate)->endOfDay();

            // Use whereExists for better performance than join
            $ordersQuery = $ordersQuery->whereExists(function ($query) use ($startDate, $endDate) {
                $query->select(DB::raw(1))
                    ->from('order_items')
                    ->whereColumn('order_items.order_id', 'orders.id')
                    ->whereBetween('order_items.created_at', [$startDate, $endDate]);
            });
        }

        if (isset($request->startDeliveryDate) && $request->startDeliveryDate != "" && isset($request->endDeliveryDate) && $request->endDeliveryDate != "") {
            // Convert start and end dates from request to Y-m-d format
            $startDeliveryDate = date('Y-m-d', strtotime($request->startDeliveryDate));
            $endDeliveryDate = date('Y-m-d', strtotime($request->endDeliveryDate));

            // Use whereRaw for delivery_time filtering
            $ordersQuery = $ordersQuery->where(function ($query) use ($startDeliveryDate, $endDeliveryDate) {
                $query->whereRaw("STR_TO_DATE(SUBSTRING_INDEX(orders.delivery_time, ' ', 1), '%d-%m-%Y') BETWEEN ? AND ?", [$startDeliveryDate, $endDeliveryDate]);
            });
        }

        if (isset($request->seller) && $request->seller != "") {
            // Use whereExists for seller filter to avoid join issues
            $ordersQuery = $ordersQuery->whereExists(function ($query) use ($request) {
                $query->select(DB::raw(1))
                    ->from('order_items')
                    ->whereColumn('order_items.order_id', 'orders.id')
                    ->where('order_items.seller_id', $request->seller);
            });
        }

        if (isset($request->status) && $request->status != "") {
            $ordersQuery = $ordersQuery->where('orders.active_status', $request->status);
        }

        // Panel list tabs (optional): stage=ongoing hides finished orders, stage=completed shows only them
        // (Delivered, Cancelled, Returned, Picked up - OrderStatusList::finalStatuses()). Admin endpoint only.
        $stage = (string) $request->input('stage', '');
        if ($stage === 'ongoing') {
            $ordersQuery = $ordersQuery->whereNotIn('orders.active_status', OrderStatusList::finalStatuses());
        } elseif ($stage === 'completed') {
            $ordersQuery = $ordersQuery->whereIn('orders.active_status', OrderStatusList::finalStatuses());
        }

        // Admin list filters (optional, additive): delivery_boy_id (a rider's id, or 'none' = no rider assigned yet),
        // payment_method (exact, e.g. COD) and zone_id (a city: orders delivered to an address in it).
        $deliveryBoyFilter = (string) $request->input('delivery_boy_id', '');
        if ($deliveryBoyFilter === 'none') {
            $ordersQuery = $ordersQuery->where(fn ($q) => $q->whereNull('orders.delivery_boy_id')->orWhere('orders.delivery_boy_id', 0));
        } elseif ($deliveryBoyFilter !== '' && ctype_digit($deliveryBoyFilter)) {
            $ordersQuery = $ordersQuery->where('orders.delivery_boy_id', (int) $deliveryBoyFilter);
        }
        $paymentMethodFilter = trim((string) $request->input('payment_method', ''));
        if ($paymentMethodFilter !== '') {
            $ordersQuery = $ordersQuery->where('orders.payment_method', $paymentMethodFilter);
        }
        $zoneFilter = (int) $request->input('zone_id', 0);
        if ($zoneFilter > 0) {
            $ordersQuery = $ordersQuery->whereExists(fn ($q) => $q->select(DB::raw(1))->from('user_addresses as fz')
                ->whereColumn('fz.id', 'orders.address_id')->where('fz.city_id', $zoneFilter));
        }

        if ($search) {
            // Optimize search with better query structure
            // %, _ and backslash in the search term are literal characters, not LIKE wildcards (ADMIN-38).
            $like = "%" . CommonHelper::escapeLike($search) . "%";
            $ordersQuery = $ordersQuery->where(function ($query) use ($like) {
                $query->where('orders.payment_method', 'like', $like)
                    ->orWhere('orders.id', 'like', $like)
                    ->when(CommonHelper::sellerMaySeeCustomerDetails(), fn ($q) => $q->orWhere('orders.mobile', 'like', $like))
                    ->orWhere('orders.delivery_charge', 'like', $like)
                    ->orWhere('orders.wallet_balance', 'like', $like)
                    ->orWhere('orders.remaining_final', 'like', $like)
                    ->orWhere('orders.total', 'like', $like)
                    ->orWhere('orders.delivery_time', 'like', $like)
                    ->when(CommonHelper::sellerMaySeeCustomerDetails(), fn ($q) => $q->orWhereExists(function ($subQuery) use ($like) {
                        $subQuery->select(DB::raw(1))
                            ->from('users')
                            ->whereColumn('users.id', 'orders.user_id')
                            ->where('users.name', 'like', $like);
                    }))
                    ->orWhereExists(function ($subQuery) use ($like) {
                        $subQuery->select(DB::raw(1))
                            ->from('order_items')
                            ->leftJoin('sellers', 'order_items.seller_id', '=', 'sellers.id')
                            ->whereColumn('order_items.order_id', 'orders.id')
                            ->where('sellers.name', 'like', $like);
                    })
                    ->orWhereExists(function ($subQuery) use ($like) {
                        $subQuery->select(DB::raw(1))
                            ->from('order_items')
                            ->whereColumn('order_items.order_id', 'orders.id')
                            ->where('order_items.active_status', 'like', $like);
                    });
            });
        }

        // Get total count using a separate optimized query (without groupBy)
        $orders_total = (clone $ordersQuery)->count();

        // Payment methods for the list's filter (doorstep orders, every page): additive field.
        $paymentMethods = Order::where('order_type', 'doorstep')->whereNotNull('payment_method')->where('payment_method', '!=', '')
            ->distinct()->orderBy('payment_method')->pluck('payment_method')->values();

        // Apply ordering and pagination. Optional sort_by = date | total, sort_dir = asc | desc (default: newest first).
        $sortDir = strtolower((string) $request->input('sort_dir', 'desc')) === 'asc' ? 'ASC' : 'DESC';
        $sortBy = (string) $request->input('sort_by', '');
        if ($sortBy === 'total') {
            $ordersQuery = $ordersQuery->orderByRaw('COALESCE(orders.remaining_final, orders.final_total) ' . $sortDir);
        } elseif ($sortBy === 'date') {
            $ordersQuery = $ordersQuery->orderBy('orders.created_at', $sortDir);
        }
        $orders = $ordersQuery->orderBy('orders.id', $sortBy === 'date' ? $sortDir : 'DESC')
            ->skip($offset)
            ->take($limit)
            ->get();

        // An order can hold items of several sellers (One Seller Cart off): list every one of them. With a seller
        // filter (always set for a seller login) only that seller is listed.
        $orderSellers = DB::table('order_items')
            ->join('sellers', 'order_items.seller_id', '=', 'sellers.id')
            ->whereIn('order_items.order_id', $orders->pluck('id'))
            ->when($sellerId, fn ($q) => $q->where('order_items.seller_id', $sellerId))
            ->select('order_items.order_id', 'sellers.id', 'sellers.name')
            ->distinct()
            ->orderBy('sellers.id')
            ->get()
            ->groupBy('order_id');

        // Process additional_charges more efficiently
        $orders->transform(function ($order) use ($orderSellers) {
            $order->order_sellers = $orderSellers->get($order->id, collect())
                ->map(fn ($s) => ['id' => $s->id, 'name' => $s->name])->values();
            // What the customer pays, as on the order page (Billing Summary): remaining_final follows cancels and
            // returns, older orders only have final_total (total + delivery - promo - wallet, set when placed).
            $remaining = $order->remaining_final ?? null;
            $order->payable_total = round((float) (($remaining === null || $remaining === '') ? $order->final_total : $remaining), 2);
            $order->order_status_name = OrderStatusList::getTranslatedName((int) $order->active_status);
            $is_refundable = intval(Setting::get_value('is_delivery_charge_refundable') ?? 0);
            $order->is_delivery_charge_refundable = $is_refundable;
            $order->is_delivery_charges_refundable = $is_refundable;
            if (!empty($order->additional_charges)) {
                if (is_string($order->additional_charges)) {
                    $decoded = json_decode($order->additional_charges, true);
                    $order->additional_charges = (is_array($decoded)) ? $decoded : [];
                } else {
                    $order->additional_charges = [];
                }
            } else {
                $order->additional_charges = [];
            }
            if (!CommonHelper::sellerMaySeeCustomerDetails()) {
                CommonHelper::maskCustomerDetails($order); // seller without the "customer details" switch
                $order->business_legal_name = null;
                $order->business_tax_id = null;
            }
            return $order;
        });

        $item_limit = $request->input('item_per_page', 10);
        $item_offset = (($request->input('item_page', 0)) - 1) * $item_limit;
        $data = array(
            "sellers" => $sellers,
            "orders" => $orders,
            "orders_total" => $orders_total,
            "payment_methods" => $paymentMethods
        );
        return CommonHelper::responseWithData($data);
    }

    public function getSelfPickupOrders(Request $request)
    {
        $limit = min(max((int) $request->input('per_page', 10), 1), 1000); // clamped: a caller cannot ask for every row
        $offset = (($request->input('page', 0)) - 1) * $limit;
        $search = $request->input('search', '');

        // Seller logins only ever list their own orders.
        if ((int) auth()->user()->role_id === Role::$roleSeller) {
            $request->merge(['seller' => (int) optional(auth()->user()->seller)->id]);
        }

        $sellers = $this->getSellersWithTranslations();

        $ordersQuery = Order::select(
            'orders.id',
            'orders.mobile',
            'orders.total',
            'orders.delivery_charge',
            'orders.wallet_balance',
            'orders.final_total',
            'orders.remaining_final',
            'orders.promo_code',
            'orders.promo_discount',
            'orders.payment_method',
            'orders.delivery_time',
            'orders.additional_charges',
            'orders.active_status',
            'orders.slot_type',
            'orders.created_at',
            'users.name as user_name',
            'users.email',
            DB::raw('(SELECT s.name FROM sellers s INNER JOIN order_items oi ON s.id = oi.seller_id WHERE oi.order_id = orders.id LIMIT 1) as seller_name'),
            DB::raw('(SELECT s.id FROM sellers s INNER JOIN order_items oi ON s.id = oi.seller_id WHERE oi.order_id = orders.id LIMIT 1) as seller_id'),
            DB::raw('(SELECT COUNT(*) FROM order_items WHERE order_items.order_id = orders.id) as total_items')
        )
            ->leftJoin('users', 'orders.user_id', '=', 'users.id')
            ->where('orders.order_type', 'selfpickup');

        // Only parse dates when actually provided
        if (isset($request->startDate) && $request->startDate != "" && isset($request->endDate) && $request->endDate != "") {
            $startDate = Carbon::parse($request->startDate)->startOfDay();
            $endDate = Carbon::parse($request->endDate)->endOfDay();

            // Use whereExists for better performance than join
            $ordersQuery = $ordersQuery->whereExists(function ($query) use ($startDate, $endDate) {
                $query->select(DB::raw(1))
                    ->from('order_items')
                    ->whereColumn('order_items.order_id', 'orders.id')
                    ->whereBetween('order_items.created_at', [$startDate, $endDate]);
            });
        }

        if (isset($request->startDeliveryDate) && $request->startDeliveryDate != "" && isset($request->endDeliveryDate) && $request->endDeliveryDate != "") {
            // Convert start and end dates from request to Y-m-d format
            $startDeliveryDate = date('Y-m-d', strtotime($request->startDeliveryDate));
            $endDeliveryDate = date('Y-m-d', strtotime($request->endDeliveryDate));

            // Use whereRaw for delivery_time filtering
            $ordersQuery = $ordersQuery->where(function ($query) use ($startDeliveryDate, $endDeliveryDate) {
                $query->whereRaw("STR_TO_DATE(SUBSTRING_INDEX(orders.delivery_time, ' ', 1), '%d-%m-%Y') BETWEEN ? AND ?", [$startDeliveryDate, $endDeliveryDate]);
            });
        }

        if (isset($request->seller) && $request->seller != "") {
            // Use whereExists for seller filter to avoid join issues
            $ordersQuery = $ordersQuery->whereExists(function ($query) use ($request) {
                $query->select(DB::raw(1))
                    ->from('order_items')
                    ->whereColumn('order_items.order_id', 'orders.id')
                    ->where('order_items.seller_id', $request->seller);
            });
        }

        if (isset($request->status) && $request->status != "") {
            $ordersQuery = $ordersQuery->where('orders.active_status', $request->status);
        }

        // Panel list tabs (optional): stage=ongoing hides finished orders, stage=completed shows only them
        // (Delivered, Cancelled, Returned, Picked up - OrderStatusList::finalStatuses()). Admin endpoint only.
        $stage = (string) $request->input('stage', '');
        if ($stage === 'ongoing') {
            $ordersQuery = $ordersQuery->whereNotIn('orders.active_status', OrderStatusList::finalStatuses());
        } elseif ($stage === 'completed') {
            $ordersQuery = $ordersQuery->whereIn('orders.active_status', OrderStatusList::finalStatuses());
        }

        if ($search) {
            // Optimize search with better query structure
            // %, _ and backslash in the search term are literal characters, not LIKE wildcards (ADMIN-38).
            $like = "%" . CommonHelper::escapeLike($search) . "%";
            $ordersQuery = $ordersQuery->where(function ($query) use ($like) {
                $query->where('orders.payment_method', 'like', $like)
                    ->orWhere('orders.id', 'like', $like)
                    ->when(CommonHelper::sellerMaySeeCustomerDetails(), fn ($q) => $q->orWhere('orders.mobile', 'like', $like))
                    ->orWhere('orders.delivery_charge', 'like', $like)
                    ->orWhere('orders.wallet_balance', 'like', $like)
                    ->orWhere('orders.remaining_final', 'like', $like)
                    ->orWhere('orders.total', 'like', $like)
                    ->orWhere('orders.delivery_time', 'like', $like)
                    ->when(CommonHelper::sellerMaySeeCustomerDetails(), fn ($q) => $q->orWhereExists(function ($subQuery) use ($like) {
                        $subQuery->select(DB::raw(1))
                            ->from('users')
                            ->whereColumn('users.id', 'orders.user_id')
                            ->where('users.name', 'like', $like);
                    }))
                    ->orWhereExists(function ($subQuery) use ($like) {
                        $subQuery->select(DB::raw(1))
                            ->from('order_items')
                            ->leftJoin('sellers', 'order_items.seller_id', '=', 'sellers.id')
                            ->whereColumn('order_items.order_id', 'orders.id')
                            ->where('sellers.name', 'like', $like);
                    })
                    ->orWhereExists(function ($subQuery) use ($like) {
                        $subQuery->select(DB::raw(1))
                            ->from('order_items')
                            ->whereColumn('order_items.order_id', 'orders.id')
                            ->where('order_items.active_status', 'like', $like);
                    });
            });
        }

        // Get total count using a separate optimized query (without groupBy)
        $orders_total = (clone $ordersQuery)->count();

        // Apply ordering and pagination
        $orders = $ordersQuery->orderBy('orders.id', 'DESC')
            ->skip($offset)
            ->take($limit)
            ->get();

        // Process additional_charges more efficiently
        $orders->transform(function ($order) {
            // What the customer pays, as on the order page (Billing Summary): remaining_final follows cancels and
            // returns, older orders only have final_total (total + delivery - promo - wallet, set when placed).
            $remaining = $order->remaining_final ?? null;
            $order->payable_total = round((float) (($remaining === null || $remaining === '') ? $order->final_total : $remaining), 2);
            $order->order_status_name = OrderStatusList::getTranslatedName((int) $order->active_status);
            $is_refundable = intval(Setting::get_value('is_delivery_charge_refundable') ?? 0);
            $order->is_delivery_charge_refundable = $is_refundable;
            $order->is_delivery_charges_refundable = $is_refundable;
            if (!empty($order->additional_charges)) {
                if (is_string($order->additional_charges)) {
                    $decoded = json_decode($order->additional_charges, true);
                    $order->additional_charges = (is_array($decoded)) ? $decoded : [];
                } else {
                    $order->additional_charges = [];
                }
            } else {
                $order->additional_charges = [];
            }
            if (!CommonHelper::sellerMaySeeCustomerDetails()) {
                CommonHelper::maskCustomerDetails($order); // seller without the "customer details" switch
                $order->business_legal_name = null;
                $order->business_tax_id = null;
            }
            return $order;
        });

        $item_limit = $request->input('item_per_page', 10);
        $item_offset = (($request->input('item_page', 0)) - 1) * $item_limit;
        // Order count per status across all self-pickup orders (page filters not applied), for the status cards.
        $countQuery = Order::where('order_type', 'selfpickup');
        // A seller's cards count only the orders that hold one of its own items (all sellers' orders were counted before).
        if ((int) auth()->user()->role_id === Role::$roleSeller || auth()->user()->isSellerUser()) {
            $ownSellerId = (int) optional(auth()->user()->seller)->id; // a staff login: its employer
            $countQuery->whereExists(function ($q) use ($ownSellerId) {
                $q->select(DB::raw(1))->from('order_items')
                    ->whereColumn('order_items.order_id', 'orders.id')
                    ->where('order_items.seller_id', $ownSellerId);
            });
        }
        $status_counts = $countQuery
            ->select('active_status', DB::raw('COUNT(*) as total'))
            ->groupBy('active_status')
            ->pluck('total', 'active_status');

        $data = array(
            "sellers" => $sellers,
            "orders" => $orders,
            "orders_total" => $orders_total,
            "status_counts" => $status_counts
        );
        return CommonHelper::responseWithData($data);
    }

    /**
     * Sellers may only reach orders that contain their own items; delivery boys only orders assigned
     * (or offered) to them. Admin roles: any order.
     */
    private function orderAccessDenied($orderId): bool
    {
        $user = auth()->user();
        $roleId = (int) ($user->role_id ?? 0);
        if ($roleId === Role::$roleSeller) {
            $sellerId = optional($user->seller)->id;
            return !$sellerId || !OrderItem::where('order_id', (int) $orderId)->where('seller_id', $sellerId)->exists();
        }
        if ($roleId === Role::$roleDeliveryBoy) {
            $deliveryBoyId = optional($user->deliveryBoy)->id;
            if (!$deliveryBoyId) {
                return true;
            }
            if (Order::withoutGlobalScopes()->where('id', (int) $orderId)->where('delivery_boy_id', $deliveryBoyId)->exists()
                || OrderItem::where('order_id', (int) $orderId)->where('delivery_boy_id', $deliveryBoyId)->exists()) {
                return false;
            }
            // EM-141: only a live offer opens the order. A rejected, timed-out or withdrawn attempt (any past
            // attempt used to count) no longer keeps the view; an accepted one is covered by the assignment above.
            return !(\Illuminate\Support\Facades\Schema::hasTable('delivery_assignment_attempts')
                && \App\Models\DeliveryAssignmentAttempt::where('order_id', (int) $orderId)
                    ->where('delivery_boy_id', $deliveryBoyId)
                    ->where('status', \App\Models\DeliveryAssignmentAttempt::$statusOffered)
                    ->exists());
        }
        return false;
    }

    public function view($id)
    {
        if ($this->orderAccessDenied($id)) {
            return CommonHelper::responseError('order_not_found_4');
        }
        $data = CommonHelper::getOrderDetails($id);
        if (!$data["order"]) {
            // An admin opening an order of another module (a link, a number read out by a seller): name the module
            // so the panel can switch to it. The admin's zone limit still applies.
            if (!in_array((int) auth()->user()->role_id, [Role::$roleDeliveryBoy, Role::$roleSeller], true)) {
                $moduleId = (int) Order::withoutGlobalScope('module')->where('id', (int) $id)->value('module_id');
                if ($moduleId && $moduleId !== (int) Order::getCurrentModuleId()) {
                    return CommonHelper::responseErrorWithData('order_not_found_4', ['module_id' => $moduleId]);
                }
            }
            return CommonHelper::responseError('order_not_found_4');
        }

        if ($data["order"]->order_type == 'selfpickup') {
            $pickupStatus = OrderStatus::where('order_id', $id)
                ->where('status', OrderStatusList::$selfPickupPicked)
                ->orderBy('created_at', 'desc')
                ->first();

            $data["pickup_date"] = $pickupStatus ? $pickupStatus->created_at : null;
        }

        // Customer business details on the invoice (the order's copy). Only the admin side may correct them, and only
        // until the invoice is issued. Riders do not get them; sellers get them unless customer details are masked.
        $orderRow = Order::find((int) $id);
        $isAdminSide = !in_array((int) auth()->user()->role_id, [Role::$roleDeliveryBoy, Role::$roleSeller], true);
        $data["business_details"] = ($orderRow && (int) auth()->user()->role_id !== Role::$roleDeliveryBoy) ? \App\Services\BusinessDetailsService::ofOrder($orderRow) : null;
        $data["business_details_locked"] = $orderRow && \App\Services\BusinessDetailsService::locked($orderRow) ? 1 : 0;
        $data["business_details_editable"] = ($isAdminSide && $orderRow && !$data["business_details_locked"]) ? 1 : 0;
        $data["business_tax_id_label"] = \App\Services\BusinessDetailsService::taxIdLabel();
        // Promo cashback (status, release date; redeemed early = the customer gave up returns on this order)
        $data["cashback"] = ($orderRow && (int) auth()->user()->role_id !== Role::$roleDeliveryBoy)
            ? \App\Services\PromoCashbackService::summary(Order::withoutGlobalScopes()->find((int) $id)) : null;
        unset($data["order"]->business_legal_name, $data["order"]->business_tax_id);

        // A seller whose "customer details" switch is off sees them masked (see CommonHelper::sellerMaySeeCustomerDetails).
        if (!CommonHelper::sellerMaySeeCustomerDetails()) {
            $data["business_details"] = null;
            CommonHelper::maskCustomerDetails($data["order"]);
            foreach (($data["order_items"] ?? []) as $maskedItem) {
                CommonHelper::maskCustomerDetails($maskedItem);
            }
        }

        // A rider or a seller must not see the delivery OTP (it proves the customer is receiving the parcel).
        if ($this->roleNeedsDeliveryOtp()) {
            $data["order"]->otp_required = (Setting::get_value('generate_otp') == 1 && !empty($data["order"]->otp)) ? 1 : 0;
            $data["order"]->otp = 0;
        }

        // Statuses the status dropdown may offer (empty = locked), from the same rule the update APIs enforce.
        $data["allowed_statuses"] = OrderStatusList::allowedNextStatuses(
            (int) $data["order"]->active_status, $data["order"]->order_type === 'selfpickup', (int) auth()->user()->role_id,
            Order::where("id", (int) $id)->value("slot_type") === OrderStatusList::$slotTypeExpress
        );

        // The roster of riders is for the people who assign orders; a rider does not receive it.
        $data["deliveryBoys"] = (int) auth()->user()->role_id === Role::$roleDeliveryBoy
            ? []
            : $this->getDeliveryBoysWithTranslations($data["order"]->city_id, (int) $id);
        return CommonHelper::responseWithData($data);
    }

    public function generateOrderInvoice(Request $request)
    {
        if ($this->orderAccessDenied($request->order_id)) {
            return CommonHelper::responseError('order_not_found_4');
        }
        $data = CommonHelper::getOrderDetails($request->order_id, true);
        if (!$data["order"]) {
            return CommonHelper::responseError('order_not_found_4');
        }
        CommonHelper::AdditionalChargesArray($data['order']);
        if (!CommonHelper::sellerMaySeeCustomerDetails()) {
            CommonHelper::maskOrderData($data); // seller without the "customer details" switch
        }
        $invoice = CommonHelper::generateOrderInvoice($data);
        return CommonHelper::responseWithData($invoice);
    }
    public function downloadOrderInvoice(Request $request)
    {
        if ($this->orderAccessDenied($request->order_id)) {
            return CommonHelper::responseError('order_not_found_4');
        }
        $data = CommonHelper::getOrderDetails($request->order_id, true);
        if (!$data["order"]) {
            return CommonHelper::responseError('order_not_found_4');
        }
        CommonHelper::AdditionalChargesArray($data['order']);
        // Same request and PDF response as before; a seller's invoice uses that seller's invoice settings.
        $sellerId = $this->viewerSellerId();
        $cfg = $sellerId ? \App\Services\InvoiceSettingsService::forSeller($sellerId)['invoice'] : null;
        return CommonHelper::downloadOrderInvoice($request->order_id, $cfg, !CommonHelper::sellerMaySeeCustomerDetails());
    }

    /**
     * Delivery receipt PDF: POST order_id (same access rules and response style as invoice_download). Admins, the
     * order's sellers (their own items) and its delivery boy may download it. Optional `size` overrides the paper.
     */
    public function downloadDeliveryReceipt(Request $request)
    {
        if (!$request->order_id || $this->orderAccessDenied($request->order_id)) {
            return CommonHelper::responseError('order_not_found_4');
        }
        $size = is_string($request->input('size')) ? $request->input('size') : null;
        return CommonHelper::downloadDeliveryReceipt($request->order_id, $this->viewerSellerId(), $size, !CommonHelper::sellerMaySeeCustomerDetails());
    }

    /** The logged-in seller's id, or null for admins and delivery boys. */
    private function viewerSellerId(): ?int
    {
        $user = auth()->user();
        if ((int) ($user->role_id ?? 0) !== Role::$roleSeller) {
            return null;
        }
        return optional($user->seller)->id ? (int) $user->seller->id : null;
    }

    public function delete(Request $request)
    {
        if (isset($request->id)) {
            $order = Order::find($request->id);
            if (!$order) {
                return CommonHelper::responseSuccess('order_already_deleted');
            }
            // Deleting must not skip the cancel flow: an order that is live or paid keeps its stock taken and its
            // money booked. Only a cancelled / returned order (already restocked and refunded) or an unpaid one
            // (stock given back here) may be deleted.
            $status = (int) $order->active_status;
            $done = [(int) OrderStatusList::$cancelled, (int) OrderStatusList::$returned];
            if (!in_array($status, $done, true) && $status !== (int) OrderStatusList::$paymentPending) {
                return CommonHelper::responseError('cancel_the_order_before_deleting_it');
            }
            DB::transaction(function () use ($order, $status, $done) {
                $order = Order::where('id', $order->id)->lockForUpdate()->first();
                if ($order && (int) $order->active_status === (int) OrderStatusList::$paymentPending) {
                    $items = OrderItem::where('order_id', $order->id)->whereNotIn('active_status', $done)->get();
                    foreach ($items as $item) {
                        \App\Services\OrderStockService::restoreItem($item);
                    }
                }
                if ($order) {
                    $order->delete();
                }
            });
            return CommonHelper::responseSuccess('order_deleted_successfully');
        }
    }

    /** Staff issue a new delivery OTP for a live order (the customer or rider lost it, or it was guessed at). */
    public function regenerateDeliveryOtp(Request $request)
    {
        $order = Order::find($request->order_id);
        if (!$order || $this->orderAccessDenied($order->id)) {
            return CommonHelper::responseError('order_not_found');
        }
        $closed = [OrderStatusList::$paymentPending, OrderStatusList::$delivered, OrderStatusList::$cancelled, OrderStatusList::$returned, OrderStatusList::$selfPickupPicked];
        if (empty($order->otp) || in_array((int) $order->active_status, array_map('intval', $closed), true)) {
            return CommonHelper::responseError('delivery_otp_cannot_be_changed');
        }
        $otp = CommonHelper::regenerateDeliveryOtp($order);
        // A rider never gets the OTP back, and a seller only when the admin gave it the "view order OTP" switch
        // (the new OTP goes to the customer; returning it let a seller complete the delivery itself).
        $roleId = (int) auth()->user()->role_id;
        $mayReadOtp = !in_array($roleId, [Role::$roleDeliveryBoy, Role::$roleSeller], true)
            || ($roleId === Role::$roleSeller && (int) (optional(auth()->user()->seller)->view_order_otp ?? 0) === 1);
        return $mayReadOtp
            ? CommonHelper::responseWithData(['otp' => $otp])
            : CommonHelper::responseWithData(['otp_regenerated' => 1]);
    }

    public function deleteItem(Request $request)
    {
        if (isset($request->id)) {
            $orderItem = OrderItem::find($request->id);
            if (!$orderItem) {
                return CommonHelper::responseSuccess('order_item_already_deleted');
            }
            // Same rule as order delete: use cancel for a live item so stock and money stay consistent.
            if (!in_array((int) $orderItem->active_status, [(int) OrderStatusList::$cancelled, (int) OrderStatusList::$returned], true)) {
                return CommonHelper::responseError('cancel_the_item_before_deleting_it');
            }
            $orderItem->delete();
            return CommonHelper::responseSuccess('order_item_deleted_successfully');
        }
    }

    public function getWeeklySales(Request $request)
    {
        $period = $request->input('period', 'weekly');
        $year = date("Y");
        $curdate = date('Y-m-d');

        if ($period === 'yearly') {
            $orders = Order::select(
                DB::raw('ROUND(SUM(remaining_final), 2) AS total_sale'),
                DB::raw('COUNT(id) AS total_orders'),
                DB::raw('MONTH(created_at) AS order_month')
            )
                ->where(DB::raw('YEAR(created_at)'), '=', $year)
                ->whereIn('active_status', [OrderStatusList::$delivered, OrderStatusList::$selfPickupPicked])   // completed = Delivered or Picked Up
                ->groupBy(DB::raw('MONTH(created_at)'))
                ->orderBy(DB::raw('MONTH(created_at)'), 'ASC')
                ->get();
        } elseif ($period === 'monthly') {
            $startDate = Carbon::now()->subDays(30)->format('Y-m-d');
            $orders = Order::select(
                DB::raw('ROUND(SUM(remaining_final), 2) AS total_sale'),
                DB::raw('COUNT(id) AS total_orders'),
                DB::raw('DATE(created_at) AS order_date')
            )
                ->where('created_at', '>=', $startDate)
                ->whereIn('active_status', [OrderStatusList::$delivered, OrderStatusList::$selfPickupPicked])   // completed = Delivered or Picked Up
                ->groupBy(DB::raw('DATE(created_at)'))
                ->orderBy(DB::raw('DATE(created_at)'), 'ASC')
                ->get();
        } else {
            // Weekly
            $startDate = Carbon::now()->subDays(7)->format('Y-m-d');
            $orders = Order::select(
                DB::raw('ROUND(SUM(remaining_final), 2) AS total_sale'),
                DB::raw('COUNT(id) AS total_orders'),
                DB::raw('DATE(created_at) AS order_date')
            )
                ->where('created_at', '>=', $startDate)
                ->whereIn('active_status', [OrderStatusList::$delivered, OrderStatusList::$selfPickupPicked])   // completed = Delivered or Picked Up
                ->groupBy(DB::raw('DATE(created_at)'))
                ->orderBy(DB::raw('DATE(created_at)'), 'ASC')
                ->get();
        }
        return CommonHelper::responseWithData($orders);
    }


    /**
     * POST orders/business_details (order_id, legal_name, tax_id; both empty = remove). Admin correction of the
     * customer's legal name / tax ID on one order, allowed until its invoice is issued. The customer's saved details
     * are not changed.
     */
    public function updateBusinessDetails(Request $request)
    {
        if (in_array((int) auth()->user()->role_id, [Role::$roleDeliveryBoy, Role::$roleSeller], true)) {
            return CommonHelper::responseError('unauthorized_access_2');
        }
        $order = Order::find((int) $request->input('order_id'));
        if (!$order) {
            return CommonHelper::responseError('order_not_found_4');
        }
        if ($error = \App\Services\BusinessDetailsService::updateOrder($order, $request->input('legal_name'), $request->input('tax_id'), false)) {
            return CommonHelper::responseError($error);
        }
        return CommonHelper::responseSuccessWithData('business_details_saved', [
            'business_details' => \App\Services\BusinessDetailsService::ofOrder($order),
            'business_details_locked' => \App\Services\BusinessDetailsService::locked($order) ? 1 : 0,
        ]);
    }

    /** Riders and sellers prove the handover with the customer's delivery OTP; admins do not. */
    private function roleNeedsDeliveryOtp(): bool
    {
        return in_array((int) auth()->user()->role_id, [Role::$roleDeliveryBoy, Role::$roleSeller], true);
    }

    /** Error key when the delivery OTP sent for this order is missing or wrong; null when it is not needed or is right. */
    private function deliveryOtpError(Order $order, Request $request): ?string
    {
        if (Setting::get_value('generate_otp') != 1 || empty($order->otp) || $order->order_type === 'selfpickup') {
            return null;
        }
        // Counted first and then compared (hit() is atomic; read-then-write let parallel guesses all pass the check), per
        // login and also for the order as a whole, so many logins cannot add their budgets together.
        $limiter = \Illuminate\Support\Facades\RateLimiter::class;
        $otpKey = 'delivery_otp:' . $order->id . ':' . auth()->id();
        $orderKey = 'delivery_otp_order:' . $order->id;
        if ($limiter::hit($otpKey, 900) > 5 || $limiter::hit($orderKey, 900) > 15) {
            return 'too_many_attempts_try_again_later';
        }
        if (!hash_equals((string) $order->otp, trim((string) $request->input('otp')))) {
            return 'invalid_delivery_otp';
        }
        $limiter::clear($otpKey);
        $limiter::clear($orderKey);
        return null;
    }

    /**
     * Doorstep orders need a way to reach the customer before an admin or seller moves them to Out For Delivery or
     * Delivered: a delivery partner (on the order or an item), external parcel tracking, or a Shiprocket shipment.
     * Without one an order could be marked delivered that nobody carried. Riders are always assigned (checked elsewhere).
     */
    private function lacksDeliveryMethod(Order $order, int $targetStatus): bool
    {
        if ($targetStatus < OrderStatusList::$outForDelivery || $order->order_type === 'selfpickup'
            || (int) auth()->user()->role_id === Role::$roleDeliveryBoy) {
            return false;
        }
        if ((int) $order->delivery_boy_id > 0 || filled($order->courier_name) || filled($order->tracking_number) || filled($order->tracking_url)) {
            return false;
        }
        return !OrderItem::where('order_id', $order->id)->where(function ($q) {
            $q->where('delivery_boy_id', '>', 0)
                ->orWhere(fn ($c) => $c->whereNotNull('courier_awb')->where('courier_awb', '!=', ''))
                ->orWhere(fn ($c) => $c->whereNotNull('courier_shipment_id')->where('courier_shipment_id', '!=', ''));
        })->exists();
    }

    public function updateStatus(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'order_id' => 'required|integer',
            'status_id' => 'required',
        ], [
            'order_id.required' => __('the_order_id_field_is_required'),
            'status_id.required' => __('the_status_field_is_required'),
        ]);
        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }
        $order = Order::find($request->order_id);
        if (empty($order) || $this->orderAccessDenied($order->id)) {
            return CommonHelper::responseError('order_not_found_4');
        }
        $selectedStatus = OrderStatusList::where('id', $request->status_id)->value('status');
        // Only the doorstep flow statuses can be set here. Cancelled / Returned go through
        // cancel_order_item / return requests (which refund and restock); setting them here
        // skipped both. Self-pickup statuses have their own endpoint.
        if ($selectedStatus === null || $request->status_id < OrderStatusList::$received || $request->status_id > OrderStatusList::$delivered) {
            return CommonHelper::responseError(__('you_can_not_update_this_order_status_to_status', ['status' => $selectedStatus ?? $request->status_id]));
        }

        if ($order->active_status == $request->status_id) {
            return CommonHelper::responseError(__('this_order_is_already_status', ['status' => $selectedStatus]));
        }

        if ($order->active_status == 6 && $request->status_id < 6) {
            return CommonHelper::responseError('this_order_is_delivered');
        }

        if ($order->active_status == OrderStatusList::$paymentPending) {
            return CommonHelper::responseError('payment_is_pending_without_payment_order_can_not_receive');
        }

        if ($order->active_status == OrderStatusList::$returned || $order->active_status == OrderStatusList::$cancelled) {
            return CommonHelper::responseError('order_is_cancelled_or_returned');
        }

        // A Quick Delivery order can be handed to a driver as soon as it is Received. That driver
        // can't pick it up / take it out for delivery until the order has reached Shipped.
        if (auth()->user()->role_id == Role::$roleDeliveryBoy
            && $order->slot_type === OrderStatusList::$slotTypeExpress
            && $order->active_status < OrderStatusList::$shipped
            && $request->status_id > OrderStatusList::$shipped) {
            return CommonHelper::responseError('this_order_is_not_ready_for_pickup_yet');
        }

        // Forward only, for every role (the super admin could move orders backwards before). The allowed
        // transitions are defined once in OrderStatusList::allowedNextStatuses().
        $allowedNext = OrderStatusList::allowedNextStatuses(
            (int) $order->active_status, $order->order_type === 'selfpickup', (int) auth()->user()->role_id,
            $order->slot_type === OrderStatusList::$slotTypeExpress
        );
        if (!in_array((int) $request->status_id, $allowedNext, true)) {
            return CommonHelper::responseError(OrderStatusList::transitionError((int) $order->id, (int) $order->active_status, (int) $request->status_id, $allowedNext));
        }

        if ($this->lacksDeliveryMethod($order, (int) $request->status_id)) {
            return CommonHelper::responseError('assign_delivery_method_before_out_for_delivery');
        }

        // A rider only moves an order along the delivery leg: shipped, out for delivery, delivered, forward only,
        // and never straight to Delivered before the order has been shipped (that would book the bonus and the
        // COD cash for an order nobody carried).
        if (auth()->user()->role_id == Role::$roleDeliveryBoy) {
            $riderTargets = [OrderStatusList::$shipped, OrderStatusList::$outForDelivery, OrderStatusList::$delivered];
            if (!in_array((int) $request->status_id, $riderTargets, true)
                || ((int) $request->status_id === (int) OrderStatusList::$delivered && (int) $order->active_status < (int) OrderStatusList::$shipped)) {
                return CommonHelper::responseError(__('you_can_not_update_this_order_status_to_status', ['status' => $selectedStatus]));
            }
        }

        // Delivered by a rider or a seller needs the customer's delivery OTP when the store uses OTPs. Neither app
        // receives the code (it is hidden from both); a wrong code counts against 5 tries per 15 minutes.
        if ($this->roleNeedsDeliveryOtp() && (int) $request->status_id === (int) OrderStatusList::$delivered) {
            if ($otpError = $this->deliveryOtpError($order, $request)) {
                return CommonHelper::responseError($otpError);
            }
        }

        // A seller holding one item of a multi-seller order passed the access check and then moved EVERY item of the
        // order (other sellers' too) and the order itself. A seller now moves its own items only; the order follows
        // once no other seller's item is left on a different status.
        if ((int) auth()->user()->role_id === Role::$roleSeller) {
            $mySellerId = (int) optional(auth()->user()->seller)->id;
            $excludedForSeller = [OrderStatusList::$cancelled, OrderStatusList::$returned];
            $hasOtherSellerItems = OrderItem::where('order_id', $order->id)->where('seller_id', '!=', $mySellerId)
                ->whereNotIn('active_status', $excludedForSeller)->exists();
            if ($hasOtherSellerItems) {
                DB::transaction(function () use ($order, $mySellerId, $request, $excludedForSeller) {
                    OrderItem::where('order_id', $order->id)->where('seller_id', $mySellerId)
                        ->whereNotIn('active_status', $excludedForSeller)
                        ->update(['active_status' => $request->status_id]
                            + ((int) $request->status_id === OrderStatusList::$delivered ? ['delivered_at' => now()] : []));
                    CommonHelper::setOrderStatus([
                        'order_id' => $order->id, 'order_item_id' => 0, 'status' => $request->status_id,
                        'created_by' => auth()->user()->id, 'user_type' => auth()->user()->role_id,
                    ]);
                });
                $othersBehind = OrderItem::where('order_id', $order->id)->whereNotIn('active_status', $excludedForSeller)
                    ->where('active_status', '!=', $request->status_id)->exists();
                if ($othersBehind) {
                    // Say so: the order itself keeps its status until every seller's items are there.
                    return CommonHelper::responseSuccessWithData('your_items_updated_order_waits_for_other_sellers', ['order_waiting' => 1]);
                }
                // Every live item is on the new status now: the order moves with them (normal flow below).
            }
        }

        DB::beginTransaction();
        try {

            // Two calls at once (a double tap, a retry) both read the old status above and both ran the delivered
            // transition: the rider bonus and the COD cash row were booked twice. The order row is locked and its status
            // re-read, so only one of them proceeds.
            $statusAtLock = Order::withoutGlobalScopes()->where('id', $order->id)->lockForUpdate()->value('active_status');
            if ((int) $statusAtLock !== (int) $order->active_status) {
                DB::rollBack();
                return CommonHelper::responseError(__('this_order_is_already_status', ['status' => $selectedStatus]));
            }

            if ($order->active_status != $request->status_id) {

                // The panel posts only order_id + status_id, so fall back to the order's assigned
                // delivery boy: otherwise a delivery marked from the panel never credited the
                // driver's bonus nor recorded the COD cash they collected.
                // Only an admin may name the delivery boy. A rider acts as themselves and a seller never picks
                // one, so neither can send bonus or COD cash to someone else's account.
                $callerRole = (int) auth()->user()->role_id;
                if ($callerRole === Role::$roleDeliveryBoy) {
                    $statusDeliveryBoyId = (int) optional(auth()->user()->deliveryBoy)->id;
                    // The order must be THIS rider's (assigned to him, or one of its items is): an order assigned to another
                    // rider, or still unassigned and only offered to him, is not his to move. Accepting an offer assigns
                    // the order; before, a rider who was merely offered it could take it over through this call.
                    $isHisOrder = ((int) $order->delivery_boy_id === $statusDeliveryBoyId && $statusDeliveryBoyId > 0)
                        || ($statusDeliveryBoyId > 0 && OrderItem::where('order_id', $order->id)->where('delivery_boy_id', $statusDeliveryBoyId)->exists());
                    if (!$isHisOrder) {
                        DB::rollBack();
                        return CommonHelper::responseError('order_not_found_4');
                    }
                } elseif ($callerRole === Role::$roleSeller) {
                    $statusDeliveryBoyId = (int) $order->delivery_boy_id;
                } else {
                    $statusDeliveryBoyId = (isset($request->delivery_boy_id) && $request->delivery_boy_id != "" && $request->delivery_boy_id != 0)
                        ? (int) $request->delivery_boy_id
                        : (int) $order->delivery_boy_id;
                }
                if ($statusDeliveryBoyId && !DeliveryBoy::where('id', $statusDeliveryBoyId)->exists()) {
                    DB::rollBack();
                    return CommonHelper::responseError('delivery_boy_not_found');
                }
                if ($statusDeliveryBoyId) {

                    // Delivery Boy cash collection add and cash_received update with update balance of delivery boy start
                    if ($request->status_id == OrderStatusList::$delivered) {

                        // Locked: cash_received is read and added to below. The balance is moved only by addFundTransfers (also
                        // locked); this model used to set it too and then saved that stale copy over it.
                        $deliveryBoy = DeliveryBoy::where('id', $statusDeliveryBoyId)->lockForUpdate()->first();

                        CommonHelper::addFundTransfers($deliveryBoy->id, $order->delivery_boy_bonus_amount, FundTransfer::$typeCredit);

                        if ($order->payment_method == DeliveryBoyTransaction::$paymentTypeCod) {
                            // Orders saved before remaining_final existed have it NULL (amount is NOT NULL).
                            $codAmount = $order->remaining_final ?? $order->final_total ?? 0;

                            $transactionData = [
                                'user_id' => $order->user_id,
                                'order_id' => $order->id,
                                'delivery_boy_id' => $deliveryBoy->id,
                                'type' => $order->payment_method,
                                'amount' => $codAmount,
                                'status' => Transaction::$statusSuccess,
                                'message' => "Delivery boy " . OrderStatusList::$orderDelivered . " this order. Order payment method was " . Transaction::$paymentTypeCod,
                                'transaction_date' => now(), // Cleaner than date('Y-m-d H:i:s')
                            ];

                            $transaction = DeliveryBoyTransaction::create($transactionData);

                            $order->transaction_id = $transaction->id ?? 0;

                            $deliveryBoy->cash_received = floatval($deliveryBoy->cash_received) + floatval($codAmount);
                        }

                        $deliveryBoy->save();
                    }

                    $order->delivery_boy_id = $statusDeliveryBoyId;
                }

                $order->active_status = $request->status_id;
                $order->save();

                if ($request->status_id == OrderStatusList::$delivered) {
                    $order = Order::with('user', 'items.productVariant.product')->find($request->order_id);
                    $user = $order->user;

                    $referralMinOrderAmount = Setting::get_value('referral_min_order_amount');
                    $referralCredit = Setting::get_value('referral_credit_first_order');

                    if ($user && $user->friends_code && $order->final_total >= $referralMinOrderAmount) {
                        // Check if this is the user's FIRST delivered order
                        $deliveredOrdersCount = Order::where('user_id', $user->id)
                            ->where('active_status', OrderStatusList::$delivered)
                            ->where('id', '!=', $order->id)  // Exclude current order
                            ->count();

                        if ($deliveredOrdersCount === 0) {  // This means it's the first order

                            $now = Carbon::now();

                            $canCreditReferral = true;

                            // Snapshot on the order item wins; older rows placed before the
                            // snapshot existed fall back to the live product policy.
                            foreach ($order->items as $item) {
                                $product = $item->productVariant->product ?? null;
                                $return_status = $item->return_status ?? ($product->return_status ?? null);
                                $return_days = $item->return_days ?? ($product->return_days ?? null);
                                if ($return_status == 1 && $return_days > 0) {
                                    $canCreditReferral = false;
                                }
                            }

                            if ($canCreditReferral) {
                                // Credit referral bonus immediately
                                $referrer = User::where('referral_code', $user->friends_code)->first();

                                if ($referrer) {
                                    CommonHelper::creditUserWallet($referrer->id, (float) (floatval($referralCredit)));
                                    CommonHelper::addWalletTransaction($order->id, 0, $referrer->id, 'credit', $referralCredit, 'wallet_refer_earn_first_order_bonus');
                                }
                            } else {
                                // Queue a job to check again after max return days
                                $maxReturnDays = $order->items->filter(function ($item) {
                                    $product = $item->productVariant->product ?? null;
                                    $return_status = $item->return_status ?? ($product->return_status ?? null);
                                    $return_days = $item->return_days ?? ($product->return_days ?? null);
                                    return $return_status == 1 && $return_days > 0;
                                })->max(function ($item) {
                                    $product = $item->productVariant->product ?? null;
                                    return $item->return_days ?? ($product->return_days ?? 0);
                                }) ?? 0;

                                $deliveredStatus = OrderStatus::where('order_id', $order->id)
                                    ->where('status', OrderStatusList::$delivered)
                                    ->orderBy('created_at', 'desc')
                                    ->first();

                                $deliveredAt = $deliveredStatus ? Carbon::parse($deliveredStatus->created_at) : Carbon::parse($order->updated_at);
                                $now = Carbon::now();

                                if ($maxReturnDays > 0) {

                                    $returnPeriodEnd = $deliveredAt->copy()->addDays($maxReturnDays);
                                    //$delay = $now->diffInSeconds($returnPeriodEnd, false); // false: signed diff
                                     $delay = (int) $now->diffInSeconds($returnPeriodEnd, false); // false: signed diff

                                    if ($delay > 0) {
                                        ProcessReferralBonusAfterReturnPeriod::dispatch($order->id)->delay(Carbon::now()->addSeconds($delay));
                                    }
                                }
                            }
                        }
                    }
                }

                $excludedStatuses = [OrderStatusList::$cancelled, OrderStatusList::$returned];

                // Update the order items
                $query = OrderItem::where("order_id", $request->order_id)
                    ->whereNotIn("active_status", $excludedStatuses)
                    ->update(['active_status' => $request->status_id]
                        + ((int) $request->status_id === OrderStatusList::$delivered ? ['delivered_at' => now()] : []));

                $orderStatus = array();
                $orderStatus["order_id"] = $request->order_id;
                $orderStatus['order_item_id'] = 0;
                $orderStatus["status"] = $request->status_id;
                $orderStatus["created_by"] = auth()->user()->id;
                $orderStatus["user_type"] = auth()->user()->role_id;
                CommonHelper::setOrderStatus($orderStatus);
            } else {
                $status = OrderStatusList::find($request->status_id);
                return CommonHelper::responseError(__('status_is_already') . " " . $status->status);
            }
            DB::commit();
        } catch (\Exception $e) {
            Log::info("Error : " . $e->getMessage());
            DB::rollBack();
            throw $e;
            return CommonHelper::responseError('something_went_wrong');
        }

        $order = Order::with('items')->where("id", $request->order_id)->first();

        if (!empty($order)) {
            try {
                \App\Support\Background::call(function () use ($order) {
                    CommonHelper::sendNotificationOrderStatus($order, 'order_item_status_update');
                    CommonHelper::sendOrderNotificationsToAdmins($order, 'order_status_update', $order->delivery_boy_id ?? null);
                }, \App\Support\Background::NOTIFICATIONS);
            } catch (\Exception $e) {
                Log::error("Order status notification error: " . $e->getMessage());
            }

            try {
                \App\Support\Background::job(new SendEmailJob($order), \App\Support\Background::MAIL);
            } catch (\Exception $e) {
                Log::error('update_order_status_by_delivery_boy_send_mail_error' . ":", [$e->getMessage()]);
            }

            try {
                \App\Support\Background::call(function () use ($order) {
                    CommonHelper::sendSmsOrderStatus($order, $order->active_status);
                }, \App\Support\Background::NOTIFICATIONS);
            } catch (\Exception $e) {
                Log::error('update_order_status_by_delivery_boy_send_sms_error' . ":", [$e->getMessage()]);
            }
        }

        return CommonHelper::responseSuccess('order_updated_successfully');
    }

    /**
     * Save the external courier / parcel tracking details of an order. Plain inputs only:
     * courier name, tracking number and a tracking link. Sends nothing to the courier.
     */
    public function updateParcelLink(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'order_id' => 'required|integer',
            'courier_name' => 'nullable|string|max:191',
            'tracking_number' => 'nullable|string|max:191',
            'tracking_url' => ['nullable', 'string', 'max:2048', 'url', 'regex:/^https?:\/\//i'],
        ], [
            'order_id.required' => __('the_order_id_field_is_required'),
            'tracking_url.url' => __('the_tracking_link_must_be_a_valid_url'),
            'tracking_url.regex' => __('the_tracking_link_must_start_with_http_or_https'),
        ]);
        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }

        $order = Order::find($request->order_id);
        if (empty($order)) {
            return CommonHelper::responseError('order_not_found_4');
        }

        // A seller may only edit orders that contain their own items.
        $callerSeller = auth()->user()->seller ?? null;
        if ($callerSeller && !OrderItem::where('order_id', $order->id)->where('seller_id', $callerSeller->id)->exists()) {
            return CommonHelper::responseError('order_not_found_4');
        }
        if (auth()->user()->role_id == Role::$roleDeliveryBoy) {
            return CommonHelper::responseError('you_are_not_allowed_to_update_this_order');
        }

        $clean = function ($value) {
            $value = trim((string) $value);
            return $value === '' ? null : $value;
        };
        $newValues = [$clean($request->courier_name), $clean($request->tracking_number), $clean($request->tracking_url)];
        // Delivery partner and external parcel tracking are alternatives: only one per order.
        if (!empty(array_filter($newValues)) && (int) $order->delivery_boy_id > 0) {
            return CommonHelper::responseError('a_delivery_partner_is_already_assigned_to_this_order_parcel_tracking_and_a_deliv');
        }
        $oldValues = [$order->courier_name, $order->tracking_number, $order->tracking_url];
        $order->courier_name = $newValues[0];
        $order->tracking_number = $newValues[1];
        $order->tracking_url = $newValues[2];
        $order->save();

        // Tell the customer when tracking details were added or changed (not when cleared or unchanged).
        if (!empty(array_filter($newValues)) && $oldValues !== $newValues) {
            try {
                \App\Support\Background::call(function () use ($order) {
                    CommonHelper::sendParcelTrackingNotification($order);
                }, \App\Support\Background::NOTIFICATIONS);
            } catch (\Exception $e) {
                Log::error('Parcel tracking notification error: ' . $e->getMessage());
            }
        }

        return CommonHelper::responseSuccess('parcel_tracking_details_updated_successfully');
    }

    public function assignDeliveryBoy(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'order_id' => 'required|integer',
            'delivery_boy_id' => 'required|integer',
        ], [
            'order_id.required' => __('the_order_id_field_is_required'),
            'delivery_boy_id.required' => __('the_delivery_boy_field_is_required'),
        ]);

        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }

        $deliveryBoy = DeliveryBoy::find($request->delivery_boy_id);
        if (empty($deliveryBoy)) {
            return CommonHelper::responseError('delivery_boy_not_found');
        }

        // Admin and seller fleets are separate: a seller may only use their own drivers (own
        // fleet) or the admin's pool (shared), the admin only the admin's pool.
        $assignSeller = auth()->user()->seller ?? null;
        $allowedOwner = ($assignSeller && $assignSeller->usesOwnFleet()) ? $assignSeller->id : null;
        if ((int) $deliveryBoy->seller_id !== (int) $allowedOwner) {
            return CommonHelper::responseError('delivery_boy_not_available_for_this_account');
        }
        $order = Order::find($request->order_id);
        if ($order && \App\Models\UberDelivery::activeFor((int) $order->id)) {
            return CommonHelper::responseError('An Uber courier is booked for this order. Cancel it before assigning a delivery partner.');
        }

        // Same rule as the driver list the order screen offers: an active driver, and for the admin's pool one that serves
        // the order's city. (A blocked, rejected or deactivated driver, or one of another city, used to be assignable by id.)
        if ((int) $deliveryBoy->status !== (int) DeliveryBoy::$statusActive) {
            return CommonHelper::responseError('delivery_boy_not_available_for_this_account');
        }
        if ($order && $deliveryBoy->seller_id === null && !empty($order->city_id)
            && !DeliveryBoy::where('id', $deliveryBoy->id)->servingCity($order->city_id)->exists()) {
            return CommonHelper::responseError('delivery_boy_not_available_for_this_account');
        }

        if ($order) {
            // Pre-existing gap (independent of auto-assign): a seller could previously
            // call this with any guessed order id and assign/reassign its delivery boy,
            // since only the admin route path was implicitly trusted. Order ids are
            // plain auto-increment integers, easy to guess neighbouring ids. When the
            // caller is a seller, restrict to orders containing that seller's own items.
            $callerSeller = auth()->user()->seller ?? null;
            if ($callerSeller && !OrderItem::where('order_id', $order->id)->where('seller_id', $callerSeller->id)->exists()) {
                return CommonHelper::responseError('order_not_found');
            }

            // A self-pickup order is collected by the customer: no delivery partner.
            if ($order->order_type == 'selfpickup') {
                return CommonHelper::responseError('self_pickup_order_has_no_delivery_boy');
            }
            if ($order->active_status == OrderStatusList::$cancelled || $order->active_status == OrderStatusList::$returned) {
                return CommonHelper::responseError('could_not_update_order_status_cancelled_or_returned');
            }
            // Delivery partner and external parcel tracking are alternatives: only one per order.
            if ($order->hasParcelTracking()) {
                return CommonHelper::responseError('this_order_uses_external_parcel_tracking_clear_the_parcel_details_to_assign_a_de');
            }
            // The driver's bonus is credited on delivery; re-assigning afterwards only rewrote the
            // order's driver and bonus.
            if ($order->active_status == OrderStatusList::$delivered) {
                return CommonHelper::responseError('order_is_already_delivered');
            }
            if ($order->delivery_boy_id == $request->delivery_boy_id) {
                return CommonHelper::responseError("this_delivery_boy_already_assign");
            }

            if ($order->active_status == OrderStatusList::$paymentPending) {
                return CommonHelper::responseError("payment_is_pending_without_payment_order_can_not_receive");
            }

            $bonusResult = CommonHelper::calculateDeliveryBoyBonus($deliveryBoy, floatval($order->final_total));
            $order->delivery_boy_bonus_details = json_encode($bonusResult["bonus_details"]);
            $order->delivery_boy_bonus_amount = $bonusResult["bonus_amount"];
            $order->delivery_boy_id = $request->delivery_boy_id;
            $order->save();

            try {
                \App\Support\Background::call(function () use ($order) {
                    CommonHelper::sendNotificationOrderAssignDeliveryBoy($order);
                    CommonHelper::sendMailOrderStatus($order, true);
                    CommonHelper::sendOrderNotificationsToAdmins($order, 'order_assign', $order->delivery_boy_id);
                }, \App\Support\Background::NOTIFICATIONS);
            } catch (\Exception $e) {
                Log::error("Delivery boy assigned on order Send mail error :", [$e->getMessage()]);
            }

            return CommonHelper::responseSuccess('delivery_boy_assigned_successfully_for_this_order');
        } else {
            return CommonHelper::responseError('order_not_found');
        }
    }

    public function updateItemsStatus(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'ids' => 'required|string|max:2000',
            'status_id' => 'required',
        ], [
            'ids.required' => __('the_item_id_field_is_required'),
            'status_id.required' => __('the_status_field_is_required'),
        ]);
        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }
        $ids = explode(",", $request->ids);
        // Every id must be a real item (a missing one used to 500 half-way through the loop), and
        // Cancelled / Returned are not set here: those flows refund and restock, this one doesn't.
        if (OrderItem::whereIn('id', $ids)->count() !== count(array_unique($ids))) {
            return CommonHelper::responseError('order_item_not_found');
        }
        if (!OrderStatusList::where('id', $request->status_id)->exists()
            || in_array((int) $request->status_id, [OrderStatusList::$paymentPending, OrderStatusList::$cancelled, OrderStatusList::$returned], true)) {
            return CommonHelper::responseError('invalid_status');
        }
        $callerSellerId = (int) auth()->user()->role_id === Role::$roleSeller ? (int) optional(auth()->user()->seller)->id : null;
        // Validate every item first so a bad one does not leave the list half updated. The new status must belong
        // to the order's own flow (doorstep 2-6, self pickup 9-11) and move forward only, as the rider routes do.
        $newStatus = (int) $request->status_id;
        $isSuperAdmin = (int) auth()->user()->role_id === Role::$roleSuperAdmin;
        $otpCheckedOrders = [];
        foreach (OrderItem::whereIn('id', $ids)->get() as $checkItem) {
            if ($callerSellerId !== null && (int) $checkItem->seller_id !== $callerSellerId) {
                return CommonHelper::responseError('order_item_not_found');
            }
            // Same rule as the order status (OrderStatusList::allowedNextStatuses): forward, next step only.
            // A seller marking items Delivered proves the handover with the delivery OTP, once per order.
            if ($callerSellerId !== null && $newStatus === (int) OrderStatusList::$delivered
                && !isset($otpCheckedOrders[$checkItem->order_id])) {
                $otpCheckedOrders[$checkItem->order_id] = true;
                $otpOrder = Order::find($checkItem->order_id);
                if ($otpOrder && ($otpError = $this->deliveryOtpError($otpOrder, $request))) {
                    return CommonHelper::responseError($otpError);
                }
            }
            $pickup = Order::where('id', $checkItem->order_id)->value('order_type') === 'selfpickup';
            if (!$pickup && ($itemOrder = Order::find($checkItem->order_id)) && $this->lacksDeliveryMethod($itemOrder, $newStatus)) {
                return CommonHelper::responseError('assign_delivery_method_before_out_for_delivery');
            }
            $current = (int) $checkItem->active_status;
            $allowedNext = OrderStatusList::allowedNextStatuses($current, $pickup, (int) auth()->user()->role_id);
            if (!in_array($newStatus, $allowedNext, true)) {
                return CommonHelper::responseError(OrderStatusList::transitionError((int) $checkItem->order_id, $current, $newStatus, $allowedNext));
            }
        }
        foreach ($ids as $key => $id) {
            $orderItem = OrderItem::find($id);
            // Sellers only change their own items.
            if ($orderItem && $callerSellerId !== null && (int) $orderItem->seller_id !== $callerSellerId) {
                return CommonHelper::responseError('order_item_not_found');
            }
            $orderItem->active_status = $request->status_id;
            if ((int) $request->status_id === OrderStatusList::$delivered) {
                $orderItem->delivered_at = now(); // the return window starts at delivery
            }
            $orderItem->save();

            $orderStatus = array();
            $orderStatus["order_id"] = $orderItem->order_id;
            $orderStatus["order_item_id"] = $id;
            $orderStatus["status"] = $request->status_id;
            $orderStatus["created_by"] = auth()->user()->id;
            $orderStatus["user_type"] = auth()->user()->role_id;
            CommonHelper::setOrderStatus($orderStatus);
        }
        return CommonHelper::responseSuccess('order_updated_successfully');
    }

    public function updateSelfPickupOrderStatus(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'order_id' => 'required|integer',
            'status_id' => 'required',
            'order_item_id' => 'nullable|integer',
        ], [
            'order_id.required' => __('the_order_id_field_is_required'),
            'status_id.required' => __('the_status_field_is_required'),
        ]);

        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }

        $order = Order::find($request->order_id);
        if (empty($order) || $this->orderAccessDenied($order->id)) {
            return CommonHelper::responseError('order_not_found');
        }

        if ($order->order_type !== 'selfpickup') {
            return CommonHelper::responseError('this_is_not_a_self_pickup_order');
        }

        if (isset($request->order_item_id) && $request->order_item_id != "") {
            return $this->handleItemReturn($request, $order);
        }

        $selectedStatus = OrderStatusList::where('id', $request->status_id)->value('status');

        if ($order->active_status == $request->status_id) {
            return CommonHelper::responseError(__('this_order_is_already') . " " . $selectedStatus . "!");
        }

        $selfPickupStatuses = [
            OrderStatusList::$selfPickupPending,
            OrderStatusList::$selfPickupReady,
            OrderStatusList::$selfPickupPicked,
        ];

        if (!in_array($request->status_id, $selfPickupStatuses)) {
            return CommonHelper::responseError('invalid_status');
        }

        if ($order->active_status == OrderStatusList::$selfPickupPicked) {
            return CommonHelper::responseError('order_is_already_picked_up');
        }
        if ($order->active_status == OrderStatusList::$returned) {
            return CommonHelper::responseError('order_is_already_returned');
        }
        if ($order->active_status == OrderStatusList::$cancelled) {
            return CommonHelper::responseError('order_is_already_cancelled');
        }

        if ($order->active_status == OrderStatusList::$paymentPending) {
            return CommonHelper::responseError('payment_is_pending_without_payment_order_can_not_be_processed');
        }

        // Next step only (Pending > Ready for Pickup > Picked Up), see OrderStatusList::allowedNextStatuses().
        $allowedNext = OrderStatusList::allowedNextStatuses((int) $order->active_status, true, (int) auth()->user()->role_id);
        if (!in_array((int) $request->status_id, $allowedNext, true)) {
            return CommonHelper::responseError(OrderStatusList::transitionError((int) $order->id, (int) $order->active_status, (int) $request->status_id, $allowedNext));
        }

        DB::beginTransaction();
        try {
            if ($order->active_status != $request->status_id) {
                $order->active_status = $request->status_id;
                $order->save();

                $excludedStatuses = [OrderStatusList::$cancelled];
                $query = OrderItem::where("order_id", $request->order_id)
                    ->whereNotIn("active_status", $excludedStatuses)
                    ->update(['active_status' => $request->status_id]
                        + ((int) $request->status_id === OrderStatusList::$delivered ? ['delivered_at' => now()] : []));

                $orderStatus = array();
                $orderStatus["order_id"] = $request->order_id;
                $orderStatus['order_item_id'] = 0;
                $orderStatus["status"] = $request->status_id;
                $orderStatus["created_by"] = auth()->user()->id;
                $orderStatus["user_type"] = auth()->user()->role_id;
                CommonHelper::setOrderStatus($orderStatus);
            } else {
                $status = OrderStatusList::find($request->status_id);
                return CommonHelper::responseError(__('this_order_is_already') . " " . $status->status);
            }
            DB::commit();
        } catch (\Exception $e) {
            Log::info("Error : " . $e->getMessage());
            DB::rollBack();
            throw $e;
            return CommonHelper::responseError('something_went_wrong');
        }

        $order = Order::with('items')->where("id", $request->order_id)->first();

        if (!empty($order)) {
            try {
                \App\Support\Background::call(function () use ($order) {
                    CommonHelper::sendNotificationOrderStatus($order, 'order_item_status_update');
                    CommonHelper::sendOrderNotificationsToAdmins($order, 'order_status_update', $order->delivery_boy_id ?? null);
                }, \App\Support\Background::NOTIFICATIONS);
            } catch (\Exception $e) {
                Log::error("Self pickup order status notification error: " . $e->getMessage());
            }

            try {
                \App\Support\Background::job(new SendEmailJob($order), \App\Support\Background::MAIL);
            } catch (\Exception $e) {
                Log::error("Self pickup order status email error: " . $e->getMessage());
            }

            try {
                \App\Support\Background::call(function () use ($order) {
                    CommonHelper::sendSmsOrderStatus($order, $order->active_status);
                }, \App\Support\Background::NOTIFICATIONS);
            } catch (\Exception $e) {
                Log::error("Self pickup order status SMS error: " . $e->getMessage());
            }
        }

        return CommonHelper::responseSuccess('self_pickup_order_updated_successfully');
    }

    private function handleItemReturn($request, $order)
    {
        $orderItem = OrderItem::find($request->order_item_id);
        // The item must belong to this order (otherwise another order's item was marked returned,
        // restocked and subtracted from this order's totals).
        if (empty($orderItem) || (int) $orderItem->order_id !== (int) $order->id) {
            return CommonHelper::responseError('order_item_not_found');
        }
        // A seller (or its staff) returns its own lines only: an order can hold several sellers' items.
        $returnSeller = auth()->user()->seller ?? null;
        if ($returnSeller && (int) $orderItem->seller_id !== (int) $returnSeller->id) {
            return CommonHelper::responseError('order_item_not_found');
        }

        if ($request->status_id != OrderStatusList::$returned) {
            return CommonHelper::responseError('invalid_status_for_product_return');
        }

        if ($orderItem->active_status == OrderStatusList::$returned || $orderItem->active_status == OrderStatusList::$cancelled) {
            return CommonHelper::responseError('this_product_is_already_returned_or_cancelled');
        }

        if ($order->active_status != OrderStatusList::$selfPickupPicked) {
            return CommonHelper::responseError('order_must_be_picked_up_before_returning_products');
        }

        DB::beginTransaction();
        try {
            // Lock and re-check: two returns of the same item at once must not both restock it.
            $order = Order::where('id', $order->id)->lockForUpdate()->first();
            $orderItem = OrderItem::where('id', $orderItem->id)->lockForUpdate()->first();
            if (!$order || !$orderItem
                || in_array((int) $orderItem->active_status, [(int) OrderStatusList::$returned, (int) OrderStatusList::$cancelled], true)) {
                DB::rollBack();
                return CommonHelper::responseError('this_product_is_already_returned_or_cancelled');
            }

            $orderItem->active_status = $request->status_id;
            $orderItem->cancellation_reason = $request->reason ?? 'Product returned by customer';
            $orderItem->save();

            $remainingActiveItems = OrderItem::where("order_id", $order->id)
                ->where('id', '!=', $orderItem->id)
                ->where('active_status', '!=', OrderStatusList::$cancelled)
                ->where('active_status', '!=', OrderStatusList::$returned)
                ->count();

            if ($remainingActiveItems == 0) {
                $isDeliveryChargeRefundable = Setting::get_value('is_delivery_charge_refundable') ?? 0;
                $non_refundable_delivery_charge = $isDeliveryChargeRefundable ? 0 : floatval($order->delivery_charge);

                $additional_charges = CommonHelper::orderChargesArray($order->additional_charges);
                $additional_charges_total = array_sum(array_column($additional_charges, 'amount'));

                $order->active_status = OrderStatusList::$returned;
                $order->remaining_total = 0;
                $order->final_total = $additional_charges_total + $non_refundable_delivery_charge;
                $order->remaining_final = $additional_charges_total + $non_refundable_delivery_charge;
                $order->save();
            } else {
                $additional_charges = CommonHelper::orderChargesArray($order->additional_charges);
                $additional_charges_total = array_sum(array_column($additional_charges, 'amount'));

                $order->remaining_total = floatval($order->remaining_total) - floatval($orderItem->sub_total);
                $order->remaining_final = floatval($order->remaining_total) + $additional_charges_total;

                $order->final_total = $order->remaining_final;

                $order->save();
            }

            // Give back what placeOrder took (loose items by measurement, nothing for unlimited stock).
            \App\Services\OrderStockService::restoreItem($orderItem);

            try {
                CommonHelper::sendSmsOrderStatus($orderItem, 9);
                CommonHelper::sendOrderItemStatusMailNotification($orderItem, 'order_item_status_update');
            } catch (\Exception $e) {
                Log::error("Error sending notifications for item return: " . $e->getMessage());
            }

            DB::commit();
        } catch (\Exception $e) {
            Log::info("Error returning product: " . $e->getMessage());
            DB::rollBack();
            return CommonHelper::responseError('something_went_wrong_while_returning_the_product');
        }

        return CommonHelper::responseSuccess('product_returned_successfully');
    }

    public function cancelOrderItem(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'order_item_id' => 'required|integer',
            'cancellation_reason' => 'required|string',
        ]);

        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }

        $order_item = OrderItem::find($request->order_item_id);

        if (empty($order_item)) {
            return CommonHelper::responseError('order_item_not_found');
        }
        // Sellers only cancel their own items.
        if ((int) auth()->user()->role_id === Role::$roleSeller && (int) $order_item->seller_id !== (int) optional(auth()->user()->seller)->id) {
            return CommonHelper::responseError('order_item_not_found');
        }

        $order = Order::find($order_item->order_id);
        if (empty($order)) {
            return CommonHelper::responseError('order_not_found');
        }

        if ($order->active_status == OrderStatusList::$cancelled || $order->active_status == OrderStatusList::$returned) {
            return CommonHelper::responseError('order_is_already_cancelled_or_returned');
        }

        if ($order->active_status == OrderStatusList::$delivered || $order->active_status == OrderStatusList::$selfPickupPicked) {
            return CommonHelper::responseError('order_is_already_delivered');
        }

        if (empty($order_item)) {
            return CommonHelper::responseError('order_item_not_found');
        }

        if ($order_item->active_status == OrderStatusList::$cancelled) {
            return CommonHelper::responseError('order_item_is_already_cancelled');
        }

        if ($order_item->active_status == OrderStatusList::$delivered || $order_item->active_status == OrderStatusList::$returned) {
            return CommonHelper::responseError('order_item_cannot_be_cancelled');
        }

        $postStatus = OrderStatusList::$cancelled;
        // Read before the last-item branch below sets the order to Cancelled: checking it after
        // that made an unpaid (payment pending) online order refund its last item to the wallet.
        $isPaymentPending = ($order->active_status == OrderStatusList::$paymentPending);

        DB::beginTransaction();
        try {
            // Lock the order, then the item, and look at them again: the checks above ran on unlocked rows, so two
            // cancels of the same item at once would both pass them and both refund and restock.
            $order = Order::where('id', $order->id)->lockForUpdate()->first();
            $order_item = OrderItem::where('id', $order_item->id)->lockForUpdate()->first();
            if (!$order || !$order_item
                || in_array((int) $order->active_status, [(int) OrderStatusList::$cancelled, (int) OrderStatusList::$returned, (int) OrderStatusList::$delivered, (int) OrderStatusList::$selfPickupPicked], true)
                || in_array((int) $order_item->active_status, [(int) OrderStatusList::$cancelled, (int) OrderStatusList::$delivered, (int) OrderStatusList::$returned], true)) {
                DB::rollBack();
                return CommonHelper::responseError('order_item_is_already_cancelled');
            }

            $itemNum = OrderItem::where("order_id", $order->id)->count();
            $lastItemNum = OrderItem::where("order_id", $order->id)
                ->where('active_status', '!=', OrderStatusList::$cancelled)
                ->count();

            if ($itemNum == 1 || $lastItemNum == 1) {
                $order_status = array();
                $order_status['order_id'] = $order->id;
                $order_status['order_item_id'] = $order_item->id;
                $order_status['status'] = $postStatus;
                $order_status['created_by'] = auth()->user()->id;
                $order_status['user_type'] = auth()->user()->role_id;
                CommonHelper::setOrderStatus($order_status);
                $order->active_status = OrderStatusList::$cancelled;
                $order->save();
            }

            $user = User::find($order->user_id);
            $currentBalance = floatval($user->balance);

            $additional_charges = CommonHelper::orderChargesArray($order->additional_charges);
            $additional_charges_total = array_sum(array_column($additional_charges, 'amount'));
            $refundable_charges_total = 0;
            foreach ($additional_charges as $charge) {
                if (isset($charge['is_refundable']) && $charge['is_refundable'] == 1) {
                    $refundable_charges_total += floatval($charge['amount']);
                }
            }

            $isLastItem = ($itemNum == 1 || $lastItemNum == 1);

            $isCod = ($order->payment_method === Transaction::$paymentTypeCod);

            $allItemsSubTotal = floatval(OrderItem::where('order_id', $order->id)->sum('sub_total'));
            $itemSubTotal = floatval($order_item->sub_total);
            $itemShare = ($allItemsSubTotal > 0) ? ($itemSubTotal / $allItemsSubTotal) : 0;

            $refundable = 0;
            $walletRefund = 0;

            $non_refundable_charges_total = $additional_charges_total - $refundable_charges_total;

            $isDeliveryChargeRefundable = Setting::get_value('is_delivery_charge_refundable') ?? 0;
            $non_refundable_delivery_charge = $isDeliveryChargeRefundable ? 0 : floatval($order->delivery_charge);

            if (!$isCod && !$isPaymentPending) {
                // Non-COD: customer already paid, refund item amount proportionally - same
                // formula for every item, including the last one. The last item used to
                // instead refund "whatever's left in remaining_final" (a running balance
                // decremented after each prior cancel), which could drift below what this
                // item is actually worth - even to 0 - instead of reflecting its own price
                // plus its fair share of the refundable charges.
                $refundable = $itemSubTotal;

                if (floatval($order->promo_discount ?? 0) > 0) {
                    $refundable -= floatval($order->promo_discount) * $itemShare;
                }

                if ($refundable_charges_total > 0) {
                    $refundable += $refundable_charges_total * $itemShare;
                }
            }

            // Wallet refund: applies to COD and non-COD but not payment pending (wallet was deducted at order time)
            if (!$isPaymentPending && floatval($order->wallet_balance ?? 0) > 0) {
                if ($isLastItem) {
                    $walletRefund = floatval($order->wallet_balance);
                } else {
                    $activeSubTotal = floatval(OrderItem::where('order_id', $order->id)
                        ->where('active_status', '!=', OrderStatusList::$cancelled)
                        ->sum('sub_total'));
                    $walletShare = ($activeSubTotal > 0) ? ($itemSubTotal / $activeSubTotal) : 0;
                    $walletRefund = floatval($order->wallet_balance) * $walletShare;
                }
                // For COD, the item amount isn't collected yet, so we only refund the wallet portion they already pre-paid.
                // For Non-COD, the $refundable already represents the ENTIRE amount paid (Gateway + Wallet), doing += would double-refund the wallet portion.
                if ($isCod) {
                    $refundable += $walletRefund;
                }
                $order->wallet_balance = floatval($order->wallet_balance) - $walletRefund;
            }

            $refundable = max(0, round($refundable, 2));

            // Update order totals
            if ($isLastItem) {
                $order->remaining_total = 0;
                // A fully cancelled COD order owes nothing (the customer paid nothing; any wallet part is
                // refunded above), same as when the customer cancels it. Prepaid orders keep the
                // non-refundable charges that were already paid.
                $order->remaining_final = $isCod ? 0 : $non_refundable_charges_total + $non_refundable_delivery_charge;
                $order->wallet_balance = 0;
            } else {
                $order->remaining_total = max(0, floatval($order->remaining_total) - $itemSubTotal);
                if ($isPaymentPending && !$isCod) {
                    // Unpaid online order: the customer has not paid yet, so the amount to pay must drop by this
                    // item (price less its promo share), or paying the order would charge for a cancelled item.
                    $itemDue = max(0.0, round($itemSubTotal - floatval($order->promo_discount ?? 0) * $itemShare, 2));
                    $order->final_total = max(0, round(floatval($order->final_total) - $itemDue, 2));
                    $order->remaining_final = max(0, round(floatval($order->remaining_final) - $itemDue, 2));
                } elseif ($isCod) {
                    // COD: nothing was collected yet. Cash still owed = what was owed minus the cash part of this item
                    // (its price less promo share and the wallet money already paid for it, plus its charges share).
                    $order->remaining_final = CommonHelper::codCashDueAfterItemCancel($order, $order_item, $walletRefund, $refundable_charges_total);
                } else {
                    $nonWalletRefund = $refundable - $walletRefund;
                    $order->remaining_final = max(0, floatval($order->remaining_final) - $nonWalletRefund);
                }
            }

            // Process refund to wallet
            if ($refundable > 0) {
                CommonHelper::creditUserWallet($order->user_id, (float) ($refundable));
                CommonHelper::addWalletTransaction($order->id, $order_item->id, $order->user_id, 'credit', $refundable, 'wallet_order_item_cancelled');
            }

            $order->save();

            $order_item->active_status = $postStatus;
            $order_item->cancellation_reason = 'Cancelled by Admin: ' . $request->cancellation_reason;
            $order_item->canceled_at = now();
            $order_item->save();

            // Give back what placeOrder took (loose items by measurement, nothing for unlimited stock).
            \App\Services\OrderStockService::restoreItem($order_item);

            if (isset($order->promo_code) && $order->promo_code != null && isset($order->promo_discount) && $order->promo_discount != null) {
                $promo_code = explode("(", $order->promo_code);
                $promoCodeModel = PromoCode::where('promo_code', $promo_code[0])->first();
                if ($promoCodeModel && isset($promoCodeModel->minimum_order_amount) && $order->total < $promoCodeModel->minimum_order_amount) {
                    CommonHelper::updateOrderPromoCode($order->id, $order->promo_discount);
                }
            }

            DB::commit();

            \App\Support\Background::call(function () use ($order, $order_item, $isLastItem) {
                // This push is order-level ("Order #X has been Cancelled") - cancelling a
                // multi-item order calls this endpoint once per item, so without this guard
                // every item cancel fires the same order-level push again (duplicate spam).
                // Only the item that actually finalizes the order's own cancellation should send it.
                if ($isLastItem) {
                    try {
                        CommonHelper::sendNotificationOrderStatus($order, 'order_item_status_update');
                    } catch (\Exception $e) {
                        Log::error("Cancel order item notification error: " . $e->getMessage());
                    }
                }

                try {
                    CommonHelper::sendOrderItemStatusMailNotification($order_item, 'order_item_status_update');
                } catch (\Exception $e) {
                    Log::error("Cancel order item mail notification error: " . $e->getMessage());
                }

                try {
                    CommonHelper::sendSmsOrderStatus($order_item, OrderStatusList::$cancelled);
                } catch (\Exception $e) {
                    Log::error("Cancel order item SMS error: " . $e->getMessage());
                }
            }, \App\Support\Background::NOTIFICATIONS);

            return CommonHelper::responseSuccess('order_cancelled_successfully');
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Cancel order item error: " . $e->getMessage());
            return CommonHelper::responseError('something_went_wrong');
        }
    }

    private function getSellersWithTranslations(): array
    {
        $languageService = app(LanguageService::class);
        $defaultLang = $languageService->getDefaultLanguage();
        $defaultCode = $defaultLang ? $languageService->getLanguageCode($defaultLang->id) : 'en';
        $activeLangCodes = collect($languageService->getActiveLanguages())->pluck('code')->filter()->values()->all();

        $sellers = Seller::select('id', 'name')
            ->where('status', 1)
            ->with('translations')
            ->orderBy('id', 'DESC')
            ->get();

        $result = [];
        foreach ($sellers as $seller) {
            $nameByCode = [];
            $all = $seller->getAllActiveLanguageTranslations();
            foreach ($all as $t) {
                $code = $t['language_code'] ?? '';
                if ($code !== '') {
                    $nameByCode[$code] = trim((string) ($t['name'] ?? ''));
                }
            }
            $defaultName = $nameByCode[$defaultCode] ?? $seller->getAttributeValue('name') ?? '';
            $nameObj = (object) [];
            foreach ($activeLangCodes as $code) {
                $nameObj->{$code} = ($nameByCode[$code] ?? '') !== '' ? $nameByCode[$code] : $defaultName;
            }
            if ((array) $nameObj === []) {
                $nameObj = (object) ['en' => $seller->getAttributeValue('name') ?? ''];
            }
            $result[] = [
                'id' => $seller->id,
                'name' => $nameObj,
            ];
        }
        return $result;
    }

    private function getDeliveryBoysWithTranslations(?int $cityId, ?int $orderId = null): array
    {
        $languageService = app(LanguageService::class);
        $defaultLang = $languageService->getDefaultLanguage();
        $defaultCode = $defaultLang ? $languageService->getLanguageCode($defaultLang->id) : 'en';
        $activeLangCodes = collect($languageService->getActiveLanguages())->pluck('code')->filter()->values()->all();
        $viewer = auth()->user();
        $viewerIsAdmin = $viewer && (int) $viewer->role_id === \App\Models\Role::$roleAdmin
            && !($viewer->seller ?? null);

        // Same rule as assignDeliveryBoy(): a seller who runs their own fleet gets only their own drivers
        // (the assign call refuses anyone else's); everyone else gets the admin's pool, filtered by city.
        $viewer = auth()->user()->seller ?? null;
        if ($viewer && $viewer->usesOwnFleet()) {
            $query = DeliveryBoy::where('status', 1)->where('seller_id', $viewer->id);
        } else {
            $query = DeliveryBoy::where('status', 1)->whereNull('seller_id');
            if ($cityId !== null) {
                $query->servingCity($cityId);
            }
        }
        $deliveryBoys = $query->with('translations')->orderBy('id', 'DESC')->get();

        // Open-order count for every driver in one grouped query (the model accessor runs one COUNT
        // per driver, and `$db->x ?? 0` runs an accessor twice).
        $pendingCounts = $deliveryBoys->isEmpty() ? collect() : Order::whereIn('delivery_boy_id', $deliveryBoys->pluck('id'))
            ->whereNotIn('active_status', [
                OrderStatusList::$paymentPending,
                OrderStatusList::$delivered,
                OrderStatusList::$cancelled,
                OrderStatusList::$returned,
            ])
            ->selectRaw('delivery_boy_id, count(*) as aggregate')
            ->groupBy('delivery_boy_id')
            ->pluck('aggregate', 'delivery_boy_id');

        // Store location for the "distance to store" hint: only when the order comes from one store with coordinates.
        $store = null;
        if ($orderId && $deliveryBoys->isNotEmpty()) {
            $storeIds = OrderItem::where('order_id', $orderId)->distinct()->pluck('seller_id')->filter()->values();
            if ($storeIds->count() === 1) {
                $s = Seller::select('latitude', 'longitude')->find($storeIds->first());
                if ($s && is_numeric($s->latitude) && is_numeric($s->longitude) && ((float) $s->latitude != 0 || (float) $s->longitude != 0)) {
                    $store = [(float) $s->latitude, (float) $s->longitude];
                }
            }
        }
        // Cash a rider holds is shown to the admin side, and to a seller for their own fleet only.
        $showCash = !$viewer || $viewer->usesOwnFleet();

        $result = [];
        foreach ($deliveryBoys as $db) {
            $nameByCode = [];
            $all = $db->getAllActiveLanguageTranslations();
            foreach ($all as $t) {
                $code = $t['language_code'] ?? '';
                if ($code !== '') {
                    $nameByCode[$code] = trim((string) ($t['name'] ?? ''));
                }
            }
            $defaultName = $nameByCode[$defaultCode] ?? $db->getAttributeValue('name') ?? '';
            $nameObj = (object) [];
            foreach ($activeLangCodes as $code) {
                $nameObj->{$code} = ($nameByCode[$code] ?? '') !== '' ? $nameByCode[$code] : $defaultName;
            }
            if ((array) $nameObj === []) {
                $nameObj = (object) ['en' => $db->getAttributeValue('name') ?? ''];
            }
            $row = [
                'id' => $db->id,
                'name' => $nameObj,
                'pending_order_count' => (int) ($pendingCounts[$db->id] ?? 0),
                // Picker hints (additive): on duty, distance from the rider's last location to the store.
                'is_online' => (bool) $db->is_online,
                'distance_km' => null,
            ];
            if ($store && is_numeric($db->current_latitude) && is_numeric($db->current_longitude)) {
                $lat1 = deg2rad($store[0]);
                $lat2 = deg2rad((float) $db->current_latitude);
                $dLat = $lat2 - $lat1;
                $dLon = deg2rad((float) $db->current_longitude - $store[1]);
                $h = sin($dLat / 2) ** 2 + cos($lat1) * cos($lat2) * sin($dLon / 2) ** 2;
                $row['distance_km'] = round(6371 * 2 * atan2(sqrt($h), sqrt(max(0, 1 - $h))), 1);
            }
            if ($showCash) {
                $row['cash_in_hand'] = (float) ($db->cash_received ?? 0);
            }
            // Identity-document links go to the platform admin only: seller staff must not see a rider's documents.
            if ($viewerIsAdmin) {
                $row['driving_license_url'] = $db->driving_license_url;
                $row['national_identity_card_url'] = $db->national_identity_card_url;
            }
            $result[] = $row;
        }
        return $result;
    }
}
