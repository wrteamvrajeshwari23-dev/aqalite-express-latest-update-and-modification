<?php

use App\Http\Controllers\API\NotificationChannelsApiController;
use Illuminate\Support\Facades\Route;

// Loaded inside the authenticated panel group of routes/api.php.
// Settings > Notification Settings: mail / SMS / push on or off per notification event and audience (admin panel).
Route::get('notification_settings', [NotificationChannelsApiController::class, 'list']);
Route::post('notification_settings/save', [NotificationChannelsApiController::class, 'save'])->name('notification_settings.save');
