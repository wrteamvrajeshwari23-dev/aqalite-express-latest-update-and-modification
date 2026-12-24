<?php

namespace App\Http\Controllers\API\Customer;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\WithdrawalRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class WithdrawalApiController extends Controller
{
    public function getRequest(Request $request){
        $validator = Validator::make($request->all(),[
            'type' => 'required|string|max:50',
            'type_id' => 'required',
        ]);

        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }

        $offset = $request->get('offset', 0);
        $limit = min(max((int) $request->get('limit', 10), 1), 1000); // clamped: a caller cannot ask for every row
        // Customer API: always the signed-in customer's own requests, whatever the client sends.
        $type = 'user';
        $type_id = auth()->id();

        $total = WithdrawalRequest::select(DB::raw('COUNT(withdrawal_requests.id) AS total'))->where('type',$type)->where('type_id',$type_id)->first();
        $withdrawalRequests = WithdrawalRequest::select('withdrawal_requests.*','users.name as user_name','sellers.name as seller_name','delivery_boys.name as delivery_boy_name',
            'users.balance as user_balance','sellers.balance as seller_balance','delivery_boys.balance as delivery_boy_balance')
            ->leftJoin('users', function($join){
                $join->where('withdrawal_requests.type', '=', 'user')
                    ->on('withdrawal_requests.type_id', '=', 'users.id');
            })
            ->leftJoin('sellers', function($join){
                $join->where('withdrawal_requests.type', '=', 'seller')
                    ->on('withdrawal_requests.type_id', '=', 'sellers.id');
            })
            ->leftJoin('delivery_boys', function($join){
                $join->where('withdrawal_requests.type', '=', 'delivery_boy')
                    ->on('withdrawal_requests.type_id', '=', 'delivery_boys.id');
            })
            ->where('type',$type)
            ->where('type_id',$type_id)
            ->offset($offset)
            ->limit($limit)
            ->orderBy('withdrawal_requests.id','DESC')
            ->get()->toArray();
        $data = array();
        foreach ($withdrawalRequests as $key =>$request){
            $subData = array();
            $subData["id"] = $request["id"];
            $subData["type"] = $request["type"];
            if($request["type"] == "user"){
                $subData["name"] = $request["user_name"];
                $subData["balance"] = $request["user_balance"];
            }elseif ($request["type"] == "seller"){
                $subData["name"] = $request["seller_name"];
                $subData["balance"] = $request["seller_balance"];
            }else{
                $subData["name"] = $request["delivery_boy_name"];
                $subData["balance"] = $request["delivery_boy_balance"];
            }
            $subData["amount"] = $request["amount"];
            $subData["message"] = $request["message"];
            $subData["status"] = $request["status"];
            $data[] = $subData;
        }
        if($data){
            return CommonHelper::responseWithData($data,$total->total);
        }else{
            return CommonHelper::responseError('no_data_found');
        }
    }

    public function save(Request $request){
        $validator = Validator::make($request->all(),[
            'type' => 'required|string|max:50',
            'type_id' => 'required',
            'amount' => 'required|numeric|gt:0|max:99999999.99', // also bounded by the wallet balance below
        ]);
        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }
        // The request is always opened for the signed-in customer, never for a client-chosen id. The customer row is locked
        // while the pending total is read and the request inserted: two calls at once cannot both pass the balance check.
        $error = \Illuminate\Support\Facades\DB::transaction(function () use ($request) {
            $user = User::where('id', auth()->id())->lockForUpdate()->first();
            if (!$user) {
                return 'user_not_found';
            }
            if ($user->balance == 0) {
                return 'your_wallet_balance_is_0';
            } elseif ($user->balance < $request->amount) {
                return 'your_wallet_balance_is' . $user->balance;
            }
            // Requests still waiting count against the balance, so one balance cannot back several requests.
            $pendingTotal = (float) WithdrawalRequest::where('type', 'user')->where('type_id', $user->id)
                ->where('status', WithdrawalRequest::$statusPending)->sum('amount');
            if (round((float) $user->balance, 2) < round($pendingTotal + (float) $request->amount, 2)) {
                return 'the_amount_is_greater_than_your_balance';
            }
            $withdrawalRequest = new WithdrawalRequest();
            $withdrawalRequest->type = 'user';
            $withdrawalRequest->amount = $request->amount;
            $withdrawalRequest->type_id = $user->id;
            $withdrawalRequest->message = $request->message;
            $withdrawalRequest->save();
            return null;
        });
        if ($error) {
            return CommonHelper::responseError($error);
        }
        return CommonHelper::responseSuccess('withdrawal_request_saved_successfully');
    }


}
