<?php

namespace App\Http\Middleware;

use App\Helpers\CommonHelper;
use App\Models\Language;
use App\Models\SupportedLanguage;
use Closure;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Route;

class SetLang
{
    public function handle($request, Closure $next)
    {
        $lang = 'en';

        if (Session::has('lang') && Session::get('lang') != '') {
            $lang = Session::get('lang');
        } else {
            // Skip DB queries during install - no database/tables yet
            try {
                $role = Language::$systemTypeAdminPanel;
                $language = Language::where('system_type', $role)
                    ->where('is_default', 1)
                    ->first();
                if ($language) {
                    $supportedLanguage = SupportedLanguage::where('id', $language->supported_language_id)->first();
                    if ($supportedLanguage) {
                        $lang = $supportedLanguage->code;
                    }
                }
            } catch (\Throwable $e) {
                // Database not ready (e.g. during install) - keep default 'en'
            }
        }

        if (isset($lang) && $lang != '') {
            app()->setLocale($lang);
            Session::put('app_locale', $lang);
        }

        //check installed
        if (!str_contains($request->path(), 'install') && !file_exists(storage_path('installed'))) {
            return redirect('install');
        }

        $restrictedUrls = array(
            'categories.save',
            'categories.update',
            'categories.delete',
            'categories.updateOrder',
            'subcategories.save',
            'subcategories.update',
            'subcategories.delete',
            'products.save',
            'seller.products.save',
            'products.update',
            'seller.products.update',
            'products.updateOrder',
            'products.delete',
            'seller.products.delete',
            'products.multiple_delete',
            'seller.products.multiple_delete',
            'products.change',
            'products.approval',
            'products.bulk_upload',
            'seller.products.bulk_upload',
            'taxes.save',
            'seller.taxes.save',
            'taxes.update',
            'seller.taxes.update',
            'taxes.delete',
            'seller.taxes.delete',
            'brands.save',
            'brands.update',
            'seller.brands.update',
            'brands.delete',
            'seller.brands.delete',
            'sellers.save',
            'sellers.update',
            'sellers.delete',
            'sellers.update-status',
            'promo_code.save',
            'promo_code.update',
            'promo_code.delete',
            'time_slots.save',
            'time_slots.update',
            'time_slots.delete',
            'payment_methods.save',
            'store_settings.save',
            'mail_settings.save',
            'firebase.save',
            'popup.save',
            'notification_settings.save',
            'contact_us.save',
            'about_us.save',
            'privacy_policy.save',
            'privacy_policy_delivery_boy.save',
            'privacy_policy_seller.save',
            'notifications.save',
            'notifications.save',
            'notifications.delete',
            'home_layouts.save',
            'home_layouts.publish',
            'home_layouts.schedule',
            'home_layouts.set_schedule',
            'home_layouts.set_default',
            'home_layouts.toggle_active',
            'home_layouts.clone',
            'home_layouts.delete',
            'home_layouts.upload_image',
            'page_layouts.save',
            'page_layouts.publish',
            'page_layouts.clone',
            'page_layouts.toggle_active',
            'page_layouts.delete',
            'page_layouts.upload_image',
            'home_layout_templates.save',
            'home_layout_templates.delete',
            'delivery_boys.save',
            'delivery_boys.update',
            'delivery_boys.delete',
            'delivery_boys.update-status',
            'fund_transfers.save',
            'cash_collection.save',
            'front_end_policies.save',
            'web_settings.save',
            'front_end_about.save',
            'social_media.save',
            'social_media.update',
            'social_media.delete',
            'seller_wallet_transactions.save',
            'customers.change',
            'wallet_transactions.save',
            'system_users.save',
            'system_users.update',
            'system_users.delete',
            'system_users.change_password',
            'withdrawal_requests.save',
            'withdrawal_requests.update',
            'seller.withdrawal_requests.update',
            'withdrawal_requests.delete',
            'seller.withdrawal_requests.delete',
            'return_requests.save',
            'return_requests.update',
            'return_requests.delete',
            'orders.delete',
            'orders.deleteItem',
            'orders.update_status',
            'orders.assign_delivery_boy',
            'orders.update_parcel_link',
            'orders.update_items_status',
            'role.save',
            'role.update',
            'role.delete',
            'media.save',
            'media.delete',
            'media.multiple_delete',
            'cities.save',
            'cities.save_boundary',
            'cities.update',
            'cities.delete',
            'faqs.save',
            'faqs.update',
            'faqs.delete',
            'languages.save',
            'languages.update',
            'languages.delete',
            'seller.update_status',
            'seller.assign_delivery_boy',
            'seller.mail_settings.save',
            'seller.delete_seller_account',
            'delivery_boy.update_status',
            'delivery_boy.mail_settings.save',
            'delivery_boy.delete_delivery_boy_account',
            'products.bulk_update',
            'seller.products.bulk_update',
            'store_settings.save_login_setting',
            'time_slots.saveTimeSlotsSettings',
            'countries.save',
            'countries.update',
            'countries.delete',
            'store_settings.save_store_basic_setting',
            'store_settings.save_address_setting',
            'logs.save_settings',
            'logs.delete',
            'store_settings.save_currency_setting',
            'store_settings.save_regional_setting',
            'store_settings.save_announcement_setting',
            'store_settings.save_product_setting',
            'store_settings.save_app_setting',
            'store_settings.save_delivery_boy_setting',
            'store_settings.save_smtp_mail_setting',
            'store_settings.save_third_party_api_setting',
            'store_settings.save_seller_setting',
            'store_settings.save_refer_earn_setting',
            'store_settings.save_additional_charges',
            'store_settings.save_third_party_api_setting',
            'store_settings.test_mail',
            'store_settings.save_cart_setting',
            'orders.update_self_pickup_status',
            'seller.orders.update_self_pickup_status',
            'user_product_requests.update-status',
            'user_product_requests.delete',
            'blog_categories.save',
            'blog_categories.update',
            'blog_categories.delete',
            'blogs.save',
            'blogs.update',
            'blogs.delete',
            'subscription_plans.save',
            'subscription_plans.update',
            'subscription_plans.delete',
            'subscription_plans.update_setting',
            'subscription_faqs.save',
            'subscription_faqs.update',
            'subscription_faqs.delete',
            'subscription_faqs.update_order',
            'languages.translate-empty',
            'languages.translate-overwrite',
            'blogs.google_gemini',
            'seller.google_gemini',
            'orders.cancel_order_item',
            'seller.orders.cancel_order_item',
            'delivery_boy_salary.delete',
            'delivery_boys.salary.delete',
            'delivery_boy_salary.update',
            'delivery_boys.salary.update',
            'delivery_boy_salary.add',
            'delivery_boys.salary.add',
            'additional_charges.save',
            'additional_charges.delete',
            'modules.update',
            'attributes.save',
            'attributes.update',
            'attributes.delete',
            'custom_fields.save',
            'custom_fields.update',
            'custom_fields.delete',
            'custom_fields.update_status',
            'theme.save',
            'theme.save_status_color',
            'theme.reset_status_color',
            'theme.save_admin_panel',
            'addons.save',
            'addons.update',
            'addons.delete',
            'seller.addons.save',
            'seller.addons.update',
            'seller.addons.delete',
            'emails.save',
            'emails.delete',
            'email_templates.save',
            'email_templates.update',
            'email_templates.delete',
            'seo_settings.save',
            'seo_settings.update',
            'seo_settings.delete',
            'sms_settings.save',
            'external_storage.save',
            'sms_templates.save',
            'sms_templates.update',
            'modules.updateOrder',
            'languages.update_json',
            'sellers.update_seller_status',
            'seller.return_requests.update',
            'seller.return_requests.delete',
            'delivery_boy.return_requests.update',
            'seller.brands.save',
            'admin.env.add',
            'admin.env.update',
            'admin.env.delete',
            'admin.env.upload',
            'deeplink_settings.save',
            'module_delivery_settings.save',
            'module_delivery_settings.save_seller_own_drivers',
            'realtime_settings.save',
            'seller.delivery_fleet.save',
            'seller.delivery_fleet.update',
            'seller.delivery_fleet.update_status',
            'seller.delivery_fleet.delete',
            'seller.delivery_fleet.respond_request',
            'seller.delivery_fleet.salary.save',
            'seller.delivery_fleet.salary.delete',
            'store_settings.purchase_code',
            'bulk.orders.status',
            'bulk.sellers.status',
            'bulk.sellers.category_access',
            'bulk.products.status',
            'seller.carts.delete'   
        );
        $route = Route::getRoutes()->match($request);
        $currentRoute = $route->getName() ?? '';

        if (in_array($currentRoute, $restrictedUrls) && isDemoMode()) {
            if (!\App\Http\Middleware\BlockWritesInDemoMode::isSuperAdmin()) {
                return \App\Http\Middleware\BlockWritesInDemoMode::refusal();
            }
        }

        validateAdmin();
        fixVersion();
        return $next($request);
    }
}
