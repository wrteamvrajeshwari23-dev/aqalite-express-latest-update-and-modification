<?php

namespace App\Support;

use App\Models\Setting;
use App\Services\LanguageService;
use Carbon\Carbon;

/**
 * Maintenance mode of the website and the apps (Settings > Maintenance Mode).
 *
 * The on/off flags and the per-language messages are the settings the clients already read from their settings
 * endpoints (website_mode, app_mode_customer, app_mode_seller, app_mode_delivery_boy and their *_remark JSON), so
 * existing website / app builds keep working. The optional schedule of each channel is kept in one extra settings
 * row, `maintenance_schedule` = {"<channel>": {"start": "Y-m-d H:i", "end": "Y-m-d H:i"}} (store time zone).
 *
 * State of a channel (effective(), also used on read so a missed cron run never leaves a channel down):
 *   start set and not reached yet       -> live, status "scheduled"
 *   end set and reached                 -> live
 *   start set and reached               -> under maintenance
 *   otherwise                           -> the saved flag
 * `maintenance:apply` (every minute) writes the flag at start (and drops start) and at end (and drops the schedule).
 */
class MaintenanceMode
{
    public const SCHEDULE_KEY = 'maintenance_schedule';
    public const MESSAGE_MAX = 500;

    /** channel => [flag setting, message setting] */
    public const CHANNELS = [
        'web' => ['website_mode', 'website_mode_remark'],
        'customer_app' => ['app_mode_customer', 'app_mode_customer_remark'],
        'seller_app' => ['app_mode_seller', 'app_mode_seller_remark'],
        'delivery_boy_app' => ['app_mode_delivery_boy', 'app_mode_delivery_boy_remark'],
    ];

    public static function schedules(): array
    {
        $decoded = json_decode((string) Setting::get_value(self::SCHEDULE_KEY), true);
        $out = [];
        foreach (array_keys(self::CHANNELS) as $channel) {
            $row = is_array($decoded[$channel] ?? null) ? $decoded[$channel] : [];
            $out[$channel] = [
                'start' => self::cleanDate($row['start'] ?? null),
                'end' => self::cleanDate($row['end'] ?? null),
            ];
        }
        return $out;
    }

    public static function saveSchedules(array $schedules): void
    {
        $clean = [];
        foreach (array_keys(self::CHANNELS) as $channel) {
            $start = self::cleanDate($schedules[$channel]['start'] ?? null);
            $end = self::cleanDate($schedules[$channel]['end'] ?? null);
            if ($start || $end) {
                $clean[$channel] = ['start' => $start, 'end' => $end];
            }
        }
        Setting::set_value(self::SCHEDULE_KEY, json_encode((object) $clean, JSON_UNESCAPED_SLASHES));
    }

    /** 'Y-m-d H:i' or null. */
    public static function cleanDate($value): ?string
    {
        if (!is_string($value) || trim($value) === '') {
            return null;
        }
        try {
            return Carbon::parse(str_replace('T', ' ', trim($value)))->format('Y-m-d H:i');
        } catch (\Throwable $e) {
            return null;
        }
    }

    public static function flag(string $channel): bool
    {
        return (string) Setting::get_value(self::CHANNELS[$channel][0]) === '1';
    }

    /** Saved messages {lang code: text}, empty and junk values dropped. */
    public static function messages(string $channel): array
    {
        $decoded = json_decode((string) Setting::get_value(self::CHANNELS[$channel][1]), true);
        if (!is_array($decoded)) {
            return [];
        }
        $out = [];
        foreach ($decoded as $code => $text) {
            if (is_string($code) && is_string($text) && trim($text) !== '' && trim($text) !== '[]') {
                $out[$code] = $text;
            }
        }
        return $out;
    }

    /** ['enabled' => bool, 'status' => live|maintenance|scheduled, 'start', 'end'] for now (or $now). */
    public static function state(string $channel, ?Carbon $now = null, ?array $schedules = null): array
    {
        $now = $now ?: Carbon::now();
        $schedule = ($schedules ?? self::schedules())[$channel] ?? ['start' => null, 'end' => null];
        $start = $schedule['start'] ? Carbon::parse($schedule['start']) : null;
        $end = $schedule['end'] ? Carbon::parse($schedule['end']) : null;

        if ($start && $now->lt($start)) {
            $enabled = false;
            $status = 'scheduled';
        } elseif ($end && $now->gte($end)) {
            $enabled = false;
            $status = 'live';
        } else {
            $enabled = $start ? true : self::flag($channel);
            $status = $enabled ? 'maintenance' : 'live';
        }

        return [
            'enabled' => $enabled,
            'status' => $status,
            'start' => $schedule['start'],
            'end' => $schedule['end'],
        ];
    }

    public static function isDown(string $channel): bool
    {
        return self::state($channel)['enabled'];
    }

    /** Message in the request language, else the default language, else any saved one. */
    public static function message(string $channel): string
    {
        $messages = self::messages($channel);
        if (!$messages) {
            return '';
        }
        $lang = LanguageService::getCurrentCode() ?: 'en';
        $service = app(LanguageService::class);
        $default = $service->getDefaultLanguage();
        $defaultCode = ($default ? $service->getLanguageCode($default->id) : null) ?: 'en';
        return (string) ($messages[$lang] ?? $messages[$defaultCode] ?? reset($messages));
    }

    /** Object added to the clients' settings answers. */
    public static function publicInfo(string $channel): array
    {
        $state = self::state($channel);
        return [
            'enabled' => $state['enabled'] ? 1 : 0,
            'message' => $state['enabled'] ? self::message($channel) : '',
            'start' => $state['status'] === 'scheduled' ? $state['start'] : null,
            'end' => $state['end'],
        ];
    }

    /**
     * Write the flags the schedule calls for (maintenance:apply). Returns [channel => 'on'|'off'] of what changed.
     */
    public static function apply(?Carbon $now = null): array
    {
        $now = $now ?: Carbon::now();
        $schedules = self::schedules();
        $changes = [];
        $dirty = false;

        foreach (array_keys(self::CHANNELS) as $channel) {
            $start = $schedules[$channel]['start'];
            $end = $schedules[$channel]['end'];
            if ($end && $now->gte(Carbon::parse($end))) {
                if (self::flag($channel)) {
                    Setting::set_value(self::CHANNELS[$channel][0], '0');
                    $changes[$channel] = 'off';
                }
                $schedules[$channel] = ['start' => null, 'end' => null];
                $dirty = true;
            } elseif ($start && $now->gte(Carbon::parse($start))) {
                if (!self::flag($channel)) {
                    Setting::set_value(self::CHANNELS[$channel][0], '1');
                    $changes[$channel] = 'on';
                }
                $schedules[$channel]['start'] = null;
                $dirty = true;
            }
        }

        if ($dirty) {
            self::saveSchedules($schedules);
        }
        Setting::flushCache();

        return $changes;
    }
}
