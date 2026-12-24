<?php

namespace App\Services\Plugin;

use App\Plugins\PluginManifest;
use App\Plugins\PluginRegistry;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Add-ons available to this product: the Validator catalog (GET /api/plugins?product_slug=egrocer, X-Product-Key),
 * cached for catalog_ttl and revalidated with If-None-Match; the built-in list (config plugins.catalog) when the
 * Validator can not be reached. Built-in details (icon, highlights, type) are added to listed add-ons.
 */
class PluginCatalog
{
    private const CACHE = 'plugin_catalog:v1';

    public function __construct(private PluginRegistry $registry) {}

    public function remote(bool $fresh = false): ?array
    {
        $cached = Cache::get(self::CACHE);
        if (!$fresh && is_array($cached) && ($cached['at'] ?? 0) > time() - (int) config('plugins.catalog_ttl', 300)) {
            return $cached['plugins'];
        }
        try {
            $request = Http::timeout(8)->acceptJson()->withHeaders(array_filter([
                'X-Product-Key' => (string) config('plugins.product_key', 'egrocer'),
                'If-None-Match' => is_array($cached) ? ($cached['etag'] ?? null) : null,
            ]));
            $response = $request->get(rtrim((string) config('plugins.validator_url'), '/') . '/api/plugins', [
                'product_slug' => (string) config('plugins.product_slug', 'egrocer'),
            ]);
            if ($response->status() === 304 && is_array($cached)) {
                Cache::put(self::CACHE, ['at' => time()] + $cached, 86400);
                return $cached['plugins'];
            }
            if ($response->successful() && is_array($response->json('plugins'))) {
                $plugins = array_values(array_filter($response->json('plugins'), fn ($p) => is_array($p) && PluginManifest::validSlug($p['slug'] ?? null)));
                Cache::put(self::CACHE, ['at' => time(), 'etag' => $response->header('ETag'), 'plugins' => $plugins], 86400);
                return $plugins;
            }
        } catch (\Throwable $e) {
            // fall back below
        }
        return is_array($cached) ? $cached['plugins'] : null;
    }

    /** Cards for "Available add-ons". */
    public function available(): array
    {
        $builtIn = (array) config('plugins.catalog', []);
        $remote = $this->remote();
        // Validator entries first, then built-in add-ons it does not list (yet).
        $list = $remote ?? [];
        // The Validator may list an add-on under its own name (validator_slug): show it under the local slug.
        $localOf = [];
        foreach ($builtIn as $slug => $entry) {
            $localOf[PluginManifest::validatorSlug((string) $slug, (array) (PluginManifest::read((string) $slug) ?? []))] = $slug;
        }
        foreach ($list as $i => $entry) {
            $remoteSlug = (string) ($entry['slug'] ?? '');
            if (isset($localOf[$remoteSlug])) {
                $list[$i]['slug'] = $localOf[$remoteSlug];
            }
        }
        $listed = array_column($list, 'slug');
        foreach ($builtIn as $slug => $entry) {
            if (!in_array($slug, $listed, true)) {
                $list[] = $entry;
            }
        }

        $out = [];
        foreach ($list as $entry) {
            $slug = (string) ($entry['slug'] ?? '');
            $local = $builtIn[$slug] ?? [];
            $manifest = PluginManifest::read($slug);
            $row = $this->registry->row($slug);
            $out[] = [
                'slug' => $slug,
                'name' => (string) ($entry['name'] ?? $local['name'] ?? $slug),
                'description' => self::text((string) ($entry['description'] ?? '') ?: (string) ($local['description'] ?? '')),
                'tagline' => isset($local['tagline']) ? __($local['tagline']) : '',
                'highlights' => array_map(fn ($k) => __($k), (array) ($local['highlights'] ?? [])),
                'icon' => (string) ($local['icon'] ?? 'fas fa-puzzle-piece'),
                'type' => (string) ($local['type'] ?? $entry['type'] ?? ''),
                'scope' => (string) ($entry['scope'] ?? 'single'),
                'buy_url' => self::buyUrl($entry, $local),
                'marketplace_url' => (string) ($entry['marketplace_url'] ?? ''),
                'codecanyon_url' => (string) ($entry['codecanyon_url'] ?? ''),
                'is_installed' => (bool) ($row && $manifest),
                'installed_version' => $manifest['version'] ?? null,
            ];
        }
        return ['plugins' => $out, 'source' => $remote !== null ? 'validator' : 'built_in'];
    }

    /** Translation key (built-in list) or plain text (Validator). */
    private static function text(string $value): string
    {
        return preg_match('/^[a-z0-9_]+$/', $value) ? (string) __($value) : $value;
    }

    /** Buy link: the Validator's marketplace / CodeCanyon link, else the built-in one. Web links only. */
    public static function buyUrl(array $entry, array $local = []): string
    {
        foreach ([$entry['marketplace_url'] ?? '', $entry['codecanyon_url'] ?? '', $local['buy_url'] ?? ''] as $url) {
            $url = trim((string) $url);
            if ($url !== '' && preg_match('#^https?://#i', $url)) {
                return $url;
            }
        }
        return '';
    }
}
