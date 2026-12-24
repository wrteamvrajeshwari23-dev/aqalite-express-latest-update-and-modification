<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Models\DeliveryBoy;
use App\Models\Seller;
use App\Models\WithdrawalRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Storage;

class WithdrawalRequestsApiController extends Controller
{
    public function index()
    {
        $withdrawalRequests = WithdrawalRequest::select(
            'withdrawal_requests.*',
            'users.name as user_name',
            'sellers.name as seller_name',
            'delivery_boys.name as delivery_boy_name',
            'users.balance as user_balance',
            'sellers.balance as seller_balance',
            'delivery_boys.balance as delivery_boy_balance'
        )
            ->leftJoin('users', function ($join) {
                $join->where('withdrawal_requests.type', '=', WithdrawalRequest::$typeUser)
                    ->on('withdrawal_requests.type_id', '=', 'users.id');
            })
            ->leftJoin('sellers', function ($join) {
                $join->where('withdrawal_requests.type', '=', WithdrawalRequest::$typeSeller)
                    ->on('withdrawal_requests.type_id', '=', 'sellers.id');
            })
            ->leftJoin('delivery_boys', function ($join) {
                $join->where('withdrawal_requests.type', '=', WithdrawalRequest::$typeDeliveryBoy)
                    ->on('withdrawal_requests.type_id', '=', 'delivery_boys.id');
            })
            ->when(request()->header('X-Module-Id'), function ($q, $moduleId) {
                $q->where(function ($sub) use ($moduleId) {
                    $sub->where('withdrawal_requests.type', '!=', WithdrawalRequest::$typeSeller)
                        ->orWhere('sellers.module_id', $moduleId);
                });
            })

            // Requests from a seller's own drivers are handled by that seller, not the admin.
            ->where(function ($q) {
                $q->where('withdrawal_requests.type', '!=', WithdrawalRequest::$typeDeliveryBoy)
                    ->orWhereNull('delivery_boys.seller_id');
            })
            ->orderBy('withdrawal_requests.id', 'DESC')
            ->get()->toArray();

        $data = array();
        foreach ($withdrawalRequests as $key => $request) {
            $subData = array();
            $subData["id"] = $request["id"];
            $subData["type"] = $request["type"];
            if ($request["type"] == WithdrawalRequest::$typeUser) {
                $subData["name"] = $request["user_name"];
                $subData["balance"] = $request["user_balance"];
            } elseif (strtolower($request["type"]) == WithdrawalRequest::$typeSeller) {
                $subData["name"] = $request["seller_name"];
                $subData["balance"] = $request["seller_balance"];
            } else {
                $subData["name"] = $request["delivery_boy_name"];
                $subData["balance"] = $request["delivery_boy_balance"];
            }
            $subData["amount"] = $request["amount"];
            $subData["message"] = $request["message"];
            $subData["status"] = $request["status"];
            $subData["remark"] = $request["remark"];
            $subData["device_type"] = $request["device_type"];
            $subData["created_at"] = !empty($request["created_at"])
                ? CommonHelper::formatDateTime($request["created_at"])
                : ($request["created_at"] ?? '');
            
            $data[] = $subData;
        }
        return CommonHelper::responseWithData($data);
    }

    public function update(Request $request)
    {

        $validator = Validator::make($request->all(), [
            'status' => ['required', \Illuminate\Validation\Rule::in([
                (int) WithdrawalRequest::$statusPending,
                (int) WithdrawalRequest::$statusApproved,
                (int) WithdrawalRequest::$statusRejected,
            ])],
            // Approving needs a real picture (the old rule accepted any text), and only a picture is ever stored.
            'receipt_image' => ['required_if:status,' . (int) WithdrawalRequest::$statusApproved, 'nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:2048'],
            'remark' => 'required_if:status,2|nullable|string|max:500'
        ], [
            'status.required' => __('the_status_field_is_mandatory'),
            'receipt_image.required_if' => __('the_receipt_image_is_required_when_the_status_is_approved'),
            'remark.required_if' => __('remark_required_when_rejected'),
            'remark.string' => __('the_remark_must_be_a_string'),
            'remark.max' => __('the_remark_may_not_be_greater_than_500_characters')
        ]);
        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }
        if (isset($request->id)) {

            \Illuminate\Support\Facades\DB::beginTransaction();
            try {

                // Locked: two approvals of the same request at once must not both debit the balance.
                $withdrawalRequest = WithdrawalRequest::where('id', $request->id)->lockForUpdate()->first();
                if (empty($withdrawalRequest)) {
                    \Illuminate\Support\Facades\DB::rollBack();
                    return CommonHelper::responseError('withdrawal_request_not_found');
                }
                if (strtolower($withdrawalRequest->origional_type) == WithdrawalRequest::$typeDeliveryBoy
                    && DeliveryBoy::where('id', $withdrawalRequest->type_id)->whereNotNull('seller_id')->exists()) {
                    \Illuminate\Support\Facades\DB::rollBack(); // the row lock must not outlive this answer
                    return CommonHelper::responseError('not_authorized');
                }
                if ($withdrawalRequest->status != WithdrawalRequest::$statusApproved) {
                    if ($request->status == $withdrawalRequest->status) {
                        \Illuminate\Support\Facades\DB::rollBack();
                        return CommonHelper::responseError('this_record_have_same_status');
                    }

                    if (intval($request->status) == WithdrawalRequest::$statusApproved) {

                        if (strtolower($withdrawalRequest->type) == WithdrawalRequest::$typeSeller) {

                            $seller_id = $withdrawalRequest->type_id;

                            $seller = Seller::where('id', $seller_id)->lockForUpdate()->first();
                            if (empty($seller)) {
                                \Illuminate\Support\Facades\DB::rollBack();
                                return CommonHelper::responseError('seller_not_found');
                            }
                            if ($seller->balance < $withdrawalRequest->amount) {
                                \Illuminate\Support\Facades\DB::rollBack();
                                return CommonHelper::responseError('the_amount_is_greater_than_your_balance');
                            }
                            $new_balance = floatval($seller->balance) - floatval($withdrawalRequest->amount);

                            CommonHelper::updateSellerWalletBalance($new_balance, $seller_id);
                            CommonHelper::addSellerWalletTransaction(null, null, $seller_id, 'debit', floatval($withdrawalRequest->amount), 'Approve Withdraw Request ID : ' . $request->id);
                        } elseif (strtolower($withdrawalRequest->origional_type) == WithdrawalRequest::$typeDeliveryBoy) {

                            $deliveryboy_id = $withdrawalRequest->type_id;

                            $deliveryboy = DeliveryBoy::where('id', $deliveryboy_id)->lockForUpdate()->first();
                            if (empty($deliveryboy)) {
                                \Illuminate\Support\Facades\DB::rollBack();
                                return CommonHelper::responseError('delivery_boy_not_found');
                            }

                            if ($deliveryboy->balance < $withdrawalRequest->amount) {
                                \Illuminate\Support\Facades\DB::rollBack();
                                return CommonHelper::responseError('the_amount_is_greater_than_your_balance');
                            }
                            $new_balance = floatval($deliveryboy->balance) - floatval($withdrawalRequest->amount);
                            CommonHelper::addFundTransfers($deliveryboy_id, floatval($withdrawalRequest->amount), 'debit', 'Approve Withdraw Request ID : ' . $request->id);
                        } elseif ($withdrawalRequest->origional_type == WithdrawalRequest::$typeUser) {
                            // A customer's withdrawal was approved with no wallet debit, so the same balance could be
                            // requested and approved again and again. Debit it here, under a row lock.
                            $customerAmount = floatval($withdrawalRequest->amount);
                            if (!\App\Services\PaymentGuard::debitWallet((int) $withdrawalRequest->type_id, $customerAmount)) {
                                \Illuminate\Support\Facades\DB::rollBack();
                                return CommonHelper::responseError('the_amount_is_greater_than_your_balance');
                            }
                            CommonHelper::addWalletTransaction(0, 0, (int) $withdrawalRequest->type_id, 'debit', $customerAmount, 'Approve Withdraw Request ID : ' . $request->id);
                        }

                        $receipt_image = '';
                        if ($request->hasFile('receipt_image')) {
                            $validator = Validator::make($request->all(), [

                                'receipt_image' => 'image|mimes:jpeg,png,jpg,webp|max:2048',
                            ]);
                            if ($validator->fails()) {
                                \Illuminate\Support\Facades\DB::rollBack(); // the debit above and the row lock go back
                                return CommonHelper::responseError($validator->errors()->first());
                            }
                            $file = $request->file('receipt_image');
                            $fileName = \App\Helpers\SafeUpload::imageName($file, false);
                            $receipt_image = \App\Helpers\MediaStorage::disk()->putFileAs('withdraw_requests', $file, $fileName);
                        }
                        $withdrawalRequest->receipt_image = $receipt_image;
                    }

                    $withdrawalRequest->status = $request->status;
                    $remark = $request->remark;
                    $withdrawalRequest->remark = ($remark === null || $remark === 'null') ? '' : $remark;
                    $withdrawalRequest->save();

                    \Illuminate\Support\Facades\DB::commit();
                } else {
                    \Illuminate\Support\Facades\DB::rollBack();
                    return CommonHelper::responseError('this_request_is_already_approved');
                }
            } catch (\Exception $e) {
                Log::info("Error : " . $e->getMessage());
                \Illuminate\Support\Facades\DB::rollBack();
                return CommonHelper::responseError('something_went_wrong');
            }
        }
        return CommonHelper::responseSuccess('withdrawal_request_status_updated_successfully');
    }

    public function delete(Request $request)
    {
        if (isset($request->id)) {
            // Locked while the status is read and the row deleted: an approval landing at the same moment must not be
            // followed by a delete of the payout record.
            $outcome = \Illuminate\Support\Facades\DB::transaction(function () use ($request) {
                $withdrawalRequest = WithdrawalRequest::where('id', $request->id)->lockForUpdate()->first();
                if (!$withdrawalRequest) {
                    return 'gone';
                }
                // ADMIN-82: an approved or rejected request is a payout record (balance already settled):
                // only pending requests may be deleted, whatever the caller (admin, seller, rider) sends.
                if ((int) $withdrawalRequest->status !== (int) WithdrawalRequest::$statusPending) {
                    return 'not_pending';
                }
                $withdrawalRequest->delete();
                return 'deleted';
            });
            if ($outcome === 'not_pending') {
                return CommonHelper::responseError('only_pending_withdrawal_requests_can_be_deleted');
            }
            if ($outcome === 'deleted') {
                return CommonHelper::responseSuccess('withdrawal_request_deleted_successfully');
            } else {
                return CommonHelper::responseSuccess('withdrawal_request_already_deleted');
            }
        }
    }

    public function addWithdrawalRequests(Request $request)
    {

        $validator = Validator::make($request->all(), [
            'amount' => 'required|numeric|min:0.01|not_in:0'
        ]);
        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }
        $amount = round($request->amount, 2);

        // Who the request is for comes from the caller's role only, never from `type` / `type_id` in the request: a rider
        // or a panel user could open a request against any seller id, and `type=user` used an admin id as a customer id.
        $callerRole = (int) auth()->user()->role_id;
        $type = null;
        $type_id = 0;
        if ($callerRole === \App\Models\Role::$roleSeller) {
            $type = WithdrawalRequest::$typeSeller;
            $type_id = (int) (auth()->user()->seller->id ?? 0);
        } elseif ($callerRole === \App\Models\Role::$roleDeliveryBoy) {
            $type = WithdrawalRequest::$typeDeliveryBoy;
            $type_id = (int) (auth()->user()->deliveryBoy->id ?? 0);
        }
        if ($type === null || $type_id <= 0 || ($request->filled('type') && strtolower((string) $request->type) !== strtolower($type))) {
            return CommonHelper::responseError('unauthorized_access_2');
        }

        \Illuminate\Support\Facades\DB::beginTransaction();
        try {
            $owner = $type === WithdrawalRequest::$typeSeller
                ? Seller::where('id', $type_id)->lockForUpdate()->first()
                : DeliveryBoy::where('id', $type_id)->lockForUpdate()->first();
            if (empty($owner)) {
                \Illuminate\Support\Facades\DB::rollBack();
                return CommonHelper::responseError($type === WithdrawalRequest::$typeSeller ? 'seller_not_found' : 'delivery_boy_not_found');
            }
            // The balance must cover this request on top of the ones still waiting (the same money was requested again
            // and again before approval).
            $pendingTotal = (float) WithdrawalRequest::where('type', $type)->where('type_id', $type_id)
                ->where('status', WithdrawalRequest::$statusPending)->sum('amount');
            if (round((float) $owner->balance, 2) < round($pendingTotal + $amount, 2)) {
                \Illuminate\Support\Facades\DB::rollBack();
                return CommonHelper::responseError('the_amount_is_greater_than_your_balance');
            }

            $withdrawalRequest = new WithdrawalRequest();
            $withdrawalRequest->type = $type;
            $withdrawalRequest->type_id = $type_id;
            $withdrawalRequest->amount = $amount;
            $withdrawalRequest->message = $request->message ?? ''; // column is NOT NULL; message is optional
            $withdrawalRequest->status = WithdrawalRequest::$statusPending;
            $withdrawalRequest->device_type = $request->device_type;
            $withdrawalRequest->save();

            \Illuminate\Support\Facades\DB::commit();
        } catch (\Exception $e) {
            Log::info("Error : " . $e->getMessage());
            \Illuminate\Support\Facades\DB::rollBack();
            return CommonHelper::responseError('something_went_wrong');
        }
        return CommonHelper::responseSuccess('withdrawal_request_submitted_successfully');
    }

    public function getWithdrawalRequests(Request $request)
    {

        $limit = isset($request->limit) ? $request->limit : '';
        $offset = isset($request->offset) ? $request->offset : '';
        $search = isset($request->search) ? $request->search : '';

        $withdrawalRequestsQuery = WithdrawalRequest::select(
            'withdrawal_requests.*',
            'users.name as user_name',
            'sellers.name as seller_name',
            'delivery_boys.name as delivery_boy_name',
            'users.balance as user_balance',
            'sellers.balance as seller_balance',
            'delivery_boys.balance as delivery_boy_balance'
        )
            ->leftJoin('users', function ($join) {
                $join->where('withdrawal_requests.type', '=', WithdrawalRequest::$typeUser)
                    ->on('withdrawal_requests.type_id', '=', 'users.id');
            })
            ->leftJoin('sellers', function ($join) {
                $join->where('withdrawal_requests.type', '=', WithdrawalRequest::$typeSeller)
                    ->on('withdrawal_requests.type_id', '=', 'sellers.id');
            })
            ->leftJoin('delivery_boys', function ($join) {
                $join->where('withdrawal_requests.type', '=', WithdrawalRequest::$typeDeliveryBoy)
                    ->on('withdrawal_requests.type_id', '=', 'delivery_boys.id');
            })
            ->when(request()->header('X-Module-Id'), function ($q, $moduleId) {
                $q->where(function ($sub) use ($moduleId) {
                    $sub->where('withdrawal_requests.type', '!=', WithdrawalRequest::$typeSeller)
                        ->orWhere('sellers.module_id', $moduleId);
                });
            });

        // For partner panel
        if (auth()->user()->role_id == 3) {
            $type = WithdrawalRequest::$typeSeller;
            $type_id = auth()->user()->seller->id;
            $withdrawalRequestsQuery->where(['withdrawal_requests.type' => $type, 'withdrawal_requests.type_id' => $type_id]);
        } elseif (auth()->user()->role_id == 4) {
            $type = WithdrawalRequest::$typeDeliveryBoy;
            $type_id = auth()->user()->deliveryBoy->id;
            $withdrawalRequestsQuery->where(['withdrawal_requests.type' => $type, 'withdrawal_requests.type_id' => $type_id]);
        }

        // For admin panel
        if (isset($request->type) && $request->type != null) {
            $withdrawalRequestsQuery->where('withdrawal_requests.type', $request->type);
        }
        if (isset($request->status) && $request->status != null) {
            $withdrawalRequestsQuery->where('withdrawal_requests.status', $request->status);
        }

        if ($search) {
            $withdrawalRequestsQuery->where(function ($query) use ($search) {
                $query->where('users.name', 'like', '%' . $search . '%')
                    ->orWhere('sellers.name', 'like', '%' . $search . '%')
                    ->orWhere('delivery_boys.name', 'like', '%' . $search . '%')
                    ->orWhere('withdrawal_requests.id', 'like', '%' . $search . '%')
                    ->orWhere('withdrawal_requests.amount', 'like', '%' . $search . '%')
                    ->orWhere('withdrawal_requests.message', 'like', '%' . $search . '%')
                    ->orWhere('withdrawal_requests.remark', 'like', '%' . $search . '%')
                    ->orWhere('withdrawal_requests.created_at', 'like', '%' . $search . '%');
            });
        }

        $total = $withdrawalRequestsQuery->count();
        $withdrawalRequestsQuery->orderBy('withdrawal_requests.id', 'DESC');
        if (isset($request->limit)) {
            $withdrawalRequestsQuery->skip($offset)->take($limit);
        }
        $withdrawalRequests = $withdrawalRequestsQuery->get()->toArray();

        $data = array();
        $data['withdraw_requests'] = [];
        foreach ($withdrawalRequests as $key => $request) {
            $subData = array();
            $subData["id"] = $request["id"];
            $subData["type"] = $request["type"];

            if ($request["origional_type"] == WithdrawalRequest::$typeUser) {
                $subData["name"] = $request["user_name"];
                $subData["balance"] = $request["user_balance"];
            } elseif (strtolower($request["origional_type"]) == WithdrawalRequest::$typeSeller) {
                $subData["name"] = $request["seller_name"];
                $subData["balance"] = $request["seller_balance"];
            } elseif (strtolower($request["origional_type"]) == WithdrawalRequest::$typeDeliveryBoy) {
                $subData["name"] = $request["delivery_boy_name"];
                $subData["balance"] = $request["delivery_boy_balance"];
            }
            $subData["amount"] = $request["amount"];
            $subData["message"] = $request["message"];
            $subData["status"] = $request["status"];
            $subData["remark"] = $request["remark"];
            $subData["receipt_image"] = $request["receipt_image"];
            $subData["receipt_image_url"] = $request["receipt_image_url"];
            $subData["device_type"] = $request["device_type"];
            $subData["created_at"] = !empty($request["created_at"])
                ? CommonHelper::formatDateTime($request["created_at"])
                : ($request["created_at"] ?? '');

            $data['withdraw_requests'][] = $subData;
        }

        if (auth()->user()->role_id == 3) {
            $pending_amount = WithdrawalRequest::where('status', WithdrawalRequest::$statusPending)
                ->where('type', WithdrawalRequest::$typeSeller)
                ->where('type_id', $type_id)
                ->sum('amount');
            $data['balance'] = round(auth()->user()->seller->balance - $pending_amount, 2);
        } elseif (auth()->user()->role_id == 4) {
            $pending_amount = WithdrawalRequest::where('status', WithdrawalRequest::$statusPending)
                ->where('type', WithdrawalRequest::$typeDeliveryBoy)
                ->where('type_id', $type_id)
                ->sum('amount');
            $data['balance'] = round(auth()->user()->deliveryBoy->balance - $pending_amount, 2);
        }

        if (!empty($data)) {
            return CommonHelper::responseWithData($data, $total);
        } else {
            return CommonHelper::responseError('withdrawal_request_not_found');
        }
    }

    /**
     * Wallet balance available for withdrawal. Sellers (role 3) and delivery boys (role 4) get their own
     * balance; the admin panel passes type (seller / delivery_boy / user) and type_id.
     */
    public function getBalance(Request $request)
    {
        $user = auth()->user();

        if ($user->role_id == 3) {
            $type = WithdrawalRequest::$typeSeller;
            $type_id = $user->seller->id ?? null;
        } elseif ($user->role_id == 4) {
            $type = WithdrawalRequest::$typeDeliveryBoy;
            $type_id = $user->deliveryBoy->id ?? null;
        } else {
            $validator = Validator::make($request->all(), [
                'type' => 'required|in:' . implode(',', [WithdrawalRequest::$typeSeller, WithdrawalRequest::$typeDeliveryBoy, WithdrawalRequest::$typeUser]),
                'type_id' => 'required|integer',
            ]);
            if ($validator->fails()) {
                return CommonHelper::responseError($validator->errors()->first());
            }
            $type = $request->type;
            $type_id = (int) $request->type_id;
        }

        if ($type === WithdrawalRequest::$typeSeller) {
            $owner = Seller::find($type_id);
            $notFound = 'seller_not_found';
        } elseif ($type === WithdrawalRequest::$typeDeliveryBoy) {
            $owner = DeliveryBoy::find($type_id);
            $notFound = 'delivery_boy_not_found';
        } else {
            $owner = \App\Models\User::find($type_id);
            $notFound = 'user_not_found';
        }
        if (empty($owner)) {
            return CommonHelper::responseError($notFound);
        }

        $pending = WithdrawalRequest::where('type', $type)
            ->where('type_id', $type_id)
            ->where('status', WithdrawalRequest::$statusPending)
            ->sum('amount');

        return CommonHelper::responseSuccessWithData('success', [
            'type' => $type,
            'type_id' => $type_id,
            'balance' => round((float) $owner->balance, 2),
            'pending_withdrawal_amount' => round((float) $pending, 2),
        ]);
    }
}
