<?php

namespace App\Helpers;

use App\Helpers\Sms\Fast2SmsDriver;
use App\Helpers\Sms\Msg91Driver;
use App\Helpers\Sms\SmsDriverInterface;
use App\Helpers\Sms\TwilioDriver;
use App\Helpers\Sms\TwoFactorDriver;
use App\Jobs\SendSmsJob;
use App\Models\Setting;
use App\Models\SmsTemplate;
use App\Support\Background;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Central SMS sender (Settings > SMS Settings). One gateway is active at a time (setting `sms_gateway`, empty = SMS
 * off). Installs from before 4.0.5 only had Twilio: while `sms_gateway` was never saved, Twilio counts as active when
 * its old switch (`twilio_method`) is on.
 *
 * send()  - sends now and returns the result (OTP codes and "send test": the caller needs to know).
 * queue() - sends in the background (order, return and other updates): SendSmsJob on the "sms" queue.
 *
 * $context: ['type' => sms_templates.type, 'values' => ['[Customer Name]' => 'Asha', ...]]. DLT gateways (MSG91,
 * Fast2SMS, 2Factor) need the template's gateway id and its variables in template order; both are worked out here.
 */
class SmsHelper
{
    /** Gateway key => driver. Labels and settings keys are in SmsSettingsApiController::GATEWAYS. */
    public const DRIVERS = [
        'twilio' => TwilioDriver::class,
        'msg91' => Msg91Driver::class,
        'fast2sms' => Fast2SmsDriver::class,
        'twofactor' => TwoFactorDriver::class,
    ];

    public static function activeGateway(): string
    {
        $gateway = strtolower(trim((string) Setting::get_value('sms_gateway')));
        if ($gateway === '' && !Setting::where('variable', 'sms_gateway')->exists()) {
            return (string) Setting::get_value('twilio_method') === '1' ? 'twilio' : '';
        }
        return array_key_exists($gateway, self::DRIVERS) ? $gateway : '';
    }

    public static function enabled(): bool
    {
        return self::activeGateway() !== '';
    }

    public static function driver(): ?SmsDriverInterface
    {
        $class = self::DRIVERS[self::activeGateway()] ?? null;
        return $class ? new $class() : null;
    }

    /** Send now. Returns false when SMS is off or the gateway refused it (details in the log). */
    /** "+91 98765-43210", "91987..." or "++91987..." -> "+919876543210". */
    public static function normalizePhone(string $to): string
    {
        $digits = preg_replace('/\D/', '', $to);
        return $digits === '' ? '' : '+' . $digits;
    }

    public static function send(string $to, string $message, array $context = []): bool
    {
        $to = self::normalizePhone($to);
        $driver = self::driver();
        if (!$driver || $to === '') {
            return false;
        }
        return $driver->send($to, $message, self::gatewayContext($message, $context));
    }

    /** Send in the background. Nothing is queued when SMS is off. */
    public static function queue(string $to, string $message, array $context = []): void
    {
        $to = self::normalizePhone($to);
        if (!self::enabled() || $to === '' || trim($message) === '') {
            return;
        }
        // Settings > Notification Settings: SMS turned off for this event (by template type).
        if (!\App\Support\NotificationChannels::smsTypeEnabled($context['type'] ?? null)) {
            return;
        }
        Background::job(new SendSmsJob($to, $message, $context), Background::SMS);
    }

    /** Adds the active gateway's template id and the template variables (in template order) to the context. */
    public static function gatewayContext(string $message, array $context): array
    {
        $type = (string) ($context['type'] ?? '');
        $values = (array) ($context['values'] ?? []);
        $context['template_id'] = $context['template_id'] ?? null;
        $context['vars'] = $context['vars'] ?? [];
        if ($type === '') {
            return $context;
        }
        $template = SmsTemplate::where('type', $type)->first();
        if (!$template) {
            return $context;
        }
        if ($context['template_id'] === null && Schema::hasColumn('sms_templates', 'gateway_template_ids')) {
            $ids = is_array($template->gateway_template_ids) ? $template->gateway_template_ids : (json_decode((string) $template->gateway_template_ids, true) ?: []);
            $context['template_id'] = trim((string) ($ids[self::activeGateway()] ?? '')) ?: null;
        }
        if (empty($context['vars']) && $values) {
            preg_match_all('/\[[^\]]+\]/', (string) $template->message, $m);
            $context['vars'] = array_map(fn ($token) => (string) ($values[$token] ?? ''), $m[0]);
        }
        return $context;
    }

    /** Renders a template's [Placeholder] tokens. Returns '' when the type has no template. */
    public static function render(string $type, array $values): string
    {
        $message = (string) SmsTemplate::where('type', $type)->value('message');
        return $message === '' ? '' : strtr($message, array_map('strval', $values));
    }
}
