<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Models\Plugin;
use App\Models\Role;
use App\Models\ShippingConfiguration;
use App\Plugins\PluginManifest;
use App\Plugins\PluginRegistry;
use App\Services\Plugin\PluginCatalog;
use App\Services\Plugin\PluginInstaller;
use App\Services\Shipping\CourierShipping;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * Settings > Add-ons (admin panel, permission manage_plugins): installed add-ons, the add-ons available to this
 * product (WRTeam Validator catalog), install / update from a zip with the purchase code, switch on / off, check or
 * re-enter the purchase code, uninstall (Super Admin only), and an add-on's settings (the admin's own account).
 */
class PluginApiController extends Controller
{
    public function __construct(private PluginRegistry $registry, private PluginInstaller $installer, private PluginCatalog $catalog) {}

    /** Sellers and delivery boys skip the panel permission middleware: admin panel staff only. */
    private function denied(bool $superOnly = false)
    {
        $role = (int) (auth()->user()->role_id ?? 0);
        if (in_array($role, [Role::$roleSeller, Role::$roleDeliveryBoy], true) || (method_exists(auth()->user(), 'isSellerUser') && auth()->user()->isSellerUser())) {
            return CommonHelper::responseError('unauthorized_access_2');
        }
        if ($superOnly && $role !== Role::$roleSuperAdmin) {
            return CommonHelper::responseError('only_the_super_admin_can_do_this');
        }
        return null;
    }

    public function index()
    {
        if ($deny = $this->denied()) {
            return $deny;
        }
        return CommonHelper::responseWithData($this->payload());
    }

    private function payload(): array
    {
        $this->registry->flush();
        $installed = [];
        foreach (Plugin::orderBy('name')->get() as $row) {
            $manifest = PluginManifest::read($row->slug) ?? (array) $row->manifest;
            $installed[] = [
                'slug' => $row->slug,
                'name' => $row->name,
                'version' => $row->version,
                'type' => $row->type,
                'description' => __((string) ($manifest['description'] ?? '')),
                'enabled' => (bool) $row->enabled,
                'running' => $this->registry->runnable($row->slug),
                'problem' => $this->registry->problem($row->slug),
                'licence_state' => $row->licence_state,
                'licence_message' => $row->licence_message,
                'licence_checked_at' => optional($row->licence_checked_at)->toIso8601String(),
                'purchase_code_last4' => $row->purchase_code_last4,
                'installed_at' => optional($row->installed_at)->toIso8601String(),
                'has_settings' => (bool) PluginManifest::settingsFields($manifest),
            ];
        }
        return [
            'enabled' => (bool) config('plugins.enabled', true),
            'installed' => $installed,
            'available' => $this->catalog->available(),
            'max_zip_kb' => (int) config('plugins.install.max_zip_kb', 102400),
            'is_super_admin' => (int) auth()->user()->role_id === Role::$roleSuperAdmin,
        ];
    }

    public function install(Request $request)
    {
        if ($deny = $this->denied(true)) {
            return $deny;
        }
        $validator = Validator::make($request->all(), [
            'plugin_file' => 'required|file|max:' . (int) config('plugins.install.max_zip_kb', 102400),
            'purchase_code' => 'required|string|min:8|max:191',
            'expected_slug' => 'nullable|string|max:64',
        ], [
            'plugin_file.required' => __('choose_the_addon_zip_file'),
            'purchase_code.required' => __('enter_the_purchase_code'),
        ]);
        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }
        $file = $request->file('plugin_file');
        if (strtolower($file->getClientOriginalExtension()) !== 'zip') {
            return CommonHelper::responseError('the_addon_file_must_be_a_zip');
        }
        try {
            $result = $this->installer->install($file->getRealPath(), trim((string) $request->purchase_code), $request->expected_slug ?: null, (int) auth()->id());
        } catch (\RuntimeException $e) {
            return CommonHelper::responseErrorWithData($e->getMessage(), $this->payload());
        }
        return CommonHelper::responseSuccessWithData($result['updated'] ? 'addon_updated_successfully' : 'addon_installed_successfully', $this->payload());
    }

    public function toggle(Request $request)
    {
        if ($deny = $this->denied()) {
            return $deny;
        }
        try {
            $this->installer->setEnabled((string) $request->slug, filter_var($request->enabled, FILTER_VALIDATE_BOOLEAN));
        } catch (\RuntimeException $e) {
            return CommonHelper::responseErrorWithData($e->getMessage(), $this->payload());
        }
        return CommonHelper::responseSuccessWithData('addon_updated_successfully', $this->payload());
    }

    public function uninstall(Request $request)
    {
        if ($deny = $this->denied(true)) {
            return $deny;
        }
        try {
            $this->installer->uninstall((string) $request->slug);
        } catch (\RuntimeException $e) {
            return CommonHelper::responseErrorWithData($e->getMessage(), $this->payload());
        }
        return CommonHelper::responseSuccessWithData('addon_uninstalled_successfully', $this->payload());
    }

    /** Check the saved purchase code again now; with `purchase_code`, replace it (after a refusal). */
    public function licence(Request $request)
    {
        if ($deny = $this->denied()) {
            return $deny;
        }
        $slug = (string) $request->slug;
        try {
            if (trim((string) $request->purchase_code) !== '') {
                $this->installer->relicense($slug, trim((string) $request->purchase_code));
            } else {
                $result = $this->installer->recheck($slug, true)[$slug] ?? null;
                if ($result === 'unreachable') {
                    return CommonHelper::responseErrorWithData('licence_validator_unreachable', $this->payload());
                }
                if ($result === 'invalid') {
                    return CommonHelper::responseErrorWithData((string) (Plugin::where('slug', $slug)->value('licence_message') ?: 'licence_was_rejected'), $this->payload());
                }
            }
        } catch (\RuntimeException $e) {
            return CommonHelper::responseErrorWithData($e->getMessage(), $this->payload());
        }
        return CommonHelper::responseSuccessWithData('licence_is_valid', $this->payload());
    }

    /* ---------------------------------------------------------------------------------- settings */

    public function settings(Request $request)
    {
        if ($deny = $this->denied()) {
            return $deny;
        }
        $slug = (string) $request->slug;
        $manifest = PluginManifest::read($slug);
        if (!$manifest || !$this->registry->row($slug)) {
            return CommonHelper::responseError('plugin_not_found');
        }
        return CommonHelper::responseWithData(self::settingsPayload($slug, $manifest, ShippingConfiguration::forProvider($slug, 0)));
    }

    public function saveSettings(Request $request)
    {
        if ($deny = $this->denied()) {
            return $deny;
        }
        $slug = (string) $request->slug;
        $manifest = PluginManifest::read($slug);
        if (!$manifest || !$this->registry->row($slug)) {
            return CommonHelper::responseError('plugin_not_found');
        }
        $config = ShippingConfiguration::forProvider($slug, 0);
        if ($error = self::applySettings($manifest, $config, (array) $request->input('settings', []))) {
            return CommonHelper::responseError($error);
        }
        return CommonHelper::responseSuccessWithData('settings_saved_successfully', self::settingsPayload($slug, $manifest, $config->fresh()));
    }

    /** How a filled login field is shown in demo mode (same as maskSecretSetting). */
    public const DEMO_MASK = '************';

    /** Fields of a shipping add-on's form (module.json settings_fields + host options), its values and webhook URL. */
    public static function settingsPayload(string $slug, array $manifest, ShippingConfiguration $config): array
    {
        $fields = [];
        foreach (PluginManifest::settingsFields($manifest) as $f) {
            $column = $f['column'];
            $options = [];
            foreach ((array) ($f['options'] ?? []) as $value => $label) {
                $options[] = ['value' => (string) $value, 'label' => __((string) $label)];
            }
            $label = (string) ($f['label'] ?? $column);
            $fields[] = [
                'key' => $column,
                'type' => in_array($f['type'] ?? 'text', ['text', 'password', 'select', 'email', 'url', 'number'], true) ? $f['type'] : 'text',
                'label' => __($label),
                'hint' => isset($f['hint']) ? __((string) $f['hint']) : '',
                'required' => (bool) ($f['required'] ?? true),
                'secret' => in_array($column, ShippingConfiguration::SECRET_COLUMNS, true),
                'default' => isset($f['default']) ? (string) $f['default'] : '',
                'options' => $options,
            ];
        }
        $values = $config->exposedValues(array_column($fields, 'key'));
        foreach ($fields as $f) {
            if (!$config->exists && $values[$f['key']] === '' && $f['default'] !== '') {
                $values[$f['key']] = $f['default'];
            }
        }
        // Demo mode: no login detail leaves the server (filled values show as ************, secrets stay blank).
        // Otherwise the saved secrets are sent too, so the panel can show them (eye button) to whoever may edit them.
        $demo = filter_var(isDemoMode(), FILTER_VALIDATE_BOOLEAN);
        foreach ($fields as $f) {
            if ($f['type'] === 'select') {
                continue;
            }
            if ($demo) {
                $values[$f['key']] = $f['secret'] || $values[$f['key']] === '' ? '' : self::DEMO_MASK;
            } elseif ($f['secret']) {
                $values[$f['key']] = (string) ($config->{$f['key']} ?? '');
            }
        }
        $values['auto_awb'] = (int) $config->policy('auto_awb', 1);
        $values['auto_pickup'] = (int) $config->policy('auto_pickup', 0);
        return [
            'slug' => $slug,
            'name' => (string) ($manifest['name'] ?? $slug),
            'fields' => $fields,
            'values' => $values,
            'secret_set' => $config->secretsSet(),
            'demo' => $demo,
            'status' => $config->exists ? (bool) $config->status : true,
            'webhook_url' => url('plugin/' . PluginManifest::webhookSegment($manifest) . '/track'),
            // Last tracking call accepted / refused for this account (PluginWebhookController::noteWebhook).
            'webhook_status' => [
                'last_ok_at' => $config->policy('webhook.last_ok_at'),
                'last_error_at' => $config->policy('webhook.last_error_at'),
                'last_error' => $config->policy('webhook.last_error') ? __((string) $config->policy('webhook.last_error')) : null,
            ],
            'configured' => app(CourierShipping::class)->configured($config),
        ];
    }

    /** Writes the declared columns (a blank secret keeps the saved one) and the host options. Error key or null. */
    public static function applySettings(array $manifest, ShippingConfiguration $config, array $input): ?string
    {
        foreach (PluginManifest::settingsFields($manifest) as $f) {
            $column = $f['column'];
            $value = trim((string) ($input[$column] ?? ''));
            $secret = in_array($column, ShippingConfiguration::SECRET_COLUMNS, true);
            if ($value === self::DEMO_MASK) {
                continue; // the demo placeholder, not a value: keep what is saved
            }
            if ($secret && $value === '') {
                if (($f['required'] ?? true) && (string) ($config->{$column} ?? '') === '') {
                    return __('the_label_field_is_required', ['label' => __((string) ($f['label'] ?? $column))]);
                }
                continue;
            }
            if ($value === '' && ($f['required'] ?? true)) {
                return __('the_label_field_is_required', ['label' => __((string) ($f['label'] ?? $column))]);
            }
            if (($f['type'] ?? '') === 'select' && $value !== '' && !array_key_exists($value, (array) ($f['options'] ?? []))) {
                return 'invalid_value';
            }
            if (mb_strlen($value) > 191 && !$secret) {
                return 'invalid_value';
            }
            if ($column === 'additional_data_2' && $value !== '' && !preg_match('#^https://#i', $value)) {
                return 'shiprocket_base_url_must_be_https';
            }
            $config->{$column} = $value === '' ? null : $value;
        }
        foreach (['auto_awb', 'auto_pickup'] as $key) {
            if (array_key_exists($key, $input)) {
                $config->setPolicy($key, filter_var($input[$key], FILTER_VALIDATE_BOOLEAN) ? 1 : 0);
            }
        }
        if (array_key_exists('status', $input)) {
            $config->status = filter_var($input['status'], FILTER_VALIDATE_BOOLEAN);
        } elseif (!$config->exists) {
            $config->status = true;
        }
        $config->save();
        // A changed login must not keep using the old Shiprocket token / pickup list.
        \Illuminate\Support\Facades\Cache::forget('shiprocket_pickups:' . $config->id);
        \Illuminate\Support\Facades\Cache::forget('shiprocket_balance:' . $config->id);
        return null;
    }
}
