<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Server-side check of an iOS in-app purchase receipt with Apple (verifyReceipt). The app sends the base64 receipt; the
 * shared secret of the app (App Store Connect > the app > App Information > App-Specific Shared Secret) is stored in the
 * `ios_iap_shared_secret` setting. Without that secret nothing is verified and the purchase is refused.
 *
 * It answers the purchase line that matches the transaction id the app claims, or null when the receipt is not valid, the
 * line is not in it, it belongs to another app, or the subscription has expired.
 */
class AppleReceiptVerifier
{
    private const PRODUCTION = 'https://buy.itunes.apple.com/verifyReceipt';
    private const SANDBOX = 'https://sandbox.itunes.apple.com/verifyReceipt';

    /** @return array{product_id:string,transaction_id:string,original_transaction_id:string,expires_ms:?int}|null */
    public static function verify(string $receiptData, string $transactionId): ?array
    {
        $secret = trim((string) Setting::get_value('ios_iap_shared_secret'));
        if ($secret === '' || $receiptData === '' || $transactionId === '') {
            return null;
        }
        $payload = ['receipt-data' => $receiptData, 'password' => $secret, 'exclude-old-transactions' => true];

        $answer = self::call(self::PRODUCTION, $payload);
        // 21007: a sandbox receipt sent to production (TestFlight / review). Only allowed outside production.
        if (($answer['status'] ?? null) === 21007 && config('app.env') !== 'production') {
            $answer = self::call(self::SANDBOX, $payload);
        }
        if (!is_array($answer) || (int) ($answer['status'] ?? -1) !== 0) {
            Log::warning('Apple receipt not valid', ['status' => $answer['status'] ?? null]);
            return null;
        }

        $bundle = trim((string) Setting::get_value('ios_iap_bundle_id'));
        if ($bundle !== '' && (string) ($answer['receipt']['bundle_id'] ?? '') !== $bundle) {
            Log::warning('Apple receipt is for another app', ['bundle' => $answer['receipt']['bundle_id'] ?? null]);
            return null;
        }

        $lines = array_merge((array) ($answer['latest_receipt_info'] ?? []), (array) ($answer['receipt']['in_app'] ?? []));
        foreach ($lines as $line) {
            if ((string) ($line['transaction_id'] ?? '') !== $transactionId) {
                continue;
            }
            $expires = isset($line['expires_date_ms']) ? (int) $line['expires_date_ms'] : null;
            if ($expires !== null && $expires < (int) (microtime(true) * 1000)) {
                return null; // an expired subscription is not a purchase
            }
            if (!empty($line['cancellation_date_ms'])) {
                return null; // refunded by Apple
            }
            return [
                'product_id' => (string) ($line['product_id'] ?? ''),
                'transaction_id' => $transactionId,
                'original_transaction_id' => (string) ($line['original_transaction_id'] ?? $transactionId),
                'expires_ms' => $expires,
            ];
        }
        return null;
    }

    private static function call(string $url, array $payload): ?array
    {
        try {
            $response = Http::timeout(20)->acceptJson()->post($url, $payload);
            return $response->successful() ? $response->json() : null;
        } catch (\Throwable $e) {
            Log::error('Apple receipt check failed: ' . $e->getMessage());
            return null;
        }
    }
}
