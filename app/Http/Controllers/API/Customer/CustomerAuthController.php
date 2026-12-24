<?php

namespace App\Http\Controllers\API\Customer;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Models\Cart;
use App\Services\OneTimeCode;
use App\Models\MailSetting;
use App\Models\Setting;
use App\Models\UserToken;
use App\Models\SubscriptionPlan;
use App\Models\UserSubscription;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Auth;
use App\Models\User;
use App\Models\CustomField;
use App\Models\OrderStatusList;
use Illuminate\Support\Facades\Response;
use Illuminate\Validation\Rule;

class CustomerAuthController extends Controller
{

    /**
     * Decode custom_field_values (JSON string or array keyed by custom_field_id) coming from the
     * customer app register/edit-profile forms, store any uploaded files for 'file' type custom
     * fields (same time()_id.ext + Storage::putFileAs pattern used for the profile photo in this
     * controller), and return a plain array ready to be stored as JSON.
     */
    private function normalizeCustomFieldValues(Request $request, $existing = [])
    {
        $values = $request->input('custom_field_values');
        if (is_string($values)) {
            $decoded = json_decode($values, true);
            $values = json_last_error() === JSON_ERROR_NONE && is_array($decoded) ? $decoded : [];
        }
        if (!is_array($values)) {
            $values = is_array($existing) ? $existing : [];
        }

        $fileFields = \App\Models\CustomField::where('module', 'customer')->where('type', 'file')->get();
        foreach ($fileFields as $field) {
            // EM-114: a file field holds only what is already stored or a new upload. A path string typed into the
            // request is dropped (it could name another stored file, which a later replace / delete would remove).
            if (is_array($existing) && array_key_exists($field->id, $existing)) {
                $values[$field->id] = $existing[$field->id];
            } else {
                unset($values[$field->id]);
            }
            if ($request->hasFile('custom_field_file_' . $field->id)) {
                \App\Helpers\SafeUpload::checkDocument($request->file('custom_field_file_' . $field->id)); // picture or PDF, 5 MB, by content (same as product fields)
                // Customer documents: private storage, random name.
                $values[$field->id] = \App\Helpers\MediaStorage::putPrivate('customers/custom_fields', $request->file('custom_field_file_' . $field->id));
            }
        }

        return $values;
    }

    public function normalizeCountryCode($code): string
    {
        $default = Setting::where('variable', 'country_code')->value('value') ?? '+91';
        // Ensure default itself is normalized
        if ($default && !str_starts_with($default, '+')) {
            $default = '+' . ltrim(preg_replace('/\D/', '', $default), '0');
        }

        if (!$code) {
            return $default;
        }

        $digits = preg_replace('/\D/', '', (string) $code);

        if (!$digits) {
            return $default;
        }

        return '+' . ltrim($digits, '0');
    }

    private const ACCOUNT_GUESS_LIMIT = 50;
    private const ACCOUNT_HOURLY_LIMIT = 150;

    /** Same spelling for the same address or number: lower case, and full-width / Arabic-Indic digits folded to 0-9. */
    private function attemptTarget(string $target): string
    {
        $digits = [];
        foreach (['０１２３４５６７８９', '٠١٢٣٤٥٦٧٨٩', '۰۱۲۳۴۵۶۷۸۹'] as $set) {
            foreach (preg_split('//u', $set, -1, PREG_SPLIT_NO_EMPTY) as $i => $ch) {
                $digits[$ch] = (string) $i;
            }
        }
        return strtolower(trim(strtr($target, $digits)));
    }

    /**
     * Limits wrong codes per client (5 / 15 min) and per account. Both counters rise BEFORE the code is compared, so
     * parallel guesses from many addresses all count. A right code clears them (clearCodeAttempts), so the owner's
     * own tries never add up. A client that is already over its limit spends none of the account's budget.
     *
     * Strangers must not lock the owner out, yet guesses must stay bounded: when the account has seen
     * ACCOUNT_GUESS_LIMIT wrong-or-unproven guesses, the code is thrown away and the account budget starts again.
     * The owner asks for a new code; whoever was guessing starts over against a different code.
     */
    private function codeAttemptsBlocked(Request $request, string $scope, string $target): bool
    {
        $target = $this->attemptTarget($target);
        $perClient = 'code:' . $scope . ':' . sha1($target . '|' . $request->ip());
        $perTarget = 'code:' . $scope . ':' . sha1($target);
        $limiter = \Illuminate\Support\Facades\RateLimiter::class;
        $perHour = 'codehour:' . $scope . ':' . sha1($target);
        // Each counter is raised first and the new value compared (hit() is one atomic cache increment). Reading the
        // count and writing it afterwards let parallel guesses all pass the check before any of them was counted.
        // A client that is already over its limit returns first and spends none of the account's budget.
        if ($limiter::hit($perClient, 900) > 5) {
            return true;
        }
        // Account-level cap that does not depend on which code was issued: however many new codes are asked for,
        // one account gets ACCOUNT_HOURLY_LIMIT guesses an hour. At the cap the code is thrown away and the
        // account refuses codes until the hour is over.
        if ($limiter::hit($perHour, 3600) > self::ACCOUNT_HOURLY_LIMIT) {
            try {
                $this->invalidateCode($scope, $target);
            } catch (\Throwable $e) {
                Log::error('Could not invalidate a code after the hourly cap: ' . $e->getMessage());
            }
            return true;
        }
        if ($limiter::hit($perTarget, 900) > self::ACCOUNT_GUESS_LIMIT) {
            $limiter::clear($perTarget);
            try {
                $this->invalidateCode($scope, $target);
            } catch (\Throwable $e) {
                Log::error('Could not invalidate a code after repeated wrong guesses: ' . $e->getMessage());
            }
            return true;
        }
        return false;
    }

    /** Throw away the pending code of this account / number so it cannot be guessed any further. */
    private function invalidateCode(string $scope, string $target): void
    {
        if (in_array($scope, ['verify_email', 'forgot_email'], true) && str_starts_with($target, 'user:')) {
            User::where('id', (int) substr($target, 5))
                ->update(['email_verification_code' => null, 'email_verification_sent_at' => null]);
        } elseif ($scope === 'phone_otp') {
            \App\Models\SmsVerification::where('phone', $target)->whereIn('status', ['pending', 'verified'])
                ->update(['status' => 'used']);
        }
    }

    private function clearCodeAttempts(Request $request, string $scope, string $target): void
    {
        $target = $this->attemptTarget($target);
        $limiter = \Illuminate\Support\Facades\RateLimiter::class;
        $limiter::clear('code:' . $scope . ':' . sha1($target . '|' . $request->ip()));
        $limiter::clear('code:' . $scope . ':' . sha1($target));
        $limiter::clear('codehour:' . $scope . ':' . sha1($target));
    }

    /**
     * The code to mail to an unverified or forgotten-password account. A code that is still live (10 minutes) is
     * sent again instead of being replaced, so a stranger asking for codes cannot overwrite the one the owner
     * holds, and a second request within a minute is refused. Returns [code, null], or [null, error key].
     */
    private function emailCodeToSend(User $user): array
    {
        $live = !empty($user->email_verification_code) && !$this->emailCodeExpired($user);
        if (!\Illuminate\Support\Facades\Cache::add('email_code_cooldown:' . $user->id, 1, 60)) {
            return [null, 'please_wait_a_minute_before_requesting_a_new_code'];
        }
        if ($live) {
            return [(string) $user->email_verification_code, null];
        }
        $user->email_verification_code = random_int(100000, 999999);
        $user->email_verification_sent_at = now();
        return [(string) $user->email_verification_code, null];
    }

    /** An email code is good for 10 minutes. */
    private function emailCodeExpired($user): bool
    {
        return empty($user->email_verification_sent_at)
            || \Carbon\Carbon::parse($user->email_verification_sent_at)->addMinutes(10)->lte(now());
    }

    /**
     * An email account that was never verified must not hold an address for ever. When the real owner proves the
     * address through Google or Apple, the stale unverified row (no orders) is removed so the proven login can take it.
     */
    private function releaseUnverifiedEmailHold(string $email): void
    {
        $stale = User::where('email', $email)->where('type', 'email')->where('is_verified', 0)->first();
        if ($stale && !\App\Models\Order::withoutGlobalScopes()->where('user_id', $stale->id)->exists()) {
            $stale->delete();
        }
    }

    /**
     * Server-side proof of who is signing in. Returns an error key, or null when the proof is good.
     *  - phone: a Twilio SMS code (latest, unexpired, one use) or a Firebase ID token for this exact number
     *  - google / apple: a Firebase ID token whose verified email and provider match
     * The app is never trusted to say "I already verified it".
     */
    /**
     * Admin setting "Require login proof" (Store Settings > Login). On by default: only an explicit "0" (the owner
     * switched it off, e.g. while the published apps do not send the proof yet) turns it off. A missing or blank
     * value used to mean off, so a fresh install let anyone who knew a phone number sign in as that customer.
     */
    private function loginProofRequired(): bool
    {
        return trim((string) Setting::get_value('require_login_proof')) !== '0';
    }

    private function identityProofError(Request $request, string $type, string $idValue, string $countryCode): ?string
    {
        // Grace period for published apps that send no proof yet: with "Require login proof" off, a request that
        // carries no proof at all goes through (the old behaviour). A proof that IS sent is always checked.
        if (!$this->loginProofRequired() && !$request->filled('otp') && !$request->filled('firebase_id_token')) {
            return null;
        }
        if ($type === 'phone') {
            $phoneKey = $countryCode . $idValue;
            if (in_array($request->input('otp_verify_method'), ['twilio', 'sms'], true)) { // 'twilio' = SMS-gateway code (any gateway)
                // verify_user already used the code and proved the number for 15 minutes, one later step.
                if (\App\Services\OneTimeCode::consumeVerifiedPhone($phoneKey, 'sign_in')) {
                    return null;
                }
                if ($this->codeAttemptsBlocked($request, 'phone_otp', $phoneKey)) {
                    return 'too_many_attempts_try_again_later';
                }
                $row = \App\Models\SmsVerification::where(function ($q) use ($phoneKey, $idValue) {
                        $q->where('phone', $phoneKey)->orWhere('phone', (string) $idValue);
                    })->latest('created_at')->first();
                if (!$row
                    || !in_array($row->status, ['pending', 'verified'], true)
                    || \Carbon\Carbon::parse($row->expires_at)->lte(now())
                    || !OneTimeCode::codeMatches($row->otp, $request->input('otp'))) {
                    return 'invalid_or_expired_otp';
                }
                $row->status = 'used';
                $row->save();
                $this->clearCodeAttempts($request, 'phone_otp', $phoneKey);
                return null;
            }
            return \App\Services\FirebaseIdTokenVerifier::provesPhone($request->input('firebase_id_token'), $phoneKey, 600)
                ? null : 'invalid_or_expired_otp';
        }
        if (in_array($type, ['google', 'apple'], true)) {
            $provider = $type === 'google' ? 'google.com' : 'apple.com';
            return \App\Services\FirebaseIdTokenVerifier::provesEmail($request->input('firebase_id_token'), $idValue, $provider)
                ? null : 'invalid_social_login_token';
        }
        return null;
    }

    /**
     * Password check of a login with a per-account failure counter (the route throttle is per client address only, so
     * guesses spread over many addresses were unlimited). 5 wrong passwords per client and account in 15 minutes, and 20
     * per account in an hour, block further tries (even a right password) until the window passes. A right password
     * clears this client's counter. Returns null when the password is right, else the error text.
     */
    private function passwordLoginError(Request $request, User $user): ?string
    {
        $limiter = \Illuminate\Support\Facades\RateLimiter::class;
        $perClient = 'pwd:' . sha1($user->id . '|' . $request->ip());
        $perAccount = 'pwdhour:' . $user->id;
        // EM-112: count first, then decide. hit() increments atomically, so parallel requests cannot all pass a
        // "check, then write" gap. The try is given back below when the password turns out right.
        $clientTries = $limiter::hit($perClient, 900);
        $accountTries = $limiter::hit($perAccount, 3600);
        if ($clientTries > 5 || $accountTries > 20) {
            return 'too_many_attempts_try_again_later';
        }
        if (empty($user->password) || !password_verify((string) $request->password, $user->password)) {
            return 'invalid_password';
        }
        $limiter::clear($perClient);
        $limiter::decrement($perAccount, 3600);
        return null;
    }

    /**
     * `message` is the readable, translated sentence to show the user; `error_code` is the old key ("invalid_password",
     * ...) for app code that matches on it (see CommonHelper::RAW_KEY_MESSAGES).
     */
    private function passwordErrorResponse(string $key)
    {
        return CommonHelper::responseError($key);
    }

    public function login(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'type'    => 'required|in:phone,google,apple,email',
            'id'      => 'required', // mobile for phone, email for google/apple/email
            'country_code' => 'required_if:type,phone|nullable|string',
            'phone_auth_type' => 'required_if:type,phone|in:phone_auth_otp,phone_auth_password',
            'password' => [
                'required_if:type,email',
            ],
        ], [
            'password.min' => 'invalid_password',
        ]);

        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }
        // OTP and social sign-in must be proven to the server before anything else happens.
        if (($request->type === 'phone' && $request->phone_auth_type === 'phone_auth_otp') || in_array($request->type, ['google', 'apple'], true)) {
            $proofError = $this->identityProofError($request, $request->type, (string) $request->id, $this->normalizeCountryCode($request->input('country_code')));
            if ($proofError) {
                return CommonHelper::responseError($proofError);
            }
        }
        if ($request->type == 'phone') {
            $loginCountryCode = $this->normalizeCountryCode($request->input('country_code'));
            // Find user by mobile+country_code regardless of registration type
            $user = User::whereMobile($request->id)
                ->where('country_code', $loginCountryCode)
                ->where('type', $request->type)
                ->where('status', 0)
                ->first();
            if ($user) {
                return CommonHelper::responseSuccess('user_deactivated');
            }
            $user = User::whereMobile($request->id)
                ->where('country_code', $loginCountryCode)
                ->where('type', $request->type)
                ->first();

            if (!$user) {
                return CommonHelper::responseError('user_not_exist');
            }

            if ($request->phone_auth_type == 'phone_auth_password') {
                if (empty($user->password)) {
                    return CommonHelper::responseError('user_exist_password_blank');
                }
            }
            Auth::login($user);
            if (
                ($request->type == 'email' || ($request->type == 'phone' && $request->phone_auth_type == 'phone_auth_password'))
            ) {
                if ($passwordError = $this->passwordLoginError($request, $user)) {
                    return $this->passwordErrorResponse($passwordError);
                }
            }
            $accessToken = $user->createToken('authToken')->accessToken;
            $user->referral_code = $user->referral_code ?? "";
            $user->status = intval($user->status) ?? 0;
            $res = ['user' => $user, 'access_token' => $accessToken];
            // **Update or create FCM token - match by user_id + fcm_token**
            if (isset($request->fcm_token)) {
                UserToken::updateOrCreate(
                    ['user_id' => auth()->user()->id, 'fcm_token' => $request->fcm_token],
                    ['type' => 'customer', 'platform' => $request->platform ?? 'android', 'language_id' => $request->input('language_id') ?: CommonHelper::getDefaultLanguageId()]
                );
            }

            $user_type = 0;
            $existingMailSettings = CommonHelper::getMailSetting($user_type, $user->id);
            
            $allStatusIds = OrderStatusList::get()->pluck('id')->toArray();
            
            if ($existingMailSettings->isEmpty()) {
                CommonHelper::setDefaultMailSetting($user->id, $user_type);
            } else {
                $existingStatusIds = $existingMailSettings->pluck('order_status_id')->toArray();
                $missingStatusIds = array_diff($allStatusIds, $existingStatusIds);
                
                if (!empty($missingStatusIds)) {
                    $mail_statuses = array_fill(0, count($missingStatusIds), 1);
                    $mobile_statuses = $mail_statuses;
                    $sms_statuses = array_fill(0, count($missingStatusIds), 1);
                    CommonHelper::saveMailSetting($user->id, $user_type, array_values($missingStatusIds), $mail_statuses, $mobile_statuses, $sms_statuses);
                }
            }

            return CommonHelper::responseSuccessWithData('user_already_exist', $res);
        }

        if ($request->type === 'email') {
            $existingUserWithDifferentType = User::where('email', $request->id)
                ->where('type', '!=', $request->type)
                ->first();

            if ($existingUserWithDifferentType) {
                return CommonHelper::responseError('user_exist_with_' . $existingUserWithDifferentType->type);
            }

            $user =  User::where('email', $request->id)
                ->where('type', $request->type)
                ->where('status', 0)
                ->first();
            if ($user) {
                return CommonHelper::responseSuccess('user_deactivated');
            }
            $user = User::where('email', $request->id)
                ->where('is_verified', 0)
                ->where('type', $request->type)
                ->first();

            if ($user) {
                [$verificationCode, $waitError] = $this->emailCodeToSend($user);
                if ($waitError) {
                    return CommonHelper::responseError('email_not_verified'); // a code was just sent; do not mail again
                }
                $user->is_verified = false; // Initially not verified

                try {
                    $data = ['type' => 'verify_email', 'code' => $verificationCode];
                    $subject = __('mail_from_app_name', ['app_name' => config('runtime.app_name')]);

                    commonHelper::sendMail($user->email, $subject, $data);
                    Log::info('Verification email sent to ' . $user->email);

                    $user->save();
                } catch (\Exception $e) {
                    Log::error('Failed to send verification email: ' . $e->getMessage());
                    return CommonHelper::responseError('failed_to_send_verification_email');
                }

                return CommonHelper::responseError('email_not_verified');
            }
        }

        if (in_array($request->type, ['google', 'apple'])) {

            $user =  User::where('email', $request->id)
                ->where('type', $request->type)
                ->where('status', 0)
                ->first();
            if ($user) {
                return CommonHelper::responseSuccess('user_deactivated');
            }
            // The Google / Apple proof was checked at the top of login(); a stale unverified email account is released.
            $this->releaseUnverifiedEmailHold((string) $request->id);
            $user = User::where('email', $request->id)->first();

            if ($user) {
                if (strtolower($user->type) !== strtolower($request->type)) {
                    Auth::login($user);
                    return CommonHelper::responseError('user_exist_with_' . $user->type);
                }
            }
        }

        if ($request->type === 'phone') {
            $loginCountryCode = $this->normalizeCountryCode($request->input('country_code'));
            $user = User::select('id', 'name', 'email', 'country_code', 'mobile', 'profile', 'balance', 'referral_code', 'status', 'type', 'password')
                ->where('type', $request->type)
                ->whereMobile($request->id)
                ->where('country_code', $loginCountryCode)
                ->first();
        } elseif (in_array($request->type, ['google', 'apple'])) {
            $user = User::select('id', 'name', 'email', 'country_code', 'mobile', 'profile', 'balance', 'referral_code', 'status', 'type')
                ->where('type', $request->type)
                ->where('email', $request->id)
                ->first();
        } elseif ($request->type === 'email') {
            $user = User::select('id', 'name', 'email', 'password', 'country_code', 'mobile', 'profile', 'balance', 'referral_code', 'status', 'type')
                ->where('type', $request->type)
                ->where('email', $request->id)
                ->where('is_verified', 1)
                ->first();
        }

        if ($user) {
            // **For email login and phone login with password**
            if (
                ($request->type == 'email' || ($request->type == 'phone' && $request->phone_auth_type == 'phone_auth_password'))
            ) {
                if ($passwordError = $this->passwordLoginError($request, $user)) {
                    return $this->passwordErrorResponse($passwordError);
                }
            }

            // **Check if the user is inactive**
            if ($user->status == User::$deactive) {
                return CommonHelper::responseError(__('this_customer_account_is_deactivated_kindly_contact_admin'));
            }

            // **Login user and create access token**
            Auth::login($user);
            $accessToken = $user->createToken('authToken')->accessToken;
            $user->referral_code = $user->referral_code ?? "";
            $user->status = intval($user->status) ?? 0;
            $res = ['user' => $user, 'access_token' => $accessToken];

            // **Update or create FCM token - match by user_id + fcm_token**
            if (isset($request->fcm_token)) {
                UserToken::updateOrCreate(
                    ['user_id' => auth()->user()->id, 'fcm_token' => $request->fcm_token],
                    ['type' => 'customer', 'platform' => $request->platform ?? 'android', 'language_id' => $request->input('language_id') ?: CommonHelper::getDefaultLanguageId()]
                );
            }

            $user_type = 0;
            $existingMailSettings = CommonHelper::getMailSetting($user_type, $user->id);
            
            $allStatusIds = OrderStatusList::get()->pluck('id')->toArray();
            
            if ($existingMailSettings->isEmpty()) {
                CommonHelper::setDefaultMailSetting($user->id, $user_type);
            } else {
                $existingStatusIds = $existingMailSettings->pluck('order_status_id')->toArray();
                $missingStatusIds = array_diff($allStatusIds, $existingStatusIds);
                
                if (!empty($missingStatusIds)) {
                    $mail_statuses = array_fill(0, count($missingStatusIds), 1);
                    $mobile_statuses = $mail_statuses;
                    $sms_statuses = array_fill(0, count($missingStatusIds), 1);
                    CommonHelper::saveMailSetting($user->id, $user_type, array_values($missingStatusIds), $mail_statuses, $mobile_statuses, $sms_statuses);
                }
            }

            return CommonHelper::responseWithData($res);
        } else {
            return CommonHelper::responseError('user_does_not_exist');
        }
    }

    public function register(Request $request)
    {
        $requestData = $request->all();

        $registerCountryCode = $this->normalizeCountryCode($request->input('country_code'));
        $mobileRules = ['required_if:type,phone', 'nullable', 'numeric'];
        // Enforce mobile uniqueness across ALL types (not just same type)
        if ($request->type === 'phone') {
            // 09876543210 and 9876543210 are the same number: both count as taken.
            $mobileRules[] = function ($attribute, $value, $fail) use ($registerCountryCode) {
                if (User::whereMobile($value)->where('country_code', $registerCountryCode)->whereNull('deleted_at')->exists()) {
                    $fail('mobile_number_already_taken');
                }
            };
        }

        $validator = Validator::make($requestData, [
            'type'            => 'required|in:phone,apple,google,email',
            // Raster images only, judged by the file's content: an SVG / HTML file would run on this domain once stored.
            'profile'         => 'nullable|file|mimes:jpeg,jpg,png,gif,webp',
            'country_code'    => 'required_if:type,phone|nullable|string',
            'mobile'          => $mobileRules,
            'email'           => 'required_if:type,apple,google,email|email',
            'phone_auth_type' => 'nullable|in:phone_auth_otp,phone_auth_password',
            'password'        => [
                'nullable',
                'min:6',
                function ($attribute, $value, $fail) use ($request) {
                    if (
                        ($request->type == 'phone' && $request->phone_auth_type == 'phone_auth_password') ||
                        $request->type == 'email'
                    ) {
                        if (empty($value)) {
                            $fail('The password field is required.');
                        }
                    }
                }
            ],
        ], [
            'mobile.unique' => 'mobile_number_already_taken',
            'email.unique' => 'email_already_taken',
        ]);


        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }
        // Registering a phone number or a Google/Apple account needs the same server-side proof as login.
        if (in_array($request->type, ['phone', 'google', 'apple'], true)) {
            $proofId = $request->type === 'phone' ? (string) $request->mobile : (string) $request->email;
            $proofError = $this->identityProofError($request, $request->type, $proofId, $registerCountryCode);
            if ($proofError) {
                return CommonHelper::responseError($proofError);
            }
        }

        try {
            // Check mobile+country_code uniqueness across ALL types
            if ($request->type == 'phone') {
                $user = User::whereMobile($request->mobile)
                    ->where('country_code', $registerCountryCode)
                    ->where('type', $request->type)
                    ->first();
                if ($user) {
                    return CommonHelper::responseError('user_already_exist');
                }
            }

            // Check email uniqueness across ALL types
            if (in_array($request->type, ['email'])) {
                $user = User::where('email', $request->email)
                    ->where('is_verified', 0)
                    ->where('type', $request->type)
                    ->first();

                if ($user) {
                    // A pending account never takes a password from register: the password is chosen at verify_email,
                    // by whoever holds the mailed code. A second (or first) anonymous register cannot set it.
                    [$resendCode, $resendWait] = $this->emailCodeToSend($user);
                    $user->save();
                    if (!$resendWait) {
                        try {
                            $subject = __('mail_from_app_name', ['app_name' => config('runtime.app_name')]);
                            CommonHelper::sendMail($user->email, $subject, ['type' => 'verify_email', 'code' => $resendCode]);
                            $user->save();
                        } catch (\Exception $e) {
                            Log::error('Failed to send verification email: ' . $e->getMessage());
                            return CommonHelper::responseError('failed_to_send_verification_email');
                        }
                    }
                    return CommonHelper::responseError('email_not_verified');
                }
            }

            if (in_array($request->type, ['google', 'apple'], true)) {
                $this->releaseUnverifiedEmailHold((string) $request->email); // proof was checked above
            }

            if (in_array($request->type, ['google', 'apple', 'email'])) {
                $user = User::where('email', $request->email)->first();

                // Same social type (google/apple) already registered: fall through and log in.
                if ($user && strtolower($user->type) !== strtolower($request->type)) {
                    return CommonHelper::responseError('user_exist_with_' . $user->type);
                }
                if ($user && in_array($request->type, ['email'])) {
                    return CommonHelper::responseError('user_exist_with_' . $user->type);
                }
            }

            // Also check if email is already used when registering via phone
            if ($request->type == 'phone' && $request->filled('email')) {
                $existingEmailUser = User::where('email', $request->email)->first();
                if ($existingEmailUser) {
                    return CommonHelper::responseError('user_exist_with_' . $existingEmailUser->type);
                }
            }

            if ($request->type == 'phone') {
                $user = User::where('type', $request->type)
                    ->whereMobile($request->mobile)
                    ->where('country_code', $registerCountryCode)
                    ->where('is_verified', 1)
                    ->first();
            } elseif (in_array($request->type, ['google', 'apple', 'email'])) {
                $user = User::where('type', $request->type)
                    ->where('email', $request->email)
                    ->first();
            }

            $needsEmailVerificationReturn = false;
            if ($user) {
                if ($user->status == User::$deactive) {
                    return CommonHelper::responseError(__('this_customer_account_is_deactivated_kindly_contact_admin'));
                }
            } else {
                // Create a new user
                do {
                    $referral_code = strtoupper(substr(sha1(uniqid('', true)), 0, 6));
                } while (User::where('referral_code', $referral_code)->exists());

                $user = new User();
                $user->name = $request->get('name', '');
                $user->email = $request->get('email', '');
                $user->referral_code = $referral_code;
                $user->status = 1;
                $user->country_code = $registerCountryCode;
                $user->mobile = User::canonicalMobile($request->get('mobile', ''));
                // Email sign-ups: the typed password is not stored; it is set at verify_email (EM-106).
                $user->password = ($request->type === 'email')
                    ? bcrypt(\Illuminate\Support\Str::random(40))
                    : ($request->password ? bcrypt($request->password) : null);
                $user->type = $request->type;
                // Only a real, active customer's referral code is kept; anything else is dropped.
                $friendsCode = trim((string) ($request->friends_code ?? ''));
                $user->friends_code = ($friendsCode !== '' && User::where('status', 1)->where('referral_code', $friendsCode)->exists())
                    ? $friendsCode : null;

                // Save user first to get ID (needed for profile filename)
                $user->save();
                CommonHelper::setDefaultMailSetting($user->id, 0);

                // Email Verification Process - defer return so profile can be processed first
                if ($request->type == 'email') {
                    $verificationCode = random_int(100000, 999999);
                    $user->email_verification_code = $verificationCode;
                    $user->email_verification_sent_at = now();
                    $user->is_verified = false;
                    $user->save();
                    OneTimeCode::markIssued($user); // expiry + attempt counter (needs the saved id)

                    try {
                        $data = [
                            'type' => 'verify_email',
                            'code' => $verificationCode,
                        ];
                        $subject = __('mail_from_app_name', ['app_name' => Setting::get_value('app_name')]);
                        CommonHelper::sendMail($user->email, $subject, $data);
                        $needsEmailVerificationReturn = true;
                    } catch (\Exception $e) {
                        Log::error('Failed to send verification email: ' . $e->getMessage());
                        return CommonHelper::responseError('failed_to_send_verification_email');
                    }
                }
            }

            // Single profile upload block - runs for both new and existing users
            if ($request->hasFile('profile')) {
                $file = $request->file('profile');
                $fileName = time() . '_' . $user->id . '.' . ($file->guessExtension() ?: 'jpg');
                $image = \App\Helpers\MediaStorage::disk()->putFileAs('customers', $file, $fileName);
                $user->profile = $image;
                $user->save();
            }

            $user->custom_field_values = $this->normalizeCustomFieldValues($request, $user->custom_field_values ?? []);
            $user->save();

            if ($needsEmailVerificationReturn) {
                return CommonHelper::responseSuccess('verification_mail_sent_successfully');
            }

            // Authenticate user
            Auth::login($user);
            $accessToken = $user->createToken('authToken')->accessToken;
            $res = ['user' => $user, 'access_token' => $accessToken];

            // Save FCM token if provided
            if ($request->has('fcm_token') && filled($request->fcm_token)) {
                $language_id = $request->input('language_id') ?: CommonHelper::getDefaultLanguageId();
                UserToken::updateOrCreate(
                    ['fcm_token' => $request->fcm_token],
                    [
                        'user_id' => auth()->user()->id,
                        'platform' => $request->platform ?? 'android',
                        'type' => 'customer',
                        'language_id' => $language_id,
                    ]
                );
            }

            return CommonHelper::responseWithData($res);
        } catch (\Exception $e) {
            Log::error('Register : ' . $e->getMessage());
            return CommonHelper::responseException($e);
        }
    }

    public function logout(Request $request)
    {
        if (isset($request->fcm_token)) {
            UserToken::where('type', 'customer')
                ->where('user_id', $request->user()->id)
                ->where('fcm_token', $request->fcm_token)
                ->delete();
        }

        $token = $request->user()->token();
        $token->revoke();

        return CommonHelper::responseSuccess(__('you_have_been_successfully_logged_out'));
    }

    public function notLogin()
    {
        return CommonHelper::responseError(__('unauthorized'));
    }

    /**
     * Deleting the account needs fresh proof, not only the bearer token (a stolen or left-over token must not be able to
     * erase the account): the password for an email / password account, otherwise the same proof the login takes
     * (Firebase id token or SMS code for a phone account, Firebase id token for Google / Apple).
     */
    private function deletionProofError(Request $request, User $user): ?string
    {
        if ($request->filled('password')) {
            return !empty($user->password) && Hash::check((string) $request->input('password'), (string) $user->password)
                ? null : 'invalid_password';
        }
        if (!$request->filled('otp') && !$request->filled('firebase_id_token')) {
            return 'verification_required';
        }
        if ($user->type === 'phone') {
            $cc = $this->normalizeCountryCode($user->country_code);
            return $this->identityProofError($request, 'phone', (string) $user->mobile, $cc);
        }
        if (in_array($user->type, ['google', 'apple'], true)) {
            return $this->identityProofError($request, (string) $user->type, (string) $user->email, '');
        }
        return 'verification_required';
    }

    public function deleteAccount(Request $request)
    {
        try {
            $user_id = auth()->user()->id;
            $user = User::where('id', $user_id)->first();

            if ($user->balance > 0) {
                return CommonHelper::responseError("cannot_delete_account_with_balance");
            }
            // Repeated guesses of the password / code are limited per account.
            $limitKey = 'delete_account:' . $user_id;
            if (\Illuminate\Support\Facades\RateLimiter::tooManyAttempts($limitKey, 5)) {
                return CommonHelper::responseError('too_many_attempts_try_again_later');
            }
            $proofError = $this->deletionProofError($request, $user);
            if ($proofError !== null) {
                \Illuminate\Support\Facades\RateLimiter::hit($limitKey, 900);
                return CommonHelper::responseError($proofError);
            }
            \Illuminate\Support\Facades\RateLimiter::clear($limitKey);

            MailSetting::where('user_id', $user_id)->delete();
            UserToken::where('user_id', $user_id)->delete();
            // Every session of this customer ends with the account (not only the one that asked).
            $user->tokens()->update(['revoked' => true]);

            $user->delete();
            return CommonHelper::responseSuccess("your_account_deleted_successfully");
        } catch (\Exception $e) {
            Log::error('Login : ' . $e->getMessage());
            return CommonHelper::responseException($e);
        }
    }

    private function contactCodeKey($user, string $kind, string $value): string
    {
        return 'contact_code:' . $user->id . ':' . $kind . ':' . sha1(strtolower($value));
    }

    /** Check (and burn) the code sent to the new value. Wrong guesses are counted; 5 burn the code. */
    private function consumeContactCode($user, string $kind, string $value, string $code): bool
    {
        $key = $this->contactCodeKey($user, $kind, $value);
        $entry = \Illuminate\Support\Facades\Cache::get($key);
        if (!$entry || $code === '') {
            return false;
        }
        if (!hash_equals($entry['hash'], hash('sha256', $code))) {
            $entry['tries'] = ($entry['tries'] ?? 0) + 1;
            if ($entry['tries'] >= 5) {
                \Illuminate\Support\Facades\Cache::forget($key);
            } else {
                \Illuminate\Support\Facades\Cache::put($key, $entry, now()->addMinutes(10));
            }
            return false;
        }
        \Illuminate\Support\Facades\Cache::forget($key);
        return true;
    }

    /** Send a one-time code to a new email or mobile the logged-in customer wants to add to the profile. */
    public function sendContactCode(Request $request)
    {
        $user = auth()->user();
        $validator = Validator::make($request->all(), [
            'type' => 'required|in:email,mobile',
            'email' => 'required_if:type,email|nullable|email',
            'mobile' => 'required_if:type,mobile|nullable|numeric',
            'country_code' => 'required_if:type,mobile|nullable|string',
        ]);
        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }

        // At most 10 verification messages per account per day (the route limit is per client address only).
        $dailyKey = 'contact_code_daily:' . $user->id;
        if (\Illuminate\Support\Facades\RateLimiter::tooManyAttempts($dailyKey, 10)) {
            return CommonHelper::responseError('too_many_attempts_try_again_later');
        }
        \Illuminate\Support\Facades\RateLimiter::hit($dailyKey, 86400);

        $code = (string) random_int(100000, 999999);
        if ($request->type === 'email') {
            $value = (string) $request->email;
            if ($user->type !== 'phone') {
                return CommonHelper::responseError('email_cannot_be_changed');
            }
            if (User::where('email', $value)->where('id', '!=', $user->id)->whereNull('deleted_at')->exists()) {
                return CommonHelper::responseError('email_has_already_taken');
            }
        } else {
            $cc = $this->normalizeCountryCode($request->input('country_code'));
            $value = $cc . $request->mobile;
            if ($user->type === 'phone') {
                return CommonHelper::responseError('mobile_cannot_be_changed');
            }
            if (User::where('mobile', $request->mobile)->where('country_code', $cc)->where('id', '!=', $user->id)->whereNull('deleted_at')->exists()) {
                return CommonHelper::responseError('mobile_number_has_already_taken');
            }
        }

        $sent = false;
        try {
            if ($request->type === 'email') {
                CommonHelper::sendMail($value, 'Mail from ' . config('runtime.app_name'), ['type' => 'verify_email', 'code' => $code]);
                $sent = true;
            } else {
                $appName = Setting::where('variable', 'app_name')->value('value');
                $values = ['[OTP]' => (string) $code, '[Store Name]' => (string) $appName];
                $text = \App\Helpers\SmsHelper::render('customer_otp', $values) ?: "$code is your verification code from $appName";
                $sent = \App\Helpers\SmsHelper::send((string) $value, $text, ['type' => 'customer_otp', 'values' => $values]);
            }
        } catch (\Throwable $e) {
            Log::error('Contact code send failed: ' . $e->getMessage());
        }
        if (!$sent) {
            return CommonHelper::responseError('verification_code_could_not_be_sent');
        }

        \Illuminate\Support\Facades\Cache::put(
            $this->contactCodeKey($user, $request->type, $value),
            ['hash' => hash('sha256', $code), 'tries' => 0],
            now()->addMinutes(10)
        );
        return CommonHelper::responseSuccess('verification_code_sent');
    }

    public function editProfile(Request $request)
    {
        $user = auth()->user();
        $profileCountryCode = $this->normalizeCountryCode($request->input('country_code', $user->country_code));
        $validator = Validator::make($request->all(), [
            'name'   => 'required|string|max:191',
            'profile' => 'nullable|file|mimes:jpeg,jpg,png,gif,webp',
            'email'  => 'required|unique:users,email,' . $user->id . ',id,deleted_at,NULL',
            'country_code' => 'required_with:mobile|nullable|string',
            'mobile' => [
                'nullable',
                function ($attribute, $value, $fail) use ($user, $profileCountryCode) {
                    if (User::whereMobile($value)->where('id', '!=', $user->id)->where('country_code', $profileCountryCode)->whereNull('deleted_at')->exists()) {
                        $fail('mobile_number_has_already_taken');
                    }
                },
            ],
        ], [
            'email.unique'  => 'email_has_already_taken',
            'mobile.unique' => 'mobile_number_has_already_taken',
        ]);

        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }
 
        if ($user->mobile == '9876543210') {
            return CommonHelper::responseError('this_function_is_not_available_in_demo_mode_2');
        }
        
        // The login identity never changes here, and the other contact changes only with proof of the new value.
        $emailChanged = strcasecmp((string) $user->email, (string) $request->email) !== 0;
        $mobileChanged = isset($request->mobile) && $request->mobile !== ''
            && (User::canonicalMobile($user->mobile) !== User::canonicalMobile($request->mobile) || (string) $user->country_code !== $profileCountryCode);

        if ($emailChanged) {
            if ($user->type !== 'phone') {
                return CommonHelper::responseError('email_cannot_be_changed');
            }
            if (!$this->consumeContactCode($user, 'email', (string) $request->email, (string) $request->input('email_code'))) {
                return CommonHelper::responseError('verification_required');
            }
        }
        if ($mobileChanged) {
            if ($user->type === 'phone') {
                return CommonHelper::responseError('mobile_cannot_be_changed');
            }
            if (!$this->consumeContactCode($user, 'mobile', $profileCountryCode . $request->mobile, (string) $request->input('mobile_code'))) {
                return CommonHelper::responseError('verification_required');
            }
        }

        $user->name = $request->name;
        $user->email = $request->email;

        if ($mobileChanged) {
            $user->mobile = User::canonicalMobile($request->mobile);
            $user->country_code = $profileCountryCode;
        }

        $oldProfile = $user->getRawOriginal('profile');
        $oldCustomValues = $user->custom_field_values ?? [];
        if ($request->hasFile('profile')) {
            $file = $request->file('profile');

            $fileName = time() . '_' . $user->id . '.' . ($file->guessExtension() ?: 'jpg');

            $image = \App\Helpers\MediaStorage::disk()->putFileAs('customers', $file, $fileName);
            $user->profile = $image;
        }

        if ($user->status == 2) {
            if (isset($request->referral_code)) {
                $validCode = User::where('status', 1)
                    ->where('id', '!=', $user->id)
                    ->where('referral_code', $request->referral_code)->first();
                if ($validCode) {
                    $user->friends_code = $request->referral_code;
                }
            }
            $user->status = 1;
            CommonHelper::setDefaultMailSetting($user->id, 0);
        }

        $user->custom_field_values = $this->normalizeCustomFieldValues($request, $user->custom_field_values ?? []);

        $user->save();
        // Replaced profile photo / document uploads: old files go unless still used elsewhere.
        if ($request->hasFile('profile')) {
            \App\Services\MediaUsageService::deleteReplaced($oldProfile, $user->getRawOriginal('profile'));
        }
        \App\Services\MediaUsageService::deleteReplacedCustomFiles('customer', $oldCustomValues, $user->custom_field_values);

        return  CommonHelper::responseSuccess('profile_updated_successfully');
    }

    public function ResetPassword(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'old_password' => 'required',
            'new_password' => 'required|min:6|confirmed|different:old_password',
        ], [
            'new_password.confirmed' => __('the_new_password_confirmation_does_not_match'),
            'new_password.different' => __('new_password_must_differ_from_old')
        ]);

        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }

        $user = auth()->user();

        // Verify that the old password matches the current password in the database
        if (!Hash::check($request->old_password, $user->password)) {
            return CommonHelper::responseError(__('the_old_password_is_incorrect'));
        }

        // Update password to new password
        $user->password = bcrypt($request->new_password);
        $user->save();
        // Every other device is signed out; this one stays.
        CommonHelper::revokeUserTokens($user, true);

        return CommonHelper::responseSuccess(__('password_updated_successfully'));
    }

    public function uploadProfile(Request $request)
    {

        $validator = Validator::make($request->all(), [
            'profile' => 'required|file|mimes:jpeg,jpg,png,gif,webp',
        ]);

        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }

        $user = auth()->user();
        if ($request->hasFile('profile')) {
            $oldProfile = $user->getRawOriginal('profile');
            $file = $request->file('profile');
            $image = \App\Helpers\MediaStorage::disk()
                ->putFileAs('customers', $file, $user->id . ".jpg");
            $user->profile = $image;
            $user->save();
            \App\Services\MediaUsageService::deleteReplaced($oldProfile, $image);
        }
        return  CommonHelper::responseSuccess('profile_updated_successfully');
    }

    public function addFcmToken(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'fcm_token' => 'required|string',
            'platform' => 'required|string|in:android,ios,web', // Adjust platform types as per your app
        ]);

        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }

        $user = $request->user('api-customers');
        $user_id = $user ? $user->id : 0;

        $language_id = $request->input('language_id') ?: CommonHelper::getDefaultLanguageId();

        $token = UserToken::where('fcm_token', $request->fcm_token)->first();

        if ($token) {
            // A device token belongs to whoever is signed in on that device now: a guest token, or one left by the
            // previous account (same browser, another login), moves to this customer.
            if ($user_id != 0 && (int) $token->user_id !== (int) $user_id) {
                $token->user_id = $user_id;
                $token->platform = $request->platform ?: $token->platform;
                $token->language_id = $language_id;
                $token->save();
                UserToken::where('fcm_token', $request->fcm_token)->where('id', '!=', $token->id)->delete();
                return CommonHelper::responseSuccess(__('token_updated_successfully'));
            }
            if ($request->has('language_id')) {
                $token->language_id = $language_id;
                $token->save();
            }
            return CommonHelper::responseSuccess(__('token_already_exists'));
        }

        UserToken::create([
            'user_id' => $user_id,
            'type' => 'customer',
            'fcm_token' => $request->fcm_token,
            'platform' => $request->platform,
            'language_id' => $language_id,
        ]);

        return CommonHelper::responseSuccess(__('token_added_successfully'));
    }

    public function updateFcmToken(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'fcm_token' => 'required',
        ]);

        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }

        $user_id = $request->user('api-customers') ? $request->user('api-customers')->id : 0;

        $token = UserToken::where('fcm_token', $request->fcm_token)->first();
        $language_id = $request->input('language_id') ?: CommonHelper::getDefaultLanguageId();

        // Assign guest token to user when they log in (user_id must be set)
        if ($token && ($token->user_id == 0 || $token->user_id == '') && $user_id) {
            $token->user_id = $user_id;
            $token->platform = $request->platform ?? 'android';
            $token->language_id = $language_id;
            $token->save();
            return CommonHelper::responseSuccess(__('token_updated_successfully'));
        }
        if ($token && $request->has('language_id')) {
            $token->language_id = $language_id;
            $token->save();
        }

        // One device token, one customer: rows of the same token under other users (earlier logins) are removed.
        if ($user_id) {
            UserToken::where('fcm_token', $request->fcm_token)->where('user_id', '!=', $user_id)->delete();
        }
        // Match by user_id + fcm_token - if same token exists, update it
        UserToken::updateOrCreate(
            ['user_id' => $user_id, 'fcm_token' => $request->fcm_token],
            ['type' => 'customer', 'platform' => $request->platform ?? 'android', 'language_id' => $language_id]
        );
        return CommonHelper::responseSuccess(__('token_added_successfully'));
    }

    public function getLoginUserDetails(Request $request)
    {
        $user_id = $request->user('api-customers') ? $request->user('api-customers')->id : '';
        $total = Cart::select(DB::raw('COUNT(carts.id) AS total'))->Join('products', 'carts.product_id', '=', 'products.id')->where('carts.save_for_later', '=', 0)->where('user_id', '=', $user_id)->first();
        $total = $total->makeHidden(['image_url']);
        $user = User::select('id', 'name', 'email', 'country_code', 'mobile', 'profile', 'balance', 'referral_code', 'status', 'custom_field_values')->where('id', $user_id)->first();
        if (!empty($user)) {
            // Check if there are any active subscription plans
            $activePlansCount = SubscriptionPlan::where('status', 1)->count();
            $is_subscription_plans = $activePlansCount > 0;
            
            // Check user's subscription status
            // 0 = never purchased, 1 = active subscription, 2 = expired subscription
            $has_active_subscription = 0;
            $userSubscription = null;
            $subscription_expiry_date = null;
            
            // Check if user has any subscription (active or expired)
            $anySubscription = UserSubscription::where('user_id', $user_id)->first();
            
            if ($anySubscription) {
                // User has purchased subscription at least once
                // Check if they have an active subscription
                $userSubscription = CommonHelper::getUserActiveSubscription($user_id);
                // dd($userSubscription);
                if ($userSubscription) {
                    // User has active subscription
                    $has_active_subscription = 1;
                    $subscription_expiry_date = $userSubscription->end_date;
                } else {
                    // User purchased subscription but it has expired
                    $has_active_subscription = 2;
                    // Get the most recent expired subscription for expiry date
                    $expiredSubscription = UserSubscription::where('user_id', $user_id)
                        ->where(function($query) {
                            $query->where('status', 'expired')
                                  ->orWhere('end_date', '<', now()->toDateString());
                        })
                        ->orderBy('id', 'desc')
                        ->first();
                    if ($expiredSubscription) {
                        $subscription_expiry_date = $expiredSubscription->end_date;
                    }
                }
            }

            // If user has an active subscription, mark is_subscription_plans true
            if ($has_active_subscription === 1) {
                $is_subscription_plans = true;
            }
            
            // Get subscription_name from settings
            $subscriptionNameSetting = Setting::where('variable', 'subscription_name')->first();
            $subscription_name = $subscriptionNameSetting ? $subscriptionNameSetting->value : '';
            
            // Resolve subscription plan for translated name (active or most recent expired).
            $plan = null;
            if ($userSubscription && $userSubscription->plan) {
                $plan = $userSubscription->plan;
            } elseif (!empty($expiredSubscription) && !empty($expiredSubscription->plan_id)) {
                $plan = SubscriptionPlan::find($expiredSubscription->plan_id);
            }

            $user->business_details = \App\Services\BusinessDetailsService::enabled(\App\Services\BusinessDetailsService::requestModuleId()) ? \App\Services\BusinessDetailsService::forUser((int) $user->id) : null;
            $user->is_subscription_plans = $is_subscription_plans;
            $user->has_active_subscription = $has_active_subscription;
            $user->subscription_name = $subscription_name;
            $user->subscription_expiry_date = CommonHelper::formatDate($subscription_expiry_date);
            $user->user_subscription_plan_name = $plan ? $plan->translated('name') : (($userSubscription ? $userSubscription->plan_name : null) ?? (isset($expiredSubscription) ? $expiredSubscription->plan_name : ''));

            // Merge each customer-module custom field definition with the user's saved value,
            // so the app doesn't have to separately fetch custom_fields/list and join by id itself.
            $savedValues = $user->custom_field_values ?? [];
            $user->custom_fields = CustomField::withoutGlobalScope('module')
                ->where('module', 'customer')
                ->where('status', 1)
                ->orderBy('sort_order')
                ->get(['id', 'name', 'type', 'options', 'is_required'])
                ->map(function ($field) use ($savedValues) {
                    $value = $savedValues[$field->id] ?? null;
                    // File values are stored as a storage-relative path; return a full URL.
                    if ($field->type === 'file' && is_string($value) && $value !== '' && !preg_match('#^https?://#i', $value)) {
                        $value = \App\Helpers\MediaStorage::url(ltrim($value, '/'));
                    }
                    $field->value = $value;
                    return $field;
                });
            $user->makeHidden('custom_field_values');

            return Response::json(array(
                'status' => 1, 
                'message' => 'success', 
                'total' => 1, 
                'cart_items_count' => $total->total, 
                'user' => $user
            ));
        } else {
            return CommonHelper::responseError(__('unauthorized'));
        }
    }

    public function verifyEmail(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required|email',
            'code' => 'required|numeric',
            'password' => 'nullable|string|min:6',
        ]);

        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }

        // Count attempts per ACCOUNT, not per typed text: the database matches "víctim@x" and "victim@x" to the same
        // row, so keying by the typed address gave each spelling a fresh allowance.
        $user = User::where('email', $request->email)->first();
        $attemptKey = $user ? 'user:' . $user->id : (string) $request->email;
        if ($this->codeAttemptsBlocked($request, 'verify_email', $attemptKey)) {
            return CommonHelper::responseError('too_many_attempts_try_again_later');
        }

        if (!$user || empty($user->email_verification_code)
            || !hash_equals((string) $user->email_verification_code, trim((string) $request->code))
            || $this->emailCodeExpired($user)) {
            return CommonHelper::responseError('invalid_verification_code');
        }
        $this->clearCodeAttempts($request, 'verify_email', $attemptKey);

        // A deactivated customer gets no token from a valid code either.
        if ($user->status == User::$deactive) {
            return CommonHelper::responseError(__('this_customer_account_is_deactivated_kindly_contact_admin'));
        }

        // First verification of a pending email account: the password is set now, by the holder of the mailed code (EM-106).
        if (!$user->is_verified) {
            if (!$request->filled('password')) {
                return CommonHelper::responseError('password_required_to_verify_email');
            }
            $user->password = bcrypt($request->password);
        }

        // Mark the user as verified (the code was cleared by checkEmail)
        $user->is_verified = true;
        $user->email_verification_code = null; // Clear the verification code
        $user->email_verification_sent_at = null;
        $user->save();

        $accessToken = $user->createToken('authToken')->accessToken;

        $res = ['user' => $user, 'access_token' => $accessToken];
        return CommonHelper::responseWithData($res);
    }
    public function forgetPasswordOtp(Request $request)
    {
        $requestData = $request->all();
        $validator = Validator::make($requestData, [
            'email' => 'required|email',
        ]);

        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }

        $user = User::where('type', 'email')
            ->where('email', $request->email)
            ->where('is_verified', 1)
            ->first();

        if ($user) {
            [$verificationCode, $waitError] = $this->emailCodeToSend($user);
            if ($waitError) {
                return CommonHelper::responseError($waitError);
            }

            // Send forgot password code to email
            try {
                $data = [];
                $data['type'] = 'verify_email';
                $data['code'] = $verificationCode;
                $subject = __('mail_from_app_name', ['app_name' => config('runtime.app_name')]);
                // Mail::to($user->email)->send(new VerifyEmail($verificationCode));
                commonHelper::sendMail($user->email, $subject, $data);
                // Email sent successfully, you can log this or proceed as needed
                Log::info('Verification email sent to ' . $user->email);
                // Save the user record
                $user->save();
                return CommonHelper::responseSuccess('verification_mail_sent_successfully');
            } catch (\Exception $e) {
                // Handle any errors that occur during sending
                Log::error('Failed to send verification email: ' . $e->getMessage());
                return CommonHelper::responseError('failed_to_send_verification_email');
            }
        } else {
            return CommonHelper::responseError('email_is_not_registered');
        }
    }

    public function forgotPassword(Request $request)
    {
        $requestData = $request->all();

        // Validation rules
        $validator = Validator::make($requestData, [
            'type'    => 'required|in:phone,google,apple,email',
            'email'   => 'required_if:type,email|email',
            'mobile'  => 'required_if:type,phone|numeric',
            'country_code' => 'nullable|string',
            'otp_verify_method' => 'required_if:type,phone|in:twilio,sms,firebase',
            'otp'               => 'nullable|integer', // not needed after verify_user; a missing code is refused as invalid_or_expired_otp below
            'firebase_id_token' => 'required_if:otp_verify_method,firebase|nullable|string',
            'password' => 'required|string|min:6|confirmed',
            'password_confirmation' => 'required'
        ]);

        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }

        $user = null; // google / apple have no password to reset: they end at invalid_request_2 below, not on an undefined variable

        if ($request->type === 'email') {
            // Check OTP in users table for email
            $forgotAccount = User::where('email', $request->email)->where('type', 'email')->first();
            $forgotKey = $forgotAccount ? 'user:' . $forgotAccount->id : (string) $request->email;
            if ($this->codeAttemptsBlocked($request, 'forgot_email', $forgotKey)) {
                return CommonHelper::responseError('too_many_attempts_try_again_later');
            }
            $user = User::where('email', $request->email)
                ->where('type', 'email')
                ->whereNotNull('email_verification_code')
                ->first();

            // An empty stored code (for example one that cannot be decrypted after an APP_KEY change) or an omitted otp
            // must never match: '' equals '' otherwise and the account could be reset by anyone.
            if (!$user || (string) $user->email_verification_code === '' || trim((string) $request->otp) === ''
                || !hash_equals((string) $user->email_verification_code, trim((string) $request->otp)) || $this->emailCodeExpired($user)) {
                return CommonHelper::responseError('invalid_or_expired_otp');
            }
            $this->clearCodeAttempts($request, 'forgot_email', $forgotKey);
        } elseif ($request->type === 'phone') {
            $forgotCc = $this->normalizeCountryCode($request->input('country_code'));
            $otpPhoneKey = $forgotCc . $request->mobile;

            if (in_array($request->otp_verify_method, ['twilio', 'sms'], true) && \App\Services\OneTimeCode::consumeVerifiedPhone($otpPhoneKey, 'forgot_password')) {
                // verify_user already used the code and proved the number (15 minutes, one later step).
            } elseif (in_array($request->otp_verify_method, ['twilio', 'sms'], true)) {
                if ($this->codeAttemptsBlocked($request, 'phone_otp', $otpPhoneKey)) {
                    return CommonHelper::responseError('too_many_attempts_try_again_later');
                }
                // The latest code sent to this number, still pending/verified, not expired and not used before.
                $smsVerification = \App\Models\SmsVerification::where(function ($q) use ($otpPhoneKey, $request) {
                        $q->where('phone', $otpPhoneKey)->orWhere('phone', (string) $request->mobile);
                    })
                    ->latest('created_at')
                    ->first();

                if (!$smsVerification
                    || !in_array($smsVerification->status, ['pending', 'verified'], true)
                    || \Carbon\Carbon::parse($smsVerification->expires_at)->lte(now())
                    || !OneTimeCode::codeMatches($smsVerification->otp, $request->otp)) {
                    return CommonHelper::responseError('invalid_or_expired_otp');
                }
                $smsVerification->status = 'used';
                $smsVerification->save();
                $this->clearCodeAttempts($request, 'phone_otp', $otpPhoneKey);
            } else {
                // Firebase: the server itself checks the Firebase ID token for this exact number.
                if (!\App\Services\FirebaseIdTokenVerifier::provesPhone($request->firebase_id_token, $otpPhoneKey, 600)) {
                    return CommonHelper::responseError('invalid_or_expired_otp');
                }
            }

            // Find the user based on mobile after OTP verification
            // Not a Google / Apple account (they have no password to reset).
            $user = User::whereMobile($request->mobile)
                ->where('country_code', $forgotCc)
                ->whereNotIn('type', ['google', 'apple'])
                ->first();

            if (!$user) {
                return CommonHelper::responseError('user_not_found');
            }
        }

        // Recovery gives no access to a deactivated account (login refuses it as well).
        if ($user && $user->status == User::$deactive) {
            return CommonHelper::responseError(__('this_customer_account_is_deactivated_kindly_contact_admin'));
        }

        if (!$user) {
            return CommonHelper::responseError('invalid_request_2');
        }

        // Reset password
        $user->password = Hash::make($request->password);
        CommonHelper::revokeUserTokens($user);
        $user->email_verification_code = null; // Clear OTP for email
        $user->email_verification_sent_at = null;
        $user->save();
        CommonHelper::revokeTokensAfterPasswordChange($user);

        return CommonHelper::responseSuccess(__('password_updated_successfully'));
    }
    public function verifyUserExist(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'mobile' => 'required|string',
            'country_code' => 'required|string',
            'type'    => 'required|in:phone,google,apple,email',
        ]);

        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }

        $existCc = $this->normalizeCountryCode($request->country_code);
        $user = User::whereMobile($request->mobile)
            ->where('country_code', $existCc)
            ->where('type', $request->type)
            ->first();

        if (!$user) {
            return CommonHelper::responseError('user_not_exist');
        }

        return CommonHelper::responseSuccess('user_already_exist');
    }
}