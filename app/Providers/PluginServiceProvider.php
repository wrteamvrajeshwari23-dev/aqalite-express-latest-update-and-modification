<?php

namespace App\Providers;

use App\Plugins\PluginAutoloader;
use App\Plugins\PluginManifest;
use App\Plugins\PluginRegistry;
use Illuminate\Support\ServiceProvider;

/**
 * Add-ons: maps the namespace of every installed add-on folder (app/Modules/<slug>) and adds the translations of the
 * running ones. Shipping add-ons are then used through App\Services\Shipping\CourierShipping. Nothing loads while the
 * database is being rebuilt (migrate:fresh / reset, db:wipe) or with PLUGINS_ENABLED=false.
 */
class PluginServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(PluginRegistry::class);

        if (!config('plugins.enabled', true)) {
            return;
        }
        foreach (PluginManifest::installedSlugs() as $slug) {
            PluginAutoloader::register($slug);
        }
    }

    public function boot(): void
    {
        if (!config('plugins.enabled', true) || $this->rebuildingDatabase()) {
            return;
        }
        try {
            $registry = $this->app->make(PluginRegistry::class);
            foreach (PluginManifest::installedSlugs() as $slug) {
                $manifest = PluginManifest::read($slug);
                if ($manifest && $registry->runnable($slug) && ($lang = PluginManifest::langPath($manifest))) {
                    $this->app['translator']->addJsonPath($lang);
                }
            }
        } catch (\Throwable $e) {
            // An add-on must never stop the panel from starting.
        }
    }

    private function rebuildingDatabase(): bool
    {
        if (!$this->app->runningInConsole()) {
            return false;
        }
        $command = $_SERVER['argv'][1] ?? '';
        return in_array($command, ['migrate:fresh', 'migrate:install', 'migrate:reset', 'db:wipe', 'migrate:refresh'], true);
    }
}
