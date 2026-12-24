<?php

use Illuminate\Support\Facades\Route;

// Loaded inside the authenticated panel group of routes/api.php.

// Product approval state (Edit / View product): status + the admin's rejection reason (from the seller's notification).
Route::get('products/review_status/{id}', [\App\Http\Controllers\API\ProductApisController::class, 'reviewStatus'])->where('id', '[0-9]+')->name('products.review_status');
Route::get('seller/products/review_status/{id}', [\App\Http\Controllers\API\ProductApisController::class, 'reviewStatus'])->where('id', '[0-9]+')->name('seller.products.review_status');
// Seller: send an own rejected product back to the approval queue (is_approved 2 -> 0).
Route::post('seller/products/resubmit', [\App\Http\Controllers\API\ProductApisController::class, 'resubmitForReview'])->name('seller.products.resubmit');
