<?php

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;

/**
 * A one-time code kept encrypted with a key derived from the app key (EM-62): a reader of the users table cannot use the
 * e-mail codes. Reads give the plain code back (a resend sends the live code again, so a stranger asking for codes cannot
 * replace the one the owner holds). AES-256-GCM, compact on purpose: the column is varchar(191) and Laravel's own
 * encrypter output (about 200 characters) does not fit. A code saved in plain text before this cast existed is read as
 * it is and is replaced by the next code (10 minutes at most).
 */
class SealedCode implements CastsAttributes
{
    private const PREFIX = 'v1:';

    private static function key(): string
    {
        return hash('sha256', 'email-code|' . (string) config('app.key'), true);
    }

    public function get($model, string $key, $value, array $attributes)
    {
        if ($value === null || $value === '') {
            return $value;
        }
        $value = (string) $value;
        if (!str_starts_with($value, self::PREFIX)) {
            return $value; // old plain-text code
        }
        $raw = base64_decode(strtr(substr($value, strlen(self::PREFIX)), '-_', '+/'), true);
        if ($raw === false || strlen($raw) < 29) {
            return null;
        }
        $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
        return $plain === false ? null : $plain; // wrong key (APP_KEY changed): unusable, the user asks for a new code
    }

    public function set($model, string $key, $value, array $attributes)
    {
        if ($value === null || $value === '') {
            return null;
        }
        $iv = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt((string) $value, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag, '', 16);
        return self::PREFIX . rtrim(strtr(base64_encode($iv . $tag . $cipher), '+/', '-_'), '=');
    }
}
