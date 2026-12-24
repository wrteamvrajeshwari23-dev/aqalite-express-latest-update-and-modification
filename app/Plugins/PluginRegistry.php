<?php

namespace App\Plugins;

use App\Models\Plugin;
use Illuminate\Support\Facades\Schema;

/**
 * Installed add-ons: folders in app/Modules joined with their `plugins` rows. An add-on runs when it is switched on,
 * its licence is usable, and its main class file is on disk.
 */
class PluginRegistry
{
    private ?array $rows = null;

    public function rows(): array
    {
        if ($this->rows !== null) {
            return $this->rows;
        }
        try {
            $this->rows = Schema::hasTable('plugins') ? Plugin::all()->keyBy('slug')->all() : [];
        } catch (\Throwable $e) {
            $this->rows = [];
        }
        return $this->rows;
    }

    public function row(string $slug): ?Plugin
    {
        return $this->rows()[$slug] ?? null;
    }

    public function flush(): void
    {
        $this->rows = null;
    }

    /** Problem that keeps an installed add-on from running (translation key), or null. */
    public function problem(string $slug): ?string
    {
        $row = $this->row($slug);
        $manifest = PluginManifest::read($slug);
        if (!$row) {
            return 'plugin_is_not_registered';
        }
        if (PluginManifest::error($manifest, $slug)) {
            return 'plugin_files_are_missing';
        }
        $file = PluginManifest::mainClassFile($manifest);
        if (!$file || !is_file($file)) {
            return 'plugin_files_are_missing';
        }
        if (!$row->licenceAllowsBoot()) {
            return 'plugin_licence_is_not_valid';
        }
        return null;
    }

    public function runnable(string $slug): bool
    {
        if (!config('plugins.enabled', true)) {
            return false;
        }
        $row = $this->row($slug);
        return $row && $row->enabled && $this->problem($slug) === null;
    }

    /** Manifest of a runnable add-on (null when it is not installed, off or broken). */
    public function manifest(string $slug): ?array
    {
        return $this->runnable($slug) ? PluginManifest::read($slug) : null;
    }

    /** Texts of the running add-ons for a language (their lang/<code>.json, else en.json). */
    public static function langOverlay(string $lang): array
    {
        $out = [];
        try {
            $registry = app(self::class);
            foreach (PluginManifest::installedSlugs() as $slug) {
                $manifest = PluginManifest::read($slug);
                $dir = $manifest && $registry->runnable($slug) ? PluginManifest::langPath($manifest) : null;
                if (!$dir) {
                    continue;
                }
                $file = is_file($dir . '/' . $lang . '.json') ? $dir . '/' . $lang . '.json' : $dir . '/en.json';
                $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
                if (is_array($data)) {
                    $out += array_filter($data, 'is_string');
                }
            }
        } catch (\Throwable $e) {
        }
        return $out;
    }
}
