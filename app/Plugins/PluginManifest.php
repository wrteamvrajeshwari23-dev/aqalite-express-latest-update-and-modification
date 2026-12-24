<?php

namespace App\Plugins;

use Illuminate\Support\Str;

/**
 * module.json of an add-on (app/Modules/<slug>/module.json):
 *   name, slug, version, type (shipping), scope (product | universal), product (egrocer), lang (folder with en.json),
 *   main_class (inside App\Modules\<Studly>\), webhook_alias, settings_fields[] {column, label, type, options, default,
 *   required, position, hint}, core_min.
 */
class PluginManifest
{
    public const SLUG_PATTERN = '/^[a-z][a-z0-9]*(-[a-z0-9]+)*$/';
    public const TYPES = ['shipping'];

    /** Generic setting columns of shipping_configurations an add-on may declare. */
    public const SETTING_COLUMNS = ['payment_mode', 'username', 'password', 'api_key', 'secret_key', 'webhook_secret_key', 'additional_data_1', 'additional_data_2'];
    public const SECRET_COLUMNS = ['password', 'secret_key', 'webhook_secret_key'];

    public static function root(): string
    {
        return rtrim((string) config('plugins.path', app_path('Modules')), '/');
    }

    public static function path(string $slug, string $rel = ''): string
    {
        return self::root() . '/' . $slug . ($rel !== '' ? '/' . ltrim($rel, '/') : '');
    }

    public static function validSlug(?string $slug): bool
    {
        return is_string($slug) && strlen($slug) <= 64 && preg_match(self::SLUG_PATTERN, $slug) === 1;
    }

    public static function namespaceFor(string $slug): string
    {
        return 'App\\Modules\\' . Str::studly($slug) . '\\';
    }

    /** Decoded module.json of an installed add-on, or null. */
    public static function read(string $slug): ?array
    {
        if (!self::validSlug($slug)) {
            return null;
        }
        $file = self::path($slug, 'module.json');
        if (!is_file($file)) {
            return null;
        }
        $data = json_decode((string) file_get_contents($file), true);
        return is_array($data) ? $data : null;
    }

    /** First problem of a manifest (translation key), or null when it is usable for $slug. */
    public static function error(?array $manifest, ?string $slug = null): ?string
    {
        if (!$manifest) {
            return 'plugin_manifest_is_missing';
        }
        $own = (string) ($manifest['slug'] ?? '');
        if (!self::validSlug($own) || ($slug !== null && $own !== $slug)) {
            return 'plugin_manifest_slug_is_invalid';
        }
        if (!in_array($manifest['type'] ?? null, self::TYPES, true)) {
            return 'plugin_type_is_not_supported';
        }
        // A product add-on must be built for this product (eGrocer / eMarket).
        $product = (string) ($manifest['product'] ?? '');
        if (self::scope($manifest) === 'product' && $product !== (string) config('plugins.product_slug', 'egrocer')) {
            return 'plugin_is_for_another_product';
        }
        if (!self::mainClass($manifest)) {
            return 'plugin_main_class_is_invalid';
        }
        return null;
    }

    /**
     * The add-on's name on the WRTeam Validator (purchase code check and catalog), when it differs from the local slug:
     * the manifest's "validator_slug", else config plugins.catalog.{slug}.validator_slug, else the slug itself.
     * Example: Shiprocket is "shiprocket" here and "emarket-shiprocket-add-on" on the Validator.
     */
    public static function validatorSlug(string $slug, array $manifest = []): string
    {
        foreach ([$manifest['validator_slug'] ?? null, config('plugins.catalog.' . $slug . '.validator_slug')] as $candidate) {
            $candidate = is_string($candidate) ? strtolower(trim($candidate)) : '';
            if ($candidate !== '' && preg_match('/^[a-z0-9][a-z0-9_-]{0,127}$/', $candidate) === 1) {
                return $candidate;
            }
        }
        return $slug;
    }

    public static function scope(array $manifest): string
    {
        return ($manifest['scope'] ?? 'product') === 'product' ? 'product' : 'universal';
    }

    /** main_class, only when it lives in the add-on's own namespace. */
    public static function mainClass(array $manifest): ?string
    {
        $class = ltrim((string) ($manifest['main_class'] ?? ''), '\\');
        $slug = (string) ($manifest['slug'] ?? '');
        if ($class === '' || !self::validSlug($slug) || !str_starts_with($class, self::namespaceFor($slug))) {
            return null;
        }
        return preg_match('/^[A-Za-z_][A-Za-z0-9_\\\\]*$/', $class) ? $class : null;
    }

    /** File of the main class inside the add-on folder (App\Modules\X\Services\Y -> app/Services/Y.php). */
    public static function mainClassFile(array $manifest, ?string $root = null): ?string
    {
        $class = self::mainClass($manifest);
        if (!$class) {
            return null;
        }
        $relative = substr($class, strlen(self::namespaceFor((string) $manifest['slug'])));
        $base = $root ?? self::path((string) $manifest['slug']);
        return $base . '/app/' . str_replace('\\', '/', $relative) . '.php';
    }

    public static function webhookSegment(array $manifest): string
    {
        $alias = (string) ($manifest['webhook_alias'] ?? '');
        return preg_match('/^[a-z][a-z0-9_\-]{2,39}$/', $alias) ? $alias : (string) $manifest['slug'];
    }

    /** Folder of the add-on's translations (inside the add-on), or null. */
    public static function langPath(array $manifest, ?string $root = null): ?string
    {
        $dir = (string) ($manifest['lang'] ?? '');
        if ($dir === '' || str_contains($dir, '..') || str_starts_with($dir, '/')) {
            return null;
        }
        $path = ($root ?? self::path((string) $manifest['slug'])) . '/' . trim($dir, '/');
        return is_dir($path) ? $path : null;
    }

    /** settings_fields limited to the generic columns, sorted by position. */
    public static function settingsFields(array $manifest): array
    {
        $fields = array_values(array_filter((array) ($manifest['settings_fields'] ?? []), function ($f) {
            return is_array($f) && in_array($f['column'] ?? null, self::SETTING_COLUMNS, true);
        }));
        usort($fields, fn ($a, $b) => ((int) ($a['position'] ?? 0)) <=> ((int) ($b['position'] ?? 0)));
        return $fields;
    }

    /** Slugs of every folder in app/Modules that has a module.json. */
    public static function installedSlugs(): array
    {
        $out = [];
        foreach ((array) glob(self::root() . '/*/module.json') as $file) {
            $slug = basename(dirname($file));
            if (self::validSlug($slug)) {
                $out[] = $slug;
            }
        }
        sort($out);
        return $out;
    }
}
