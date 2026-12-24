<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\PermissionCategory;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

class PermissionSeeder extends Seeder
{
    public function run()
    {
        Artisan::call('cache:forget spatie.permission.cache');
        DB::statement('SET FOREIGN_KEY_CHECKS=0;');
        Permission::truncate();
        DB::statement('SET FOREIGN_KEY_CHECKS=1;');

        /*Role Wise Permissions*/

        /*Super Admin and Admin*/
        $permissionsToSeed = [
            [
                'name' => ['manage_dashboard'],
                'category_name' => 'dashboard',
                'default_roles' => ['Super Admin', 'Admin']
            ],

            /*Orders*/
            [
                'name' => ['order_list', 'order_update', 'order_delete', 'self_pickup_order_list', 'self_pickup_order_update', 'self_pickup_order_delete'],
                'category_name' => 'order',
                'default_roles' => ['Super Admin', 'Admin']
            ],

            /*Categories*/
            [
                'name' => [
                    'category_list',
                    'category_create',
                    'category_update',
                    'category_delete',
                    'manage_categories_order'
                ],
                'category_name' => 'category',
                'default_roles' => ['Super Admin', 'Admin']
            ],

            /*Products*/
            [
                'name' => [
                    'product_list',
                    'product_create',
                    'product_update',
                    'product_delete',
                    'manage_media',
                    'manage_product_bulk_upload',
                    'manage_product_order',
                    'approve_requests',
                    'product_ratings',
                    'taxes',
                    'brands',
                    'addons',
                    'attributes',
                    'stock_management',
                    'manage_reels'
                ],
                'category_name' => 'product',
                'default_roles' => ['Super Admin', 'Admin']
            ],

            /*Sellers*/
            [
                'name' => ['seller_list', 'seller_create', 'seller_update', 'seller_delete', 'seller_requests', 'seller_wallet_transactions', 'manage_privacy_policy_seller_app', 'custom_field_list', 'custom_field_create', 'custom_field_update', 'custom_field_delete'],
                'category_name' => 'seller',
                'default_roles' => ['Super Admin', 'Admin']
            ],

            /*home_builder: per-module home pages (replaces home sliders, offer images, featured sections)*/
            [
                'name' => ['home_builder_list', 'home_builder_create', 'home_builder_update', 'home_builder_delete', 'home_builder_publish'],
                'category_name' => 'home_builder',
                'default_roles' => ['Super Admin', 'Admin']
            ],

            /*page_builder*/
            [
                'name' => ['page_builder_list', 'page_builder_create', 'page_builder_update', 'page_builder_delete', 'page_builder_publish'],
                'category_name' => 'page_builder',
                'default_roles' => ['Super Admin', 'Admin']
            ],

            /*promo_code*/
            [
                'name' => ['promo_code_list', 'promo_code_create', 'promo_code_update', 'promo_code_delete', 'manage_rewards'],
                'category_name' => 'promo_code',
                'default_roles' => ['Super Admin', 'Admin']
            ],

            /*return_request*/
            [
                'name' => ['return_request_list', 'return_request_update', 'return_request_delete'],
                'category_name' => 'return_request',
                'default_roles' => ['Super Admin', 'Admin']
            ],

            /*withdrawal_request*/
            [
                'name' => ['withdrawal_request_list', 'withdrawal_request_update', 'withdrawal_request_delete'],
                'category_name' => 'withdrawal_request',
                'default_roles' => ['Super Admin', 'Admin']
            ],

            /*delivery_boy*/
            [
                'name' => [
                    'delivery_boy_list',
                    'delivery_boy_create',
                    'delivery_boy_update',
                    'delivery_boy_delete',
                    'fund_transfers_list',
                    'fund_transfers_create',
                    'cash_collection_list',
                    'cash_collection_create',
                    'manage_privacy_policy_delivery_boy',
                    'salary_list',
                    'salary_create',
                    'salary_update',
                    'salary_delete'
                ],
                'category_name' => 'delivery_boy',
                'default_roles' => ['Super Admin', 'Admin']
            ],

            /*send_notification*/
            [
                'name' => ['notification_list', 'send_notification', 'notification_delete'],
                'category_name' => 'send_notification',
                'default_roles' => ['Super Admin', 'Admin']
            ],

            /*email_template*/
            [
                'name' => ['email_templates', 'create_email_template', 'update_email_template', 'delete_email_template', 'manage_emails', 'send_email', 'delete_send_email'],
                'category_name' => 'email_template',
                'default_roles' => ['Super Admin', 'Admin']
            ],

            /*system*/
            [
                'name' => [
                    'manage_time_slots',
                    'time_slot_create',
                    'time_slot_update',
                    'time_slot_delete',
                    'manage_store_settings',
                    'manage_payment_methods',
                    'additional_charges_list',
                    'additional_charges_create',
                    'additional_charges_update',
                    'additional_charges_delete',
                    'manage_Notification_settings',
                    'manage_contact_us',
                    'manage_about_us',
                    'theme_settings',
                    'delivery_settings',
                    'seller_delivery_boys',
                    'sms_settings',
                    'sms_templates_list',
                    'sms_templates_update',
                    'seo_settings_list',
                    'seo_settings_create',
                    'seo_settings_update',
                    'seo_settings_delete',
                    'deeplink_settings',
                    'realtime_settings',
                    'popup_offer'
                ],
                'category_name' => 'system',
                'default_roles' => ['Super Admin', 'Admin']
            ],

            /*staff & roles: who may manage system users and roles. Super Admin and Admin by default; the Super Admin can give it to a custom role*/
            [
                'name' => ['manage_staff_roles'],
                'category_name' => 'system',
                'default_roles' => ['Super Admin', 'Admin']
            ],

            /*system: Super Admin only by default; the Super Admin can give them to other roles (Roles > Permissions)*/
            [
                'name' => ['manage_system_registration', 'manage_system_updater'],
                'category_name' => 'system',
                'default_roles' => ['Super Admin']
            ],

            /*web_settings*/
            [
                'name' => [
                    'general_settings',
                    'manage_social_media_list',
                    'manage_social_media_create',
                    'manage_social_media_delete',
                    'manage_social_media_update'
                ],
                'category_name' => 'web_settings',
                'default_roles' => ['Super Admin', 'Admin']
            ],
            /*blog_categories*/
            [
                'name' => ['blog_category_list', 'blog_category_create', 'blog_category_update', 'blog_category_delete'],
                'category_name' => 'blogs',
                'default_roles' => ['Super Admin', 'Admin']
            ],
            /*blogs*/
            [
                'name' => ['blog_list', 'blog_create', 'blog_update', 'blog_delete'],
                'category_name' => 'blogs',
                'default_roles' => ['Super Admin', 'Admin']
            ],
            /*subscriptions*/
            [
                'name' => ['subscription_list', 'subscription_create', 'subscription_update', 'subscription_delete'],
                'category_name' => 'subscriptions',
                'default_roles' => ['Super Admin', 'Admin']
            ],
            /*subscriptions_faqs*/
            [
                'name' => ['subscription_faq_list', 'subscription_faq_create', 'subscription_faq_update', 'subscription_faq_delete'],
                'category_name' => 'subscriptions',
                'default_roles' => ['Super Admin', 'Admin']
            ],
            /*languages*/
            [
                'name' => ['language_list', 'language_create', 'language_update', 'language_delete'],
                'category_name' => 'languages',
                'default_roles' => ['Super Admin', 'Admin']
            ],

            /*countries*/
            [
                'name' => ['country_list', 'country_create', 'country_update', 'country_delete'],
                'category_name' => 'countries',
                'default_roles' => ['Super Admin', 'Admin']
            ],

            /*location*/
            [
                'name' => ['city_list', 'city_create', 'city_update', 'city_delete'],
                'category_name' => 'location',
                'default_roles' => ['Super Admin', 'Admin']
            ],


            /*customer*/
            [
                'name' => ['customer_list', 'customer_update', 'manage_wishlists', 'manage_stock_alerts', 'transaction_list', 'manage_customer_wallet', 'product_request_list', 'product_request_update', 'product_request_delete', 'manage_privacy_policy'],
                'category_name' => 'customer',
                'default_roles' => ['Super Admin', 'Admin']
            ],

            /*report*/
            [
                'name' => ['product_sales_reports', 'sales_reports', 'commission_reports', 'report_sales', 'report_orders', 'report_payment', 'report_products', 'report_category', 'report_inventory', 'report_customers', 'report_delivery', 'report_returns', 'report_promo', 'report_tax', 'report_tax_orders'],
                'category_name' => 'report',
                'default_roles' => ['Super Admin', 'Admin']
            ],

            /*faq*/
            [
                'name' => ['faq_list', 'faq_create', 'faq_update', 'faq_delete'],
                'category_name' => 'faq',
                'default_roles' => ['Super Admin', 'Admin']
            ],

            /*module*/
            [
                'name' => ['module_list', 'module_create', 'module_update', 'module_delete'],
                'category_name' => 'module',
                'default_roles' => ['Super Admin', 'Admin']
            ],

            /*Seller menu operations a seller can give its Seller roles (seller panel only)*/
            [
                'name' => \App\Support\SellerUserAccess::NEW_PERMISSIONS,
                'category_name' => \App\Support\SellerUserAccess::CATEGORY,
                'default_roles' => ['Seller']
            ],

            /*4.0.5: also created by the migration. This seeder empties the table, so they must be listed here too.
              Keep new entries at the end: role grants point to permission ids.*/
            [
                'name' => ['chat_list', 'chat_settings'],
                'category_name' => 'chat',
                'default_roles' => ['Super Admin', 'Admin']
            ],
            [
                'name' => ['manage_plugins', 'ai_settings'],
                'category_name' => 'system',
                'default_roles' => ['Super Admin', 'Admin']
            ],
            [
                'name' => ['seller_chat', 'seller_page_builder_list', 'seller_page_builder_create', 'seller_page_builder_update', 'seller_page_builder_delete'],
                'category_name' => \App\Support\SellerUserAccess::CATEGORY,
                'default_roles' => ['Seller']
            ]
        ];
        foreach ($permissionsToSeed as $record) {

            foreach ($record['name'] as $permissionName) {

                // Not Permission::create(): a second run at the same time must not stop the update half way.
                // guard_name is explicit: from the updater (auth:api request) the default guard is 'api', which
                // would not match the 'web' roles below.
                Permission::query()->updateOrCreate(
                    ['name' => $permissionName, 'guard_name' => 'web'],
                    ['category_id' => PermissionCategory::where('name', $record['category_name'])->first()->id]
                );
            }

            foreach ($record['default_roles'] as $roleName) {
                $adminRole = \Spatie\Permission\Models\Role::where('name', $roleName)->first();
                $adminRole->givePermissionTo($record['name']);
            }
        }

        /**********************************************************************************************/

        /*Seller*/
        $permissionsToSeed = [
            [
                'name' => ['manage_dashboard'],
                'category_name' => 'dashboard',
                'default_roles' => ['Seller']
            ],

            /*Orders*/
            [
                'name' => ['order_list', 'order_update', 'order_delete', 'self_pickup_order_list', 'self_pickup_order_update'],
                'category_name' => 'order',
                'default_roles' => ['Seller']
            ],

            /*Categories*/
            [
                'name' => ['category_list'],
                'category_name' => 'category',
                'default_roles' => ['Seller']
            ],

            /*Products*/
            [
                'name' => [
                    'product_list',
                    'product_create',
                    'product_update',
                    'product_delete',
                    'manage_media',
                    'manage_product_bulk_upload',
                    'manage_product_order',
                    'approve_requests',
                    'product_ratings',
                    'taxes',
                    'brands',
                    'addons',
                    'attributes',
                    'stock_management'
                ],
                'category_name' => 'product',
                'default_roles' => ['Super Admin', 'Admin', 'Seller']
            ],

            /*return_request*/
            [
                'name' => ['return_request_list', 'return_request_update', 'return_request_delete'],
                'category_name' => 'return_request',
                'default_roles' => ['Seller']
            ],

            /*report*/
            [
                'name' => ['product_sales_reports', 'sales_reports'],
                'category_name' => 'report',
                'default_roles' => ['Seller']
            ],
        ];
        foreach ($permissionsToSeed as $record) {

            foreach ($record['default_roles'] as $roleName) {
                $adminRole = \Spatie\Permission\Models\Role::where('name', $roleName)->first();
                $adminRole->givePermissionTo($record['name']);
            }
        }

        /**********************************************************************************************/

        /*Delivery Boy*/
        $permissionsToSeed = [
            [
                'name' => ['manage_dashboard'],
                'category_name' => 'dashboard',
                'default_roles' => [Role::$roleNameDeliveryBoy]
            ],

            /*Orders*/
            [
                'name' => ['order_list', 'order_update', 'order_delete'],
                'category_name' => 'order',
                'default_roles' => [Role::$roleNameDeliveryBoy]
            ],

            /*report*/
            [
                'name' => ['product_sales_reports', 'sales_reports'],
                'category_name' => 'report',
                'default_roles' => [Role::$roleNameDeliveryBoy]
            ],
            /*delivery_boy*/
            [
                'name' => ['salary_list'],
                'category_name' => 'delivery_boy',
                'default_roles' => [Role::$roleNameDeliveryBoy]
            ],

            /*return_request*/
            [
                'name' => ['return_request_list', 'return_request_update'],
                'category_name' => 'return_request',
                'default_roles' => [Role::$roleNameDeliveryBoy]
            ],

        ];
        foreach ($permissionsToSeed as $record) {
            foreach ($record['default_roles'] as $roleName) {
                $adminRole = \Spatie\Permission\Models\Role::where('name', $roleName)->first();
                $adminRole->givePermissionTo($record['name']);
            }
        }
    }
}
