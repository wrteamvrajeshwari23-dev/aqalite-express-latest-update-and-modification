<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Support\Facades\DB;

/**
 * Setup checklist: the minimum data and settings the system needs before sellers, delivery boys
 * and customers can be onboarded. General steps apply to every module; module steps (categories,
 * attributes, delivery time slots) are checked for each active module, since that data is kept
 * per module.
 *
 * Each step: key, scope (global|module), done, optional, missing (what is still empty) and link
 * (panel path + query). Optional steps are listed but never block progress: theme counts as done
 * (the default theme works), mail is a recommendation and is not counted.
 */
class SetupProgressApiController extends Controller
{
    public function index()
    {
        $roleId = (int) (auth()->user()->role_id ?? 0);
        if (in_array($roleId, [\App\Models\Role::$roleSeller, \App\Models\Role::$roleDeliveryBoy], true)) {
            return CommonHelper::responseError('unauthorized_access_2');
        }

        $settings = Setting::query()->pluck('value', 'variable')->map(fn ($v) => is_string($v) ? trim($v) : $v);
        $filled = fn (string $key) => isset($settings[$key]) && $settings[$key] !== '' && $settings[$key] !== 'undefined' && $settings[$key] !== 'null';
        $on = fn (string $key) => (string) ($settings[$key] ?? '') === '1';
        $missingOf = fn (array $keys) => array_values(array_filter($keys, fn ($k) => !$filled($k)));
        $section = fn (string $s) => ['path' => '/store_settings', 'query' => ['section' => $s]];

        $modules = DB::table('modules')->where('status', 1)->orderBy('row_order')->orderBy('id')->get(['id', 'name']);

        $global = [];
        $step = function (string $key, bool $done, array $link, array $missing = [], bool $optional = false, bool $counted = true) use (&$global) {
            $global[] = compact('key', 'done', 'link', 'missing', 'optional', 'counted') + ['scope' => 'global'];
        };

        $step('module_management', $modules->isNotEmpty(), ['path' => '/modules'],
            $modules->isEmpty() ? ['active_module'] : []);

        $storeMissing = $missingOf(['app_name', 'support_email', 'support_number', 'logo']);
        $step('store_details', !$storeMissing, $section('store_setting'), $storeMissing);

        $addressMissing = $missingOf(['store_address', 'map_latitude', 'map_longitude']);
        if (($settings['map_provider'] ?? 'google') === 'google' && !$filled('google_place_api_key')) {
            $addressMissing[] = 'google_place_api_key';
        }
        $step('store_address', !$addressMissing, $section('address_setting'), $addressMissing);

        $currencyMissing = $missingOf(['currency', 'currency_code', 'decimal_point']);
        $step('currency', !$currencyMissing, $section('currency_setting'), $currencyMissing);

        $regionalMissing = $missingOf(['system_timezone', 'date_format', 'time_format']);
        $step('date_time_zone', !$regionalMissing, $section('regional_setting'), $regionalMissing);

        $cityCount = DB::table('cities')->count();
        $step('cities', $cityCount > 0, ['path' => '/cities'], $cityCount ? [] : ['city']);

        // Nothing is required here any more: commission is set per category and per seller.
        $step('seller_settings', true, $section('seller_setting'), []);

        $loginMissing = [];
        if (!$on('phone_login') && !$on('google_login') && !$on('apple_login') && !$on('email_login')) {
            $loginMissing[] = 'login_method';
        }
        if ($on('phone_login') && !$on('firebase_authentication') && !$on('custom_sms_gateway_otp_based')) {
            $loginMissing[] = 'otp_method';
        }
        $step('login_settings', !$loginMissing, $section('login_setting'), $loginMissing);

        $firebaseMissing = $missingOf(['firebase_apiKey', 'projectId', 'appId', 'messagingSenderId']);
        if (!is_file(base_path('config/firebase.json'))) {
            $firebaseMissing[] = 'service_account_file';
        }
        $step('firebase', !$firebaseMissing, ['path' => '/firebase-settings'], $firebaseMissing);

        $paymentOn = $settings->filter(fn ($v, $k) => str_ends_with($k, '_payment_method') && (string) $v === '1')->keys();
        $step('payment_methods', $paymentOn->isNotEmpty(), ['path' => '/payment_methods'],
            $paymentOn->isEmpty() ? ['payment_method'] : []);

        // Optional: the default theme works as is.
        $step('theme', true, ['path' => '/theme-settings'], [], true);

        // Recommended only (password reset and notification emails); not counted.
        $mailMissing = $missingOf(['smtp_host', 'smtp_port', 'smtp_from_mail', 'smtp_email_password']);
        $step('mail', !$mailMissing, $section('smtp_mail_setting'), $mailMissing, true, false);

        // Per-module steps.
        $moduleIds = $modules->pluck('id');
        $categoryCounts = DB::table('categories')->whereIn('module_id', $moduleIds)->where('parent_id', 0)->where('status', 1)
            ->groupBy('module_id')->pluck(DB::raw('COUNT(*)'), 'module_id');
        $attributeCounts = DB::table('attributes')->whereIn('module_id', $moduleIds)->where('status', 1)
            ->groupBy('module_id')->pluck(DB::raw('COUNT(*)'), 'module_id');
        $slotCounts = DB::table('time_slots')->whereIn('module_id', $moduleIds)->where('status', 1)
            ->groupBy('module_id')->pluck(DB::raw('COUNT(*)'), 'module_id');

        $moduleSteps = $modules->map(function ($m) use ($settings, $filled, $on, $categoryCounts, $attributeCounts, $slotCounts) {
            $id = $m->id;
            $items = [];
            $add = function (string $key, bool $done, array $link, array $missing = []) use (&$items, $id) {
                $items[] = ['key' => $key, 'scope' => 'module', 'module_id' => $id, 'done' => $done, 'link' => $link,
                    'missing' => $missing, 'optional' => false, 'counted' => true];
            };

            $add('categories', (int) ($categoryCounts[$id] ?? 0) > 0, ['path' => '/manage_categories'],
                ($categoryCounts[$id] ?? 0) ? [] : ['main_category']);
            $add('attributes', (int) ($attributeCounts[$id] ?? 0) > 0, ['path' => '/attributes'],
                ($attributeCounts[$id] ?? 0) ? [] : ['attribute']);

            // Delivery settings saved for this module; with fixed time slots switched on, at least
            // one active slot must exist (quick delivery needs none).
            $slotMissing = [];
            $type = Setting::effectiveTimeSlotType($id);
            if (!$filled('time_slots_is_enabled_' . $id) && !$filled('time_slot_type_' . $id)) {
                $slotMissing[] = 'delivery_settings_saved';
            } elseif ($type !== 'express' && $on('time_slots_is_enabled_' . $id) && !(int) ($slotCounts[$id] ?? 0)) {
                $slotMissing[] = 'time_slot';
            }
            $add('time_slots', !$slotMissing, ['path' => '/delivery_settings'], $slotMissing);

            $counted = collect($items);
            return [
                'id' => $id,
                'name' => $m->name,
                'items' => $items,
                'done' => $counted->where('done', true)->count(),
                'total' => $counted->count(),
            ];
        })->values();

        $currentId = (int) (request()->header('X-Module-Id') ?: ($modules->first()->id ?? 0));
        $current = $moduleSteps->firstWhere('id', $currentId) ?: $moduleSteps->first();
        $countedGlobal = collect($global)->where('counted', true);
        $done = $countedGlobal->where('done', true)->count() + ($current['done'] ?? 0);
        $total = $countedGlobal->count() + ($current['total'] ?? 0);

        return CommonHelper::responseWithData([
            'global' => $global,
            'modules' => $moduleSteps,
            'current_module_id' => $current['id'] ?? null,
            'summary' => [
                'done' => $done,
                'total' => $total,
                'percent' => $total ? (int) floor($done * 100 / $total) : 100,
                // every module, not just the current one
                'all_modules_done' => $moduleSteps->every(fn ($m) => $m['done'] === $m['total']),
            ],
        ]);
    }
}
