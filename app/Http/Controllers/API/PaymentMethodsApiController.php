<?php

namespace App\Http\Controllers\API;
use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use Brotzka\DotenvEditor\DotenvEditor;
use Illuminate\Http\Request;
use App\Models\Setting;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class PaymentMethodsApiController extends Controller
{
    public function index()
    {
        $payment_methods = Setting::get();

        $data=array();
        foreach ($payment_methods as $item){
            $data[$item->variable] = maskSecretSetting($item->variable, $item->value);
        }
        return CommonHelper::responseWithData($data);
    }
    /** Only these keys may be written by save(); anything else in the request is ignored. */
    private const SAVABLE_KEYS = [
        'payment_method_settings',
        'cod_payment_method',
        'cod_mode',
        'paypal_payment_method',
        'paypal_mode',
        'paypal_currency_code',
        'paypal_business_email',
        'paypal_notification_url',
        'razorpay_payment_method',
        'razorpay_key',
        'razorpay_secret_key',
        'razorpay_webhook_secret_key',
        'razorpay_webhook_url',
        'paystack_payment_method',
        'paystack_public_key',
        'paystack_secret_key',
        'paystack_currency_code',
        'flutterwave_payment_method',
        'flutterwave_public_key',
        'flutterwave_secret_key',
        'flutterwave_encryption_key',
        'flutterwave_currency_code',
        'stripe_payment_method',
        'stripe_publishable_key',
        'stripe_secret_key',
        'stripe_webhook_secret_key',
        'stripe_webhook_url',
        'stripe_currency_code',
        'stripe_mode',
        'direct_bank_transfer',
        'account_name',
        'account_number',
        'bank_name',
        'bank_code',
        'notes',
        'midtrans_payment_method',
        'midtrans_mode',
        'midtrans_server_key',
        'midtrans_notification_url',
        'midtrans_return_url',
        'phonepay_payment_method',
        'phonepay_mode',
        'phonepay_merchant_id',
        'phonepay_client_id',
        'phonepay_client_version',
        'phonepay_client_secret',
        'phonepay_payment_endpoint_url',
        'cashfree_payment_method',
        'cashfree_mode',
        'cashfree_app_id',
        'cashfree_secret_key',
        'cashfree_notification_url',
        'paytabs_payment_method',
        'paytabs_mode',
        'paytabs_profile_id',
        'paytabs_secret_key',
        'paytabs_notification_url',
        'dpo_payment_method',
        'dpo_mode',
        'dpo_company_token',
        'dpo_service_type',
        'dpo_currency_code',
        'dpo_notification_url',
        'echopay_payment_method',
        'echopay_mode',
        'echopay_api_key',
        'echopay_base_url',
        'echopay_link_type',
    ];

    public function save(Request $request)
    {
        foreach ($request->all() as $key => $item){
            if (!in_array($key, self::SAVABLE_KEYS, true) || !is_scalar($item) && $item !== null) {
                continue;
            }

            if ($item === str_repeat('*', 12)) {
                continue;
            }
            // settings.value is NOT NULL: a cleared field arrives as null (ConvertEmptyStringsToNull).
            $item = $item ?? '';

            if($key == 'paypal_notification_url'){
                $item = url('/customer/ipn');
            }

            if($key == 'razorpay_webhook_url'){
                $item = url('/webhook/razorpay');
            }

            if($key == 'stripe_webhook_url'){
                $item = url('/webhook/stripe');
            }

            $setting = Setting::where('variable', $key)->first();
            if ($setting) {
                $setting->variable = $key;
                $setting->value = $item;
                $setting->save();
            } else {
                $setting = new Setting();
                $setting->variable = $key;
                $setting->value = $item;
                $setting->save();
            }
        }

        if($request->stripe_payment_method == 1){
            $stripeKey = (string) Setting::get_value('stripe_publishable_key');
            $stripeSecret = (string) Setting::get_value('stripe_secret_key');
            // These go into .env unquoted: refuse anything that could add a line or a variable.
            if (preg_match('/^[A-Za-z0-9_\-]*$/', $stripeKey) && preg_match('/^[A-Za-z0-9_\-]*$/', $stripeSecret)) {
                $env = new DotenvEditor();
                $env->changeEnv([
                    'STRIPE_KEY' => $stripeKey,
                    'STRIPE_SECRET'=> $stripeSecret,
                ]);
            }
        }
        return CommonHelper::responseSuccess('payment_methods_saved_successfully');
    }
}
