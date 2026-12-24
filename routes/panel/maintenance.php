<?php

use Illuminate\Support\Facades\Route;

// Loaded inside the authenticated panel group of routes/api.php.

// Settings > Maintenance Mode (website, customer / seller / delivery boy apps). Under store_settings/ so the panel
// permission map applies Store Settings rules (writes need manage_store_settings); the controller checks access too.
Route::get('store_settings/maintenance_mode', [\App\Http\Controllers\API\MaintenanceModeApiController::class, 'show']);
Route::post('store_settings/maintenance_mode/save', [\App\Http\Controllers\API\MaintenanceModeApiController::class, 'save'])->name('store_settings.maintenance_mode.save');
