<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Helpers\SmsHelper;
use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Support\StoredSecret;
use Illuminate\Http\Request;

/**
 * Settings > SMS Settings: one gateway active at a time (Twilio, MSG91, Fast2SMS or 2Factor), each with its own
 * credentials. `sms_gateway` holds the active gateway ('' = SMS off). The older Twilio switches (`twilio_method`,
 * `sms_method_settings`) are kept in step for apps and code that still read them.
 */
class SmsSettingsApiController extends Controller
{
    /** Gateway => label, fields (field => [label, secret?]), whether every SMS type needs a DLT template id. */
    public const GATEWAYS = [
        'twilio' => ['label' => 'Twilio', 'dlt' => false, 'url' => 'https://console.twilio.com', 'fields' => [
            'twilio_sid' => ['Account SID', false], 'twilio_auth_token' => ['Auth token', true], 'twilio_phone_number' => ['Phone number (sender)', false]]],
        'msg91' => ['label' => 'MSG91', 'dlt' => true, 'url' => 'https://control.msg91.com', 'fields' => [
            'msg91_auth_key' => ['Auth key', true], 'msg91_sender_id' => ['Sender ID (DLT)', false]]],
        'fast2sms' => ['label' => 'Fast2SMS', 'dlt' => false, 'url' => 'https://www.fast2sms.com/dashboard', 'fields' => [
            'fast2sms_api_key' => ['API key', true], 'fast2sms_sender_id' => ['Sender ID (DLT)', false]]],
        'twofactor' => ['label' => '2Factor', 'dlt' => true, 'url' => 'https://2factor.in', 'fields' => [
            'twofactor_api_key' => ['API key', true], 'twofactor_sender_id' => ['Sender ID (DLT)', false]]],
    ];

    /** Fields that must be filled for a gateway to be switched on (sender ids are optional on some accounts). */
    private const REQUIRED = [
        'twilio' => ['twilio_sid', 'twilio_auth_token', 'twilio_phone_number'],
        'msg91' => ['msg91_auth_key'],
        'fast2sms' => ['fast2sms_api_key'],
        'twofactor' => ['twofactor_api_key', 'twofactor_sender_id'],
    ];

    private static function fields(): array
    {
        $out = [];
        foreach (self::GATEWAYS as $g) {
            $out = array_merge($out, array_keys($g['fields']));
        }
        return $out;
    }

    private static function secrets(): array
    {
        $out = [];
        foreach (self::GATEWAYS as $g) {
            foreach ($g['fields'] as $field => [, $secret]) {
                if ($secret) {
                    $out[] = $field;
                }
            }
        }
        return $out;
    }

    public function index()
    {
        $data = array_fill_keys(self::fields(), '');
        foreach (Setting::whereIn('variable', self::fields())->get() as $item) {
            $data[$item->variable] = $item->value;
        }
        $data = StoredSecret::hide($data, self::secrets());
        $data['sms_gateway'] = SmsHelper::activeGateway();
        $data['gateways'] = collect(self::GATEWAYS)->map(fn ($g, $key) => [
            'key' => $key, 'label' => $g['label'], 'needs_template_ids' => $g['dlt'], 'console_url' => $g['url'],
            'fields' => collect($g['fields'])->map(fn ($f, $name) => ['name' => $name, 'label' => $f[0], 'secret' => $f[1],
                'required' => in_array($name, self::REQUIRED[$key], true)])->values(),
        ])->values();
        return CommonHelper::responseWithData($data);
    }

    public function save(Request $request)
    {
        $gateway = strtolower(trim((string) $request->input('sms_gateway', '')));
        if ($gateway !== '' && !array_key_exists($gateway, self::GATEWAYS)) {
            return CommonHelper::responseError('invalid_sms_gateway');
        }

        if ($gateway !== '') {
            foreach (self::REQUIRED[$gateway] as $field) {
                $isSecret = self::GATEWAYS[$gateway]['fields'][$field][1];
                $value = $isSecret ? StoredSecret::current($field, $request->input($field)) : trim((string) $request->input($field));
                if ($value === '') {
                    return CommonHelper::responseError(self::GATEWAYS[$gateway]['fields'][$field][0] . ' is required to turn on ' . self::GATEWAYS[$gateway]['label'] . '.');
                }
            }
        } else {
            // Customers' phone-login codes go through the SMS gateway when Firebase OTP is off: keep one gateway on.
            $get = fn ($k) => (string) Setting::get_value($k) === '1';
            if ($get('phone_login') && $get('custom_sms_gateway_otp_based') && !$get('firebase_authentication')) {
                return CommonHelper::responseError('phone_login_sends_otp_through_the_sms_gateway_turn_on_firebase_otp_in_login_sett');
            }
        }

        $values = [
            'sms_gateway' => $gateway,
            'sms_method_settings' => $gateway !== '' ? '1' : '0',
            'twilio_method' => $gateway === 'twilio' ? '1' : '0',
        ];
        $secrets = self::secrets();
        foreach (self::fields() as $field) {
            if (!$request->has($field)) {
                continue;
            }
            if (in_array($field, $secrets, true)) {
                $submitted = StoredSecret::submitted($request->input($field));
                if ($submitted !== null) {
                    $values[$field] = $submitted;
                }
                continue;
            }
            $values[$field] = trim((string) $request->input($field));
        }
        foreach ($values as $variable => $value) {
            $setting = Setting::firstOrNew(['variable' => $variable]);
            $setting->value = $value;
            $setting->save();
        }

        return CommonHelper::responseSuccess('sms_settings_saved_successfully');
    }
}
