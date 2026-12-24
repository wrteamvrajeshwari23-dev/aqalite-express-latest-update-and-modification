<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Server-side permission check for the admin panel API. Until now only the panel menu hid pages; any logged-in
 * admin-type role (a custom role) could call every admin endpoint directly.
 *
 * Writes (POST / PUT / DELETE) are checked against the permission names seeded by PermissionSeeder. The action comes
 * from the request: "delete" in the path = delete, "save" / "add" / "clone" / "upload" = create, but a save that
 * carries an id is an update (so a create-only role cannot edit an existing record), anything else = update.
 * Paths not listed here are not restricted by this check (shared helper endpoints such as media pickers, maps and
 * notification reads). Super Admin (role_id 1) always passes.
 *
 * Value forms: ['create' => 'x', 'update' => 'y', 'delete' => 'z'] (any key may be an array = any one of them),
 * 'name' = that permission for every write, 'super' = Super Admin only.
 */
class PanelPermissionMap
{
    private const MAP = [
        'orders' => ['update' => ['order_update', 'self_pickup_order_update'], 'delete' => ['order_delete', 'self_pickup_order_delete']],
        'categories' => ['create' => 'category_create', 'update' => 'category_update', 'delete' => 'category_delete', 'updateorder' => 'manage_categories_order'],
        'sellers' => ['create' => 'seller_create', 'update' => 'seller_update', 'delete' => 'seller_delete'],
        'custom_fields' => ['create' => 'custom_field_create', 'update' => 'custom_field_update', 'delete' => 'custom_field_delete'],
        'promo_code' => ['create' => 'promo_code_create', 'update' => 'promo_code_update', 'delete' => 'promo_code_delete'],
        'rewards' => 'manage_rewards',
        'reels' => 'manage_reels',
        'delivery_boys' => ['create' => 'delivery_boy_create', 'update' => 'delivery_boy_update', 'delete' => 'delivery_boy_delete'],
        'delivery_boy_salary' => ['create' => 'salary_create', 'update' => 'salary_update', 'delete' => 'salary_delete'],
        'fund_transfers' => 'fund_transfers_create',
        'cash_collection' => 'cash_collection_create',
        'return_requests' => ['update' => 'return_request_update', 'create' => 'return_request_update', 'delete' => 'return_request_delete'],
        'withdrawal_requests' => ['update' => 'withdrawal_request_update', 'create' => 'withdrawal_request_update', 'delete' => 'withdrawal_request_delete'],
        'notifications' => ['create' => 'send_notification', 'update' => 'send_notification', 'delete' => 'notification_delete'],
        'emails' => ['create' => 'send_email', 'update' => 'send_email', 'delete' => 'delete_send_email'],
        'email_templates' => ['create' => 'create_email_template', 'update' => 'update_email_template', 'delete' => 'delete_email_template'],
        'sms_templates' => 'sms_templates_update',
        'sms_settings' => 'super',
        'notification_templates' => 'manage_Notification_settings',
        'delivery_settings' => 'delivery_settings',
        'module_delivery_settings' => 'delivery_settings',
        'payment_methods' => 'manage_payment_methods',
        'store_settings' => 'manage_store_settings',
        'mail_settings' => 'super',
        'firebase' => 'super',
        'additional_charges' => ['create' => 'additional_charges_create', 'update' => 'additional_charges_update', 'delete' => 'additional_charges_delete'],
        'theme' => 'theme_settings',
        'seo_settings' => ['create' => 'seo_settings_create', 'update' => 'seo_settings_update', 'delete' => 'seo_settings_delete'],
        'deeplink_settings' => 'deeplink_settings',
        'realtime_settings' => 'realtime_settings',
        'popup' => 'popup_offer',
        'web_settings' => 'general_settings',
        'social_media' => ['create' => 'manage_social_media_create', 'update' => 'manage_social_media_update', 'delete' => 'manage_social_media_delete'],
        'contact_us' => 'manage_contact_us',
        'about_us' => 'manage_about_us',
        'privacy_policy' => 'manage_privacy_policy',
        'privacy_policy_delivery_boy' => 'manage_privacy_policy_delivery_boy',
        'privacy_policy_seller' => 'manage_privacy_policy_seller_app',
        'blog_categories' => ['create' => 'blog_category_create', 'update' => 'blog_category_update', 'delete' => 'blog_category_delete'],
        'blogs' => ['create' => 'blog_create', 'update' => 'blog_update', 'delete' => 'blog_delete'],
        'subscription_plans' => ['create' => 'subscription_create', 'update' => 'subscription_update', 'delete' => 'subscription_delete'],
        'subscription_faqs' => ['create' => 'subscription_faq_create', 'update' => 'subscription_faq_update', 'delete' => 'subscription_faq_delete'],
        'languages' => ['create' => 'language_create', 'update' => 'language_update', 'delete' => 'language_delete'],
        'countries' => ['create' => 'country_create', 'update' => 'country_update', 'delete' => 'country_delete'],
        'cities' => ['create' => 'city_create', 'update' => 'city_update', 'delete' => 'city_delete'],
        'faqs' => ['create' => 'faq_create', 'update' => 'faq_update', 'delete' => 'faq_delete'],
        'modules' => ['create' => 'module_create', 'update' => 'module_update', 'delete' => 'module_delete'],
        'customers' => 'customer_update',
        'wallet_transactions' => 'manage_customer_wallet',
        'user_product_requests' => ['update' => 'product_request_update', 'delete' => 'product_request_delete'],
        'seller_wallet_transactions' => 'seller_wallet_transactions',
        'set_seller_wallet_transaction' => 'seller_wallet_transactions', // credits every seller
        'home_layouts' => ['create' => 'home_builder_create', 'update' => 'home_builder_update', 'delete' => 'home_builder_delete', 'publish' => 'home_builder_publish'],
        'page_layouts' => ['create' => 'page_builder_create', 'update' => 'page_builder_update', 'delete' => 'page_builder_delete', 'publish' => 'page_builder_publish'],
        'home_layout_templates' => 'home_builder_update',
        'media' => 'manage_media',
    ];

    /** products/* sub-resources that have their own permission. */
    private const PRODUCT_SUB = [
        'addons' => 'addons', 'attributes' => 'attributes', 'brands' => 'brands', 'taxes' => 'taxes',
        'bulk_upload' => 'manage_product_bulk_upload', 'bulk_update' => 'manage_product_bulk_upload',
        'updateorder' => 'manage_product_order',
        'videos' => ['product_update', 'product_create'],
    ];

    /** Tails (after the first segment) of POST routes that only read: previews and downloads. */
    private const READ_ONLY_POST_TAILS = [
        'invoice_settings/preview', 'update_preview', 'invoice_download', 'delivery_receipt_download',
        'bulk_invoices', 'bulk_delivery_receipts', 'orders/bulk_invoices', 'orders/bulk_delivery_receipts',
    ];

    /** Permission names (any one is enough) a write request needs, or null when this path is not restricted. */
    public static function required(Request $request): ?array
    {
        if (!in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            // Reads stay open except the two that return credentials.
            $segs = self::segments($request);
            return in_array($segs[0] ?? '', ['mail_settings', 'firebase'], true) && ($segs[1] ?? '') === '' ? ['__super__'] : null;
        }

        $segs = self::segments($request);
        $first = $segs[0] ?? '';
        $tail = strtolower(implode('/', array_slice($segs, 1)));

        // POSTs that only read (previews, invoice / receipt downloads) are not writes. Exact route tails only: matching the
        // words anywhere in the path also exempted real writes (sellers/invoice_settings/update and /reset,
        // store_settings/invoice_settings/save), which then needed no permission of their own.
        if (in_array($tail, self::READ_ONLY_POST_TAILS, true)) {
            return null;
        }

        // The mail relay test posts under store_settings but carries the same risk as the SMTP save.
        if ($first === 'store_settings' && ($segs[1] ?? '') === 'test_mail') {
            return ['__super__'];
        }

        if ($first === 'bulk') {
            return match ($segs[1] ?? '') {
                'orders' => ['order_update', 'self_pickup_order_update'],
                'sellers' => ['seller_update'],
                'products' => ['product_update'],
                default => null,
            };
        }

        if ($first === 'products') {
            $sub = strtolower($segs[1] ?? '');
            if (isset(self::PRODUCT_SUB[$sub])) {
                return (array) self::PRODUCT_SUB[$sub];
            }
            return self::pick(['create' => 'product_create', 'update' => 'product_update', 'delete' => 'product_delete'], $tail, $request);
        }

        if (!isset(self::MAP[$first])) {
            return null;
        }
        $rule = self::MAP[$first];
        if ($rule === 'super') {
            return ['__super__'];
        }
        if (is_string($rule)) {
            return [$rule];
        }

        // Home / page layouts: publishing needs its own permission.
        if (isset($rule['publish']) && preg_match('/publish|schedule|set_default|toggle_active/', $tail)) {
            return [$rule['publish']];
        }
        if (isset($rule['updateorder']) && str_contains($tail, 'updateorder')) {
            return (array) $rule['updateorder'];
        }

        return self::pick($rule, $tail, $request);
    }

    public static function allows($user, Request $request): bool
    {
        $needed = self::required($request);
        if ($needed === null) {
            return true;
        }
        if ((int) ($user->role_id ?? 0) === 1) {
            return true;
        }
        if ($needed === ['__super__']) {
            return false;
        }
        return (bool) array_intersect($needed, (array) $user->allPermissions);
    }

    private static function pick(array $rule, string $tail, Request $request): ?array
    {
        // "Write with AI" drafts (ai_write, ai_suggest) save nothing: whoever may add or edit in the module may ask.
        if (preg_match('/(^|\/)ai_/', $tail)) {
            $perms = array_merge((array) ($rule['create'] ?? []), (array) ($rule['update'] ?? []));
            return $perms ?: null;
        }
        // The verb of a route starts a path segment ("delete", "delete/5", "bulk/delete_items"); matching it anywhere in the
        // tail read "undelete_note" or "update/deleted_at" as a delete and a path built from the word as an update.
        if (preg_match('/(^|\/)(delete|remove|destroy|multiple_delete)/', $tail)) {
            $action = 'delete';
        } elseif (preg_match('/(^|\/)(save|add|clone|upload|editor_upload)/', $tail)) {
            // A save that carries an id edits an existing record: it needs the update permission, not create.
            $action = $request->filled('id') ? 'update' : 'create';
        } else {
            $action = 'update';
        }
        $perm = $rule[$action] ?? $rule['update'] ?? $rule['create'] ?? null;
        return $perm === null ? null : (array) $perm;
    }

    /**
     * The request path the way the router reads it: percent-decoded once, without the leading "api/". Every panel
     * layer (access, permission, write map, write guard) must judge this one string. The map used to read the raw path,
     * so "/api/%62log%73/%64elete/1" missed its rule and "blogs/%64elete" counted as an update.
     */
    public static function path(Request $request): string
    {
        return trim(substr(ltrim(rawurldecode($request->path()), '/'), 3), '/'); // drop "api"
    }

    private static function segments(Request $request): array
    {
        $path = self::path($request);
        return $path === '' ? [] : explode('/', $path);
    }
}
