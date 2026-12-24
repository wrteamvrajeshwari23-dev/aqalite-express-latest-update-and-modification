<?php

namespace App\Plugins;

use Composer\Autoload\ClassLoader;

/** Maps App\Modules\<Studly>\ to app/Modules/<slug>/app/ at runtime (installed add-ons are not in composer.json). */
class PluginAutoloader
{
    private static array $done = [];

    public static function register(string $slug): void
    {
        if (isset(self::$done[$slug]) || !PluginManifest::validSlug($slug)) {
            return;
        }
        foreach (spl_autoload_functions() ?: [] as $loader) {
            if (is_array($loader) && ($loader[0] ?? null) instanceof ClassLoader) {
                $loader[0]->addPsr4(PluginManifest::namespaceFor($slug), PluginManifest::path($slug, 'app') . '/');
                self::$done[$slug] = true;
                return;
            }
        }
    }
}
