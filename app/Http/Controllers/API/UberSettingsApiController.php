<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\Setting;
use App\Services\Uber\UberDirectClient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/** Admin > Settings > Uber Direct. Secrets are write-only: the screen only learns whether one is saved. */
class UberSettingsApiController extends Controller
{
    private const TEXT = ['client_id', 'customer_id', 'country', 'dial_code'];
    private const SECRET = ['client_secret', 'webhook_secret'];

    private function denied()
    {
        return in_array((int) auth()->user()->role_id, [(int) Role::$roleSuperAdmin, (int) Role::$roleAdmin], true)
            || auth()->user()->can('manage_store_settings') ? null : CommonHelper::responseError('unauthorized_access_2');
    }

    public function index()
    {
        if ($deny = $this->denied()) {
            return $deny;
        }
        $data = ['mode' => UberDirectClient::mode(), 'webhook_url' => url('webhook/uber')];
        foreach (self::TEXT as $key) {
            $data[$key] = UberDirectClient::setting($key);
        }
        foreach (self::SECRET as $key) {
            $data[$key . '_saved'] = UberDirectClient::setting($key) !== '';
        }
        $data['robo_courier'] = filter_var(UberDirectClient::setting('robo_courier'), FILTER_VALIDATE_BOOLEAN);

        $data['checkout_charge'] = Setting::get_value('uber_checkout_charge') !== '0';

        return CommonHelper::responseWithData($data);
    }

    public function save(Request $request)
    {
        if ($deny = $this->denied()) {
            return $deny;
        }
        $validator = Validator::make($request->all(), [
            'mode' => 'required|in:disabled,admin',
            'client_id' => 'nullable|string|max:191',
            'client_secret' => 'nullable|string|max:191',
            'customer_id' => 'nullable|string|max:191',
            'webhook_secret' => 'nullable|string|max:191',
            'country' => 'required|string|size:2',
            'dial_code' => 'required|digits_between:1,4',
            'robo_courier' => 'required|boolean',
            'checkout_charge' => 'required|boolean',
        ]);
        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }

        $values = ['mode' => $request->mode, 'robo_courier' => $request->boolean('robo_courier') ? '1' : '0'];
        $values['checkout_charge'] = $request->boolean('checkout_charge') ? '1' : '0';
        foreach (self::TEXT as $key) {
            $values[$key] = trim((string) $request->input($key));
        }
        // A blank secret field means "keep the saved one".
        foreach (self::SECRET as $key) {
            if (trim((string) $request->input($key)) !== '') {
                $values[$key] = trim((string) $request->input($key));
            }
        }
        $values['country'] = strtoupper($values['country']);

        if ($values['mode'] !== 'disabled') {
            foreach (['client_id', 'customer_id', 'client_secret'] as $key) {
                if (($values[$key] ?? UberDirectClient::setting($key)) === '') {
                    return CommonHelper::responseError('Enter the Client ID, Client secret and Customer ID before turning Uber Direct on.');
                }
            }
        }
        foreach ($values as $key => $value) {
            Setting::updateOrCreate(['variable' => 'uber_' . $key], ['value' => $value]);
        }

        return CommonHelper::responseSuccess('settings_saved_successfully');
    }
}
