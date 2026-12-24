<?php

namespace App\Http\Middleware;

use App\Helpers\CommonHelper;
use App\Models\Role;
use Closure;
use Illuminate\Http\Request;

/**
 * Server-side permission check for admin-side panel roles.
 *
 * Before this, the role screen only decided which menus the panel showed: a custom role with no permission at all
 * could still call every admin API (read gateway secrets, credit wallets, list admins).
 *
 *  - Super Admin: unchanged.
 *  - Sellers / delivery boys: handled by EnsurePanelAccess, untouched here.
 *  - Seller users (they read as role 3): checked against their own role's permissions with the seller path map in
 *    App\Support\SellerUserAccess (unlisted and owner-only paths refused).
 *  - Built-in "Admin" role whose permission list is empty (an older install that never seeded it): unchanged, so an
 *    upgrade cannot lock the store owner out.
 *  - Every other role (custom roles): the first path segment must be in the map below and the role must hold at least
 *    one of the listed permissions. Unlisted routes are refused (deny by default).
 *
 * Map value: a list of permission names (any one is enough). 'ANY' = any permission at all (look-ups every screen
 * needs: languages, cities, categories ... for reading). 'OPEN' = any signed-in panel user (own notifications etc.).
 * 'SUPER' = admin roles only. A "segment/segment" key beats the "segment" key. A '@read' / '@write' suffix narrows a
 * key to GET or to every other method.
 */
class EnforcePanelPermissions
{
    private const PRODUCT = ['product_list', 'product_create', 'product_update', 'product_delete', 'manage_media', 'manage_product_bulk_upload',
        'manage_product_order', 'approve_requests', 'product_ratings', 'taxes', 'brands', 'addons', 'attributes', 'stock_management'];
    private const ORDER = ['order_list', 'order_update', 'order_delete', 'self_pickup_order_list', 'self_pickup_order_update', 'self_pickup_order_delete'];
    private const SELLER = ['seller_list', 'seller_create', 'seller_update', 'seller_delete', 'seller_requests', 'seller_wallet_transactions',
        'custom_field_list', 'custom_field_create', 'custom_field_update', 'custom_field_delete', 'manage_privacy_policy_seller_app'];
    private const DELIVERY_BOY = ['delivery_boy_list', 'delivery_boy_create', 'delivery_boy_update', 'delivery_boy_delete', 'fund_transfers_list',
        'fund_transfers_create', 'cash_collection_list', 'cash_collection_create', 'salary_list', 'salary_create', 'salary_update', 'salary_delete',
        'manage_privacy_policy_delivery_boy'];
    private const CUSTOMER = ['customer_list', 'customer_update', 'manage_wishlists', 'transaction_list', 'manage_customer_wallet',
        'product_request_list', 'product_request_update', 'product_request_delete', 'manage_privacy_policy'];
    private const REPORT = ['product_sales_reports', 'sales_reports', 'commission_reports'];

    /** Utility routes any signed-in panel user needs. */
    private const OPEN = [
        'logout', 'notification_read', 'get_top_notifications', 'panel_notification', 'supported_language', 'active_languages',
        'system_languages', 'change_language', 'clear_language_session', 'admin_settings', 'create_slug',
        'system_status', 'map',
    ];

    /** ['a','b'] => ['a@read','b@read'] */
    private static function read(array $names): array
    {
        return array_map(fn ($n) => $n . '@read', $names);
    }

    private function map(): array
    {
        return [
            // Dashboard and lists that feed it
            'dashboard' => ['manage_dashboard'],
            'orders' => self::ORDER, 'pos' => self::ORDER, 'pos-reports' => ['sales_reports', 'product_sales_reports'],
            'abandoned_carts' => array_merge(['customer_list'], self::ORDER),
            // Sending reminders messages customers: the Send Notification permission.
            'abandoned_carts/remind' => ['send_notification'],
            'exports/orders' => ['order_list', 'self_pickup_order_list'], 'exports/customers' => ['customer_list'], 'exports/sellers' => ['seller_list'],
            'exports/delivery_boys' => ['delivery_boy_list'], 'exports/transactions' => ['transaction_list'], 'exports/products' => ['product_list'],
            'bulk/orders' => ['order_update'], 'bulk/products' => ['product_update'], 'bulk/sellers' => ['seller_update'],

            // Catalogue
            // Stock Management inline edits (StockApiController checks price vs stock fields itself).
            'stock' => ['stock_management', 'product_update'],
            // `products` itself (full records: prices, stock, seller) needs a product permission. The product picker (products/active)
            // and the brand / attribute look-ups are also open to order, promo and builder roles, and the picker returns names only.
            'products' => self::PRODUCT,
            'products/active' => array_merge(self::PRODUCT, self::read(self::ORDER), ['promo_code_create@read', 'promo_code_update@read', 'home_builder_create@read', 'home_builder_update@read', 'page_builder_create@read', 'page_builder_update@read']),
            'products/brands' => array_merge(self::PRODUCT, ['promo_code_create@read', 'promo_code_update@read', 'home_builder_create@read', 'home_builder_update@read', 'page_builder_create@read', 'page_builder_update@read']),
            'products/attributes' => array_merge(self::PRODUCT, ['promo_code_create@read', 'promo_code_update@read', 'home_builder_create@read', 'home_builder_update@read', 'page_builder_create@read', 'page_builder_update@read']),
            // Dashboard figures and look-ups: a role that holds no permission at all gets none of them (they used to be open
            // to every signed-in panel user, so a role with zero permissions still read the counts and the store list).
            'setup_progress' => 'ANY', 'pending_counts' => 'ANY', 'order_statuses' => 'ANY', 'get-stores' => 'ANY',
            'media' => 'ANY', 'google_gemini' => ['blog_create', 'blog_update'], 'google_gemini_prompt' => self::PRODUCT,
            'categories' => ['category_list', 'category_create', 'category_update', 'category_delete', 'manage_categories_order'] + [99 => 'ANY@read'],

            // People
            // "x#root" is the plain list (no second segment) that other screens use as a drop-down; a role that reaches it only
            // through a widening (order / product permission, no seller / rider / customer permission) gets id and name
            // only (see lookupOnly). Everything below the root needs the module's own permission, except the one seller
            // record the product edit page reads.
            'sellers' => self::SELLER, 'sellers#root' => array_merge(self::SELLER, self::read(self::ORDER), self::read(self::PRODUCT)),
            // A product role reads one seller only for the approval flag the product form needs (see trimToLookup).
            'sellers/edit' => array_merge(self::SELLER, self::read(self::PRODUCT)),
            'custom_fields' => self::SELLER, 'seller_wallet_transactions' => ['seller_wallet_transactions'],
            'set_seller_wallet_transaction' => ['seller_wallet_transactions'],
            'delivery_boys' => self::DELIVERY_BOY, 'delivery_boys#root' => array_merge(self::DELIVERY_BOY, self::read(self::ORDER)), 'delivery_boy_salary' => ['salary_list', 'salary_create', 'salary_update', 'salary_delete'],
            'fund_transfers' => ['fund_transfers_list', 'fund_transfers_create'], 'cash_collection' => ['cash_collection_list', 'cash_collection_create'],
            'customers' => self::CUSTOMER, 'customers#root' => array_merge(self::CUSTOMER, self::read(self::ORDER)), 'wishlists' => ['manage_wishlists'], 'stock_alerts' => ['manage_stock_alerts'], 'transactions' => ['transaction_list'],
            'wallet_transactions' => ['manage_customer_wallet'], 'user_product_requests' => ['product_request_list', 'product_request_update', 'product_request_delete'],
            'withdrawal_requests' => ['withdrawal_request_list', 'withdrawal_request_update', 'withdrawal_request_delete'],
            'return_requests' => ['return_request_list', 'return_request_update', 'return_request_delete'],
            'promo_code' => ['promo_code_list', 'promo_code_create', 'promo_code_update', 'promo_code_delete'],

            // Money and secrets: strict, reads included
            'payment_methods' => ['manage_payment_methods'], 'firebase' => ['manage_Notification_settings'],
            'plugins' => ['manage_plugins'], 'uber_settings' => ['manage_store_settings'], 'shiprocket' => 'ANY', 'ai_settings' => ['ai_settings'], 'ai_settings/status' => 'ANY', 'sms_settings' => ['sms_settings'], 'mail_settings' => ['manage_Notification_settings'], 'realtime_settings' => ['realtime_settings'],
            'deeplink_settings' => ['deeplink_settings'], 'popup' => ['popup_offer'], 'logs' => ['manage_system_updater', 'manage_store_settings'],
            'store_settings/purchase_code' => ['manage_system_registration', 'manage_store_settings'],
            'store_settings/purchase_code_updater' => ['manage_system_updater', 'manage_store_settings'],
            'store_settings@write' => ['manage_store_settings'], 'store_settings' => 'ANY',

            // Content and settings
            'notifications' => ['notification_list', 'send_notification', 'notification_delete'],
            'notification_templates' => ['manage_Notification_settings', 'notification_list'],
            'notification_settings' => ['manage_Notification_settings'],
            'email_templates' => ['email_templates', 'create_email_template', 'update_email_template', 'delete_email_template'],
            'emails' => ['manage_emails', 'send_email', 'delete_send_email'],
            'sms_templates' => ['sms_templates_list', 'sms_templates_update'], 'seo_settings' => ['seo_settings_list', 'seo_settings_create', 'seo_settings_update', 'seo_settings_delete'],
            'social_media' => ['manage_social_media_list', 'manage_social_media_create', 'manage_social_media_update', 'manage_social_media_delete'],
            'web_settings' => ['general_settings'], 'theme' => ['theme_settings'], 'chat' => ['chat_list'], 'chat_settings' => ['chat_settings'], 'rewards' => ['manage_rewards'], 'reels' => ['manage_reels'], 'about_us' => ['manage_about_us'], 'contact_us' => ['manage_contact_us'],
            'privacy_policy' => ['manage_privacy_policy'], 'privacy_policy_seller' => ['manage_privacy_policy_seller_app'],
            'privacy_policy_delivery_boy' => ['manage_privacy_policy_delivery_boy'],
            'additional_charges' => ['additional_charges_list', 'additional_charges_create', 'additional_charges_update', 'additional_charges_delete'],
            'delivery_settings' => ['delivery_settings', 'manage_time_slots', 'time_slot_create', 'time_slot_update', 'time_slot_delete'],
            'module_delivery_settings' => ['delivery_settings', 'seller_delivery_boys'],
            'blogs' => ['blog_list', 'blog_create', 'blog_update', 'blog_delete'], 'blog_categories' => ['blog_category_list', 'blog_category_create', 'blog_category_update', 'blog_category_delete'],
            'blog_tags' => ['blog_list', 'blog_create', 'blog_update'],
            'subscription_plans' => ['subscription_list', 'subscription_create', 'subscription_update', 'subscription_delete'],
            'subscription_faqs' => ['subscription_faq_list', 'subscription_faq_create', 'subscription_faq_update', 'subscription_faq_delete'],
            'faqs' => ['faq_list', 'faq_create', 'faq_update', 'faq_delete'],
            'languages' => ['language_list', 'language_create', 'language_update', 'language_delete'],
            'countries' => ['country_list', 'country_create', 'country_update', 'country_delete'] + [99 => 'ANY@read'],
            'cities' => ['city_list', 'city_create', 'city_update', 'city_delete'] + [99 => 'ANY@read'],
            'modules' => ['module_list', 'module_create', 'module_update', 'module_delete'],
            'home_layouts' => ['home_builder_list', 'home_builder_create', 'home_builder_update', 'home_builder_delete', 'home_builder_publish'],
            'home_layout_templates' => ['home_builder_list', 'home_builder_create', 'home_builder_update', 'home_builder_delete'],
            'page_layouts' => ['page_builder_list', 'page_builder_create', 'page_builder_update', 'page_builder_delete', 'page_builder_publish'],

            // Reports
            // One permission per report (report_<type>): the reports hold revenue, profit and customer data, so a role
            // gets only the ones ticked. An unknown /reports/<type> is denied.
            'reports' => [],
            'reports/sales' => ['report_sales'],
            'reports/orders' => ['report_orders'],
            'reports/payment' => ['report_payment'],
            'reports/products' => ['report_products'],
            'reports/category' => ['report_category'],
            'reports/inventory' => ['report_inventory'],
            'reports/customers' => ['report_customers'],
            'reports/delivery' => ['report_delivery'],
            'reports/returns' => ['report_returns'],
            'reports/promo' => ['report_promo'],
            'reports/tax' => ['report_tax'],
            'reports/tax_orders' => ['report_tax_orders'],
            'sales_reports' => ['sales_reports'], 'product_sales_reports' => ['product_sales_reports'],
            'commission_reports' => ['commission_reports'],

            // Admin accounts and roles: admin roles only, never a custom role
            'system_users' => 'SUPER', 'role' => 'SUPER',
        ];
    }

    public function handle(Request $request, Closure $next)
    {
        $user = auth('api')->user();
        if (!$user) {
            return $next($request); // auth:api answers unauthenticated requests
        }

        // Seller users first: their role_id reads as Seller (3), which bypasses below.
        if (method_exists($user, 'isSellerUser') && $user->isSellerUser()) {
            $path = ltrim(substr(rawurldecode($request->path()), strlen('api')), '/');
            if (\App\Support\SellerUserAccess::allows($user, $path, $request->method(), $request->filled('id'), $request)) {
                return $next($request);
            }
            \App\Support\AccessDenialLog::write();
            return response()->json(['status' => 0, 'message' => __('unauthorized_access_2')], 403);
        }

        $roleId = (int) ($user->role_id ?? 0);
        // Zone Super Admins: everything a Super Admin may, except the store-wide credentials pages (SMS gateway,
        // Firebase, mail relay test), which only the main Super Admin opens. mail_settings is each login's own order
        // e-mail choices (profile page), so it stays open.
        if ($roleId === Role::$roleSuperAdmin && \App\Support\AdminZones::isZoneAdmin($user)
            && explode('/', \App\Support\PanelPermissionMap::path($request))[0] !== 'mail_settings'
            && \App\Support\PanelPermissionMap::required($request) === ['__super__']) {
            \App\Support\AccessDenialLog::write();
            return response()->json(['status' => 0, 'message' => __('unauthorized_access_2')], 403);
        }
        if (in_array($roleId, [Role::$roleSuperAdmin, Role::$roleSeller, Role::$roleDeliveryBoy], true)) {
            return $next($request);
        }

        $held = $user->allPermissions ?? [];
        // Built-in Admin on an install that never got permission rows: keep full access (no lock-out on upgrade).
        if ($roleId === Role::$roleAdmin && empty($held)) {
            return $next($request);
        }

        $path = \App\Support\PanelPermissionMap::path($request);
        $segments = explode('/', $path);
        $first = $segments[0] ?? '';
        if (in_array($first, self::OPEN, true)) {
            return $next($request);
        }

        $isRead = in_array($request->method(), ['GET', 'HEAD'], true);
        $rule = $this->rule($segments, $isRead);

        if ($rule === 'SUPER') {
            $allowed = $roleId === Role::$roleAdmin;
        } elseif ($rule === 'ANY') {
            $allowed = !empty($held);
        } elseif (is_array($rule)) {
            $allowed = (bool) array_intersect($rule, $held);
            $lookupOnly = false;
            if (!$allowed && $isRead) {
                // Read-only entries: "name@read" = holding `name` lets the role read (not change) this module;
                // "ANY@read" = look-ups other screens need (categories, cities ...), any permission is enough.
                foreach ($rule as $entry) {
                    if (!is_string($entry) || !str_ends_with($entry, '@read')) {
                        continue;
                    }
                    $name = substr($entry, 0, -5);
                    if (($name === 'ANY' && !empty($held)) || in_array($name, $held, true)) {
                        $allowed = true;
                        // Admitted only through a widening on a plain list: the caller gets a drop-down, not the records.
                        $lookupOnly = $name !== 'ANY' && (
                            (!isset($segments[1]) && in_array($first, ['sellers', 'delivery_boys', 'customers'], true))
                            || ($first === 'products' && ($segments[1] ?? '') === 'active')
                            || ($first === 'sellers' && ($segments[1] ?? '') === 'edit')
                        );
                        break;
                    }
                }
            }
        } else {
            $allowed = false; // not listed: deny by default
        }

        if (!$allowed) {
            return CommonHelper::responseError('unauthorized_access_2');
        }
        $response = $next($request);
        return !empty($lookupOnly) ? $this->trimToLookup($response) : $response;
    }

    /**
     * A role that may only fill a drop-down (an order or product permission, not the seller / rider / customer one) keeps
     * id and name of each row; contact details, wallet balances, addresses and documents are dropped.
     */
    private function trimToLookup($response)
    {
        if (!($response instanceof \Illuminate\Http\JsonResponse)) {
            return $response;
        }
        $payload = $response->getData(true);
        if (!is_array($payload) || !isset($payload['data']) || !is_array($payload['data'])) {
            return $response;
        }
        $keep = array_flip(['id', 'name', 'store_name', 'username', 'title', 'status', 'translations', 'slug', 'image', 'require_products_approval']);
        $rows = $payload['data'];
        // A list of records, or an object holding one list (data.sellers / data.customers ...).
        $trim = function (array $list) use ($keep) {
            return array_map(fn ($row) => is_array($row) ? array_intersect_key($row, $keep) : $row, $list);
        };
        if (array_is_list($rows)) {
            $payload['data'] = $trim($rows);
        } elseif (isset($rows['id']) && !is_array($rows['id'])) {
            $payload['data'] = array_intersect_key($rows, $keep); // one record (sellers/edit/{id})
        } else {
            foreach ($rows as $k => $v) {
                if (is_array($v) && array_is_list($v) && ($v === [] || is_array($v[0]))) {
                    $payload['data'][$k] = $trim($v);
                }
            }
        }
        $response->setData($payload);
        return $response;
    }

    /** The map entry for this path: "a/b@write" > "a/b" > "a@write" > "a". */
    private function rule(array $segments, bool $isRead)
    {
        $map = $this->map();
        $keys = [];
        if (isset($segments[1])) {
            $keys[] = $segments[0] . '/' . $segments[1];
        } else {
            $keys[] = $segments[0] . '#root'; // the plain list of a module
        }
        $keys[] = $segments[0];
        foreach ($keys as $key) {
            if (!$isRead && array_key_exists($key . '@write', $map)) {
                return $map[$key . '@write'];
            }
            if (array_key_exists($key, $map)) {
                return $map[$key];
            }
        }
        return null;
    }
}
