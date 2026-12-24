<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Models\ReturnRequest;
use App\Models\ReturnStatusList;
use App\Models\Role;
use App\Models\User;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatusList;
use App\Models\ProductVariant;
use App\Models\DeliveryBoy;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;

class ReturnRequestsApiController extends Controller
{
    public function index()
    {
        $search = request()->get('search');
        $query = ReturnRequest::select(
            'return_requests.*',
            'users.name as customer_name',
            'users.name',
            'users.mobile as customer_mobile',
            'order_items.product_variant_id',
            'order_items.quantity',
            'order_items.price',
            'order_items.sub_total',
            'order_items.discounted_price',
            'order_items.product_name',
            'order_items.variant_name',
            'products.id as product_id',
            'product_variants.measurement',
            'product_variants.stock_unit_id'
        )
            ->leftJoin('users', 'return_requests.user_id', '=', 'users.id')
            ->leftJoin('order_items', 'return_requests.order_item_id', '=', 'order_items.id')
            ->leftJoin('product_variants', 'return_requests.product_variant_id', '=', 'product_variants.id')
            ->leftJoin('products', 'product_variants.product_id', '=', 'products.id')
            ->when(request()->header('X-Module-Id'), function ($q, $moduleId) {
                $q->where('products.module_id', $moduleId);
            })
            // Admin list filters (all optional): status = one return status; is_completed = 1 approved / rejected /
            // cancelled, 0 still open (same split as the seller list); startDate / endDate on the request date.
            ->when(request()->filled('status'), function ($q) {
                $q->where('return_requests.status', (int) request()->get('status'));
            })
            ->when(request()->filled('is_completed'), function ($q) {
                $done = [ReturnStatusList::$rApproved, ReturnStatusList::$rRejected, ReturnStatusList::$rCancelled];
                if ((string) request()->get('is_completed') === '1') {
                    $q->whereIn('return_requests.status', $done);
                } elseif ((string) request()->get('is_completed') === '0') {
                    $q->whereNotIn('return_requests.status', $done);
                }
            })
            ->when(request()->filled('startDate'), function ($q) {
                $q->whereDate('return_requests.created_at', '>=', request()->get('startDate'));
            })
            ->when(request()->filled('endDate'), function ($q) {
                $q->whereDate('return_requests.created_at', '<=', request()->get('endDate'));
            })
            ->when($search, function ($q) use ($search) {
                if (is_numeric($search)) {
                    $q->where(function ($sub) use ($search) {
                        $sub->where('return_requests.id', $search)
                            ->orWhere('return_requests.user_id', $search)
                            ->orWhere('order_items.quantity', $search)
                            ->orWhere('order_items.sub_total', $search);
                    });
                } else {
                    $timestamp = strtotime($search);
                    if ($timestamp !== false) {
                        // Check if the search string looks like a date/time (contains separators or month names)
                        if (preg_match('/[\/\-\.\s]/', $search) || preg_match('/(jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec)/i', $search)) {
                            $q->whereDate('return_requests.created_at', date('Y-m-d', $timestamp));
                            return;
                        }
                    }

                    $statusValue = null;
                    $searchLower = strtolower($search);
                    if ($searchLower == 'pending')
                        $statusValue = ReturnStatusList::$rPending;
                    elseif ($searchLower == 'approved')
                        $statusValue = ReturnStatusList::$rApproved;
                    elseif ($searchLower == 'rejected')
                        $statusValue = ReturnStatusList::$rRejected;
                    elseif (str_contains($searchLower, 'delivery boy'))
                        $statusValue = ReturnStatusList::$rDeliveryBoyAssigned;
                    elseif (str_contains($searchLower, 'pickup'))
                        $statusValue = ReturnStatusList::$rOutForPickup;
                    elseif (str_contains($searchLower, 'received'))
                        $statusValue = ReturnStatusList::$rReceivedFromCustomer;
                    elseif ($searchLower == 'cancelled')
                        $statusValue = ReturnStatusList::$rCancelled;
                    elseif (str_contains($searchLower, 'to seller'))
                        $statusValue = ReturnStatusList::$rReturnToSeller;

                    $q->where(function ($sub) use ($search, $statusValue) {
                        $sub->where('order_items.product_name', 'like', "%{$search}%")
                            ->orWhere('order_items.variant_name', 'like', "%{$search}%")
                            ->orWhere('return_requests.reason', 'like', "%{$search}%")
                            ->orWhere('users.name', 'like', "%{$search}%");
                        if ($statusValue !== null) {
                            $sub->orWhere('return_requests.status', $statusValue);
                        }
                    });
                }
            })
            ->orderBy('return_requests.id', 'DESC');

        // Server-side pagination: only when the caller sends `limit`
        $total = null;
        if (request()->has('limit')) {
            $total = (clone $query)->reorder()->count();
            $query->offset(max(0, (int) request()->get('offset', 0)))
                ->limit(min(100, max(1, (int) request()->get('limit'))));
        }

        $returnRequests = $query->get()->map(function (ReturnRequest $rr) {
            $row = $rr->toArray();
            $rawCreated = $rr->getAttributes()['created_at'] ?? null;
            if ($rawCreated !== null && $rawCreated !== '') {
                $row['created_at'] = CommonHelper::formatDateTime($rawCreated);
            }
            return $row;
        });

        return CommonHelper::responseWithData($returnRequests, $total);
    }

    public function update(Request $request)
    {
        $user = auth()->user();

        if ($user->role_id == Role::$roleDeliveryBoy) {
            // Delivery Boys (role_id: 4) can only update to these specific statuses: Out for Pickup, Received from Customer, Return to Seller, Cancelled
            $allowedStatuses = [
                ReturnStatusList::$rOutForPickup,
                ReturnStatusList::$rReceivedFromCustomer,
                ReturnStatusList::$rCancelled,
                ReturnStatusList::$rReturnToSeller
            ];

            if (!in_array($request->status, $allowedStatuses)) {
                return CommonHelper::responseError('you_dont_have_permission_to_update_to_this_status');
            }

            $returnRequest = ReturnRequest::where('id', $request->id)
                ->where('delivery_boy_id', $user->deliveryBoy->id)
                ->first();

            if (!$returnRequest) {
                return CommonHelper::responseError('return_request_not_found_or_not_assigned_to_you');
            }
        } elseif ($user->role_id == Role::$roleSeller) {
            // Sellers (role_id: 3) can only update to these specific statuses: Pending, Delivery Boy Assigned, Approve, Reject
            $allowedStatuses = [
                ReturnStatusList::$rPending,
                ReturnStatusList::$rDeliveryBoyAssigned,
                ReturnStatusList::$rApproved,
                ReturnStatusList::$rRejected
            ];

            if (!in_array($request->status, $allowedStatuses)) {
                return CommonHelper::responseError('you_dont_have_permission_to_update_to_this_status');
            }

            $returnRequest = ReturnRequest::select('return_requests.*')
                ->leftJoin('product_variants', 'return_requests.product_variant_id', '=', 'product_variants.id')
                ->leftJoin('products', 'product_variants.product_id', '=', 'products.id')
                ->where('return_requests.id', $request->id)
                ->where('products.seller_id', $user->seller->id)
                ->first();

            if (!$returnRequest) {
                return CommonHelper::responseError('return_request_not_found_or_you_dont_have_permission_to_update_this_request');
            }
        } else {
            // All other roles (not 3 and not 4) - Admin, Super Admin, etc. can access all return requests and all statuses
            $returnRequest = ReturnRequest::find($request->id);
            if (!$returnRequest) {
                return CommonHelper::responseError('return_request_not_found');
            }
        }

        // One update of a return request at a time: the status is re-read inside the lock, so two "refund completed"
        // requests at once cannot both pass the check and both restock / credit.
        $lock = \Illuminate\Support\Facades\Cache::lock('return_request_update:' . $returnRequest->id, 30);
        if (!$lock->get()) {
            return CommonHelper::responseError('another_update_is_in_progress_try_again');
        }
        try {
            $returnRequest = ReturnRequest::find($returnRequest->id) ?? $returnRequest;

            // Validate status update
            $validationError = $this->validateStatusUpdate($returnRequest, $request->status);
            if ($validationError) {
                return CommonHelper::responseError($validationError);
            }

            return $this->processUpdate($request, $returnRequest, $user);
        } finally {
            $lock->release();
        }
    }

    public function delete(Request $request)
    {
        $user = auth()->user();

        if (isset($request->id)) {
            // Locked while the status is read and the row deleted. Only a request that has led to nothing (pending, rejected
            // or cancelled) can go: an approved one, one with a pickup under way and a returned one are refund records.
            $outcome = \Illuminate\Support\Facades\DB::transaction(function () use ($request) {
                $returnRequest = ReturnRequest::where('id', $request->id)->lockForUpdate()->first();
                if (!$returnRequest) {
                    return 'gone';
                }
                if (!in_array((int) $returnRequest->status, [1, 3, 7], true)) {
                    return 'in_progress';
                }
                $returnRequest->delete();
                return 'deleted';
            });
            if ($outcome === 'in_progress') {
                return CommonHelper::responseError('only_pending_rejected_or_cancelled_return_requests_can_be_deleted');
            }
            if ($outcome === 'deleted') {
                return CommonHelper::responseSuccess('return_request_deleted_successfully');
            } else {
                return CommonHelper::responseSuccess('return_request_already_deleted');
            }
        }
    }

    public function deliveryBoyReturnRequests(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'delivery_boy_id' => 'required|integer',
        ]);

        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }

        $returnRequests = ReturnRequest::select(
            'return_requests.*',
            'users.name as customer_name',
            'users.name',
            'order_items.product_variant_id',
            'order_items.quantity',
            'order_items.price',
            'order_items.sub_total',
            'order_items.discounted_price',
            'order_items.product_name',
            'order_items.variant_name',
            'products.id as product_id',
            'product_variants.measurement',
            'product_variants.stock_unit_id'
        )
            ->leftJoin('users', 'return_requests.user_id', '=', 'users.id')
            ->leftJoin('order_items', 'return_requests.order_item_id', '=', 'order_items.id')
            ->leftJoin('product_variants', 'return_requests.product_variant_id', '=', 'product_variants.id')
            ->leftJoin('products', 'product_variants.product_id', '=', 'products.id')
            ->where('return_requests.delivery_boy_id', $request->delivery_boy_id)
            ->orderBy('return_requests.id', 'DESC')
            ->get();

        return CommonHelper::responseWithData($returnRequests);
    }

    public function sellerIndex(Request $request)
    {
        $offset = $request->get('offset', 0);
        $limit = min(max((int) $request->get('limit', 10), 1), 1000); // clamped: a caller cannot ask for every row
        $startDate = $request->get('startDate');
        $endDate = $request->get('endDate');
        $search = $request->get('search', '');

        if ($offset < 0)
            $offset = 0;
        if ($limit < 1 || $limit > 100)
            $limit = 10;
        try {

            $query = ReturnRequest::select(
                'return_requests.*',
                'users.name as customer_name',
                'users.mobile as customer_mobile',
                'order_items.product_variant_id',
                'order_items.quantity',
                'order_items.price',
                'order_items.sub_total',
                'order_items.discounted_price',
                'order_items.product_name',
                'order_items.variant_name',
                'orders.payment_method',
                'orders.final_total',
                'orders.id as order_number',
                'cities.id as city_id',
                'cities.name as city_name',
                'delivery_boys.name as delivery_boy_name',
                'delivery_boys.mobile as delivery_boy_mobile',
                'products.id as product_id',
                'product_variants.measurement',
                'product_variants.stock_unit_id'
            )
                ->leftJoin('users', 'return_requests.user_id', '=', 'users.id')
                ->leftJoin('order_items', 'return_requests.order_item_id', '=', 'order_items.id')
                ->leftJoin('orders', 'return_requests.order_id', '=', 'orders.id')
                ->leftJoin('user_addresses', 'orders.address_id', '=', 'user_addresses.id')
                ->leftJoin('cities', 'user_addresses.city_id', '=', 'cities.id')
                ->leftJoin('product_variants', 'return_requests.product_variant_id', '=', 'product_variants.id')
                ->leftJoin('products', 'product_variants.product_id', '=', 'products.id')
                ->leftJoin('delivery_boys', 'return_requests.delivery_boy_id', '=', 'delivery_boys.id');

            // Apply is_completed filter
            if ($request->has('is_completed') && $request->is_completed != "") {
                $completedStatuses = [
                    ReturnStatusList::$rApproved,
                    ReturnStatusList::$rRejected,
                    ReturnStatusList::$rCancelled,
                ];

                if ($request->is_completed == 1) {
                    $query->whereIn('return_requests.status', $completedStatuses);
                } else if ($request->is_completed == 0) {
                    $query->whereNotIn('return_requests.status', $completedStatuses);
                }
            }

            if (auth()->user()->role_id == Role::$roleSeller) {
                $seller_id = auth()->user()->seller->id;
                $query->where('order_items.seller_id', $seller_id);
            }

            // Apply module filter
            $moduleId = request()->header('X-Module-Id');
            if ($moduleId) {
                $query->where('products.module_id', $moduleId);
            }

            // Apply date filters
            if (!empty($startDate)) {
                $query->whereDate('return_requests.created_at', '>=', $startDate);
            }

            if (!empty($endDate)) {
                $query->whereDate('return_requests.created_at', '<=', $endDate);
            }

            // Apply search filter
            if (!empty($search) && trim($search) !== '') {
                $searchTerm = trim($search);
                $mayMatchCustomer = CommonHelper::sellerMaySeeCustomerDetails(); // a masked seller must not probe name / mobile by searching
                $query->where(function ($q) use ($searchTerm, $mayMatchCustomer) {
                    if (is_numeric($searchTerm)) {
                        $q->where('return_requests.id', $searchTerm)
                            ->orWhere('return_requests.user_id', $searchTerm)
                            ->orWhere('order_items.quantity', $searchTerm)
                            ->orWhere('order_items.sub_total', $searchTerm);
                    } else {
                        $timestamp = strtotime($searchTerm);
                        if ($timestamp !== false) {
                            if (preg_match('/[\/\-\.\s]/', $searchTerm) || preg_match('/(jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec)/i', $searchTerm)) {
                                $q->whereDate('return_requests.created_at', date('Y-m-d', $timestamp));
                                return;
                            }
                        }

                        $statusValue = null;
                        $searchLower = strtolower($searchTerm);
                        if ($searchLower == 'pending')
                            $statusValue = ReturnStatusList::$rPending;
                        elseif ($searchLower == 'approved')
                            $statusValue = ReturnStatusList::$rApproved;
                        elseif ($searchLower == 'rejected')
                            $statusValue = ReturnStatusList::$rRejected;
                        elseif (str_contains($searchLower, 'delivery boy'))
                            $statusValue = ReturnStatusList::$rDeliveryBoyAssigned;
                        elseif (str_contains($searchLower, 'pickup'))
                            $statusValue = ReturnStatusList::$rOutForPickup;
                        elseif (str_contains($searchLower, 'received'))
                            $statusValue = ReturnStatusList::$rReceivedFromCustomer;
                        elseif ($searchLower == 'cancelled')
                            $statusValue = ReturnStatusList::$rCancelled;
                        elseif (str_contains($searchLower, 'to seller'))
                            $statusValue = ReturnStatusList::$rReturnToSeller;

                        $q->where('return_requests.id', 'LIKE', '%' . $searchTerm . '%');
                        if ($mayMatchCustomer) {
                            $q->orWhere('users.name', 'LIKE', '%' . $searchTerm . '%')
                                ->orWhere('users.mobile', 'LIKE', '%' . $searchTerm . '%');
                        }
                        $q->orWhere('order_items.product_name', 'LIKE', '%' . $searchTerm . '%')
                            ->orWhere('order_items.variant_name', 'LIKE', '%' . $searchTerm . '%')
                            ->orWhere('return_requests.reason', 'LIKE', '%' . $searchTerm . '%')
                            ->orWhere('orders.payment_method', 'LIKE', '%' . $searchTerm . '%')
                            ->orWhere('delivery_boys.name', 'LIKE', '%' . $searchTerm . '%')
                            ->orWhere('cities.name', 'LIKE', '%' . $searchTerm . '%');

                        if ($statusValue !== null) {
                            $q->orWhere('return_requests.status', $statusValue);
                        }
                    }
                });
            }

            $totalCount = $query->count();

            $returnRequests = $query->orderBy('return_requests.id', 'DESC')
                ->offset($offset)
                ->limit($limit)
                ->get();

            // Attach translated return status name
            $useContentLanguage = $request->header('Content-Language') !== null
                && trim((string) $request->header('Content-Language')) !== '';
            $previousLocale = app()->getLocale();
            if ($useContentLanguage) {
                $langCode = app()->has('lang_code') ? app('lang_code') : 'en';
                app()->setLocale($langCode);
            }
            foreach ($returnRequests as $row) {
                $row->order_status_name = ReturnStatusList::getTranslatedName((int) ($row->status ?? 0));
            }
            app()->setLocale($previousLocale);

            $hideCustomer = !CommonHelper::sellerMaySeeCustomerDetails();
            $returnRequests = $returnRequests->map(function (ReturnRequest $rr) use ($hideCustomer) {
                if ($hideCustomer) {
                    CommonHelper::maskCustomerDetails($rr); // seller without the "customer details" switch
                }
                $row = $rr->toArray();
                $rawCreated = $rr->getAttributes()['created_at'] ?? null;
                if ($rawCreated !== null && $rawCreated !== '') {
                    $row['created_at'] = CommonHelper::formatDateTime($rawCreated);
                }
                return $row;
            });

            return CommonHelper::responseWithData(
                $returnRequests,
                $totalCount
            );
        } catch (\Exception $e) {
            return CommonHelper::responseException($e);
        }
    }

    public function returnRequestById(Request $request)
    {
        $user = auth()->user();

        if (!in_array($user->role_id, [Role::$roleSeller, Role::$roleDeliveryBoy])) {
            return CommonHelper::responseError('unauthorized_access_seller_or_delivery_boy_role_required');
        }

        $validator = Validator::make($request->all(), [
            'return_request_id' => 'required|integer',
        ]);

        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }

        // Build return_request row with same fields as sellerIndex
        $baseQuery = ReturnRequest::select(
            'return_requests.*',
            'users.name as customer_name',
            'users.mobile as customer_mobile',
            'order_items.product_variant_id',
            'order_items.quantity',
            'order_items.price',
            'order_items.sub_total',
            'order_items.discounted_price',
            'order_items.product_name',
            'order_items.variant_name',
            'orders.payment_method',
            'orders.final_total',
            'orders.id as order_number',
            'cities.id as city_id',
            'cities.name as city_name',
            'delivery_boys.name as delivery_boy_name',
            'delivery_boys.mobile as delivery_boy_mobile',
            'products.id as product_id',
            'product_variants.measurement',
            'product_variants.stock_unit_id'
        )
            ->leftJoin('users', 'return_requests.user_id', '=', 'users.id')
            ->leftJoin('order_items', 'return_requests.order_item_id', '=', 'order_items.id')
            ->leftJoin('orders', 'return_requests.order_id', '=', 'orders.id')
            ->leftJoin('user_addresses', 'orders.address_id', '=', 'user_addresses.id')
            ->leftJoin('cities', 'user_addresses.city_id', '=', 'cities.id')
            ->leftJoin('product_variants', 'return_requests.product_variant_id', '=', 'product_variants.id')
            ->leftJoin('products', 'product_variants.product_id', '=', 'products.id')
            ->leftJoin('delivery_boys', 'return_requests.delivery_boy_id', '=', 'delivery_boys.id');

        if ($user->role_id == Role::$roleSeller) {
            $baseQuery->where('order_items.seller_id', $user->seller->id);
        } elseif ($user->role_id == Role::$roleDeliveryBoy) {
            $baseQuery->where('return_requests.delivery_boy_id', $user->deliveryBoy->id);
        }

        $baseQuery->where('return_requests.id', $request->return_request_id);
        $returnRequest = $baseQuery->first();
        if (!$returnRequest) {
            return CommonHelper::responseError('return_request_not_found_or_you_dont_have_permission_to_view_this_request');
        }

        // Translated return status name
        $useContentLanguage = $request->header('Content-Language') !== null
            && trim((string) $request->header('Content-Language')) !== '';
        $previousLocale = app()->getLocale();
        if ($useContentLanguage) {
            $langCode = app()->has('lang_code') ? app('lang_code') : 'en';
            app()->setLocale($langCode);
        }
        $returnRequest->order_status_name = ReturnStatusList::getTranslatedName((int) ($returnRequest->status ?? 0));
        app()->setLocale($previousLocale);

        // Build return_item (same shape as order_items in CommonHelper::getOrderDetails)
        $returnItem = Order::select(
            'order_items.*',
            'orders.mobile',
            'orders.total',
            'orders.delivery_charge',
            'orders.discount',
            'orders.promo_code',
            'orders.promo_discount',
            'orders.wallet_balance',
            'orders.final_total',
            'orders.payment_method',
            'orders.address',
            'orders.delivery_time',
            'users.name as user_name',
            'order_items.status as order_status',
            'sellers.name as seller_name',
            'products.id as product_id',
            'products.return_status as live_return_status',
            'products.return_days as live_return_days',
            DB::raw('CONCAT("' . \App\Helpers\MediaStorage::baseUrl() . '", "/", products.image) as image'),
            'os.id as active_status',
            'os.status as status_name'
        )
            ->leftJoin('order_items', 'order_items.order_id', '=', 'orders.id')
            ->leftJoin('users', 'orders.user_id', '=', 'users.id')
            ->leftJoin('product_variants', 'order_items.product_variant_id', '=', 'product_variants.id')
            ->leftJoin('products', 'product_variants.product_id', '=', 'products.id')
            ->leftJoin('sellers', 'order_items.seller_id', '=', 'sellers.id')
            ->leftJoin('order_status_lists as os', 'order_items.active_status', '=', 'os.id')
            ->where('orders.id', $returnRequest->order_id)
            ->where('order_items.id', $returnRequest->order_item_id)
            ->first();

        // Add tax_amount to price and discounted_price, and calculate amount_to_refund
        if ($returnItem) {
            // Snapshot on order_items wins; older rows placed before the snapshot existed
            // fall back to the live product policy.
            $returnItem->return_status = $returnItem->return_status ?? $returnItem->live_return_status;
            $returnItem->return_days = $returnItem->return_days ?? $returnItem->live_return_days;

            $tax_amount = (float) ($returnItem->tax_amount ?? 0);
            $returnItem->price = (float) CommonHelper::doubleNumber($returnItem->price + $tax_amount);
            $returnItem->discounted_price = (float) CommonHelper::doubleNumber(
                ($returnItem->discounted_price != 0 ? $returnItem->discounted_price + $tax_amount : 0)
            );

            $order = Order::find($returnRequest->order_id);
            $returnItem->amount_to_refund = CommonHelper::calculateRefundAmountForOrderItem($order, $returnItem);
        }

        if (!CommonHelper::sellerMaySeeCustomerDetails()) {
            CommonHelper::maskCustomerDetails($returnRequest); // seller without the "customer details" switch
            if ($returnItem) {
                CommonHelper::maskCustomerDetails($returnItem);
            }
        }

        // Flatten: return_request fields at root, nested return_item
        $data = $returnRequest->toArray();
        $data['created_at'] = CommonHelper::formatDateTime($returnRequest->getAttributes()['created_at'] ?? $returnRequest->created_at);
        $data['updated_at'] = CommonHelper::formatDateTime($returnRequest->getAttributes()['updated_at'] ?? $returnRequest->updated_at);
        $data['return_item'] = $returnItem ? $returnItem->toArray() : null;

        if ($data['return_item']) {
            $data['return_item']['created_at'] = CommonHelper::formatDateTime($returnItem->getAttributes()['created_at'] ?? $returnItem->created_at);
            $data['return_item']['updated_at'] = CommonHelper::formatDateTime($returnItem->getAttributes()['updated_at'] ?? $returnItem->updated_at);
            $data['return_item']['delivery_time'] = !empty($returnItem->delivery_time) && $returnItem->delivery_time != '01-01-1970'
                ? CommonHelper::formatDate($returnItem->delivery_time)
                : '';
        }

        return CommonHelper::responseWithData($data);
    }

    public function sellerUpdate(Request $request)
    {
        $user = auth()->user();
        if ($user->role_id != Role::$roleSeller) {
            return CommonHelper::responseError('unauthorized_access_seller_role_required');
        }

        $allowedStatuses = [
            ReturnStatusList::$rPending,
            ReturnStatusList::$rDeliveryBoyAssigned,
            ReturnStatusList::$rApproved,
            ReturnStatusList::$rRejected
        ];

        if (!in_array($request->status, $allowedStatuses)) {
            return CommonHelper::responseError('you_dont_have_permission_to_update_to_this_status');
        }

        $returnRequest = ReturnRequest::select('return_requests.*')
            ->leftJoin('product_variants', 'return_requests.product_variant_id', '=', 'product_variants.id')
            ->leftJoin('products', 'product_variants.product_id', '=', 'products.id')
            ->where('return_requests.id', $request->id)
            ->where('products.seller_id', $user->seller->id)
            ->first();

        if (!$returnRequest) {
            return CommonHelper::responseError('return_request_not_found_or_you_dont_have_permission_to_update_this_request');
        }

        // One update of a return request at a time: the status is re-read inside the lock, so two "refund completed"
        // requests at once cannot both pass the check and both restock / credit.
        $lock = \Illuminate\Support\Facades\Cache::lock('return_request_update:' . $returnRequest->id, 30);
        if (!$lock->get()) {
            return CommonHelper::responseError('another_update_is_in_progress_try_again');
        }
        try {
            $returnRequest = ReturnRequest::find($returnRequest->id) ?? $returnRequest;

            // Validate status update
            $validationError = $this->validateStatusUpdate($returnRequest, $request->status);
            if ($validationError) {
                return CommonHelper::responseError($validationError);
            }

            return $this->processUpdate($request, $returnRequest, $user);
        } finally {
            $lock->release();
        }
    }

    public function returnRequestDelete(Request $request)
    {
        $user = auth()->user();

        if ($user->role_id != Role::$roleSeller) {
            return CommonHelper::responseError('unauthorized_access_seller_role_required');
        }

        $returnRequest = ReturnRequest::select('return_requests.*')
            ->leftJoin('product_variants', 'return_requests.product_variant_id', '=', 'product_variants.id')
            ->leftJoin('products', 'product_variants.product_id', '=', 'products.id')
            ->where('return_requests.id', $request->id)
            ->where('products.seller_id', $user->seller->id)
            ->first();

        if (!$returnRequest) {
            return CommonHelper::responseError('return_request_not_found_or_you_dont_have_permission_to_delete_this_request');
        }

        if (isset($request->id)) {
            $returnRequest->delete();
            return CommonHelper::responseSuccess('return_request_deleted_successfully');
        }
    }

    public function deliveryBoyIndex(Request $request)
    {
        $offset = $request->get('offset', 0);
        $limit = min(max((int) $request->get('limit', 10), 1), 1000); // clamped: a caller cannot ask for every row
        $search = $request->get('search', '');

        if ($offset < 0) $offset = 0;
        if ($limit < 1 || $limit > 100) $limit = 10;

        $delivery_boy_id = auth()->user()->deliveryBoy->id;

        $query = ReturnRequest::select(
            'return_requests.*',
            'users.name',
            'users.mobile as customer_mobile',
            'order_items.product_variant_id',
            'order_items.quantity',
            'order_items.price',
            'order_items.sub_total',
            'order_items.discounted_price',
            'order_items.product_name',
            'order_items.variant_name',
            'orders.address as delivery_address',
            'orders.mobile as delivery_mobile',
            'orders.payment_method',
            'orders.final_total',
            'cities.id as city_id'
        )
            ->leftJoin('users', 'return_requests.user_id', '=', 'users.id')
            ->leftJoin('order_items', 'return_requests.order_item_id', '=', 'order_items.id')
            ->leftJoin('orders', 'return_requests.order_id', '=', 'orders.id')
            ->leftJoin('user_addresses', 'orders.address_id', '=', 'user_addresses.id')
            ->leftJoin('cities', 'user_addresses.city_id', '=', 'cities.id')
            ->leftJoin('product_variants', 'return_requests.product_variant_id', '=', 'product_variants.id')
            ->where('return_requests.delivery_boy_id', $delivery_boy_id);

        // Apply is_completed filter
        if ($request->has('is_completed') && $request->is_completed != "") {
            $completedStatuses = [
                ReturnStatusList::$rApproved,
                ReturnStatusList::$rRejected,
                ReturnStatusList::$rCancelled,
            ];

            if ($request->is_completed == 1) {
                $query->whereIn('return_requests.status', $completedStatuses);
            } else if ($request->is_completed == 0) {
                $query->whereNotIn('return_requests.status', $completedStatuses);
            }
        }

        // Apply search filter
        if (!empty($search) && trim($search) !== '') {
            $searchTerm = trim($search);
            $query->where(function ($q) use ($searchTerm) {
                if (is_numeric($searchTerm)) {
                    $q->where('return_requests.id', $searchTerm)
                        ->orWhere('return_requests.user_id', $searchTerm)
                        ->orWhere('order_items.quantity', $searchTerm)
                        ->orWhere('order_items.sub_total', $searchTerm);
                } else {
                    $timestamp = strtotime($searchTerm);
                    if ($timestamp !== false) {
                        if (preg_match('/[\/\-\.\s]/', $searchTerm) || preg_match('/(jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec)/i', $searchTerm)) {
                            $q->whereDate('return_requests.created_at', date('Y-m-d', $timestamp));
                            return;
                        }
                    }

                    $statusValue = null;
                    $searchLower = strtolower($searchTerm);
                    if ($searchLower == 'pending')
                        $statusValue = ReturnStatusList::$rPending;
                    elseif ($searchLower == 'approved')
                        $statusValue = ReturnStatusList::$rApproved;
                    elseif ($searchLower == 'rejected')
                        $statusValue = ReturnStatusList::$rRejected;
                    elseif (str_contains($searchLower, 'delivery boy'))
                        $statusValue = ReturnStatusList::$rDeliveryBoyAssigned;
                    elseif (str_contains($searchLower, 'pickup'))
                        $statusValue = ReturnStatusList::$rOutForPickup;
                    elseif (str_contains($searchLower, 'received'))
                        $statusValue = ReturnStatusList::$rReceivedFromCustomer;
                    elseif ($searchLower == 'cancelled')
                        $statusValue = ReturnStatusList::$rCancelled;
                    elseif (str_contains($searchLower, 'to seller'))
                        $statusValue = ReturnStatusList::$rReturnToSeller;

                    $q->where('return_requests.id', 'LIKE', '%' . $searchTerm . '%')
                        ->orWhere('users.name', 'LIKE', '%' . $searchTerm . '%')
                        ->orWhere('users.mobile', 'LIKE', '%' . $searchTerm . '%')
                        ->orWhere('order_items.product_name', 'LIKE', '%' . $searchTerm . '%')
                        ->orWhere('order_items.variant_name', 'LIKE', '%' . $searchTerm . '%')
                        ->orWhere('return_requests.reason', 'LIKE', '%' . $searchTerm . '%')
                        ->orWhere('orders.payment_method', 'LIKE', '%' . $searchTerm . '%');

                    if ($statusValue !== null) {
                        $q->orWhere('return_requests.status', $statusValue);
                    }
                }
            });
        }

        $totalCount = $query->count();

        $returnRequests = $query->orderBy('return_requests.id', 'DESC')
            ->offset($offset)
            ->limit($limit)
            ->get();

        // Attach translated return status name
        $useContentLanguage = $request->header('Content-Language') !== null
            && trim((string) $request->header('Content-Language')) !== '';
        $previousLocale = app()->getLocale();
        if ($useContentLanguage) {
            $langCode = app()->has('lang_code') ? app('lang_code') : 'en';
            app()->setLocale($langCode);
        }
        foreach ($returnRequests as $row) {
            $row->order_status_name = ReturnStatusList::getTranslatedName((int) ($row->status ?? 0));
        }
        app()->setLocale($previousLocale);

        $returnRequests = $returnRequests->map(function (ReturnRequest $rr) {
            $row = $rr->toArray();
            $rawCreated = $rr->getAttributes()['created_at'] ?? null;
            if ($rawCreated !== null && $rawCreated !== '') {
                $row['created_at'] = CommonHelper::formatDateTime($rawCreated);
            }
            return $row;
        });

        return CommonHelper::responseWithData(
            $returnRequests,
            $totalCount
        );
    }

    public function deliveryBoyUpdate(Request $request)
    {
        $user = auth()->user();

        if ($user->role_id != Role::$roleDeliveryBoy) {
            return CommonHelper::responseError('unauthorized_access_delivery_boy_role_required');
        }

        $returnRequest = ReturnRequest::where('id', $request->id)
            ->where('delivery_boy_id', $user->deliveryBoy->id)
            ->first();

        if (!$returnRequest) {
            return CommonHelper::responseError('return_request_not_found_or_not_assigned_to_you');
        }

        // Validate status update
        $validationError = $this->validateStatusUpdate($returnRequest, $request->status);
        if ($validationError) {
            return CommonHelper::responseError($validationError);
        }

        $allowedStatuses = [
            ReturnStatusList::$rOutForPickup,
            ReturnStatusList::$rReceivedFromCustomer,
            ReturnStatusList::$rCancelled,
            ReturnStatusList::$rReturnToSeller
        ];

        if (!in_array($request->status, $allowedStatuses)) {
            return CommonHelper::responseError('you_dont_have_permission_to_update_to_this_status');
        }

        return $this->processUpdate($request, $returnRequest, $user);
    }

    private function validateStatusUpdate($returnRequest, $requestStatus)
    {
        if ($returnRequest->status == ReturnStatusList::$rApproved || $returnRequest->status == ReturnStatusList::$rRejected) {
            $statusName = ReturnStatusList::getTranslatedName((int) $returnRequest->status);
            return __('cannot_update_return_request_status_is_already') . $statusName . '.';
        }

        if ($returnRequest->status == $requestStatus) {
            $statusName = ReturnStatusList::getTranslatedName((int) $returnRequest->status);
            return __('this_return_request_is_already') . $statusName . '.';
        }

        $currentStatus = $returnRequest->status;
        $newStatus = $requestStatus;

        $statusHierarchy = [
            ReturnStatusList::$rPending => 1,
            ReturnStatusList::$rDeliveryBoyAssigned => 2,
            ReturnStatusList::$rOutForPickup => 3,
            ReturnStatusList::$rReceivedFromCustomer => 4,
            ReturnStatusList::$rReturnToSeller => 5,
            ReturnStatusList::$rApproved => 6,
            ReturnStatusList::$rRejected => 6,
            ReturnStatusList::$rCancelled => 7
        ];

        $specialStatuses = [
            ReturnStatusList::$rCancelled,
            ReturnStatusList::$rApproved,
            ReturnStatusList::$rRejected
        ];

        if (!isset($statusHierarchy[$currentStatus]) || !isset($statusHierarchy[$newStatus])) {
            return __('invalid_status_for_return_request');
        }

        if ($statusHierarchy[$newStatus] < $statusHierarchy[$currentStatus]) {
            $currentName = ReturnStatusList::getTranslatedName((int) $currentStatus);
            $newName = ReturnStatusList::getTranslatedName((int) $newStatus);
            return __('cannot_update_status_from_to') . $currentName . __('to_status_to_status_to') . $newName . "'";
        }

        if ($statusHierarchy[$newStatus] == $statusHierarchy[$currentStatus]) {
            $statusName = ReturnStatusList::getTranslatedName((int) $currentStatus);
            return __('this_return_request_is_already') . $statusName . '.';
        }

        return null;
    }

    private function processUpdate(Request $request, $returnRequest, $user)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required|integer|exists:return_requests,id',
            'status' => 'required|integer',
            'delivery_boy_id' => [
                'required_if:status,' . ReturnStatusList::$rDeliveryBoyAssigned,
                'integer',
                function ($attribute, $value, $fail) use ($request) {
                    $existingRequest = ReturnRequest::where('id', $request->id)
                        ->where('status', ReturnStatusList::$rApproved)
                        ->first();

                    if ($existingRequest) {
                        $fail('This return request has already been approved.');
                    }

                    if ($request->status == ReturnStatusList::$rDeliveryBoyAssigned && $value <= 0) {
                        $fail('Please assign a delivery boy when the return request is assigned.');
                    }
                },
            ],
            'cancellation_reason' => [
                'nullable', // the form sends it empty for every status except Cancelled
                'required_if:status,' . ReturnStatusList::$rCancelled,
                'string',
                'max:500'
            ],
        ], [
            'id.required' => __('return_request_id_is_required'),
            'id.integer' => __('return_request_id_must_be_a_valid_integer'),
            'id.exists' => __('return_request_not_found'),
            'delivery_boy_id.required_if' => __('please_assign_a_delivery_boy_when_the_return_request_is_assigned'),
            'cancellation_reason.required_if' => __('cancellation_reason_is_required_when_status_is_cancelled'),
        ]);

        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }

        if ($user->role_id == Role::$roleSeller) {
            if ($request->status == ReturnStatusList::$rDeliveryBoyAssigned && ($request->delivery_boy_id == 0 || empty($request->delivery_boy_id))) {
                return CommonHelper::responseError('please_assign_a_delivery_boy_when_the_status_is_delivery_boy_assigned');
            }

            if ($request->status == ReturnStatusList::$rApproved && $returnRequest->delivery_boy_id == 0) {
                return CommonHelper::responseError('cannot_approve_return_request_please_assign_a_delivery_boy_first');
            }
        } else {
            $statusesRequiringDeliveryBoy = [
                ReturnStatusList::$rOutForPickup,
                ReturnStatusList::$rReceivedFromCustomer,
                ReturnStatusList::$rReturnToSeller,
                ReturnStatusList::$rCancelled
            ];

            $allowedStatusesWithoutDeliveryBoy = [
                ReturnStatusList::$rPending,
                ReturnStatusList::$rRejected
            ];

            if (in_array($request->status, $statusesRequiringDeliveryBoy) && $returnRequest->delivery_boy_id == 0) {
                return CommonHelper::responseError('cannot_update_to_this_status_please_assign_a_delivery_boy_first');
            }

            if (in_array($request->status, $allowedStatusesWithoutDeliveryBoy) && $returnRequest->delivery_boy_id == 0) {
                return CommonHelper::responseError('cannot_update_status_please_assign_a_delivery_boy_first');
            }

            if ($request->status == ReturnStatusList::$rApproved && $returnRequest->delivery_boy_id == 0) {
                return CommonHelper::responseError('cannot_approve_return_request_please_assign_a_delivery_boy_first');
            }
        }

        // The rider named for a pickup must be a real, approved rider the caller may use: a platform rider, or (for a seller) its
        // own driver. (Any rider id was accepted, including another seller's private driver.)
        if ($request->status == ReturnStatusList::$rDeliveryBoyAssigned) {
            $assignee = DeliveryBoy::where('id', (int) $request->delivery_boy_id)->where('status', DeliveryBoy::$statusActive)->first();
            $callerSellerId = $user->role_id == Role::$roleSeller ? (int) optional($user->seller)->id : null;
            if (!$assignee || ($user->role_id == Role::$roleSeller && $assignee->seller_id && (int) $assignee->seller_id !== $callerSellerId)) {
                return CommonHelper::responseError('delivery_boy_not_found');
            }
        }

        $previousReturnStatus = (int) $returnRequest->status;
        // Everything below (refund, stock, rider bonus, seller earning reversal, the request itself) is one unit: a
        // failure half way used to leave the credit in place while the request stayed unapproved, so the retry credited
        // again. The request row is locked and its status re-read, so two approvals at once cannot both pay.
        DB::beginTransaction();
        try {
        if ((int) ReturnRequest::where('id', $returnRequest->id)->lockForUpdate()->value('status') !== $previousReturnStatus) {
            DB::rollBack();
            return CommonHelper::responseError('something_went_wrong');
        }
        $returnRequest->remarks = $request->remark;
        $returnRequest->status = $request->status;

        if ($user->role_id == Role::$roleDeliveryBoy) {
        } elseif ($user->role_id == Role::$roleSeller) {
            if ($request->status == ReturnStatusList::$rDeliveryBoyAssigned) {
                $returnRequest->delivery_boy_id = $request->delivery_boy_id ?? 0;
            } elseif ($request->status == ReturnStatusList::$rPending) {
                $returnRequest->delivery_boy_id = 0;
            }
        } else {
            // The rider is changed only by assigning one (or sending the request back to pending). Any other status change
            // (approve, reject ...) keeps the rider already on the request; before, an approval without a rider id wrote 0.
            if ($request->status == ReturnStatusList::$rDeliveryBoyAssigned) {
                $returnRequest->delivery_boy_id = $request->delivery_boy_id ?? 0;
            } elseif ($request->status == ReturnStatusList::$rPending) {
                $returnRequest->delivery_boy_id = 0;
            }
        }

        if ($request->status == ReturnStatusList::$rDeliveryBoyAssigned) {
            $deliveryBoy = DeliveryBoy::find($request->delivery_boy_id);
            if ($deliveryBoy) {
                // Calculate bonus based on return item sub_total
                $orderItem = OrderItem::find($returnRequest->order_item_id);
                if ($orderItem) {
                    $bonusResult = CommonHelper::calculateDeliveryBoyBonus($deliveryBoy, floatval($orderItem->sub_total));
                    $returnRequest->delivery_boy_bonus_amount = $bonusResult['bonus_amount'];
                    $returnRequest->delivery_boy_bonus_details = json_encode($bonusResult['bonus_details']);
                }
            }
        }

        // The rider's pickup bonus is paid when STAFF approve the return, not when the rider says "received from
        // customer" (that step is the rider's own claim). It is paid only if the rider had actually reached the pickup,
        // and an approved request cannot be updated again, so it can be paid once.
        if ($request->status == ReturnStatusList::$rApproved
            && in_array($previousReturnStatus, [(int) ReturnStatusList::$rReceivedFromCustomer, (int) ReturnStatusList::$rReturnToSeller], true)
            && $returnRequest->delivery_boy_id != 0 && floatval($returnRequest->delivery_boy_bonus_amount) > 0) {
            $bonusRider = DeliveryBoy::where('id', $returnRequest->delivery_boy_id)->lockForUpdate()->first();
            if ($bonusRider) {
                $bonusAmount = floatval($returnRequest->delivery_boy_bonus_amount);
                // addFundTransfers writes the ledger row AND moves the balance. The balance used to be raised here
                // first as well, so the rider got the bonus twice (ledger showed one credit, balance held two).
                CommonHelper::addFundTransfers($bonusRider->id, $bonusAmount, \App\Models\FundTransfer::$typeCredit);
            }
        }

        if ($request->status == ReturnStatusList::$rCancelled) {
            $returnRequest->cancellation_reason = $request->cancellation_reason;
        }
        if ($request->status == ReturnStatusList::$rPending) {
            $returnRequest->delivery_boy_id = 0;
        } elseif ($request->status == ReturnStatusList::$rApproved) {
            $orderItem = OrderItem::find($returnRequest->order_item_id);

            $order = Order::select("*")->where("id", $orderItem->order_id)->first();
            $user = User::find($returnRequest->user_id);
            $currentBalance = $user->balance;

            $walletCreditAmount = CommonHelper::calculateRefundAmountForOrderItem($order, $orderItem);

            $orderItem->refund_amount = $walletCreditAmount;
            $orderItem->save();

            $new_balance = $currentBalance + $walletCreditAmount;
            $itemNum = OrderItem::where("order_id", $order->id)->count();
            $lastItemNum = 0;
            if ($itemNum > 1) {
                // `status` is the JSON status history, so comparing it with the Cancelled id never
                // excluded anything: the last returned item of a multi-item order was never treated
                // as the last one and the order never became Returned. Count the still-active items.
                $lastItemNum = OrderItem::where("order_id", $order->id)
                    ->whereNotIn('active_status', [OrderStatusList::$cancelled, OrderStatusList::$returned])
                    ->count();
            }
            if ($itemNum == 1 || $lastItemNum == 1) {
                // Calculate additional charges for single product (ensure array: may be JSON string from DB)
                $additional_charges = $order->additional_charges ?? [];
                if (is_string($additional_charges)) {
                    $additional_charges = json_decode($additional_charges, true) ?? [];
                }
                $additional_charges = is_array($additional_charges) ? $additional_charges : [];
                $additional_charges_total = array_sum(array_column($additional_charges, 'amount'));

                $isDeliveryChargeRefundable = Setting::get_value('is_delivery_charge_refundable') ?? 0;
                $non_refundable_delivery_charge = $isDeliveryChargeRefundable ? 0 : floatval($order->delivery_charge);

                if ($order->wallet_balance == 0) {
                    // Refund the wallet credit amount (considering promo discount)
                    $delivery_refund = $isDeliveryChargeRefundable ? floatval($order->delivery_charge) : 0;
                    $total_refund = $walletCreditAmount + $delivery_refund;

                    CommonHelper::creditUserWallet($returnRequest->user_id, (float) ($total_refund));
                    CommonHelper::addWalletTransaction($orderItem->order_id, $orderItem->id, $returnRequest->user_id, 'credit', $total_refund, 'wallet_order_item_returned');
                } else {
                    // Calculate refund amount excluding additional charges and delivery charge
                    $refundable_amount = $order->final_total - $additional_charges_total - $non_refundable_delivery_charge;
                    CommonHelper::creditUserWallet($returnRequest->user_id, (float) ($order->wallet_balance + $refundable_amount));
                    CommonHelper::addWalletTransaction($orderItem->order_id, $orderItem->id, $returnRequest->user_id, 'credit', $order->wallet_balance + $refundable_amount, 'wallet_order_item_returned');
                }

                $order->active_status = OrderStatusList::$returned;
                $order->remaining_total = 0;
                // Set both final_total and remaining_final to additional charges + delivery charge
                $order->final_total = $additional_charges_total + $non_refundable_delivery_charge;
                $order->remaining_final = $additional_charges_total + $non_refundable_delivery_charge;
                $order->save();
            } else {
                if ($order->wallet_balance == 0) {
                    CommonHelper::creditUserWallet($returnRequest->user_id, (float) ($walletCreditAmount));
                    CommonHelper::addWalletTransaction($orderItem->order_id, $orderItem->id, $returnRequest->user_id, 'credit', $walletCreditAmount, 'wallet_order_item_returned');
                } else {
                    CommonHelper::creditUserWallet($returnRequest->user_id, (float) ($walletCreditAmount));
                    CommonHelper::addWalletTransaction($orderItem->order_id, $orderItem->id, $returnRequest->user_id, 'credit', $walletCreditAmount, 'wallet_order_item_returned');
                }

                // Calculate additional charges (ensure array: may be JSON string from DB)
                $additional_charges = $order->additional_charges ?? [];
                if (is_string($additional_charges)) {
                    $additional_charges = json_decode($additional_charges, true) ?? [];
                }
                $additional_charges = is_array($additional_charges) ? $additional_charges : [];
                $additional_charges_total = array_sum(array_column($additional_charges, 'amount'));

                // Update remaining totals for partial returns
                // Orders saved before remaining_total existed have it NULL: start from the order total.
                $order->remaining_total = floatval($order->remaining_total ?? $order->total) - floatval($walletCreditAmount);
                $order->remaining_final = floatval($order->remaining_total) + $additional_charges_total + floatval($order->delivery_charge);

                // Set final_total to match remaining_final
                $order->final_total = $order->remaining_final;

                $order->save();
            }
            if ($orderItem) {
                $orderItem->active_status = OrderStatusList::$returned;
                $orderItem->save();
            }
            // If the seller was already paid for this item, take the earning (and the commission) back.
            if ($orderItem && (int) $orderItem->is_credited === 1) {
                CommonHelper::reverseSellerEarning($orderItem);
            }
            $product_variant_id = $orderItem->product_variant_id;
            $product_variant = ProductVariant::where('id', $product_variant_id)->first();

            if ($product_variant) {
                $new_stock_value = $product_variant->stock + $orderItem->quantity;
                $product_variant->stock = $new_stock_value;
                $product_variant->save();
            }
            if ($order->wallet_balance == 0) {
            } else {
                $order->wallet_balance = floatval($order->wallet_balance) - floatval($order->wallet_balance);
                $order->save();
            }
        } elseif ($request->status == ReturnStatusList::$rRejected) {
            $returnRequest->delivery_boy_id = 0;
        }
        $returnRequest->save();
        DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }

        dispatch(function () use ($returnRequest) {
            try {
                CommonHelper::sendReturnRequestNotification($returnRequest);
            } catch (\Exception $e) {
                Log::error("Return request notification error: " . $e->getMessage());
            }
        })->afterResponse();

        return CommonHelper::responseSuccess('return_request_status_updated_successfully');
    }
}
