<?php

namespace App\Http\Controllers\API\Customer;

use App\Helpers\CommonHelper;
use App\Helpers\ProductHelper;
use App\Http\Controllers\Controller;
use App\Models\Cart;
use App\Models\Product;
use App\Models\ProductImages;
use App\Models\ProductVariant;
use App\Models\Seller;
use App\Models\AdditionalCharge;
use App\Models\Setting;
use App\Traits\HasTranslations;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Response;

class CartApiController extends Controller
{
    /**
     * Resolve every addon option referenced by a collection of cart rows in a single query,
     * keyed by option id, so per-row addon display never issues one query per row.
     */
    private function resolveAddonOptions($cartRows)
    {
        $optionIds = $cartRows
            ->flatMap(fn($row) => $row->selected_addon_ids ?? [])
            ->unique()
            ->values();

        if ($optionIds->isEmpty()) {
            return collect();
        }

        return \App\Models\AddonOption::whereIn('id', $optionIds)
            ->select('id', 'name', 'price', 'discounted_price')
            ->get()
            ->each(function ($option) {
                // Face price stays as-is for display, but callers summing addon cost should use
                // this - discounted_price, when set, is what's actually charged.
                $option->effective_price = $option->discounted_price > 0 ? $option->discounted_price : $option->price;
            })
            ->keyBy('id');
    }

    public function getUserCart(Request $request)
    {
        $is_self_pickup = (isset($request->is_self_pickup) && $request->is_self_pickup == 1) ? true : false;

        $validationRules = [];
        if (!$is_self_pickup) {
            $validationRules = [
                'latitude' => 'required|numeric|between:-90,90',
                'longitude' => 'required|numeric|between:-180,180',
            ];
        }

        $validator = Validator::make($request->all(), $validationRules, [
            'latitude.required' => __('the_latitude_field_is_required'),
            'longitude.required' => __('the_longitude_field_is_required')
        ]);
        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }

        $hasLocation = true; // lat/long are validated above for delivery requests

        HasTranslations::setOnlyIdAndTranslationsFor(['Product', 'Unit']);

        $type = $request->get('type', '');
        $user_id = $request->user('api-customers') ? $request->user('api-customers')->id : '';

        $variant_ids = explode(",", $request->variant_ids);

        if (ProductHelper::isItemAvailableInUserCart($user_id)) {
            $favoriteProductIds = \App\Models\Favorite::where('user_id', $user_id)->pluck('product_id')->toArray();

            $res = Cart::select(
                'carts.*',
                'products.slug',
                'products.cod_allowed',
                'products.image',
                'products.is_unlimited_stock',
                'products.require_prescription',
                'products.seller_id',
                'sellers.longitude',
                'sellers.latitude',
                'sellers.city_id'
            )
                ->Join('products', 'carts.product_id', '=', 'products.id')
                ->Join('product_variants', 'carts.product_variant_id', '=', 'product_variants.id')
                ->leftJoin('sellers', 'products.seller_id', '=', 'sellers.id')
                ->where('carts.save_for_later', '=', 0)
                ->where('user_id', '=', $user_id);
            
            $moduleId = request()->header('X-Module-Id') ?: 1;
            $res = $res->where('products.module_id', $moduleId);
            if ($request->variant_ids && $request->variant_ids !== "") {
                $res = $res->whereIn('carts.product_variant_id', $variant_ids);
            }
            $res = $res->orderBy('created_at', 'DESC')

                ->get();

            $seller_ids = array_values(array_unique(array_column($res->toArray(), 'seller_id')));

            $res = $res->makeHidden(['user_id', 'id', 'save_for_later', 'type', 'short_code', 'image', 'created_at', 'updated_at', 'seller_id', 'selected_addon_ids']);

            // One batched lookup for every addon option referenced across the whole cart -
            // never a per-row query, regardless of how many cart lines carry addons.
            $addonOptionsById = $this->resolveAddonOptions($res);

            foreach ($res as $key => $row) {

                if (isset($row->city_id) && $row->city_id != 0 && $row->city_id != "") {
                    if ($is_self_pickup) {
                        $row['is_deliverable'] = 1; // Self-pickup is always "deliverable"
                    } elseif (!$hasLocation) {
                        $row['is_deliverable'] = 0;
                    } else {
                        if (CommonHelper::isDeliverable($row->city_id, $request->latitude, $request->longitude)) {
                            $row['is_deliverable'] = 1;
                        } else {
                            $row['is_deliverable'] = 0;
                        }
                    }
                } else {
                    $row['is_deliverable'] = 0;
                }

                $item = ProductVariant::select(
                    'product_variants.*',
                    'products.cod_allowed',
                    'products.seller_id as seller_id',
                    'products.name',
                    'products.type as d_type',
                    'products.cod_allowed',
                    'products.slug',
                    'products.image',
                    'products.total_allowed_quantity',
                    DB::raw('(CASE WHEN taxes.percentage != "0" THEN taxes.percentage ELSE "0" END) AS tax_percentage'),
                    DB::raw('(CASE WHEN taxes.title != "" THEN taxes.title ELSE "" END) AS tax_title'),
                    'product_variants.measurement',
                    DB::raw('(select short_code from attribute_values where attribute_values.attribute_id = product_variants.stock_unit_id limit 1) AS short_code')
                )
                    ->Join('products', 'product_variants.product_id', '=', 'products.id')
                    ->leftJoin('taxes', 'products.tax_id', '=', 'taxes.id')
                    ->where('product_variants.id', $row->product_variant_id)
                    ->groupBy('product_variants.id')
                    ->orderBy('created_at', 'DESC')
                    ->first();
                $item = $item->makeHidden(['image', 'created_at', 'updated_at']);

                $res[$key]->type = $item->type;
                $res[$key]->measurement = $item->measurement;

                $taxed = ProductHelper::getTaxableAmount($item->id);

                $res[$key]->discounted_price =  CommonHelper::doubleNumber($taxed->taxable_discounted_price ?? $item->discounted_price);
                $res[$key]->price = CommonHelper::doubleNumber($taxed->taxable_price ?? $item->price);
                $res[$key]->taxable_amount = CommonHelper::doubleNumber($taxed->taxable_amount);
                $res[$key]->tax_percentage = (string) ($taxed->percentage ?? 0);
                $res[$key]->tax_title = $taxed->tax_title ?? '';
                $res[$key]->tax_breakdown = self::taxBreakdownWithAmounts($taxed);

                $res[$key]->stock = $item->stock;
                $res[$key]->images = CommonHelper::getImages($row->product_id, $row->product_variant_id);
                $res[$key]->total_allowed_quantity = $item->total_allowed_quantity;
                $res[$key]->name = $item->name;
                $res[$key]->short_code = $item->short_code;
                $res[$key]->status = $item->status;

                $res[$key]->product = Product::find($item->product_id);
                $res[$key]->other_variants_count = \App\Models\ProductVariant::where('product_id', $item->product_id)
                    ->where('id', '!=', $item->id)
                    ->where('status', \App\Models\ProductVariant::$statusAvailable)
                    ->where(function($q) use ($res, $key) {
                        if (!$res[$key]->product->is_unlimited_stock) {
                            $q->where('stock', '>', 0);
                        }
                    })
                    ->count();
                $res[$key]->attribute_values = $item->attributeValues;
                $res[$key]->cart_id = $row->id;
                $res[$key]->is_favorite = in_array($item->product_id, $favoriteProductIds) ? 1 : 0;
                $res[$key]->selected_addons = collect($row->selected_addon_ids ?? [])
                    ->map(fn($id) => $addonOptionsById->get($id))
                    ->filter()
                    ->values();
            }

            /*Save for Later*/
            $result = Cart::with('images')->select(
                'carts.*',
                'products.cod_allowed',
                'products.image',
                'products.is_unlimited_stock',
                'sellers.longitude',
                'sellers.latitude',
                'sellers.city_id'
            )
                ->Join('products', 'carts.product_id', '=', 'products.id')
                ->Join('product_variants', 'carts.product_variant_id', '=', 'product_variants.id')
                ->leftJoin('sellers', 'products.seller_id', '=', 'sellers.id')
                ->where('carts.save_for_later', 1)
                ->where('products.module_id', $moduleId)
                ->where('user_id', '=', $user_id)
                ->orderBy('created_at', 'DESC')
                ->get();

            $result = $result->makeHidden(['user_id', 'id', 'save_for_later', 'type', 'short_code', 'image', 'created_at', 'updated_at', 'boundary_points', 'selected_addon_ids']);
            $saveForLaterAddonOptionsById = $this->resolveAddonOptions($result);
            foreach ($result as $key => $rows) {

                if (isset($rows->city_id) && $rows->city_id != 0 && $rows->city_id != "") {
                    if ($is_self_pickup) {
                        $rows['is_deliverable'] = 1;
                    } elseif (!$hasLocation) {
                        $rows['is_deliverable'] = 0;
                    } else {
                        if (CommonHelper::isDeliverable($rows->city_id, $request->latitude, $request->longitude)) {
                            $rows['is_deliverable'] = 1;
                        } else {
                            $rows['is_deliverable'] = 0;
                        }
                    }
                } else {
                    $rows['is_deliverable'] = 0;
                }

                $item = ProductVariant::select(
                    'product_variants.*',
                    'products.cod_allowed',
                    'products.seller_id as seller_id',
                    'products.name',
                    'products.type as d_type',
                    'products.cod_allowed',
                    'products.slug',
                    'products.image',
                    'products.total_allowed_quantity',
                    DB::raw('(CASE WHEN taxes.percentage != "0" THEN taxes.percentage ELSE "0" END) AS tax_percentage'),
                    DB::raw('(CASE WHEN taxes.title != "" THEN taxes.title ELSE "" END) AS tax_title'),
                    'product_variants.measurement',
                    DB::raw('(select short_code from attribute_values where attribute_values.attribute_id = product_variants.stock_unit_id limit 1) AS short_code')
                )
                    ->leftJoin('products', 'product_variants.product_id', '=', 'products.id')
                    ->leftJoin('taxes', 'products.tax_id', '=', 'taxes.id')
                    ->where('product_variants.id', '=', $rows->product_variant_id)
                    ->groupBy('product_variants.id')
                    ->orderBy('created_at', 'DESC')
                    ->first();
                $item = $item->makeHidden(['image', 'created_at', 'updated_at']);

                $result[$key]->type = $item->type;
                $result[$key]->measurement = $item->measurement;

                $taxed = ProductHelper::getTaxableAmount($item->id);

                $result[$key]->discounted_price =  CommonHelper::doubleNumber($taxed->taxable_discounted_price ?? $item->discounted_price);
                $result[$key]->price = CommonHelper::doubleNumber($taxed->taxable_price ?? $item->price);
                $result[$key]->taxable_amount = CommonHelper::doubleNumber($taxed->taxable_amount);
                $result[$key]->tax_percentage = (string) ($taxed->percentage ?? 0);
                $result[$key]->tax_title = $taxed->tax_title ?? '';
                $result[$key]->tax_breakdown = self::taxBreakdownWithAmounts($taxed);

                $result[$key]->stock = $item->stock;
                $result[$key]->images = CommonHelper::getImages($rows->product_id, $rows->product_variant_id);
                $result[$key]->total_allowed_quantity = $item->total_allowed_quantity;
                $result[$key]->name = $item->name;
                $result[$key]->attribute_values = $item->attributeValues;
                $result[$key]->short_code = $item->short_code;
                $result[$key]->status = $item->status;

                $result[$key]->product = Product::find($item->product_id);
                $result[$key]->other_variants_count = \App\Models\ProductVariant::where('product_id', $item->product_id)
                    ->where('id', '!=', $item->id)
                    ->where('status', \App\Models\ProductVariant::$statusAvailable)
                    ->where(function($q) use ($result, $key) {
                        if (!$result[$key]->product->is_unlimited_stock) {
                            $q->where('stock', '>', 0);
                        }
                    })
                    ->count();
                $result[$key]->cart_id = $rows->id;
                $result[$key]->is_favorite = in_array($item->product_id, $favoriteProductIds) ? 1 : 0;
                $result[$key]->selected_addons = collect($rows->selected_addon_ids ?? [])
                    ->map(fn($id) => $saveForLaterAddonOptionsById->get($id))
                    ->filter()
                    ->values();
            }

            $outOfZone = false;
            $deliveryChargeMessage = '';
            if ($res->isNotEmpty() || (isset($result) && $result->isNotEmpty())) {

                $total = CommonHelper::getCartCount($user_id);
                $sub_total = $total->total_amount;

                $saved_amount =  $total->save_price -  $total->total_amount;
                $saved_amount = ($saved_amount <= 0) ? 0 : $saved_amount;

                // Delivery charge, promo, COD etc. only make sense with active (non save-for-later) items.
                if ($res->isNotEmpty()) {

                    $cod_payment_method = Setting::get_value('cod_payment_method');
                    if ($cod_payment_method == 1) {
                        $cod_mode = Setting::get_value('cod_mode');
                        if ($cod_mode == Setting::$codModeGlobal) {
                            $response['cod_allowed'] = 1;
                        } else {
                            $codArray = array_values(array_unique(array_column($res->toArray(), 'cod_allowed')));
                            $cod_allowed = implode(',', $codArray);
                            if ($cod_allowed == 1) {
                                $response['cod_allowed'] = intval($cod_allowed);
                            } else {
                                $response['cod_allowed'] = 0;
                            }
                        }
                    } else {
                        $response['cod_allowed'] = 0;
                    }

                    $reqPresArray = array_values(array_unique(array_column($res->toArray(), 'require_prescription')));
                    $response['require_prescription'] = in_array(1, $reqPresArray) ? 1 : 0;

                    $response['product_variant_id'] = $total->product_variant_id;
                    $response['quantity'] = $total->quantity;

                    $is_self_pickup_enabled = (isset($request->is_self_pickup) && $request->is_self_pickup == 1) ? true : false;

                    if ($is_self_pickup_enabled || !$hasLocation) {
                        $data = [
                            'status' => 1,
                            'data' => [
                                'total_delivery_charge' => 0,
                                'delivery_charge' => 0,
                                'is_delivery_charge_refundable' => intval(Setting::get_value('is_delivery_charge_refundable') ?? 0),
                                'is_delivery_charges_refundable' => intval(Setting::get_value('is_delivery_charge_refundable') ?? 0),
                                'delivery_charge_details' => []
                            ]
                        ];
                    } else {
                        // "Courier charges" cities: customer's pincode (optional address_id) and items per seller.
                        // A subscriber already entitled to free delivery skips the courier lookup.
                        $courierPincode = '';
                        if ($user_id && $request->filled('address_id')) {
                            $courierPincode = (string) (\App\Models\UserAddress::where('id', $request->address_id)->where('user_id', $user_id)->value('pincode') ?? '');
                        }
                        $courierUnits = [];
                        foreach ($res as $cartLine) {
                            $courierUnits[$cartLine->seller_id] = ($courierUnits[$cartLine->seller_id] ?? 0) + (int) ($cartLine->qty ?? 1);
                        }
                        $courierSubscription = CommonHelper::getUserActiveSubscription($user_id);
                        $courierSkip = $courierSubscription && ($courierSubscription->free_delivery_above === null || $sub_total >= $courierSubscription->free_delivery_above);
                        $data = CommonHelper::getAllDeliveryCharge($request->latitude, $request->longitude, $seller_ids, $sub_total, ['pincode' => $courierPincode, 'units' => $courierUnits, 'skip' => $courierSkip]);
                    }

                    // Out-of-zone is not an error: return the cart with is_deliverable = 0
                    // and no delivery charge. Real failures (e.g. distance API) still error out.
                    // The map service failed (not the address): the cart still opens, without a delivery charge, and says
                    // so. Checkout refuses until the charge can be worked out.
                    if ($data['status'] == 0 && !empty($data['service_error'])) {
                        $deliveryChargeMessage = $data['message'];
                        $data = [
                            'status' => 1,
                            'data' => [
                                'total_delivery_charge' => 0,
                                'delivery_charge' => 0,
                                'is_delivery_charge_refundable' => intval(Setting::get_value('is_delivery_charge_refundable') ?? 0),
                                'is_delivery_charges_refundable' => intval(Setting::get_value('is_delivery_charge_refundable') ?? 0),
                                'delivery_charge_details' => []
                            ]
                        ];
                    }

                    if ($data['status'] == 0) {
                        $failure = $data['message'] ?? '';
                        if ($failure === '' || stripos($failure, 'not delivering') !== false) {
                            $outOfZone = true;
                            $data = [
                                'status' => 1,
                                'data' => [
                                    'total_delivery_charge' => 0,
                                    'delivery_charge' => 0,
                                    'is_delivery_charge_refundable' => intval(Setting::get_value('is_delivery_charge_refundable') ?? 0),
                                    'is_delivery_charges_refundable' => intval(Setting::get_value('is_delivery_charge_refundable') ?? 0),
                                    'delivery_charge_details' => []
                                ]
                            ];
                        }
                    }

                    if ($data['status'] == 0) {
                        return CommonHelper::responseError($data['message']);
                    } else {

                        $free_delivery = $request->get('is_free_delivery', 0);
                        if ($free_delivery == 1) {
                            $data['data']['total_delivery_charge'] = 0;
                            $data['data']['delivery_charge'] = 0;
                            $data['data']['delivery_charge_tax'] = 0;
                        }

                        $one_seller_cart = Setting::where('variable', 'one_seller_cart')->exists() ? (int) Setting::where('variable', 'one_seller_cart')->value('value') : 0;
                        $cartItems = Cart::select('carts.*', 'products.seller_id', 'products.name as product_name', 'sellers.name as seller_name', 'sellers.status as seller_status', 'sellers.self_pickup_mode', 'sellers.door_step_mode', 'sellers.pickup_store_address')
                            ->join('products', 'carts.product_id', '=', 'products.id')
                            ->leftJoin('sellers', 'products.seller_id', '=', 'sellers.id')
                            ->where('carts.save_for_later', '=', 0)
                            ->where('products.module_id', $moduleId)
                            ->where('user_id', '=', $user_id)
                            ->get();
                        if ($one_seller_cart == 1 && !$cartItems->isEmpty()) {
                            $firstSeller = $cartItems->first()->seller_id;
                            $allSameSeller = $cartItems->every(function ($item) use ($firstSeller) {
                                return $item->seller_id === $firstSeller;
                            });

                            if (!$allSameSeller) {
                                $data['one_seller_error_code'] = 1;
                                return CommonHelper::responseErrorWithData('all_cart_products_have_not_same_seller', $data);
                            }

                            $seller = $cartItems->first();
                            if ($seller && $seller->seller_id) {
                                $sellerData = Seller::select('id', 'name', 'self_pickup_mode', 'door_step_mode', 'pickup_store_address', 'pickup_latitude', 'pickup_longitude', 'pickup_store_timings', 'mobile')
                                    ->where('id', $seller->seller_id)
                                    ->first();

                                if ($sellerData) {
                                    // Parse pickup store timings JSON
                                    $pickup_timings = json_decode($sellerData->pickup_store_timings, true);
                                    $opening_time = $pickup_timings['opening_time'] ?? '';
                                    $closing_time = $pickup_timings['closing_time'] ?? '';

                                    $response['seller_self_pickup'] = [
                                        'seller_id' => $sellerData->id,
                                        'seller_name' => $sellerData->name,
                                        'seller_mobile' => $sellerData->mobile,
                                        'pickup_store_address' => $sellerData->pickup_store_address,
                                        'pickup_latitude' => $sellerData->pickup_latitude,
                                        'pickup_longitude' => $sellerData->pickup_longitude,
                                        'opening_time' => $opening_time,
                                        'closing_time' => $closing_time,
                                    ];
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

                        // Calculate total amount (subtotal + delivery charge)
                        $total_amount = $total->total_amount + $data['data']['total_delivery_charge'];

                        /* check for subscription */
                        $userSubscription = CommonHelper::getUserActiveSubscription($user_id);

                        if ($userSubscription) {
                            $shouldApplyFreeDelivery = false;

                            // If free_delivery_above is null, apply free delivery regardless of amount
                            if ($userSubscription->free_delivery_above === null) {
                                $shouldApplyFreeDelivery = true;
                            } elseif ($sub_total >= $userSubscription->free_delivery_above) {
                                // Check based on subtotal instead of total_amount
                                $shouldApplyFreeDelivery = true;
                            }

                            if ($shouldApplyFreeDelivery) {
                                $data['data']['total_delivery_charge'] = 0;
                                $data['data']['delivery_charge'] = 0;
                                $data['data']['delivery_charge_tax'] = 0;

                                $total_amount = $total->total_amount;
                            }
                        }

                        $global_self_pickup_mode = Setting::where('variable', 'self_pickup_mode')->value('value') ?? 0;

                        $seller_self_pickup_mode = 0;
                        $seller_door_step_mode = 1;
                        if (!empty($cartItems)) {
                            $firstCartItem = $cartItems->first();
                            if ($firstCartItem) {
                                $seller_self_pickup_mode = $firstCartItem->self_pickup_mode ?? 0;
                                $seller_door_step_mode = $firstCartItem->door_step_mode ?? 1;
                            }
                        }

                        $response['self_pickup_mode'] = ($global_self_pickup_mode == 1 && $seller_self_pickup_mode == 1) ? 1 : 0;
                        $response['doorstep_delivery_mode'] = 0;

                        if ($global_self_pickup_mode == 0) {
                            // When global self pickup is OFF, doorstep delivery becomes compulsory
                            $response['doorstep_delivery_mode'] = 1;
                        } elseif ($global_self_pickup_mode == 1 && $seller_self_pickup_mode == 0 && $seller_door_step_mode == 1) {
                            // Case 3: Global ON, Seller OFF, Doorstep ON
                            $response['doorstep_delivery_mode'] = 1;
                        } elseif ($global_self_pickup_mode == 1 && $seller_self_pickup_mode == 1 && $seller_door_step_mode == 1) {
                            // Case 5: Global ON, Seller ON, Doorstep ON
                            $response['doorstep_delivery_mode'] = 1;
                        }

                        if (isset($request->promocode_id) && $request->promocode_id && $request->promocode_id != "") {

                            $promocode_details = CommonHelper::getValidatedPromoCode($request->promocode_id, $sub_total, $user_id);
                            $response['promocode_details'] = $promocode_details;
                            if (!empty($promocode_details['is_applicable'])) {
                                $total_amount = $total_amount - $promocode_details['discount'];
                            }
                        }

                        $response['delivery_charge'] = $data['data'];
                        // 1 = the delivery charge could not be worked out right now; the message is for the customer.
                        $response['delivery_charge_unavailable'] = $deliveryChargeMessage !== '' ? 1 : 0;
                        $response['delivery_charge_message'] = $deliveryChargeMessage;
                        $response['total_amount'] = $total_amount;
                    }
                }
                $user_balance = CommonHelper::getUserWalletBalance($user_id);

                $response['user_balance'] = $user_balance;
                $response['sub_total'] = $sub_total;
                // Cart-level flag: 1 when the address is inside a delivery zone (or self-pickup), else 0.
                // Disabled for now - per-item is_deliverable in cart[] / save_for_later[] is what the app reads.
                // $response['is_deliverable'] = ($is_self_pickup || ($hasLocation && !$outOfZone)) ? 1 : 0;
                $response['saved_amount'] = $saved_amount;

                $response['cart'] = $res;
                $response['save_for_later'] = $result;

                $global_self_pickup_mode = Setting::where('variable', 'self_pickup_mode')->value('value') ?? 0;

                $seller_self_pickup_mode = 0;
                $seller_door_step_mode = 1;
                if (!empty($res)) {
                    $cartItems = Cart::select('carts.*', 'products.seller_id', 'sellers.self_pickup_mode', 'sellers.door_step_mode')
                        ->join('products', 'carts.product_id', '=', 'products.id')
                        ->leftJoin('sellers', 'products.seller_id', '=', 'sellers.id')
                        ->where('carts.save_for_later', '=', 0)
                        ->where('products.module_id', $moduleId)
                        ->where('user_id', '=', $user_id)
                        ->first();

                    if ($cartItems) {
                        $seller_self_pickup_mode = $cartItems->self_pickup_mode ?? 0;
                        $seller_door_step_mode = $cartItems->door_step_mode ?? 1;
                    }
                }

                $response['self_pickup_mode'] = ($global_self_pickup_mode == 1 && $seller_self_pickup_mode == 1) ? 1 : 0;

                $response['doorstep_delivery_mode'] = 0;

                if ($global_self_pickup_mode == 0) {
                    $response['doorstep_delivery_mode'] = 1;
                } elseif ($global_self_pickup_mode == 1 && $seller_self_pickup_mode == 0 && $seller_door_step_mode == 1) {
                    $response['doorstep_delivery_mode'] = 1;
                } elseif ($global_self_pickup_mode == 1 && $seller_self_pickup_mode == 1 && $seller_door_step_mode == 1) {
                    $response['doorstep_delivery_mode'] = 1;
                }

                if ($res->isNotEmpty()) {
                    $applicableType = $is_self_pickup ? 'self_pickup' : 'order';
                    $charges = AdditionalCharge::withTranslation()
                        ->where('is_active', true)
                        ->whereJsonContains('applicable_on', $applicableType)
                        ->orderBy('sort_order')
                        ->get();

                    $additional_charges = [];
                    $additional_charges_total = 0;
                    $baseAmount = $sub_total;
                    foreach ($charges as $charge) {
                        if ($charge->charge_type === 'percentage') {
                            $amount = round($baseAmount * floatval($charge->amount) / 100, 2);
                        } else {
                            $amount = floatval($charge->amount);
                        }
                        $additional_charges_total += $amount;
                        $additional_charges[] = [
                            'title' => (string) $charge->translated('title'),
                            'amount' => (string) $amount,
                            'charge_type' => $charge->charge_type,
                            'is_refundable' => $charge->is_refundable,
                        ];
                    }
                    if (isset($response['total_amount'])) {
                        $response['total_amount'] += $additional_charges_total;
                    }
                    $response['additional_charges'] = $additional_charges;

                    // Delivery time slots, so checkout needs no separate time_slots call.
                    $timeSlotsData = app(SettingApiController::class)->buildTimeSlotsData();
                    $response['time_slots_data'] = $timeSlotsData ?? ['time_slots_is_enabled' => 0];
                } else {
                    $response['additional_charges'] = [];
                }

                return CommonHelper::responseWithData($response, $total->cart_items_count);
            } else {
                return CommonHelper::responseError('no_items_found_in_users_cart');
            }
        } else {
            // Empty cart is not an error - status 0 here was indistinguishable from a real
            // failure (bad latitude, auth, etc.) on the client side.
            $user_balance = CommonHelper::getUserWalletBalance($user_id);
            $response = [
                'cart' => [],
                'save_for_later' => [],
                'sub_total' => 0,
                'saved_amount' => 0,
                'user_balance' => $user_balance,
                'self_pickup_mode' => 0,
                'doorstep_delivery_mode' => 0,
                'additional_charges' => [],
            ];
            return CommonHelper::responseWithData($response, 0);
        }
    }

    public function addToCart(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'product_id' => 'required|integer',
            'product_variant_id' => 'required|integer',
            'qty' => 'required|integer|min:1|max:999999',
        ]);

        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }

        $product_id = $request->product_id;
        $variant_id = $request->product_variant_id;
        $qty = $request->get('qty', '');
        $user = auth()->user();

        // Addons are optional - a request that never sends selected_addon_ids behaves exactly
        // as before (single query below is skipped entirely). When present, every id must
        // belong to an addon group actually attached to this product (one joined query, no
        // per-id lookups) so a customer can't submit an arbitrary/unrelated option id.
        // Track whether the key was actually sent (vs sent empty) so a plain qty-change call
        // that omits selected_addon_ids can leave an existing row's addons untouched, while a
        // request explicitly sending [] still clears them.
        $addonIdsProvided = $request->has('selected_addon_ids');
        $selectedAddonIds = array_values(array_filter((array) $request->input('selected_addon_ids', [])));
        $requestCartId = $request->input('cart_id');
        $addonPrice = 0;
        if (!empty($selectedAddonIds)) {
            $validAddonOptions = \App\Models\AddonOption::whereIn('addon_options.id', $selectedAddonIds)
                ->join('addon_groups', 'addon_groups.id', '=', 'addon_options.addon_group_id')
                ->join('product_addon_groups', 'product_addon_groups.addon_group_id', '=', 'addon_groups.id')
                ->where('product_addon_groups.product_id', $product_id)
                ->select('addon_options.id', 'addon_options.price', 'addon_options.discounted_price')
                ->get();

            if ($validAddonOptions->count() !== count(array_unique($selectedAddonIds))) {
                return CommonHelper::responseError('invalid_addon_selection');
            }

            // An addon option's discounted_price, when set, is what actually gets charged -
            // mirrors the product variant rule (discounted_price > 0 ? discounted_price : price)
            // used everywhere else in this codebase.
            $addonPrice = (float) $validAddonOptions->sum(fn($option) => $option->discounted_price > 0 ? $option->discounted_price : $option->price);
            $selectedAddonIds = $validAddonOptions->pluck('id')->values()->all();
        }
        $one_seller_cart_exist =  (int)Setting::where('variable', 'one_seller_cart')->exists();
        $one_seller_cart = ($one_seller_cart_exist = Setting::where('variable', 'one_seller_cart')->exists()) ? (int) Setting::where('variable', 'one_seller_cart')->value('value') : 0;

        if ($one_seller_cart == 1) {
            $moduleId = $request->header('X-Module-Id') ?? $request->get('module_id') ?? 1;
            $cart = Cart::select('carts.*', 'products.seller_id')
                ->join('products', 'carts.product_id', '=', 'products.id')
                ->leftJoin('sellers', 'products.seller_id', '=', 'sellers.id')
                ->where('carts.save_for_later', '=', 0)
                ->where('products.module_id', $moduleId)
                ->where('user_id', '=', $user->id)
                ->get();

            $product = Product::find($product_id);

            if (!$product) {
                // Handle the case where the product with the specified product_id is not found
                return CommonHelper::responseError('product_not_found');
            }

            $seller_id = $product->seller_id;

            if (!$cart->isEmpty()) {
                $firstSeller = $cart->first()->seller_id;

                // Check if all sellers are the same
                $allSameSeller = $cart->every(function ($item) use ($firstSeller) {
                    return $item->seller_id === $firstSeller;
                });

                if ($allSameSeller) {
                    $commonSellerId = $firstSeller;

                    $commonSeller = Seller::find($commonSellerId);
                    if ($seller_id === $commonSellerId) {
                    } else {
                        // $seller_id does not match the common seller ID
                        $data['one_seller_error_code'] = 1;
                        return CommonHelper::responseErrorWithData('seller_id_does_not_match', $data);
                    }
                } else {
                    $data['one_seller_error_code'] = 1;
                    return CommonHelper::responseErrorWithData('all_cart_products_have_not_same_seller', $data);
                }
            }
        }

        if (ProductHelper::isItemAvailable($product_id, $variant_id)) {
            if (ProductHelper::isItemAvailableWithStock($product_id, $variant_id, $qty)) {

                $variant = ProductVariant::select('*', DB::raw("(SELECT is_unlimited_stock FROM products as p WHERE p.id = pv.product_id) as is_unlimited_stock"))
                    ->from('product_variants as pv')->where('id', $variant_id)->first();

                if ($variant) {

                    if (($variant->is_unlimited_stock == 1 || $variant->stock > 0) && $variant->status == 1) {

                        // Locate the row this add/update targets. An explicit cart_id always wins
                        // (lets a qty-only call hit the right row without resending addons);
                        // otherwise match on variant + the exact addon combo, so identical
                        // add-on picks increment the same row while a different combo still
                        // creates its own row.
                        if ($requestCartId) {
                            // The row must be this variant of this product: availability and stock were checked for these
                            // ids, so another variant's row (an expensive or out-of-stock one) is never written to.
                            $cart = Cart::where('id', $requestCartId)
                                ->where('user_id', $user->id)
                                ->where('product_id', $product_id)
                                ->where('product_variant_id', $variant_id)
                                ->where('save_for_later', 0)
                                ->first();
                        } else {
                            $wantedAddonIds = $addonIdsProvided ? $selectedAddonIds : [];
                            $cart = Cart::where('user_id', $user->id)
                                ->where('product_variant_id', $variant_id)
                                ->where('save_for_later', 0)
                                ->get()
                                ->first(function ($row) use ($wantedAddonIds) {
                                    $rowAddonIds = collect($row->selected_addon_ids ?? [])->sort()->values()->all();
                                    return $rowAddonIds === collect($wantedAddonIds)->sort()->values()->all();
                                });
                        }

                        if ($cart) {

                            // check for total allowed quantity
                            $total_quantity = Cart::where('user_id', $user->id)
                                ->where('product_id', $product_id)
                                ->where('save_for_later', 0)
                                ->sum('qty');

                            if ($total_quantity) {
                                $total_allowed_quantity = Product::where('id', $product_id)->pluck('total_allowed_quantity')->first();

                                $temp = $cart->qty;

                                $total_quantity = $total_quantity - $temp;
                                $total_quantity = $total_quantity + $qty;

                                if ($total_quantity > $total_allowed_quantity) {
                                    return CommonHelper::responseError('maximum_products_quantity_limit_reached_message');
                                }
                            }

                            $cart->qty = $qty;
                            $cart->save_for_later = 0;
                            // A plain qty-change call (no selected_addon_ids key at all) leaves
                            // this row's addons exactly as they were - only a request that
                            // explicitly sends the key (even as []) may change/clear them.
                            if ($addonIdsProvided) {
                                $cart->selected_addon_ids = !empty($selectedAddonIds) ? $selectedAddonIds : null;
                                $cart->addon_price = $addonPrice;
                            }
                            $cart->save();

                            $total = CommonHelper::getCartCount($user->id);
                            $sub_total = $total->total_amount;
                            $saved_amount =  $total->save_price -  $total->total_amount;
                            $saved_amount = ($saved_amount <= 0) ? 0 : $saved_amount;
                            return Response::json(array('status' => 1, 'message' => 'item_updated_in_users_cart_successfully', 'cart_id' => $cart->id, 'cart_items_count' => $total->cart_items_count, 'cart_total_qty' => $total->cart_total_qty, 'sub_total' => $sub_total, 'saved_amount' => $saved_amount));
                        } else {

                            if ($user->status == 1) {

                                $total_allowed_quantity = Product::where('id', $product_id)->value('total_allowed_quantity');
                                if ($total_allowed_quantity && $qty > $total_allowed_quantity) {
                                    return CommonHelper::responseError('maximum_products_quantity_limit_reached_message');
                                }

                                /* if item not found in user's cart add it */
                                $data = array(
                                    'user_id' => $user->id,
                                    'product_id' => $product_id,
                                    'product_variant_id' => $variant_id,
                                    'qty' => $qty,
                                    'selected_addon_ids' => !empty($selectedAddonIds) ? json_encode($selectedAddonIds) : null,
                                    'addon_price' => $addonPrice,
                                    // insertGetId() skips Eloquent timestamps: the admin Abandoned Carts
                                    // list sorts and filters on updated_at.
                                    'created_at' => now(),
                                    'updated_at' => now()
                                );
                                $newCartId = Cart::insertGetId($data);
                                if ($newCartId) {
                                    $total = CommonHelper::getCartCount($user->id);
                                    $sub_total = $total->total_amount;
                                    $saved_amount =  $total->save_price -  $total->total_amount;
                                    $saved_amount = ($saved_amount <= 0) ? 0 : $saved_amount;
                                    return Response::json(array('status' => 1, 'message' => 'item_added_to_users_cart_successfully', 'cart_id' => $newCartId, 'cart_items_count' => $total->cart_items_count, 'cart_total_qty' => $total->cart_total_qty, 'sub_total' => $sub_total, 'saved_amount' => $saved_amount));
                                } else {
                                    return CommonHelper::responseError('something_went_wrong');
                                }
                            } else {
                                return CommonHelper::responseError('not_allowed_to_add_to_cart_as_your_account_is_de_activated');
                            }
                        }
                    } else {
                        return CommonHelper::responseError('opps_stock_is_not_available');
                    }
                } else {
                    return CommonHelper::responseError('no_such_item_available');
                }
            } else {
                return CommonHelper::responseError('opps_stock_is_not_available');
            }
        } else {
            return CommonHelper::responseError('no_such_item_available');
        }
    }

    public function removeFromCart(Request $request)
    {
        $user_id = auth()->user()->id;
        $variant_id = $request->get('product_variant_id', '');
        $moduleId = request()->header('X-Module-Id') ?: 1;
        if (ProductHelper::isItemAvailableInUserCart($user_id, $variant_id)) {
            $cart = Cart::where('user_id', $user_id)->where('save_for_later', 0)
                ->whereHas('products', function($query) use ($moduleId) {
                    $query->where('module_id', $moduleId);
                });

            if (!empty($variant_id)) {
                $cart->where('product_variant_id', $variant_id);

                // A variant can now have more than one cart row (different addon selections).
                // cart_id lets a client remove one specific line; omitted, it keeps the exact
                // old behaviour of clearing every row for that variant.
                if ($request->filled('cart_id')) {
                    $cart->where('id', $request->input('cart_id'));
                }

                $cart = $cart->delete();
                if ($cart) {

                    $total = CommonHelper::getCartCount($user_id);
                    $sub_total = $total->total_amount;
                    $saved_amount =  $total->save_price -  $total->total_amount;
                    $saved_amount = ($saved_amount <= 0) ? 0 : $saved_amount;

                    return Response::json(array('status' => 1, 'message' => 'item_removed_from_users_cart_successfully', 'cart_items_count' => $total->cart_items_count, 'cart_total_qty' => $total->cart_total_qty, 'sub_total' => $sub_total, 'saved_amount' => $saved_amount));
                } else {
                    return CommonHelper::responseError('no_product_found');
                }
            } else if (isset($request->is_remove_all) && $request->is_remove_all == 1) {
                $cart = $cart->delete();
                if ($cart) {
                    return CommonHelper::responseSuccess('all_items_removed_from_users_cart_successfully');
                } else {
                    return CommonHelper::responseError('no_product_found');
                }
            } else {
                return CommonHelper::responseError('no_items_found_in_users_cart');
            }
        } else {
            return CommonHelper::responseError('no_items_found_in_users_cart');
        }
    }

    public function addToSaveForLater(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'product_id' => 'required|integer',
            'product_variant_id' => 'required|integer',
            'qty' => 'required|integer|min:1|max:999999',
            'save_for_later' => 'required|numeric',
        ]);

        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }

        $user_id = auth()->user()->id;
        $product_id = $request->product_id;
        $variant_id = $request->product_variant_id;

        $save_for_later = $request->save_for_later;

        $qty = $request->get('qty', '');

        $save_for_later = $request->save_for_later;

        if (!empty($user_id) && !empty($product_id)) {
            if (!empty($variant_id)) {
                if (ProductHelper::isItemAvailable($product_id, $variant_id)) {

                    // Moving an item back into the cart (not saving it for later) needs the stock, as adding it does.
                    if ((int) $save_for_later === 0 && !empty($qty) && !ProductHelper::isItemAvailableWithStock($product_id, $variant_id, $qty)) {
                        return CommonHelper::responseError('product_is_out_of_stock_or_has_less_stock_than_asked');
                    }

                    if (ProductHelper::isItemAvailableInUserCart($user_id, $variant_id)) {
                        $cart = Cart::where('user_id', $user_id)->where('product_variant_id', $variant_id);
                        if (empty($qty) || $qty == 0) {
                            $cart = $cart->delete();
                            if ($cart) {
                                return CommonHelper::responseSuccess('item_removed_users_cart_due_to_0_quantity');
                            } else {
                                return CommonHelper::responseError('something_went_wrong');
                            }
                        }
                        /* if item found in user's cart update it */
                        $data = array(
                            'qty' => $qty,
                            'save_for_later' => $save_for_later
                        );
                        $cart = $cart->first();

                        $cart->save_for_later = $save_for_later;
                        $cart->qty = $qty;
                        $cart->save();
                    } else {
                        /* if item not found in user's cart add it */
                        $data = array(
                            'user_id' => $user_id,
                            'product_id' => $product_id,
                            'product_variant_id' => $variant_id,
                            'qty' => $qty,
                            'save_for_later' => $save_for_later
                        );
                        $cart = new Cart();
                        $cart->user_id = $user_id;
                        $cart->product_id = $product_id;
                        $cart->product_variant_id = $variant_id;
                        $cart->qty = $qty;
                        $cart->save_for_later = $save_for_later;
                        $cart->save();
                    }

                    if ($cart) {
                        $x = 0;
                        $total_amount = 0;
                        $result = Cart::with('images')->select('carts.*', 'products.image')
                            ->Join('products', 'carts.product_id', '=', 'products.id')
                            ->where('save_for_later', $save_for_later)->where('user_id', $user_id)->where('product_variant_id', $variant_id)->get();
                        $result = $result->makeHidden(['image', 'created_at', 'updated_at', 'deleted_at']);


                        $res1 = Cart::select('qty', 'product_variant_id')->where('save_for_later', $save_for_later)->where('user_id', $user_id)->get();
                        foreach ($res1 as $row1) {
                            $result1 = ProductVariant::select('price', 'discounted_price')->where('id', $row1->product_variant_id)->get();
                            $price = 0;
                            foreach ($result1 as $result2) {
                                $price = $result2->discounted_price == 0 ? $result2->price * $row1->qty : $result2->discounted_price * $row1->qty;
                            }
                            $total_amount += $price;
                        }

                        foreach ($result as $key => $rows) {
                            $item = ProductVariant::with('images')
                                ->select(
                                    'product_variants.*',
                                    'products.seller_id as seller_id',
                                    'products.name',
                                    'products.type as d_type',
                                    'products.cod_allowed',
                                    'products.slug',
                                    'products.image',
                                    'products.total_allowed_quantity',
                                    DB::raw('(CASE WHEN taxes.percentage != "0" THEN taxes.percentage ELSE "0" END) AS tax_percentage'),
                                    DB::raw('(CASE WHEN taxes.title != "" THEN taxes.title ELSE "" END) AS tax_title'),
                                    'product_variants.measurement',
                                    DB::raw('(select short_code from attribute_values where attribute_values.attribute_id = product_variants.stock_unit_id limit 1) AS short_code')
                                )
                                ->leftJoin('products', 'product_variants.product_id', '=', 'products.id')
                                ->leftJoin('taxes', 'products.tax_id', '=', 'taxes.id')
                                ->where('product_variants.id', '=', $rows->product_variant_id)
                                ->groupBy('product_variants.id')
                                ->orderBy('created_at', 'DESC')
                                ->first();
                            $item = $item->makeHidden(['image', 'created_at', 'updated_at', 'deleted_at']);
                            $result[$key]->type = $item->type;
                            $result[$key]->measurement = $item->measurement;


                            $taxed = ProductHelper::getTaxableAmount($item->id);

                            $result[$key]->discounted_price = CommonHelper::doubleNumber($taxed->taxable_discounted_price ?? $item->discounted_price);
                            $result[$key]->price = CommonHelper::doubleNumber($taxed->taxable_price ?? $item->price);
                            $result[$key]->taxable_amount = CommonHelper::doubleNumber($taxed->taxable_amount);
                            $result[$key]->tax_percentage = (string) ($taxed->percentage ?? 0);
                            $result[$key]->tax_title = $taxed->tax_title ?? '';
                            $result[$key]->tax_breakdown = self::taxBreakdownWithAmounts($taxed);

                            $result[$key]->stock = $item->stock;
                            $result[$key]->images = CommonHelper::getImages($rows->id, $rows->product_variant_id);
                            $result[$key]->total_allowed_quantity = $item->total_allowed_quantity;
                            $result[$key]->attribute_values = $item->attributeValues;

                            $result[$key]->product = Product::find($item->product_id);

                            $x++;
                        }

                        $total = CommonHelper::getCartCount($user_id);
                        $sub_total = $total->total_amount;
                        $saved_amount =  $total->save_price -  $total->total_amount;
                        $saved_amount = ($saved_amount <= 0) ? 0 : $saved_amount;

                        if ($save_for_later == 1) {
                            return Response::json(array('status' => 1, 'message' => 'item_added_to_save_for_later_successfully', 'cart_items_count' => $total->cart_items_count, 'cart_total_qty' => $total->cart_total_qty, 'sub_total' => $sub_total, 'saved_amount' => $saved_amount, 'data' => $result));
                        } else {
                            return Response::json(array('status' => 1, 'message' => 'item_remove_from_save_for_later_successfully', 'cart_items_count' => $total->cart_items_count, 'cart_total_qty' => $total->cart_total_qty, 'sub_total' => $sub_total, 'saved_amount' => $saved_amount, 'data' => $result));
                        }
                    } else {
                        return CommonHelper::responseError('something_went_wrong');
                    }
                } else {
                    return CommonHelper::responseError('no_such_item_available');
                }
            } else {
                return CommonHelper::responseError('please_choose_at_least_one_item');
            }
        } else {
            return CommonHelper::responseError('please_pass_all_the_fields');
        }
    }
    public function getGuestCart(Request $request)
    {

        $validator = Validator::make($request->all(), [
            'latitude' => 'required',
            'longitude' => 'required',
        ], [
            'latitude.required' => __('the_latitude_field_is_required'),
            'longitude.required' => __('the_longitude_field_is_required')
        ]);

        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }
        $moduleId = request()->header('X-Module-Id') ?: 1;
        $variant_id = explode(",", (string) $request->variant_ids);
        $quantity = explode(",", (string) $request->quantities);
        // A guest cart is a handful of lines: more than 50 ids is refused (it is one query with an IN list of any size).
        if (count($variant_id) > 50 || count($quantity) > 50) {
            return CommonHelper::responseError('too_many_items_in_cart');
        }
        $variant_id = array_map('intval', $variant_id);
        if (count($variant_id) === count($quantity)) {
            $res = ProductVariant::select(
                'product_variants.*',
                'products.slug',
                'products.name',
                'products.cod_allowed',
                'products.image',
                'products.is_unlimited_stock',
                'products.seller_id',
                'products.total_allowed_quantity',
                'products.require_prescription',
                'sellers.longitude',
                'sellers.latitude',
                'cities.max_deliverable_distance',
                'cities.boundary_points',
                DB::raw('(CASE WHEN taxes.percentage != "0" THEN taxes.percentage ELSE "0" END) AS tax_percentage'),
                DB::raw('(CASE WHEN taxes.title != "" THEN taxes.title ELSE "" END) AS tax_title')
            )
                ->join('products', 'product_variants.product_id', '=', 'products.id')
                ->leftJoin('sellers', 'products.seller_id', '=', 'sellers.id')
                ->leftJoin('cities', 'sellers.city_id', '=', 'cities.id')
                ->leftJoin('taxes', 'products.tax_id', '=', 'taxes.id')
                ->where('products.module_id', $moduleId)
                // Only what a customer can buy: an unapproved or switched-off product is not shown to a guest either.
                ->where('products.status', 1)
                ->where('products.is_approved', 1)
                ->whereIn('product_variants.id', $variant_id)
                ->get();

            $res = $res->makeHidden(['created_at', 'updated_at', 'boundary_points']);

            foreach ($res as $key => $row) {
                if (isset($row->max_deliverable_distance) && $row->max_deliverable_distance != 0 && $row->max_deliverable_distance != "") {
                    if (CommonHelper::isDeliverable($row->max_deliverable_distance, $row->longitude, $row->latitude, $request->longitude, $request->latitude)) {
                        $row['is_deliverable'] = 1;
                    } else {
                        $row['is_deliverable'] = 0;
                    }
                } else {
                    $row['is_deliverable'] = 0;
                }
                $fallbackImage = $row['image']
                    ?: (ProductImages::where('product_id', $row->product_id)->where('product_variant_id', $row->id)->orderBy('id')->value('image'))
                    ?: (ProductImages::where('product_id', $row->product_id)->where('product_variant_id', 0)->orderBy('id')->value('image'));
                $row['image_url'] = $fallbackImage ? \App\Helpers\MediaStorage::url($fallbackImage) : '';
                $taxed = ProductHelper::getTaxableAmount($row->id);
                $row->discounted_price = CommonHelper::doubleNumber($taxed->taxable_discounted_price ?? $row->discounted_price);
                $row->price = CommonHelper::doubleNumber($taxed->taxable_price ?? $row->price);
                $row->taxable_amount = CommonHelper::doubleNumber($taxed->taxable_amount);
                $row->tax_percentage = (string) ($taxed->percentage ?? 0);
                $row->tax_title = $taxed->tax_title ?? '';
                $row->tax_breakdown = self::taxBreakdownWithAmounts($taxed);

                $row->images = CommonHelper::getImages($row->product_id, $row->id);

                $row->product = Product::find($row->product_id);
                $row->other_variants_count = ProductVariant::where('product_id', $row->product_id)
                    ->where('id', '!=', $row->id)
                    ->where('status', ProductVariant::$statusAvailable)
                    ->where(function($q) use ($row) {
                        if (!$row->product->is_unlimited_stock) {
                            $q->where('stock', '>', 0);
                        }
                    })
                    ->count();
                $row->attribute_values = $row->attributeValues;

                // Map the quantity to the variant
                $variantIndex = array_search($row->id, $variant_id);
                $row->qty = $quantity[$variantIndex] ?? 0;  // Default to 0 if quantity not found
                $row->product_variant_id = $row->id;  // Default to 0 if quantity not found

            }

            if (!empty($res)) {

                $total = CommonHelper::getGuestCartCount($variant_id, $quantity);
                $sub_total = $total['total_amount'];

                $saved_amount =  $total['save_price'] -  $total['total_amount'];
                $saved_amount = ($saved_amount <= 0) ? 0 : $saved_amount;

                $charges = AdditionalCharge::withTranslation()
                    ->where('is_active', true)
                    ->whereJsonContains('applicable_on', 'order')
                    ->orderBy('sort_order')
                    ->get();

                $additional_charges = [];
                $additional_charges_total = 0;
                $baseAmount = $sub_total;
                foreach ($charges as $charge) {
                    if ($charge->charge_type === 'percentage') {
                        $amount = round($baseAmount * floatval($charge->amount) / 100, 2);
                    } else {
                        $amount = floatval($charge->amount);
                    }
                    $additional_charges_total += $amount;
                    $additional_charges[] = [
                        'title' => (string) $charge->translated('title'),
                        'amount' => (string) $amount,
                        'charge_type' => $charge->charge_type,
                        'is_refundable' => $charge->is_refundable,
                    ];
                }
                // Add to sub_total if it exists
                if (isset($response['sub_total'])) {
                    $response['sub_total'] += $additional_charges_total;
                }
                $response['additional_charges'] = $additional_charges;

                $response['sub_total'] = $sub_total;
                $response['saved_amount'] = $saved_amount;

                $reqPresArray = array_values(array_unique(array_column($res->toArray(), 'require_prescription')));
                $response['require_prescription'] = in_array(1, $reqPresArray) ? 1 : 0;

                $response['cart'] = $res;
                return CommonHelper::responseWithData($response, $total['cart_items_count']);
            } else {
                return CommonHelper::responseError('no_items_found_in_users_cart');
            }
        } else {
            return CommonHelper::responseError('variant_and_quantity_does_not_match');
        }
    }
    public function BulkAddToCartItems(Request $request)
    {

        $moduleId = request()->header('X-Module-Id') ?: 1;
        $variant_ids = explode(",", $request->variant_ids);
        $quantities = explode(",", $request->quantities);
        $user = auth()->user();
        $one_seller_cart = Setting::where('variable', 'one_seller_cart')->exists() ? (int) Setting::where('variable', 'one_seller_cart')->value('value') : 0;
        //check all variants are same selelr or not
        if (isset($one_seller_cart) && $one_seller_cart == 1) {
            $sellerIds = ProductVariant::join('products', 'product_variants.product_id', '=', 'products.id')
                ->whereIn('product_variants.id', explode(",", $request->variant_ids))
                ->where('products.module_id', $moduleId)
                ->pluck('products.seller_id')
                ->unique();
            if ($sellerIds->count() > 1) {
                return CommonHelper::responseError('all_cart_products_have_not_same_seller');
            }
        }

        if (count($variant_ids) !== count($quantities)) {
            return CommonHelper::responseError('mismatched_variants_and_quantities');
        }
        // Whole numbers from 1 up; a negative or fractional quantity would subtract from the cart total.
        foreach ($quantities as $q) {
            if (!preg_match('/^[1-9][0-9]{0,5}$/', trim($q))) {
                return CommonHelper::responseError('invalid_quantity');
            }
        }
        foreach ($variant_ids as $v) {
            if (!preg_match('/^[1-9][0-9]*$/', trim($v))) {
                return CommonHelper::responseError('no_such_item_available');
            }
        }
        $variant_ids = array_map('trim', $variant_ids);
        $quantities = array_map('trim', $quantities);

        $cartItems = Cart::select('carts.*', 'products.seller_id', 'products.category_id')
            ->join('products', function ($join) use ($moduleId) {
                $join->on('carts.product_id', '=', 'products.id')
                    ->where('products.status', 1)
                    ->where('products.is_approved', 1)
                    ->where('products.module_id', $moduleId);
            })
            ->leftJoin('sellers', 'products.seller_id', '=', 'sellers.id')
            ->join('categories', function ($join) {
                $join->on('products.category_id', '=', 'categories.id')
                    ->where('categories.status', 1);
            })
            ->where('carts.save_for_later', 0)
            ->where('carts.user_id', $user->id)
            ->get();

        if ($one_seller_cart == 1 && !$cartItems->isEmpty()) {
            $firstSeller = $cartItems->first()->seller_id;
            $allSameSeller = $cartItems->every(function ($item) use ($firstSeller) {
                return $item->seller_id === $firstSeller;
            });

            if (!$allSameSeller) {
                $data['one_seller_error_code'] = 1;
                return CommonHelper::responseErrorWithData(('all_cart_products_have_not_same_seller'), $data);
            }
        }
        $available_products = [];
        $out_of_stock_products = [];
        $available_products_names = '';
        $out_of_stock_products_names = '';
        foreach ($variant_ids as $index => $variant_id) {
            $qty = $quantities[$index];
            $variant = ProductVariant::select('*', DB::raw("(SELECT is_unlimited_stock FROM products as p WHERE p.id = pv.product_id) as is_unlimited_stock"))
                ->from('product_variants as pv')->where('id', $variant_id)->first();

            if (!$variant) {
                return CommonHelper::responseError('no_such_item_available');
            }

            $product_id = $variant->product_id;
            $product = Product::find($product_id);

            if (!$product || $product->module_id != $moduleId) {
                return CommonHelper::responseError('product_not_found');
            }

            if ($one_seller_cart == 1 && !$cartItems->isEmpty()) {
                $commonSellerId = $cartItems->first()->seller_id;
                if ($product->seller_id !== $commonSellerId) {
                    $data['one_seller_error_code'] = 1;
                    return CommonHelper::responseErrorWithData('seller_id_does_not_match', $data);
                }
            }

            if (ProductHelper::isItemAvailableWithStock($product_id, $variant_id, $qty)) {
                $available_products[] = [
                    'product_id'   => $product_id,
                    'variant_id'   => $variant_id,
                    'product_name' => $product->name, // Include product name
                ];
                $available_products_names = implode(', ', array_column($available_products, 'product_name'));
                if (ProductHelper::isItemAvailableInUserCart($user->id, $variant_id)) {
                    $cart = Cart::where('user_id', $user->id)
                        ->where('product_variant_id', $variant_id)->first();

                    if ($cart) {
                        $total_quantity = Cart::where('user_id', $user->id)
                            ->where('product_id', $product_id)
                            ->where('save_for_later', 0)
                            ->sum('qty');

                        $total_allowed_quantity = Product::where('id', $product_id)->pluck('total_allowed_quantity')->first();
                        $current_quantity = Cart::where('user_id', $user->id)->where('product_variant_id', $variant_id)->pluck('qty')->first();
                        $total_quantity = $total_quantity - $current_quantity + $qty;

                        if ($total_quantity > $total_allowed_quantity) {
                            return CommonHelper::responseError('total_allowed_quantity_for_this_product_is' . $total_allowed_quantity);
                        }

                        $cart->qty = $qty;
                        $cart->save_for_later = 0;
                        $cart->save();
                    } else {
                        return CommonHelper::responseError('item_not_found');
                    }
                } else {
                    if ($user->status == 1) {
                        $total_allowed_quantity = Product::where('id', $product_id)->pluck('total_allowed_quantity')->first();
                        if ($total_allowed_quantity && $qty > $total_allowed_quantity) {
                            return CommonHelper::responseError('total_allowed_quantity_for_this_product_is' . $total_allowed_quantity . '!');
                        }

                        $data = [
                            'user_id' => $user->id,
                            'product_id' => $product_id,
                            'product_variant_id' => $variant_id,
                            'qty' => $qty,
                            // insert() skips Eloquent timestamps.
                            'created_at' => now(),
                            'updated_at' => now()
                        ];

                        Cart::insert($data);
                    } else {
                        return CommonHelper::responseError('not_allowed_to_add_to_cart_as_your_account_is_de_activated');
                    }
                }
            } else {
                $out_of_stock_products[] = ['product_id' => $product_id, 'variant_id' => $variant_id, 'product_name' => $product->name];
                $out_of_stock_products_names = implode(', ', array_column($out_of_stock_products, 'product_name'));
            }
        }

        $total = CommonHelper::getCartCount($user->id);
        $sub_total = $total->total_amount;
        $saved_amount = $total->save_price - $total->total_amount;
        $saved_amount = ($saved_amount <= 0) ? 0 : $saved_amount;
        if (!empty($available_products_names)) {

            return Response::json([
                'status' => 1,
                'message' => 'items_added_to_users_cart_successfully',
                'cart_items_count' => $total->cart_items_count,
                'cart_total_qty' => $total->cart_total_qty,
                'sub_total' => $sub_total,
                'saved_amount' => $saved_amount,
                'available_products_names' => $available_products_names,
                'out_of_stock_products_names' => $out_of_stock_products_names,
            ]);
        } else {
            return Response::json([
                'status' => 0,
                'message' => __('items_not_available'),
                'error_code' => 'items_not_available',
                'cart_items_count' => $total->cart_items_count,
                'cart_total_qty' => $total->cart_total_qty,
                'sub_total' => $sub_total,
                'saved_amount' => $saved_amount,
                'available_products_names' => $available_products_names,
                'out_of_stock_products_names' => $out_of_stock_products_names,
            ]);
        }
    }
    /**
     * Remove every cart line that can no longer be bought: inactive/unapproved product or variant,
     * inactive seller, or out of stock. Backs the "Clear All" button of the checkout's
     * unavailable-items block.
     */
    public function clearUnavailable(Request $request)
    {
        $user_id = auth()->user()->id;
        $moduleId = request()->header('X-Module-Id') ?: 1;

        $cartIds = Cart::select('carts.id')
            ->join('products', 'carts.product_id', '=', 'products.id')
            ->join('product_variants', 'carts.product_variant_id', '=', 'product_variants.id')
            ->leftJoin('sellers', 'products.seller_id', '=', 'sellers.id')
            ->where('carts.user_id', $user_id)
            ->where('carts.save_for_later', 0)
            ->where('products.module_id', $moduleId)
            ->where(function ($q) {
                $q->where('products.status', '!=', 1)
                    ->orWhere('products.is_approved', '!=', 1)
                    ->orWhere('product_variants.status', '!=', 1)
                    ->orWhere('sellers.status', '!=', 1)
                    ->orWhere(function ($q) {
                        $q->where('products.is_unlimited_stock', 0)
                            ->where('product_variants.stock', '<=', 0);
                    });
            })
            ->pluck('carts.id');

        if ($cartIds->isNotEmpty()) {
            Cart::whereIn('id', $cartIds)->delete();
        }

        $total = CommonHelper::getCartCount($user_id);
        $saved_amount = max(0, $total->save_price - $total->total_amount);

        return Response::json([
            'status' => 1,
            'message' => 'unavailable_items_removed_from_users_cart_successfully',
            'removed_count' => $cartIds->count(),
            'cart_items_count' => $total->cart_items_count,
            'cart_total_qty' => $total->cart_total_qty,
            'sub_total' => $total->total_amount,
            'saved_amount' => $saved_amount,
        ]);
    }

    public function getCartCount()
    {
        $userId = auth()->id(); // Example for logged-in user
        $cartCount = Cart::where('user_id', $userId)->count();
        return Response::json([
            'cart_count' => $cartCount,
        ]);
    }

    /**
     * Cart tax_breakdown with the per-unit tax amount of each component, calculated exactly as
     * place_order stores it (TaxService::breakdownAmounts on the tax-free discounted price, else
     * price) for the same address_id, so checkout matches the placed order.
     */
    private static function taxBreakdownWithAmounts($taxed): array
    {
        $components = $taxed->tax_breakdown ?? [];
        if (empty($components)) {
            return [];
        }
        $discounted = (float) ($taxed->discounted_price ?? 0);
        $unitPrice = $discounted != 0 ? $discounted : (float) ($taxed->price ?? 0);
        return \App\Services\TaxService::breakdownAmounts($components, $unitPrice);
    }
}
