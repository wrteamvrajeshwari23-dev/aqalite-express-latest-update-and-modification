<?php

namespace App\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Routes of the system updater. The package pcinaglia/laraupdater registers its own web routes and its install step wrote
 * archive entries outside the application folder. The updater now lives in App\Http\Controllers\SystemUpdaterController
 * (same URLs, update by POST), and the old GET update URL answers 404 even if the package is still auto-discovered.
 */
class PanelToolsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $middleware = (array) config('laraupdater.middleware', ['web', 'auth']);

        Route::middleware($middleware)->group(function () {
            Route::get('updater.check', [\App\Http\Controllers\SystemUpdaterController::class, 'check']);
            Route::get('updater.currentVersion', [\App\Http\Controllers\SystemUpdaterController::class, 'getCurrentVersion']);
            Route::post('updater.update', [\App\Http\Controllers\SystemUpdaterController::class, 'update']);
        });
        // The package's state-changing GET route: closed.
        Route::middleware($middleware)->get('updater.update', fn () => abort(404));
    }
}
