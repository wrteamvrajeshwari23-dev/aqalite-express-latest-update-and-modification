<?php

namespace App\Services;

use App\Models\Setting;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Verifies a Firebase Auth ID token on the server (signature, issuer, audience, expiry), so a phone
 * number can be treated as proven only when Firebase itself says so.
 */
class FirebaseIdTokenVerifier
{
    private const CERTS_URL = 'https://www.googleapis.com/robot/v1/metadata/x509/securetoken@system.gserviceaccount.com';

    /** Returns the verified claims, or null when the token is not valid for this project. */
    public static function verify(?string $idToken): ?array
    {
        $projectId = trim((string) Setting::get_value('projectId'));
        if ($idToken === null || $idToken === '' || $projectId === '') {
            return null;
        }
        try {
            $certs = self::certs();
            if (!$certs) {
                return null;
            }
            $keys = [];
            foreach ($certs as $kid => $pem) {
                $keys[$kid] = new Key($pem, 'RS256');
            }
            $claims = json_decode(json_encode(JWT::decode($idToken, $keys)), true);
        } catch (\Throwable $e) {
            Log::warning('Firebase ID token rejected: ' . $e->getMessage());
            return null;
        }
        if (($claims['aud'] ?? null) !== $projectId
            || ($claims['iss'] ?? null) !== 'https://securetoken.google.com/' . $projectId
            || empty($claims['sub'])) {
            return null;
        }
        return $claims;
    }

    /** True when the token proves ownership of this E.164 phone number (e.g. +919876543210). */
    public static function provesPhone(?string $idToken, string $e164Phone, ?int $maxAgeSeconds = null): bool
    {
        $claims = self::verify($idToken);
        if ($claims === null || !isset($claims['phone_number']) || !hash_equals((string) $claims['phone_number'], $e164Phone)) {
            return false;
        }
        // The sign-in itself must be recent: a token minted long ago (it stays valid for an hour) is not proof now.
        if ($maxAgeSeconds !== null && (!isset($claims['auth_time']) || (time() - (int) $claims['auth_time']) > $maxAgeSeconds)) {
            return false;
        }
        return true;
    }

    /** True when the token proves ownership of this email through the given Firebase sign-in provider. */
    public static function provesEmail(?string $idToken, string $email, string $provider): bool
    {
        $claims = self::verify($idToken);
        if ($claims === null || empty($claims['email']) || strcasecmp((string) $claims['email'], $email) !== 0) {
            return false;
        }
        $verified = filter_var($claims['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN);
        return $verified && (($claims['firebase']['sign_in_provider'] ?? '') === $provider);
    }

    private static function certs(): array
    {
        return Cache::remember('firebase_signing_certs', now()->addHour(), function () {
            $response = Http::timeout(5)->get(self::CERTS_URL);
            return $response->successful() ? (array) $response->json() : [];
        });
    }
}
