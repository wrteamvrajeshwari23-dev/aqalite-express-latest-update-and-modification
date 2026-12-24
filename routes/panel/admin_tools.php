<?php

use Illuminate\Support\Facades\Route;

// Loaded inside the authenticated panel group of routes/api.php. Admin-only tools (no seller routes here).

// Product Ratings page: hide / show a rating (status 0 / 1) and delete it (with its photos).
Route::post('products/ratings/visibility', [\App\Http\Controllers\API\ProductRatingAdminApiController::class, 'visibility'])->name('products.ratings.visibility');
Route::post('products/ratings/delete', [\App\Http\Controllers\API\ProductRatingAdminApiController::class, 'delete'])->name('products.ratings.delete');
