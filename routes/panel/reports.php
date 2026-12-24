<?php

use App\Http\Controllers\API\ScheduledReportApiController;
use App\Http\Controllers\API\SellerListToolsApiController;
use Illuminate\Support\Facades\Route;

// Loaded inside the authenticated panel group of routes/api.php.

// Reports > Scheduled reports (sent by panel:send-scheduled-reports). Under sales_reports/ so the existing permission
// rules apply: admin custom roles need sales_reports (each report also needs its own report permission, checked in the
// controller); seller users need sales_reports (SellerUserAccess 'seller/sales_reports').
Route::get('sales_reports/scheduled', [ScheduledReportApiController::class, 'adminList']);
Route::post('sales_reports/scheduled/save', [ScheduledReportApiController::class, 'adminSave']);
Route::post('sales_reports/scheduled/delete', [ScheduledReportApiController::class, 'adminDelete']);

Route::get('seller/sales_reports/scheduled', [ScheduledReportApiController::class, 'sellerList']);
Route::post('seller/sales_reports/scheduled/save', [ScheduledReportApiController::class, 'sellerSave']);
Route::post('seller/sales_reports/scheduled/delete', [ScheduledReportApiController::class, 'sellerDelete']);

// Seller panel list tools (the admin exports / bulk actions refuse seller logins): CSV export of the seller's own orders
// and products, bulk product status. Seller users: seller/orders needs order_list, seller/products product_list (export)
// or product_update (bulk_status), via SellerUserAccess.
Route::get('seller/orders/export', [SellerListToolsApiController::class, 'ordersExport']);
Route::get('seller/products/export', [SellerListToolsApiController::class, 'productsExport']);
Route::post('seller/products/bulk_status', [SellerListToolsApiController::class, 'productStatus']);
