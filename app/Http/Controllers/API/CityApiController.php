<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Services\LanguageService;
use App\Models\City;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class CityApiController extends Controller
{

    protected $languageService;

    public function __construct(LanguageService $languageService)
    {
        $this->languageService = $languageService;
    }

    public function getCities(Request $request)
    {

        $query = City::with('translations')->orderBy('id', 'desc');
        $limit = min(max((int) $request->get('limit', 5), 1), 1000); // clamped: a caller cannot ask for every row
        $offset = $request->get('offset', 0);

        if ($request->has('search')) {
            $searchTerm = $request->input('search');
            $query->where(function ($query) use ($searchTerm) {
                $query->where('name', 'like', '%' . $searchTerm . '%')
                    ->orWhere('zone', 'like', '%' . $searchTerm . '%')
                    ->orWhere('state', 'like', '%' . $searchTerm . '%')
                    ->orWhere('formatted_address', 'like', '%' . $searchTerm . '%')
                    ->orWhere('latitude', 'like', '%' . $searchTerm . '%')
                    ->orWhere('longitude', 'like', '%' . $searchTerm . '%')
                    ->orWhere('max_deliverable_distance', 'like', '%' . $searchTerm . '%');
            });
        }

        $total = $query->count();

        if ($request->limit) {
            $limit = (int) $request->input('limit') > 0 ? min((int) $request->input('limit'), 1000) : null; // a given value is clamped; none = the whole list
            $offset = $request->get('offset', 0);
            $cities = $query->skip($offset)->take($limit)->get();
        } else {
            $cities = $query->get();
        }

        return CommonHelper::responseWithData([
            "total" => $total,
            "cities" => $cities
        ]);
    }

    public function save(Request $request)
    {
        // A zone Super Admin works inside its zones; new zones are added by the main Super Admin.
        if (\App\Support\AdminZones::isZoneAdmin()) {
            return CommonHelper::responseError(__('only_main_super_admin_adds_zones') !== 'only_main_super_admin_adds_zones'
                ? __('only_main_super_admin_adds_zones') : 'Only the main Super Admin can add new zones.');
        }
        $defaultLanguage = $this->languageService->getDefaultLanguage();
        $isDefaultLanguage = ($request->language_id == $defaultLanguage->id);

        if ($request->has('id') && $request->id != '') {

            $city = City::find($request->id);

            if (!$city) {
                return CommonHelper::responseError('city_not_found');
            }
        } else {

            if (!$isDefaultLanguage) {
                return CommonHelper::responseError('please_create_city_in_default_language_first');
            }

            $validator = Validator::make($request->all(), [
                'name' => 'required|string|max:255',
                'latitude' => 'required',
                'longitude' => 'required',
                'formatted_address' => 'required',
                'zone' => 'required',
            ]);

            if ($validator->fails()) {
                return CommonHelper::responseError($validator->errors()->first());
            }

            $city = new City();
        }

        // UPDATE BASE TABLE ONLY FOR DEFAULT LANGUAGE
        if ($isDefaultLanguage) {

            // Validate required fields for default language
            $validator = Validator::make($request->all(), [
                'min_amount_for_free_delivery' => 'required',
                'delivery_charge_method' => 'required|in:fixed_charge,per_km_charge,range_wise_charges,courier_charges',
            ]);

            if ($validator->fails()) {
                return CommonHelper::responseError($validator->errors()->first());
            }


            // Courier charges: the Fixed charge is the fallback (Shiprocket off, add-on off or removed, no rate), so it
            // must be set: an empty one is saved as 0 and the fallback would make delivery free.
            if ($request->delivery_charge_method === 'courier_charges' && (!is_numeric($request->fixed_charge) || (float) $request->fixed_charge <= 0)) {
                return CommonHelper::responseError(__('fixed_charge_required_for_courier_charges'));
            }

            $city->name = $request->name;
            $city->latitude = $request->latitude;
            $city->longitude = $request->longitude;
            $city->state = $request->state;
            $city->formatted_address = $request->formatted_address;
            $city->time_to_travel = $request->time_to_travel ?? 0; // no longer asked for in the form
            $city->min_amount_for_free_delivery = $request->min_amount_for_free_delivery;
            $city->max_deliverable_distance = $request->max_deliverable_distance ?? 0;
            $city->delivery_charge_method = $request->delivery_charge_method;
            $city->fixed_charge = $request->fixed_charge ?? 0;
            $city->per_km_charge = $request->per_km_charge ?? 0;
            $city->range_wise_charges = $request->range_wise_charges;
            $city->boundary_points = $request->boundary_points;
            $city->geolocation_type = $request->geolocation_type;
            $city->radius = $request->radius;
            $city->zone = $request->zone;

            $city->save();
        }

        // SAVE TRANSLATION
        $city->saveTranslation($request->language_id, [
            'zone' => $request->zone
        ]);

        return CommonHelper::responseWithData([
            'id' => $city->id,
            'message' => __('city_saved_successfully')
        ]);
    }

    public function edit($id)
    {
        $city = City::with('translations')->find($id);

        if (!$city) {
            return CommonHelper::responseError('city_not_found');
        }

        return CommonHelper::responseWithData($city);
    }

    public function update(Request $request)
    {
        $defaultLanguage = app(\App\Services\LanguageService::class)->getDefaultLanguage();
        $isDefaultLanguage = ($request->language_id == $defaultLanguage->id);

        $validator = Validator::make($request->all(), [
            'id' => 'required|exists:cities,id',
            'language_id' => 'required|exists:languages,id',
            'zone' => 'required',
            'delivery_charge_method' => 'required|in:fixed_charge,per_km_charge,range_wise_charges,courier_charges',
        ]);

        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }

        $city = City::find($request->id);

        if (!$city) {
            return CommonHelper::responseError('city_not_found');
        }

        if ($isDefaultLanguage) {


            // Courier charges: the Fixed charge is the fallback (Shiprocket off, add-on off or removed, no rate), so it
            // must be set: an empty one is saved as 0 and the fallback would make delivery free.
            if ($request->delivery_charge_method === 'courier_charges' && (!is_numeric($request->fixed_charge) || (float) $request->fixed_charge <= 0)) {
                return CommonHelper::responseError(__('fixed_charge_required_for_courier_charges'));
            }

            $city->latitude = $request->latitude;
            $city->longitude = $request->longitude;
            $city->name = $request->name;
            $city->state = $request->state;
            $city->formatted_address = $request->formatted_address;
            // No longer in the form: keep the saved value.
            $city->time_to_travel = $request->filled('time_to_travel') ? $request->time_to_travel : $city->time_to_travel;
            $city->delivery_charge_method = $request->delivery_charge_method;
            $city->fixed_charge = $request->fixed_charge ?? 0;
            $city->per_km_charge = $request->per_km_charge ?? 0;
            $city->range_wise_charges = $request->range_wise_charges;
            $city->geolocation_type = $request->geolocation_type;
            $city->radius = $request->radius;
            $city->boundary_points = $request->boundary_points;
            $city->zone = $request->zone;

            $city->save();
        }

        $city->saveTranslation($request->language_id, [
            'zone' => $request->zone
        ]);

        return CommonHelper::responseSuccess('city_updated_successfully');
    }

    public function delete(Request $request)
    {
        if (isset($request->id)) {
            $role = City::find($request->id);
            if ($role) {
                // A city still used by sellers, riders, addresses or orders is not deleted: they would point at nothing.
                $cityId = (int) $role->id;
                $inUse = false;
                foreach ([['delivery_boys', 'city_id'], ['delivery_boy_cities', 'city_id'], ['user_addresses', 'city_id'], ['orders', 'city_id']] as [$table, $column]) {
                    try {
                        if (\Illuminate\Support\Facades\Schema::hasColumn($table, $column) && \Illuminate\Support\Facades\DB::table($table)->where($column, $cityId)->exists()) {
                            $inUse = true;
                            break;
                        }
                    } catch (\Throwable $e) {
                        // a table that cannot be read does not block the check of the others
                    }
                }
                try {
                    // sellers.city_id is a comma-separated list
                    $inUse = $inUse || \Illuminate\Support\Facades\DB::table('sellers')->whereRaw('FIND_IN_SET(?, city_id)', [$cityId])->exists();
                } catch (\Throwable $e) {
                }
                if ($inUse) {
                    return CommonHelper::responseError('city_is_in_use_and_cannot_be_deleted');
                }
                $role->delete();
                return CommonHelper::responseSuccess('city_deleted_successfully');
            } else {
                return CommonHelper::responseSuccess('city_already_deleted');
            }
        }
    }
}
