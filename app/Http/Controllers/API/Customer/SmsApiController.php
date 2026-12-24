<?php

namespace App\Http\Controllers\API\Customer;

use App\Http\Controllers\Controller;
use Carbon\Carbon;
use App\Models\SmsVerification;
use App\Models\User;
use App\Models\Setting;
use Illuminate\Http\Request;
use App\Helpers\TwilioHelper;
use App\Helpers\CommonHelper;
use App\Services\OneTimeCode;
use Illuminate\Support\Facades\Validator;
class SmsApiController extends Controller
    {
     
    public function store(Request $request)
    {
        $otp = OneTimeCode::generate(); //generate random code
        // Only a real international number ("+" and 7-15 digits) is texted; a free-form string would let the
        // endpoint be used to text anything anywhere.
        $request->validate([
            'phone' => ['required', 'string', 'regex:/^\+[1-9][0-9]{6,14}$/'],
        ]);
        // Optional country allow-list (setting `sms_allowed_country_dial_codes`, e.g. "91,44,1"): empty = every country.
        $allowed = array_filter(array_map('trim', explode(',', (string) Setting::get_value('sms_allowed_country_dial_codes'))));
        if ($allowed) {
            $digits = substr((string) $request->input('phone'), 1);
            $ok = false;
            foreach ($allowed as $dial) {
                if ($dial !== '' && str_starts_with($digits, ltrim($dial, '+'))) {
                    $ok = true;
                    break;
                }
            }
            if (!$ok) {
                return CommonHelper::responseError('sms_not_available_for_this_country');
            }
        }
        // EM-112: every counter is incremented first (hit() is atomic) and then compared, so parallel requests cannot
        // slip past a "check, then write" gap. Per destination: 3 codes in 10 minutes and 10 a day, so one number cannot
        // be flooded from many addresses. A refused request does not use up the site-wide cap below.
        $limiter = \Illuminate\Support\Facades\RateLimiter::class;
        $destKey = 'send_sms:' . sha1((string) $request->input('phone'));
        $dayKey = $destKey . ':day';
        $destTries = $limiter::hit($destKey, 600);
        $dayTries = $limiter::hit($dayKey, 86400);
        if ($destTries > 3 || $dayTries > 10) {
            return CommonHelper::responseError('too_many_attempts_try_again_later');
        }
        // One cap for the whole site as well (setting `sms_global_hourly_limit`, default 500 an hour), so many numbers
        // from many addresses cannot run up the SMS bill. It counts only codes that were allowed to go out.
        $globalLimit = (int) (Setting::get_value('sms_global_hourly_limit') ?: 500);
        if ($limiter::hit('send_sms:global', 3600) > $globalLimit) {
            return CommonHelper::responseError('too_many_attempts_try_again_later');
        }
        $appName = Setting::where('variable', 'app_name')->value('value');

        $phone = $request->input('phone');
        $values = ['[OTP]' => (string) $otp, '[Store Name]' => (string) $appName];
        $message = \App\Helpers\SmsHelper::render('customer_otp', $values) ?: "$otp is your verification code from $appName";
        $success = \App\Helpers\SmsHelper::send((string) $phone, $message, ['type' => 'customer_otp', 'values' => $values]);
       
        if($success == true){
            // Set OTP expiration time, for example, 10 minutes
            $expiresAt = Carbon::now()->addMinutes(10);

            // Store the OTP in the database
           SmsVerification::insert([
                'phone' => $phone,
                'otp' => OneTimeCode::hashCode($otp), // never stored in plain text
                'status' => 'pending',
                'expires_at' => $expiresAt,
                'created_at' => Carbon::now(),
                'updated_at' => Carbon::now(),
            ]);
            return CommonHelper::responseSuccess('otp_sent_successfully');
        }
        return CommonHelper::responseError('sms_gateway_error');
    
    }
    public function verifyContact(Request $request)
    {
        $validator = Validator::make($request->all(),[
            'phone' => 'required|numeric',
            'otp' => 'required|string',
            'country_code' => 'required|string',
            'purpose' => 'required|in:sign_in,forgot_password', // EM-46: required, the proof is always bound to its step
        ]);
        
        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }
    
        $phone = $request->input('country_code').$request->input('phone');
        $otp = $request->input('otp');
    
        // Latest code for this exact country code + number: pending, unexpired, five wrong tries lock the number.
        if (OneTimeCode::consumeSms($phone, $otp)) {
            // The number is proven: register / forgot_password (and login) on Twilio sites accept this for 15 minutes, once.
            OneTimeCode::markPhoneVerified($phone, $request->input('purpose'));
            // Match the user on country code AND number: an OTP for +44 123 must not log in the +91 123 user.
            $countryCode = app(CustomerAuthController::class)->normalizeCountryCode($request->input('country_code'));
            $phone = $request->input('phone');
            $user = User::whereMobile($phone)->where('country_code', $countryCode)->where('type', 'phone')
                ->where('status', '!=', User::$deactive)->first();
            if ($user) {
                $accessToken = $user->createToken('authToken')->accessToken;
                $res = ['user' => $user, 'access_token' => $accessToken];
                return CommonHelper::responseSuccessWithData('otp_is_valid_user_found', $res);
            } else {
                return CommonHelper::responseSuccess("otp_valid_but_user_not_found");
            }
        } else {
            return CommonHelper::responseError(OneTimeCode::smsLocked($phone) ? 'too_many_attempts_try_again_later' : 'invalid_or_expired_otp');
        }
    }
   
}
