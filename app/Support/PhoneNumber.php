<?php

namespace App\Support;

use App\Models\Setting;

/**
 * Phone numbers in international form: "+" then the country code and the number, digits only (+916359302924).
 * Used for the store's support number, so every API returns it ready to dial or open in WhatsApp.
 */
class PhoneNumber
{
    /**
     * "+91 63593 02924", "0091-6359302924" and "6359302924" (with country code +91) all become "+916359302924".
     * A number without a country code gets $defaultCode (the store's country code when not given). Empty stays empty.
     */
    public static function international(?string $value, ?string $defaultCode = null): string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return '';
        }
        $digits = preg_replace('/\D/', '', $value);
        if ($digits === '') {
            return '';
        }
        if (str_starts_with($value, '+')) {
            return '+' . $digits;
        }
        if (str_starts_with($digits, '00') && strlen($digits) > 10) {
            return '+' . substr($digits, 2);
        }
        $code = preg_replace('/\D/', '', (string) ($defaultCode ?? Setting::get_value('country_code')));
        if ($code === '') {
            return $digits;
        }
        // A local number written with its trunk 0 (06359...) drops it after the country code.
        return '+' . $code . ltrim($digits, '0');
    }
}
