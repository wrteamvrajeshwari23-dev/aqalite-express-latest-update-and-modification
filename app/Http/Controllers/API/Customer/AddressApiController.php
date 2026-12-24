<?php

namespace App\Http\Controllers\API\Customer;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Models\UserAddress;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class AddressApiController extends Controller
{
    public function getAddress(Request $request){

        $offset = $request->get('offset', 0);
        $limit = min(max((int) $request->get('limit', 10), 1), 1000); // clamped: a caller cannot ask for every row
        $addresses = UserAddress::where('user_id',auth()->user()->id);

        if(isset($request->is_default) && $request->is_default == 1 ){
            $address = $addresses->where("is_default", 1)->get();

            if (count($address) > 0) {
                return CommonHelper::responseWithData($address);
            }else{
                $addresses = UserAddress::where('user_id',auth()->user()->id)->get();
                if (count($addresses) > 0) {
                    $address[0] = $addresses[0];
                    return CommonHelper::responseWithData($address);
                }
                return CommonHelper::responseError('address_not_found');
            }
        }
        $total = $addresses->count();
        $addresses = $addresses->orderBy("is_default","DESC")->offset($offset)->limit($limit)->get();
        if(count($addresses)>0){
            return CommonHelper::responseWithData($addresses,$total);
        }else{
            return CommonHelper::responseError('address_not_found');
        }
    }

    public function save(Request $request){
        $input = $request->all();
        $validator = Validator::make($request->all(),[
            'name' => 'required|string|max:100',
            'mobile' => 'required|string|max:20',
            'type' => 'required|string|max:50',
            'house_no' => 'nullable|string|max:255',
            'address' => 'required|string|max:500',
            'latitude' => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
            'pincode' => 'required|string|max:20',
            'city' => 'required|string|max:100',
            'state' => 'required|string|max:100',
            'country' => 'required|string|max:100',
        ]);

        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }

        $city = CommonHelper::getDeliverableCity($request->latitude, $request->longitude);
        
        $user_id = auth()->user()->id;
        $count = UserAddress::where('user_id',$user_id)->count();
        if($count == 0){
            $input['is_default'] = 1;
        }

        if(isset($request->is_default) && $request->is_default == 1 && $count > 0){
            UserAddress::where('user_id', '=', $user_id)->update(['is_default' => 0]);
        }

        unset($input['id']); // a new address gets its own id (a sent one could overwrite another row's key)
        $input['user_id'] = $user_id;
        $input['city_id'] = $city->id ?? 0;
        $address = UserAddress::create($input);

        $address->is_default = ($address->is_default == "0")?0:1; // this for type casting
        return CommonHelper::responseWithData($address);
    }

    public function update(Request $request){

        $input = $request->all();
        $validator = Validator::make($request->all(),[
            'id' => 'required|integer',
            'name' => 'required|string|max:100',
            'mobile' => 'required|string|max:20',
            'type' => 'required|string|max:50',
            'house_no' => 'nullable|string|max:255',
            'address' => 'required|string|max:500',
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
            'pincode' => 'required|string|max:20',
            'city' => 'required|string|max:100',
            'state' => 'required|string|max:100',
            'country' => 'required|string|max:100',
        ]);

        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }

        // No coordinates sent: the stored city stays (it was set to 0 before).
        $hasCoordinates = $request->filled('latitude') && $request->filled('longitude');
        $city = $hasCoordinates ? CommonHelper::getDeliverableCity($request->latitude, $request->longitude) : null;

        // Only the customer's own address; the owner cannot be changed through the request. Looked up first: the other
        // addresses lose their default only when this one really is the caller's.
        $address = UserAddress::where('id',$request->id)->where('user_id', auth()->user()->id)->first();
        if(!$address){
            return CommonHelper::responseError('address_not_found');
        }

        if(isset($request->is_default) && $request->is_default == 1 ){
            $user_id = auth()->user()->id;
            UserAddress::where('user_id', '=', $user_id)->update(['is_default' => 0]);
        }

        unset($input['user_id'], $input['id'], $input['city_id']); // the city comes from the coordinates, never from the request
        if ($hasCoordinates) {
            $input['city_id'] = $city->id ?? 0;
        }
        $address->update($input);

        $address->is_default = ($address->is_default == "0")?0:1; // this for type casting
        return CommonHelper::responseWithData($address);
    }

    public function delete(Request $reequest){
        $id = $reequest->id;
        $address = UserAddress::where('id', $id)->where('user_id', auth()->user()->id)->first();
        if(!$address){
            return CommonHelper::responseError('address_not_found');
        }
        $address->delete();
        return CommonHelper::responseSuccess('address_deleted_successfully');
    }
}
