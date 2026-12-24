<?php

use App\Http\Controllers\API\SystemToolsApiController;
use Illuminate\Support\Facades\Route;

// Loaded inside the authenticated panel group of routes/api.php.
// Settings > System > Cron Jobs and Database Backup: main Super Admin only (checked in SystemToolsApiController).

Route::get('cron_jobs', [SystemToolsApiController::class, 'cronOverview']);
// Runs only a task that is in App\Console\Kernel's schedule (looked up by id), stopped after 120 s.
Route::post('cron_jobs/run', [SystemToolsApiController::class, 'cronRun'])->middleware('throttle:20,1,cron_run')->name('cron_jobs.run');

Route::get('database_backups', [SystemToolsApiController::class, 'backupList']);
Route::post('database_backups', [SystemToolsApiController::class, 'backupCreate'])->middleware('throttle:6,1,backup_create')->name('database_backups.create');
Route::get('database_backups/download', [SystemToolsApiController::class, 'backupDownload'])->middleware('throttle:30,1,backup_download');
Route::post('database_backups/delete', [SystemToolsApiController::class, 'backupDelete'])->name('database_backups.delete');

// Sidebar "Download Database": a fresh .sql dump streamed to the browser.
Route::get('database_backup_download', [SystemToolsApiController::class, 'downloadNow'])->middleware('throttle:6,1,db_download');
