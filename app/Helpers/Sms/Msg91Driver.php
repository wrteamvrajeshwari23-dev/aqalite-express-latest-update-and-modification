<?php

namespace App\Helpers\Sms;

use App\Models\Setting;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * MSG91 Flow API (DLT). Every SMS type needs the MSG91 Flow / DLT template id (SMS Templates > gateway template ids);
 * the template's placeholders travel as Flow variables var1, var2, ... in the order they appear in the template.
 * Settings: msg91_auth_key, msg91_sender_id.
 */
class Msg91Driver implements SmsDriverInterface
{
    private const FLOW_URL = 'https://control.msg91.com/api/v5/flow/';

    public function send(string $to, string $message, array $context = []): bool
    {
        $authKey = trim((string) Setting::get_value('msg91_auth_key'));
        $sender = trim((string) Setting::get_value('msg91_sender_id'));
        $templateId = (string) ($context['template_id'] ?? '');
        if ($authKey === '') {
            Log::error('[SMS] MSG91: auth key missing.');
            return false;
        }
        if ($templateId === '') {
            Log::error('[SMS] MSG91: no DLT / Flow template id for SMS type "' . ($context['type'] ?? '?') . '".');
            return false;
        }
        $mobiles = preg_replace('/\D/', '', $to);
        if ($mobiles === '') {
            return false;
        }
        $recipient = ['mobiles' => $mobiles];
        foreach (array_values($context['vars'] ?? []) as $i => $value) {
            $recipient['var' . ($i + 1)] = is_scalar($value) ? (string) $value : json_encode($value);
        }
        $payload = ['template_id' => $templateId, 'short_url' => '0', 'recipients' => [$recipient]];
        if ($sender !== '') {
            $payload['sender'] = $sender;
        }
        try {
            $response = Http::timeout(15)->withHeaders(['authkey' => $authKey])->acceptJson()->asJson()->post(self::FLOW_URL, $payload);
            if (!$response->successful() || strtolower((string) $response->json('type')) === 'error') {
                Log::error('[SMS] MSG91 send failed', ['status' => $response->status(), 'body' => mb_substr($response->body(), 0, 500)]);
                return false;
            }
            return true;
        } catch (\Throwable $e) {
            Log::error('[SMS] MSG91 send failed: ' . $e->getMessage());
            return false;
        }
    }
}
