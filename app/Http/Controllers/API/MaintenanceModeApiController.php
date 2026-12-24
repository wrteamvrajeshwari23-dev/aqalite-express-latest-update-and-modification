<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\Setting;
use App\Services\LanguageService;
use App\Support\MaintenanceMode;
use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * Settings > Maintenance Mode: website, customer app, seller app and delivery boy app (App\Support\MaintenanceMode).
 * Same access as System Status: Super Admin, the built-in Admin and roles holding manage_store_settings.
 */
class MaintenanceModeApiController extends Controller
{
    private function allowed(): bool
    {
        $user = auth()->user();
        $roleId = (int) ($user->role_id ?? 0);
        if (in_array($roleId, [Role::$roleSeller, Role::$roleDeliveryBoy], true)) {
            return false;
        }
        return in_array($roleId, [Role::$roleSuperAdmin, Role::$roleAdmin], true)
            || in_array('manage_store_settings', (array) ($user->allPermissions ?? []), true);
    }

    public function show()
    {
        if (!$this->allowed()) {
            return CommonHelper::responseError('unauthorized_access_2');
        }
        $schedules = MaintenanceMode::schedules();
        $channels = [];
        foreach (array_keys(MaintenanceMode::CHANNELS) as $channel) {
            $state = MaintenanceMode::state($channel, null, $schedules);
            $channels[$channel] = [
                // the switch: under maintenance now, or waiting for its start time
                'enabled' => $state['enabled'] || $state['status'] === 'scheduled',
                'status' => $state['status'],
                'start' => $state['start'],
                'end' => $state['end'],
                'messages' => (object) MaintenanceMode::messages($channel),
            ];
        }
        return CommonHelper::responseWithData([
            'channels' => $channels,
            'now' => Carbon::now()->format('Y-m-d H:i'),
            'message_max' => MaintenanceMode::MESSAGE_MAX,
        ]);
    }

    public function save(Request $request)
    {
        if (!$this->allowed()) {
            return CommonHelper::responseError('unauthorized_access_2');
        }
        $input = $request->input('channels');
        if (is_string($input)) {
            $input = json_decode($input, true);
        }
        if (!is_array($input)) {
            return CommonHelper::responseError('Nothing to save.');
        }

        $labels = ['web' => 'Website', 'customer_app' => 'Customer App', 'seller_app' => 'Seller App', 'delivery_boy_app' => 'Delivery Boy App'];
        $languageService = app(LanguageService::class);
        $default = $languageService->getDefaultLanguage();
        $defaultCode = ($default ? $languageService->getLanguageCode($default->id) : null) ?: 'en';
        $now = Carbon::now();

        $flags = [];
        $messages = [];
        $schedules = MaintenanceMode::schedules();

        foreach ($labels as $channel => $label) {
            if (!array_key_exists($channel, $input)) {
                continue;
            }
            $row = is_array($input[$channel]) ? $input[$channel] : [];
            $enabled = filter_var($row['enabled'] ?? false, FILTER_VALIDATE_BOOLEAN);

            // Messages: {lang code: text}, trimmed, empty ones dropped, max length.
            $clean = [];
            foreach ((array) ($row['messages'] ?? []) as $code => $text) {
                if (!is_string($code) || !preg_match('/^[A-Za-z_-]{2,10}$/', $code) || !is_scalar($text)) {
                    continue;
                }
                $text = trim((string) $text);
                if ($text === '') {
                    continue;
                }
                if (mb_strlen($text) > MaintenanceMode::MESSAGE_MAX) {
                    return CommonHelper::responseError("{$label}: the message may have at most " . MaintenanceMode::MESSAGE_MAX . ' characters.');
                }
                $clean[$code] = strip_tags($text);
            }
            if ($enabled && trim((string) ($clean[$defaultCode] ?? '')) === '') {
                return CommonHelper::responseError("{$label}: enter the maintenance message in the default language.");
            }

            $start = MaintenanceMode::cleanDate($row['start'] ?? null);
            $end = MaintenanceMode::cleanDate($row['end'] ?? null);
            if ((!empty($row['start']) && !$start) || (!empty($row['end']) && !$end)) {
                return CommonHelper::responseError("{$label}: the schedule date is not valid.");
            }

            if (!$enabled) {
                // Off: no schedule either.
                $start = $end = null;
                $flag = '0';
            } else {
                if ($end && Carbon::parse($end)->lte($now)) {
                    return CommonHelper::responseError("{$label}: the schedule end must be in the future.");
                }
                if ($start && $end && Carbon::parse($end)->lte(Carbon::parse($start))) {
                    return CommonHelper::responseError("{$label}: the schedule end must be after the start.");
                }
                if ($start && Carbon::parse($start)->lte($now)) {
                    $start = null; // already started: on now
                }
                $flag = $start ? '0' : '1';
            }

            $flags[$channel] = $flag;
            $messages[$channel] = $clean;
            $schedules[$channel] = ['start' => $start, 'end' => $end];
        }

        if (!$flags) {
            return CommonHelper::responseError('Nothing to save.');
        }

        foreach ($flags as $channel => $flag) {
            [$flagKey, $messageKey] = MaintenanceMode::CHANNELS[$channel];
            Setting::set_value($flagKey, $flag);
            Setting::set_value($messageKey, json_encode((object) $messages[$channel], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        }
        MaintenanceMode::saveSchedules($schedules);
        Setting::flushCache();

        $response = $this->show();
        return $response->setData(array_merge($response->getData(true), ['message' => 'Maintenance settings saved.']));
    }
}
