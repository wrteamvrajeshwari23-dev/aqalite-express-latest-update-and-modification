<?php

namespace App\Helpers\Sms;

use App\Models\Setting;
use Illuminate\Support\Facades\Log;
use Twilio\Rest\Client;

/** Twilio plain-text SMS. Settings: twilio_sid, twilio_auth_token, twilio_phone_number. */
class TwilioDriver implements SmsDriverInterface
{
    public function send(string $to, string $message, array $context = []): bool
    {
        if ($to === '' || $message === '') {
            return false;
        }
        $sid = trim((string) Setting::get_value('twilio_sid'));
        $token = trim((string) Setting::get_value('twilio_auth_token'));
        $from = trim((string) Setting::get_value('twilio_phone_number'));
        if ($sid === '' || $sid === 'null' || $token === '' || $from === '') {
            Log::error('[SMS] Twilio: SID, auth token or phone number missing.');
            return false;
        }
        try {
            (new Client($sid, $token))->messages->create($to, ['from' => $from, 'body' => $message]);
            return true;
        } catch (\Throwable $e) {
            Log::error('[SMS] Twilio send failed: ' . $e->getMessage());
            return false;
        }
    }
}
