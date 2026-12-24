<?php

namespace App\Helpers;

use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Signature checks for payment-gateway callbacks. The callback routes are public (no CSRF, no login), so
 * without these anyone could POST "payment succeeded" for any order. Every check fails closed: a missing
 * secret, header or signature means the request is rejected.
 */
class WebhookSignature
{
    /**
     * Midtrans: signature_key = SHA512(order_id + status_code + gross_amount + server_key).
     */
    public static function midtrans(array $notification): bool
    {
        $serverKey = (string) Setting::get_value('midtrans_server_key');
        $signature = (string) ($notification['signature_key'] ?? '');

        if ($serverKey === '' || $signature === '') {
            return self::reject('Midtrans', 'missing server key or signature_key');
        }

        $expected = hash(
            'sha512',
            ($notification['order_id'] ?? '') . ($notification['status_code'] ?? '') . ($notification['gross_amount'] ?? '') . $serverKey
        );

        return hash_equals($expected, strtolower($signature)) || self::reject('Midtrans', 'signature mismatch');
    }

    /**
     * Cashfree: x-webhook-signature = base64(HMAC-SHA256(x-webhook-timestamp + raw body, secret key)).
     * Requests older than 10 minutes are rejected to stop replays.
     */
    public static function cashfree(Request $request): bool
    {
        $secret = (string) Setting::get_value('cashfree_secret_key');
        $signature = (string) $request->header('x-webhook-signature', '');
        $timestamp = (string) $request->header('x-webhook-timestamp', '');

        if ($secret === '' || $signature === '' || $timestamp === '') {
            return self::reject('Cashfree', 'missing secret, signature or timestamp');
        }

        if (ctype_digit($timestamp)) {
            $ts = (int) $timestamp > 9999999999 ? (int) ((int) $timestamp / 1000) : (int) $timestamp;
            if (abs(time() - $ts) > 600) {
                return self::reject('Cashfree', 'timestamp outside the allowed window');
            }
        }

        $expected = base64_encode(hash_hmac('sha256', $timestamp . $request->getContent(), $secret, true));

        return hash_equals($expected, $signature) || self::reject('Cashfree', 'signature mismatch');
    }

    /**
     * Razorpay: X-Razorpay-Signature = HMAC-SHA256 (hex) of the raw request body with the webhook secret set in the
     * Razorpay dashboard (not the API secret key).
     */
    public static function razorpay(Request $request): bool
    {
        $secret = (string) Setting::get_value('razorpay_webhook_secret_key');
        $signature = (string) $request->header('X-Razorpay-Signature', '');

        if ($secret === '' || $signature === '') {
            return self::reject('Razorpay', 'missing webhook secret or signature');
        }

        return hash_equals(hash_hmac('sha256', $request->getContent(), $secret), $signature)
            || self::reject('Razorpay', 'signature mismatch');
    }

    /**
     * PayTabs: Signature header = HMAC-SHA256 (hex) of the raw request body with the profile's server key.
     */
    public static function paytabs(Request $request): bool
    {
        $secret = (string) Setting::get_value('paytabs_secret_key');
        $signature = (string) ($request->header('Signature') ?? $request->header('signature') ?? '');

        if ($secret === '' || $signature === '') {
            Log::warning('PayTabs webhook missing data', [
                'has_secret' => $secret !== '',
                'has_signature_header' => $signature !== '',
                'content_length' => strlen($request->getContent()),
                'header_names' => array_keys($request->headers->all()),
            ]);
            return self::reject('PayTabs', 'missing server key or Signature header');
        }

        $expected = hash_hmac('sha256', $request->getContent(), $secret);

        if (hash_equals($expected, strtolower($signature))) {
            return true;
        }

        // Diagnostics only: no secrets, just enough to tell a wrong key from a different signing format.
        Log::warning('PayTabs webhook signature mismatch', [
            'content_length' => strlen($request->getContent()),
            'content_type' => $request->header('Content-Type'),
            'received_len' => strlen($signature),
            'received_prefix' => substr($signature, 0, 6),
            'expected_len' => strlen($expected),
            'expected_prefix' => substr($expected, 0, 6),
            'secret_len' => strlen($secret),
            'secret_has_whitespace' => $secret !== trim($secret),
            'header_names' => array_keys($request->headers->all()),
        ]);

        return self::reject('PayTabs', 'signature mismatch');
    }

    private static function reject(string $gateway, string $reason): bool
    {
        Log::warning("$gateway webhook rejected: $reason");
        return false;
    }
}
