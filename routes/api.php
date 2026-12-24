<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});
Route::group(['prefix' => 'install'], function () {

    Route::get('check-composer-updates', [\App\Http\Controllers\InstallController::class, 'checkUpdates'])->name('checkComposerUpdates')->middleware('throttle:10,1');
    Route::get('requirements', [\App\Http\Controllers\InstallController::class, 'getRequirements'])->middleware('throttle:30,1');
    Route::post('database', [\App\Http\Controllers\InstallController::class, 'setDatabase'])->middleware('demo.readonly');
    Route::post('purchase_code', [\App\Http\Controllers\InstallController::class, 'checkPurchaseCode'])->middleware('demo.readonly');
});

Route::post('login', [\App\Http\Controllers\API\AdminAuthController::class, 'login'])->middleware('throttle:10,1');
Route::post('forgot_password', [\App\Http\Controllers\API\AdminAuthController::class, 'forgetPassword'])->name('forget-password')->middleware('throttle:5,1');
Route::post('reset-password', [\App\Http\Controllers\API\AdminAuthController::class, 'resetPassword'])->name('reset-password')->middleware(['throttle:5,1', 'demo.readonly']);
Route::get('system_languages', [\App\Http\Controllers\API\LanguageApiController::class, 'getSystemLanguages']);
Route::get('active_languages', [\App\Http\Controllers\API\LanguageApiController::class, 'getActiveLanguages']);
Route::get('theme', [\App\Http\Controllers\API\ThemeApiController::class, 'index']);
Route::get('theme/admin', [\App\Http\Controllers\API\ThemeApiController::class, 'adminPanel']);

Route::post('seller/register', [\App\Http\Controllers\API\AdminAuthController::class, 'sellerRegister'])->middleware(['throttle:10,1', 'demo.readonly']);
Route::get('seller/privacy_policy', [\App\Http\Controllers\SellerController::class, 'getPrivacyPolicy']);
Route::get('seller/cities', [\App\Http\Controllers\API\CityApiController::class, 'getCities']);

Route::get('custom_fields/date_format', [\App\Http\Controllers\API\CustomFieldApiController::class, 'getDateFormat']);
Route::get('custom_fields/list', [\App\Http\Controllers\API\CustomFieldApiController::class, 'getCustomFields']);

Route::get('delivery_boy/sellers', [\App\Http\Controllers\API\SellerDeliveryFleetApiController::class, 'registrationSellers']);
Route::post('delivery_boy/register', [\App\Http\Controllers\API\AdminAuthController::class, 'deliveryBoyRegister'])->middleware(['throttle:10,1', 'demo.readonly']);

Route::post('delivery_boy/privacy_policy', [\App\Http\Controllers\DeliveryBoyController::class, 'getPrivacyPolicy']);
Route::get('delivery_boy/cities', [\App\Http\Controllers\API\CityApiController::class, 'getCities']);

Route::get('validate', [\App\Http\Controllers\API\AdminAuthController::class, 'validateLogin']);

Route::get('delivery-boy-privacy-policy', [\App\Http\Controllers\API\PrivacyPolicyDeliveryBoyApiController::class, 'printPrivacyPolicy']);
Route::get('delivery-boy-terms-conditions', [\App\Http\Controllers\API\PrivacyPolicyDeliveryBoyApiController::class, 'printTermsConditions']);

Route::get('seller-privacy-policy', [\App\Http\Controllers\API\PrivacyPolicyDeliveryBoyApiController::class, 'printPrivacyPolicy']);
Route::get('seller-terms-conditions', [\App\Http\Controllers\API\PrivacyPolicyDeliveryBoyApiController::class, 'printTermsConditions']);

Route::get('seller/categories', [\App\Http\Controllers\API\CategoryApiController::class, 'getMainCategories']);
Route::get('seller/seller_commission', [\App\Http\Controllers\API\SellerApiController::class, 'getSellerCommission']);
// Category access new sellers start with ('all' / 'selected'), for the Add Seller and seller registration forms.
Route::get('seller/default_category_access', [\App\Http\Controllers\API\SellerApiController::class, 'getDefaultCategoryAccess']);

Route::get('role', [\App\Http\Controllers\API\RoleApiController::class, 'index']);

Route::get('categories', [\App\Http\Controllers\API\CategoryApiController::class, 'getCategories']);

Route::get('cities', [\App\Http\Controllers\API\CityApiController::class, 'getCities']);

Route::get('policies', [\App\Http\Controllers\SellerController::class, 'getPolicies']);

Route::get('modules', [\App\Http\Controllers\API\ModulesApiController::class, 'index']);

// Public (no token): non-sensitive flags for partner apps before login
Route::get('settings', [\App\Http\Controllers\Controller::class, 'getPublicSettings']);

// panel.access: sellers / delivery boys only reach their own routes and the shared ones (EnsurePanelAccess)
// demo.readonly: in demo mode nothing can be added, edited or deleted (BlockWritesInDemoMode)
// panel.permission: custom admin roles must hold a permission of the module they call (EnforcePanelPermissions)
// Panel sign-out: revokes the token and clears the httpOnly panel cookie. Not behind demo.readonly (signing out is not a write).
Route::middleware(['auth:api', 'panel.access', 'panel.permission'])->post('logout', [\App\Http\Controllers\API\AdminAuthController::class, 'logout'])->name('panel.logout');

Route::middleware(['auth:api', 'panel.access', 'panel.permission', 'demo.readonly', 'panel.audit', 'panel.guard'])->group(function () {
    // Panel usability features, one file per area (admin routes, and seller routes under the "seller" prefix).
    foreach (glob(__DIR__ . '/panel/*.php') as $panelRoutes) {
        require $panelRoutes;
    }

    // Maintenance routes: Super Admin only (moved here from routes/web.php, where they were anonymous).
    Route::middleware(\App\Http\Middleware\SuperAdminOnly::class)->group(function () {
        Route::post('clear', function () {
            foreach (['cache' => 'cache:clear', 'config' => 'config:clear', 'route' => 'route:clear', 'view' => 'view:clear'] as $key => $command) {
                \Illuminate\Support\Facades\Artisan::call($command);
                $data[$key] = \Illuminate\Support\Facades\Artisan::output();
            }
            return \App\Helpers\CommonHelper::responseSuccessWithData('cache_cleared_successfully', $data);
        });
        Route::post('migration', function () {
            try {
                \App\Services\SystemMigrator::run();
            } catch (\Throwable $e) {
                // Super Admin only route: safe to return the exact failing step.
                return response()->json(['status' => 0, 'message' => $e->getMessage()], 500);
            }
            return response()->json(['status' => 1, 'message' => 'Database updated successfully']);
        });
        Route::post('migrate', function () {
            \Illuminate\Support\Facades\Artisan::call('migrate', ['--force' => true]);
            return \Illuminate\Support\Facades\Artisan::output();
        });
        Route::post('linkstorage', function () {
            \Illuminate\Support\Facades\Artisan::call('storage:link');
            return \Illuminate\Support\Facades\Artisan::output();
        });
    });

    Route::get('delivery_boy_salary', [\App\Http\Controllers\API\DeliveryBoysApiController::class, 'getSalary']);
    Route::post('delivery_boy_salary/add', [\App\Http\Controllers\API\DeliveryBoysApiController::class, 'addSalary'])->name('delivery_boy_salary.add');
    Route::post('delivery_boy_salary/update', [\App\Http\Controllers\API\DeliveryBoysApiController::class, 'updateSalary'])->name('delivery_boy_salary.update');
    Route::post('delivery_boy_salary/delete', [\App\Http\Controllers\API\DeliveryBoysApiController::class, 'deleteSalary'])->name('delivery_boy_salary.delete');
    Route::post('modules/update', [\App\Http\Controllers\API\ModulesApiController::class, 'update'])->name('modules.update');
    Route::post('modules/updateOrder', [\App\Http\Controllers\API\ModulesApiController::class, 'updateModulesOrder'])->name('modules.updateOrder');
    Route::get('admin_settings', [\App\Http\Controllers\Controller::class, 'getAdminSettings']);
    // Signed, 10-minute link to a POS invoice (admins: any order; sellers: their own)
    Route::get('pos/invoice_link/{id}', [\App\Http\Controllers\API\SellerPosController::class, 'invoiceLink']);
    // CSV exports of the admin lists (current filters, all pages)
    Route::get('exports/orders', [\App\Http\Controllers\API\ListExportApiController::class, 'orders'])->name('exports.orders');
    Route::get('exports/customers', [\App\Http\Controllers\API\ListExportApiController::class, 'customers'])->name('exports.customers');
    Route::get('exports/sellers', [\App\Http\Controllers\API\ListExportApiController::class, 'sellers'])->name('exports.sellers');
    Route::get('exports/delivery_boys', [\App\Http\Controllers\API\ListExportApiController::class, 'deliveryBoys'])->name('exports.delivery_boys');
    Route::get('exports/transactions', [\App\Http\Controllers\API\ListExportApiController::class, 'transactions'])->name('exports.transactions');
    Route::get('exports/products', [\App\Http\Controllers\API\ListExportApiController::class, 'products'])->name('exports.products');
    // Bulk actions (each item goes through the single action)
    Route::post('bulk/orders/status', [\App\Http\Controllers\API\BulkActionsApiController::class, 'orderStatus'])->name('bulk.orders.status');
    Route::post('bulk/sellers/status', [\App\Http\Controllers\API\BulkActionsApiController::class, 'sellerStatus'])->name('bulk.sellers.status');
    Route::post('bulk/sellers/category_access', [\App\Http\Controllers\API\BulkActionsApiController::class, 'sellerCategoryAccess'])->name('bulk.sellers.category_access');
    Route::post('bulk/products/status', [\App\Http\Controllers\API\BulkActionsApiController::class, 'productStatus'])->name('bulk.products.status');
    // Admin tools (admins only; checked in each controller)
    Route::get('system_status', [\App\Http\Controllers\API\SystemStatusApiController::class, 'index']);
    Route::get('dashboard/module_comparison', [\App\Http\Controllers\API\ReportsApiController::class, 'moduleComparison']);
    // Customers > Stock Alerts (back in stock + price drop)
    Route::get('stock_alerts', [\App\Http\Controllers\API\StockAlertsApiController::class, 'list']);
    Route::get('stock_alerts/settings', [\App\Http\Controllers\API\StockAlertsApiController::class, 'settings']);
    Route::post('stock_alerts/settings', [\App\Http\Controllers\API\StockAlertsApiController::class, 'saveSettings'])->name('stock_alerts.settings');
    Route::post('stock_alerts/send_now', [\App\Http\Controllers\API\StockAlertsApiController::class, 'sendNow'])->middleware('throttle:10,1')->name('stock_alerts.send_now');
    Route::post('stock_alerts/cancel', [\App\Http\Controllers\API\StockAlertsApiController::class, 'cancel'])->name('stock_alerts.cancel');
    Route::get('abandoned_carts', [\App\Http\Controllers\API\AdminCartsApiController::class, 'list']);
    Route::get('abandoned_carts/items', [\App\Http\Controllers\API\AdminCartsApiController::class, 'items']);
    Route::get('abandoned_carts/sellers', [\App\Http\Controllers\API\AdminCartsApiController::class, 'sellers']);
    Route::get('abandoned_carts/reminder_channels', [\App\Http\Controllers\API\AdminCartsApiController::class, 'reminderChannels']);
    Route::post('abandoned_carts/remind', [\App\Http\Controllers\API\AdminCartsApiController::class, 'remind']);
    Route::post('sms_templates/send_test', [\App\Http\Controllers\API\TemplateTestApiController::class, 'sms'])->name('sms_templates.send_test');
    Route::get('notification_templates/test_targets', [\App\Http\Controllers\API\TemplateTestApiController::class, 'pushTargets']);
    Route::post('notification_templates/send_test', [\App\Http\Controllers\API\TemplateTestApiController::class, 'push'])->name('notification_templates.send_test');
    // Setup checklist (admins only; checked in the controller)
    Route::get('setup_progress', [\App\Http\Controllers\API\SetupProgressApiController::class, 'index']);
    // POST (it seeds the database): a GET could be fired by any link or image the admin opens.
    Route::post('supported_language', function () {
        if (!in_array(auth()->user()->role_id, [1, 2])) {
            return \App\Helpers\CommonHelper::responseError('unauthorized_access_2');
        }
        \Illuminate\Support\Facades\Artisan::call('db:seed', [
            '--class' => 'SupportedLanguageSeeder',
            '--force' => true,
            '--no-interaction' => true,
        ]);
        return \App\Helpers\CommonHelper::responseSuccess('supported_languages_added_successfully');
    });
    Route::get('dashboard', [\App\Http\Controllers\Controller::class, 'index']);
    Route::get('pending_counts', [\App\Http\Controllers\API\PendingCountsApiController::class, 'index']);
    Route::get('get_top_notifications', [\App\Http\Controllers\Controller::class, 'getTopNotifications']);
    Route::post('notification_read', [\App\Http\Controllers\Controller::class, 'markAsReadNotifications']);
    Route::get('create_slug/{text}', [\App\Http\Controllers\Controller::class, 'createSlug']);

    Route::group(['prefix' => 'categories'], function () {
        Route::get('main', [\App\Http\Controllers\API\CategoryApiController::class, 'getMainCategories']);
        Route::get('active', [\App\Http\Controllers\API\CategoryApiController::class, 'getActiveCategories']);
        Route::post('save', [\App\Http\Controllers\API\CategoryApiController::class, 'save'])->name('categories.save');
        Route::post('update', [\App\Http\Controllers\API\CategoryApiController::class, 'update'])->name('categories.update');
        Route::post('delete', [\App\Http\Controllers\API\CategoryApiController::class, 'delete'])->name('categories.delete');
        Route::get('delete_preview', [\App\Http\Controllers\API\CategoryApiController::class, 'deletePreview'])->name('categories.delete_preview');
        Route::get('options', [\App\Http\Controllers\API\CategoryApiController::class, 'getOptions']);
        Route::get('options_json', [\App\Http\Controllers\API\CategoryApiController::class, 'getOptionsJson']);
        Route::get('row_order', [\App\Http\Controllers\API\CategoryApiController::class, 'getCategoriesByRowOrder']);
        Route::post('updateOrder', [\App\Http\Controllers\API\CategoryApiController::class, 'updateCategoriesOrder'])->name('categories.updateOrder');
        Route::get('product_count', [\App\Http\Controllers\API\CategoryApiController::class, 'countProductCategoryWise']);
        Route::get('seller_categories', [\App\Http\Controllers\API\CategoryApiController::class, 'getSellerCategories']);
        Route::get('/check-slug/{slug}', [\App\Http\Controllers\API\CategoryApiController::class, 'checkSlug']);
    });

    Route::group(['prefix' => 'blog_categories'], function () {
        Route::get('/', [\App\Http\Controllers\API\BlogsApiController::class, 'getBlogCategories']);
        Route::post('save', [\App\Http\Controllers\API\BlogsApiController::class, 'createBlogCategory'])->name('blog_categories.save');
        Route::post('update', [\App\Http\Controllers\API\BlogsApiController::class, 'updateBlogCategory'])->name('blog_categories.update');
        Route::post('delete/{id}', [\App\Http\Controllers\API\BlogsApiController::class, 'deleteBlogCategory'])->name('blog_categories.delete');
        Route::get('delete_preview/{id}', [\App\Http\Controllers\API\BlogsApiController::class, 'blogCategoryDeletePreview'])->name('blog_categories.delete_preview');
        Route::get('dropdown', [\App\Http\Controllers\API\BlogsApiController::class, 'getBlogCategoriesForDropdown']);
    });

    Route::get('blog_tags', [\App\Http\Controllers\API\BlogsApiController::class, 'getBlogTags']);

    Route::group(['prefix' => 'blogs'], function () {
        Route::get('/', [\App\Http\Controllers\API\BlogsApiController::class, 'getBlogs']);
        Route::post('/', [\App\Http\Controllers\API\BlogsApiController::class, 'getBlogs']);
        Route::post('save', [\App\Http\Controllers\API\BlogsApiController::class, 'createBlog'])->name('blogs.save');
        Route::post('update/{id}', [\App\Http\Controllers\API\BlogsApiController::class, 'updateBlog'])->name('blogs.update');
        Route::post('delete/{id}', [\App\Http\Controllers\API\BlogsApiController::class, 'deleteBlog'])->name('blogs.delete');
        Route::get('delete_preview/{id}', [\App\Http\Controllers\API\BlogsApiController::class, 'blogDeletePreview'])->name('blogs.delete_preview');
    });
    Route::post('/google_gemini', [\App\Http\Controllers\API\BlogsApiController::class, 'googleGeminiAI'])->middleware('throttle:60,1')->name('blogs.google_gemini');
    // Free-text prompt (product description): the server holds the Gemini key, the browser never sees it.
    Route::post('/google_gemini_prompt', [\App\Http\Controllers\API\StoreSettingsApiController::class, 'googleGeminiAI'])->middleware('throttle:60,1')->name('google_gemini_prompt');

    Route::group(['prefix' => 'subscription_plans'], function () {
        Route::get('/', [\App\Http\Controllers\API\SubscriptionPlansApiController::class, 'getPlans']);
        Route::get('check_free_delivery_time_slots', [\App\Http\Controllers\API\SubscriptionPlansApiController::class, 'checkFreeDeliveryTimeSlots'])->name('subscription_plans.check_free_delivery_time_slots');
        Route::get('setting', [\App\Http\Controllers\API\SubscriptionPlansApiController::class, 'getSetting'])->name('subscription_plans.setting');
        Route::post('save', [\App\Http\Controllers\API\SubscriptionPlansApiController::class, 'save'])->name('subscription_plans.save');
        Route::post('update/{id}', [\App\Http\Controllers\API\SubscriptionPlansApiController::class, 'update'])->name('subscription_plans.update');
        Route::post('update_setting', [\App\Http\Controllers\API\SubscriptionPlansApiController::class, 'updateSetting'])->name('subscription_plans.update_setting');
        Route::post('delete/{id}', [\App\Http\Controllers\API\SubscriptionPlansApiController::class, 'delete'])->name('subscription_plans.delete');
    });

    Route::group(['prefix' => 'subscription_faqs'], function () {
        Route::get('/', [\App\Http\Controllers\API\SubscriptionPlansApiController::class, 'getFaqs'])->name('subscription_faqs.get');
        Route::post('save', [\App\Http\Controllers\API\SubscriptionPlansApiController::class, 'saveFaq'])->name('subscription_faqs.save');
        Route::post('update/{id}', [\App\Http\Controllers\API\SubscriptionPlansApiController::class, 'updateFaq'])->name('subscription_faqs.update');
        Route::post('update_order', [\App\Http\Controllers\API\SubscriptionPlansApiController::class, 'updateFaqsOrder'])->name('subscription_faqs.update_order');
        Route::post('delete/{id}', [\App\Http\Controllers\API\SubscriptionPlansApiController::class, 'deleteFaq'])->name('subscription_faqs.delete');
    });

    Route::group(['prefix' => 'seo_settings'], function () {
        Route::get('/', [\App\Http\Controllers\API\SeoSettingsApiController::class, 'getSeoSettings']);
        Route::post('save', [\App\Http\Controllers\API\SeoSettingsApiController::class, 'save'])->name('seo_settings.save');
        Route::post('update', [\App\Http\Controllers\API\SeoSettingsApiController::class, 'update'])->name('seo_settings.update');
        Route::post('delete', [\App\Http\Controllers\API\SeoSettingsApiController::class, 'delete'])->name('seo_settings.delete');
    });

    Route::group(['prefix' => 'products'], function () {
        Route::post('ai_write', [\App\Http\Controllers\API\AiAssistApiController::class, 'product'])->middleware('throttle:20,1')->name('products.ai_write');
        // Videos in the product media slider
        Route::get('videos', [\App\Http\Controllers\API\ProductVideoApiController::class, 'list']);
        Route::post('videos/upload', [\App\Http\Controllers\API\ProductVideoApiController::class, 'upload'])->middleware('throttle:30,1')->name('products.videos.upload');
        Route::post('videos/delete', [\App\Http\Controllers\API\ProductVideoApiController::class, 'delete'])->name('products.videos.delete');
        Route::post('videos/sort', [\App\Http\Controllers\API\ProductVideoApiController::class, 'sort'])->name('products.videos.sort');
        Route::get('/', [\App\Http\Controllers\API\ProductApisController::class, 'getProducts']);
        Route::get('active', [\App\Http\Controllers\API\ProductApisController::class, 'getActiveProducts']);
        Route::get('ratings', [\App\Http\Controllers\API\ProductApisController::class, 'ratings']);

        Route::post('save', [\App\Http\Controllers\API\ProductApisController::class, 'save'])->name('products.save');
        Route::post('update', [\App\Http\Controllers\API\ProductApisController::class, 'update'])->name('products.update');
        Route::post('delete', [\App\Http\Controllers\API\ProductApisController::class, 'delete'])->name('products.delete');
        Route::post('multiple_delete', [\App\Http\Controllers\API\ProductApisController::class, 'multipleDelete'])->name('products.multiple_delete');

        Route::get('edit/{id}', [\App\Http\Controllers\API\ProductApisController::class, 'edit']);

        Route::post('change', [\App\Http\Controllers\API\ProductApisController::class, 'changeStatus'])->name('products.change');
        // Approve / reject (is_approved 1 / 2), admins only: Approve Requests page and Product View
        Route::post('approval', [\App\Http\Controllers\API\ProductApisController::class, 'changeApproval'])->name('products.approval');

        Route::get('product_info', [\App\Http\Controllers\API\ProductApisController::class, 'getProducts']);
        Route::get('order_list', [\App\Http\Controllers\API\ProductApisController::class, 'getProductsOrderList']);
        Route::post('updateOrder', [\App\Http\Controllers\API\ProductApisController::class, 'updateProductsOrder'])->name('products.updateOrder');

        Route::post('bulk_upload', [\App\Http\Controllers\API\ProductApisController::class, 'bulkUpload'])->name('products.bulk_upload');
        Route::get('download_sample_file_excel', [\App\Http\Controllers\API\ProductApisController::class, 'downloadSampleFileExcel']);
        Route::get('download_product_data_excel', [\App\Http\Controllers\API\ProductApisController::class, 'downloadProductDataExcel']);
        Route::post('bulk_update', [\App\Http\Controllers\API\ProductApisController::class, 'bulkUpdate'])->name('products.bulk_update');
        Route::get('ratings_list', [\App\Http\Controllers\API\Customer\ProductsApiController::class, 'productRatingsList']);
        Route::group(['prefix' => 'taxes'], function () {
            Route::get('/', [\App\Http\Controllers\API\TaxesApiController::class, 'getTaxes']);
            Route::post('save', [\App\Http\Controllers\API\TaxesApiController::class, 'save'])->name('taxes.save');
            Route::post('update', [\App\Http\Controllers\API\TaxesApiController::class, 'update'])->name('taxes.update');
            Route::post('delete', [\App\Http\Controllers\API\TaxesApiController::class, 'delete'])->name('taxes.delete');
            Route::group(['prefix' => 'rules'], function () {
                Route::get('/', [\App\Http\Controllers\API\TaxRulesApiController::class, 'list']);
                Route::get('options', [\App\Http\Controllers\API\TaxRulesApiController::class, 'options']);
                Route::get('states', [\App\Http\Controllers\API\TaxRulesApiController::class, 'states']);
                Route::post('save', [\App\Http\Controllers\API\TaxRulesApiController::class, 'save']);
                Route::post('delete', [\App\Http\Controllers\API\TaxRulesApiController::class, 'delete']);
            });
        });
        Route::group(['prefix' => 'brands'], function () {
            Route::get('/', [\App\Http\Controllers\API\BrandsApiController::class, 'list']);
            Route::post('save', [\App\Http\Controllers\API\BrandsApiController::class, 'save'])->name('brands.save');
            Route::post('update', [\App\Http\Controllers\API\BrandsApiController::class, 'update'])->name('brands.update');
            Route::post('delete', [\App\Http\Controllers\API\BrandsApiController::class, 'delete'])->name('brands.delete');
            Route::get('/get', [\App\Http\Controllers\API\BrandsApiController::class, 'getBrands']);
        });
        Route::group(['prefix' => 'addons'], function () {
            Route::get('/', [\App\Http\Controllers\API\AddonApiController::class, 'list']);
            Route::post('save', [\App\Http\Controllers\API\AddonApiController::class, 'save'])->name('addons.save');
            Route::post('update', [\App\Http\Controllers\API\AddonApiController::class, 'update'])->name('addons.update');
            Route::post('delete', [\App\Http\Controllers\API\AddonApiController::class, 'delete'])->name('addons.delete');
        });
        Route::group(['prefix' => 'attributes'], function () {
            Route::get('/', [\App\Http\Controllers\API\AttributesApiController::class, 'list']);
            Route::post('save', [\App\Http\Controllers\API\AttributesApiController::class, 'save'])->name('attributes.save');
            Route::post('update', [\App\Http\Controllers\API\AttributesApiController::class, 'update'])->name('attributes.update');
            Route::post('delete', [\App\Http\Controllers\API\AttributesApiController::class, 'delete'])->name('attributes.delete');
            Route::get('/get', [\App\Http\Controllers\API\AttributesApiController::class, 'getAttributes']);
        });
        Route::group(['prefix' => 'tags'], function () {
            Route::get('/', [\App\Http\Controllers\API\TagsApiController::class, 'search']);
        });
        Route::get('get_product_variants', [\App\Http\Controllers\API\ProductApisController::class, 'getProductVariants']);
        Route::post('update_variant_stock', [\App\Http\Controllers\API\ProductApisController::class, 'updateVariantStock']);
    });

    Route::group(['prefix' => 'sellers'], function () {
        Route::get('/', [\App\Http\Controllers\API\SellerApiController::class, 'getSellers']);
        Route::post('save', [\App\Http\Controllers\API\SellerApiController::class, 'save'])->name('sellers.save');
        Route::post('update', [\App\Http\Controllers\API\SellerApiController::class, 'update'])->name('sellers.update');
        Route::post('delete', [\App\Http\Controllers\API\SellerApiController::class, 'delete'])->name('sellers.delete');
        Route::get('delete_preview', [\App\Http\Controllers\API\SellerApiController::class, 'deletePreview'])->name('sellers.delete_preview');
        Route::post('force_delete', [\App\Http\Controllers\API\SellerApiController::class, 'forceDelete'])->name('sellers.force_delete');
        Route::get('edit/{id}', [\App\Http\Controllers\API\SellerApiController::class, 'edit']);
        Route::post('update_status', [\App\Http\Controllers\API\SellerApiController::class, 'updateStatus'])->name('sellers.update-status');
        // Registration review: short rejection history + "may resubmit" / "rejected permanently" switch (admin only)
        Route::get('rejection_history', [\App\Http\Controllers\API\RegistrationReviewApiController::class, 'sellerHistory']);
        Route::post('resubmit_permission', [\App\Http\Controllers\API\RegistrationReviewApiController::class, 'sellerPermission'])->name('sellers.resubmit_permission');
        Route::post('block', [\App\Http\Controllers\API\RegistrationReviewApiController::class, 'sellerBlock'])->name('sellers.block');
        Route::post('unblock', [\App\Http\Controllers\API\RegistrationReviewApiController::class, 'sellerUnblock'])->name('sellers.unblock');
        Route::get('commission_deals', [\App\Http\Controllers\API\CommissionDealsApiController::class, 'index']);
        // One seller's invoice + delivery receipt settings (admin side)
        Route::get('invoice_settings/{id}', [\App\Http\Controllers\API\InvoiceSettingsApiController::class, 'sellerShow'])->whereNumber('id');
        Route::post('invoice_settings/update', [\App\Http\Controllers\API\InvoiceSettingsApiController::class, 'sellerSave'])->name('sellers.invoice_settings.update');
        Route::post('invoice_settings/reset', [\App\Http\Controllers\API\InvoiceSettingsApiController::class, 'sellerReset'])->name('sellers.invoice_settings.reset');
        Route::post('invoice_settings/preview', [\App\Http\Controllers\API\InvoiceSettingsApiController::class, 'sellerPreview']);
    });

    Route::group(['prefix' => 'custom_fields'], function () {
        Route::post('save', [\App\Http\Controllers\API\CustomFieldApiController::class, 'save'])->name('custom_fields.save');
        Route::post('update', [\App\Http\Controllers\API\CustomFieldApiController::class, 'update'])->name('custom_fields.update');
        Route::post('update_preview', [\App\Http\Controllers\API\CustomFieldApiController::class, 'updatePreview'])->name('custom_fields.update_preview');
        Route::post('delete', [\App\Http\Controllers\API\CustomFieldApiController::class, 'delete'])->name('custom_fields.delete');
        Route::get('delete_preview', [\App\Http\Controllers\API\CustomFieldApiController::class, 'deletePreview'])->name('custom_fields.delete_preview');
        Route::post('update_status', [\App\Http\Controllers\API\CustomFieldApiController::class, 'updateStatus'])->name('custom_fields.update_status');
    });


    Route::group(['prefix' => 'promo_code'], function () {
        Route::post('ai_suggest', [\App\Http\Controllers\API\AiAssistApiController::class, 'promo'])->middleware('throttle:20,1')->name('promo_code.ai_suggest');
        Route::get('/', [\App\Http\Controllers\API\PromoCodeApiController::class, 'index']);
        Route::post('save', [\App\Http\Controllers\API\PromoCodeApiController::class, 'save'])->name('promo_code.save');
        Route::post('update', [\App\Http\Controllers\API\PromoCodeApiController::class, 'update'])->name('promo_code.update');
        Route::post('delete', [\App\Http\Controllers\API\PromoCodeApiController::class, 'delete'])->name('promo_code.delete');
    });

    Route::group(['prefix' => 'delivery_settings'], function () {
        Route::get('/', [\App\Http\Controllers\API\TimeSlotsApiController::class, 'index']);
        Route::get('check_active_subscription_plans', [\App\Http\Controllers\API\TimeSlotsApiController::class, 'checkActiveSubscriptionPlans'])->name('time_slots.check_active_subscription_plans');
        Route::post('save', [\App\Http\Controllers\API\TimeSlotsApiController::class, 'save'])->name('time_slots.save');
        Route::post('update', [\App\Http\Controllers\API\TimeSlotsApiController::class, 'update'])->name('time_slots.update');
        Route::post('delete', [\App\Http\Controllers\API\TimeSlotsApiController::class, 'delete'])->name('time_slots.delete');
        Route::post('saveTimeSlotsSettings', [\App\Http\Controllers\API\TimeSlotsApiController::class, 'saveTimeSlotsSettings'])->name('time_slots.saveTimeSlotsSettings');
        Route::get('getTimeSlotsSettings', [\App\Http\Controllers\API\TimeSlotsApiController::class, 'getTimeSlotsSettings']);
    });

    Route::group(['prefix' => 'payment_methods'], function () {
        Route::get('/', [\App\Http\Controllers\API\PaymentMethodsApiController::class, 'index']);
        Route::post('save', [\App\Http\Controllers\API\PaymentMethodsApiController::class, 'save'])->name('payment_methods.save');
    });

    Route::group(['prefix' => 'sms_settings'], function () {
        Route::get('/', [\App\Http\Controllers\API\SmsSettingsApiController::class, 'index']);
        Route::post('save', [\App\Http\Controllers\API\SmsSettingsApiController::class, 'save'])->name('sms_settings.save');
    });

    Route::middleware(\App\Http\Middleware\SuperAdminOnly::class)->prefix('external_storage')->group(function () {
        Route::get('/', [\App\Http\Controllers\API\ExternalStorageApiController::class, 'index']);
        Route::post('test', [\App\Http\Controllers\API\ExternalStorageApiController::class, 'test'])->name('external_storage.test');
        Route::post('save', [\App\Http\Controllers\API\ExternalStorageApiController::class, 'save'])->name('external_storage.save');
    });

    Route::group(['prefix' => 'sms_templates'], function () {
        Route::post('ai_write', [\App\Http\Controllers\API\AiAssistApiController::class, 'template'])->defaults('channel', 'sms')->middleware('throttle:20,1')->name('sms_templates.ai_write');
        Route::get('/', [\App\Http\Controllers\API\SmsTemplatesApiController::class, 'index']);
        Route::post('save', [\App\Http\Controllers\API\SmsTemplatesApiController::class, 'save'])->name('sms_templates.save');
        Route::post('update', [\App\Http\Controllers\API\SmsTemplatesApiController::class, 'update'])->name('sms_templates.update');
    });

    // Reports (seller-wise; the controller locks seller logins to their own seller)
    Route::get('reports/{type}', [\App\Http\Controllers\API\ReportsApiController::class, 'show'])->where('type', '[a-z_]+');
    Route::get('reports/{type}/export', [\App\Http\Controllers\API\ReportsApiController::class, 'export'])->where('type', '[a-z_]+');
    // Admin POS Orders Report (all sellers' POS orders) and its store filter
    Route::get('pos-reports', [\App\Http\Controllers\API\ReportsApiController::class, 'posOrders']);
    Route::get('get-stores', [\App\Http\Controllers\API\ReportsApiController::class, 'posStores']);

    // Date-wise application logs (Super Admin only; checked in the controller)
    Route::group(['prefix' => 'logs'], function () {
        Route::get('/', [\App\Http\Controllers\API\LogsApiController::class, 'index']);
        Route::post('settings', [\App\Http\Controllers\API\LogsApiController::class, 'saveSettings'])->name('logs.save_settings');
        Route::get('{date}', [\App\Http\Controllers\API\LogsApiController::class, 'entries'])->where('date', '\d{4}-\d{2}-\d{2}');
        Route::get('{date}/download', [\App\Http\Controllers\API\LogsApiController::class, 'download'])->where('date', '\d{4}-\d{2}-\d{2}');
        Route::post('{date}/delete', [\App\Http\Controllers\API\LogsApiController::class, 'delete'])->where('date', '\d{4}-\d{2}-\d{2}')->name('logs.delete');
    });

    // Admin activity log: who created / edited / deleted what (main Super Admin only; checked in the controller)
    Route::group(['prefix' => 'activity_logs'], function () {
        Route::get('/', [\App\Http\Controllers\API\ActivityLogApiController::class, 'list']);
        Route::get('meta', [\App\Http\Controllers\API\ActivityLogApiController::class, 'meta']);
        Route::post('settings', [\App\Http\Controllers\API\ActivityLogApiController::class, 'saveSettings'])->name('activity_logs.save_settings');
        Route::delete('/', [\App\Http\Controllers\API\ActivityLogApiController::class, 'destroy'])->name('activity_logs.destroy');
    });

    Route::group(['prefix' => 'store_settings'], function () {
        Route::get('/', [\App\Http\Controllers\API\StoreSettingsApiController::class, 'index']);
        Route::post('save_store_basic_setting', [\App\Http\Controllers\API\StoreSettingsApiController::class, 'save_store_basic_setting'])->name('store_settings.save_store_basic_setting');
        Route::post('save_address_setting', [\App\Http\Controllers\API\StoreSettingsApiController::class, 'save_address_setting'])->name('store_settings.save_address_setting');
        Route::post('save_currency_setting', [\App\Http\Controllers\API\StoreSettingsApiController::class, 'save_currency_setting'])->name('store_settings.save_currency_setting');
        Route::post('save_announcement_setting', [\App\Http\Controllers\API\StoreSettingsApiController::class, 'save_announcement_setting'])->name('store_settings.save_announcement_setting');
        Route::post('save_regional_setting', [\App\Http\Controllers\API\StoreSettingsApiController::class, 'save_regional_setting'])->name('store_settings.save_regional_setting');
        Route::post('save_product_setting', [\App\Http\Controllers\API\StoreSettingsApiController::class, 'save_product_setting'])->name('store_settings.save_product_setting');
        Route::post('save_delivery_boy_setting', [\App\Http\Controllers\API\StoreSettingsApiController::class, 'save_delivery_boy_setting'])->name('store_settings.save_delivery_boy_setting');
        Route::post('save_app_setting', [\App\Http\Controllers\API\StoreSettingsApiController::class, 'save_app_setting'])->name('store_settings.save_app_setting');
        Route::post('save_smtp_mail_setting', [\App\Http\Controllers\API\StoreSettingsApiController::class, 'save_smtp_mail_setting'])->name('store_settings.save_smtp_mail_setting');
        Route::post('save_third_party_api_setting', [\App\Http\Controllers\API\StoreSettingsApiController::class, 'save_third_party_api_setting'])->name('store_settings.save_third_party_api_setting');
        Route::post('save_seller_setting', [\App\Http\Controllers\API\StoreSettingsApiController::class, 'save_seller_setting'])->name('store_settings.save_seller_setting');
        Route::post('save_login_setting', [\App\Http\Controllers\API\StoreSettingsApiController::class, 'save_login_setting'])->name('store_settings.save_login_setting');
        Route::post('save_cart_setting', [\App\Http\Controllers\API\StoreSettingsApiController::class, 'save_cart_setting'])->name('store_settings.save_cart_setting');
        Route::post('save_refer_earn_setting', [\App\Http\Controllers\API\StoreSettingsApiController::class, 'save_refer_earn_setting'])->name('store_settings.save_refer_earn_setting');
        Route::post('save_additional_charges', [\App\Http\Controllers\API\StoreSettingsApiController::class, 'save_additional_charges'])->name('store_settings.save_additional_charges');
        Route::get('get_additional_charges', [\App\Http\Controllers\API\StoreSettingsApiController::class, 'get_additional_charges']);
        Route::get('/purchase_code', [\App\Http\Controllers\API\StoreSettingsApiController::class, 'getPurchaseCode']);
        // Register a purchase code (POST; saves only a code the licence server confirms)
        Route::post('/purchase_code', [\App\Http\Controllers\API\StoreSettingsApiController::class, 'registerPurchaseCode'])->name('store_settings.purchase_code');
        Route::get('/purchase_code_updater', [\App\Http\Controllers\API\StoreSettingsApiController::class, 'getPurchaseCodeUpdater']);
        Route::post('/test_mail', [\App\Http\Controllers\API\StoreSettingsApiController::class, 'testMail'])->middleware('throttle:10,1');
        // Invoice + delivery receipt settings (admin values = defaults for sellers)
        Route::get('invoice_settings', [\App\Http\Controllers\API\InvoiceSettingsApiController::class, 'show']);
        Route::post('invoice_settings/save', [\App\Http\Controllers\API\InvoiceSettingsApiController::class, 'save'])->name('store_settings.invoice_settings.save');
        Route::post('invoice_settings/preview', [\App\Http\Controllers\API\InvoiceSettingsApiController::class, 'preview']);
        Route::get('invoice_settings/business', [\App\Http\Controllers\API\InvoiceSettingsApiController::class, 'businessShow']);
        Route::post('invoice_settings/business', [\App\Http\Controllers\API\InvoiceSettingsApiController::class, 'businessSave']);
    });

    // Admin-panel map picker (City/Seller/SellerDetails location pickers) - dispatches
    // to Google or OSM/Nominatim per the map_provider setting (StoreSettingsApiController).
    Route::group(['prefix' => 'map'], function () {
        Route::post('places_autocomplete', [\App\Http\Controllers\API\StoreSettingsApiController::class, 'placesAutocomplete'])->middleware('throttle:120,1');
        Route::post('places_details', [\App\Http\Controllers\API\StoreSettingsApiController::class, 'placesDetails'])->middleware('throttle:120,1');
        Route::post('geocode', [\App\Http\Controllers\API\StoreSettingsApiController::class, 'mapsGeocoding'])->middleware('throttle:120,1');
    });

    Route::group(['prefix' => 'deeplink_settings'], function () {
        Route::get('/', [\App\Http\Controllers\API\DeeplinkSettingsApiController::class, 'index']);
        Route::post('save', [\App\Http\Controllers\API\DeeplinkSettingsApiController::class, 'save'])->name('deeplink_settings.save');
    });

    Route::group(['prefix' => 'realtime_settings'], function () {
        Route::get('/', [\App\Http\Controllers\API\RealtimeSettingsApiController::class, 'index']);
        Route::post('save', [\App\Http\Controllers\API\RealtimeSettingsApiController::class, 'save'])->name('realtime_settings.save');
    });

    Route::group(['prefix' => 'module_delivery_settings'], function () {
        Route::get('/', [\App\Http\Controllers\API\ModuleDeliverySettingsApiController::class, 'list']);
        Route::post('save', [\App\Http\Controllers\API\ModuleDeliverySettingsApiController::class, 'save'])->name('module_delivery_settings.save');
        Route::post('save_seller_own_drivers', [\App\Http\Controllers\API\ModuleDeliverySettingsApiController::class, 'saveSellerOwnDrivers'])->name('module_delivery_settings.save_seller_own_drivers');
    });

    Route::group(['prefix' => 'theme'], function () {
        Route::post('save', [\App\Http\Controllers\API\ThemeApiController::class, 'save'])->name('theme.save');
        Route::post('admin/save', [\App\Http\Controllers\API\ThemeApiController::class, 'saveAdminPanel'])->name('theme.save_admin_panel');
        Route::post('status/{type}', [\App\Http\Controllers\API\ThemeApiController::class, 'saveStatusColor'])->name('theme.save_status_color');
        Route::delete('status/{type}/reset', [\App\Http\Controllers\API\ThemeApiController::class, 'resetStatusColor'])->name('theme.reset_status_color');
    });

    Route::group(['prefix' => 'additional_charges'], function () {
        Route::get('/', [\App\Http\Controllers\API\AdditionalChargesApiController::class, 'index']);
        Route::post('save', [\App\Http\Controllers\API\AdditionalChargesApiController::class, 'save'])->name('additional_charges.save');
        Route::post('delete', [\App\Http\Controllers\API\AdditionalChargesApiController::class, 'delete'])->name('additional_charges.delete');
    });

    Route::group(['prefix' => 'mail_settings'], function () {
        Route::get('/', [\App\Http\Controllers\API\MailSettingsApiController::class, 'index']);
        Route::post('save', [\App\Http\Controllers\API\MailSettingsApiController::class, 'save'])->name('mail_settings.save');
    });

    Route::group(['prefix' => 'firebase'], function () {
        Route::get('/', [\App\Http\Controllers\API\FirebaseApiController::class, 'index']);
        Route::post('save', [\App\Http\Controllers\API\FirebaseApiController::class, 'save'])->name('firebase.save')->middleware(\App\Http\Middleware\SuperAdminOnly::class);
    });

    Route::group(['prefix' => 'popup'], function () {
        Route::get('/', [\App\Http\Controllers\API\PopupApiController::class, 'index']);
        Route::post('save', [\App\Http\Controllers\API\PopupApiController::class, 'save'])->name('popup.save');
    });

    Route::group(['prefix' => 'notification_templates'], function () {
        Route::post('ai_write', [\App\Http\Controllers\API\AiAssistApiController::class, 'template'])->defaults('channel', 'notification')->middleware('throttle:20,1')->name('notification_templates.ai_write');
        Route::get('/', [\App\Http\Controllers\API\NotificationTemplatesApiController::class, 'index']);
        Route::post('update', [\App\Http\Controllers\API\NotificationTemplatesApiController::class, 'update']);
    });
    Route::group(['prefix' => 'contact_us'], function () {
        Route::get('/', [\App\Http\Controllers\API\ContactUsApiController::class, 'index']);
        Route::post('save', [\App\Http\Controllers\API\ContactUsApiController::class, 'save'])->name('contact_us.save');
    });
    Route::group(['prefix' => 'about_us'], function () {
        Route::get('/', [\App\Http\Controllers\API\AboutUsApiController::class, 'index']);
        Route::post('save', [\App\Http\Controllers\API\AboutUsApiController::class, 'save'])->name('about_us.save');
    });

    Route::group(['prefix' => 'privacy_policy'], function () {
        Route::get('/', [\App\Http\Controllers\API\PrivacyPolicyApiController::class, 'index']);
        Route::post('save', [\App\Http\Controllers\API\PrivacyPolicyApiController::class, 'save'])->name('privacy_policy.save');
    });

    Route::group(['prefix' => 'privacy_policy_delivery_boy'], function () {
        Route::get('/', [\App\Http\Controllers\API\PrivacyPolicyDeliveryBoyApiController::class, 'index']);
        Route::post('save', [\App\Http\Controllers\API\PrivacyPolicyDeliveryBoyApiController::class, 'save'])->name('privacy_policy_delivery_boy.save');
    });

    Route::group(['prefix' => 'privacy_policy_seller'], function () {
        Route::get('/', [\App\Http\Controllers\API\PrivacyPolicySellerApiController::class, 'index']);
        Route::post('save', [\App\Http\Controllers\API\PrivacyPolicySellerApiController::class, 'save'])->name('privacy_policy_seller.save');
    });
    Route::group(['prefix' => 'notifications'], function () {
        Route::get('/', [\App\Http\Controllers\API\NotificationsApiController::class, 'index']);
        Route::post('save', [\App\Http\Controllers\API\NotificationsApiController::class, 'save'])->name('notifications.save');
        Route::post('delete', [\App\Http\Controllers\API\NotificationsApiController::class, 'delete'])->name('notifications.delete');
    });
    Route::group(['prefix' => 'emails'], function () {
        Route::get('/', [\App\Http\Controllers\API\EmailsApiController::class, 'index']);
        Route::post('save', [\App\Http\Controllers\API\EmailsApiController::class, 'save'])->name('emails.save');
        Route::post('delete', [\App\Http\Controllers\API\EmailsApiController::class, 'delete'])->name('emails.delete');
    });
    Route::group(['prefix' => 'email_templates'], function () {
        Route::post('ai_write', [\App\Http\Controllers\API\AiAssistApiController::class, 'template'])->defaults('channel', 'email')->middleware('throttle:20,1')->name('email_templates.ai_write');
        Route::get('/', [\App\Http\Controllers\API\EmailTemplatesApiController::class, 'index']);
        Route::post('save', [\App\Http\Controllers\API\EmailTemplatesApiController::class, 'save'])->name('email_templates.save');
        Route::post('update', [\App\Http\Controllers\API\EmailTemplatesApiController::class, 'update'])->name('email_templates.update');
        Route::post('delete', [\App\Http\Controllers\API\EmailTemplatesApiController::class, 'delete'])->name('email_templates.delete');
    });

    /* Home Builder & Page Builder (per module, X-Module-Id) */
    Route::group(['prefix' => 'home_layouts'], function () {
        Route::get('/', [\App\Http\Controllers\API\HomeLayoutApiController::class, 'getLayouts']);
        Route::get('options', [\App\Http\Controllers\API\HomeLayoutApiController::class, 'options']);
        Route::get('spin_button', [\App\Http\Controllers\API\HomeLayoutApiController::class, 'spinButton']);
        Route::get('picker_data', [\App\Http\Controllers\API\HomeLayoutApiController::class, 'pickerData']);
        Route::get('edit/{id}', [\App\Http\Controllers\API\HomeLayoutApiController::class, 'edit']);
        Route::post('save', [\App\Http\Controllers\API\HomeLayoutApiController::class, 'save'])->name('home_layouts.save');
        Route::post('publish', [\App\Http\Controllers\API\HomeLayoutApiController::class, 'publish'])->name('home_layouts.publish');
        Route::post('schedule', [\App\Http\Controllers\API\HomeLayoutApiController::class, 'schedule'])->name('home_layouts.schedule');
        Route::post('set_schedule', [\App\Http\Controllers\API\HomeLayoutApiController::class, 'setSchedule'])->name('home_layouts.set_schedule');
        Route::post('set_default', [\App\Http\Controllers\API\HomeLayoutApiController::class, 'setDefault'])->name('home_layouts.set_default');
        Route::post('toggle_active', [\App\Http\Controllers\API\HomeLayoutApiController::class, 'toggleActive'])->name('home_layouts.toggle_active');
        Route::post('clone', [\App\Http\Controllers\API\HomeLayoutApiController::class, 'clone'])->name('home_layouts.clone');
        Route::post('delete', [\App\Http\Controllers\API\HomeLayoutApiController::class, 'delete'])->name('home_layouts.delete');
        Route::post('upload_image', [\App\Http\Controllers\API\HomeLayoutApiController::class, 'uploadImage'])->name('home_layouts.upload_image');
    });
    Route::group(['prefix' => 'page_layouts'], function () {
        Route::get('/', [\App\Http\Controllers\API\PageLayoutApiController::class, 'getPages']);
        Route::get('options', [\App\Http\Controllers\API\PageLayoutApiController::class, 'options']);
        Route::get('edit/{id}', [\App\Http\Controllers\API\PageLayoutApiController::class, 'edit']);
        Route::post('save', [\App\Http\Controllers\API\PageLayoutApiController::class, 'save'])->name('page_layouts.save');
        Route::post('publish', [\App\Http\Controllers\API\PageLayoutApiController::class, 'publish'])->name('page_layouts.publish');
        Route::post('clone', [\App\Http\Controllers\API\PageLayoutApiController::class, 'clone'])->name('page_layouts.clone');
        Route::post('toggle_active', [\App\Http\Controllers\API\PageLayoutApiController::class, 'toggleActive'])->name('page_layouts.toggle_active');
        Route::post('delete', [\App\Http\Controllers\API\PageLayoutApiController::class, 'delete'])->name('page_layouts.delete');
        Route::post('upload_image', [\App\Http\Controllers\API\PageLayoutApiController::class, 'uploadImage'])->name('page_layouts.upload_image');
    });
    Route::group(['prefix' => 'home_layout_templates'], function () {
        Route::get('/', [\App\Http\Controllers\API\HomeLayoutTemplateApiController::class, 'index']);
        Route::post('save', [\App\Http\Controllers\API\HomeLayoutTemplateApiController::class, 'save'])->name('home_layout_templates.save');
        Route::post('delete', [\App\Http\Controllers\API\HomeLayoutTemplateApiController::class, 'delete'])->name('home_layout_templates.delete');
    });


    Route::group(['prefix' => 'delivery_boys'], function () {
        Route::get('/', [\App\Http\Controllers\API\DeliveryBoysApiController::class, 'getDeliveryBoy']);
        Route::get('bonus_settings', [\App\Http\Controllers\API\DeliveryBoysApiController::class, 'getDeliveryBoyBonusSettings']);
        Route::post('save', [\App\Http\Controllers\API\DeliveryBoysApiController::class, 'save'])->name('delivery_boys.save');
        Route::get('edit/{id}', [\App\Http\Controllers\API\DeliveryBoysApiController::class, 'edit']);
        Route::post('update', [\App\Http\Controllers\API\DeliveryBoysApiController::class, 'update'])->name('delivery_boys.update');
        Route::post('delete', [\App\Http\Controllers\API\DeliveryBoysApiController::class, 'delete'])->name('delivery_boys.delete');
        Route::post('force_delete', [\App\Http\Controllers\API\DeliveryBoysApiController::class, 'forceDelete'])->name('delivery_boys.force_delete');
        Route::get('delete_preview', [\App\Http\Controllers\API\DeliveryBoysApiController::class, 'deletePreview'])->name('delivery_boys.delete_preview');
        Route::post('update-status', [\App\Http\Controllers\API\DeliveryBoysApiController::class, 'updateStatus'])->name('delivery_boys.update-status');
        Route::get('rejection_history', [\App\Http\Controllers\API\RegistrationReviewApiController::class, 'deliveryBoyHistory']);
        Route::post('resubmit_permission', [\App\Http\Controllers\API\RegistrationReviewApiController::class, 'deliveryBoyPermission'])->name('delivery_boys.resubmit_permission');
        Route::post('block', [\App\Http\Controllers\API\RegistrationReviewApiController::class, 'deliveryBoyBlock'])->name('delivery_boys.block');
        Route::post('unblock', [\App\Http\Controllers\API\RegistrationReviewApiController::class, 'deliveryBoyUnblock'])->name('delivery_boys.unblock');
        Route::get('delivery_boy_salary', [\App\Http\Controllers\API\DeliveryBoysApiController::class, 'getSalary']);
        Route::post('salary/add', [\App\Http\Controllers\API\DeliveryBoysApiController::class, 'addSalary'])->name('delivery_boys.salary.add');
        Route::post('salary/update', [\App\Http\Controllers\API\DeliveryBoysApiController::class, 'updateSalary'])->name('delivery_boys.salary.update');
        Route::post('salary/delete', [\App\Http\Controllers\API\DeliveryBoysApiController::class, 'deleteSalary'])->name('delivery_boys.salary.delete');
    });

    Route::group(['prefix' => 'fund_transfers'], function () {
        Route::get('/', [\App\Http\Controllers\API\FundTransfersApiController::class, 'index']);
        Route::post('save', [\App\Http\Controllers\API\FundTransfersApiController::class, 'save'])->name('fund_transfers.save');
    });

    Route::group(['prefix' => 'cash_collection'], function () {
        Route::get('/', [\App\Http\Controllers\API\CashCollectionApiController::class, 'getCashCollection']);
        Route::post('save', [\App\Http\Controllers\API\CashCollectionApiController::class, 'save'])->name('cash_collection.save');
    });

    Route::group(['prefix' => 'web_settings'], function () {
        Route::get('/', [\App\Http\Controllers\API\WebSettingsApiController::class, 'index']);
        Route::post('save', [\App\Http\Controllers\API\WebSettingsApiController::class, 'save'])->name('web_settings.save');
        // Website loader disabled (2 Dec 2026).
        // Route::get('loader', [\App\Http\Controllers\API\WebSettingsApiController::class, 'loader']);
        // Route::post('loader/save', [\App\Http\Controllers\API\WebSettingsApiController::class, 'saveLoader'])->name('web_settings.loader_save');
    });

    Route::group(['prefix' => 'social_media'], function () {
        Route::get('/', [\App\Http\Controllers\API\SocialMediaApiController::class, 'index']);
        Route::post('save', [\App\Http\Controllers\API\SocialMediaApiController::class, 'save'])->name('social_media.save');;
        Route::post('update', [\App\Http\Controllers\API\SocialMediaApiController::class, 'update'])->name('social_media.update');
        Route::post('delete', [\App\Http\Controllers\API\SocialMediaApiController::class, 'delete'])->name('social_media.delete');
    });

    // Admin "View" dashboards: header + KPI tiles, then one paginated endpoint per tab.
    Route::get('customers/view/{id}', [\App\Http\Controllers\API\UserDashboardApiController::class, 'customer'])->whereNumber('id');
    Route::get('customers/view/{id}/{tab}', [\App\Http\Controllers\API\UserDashboardApiController::class, 'customerTab'])->whereNumber('id');
    Route::get('delivery_boys/view/{id}', [\App\Http\Controllers\API\UserDashboardApiController::class, 'deliveryBoy'])->whereNumber('id');
    Route::get('delivery_boys/view/{id}/{tab}', [\App\Http\Controllers\API\UserDashboardApiController::class, 'deliveryBoyTab'])->whereNumber('id');
    Route::get('sellers/view/{id}', [\App\Http\Controllers\API\UserDashboardApiController::class, 'seller'])->whereNumber('id');
    Route::get('sellers/view/{id}/{tab}', [\App\Http\Controllers\API\UserDashboardApiController::class, 'sellerTab'])->whereNumber('id');

    Route::group(['prefix' => 'customers'], function () {
        Route::get('/', [\App\Http\Controllers\API\CustomersApiController::class, 'getCustomers']);
        Route::post('change', [\App\Http\Controllers\API\CustomersApiController::class, 'changeStatus'])->name('customers.change');
    });

    Route::group(['prefix' => 'user_product_requests'], function () {
        Route::get('/', [\App\Http\Controllers\API\ProductRequestApiController::class, 'getAllRequests'])->name('user_product_requests.index');
        Route::get('{id}', [\App\Http\Controllers\API\ProductRequestApiController::class, 'getRequestDetails']);
        Route::post('update-status', [\App\Http\Controllers\API\ProductRequestApiController::class, 'updateStatus'])->name('user_product_requests.update-status');
        Route::delete('{id}', [\App\Http\Controllers\API\ProductRequestApiController::class, 'delete'])->name('user_product_requests.delete');
    });

    Route::group(['prefix' => 'wallet_transactions'], function () {
        Route::get('/', [\App\Http\Controllers\API\WalletTransactionsApiController::class, 'index']);
        Route::post('save', [\App\Http\Controllers\API\WalletTransactionsApiController::class, 'save'])->name('wallet_transactions.save');
    });

    Route::group(['prefix' => 'transactions'], function () {
        Route::get('/', [\App\Http\Controllers\API\TransactionsApiController::class, 'index']);
    });
    Route::group(['prefix' => 'wishlists'], function () {
        Route::get('/', [\App\Http\Controllers\API\WishlistsApiController::class, 'index']);
    });

    Route::group(['prefix' => 'system_users'], function () {
        // Managing staff accounts: built-in Super Admin / Admin only. change_password is for any logged-in user (own password).
        Route::get('/', [\App\Http\Controllers\API\SystemUsersApiController::class, 'index'])->middleware('staff.manager:zone');
        Route::post('save', [\App\Http\Controllers\API\SystemUsersApiController::class, 'save'])->name('system_users.save')->middleware('staff.manager:zone');
        Route::post('update', [\App\Http\Controllers\API\SystemUsersApiController::class, 'update'])->name('system_users.update')->middleware('staff.manager:zone');
        Route::post('delete', [\App\Http\Controllers\API\SystemUsersApiController::class, 'delete'])->name('system_users.delete')->middleware('staff.manager:zone');
        Route::post('change_password', [\App\Http\Controllers\API\SystemUsersApiController::class, 'changePassword'])->name('system_users.change_password')->middleware('throttle:5,1');
        Route::post('profile_image', [\App\Http\Controllers\API\SystemUsersApiController::class, 'updateProfileImage'])->name('system_users.profile_image')->middleware('throttle:10,1');
        Route::post('profile_image/remove', [\App\Http\Controllers\API\SystemUsersApiController::class, 'removeProfileImage'])->name('system_users.profile_image_remove')->middleware('throttle:10,1');
    });

    Route::group(['prefix' => 'withdrawal_requests'], function () {
        Route::get('/', [\App\Http\Controllers\API\WithdrawalRequestsApiController::class, 'index']);
        Route::post('update', [\App\Http\Controllers\API\WithdrawalRequestsApiController::class, 'update'])->name('withdrawal_requests.update');
        Route::post('delete', [\App\Http\Controllers\API\WithdrawalRequestsApiController::class, 'delete'])->name('withdrawal_requests.delete');

        Route::post('/add', [\App\Http\Controllers\API\WithdrawalRequestsApiController::class, 'addWithdrawalRequests']);
        Route::get('get', [\App\Http\Controllers\API\WithdrawalRequestsApiController::class, 'getWithdrawalRequests']);
        Route::get('get_balance', [\App\Http\Controllers\API\WithdrawalRequestsApiController::class, 'getBalance']);
    });

    Route::group(['prefix' => 'return_requests'], function () {
        Route::get('/', [\App\Http\Controllers\API\ReturnRequestsApiController::class, 'index']);
        Route::post('save', [\App\Http\Controllers\API\ReturnRequestsApiController::class, 'save'])->name('return_requests.save');
        Route::post('update', [\App\Http\Controllers\API\ReturnRequestsApiController::class, 'update'])->name('return_requests.update');
        Route::post('delete', [\App\Http\Controllers\API\ReturnRequestsApiController::class, 'delete'])->name('return_requests.delete');
        Route::post('delivery_boy', [\App\Http\Controllers\API\ReturnRequestsApiController::class, 'deliveryBoyReturnRequests'])->name('return_requests.delivery_boy');
    });

    Route::group(['prefix' => 'sales_reports'], function () {
        Route::get('/', [\App\Http\Controllers\API\SalesReportsApiController::class, 'getSalesReport']);
        Route::get('/export_excel', [\App\Http\Controllers\API\SalesReportsApiController::class, 'excelSalesReport']);
    });

    Route::group(['prefix' => 'product_sales_reports'], function () {
        Route::get('/', [\App\Http\Controllers\API\ProductSalesReportsApiController::class, 'getProductSalesReport']);
    });

    Route::group(['prefix' => 'commission_reports'], function () {
        Route::get('/', [\App\Http\Controllers\API\CommissionReportsApiController::class, 'getCommissionReport']);
    });

    Route::group(['prefix' => 'order_statuses'], function () {
        Route::get('/', [\App\Http\Controllers\API\OrderStatusApiController::class, 'getOrderStatus']);
        Route::get('/self_pickup', [\App\Http\Controllers\API\OrderStatusApiController::class, 'getSelfPickupOrderStatus']);
    });

    Route::group(['prefix' => 'orders'], function () {
        Route::get('/', [\App\Http\Controllers\API\OrdersApiController::class, 'getOrders']);
        Route::get('/self_pickup', [\App\Http\Controllers\API\OrdersApiController::class, 'getSelfPickupOrders']);
        Route::get('/groups', [\App\Http\Controllers\API\OrderGroupsApiController::class, 'admin']);
        Route::get('/view/{id}', [\App\Http\Controllers\API\OrdersApiController::class, 'view']);

        Route::get('invoice', [\App\Http\Controllers\API\OrdersApiController::class, 'generateOrderInvoice']);
        Route::post('invoice_download', [\App\Http\Controllers\API\OrdersApiController::class, 'downloadOrderInvoice']);
        Route::post('delivery_receipt_download', [\App\Http\Controllers\API\OrdersApiController::class, 'downloadDeliveryReceipt']);

        Route::post('/delete', [\App\Http\Controllers\API\OrdersApiController::class, 'delete'])->name('orders.delete');
        Route::post('/delete_item', [\App\Http\Controllers\API\OrdersApiController::class, 'deleteItem'])->name('orders.deleteItem');
        Route::get('/weekly_sales', [\App\Http\Controllers\API\OrdersApiController::class, 'getWeeklySales']);

        Route::post('/update_status', [\App\Http\Controllers\API\OrdersApiController::class, 'updateStatus'])->name('orders.update_status');
        Route::post('/business_details', [\App\Http\Controllers\API\OrdersApiController::class, 'updateBusinessDetails'])->name('orders.business_details');
        Route::post('/update_self_pickup_status', [\App\Http\Controllers\API\OrdersApiController::class, 'updateSelfPickupOrderStatus'])->name('orders.update_self_pickup_status');
        Route::post('/assign_delivery_boy', [\App\Http\Controllers\API\OrdersApiController::class, 'assignDeliveryBoy'])->name('orders.assign_delivery_boy');
        Route::post('/update_parcel_link', [\App\Http\Controllers\API\OrdersApiController::class, 'updateParcelLink'])->name('orders.update_parcel_link');

        Route::post('/update_items_status', [\App\Http\Controllers\API\OrdersApiController::class, 'updateItemsStatus'])->name('orders.update_items_status');
        Route::post('/cancel_order_item', [\App\Http\Controllers\API\OrdersApiController::class, 'cancelOrderItem'])->name('orders.cancel_order_item');
        Route::post('/regenerate_delivery_otp', [\App\Http\Controllers\API\OrdersApiController::class, 'regenerateDeliveryOtp'])->name('orders.regenerate_delivery_otp');
        // Uber Direct courier for one seller's items (admin: any seller of the order; seller: own items)
        Route::group(['prefix' => 'uber'], function () {
            Route::get('delivery', [\App\Http\Controllers\API\UberDirectApiController::class, 'show']);
            Route::post('quote', [\App\Http\Controllers\API\UberDirectApiController::class, 'quote'])->middleware('throttle:30,1')->name('orders.uber.quote');
            Route::post('dispatch', [\App\Http\Controllers\API\UberDirectApiController::class, 'dispatchDelivery'])->middleware('throttle:20,1')->name('orders.uber.dispatch');
            Route::post('cancel', [\App\Http\Controllers\API\UberDirectApiController::class, 'cancel'])->middleware('throttle:20,1')->name('orders.uber.cancel');
            Route::post('refresh', [\App\Http\Controllers\API\UberDirectApiController::class, 'refresh'])->middleware('throttle:30,1')->name('orders.uber.refresh');
        });
        // Shiprocket add-on: one seller's shipment of an order (admin: any seller of the order; seller: own items)
        Route::group(['prefix' => 'shiprocket'], function () {
            Route::get('context', [\App\Http\Controllers\API\ShiprocketApiController::class, 'context']);
            Route::get('pickup_address', [\App\Http\Controllers\API\ShiprocketApiController::class, 'pickupAddress']);
            Route::post('quote', [\App\Http\Controllers\API\ShiprocketApiController::class, 'quote'])->middleware('throttle:30,1')->name('orders.shiprocket.quote');
            Route::post('book', [\App\Http\Controllers\API\ShiprocketApiController::class, 'book'])->middleware('throttle:20,1')->name('orders.shiprocket.book');
            Route::post('waybill', [\App\Http\Controllers\API\ShiprocketApiController::class, 'waybill'])->middleware('throttle:20,1')->name('orders.shiprocket.waybill');
            Route::post('pickup', [\App\Http\Controllers\API\ShiprocketApiController::class, 'pickup'])->middleware('throttle:20,1')->name('orders.shiprocket.pickup');
            Route::post('label', [\App\Http\Controllers\API\ShiprocketApiController::class, 'label'])->middleware('throttle:30,1')->name('orders.shiprocket.label');
            Route::post('cancel', [\App\Http\Controllers\API\ShiprocketApiController::class, 'cancel'])->middleware('throttle:20,1')->name('orders.shiprocket.cancel');
            Route::post('refresh', [\App\Http\Controllers\API\ShiprocketApiController::class, 'refresh'])->middleware('throttle:30,1')->name('orders.shiprocket.refresh');
            Route::post('register_pickup', [\App\Http\Controllers\API\ShiprocketApiController::class, 'registerPickup'])->middleware('throttle:10,1')->name('orders.shiprocket.register_pickup');
        });
    });

    // Uber Direct settings (admin only; checked in the controller)
    Route::get('uber_settings', [\App\Http\Controllers\API\UberSettingsApiController::class, 'index']);
    Route::post('uber_settings', [\App\Http\Controllers\API\UberSettingsApiController::class, 'save'])->name('uber_settings.save');

    // Shiprocket mode and add-on state (menus, order page)
    Route::get('shiprocket/status', [\App\Http\Controllers\API\ShiprocketApiController::class, 'status']);

    // Settings > Add-ons (manage_plugins; install / uninstall: Super Admin)
    Route::group(['prefix' => 'plugins'], function () {
        Route::get('/', [\App\Http\Controllers\API\PluginApiController::class, 'index']);
        Route::post('install', [\App\Http\Controllers\API\PluginApiController::class, 'install'])->middleware('throttle:10,1')->name('plugins.install');
        Route::post('toggle', [\App\Http\Controllers\API\PluginApiController::class, 'toggle'])->name('plugins.toggle');
        Route::post('uninstall', [\App\Http\Controllers\API\PluginApiController::class, 'uninstall'])->name('plugins.uninstall');
        Route::post('licence', [\App\Http\Controllers\API\PluginApiController::class, 'licence'])->middleware('throttle:10,1')->name('plugins.licence');
        Route::get('settings', [\App\Http\Controllers\API\PluginApiController::class, 'settings']);
        Route::post('settings/save', [\App\Http\Controllers\API\PluginApiController::class, 'saveSettings'])->name('plugins.settings.save');
    });

    Route::group(['prefix' => 'role', 'middleware' => 'staff.manager'], function () {
        Route::get('permissions', [\App\Http\Controllers\API\RoleApiController::class, 'getPermissions']);
        Route::post('save', [\App\Http\Controllers\API\RoleApiController::class, 'save'])->name('role.save');
        Route::get('edit/{id}', [\App\Http\Controllers\API\RoleApiController::class, 'edit']);
        Route::post('update', [\App\Http\Controllers\API\RoleApiController::class, 'update'])->name('role.update');
        Route::post('delete', [\App\Http\Controllers\API\RoleApiController::class, 'delete'])->name('role.delete');
    });


    Route::group(['prefix' => 'media'], function () {
        Route::get('/', [\App\Http\Controllers\API\MediaApiController::class, 'index']);
        Route::post('save', [\App\Http\Controllers\API\MediaApiController::class, 'save'])->name('media.save');
        Route::post('delete', [\App\Http\Controllers\API\MediaApiController::class, 'delete'])->name('media.delete');
        Route::post('multiple_delete', [\App\Http\Controllers\API\MediaApiController::class, 'multipleDelete'])->name('media.multiple_delete');
        Route::post('editor_upload', [\App\Http\Controllers\API\MediaApiController::class, 'editorUpload']);
    });

    Route::group(['prefix' => 'seller_wallet_transactions'], function () {
        Route::get('/', [\App\Http\Controllers\API\SellerWalletTransactionsApiController::class, 'getSellerWalletTransactions']);
        Route::post('save', [\App\Http\Controllers\API\SellerWalletTransactionsApiController::class, 'save'])->name('seller_wallet_transactions.save');
    });

    Route::group(['prefix' => 'cities'], function () {
        Route::post('save', [\App\Http\Controllers\API\CityApiController::class, 'save'])->name('cities.save');
        Route::get('edit/{id}', [\App\Http\Controllers\API\CityApiController::class, 'edit']);
        Route::post('update', [\App\Http\Controllers\API\CityApiController::class, 'update'])->name('cities.update');
        Route::post('delete', [\App\Http\Controllers\API\CityApiController::class, 'delete'])->name('cities.delete');
    });

    Route::group(['prefix' => 'faqs'], function () {
        Route::get('/', [\App\Http\Controllers\API\FaqsApiController::class, 'index']);
        Route::post('save', [\App\Http\Controllers\API\FaqsApiController::class, 'save'])->name('faqs.save');
        Route::post('update', [\App\Http\Controllers\API\FaqsApiController::class, 'update'])->name('faqs.update');
        Route::post('delete', [\App\Http\Controllers\API\FaqsApiController::class, 'delete'])->name('faqs.delete');
    });

    Route::group(['prefix' => 'languages'], function () {
        Route::get('/', [\App\Http\Controllers\API\LanguageApiController::class, 'index']);
        Route::get('supported_languages', [\App\Http\Controllers\API\LanguageApiController::class, 'getSupportedLanguages']);
        Route::post('save', [\App\Http\Controllers\API\LanguageApiController::class, 'save'])->name('languages.save');
        Route::post('update', [\App\Http\Controllers\API\LanguageApiController::class, 'update'])->name('languages.update');
        Route::post('update_json', [\App\Http\Controllers\API\LanguageApiController::class, 'updateJson'])->name('languages.update_json');
        Route::post('delete', [\App\Http\Controllers\API\LanguageApiController::class, 'delete'])->name('languages.delete');

        //translate API
        Route::post('translate-empty', [\App\Http\Controllers\API\TranslateApiController::class, 'translateEmptyFields'])->name('languages.translate-empty')->middleware(['throttle:20,1', 'permission.any:language_create,language_update']);
        Route::post('translate-overwrite', [\App\Http\Controllers\API\TranslateApiController::class, 'translateOverwriteFields'])->name('languages.translate-overwrite')->middleware(['throttle:20,1', 'permission.any:language_create,language_update']);
    });

    Route::group(['prefix' => 'countries'], function () {
        Route::get('/', [\App\Http\Controllers\API\CountryApiController::class, 'index']);
        Route::get('/active', [\App\Http\Controllers\API\CountryApiController::class, 'active']);
        Route::post('save', [\App\Http\Controllers\API\CountryApiController::class, 'save'])->name('countries.save');
        Route::post('update', [\App\Http\Controllers\API\CountryApiController::class, 'update'])->name('countries.update');
        Route::post('delete', [\App\Http\Controllers\API\CountryApiController::class, 'delete'])->name('countries.delete');
    });

    Route::group(['prefix' => 'panel_notification'], function () {
        Route::get('/', [\App\Http\Controllers\API\NotificationPanelApiController::class, 'getNotifications']);
    });

    /*Seller*/
    // All route of seller app and panel are defined here
    /***********************************************************************************************/

    // Chat (admin panel side): support threads with customers, sellers and delivery boys; order threads read-only.
    Route::group(['prefix' => 'chat'], function () {
        Route::get('conversations', [\App\Http\Controllers\API\ChatApiController::class, 'conversations']);
        Route::get('unread_count', [\App\Http\Controllers\API\ChatApiController::class, 'unreadCount']);
        Route::get('messages', [\App\Http\Controllers\API\ChatApiController::class, 'messages']);
        Route::post('open', [\App\Http\Controllers\API\ChatApiController::class, 'open'])->name('chat.open')->middleware('throttle:30,1');
        Route::post('send', [\App\Http\Controllers\API\ChatApiController::class, 'send'])->name('chat.send')->middleware('throttle:60,1');
        Route::post('delete_message', [\App\Http\Controllers\API\ChatApiController::class, 'deleteMessage'])->name('chat.delete_message')->middleware('throttle:30,1');
        Route::post('edit_message', [\App\Http\Controllers\API\ChatApiController::class, 'editMessage'])->name('chat.edit_message')->middleware('throttle:30,1');
        Route::post('read', [\App\Http\Controllers\API\ChatApiController::class, 'read'])->name('chat.read');
        Route::post('ai', [\App\Http\Controllers\API\ChatApiController::class, 'ai'])->name('chat.ai')->middleware('throttle:20,1');
        Route::get('complaints', [\App\Http\Controllers\API\ChatApiController::class, 'complaints']);
        Route::post('complaints/summary', [\App\Http\Controllers\API\ChatApiController::class, 'complaintsSummary'])->name('chat.complaints.summary')->middleware('throttle:10,1');
        Route::get('people', [\App\Http\Controllers\API\ChatApiController::class, 'people']);
        Route::post('status', [\App\Http\Controllers\API\ChatApiController::class, 'status'])->name('chat.status');
    });
    // Settings > AI Settings: provider, key, model (ported from SnapBuy). Permission ai_settings.
    Route::group(['prefix' => 'ai_settings'], function () {
        Route::get('/', [\App\Http\Controllers\API\AiSettingsApiController::class, 'settings']);
        Route::get('status', [\App\Http\Controllers\API\AiSettingsApiController::class, 'status']);
        Route::get('usage', [\App\Http\Controllers\API\AiSettingsApiController::class, 'usage']);
        Route::post('save', [\App\Http\Controllers\API\AiSettingsApiController::class, 'saveSettings'])->name('ai_settings.save');
        Route::post('toggle', [\App\Http\Controllers\API\AiSettingsApiController::class, 'toggle'])->name('ai_settings.toggle');
        Route::post('models', [\App\Http\Controllers\API\AiSettingsApiController::class, 'models'])->middleware('throttle:30,1')->name('ai_settings.models');
        Route::post('test', [\App\Http\Controllers\API\AiSettingsApiController::class, 'test'])->middleware('throttle:20,1')->name('ai_settings.test');
        Route::get('seller_access', [\App\Http\Controllers\API\AiSettingsApiController::class, 'sellerAccess']);
        Route::post('seller_access', [\App\Http\Controllers\API\AiSettingsApiController::class, 'saveSellerAccess'])->name('ai_settings.seller_access');
    });
    Route::group(['prefix' => 'rewards'], function () {
        Route::get('/', [\App\Http\Controllers\API\RewardsApiController::class, 'index']);
        Route::get('activity', [\App\Http\Controllers\API\RewardsApiController::class, 'activity']);
        Route::post('settings', [\App\Http\Controllers\API\RewardsApiController::class, 'saveSettings'])->name('rewards.settings');
        Route::get('spin_wheel/campaigns', [\App\Http\Controllers\API\RewardsApiController::class, 'campaigns']);
        Route::get('spin_wheel/campaign', [\App\Http\Controllers\API\RewardsApiController::class, 'campaign']);
        Route::post('spin_wheel/campaigns/save', [\App\Http\Controllers\API\RewardsApiController::class, 'saveCampaign'])->name('rewards.spin_wheel.save');
        Route::post('spin_wheel/campaigns/toggle', [\App\Http\Controllers\API\RewardsApiController::class, 'toggleCampaign'])->name('rewards.spin_wheel.toggle');
        Route::post('spin_wheel/campaigns/clone', [\App\Http\Controllers\API\RewardsApiController::class, 'cloneCampaign'])->name('rewards.spin_wheel.clone');
        Route::post('spin_wheel/campaigns/delete', [\App\Http\Controllers\API\RewardsApiController::class, 'deleteCampaign'])->name('rewards.spin_wheel.delete');
        Route::post('card_rewards/save', [\App\Http\Controllers\API\RewardsApiController::class, 'saveCardReward'])->name('rewards.card_rewards.save');
        Route::post('card_rewards/delete', [\App\Http\Controllers\API\RewardsApiController::class, 'deleteCardReward'])->name('rewards.card_rewards.delete');
    });
    Route::group(['prefix' => 'reels'], function () {
        Route::get('/', [\App\Http\Controllers\API\ReelAdminApiController::class, 'list']);
        Route::get('reports', [\App\Http\Controllers\API\ReelAdminApiController::class, 'reports']);
        Route::post('moderate', [\App\Http\Controllers\API\ReelAdminApiController::class, 'moderate'])->name('reels.moderate');
        Route::get('settings', [\App\Http\Controllers\API\ReelAdminApiController::class, 'settings']);
        Route::post('settings', [\App\Http\Controllers\API\ReelAdminApiController::class, 'saveSettings'])->name('reels.settings');
    });
    Route::group(['prefix' => 'chat_settings'], function () {
        Route::get('/', [\App\Http\Controllers\API\ChatSettingsApiController::class, 'index']);
        Route::post('save', [\App\Http\Controllers\API\ChatSettingsApiController::class, 'save'])->name('chat_settings.save');
    });

    Route::group(['prefix' => 'seller'], function () {
        /*Dashboard*/
        Route::get('dashboard', [\App\Http\Controllers\SellerController::class, 'index']);
        /* Activity log of the store's own logins (the owner only; checked in the controller) */
        Route::get('activity_logs', [\App\Http\Controllers\API\ActivityLogApiController::class, 'sellerList']);
        Route::get('activity_logs/meta', [\App\Http\Controllers\API\ActivityLogApiController::class, 'sellerMeta']);
        Route::delete('activity_logs', [\App\Http\Controllers\API\ActivityLogApiController::class, 'sellerDestroy']);
        /* Store pages: the seller's own Page Builder pages (own products / categories / brands only) */
        Route::group(['prefix' => 'page_builder'], function () {
            Route::get('/', [\App\Http\Controllers\API\SellerPageApiController::class, 'index']);
            Route::get('options', [\App\Http\Controllers\API\SellerPageApiController::class, 'options']);
            Route::get('picker_data', [\App\Http\Controllers\API\SellerPageApiController::class, 'pickerData']);
            Route::get('edit/{id}', [\App\Http\Controllers\API\SellerPageApiController::class, 'edit']);
            Route::post('save', [\App\Http\Controllers\API\SellerPageApiController::class, 'save'])->name('seller.page_builder.save');
            Route::post('publish', [\App\Http\Controllers\API\SellerPageApiController::class, 'publish'])->name('seller.page_builder.publish');
            Route::post('clone', [\App\Http\Controllers\API\SellerPageApiController::class, 'clone'])->name('seller.page_builder.clone');
            Route::post('toggle_active', [\App\Http\Controllers\API\SellerPageApiController::class, 'toggleActive'])->name('seller.page_builder.toggle_active');
            Route::post('set_default', [\App\Http\Controllers\API\SellerPageApiController::class, 'setDefault'])->name('seller.page_builder.set_default');
            Route::post('schedule', [\App\Http\Controllers\API\SellerPageApiController::class, 'schedule'])->name('seller.page_builder.schedule');
            Route::post('set_schedule', [\App\Http\Controllers\API\SellerPageApiController::class, 'setSchedule'])->name('seller.page_builder.set_schedule');
            Route::post('delete', [\App\Http\Controllers\API\SellerPageApiController::class, 'delete'])->name('seller.page_builder.delete');
            Route::post('upload_image', [\App\Http\Controllers\API\SellerPageApiController::class, 'uploadImage'])->name('seller.page_builder.upload_image')->middleware('throttle:60,1');
        });
        /* Shiprocket: own account (seller mode) and pickup address */
        Route::group(['prefix' => 'shiprocket'], function () {
            Route::get('/', [\App\Http\Controllers\API\ShiprocketApiController::class, 'sellerSettings']);
            Route::post('toggle', [\App\Http\Controllers\API\ShiprocketApiController::class, 'sellerToggle'])->middleware('throttle:30,1')->name('seller.shiprocket.toggle');
            Route::post('save', [\App\Http\Controllers\API\ShiprocketApiController::class, 'sellerSaveSettings'])->name('seller.shiprocket.save');
            Route::post('save_pickup', [\App\Http\Controllers\API\ShiprocketApiController::class, 'sellerSavePickup'])->name('seller.shiprocket.save_pickup');
            Route::post('register_pickup', [\App\Http\Controllers\API\ShiprocketApiController::class, 'sellerRegisterPickup'])->middleware('throttle:10,1')->name('seller.shiprocket.register_pickup');
        });
        /* Chat: support with the admin, order chats with customers and riders, own riders anytime */
        Route::group(['prefix' => 'chat'], function () {
            Route::get('conversations', [\App\Http\Controllers\API\ChatApiController::class, 'conversations']);
            Route::get('unread_count', [\App\Http\Controllers\API\ChatApiController::class, 'unreadCount']);
            Route::get('messages', [\App\Http\Controllers\API\ChatApiController::class, 'messages']);
            Route::post('open', [\App\Http\Controllers\API\ChatApiController::class, 'open'])->name('seller.chat.open')->middleware('throttle:30,1');
            Route::post('send', [\App\Http\Controllers\API\ChatApiController::class, 'send'])->name('seller.chat.send')->middleware('throttle:60,1');
            Route::post('delete_message', [\App\Http\Controllers\API\ChatApiController::class, 'deleteMessage'])->name('seller.chat.delete_message')->middleware('throttle:30,1');
            Route::post('edit_message', [\App\Http\Controllers\API\ChatApiController::class, 'editMessage'])->name('seller.chat.edit_message')->middleware('throttle:30,1');
            Route::post('read', [\App\Http\Controllers\API\ChatApiController::class, 'read'])->name('seller.chat.read');
            Route::post('ai', [\App\Http\Controllers\API\ChatApiController::class, 'ai'])->name('seller.chat.ai')->middleware('throttle:20,1');
            Route::get('people', [\App\Http\Controllers\API\ChatApiController::class, 'people']);
        });
        Route::get('get_products', [\App\Http\Controllers\API\ProductApisController::class, 'getProducts_sellerapp']);
        Route::post('update_seller_status', [\App\Http\Controllers\API\SellerApiController::class, 'updateStatus'])->name('sellers.update_seller_status');
        Route::post('get_seller_status', [\App\Http\Controllers\API\SellerApiController::class, 'getStatus'])->name('sellers.get_seller_status');
        Route::post('details', [\App\Http\Controllers\API\AdminAuthController::class, 'saveSellerDetails'])->name('sellers.details');
        Route::get('registration_details', [\App\Http\Controllers\API\AdminAuthController::class, 'sellerRegistrationDetails']);
        Route::post('add_fcm_token', [\App\Http\Controllers\API\AdminAuthController::class, 'addFcmToken'])->name('seller.add_fcm_token');
        Route::post('update_fcm_token', [\App\Http\Controllers\API\AdminAuthController::class, 'updateFcmToken'])->name('seller.update_fcm_token');
        Route::post('logout', [\App\Http\Controllers\API\AdminAuthController::class, 'logout'])->name('seller.logout');
        // Point of Sale Routes
        Route::group(['prefix' => 'pos'], function () {
            Route::get('users', [\App\Http\Controllers\API\SellerPosController::class, 'getUsersList']);
            Route::post('register_user', [\App\Http\Controllers\API\SellerPosController::class, 'registerUser']);
            Route::post('place_order', [\App\Http\Controllers\API\SellerPosController::class, 'placeOrder']);
            Route::post('update_order', [\App\Http\Controllers\API\SellerPosController::class, 'updateOrder']);
            Route::get('products', [\App\Http\Controllers\API\SellerPosController::class, 'getProducts']);
            Route::get('scan', [\App\Http\Controllers\API\SellerPosController::class, 'scan']);
            Route::get('categories', [\App\Http\Controllers\API\SellerPosController::class, 'getSellerCategories']);
            Route::get('store-name', [\App\Http\Controllers\API\SellerPosController::class, 'getSellerStoreName']);
            // Cash registers, sales list, returns, POS settings and the per-login report (SellerPosOperationsController)
            Route::get('register/current', [\App\Http\Controllers\API\SellerPosOperationsController::class, 'currentRegister']);
            Route::post('register/open', [\App\Http\Controllers\API\SellerPosOperationsController::class, 'openRegisterSession'])->name('seller.pos.register.open');
            Route::post('register/cash_movement', [\App\Http\Controllers\API\SellerPosOperationsController::class, 'cashMovement'])->name('seller.pos.register.cash_movement');
            Route::post('register/close', [\App\Http\Controllers\API\SellerPosOperationsController::class, 'closeRegister'])->name('seller.pos.register.close');
            Route::get('registers', [\App\Http\Controllers\API\SellerPosOperationsController::class, 'registers']);
            Route::get('orders', [\App\Http\Controllers\API\SellerPosOperationsController::class, 'orders']);
            Route::get('orders/{id}', [\App\Http\Controllers\API\SellerPosOperationsController::class, 'orderDetail'])->whereNumber('id');
            Route::post('returns', [\App\Http\Controllers\API\SellerPosOperationsController::class, 'createReturn'])->name('seller.pos.returns.save');
            Route::get('returns', [\App\Http\Controllers\API\SellerPosOperationsController::class, 'returns']);
            Route::get('returns/invoice_link/{id}', [\App\Http\Controllers\API\SellerPosOperationsController::class, 'returnInvoiceLink'])->whereNumber('id');
            Route::get('returns/{id}', [\App\Http\Controllers\API\SellerPosOperationsController::class, 'returnDetail'])->whereNumber('id');
            Route::get('settings', [\App\Http\Controllers\API\SellerPosOperationsController::class, 'settings']);
            Route::post('settings', [\App\Http\Controllers\API\SellerPosOperationsController::class, 'saveSettings'])->name('seller.pos.settings.save');
            Route::get('reports/users', [\App\Http\Controllers\API\SellerPosOperationsController::class, 'usersReport']);
        });
        // Seller roles and Seller users: the seller's own roles and its users' logins (owner only, SellerUsersController)
        Route::get('roles', [\App\Http\Controllers\API\SellerUsersController::class, 'roles']);
        Route::get('roles/permissions', [\App\Http\Controllers\API\SellerUsersController::class, 'permissionMatrix']);
        Route::post('roles/save', [\App\Http\Controllers\API\SellerUsersController::class, 'saveRole'])->name('seller.roles.save');
        Route::post('roles/delete', [\App\Http\Controllers\API\SellerUsersController::class, 'deleteRole'])->name('seller.roles.delete');
        Route::get('users', [\App\Http\Controllers\API\SellerUsersController::class, 'users']);
        Route::post('users/save', [\App\Http\Controllers\API\SellerUsersController::class, 'saveUser'])->name('seller.users.save');
        Route::post('users/delete', [\App\Http\Controllers\API\SellerUsersController::class, 'deleteUser'])->name('seller.users.delete');
        // Own password (seller and seller users)
        Route::post('change_password', [\App\Http\Controllers\API\SellerUsersController::class, 'changePassword'])->name('seller.change_password')->middleware('throttle:5,1');
        Route::get('products/product_info', [\App\Http\Controllers\SellerController::class, 'getProducts']);
        Route::get('orders/weekly_sales', [\App\Http\Controllers\SellerController::class, 'getWeeklySales']);
        Route::get('/seller_categories_list', [\App\Http\Controllers\API\CategoryApiController::class, 'getCategories']);
        Route::get('categories/product_count', [\App\Http\Controllers\SellerController::class, 'countProductCategoryWise']);
        Route::get('orders', [\App\Http\Controllers\SellerController::class, 'getOrders']);
        Route::get('self_pickup_orders', [\App\Http\Controllers\SellerController::class, 'getSelfPickupOrders']);
        Route::get('order_groups', [\App\Http\Controllers\API\OrderGroupsApiController::class, 'seller']);
        Route::post('update_self_pickup_status', [\App\Http\Controllers\API\OrdersApiController::class, 'updateSelfPickupOrderStatus'])->name('seller.orders.update_self_pickup_status');

        Route::get('order_by_id', [\App\Http\Controllers\SellerController::class, 'getOrder']);
        Route::post('cancel_order_item', [\App\Http\Controllers\API\OrdersApiController::class, 'cancelOrderItem'])->name('seller.orders.cancel_order_item');
        Route::post('update_status', [\App\Http\Controllers\API\OrdersApiController::class, 'updateStatus'])->name('seller.update_status');
        Route::post('assign_delivery_boy', [\App\Http\Controllers\API\OrdersApiController::class, 'assignDeliveryBoy'])->name('seller.assign_delivery_boy');

        Route::get('order_statuses', [\App\Http\Controllers\SellerController::class, 'getOrderStatus']);
        Route::get('self_pickup_order_statuses', [\App\Http\Controllers\API\OrderStatusApiController::class, 'getSelfPickupOrderStatus']);
        Route::get('return_requests', [\App\Http\Controllers\API\ReturnRequestsApiController::class, 'sellerIndex']);
        Route::get('return_request_by_id', [\App\Http\Controllers\API\ReturnRequestsApiController::class, 'returnRequestById']);
        Route::post('return_request_status_update', [\App\Http\Controllers\API\ReturnRequestsApiController::class, 'sellerUpdate'])->name('seller.return_requests.update');
        Route::post('return_requests_delete', [\App\Http\Controllers\API\ReturnRequestsApiController::class, 'returnRequestDelete'])->name('seller.return_requests.delete');
        Route::get('product_sales_reports', [\App\Http\Controllers\SellerController::class, 'getProductSalesReport']);
        Route::get('sales_reports', [\App\Http\Controllers\SellerController::class, 'getSalesReport']);
        Route::get('/pos_reports', [App\Http\Controllers\SellerController::class, 'getReports']);
        // POS returns report (Reports > POS returns): same data as the POS return screens, opened with seller_pos_report
        Route::get('pos_reports/returns', [\App\Http\Controllers\API\SellerPosOperationsController::class, 'returns']);
        Route::get('pos_reports/returns/invoice_link/{id}', [\App\Http\Controllers\API\SellerPosOperationsController::class, 'returnInvoiceLink'])->whereNumber('id');
        Route::get('pos_reports/returns/{id}', [\App\Http\Controllers\API\SellerPosOperationsController::class, 'returnDetail'])->whereNumber('id');
        Route::get('reports/{type}', [\App\Http\Controllers\API\ReportsApiController::class, 'show'])->where('type', '[a-z_]+');
        Route::get('reports/{type}/export', [\App\Http\Controllers\API\ReportsApiController::class, 'export'])->where('type', '[a-z_]+');
        /* thermal print Settings*/
        Route::middleware('auth:api')->group(function () {
            Route::get('/seller/reports/thermal-print', [App\Http\Controllers\SellerController::class, 'thermalPrint']);
            Route::post('/seller/thermal-settings/save', [App\Http\Controllers\API\SellerSettingController::class, 'saveThermalSettings']);
            Route::get('/seller/thermal-settings', [App\Http\Controllers\API\SellerSettingController::class, 'getThermalSettings']);
        });
        Route::get('/orders/{orderId}/items', [App\Http\Controllers\SellerController::class, 'getOrderItems']);
        Route::get('settings', [\App\Http\Controllers\SellerController::class, 'getSettings']);
        // The seller's own invoice + delivery receipt settings (a copy of the admin defaults)
        Route::get('invoice_settings', [\App\Http\Controllers\API\InvoiceSettingsApiController::class, 'mine']);
        Route::post('invoice_settings/save', [\App\Http\Controllers\API\InvoiceSettingsApiController::class, 'mineSave'])->name('seller.invoice_settings.save');
        Route::post('invoice_settings/reset', [\App\Http\Controllers\API\InvoiceSettingsApiController::class, 'mineReset'])->name('seller.invoice_settings.reset');
        Route::post('invoice_settings/preview', [\App\Http\Controllers\API\InvoiceSettingsApiController::class, 'minePreview']);
        Route::get('delivery_boys', [\App\Http\Controllers\SellerController::class, 'getDeliveryBoys']);

        // Abandoned carts limited to this seller's own products.
        Route::get('carts', [\App\Http\Controllers\API\CartsApiController::class, 'getSellerCarts']);
        // Stock alerts on the seller's products
        Route::get('stock_alerts', [\App\Http\Controllers\API\StockAlertsApiController::class, 'list']);
        Route::post('stock_alerts/send_now', [\App\Http\Controllers\API\StockAlertsApiController::class, 'sendNow'])->middleware('throttle:10,1')->name('seller.stock_alerts.send_now');
        Route::get('carts/reminder_channels', [\App\Http\Controllers\API\CartsApiController::class, 'sellerReminderChannels']);
        Route::post('carts/remind', [\App\Http\Controllers\API\CartsApiController::class, 'sellerRemind']);
        Route::delete('carts/{id}', [\App\Http\Controllers\API\CartsApiController::class, 'sellerDeleteCart'])->name('seller.carts.delete');

        // Seller's own delivery-boy fleet (docs/auto-assign-delivery-boy-plan.md §2b) -
        // distinct from the read-only shared-pool listing above.
        Route::group(['prefix' => 'delivery_fleet'], function () {
            Route::get('requests', [\App\Http\Controllers\API\SellerDeliveryFleetApiController::class, 'requests']);
            Route::post('respond-request', [\App\Http\Controllers\API\SellerDeliveryFleetApiController::class, 'respondRequest'])->name('seller.delivery_fleet.respond_request');
            Route::get('salary', [\App\Http\Controllers\API\SellerDeliveryFleetApiController::class, 'salaries']);
            Route::post('salary/save', [\App\Http\Controllers\API\SellerDeliveryFleetApiController::class, 'saveSalary'])->name('seller.delivery_fleet.salary.save');
            Route::post('salary/delete', [\App\Http\Controllers\API\SellerDeliveryFleetApiController::class, 'deleteSalary'])->name('seller.delivery_fleet.salary.delete');
            Route::get('status', [\App\Http\Controllers\API\SellerDeliveryFleetApiController::class, 'status']);
            Route::get('cities', [\App\Http\Controllers\API\SellerDeliveryFleetApiController::class, 'cities']);
            Route::get('/', [\App\Http\Controllers\API\SellerDeliveryFleetApiController::class, 'list']);
            Route::post('save', [\App\Http\Controllers\API\SellerDeliveryFleetApiController::class, 'save'])->name('seller.delivery_fleet.save');
            Route::post('update', [\App\Http\Controllers\API\SellerDeliveryFleetApiController::class, 'update'])->name('seller.delivery_fleet.update');
            Route::post('update-status', [\App\Http\Controllers\API\SellerDeliveryFleetApiController::class, 'updateStatus'])->name('seller.delivery_fleet.update_status');
            Route::post('delete', [\App\Http\Controllers\API\SellerDeliveryFleetApiController::class, 'delete'])->name('seller.delivery_fleet.delete');
            Route::get('delete_preview', [\App\Http\Controllers\API\SellerDeliveryFleetApiController::class, 'deletePreview'])->name('seller.delivery_fleet.delete_preview');
        });

        Route::get('commission_rates', [\App\Http\Controllers\API\CommissionDealsApiController::class, 'sellerRates']);
        Route::get('main_categories', [\App\Http\Controllers\SellerController::class, 'getMainCategories']);
        Route::get('seller_categories', [\App\Http\Controllers\API\CategoryApiController::class, 'getSellerCategories']);

        Route::get('city', [\App\Http\Controllers\API\Customer\BasicApiController::class, 'getCity']);

        Route::get('countries', [\App\Http\Controllers\API\CountryApiController::class, 'getCountries']);

        Route::group(['prefix' => 'brands'], function () {
            Route::get('/', [\App\Http\Controllers\API\BrandsApiController::class, 'getBrands']);
            Route::post('save', [\App\Http\Controllers\API\BrandsApiController::class, 'save'])->name('seller.brands.save');
            Route::post('update', [\App\Http\Controllers\API\BrandsApiController::class, 'update'])->name('seller.brands.update');
            Route::post('delete', [\App\Http\Controllers\API\BrandsApiController::class, 'delete'])->name('seller.brands.delete');
        });

        Route::group(['prefix' => 'addons'], function () {
            Route::get('/', [\App\Http\Controllers\API\AddonApiController::class, 'list']);
            Route::post('save', [\App\Http\Controllers\API\AddonApiController::class, 'save'])->name('seller.addons.save');
            Route::post('update', [\App\Http\Controllers\API\AddonApiController::class, 'update'])->name('seller.addons.update');
            Route::post('delete', [\App\Http\Controllers\API\AddonApiController::class, 'delete'])->name('seller.addons.delete');
        });

        Route::group(['prefix' => 'taxes'], function () {
            Route::get('/', [\App\Http\Controllers\API\TaxesApiController::class, 'getTaxes']);
            Route::post('save', [\App\Http\Controllers\API\TaxesApiController::class, 'save'])->name('seller.taxes.save');
            Route::post('update', [\App\Http\Controllers\API\TaxesApiController::class, 'update'])->name('seller.taxes.update');
            Route::post('delete', [\App\Http\Controllers\API\TaxesApiController::class, 'delete'])->name('seller.taxes.delete');
            // Sellers can read rules (rates shown in the app) but cannot change them.
            Route::group(['prefix' => 'rules'], function () {
                Route::get('/', [\App\Http\Controllers\API\TaxRulesApiController::class, 'list']);
            });
        });

        Route::group(['prefix' => 'mail_settings'], function () {
            Route::get('/', [\App\Http\Controllers\API\MailSettingsApiController::class, 'index']);
            Route::post('save', [\App\Http\Controllers\API\MailSettingsApiController::class, 'save'])->name('seller.mail_settings.save');
        });

        // Reels: short videos with the seller's products attached
        Route::group(['prefix' => 'reels'], function () {
            Route::get('/', [\App\Http\Controllers\API\SellerReelApiController::class, 'list']);
            Route::get('products', [\App\Http\Controllers\API\SellerReelApiController::class, 'products']);
            Route::post('save', [\App\Http\Controllers\API\SellerReelApiController::class, 'save'])->middleware('throttle:20,1')->name('seller.reels.save');
            Route::post('toggle', [\App\Http\Controllers\API\SellerReelApiController::class, 'toggle'])->name('seller.reels.toggle');
            Route::post('delete', [\App\Http\Controllers\API\SellerReelApiController::class, 'delete'])->name('seller.reels.delete');
        });

        Route::group(['prefix' => 'products'], function () {
            Route::post('ai_write', [\App\Http\Controllers\API\AiAssistApiController::class, 'product'])->middleware('throttle:20,1')->name('seller.products.ai_write');
            // Videos in the product media slider
            Route::get('videos', [\App\Http\Controllers\API\ProductVideoApiController::class, 'list']);
            Route::post('videos/upload', [\App\Http\Controllers\API\ProductVideoApiController::class, 'upload'])->middleware('throttle:30,1')->name('seller.products.videos.upload');
            Route::post('videos/delete', [\App\Http\Controllers\API\ProductVideoApiController::class, 'delete'])->name('seller.products.videos.delete');
            Route::post('videos/sort', [\App\Http\Controllers\API\ProductVideoApiController::class, 'sort'])->name('seller.products.videos.sort');
            Route::get('/', [\App\Http\Controllers\API\ProductApisController::class, 'getProducts']);
            Route::get('active', [\App\Http\Controllers\API\ProductApisController::class, 'getActiveProducts']);
            Route::get('/product_by_id', [\App\Http\Controllers\API\ProductApisController::class, 'getProduct']);
            Route::post('save', [\App\Http\Controllers\API\ProductApisController::class, 'save'])->name('seller.products.save');
            Route::get('edit/{id}', [\App\Http\Controllers\API\ProductApisController::class, 'edit']);
            Route::post('update', [\App\Http\Controllers\API\ProductApisController::class, 'update'])->name('seller.products.update');
            Route::post('delete', [\App\Http\Controllers\API\ProductApisController::class, 'delete'])->name('seller.products.delete');
            Route::post('multiple_delete', [\App\Http\Controllers\API\ProductApisController::class, 'multipleDelete'])->name('seller.products.multiple_delete');
            Route::get('/brands', [\App\Http\Controllers\API\BrandsApiController::class, 'index']);
            Route::get('/taxes', [\App\Http\Controllers\API\TaxesApiController::class, 'getTaxes']);
            Route::get('ratings_list', [\App\Http\Controllers\API\Customer\ProductsApiController::class, 'productRatingsList']);
            Route::get('/tags', [\App\Http\Controllers\API\TagsApiController::class, 'search']);
            Route::post('bulk_upload', [\App\Http\Controllers\API\ProductApisController::class, 'bulkUpload'])->name('seller.products.bulk_upload');
            Route::get('download_sample_file_excel', [\App\Http\Controllers\API\ProductApisController::class, 'downloadSampleFileExcel']);
            Route::get('download_product_data_excel', [\App\Http\Controllers\API\ProductApisController::class, 'downloadProductDataExcel']);
            Route::post('bulk_update', [\App\Http\Controllers\API\ProductApisController::class, 'bulkUpdate'])->name('seller.products.bulk_update');
            Route::get('get_product_variants', [\App\Http\Controllers\API\ProductApisController::class, 'getProductVariants']);
            Route::post('update_variant_stock', [\App\Http\Controllers\API\ProductApisController::class, 'updateVariantStock']);
        });
        Route::get('/seller_wallet_transactions', [\App\Http\Controllers\API\SellerWalletTransactionsApiController::class, 'getSellerWalletTransactions']);
        Route::post('/delete_seller_account', [\App\Http\Controllers\API\Customer\BasicApiController::class, 'deleteSellerAccount'])->name('seller.delete_seller_account');
        Route::get('/delete_seller_account_preview', [\App\Http\Controllers\API\Customer\BasicApiController::class, 'deleteSellerAccountPreview'])->name('seller.delete_seller_account_preview');
        Route::group(['prefix' => 'withdrawal_requests'], function () {
            Route::get('/', [\App\Http\Controllers\API\WithdrawalRequestsApiController::class, 'index']);
            Route::post('update', [\App\Http\Controllers\API\WithdrawalRequestsApiController::class, 'update'])->name('seller.withdrawal_requests.update');
            Route::post('delete', [\App\Http\Controllers\API\WithdrawalRequestsApiController::class, 'delete'])->name('seller.withdrawal_requests.delete');

            Route::post('/add', [\App\Http\Controllers\API\WithdrawalRequestsApiController::class, 'addWithdrawalRequests']);
            Route::get('get', [\App\Http\Controllers\API\WithdrawalRequestsApiController::class, 'getWithdrawalRequests']);
            Route::get('get_balance', [\App\Http\Controllers\API\WithdrawalRequestsApiController::class, 'getBalance']);
        });
        Route::post('/google_gemini', [\App\Http\Controllers\API\StoreSettingsApiController::class, 'googleGeminiAI'])->middleware('throttle:60,1')->name('seller.google_gemini');
    });

    /*delivery_boy*/
    /***********************************************************************************************/

    Route::group(['prefix' => 'delivery_boy'], function () {
        Route::get('dashboard', [\App\Http\Controllers\DeliveryBoyController::class, 'index']);
        /* Chat: support with the admin, active-order chats with the customer and the seller */
        Route::group(['prefix' => 'chat'], function () {
            Route::get('conversations', [\App\Http\Controllers\API\ChatApiController::class, 'conversations']);
            Route::get('unread_count', [\App\Http\Controllers\API\ChatApiController::class, 'unreadCount']);
            Route::get('messages', [\App\Http\Controllers\API\ChatApiController::class, 'messages']);
            Route::get('people', [\App\Http\Controllers\API\ChatApiController::class, 'people']);
            Route::post('open', [\App\Http\Controllers\API\ChatApiController::class, 'open'])->name('delivery_boy.chat.open')->middleware('throttle:30,1');
            Route::post('send', [\App\Http\Controllers\API\ChatApiController::class, 'send'])->name('delivery_boy.chat.send')->middleware('throttle:60,1');
            Route::post('delete_message', [\App\Http\Controllers\API\ChatApiController::class, 'deleteMessage'])->name('delivery_boy.chat.delete_message')->middleware('throttle:30,1');
            Route::post('edit_message', [\App\Http\Controllers\API\ChatApiController::class, 'editMessage'])->name('delivery_boy.chat.edit_message')->middleware('throttle:30,1');
            Route::post('read', [\App\Http\Controllers\API\ChatApiController::class, 'read'])->name('delivery_boy.chat.read');
            Route::post('ai', [\App\Http\Controllers\API\ChatApiController::class, 'ai'])->name('delivery_boy.chat.ai')->middleware('throttle:20,1');
        });
        Route::get('orders', [\App\Http\Controllers\DeliveryBoyController::class, 'getOrders']);
        Route::get('order_by_id', [\App\Http\Controllers\DeliveryBoyController::class, 'getOrder']);
        Route::post('delivery_receipt_download', [\App\Http\Controllers\API\OrdersApiController::class, 'downloadDeliveryReceipt']);
        Route::post('get_delivery_boy_status', [\App\Http\Controllers\API\DeliveryBoysApiController::class, 'getStatus'])->name('delivery_boys.get_status');
        Route::post('update_status', [\App\Http\Controllers\API\OrdersApiController::class, 'updateStatus'])->name('delivery_boy.update_status');
        Route::get('order_statuses', [\App\Http\Controllers\DeliveryBoyController::class, 'getOrderStatus']);
        Route::post('details', [\App\Http\Controllers\API\AdminAuthController::class, 'saveDeliveryBoyDetails'])->name('delivery_boy.details');
        Route::get('registration_details', [\App\Http\Controllers\API\AdminAuthController::class, 'deliveryBoyRegistrationDetails']);
        Route::post('add_fcm_token', [\App\Http\Controllers\API\AdminAuthController::class, 'addFcmToken'])->name('delivery_boy.add_fcm_token');
        Route::post('update_fcm_token', [\App\Http\Controllers\API\AdminAuthController::class, 'updateFcmToken'])->name('delivery_boy.update_fcm_token');
        Route::post('logout', [\App\Http\Controllers\API\AdminAuthController::class, 'logout'])->name('delivery_boy.logout');
        Route::get('cash_collection', [\App\Http\Controllers\DeliveryBoyController::class, 'getCashCollection']);
        Route::get('fund_transfers', [\App\Http\Controllers\DeliveryBoyController::class, 'getFundTransfers']);

        Route::get('product_sales_reports', [\App\Http\Controllers\DeliveryBoyController::class, 'getProductSalesReport']);
        Route::get('sales_reports', [\App\Http\Controllers\DeliveryBoyController::class, 'getSalesReport']);
        Route::get('settings', [\App\Http\Controllers\DeliveryBoyController::class, 'getSettings']);
        Route::get('city', [\App\Http\Controllers\API\Customer\BasicApiController::class, 'getCity']);
        Route::get('my_salary', [\App\Http\Controllers\API\DeliveryBoysApiController::class, 'getMySalary']);

        // Auto-assign delivery boy (docs/auto-assign-delivery-boy-plan.md §1/§6/§7)
        Route::post('toggle_duty', [\App\Http\Controllers\DeliveryBoyController::class, 'toggleDuty'])->name('delivery_boy.toggle_duty');
        Route::post('update_location', [\App\Http\Controllers\DeliveryBoyController::class, 'updateLocation'])->name('delivery_boy.update_location');
        Route::post('respond_assignment', [\App\Http\Controllers\DeliveryBoyController::class, 'respondAssignment'])->name('delivery_boy.respond_assignment');
        Route::get('current_offer', [\App\Http\Controllers\DeliveryBoyController::class, 'currentOffer'])->name('delivery_boy.current_offer');

        // Requested Orders queue: all open offers for this delivery boy, accept / reject each
        Route::get('requested_orders', [\App\Http\Controllers\DeliveryBoyController::class, 'requestedOrders'])->name('delivery_boy.requested_orders');
        Route::post('requested_orders/respond', [\App\Http\Controllers\DeliveryBoyController::class, 'respondRequestedOrder'])->name('delivery_boy.requested_orders.respond');

        Route::group(['prefix' => 'mail_settings'], function () {
            Route::get('/', [\App\Http\Controllers\API\MailSettingsApiController::class, 'index']);
            Route::post('save', [\App\Http\Controllers\API\MailSettingsApiController::class, 'save'])->name('delivery_boy.mail_settings.save');
        });
        Route::post('/delete_delivery_boy_account', [\App\Http\Controllers\API\Customer\BasicApiController::class, 'deleteDeliveryBoyAccount'])->name('delivery_boy.delete_delivery_boy_account');;
        Route::get('/delete_delivery_boy_account_preview', [\App\Http\Controllers\API\Customer\BasicApiController::class, 'deleteDeliveryBoyAccountPreview'])->name('delivery_boy.delete_delivery_boy_account_preview');

        Route::group(['prefix' => 'withdrawal_requests'], function () {
            // The admin list (every customer / seller / driver request) is not exposed to delivery boys: `get` is their own.
            Route::post('/add', [\App\Http\Controllers\API\WithdrawalRequestsApiController::class, 'addWithdrawalRequests']);
            Route::get('get', [\App\Http\Controllers\API\WithdrawalRequestsApiController::class, 'getWithdrawalRequests']);
        });
        Route::get('/return_requests', [\App\Http\Controllers\API\ReturnRequestsApiController::class, 'deliveryBoyIndex']);
        Route::get('return_request_by_id', [\App\Http\Controllers\API\ReturnRequestsApiController::class, 'returnRequestById']);
        Route::post('return_request_status_update', [\App\Http\Controllers\API\ReturnRequestsApiController::class, 'deliveryBoyUpdate'])->name('delivery_boy.return_requests.update');
        Route::get('order_route', [\App\Http\Controllers\DeliveryBoyController::class, 'getOrderRoute'])->name('delivery_boy.order_route');
        Route::get('live_tracking_route', [\App\Http\Controllers\DeliveryBoyController::class, 'getLiveTrackingRoute'])->name('delivery_boy.live_tracking_route');
        Route::get('my_route', [\App\Http\Controllers\DeliveryBoyController::class, 'getMyRoute']);
    });

    // POST: it credits every seller. (The scheduler runs it through the CreditSellerEarnings command, not this route.)
    Route::post('set_seller_wallet_transaction', [\App\Http\Controllers\Controller::class, 'setSellerWalletTransaction']);
});

// Passport's own routes: the panels sign in through `login`, so these only get a low request limit.
Route::prefix('oauth')->middleware('throttle:10,1')->group(function () {
    Route::post('token', '\Laravel\Passport\Http\Controllers\AccessTokenController@issueToken');
    Route::get('tokens', '\Laravel\Passport\Http\Controllers\AuthorizedAccessTokenController@forUser');
    Route::delete('tokens/{token_id}', '\Laravel\Passport\Http\Controllers\AuthorizedAccessTokenController@destroy');
    Route::post('token/refresh', '\Laravel\Passport\Http\Controllers\TransientTokenController@refresh');
});
