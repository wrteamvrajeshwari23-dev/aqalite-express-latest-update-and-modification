<?php

use App\Http\Controllers\API\OrderStaffNoteApiController;
use Illuminate\Support\Facades\Route;

// Loaded inside the authenticated panel group of routes/api.php.
// Order view: internal staff notes + status / change history (admin panel, and the seller panel under seller/).
Route::get('order_staff_notes', [OrderStaffNoteApiController::class, 'adminList']);
Route::post('order_staff_notes/save', [OrderStaffNoteApiController::class, 'adminSave']);
Route::post('order_staff_notes/delete', [OrderStaffNoteApiController::class, 'adminDelete']);
Route::get('order_history', [OrderStaffNoteApiController::class, 'adminHistory']);

Route::get('seller/order_staff_notes', [OrderStaffNoteApiController::class, 'sellerList']);
Route::post('seller/order_staff_notes/save', [OrderStaffNoteApiController::class, 'sellerSave']);
Route::post('seller/order_staff_notes/delete', [OrderStaffNoteApiController::class, 'sellerDelete']);
Route::get('seller/order_history', [OrderStaffNoteApiController::class, 'sellerHistory']);
