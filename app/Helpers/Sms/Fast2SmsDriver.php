<?php

namespace App\Helpers\Sms;

use App\Models\Setting;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Fast2SMS (India). With a DLT message id for the SMS type it uses the DLT route (sender id + template id + the
 * template's variables joined by "|"); without one it sends the rendered text on the Quick route.
 * Settings: fast2sms_api_key, fast2sms_sender_id. Domestic routes take 10-digit numbers, so +91 is removed.
 */
class Fast2SmsDriver implements SmsDriverInterface
{
    private const URL = 'https://www.fast2sms.com/dev/bulkV2';

    public function send(string $to, string $message, array $context = []): bool
    {
        $apiKey = trim((string) Setting::get_value('fast2sms_api_key'));
        if ($apiKey === '') {
            Log::error('[SMS] Fast2SMS: API key missing.');
            return false;
        }
        $number = preg_replace('/\D/', '', $to);
        if (strlen($number) === 12 && str_starts_with($number, '91')) {
            $number = substr($number, 2);
        }
        if ($number === '') {
            return false;
        }
        $templateId = (string) ($context['template_id'] ?? '');
        if ($templateId !== '') {
            $vars = array_map(fn ($v) => is_scalar($v) ? (string) $v : json_encode($v), array_values($context['vars'] ?? []));
            $params = ['route' => 'dlt', 'sender_id' => trim((string) Setting::get_value('fast2sms_sender_id')), 'message' => $templateId,
                'variables_values' => implode('|', $vars), 'numbers' => $number, 'flash' => '0'];
        } else {
            if ($message === '') {
                return false;
            }
            $params = ['route' => 'q', 'message' => $message, 'language' => 'english', 'numbers' => $number, 'flash' => '0'];
        }
        try {
            $response = Http::timeout(15)->withHeaders(['authorization' => $apiKey])->acceptJson()->asForm()->post(self::URL, $params);
            if (!$response->successful() || !($response->json('return') ?? false)) {
                Log::error('[SMS] Fast2SMS send failed', ['status' => $response->status(), 'body' => mb_substr($response->body(), 0, 500)]);
                return false;
            }
            return true;
        } catch (\Throwable $e) {
            Log::error('[SMS] Fast2SMS send failed: ' . $e->getMessage());
            return false;
        }
    }
}
