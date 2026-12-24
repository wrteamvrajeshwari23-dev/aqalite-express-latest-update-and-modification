<?php

use Illuminate\Support\Facades\Route;

// Loaded inside the authenticated panel group of routes/api.php.

// Stock Management list: inline edit of stock / price / discounted price / low stock limit of one variant.
Route::post('stock/inline_update', [\App\Http\Controllers\API\StockApiController::class, 'inlineUpdate'])->name('stock.inline_update');
Route::post('seller/stock/inline_update', [\App\Http\Controllers\API\StockApiController::class, 'inlineUpdate'])->name('seller.stock.inline_update');
