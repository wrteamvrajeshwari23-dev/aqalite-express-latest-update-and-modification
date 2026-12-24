<?php

namespace App\Services;

use App\Models\SmsVerification;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * One-time codes (e-mail and SMS) that expire, cannot be guessed endlessly and work once.
 *
 *  - random_int() instead of rand()
 *  - 10 minutes to use a code
 *  - 5 wrong tries lock the account / number for 15 minutes (the old limit was per IP only)
 *  - an empty or null code never matches
 *  - the code is cleared after use
 */
class OneTimeCode
{
    private const TTL_MINUTES = 10;
    private const MAX_FAILS = 5;
    private const LOCK_MINUTES = 15;

    public static function generate(): int
    {
        return random_int(100000, 999999);
    }

    /**
     * What is stored for an SMS code: a keyed hash, so a reader of the table cannot use the codes. (Codes saved in plain
     * text before this change still match for their 10 minutes, see codeMatches().)
     */
    public static function hashCode($code): string
    {
        return hash_hmac('sha256', trim((string) $code), (string) config('app.key'));
    }

    /** Does $given match the stored SMS code? Constant-time; accepts a hash and, for old rows, the plain code. */
    public static function codeMatches($stored, $given): bool
    {
        $stored = (string) $stored;
        $given = trim((string) $given);
        if ($stored === '' || $given === '') {
            return false;
        }
        return hash_equals($stored, self::hashCode($given)) || hash_equals($stored, $given);
    }

    /** Remember when an e-mail code was issued (users has no column for it). Call after setting the code. */
    public static function markIssued(User $user): void
    {
        Cache::put('email_otp_issued:' . $user->id, time(), now()->addMinutes(self::TTL_MINUTES));
        Cache::forget('otp_fail:email:any:' . $user->id);
        Cache::forget(self::emailFailKey((int) $user->id));
    }

    /** True when $code is the user's current, unexpired e-mail code. Clears it on success. */
    public static function checkEmail(User $user, $code): bool
    {
        // EM-115: 5 wrong tries lock this address only; a looser lock per account (30 in 15 minutes) stops guessing spread
        // over many addresses. A stranger's wrong codes no longer lock the owner out.
        $failKey = self::emailFailKey((int) $user->id);
        $anyKey = 'otp_fail:email:any:' . $user->id;
        if (self::locked($failKey) || self::locked($anyKey, 30)) {
            return false;
        }
        $stored = (string) $user->email_verification_code;
        $code = trim((string) $code);
        $ok = $stored !== '' && $code !== ''
            && Cache::has('email_otp_issued:' . $user->id)
            && hash_equals($stored, $code);
        if (!$ok) {
            self::fail($failKey);
            self::fail($anyKey);
            return false;
        }
        Cache::forget($failKey);
        Cache::forget($anyKey);
        Cache::forget('email_otp_issued:' . $user->id);
        $user->email_verification_code = null;
        $user->save();
        return true;
    }

    /**
     * True when $code is the latest, still pending and unexpired SMS code for this exact number
     * (country code + number, e.g. "+919876543210"). Marks it used.
     */
    public static function consumeSms(string $phone, $code): bool
    {
        $digits = self::digits($phone);
        // EM-115: the 5-try lock is per number AND address, so a stranger's wrong codes lock only his own address, not the
        // owner's. A looser lock per number from anywhere (30 tries in 15 minutes) still stops guessing spread over many addresses.
        $failKey = self::smsFailKey($digits);
        $anyKey = 'otp_fail:sms:any:' . $digits;
        if (self::locked($failKey) || self::locked($anyKey, 30)) {
            return false;
        }
        // The app may have stored the number as "+919876543210" or "919876543210": same country code + number either way.
        $record = SmsVerification::whereIn('phone', [$phone, $digits, '+' . $digits])->latest('created_at')->first();
        $code = trim((string) $code);
        $ok = $record && $code !== '' && $record->status === 'pending'
            && $record->expires_at > Carbon::now() && self::codeMatches($record->otp, $code);
        if (!$ok) {
            self::fail($failKey);
            self::fail($anyKey);
            return false;
        }
        Cache::forget($failKey);
        $record->status = 'used';
        $record->save();
        return true;
    }

    /** Too many wrong tries: the account is locked for a while (the app shows "too many attempts"). */
    public static function emailLocked(User $user): bool
    {
        return self::locked(self::emailFailKey((int) $user->id)) || self::locked('otp_fail:email:any:' . $user->id, 30);
    }

    public static function smsLocked(string $phone): bool
    {
        $digits = self::digits($phone);
        return self::locked(self::smsFailKey($digits)) || self::locked('otp_fail:sms:any:' . $digits, 30);
    }

    private static function emailFailKey(int $userId): string
    {
        $request = request();
        return 'otp_fail:email:' . $userId . ':' . sha1($request ? (string) $request->ip() : '');
    }

    private static function smsFailKey(string $digits): string
    {
        $request = request();
        return 'otp_fail:sms:' . $digits . ':' . sha1($request ? (string) $request->ip() : '');
    }

    /**
     * The number was proven with an SMS code through verify_user. Valid for 15 minutes and for ONE later step (register or
     * forgot password), so sites on Twilio, which have no Firebase token, can still prove the number.
     */
    public static function markPhoneVerified(string $phone, ?string $purpose = null): void
    {
        // Keyed by the number AND by the device that proved it (address + browser / app agent): the marker used to be
        // keyed by the number alone, so anyone who knew the number could spend it for forgot_password within 15 minutes of
        // somebody else's OTP login. 10 minutes now.
        // $purpose ('sign_in' or 'forgot_password', sent by the app as `purpose`): the marker then works for that step only.
        // Without it (older apps) the marker works for either step, as before.
        Cache::put('sms_phone_verified:' . self::digits($phone), ['by' => self::requester(), 'purpose' => $purpose], now()->addMinutes(10));
    }

    public static function consumeVerifiedPhone(string $phone, ?string $purpose = null): bool
    {
        $key = 'sms_phone_verified:' . self::digits($phone);
        $marker = Cache::get($key);
        $owner = is_array($marker) ? ($marker['by'] ?? null) : $marker; // a plain string: marker made before purposes
        $boundTo = is_array($marker) ? ($marker['purpose'] ?? null) : null;
        // Not from the device that proved the number, or proved for another step: leave the marker alone and fall back to
        // the normal code check.
        if ($owner === null || !hash_equals((string) $owner, self::requester())) {
            return false;
        }
        // A marker made for one step works for that step only. One made without a purpose (an app that does not send it)
        // keeps working for either step, as before; the device binding above still applies to it.
        if ($boundTo !== null && $purpose !== null && $boundTo !== $purpose) {
            return false;
        }
        return Cache::pull($key) !== null;
    }

    private static function requester(): string
    {
        $request = request();
        return hash('sha256', ($request ? $request->ip() : '') . '|' . ($request ? (string) $request->userAgent() : ''));
    }

    private static function digits(string $phone): string
    {
        return preg_replace('/\D/', '', $phone);
    }

    private static function locked(string $failKey, int $max = self::MAX_FAILS): bool
    {
        return (int) Cache::get($failKey, 0) >= $max;
    }

    private static function fail(string $failKey): void
    {
        // The lock window starts at the first wrong try and is NOT pushed back by later ones: otherwise a stranger could
        // keep a victim's number locked for ever with one wrong code every few minutes. The counter rises atomically.
        // RateLimiter::hit sets the expiry together with the first count, so the key can never be left without one.
        \Illuminate\Support\Facades\RateLimiter::hit($failKey, self::LOCK_MINUTES * 60);
    }
}
