<?php

namespace App\Helpers\Sms;

use App\Models\Setting;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * 2Factor (2factor.in) transactional SMS (DLT). Needs the DLT template NAME for every SMS type; the template's
 * variables go as VAR1, VAR2, ... in the order they appear. Settings: twofactor_api_key, twofactor_sender_id.
 */
class TwoFactorDriver implements SmsDriverInterface
{
    private const URL = 'https://2factor.in/API/V1/%s/ADDON_SERVICES/SEND/TSMS';

    public function send(string $to, string $message, array $context = []): bool
    {
        $apiKey = trim((string) Setting::get_value('twofactor_api_key'));
        $templateName = (string) ($context['template_id'] ?? '');
        if ($apiKey === '') {
            Log::error('[SMS] 2Factor: API key missing.');
            return false;
        }
        if ($templateName === '') {
            Log::error('[SMS] 2Factor: no DLT template name for SMS type "' . ($context['type'] ?? '?') . '".');
            return false;
        }
        $number = preg_replace('/\D/', '', $to);
        if ($number === '') {
            return false;
        }
        $params = ['From' => trim((string) Setting::get_value('twofactor_sender_id')), 'To' => $number, 'TemplateName' => $templateName];
        foreach (array_values($context['vars'] ?? []) as $i => $value) {
            $params['VAR' . ($i + 1)] = is_scalar($value) ? (string) $value : json_encode($value);
        }
        try {
            $response = Http::timeout(15)->acceptJson()->asForm()->post(sprintf(self::URL, rawurlencode($apiKey)), $params);
            if (!$response->successful() || strtolower((string) $response->json('Status')) !== 'success') {
                Log::error('[SMS] 2Factor send failed', ['status' => $response->status(), 'body' => mb_substr($response->body(), 0, 500)]);
                return false;
            }
            return true;
        } catch (\Throwable $e) {
            Log::error('[SMS] 2Factor send failed: ' . $e->getMessage());
            return false;
        }
    }
}
