<?php

use Illuminate\Support\Facades\Route;

// Loaded inside the authenticated panel group of routes/api.php.

// Bulk actions of the admin lists (App\Http\Controllers\API\PanelBulkApiController): at most 100 ids a call, each id
// through the single action's own logic, per-id failures in data.errors. The first path segment is the list's own,
// so EnforcePanelPermissions applies that list's permissions (the controller checks the exact one again).
Route::post('customers/bulk_status', [\App\Http\Controllers\API\PanelBulkApiController::class, 'customerStatus'])->name('customers.bulk_status');
Route::post('categories/bulk_status', [\App\Http\Controllers\API\PanelBulkApiController::class, 'categoryStatus'])->name('categories.bulk_status');
Route::post('categories/bulk_delete', [\App\Http\Controllers\API\PanelBulkApiController::class, 'categoryDelete'])->name('categories.bulk_delete');
Route::post('return_requests/bulk_status', [\App\Http\Controllers\API\PanelBulkApiController::class, 'returnRequestStatus'])->name('return_requests.bulk_status');
Route::post('withdrawal_requests/bulk_reject', [\App\Http\Controllers\API\PanelBulkApiController::class, 'withdrawalReject'])->name('withdrawal_requests.bulk_reject');
Route::post('blogs/bulk_status', [\App\Http\Controllers\API\PanelBulkApiController::class, 'blogStatus'])->name('blogs.bulk_status');
Route::post('blogs/bulk_delete', [\App\Http\Controllers\API\PanelBulkApiController::class, 'blogDelete'])->name('blogs.bulk_delete');
