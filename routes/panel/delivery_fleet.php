<?php

use Illuminate\Support\Facades\Route;

// Loaded inside the authenticated panel group of routes/api.php.

// Seller panel, Delivery boys > Cash collection: the cash the seller's own riders hold and their hand-ins, and recording
// a hand-in. Scoped to the logged-in seller's riders (CashCollectionApiController); the admin list covers the
// platform's riders only, so without these a seller-fleet rider's cash could never be settled.
Route::get('seller/delivery_fleet/cash_collection', [\App\Http\Controllers\API\CashCollectionApiController::class, 'sellerCashCollection'])
    ->name('seller.delivery_fleet.cash_collection');
Route::post('seller/delivery_fleet/cash_collection/save', [\App\Http\Controllers\API\CashCollectionApiController::class, 'sellerSave'])
    ->name('seller.delivery_fleet.cash_collection.save');
