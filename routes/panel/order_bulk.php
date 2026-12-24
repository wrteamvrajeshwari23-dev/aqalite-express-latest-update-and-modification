<?php

use Illuminate\Support\Facades\Route;

// Loaded inside the authenticated panel group of routes/api.php.

// CSV export of the admin Self-pickup orders list (current filters, all pages). The "exports/orders" prefix makes
// EnforcePanelPermissions ask for order_list or self_pickup_order_list, like the Orders export.
Route::get('exports/orders/self_pickup', [\App\Http\Controllers\API\ListExportApiController::class, 'selfPickupOrders'])->name('exports.orders.self_pickup');

// Invoices / delivery receipts of the selected orders as ONE PDF (bulk bar "Download PDF" / "Print"): { ids[], disposition:
// download | inline }, at most 100 orders. Seller: only orders holding its own items, only its own part (same scoping
// as the single downloads). Read-only POSTs (PanelPermissionMap READ_ONLY_POST_TAILS, SellerUserAccess).
Route::post('orders/bulk_invoices', [\App\Http\Controllers\API\OrderDocumentsApiController::class, 'invoices'])->name('orders.bulk_invoices');
Route::post('orders/bulk_delivery_receipts', [\App\Http\Controllers\API\OrderDocumentsApiController::class, 'deliveryReceipts'])->name('orders.bulk_delivery_receipts');
Route::post('seller/orders/bulk_invoices', [\App\Http\Controllers\API\OrderDocumentsApiController::class, 'sellerInvoices'])->name('seller.orders.bulk_invoices');
Route::post('seller/orders/bulk_delivery_receipts', [\App\Http\Controllers\API\OrderDocumentsApiController::class, 'sellerDeliveryReceipts'])->name('seller.orders.bulk_delivery_receipts');
// Delivery boy: only orders assigned to the rider (the order or one of its items).
Route::post('delivery_boy/orders/bulk_invoices', [\App\Http\Controllers\API\OrderDocumentsApiController::class, 'riderInvoices'])->name('delivery_boy.orders.bulk_invoices');
Route::post('delivery_boy/orders/bulk_delivery_receipts', [\App\Http\Controllers\API\OrderDocumentsApiController::class, 'riderDeliveryReceipts'])->name('delivery_boy.orders.bulk_delivery_receipts');
