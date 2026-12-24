<?php

namespace App\Http\Controllers\API\Customer;

use App\Helpers\CommonHelper;
use App\Helpers\ProductHelper;
use App\Helpers\Paypal;
use App\Helpers\Paystack;
use App\Helpers\TransactionHelper;
use App\Http\Controllers\Controller;
use App\Models\AppUsage;
use App\Models\Order;
use App\Models\Cart;
use App\Models\OrderItem;
use App\Models\OrderStatus;
use App\Models\OrderStatusList;
use App\Models\ProductVariant;
use App\Models\ProductImages;
use App\Models\Setting;
use App\Services\PaymentGuard;
use App\Models\Transaction;
use App\Models\WalletTransaction;
use App\Models\User;
use App\Models\DeliveryBoy;
use App\Models\LiveTracking;
use App\Models\PromoCode;
use App\Models\Product;
use App\Models\ReturnRequest;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use App\Jobs\SendEmailJob;
use App\Models\SubscriptionPlan;
use App\Models\UserSubscription;
use App\Models\AdditionalCharge;
use App\Services\LanguageService;

class OrderApiController extends Controller
{
    public function placeOrder(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'total' => 'required',
                'delivery_charge' => 'required_if:order_type,doorstep',
                'delivery_time' => 'required_if:order_type,doorstep',
                'final_total' => 'required',
                'payment_method' => 'required',
                'address_id' => 'required_if:order_type,doorstep',
                'quantity' => ['required', 'string', 'max:2000', 'regex:/^[0-9]+(\.[0-9]+)?(,[0-9]+(\.[0-9]+)?)*$/'], // comma separated quantities
                'order_note' => 'nullable|string|max:256',
                'order_type' => 'required|in:doorstep,selfpickup'
            ], [
                'required' => 'The :attribute field is required.',
                'order_note.max' => __('order_note_cannot_exceed_256_characters'),
                'address_id.required_if' => __('address_is_required_for_doorstep_delivery'),
                'order_type.in' => __('order_type_must_be_either_doorstep_or_selfpickup'),
            ]);

            if ($validator->fails()) {
                return CommonHelper::responseError($validator->errors()->first());
            }

            $user = auth()->user();
            $updatedVariants = [];
            if (!isset($user->status) || $user->status == 0) {
                return CommonHelper::responseError(__('not_allowed_to_place_order_as_your_account_is_de_activated'));
            }

            $order_type = $request->order_type ?? 'doorstep';
            $one_seller_cart = Setting::where('variable', 'one_seller_cart')->exists() ? (int) Setting::where('variable', 'one_seller_cart')->value('value') : 0;

            // For self pickup orders, one seller cart must be enabled
            if ($order_type == 'selfpickup' && $one_seller_cart != 1) {
                return CommonHelper::responseError(__('self_pickup_orders_require_one_seller_cart_to_be_enabled'));
            }

            $moduleId = $request->header('X-Module-Id') ?? $request->get('module_id') ?? 1;

            $cartItems = Cart::select('carts.*', 'products.seller_id', 'products.name as product_name', 'products.require_prescription', 'sellers.name as seller_name', 'sellers.status as seller_status', 'sellers.self_pickup_mode', 'sellers.pickup_store_address', 'sellers.pickup_latitude', 'sellers.pickup_longitude', 'sellers.pickup_store_timings', 'sellers.mobile')
                ->join('products', 'carts.product_id', '=', 'products.id')
                ->leftJoin('sellers', 'products.seller_id', '=', 'sellers.id')
                ->where('carts.save_for_later', '=', 0)
                ->where('products.module_id', $moduleId)
                ->where('user_id', '=', $user->id)
                ->get();

            if ($cartItems->isEmpty()) {
                return CommonHelper::responseError(__('cart_is_empty'));
            }
            // Known payment method only, and COD only where the store and every product allow it.
            $knownMethods = [
                Transaction::$paymentTypeCod, Transaction::$paymentTypeWallet, Transaction::$paymentTypeStripe,
                Transaction::$paymentTypeRazorpay, Transaction::$paymentTypePaystack, Transaction::$paymentTypePaypal,
                Transaction::$paymentTypeMidtrans, Transaction::$paymentTypePhonepe, Transaction::$paymentTypeCashfree,
                Transaction::$paymentTypePaytabs, Transaction::$paymentTypeDpo, Transaction::$paymentTypeEchoPay,
            ];
            if (!in_array($request->payment_method, $knownMethods, true)) {
                return CommonHelper::responseError('invalid_payment_methods');
            }
            if ($request->payment_method === Transaction::$paymentTypeCod) {
                $codAllowed = Setting::get_value('cod_payment_method') == 1;
                if ($codAllowed && Setting::get_value('cod_mode') != Setting::$codModeGlobal) {
                    $codAllowed = !Product::whereIn('id', $cartItems->pluck('product_id'))->where('cod_allowed', '!=', 1)->exists();
                }
                if (!$codAllowed) {
                    return CommonHelper::responseError('cod_not_available_for_this_order');
                }
            }
            // A cart line below 1 (e.g. stored by an older bulk add) would subtract from the total.
            if ($cartItems->contains(fn ($row) => (int) $row->qty < 1)) {
                return CommonHelper::responseError('invalid_quantity');
            }

            /* Cart rows for the same product_variant_id can differ only by their addon
               selection (separate-line behaviour), so match order items to cart rows by
               variant id, consuming one row per match - this keeps distinct addon
               combinations of the same variant correctly paired instead of all reading the
               first row's addons. */
            $cartRowsByVariantId = [];
            foreach ($cartItems as $cartRow) {
                $cartRowsByVariantId[$cartRow->product_variant_id][] = $cartRow;
            }

            $requires_prescription = $cartItems->contains('require_prescription', 1);
            $prescription_required_variant_ids = $cartItems->where('require_prescription', 1)->pluck('product_variant_id')->unique()->toArray();

            $groupedPrescriptions = [];
            if ($request->has('prescriptions') || $request->hasFile('prescriptions')) {
                $prescriptions = $request->input('prescriptions') ?? [];
                $prescriptionsFiles = $request->file('prescriptions') ?? [];
                $maxIndex = max(count($prescriptions), count($prescriptionsFiles));

                for ($i = 0; $i < $maxIndex; $i++) {
                    $variantIdsStr = $prescriptions[$i]['product_variant_ids'] ?? ($prescriptionsFiles[$i]['product_variant_ids'] ?? '');
                    $variantIdsStr = str_replace(['"', "'"], '', $variantIdsStr);
                    $files = $prescriptionsFiles[$i]['images'] ?? [];
                    if (!is_array($files)) {
                        $files = [$files];
                    }
                    $files = array_filter($files);

                    if ($variantIdsStr && !empty($files)) {
                        if (count($files) > 5) {
                            return CommonHelper::responseError(__('maximum_of_5_prescription_images_are_allowed_per_prescription_group'));
                        }

                        foreach ($files as $file) {
                            if (!($file instanceof \Symfony\Component\HttpFoundation\File\UploadedFile) || !$file->isValid()) {
                                return CommonHelper::responseError(__('invalid_prescription_file'));
                            }

                            $extension = strtolower((string) $file->guessExtension()); // by content, not the client's file name
                            $allowedExtensions = ['jpeg', 'png', 'jpg', 'webp', 'pdf'];
                            if (!in_array($extension, $allowedExtensions)) {
                                return CommonHelper::responseError(__('prescription_file_must_be_an_image_or_pdf'));
                            }

                            $maxSize = 5 * 1024 * 1024; // 5MB
                            if ($file->getSize() > $maxSize) {
                                return CommonHelper::responseError(__('prescription_file_must_be_less_than_5mb'));
                            }
                        }

                        $variantIds = array_map('intval', explode(',', $variantIdsStr));
                        $groupedPrescriptions[] = [
                            'variant_ids' => $variantIds,
                            'files' => $files
                        ];
                    }
                }
            }

            if ($requires_prescription) {
                if (!empty($groupedPrescriptions)) {
                    $coveredVariantIds = [];
                    foreach ($groupedPrescriptions as $gp) {
                        $coveredVariantIds = array_merge($coveredVariantIds, $gp['variant_ids']);
                    }
                    $coveredVariantIds = array_unique($coveredVariantIds);
                    $missingVariantIds = array_diff($prescription_required_variant_ids, $coveredVariantIds);
                    if (!empty($missingVariantIds)) {
                        return CommonHelper::responseError(__('prescription_is_required_for_one_or_more_items_in_your_cart'));
                    }
                } else {
                    return CommonHelper::responseError(__('prescription_is_required_for_one_or_more_items_in_your_cart'));
                }
            }

            if ($order_type == 'selfpickup') {
                $validSellers = $cartItems->filter(function ($item) {
                    return $item->seller_id && $item->seller_status == 1;
                });

                if ($validSellers->isEmpty()) {
                    return CommonHelper::responseError(__('no_valid_sellers_for_self_pickup'));
                }
            }

            if ($one_seller_cart == 1 && !$cartItems->isEmpty()) {
                $firstSeller = $cartItems->first()->seller_id;
                $allSameSeller = $cartItems->every(function ($item) use ($firstSeller) {
                    return $item->seller_id === $firstSeller;
                });

                if (!$allSameSeller) {
                    $data['one_seller_error_code'] = 1;
                    return CommonHelper::responseErrorWithData(__('all_cart_products_have_not_same_seller'), $data);
                }

                if ($order_type == 'selfpickup') {
                    $seller = $cartItems->first();
                    if (!$seller || !$seller->seller_id) {
                        return CommonHelper::responseError(__('invalid_seller_for_self_pickup'));
                    }
                    if ($seller->self_pickup_mode != 1) {
                        return CommonHelper::responseError(__('seller_does_not_support_self_pickup'));
                    }
                    if (empty($seller->pickup_store_address)) {
                        return CommonHelper::responseError(__('seller_pickup_address_not_configured'));
                    }
                }
            }
            $deactivatedSellers = $cartItems->filter(function ($item) {
                return $item->seller_status != 1;
            });
            if ($deactivatedSellers->isNotEmpty()) {
                foreach ($deactivatedSellers as $item) {

                    $message =  "is_from_disabled_seller";
                    return CommonHelper::responseErrorWithData($message, $item->product_name);
                }
            }

            $address_id = ($order_type == 'doorstep') ? ($request->address_id ?? 0) : 0;
            $address = '';
            $mobile = '';
            $latitude = '';
            $longitude = '';
            $pincode_id = 0;
            $area_id = 0;
            $pickup_address = '';

            if ($order_type == 'doorstep') {
                // Only the caller's own address: another customer's name, phone and address must not be copied into this order.
                $user_address = \App\Models\UserAddress::where('id', $request->address_id)->where('user_id', auth()->id())->first();
                if (!empty($user_address)) {
                    \App\Services\TaxService::setContext($user_address->country, $user_address->state);
                    // Only append "/alternate_mobile" when alternate_mobile is set, to avoid trailing "/"
                    $mobilePart = $user_address->mobile;
                    if (!empty($user_address->alternate_mobile)) {
                        $mobilePart .= '/' . $user_address->alternate_mobile;
                    }
                    // $address = $user_address->address . ' ' . $user_address->landmark . ' ' . $user_address->area . ' ' . $user_address->city . ' ' . $user_address->state . ' ' . $user_address->country . '-' . $user_address->pincode . ' ' . $user_address->name . ' ' . $mobilePart;
                    // house no first, then address, then landmark - empty parts are skipped
                    $addressStart = trim(implode(' ', array_filter([$user_address->house_no, $user_address->address, $user_address->landmark], fn ($part) => trim((string) $part) !== '')));
                    $address = $addressStart . ' ' . $user_address->area . ' ' . $user_address->city . ' ' . $user_address->state . ' ' . $user_address->country . '-' . $user_address->pincode . ' ' . $user_address->name . ' ' . $mobilePart;
                    $mobile = $user_address->mobile;
                    $latitude = $user_address->latitude;
                    $longitude = $user_address->longitude;
                    $pincode_id = $user_address->pincode_id;
                    $area_id = $user_address->area_id ?? 0;
                } else {
                    return CommonHelper::responseError(__('something_is_missing_in_your_address'));
                }
            } else if ($order_type == 'selfpickup') {
                $mobile = $user->mobile;
                $seller = $cartItems->first();
                if ($seller && $seller->pickup_store_address) {
                    $pickup_timings = json_decode($seller->pickup_store_timings, true);
                    $opening_time = $pickup_timings['opening_time'] ?? '';
                    $closing_time = $pickup_timings['closing_time'] ?? '';

                    $pickup_address = json_encode([
                        'pickup_latitude' => $seller->pickup_latitude,
                        'pickup_longitude' => $seller->pickup_longitude,
                        'pickup_store_address' => $seller->pickup_store_address,
                        'opening_time' => $opening_time,
                        'closing_time' => $closing_time,
                        'seller_mobile' => $seller->mobile
                    ]);
                } else {
                    return CommonHelper::responseError(__('seller_pickup_address_not_available'));
                }
            }

            $user_id = auth()->user()->id;
            $order_note = (isset($request->order_note) && !empty($request->order_note)) ? $request->order_note : "";
            $wallet_used = (isset($request->wallet_used) && !empty($request->wallet_used) == 'true') ? 'true' : 'false';
            $items = str_replace(['"', "'"], '', $request->product_variant_id);

            $total = floatval($request->total);
            $delivery_charge = ($order_type == 'selfpickup') ? 0 : floatval($request->delivery_charge);
            $final_total = floatval($request->final_total);

            $applicableType = ($order_type == 'selfpickup') ? 'self_pickup' : 'order';
            $chargesFromDb = AdditionalCharge::withTranslation()
                ->where('is_active', true)
                ->whereJsonContains('applicable_on', $applicableType)
                ->orderBy('sort_order')
                ->get();

            $additional_charges = [];
            $additional_charges_total = 0;
            $baseAmount = $total;
            foreach ($chargesFromDb as $charge) {
                if ($charge->charge_type === 'percentage') {
                    $amount = round($baseAmount * floatval($charge->amount) / 100, 2);
                } else {
                    $amount = floatval($charge->amount);
                }
                $additional_charges_total += $amount;
                $additional_charges[] = [
                    'charge_id' => $charge->id,
                    'title' => (string) $charge->translated('title'),
                    'amount' => (string) $amount,
                    'is_refundable' => $charge->is_refundable,
                ];
            }

            $promo_code = "";
            $promo_discount = 0;
            $promo_code_id = 0;
            $promo_cashback = 0;

            if (isset($request->promocode_id) && $request->promocode_id && $request->promocode_id != "") {

                $code = PromoCode::find($request->promocode_id);

                if (empty($code)) {
                    return CommonHelper::responseError('promo_code_not_found_2');
                }
                $promo = CommonHelper::validatePromoCode($user_id, $code->promo_code, $total);

                if ($promo['is_applicable'] == 0) {
                    return CommonHelper::responseError($promo['message']);
                }

                if (isset($promo['promo_code_id']) && $request->promocode_id == $promo['promo_code_id']) {
                    $promo_discount = $promo['discount'];
                    $promo_code = $promo['promo_code'] . "(" . $promo['discount'] . ")";
                    $promo_code_id = $promo['promo_code_id'];
                    // Cashback code: nothing off now, the amount waits on the order until the return period ends.
                    $promo_cashback = ($promo['benefit_type'] ?? 'discount') === 'cashback' ? (float) ($promo['cashback_amount'] ?? 0) : 0;
                }
            }

            // Never negative: a negative amount would turn the wallet debit into a credit.
            $wallet_balance = (isset($request->wallet_balance) && is_numeric($request->wallet_balance) && $request->wallet_balance > 0) ? $request->wallet_balance : 0;
            $formatted_wallet_balance = number_format($wallet_balance, 2);
            $payment_method = $request->payment_method;
            $delivery_time = (isset($request->delivery_time) && !empty($request->delivery_time) && !str_contains($request->delivery_time, '1970')) ? $request->delivery_time : "";

            if ($order_type == 'selfpickup') {
                $active_status = $payment_method == Transaction::$paymentTypeCod ? OrderStatusList::$selfPickupPending : OrderStatusList::$paymentPending;
                if ($payment_method == 'Wallet') {
                    $active_status = OrderStatusList::$selfPickupPending;
                }
            } else {
                $active_status = $payment_method == Transaction::$paymentTypeCod ? OrderStatusList::$received : OrderStatusList::$paymentPending;
                if ($payment_method == 'Wallet') {
                    $active_status = OrderStatusList::$received;
                }
            }
            $order_from = (isset($request->order_from) && !empty($request->order_from)) ? $request->order_from : 0;

            $status[] = array($active_status, date("d-m-Y h:i:sa"));

            $quantity = str_replace(['"', "'"], '', $request->quantity);

            $quantity_arr = explode(",", $quantity);
            $item_arr = explode(",", $items);

            // The order lines come from the cart. The request only names them, so it must match the cart exactly:
            // every quantity a whole number from 1 (a negative line used to offset a real one in the price check),
            // and the same variants and quantities as the cart rows. Variants outside the cart also skipped the COD,
            // prescription, seller-active and one-seller-cart checks that are made on the cart rows above.
            if (count($item_arr) !== count($quantity_arr)) {
                return CommonHelper::responseError('invalid_quantity');
            }
            $requestQtyByVariant = [];
            foreach ($item_arr as $k => $variantIdRaw) {
                $qtyRaw = trim((string) $quantity_arr[$k]);
                $variantIdRaw = trim((string) $variantIdRaw);
                if (!preg_match('/^[1-9][0-9]{0,5}$/', $qtyRaw) || !preg_match('/^[1-9][0-9]*$/', $variantIdRaw)) {
                    return CommonHelper::responseError('invalid_quantity');
                }
                $requestQtyByVariant[(int) $variantIdRaw] = ($requestQtyByVariant[(int) $variantIdRaw] ?? 0) + (int) $qtyRaw;
            }
            $cartQtyByVariant = [];
            foreach ($cartItems as $cartRow) {
                $cartQtyByVariant[(int) $cartRow->product_variant_id] = ($cartQtyByVariant[(int) $cartRow->product_variant_id] ?? 0) + (int) $cartRow->qty;
            }
            ksort($requestQtyByVariant);
            ksort($cartQtyByVariant);
            if ($requestQtyByVariant !== $cartQtyByVariant) {
                return CommonHelper::responseError(__('cart_total_changed_refresh_cart'));
            }


            foreach ($item_arr as $key => $item) {
                $variant = ProductVariant::where("id", $item)->first();

                // Check if the variant exists
                if (empty($variant)) {
                    return CommonHelper::responseError(__('found_one_or_more_items_in_order_is_not_available_for_order'));
                }

                // Ensure the requested quantity is correctly retrieved
                $requested_qty = $quantity_arr[$key] ?? 1; // Default to 1 if missing

                // Check stock availability
                if (!ProductHelper::isItemAvailableWithStock(null, $item, $requested_qty)) {
                    return CommonHelper::responseError(__('low_stock_only_available_for', ['stock' => $variant->stock, 'product' => $variant->product->name]));
                }
            }

            $item_details = CommonHelper::getProductByVariantId($item_arr);

            // The cart total is sent by the app. If it was priced with the default-region tax while
            // this delivery address has a different rate, the order would be saved with a total that
            // does not match its items. Ask the app to refresh the cart with ?address_id= instead.
            if (\App\Services\TaxService::hasContext()) {
                $variantIds = array_map('intval', $item_arr);
                $withRegion = ProductHelper::getTaxableAmountsBatch($variantIds, true);
                $withDefault = ProductHelper::getTaxableAmountsBatch($variantIds, false);
                $expectedRegion = 0;
                $expectedDefault = 0;
                foreach ($variantIds as $k => $vid) {
                    $q = floatval($quantity_arr[$k] ?? 1);
                    $expectedRegion += floatval($withRegion[$vid]->taxable_amount ?? 0) * $q;
                    $expectedDefault += floatval($withDefault[$vid]->taxable_amount ?? 0) * $q;
                }
                if (abs($expectedRegion - $expectedDefault) > 0.05
                    && abs($total - $expectedDefault) <= 0.05
                    && abs($total - $expectedRegion) > 0.05) {
                    return CommonHelper::responseError(__('tax_changed_refresh_cart'));
                }
            }

            $totalTax = CommonHelper::calculateOrderTotalTax($item_details, $quantity_arr);
            $order_total_tax_amt = $totalTax['order_total_tax_amt'];
            $order_total_tax_per = $totalTax['order_total_tax_per'];

            $generate_otp = Setting::get_value("generate_otp");
            if ($generate_otp == 1) {
                $otp_number = random_int(100000, 999999);
            } else {
                $otp_number = 0;
            }

            /* check for wallet balance */
            if ($wallet_used == 'true') {
                $user_wallet_balance = auth()->user()->balance;
                if ($user_wallet_balance < $wallet_balance) {
                    return CommonHelper::responseError('insufficient_wallet_balance');
                }
            }

            /* check for minimum order amount */
            $min_order_amount = Setting::get_value("min_order_amount");
            if ($wallet_used == 'true') {
                $user_wallet_balance = auth()->user()->balance;
                if ($user_wallet_balance + $final_total < $min_order_amount) {
                    return CommonHelper::responseError(__('minimum_order_amount_is_amount', ['amount' => $min_order_amount]));
                }
            } else {
                if ($final_total < $min_order_amount) {
                    return CommonHelper::responseError(__('minimum_order_amount_is_amount', ['amount' => $min_order_amount]));
                }
            }

            // $wallet_used is the string 'true'/'false' (both truthy), so check the value: otherwise an
            // order saved a wallet amount that was never deducted, and cancelling it refunded that amount.
            $walletvalue = ($wallet_used == 'true') ? $wallet_balance : 0;
            $order_status = json_encode($status);


            if ($order_type == 'doorstep') {
                $seller_ids = array_values(array_unique(array_column($item_details->toArray(), "seller_id")));
                if (!CommonHelper::isDeliverableOrder($address_id, $latitude, $longitude, $seller_ids[0]) && !isDemoMode()) {
                    return CommonHelper::responseError(__('sorry_we_are_not_delivering_on_selected_address'));
                }
            }

            // "Courier charges" cities: the customer's pincode and items per seller (see CommonHelper::getAllDeliveryCharge)
            $courierContext = ['pincode' => (string) ($user_address->pincode ?? ''), 'units' => []];
            foreach ($item_details as $detail) {
                $courierContext['units'][$detail->seller_id] = ($courierContext['units'][$detail->seller_id] ?? 0) + (int) ($requestQtyByVariant[(int) $detail->id] ?? 1);
            }

            /* check for subscription */
            $subscription_id = null;
            $delivery_save_amount = 0;

            if ($order_type == 'doorstep' && $delivery_charge == 0) {
                $userSubscription = CommonHelper::getUserActiveSubscription($user_id);

                if ($userSubscription) {
                    $seller_ids = array_values(array_unique(array_column($item_details->toArray(), "seller_id")));

                    $originalDeliveryData = CommonHelper::getAllDeliveryCharge($latitude, $longitude, $seller_ids, $total, $courierContext);

                    if ($originalDeliveryData['status'] == 1 && isset($originalDeliveryData['data']['total_delivery_charge'])) {
                        $original_delivery_charge = $originalDeliveryData['data']['total_delivery_charge'];

                        $shouldApplySubscription = false;

                        if ($userSubscription->free_delivery_above === null) {
                            $shouldApplySubscription = true;
                        } else {
                            // Same rule as the cart: the items total against the plan's limit (not including the
                            // delivery charge, which with Courier charges is only known from the courier).
                            if ($total >= $userSubscription->free_delivery_above) {
                                $shouldApplySubscription = true;
                            }
                        }

                        if ($shouldApplySubscription) {
                            $subscription_id = $userSubscription->id;
                            $delivery_save_amount = $original_delivery_charge;
                        }
                    }
                }
            }

            // ---- Money check: the app sends total, delivery_charge and final_total, but the order (and the amount
            // the payment gateway is asked to charge) must not depend on the app's word. Recompute from the database
            // and refuse an order that is cheaper than it should be. The allowance (0.2 %, at least 0.50) only covers
            // rounding between the app's cart and this recalculation; paying MORE than the server figure is never refused.
            $serverItemsTotal = 0.0;
            foreach ($item_details as $key => $item) {
                $dp = (empty($item->discounted_price) || $item->discounted_price == "") ? 0 : $item->discounted_price;
                $tp = (empty($item->tax_percentage) || $item->tax_percentage == "") ? 0 : $item->tax_percentage;
                $unit = $dp != 0 ? ($dp + ($tp / 100) * $dp) : ($item->price + ($tp / 100) * $item->price);
                $serverItemsTotal += $unit * floatval($quantity_arr[$key] ?? 1);
            }
            // EM-137: the add-ons picked in the cart (priced by the server when the line was added) count too; the figure used to
            // leave them out, so an order could be sent with the add-on cost missing from `total`.
            foreach ($cartItems as $cartRow) {
                $serverItemsTotal += (float) ($cartRow->addon_price ?? 0) * (float) ($cartRow->qty ?? 1);
            }
            $allowance = max(0.5, 0.002 * $serverItemsTotal); // rounding only: 0.2 % (at least 0.50), it used to be 1 % (100 off a 10,000 cart)
            if ($total < $serverItemsTotal - $allowance) {
                Log::warning('placeOrder rejected: total below the server figure', ['user' => $user_id, 'sent' => $total, 'server' => round($serverItemsTotal, 2)]);
                return CommonHelper::responseError(__('cart_total_changed_refresh_cart'));
            }

            $serverDeliveryCharge = 0.0;
            if ($order_type == 'doorstep' && $subscription_id === null) {
                $deliveryCheck = CommonHelper::getAllDeliveryCharge($latitude, $longitude, array_values(array_unique(array_column($item_details->toArray(), "seller_id"))), $total, $courierContext);
                // Without a delivery charge the order cannot be priced: do not place it for free.
                if (is_array($deliveryCheck) && !empty($deliveryCheck['service_error'])) {
                    return CommonHelper::responseError('delivery_charge_not_available_try_again');
                }
                if (is_array($deliveryCheck) && ($deliveryCheck['status'] ?? 0) == 1 && isset($deliveryCheck['data']['total_delivery_charge'])) {
                    $serverDeliveryCharge = floatval($deliveryCheck['data']['total_delivery_charge']);
                }
            }
            if ($order_type == 'doorstep' && $delivery_charge < $serverDeliveryCharge - $allowance) {
                Log::warning('placeOrder rejected: delivery charge below the server figure', ['user' => $user_id, 'sent' => $delivery_charge, 'server' => $serverDeliveryCharge]);
                return CommonHelper::responseError(__('cart_total_changed_refresh_cart'));
            }

            $grossDue = $total + $delivery_charge + $additional_charges_total - floatval($promo_discount);
            if (floatval($walletvalue) > $grossDue + 0.01) {
                return CommonHelper::responseError(__('cart_total_changed_refresh_cart'));
            }
            // Payment method Wallet: the wallet pays the whole order. The server decides the amount (the gross due), checks
            // that the wallet covers it and debits exactly that; it used to take wallet_used / wallet_balance from the app,
            // so an order was stored as paid ("received") with an empty wallet and nothing debited.
            if ($payment_method === Transaction::$paymentTypeWallet) {
                $walletCover = round($grossDue, 2);
                if (round((float) auth()->user()->balance, 2) < $walletCover) {
                    return CommonHelper::responseError('insufficient_wallet_balance');
                }
                $wallet_used = 'true';
                $wallet_balance = $walletCover;
                $walletvalue = $walletCover;
                $final_total = 0.0;
            }
            $expectedFinal = max(0.0, $grossDue - floatval($walletvalue));
            if ($final_total < $expectedFinal - $allowance) {
                Log::warning('placeOrder rejected: final total below the server figure', ['user' => $user_id, 'sent' => $final_total, 'expected' => round($expectedFinal, 2)]);
                return CommonHelper::responseError(__('cart_total_changed_refresh_cart'));
            }

            // Business details for the invoice (read here; saved inside the order transaction).
            $businessCheckout = \App\Services\BusinessDetailsService::fromCheckout($request, (int) $user_id);

            /* insert data into order table */
            $orders_id = CommonHelper::generateOrderId();

            DB::beginTransaction();
            try {

                // Promo limits (first N users, N uses per user) are counted from the stored orders, so two orders placed at
                // once both saw room and both went through. The promo row is locked and the rule checked again inside the
                // transaction, so concurrent orders with the same code are handled one after the other.
                if (!empty($promo_code_id)) {
                    $lockedPromo = PromoCode::where('id', $promo_code_id)->lockForUpdate()->first();
                    $promoAgain = $lockedPromo ? CommonHelper::validatePromoCode($user_id, $lockedPromo->promo_code, $total) : null;
                    if (!$promoAgain || ($promoAgain['is_applicable'] ?? 0) == 0) {
                        DB::rollBack();
                        return CommonHelper::responseError($promoAgain['message'] ?? 'promo_code_not_found_2');
                    }
                }

                $order = new Order();
                $order->user_id = $user_id;
                $order->delivery_boy_id = 0;
                $order->transaction_id = 0;
                $order->orders_id = $orders_id;
                $order->otp = $otp_number;
                $order->mobile = $mobile;
                $order->order_note = $order_note;
                $order->total = $total;
                $order->remaining_total = $total;
                $order->delivery_charge = $delivery_charge;
                $order->subscription_id = $subscription_id;
                $order->delivery_save_amount = $delivery_save_amount;
                $order->tax_amount = $order_total_tax_amt;
                $order->tax_percentage = $order_total_tax_per;
                $order->wallet_balance = $walletvalue;
                $order->promo_code_id = $promo_code_id;
                $order->promo_code = $promo_code;
                $order->promo_discount = $promo_discount;
                if ($promo_cashback > 0 && \Illuminate\Support\Facades\Schema::hasColumn('orders', 'cashback_status')) {
                    $order->cashback_amount = $promo_cashback;
                    $order->cashback_status = \App\Services\PromoCashbackService::PENDING;
                }
                $order->final_total = $final_total;
                $order->remaining_final = $final_total;
                $order->payment_method = $payment_method;
                $order->address = $address;
                $order->latitude = $latitude;
                $order->longitude = $longitude;
                $order->delivery_time = $delivery_time;
                // Remember Quick Delivery orders (auto-assign starts the driver offer at Received for them).
                $slotModuleId = \App\Models\Order::getCurrentModuleId() ?: 1;
                $order->slot_type = ($order_type == 'doorstep'
                    && in_array(Setting::get_value('time_slots_is_enabled_' . $slotModuleId), [1, '1', true, 'true'], true)
                    && Setting::effectiveTimeSlotType($slotModuleId) === 'express') ? 'express' : null;
                $order->status = $order_status;
                $order->active_status = $active_status;
                $order->order_from = $order_from;
                $order->pincode_id = $pincode_id;
                $order->area_id = $area_id;
                $order->address_id = $address_id;
                $order->order_type = $order_type;
                $order->pickup_address = $pickup_address;
                $order->additional_charges = json_encode($additional_charges);
                \App\Services\BusinessDetailsService::applyCheckout($order, $businessCheckout, (int) $user_id);

                $prescriptionImagesPath = [];

                $order->save();

                $order_id = $order->id;
                if ($order_id == "") {
                    return CommonHelper::responseError(__('order_can_not_place_due_to_some_reason_try_again_after_some_time'));
                }
                /* process wallet balance */
                $user_wallet_balance = $user->balance;
                /* process each product in order from variants of products */
                $orderItemsMap = [];
                $commissionResolver = new \App\Services\CommissionResolver();
                foreach ($item_details as $key => $item) {
                    $product_id = $item->product_id;
                    $product_name = $item->product_name;
                    $measurement = $item->measurement;
                    $variant_name = optional($item->attributeValue)->value ?? ($measurement . ' ' . $item->short_code);
                    $product_variant_id = $item->id;
                    $stock_unit_id = $item->stock_unit_id;
                    $price = $item->price;
                    $discounted_price = (empty($item->discounted_price) || $item->discounted_price == "") ? 0 : $item->discounted_price;
                    $is_unlimited_stock = $item->is_unlimited_stock;
                    $type = $item->product_type;

                    $total_stock = $item->stock;
                    $quantity = $quantity_arr[$key];
                    $tax_title = $item->tax_title;
                    $seller_id = (!empty($item->seller_id)) ? $item->seller_id : "";
                    $tax_percentage = (empty($item->tax_percentage) || $item->tax_percentage == "") ? 0 : $item->tax_percentage;
                    $tax_amt = $discounted_price != 0 ? (($tax_percentage / 100) * $discounted_price) : (($tax_percentage / 100) * $price);
                    $sub_total = $discounted_price != 0 ? ($discounted_price + ($tax_percentage / 100) * $discounted_price) * $quantity : ($price + ($tax_percentage / 100) * $price) * $quantity;

                    $neworder_id = $order_id;
                    $tax_amount = $tax_amt;
                    $order_sub_total = $sub_total;
                    $order_item_status = json_encode($status);

                    $order_item = new OrderItem();
                    $order_item->user_id = $user_id;
                    $order_item->order_id = $neworder_id;

                    $order_item->orders_id = $orders_id;

                    $order_item->product_name = $product_name;
                    $order_item->variant_name = $variant_name;
                    // Snapshot the image too - see getProductByVariantId()'s resolved_image -
                    // otherwise deleting the variant later leaves this order with no image at all
                    // (its image only ever lived behind a live join).
                    $order_item->image = $item->resolved_image ?? null;
                    $order_item->product_id = $product_id;
                    $order_item->product_variant_id = $product_variant_id;
                    $order_item->quantity = $quantity;

                    $order_item->price = $price;
                    $order_item->discounted_price = $discounted_price;

                    $order_item->tax_amount = $tax_amount;
                    $order_item->tax_percentage = $tax_percentage;
                    $order_item->tax_breakdown = !empty($item->tax_breakdown)
                        ? \App\Services\TaxService::breakdownAmounts($item->tax_breakdown, (float) ($discounted_price != 0 ? $discounted_price : $price))
                        : null;
                    $order_item->sub_total = $order_sub_total;
                    $order_item->status = $order_item_status;
                    $order_item->active_status = $active_status;
                    $order_item->seller_id = $seller_id;

                    // Snapshot the seller's commission % now: the wallet credit uses this value, so a later
                    // admin rate change does not change what this order settles at.
                    $order_item->commission_percentage = $seller_id !== ''
                        ? \App\Models\Seller::withoutGlobalScopes()->where('id', $seller_id)->value('commission')
                        : null;

                    // Snapshot the product's return/cancel policy as it stands right now, so a
                    // later edit to the product's policy can't retroactively change eligibility
                    // for this order.
                    $order_item->return_status = $item->return_status;
                    $order_item->return_days = $item->return_days;
                    $order_item->cancelable_status = $item->cancelable_status;
                    $order_item->till_status = $item->till_status;

                    // Carry the picked addons (and their server-computed price, set when the
                    // line was added to cart) forward onto the order - previously this data was
                    // dropped entirely at checkout since order_items had nowhere to store it.
                    $matchedCartRow = !empty($cartRowsByVariantId[$product_variant_id])
                        ? array_shift($cartRowsByVariantId[$product_variant_id])
                        : null;
                    $order_item->selected_addon_ids = $matchedCartRow->selected_addon_ids ?? null;
                    $order_item->addon_price = $matchedCartRow->addon_price ?? 0;

                    // sub_total is the line's invoiced amount (already includes tax per the
                    // formula above) - fold in addon cost too so it matches the doc's own line
                    // total rule ((unit + addon_price) * qty) and reconciles with the order-level
                    // total, which the app already computed inclusive of addon cost at checkout.
                    // price/discounted_price stay pure product price, same as tax not being
                    // baked into them either - only sub_total (the "Amount" column) changes.
                    $order_item->sub_total += $order_item->addon_price * $quantity;

                    // Category-wise commission: resolve the % once, now, and keep it on the line. It is a % of the
                    // taxable value (price or discounted price plus addons, times quantity, without tax).
                    if ($seller_id !== '') {
                        $productRow = \App\Models\Product::withoutGlobalScope('module')->where('id', $product_id)->first(['category_id']);
                        $snap = $commissionResolver->resolve((int) $seller_id, (int) ($productRow->category_id ?? 0));
                        $commissionBase = round((($discounted_price != 0 ? $discounted_price : $price) + $order_item->addon_price) * $quantity, 2);
                        $order_item->commission_percentage = $snap['rate'];
                        $order_item->commission_rule_id = $snap['rule_id'];
                        $order_item->commission_source = $snap['source'];
                        $order_item->commission_category_id = $snap['category_id'];
                        $order_item->commission_base = $commissionBase;
                        $order_item->commission_amount = \App\Services\CommissionResolver::fee($commissionBase, $snap['rate']);
                    }

                    $order_item->save();

                    $orderItemsMap[$product_variant_id] = $order_item->id;

                    /* here $is_unlimited_stock  0 = Limited and 1 = Unlimited */
                    if ($is_unlimited_stock != 1) {
                        // Row lock and a fresh read: the stock checked before the transaction may have been taken by an order
                        // placed since, so two buyers of the last unit could both pass and the stock went below zero.
                        $product_variant = ProductVariant::where("id", $product_variant_id)->lockForUpdate()->first();
                        $total_stock = $product_variant ? $product_variant->stock : 0;
                        $needed = $type == 'loose' ? ($measurement * $quantity) : $quantity;
                        if (!$product_variant || $total_stock < $needed) {
                            DB::rollBack();
                            return CommonHelper::responseError(__('low_stock_only_available_for', ['stock' => max(0, (float) $total_stock), 'product' => $product_name]));
                        }
                        if ($type == 'packet') {
                            $stock = $total_stock - $quantity;
                            $product_variant->stock = $stock;
                            $product_variant->save();

                            $updatedVariants[] = $product_variant;

                            if ($product_variant->stock <= 0) {
                                $product_variant->status = 0; // here status 0 => "Sold Out" & 1 => "Available"
                                $product_variant->save();
                            }
                        } elseif ($type == 'loose') {
                            $stock = max(0, $total_stock - ($measurement * $quantity));
                            // Update main product variant stock
                            $product_variant->stock = $stock;
                            if ($stock <= 0) {
                                $product_variant->status = 0; // 0 => "Sold Out"
                            }
                            $product_variant->save();

                            $updatedVariants[] = $product_variant;
                            ProductVariant::where("product_id", $product_id)
                                ->where("stock_unit_id", $stock_unit_id) // Only same unit type
                                ->where("id", '!=', $product_variant_id) // Exclude current variant
                                ->update([
                                    'stock' => $stock,
                                    'status' => $stock <= 0 ? 0 : 1 // 0 => "Sold Out", 1 => "Available"
                                ]);
                        }
                    }
                }

                if (!empty($groupedPrescriptions)) {
                    foreach ($groupedPrescriptions as $gp) {
                        $groupImagePaths = [];
                        foreach ($gp['files'] as $file) {
                            // Prescriptions are medical documents: private storage, random name.
                            $path = \App\Helpers\MediaStorage::putPrivate('orders/prescriptions', $file);
                            $groupImagePaths[] = $path;
                            $prescriptionImagesPath[] = $path;
                        }

                        foreach ($groupImagePaths as $imagePath) {
                            $orderPrescriptionId = DB::table('order_prescriptions')->insertGetId([
                                'order_id' => $order_id,
                                'image' => $imagePath,
                                'created_at' => now(),
                                'updated_at' => now()
                            ]);

                            foreach ($gp['variant_ids'] as $vId) {
                                if (isset($orderItemsMap[$vId])) {
                                    DB::table('order_prescription_items')->insert([
                                        'order_prescription_id' => $orderPrescriptionId,
                                        'order_item_id' => $orderItemsMap[$vId],
                                        'created_at' => now(),
                                        'updated_at' => now()
                                    ]);
                                }
                            }
                        }
                    }

                    if (!empty($prescriptionImagesPath)) {
                        $order->prescription_images = json_encode(array_values(array_unique($prescriptionImagesPath)));
                        $order->save();
                    }
                }

                // Seller-wise invoices (setting on, One Seller Cart off, 2+ sellers): one invoice per seller, "<no>-1, -2...".
                // Never blocks the order: without the rows it simply prints as one invoice, as before.
                try {
                    \App\Services\SellerInvoiceSplit::recordAtCheckout($order);
                } catch (\Throwable $e) {
                    Log::error('[SellerInvoiceSplit] order ' . $order->id . ' not split: ' . $e->getMessage());
                }

                if ($wallet_used == 'true' && ($payment_method == Transaction::$paymentTypeCod || $payment_method == Transaction::$paymentTypeWallet)) {
                    /* deduct the balance & set the wallet transaction only for COD/Wallet payments.
                       For online payments, wallet is deducted after payment confirmation in addTransaction or webhppk */
                    // Locked read-check-write: two orders placed at once can no longer both pass on one balance.
                    if (!PaymentGuard::debitWallet((int) $user_id, (float) $wallet_balance)) {
                        DB::rollBack();
                        return CommonHelper::responseError('insufficient_wallet_balance');
                    }
                    CommonHelper::addWalletTransaction($order_id, 0, $user_id, 'debit', $wallet_balance, 'wallet_used_against_order_placement', 1, $payment_method);
                }

                DB::commit();
            } catch (\Exception $e) {
                DB::rollBack();
                throw $e;
                return CommonHelper::responseError(__('could_not_place_order_try_again'));
            }

            // Track platform usage for every placed order (not just online-paid ones via
            // addTransaction) - COD/wallet orders never call addTransaction, so without this
            // the Platform Usage dashboard stays empty regardless of real order volume.
            if ($request->device_type) {
                try {
                    AppUsage::create([
                        'order_id' => $order->id,
                        'device_type' => $request->device_type,
                        'app_version' => $request->app_version ?? '',
                    ]);
                } catch (\Exception $e) {
                    Log::error("Place order AppUsage error :", [$e->getMessage()]);
                }
            }

            if (!empty($order) && $payment_method == Transaction::$paymentTypeCod || $payment_method == Transaction::$paymentTypeWallet) {
                try {
                    dispatch(function () use ($order) {
                        // Panel notification first, in its own guard: a failure in the push/email
                        // below must never stop super admin / seller / delivery boy panel notifications.
                        try {
                            // Send notifications to super admin (role_id=1) and sellers (role_id=3) whose items are in the order
                            CommonHelper::sendOrderNotificationsToAdmins($order, 'new_order', $order->delivery_boy_id ?? null);
                        } catch (\Throwable $e) {
                            Log::error("Place order panel notification error :", [$e->getMessage()]);
                        }
                        try {
                            //push notification 
                            CommonHelper::sendNotificationOrderStatus($order);
                        } catch (\Throwable $e) {
                            Log::error("Place order push notification error :", [$e->getMessage()]);
                        }
                    })->afterResponse();
                } catch (\Exception $e) {
                    Log::error("Place orderNotification error :", [$e->getMessage()]);
                }
                try {

                    Log::info("Place order send mail :", [$order]);
                    dispatch(new SendEmailJob($order))->afterResponse();
                } catch (\Exception $e) {
                    Log::error("Place order Send mail error :", [$e->getMessage()]);
                }

                //Place Order Send SMS - off the request path (provider call + mail are slow)
                try {
                    dispatch(function () use ($order) {
                        CommonHelper::sendSmsOrderStatus($order, $order->active_status);
                    })->afterResponse();
                } catch (\Exception $e) {
                    Log::error("Place order SMS error :", [$e->getMessage()]);
                }
            }

            try {
                // Low-stock emails hit SMTP per seller - keep them off the request path too.
                dispatch(function () use ($updatedVariants) {
                    try {
                        CommonHelper::sendLowStockNotification($updatedVariants);
                    } catch (\Exception $e) {
                        Log::channel('low_stock_mail')->info("Low stock notification error: " . $e->getMessage());
                    }
                })->afterResponse();
            } catch (\Exception $e) {
                Log::channel('low_stock_mail')->info("Low stock notification error: " . $e->getMessage());
            }

            if ($payment_method == Transaction::$paymentTypeCod || $payment_method == Transaction::$paymentTypeWallet) {
                $order_status = array();
                $order_status['order_id'] = $order->id;
                $order_status['order_item_id'] = 0;
                $order_status['status'] = ($order_type == 'selfpickup') ? OrderStatusList::$selfPickupPending : OrderStatusList::$received;
                $order_status['created_by'] = $user_id;
                $order_status['user_type'] = OrderStatus::$userTypeUser;
                CommonHelper::setOrderStatus($order_status);
                // Spin the wheel / scratch card for this order (when Settings > Rewards allows it).
                $rewardOrderId = (int) $order->id;
                DB::afterCommit(function () use ($rewardOrderId) {
                    $placed = Order::withoutGlobalScopes()->find($rewardOrderId);
                    if ($placed) {
                        app(\App\Services\RewardService::class)->onOrderPlaced($placed);
                    }
                });
                // The reward hook above has run (no transaction is open); scratch_card is the card this order earned, or null.
                return CommonHelper::responseSuccessWithData(__('order_placed_successfully'), ['scratch_card' => \App\Services\RewardService::pullEarnedCard()]);
            } else {
                return CommonHelper::responseWithData(['order_id' => $order->id]);
            }
        } catch (\Exception $e) {
            Log::error("Place order error :", [$e->getMessage()]);
            return CommonHelper::responseError(__('could_not_place_order_try_again'));
        }
    }

    /** The customer asks for a new delivery OTP for their own order (at most 3 an hour per order). */
    public function regenerateDeliveryOtp(Request $request)
    {
        $validator = Validator::make($request->all(), ['order_id' => 'required|integer']);
        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }
        $order = Order::where('id', $request->order_id)->where('user_id', auth()->id())->first();
        if (!$order) {
            return CommonHelper::responseError('order_not_found');
        }
        $closed = [OrderStatusList::$paymentPending, OrderStatusList::$delivered, OrderStatusList::$cancelled, OrderStatusList::$returned, OrderStatusList::$selfPickupPicked];
        if (empty($order->otp) || in_array((int) $order->active_status, array_map('intval', $closed), true)) {
            return CommonHelper::responseError('delivery_otp_cannot_be_changed');
        }
        $key = 'regen_delivery_otp:' . $order->id;
        if (\Illuminate\Support\Facades\RateLimiter::tooManyAttempts($key, 3)) {
            return CommonHelper::responseError('too_many_attempts_try_again_later');
        }
        \Illuminate\Support\Facades\RateLimiter::hit($key, 3600);
        $otp = CommonHelper::regenerateDeliveryOtp($order);
        return CommonHelper::responseWithData(['otp' => $otp]);
    }

    public function deletePaymentPendingOrder(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'order_id' => 'required'
        ]);
        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }

        $order = Order::find($request->order_id);
        $user = auth()->user();
        $user_wallet_balance = $user->balance;

        // A customer may only delete their own payment-pending order.
        if (empty($order) || (int) $order->user_id !== (int) $user->id) {
            return CommonHelper::responseError('order_not_found_4');
        }

        if ($order->active_status != OrderStatusList::$paymentPending) {
            $statusName = OrderStatusList::where('id', $order->active_status)->value('status');
            return CommonHelper::responseError(__('now_you_order_status_is_status', ['status' => $statusName]));
        }

        DB::beginTransaction();
        try {
            // Lock the order and re-check under the lock: two parallel delete calls must not both
            // pass the check and put the same stock back twice.
            $order = Order::where('id', $order->id)->lockForUpdate()->first();
            if (!$order || (int) $order->active_status !== (int) OrderStatusList::$paymentPending) {
                DB::rollBack();
                return CommonHelper::responseError('order_not_found_4');
            }

            // Items that were already cancelled / returned have already put their stock back.
            $orderItems = OrderItem::where('order_id', $order->id)
                ->whereNotIn('active_status', [OrderStatusList::$cancelled, OrderStatusList::$returned])->get();

            OrderItem::where('order_id', $order->id)->delete();

            foreach ($orderItems as $item) {
                \App\Services\OrderStockService::restoreItem($item);
            }
            $order->delete();

            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            Log::info("Error : " . $e->getMessage());
            throw $e;
            return CommonHelper::responseError(__('something_went_wrong'));
        }
        return CommonHelper::responseSuccess(__('order_deleted_successfully'));
    }

    public function initiateTransaction(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'payment_method' => 'required',
            'type' => 'required|string|max:50',
            'order_id' => 'required_if:type,order',
            'wallet_amount' => 'required_if:type,wallet|nullable|numeric|min:1',
            'subscription_plan_id' => 'required_if:type,subscription',
        ]);

        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }
        if ($request->type == 'order') {
            // only the customer who owns the order may start a payment for it
            $order = Order::with('user')->where('id', $request->order_id)
                ->where('user_id', auth()->id())
                ->first();
            if (!$order) {
                return CommonHelper::responseError('order_not_found_5');
            }
            // Only a payment-pending order may start (or switch) an online payment. Never rewrite the
            // method of an order that is already received/paid, or COD can be flipped to "online" and
            // cancelled for a full wallet refund.
            if ((int) $order->active_status !== (int) OrderStatusList::$paymentPending) {
                return CommonHelper::responseError('payment_can_only_be_started_for_a_payment_pending_order');
            }
        }
        if ($request->type == 'subscription') {
            // Check if user already has an active subscription
            $user = auth()->user();
            if ($user) {
                $activeSubscription = CommonHelper::getUserActiveSubscription($user->id);
                if ($activeSubscription) {
                    return CommonHelper::responseError('you_already_have_an_active_subscription_please_wait_for_it_to_expire_before_purc');
                }
            }

            $subscriptionPlan = SubscriptionPlan::where('id', $request->subscription_plan_id)
                ->where('status', 1)
                ->first();
            if (!$subscriptionPlan) {
                return CommonHelper::responseError('subscription_plan_not_found_or_inactive');
            }
        }

        // Calculate subscription amount if type is subscription
        $subscription_amount = 0;
        if ($request->type == 'subscription') {
            // Get amount from subscription plan (discounted_price if available, else price)
            $subscription_amount = $subscriptionPlan->discounted_price ?? $subscriptionPlan->price;
        }

        $out['payment_method'] = $request->payment_method;

        $transaction_id = "";

        //Wallet payment for subscription
        // Wallet payment for subscription: check balance, deduct and create transaction + subscription (no redirect)
        if ($request->type == 'subscription' && ($request->payment_method == 'Wallet' || $request->payment_method == Transaction::$paymentTypeWallet)) {
            $user = auth()->user();
            $user_balance = (float) ($user->balance ?? 0);
            $subscription_amount = (float) $subscription_amount;

            if ($user_balance < $subscription_amount) {
                return CommonHelper::responseError('insufficient_wallet_balance');
            }

            // Debit, ledger row, transaction and subscription are one unit: a failure part-way used to leave the wallet debited
            // with no subscription. The debit is a locked check-and-debit (two requests at once cannot both pass).
            try {
                $walletSubscribed = DB::transaction(function () use ($user, $subscription_amount, $subscriptionPlan) {
                    if (!PaymentGuard::debitWallet((int) $user->id, (float) $subscription_amount)) {
                        return false;
                    }
                    CommonHelper::addWalletTransaction(0, 0, $user->id, 'debit', $subscription_amount, 'wallet_used_for_subscription');

                    Transaction::create([
                        'user_id' => $user->id,
                        'order_id' => 0,
                        'type' => Transaction::$typeWallet,
                        'txn_id' => 'wallet-sub-' . $user->id . '-' . time(),
                        'payu_txn_id' => '',
                        'amount' => $subscription_amount,
                        'status' => Transaction::$statusSuccess,
                        'message' => 'txn_subscription_payment_via_wallet',
                        'transaction_date' => date('Y-m-d H:i:s'),
                    ]);

                    UserSubscription::create([
                        'user_id' => $user->id,
                        'plan_id' => $subscriptionPlan->id,
                        'plan_name' => $subscriptionPlan->name,
                        'price_paid' => $subscription_amount,
                        'discounted_price' => $subscriptionPlan->discounted_price,
                        'free_delivery_above' => $subscriptionPlan->free_delivery_above,
                        'start_date' => now()->toDateString(),
                        'end_date' => now()->addDays($subscriptionPlan->days - 1)->toDateString(),
                        'status' => 'active'
                    ]);
                    return true;
                });
            } catch (\Throwable $e) {
                Log::error('Wallet subscription failed and was rolled back: ' . $e->getMessage());
                return CommonHelper::responseError('something_went_wrong');
            }
            if (!$walletSubscribed) {
                return CommonHelper::responseError('insufficient_wallet_balance');
            }

            return CommonHelper::responseSuccess('subscription_activated_successfully');
        }
        //end of Wallet payment for subscription
        if ($request->payment_method == "Razorpay") {

            Log::error("payment_method = " . $request->payment_method);

            $transaction_id = TransactionHelper::createOrderonRazorpay($request->type, $request->order_id ?? 0, $request->wallet_amount ?? 0, $subscription_amount);
            if ($transaction_id == "") {
                return CommonHelper::responseError('error_while_communicating_with_razorpay_server');
            }
        } else if ($request->payment_method == "Paypal") {

            $user_id = auth()->user()->id;
            if ($request->type == 'order') {
                $order_id = $request->order_id;
                $order = Order::where('id', $order_id)->first();

                if (!empty($order)) {
                    if ($request->request_from == 'website') {
                        $out['paypal_redirect_url'] = url('customer/paypal_payment_url?user_id=' . $user_id . '&order_id=' . $order_id . '&type=order&request_from=website');
                    } else {
                        $out['paypal_redirect_url'] = url('customer/paypal_payment_url?user_id=' . $user_id . '&order_id=' . $order_id . '&type=order');
                    }
                }
            } elseif ($request->type == 'wallet') {
                if ($request->request_from == 'website') {
                    $out['paypal_redirect_url'] = url('customer/paypal_payment_url?user_id=' . $user_id . '&wallet_amount=' . $request->wallet_amount . '&type=wallet&request_from=website');
                } else {
                    $out['paypal_redirect_url'] = url('customer/paypal_payment_url?user_id=' . $user_id . '&wallet_amount=' . $request->wallet_amount . '&type=wallet');
                }
            } elseif ($request->type == 'subscription') {
                if ($request->request_from == 'website') {
                    $out['paypal_redirect_url'] = url('customer/paypal_payment_url?user_id=' . $user_id . '&subscription_plan_id=' . $request->subscription_plan_id . '&subscription_amount=' . $subscription_amount . '&type=subscription&request_from=website');
                } else {
                    $out['paypal_redirect_url'] = url('customer/paypal_payment_url?user_id=' . $user_id . '&subscription_plan_id=' . $request->subscription_plan_id . '&subscription_amount=' . $subscription_amount . '&type=subscription');
                }
            }
        } else if ($request->payment_method == "Paystack") {
            // Started here, not in the app: the reference and the metadata (type, user, order) are ours, and
            // addTransaction later accepts only a payment that carries them.
            $psUser = auth()->user();
            $psAmount = $request->type == 'order' ? (float) $order->final_total
                : ($request->type == 'wallet' ? (float) $request->wallet_amount : (float) $subscription_amount);
            if ($psAmount <= 0) {
                return CommonHelper::responseError('invalid_amount');
            }
            $psReference = 'ps-' . $request->type . '-' . ($request->type == 'order' ? $order->id : $psUser->id) . '-' . bin2hex(random_bytes(6));
            $psPayload = [
                'email' => !empty($psUser->email) ? $psUser->email : ('user' . $psUser->id . '@' . (parse_url(config('app.url'), PHP_URL_HOST) ?: 'example.com')),
                'amount' => (int) round($psAmount * 100),
                'reference' => $psReference,
                // Paystack sends the customer here when the payment ends; the app closes its web view on this URL.
                'callback_url' => url('paystack/callback'),
                'metadata' => [
                    'type' => $request->type,
                    'user_id' => (string) $psUser->id,
                    'order_id' => $request->type == 'order' ? (string) $order->id : '',
                    'subscription_plan_id' => $request->type == 'subscription' ? (string) $request->subscription_plan_id : '',
                ],
            ];
            $psCurrency = Setting::get_value('paystack_currency_code');
            if (!empty($psCurrency)) {
                $psPayload['currency'] = $psCurrency;
            }
            $psResponse = (new Paystack())->initialize_transaction($psPayload);
            if (!$psResponse || empty($psResponse['data']['access_code'])) {
                return CommonHelper::responseError('error_while_communicating_with_paystack_server');
            }
            $transaction_id = $psResponse['data']['reference'] ?? $psReference;
            $out['access_code'] = $psResponse['data']['access_code'];
            $out['authorization_url'] = $psResponse['data']['authorization_url'] ?? '';
            $out['callback_url'] = $psPayload['callback_url'];
        } else if ($request->payment_method == "Stripe") {

            Log::error("payment_method = " . $request->payment_method);

            if ($request->type == 'order') {
                $order_id = $request->order_id;
                $order = Order::where('id', $order_id)->first();

                if (!empty($order)) {
                    $response = TransactionHelper::createOrderOnStripe($order->final_total, 'order', $order->id);
                }
            } elseif ($request->type == 'wallet') {
                $response = TransactionHelper::createOrderOnStripe($request->wallet_amount, 'wallet');
            } elseif ($request->type == 'subscription') {
                $response = TransactionHelper::createOrderOnStripe($subscription_amount, 'subscription', 0, $request->subscription_plan_id);
            }

            if ($response == "") {
                return CommonHelper::responseError('error_while_communicating_with_stripe_server');
            }
            $out = $response->toArray();
        } else  if ($request->payment_method == "Midtrans") {
            $midtrans_redirect_url = TransactionHelper::createOrderonMidtrans($request->type, $request->order_id ?? 0, $request->wallet_amount ?? 0, $subscription_amount, $request->subscription_plan_id ?? 0);
            if (empty($midtrans_redirect_url) || empty($midtrans_redirect_url['snapToken'])) {
                \Illuminate\Support\Facades\Log::error("Midtrans transaction initiation failed. Helper response: " . json_encode($midtrans_redirect_url));
                return CommonHelper::responseError('error_while_communicating_with_midtrans_server');
            }

            // Return the URL for redirection
            return CommonHelper::responseWithData($midtrans_redirect_url);
        } else  if ($request->payment_method == "Phonepe") {
            $phonepay_data = TransactionHelper::createOrderonPhonepe($request->type, $request->order_id ?? 0, $request->wallet_amount ?? 0, $subscription_amount, $request->subscription_plan_id ?? 0);
            if ($phonepay_data == "") {
                return CommonHelper::responseError('error_while_communicating_with_phonepe_server');
            }
            // Return the URL for redirection
            return $phonepay_data;
        } else  if ($request->payment_method == "Cashfree") {
            $cashfree_redirect_url = TransactionHelper::createOrderonCashfree($request->type, $request->order_id ?? 0, $request->wallet_amount ?? 0, $subscription_amount, $request->subscription_plan_id ?? 0);
            if ($cashfree_redirect_url == "") {
                return CommonHelper::responseError('error_while_communicating_with_cashfree_server');
            }
            // Return the URL for redirection
            return CommonHelper::responseWithData($cashfree_redirect_url);
        } else  if ($request->payment_method == "Paytabs") {
            $paytabs_redirect_url = TransactionHelper::createOrderonPaytabs($request->type, $request->order_id ?? 0, $request->wallet_amount ?? 0, $subscription_amount, $request->subscription_plan_id ?? 0);

            if (empty($paytabs_redirect_url)) {
                return CommonHelper::responseError('error_while_communicating_with_paytabs_server');
            }
            if (!empty($paytabs_redirect_url['error'])) {
                return CommonHelper::responseError($paytabs_redirect_url['message'] ?? "Error while communicating with Paytabs server");
            }
            // Return the URL for redirection
            return CommonHelper::responseWithData($paytabs_redirect_url);
        } else if ($request->payment_method == "DPO") {
            $dpo_redirect_url = TransactionHelper::createOrderonDpo($request->type, $request->order_id ?? 0, $request->wallet_amount ?? 0, $subscription_amount, $request->subscription_plan_id ?? 0);

            if (empty($dpo_redirect_url) || !empty($dpo_redirect_url['error'])) {
                $errorMsg = $dpo_redirect_url['message'] ?? "Error while communicating with DPO server";
                return CommonHelper::responseError($errorMsg);
            }
            // Return the hosted payment page URL for redirection
            return CommonHelper::responseWithData($dpo_redirect_url);
        } else if ($request->payment_method == Transaction::$paymentTypeEchoPay) {
            if (Setting::get_value('echopay_payment_method') != 1) {
                return CommonHelper::responseError('invalid_payment_methods');
            }
            $epType = (string) $request->type;
            // The amount and the order are read from our database, never taken from the app.
            if ($epType === 'order') {
                $epOrder = Order::where('id', $request->order_id)->where('user_id', auth()->id())->first();
                if (!$epOrder || (int) $epOrder->active_status !== (int) \App\Models\OrderStatusList::$paymentPending) {
                    return CommonHelper::responseError('order_not_found_4');
                }
                [$epRef, $epAmount] = [(int) $epOrder->id, (float) $epOrder->final_total];
            } elseif ($epType === 'wallet') {
                [$epRef, $epAmount] = [0, (float) $request->wallet_amount];
            } elseif ($epType === 'subscription') {
                [$epRef, $epAmount] = [(int) $request->subscription_plan_id, (float) $subscription_amount];
            } else {
                return CommonHelper::responseError('invalid_payment_methods');
            }
            if ($epAmount <= 0 || $epAmount > 25000) {
                return CommonHelper::responseError('invalid_amount');
            }
            try {
                $epOut = app(\App\Services\EchoPay\EchoPayService::class)->initiate($epType, $epRef, $epAmount, auth()->user());
            } catch (\Throwable $e) {
                Log::error('EchoPay initiate failed: ' . $e->getMessage());
                return CommonHelper::responseError('error_while_communicating_with_echopay_server');
            }
            if ($epType === 'order') {
                $epOrder->payment_method = $request->payment_method;
                $epOrder->save();
            }
            return CommonHelper::responseWithData($epOut);
        } else {
            return CommonHelper::responseError('invalid_payment_methods');
        }
        if ($request->type == 'order') {
            $order->payment_method = $request->payment_method;
            $order->save();
        }

        // Store subscription plan info in output for reference
        if ($request->type == 'subscription') {
            $out['subscription_plan_id'] = $request->subscription_plan_id;
            $out['subscription_amount'] = $subscription_amount;
        }

        if ($transaction_id != "") {
            $out['transaction_id'] = $transaction_id;
        }
        return CommonHelper::responseWithData($out);
    }

    /*Paypal Start*/
    public function paypalPaymentUrl(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'user_id' => 'required',
            'type' => 'required|string|max:50',
            'order_id' => 'required_if:type,order',
            'wallet_amount' => 'required_if:type,wallet',
            'subscription_plan_id' => 'required_if:type,subscription',
        ]);

        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }

        $app_name = Setting::get_value('app_name');
        // This page is opened in a browser by the app without a token, so the ids in the query are all it has. It must not
        // build a payment form (and echo the customer's login email) for any user id / order id pair: the user must exist
        // and the order must be theirs, and the email is no longer written into the form.
        $user = User::where('id', $request->user_id)->first();
        if (!$user) {
            return CommonHelper::responseError('user_not_found');
        }
        if ($request->type == 'order') {
            $order = Order::withoutGlobalScope('module')->where('id', $request->order_id)->where('user_id', $user->id)->first();
            if (!$order) {
                return CommonHelper::responseError('invalid_order_id');
            }
            $order_amount = $order->final_total;
            $order_id = $order->id;
        } elseif ($request->type == 'wallet') {
            if (!is_numeric($request->wallet_amount) || (float) $request->wallet_amount <= 0) {
                return CommonHelper::responseError('invalid_amount');
            }
            $order_amount = round((float) $request->wallet_amount, 2);
            $order_id = 'wallet_recharge-' . $user->id;
        } elseif ($request->type == 'subscription') {
            $subscriptionPlan = SubscriptionPlan::where('id', $request->subscription_plan_id)
                ->where('status', 1)
                ->first();
            if (!$subscriptionPlan) {
                return CommonHelper::responseError('subscription_plan_not_found_2');
            }
            $order_amount = $subscriptionPlan->discounted_price ?? $subscriptionPlan->price;
            $order_id = 'subscription-' . $request->subscription_plan_id . '-' . $user->id;
        }

        if ($order_amount) {

            header("Content-Type: html");

            $data['user'] = $user;

            $data['payment_type'] = "paypal";

            $websiteUrl = Setting::where('variable', 'website_url')->value('value');
            $websiteUrl = trim($websiteUrl, '/');
            $returnURL = $request->request_from == 'website' ? url($websiteUrl . '/web-payment-status?amount=' . $order_amount . '&status=pending&type=wallet') : url('customer/paypal_redirect/pending');
            if ($request->type == 'order') {
                if ($request->request_from == 'website') {
                    $returnURL = url($websiteUrl . '/web-payment-status?amount=' . $order_amount . '&status=pending&type=order&order_id=' . $order_id);
                } else {
                    $returnURL = url('customer/paypal_redirect/pending');
                }
            } elseif ($request->type == 'wallet') {
                if ($request->request_from == 'website') {
                    $returnURL = url($websiteUrl . '/web-payment-status?amount=' . $order_amount . '&status=pending&type=wallet');
                } else {
                    $returnURL = url('customer/paypal_redirect/pending');
                }
            } elseif ($request->type == 'subscription') {
                if ($request->request_from == 'website') {
                    $returnURL = url($websiteUrl . '/web-payment-status?amount=' . $order_amount . '&status=pending&type=subscription&subscription_plan_id=' . $request->subscription_plan_id);
                } else {
                    $returnURL = url('customer/paypal_redirect/pending');
                }
            }
            $cancelURL = url('customer/paypal_redirect/fail');
            $pendingURL = url('customer/paypal_redirect/pending');
            $notifyURL = url('customer/ipn');
            $txn_id = time() . "-" . random_int(100000, 999999999);
            // Get current user ID from the session
            $userID = $data['user']['id'];
            //$order_id = $order_id;
            // The IPN reads only the user id (first part) and, for the React app, the item number (third part).
            $payeremail = '';
            // $userID = $data['user']->id;

            $paypal = new Paypal();
            // Add fields to paypal form
            $paypal->add_field('return', $returnURL);
            $paypal->add_field('pending', $pendingURL);
            $paypal->add_field('cancel_return', $cancelURL);
            $paypal->add_field('notify_url', $notifyURL);
            $paypal->add_field('item_name', $app_name);
            $paypal->add_field('custom', $userID . '|' . $payeremail);
            $paypal->add_field('item_number', $order_id);
            $paypal->add_field('amount', $order_amount);

            // Render paypal form
            $paypal->paypal_auto_form();
        }
    }

    public function paypalRedirect(Request $request)
    {
        $paypalInfo = $request->all();
        $website_url = config('app.website_url');

        Log::info("paypalRedirect : ", [$paypalInfo]);
        $order_status = Transaction::$statusFailed;
        if (!empty($paypalInfo) && isset($paypalInfo['payment_status']) && strtolower($paypalInfo['payment_status']) == "completed") {
            $response['error'] = false;
            $response['message'] = "Payment Completed Successfully";
            $response['data'] = $paypalInfo;
            $order_status = Transaction::$statusSuccess;
        } elseif (!empty($paypalInfo) && isset($paypalInfo['payment_status']) && strtolower($paypalInfo['payment_status']) == "authorized") {
            $response['error'] = false;
            $response['message'] = "Your payment is has been Authorized successfully. We will capture your transaction within 30 minutes, once we process your order. After successful capture coins wil be credited automatically.";
            $response['data'] = $paypalInfo;
            $order_status = Transaction::$statusSuccess;
        } elseif (!empty($paypalInfo) && isset($paypalInfo['payment_status']) && strtolower($paypalInfo['payment_status']) == "pending") {
            $response['error'] = false;
            $response['message'] = "Your payment is pending and is under process. We will notify you once the status is updated.";
            $response['data'] = $paypalInfo;
        } else {
            $response['error'] = true;
            $response['message'] = "Payment Cancelled / Declined ";
            $response['data'] = (isset($paypalInfo)) ? $paypalInfo : "";
        }

        echo "<html>
        <body>
        Redirecting...!
        </body>
        <script>
            //const parentOrigin = window.opener.location.origin;
            const parentOrigin = '" . $website_url . "';
            console.log('Parent origin:', parentOrigin);
            console.log('started')
            window.addEventListener('load', function(){
            console.log('loaded')
            window.opener.postMessage('" . $order_status . "',parentOrigin);
            window.close();
            });
        </script>
        </html>";
    }

    /** A failed run gives its claim back so PayPal's retry can finish the job. */
    public function ipn(Request $request)
    {
        try {
            return $this->processIpn($request);
        } catch (\Throwable $e) {
            PaymentGuard::releaseClaims();
            throw $e;
        }
    }

    private function processIpn(Request $request)
    {
        $paypalInfo = $request->all();

        if (!empty($paypalInfo)) {
            // Validate and get the ipn response
            $paypal = new Paypal();
            $ipnCheck = $paypal->validate_ipn($paypalInfo);
            // Check whether the transaction is valid
            if ($ipnCheck) {

                // PayPal retries IPNs until it gets a 200, so the same payment can arrive several times.
                // Without this a wallet top-up would be credited again on every retry.
                $ipnTxnId = $paypalInfo['txn_id'] ?? '';
                if ($ipnTxnId !== '' && ($paypalInfo['payment_status'] ?? '') == 'Completed' && (
                    Transaction::where('txn_id', $ipnTxnId)->exists() || WalletTransaction::where('txn_id', $ipnTxnId)->exists()
                )) {
                    Log::info("PayPal IPN: txn {$ipnTxnId} already processed, skipping.");
                    return response('OK', 200);
                }

                // "VERIFIED" only says the message came from PayPal, not that the money went to THIS store. Anyone can
                // make a payment on their own PayPal account and replay its IPN; so the receiver and the currency
                // must be ours, and below the amount must be what the order / plan costs.
                $storeEmail = strtolower(trim((string) Setting::get_value('paypal_business_email')));
                $receiver = strtolower(trim((string) ($paypalInfo['receiver_email'] ?? $paypalInfo['business'] ?? '')));
                $storeCurrency = strtoupper(trim((string) Setting::get_value('paypal_currency_code')));
                $ipnCurrency = strtoupper(trim((string) ($paypalInfo['mc_currency'] ?? '')));
                if ($storeEmail === '' || $receiver !== $storeEmail || ($storeCurrency !== '' && $ipnCurrency !== $storeCurrency)) {
                    Log::warning('PayPal IPN ignored: receiver or currency is not this store', ['receiver' => $receiver, 'currency' => $ipnCurrency]);
                    return response('OK', 200); // answer 200 so PayPal stops retrying
                }

                $userData = explode('|', $paypalInfo['custom'] ?? '');

                //for react app
                if (is_null($paypalInfo["item_number"]) && isset($userData[2])) {
                    $paypalInfo["item_number"] = $userData[2];
                }

                $order_id = $paypalInfo["item_number"];
                /* if its not numeric then it is for the wallet recharge */
                if (
                    $paypalInfo["payment_status"] == 'Completed' &&
                    !is_numeric($order_id) && strpos($order_id, "wallet_recharge") !== false
                ) {
                    $temp = explode("-", $order_id); /* Order ID format for wallet recharge >> wallet_recharge-{user_id}  */
                    if (isset($temp[1]) && is_numeric($temp[1]) && !empty($temp[1] && $temp[1] != '')) {
                        $user_id = $temp[1];
                    } else {
                        $user_id = 0;
                    }
                    $amount = $paypalInfo["mc_gross"];
                    /* IPN for user wallet recharge */
                    if (!is_numeric($amount) || (float) $amount <= 0 || $user_id <= 0 || !PaymentGuard::claim('paypal', (string) $paypalInfo['txn_id'])) {
                        return response('OK', 200);
                    }

                    $data['payment_type'] = "Paypal";
                    $data['user_id'] = $user_id;
                    $data['order_id'] = $order_id;
                    $data['type'] = "credit";
                    $data['txn_id'] = $paypalInfo["txn_id"];
                    $data['payu_txn_id'] = "";
                    $data['amount'] = $amount;
                    $data['status'] = Transaction::$statusSuccess;
                    $data['message'] = "Wallet successfully recharged.";
                    $data['transaction_date'] = date('Y-m-d H:i:s');
                    if ($data['status'] == WalletTransaction::$statusSuccess) {
                        // Ledger row and balance together. A failure rolls both back and gives the claim back, and PayPal
                        // gets a 500 so it sends the notification again (a 200 would end the retries with the money kept).
                        try {
                            $newBalance = DB::transaction(function () use ($data, $amount, $user_id) {
                                WalletTransaction::create($data);
                                return CommonHelper::addUserWalletBalance($amount, $user_id);
                            });
                        } catch (\Throwable $e) {
                            PaymentGuard::releaseClaims();
                            Log::error('PayPal IPN wallet recharge failed and was rolled back', ['txn' => $paypalInfo['txn_id'] ?? null, 'error' => $e->getMessage()]);
                            return response('Error', 500);
                        }
                        $data['user_balance'] = $newBalance;
                        return CommonHelper::responseSuccessWithData('amount_added_in_wallet_successfully', $data);
                    } else {
                        return CommonHelper::responseError('transaction_failed_please_try_again');
                    }
                } elseif (
                    $paypalInfo["payment_status"] == 'Completed' &&
                    !is_numeric($order_id) && strpos($order_id, "subscription") !== false
                ) {
                    /* IPN for subscription payment */
                    $temp = explode("-", $order_id); /* Order ID format for subscription >> subscription-{plan_id}-{user_id}  */
                    $subscription_plan_id = isset($temp[1]) && is_numeric($temp[1]) ? $temp[1] : 0;
                    $user_id = isset($temp[2]) && is_numeric($temp[2]) ? $temp[2] : 0;

                    if ($subscription_plan_id > 0 && $user_id > 0) {
                        $subscriptionPlan = SubscriptionPlan::where('id', $subscription_plan_id)
                            ->where('status', 1)
                            ->first();

                        if ($subscriptionPlan) {
                            $subscription_amount = $subscriptionPlan->discounted_price ?? $subscriptionPlan->price;

                            if (!PaymentGuard::amountMatches($paypalInfo['mc_gross'] ?? null, PaymentGuard::planAmount($subscriptionPlan))
                                || !PaymentGuard::claim('paypal', (string) $paypalInfo['txn_id'])) {
                                Log::warning('PayPal IPN ignored: amount does not match the plan or already processed');
                                return response('OK', 200);
                            }

                            // Create transaction record
                            $data['transaction_type'] = 'Transaction';
                            $data['user_id'] = $user_id;
                            $data['order_id'] = 0;
                            $data['type'] = 'paypal';
                            $data['txn_id'] = $paypalInfo["txn_id"];
                            $data['payu_txn_id'] = "";
                            $data['amount'] = $subscription_amount;
                            $data['status'] = Transaction::$statusSuccess;
                            $data['message'] = "Subscription payment";
                            $data['transaction_date'] = date('Y-m-d H:i:s');
                            // Transaction row and subscription together; a failure rolls back, releases the claim and
                            // answers 500 so PayPal retries.
                            try {
                                $userSubscription = DB::transaction(function () use ($data, $subscriptionPlan, $user_id, $subscription_amount) {
                                    Transaction::create($data);
                                    return UserSubscription::create([
                                        'user_id' => $user_id,
                                        'plan_id' => $subscriptionPlan->id,
                                        'plan_name' => $subscriptionPlan->name,
                                        'price_paid' => $subscription_amount,
                                        'discounted_price' => $subscriptionPlan->discounted_price,
                                        'free_delivery_above' => $subscriptionPlan->free_delivery_above,
                                        'start_date' => now()->toDateString(),
                                        'end_date' => now()->addDays($subscriptionPlan->days - 1)->toDateString(),
                                        'status' => 'active'
                                    ]);
                                });
                            } catch (\Throwable $e) {
                                PaymentGuard::releaseClaims();
                                Log::error('PayPal IPN subscription failed and was rolled back', ['txn' => $paypalInfo['txn_id'] ?? null, 'error' => $e->getMessage()]);
                                return response('Error', 500);
                            }

                            return CommonHelper::responseSuccessWithData('subscription_activated_successfully', $userSubscription);
                        }
                    }
                } else {
                    /* IPN for normal Order  */
                    // Insert the transaction data in the database
                    $userData = explode('|', $paypalInfo['custom']);

                    $data['transaction_type'] = 'Transaction';
                    $data['user_id'] = $userData[0];
                    $data['order_id'] = $paypalInfo["item_number"];
                    $data['type'] = 'paypal';
                    $data['txn_id'] = $paypalInfo["txn_id"];
                    $data['payu_txn_id'] = "";
                    $data['amount'] = $paypalInfo["mc_gross"];
                    $data['status'] = Transaction::$statusSuccess;
                    $data['message'] = 'Payment Verified';
                    $data['transaction_date'] = date('Y-m-d H:i:s');

                    $order = Order::withoutGlobalScope('module')->where('id', $data['order_id'])->first();
                    if (!$order) {
                        Log::error("PayPal IPN: order {$data['order_id']} not found");
                        return response('OK', 200);
                    }
                    if ($paypalInfo["payment_status"] == 'Completed') {

                        // The order must be the buyer's and cost what PayPal took; one IPN pays it, a repeat does nothing.
                        if ((int) $order->user_id !== (int) ($userData[0] ?? 0) || !PaymentGuard::amountMatches($paypalInfo['mc_gross'] ?? null, PaymentGuard::orderAmount($order))) {
                            Log::warning('PayPal IPN ignored: amount or owner does not match the order', ['order' => $order->id]);
                            return response('OK', 200);
                        }
                        // The wallet part must really be there (all or nothing, row lock), like the other gateways: it used to be
                        // taken after the order was paid and only up to the balance, so one balance could back the wallet part
                        // of several pending PayPal orders. Debit, ledger, transaction and order are one unit; on any failure
                        // everything is rolled back, the order goes back to payment pending and the claim is released.
                        DB::beginTransaction();
                        try {
                            // Claim and paid mark are made inside the transaction: a process killed half way leaves nothing behind.
                            if (!PaymentGuard::claim('paypal', (string) $paypalInfo['txn_id']) || !PaymentGuard::markOrderPaid($order->id, PaymentGuard::paidStatus($order))) {
                                DB::rollBack();
                                return response('OK', 200);
                            }
                            if (isset($order->wallet_balance) && $order->wallet_balance > 0) {
                                if (!PaymentGuard::debitWallet((int) $order->user_id, (float) $order->wallet_balance)) {
                                    DB::rollBack();
                                    PaymentGuard::undoPaid((int) $order->id);
                                    Log::warning('PayPal IPN: wallet balance cannot cover the wallet part, order left unpaid', ['order' => $order->id]);
                                    return response('OK', 200);
                                }
                                CommonHelper::addWalletTransaction($order->id, 0, $order->user_id, 'debit', $order->wallet_balance, 'wallet_used_against_order_placement', 1, Transaction::$paymentTypePaypal);
                            }

                            $transaction = Transaction::create($data);
                            $order->active_status = $order->order_type == 'selfpickup'
                                ? OrderStatusList::$selfPickupPending
                                : OrderStatusList::$received;
                            $order->transaction_id = $transaction->id ?? 0;
                            $order->save();
                            DB::commit();
                        } catch (\Throwable $e) {
                            DB::rollBack();
                            PaymentGuard::undoPaid((int) $order->id);
                            Log::error('PayPal IPN: settlement failed, order left unpaid', ['order' => $order->id, 'error' => $e->getMessage()]);
                            return response('Error', 500); // PayPal sends the notification again
                        }
                    } else if (
                        $paypalInfo["payment_status"] == 'Expired' || $paypalInfo["payment_status"] == 'Failed'
                        || $paypalInfo["payment_status"] == 'Refunded' || $paypalInfo["payment_status"] == 'Reversed'
                    ) {
                        /* if transaction wasn't completed successfully then cancel the order and transaction */
                        // Failed / Expired only cancels an order that is still waiting for payment; a refund or reversal only
                        // before it ships. One IPN per payment status.
                        $cancellable = in_array($paypalInfo["payment_status"], ['Refunded', 'Reversed'], true)
                            ? [OrderStatusList::$paymentPending, OrderStatusList::$received, OrderStatusList::$processed, OrderStatusList::$selfPickupPending, OrderStatusList::$selfPickupReady]
                            : [OrderStatusList::$paymentPending];
                        if (!in_array((int) $order->active_status, $cancellable, true)) {
                            return response('OK', 200);
                        }
                        // The notification must be about THIS order's own payment: the buyer is the order's customer and, for a
                        // refund or reversal, `parent_txn_id` is the payment that settled this order (a notification from any
                        // other PayPal payment used to cancel any order whose id it named).
                        $isReversal = in_array($paypalInfo["payment_status"], ['Refunded', 'Reversed'], true);
                        $parentTxn = (string) ($paypalInfo['parent_txn_id'] ?? '');
                        $ownPayment = $isReversal
                            ? ($parentTxn !== '' && Transaction::where('order_id', $order->id)->where('txn_id', $parentTxn)
                                ->where('status', Transaction::$statusSuccess)->exists())
                            : true;
                        if ((int) $order->user_id !== (int) ($userData[0] ?? 0) || !$ownPayment) {
                            Log::warning('PayPal IPN ignored: failed / refund notice is not for this order\'s own payment', ['order' => $order->id]);
                            return response('OK', 200);
                        }
                        if (!PaymentGuard::claim('paypal', $paypalInfo["txn_id"] . ':' . $paypalInfo["payment_status"])) {
                            return response('OK', 200);
                        }
                        $data['transaction_type'] = 'Transaction';
                        $data['user_id'] = $userData[0];
                        $data['order_id'] = $paypalInfo["item_number"];
                        $data['type'] = 'paypal';
                        $data['txn_id'] = $paypalInfo["txn_id"];
                        $data['payu_txn_id'] = "";
                        $data['amount'] = $paypalInfo["mc_gross"];
                        $data['currency_code'] = $paypalInfo["mc_currency"];
                        $data['status'] = $paypalInfo["payment_status"];
                        $data['message'] = 'Payment could not be completed due to one or more reasons!';
                        $data['transaction_date'] = date('Y-m-d H:i:s');

                        // EM-76: transaction row, cancel and wallet credit are one unit. A failure rolls all of it back, gives
                        // the claim back and answers 500 so PayPal sends the notice again.
                        try {
                            DB::transaction(function () use ($data, $order, $cancellable, $paypalInfo) {
                                $transaction = Transaction::create($data);
                                // Cancel the order and every item, and give the stock back.
                                $wasPaid = (int) $order->active_status !== (int) OrderStatusList::$paymentPending;
                                $cancelledNow = \App\Services\OrderStockService::cancelOrder((int) $order->id, $cancellable, 'payment_' . strtolower((string) $paypalInfo["payment_status"]));
                                // PayPal gives the online part back itself; the wallet part taken at settlement goes back to the wallet.
                                if ($cancelledNow && $wasPaid && (float) ($order->wallet_balance ?? 0) > 0
                                    && PaymentGuard::creditWallet((int) $order->user_id, (float) $order->wallet_balance)) {
                                    CommonHelper::addWalletTransaction($order->id, 0, $order->user_id, 'credit', $order->wallet_balance, 'wallet_order_item_cancelled');
                                }
                                Order::withoutGlobalScope('module')->where('id', $order->id)->update(['transaction_id' => $transaction->id ?? 0]);
                            });
                        } catch (\Throwable $e) {
                            PaymentGuard::releaseClaims();
                            Log::error('PayPal IPN refund / failure handling failed and was rolled back', ['order' => $order->id, 'error' => $e->getMessage()]);
                            return response('Error', 500);
                        }
                    }
                }
            }
        }
    }
    /*Paypal End*/

    /** A failed run gives its claim back, so the app can retry the confirmation. */
    public function addTransaction(Request $request)
    {
        try {
            return $this->processAddTransaction($request);
        } catch (\Throwable $e) {
            PaymentGuard::releaseClaims();
            throw $e;
        }
    }

    private function processAddTransaction(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'type' => 'required|string|max:50',
            'order_id' => 'required_if:type,order',
            'wallet_amount' => 'required_if:type,wallet|nullable|numeric|min:1',
            'subscription_plan_id' => 'required_if:type,subscription',
            'device_type' => 'required',
            'app_version' => 'required',
            'payment_method' => 'required',
            'transaction_id' => 'required',
        ]);

        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }
        $user = auth()->user();
        if ($request->type == 'order') {
            // Only the owner may settle an order, and a deleted order is never settled.
            $order = Order::where('id', $request->order_id)->where('user_id', $user->id)->first();
            if (!$order) {
                return CommonHelper::responseError('invalid_order_id');
            }
        }

        // Save Device details - Handle AppUsage for order, wallet, and subscription types
        if ($request->device_type) {
            $app_usage = array();
            $app_usage['device_type'] = $request->device_type;
            $app_usage['app_version'] = $request->app_version;

            if ($request->type == 'order') {
                $app_usage['order_id'] = $order->id ?? null;
            } elseif ($request->type == 'subscription') {
                $app_usage['order_id'] = 'subscription-' . ($request->subscription_plan_id ?? '');
            } else {
                $app_usage['order_id'] = 'wallet';
            }

            AppUsage::create($app_usage);
        }

        $status = Transaction::$statusFailed;
        // Money the gateway itself says it took (null when this gateway's check does not return it).
        $gatewayPaidAmount = null;
        // Owner / order the gateway has on record for the payment (Razorpay, Paystack).
        $gateway = [];

        // A Razorpay payment is identified by Razorpay's own payment id, never by a value the client chooses: the duplicate
        // checks and the one-time claim below key on it, so one captured payment cannot be confirmed again under a new
        // transaction_id (each replay used to add another wallet credit or subscription).
        $txn_id = ($request->payment_method == Transaction::$paymentTypeRazorpay && !empty($request->razorpay_payment_id))
            ? (string) $request->razorpay_payment_id
            : $request->transaction_id;

        if (!empty($txn_id)) {
            if ($request->type == 'order') {
                $existingTransaction = Transaction::where('txn_id', $txn_id)->where('status', Transaction::$statusSuccess)->first();
                if ($existingTransaction) {
                    Log::info("addTransaction - Order Transaction " . $txn_id . " already exists. Skipping duplicate processing.");
                    return CommonHelper::responseSuccess('order_placed_successfully_2');
                }
                if ($order->active_status != OrderStatusList::$paymentPending) {
                    Log::info("addTransaction - Order " . $order->id . " is not in payment pending status (current status: " . $order->active_status . "). Skipping duplicate processing.");
                    // Already placed: nothing to do. Cancelled (for example by the expiry job): it is not placed, so no success.
                    if (in_array((int) $order->active_status, [(int) OrderStatusList::$cancelled, (int) OrderStatusList::$returned], true)) {
                        return CommonHelper::responseError('order_cancelled_payment_needs_refund');
                    }
                    return CommonHelper::responseSuccess('order_placed_successfully_2');
                }
            } elseif ($request->type == 'wallet') {
                $existingWalletTxn = WalletTransaction::where('txn_id', $txn_id)->where('status', WalletTransaction::$statusSuccess)->first();
                if ($existingWalletTxn) {
                    Log::info("addTransaction - Wallet Transaction " . $txn_id . " already exists. Skipping duplicate recharge.");
                    $data = array();
                    $data['user_balance'] = $user->balance;
                    return CommonHelper::responseSuccessWithData('amount_added_in_wallet_successfully', $data);
                }
            } elseif ($request->type == 'subscription') {
                $existingSubscriptionTxn = Transaction::where('txn_id', $txn_id)->where('status', Transaction::$statusSuccess)->first();
                if ($existingSubscriptionTxn) {
                    Log::info("addTransaction - Subscription Transaction " . $txn_id . " already exists. Skipping duplicate activation.");
                    return CommonHelper::responseSuccess('subscription_activated_successfully');
                }
            }
        }

        // Handle iOS In-App Purchase separately
        if ($request->payment_method == Transaction::$paymentTypeInAppPurchase) {
            // iOS In-App Purchase handling - only for subscription type
            if ($request->type != 'subscription') {
                return CommonHelper::responseError('in_app_purchase_is_only_available_for_subscriptions');
            }

            // The purchase is checked on the server, with the store it came from. iOS: the app sends the base64 receipt
            // (`receipt_data`) and the transaction id; the receipt must be valid for this app, contain that transaction, not be
            // expired or refunded, and be for the plan's `ios_product_id`. Android: the app sends the Google Play
            // `purchase_token`; Google must report an active subscription for the plan's `android_product_id`. It used to
            // trust the app's transaction id with no check at all.
            // `allow_unverified_in_app_purchase` = 1 keeps that old behaviour (not recommended).
            $isPlay = trim((string) $request->input('purchase_token', '')) !== '';
            $iapProof = null;
            if ((string) Setting::get_value('allow_unverified_in_app_purchase') !== '1') {
                $iapProof = $isPlay
                    ? \App\Services\GooglePlayReceiptVerifier::verify((string) $request->input('purchase_token'))
                    : \App\Services\AppleReceiptVerifier::verify((string) $request->input('receipt_data', ''), (string) $txn_id);
                if (!$iapProof || ($isPlay && $iapProof['order_id'] === '')) {
                    Log::warning('addTransaction: in-app purchase refused (receipt not verified)', ['user' => $user->id, 'store' => $isPlay ? 'play' : 'apple']);
                    return CommonHelper::responseError('in_app_purchase_is_not_available');
                }
            }
            // The id that is used once: Apple's transaction id, or the Google Play order id (it changes with each renewal).
            if ($isPlay && $iapProof) {
                $txn_id = $iapProof['order_id'];
            }
            if (!PaymentGuard::claim('in_app_purchase', (string) $txn_id)) {
                return CommonHelper::responseError('transaction_already_processed');
            }

            // Get subscription plan
            $subscriptionPlan = SubscriptionPlan::where('id', $request->subscription_plan_id)
                ->where('status', 1)
                ->first();

            if (!$subscriptionPlan) {
                PaymentGuard::releaseClaims();
                return CommonHelper::responseError('subscription_plan_not_found_2');
            }
            // The store's id of this subscription: one Apple original transaction / one Play purchase token belongs to one account.
            $storeSubscriptionId = $iapProof ? ($isPlay ? $iapProof['token_key'] : $iapProof['original_transaction_id']) : '';
            if ($iapProof) {
                $planProduct = trim((string) ($isPlay ? ($subscriptionPlan->android_product_id ?? '') : $subscriptionPlan->ios_product_id));
                if ($planProduct === '' || $iapProof['product_id'] !== $planProduct) {
                    Log::warning('addTransaction: in-app purchase refused (product does not match the plan)', ['user' => $user->id, 'plan' => $subscriptionPlan->id]);
                    PaymentGuard::releaseClaims();
                    return CommonHelper::responseError('in_app_purchase_is_not_available');
                }
                if (Transaction::where('payu_txn_id', $storeSubscriptionId)->where('user_id', '!=', $user->id)->exists()) {
                    Log::warning('addTransaction: in-app purchase refused (subscription already used by another account)', ['user' => $user->id]);
                    PaymentGuard::releaseClaims();
                    return CommonHelper::responseError('in_app_purchase_is_not_available');
                }
            }

            // Create transaction and subscription
            $subscription_amount = $subscriptionPlan->discounted_price ?? $subscriptionPlan->price;

            $transactionData = array();
            $transactionData['user_id'] = $user->id;
            $transactionData['order_id'] = 0;
            $transactionData['type'] = Transaction::$typeInAppPurchase;
            $transactionData['txn_id'] = $txn_id;
            $transactionData['payu_txn_id'] = $storeSubscriptionId; // the store's subscription id (one subscription = one account)
            $transactionData['amount'] = $subscription_amount;
            $transactionData['status'] = Transaction::$statusSuccess;
            $transactionData['message'] = 'txn_subscription_payment_ios_iap';
            $transactionData['transaction_date'] = date('Y-m-d H:i:s');

            // Transaction row and subscription together (EM-76): either both exist or neither, and a failure gives the
            // claim back so the app can confirm the purchase again instead of being told "already processed".
            $startDate = now()->toDateString();
            $endDate = now()->addDays($subscriptionPlan->days - 1)->toDateString();
            try {
                DB::transaction(function () use ($transactionData, $user, $subscriptionPlan, $subscription_amount, $startDate, $endDate) {
                    Transaction::create($transactionData);
                    UserSubscription::create([
                        'user_id' => $user->id,
                        'plan_id' => $subscriptionPlan->id,
                        'plan_name' => $subscriptionPlan->name,
                        'price_paid' => $subscription_amount,
                        'discounted_price' => $subscriptionPlan->discounted_price,
                        'free_delivery_above' => $subscriptionPlan->free_delivery_above,
                        'start_date' => $startDate,
                        'end_date' => $endDate,
                        'status' => 'active'
                    ]);
                });
            } catch (\Throwable $e) {
                PaymentGuard::releaseClaims();
                Log::error('In-app purchase failed and was rolled back', ['user' => $user->id, 'error' => $e->getMessage()]);
                return CommonHelper::responseError('something_went_wrong_please_try_again');
            }

            return CommonHelper::responseSuccess('subscription_activated_successfully');
        }

        // Midtrans is settled only by its signed webhook (MidtransController): there is no server-side check of the app's
        // claim here. This call used to store a FAILED row under a transaction id the app chose, which let a customer
        // pre-insert any id and made the genuine notification look "already settled" and be dropped.
        if ($request->payment_method == Transaction::$paymentTypeMidtrans) {
            return CommonHelper::responseSuccess('payment_is_being_confirmed');
        }
        // EM-138: PayPal is settled only by its IPN (bound to the owner and the amount). There is no confirm by the app's
        // claim here; the call used to fall through and return an empty 200 with the order left pending.
        if ($request->payment_method == Transaction::$paymentTypePaypal) {
            return CommonHelper::responseSuccess('payment_is_being_confirmed');
        }

        if (
            isset($request->payment_method) && in_array(
                $request->payment_method,
                array(
                    Transaction::$paymentTypeRazorpay,
                    Transaction::$paymentTypePaystack,
                    Transaction::$paymentTypeStripe,
                    Transaction::$paymentTypeMidtrans
                )
            )
        ) {
            if ($request->payment_method == Transaction::$paymentTypeRazorpay) {
                $signatureIsVaid = TransactionHelper::verifyRazorpaySignature(
                    $request->razorpay_order_id,
                    $request->razorpay_payment_id,
                    $request->razorpay_signature
                );

                if ($signatureIsVaid) {
                    $status = Transaction::$statusSuccess;
                    // Ask Razorpay for the order it created: amount and receipt must match ours.
                    try {
                        $rzp = new \Razorpay\Api\Api(Setting::get_value("razorpay_key"), Setting::get_value("razorpay_secret_key"));
                        $rzpOrder = $rzp->order->fetch($request->razorpay_order_id);
                        // The payment itself must be captured (not just authorized), and belong to that order.
                        $rzpPayment = $rzp->payment->fetch($request->razorpay_payment_id);
                        if (($rzpPayment->status ?? '') !== 'captured' || ($rzpPayment->order_id ?? '') !== (string) $request->razorpay_order_id) {
                            $status = Transaction::$statusFailed;
                        }
                        // What was captured must be what the order asked for, in the shop's currency.
                        if ((int) ($rzpPayment->amount ?? 0) !== (int) $rzpOrder->amount
                            || strtoupper((string) ($rzpPayment->currency ?? '')) !== strtoupper((string) (Setting::get_value('currency_code') ?: 'INR'))) {
                            $status = Transaction::$statusFailed;
                        }
                        $gateway = ['amount' => (int) $rzpOrder->amount, 'order_ref' => (string) $rzpOrder->receipt];
                        // The order was created for one customer and one purpose (createOrderonRazorpay stores both in
                        // its notes); a payment started by someone else or for another purpose cannot be used here.
                        // Razorpay's notes come back as an Entity: (array) on it gives [" * attributes" => [...]], so read it with toArray().
                        $rzpNotesRaw = $rzpOrder->notes ?? [];
                        $rzpNotes = is_object($rzpNotesRaw) && method_exists($rzpNotesRaw, 'toArray') ? $rzpNotesRaw->toArray() : (array) $rzpNotesRaw;
                        if ((string) ($rzpNotes['user_id'] ?? '') !== (string) $user->id || (string) ($rzpNotes['type'] ?? '') !== (string) $request->type) {
                            Log::warning('Razorpay confirm refused: the Razorpay order does not belong to this customer / purpose', ['order' => $request->razorpay_order_id]);
                            $status = Transaction::$statusFailed;
                        }
                    } catch (\Throwable $e) {
                        Log::error("Razorpay order fetch failed: " . $e->getMessage());
                        $status = Transaction::$statusFailed;
                    }
                }
            } else if ($request->payment_method == Transaction::$paymentTypePaystack) {

                $paystack = new Paystack();
                $payment = $paystack->verify_transaction($txn_id);

                if (!empty($payment)) {
                    $payment = json_decode($payment, true);
                    if (isset($payment['data']['status']) && $payment['data']['status'] == 'success'
                        && (string) ($payment['data']['reference'] ?? '') === (string) $txn_id) {
                        $status = Transaction::$statusSuccess;
                        $gatewayPaidAmount = ((float) ($payment['data']['amount'] ?? 0)) / 100; // Paystack amounts are in the subunit
                        // The metadata was set by initiateTransaction; a payment started anywhere else has none
                        // and therefore cannot match this user / order.
                        $psMeta = (array) ($payment['data']['metadata'] ?? []);
                        $gateway = [
                            'amount' => (int) ($payment['data']['amount'] ?? 0),
                            'user_id' => (string) ($psMeta['user_id'] ?? ''),
                            'type' => (string) ($psMeta['type'] ?? ''),
                            'order_ref' => (string) ($psMeta['order_id'] ?? ''),
                        ];
                    }
                }
            } else if ($request->payment_method == Transaction::$paymentTypeStripe) {

                try {

                    $stripe_secret_key = Setting::get_value('stripe_secret_key');
                    $stripe = new \Stripe\StripeClient(['api_key' => $stripe_secret_key, 'stripe_version' => \App\Helpers\TransactionHelper::STRIPE_API_VERSION]);

                    $paymentIntent = $stripe->paymentIntents->retrieve(
                        $txn_id,
                        []
                    );

                    // Only a paid intent settles: an unpaid / cancelled one must not be treated as success.
                    $status = ($paymentIntent->status ?? '') === 'succeeded' ? Transaction::$statusSuccess : Transaction::$statusFailed;
                    // Minor units of the intent's own currency (a zero-decimal currency is not cents).
                    $gatewayPaidAmount = CommonHelper::fromMinorUnits((int) ($paymentIntent->amount_received ?? $paymentIntent->amount ?? 0), (string) ($paymentIntent->currency ?? ''));
                    $stripeChargeCurrency = Setting::get_value('stripe_currency_code') ?: Setting::get_value('currency_code');
                    if (!\App\Services\PaymentGuard::currencyMatches($paymentIntent->currency ?? '', $stripeChargeCurrency) || trim((string) ($paymentIntent->currency ?? '')) === '') {
                        $status = Transaction::$statusFailed;
                    }

                    // The payment intent must be the caller's own and made for what is being confirmed; before, any
                    // succeeded intent (a cheaper one, or another customer's) settled any order.
                    if ($status == Transaction::$statusSuccess) {
                        $meta = $paymentIntent->metadata ?? null;
                        $metaOrder = (string) ($meta->order_id ?? '');
                        $bound = (int) ($meta->user_id ?? 0) === (int) $user->id;
                        if ($request->type == 'order') {
                            $bound = $bound && $metaOrder === (string) $request->order_id;
                        } elseif ($request->type == 'subscription') {
                            $bound = $bound && (string) ($meta->subscription_plan_id ?? '') === (string) $request->subscription_plan_id;
                        } else {
                            $bound = $bound && str_starts_with($metaOrder, 'wallet-refill-user-' . $user->id . '-');
                        }
                        if (!$bound) {
                            Log::warning('Stripe confirm refused: payment intent does not belong to this customer / request', ['intent' => $txn_id]);
                            $status = Transaction::$statusFailed;
                        }
                    }
                } catch (\Exception $e) {
                    // The detail stays in the log; the customer app only gets a generic message.
                    Log::error("Stripe Error : ", [$e]);
                    return CommonHelper::responseException($e);
                }
            }
            // Razorpay (receipt) and Paystack (metadata) also say whose payment it is and for which order; both are
            // set by the server when the payment starts. Razorpay gives its amount in paise.
            if ($status == Transaction::$statusSuccess && $gatewayPaidAmount === null && isset($gateway['amount'])) {
                $gatewayPaidAmount = $gateway['amount'] / 100;
            }
            if ($status == Transaction::$statusSuccess && (
                (isset($gateway['user_id']) && ($gateway['user_id'] !== (string) $user->id || $gateway['type'] !== $request->type))
                || ($request->type == 'order' && isset($gateway['order_ref']) && $gateway['order_ref'] !== (string) $order->id)
            )) {
                Log::warning("addTransaction - payment " . $txn_id . " does not belong to this customer / " . $request->type . ". Rejected.");
                $status = Transaction::$statusFailed;
            }

            // One rule for every gateway: the confirmed money must be what the order / plan costs, the order must be the
            // caller's, and one gateway payment settles ONCE (replaying a succeeded payment id used to credit the wallet again).
            if ($status == Transaction::$statusSuccess) {
                $subscriptionForGuard = $request->type == 'subscription'
                    ? SubscriptionPlan::where('id', $request->subscription_plan_id)->where('status', 1)->first() : null;
                if ($request->type == 'order' && (int) $order->user_id !== (int) $user->id) {
                    $status = Transaction::$statusFailed;
                } elseif ($gatewayPaidAmount !== null) {
                    if ($request->type == 'order' && !PaymentGuard::amountMatches($gatewayPaidAmount, PaymentGuard::orderAmount($order))) {
                        Log::warning('Payment confirm refused: amount does not match the order', ['order' => $order->id, 'paid' => $gatewayPaidAmount]);
                        $status = Transaction::$statusFailed;
                    } elseif ($subscriptionForGuard && !PaymentGuard::amountMatches($gatewayPaidAmount, PaymentGuard::planAmount($subscriptionForGuard))) {
                        Log::warning('Payment confirm refused: amount does not match the plan', ['plan' => $subscriptionForGuard->id, 'paid' => $gatewayPaidAmount]);
                        $status = Transaction::$statusFailed;
                    } elseif ($request->type == 'wallet' && $gatewayPaidAmount <= 0) {
                        $status = Transaction::$statusFailed;
                    }
                } elseif ($request->type == 'wallet' && (!is_numeric($request->wallet_amount) || (float) $request->wallet_amount <= 0)) {
                    $status = Transaction::$statusFailed; // gateway gave no amount: the client's must at least be a real positive number
                }
                if ($status == Transaction::$statusSuccess && !PaymentGuard::claim(strtolower((string) $request->payment_method), (string) $txn_id)) {
                    // Same payment already settled (for example by the gateway's webhook): nothing more to do.
                    return $request->type == 'order'
                        ? CommonHelper::responseSuccess('order_placed_successfully_2')
                        : CommonHelper::responseError('transaction_already_processed');
                }
            }
            // Map gateway payment method to normalized key for transactions.type
            $paymentMethod = $request->payment_method;
            $paymentTypeKeyMap = [
                Transaction::$paymentTypeRazorpay => Transaction::$typeRazorpay,
                Transaction::$paymentTypePaystack => Transaction::$typePaystack,
                Transaction::$paymentTypeStripe   => Transaction::$typeStripe,
                Transaction::$paymentTypePaypal   => Transaction::$typePaypal,
                Transaction::$paymentTypeMidtrans => Transaction::$typeMidtrans,
                Transaction::$paymentTypePhonepe  => Transaction::$typePhonepe,
                Transaction::$paymentTypeCashfree => Transaction::$typeCashfree,
                Transaction::$paymentTypePaytabs  => Transaction::$typePaytabs,
            ];
            $paymentTypeKey = $paymentTypeKeyMap[$paymentMethod] ?? $paymentMethod;

            if ($request->type == 'order') {
                // One database transaction for everything that settles the money: paid mark, wallet debit, transaction row,
                // order, items and ledger row. A failure part-way rolls all of it back and gives the claim back, so the retry
                // is not refused as "already processed" while the customer has paid and nothing was recorded.
                try {
                    $settled = DB::transaction(function () use ($status, $order, $paymentTypeKey, $txn_id) {
                        // Pending -> paid exactly once; if a webhook got there first the order is already placed.
                        if ($status == Transaction::$statusSuccess && !PaymentGuard::markOrderPaid($order->id, PaymentGuard::paidStatus($order))) {
                            return 'already_placed';
                        }
                        // The wallet part must really be there (all or nothing, row lock) before anything else is written; on a
                        // shortfall everything above rolls back and the claim is released so the payment can be retried.
                        if ($status == Transaction::$statusSuccess && (float) ($order->wallet_balance ?? 0) > 0
                            && !PaymentGuard::debitWallet((int) $order->user_id, (float) $order->wallet_balance)) {
                            throw new \RuntimeException('wallet_shortfall');
                        }
                        $transactionData = array();
                        $transactionData['user_id'] = $order->user_id;
                        $transactionData['order_id'] = $order->id;
                        $transactionData['type'] = $paymentTypeKey;
                        $transactionData['txn_id'] = $txn_id;
                        $transactionData['payu_txn_id'] = "";
                        $transactionData['amount'] = $order->final_total;
                        $transactionData['status'] = $status;
                        $transactionData['message'] = 'txn_order_payment';
                        $transactionData['transaction_date'] = date('Y-m-d H:i:s');

                        $transaction = Transaction::create($transactionData);
                        if ($status != Transaction::$statusSuccess) {
                            return 'failed';
                        }

                        $order->active_status = $order->order_type == 'selfpickup'
                            ? OrderStatusList::$selfPickupPending
                            : OrderStatusList::$received;
                        $order->transaction_id = $transaction->id ?? 0;
                        $order->save();

                        $excludedStatuses = [OrderStatusList::$cancelled, OrderStatusList::$returned];
                        // Update the order items
                        OrderItem::where("order_id", $order->id)
                            ->whereNotIn("active_status", $excludedStatuses)
                            ->update(['active_status' => $order->active_status]);

                        /* record the wallet part now that online payment is confirmed */
                        if ($order->wallet_balance > 0 && User::find($order->user_id)) {
                            // The balance was taken above (PaymentGuard::debitWallet); record the ledger row.
                            CommonHelper::addWalletTransaction($order->id, 0, $order->user_id, 'debit', $order->wallet_balance, 'wallet_used_against_order_placement', 1, $order->payment_method ?? '');
                        }
                        return 'settled';
                    });
                } catch (\Throwable $settleError) {
                    PaymentGuard::releaseClaims();
                    if ($settleError->getMessage() === 'wallet_shortfall') {
                        Log::warning('addTransaction: wallet balance cannot cover the wallet part, order left unpaid', ['order' => $order->id]);
                        return CommonHelper::responseError('wallet_balance_cannot_cover_this_order');
                    }
                    Log::error('addTransaction: order settlement failed and was rolled back', ['order' => $order->id, 'error' => $settleError->getMessage()]);
                    return CommonHelper::responseError('something_went_wrong');
                }
                if ($settled === 'already_placed') {
                    // Paid first by a webhook: placed. Cancelled meanwhile (expiry job): the money is with the gateway, so keep a
                    // `duplicate` row for the admin to refund and do not say the order was placed.
                    $current = Order::withoutGlobalScope('module')->withTrashed()->where('id', $order->id)->first();
                    if (!$current || $current->trashed()
                        || in_array((int) $current->active_status, [(int) OrderStatusList::$cancelled, (int) OrderStatusList::$returned], true)) {
                        PaymentGuard::recordDuplicatePayment((string) $paymentTypeKey, (string) $txn_id, $current ?: $order, $gatewayPaidAmount ?? $order->final_total, $user->id);
                        return CommonHelper::responseError('order_cancelled_payment_needs_refund');
                    }
                    return CommonHelper::responseSuccess('order_placed_successfully_2');
                }
                if ($settled === 'settled') {

                    // Send Push notifications & Email & SMS
                    try {
                        dispatch(function () use ($order) {
                            // Panel notification first, in its own guard (see place order above).
                            try {
                                CommonHelper::sendOrderNotificationsToAdmins($order, 'new_order', $order->delivery_boy_id ?? null);
                            } catch (\Throwable $e) {
                                Log::error("Place order panel notification error :", [$e->getMessage()]);
                            }
                            try {
                                CommonHelper::sendNotificationOrderStatus($order);
                            } catch (\Throwable $e) {
                                Log::error("Place order push notification error :", [$e->getMessage()]);
                            }
                        })->afterResponse();
                    } catch (\Exception $e) {
                        Log::error("Place orderNotification error :", [$e->getMessage()]);
                    }
                    try {
                        Log::info("Place order send mail :", [$order]);
                        dispatch(new SendEmailJob($order))->afterResponse();
                    } catch (\Exception $e) {
                        Log::error("Place order Send mail error :", [$e->getMessage()]);
                    }

                    //Place Order Send SMS
                    try {
                        CommonHelper::sendSmsOrderStatus($order, $order->active_status);
                    } catch (\Exception $e) {
                        Log::error("Place order SMS error :", [$e->getMessage()]);
                    }

                    return CommonHelper::responseSuccess('order_placed_successfully_2');
                } else {
                    return CommonHelper::responseError('transaction_failed_please_try_again');
                }
            } elseif ($request->type == 'subscription') {
                // Get subscription plan
                $subscriptionPlan = SubscriptionPlan::where('id', $request->subscription_plan_id)
                    ->where('status', 1)
                    ->first();

                if (!$subscriptionPlan) {
                    return CommonHelper::responseError('subscription_plan_not_found_2');
                }

                // Calculate amount (discounted_price if available, else price)
                $subscription_amount = $subscriptionPlan->discounted_price ?? $subscriptionPlan->price;

                $transactionData = array();
                $transactionData['user_id'] = $user->id;
                $transactionData['order_id'] = 0; // No order for subscription
                $transactionData['type'] = $paymentTypeKey;
                $transactionData['txn_id'] = $txn_id;
                $transactionData['payu_txn_id'] = "";
                $transactionData['amount'] = $subscription_amount;
                $transactionData['status'] = $status;
                $transactionData['message'] = 'txn_subscription_payment';
                $transactionData['transaction_date'] = date('Y-m-d H:i:s');

                if ($status == Transaction::$statusSuccess) {
                    // Transaction row and subscription together: either both exist or neither (the claim is given back on error).
                    try {
                    DB::transaction(function () use ($transactionData, $subscriptionPlan, $user, $subscription_amount) {
                    Transaction::create($transactionData);
                    // Create user subscription
                    $startDate = now()->toDateString();
                    $endDate = now()->addDays($subscriptionPlan->days - 1)->toDateString();

                    UserSubscription::create([
                        'user_id' => $user->id,
                        'plan_id' => $subscriptionPlan->id,
                        'plan_name' => $subscriptionPlan->name,
                        'price_paid' => $subscription_amount,
                        'discounted_price' => $subscriptionPlan->discounted_price,
                        'free_delivery_above' => $subscriptionPlan->free_delivery_above,
                        'start_date' => $startDate,
                        'end_date' => $endDate,
                        'status' => 'active'
                    ]);
                    });
                    } catch (\Throwable $subscriptionError) {
                        PaymentGuard::releaseClaims();
                        throw $subscriptionError;
                    }

                    return CommonHelper::responseSuccess('subscription_activated_successfully');
                } else {
                    Transaction::create($transactionData);
                    return CommonHelper::responseError('transaction_failed_please_try_again');
                }
            } elseif ($request->type == 'wallet') {

                $walletTransactionData = array();
                $walletTransactionData['user_id'] =  $user->id;
                $walletTransactionData['order_id'] = '';
                $walletTransactionData['type'] = 'credit';
                $walletTransactionData['payment_type'] = $request->payment_method; // Razorpay / Paystack / Paypal
                $walletTransactionData['txn_id'] = $txn_id;
                // Credit what the gateway took when it told us; the client's wallet_amount only where it did not.
                $creditAmount = $gatewayPaidAmount ?? $request->wallet_amount;
                $walletTransactionData['amount'] = $creditAmount;
                $walletTransactionData['status'] = $status;
                $walletTransactionData['message'] = 'wallet_successfully_recharged';
                $walletTransactionData['transaction_date'] = date('Y-m-d H:i:s');
                if ($status == WalletTransaction::$statusSuccess) {
                    // Ledger row and balance together, balance added under a row lock (a read-then-write lost one of two
                    // credits arriving together). On error the claim is given back so the payment can be confirmed again.
                    try {
                        DB::transaction(function () use ($user, $creditAmount, $walletTransactionData) {
                            CommonHelper::addUserWalletBalance($creditAmount, $user->id);
                            WalletTransaction::create($walletTransactionData);
                        });
                    } catch (\Throwable $creditError) {
                        PaymentGuard::releaseClaims();
                        throw $creditError;
                    }
                    $newBalance = User::where('id', $user->id)->value('balance');
                    $data = array();
                    $data['user_balance'] = $newBalance;
                    $data['scratch_card'] = \App\Services\RewardService::pullEarnedCard();   // card earned by this recharge, or null
                    return CommonHelper::responseSuccessWithData('amount_added_in_wallet_successfully', $data);
                } else {
                    WalletTransaction::create($walletTransactionData);
                    return CommonHelper::responseError('transaction_failed_please_try_again');
                }
            }
        }
    }

    /**
     * POST customer/orders/redeem_cashback: order_id. Takes the order's pending promo cashback into the wallet now; in
     * exchange none of the order's items can be returned any more. Offered once every kept item is delivered and no
     * return request is open (see the order's cashback.can_redeem_now).
     */
    public function redeemCashback(Request $request)
    {
        $validator = Validator::make($request->all(), ['order_id' => 'required|integer']);
        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }
        $user = auth()->user();
        $order = Order::withoutGlobalScopes()->where('id', (int) $request->order_id)->where('user_id', $user->id)->first();
        if (!$order) {
            return CommonHelper::responseError('order_not_found');
        }
        if (!\App\Services\PromoCashbackService::canRedeemNow($order)) {
            return CommonHelper::responseError('cashback_cannot_be_redeemed_now');
        }
        $lock = \Illuminate\Support\Facades\Cache::lock('cashback_redeem:' . $order->id, 10);
        if (!$lock->get()) {
            return CommonHelper::responseError('too_many_attempts_try_again_later');
        }
        try {
            $status = app(\App\Services\PromoCashbackService::class)->settle($order->id, true);
        } finally {
            $lock->release();
        }
        if ($status !== \App\Services\PromoCashbackService::CREDITED) {
            return CommonHelper::responseError('cashback_cannot_be_redeemed_now');
        }
        $order = Order::withoutGlobalScopes()->find($order->id);
        return CommonHelper::responseSuccessWithData('cashback_redeemed_successfully', [
            'cashback' => \App\Services\PromoCashbackService::summary($order),
            'wallet_balance' => (float) \App\Models\User::where('id', $user->id)->value('balance'),
        ]);
    }
    /** Wallet money paid back during a cancel. In whole-order mode ($walletBatch is a number) it is only added up and credited once at the end. */
    private ?float $walletBatch = null;
    private float $refundTotal = 0.0;

    private function payWallet($userId, float $amount): void
    {
        $this->refundTotal += $amount;
        if ($this->walletBatch !== null) {
            $this->walletBatch += $amount;
            return;
        }
        CommonHelper::creditUserWallet($userId, $amount);
    }

    /**
     * Cancels one order item: checks the item's cancel rule, refunds (wallet), restocks and updates the order totals.
     * Used by "cancel item" and, item by item, by "cancel whole order". Returns ['error' => key|null, 'order', 'item'].
     */
    private function cancelItemCore(int $orderId, int $orderItemId, $postStatus, $reason): array
    {
        $order = Order::where('id', $orderId)->first();
        $order_item = OrderItem::where('id', $orderItemId)->first();
        if (!$order || !$order_item) {
            return ['error' => 'order_item_not_found_2'];
        }
        // Same rule the order list uses for the item's cancelable_status flag: the product
        // must be cancelable and the item still before its "till" status. Without this a
        // delivered (or picked up) item could be cancelled and refunded to the wallet.
        $productPolicy = DB::table('product_variants')->join('products', 'product_variants.product_id', '=', 'products.id')
            ->where('product_variants.id', $order_item->product_variant_id)->first(['products.cancelable_status', 'products.till_status']);
        $policyCancelable = $order_item->cancelable_status ?? ($productPolicy->cancelable_status ?? 0);
        $policyTillStatus = $order_item->till_status ?? ($productPolicy->till_status ?? 0);
        $cancelableStatusList = [OrderStatusList::$received, OrderStatusList::$processed, OrderStatusList::$shipped, OrderStatusList::$outForDelivery];
        if ($policyCancelable != 1
            || intval($order_item->active_status) > intval($policyTillStatus)
            || !in_array((int) $order_item->active_status, $cancelableStatusList, true)) {
            return ['error' => 'this_order_item_can_not_be_cancelled'];
        }

        DB::beginTransaction();

        // Lock the order and the item and look at them again: the checks above ran on unlocked rows, so two
        // cancels of the same item at once would both pass them and both refund and restock.
        $order = Order::where('id', $order->id)->lockForUpdate()->first();
        $order_item = OrderItem::where('id', $order_item->id)->lockForUpdate()->first();
        if (!$order || !$order_item
            || in_array((int) $order->active_status, [(int) OrderStatusList::$cancelled, (int) OrderStatusList::$returned], true)
            || (int) $order_item->active_status === (int) OrderStatusList::$cancelled) {
            DB::rollBack();
            return ['error' => __('could_not_update_order_status_cancelled_or_returned')];
        }

        // Count total items and how many are still not cancelled (before we save this one).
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
            $order_status['user_type'] = OrderStatus::$userTypeUser;
            CommonHelper::setOrderStatus($order_status);
            $order->active_status = OrderStatusList::$cancelled;

            $order->save();
        }
        $user = User::find($order->user_id);
        $currentBalance = $user->balance;

        // Initialize additional charges total at the beginning
        $additional_charges = CommonHelper::orderChargesArray($order->additional_charges);
        $additional_charges_total = array_sum(array_column($additional_charges, 'amount'));
        $refundable_charges_total = 0;
        $non_refundable_charges_total = 0;
        foreach ($additional_charges as $charge) {

            $isRefundable = isset($charge['is_refundable'])
                ? (bool)$charge['is_refundable']
                : false;

            if ($isRefundable) {
                $refundable_charges_total += floatval($charge['amount']);
            } else {
                $non_refundable_charges_total += floatval($charge['amount']);
            }
        }

        if ($order->payment_method !== Transaction::$paymentTypeCod) {
            $isDeliveryChargeRefundable = Setting::get_value('is_delivery_charge_refundable') ?? 0;
            $non_refundable_delivery_charge = $isDeliveryChargeRefundable ? 0 : floatval($order->delivery_charge);

            Log::info("CUSTOMER CANCEL DEBUG:", [
                'order_id' => $order->id,
                'itemNum' => $itemNum,
                'lastItemNum' => $lastItemNum,
                'isLastItem' => ($itemNum == 1 || $lastItemNum == 1),
                'isDeliveryChargeRefundable' => $isDeliveryChargeRefundable,
                'delivery_charge' => $order->delivery_charge,
                'remaining_final' => $order->remaining_final,
                'non_refundable_charges_total' => $non_refundable_charges_total
            ]);

            if ($itemNum == 1 || $lastItemNum == 1) {
                // For single/last item - scientifically refund remainder by excluding known non-refundable charges
                $refundable = max(0, floatval($order->remaining_final) - $non_refundable_charges_total - $non_refundable_delivery_charge);

                // Process refund
                if ($refundable > 0) {
                    $this->payWallet($order->user_id, (float) ($refundable));
                    CommonHelper::addWalletTransaction($order->id, $order_item->id, $order->user_id, 'credit', $refundable, 'wallet_order_item_cancelled');
                }

                // Update order - only non-refundable charges and delivery remain
                $order->remaining_total = 0;
                $order->remaining_final = $non_refundable_charges_total + $non_refundable_delivery_charge;
                $order->wallet_balance = 0;
                $order->save();
            } else {
                // For multiple items - calculate refund
                $total_items_amount = OrderItem::where('order_id', $order->id)
                    ->sum('sub_total');

                $itemShare = ($total_items_amount > 0) ? ($order_item->sub_total / $total_items_amount) : 0;


                //  ADD PROMO SHARE CALCULATION HERE
                $promo_share = 0;
                if ($order->promo_discount > 0) {
                    $promo_share = $order->promo_discount * $itemShare;
                    $order->promo_discount = $order->promo_discount - $promo_share;
                }

                //  FINAL REFUND CALCULATION
                $refundable = $order_item->sub_total;

                if ($refundable_charges_total > 0) {
                    $refundable += $refundable_charges_total * $itemShare;
                }

                // SUBTRACT PROMO SHARE
                $refundable -= $promo_share;

                // If wallet was used, deduct from internal tracking
                if ($order->wallet_balance > 0) {
                    $wallet_portion = $order_item->sub_total / $total_items_amount;
                    $wallet_refund = $order->wallet_balance * $wallet_portion;

                    // Update order wallet balance
                    $order->wallet_balance = max(0, $order->wallet_balance - $wallet_refund);
                }

                // Process main refund
                if ($refundable > 0) {
                    CommonHelper::addWalletTransaction($order->id, $order_item->id, $order->user_id, 'credit', $refundable, 'wallet_order_item_amount_refunded');
                    $this->payWallet($order->user_id, (float) ($refundable));
                }

                // Update order
                $order->remaining_total = floatval($order->remaining_total) - floatval($order_item->sub_total);
                // $order->remaining_final = floatval($order->remaining_total) + $non_refundable_charges_total;
                $remaining_refundable_charges = $refundable_charges_total - ($refundable_charges_total * $itemShare);

                $order->remaining_final =
                    $order->remaining_total
                    + $remaining_refundable_charges
                    + $non_refundable_charges_total
                    + $order->delivery_charge // ALWAYS preserve the full delivery charge until the LAST item is cancelled
                    - $order->promo_discount;
                $order->save();
            }
        } else {
            // For COD orders - only refund wallet balance if used
            if ($order->wallet_balance > 0) {
                if ($itemNum == 1 || $lastItemNum == 1) {
                    // For single/last item - refund entire wallet balance
                    $refundable = $order->wallet_balance;

                    // Process wallet refund
                    $this->payWallet($order->user_id, (float) ($refundable));
                    CommonHelper::addWalletTransaction($order->id, $order_item->id, $order->user_id, 'credit', $refundable, 'wallet_order_item_cancelled');

                    // Update order - COD fully cancelled, customer never paid so nothing to keep
                    $order->remaining_total = 0;
                    $order->remaining_final = 0;
                    $order->wallet_balance = 0;
                } else {
                    // For multiple items - calculate proportional wallet refund
                    // $total_items_amount = OrderItem::where('order_id', $order->id)
                    //     ->sum('sub_total'); // include ALL items
                    //  Only NON-CANCELLED items
                    $total_items_amount = OrderItem::where('order_id', $order->id)
                        ->where('active_status', '!=', OrderStatusList::$cancelled)
                        ->sum('sub_total');

                    $wallet_portion = $order_item->sub_total / $total_items_amount;
                    $wallet_refund = $order->wallet_balance * $wallet_portion;

                    // Process wallet refund
                    if ($wallet_refund > 0) {
                        $this->payWallet($order->user_id, (float) ($wallet_refund));
                        CommonHelper::addWalletTransaction($order->id, $order_item->id, $order->user_id, 'credit', $wallet_refund, 'wallet_order_item_cancelled');
                    }

                    // Update order - partial cancel. Cash still owed = what was owed minus the cash part of this
                    // item (price less promo share and the wallet money already paid for it, plus its charges share).
                    $order->remaining_final = CommonHelper::codCashDueAfterItemCancel($order, $order_item, $wallet_refund, $refundable_charges_total);
                    $order->remaining_total = floatval($order->remaining_total) - floatval($order_item->sub_total);
                    $order->wallet_balance = $order->wallet_balance - $wallet_refund;
                }
                $order->save();
            } else {
                // No wallet balance used, just update order totals
                $isLastItem = ($itemNum == 1 || $lastItemNum == 1);
                // Same rule as with a wallet part: cash still owed = what was owed minus this item's cash part.
                $order->remaining_final = $isLastItem ? 0 : CommonHelper::codCashDueAfterItemCancel($order, $order_item, 0.0, $refundable_charges_total);
                $order->remaining_total = $isLastItem ? 0 : floatval($order->remaining_total) - floatval($order_item->sub_total);
                $order->save();
            }
        }
        $order_item->active_status = $postStatus;
        $order_item->cancellation_reason = $reason;
        $order_item->canceled_at = now();
        $order_item->save();
        // Give back what placeOrder took (loose items by measurement, nothing for unlimited stock).
        \App\Services\OrderStockService::restoreItem($order_item);
        if (isset($order->promo_code) && $order->promo_code != null && isset($order->promo_discount) && $order->promo_discount != null) {
            $promo_code = explode("(", $order->promo_code);
            // The promo code may have been deleted since the order was placed: then there is no minimum to re-check.
            $minimum_order_amount = optional(PromoCode::where('promo_code', $promo_code[0])->first())->minimum_order_amount;
            if (isset($minimum_order_amount) && $minimum_order_amount != null && $order->total < $minimum_order_amount) {
                $order_id = $order->id;
                CommonHelper::updateOrderPromoCode($order_id, $order->promo_discount);
            }
        }

        DB::commit();
        return ['error' => null, 'order' => $order, 'item' => $order_item];
    }


    /**
     * Cancel the whole order (POST customer/update_order_status without order_item_id): every item that passes the
     * per-item cancel rule is cancelled, the others are listed as skipped. One wallet credit and one notification.
     */
    private function cancelWholeOrder(Request $request)
    {
        if ((int) $request->status !== (int) OrderStatusList::$cancelled) {
            return CommonHelper::responseError('status_not_found_2');
        }
        $order = Order::where('id', $request->order_id)->first();
        if (empty($order) || $order->user_id != auth()->id()) {
            return CommonHelper::responseError('order_not_found_6');
        }

        $cancelled = [];
        $skipped = [];
        $first = null;
        $this->walletBatch = 0.0;
        $this->refundTotal = 0.0;
        DB::beginTransaction();
        try {
            $items = OrderItem::where('order_id', $order->id)->orderBy('id')->get();
            foreach ($items as $item) {
                if ((int) $item->active_status === (int) OrderStatusList::$cancelled) {
                    continue; // cancelled earlier: neither newly cancelled nor skipped
                }
                $res = $this->cancelItemCore((int) $order->id, (int) $item->id, OrderStatusList::$cancelled, $request->cancellation_reason);
                if ($res['error']) {
                    $skipped[] = (int) $item->id;
                    continue;
                }
                $cancelled[] = (int) $item->id;
                $first = $first ?? $res['item'];
            }
            if (!$cancelled) {
                DB::rollBack();
                return CommonHelper::responseError('this_order_can_not_be_cancelled');
            }
            if ($this->walletBatch > 0) {
                CommonHelper::creditUserWallet($order->user_id, $this->walletBatch);
            }
            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Cancel whole order failed: ' . $e->getMessage());
            return CommonHelper::responseError('something_went_wrong');
        } finally {
            $refund = round($this->refundTotal, 2);
            $this->walletBatch = null;
            $this->refundTotal = 0.0;
        }

        dispatch(function () use ($first) {
            try {
                CommonHelper::sendOrderItemStatusMailNotification($first, 'order_item_status_update');
            } catch (\Exception $e) {
                Log::error("Order cancelled mail/notification error :", [$e->getMessage()]);
            }
            try {
                CommonHelper::sendSmsOrderStatus($first, OrderStatusList::$cancelled);
            } catch (\Exception $e) {
                Log::error("Order cancelled SMS error :", [$e->getMessage()]);
            }
        })->afterResponse();

        return CommonHelper::responseSuccessWithData('order_cancelled_successfully', [
            'cancelled_item_ids' => $cancelled,
            'skipped_item_ids' => $skipped,
            'refund_amount' => $refund,
        ]);
    }

    public function updateOrderStatus(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'order_item_id' => 'nullable|integer|required_without:order_id',
            'order_id' => 'nullable|integer|required_without:order_item_id',
            'status' => 'required|integer',
        ]);
        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }
        // No item sent: cancel the whole order.
        if (empty($request->order_item_id)) {
            return $this->cancelWholeOrder($request);
        }

        $order_item_id = $request->order_item_id;
        $order_item = OrderItem::select("*")->where("id", $order_item_id)->first();


        if (empty($order_item)) {
            return CommonHelper::responseError('order_item_not_found_2');
        }

        if (isset($request->order_id)) {
            $id = $request->order_id;
        } else {
            $id = $order_item->order_id;
        }
        $order = Order::select("*")->where("id", $id)->first();
        if (empty($order)) {
            return CommonHelper::responseError('order_not_found_6');
        }

        // Ownership: the item must belong to the order, and the order to the caller.
        if ($order_item->order_id != $order->id || $order->user_id != auth()->id()) {
            return CommonHelper::responseError('order_not_found_6');
        }

        $user = User::select("*")->where('id', $order->user_id)->first();
        if (empty($user)) {
            return CommonHelper::responseError('user_not_found_2');
        }

        $postStatus = $request->status;
        // Customers may only cancel or return; every other status belongs to the seller/delivery flow.
        if (!in_array((int) $postStatus, [OrderStatusList::$cancelled, OrderStatusList::$returned], true)) {
            return CommonHelper::responseError('status_not_found_2');
        }
        $status = OrderStatusList::where('id', $postStatus)->first();
        if (empty($status)) {
            return CommonHelper::responseError('status_not_found_2');
        }
        $selectedStatus = $status->status;
        if ($order_item->active_status == $postStatus) {
            return CommonHelper::responseError(__('this_order_item_is_already_status', ['status' => $selectedStatus]));
        }

        /* Cannot return order unless it is delivered */
        if (CommonHelper::isOrderItemReturned($order_item->active_status, $postStatus)) {
            return CommonHelper::responseError(__('cannot_return_order_unless_it_is_delivered'));
        }

        /* Could not update order status once cancelled or returned! */
        if (CommonHelper::isOrderItemCancelled($order_item_id)) {
            return CommonHelper::responseError(__('could_not_update_order_status_cancelled_or_returned'));
        }

        if (!empty($postStatus)) {

            if ($postStatus == OrderStatusList::$delivered) {

                if ($order->payment_method == Transaction::$paymentTypeCod) {

                    // Save Device details
                    if ($request->device_type) {
                        $app_usage = array();
                        $app_usage['order_id'] = $order->id;
                        $app_usage['device_type'] = $request->device_type;
                        $app_usage['app_version'] = $request->app_version;
                        AppUsage::create($app_usage);
                    }

                    $transactionData = array();
                    $transactionData['user_id'] = $order->user_id;
                    $transactionData['order_id'] = $order->id;
                    $transactionData['type'] = "COD";
                    $transactionData['txn_id'] = round(microtime(true) * 1000);
                    $transactionData['payu_txn_id'] = "";
                    $transactionData['amount'] = $order->total;
                    $transactionData['status'] = Transaction::$statusSuccess;
                    $transactionData['message'] = "";
                    $transactionData['transaction_date'] = date('Y-m-d H:i:s');
                    $transaction = Transaction::create($transactionData);
                    $order->transaction_id = $transaction->id ?? 0;
                }

                $order->active_status = OrderStatusList::$delivered;
                $order->save();

                $order_item->active_status = OrderStatusList::$delivered;
                $order_item->save();

                dispatch(function () use ($order_item) {
                    try {
                        CommonHelper::sendOrderItemStatusMailNotification($order_item, 'order_item_status_update');
                    } catch (\Exception $e) {
                        Log::error("Order delivered mail/notification error :", [$e->getMessage()]);
                    }
                })->afterResponse();
                return CommonHelper::responseSuccess('order_status_updated_successfully');
                /*Send Notification*/
            } else if ($postStatus == OrderStatusList::$cancelled) {
                $res = $this->cancelItemCore((int) $order->id, (int) $order_item->id, $postStatus, $request->cancellation_reason);
                if ($res['error']) {
                    return CommonHelper::responseError($res['error']);
                }
                $order = $res['order'];
                $order_item = $res['item'];
                dispatch(function () use ($order_item) {
                    try {
                        CommonHelper::sendOrderItemStatusMailNotification($order_item, 'order_item_status_update');
                    } catch (\Exception $e) {
                        Log::error("Order cancelled mail/notification error :", [$e->getMessage()]);
                    }
                    // Order Item cancelled Send SMS
                    try {
                        CommonHelper::sendSmsOrderStatus($order_item, OrderStatusList::$cancelled); // case 7
                    } catch (\Exception $e) {
                        Log::error("Order cancelled SMS error :", [$e->getMessage()]);
                    }
                })->afterResponse();
                return CommonHelper::responseSuccessWithData('order_cancelled_successfully', $order);
            } elseif ($postStatus == OrderStatusList::$returned) {
                if ((int) ($order->cashback_redeemed_early ?? 0) === 1) {
                    return CommonHelper::responseError('return_not_allowed_cashback_redeemed');
                }
                // Same rule the order list uses for the item's return_status flag: the product must be
                // returnable and the order still inside the return window.
                $returnPolicy = DB::table('product_variants')->join('products', 'product_variants.product_id', '=', 'products.id')
                    ->where('product_variants.id', $order_item->product_variant_id)->first(['products.return_status', 'products.return_days']);
                $policyReturnStatus = $order_item->return_status ?? ($returnPolicy->return_status ?? 0);
                $policyReturnDays = $order_item->return_days ?? ($returnPolicy->return_days ?? 0);
                $orderDays = abs(date_diff(date_create(date('Y-m-d', strtotime($order_item->delivered_at ?? $order->created_at))), date_create(date('Y-m-d')))->format('%R%a'));
                if ($policyReturnStatus != 1 || intval($orderDays) > intval($policyReturnDays)
                    || (int) $order_item->active_status !== (int) OrderStatusList::$delivered) {
                    return CommonHelper::responseError('this_order_item_can_not_be_returned');
                }
                // One request per item, also under parallel calls: the unique check and the insert run under a lock on the
                // item (two calls at once both passed the check and both inserted).
                $returnLock = \Illuminate\Support\Facades\Cache::lock('return_request_item:' . (int) $request->order_item_id, 10);
                if (!$returnLock->get()) {
                    return CommonHelper::responseError('too_many_attempts_try_again_later');
                }
                try {
                $validator = Validator::make($request->all(), [
                    'order_item_id' => [
                        'required',
                        // One return request per item. (It used to ->ignore($request->order_item_id), which
                        // skips the return_requests row whose *id* equals the item id - a wrong column.)
                        Rule::unique('return_requests', 'order_item_id'),
                    ],
                ], [
                    'order_item_id.unique' => __('return_request_has_been_sent_already'),
                ]);
                if ($validator->fails()) {
                    return CommonHelper::responseError($validator->errors()->first());
                }
                $returnRequest = new ReturnRequest();
                $returnRequest->user_id = $order_item->user_id;
                $returnRequest->product_variant_id = $order_item->product_variant_id;
                // order_id is optional in the request; the item's own order (ownership checked above).
                $returnRequest->order_id = $order->id;
                $returnRequest->order_item_id = $request->order_item_id;
                $returnRequest->reason = $request->reason;
                $returnRequest->status = 1;    //request is pending
                $returnRequest->delivery_boy_id = 0;    //request is pending, so no delivery boy assigned
                $returnRequest->remarks = $request->remarks ?? '';
                $returnRequest->save();
                } finally {
                    $returnLock->release();
                }

                // Push notifications to customer (return_request_customer) and seller (return_request_seller); seller from order_item.
                dispatch(function () use ($returnRequest, $order_item) {
                    try {
                        CommonHelper::sendReturnRequestNotification($returnRequest);
                    } catch (\Exception $e) {
                        Log::error("Return request customer/seller notification error :", [$e->getMessage()]);
                    }
                    // Panel notifications for seller and admin: "You have a request for product return".
                    try {
                        CommonHelper::sendReturnRequestPanelNotifications($returnRequest);
                    } catch (\Exception $e) {
                        Log::error("Return request panel notification error :", [$e->getMessage()]);
                    }
                    try {
                        CommonHelper::sendOrderItemStatusMailNotification($order_item, 'return_request_sent');
                    } catch (\Exception $e) {
                        Log::error("Return request mail/notification error :", [$e->getMessage()]);
                    }
                    try {
                        CommonHelper::sendSmsOrderStatus($order_item, 8);  // case 8
                    } catch (\Exception $e) {
                        Log::error("Return request SMS error :", [$e->getMessage()]);
                    }
                })->afterResponse();
                return CommonHelper::responseSuccess('order_return_request_sent_successfully');
            } else {

                $order_item->active_status = $postStatus;

                $order_item->save();
                dispatch(function () use ($order_item) {
                    try {
                        CommonHelper::sendOrderItemStatusMailNotification($order_item, 'order_item_status_update');
                    } catch (\Exception $e) {
                        Log::error("Order status update mail/notification error :", [$e->getMessage()]);
                    }
                })->afterResponse();

                return CommonHelper::responseSuccess('order_status_updated_successfully');
            }
        }
    }

    /**
     * Optional filters of the orders list: search (order id or product name), status (comma separated
     * active_status codes) and from_date / to_date (order date in the panel's timezone, both inclusive).
     * Returned as a closure so the count and the page use exactly the same conditions.
     */
    private function orderListFilters(Request $request): \Closure
    {
        $search = ltrim(trim((string) $request->get('search', '')), '#');
        $statuses = array_values(array_filter(array_map('intval', explode(',', (string) $request->get('status', '')))));
        $from = $request->get('from_date');
        $to = $request->get('to_date');
        $langId = app()->bound('lang_id') ? app('lang_id') : 0;

        return function ($query) use ($search, $statuses, $from, $to, $langId) {
            if ($statuses) {
                $query->whereIn('orders.active_status', $statuses);
            }
            if ($from) {
                $query->whereDate('orders.created_at', '>=', $from);
            }
            if ($to) {
                $query->whereDate('orders.created_at', '<=', $to);
            }
            if ($search === '') {
                return;
            }
            $like = '%' . addcslashes($search, '%_\\') . '%';
            $query->where(function ($match) use ($search, $like, $langId) {
                $match->whereExists(function ($items) use ($like, $langId) {
                    $items->select(DB::raw(1))->from('order_items as oi')
                        ->whereColumn('oi.order_id', 'orders.id')
                        ->whereNull('oi.deleted_at')
                        ->where(function ($name) use ($like, $langId) {
                            // The name saved with the order, or the product's name in the request language.
                            $name->where('oi.product_name', 'like', $like)
                                ->orWhereExists(function ($translated) use ($like, $langId) {
                                    $translated->select(DB::raw(1))->from('product_variants as v')
                                        ->join('product_translations as pt', 'pt.product_id', '=', 'v.product_id')
                                        ->whereColumn('v.id', 'oi.product_variant_id')
                                        ->where('pt.language_id', $langId)
                                        ->where('pt.name', 'like', $like);
                                });
                        });
                });
                if (ctype_digit($search)) {
                    $match->orWhere('orders.id', 'like', $like);
                }
            });
        };
    }

    public function getOrders(Request $request)
    {
        // An unbounded limit returned every order (and all its items) in one response.
        $limit = min(100, max(1, (int) ($request->limit ?? 12)));
        $offset = max(0, (int) ($request->offset ?? 0));
        $page = $request->get('page', 0);

        $order_id = $request->order_id;
        $user_id = auth()->user()->id;
        $moduleId = request()->header('X-Module-Id') ?: 1;

        $dates = \Illuminate\Support\Facades\Validator::make($request->only('from_date', 'to_date'), [
            'from_date' => 'nullable|date_format:Y-m-d',
            'to_date' => 'nullable|date_format:Y-m-d',
        ]);
        if ($dates->fails()) {
            return CommonHelper::responseError($dates->errors()->first());
        }
        $listFilters = $this->orderListFilters($request);

        $sql = Order::select(DB::raw("count(id) as total"))
            ->where("user_id", $user_id)
            ->where("module_id", $moduleId);
        if (!empty($order_id)) {
            $sql = $sql->where("id", $order_id);
        }

        if (isset($request->order_status_id) && $request->order_status_id != 0 && $request->order_status_id != "") {
            $sql = $sql->where("active_status", "=", $request->order_status_id);
        }

        if (isset($request->order_type) && !empty($request->order_type)) {
            $sql = $sql->where("order_type", "=", $request->order_type);
        }

        if (isset($request->type)) {
            $activeTypeStatus = [OrderStatusList::$paymentPending, OrderStatusList::$received, OrderStatusList::$processed, OrderStatusList::$outForDelivery, OrderStatusList::$shipped, OrderStatusList::$selfPickupPending, OrderStatusList::$selfPickupReady];
            $previousTypeStatus = [OrderStatusList::$delivered, OrderStatusList::$cancelled, OrderStatusList::$returned, OrderStatusList::$selfPickupPicked];
            if ($request->type == Order::$activeType) {
                $sql = $sql->whereIn('orders.active_status', $activeTypeStatus);
            } else {
                $sql = $sql->whereIn('orders.active_status', $previousTypeStatus);
            }
        }
        $listFilters($sql);
        $total = $sql->first();
        $sql = Order::select(
            "orders.*",
            'orders.address as order_address',
            'orders.mobile as order_mobile',
            'orders.id as order_id',
            "dboys.name as delivery_boy_name",
            "dboys.mobile as delivery_boy_mobile",

            DB::raw('(select name from users as u where u.id = orders.user_id) as user_name'),
            'address.address',
            'address.landmark',
            'address.area',
            'address.city',
            'address.state',
            'address.pincode',
            'address.country'
        )->from("orders")
            ->leftJoin('user_addresses as address', 'orders.address_id', '=', 'address.id')
            ->leftJoin('delivery_boys as dboys', 'orders.delivery_boy_id', '=', 'dboys.id')
            ->where("orders.user_id", "=", $user_id)
            ->where("orders.module_id", "=", $moduleId);
        if (!empty($order_id)) {
            $sql = $sql->where("orders.id", "=", $order_id);
        }

        if (isset($request->order_status_id) && $request->order_status_id != 0 && $request->order_status_id != "") {
            $sql = $sql->where("orders.active_status", "=", $request->order_status_id);
        }

        if (isset($request->order_type) && !empty($request->order_type)) {
            $sql = $sql->where("orders.order_type", "=", $request->order_type);
        }

        if (isset($request->type)) {
            $activeTypeStatus = [OrderStatusList::$paymentPending, OrderStatusList::$received, OrderStatusList::$processed, OrderStatusList::$outForDelivery, OrderStatusList::$shipped, OrderStatusList::$selfPickupPending, OrderStatusList::$selfPickupReady];
            $previousTypeStatus = [OrderStatusList::$delivered, OrderStatusList::$cancelled, OrderStatusList::$returned, OrderStatusList::$selfPickupPicked];
            if ($request->type == Order::$activeType) {
                $sql = $sql->whereIn('orders.active_status', $activeTypeStatus);
            } else {
                $sql = $sql->whereIn('orders.active_status', $previousTypeStatus);
            }
        }
        $listFilters($sql);
        $res = $sql->orderBy("orders.id", "DESC")->skip($offset)->take($limit)->get();

        $productRatingSetting = (int) (Setting::get_value('product_rating') ?? 0);
        $isProductRatingEnabled = $productRatingSetting === 1;
        $moduleIdForEstimate = request()->header('X-Module-Id');
        $deliveryEstimateDays = (int) (Setting::get_value('delivery_estimate_days_' . $moduleIdForEstimate) ?? 0);
        $res = $res->makeHidden(['image', 'updated_at', 'deleted_at', 'current_status']);

        $langCode = app('lang_code') ?? 'en';
        app()->setLocale($langCode);

        $orderIds = $res->pluck('id')->toArray();
        $orderStatusesByOrderId = orderStatus::whereIn('order_id', $orderIds)->get()->groupBy('order_id');

        // One order belongs to one module (the cart is placed per module).
        $moduleName = (string) (DB::table('module_translations')->where('module_id', $moduleId)
            ->where('language_id', app()->bound('lang_id') ? app('lang_id') : 0)->value('name')
            ?: DB::table('modules')->where('id', $moduleId)->value('name'));

        $i = 0;
        foreach ($res as $key => $row) {
            $res[$key]->module_name = $moduleName;
            $res[$key]->order_status_name = OrderStatusList::getTranslatedName((int) $row->active_status);
            // Business details on the invoice: the order's own copy; locked once the invoice is issued.
            $res[$key]->business_details = \App\Services\BusinessDetailsService::ofOrder($row);
            $res[$key]->business_details_locked = \App\Services\BusinessDetailsService::locked($row) ? 1 : 0;
            $is_refundable = intval(Setting::get_value('is_delivery_charge_refundable') ?? 0);
            $res[$key]->is_delivery_charge_refundable = $is_refundable;
            $res[$key]->is_delivery_charges_refundable = $is_refundable;
            $res[$key]->address = $row->address . " " . $row->landmark . " " . $row->area . " " . $row->city . " " . $row->state . "-" . $row->pincode . " " . $row->country;
            if (is_string($row->additional_charges)) {
                $res[$i]['additional_charges'] = CommonHelper::localizeOrderCharges($row->additional_charges);
            } elseif (is_array($row->additional_charges)) {
                $res[$i]['additional_charges'] = CommonHelper::localizeOrderCharges($row->additional_charges);
            } else {
                $res[$i]['additional_charges'] = [];
            }
            $generate_otp = Setting::get_value("generate_otp");
            if ($generate_otp == 0) {
                $res[$key]->otp = 0;
            }
            $product_rating = Setting::get_value("product_rating");
            $res[$key]->product_rating = $product_rating ?? 0;
            // echo "meri ek tang nakli hain me hoki ka bohot bada khiladi hun";
            $final_sub_total = 0;
            $sub_total = 0;

            $row->promo_code = explode('(', $row->promo_code)[0];

            if ($row->discount > 0) {

                $discounted_amount = $row->total * $row->discount / 100;
                $final_total = $row->total - $discounted_amount;
                $discount_in_rupees = $row->total - $final_total;
            } else {
                $discount_in_rupees = 0;
            }

            $res[$i]['discount_rupees'] = $discount_in_rupees;
            $final_total = $res[$i]['final_total'];
            $res[$i]['final_total'] = $final_total;

            $res[$i]['date'] = CommonHelper::formatDateTime($row->created_at);
            $res[$i]['created_at'] = $row->created_at;
            // The estimate-in-days setting belongs to Fixed Time Window only. A Quick Delivery order is
            // delivered within minutes of the order, so its estimate date is the order's own date.
            if (($row->slot_type ?? null) === 'express') {
                // Quick Delivery has no estimate date, so the field is left out of the reply. It shows
                // the minutes instead, like the cart does.
                $res[$i]['delivery_minutes'] = $this->expressSlotMinutes($row->module_id ?? null);
            } else {
                $res[$i]['estimate_date'] = CommonHelper::formatDate(
                    Carbon::parse($row->created_at)->addDays($deliveryEstimateDays)
                );
            }

            $res[$i]['bank_transfer_message'] = !empty($res[$i]['bank_transfer_message']) ? $res[$i]['bank_transfer_message'] : "";
            $res[$i]['bank_transfer_status'] = !empty($res[$i]['bank_transfer_status']) ? $res[$i]['bank_transfer_status'] : 0;

            if ($row->order_type == 'selfpickup' && !empty($row->pickup_address)) {
                if (is_string($row->pickup_address)) {
                    $pickupAddress = json_decode($row->pickup_address, true) ?? [];
                } else {
                    $pickupAddress = $row->pickup_address;
                }

                if (empty($pickupAddress['seller_mobile'])) {
                    $sellerMobile = OrderItem::where('order_id', $row->id)
                        ->join('sellers', 'order_items.seller_id', '=', 'sellers.id')
                        ->value('sellers.mobile');

                    if ($sellerMobile) {
                        $pickupAddress['seller_mobile'] = $sellerMobile;
                    }
                }

                $res[$i]['pickup_address'] = $pickupAddress;
            } else {
                $res[$i]['pickup_address'] = [];
            }

            $orderStatus = $orderStatusesByOrderId->get($row['id'], collect());
            $data = array();
            foreach ($orderStatus as $status) {
                $subData = array();
                array_push($subData, $status->status, CommonHelper::formatDateTime($status->created_at));
                array_push($data, $subData);
            }
            $res[$i]['status'] = json_encode($data);

            $items = OrderItem::with('images')->select(
                'oi.*',
                'v.id as variant_id',
                'p.id as product_id',
                'p.name',
                'p.image',
                'p.manufacturer',
                'p.made_in',
                'p.return_status as live_return_status',
                'p.return_days as live_return_days',
                'p.cancelable_status as live_cancelable_status',
                'p.till_status as live_till_status',
                'v.measurement',
                'v.stock_unit_id',

                DB::raw('(select short_code from attribute_values where attribute_values.attribute_id = v.stock_unit_id limit 1) as unit'),
                'co.name as country_made_in',
                's.name as seller_name',
                's.formatted_address as seller_address',
                's.place_name as seller_place_name',
                's.latitude as seller_latitude',
                's.longitude as seller_longitude',
                DB::raw('(SELECT status FROM return_requests WHERE order_item_id = oi.id) as return_requested'),
                DB::raw('(SELECT reason FROM return_requests WHERE order_item_id = oi.id) as return_reason'),
                DB::raw('(SELECT remarks FROM return_requests WHERE order_item_id = oi.id) as return_remarks')
            )
                ->from('order_items as oi')
                ->leftJoin('product_variants as v', 'oi.product_variant_id', '=', 'v.id')
                ->leftJoin('products as p', 'v.product_id', '=', 'p.id')
                ->leftJoin('sellers as s', 'oi.seller_id', '=', 's.id')
                ->leftJoin("countries as co", "p.made_in", "=", "co.id")
                ->where('oi.order_id', '=', $row['id'])
                ->orderBy('oi.id', 'ASC')
                ->get();

            // Fallback for items whose product has no main image set: use the first gallery
            // image (matching the variant if there is one, else the product's general gallery).
            $itemsMissingImageProductIds = $items->filter(fn($item) => empty($item->image))->pluck('product_id')->filter()->unique()->toArray();
            $galleryImagesByProductId = collect();
            if (!empty($itemsMissingImageProductIds)) {
                $galleryImagesByProductId = ProductImages::whereIn('product_id', $itemsMissingImageProductIds)->get()->groupBy('product_id');
            }

            $itemVariantIds = $items->pluck('product_variant_id')->filter()->unique()->toArray();
            $itemProductIds = $items->pluck('product_id')->filter()->unique()->toArray();
            $itemIds = $items->pluck('id')->toArray();

            $itemVariantsById = ProductVariant::with('attributeValues.attribute')->whereIn('id', $itemVariantIds)->get()->keyBy('id');
            $itemTaxedByVariantId = ProductHelper::getTaxableAmountsBatch($itemVariantIds);
            $itemRatingsByProductId = CommonHelper::productRatingOfUserBatch($itemProductIds, $user_id);
            $itemPrescriptionsByItemId = empty($itemIds) ? collect() : DB::table('order_prescription_items as opi')
                ->join('order_prescriptions as op', 'opi.order_prescription_id', '=', 'op.id')
                ->whereIn('opi.order_item_id', $itemIds)
                ->select('opi.order_item_id', 'op.image')
                ->get()
                ->groupBy('order_item_id');

            // Resolve every addon option referenced by this order's items in one query,
            // same batching pattern CartApiController::resolveAddonOptions uses.
            $itemAddonOptionIds = $items
                ->flatMap(fn($item) => $item->selected_addon_ids ?? [])
                ->unique()
                ->values();
            $itemAddonOptionsById = $itemAddonOptionIds->isEmpty()
                ? collect()
                : \App\Models\AddonOption::whereIn('id', $itemAddonOptionIds)
                    ->select('id', 'name', 'price')
                    ->get()
                    ->keyBy('id');

            foreach ($items as $subkey => $item) {

                $items[$subkey]->selected_addons = collect($item->selected_addon_ids ?? [])
                    ->map(fn($optionId) => $itemAddonOptionsById->get($optionId))
                    ->filter()
                    ->values();

                if (empty($item->image)) {
                    $galleryImages = $galleryImagesByProductId->get($item->product_id);
                    if ($galleryImages) {
                        $fallback = $galleryImages->firstWhere('product_variant_id', $item->product_variant_id)
                            ?? $galleryImages->firstWhere('product_variant_id', 0)
                            ?? $galleryImages->first();
                        if ($fallback) {
                            $items[$subkey]->image = $fallback->image;
                        }
                    }
                }

                $taxed = $itemTaxedByVariantId->get($item->product_variant_id);

                $items[$subkey]->made_in = $item->country_made_in ?? "";
                $items[$subkey]->created_at = $item->created_at;

                if (is_string($item->tax_breakdown ?? null)) {
                    $items[$subkey]->tax_breakdown = json_decode($item->tax_breakdown, true);
                }
                // Add tax_amount to price and discounted_price
                $tax_amount = (float) ($item->tax_amount ?? 0);
                $items[$subkey]->price = (float) CommonHelper::doubleNumber($item->price + $tax_amount);
                $items[$subkey]->discounted_price = (float) CommonHelper::doubleNumber(
                    ($item->discounted_price != 0 ? $item->discounted_price + $tax_amount : 0)
                );

                $items[$subkey]->effective_price = (float) CommonHelper::doubleNumber(
                    ($item->discounted_price !== null && $item->discounted_price != 0)
                        ? $item->discounted_price
                        : ($taxed->taxable_amount ?? $item->price)
                );
                // Prefer the policy snapshotted on the order item at order-place time; older
                // rows placed before that snapshot existed fall back to the live product policy.
                $policy_cancelable_status = $item->cancelable_status ?? $item->live_cancelable_status;
                $policy_till_status = $item->till_status ?? $item->live_till_status;
                $policy_return_status = $item->return_status ?? $item->live_return_status;
                $policy_return_days = $item->return_days ?? $item->live_return_days;

                $cancelableStatusList = array(OrderStatusList::$received, OrderStatusList::$processed, OrderStatusList::$shipped, OrderStatusList::$outForDelivery);

                if (($policy_cancelable_status == 1) && intval($item->active_status) <= intval($policy_till_status) && in_array($item->active_status, $cancelableStatusList)) {
                    $items[$subkey]->cancelable_status = 1;
                } else {
                    $items[$subkey]->cancelable_status = 0;
                }

                // Return window counts from delivery; older rows without delivered_at use the order date.
                $created_at = date_create(date('Y-m-d', strtotime($item->delivered_at ?? $row->created_at)));
                $current_data = date_create(date('Y-m-d'));
                $order_days = abs(date_diff($created_at, $current_data)->format('%R%a'));

                // Cashback redeemed early: the customer gave up returns on this order.
                if ((int) ($row->cashback_redeemed_early ?? 0) !== 1 && ($policy_return_status == 1) && intval($order_days) <= intval($policy_return_days) && intval($item->active_status) == OrderStatusList::$delivered) {
                    $items[$subkey]->return_status = 1;
                } else {
                    $items[$subkey]->return_status = 0;
                }
                $items[$subkey]->item_rating = $itemRatingsByProductId->get($item->product_id, collect());

                // Fetch prescriptions for this order item
                $itemPrescriptions = $itemPrescriptionsByItemId->get($item->id, collect());

                $prescriptionUrls = [];
                foreach ($itemPrescriptions as $ip) {
                    $prescriptionUrls[] = \App\Helpers\MediaStorage::url($ip->image);
                }
                $items[$subkey]->prescriptions = $prescriptionUrls;

                $variant = $itemVariantsById->get($item->product_variant_id);
                $items[$subkey]->attribute_values = $variant->attributeValues ?? [];
            }
            $items = $items->makeHidden(['image', 'images', 'updated_at', 'deleted_at', 'status', 'current_status', 'country_made_in', 'selected_addon_ids']);

            $res[$i]['items'] = $items;
            // Promo cashback: amount, status, release date, and whether "Redeem now" (gives up returns) is offered.
            $res[$i]['cashback'] = \App\Services\PromoCashbackService::summary($row instanceof Order ? $row : Order::withoutGlobalScopes()->find($row->id));
            // The plain cashback column as a number (the app reads `cashback` above for the full picture).
            if (array_key_exists('cashback_amount', $res[$i]->getAttributes())) {
                $res[$i]['cashback_amount'] = (float) $res[$i]['cashback_amount'];
            }
            // Seller-wise invoices: one entry per seller ("-1", "-2"... with that seller's share); [] for other orders.
            $res[$i]['seller_invoices'] = \App\Services\SellerInvoiceSplit::summary((int) $row->id);
            $res[$i]['status'] = json_decode($res[$i]['status']);
            $res[$i]['product_rating'] = $isProductRatingEnabled;
            $res[$i]['final_total'] = strval($row['final_total']);
            $res[$i]['total'] = strval($row['total']);
            if ($row->order_type == 'selfpickup') {
                unset($res[$i]['delivery_charge']);
            }

            $i++;
        }

        if (!empty($res) && $total->total !== 0) {
            return CommonHelper::responseWithData($res, $total->total);
        } else {
            return CommonHelper::responseError(__('no_orders_found'));
        }
    }

    /** The logged-in customer's own order (any module, incl. soft-deleted rows the invoice may still show). */
    private function isOwnOrder($orderId): bool
    {
        $userId = auth()->id();
        return $userId && Order::withoutGlobalScopes()->where('id', (int) $orderId)->where('user_id', $userId)->exists();
    }

    public function generateOrderInvoice(Request $request)
    {
        if (!$this->isOwnOrder($request->order_id)) {
            return CommonHelper::responseError('order_not_found_4');
        }
        $data = CommonHelper::getOrderDetails($request->order_id, true);
        if (!$data["order"]) {
            return CommonHelper::responseError('order_not_found_4');
        }
        CommonHelper::AdditionalChargesArray($data['order']);
        $invoice = CommonHelper::generateOrderInvoice($data);
        return CommonHelper::responseWithData($invoice);
    }

    public function downloadOrderInvoice(Request $request)
    {
        if (!$this->isOwnOrder($request->order_id)) {
            return CommonHelper::responseError('order_not_found_4');
        }
        $data = CommonHelper::getOrderDetails($request->order_id, true);
        if (!$data["order"]) {
            return CommonHelper::responseError('order_not_found_4');
        }
        CommonHelper::AdditionalChargesArray($data['order']);
        return CommonHelper::downloadOrderInvoice($request->order_id);
    }

    /**
     * "Ready in N minutes" of the module's Quick Delivery slot (one per module), cached for this
     * request. Null when the module has no Quick Delivery slot.
     */
    private function expressSlotMinutes($moduleId): ?int
    {
        static $cache = [];
        $key = (int) $moduleId;
        if (!array_key_exists($key, $cache)) {
            $minutes = \App\Models\TimeSlot::withoutGlobalScopes()
                ->where('module_id', $key)
                ->where('slot_type', 'express')
                ->where('status', 1)
                ->orderBy('id')
                ->value('duration_minutes');
            $cache[$key] = $minutes !== null ? (int) $minutes : null;
        }
        return $cache[$key];
    }

    /** The rider's position is shared while the order is on its way: not after it was delivered, cancelled or returned. */
    private function trackingClosed($orderId): bool
    {
        $status = Order::withoutGlobalScope('module')->where('id', (int) $orderId)->value('active_status');
        return in_array((int) $status, [(int) OrderStatusList::$delivered, (int) OrderStatusList::$cancelled, (int) OrderStatusList::$returned, (int) OrderStatusList::$selfPickupPicked], true);
    }

    public function getLiveTrackingDetails(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'order_id' => 'required|numeric|exists:orders,id',
        ]);

        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }

        // Retrieve the order ID from the request
        $orderId = $request->input('order_id');
        if (!$this->isOwnOrder($orderId) || $this->trackingClosed($orderId)) {
            return CommonHelper::responseError('live_tracking_not_available_2');
        }

        // Latest rider position (live_tracking, or the rider's own position if that is newer)
        $trackingData = LiveTracking::freshestFor(Order::withoutGlobalScope('module')->find($orderId));

        // Check if the tracking data exists
        if ($trackingData) {
            return CommonHelper::responseSuccessWithData('live_tracking_detail_fetched_successfully', $trackingData);
        } else {
            return CommonHelper::responseError('live_tracking_not_available_2');
        }
    }

    /**
     * Road route from the driver's latest live location to the order's delivery address,
     * for the customer's live tracking map. Poll alongside /live_tracking.
     */
    public function getLiveTrackingRoute(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'order_id' => 'required|numeric|exists:orders,id',
        ]);
        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }

        if (!$this->isOwnOrder($request->input('order_id')) || $this->trackingClosed($request->input('order_id'))) {
            return CommonHelper::responseError('live_tracking_not_available_2');
        }
        $order = Order::withoutGlobalScope('module')->find($request->input('order_id'));
        $payload = LiveTracking::routePayload($order);
        if (!$payload) {
            return CommonHelper::responseError('live_tracking_not_available_2');
        }

        return CommonHelper::responseSuccessWithData('live_tracking_route_fetched_successfully', $payload);
    }

    /** Pusher/Reverb private-channel auth for the customer's live tracking subscription. */
    public function broadcastAuth(Request $request)
    {
        // This route already ran through auth:api-customers. The channel lists the admin guard
        // first, and a customer's token id can also match an admin row - so pin the caller to the
        // customer for every guard, otherwise that admin is picked and the owner check fails.
        $customer = auth('api-customers')->user();
        $request->setUserResolver(fn ($guard = null) => $customer);

        return \Illuminate\Support\Facades\Broadcast::auth($request);
    }

    public function getOrderStatusPhonepe(Request $request)
    {
        $request->validate([
            'transaction_id' => 'required|string'
        ]);
        try {
            $transactionId = (string) $request->transaction_id;
            $callerId = (int) auth()->id();

            // What this payment is for comes from OUR merchant order id (TXN<time>-<type>-<id>-<user>, built in
            // createOrderonPhonepe), never from data PhonePe echoes back: that is merchant-defined and the caller
            // may use a merchant of their own.
            $idParts = explode('-', $transactionId);
            if (count($idParts) < 3 || !in_array($idParts[1], ['order', 'wallet', 'subscription'], true)) {
                return CommonHelper::responseError('invalid_transaction_id');
            }
            $ownerId = (int) end($idParts);
            if ($callerId === 0 || $ownerId !== $callerId) {
                return CommonHelper::responseError('invalid_transaction_id');
            }
            $metaInfo = [
                'type' => $idParts[1],
                'order_id' => $idParts[1] === 'order' ? (int) $idParts[2] : 0,
                'user_id' => $callerId,
                'subscription_plan_id' => $idParts[1] === 'subscription' ? (int) $idParts[2] : 0,
            ];

            // State and amount come from PhonePe, asked with the server-held credentials and the configured mode.
            $verified = TransactionHelper::verifyPhonepeOrder($transactionId);
            if (!$verified) {
                return CommonHelper::responseError('phonepe_status_not_available_yet_try_again');
            }
            $paymentDetails = ['state' => $verified['state'], 'transactionId' => $transactionId, 'amount' => $verified['amount']];
            $paidAmount = ((int) $verified['amount']) / 100;

            $website_url = Setting::get_value('website_url') ?? "";

            try {
                if (($paymentDetails['state'] ?? '') == 'COMPLETED') {
                    // transaction

                    $order_id = $metaInfo['order_id'] ?? 0;

                    if (($metaInfo['type'] ?? '') == 'order') {

                        $txn_id = $paymentDetails['transactionId'] ?? '';
                        if (!empty($txn_id)) {
                            $existingTransaction = Transaction::where('txn_id', $txn_id)->first();
                            if ($existingTransaction) {
                                Log::info("Phonepe getOrderStatusPhonepe - Transaction " . $txn_id . " already exists. Skipping duplicate processing.");
                                return CommonHelper::responseWithData(['status' => $paymentDetails['state'], 'order_id' => $metaInfo['order_id'], 'user_id' => $metaInfo['user_id'], 'type' => $metaInfo['type']]);
                            }
                        }

                        $order = Order::withTrashed()->where('id', $metaInfo['order_id'] ?? 0)->first();
                        $user = User::where('id', $metaInfo['user_id'] ?? 0)->first();
                        if (!$order || (int) $order->user_id !== $callerId || !$user) {
                            return CommonHelper::responseError('invalid_order_id');
                        }

                        // The money PhonePe took must be what the order costs.
                        if (!PaymentGuard::amountMatches($paidAmount, PaymentGuard::orderAmount($order))) {
                            Log::warning('Phonepe status refused: amount does not match the order', ['order' => $order->id, 'paid' => $paidAmount]);
                            return CommonHelper::responseError('payment_does_not_match_the_order');
                        }

                        if ($order->active_status != OrderStatusList::$paymentPending) {
                            Log::info("Phonepe getOrderStatusPhonepe - Order " . $order->id . " is not in payment pending status (current status: " . $order->active_status . "). Skipping duplicate processing.");
                            return CommonHelper::responseWithData(['status' => $paymentDetails['state'], 'order_id' => $metaInfo['order_id'], 'user_id' => $metaInfo['user_id'], 'type' => $metaInfo['type']]);
                        }

                        // The wallet part of the order must really be there: all or nothing, else the order stays unpaid.
                        // Debit, transaction, ledger row, order and items are one unit: a failure half way used to leave the
                        // wallet debited and the order pending.
                        DB::beginTransaction();
                        try {
                        // One PhonePe payment settles once, shared with the webhook (same claim key); the claim is part of this
                        // transaction, so a process killed half way leaves no claim behind.
                        if (!PaymentGuard::claim('phonepe', $txn_id)) {
                            DB::rollBack();
                            return CommonHelper::responseWithData(['status' => $paymentDetails['state'], 'order_id' => $metaInfo['order_id'], 'user_id' => $metaInfo['user_id'], 'type' => $metaInfo['type']]);
                        }
                        // Pending -> paid in one conditional write: a cancel that landed after the read above is not overwritten.
                        if ($order->trashed() || !PaymentGuard::markOrderPaid((int) $order->id, PaymentGuard::paidStatus($order))) {
                            DB::rollBack();
                            PaymentGuard::releaseClaims();
                            return CommonHelper::responseWithData(['status' => $paymentDetails['state'], 'order_id' => $metaInfo['order_id'], 'user_id' => $metaInfo['user_id'], 'type' => $metaInfo['type']]);
                        }
                        if (!PaymentGuard::debitWallet((int) $order->user_id, (float) ($order->wallet_balance ?? 0))) {
                            DB::rollBack();
                            PaymentGuard::releaseClaims();
                            Log::warning('Phonepe status: wallet balance cannot cover the wallet part, order left unpaid', ['order' => $order->id]);
                            return CommonHelper::responseError('wallet_balance_cannot_cover_this_order');
                        }

                        $transactionData = array();
                        $transactionData['user_id'] = $metaInfo['user_id'] ?? 0;
                        $transactionData['order_id'] = $metaInfo['order_id'] ?? 0;
                        $transactionData['type'] = Transaction::$typePhonepe;
                        $transactionData['txn_id'] = $txn_id;
                        $transactionData['payu_txn_id'] = "";
                        $transactionData['amount'] = ($paymentDetails['amount'] ?? 0) / 100;
                        $transactionData['status'] = Transaction::$statusSuccess;
                        $transactionData['message'] = 'txn_order_payment';
                        $transactionData['transaction_date'] = now();

                        $transaction = Transaction::create($transactionData);
                        $user_wallet_balance = $user->balance;

                        if ($order->order_type == 'selfpickup') {
                            $order->active_status = OrderStatusList::$selfPickupPending;
                        } else {
                            $order->active_status = OrderStatusList::$received;
                        }
                        $order->transaction_id = $transaction->id ?? 0;

                        if (isset($order->wallet_balance) && $order->wallet_balance > 0) {
                            // The balance was already taken above (PaymentGuard::debitWallet); record the wallet transaction.
                            CommonHelper::addWalletTransaction($order_id, 0, $user->id, 'debit', $order->wallet_balance, 'wallet_used_against_order_placement', 1, Transaction::$paymentTypePhonepe);
                        }

                        $order->save();

                        $excludedStatuses = [OrderStatusList::$cancelled, OrderStatusList::$returned];
                        // Update the order items
                        OrderItem::where("order_id", $order->id)
                            ->whereNotIn("active_status", $excludedStatuses)
                            ->update(['active_status' => $order->active_status]);
                        DB::commit();
                        } catch (\Throwable $settleError) {
                            DB::rollBack();
                            PaymentGuard::releaseClaims();
                            throw $settleError;
                        }

                        // Send Push notifications & Email & SMS
                        try {
                            dispatch(function () use ($order) {
                                // Panel notification first, in its own guard (see place order above).
                                try {
                                    CommonHelper::sendOrderNotificationsToAdmins($order, 'new_order', $order->delivery_boy_id ?? null);
                                } catch (\Throwable $e) {
                                    Log::error("Place order panel notification error :", [$e->getMessage()]);
                                }
                                try {
                                    CommonHelper::sendNotificationOrderStatus($order);
                                } catch (\Throwable $e) {
                                    Log::error("Place order push notification error :", [$e->getMessage()]);
                                }
                            })->afterResponse();
                        } catch (\Exception $e) {
                            Log::error("Place orderNotification error :", [$e->getMessage()]);
                        }
                        try {
                            Log::info("Place order send mail :", [$order]);
                            dispatch(new SendEmailJob($order))->afterResponse();
                        } catch (\Exception $e) {
                            Log::error("Place order Send mail error :", [$e->getMessage()]);
                        }

                        //Place Order Send SMS
                        try {
                            CommonHelper::sendSmsOrderStatus($order, $order->active_status);
                        } catch (\Exception $e) {
                            Log::error("Place order SMS error :", [$e->getMessage()]);
                        }

                        return CommonHelper::responseWithData(['status' => $paymentDetails['state'], 'order_id' => $metaInfo['order_id'], 'user_id' => $metaInfo['user_id'], 'type' => $metaInfo['type']]);
                    } elseif (($metaInfo['type'] ?? '')  == 'wallet') {
                        // \Log::info("phonepe Callbackwallet: " . print_r($response, true));

                        $txn_id = $paymentDetails['transactionId'] ?? '';
                        if (!empty($txn_id)) {
                            $existingWalletTxn = WalletTransaction::where('txn_id', $txn_id)->first();
                            if ($existingWalletTxn) {
                                Log::info("Phonepe getOrderStatusPhonepe - Wallet Transaction " . $txn_id . " already exists. Skipping duplicate recharge.");
                                return CommonHelper::responseWithData(['status' => $paymentDetails['state'], 'order_id' => $metaInfo['order_id'], 'user_id' => $metaInfo['user_id'], 'type' => $metaInfo['type']]);
                            }
                        }

                        if ($paidAmount <= 0 || !PaymentGuard::claim('phonepe', $transactionId)) {
                            return CommonHelper::responseWithData(['status' => $paymentDetails['state'], 'order_id' => $metaInfo['order_id'], 'user_id' => $metaInfo['user_id'], 'type' => $metaInfo['type']]);
                        }

                        $walletTransactionData = array();
                        $walletTransactionData['user_id'] =  $metaInfo['user_id'] ?? 0;
                        $walletTransactionData['order_id'] = '';
                        $walletTransactionData['type'] = 'credit';
                        $walletTransactionData['payment_type'] = Transaction::$paymentTypePhonepe;
                        $walletTransactionData['txn_id'] =  $paymentDetails['transactionId'] ?? '';
                        $walletTransactionData['amount'] = ($paymentDetails['amount'] ?? 0) / 100;
                        $walletTransactionData['status'] = Transaction::$statusSuccess;
                        $walletTransactionData['message'] = 'wallet_successfully_recharged';
                        $walletTransactionData['transaction_date'] = now();
                        // Ledger row and balance together: if either fails nothing is kept and the claim is given back.
                        DB::transaction(function () use ($walletTransactionData, $metaInfo) {
                            WalletTransaction::create($walletTransactionData);
                            CommonHelper::addUserWalletBalance($walletTransactionData['amount'], $metaInfo['user_id'] ?? 0);
                        });

                        return CommonHelper::responseWithData(['status' => $paymentDetails['state'], 'order_id' => $metaInfo['order_id'], 'user_id' => $metaInfo['user_id'], 'type' => $metaInfo['type']]);
                    } elseif (($metaInfo['type'] ?? '') == 'subscription') {
                        // Handle subscription payment
                        $user_id = $metaInfo['user_id'] ?? 0;
                        $subscription_plan_id = $metaInfo['subscription_plan_id'] ?? 0;

                        $txn_id = $paymentDetails['transactionId'] ?? '';
                        if (!empty($txn_id)) {
                            $existingTxn = Transaction::where('txn_id', $txn_id)->first();
                            if ($existingTxn) {
                                Log::info("Phonepe getOrderStatusPhonepe - Subscription Transaction " . $txn_id . " already exists. Skipping duplicate activation.");
                                return CommonHelper::responseWithData(['status' => $paymentDetails['state'], 'order_id' => $metaInfo['order_id'], 'user_id' => $metaInfo['user_id'], 'type' => $metaInfo['type']]);
                            }
                        }

                        if ($subscription_plan_id > 0) {
                            $subscriptionPlan = SubscriptionPlan::where('id', $subscription_plan_id)
                                ->where('status', 1)
                                ->first();

                            if ($subscriptionPlan) {
                                $subscription_amount = $subscriptionPlan->discounted_price ?? $subscriptionPlan->price;
                                if (!PaymentGuard::amountMatches($paidAmount, PaymentGuard::planAmount($subscriptionPlan))) {
                                    Log::warning('Phonepe status refused: amount does not match the plan', ['plan' => $subscriptionPlan->id, 'paid' => $paidAmount]);
                                    return CommonHelper::responseError('payment_does_not_match_the_plan');
                                }
                                if (!PaymentGuard::claim('phonepe', $transactionId)) {
                                    return CommonHelper::responseWithData(['status' => $paymentDetails['state'], 'subscription_plan_id' => $subscription_plan_id, 'user_id' => $user_id, 'type' => $metaInfo['type']]);
                                }

                                // Transaction row and subscription together: either both exist or neither.
                                DB::transaction(function () use ($user_id, $subscription_amount, $paymentDetails, $subscriptionPlan) {
                                    $transactionData = array();
                                    $transactionData['user_id'] = $user_id;
                                    $transactionData['order_id'] = 0; // No order for subscription
                                    $transactionData['type'] = Transaction::$paymentTypePhonepe;
                                    $transactionData['txn_id'] = $paymentDetails['transactionId'] ?? '';
                                    $transactionData['payu_txn_id'] = "";
                                    $transactionData['amount'] = $subscription_amount;
                                    $transactionData['status'] = Transaction::$statusSuccess;
                                    $transactionData['message'] = 'txn_subscription_payment';
                                    $transactionData['transaction_date'] = now();
                                    Transaction::create($transactionData);

                                    UserSubscription::create([
                                        'user_id' => $user_id,
                                        'plan_id' => $subscriptionPlan->id,
                                        'plan_name' => $subscriptionPlan->name,
                                        'price_paid' => $subscription_amount,
                                        'discounted_price' => $subscriptionPlan->discounted_price,
                                        'free_delivery_above' => $subscriptionPlan->free_delivery_above,
                                        'start_date' => now()->toDateString(),
                                        'end_date' => now()->addDays($subscriptionPlan->days - 1)->toDateString(),
                                        'status' => 'active'
                                    ]);
                                });

                                return CommonHelper::responseWithData([
                                    'status' => $paymentDetails['state'],
                                    'subscription_plan_id' => $subscription_plan_id,
                                    'user_id' => $user_id,
                                    'type' => $metaInfo['type']
                                ]);
                            }
                        }
                    }
                } else {

                    // Only an explicit failure cancels, and only the caller's own order that is still waiting for payment.
                    // PENDING (or anything else) changes nothing: the customer may still be paying.
                    if (($metaInfo['type'] ?? '') == 'order' && in_array($paymentDetails['state'], ['FAILED', 'EXPIRED'], true)) {
                        \App\Services\OrderStockService::cancelOrder((int) ($metaInfo['order_id'] ?? 0), [OrderStatusList::$paymentPending], 'payment_not_completed', (int) $callerId);
                        return CommonHelper::responseWithData(['status' => $paymentDetails['state'] ?? 'FAILED', 'order_id' => $metaInfo['order_id'], 'user_id' => $metaInfo['user_id'], 'type' => $metaInfo['type']]);
                    }
                }
            } catch (\Exception $e) {
                Log::error("Error processing Phonepe callback: " . $e->getMessage());
                // Give the claim back, otherwise the customer is charged, not credited, and the retry is refused.
                PaymentGuard::releaseClaims();
                return CommonHelper::responseError('an_error_occurred_while_processing_the_callback');
            }

            // Every branch above returns; anything reaching here (non-order failure, unknown
            // type, missing/inactive subscription plan) would otherwise answer 200 with an empty body.
            return CommonHelper::responseWithData([
                'status' => $paymentDetails['state'] ?? 'FAILED',
                'order_id' => $metaInfo['order_id'] ?? null,
                'user_id' => $metaInfo['user_id'] ?? null,
                'type' => $metaInfo['type'] ?? null,
            ]);
        } catch (\Exception $e) {
            Log::error('PhonePe Status Check Error: ' . $e->getMessage());
            return CommonHelper::responseError('something_went_wrong');
        }
    }
}
