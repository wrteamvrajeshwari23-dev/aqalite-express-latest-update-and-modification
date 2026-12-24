<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Server-side check of a Google Play subscription purchase (Google Play Developer API, purchases.subscriptionsv2.get).
 * The app sends the purchase token. Settings:
 *   - `play_package_name`          the app's package name (applicationId)
 *   - `play_service_account_json`  the service account key (JSON) with access to the Play Console ("View financial data")
 * Without either one nothing is verified and the purchase is refused.
 *
 * It answers the line of the purchase (product id, order id), or null when the token is not valid, the subscription is
 * not active (expired, cancelled and past its end, on hold, paused, pending) or it is another app's.
 */
class GooglePlayReceiptVerifier
{
    private const SCOPE = 'https://www.googleapis.com/auth/androidpublisher';
    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';
    private const API = 'https://androidpublisher.googleapis.com/androidpublisher/v3/applications/%s/purchases/subscriptionsv2/tokens/%s';

    /** Subscription states that give the customer access. */
    private const ACTIVE = ['SUBSCRIPTION_STATE_ACTIVE', 'SUBSCRIPTION_STATE_IN_GRACE_PERIOD'];

    /** @return array{product_id:string,order_id:string,token_key:string,expires_ms:?int}|null */
    public static function verify(string $purchaseToken): ?array
    {
        $package = trim((string) Setting::get_value('play_package_name'));
        $purchaseToken = trim($purchaseToken);
        if ($package === '' || $purchaseToken === '' || strlen($purchaseToken) > 2000) {
            return null;
        }
        $access = self::accessToken();
        if (!$access) {
            return null;
        }
        try {
            $response = Http::timeout(20)->withToken($access)->acceptJson()
                ->get(sprintf(self::API, rawurlencode($package), rawurlencode($purchaseToken)));
        } catch (\Throwable $e) {
            Log::error('Google Play check failed: ' . $e->getMessage());
            return null;
        }
        if (!$response->successful()) {
            Log::warning('Google Play purchase not valid', ['status' => $response->status()]);
            return null;
        }
        $answer = (array) $response->json();
        if (!in_array((string) ($answer['subscriptionState'] ?? ''), self::ACTIVE, true)) {
            return null;
        }
        // A test purchase from a licence tester is accepted only outside production.
        if (isset($answer['testPurchase']) && config('app.env') === 'production') {
            return null;
        }
        $line = (array) (($answer['lineItems'][0] ?? []));
        $expires = !empty($line['expiryTime']) ? (int) (strtotime((string) $line['expiryTime']) * 1000) : null;
        if ($expires !== null && $expires < (int) (microtime(true) * 1000)) {
            return null;
        }
        return [
            'product_id' => (string) ($line['productId'] ?? ''),
            'order_id' => (string) ($answer['latestOrderId'] ?? ''),
            'token_key' => 'play:' . hash('sha256', $purchaseToken),
            'expires_ms' => $expires,
        ];
    }

    /** OAuth access token of the service account (signed JWT, kept for under an hour). */
    private static function accessToken(): ?string
    {
        $key = json_decode((string) Setting::get_value('play_service_account_json'), true);
        if (!is_array($key) || empty($key['client_email']) || empty($key['private_key'])) {
            return null;
        }
        $cacheKey = 'play_access_' . md5($key['client_email']);
        $cached = Cache::get($cacheKey);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }
        $b64 = fn ($v) => rtrim(strtr(base64_encode($v), '+/', '-_'), '=');
        $now = time();
        $unsigned = $b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])) . '.' . $b64(json_encode([
            'iss' => $key['client_email'], 'scope' => self::SCOPE, 'aud' => self::TOKEN_URL, 'iat' => $now, 'exp' => $now + 3600,
        ]));
        $signature = '';
        if (!openssl_sign($unsigned, $signature, $key['private_key'], OPENSSL_ALGO_SHA256)) {
            Log::error('Google Play: service account key cannot sign');
            return null;
        }
        try {
            $response = Http::timeout(20)->asForm()->post(self::TOKEN_URL, [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $unsigned . '.' . $b64($signature),
            ]);
        } catch (\Throwable $e) {
            Log::error('Google Play token request failed: ' . $e->getMessage());
            return null;
        }
        $token = $response->successful() ? (string) $response->json('access_token') : '';
        if ($token === '') {
            Log::warning('Google Play token refused', ['status' => $response->status()]);
            return null;
        }
        Cache::put($cacheKey, $token, 3000);
        return $token;
    }
}
