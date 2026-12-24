<?php

namespace App\Services\Plugin;

use App\Models\Plugin;
use App\Plugins\PluginAutoloader;
use App\Plugins\PluginManifest;
use App\Plugins\PluginRegistry;
use App\Support\SafeZip;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Install (and update) an add-on from its zip, switch it on / off, uninstall it, and re-check purchase codes.
 *
 * Install order: lock -> read module.json from the zip (never trust the file name) -> manifest checks (type, product
 * egrocer, main class in its own namespace, core version, no downgrade) -> purchase code checked with the Validator
 * BEFORE anything is extracted -> safe extract to storage -> copy to app/Modules/<slug> (an update keeps a backup that
 * is restored on failure) -> plugins row (licence valid) -> caches cleared.
 */
class PluginInstaller
{
    public function __construct(private PluginRegistry $registry, private PluginLicenceService $licences) {}

    /** @return array{plugin: Plugin, updated: bool} @throws RuntimeException translation key */
    public function install(string $zipFile, string $purchaseCode, ?string $expectedSlug = null, ?int $userId = null): array
    {
        if (!class_exists(\ZipArchive::class)) {
            throw new RuntimeException('plugin_zip_extension_is_missing');
        }
        $lock = Cache::lock('plugin-install', 300);
        if (!$lock->get()) {
            throw new RuntimeException('another_plugin_install_is_running');
        }
        $work = storage_path('app/plugins_install/' . time() . '_' . Str::random(8));
        $backup = null;
        $target = null;
        try {
            $manifest = json_decode((string) SafeZip::peek($zipFile, 'module.json'), true);
            if (!is_array($manifest)) {
                throw new RuntimeException('plugin_manifest_is_missing');
            }
            $slug = (string) ($manifest['slug'] ?? '');
            if ($error = PluginManifest::error($manifest)) {
                throw new RuntimeException($error);
            }
            if ($expectedSlug !== null && $expectedSlug !== '' && $expectedSlug !== $slug) {
                throw new RuntimeException('plugin_zip_is_for_another_addon');
            }
            if (!empty($manifest['core_min']) && version_compare($this->coreVersion(), (string) $manifest['core_min'], '<')) {
                throw new RuntimeException('plugin_needs_a_newer_version');
            }
            $current = PluginManifest::read($slug);
            if ($current && version_compare((string) ($manifest['version'] ?? '0'), (string) ($current['version'] ?? '0'), '<')) {
                throw new RuntimeException('plugin_downgrade_is_not_allowed');
            }

            // Purchase code first: nothing is written for a code the Validator refuses.
            $licence = $this->licences->verify($slug, $purchaseCode, PluginManifest::scope($manifest), $manifest);
            if (!$licence['ok']) {
                throw new RuntimeException($licence['message'] ?: 'licence_was_rejected');
            }

            SafeZip::extract($zipFile, $work . '/x', (array) config('plugins.install'));
            $root = $this->unwrap($work . '/x');
            $extracted = json_decode((string) @file_get_contents($root . '/module.json'), true);
            if (!is_array($extracted) || ($extracted['slug'] ?? null) !== $slug || PluginManifest::error($extracted, $slug)) {
                throw new RuntimeException('plugin_manifest_slug_is_invalid');
            }
            $classFile = PluginManifest::mainClassFile($extracted, $root);
            if (!$classFile || !is_file($classFile)) {
                throw new RuntimeException('plugin_files_are_missing');
            }

            $target = PluginManifest::path($slug);
            File::ensureDirectoryExists(PluginManifest::root());
            if (is_dir($target)) {
                $backup = $work . '/backup';
                if (!File::moveDirectory($target, $backup)) {
                    throw new RuntimeException('plugin_folder_could_not_be_written');
                }
            }
            if (!File::copyDirectory($root, $target)) {
                throw new RuntimeException('plugin_folder_could_not_be_written');
            }
            PluginAutoloader::register($slug);

            $plugin = Plugin::firstOrNew(['slug' => $slug]);
            $updated = $plugin->exists;
            $plugin->fill([
                'name' => (string) ($extracted['name'] ?? $slug),
                'version' => (string) ($extracted['version'] ?? '1.0.0'),
                'type' => (string) $extracted['type'],
                'manifest' => $extracted,
                'status' => 'installed',
                'enabled' => $updated ? (bool) $plugin->enabled : true,
                'verify_url' => $licence['url'] ?? null,
                'licence_state' => Plugin::LICENCE_VALID,
                'licence_message' => mb_substr((string) ($licence['message'] ?? ''), 0, 255),
                'licence_token' => (string) ($licence['token'] ?? '') ?: null,
                'licence_username' => mb_substr((string) ($licence['username'] ?? ''), 0, 191) ?: null,
                'licence_verified_at' => now(),
                'licence_checked_at' => now(),
                'installed_by' => $userId,
                'installed_at' => $updated ? $plugin->installed_at : now(),
                'last_error' => null,
            ]);
            $plugin->setPurchaseCode($purchaseCode);
            $plugin->save();

            $this->refresh();
            return ['plugin' => $plugin, 'updated' => $updated];
        } catch (\Throwable $e) {
            if ($backup && is_dir($backup) && $target) {
                File::deleteDirectory($target);
                File::moveDirectory($backup, $target);
            }
            if (!$e instanceof RuntimeException) {
                Log::error('[Add-ons] install failed: ' . $e->getMessage());
                throw new RuntimeException('plugin_install_failed');
            }
            throw $e;
        } finally {
            File::deleteDirectory($work);
            $lock->release();
        }
    }

    public function setEnabled(string $slug, bool $on): Plugin
    {
        $plugin = Plugin::where('slug', $slug)->first();
        if (!$plugin) {
            throw new RuntimeException('plugin_not_found');
        }
        if ($on && ($problem = $this->registry->problem($slug))) {
            throw new RuntimeException($problem);
        }
        $plugin->enabled = $on;
        $plugin->status = $on ? 'active' : 'disabled';
        $plugin->save();
        $this->refresh(false);
        return $plugin;
    }

    /** Removes the files and the row; saved settings (shipping_configurations) and shipment data stay. */
    public function uninstall(string $slug): void
    {
        if (!PluginManifest::validSlug($slug)) {
            throw new RuntimeException('plugin_not_found');
        }
        $lock = Cache::lock('plugin-install', 300);
        if (!$lock->get()) {
            throw new RuntimeException('another_plugin_install_is_running');
        }
        try {
            $dir = PluginManifest::path($slug);
            if (is_dir($dir)) {
                File::deleteDirectory($dir);
            }
            Plugin::where('slug', $slug)->delete();
            $this->refresh();
        } finally {
            $lock->release();
        }
    }

    /**
     * Re-checks purchase codes (scheduled; also "Check licence" on the Add-ons page). A refusal switches the add-on's
     * licence to invalid (it stops running); an unreachable Validator changes nothing.
     */
    public function recheck(?string $onlySlug = null, bool $force = false): array
    {
        $days = max(1, (int) config('plugins.recheck_days', 7));
        $results = [];
        foreach (Plugin::when($onlySlug, fn ($q) => $q->where('slug', $onlySlug))->get() as $plugin) {
            if (!$force && $plugin->licence_checked_at && $plugin->licence_checked_at->gt(now()->subDays($days))) {
                continue;
            }
            $code = (string) ($plugin->purchase_code ?? '');
            if ($code === '') {
                // Stored code can not be read (APP_KEY changed): keep running, ask for the code again.
                $plugin->licence_state = Plugin::LICENCE_UNVERIFIED;
                $plugin->licence_checked_at = now();
                $plugin->save();
                $results[$plugin->slug] = 'unverified';
                continue;
            }
            $result = $this->licences->verify($plugin->slug, $code, PluginManifest::scope((array) $plugin->manifest), (array) $plugin->manifest);
            if (!$result['reachable']) {
                $results[$plugin->slug] = 'unreachable';
                continue;
            }
            $plugin->licence_checked_at = now();
            $plugin->licence_message = mb_substr((string) ($result['message'] ?? ''), 0, 255);
            if ($result['ok']) {
                $plugin->licence_state = Plugin::LICENCE_VALID;
                $plugin->licence_verified_at = now();
            } else {
                $plugin->licence_state = Plugin::LICENCE_INVALID;
            }
            $plugin->save();
            $results[$plugin->slug] = $plugin->licence_state;
        }
        $this->registry->flush();
        return $results;
    }

    /** Enter the purchase code again (after a refusal or an APP_KEY change). */
    public function relicense(string $slug, string $code): Plugin
    {
        $plugin = Plugin::where('slug', $slug)->first();
        if (!$plugin) {
            throw new RuntimeException('plugin_not_found');
        }
        $result = $this->licences->verify($slug, $code, PluginManifest::scope((array) $plugin->manifest), (array) $plugin->manifest);
        if (!$result['ok']) {
            throw new RuntimeException($result['message'] ?: 'licence_was_rejected');
        }
        $plugin->setPurchaseCode($code);
        $plugin->fill([
            'licence_state' => Plugin::LICENCE_VALID,
            'licence_message' => mb_substr((string) ($result['message'] ?? ''), 0, 255),
            'licence_token' => (string) ($result['token'] ?? '') ?: null,
            'licence_verified_at' => now(),
            'licence_checked_at' => now(),
        ]);
        $plugin->save();
        $this->registry->flush();
        return $plugin;
    }

    public function coreVersion(): string
    {
        $file = base_path('version.txt');
        $version = is_file($file) ? trim((string) file_get_contents($file)) : '';
        if ($version === '') {
            try {
                $version = (string) (\App\Models\Setting::where('variable', 'system_version')->value('value') ?? '');
            } catch (\Throwable $e) {
            }
        }
        return preg_replace('/[^0-9.]/', '', $version) ?: '0';
    }

    /** Folder that holds module.json: the extract root or its single wrapper folder. */
    private function unwrap(string $dir): string
    {
        if (is_file($dir . '/module.json')) {
            return $dir;
        }
        $children = array_values(array_filter(glob($dir . '/*') ?: [], 'is_dir'));
        if (count($children) === 1 && is_file($children[0] . '/module.json')) {
            return $children[0];
        }
        throw new RuntimeException('plugin_manifest_is_missing');
    }

    private function refresh(bool $clearCompiled = true): void
    {
        $this->registry->flush();
        foreach (['en'] as $lang) {
            Cache::forget('lang.js.' . $lang);
        }
        try {
            foreach (\Illuminate\Support\Facades\DB::table('languages')->pluck('code') as $code) {
                Cache::forget('lang.js.' . $code);
            }
        } catch (\Throwable $e) {
        }
        if ($clearCompiled) {
            try {
                Artisan::call('config:clear');
                Artisan::call('route:clear');
            } catch (\Throwable $e) {
            }
        }
    }
}
