<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * System Status: health checks for the server and integrations (scheduler, queue, storage, disk,
 * mail, SMS, Firebase, versions, environment). Each check is {key, title, status, detail, fix?}
 * with status ok | warn | error. Never returns secrets, only whether they are set.
 */
class SystemStatusApiController extends Controller
{
    public function index()
    {
        $roleId = (int) (auth()->user()->role_id ?? 0);
        if (in_array($roleId, [Role::$roleSeller, Role::$roleDeliveryBoy], true)) {
            return CommonHelper::responseError('unauthorized_access_2');
        }
        // The health report (environment, scheduler, mail and gateway checks) is for the Super Admin, the built-in
        // Admin and roles that may open Store Settings; a custom role with no permission used to read it.
        if (!in_array($roleId, [Role::$roleSuperAdmin, Role::$roleAdmin], true)
            && !in_array('manage_store_settings', (array) (auth()->user()->allPermissions ?? []), true)) {
            return CommonHelper::responseError('unauthorized_access_2');
        }

        $settings = Setting::query()->pluck('value', 'variable')->map(fn ($v) => is_string($v) ? trim($v) : $v);
        $filled = fn (string $k) => isset($settings[$k]) && $settings[$k] !== '' && $settings[$k] !== 'undefined' && $settings[$k] !== 'null';

        $checks = [];
        $add = function (string $key, string $title, string $status, string $detail, ?string $fix = null, bool $local = false) use (&$checks) {
            $checks[] = compact('key', 'title', 'status', 'detail') + ['fix' => $fix, 'local' => $local];
        };

        // Running on this machine (localhost, 127.0.0.1, *.test, *.localhost or APP_ENV=local): checks that only
        // matter on a live server count as OK, marked "local", with what to do before going live.
        $reqHostOnly = strtolower((string) request()->getHost());
        $isLocal = in_array($reqHostOnly, ['localhost', '127.0.0.1', '::1', '[::1]'], true)
            || str_ends_with($reqHostOnly, '.test') || str_ends_with($reqHostOnly, '.localhost')
            || config('app.env') === 'local';

        // Scheduler: the schedule writes Cache 'scheduler_last_run' every minute.
        $last = Cache::get('scheduler_last_run');
        if (!$last && $isLocal) {
            $add('scheduler', 'Scheduler', 'ok', __('status_scheduler_local'), null, true);
        } elseif (!$last) {
            $add('scheduler', 'Scheduler', 'error', __('status_scheduler_none'));
        } else {
            $ago = now()->diffInMinutes(\Carbon\Carbon::parse($last));
            $add('scheduler', 'Scheduler', $ago <= 5 ? 'ok' : 'warn',
                $ago > 5
                    ? __('status_scheduler_late', ['time' => \Carbon\Carbon::parse($last)->diffForHumans()])
                    : __('status_scheduler_last', ['time' => \Carbon\Carbon::parse($last)->diffForHumans()]));
        }

        // Queue
        $connection = config('queue.default');
        $pending = Schema::hasTable('jobs') ? DB::table('jobs')->count() : null;
        $failed = Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->count() : null;
        $queueDetail = __('status_queue_driver', ['driver' => $connection])
            . ($pending !== null ? ' · ' . __('status_queue_pending', ['count' => $pending]) : '')
            . ($failed !== null ? ' · ' . __('status_queue_failed', ['count' => $failed]) : '');
        $queueStatus = ($failed ?? 0) > 0 ? 'warn' : 'ok';
        if ($connection === 'sync') {
            $queueDetail .= '. ' . __('status_queue_sync');
        }
        $add('queue', 'Queue', $queueStatus, $queueDetail);

        // Storage symlink
        $link = public_path('storage');
        $target = storage_path('app/public');
        $linkOk = is_link($link) ? realpath($link) === realpath($target) : false;
        $add('storage_link', 'Storage link', $linkOk ? 'ok' : 'error',
            $linkOk ? __('status_storage_link_ok') : __('status_storage_link_bad'));

        // Disk space
        $free = @disk_free_space(storage_path());
        $total = @disk_total_space(storage_path());
        if ($free !== false && $total) {
            $pct = $free / $total * 100;
            $add('disk', 'Free disk space', $pct < 5 ? 'error' : ($pct < 15 ? 'warn' : 'ok'),
                __('status_disk_free', ['free' => $this->bytes($free), 'total' => $this->bytes($total), 'percent' => round($pct)]));
        } else {
            $add('disk', 'Free disk space', 'warn', __('status_disk_unreadable'));
        }

        // Writable folders
        $notWritable = array_keys(array_filter(['storage' => storage_path(), 'bootstrap/cache' => base_path('bootstrap/cache')],
            fn ($p) => !is_writable($p)));
        $add('writable', 'Writable folders', $notWritable ? 'error' : 'ok',
            $notWritable ? __('status_writable_bad', ['folders' => implode(', ', $notWritable)]) : __('status_writable_ok'));

        // Mail
        $mailOk = $filled('smtp_host') && filter_var($settings['smtp_from_mail'] ?? '', FILTER_VALIDATE_EMAIL);
        $add('mail', 'Mail (SMTP)', $mailOk || $isLocal ? 'ok' : 'warn',
            $mailOk ? __('status_mail_ok')
                : ($isLocal ? __('status_mail_local')
                    : __('status_mail_missing')),
            '/store_settings?section=smtp_mail_setting', !$mailOk && $isLocal);

        // SMS: the active gateway (Twilio, MSG91, Fast2SMS or 2Factor) and its credentials.
        $gateway = \App\Helpers\SmsHelper::activeGateway();
        $smsOn = $gateway !== '';
        $smsSet = match ($gateway) {
            'twilio' => $filled('twilio_sid') && $filled('twilio_auth_token') && $filled('twilio_phone_number'),
            'msg91' => $filled('msg91_auth_key'),
            'fast2sms' => $filled('fast2sms_api_key'),
            'twofactor' => $filled('twofactor_api_key') && $filled('twofactor_sender_id'),
            default => false,
        };
        $smsLocalOk = !$smsSet && !$smsOn && $isLocal;
        $add('sms', 'SMS', $smsSet || $smsLocalOk ? 'ok' : ($smsOn ? 'error' : 'warn'),
            $smsSet ? __('status_sms_ok')
                : ($smsOn ? __('status_sms_missing')
                    : ($isLocal ? __('status_sms_local') : __('status_sms_off'))),
            '/sms-settings', $smsLocalOk);

        // Firebase
        $fbKeys = array_filter(['firebase_apiKey', 'projectId', 'appId', 'messagingSenderId'], fn ($k) => !$filled($k));
        $fbFile = is_file(base_path('config/firebase.json'));
        $add('firebase', 'Firebase', !$fbKeys && $fbFile ? 'ok' : 'warn',
            !$fbKeys && $fbFile ? __('status_firebase_ok')
                : trim(($fbKeys ? __('status_firebase_missing_keys', ['keys' => implode(', ', $fbKeys)]) . ' ' : '') . (!$fbFile ? __('status_firebase_missing_file') : '')) . ' ' . __('status_firebase_needed'),
            '/firebase-settings');

        // Versions
        $add('php', 'PHP version', version_compare(PHP_VERSION, '8.2', '>=') ? 'ok' : 'error', PHP_VERSION);
        $add('laravel', 'Laravel version', 'ok', app()->version());

        // Environment
        $env = config('app.env');
        $debug = (bool) config('app.debug');
        $add('environment', 'Environment', $debug && $env === 'production' ? 'error' : ($debug && !$isLocal ? 'warn' : 'ok'),
            'APP_ENV=' . $env . ' · APP_DEBUG=' . ($debug ? 'true' : 'false')
            . ($debug ? '. ' . ($env === 'production' ? __('status_env_debug_live') : __('status_env_debug_local')) : '.'),
            null, $debug && $env !== 'production' && $isLocal);

        // APP_URL vs the address in use
        $appHost = parse_url((string) config('app.url'), PHP_URL_HOST) . (($p = parse_url((string) config('app.url'), PHP_URL_PORT)) ? ':' . $p : '');
        $reqHost = request()->getHttpHost();
        $urlMatches = strcasecmp($appHost, $reqHost) === 0;
        $appHostOnly = strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));
        $bothLocal = $isLocal && in_array($appHostOnly, ['localhost', '127.0.0.1', '::1'], true);
        $add('app_url', 'App URL', $urlMatches || $bothLocal ? 'ok' : 'warn',
            $urlMatches ? __('status_app_url_ok', ['host' => $reqHost])
                : ($bothLocal ? __('status_app_url_local', ['url' => config('app.url'), 'host' => $reqHost])
                    : __('status_app_url_bad', ['url' => config('app.url'), 'host' => $reqHost])),
            null, !$urlMatches && $bothLocal);

        // Cache driver
        $cache = config('cache.default');
        $add('cache', 'Cache driver', 'ok', $cache);

        // Timezone setting
        $add('timezone', 'Time zone', $filled('system_timezone') ? 'ok' : 'warn',
            $filled('system_timezone') ? (string) $settings['system_timezone'] : __('status_timezone_unset', ['timezone' => config('app.timezone')]),
            '/store_settings?section=regional_setting');

        $summary = ['ok' => 0, 'warn' => 0, 'error' => 0, 'local' => $isLocal];
        foreach ($checks as $c) {
            $summary[$c['status']]++;
        }

        return CommonHelper::responseWithData(['checks' => $checks, 'summary' => $summary, 'checked_at' => now()->toDateTimeString()]);
    }

    private function bytes($b): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $i = 0;
        while ($b >= 1024 && $i < count($units) - 1) {
            $b /= 1024;
            $i++;
        }
        return round($b, 1) . ' ' . $units[$i];
    }
}
