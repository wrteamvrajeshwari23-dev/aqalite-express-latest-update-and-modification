<?php

use App\Helpers\CommonHelper;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Artisan;
/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

Route::get('/', function () {
    return view('welcome');
});

// Paystack sends the customer back here after paying (initiate_transaction passes it as callback_url). The apps close
// their web view when they reach this URL; the payment is confirmed with add_transaction, not from this page.
Route::get('/paystack/callback', function () {
    return response('<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<title>Payment</title><style>:root{color-scheme:light dark}body{font-family:sans-serif;text-align:center;padding:3rem 1rem}</style>'
        . '<p>You can close this window.</p>', 200, ['Content-Type' => 'text/html; charset=UTF-8']);
})->name('paystack.callback');

// Maintenance routes now live in routes/api.php behind auth:api + Super Admin (/api/clear, /api/migration,
// /api/migrate, /api/linkstorage). Old updater builds still redirect here after an update, so forward them to the
// System Updater page, which runs the database step as the logged-in admin.
Route::get('/migration', function () {
    return redirect('/system_updater?migrate=1');
});

// POS invoice: only through a short-lived signed link from GET api/pos/invoice_link/{id}
Route::get('pos/invoice/{id}', [App\Http\Controllers\API\SellerPosController::class, 'showInvoice'])->middleware('signed')->name('pos.invoice');
// POS return / refund receipt: only through a short-lived signed link from GET api/seller/pos/returns/invoice_link/{id}
Route::get('pos/return_invoice/{id}', [App\Http\Controllers\API\SellerPosOperationsController::class, 'showReturnInvoice'])->middleware('signed')->name('pos.return_invoice');

// Private documents (identity cards, licences, prescriptions): only through a signed, 30 minute link that an authorised
// API answer handed out (MediaStorage::url on a private path).
Route::get('private-document/{file}', [\App\Http\Controllers\PrivateDocumentController::class, 'show'])
    ->where('file', '[A-Za-z0-9_\-]+\.[a-z0-9]{1,6}')
    ->middleware(['signed', 'throttle:120,1'])->name('private.document');

// The invoice holds the customer's name, address and phone: no longer open to anyone who counts order ids. It needs a signed
// link (the apps use the logged-in `invoice` / `invoice_download` APIs).
Route::get('/order_invoice/{order_id}', function ($order_id) {
    $data = CommonHelper::getOrderDetails($order_id);
    if (!$data["order"]) {
        return CommonHelper::responseError('order_not_found_4');
    }
    $invoice = view('invoiceMpdf', $data)->render();
    echo $invoice;
})->middleware(['signed', 'throttle:30,1']);

// A browser Maps / Places key is public by nature (the page needs it). What protects it is the restriction set on the key
// in Google Cloud (HTTP referrers, only the Places / Maps APIs), see docs/GOOGLE_KEY_SECURITY.md. Here it is only limited
// per IP and kept out of shared caches.
Route::get('get-google-key', function () {
    return response()->json(['key' => \App\Models\Setting::get_value('google_place_api_key')])
        ->header('Cache-Control', 'no-store');
})->middleware('throttle:30,1');


Route::post('save_token', [App\Http\Controllers\Controller::class, 'updateToken'])->name('fcmToken');

Route::view('mail_theame', 'mail');

Route::get('customer-privacy-policy', [\App\Http\Controllers\API\PrivacyPolicyApiController::class, 'printPrivacyPolicy']);
Route::get('customer-returns-and-exchanges-policy', [\App\Http\Controllers\API\PrivacyPolicyApiController::class, 'printReturnsAndExchangesPolicy']);
Route::get('customer-shipping-policy', [\App\Http\Controllers\API\PrivacyPolicyApiController::class, 'printShippingPolicy']);
Route::get('customer-cancellation-policy', [\App\Http\Controllers\API\PrivacyPolicyApiController::class, 'printCancellationPolicy']);
Route::get('customer-terms-conditions', [\App\Http\Controllers\API\PrivacyPolicyApiController::class, 'printTermsConditions']);

Route::get('delivery-boy-privacy-policy', [\App\Http\Controllers\API\PrivacyPolicyDeliveryBoyApiController::class, 'printPrivacyPolicy']);
Route::get('delivery-boy-terms-conditions', [\App\Http\Controllers\API\PrivacyPolicyDeliveryBoyApiController::class, 'printTermsConditions']);

Route::get('seller-privacy-policy', [\App\Http\Controllers\API\PrivacyPolicySellerApiController::class, 'printPrivacyPolicy']);
Route::get('seller-terms-conditions', [\App\Http\Controllers\API\PrivacyPolicySellerApiController::class, 'printTermsConditions']);

//Webhook
Route::post('midtrans/callback', [\App\Http\Controllers\MidtransController::class, 'midtransWebhook']);
Route::post('webhook/razorpay', [\App\Http\Controllers\RazorpayController::class, 'razorpayWebhook']);
Route::post('webhook/stripe', [\App\Http\Controllers\StripeController::class, 'stripeWebhook']);
Route::match(['get', 'post'], 'phonepe/callback', [\App\Http\Controllers\PhonepeController::class, 'phonepeWebhook'])->name('phonepe.callback')->middleware('throttle:60,1');
Route::match(['get', 'post'], 'phonepe/redirect', [\App\Http\Controllers\PhonepeController::class, 'phonepeRedirect'])->name('phonepe.redirect')->middleware('throttle:60,1');

Route::post('cashfree/callback', [\App\Http\Controllers\CashfreeController::class, 'cashfreeWebhook'])->name('cashfree.callback');
Route::get('cashfree/redirect', [\App\Http\Controllers\CashfreeController::class, 'cashfreeRedirect'])->name('cashfree.redirect')->middleware('throttle:60,1');

Route::post('paytabs/callback', [\App\Http\Controllers\PaytabsController::class, 'paytabsWebhook'])->name('paytabs.callback');
Route::match(['get', 'post'], 'paytabs/redirect', [\App\Http\Controllers\PaytabsController::class, 'paytabsRedirect'])->name('paytabs.redirect')->middleware('throttle:60,1');

Route::post('dpo/callback', [\App\Http\Controllers\DpoController::class, 'dpoCallback'])->name('dpo.callback');
Route::match(['get', 'post'], 'dpo/redirect', [\App\Http\Controllers\DpoController::class, 'dpoRedirect'])->name('dpo.redirect');

Route::get('echopay/return', [\App\Http\Controllers\EchoPayController::class, 'handleReturn'])->name('echopay.return')->middleware('throttle:60,1');
Route::post('webhook/uber', [\App\Http\Controllers\UberWebhookController::class, 'handle'])->middleware('throttle:600,1');

//for localization in vuejs
Route::post('api/change_language', [\App\Http\Controllers\Controller::class, 'doLanguageChange'])->name('change_language');
Route::post('api/clear_language_session', [\App\Http\Controllers\Controller::class, 'clearLanguageSession'])->name('clear_language_session');

Route::get('/js/lang', function () {

    $lang = config('app.locale');
    $lang = $lang ?? 'en';
    // Only en.json ships with the code; other languages exist once added in the panel. Fall back to English.
    if (!file_exists(resource_path('lang/' . $lang . '.json'))) {
        $lang = 'en';
    }
    $file = Cache::rememberForever('lang.js.' . $lang, function () use ($lang) {
        $core = file_get_contents(resource_path('lang/' . $lang . '.json'));
        // Running add-ons add their own texts (core keys win). Cleared when an add-on is installed or removed.
        $extra = \App\Plugins\PluginRegistry::langOverlay($lang);
        if (!$extra) {
            return $core;
        }
        $decoded = json_decode($core, true);
        return is_array($decoded) ? json_encode($decoded + $extra, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : $core;
    });
    header('Content-Type: text/javascript');
    echo ('window.i18n = ' . $file);
    exit();
})->name('assets.lang')->withoutMiddleware('auth:sanctum');


Route::get('firebase-messaging-sw.js', [\App\Http\Controllers\API\FirebaseApiController::class, 'firebaseMessagingJsCode'])->name('assets.firebase-messaging-sw');

// Add-on webhooks (e.g. Shiprocket tracking: /plugin/parcel-updates/track). Public, throttled; each add-on checks its token.
Route::match(['get', 'post'], 'plugin/{slug}/{action}', [\App\Http\Controllers\PluginWebhookController::class, 'handle'])
    ->where(['slug' => '[a-z][a-z0-9_\-]{1,63}', 'action' => '[a-z][a-z0-9_\-]{1,31}'])
    ->middleware('throttle:120,1')->name('plugin.webhook');

// Install manifest and icons of the panel, from Store Settings.
Route::get('app-manifest', [\App\Http\Controllers\PwaController::class, 'manifest']);
Route::get('app-icon/{size}', [\App\Http\Controllers\PwaController::class, 'icon'])->whereNumber('size');

Route::get('{all}', function () {
    return view('welcome');
})->where('all', '^(?!customer).*$');
