<?php

use Illuminate\Support\Facades\Route;

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, PUT, POST, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Origin, Content-Type, Authorization, x-access-key, X-Auth-Token, X-Module-Id, Content-Language, Accept-Language, X-Requested-With');

// Map/places routes (public - no authentication required). Names kept as
// "google_*" for backward compatibility with existing web/app builds - these
// now dispatch to Google or OSM/Nominatim per the admin's map_provider
// setting (StoreSettingsApiController::activeMapProvider), so no client
// change is needed when switching providers.
// Public proxies that spend the store's own Google key: anonymous callers are limited to 15 a minute / 200 a day per IP
// (the `maps` limiter), signed-in customers to 60 a minute, so they cannot be used to run up the Google bill.
Route::get('/google_places_autocomplete', [\App\Http\Controllers\API\StoreSettingsApiController::class, 'placesAutocomplete'])->middleware('throttle:maps');
Route::get('/google_places_details', [\App\Http\Controllers\API\StoreSettingsApiController::class, 'placesDetails'])->middleware('throttle:maps');
Route::get('/google_maps_geocoding', [\App\Http\Controllers\API\StoreSettingsApiController::class, 'mapsGeocoding'])->middleware('throttle:maps');

Route::group(['middleware' => ['auth.customer']], function () {

    Route::post('send_sms',[\App\Http\Controllers\API\Customer\SmsApiController::class, 'store'])->middleware('throttle:5,1');
    Route::post('verify_user',[\App\Http\Controllers\API\Customer\SmsApiController::class, 'verifyContact'])->middleware('throttle:10,1');
    Route::post('register', [\App\Http\Controllers\API\Customer\CustomerAuthController::class, 'register'])->middleware('throttle:10,1');
    Route::post('verify_email',[\App\Http\Controllers\API\Customer\CustomerAuthController::class, 'verifyEmail'])->middleware('throttle:10,1');
    Route::post('verify_user_exist',[\App\Http\Controllers\API\Customer\CustomerAuthController::class, 'verifyUserExist'])->middleware('throttle:20,1');
    Route::post('login', [\App\Http\Controllers\API\Customer\CustomerAuthController::class, 'login'])->middleware('throttle:10,1');
    Route::get('login', [\App\Http\Controllers\API\Customer\CustomerAuthController::class, 'notLogin'])->name('login');
    Route::post('add_fcm_token', [\App\Http\Controllers\API\Customer\CustomerAuthController::class, 'addFcmToken']);
    Route::post('forgot_password_otp', [\App\Http\Controllers\API\Customer\CustomerAuthController::class, 'forgetPasswordOtp'])->middleware('throttle:5,1');
    Route::post('forgot_password', [\App\Http\Controllers\API\Customer\CustomerAuthController::class, 'forgotPassword'])->middleware('throttle:5,1');

    // Guest
    Route::get('modules', [\App\Http\Controllers\API\ModulesApiController::class, 'index']);
   
    Route::get('categories', [\App\Http\Controllers\API\Customer\BasicApiController::class, 'getCategories']);
    Route::get('categories/get_seo_things', [\App\Http\Controllers\API\Customer\BasicApiController::class, 'getSeoThings']);
    Route::get('shop', [\App\Http\Controllers\API\Customer\ShopApiController::class, 'getShopData']);
    Route::get('brands', [\App\Http\Controllers\API\Customer\BasicApiController::class, 'getBrands']);
    Route::get('countries', [\App\Http\Controllers\API\Customer\BasicApiController::class, 'getCountries']);
    Route::get('sellers', [\App\Http\Controllers\API\Customer\BasicApiController::class, 'getSellers']);
    
    Route::group(['prefix' => 'products'], function () {
        Route::post('/', [\App\Http\Controllers\API\Customer\ProductsApiController::class, 'getProducts']);
        Route::post('similar', [\App\Http\Controllers\API\Customer\ProductsApiController::class, 'getSimilarProducts']);
        Route::get('ratings_list', [\App\Http\Controllers\API\Customer\ProductsApiController::class, 'productRatingsList']);
        Route::post('rating/image_list', [\App\Http\Controllers\API\Customer\ProductsApiController::class, 'productRatingImageList']);
        Route::get('get_seo_things', [\App\Http\Controllers\API\Customer\ProductsApiController::class, 'getSeoThings']);
    });
    Route::post('product_by_id', [\App\Http\Controllers\API\Customer\ProductsApiController::class, 'getProduct']);
    // Reels feed (guests too); products of a reel: POST products with reel_id
    Route::get('reels', [\App\Http\Controllers\API\Customer\ReelsApiController::class, 'feed']);
    // Spin the wheel: the home-page game (guests see it, signing in is needed to spin)
    Route::get('rewards/spin_wheel', [\App\Http\Controllers\API\Customer\RewardsApiController::class, 'wheel'])->middleware('throttle:60,1');
    // Open route so a guest gets the login_to_spin answer (not 'Unauthorized'); the controller checks the sign-in and limits spins itself
    Route::post('rewards/spin_wheel/spin', [\App\Http\Controllers\API\Customer\RewardsApiController::class, 'spin']);
    Route::get('reels/report_reasons', [\App\Http\Controllers\API\Customer\ReelsApiController::class, 'reasons']);
    Route::post('reels/view', [\App\Http\Controllers\API\Customer\ReelsApiController::class, 'view'])->middleware('throttle:120,1');
    Route::get('faqs', [\App\Http\Controllers\API\Customer\BasicApiController::class, 'getFaqs']);
    Route::get('social_media', [\App\Http\Controllers\API\Customer\BasicApiController::class, 'getSocialMedia']);

    // Settings
    Route::group(['prefix' => 'settings'], function () {
        Route::get('/', [\App\Http\Controllers\API\Customer\SettingApiController::class, 'getSettings']);
        Route::get('realtime_config', [\App\Http\Controllers\API\Customer\SettingApiController::class, 'getRealtimeConfig']);
        Route::get('time_slots', [\App\Http\Controllers\API\Customer\SettingApiController::class, 'getTimeSlots']);
        Route::get('payment_methods', [\App\Http\Controllers\API\Customer\SettingApiController::class, 'getPaymentMethods']);
        Route::get('get_seo_settings', [\App\Http\Controllers\API\Customer\SettingApiController::class, 'getSeoSettings']);
    });
    Route::get('blogs', [\App\Http\Controllers\API\Customer\BasicApiController::class, 'getBlogs']);
    Route::get('blog_categories', [\App\Http\Controllers\API\Customer\BasicApiController::class, 'getBlogCategories']);
    Route::post('blog_view_count', [\App\Http\Controllers\API\BlogsApiController::class, 'trackBlogView']);
    Route::get('blogs/most_viewed', [\App\Http\Controllers\API\BlogsApiController::class, 'getMostViewedBlogs']);
    Route::get('blog_popular_tags', [\App\Http\Controllers\API\BlogsApiController::class, 'getPopularBlogTags']);

    Route::get('subscription_plans', [\App\Http\Controllers\API\Customer\BasicApiController::class, 'getPlans']);
    Route::get('subscription_faqs', [\App\Http\Controllers\API\Customer\BasicApiController::class, 'getSubscriptionFaqs']);

    //Languages
    Route::get('system_languages', [\App\Http\Controllers\API\LanguageApiController::class, 'getSystemLanguages']);

    // city deliverable
    Route::get('cities', [\App\Http\Controllers\API\Customer\BasicApiController::class, 'getCities']);
    Route::get('city', [\App\Http\Controllers\API\Customer\BasicApiController::class, 'getCity']);

    Route::get('offers', [\App\Http\Controllers\API\Customer\BasicApiController::class, 'getOffers']);
    Route::get('sliders', [\App\Http\Controllers\API\Customer\BasicApiController::class, 'getSliders']);

    // Home Builder (per module): live home page and Page Builder pages
    Route::get('home_layout', [\App\Http\Controllers\API\Customer\HomeLayoutApiController::class, 'home']);
    Route::get('page_builder', [\App\Http\Controllers\API\Customer\HomeLayoutApiController::class, 'page']);
    // A store's own pages (seller Page Builder); without slug / id: its store page
    Route::get('seller_page', [\App\Http\Controllers\API\Customer\HomeLayoutApiController::class, 'sellerPage']);
    Route::get('seller_pages', [\App\Http\Controllers\API\Customer\HomeLayoutApiController::class, 'sellerPages']);
    Route::get('notifications', [\App\Http\Controllers\API\Customer\BasicApiController::class, 'getNotifications']);

    /***********************************************************************************************/
    // API After Login here

    Route::group(['middleware' => ['auth:api-customers', 'customer.active']], function () {

        // Chat: support with the store, order chats with the seller and the delivery boy
        Route::group(['prefix' => 'chat'], function () {
            Route::get('conversations', [\App\Http\Controllers\API\ChatApiController::class, 'conversations']);
            Route::get('unread_count', [\App\Http\Controllers\API\ChatApiController::class, 'unreadCount']);
            Route::get('messages', [\App\Http\Controllers\API\ChatApiController::class, 'messages']);
            Route::post('open', [\App\Http\Controllers\API\ChatApiController::class, 'open'])->name('customer.chat.open')->middleware('throttle:30,1');
            Route::post('send', [\App\Http\Controllers\API\ChatApiController::class, 'send'])->name('customer.chat.send')->middleware('throttle:60,1');
            Route::post('delete_message', [\App\Http\Controllers\API\ChatApiController::class, 'deleteMessage'])->name('customer.chat.delete_message')->middleware('throttle:30,1');
            Route::post('edit_message', [\App\Http\Controllers\API\ChatApiController::class, 'editMessage'])->name('customer.chat.edit_message')->middleware('throttle:30,1');
            Route::post('read', [\App\Http\Controllers\API\ChatApiController::class, 'read'])->name('customer.chat.read');
        });

        // Pusher/Reverb private-channel auth for the customer's live tracking subscription
        Route::post('broadcasting/auth', [\App\Http\Controllers\API\Customer\OrderApiController::class, 'broadcastAuth']);

        // User
        Route::post('logout', [\App\Http\Controllers\API\Customer\CustomerAuthController::class, 'logout']);
        Route::post('delete_account', [\App\Http\Controllers\API\Customer\CustomerAuthController::class, 'deleteAccount'])->middleware(['throttle:10,1', 'demo.readonly']);
        Route::post('send_contact_code', [\App\Http\Controllers\API\Customer\CustomerAuthController::class, 'sendContactCode'])->middleware('throttle:5,1');
        Route::post('edit_profile', [\App\Http\Controllers\API\Customer\CustomerAuthController::class, 'editProfile'])->middleware('throttle:20,1');
        Route::post('reset_password', [\App\Http\Controllers\API\Customer\CustomerAuthController::class, 'ResetPassword'])->middleware('throttle:10,1');
        Route::post('upload_profile', [\App\Http\Controllers\API\Customer\CustomerAuthController::class, 'uploadProfile']);
        Route::post('update_fcm_token', [\App\Http\Controllers\API\Customer\CustomerAuthController::class, 'updateFcmToken']);
        Route::get('user_details', [\App\Http\Controllers\API\Customer\CustomerAuthController::class, 'getLoginUserDetails']);

        // Transactions
        Route::get('get_user_transactions', [\App\Http\Controllers\API\Customer\BasicApiController::class, 'getUserTransactions']);
        Route::post('add_wallet_balance', [\App\Http\Controllers\API\Customer\BasicApiController::class, 'addWalletBalance']);

        // Address
        Route::group(['prefix' => 'address'], function () {
            Route::get('/', [\App\Http\Controllers\API\Customer\AddressApiController::class, 'getAddress']);
            Route::post('/add', [\App\Http\Controllers\API\Customer\AddressApiController::class, 'save']);
            Route::post('/update', [\App\Http\Controllers\API\Customer\AddressApiController::class, 'update']);
            Route::post('/delete', [\App\Http\Controllers\API\Customer\AddressApiController::class, 'delete']);
        });

        // Withdrawal Requests
        Route::group(['prefix' => 'withdrawal_requests'], function () {
            Route::get('/', [\App\Http\Controllers\API\Customer\WithdrawalApiController::class, 'getRequest']);
            Route::post('/add', [\App\Http\Controllers\API\Customer\WithdrawalApiController::class, 'save']);
        });

        // Business details (legal company name + tax ID) for invoices
        Route::group(['prefix' => 'business_details'], function () {
            Route::get('/', [\App\Http\Controllers\API\Customer\BusinessDetailsApiController::class, 'show']);
            Route::post('/', [\App\Http\Controllers\API\Customer\BusinessDetailsApiController::class, 'save'])->middleware('throttle:20,1');
            Route::post('/delete', [\App\Http\Controllers\API\Customer\BusinessDetailsApiController::class, 'delete'])->middleware('throttle:20,1');
            Route::post('/order', [\App\Http\Controllers\API\Customer\BusinessDetailsApiController::class, 'updateOrder'])->middleware('throttle:20,1');
        });

        // Reels: like (toggle, or like=1/0), save (toggle, or save=1/0) and report
        Route::post('reels/save', [\App\Http\Controllers\API\Customer\ReelsApiController::class, 'save'])->middleware('throttle:60,1');
        Route::post('reels/like', [\App\Http\Controllers\API\Customer\ReelsApiController::class, 'like'])->middleware('throttle:60,1');
        Route::post('reels/report', [\App\Http\Controllers\API\Customer\ReelsApiController::class, 'report'])->middleware('throttle:10,1');

        // Spin the wheel and scratch cards (Settings > Rewards)
        Route::group(['prefix' => 'rewards'], function () {
            Route::get('spin_wheel/history', [\App\Http\Controllers\API\Customer\RewardsApiController::class, 'spinHistory']);
            Route::get('scratch_cards', [\App\Http\Controllers\API\Customer\RewardsApiController::class, 'cards']);
            Route::post('scratch_cards/scratch', [\App\Http\Controllers\API\Customer\RewardsApiController::class, 'scratch'])->middleware('throttle:20,1');
        });

        // Stock alerts: "Notify me" (back in stock) and price drop
        Route::group(['prefix' => 'stock_alerts'], function () {
            Route::get('/', [\App\Http\Controllers\API\Customer\StockAlertApiController::class, 'list']);
            Route::post('/add', [\App\Http\Controllers\API\Customer\StockAlertApiController::class, 'add'])->middleware('throttle:30,1');
            Route::post('/remove', [\App\Http\Controllers\API\Customer\StockAlertApiController::class, 'remove'])->middleware('throttle:30,1');
        });

        // Favorites
        Route::group(['prefix' => 'favorites'], function () {
            Route::get('/', [\App\Http\Controllers\API\Customer\BasicApiController::class, 'getFavorites']);
            Route::post('/add', [\App\Http\Controllers\API\Customer\BasicApiController::class, 'addToFavorite']);
            Route::post('/remove', [\App\Http\Controllers\API\Customer\BasicApiController::class, 'removeFromFavorite']);
        });

        // Carts
        Route::group(['prefix' => 'cart'], function () {
            Route::get('/', [\App\Http\Controllers\API\Customer\CartApiController::class, 'getUserCart']);
            Route::post('/add', [\App\Http\Controllers\API\Customer\CartApiController::class, 'addToCart']);
            Route::post('/remove', [\App\Http\Controllers\API\Customer\CartApiController::class, 'removeFromCart']);
            Route::post('/clear_unavailable', [\App\Http\Controllers\API\Customer\CartApiController::class, 'clearUnavailable']);
            Route::post('/save_for_later', [\App\Http\Controllers\API\Customer\CartApiController::class, 'addToSaveForLater']);
            Route::post('/bulk_add_to_cart_items', [\App\Http\Controllers\API\Customer\CartApiController::class, 'BulkAddToCartItems']);
            Route::get('/get_cart_count', [\App\Http\Controllers\API\Customer\CartApiController::class, 'getCartCount']);
        });


        // stripeTest
        // Route::get('/stripeTest', [\App\Http\Controllers\API\Customer\BasicApiController::class, 'stripeTest']);


        // Promo Code
        Route::group(['prefix' => 'promo_code'], function () {
            Route::get('/', [\App\Http\Controllers\API\Customer\BasicApiController::class, 'getPromoCode']);
            Route::post('/validate', [\App\Http\Controllers\API\Customer\BasicApiController::class, 'validatePromoCode'])->middleware('throttle:10,1');
        });

           // Customer Product Request Routes
        Route::group(['prefix' => 'user_product_requests'], function () {
            Route::post('/add', [\App\Http\Controllers\API\ProductRequestApiController::class, 'create']);
            Route::get('/list', [\App\Http\Controllers\API\ProductRequestApiController::class, 'getAuthUserRequests']);
        });

        // Sections
        Route::group(['prefix' => 'sections'], function () {
            Route::get('/delivery_boy_notifications', [\App\Http\Controllers\API\Customer\SectionsApiController::class, 'getDeliveryBoyNotifications']);
            Route::post('/add_recently_visited_product', [\App\Http\Controllers\API\Customer\SectionsApiController::class, 'addRecentlyVisitedProduct']);
        });
        Route::group(['prefix' => 'products'], function () {
            Route::post('rating/add', [\App\Http\Controllers\API\Customer\ProductsApiController::class, 'productRatingSave']);
            Route::post('rating/edit', [\App\Http\Controllers\API\Customer\ProductsApiController::class, 'productRatingEdit']);
            Route::post('rating/update', [\App\Http\Controllers\API\Customer\ProductsApiController::class, 'productRatingUpdate']);
            Route::get('recently_visited', [\App\Http\Controllers\API\Customer\ProductsApiController::class, 'getRecentlyVisitedProducts']);
        });

        // order
        Route::get('orders', [\App\Http\Controllers\API\Customer\OrderApiController::class, 'getOrders']);
        Route::post('invoice', [\App\Http\Controllers\API\Customer\OrderApiController::class, 'generateOrderInvoice'])->name('customerInvoice');
        Route::post('invoice_download', [\App\Http\Controllers\API\Customer\OrderApiController::class, 'downloadOrderInvoice']);

        Route::get('order_status_lists', [\App\Http\Controllers\API\Customer\BasicApiController::class, 'getOrderStatusLists']);

        //Checkout
        Route::post('place_order', [\App\Http\Controllers\API\Customer\OrderApiController::class, 'placeOrder'])->middleware('throttle:10,1');
        Route::post('initiate_transaction', [\App\Http\Controllers\API\Customer\OrderApiController::class, 'initiateTransaction'])->middleware('throttle:20,1');
        Route::post('echopay/status', [\App\Http\Controllers\EchoPayController::class, 'status'])->middleware('throttle:30,1');
        Route::post('add_transaction', [\App\Http\Controllers\API\Customer\OrderApiController::class, 'addTransaction'])->middleware('throttle:20,1');
        Route::post('update_order_status', [\App\Http\Controllers\API\Customer\OrderApiController::class, 'updateOrderStatus']);
        Route::post('orders/redeem_cashback', [\App\Http\Controllers\API\Customer\OrderApiController::class, 'redeemCashback'])->middleware('throttle:10,1');
        Route::post('delete_order', [\App\Http\Controllers\API\Customer\OrderApiController::class, 'deletePaymentPendingOrder']);
        Route::post('regenerate_delivery_otp', [\App\Http\Controllers\API\Customer\OrderApiController::class, 'regenerateDeliveryOtp'])->middleware('throttle:5,1');

        //Phonepe
        Route::get('order_status_phonepe', [\App\Http\Controllers\API\Customer\OrderApiController::class, 'getOrderStatusPhonepe']);
        
        // Seller
        Route::get('/seller', [\App\Http\Controllers\API\Customer\BasicApiController::class, 'getSeller']);

        // mail_settings
        Route::group(['prefix' => 'mail_settings'], function () {
            Route::get('/', [\App\Http\Controllers\API\Customer\BasicApiController::class, 'getMailSetting']);
            Route::post('save', [\App\Http\Controllers\API\Customer\BasicApiController::class, 'saveMailSetting']);
        });
        
        Route::get('user_active_plan', [\App\Http\Controllers\API\SubscriptionPlansApiController::class, 'getPlan']);

        Route::get('/live_tracking', [\App\Http\Controllers\API\Customer\OrderApiController::class, 'getLiveTrackingDetails']);
        Route::get('/live_tracking_route', [\App\Http\Controllers\API\Customer\OrderApiController::class, 'getLiveTrackingRoute']);
    });

    //Paypal
    Route::get('paypal_payment_url', [\App\Http\Controllers\API\Customer\OrderApiController::class, 'paypalPaymentUrl']);
    Route::match(array('GET', 'POST'), 'paypal_redirect/success', [\App\Http\Controllers\API\Customer\OrderApiController::class, 'paypalRedirect']);
    Route::match(array('GET', 'POST'), 'paypal_redirect/fail', [\App\Http\Controllers\API\Customer\OrderApiController::class, 'paypalRedirect']);
    Route::match(array('GET', 'POST'), 'paypal_redirect/pending', [\App\Http\Controllers\API\Customer\OrderApiController::class, 'paypalRedirect']);
    Route::post('ipn', [\App\Http\Controllers\API\Customer\OrderApiController::class, 'ipn']);
});

// Guest Carts
Route::group(['prefix' => 'cart'], function () {
    Route::get('/guest_cart', [\App\Http\Controllers\API\Customer\CartApiController::class, 'getGuestCart'])->middleware('throttle:60,1');
});