<?php

use Illuminate\Support\Facades\Route;

// Loaded inside the authenticated panel group of routes/api.php.

// Per-login preferences (list columns / filters, saved views, dashboard layout) and record search (Cmd / Ctrl + K).
foreach (['', 'seller/'] as $panelPrefix) {
    Route::get($panelPrefix . 'panel_prefs', [\App\Http\Controllers\API\PanelPreferenceApiController::class, 'list']);
    Route::post($panelPrefix . 'panel_prefs', [\App\Http\Controllers\API\PanelPreferenceApiController::class, 'save'])->middleware('throttle:120,1');
    Route::get($panelPrefix . 'panel_search', [\App\Http\Controllers\API\PanelSearchApiController::class, 'search'])->middleware('throttle:90,1');
}
// Delivery boy panel: preferences only (its order list columns and saved views).
Route::get('delivery_boy/panel_prefs', [\App\Http\Controllers\API\PanelPreferenceApiController::class, 'list']);
Route::post('delivery_boy/panel_prefs', [\App\Http\Controllers\API\PanelPreferenceApiController::class, 'save'])->middleware('throttle:120,1');
