<?php

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Support\Facades\Crypt;

/**
 * Encrypted at rest like Laravel's "encrypted" cast, but a value that can no longer be decrypted (APP_KEY changed)
 * reads as null instead of throwing, so one stale secret never breaks a whole page.
 */
class SafeEncrypted implements CastsAttributes
{
    public function get($model, string $key, $value, array $attributes)
    {
        if ($value === null || $value === '') {
            return $value;
        }
        try {
            return Crypt::decryptString($value);
        } catch (\Throwable $e) {
            return null;
        }
    }

    public function set($model, string $key, $value, array $attributes)
    {
        return ($value === null || $value === '') ? $value : Crypt::encryptString((string) $value);
    }
}
