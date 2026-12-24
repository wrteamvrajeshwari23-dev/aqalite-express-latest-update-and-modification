<?php

namespace App\Support;

use App\Models\Seller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Seller users (migration step 30): logins a seller creates for its own people, each with one of the seller's own
 * Seller roles (roles.seller_id). A seller user signs in on the normal seller login and works in the seller panel / seller
 * app as its seller (see App\Models\Admin), limited to what its role's permissions cover:
 *
 *  - EnsurePanelAccess: the seller path rules, minus OWNER_ONLY, and refused while blockReason().
 *  - EnforcePanelPermissions: allows() below: the path must be in rules() and the role must hold a listed permission.
 *    Unlisted paths are refused (deny by default).
 *
 * MATRIX is the role editor (seller menu item x View / Add / Edit / Delete) and the source of what may be granted: only
 * permissions the Seller role (id 3) holds. The seller_* permissions were added for that by step 30 (NEW_PERMISSIONS).
 */
class SellerUserAccess
{
    /** Permission category of the permissions step 30 added for the seller menu (hidden from the admin role editor). */
    public const CATEGORY = 'seller_panel';

    /** Permissions step 30 adds (category seller_panel) and grants to the Seller role. */
    public const NEW_PERMISSIONS = [
        'seller_cart_list', 'seller_cart_delete',
        'seller_delivery_request_list', 'seller_delivery_request_update',
        'seller_delivery_boy_list', 'seller_delivery_boy_create', 'seller_delivery_boy_update', 'seller_delivery_boy_delete',
        'seller_delivery_salary_list', 'seller_delivery_salary_create', 'seller_delivery_salary_update', 'seller_delivery_salary_delete',
        'seller_media_upload', 'seller_media_delete', 'seller_product_bulk_update', 'seller_stock_update',
        'seller_tax_create', 'seller_tax_update', 'seller_tax_delete',
        'seller_brand_create', 'seller_brand_update', 'seller_brand_delete',
        'seller_addon_create', 'seller_addon_update', 'seller_addon_delete',
        'seller_attribute_create', 'seller_attribute_update', 'seller_attribute_delete',
        'seller_custom_field_list',
        'seller_pos_view', 'seller_pos_sell', 'seller_pos_order_update',
        'seller_pos_register_list', 'seller_pos_register_open', 'seller_pos_report',
        'seller_withdrawal_list', 'seller_withdrawal_create', 'seller_wallet_list',
        'seller_settings_view', 'seller_settings_update',
    ];

    /**
     * The role editor, in seller menu order: group => [label_key, label, items]; item => [key, label_key, label,
     * operations (view / add / edit / delete => permission name)].
     */
    public const MATRIX = [
        ['dashboard', 'dashboard', 'Dashboard', [
            ['dashboard', 'dashboard', 'Dashboard', ['view' => 'manage_dashboard']],
        ]],
        ['orders', 'orders', 'Orders', [
            ['orders', 'orders', 'Orders', ['view' => 'order_list', 'edit' => 'order_update', 'delete' => 'order_delete']],
            ['self_pickup_orders', 'self_pickup_orders', 'Self pickup orders', ['view' => 'self_pickup_order_list', 'edit' => 'self_pickup_order_update']],
            ['abandoned_carts', 'abandoned_carts', 'Abandoned carts', ['view' => 'seller_cart_list', 'delete' => 'seller_cart_delete']],
            ['return_requests', 'return_requests', 'Return requests', ['view' => 'return_request_list', 'edit' => 'return_request_update', 'delete' => 'return_request_delete']],
        ]],
        ['delivery', 'seller_role_group_delivery_boys', 'Delivery boys', [
            ['delivery_boy_requests', 'dlivery_boy_requests', 'Delivery Boy Requests', ['view' => 'seller_delivery_request_list', 'edit' => 'seller_delivery_request_update']],
            ['my_delivery_boys', 'my_delivery_boys', 'My Delivery Boys', ['view' => 'seller_delivery_boy_list', 'add' => 'seller_delivery_boy_create', 'edit' => 'seller_delivery_boy_update', 'delete' => 'seller_delivery_boy_delete']],
            ['delivery_boy_salary', 'delivery_boy_salary', 'Delivery Boy Salary', ['view' => 'seller_delivery_salary_list', 'add' => 'seller_delivery_salary_create', 'edit' => 'seller_delivery_salary_update', 'delete' => 'seller_delivery_salary_delete']],
        ]],
        ['catalogue', 'seller_role_group_catalogue', 'Catalogue', [
            ['categories', 'categories', 'Categories', ['view' => 'category_list']],
            ['products', 'products', 'Products', ['view' => 'product_list', 'add' => 'product_create', 'edit' => 'product_update', 'delete' => 'product_delete']],
            ['media', 'media', 'Media', ['view' => 'manage_media', 'add' => 'seller_media_upload', 'delete' => 'seller_media_delete']],
            ['bulk_upload', 'bulk_upload', 'Bulk upload', ['add' => 'manage_product_bulk_upload']],
            ['bulk_update', 'bulk_update', 'Bulk update', ['edit' => 'seller_product_bulk_update']],
            ['taxes', 'taxes', 'Taxes', ['view' => 'taxes', 'add' => 'seller_tax_create', 'edit' => 'seller_tax_update', 'delete' => 'seller_tax_delete']],
            ['brands', 'brands', 'Brands', ['view' => 'brands', 'add' => 'seller_brand_create', 'edit' => 'seller_brand_update', 'delete' => 'seller_brand_delete']],
            ['addons', 'addons', 'Addons', ['view' => 'addons', 'add' => 'seller_addon_create', 'edit' => 'seller_addon_update', 'delete' => 'seller_addon_delete']],
            ['attributes', 'attributes', 'Attributes', ['view' => 'attributes', 'add' => 'seller_attribute_create', 'edit' => 'seller_attribute_update', 'delete' => 'seller_attribute_delete']],
            ['custom_fields', 'custom_fields', 'Custom fields', ['view' => 'seller_custom_field_list']],
            ['stock_management', 'stock_management', 'Stock management', ['view' => 'stock_management', 'edit' => 'seller_stock_update']],
            ['product_ratings', 'product_ratings', 'Product ratings', ['view' => 'product_ratings']],
        ]],
        ['pos', 'point_of_sale', 'Point of Sale', [
            ['point_of_sale', 'point_of_sale', 'Point of Sale', ['view' => 'seller_pos_view', 'add' => 'seller_pos_sell', 'edit' => 'seller_pos_order_update']],
            ['cash_registers', 'cash_registers', 'Cash registers', ['view' => 'seller_pos_register_list', 'add' => 'seller_pos_register_open']],
            ['pos_reports', 'pos_reports', 'POS reports', ['view' => 'seller_pos_report']],
        ]],
        ['finance', 'seller_role_group_finance', 'Finance', [
            ['withdrawal_requests', 'withdrawal_requests', 'Withdrawal requests', ['view' => 'seller_withdrawal_list', 'add' => 'seller_withdrawal_create']],
            ['wallet_transactions', 'wallet_transactions', 'Wallet transactions', ['view' => 'seller_wallet_list']],
        ]],
        ['reports', 'reports', 'Reports', [
            ['reports', 'reports', 'Reports', ['view' => 'sales_reports']],
            ['product_sales_report', 'product_sales_report', 'Product sales report', ['view' => 'product_sales_reports']],
        ]],
        ['chat', 'chat', 'Chat', [
            ['chat', 'chat', 'Chat', ['view' => 'seller_chat']],
        ]],
        ['store_pages', 'store_pages', 'Store pages', [
            ['store_pages', 'store_pages', 'Store pages', ['view' => 'seller_page_builder_list', 'add' => 'seller_page_builder_create', 'edit' => 'seller_page_builder_update', 'delete' => 'seller_page_builder_delete']],
        ]],
        ['settings', 'settings', 'Settings', [
            ['settings', 'invoice_settings', 'Invoice & Receipt Settings', ['view' => 'seller_settings_view', 'edit' => 'seller_settings_update']],
        ]],
    ];

    /** Seller-only paths (never seller users, whatever the role). Without "api/". "@write" = not GET / HEAD. */
    public const OWNER_ONLY = [
        'seller/roles', 'seller/users', 'seller/pos/reports/users', 'seller/pos/settings@write',
        'seller/details', 'seller/registration_details', 'seller/update_seller_status',
        'seller/delete_seller_account', 'seller/delete_seller_account_preview', 'seller/mail_settings', 'sellers',
    ];

    private const POS_ANY = ['seller_pos_view', 'seller_pos_sell', 'seller_pos_order_update'];
    private const ORDER_ANY = ['order_list', 'order_update', 'order_delete'];
    private const PICKUP_ANY = ['self_pickup_order_list', 'self_pickup_order_update'];

    /**
     * "save" routes that update the record named by `id` (else they create): only here does a save with an id count as
     * Edit. Every other save / add creates whatever it is sent, so it is always Add.
     */
    private const SAVE_UPDATES_BY_ID = [
        'products/taxes/save', 'seller/taxes/save', 'seller/delivery_fleet/salary/save', 'seller/reels/save',
    ];
    private const PRODUCT_READ = ['product_list', 'product_create', 'product_update', 'product_delete', 'stock_management',
        'seller_stock_update', 'manage_product_bulk_upload', 'seller_product_bulk_update', 'product_ratings', 'manage_media'];

    /** CRUD rule: GET = view, path with "delete" = delete, save / add / upload = add (see SAVE_UPDATES_BY_ID), else edit. */
    private static function crud($view, $add, $edit, $delete): array
    {
        return ['view' => $view, 'add' => $add, 'edit' => $edit, 'delete' => $delete];
    }

    /** path prefix => rule (permission list, 'ANY', 'OWNER', or a crud() array). The longest matching prefix wins. */
    private static function rules(): array
    {
        $productCrud = self::crud(self::PRODUCT_READ, ['product_create'], ['product_update'], ['product_delete']);
        $lookup = fn (array $own, string $p) => self::crud(array_merge($own, self::PRODUCT_READ), ['seller_' . $p . '_create'], ['seller_' . $p . '_update'], ['seller_' . $p . '_delete']);
        return [
            // Dashboard
            'seller/dashboard' => ['manage_dashboard'],
            'seller/chat' => ['seller_chat'],
            // Store pages: publish / clone / toggle / set_default count as edit, upload as add (crud rule)
            'seller/page_builder' => self::crud(['seller_page_builder_list', 'seller_page_builder_create', 'seller_page_builder_update', 'seller_page_builder_delete'],
                ['seller_page_builder_create', 'seller_page_builder_update'], ['seller_page_builder_update'], ['seller_page_builder_delete']),
            'seller/orders/weekly_sales' => ['manage_dashboard'],
            'seller/products/product_info' => ['manage_dashboard'],
            'seller/categories/product_count' => ['manage_dashboard'],

            // Point of Sale
            'seller/pos' => self::crud(array_merge(self::POS_ANY, ['seller_pos_register_open']), ['seller_pos_sell'], ['seller_pos_order_update'], 'OWNER'),
            'seller/pos/users' => self::crud(self::POS_ANY, ['seller_pos_sell'], ['seller_pos_sell'], 'OWNER'),
            'seller/pos/register_user' => ['seller_pos_sell'],
            'seller/pos/place_order' => ['seller_pos_sell'],
            'seller/pos/update_order' => ['seller_pos_order_update'],
            'seller/pos/returns' => self::crud(self::POS_ANY, ['seller_pos_sell'], ['seller_pos_sell'], 'OWNER'),
            'seller/pos/register' => self::crud(array_merge(self::POS_ANY, ['seller_pos_register_open', 'seller_pos_register_list']), ['seller_pos_register_open'], ['seller_pos_register_open'], 'OWNER'),
            'seller/pos/registers' => ['seller_pos_register_list', 'seller_pos_register_open'],
            'seller/pos/settings' => 'ANY',
            'pos/invoice_link' => self::POS_ANY,
            'seller/pos_reports' => ['seller_pos_report'],
            // Bills (policy): a seller user may open (orders/{id}) and return any bill of its store, but edit only its own
            // (checked in the POS controllers); the bill lists stay own-only. Printing a bill is a POS action, so it
            // needs a POS right, not report rights (it used to fall under 'seller/seller/reports' below).
            'seller/seller/reports/thermal-print' => self::POS_ANY,

            // Orders
            'seller/orders' => self::crud(self::ORDER_ANY, ['order_update'], ['order_update'], ['order_delete']),
            'seller/order_by_id' => self::ORDER_ANY,
            'seller/order_groups' => self::ORDER_ANY,
            'seller/order_statuses' => 'ANY',
            'seller/self_pickup_order_statuses' => 'ANY',
            'order_statuses' => 'ANY',
            'seller/update_status' => ['order_update'],
            'seller/assign_delivery_boy' => ['order_update'],
            'seller/delivery_boys' => self::ORDER_ANY,
            // Shared order routes: reading any order screen is open to both order lists; every write is the normal
            // orders' (order_update) except the self-pickup status route; the two downloads are reads.
            'orders' => self::crud(array_merge(self::ORDER_ANY, self::PICKUP_ANY), ['order_update'], ['order_update'], ['order_delete']),
            'orders/self_pickup' => self::PICKUP_ANY,
            'orders/update_self_pickup_status' => ['self_pickup_order_update'],
            // Item routes both order screens use: the permission of the order's own type (see allows()).
            'orders/update_items_status' => 'ORDER_ITEMS',
            'orders/cancel_order_item' => 'ORDER_ITEMS',
            'seller/cancel_order_item' => 'ORDER_ITEMS',
            'orders/invoice_download' => array_merge(self::ORDER_ANY, self::PICKUP_ANY),
            'orders/delivery_receipt_download' => array_merge(self::ORDER_ANY, self::PICKUP_ANY),
            // One PDF of several orders (bulk bar): a read, like the single downloads.
            'seller/orders/bulk_invoices' => self::ORDER_ANY,
            'seller/orders/bulk_delivery_receipts' => self::ORDER_ANY,
            'seller/self_pickup_orders' => self::PICKUP_ANY,
            'seller/update_self_pickup_status' => ['self_pickup_order_update'],
            'seller/carts' => self::crud(['seller_cart_list', 'seller_cart_delete'], 'OWNER', 'OWNER', ['seller_cart_delete']),
            'seller/carts/reminder_channels' => ['seller_cart_list', 'seller_cart_delete'],
            'seller/carts/remind' => ['seller_cart_list'],
            // Stock alerts on own products: view with stock management, send with stock update
            'seller/stock_alerts' => ['stock_management', 'seller_stock_update'],
            'seller/reels' => $productCrud,
            'seller/stock_alerts/send_now' => ['seller_stock_update'],
            'seller/return_requests' => ['return_request_list', 'return_request_update', 'return_request_delete'],
            'seller/return_request_by_id' => ['return_request_list', 'return_request_update', 'return_request_delete'],
            'seller/return_request_status_update' => ['return_request_update'],
            'seller/return_requests_delete' => ['return_request_delete'],

            // Delivery boys of the seller
            'seller/delivery_fleet' => self::crud(['seller_delivery_boy_list', 'seller_delivery_boy_create', 'seller_delivery_boy_update', 'seller_delivery_boy_delete'],
                ['seller_delivery_boy_create'], ['seller_delivery_boy_update'], ['seller_delivery_boy_delete']),
            'seller/delivery_fleet/requests' => ['seller_delivery_request_list', 'seller_delivery_request_update'],
            'seller/delivery_fleet/respond-request' => ['seller_delivery_request_update'],
            'seller/delivery_fleet/salary' => self::crud(['seller_delivery_salary_list', 'seller_delivery_salary_create', 'seller_delivery_salary_update', 'seller_delivery_salary_delete'],
                ['seller_delivery_salary_create'], ['seller_delivery_salary_update'], ['seller_delivery_salary_delete']),
            'seller/delivery_fleet/cities' => ['seller_delivery_boy_list', 'seller_delivery_boy_create', 'seller_delivery_boy_update', 'seller_delivery_request_list'],

            // Catalogue
            'seller/products' => $productCrud,
            'products' => $productCrud,
            'seller/get_products' => self::PRODUCT_READ,
            'products/change' => ['product_update'],
            'products/videos' => ['product_list', 'product_create', 'product_update'],
            'seller/products/videos' => ['product_list', 'product_create', 'product_update'],
            'seller/products/bulk_upload' => ['manage_product_bulk_upload'],
            'products/bulk_upload' => ['manage_product_bulk_upload'],
            'seller/products/bulk_update' => ['seller_product_bulk_update'],
            'products/bulk_update' => ['seller_product_bulk_update'],
            'seller/products/update_variant_stock' => ['seller_stock_update'],
            'seller/stock' => ['seller_stock_update', 'product_update'],
            'products/update_variant_stock' => ['seller_stock_update'],
            'products/ratings' => ['product_ratings', 'product_list'],
            'products/ratings_list' => ['product_ratings', 'product_list'],
            'seller/products/ratings_list' => ['product_ratings', 'product_list'],
            'seller/brands' => $lookup(['brands'], 'brand'),
            'products/brands' => $lookup(['brands'], 'brand'),
            'seller/products/brands' => $lookup(['brands'], 'brand'),
            'seller/taxes' => $lookup(['taxes'], 'tax'),
            'products/taxes' => $lookup(['taxes'], 'tax'),
            'seller/products/taxes' => $lookup(['taxes'], 'tax'),
            'seller/addons' => $lookup(['addons'], 'addon'),
            'products/addons' => $lookup(['addons'], 'addon'),
            'products/attributes' => $lookup(['attributes'], 'attribute'),
            'media' => self::crud(['manage_media', 'seller_media_upload', 'seller_media_delete', 'product_create', 'product_update'],
                ['seller_media_upload', 'product_create', 'product_update'], ['seller_media_upload', 'product_create', 'product_update'], ['seller_media_delete']),
            'custom_fields' => self::crud('ANY', 'OWNER', 'OWNER', 'OWNER'),
            'seller/google_gemini' => ['product_create', 'product_update'],
            'seller/products/ai_write' => ['product_create', 'product_update'],
            'ai_settings/status' => 'ANY',
            'google_gemini' => ['product_create', 'product_update'],
            'categories' => self::crud('ANY', 'OWNER', 'OWNER', 'OWNER'),
            'seller/categories' => 'ANY',
            'seller/seller_categories' => 'ANY',
            'seller/seller_categories_list' => 'ANY',
            'seller/main_categories' => 'ANY',

            // Finance
            'seller/seller_wallet_transactions' => ['seller_wallet_list'],
            'seller/withdrawal_requests/get' => ['seller_withdrawal_list', 'seller_withdrawal_create'],
            'seller/withdrawal_requests/get_balance' => ['seller_withdrawal_list', 'seller_withdrawal_create', 'seller_wallet_list'],
            'seller/withdrawal_requests/add' => ['seller_withdrawal_create'],
            'withdrawal_requests/get' => ['seller_withdrawal_list', 'seller_withdrawal_create'],

            // Reports
            'seller/reports' => ['sales_reports'],
            'seller/sales_reports' => ['sales_reports'],
            'seller/product_sales_reports' => ['product_sales_reports'],
            'seller/seller/reports' => ['sales_reports', 'product_sales_reports', 'seller_pos_report'],
            'seller/commission_rates' => ['sales_reports', 'product_sales_reports'],

            // Settings (invoice & receipt): reading also feeds printing (orders, POS)
            'seller/invoice_settings' => self::crud('ANY', ['seller_settings_update'], ['seller_settings_update'], ['seller_settings_update']),
            'seller/invoice_settings/preview' => ['seller_settings_view', 'seller_settings_update'],
            'seller/seller/thermal-settings' => self::crud('ANY', ['seller_settings_update'], ['seller_settings_update'], ['seller_settings_update']),
            'seller/settings' => 'ANY',
            // Shiprocket: status for menus / order page; the seller's account and pickup address (settings)
            'shiprocket/status' => 'ANY',
            'seller/shiprocket' => self::crud(['seller_settings_view', 'seller_settings_update'], ['seller_settings_update'], ['seller_settings_update'], ['seller_settings_update']),

            // Look-ups and the signed-in login's own things
            'seller/get_seller_status' => 'ANY',
            'seller/add_fcm_token' => 'ANY',
            'seller/update_fcm_token' => 'ANY',
            'seller/logout' => 'ANY',
            'seller/change_password' => 'ANY',
            'seller/city' => 'ANY',
            'seller/countries' => 'ANY',
            'countries' => self::crud('ANY', 'OWNER', 'OWNER', 'OWNER'),
            'cities' => self::crud('ANY', 'OWNER', 'OWNER', 'OWNER'),
            'store_settings' => self::crud('ANY', 'OWNER', 'OWNER', 'OWNER'),
            'modules' => self::crud('ANY', 'OWNER', 'OWNER', 'OWNER'),
            'logout' => 'ANY', 'map' => 'ANY', 'notification_read' => 'ANY', 'get_top_notifications' => 'ANY',
            'panel_notification' => 'ANY', 'active_languages' => 'ANY', 'system_languages' => 'ANY', 'supported_language' => 'ANY',
            'change_language' => 'ANY', 'clear_language_session' => 'ANY', 'admin_settings' => 'ANY',
        ];
    }

    /** True once step 30 added roles.seller_id / admins.seller_id (cached per request). */
    public static function ready(): bool
    {
        static $ready = null;
        if ($ready === null) {
            try {
                $ready = Schema::hasColumn('roles', 'seller_id') && Schema::hasColumn('admins', 'seller_id');
            } catch (\Throwable $e) {
                $ready = false;
            }
        }
        return $ready;
    }

    /** Lower-case path without "api/" and the slashes around it. */
    public static function normalize(string $path): string
    {
        $path = strtolower(trim($path, '/'));
        return str_starts_with($path, 'api/') ? substr($path, 4) : $path;
    }

    private static function matches(string $path, string $prefix): bool
    {
        return $path === $prefix || str_starts_with($path, $prefix . '/');
    }

    private static function isRead(string $method): bool
    {
        return in_array(strtoupper($method), ['GET', 'HEAD'], true);
    }

    /** True when only the seller itself may call this path (never a seller user). */
    public static function ownerOnly(string $path, string $method): bool
    {
        $path = self::normalize($path);
        foreach (self::OWNER_ONLY as $entry) {
            if (str_ends_with($entry, '@write')) {
                if (!self::isRead($method) && self::matches($path, substr($entry, 0, -6))) {
                    return true;
                }
            } elseif (self::matches($path, $entry)) {
                return true;
            }
        }
        return false;
    }

    /** view / add / edit / delete for a request (a save that carries an id edits; DELETE method deletes). */
    public static function operation(string $path, string $method, $hasId = false): string
    {
        if (self::isRead($method)) {
            return 'view';
        }
        $last = basename(self::normalize($path));
        if (strtoupper($method) === 'DELETE' || str_contains($last, 'delete')) {
            return 'delete';
        }
        if (preg_match('/^(save|add|upload|editor_upload|bulk_upload|register_user|place_order|open)$/', $last)) {
            return $hasId && in_array(self::normalize($path), self::SAVE_UPDATES_BY_ID, true) ? 'edit' : 'add';
        }
        return 'edit';
    }

    /** The rule for a request: a permission list, 'ANY', 'OWNER', 'ORDER_ITEMS', or null (not listed = refused). */
    public static function rule(string $path, string $method, $hasId = false)
    {
        $path = self::normalize($path);
        $best = null;
        $bestLen = -1;
        foreach (self::rules() as $prefix => $rule) {
            if (self::matches($path, $prefix) && strlen($prefix) > $bestLen) {
                $best = $rule;
                $bestLen = strlen($prefix);
            }
        }
        if (is_array($best) && array_key_exists('view', $best)) {
            return $best[self::operation($path, $method, $hasId)] ?? null;
        }
        return $best;
    }

    /** May this seller user make this request? ($request: for rules that look at what is sent, e.g. ORDER_ITEMS.) */
    public static function allows($user, string $path, string $method, $hasId = false, $request = null): bool
    {
        if (self::ownerOnly($path, $method)) {
            return false;
        }
        $rule = self::rule($path, $method, $hasId);
        if ($rule === 'ORDER_ITEMS') {
            $held = (array) ($user->allPermissions ?? []);
            return !array_diff(self::orderItemsNeed($request), $held);
        }
        if ($rule === 'ANY') {
            return true;
        }
        if (!is_array($rule)) {
            return false;
        }
        return (bool) array_intersect($rule, (array) ($user->allPermissions ?? []));
    }

    /**
     * ORDER_ITEMS: the permissions needed (all of them): items of self-pickup orders need self_pickup_order_update,
     * items of other orders order_update. Items: the union of every item id parameter the ORDER_ITEMS routes read
     * (order_item_id, ids: a comma list or an array), so one cannot hide items behind the other; none found: order_update.
     */
    private static function orderItemsNeed($request): array
    {
        $ids = [];
        if ($request) {
            foreach (['order_item_id', 'ids'] as $param) {
                $raw = $request->input($param, '');
                foreach (is_array($raw) ? $raw : explode(',', (string) $raw) as $id) {
                    if (is_scalar($id) && (int) $id > 0) {
                        $ids[] = (int) $id;
                    }
                }
            }
            $ids = array_values(array_unique($ids));
        }
        $types = $ids ? DB::table('order_items')->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->whereIn('order_items.id', $ids)->distinct()->pluck('orders.order_type')->all() : [];
        $need = [];
        foreach ($types ?: [''] as $type) {
            $need[] = $type === 'selfpickup' ? 'self_pickup_order_update' : 'order_update';
        }
        return array_values(array_unique($need));
    }

    /** The seller_users row of a seller user login, or null. */
    public static function userRow($user): ?object
    {
        static $hasTable = null;
        if (!$user || !method_exists($user, 'isSellerUser') || !$user->isSellerUser()) {
            return null;
        }
        $hasTable ??= Schema::hasTable('seller_users');
        if (!$hasTable) {
            return null;
        }
        return DB::table('seller_users')->where('admin_id', $user->id)->first();
    }

    /**
     * Why a seller user may not work right now (a language key), or null when it may:
     * seller_user_disabled (user row or login switched off / missing), seller_user_role_missing (its role was deleted or is
     * not one of the seller's), seller_user_seller_inactive (the seller is gone or not active).
     */
    public static function blockReason($user): ?string
    {
        // Remembered per login object (= per request): the middleware asks on every call.
        static $memo = null;
        $memo ??= new \WeakMap();
        if (is_object($user) && isset($memo[$user])) {
            return $memo[$user] ?: null;
        }
        $reason = self::findBlockReason($user);
        if (is_object($user)) {
            $memo[$user] = $reason ?? '';
        }
        return $reason;
    }

    private static function findBlockReason($user): ?string
    {
        $row = self::userRow($user);
        if (!$row || (int) $row->status !== 1 || (int) ($user->status ?? 1) !== 1) {
            return 'seller_user_disabled';
        }
        $sellerId = (int) $row->seller_id;
        if (!DB::table('roles')->where('id', $user->sellerRoleId())->where('seller_id', $sellerId)->exists()) {
            return 'seller_user_role_missing';
        }
        $seller = Seller::withoutGlobalScope('module')->find($sellerId);
        if (!$seller || (int) $seller->status !== Seller::$statusActive) {
            return 'seller_user_seller_inactive';
        }
        return null;
    }

    /** Admin-side roles (roles.seller_id NULL): never a Seller role a seller made for its users. */
    public static function adminRoles()
    {
        $q = \Spatie\Permission\Models\Role::query();
        if (self::ready()) {
            $q->whereNull('seller_id');
        }
        return $q;
    }

    /**
     * Matrix items whose Add / Edit / Delete is in $names but whose View is not (a role must see what it changes,
     * else the user lands nowhere). Only items with a View the Seller role holds. Returns the item labels.
     */
    public static function itemsMissingView(array $names): array
    {
        $missing = [];
        foreach (self::matrix() as $group) {
            foreach ($group['items'] as $item) {
                $ops = $item['operations'];
                if (empty($ops['view']) || in_array($ops['view'], $names, true)) {
                    continue;
                }
                $others = array_diff_key($ops, ['view' => 1]);
                if (array_intersect($others, $names)) {
                    $missing[] = $item['label'];
                }
            }
        }
        return $missing;
    }

    /**
     * Seller delete: its seller users go with it. Soft delete: logins switched off, emails released, tokens revoked
     * (rows kept: POS history names them). Permanent delete: seller users, their logins and the seller's roles removed.
     */
    public static function removeSellerUsers(int $sellerId, bool $permanent): void
    {
        if (!$sellerId || !self::ready()) {
            return;
        }
        $adminIds = DB::table('admins')->where('seller_id', $sellerId)->pluck('id')->map(fn ($i) => (int) $i)->all();
        foreach ($adminIds as $id) {
            \App\Services\PosRegisterService::closeOpenRegistersOf($id, auth()->id() ? (int) auth()->id() : null);
        }
        if ($adminIds) {
            if (Schema::hasTable('oauth_access_tokens')) {
                DB::table('oauth_access_tokens')->whereIn('user_id', $adminIds)->update(['revoked' => true]);
            }
            DB::table('admin_tokens')->whereIn('user_id', $adminIds)->delete();
        }
        $hasUsers = Schema::hasTable('seller_users');
        if (!$permanent) {
            foreach ($adminIds as $id) {
                DB::table('admins')->where('id', $id)->update([
                    'email' => 'deleted-seller-user-' . $id . '-' . time() . '@deleted.invalid', 'status' => 0, 'updated_at' => now(),
                ]);
            }
            if ($hasUsers) {
                DB::table('seller_users')->where('seller_id', $sellerId)->update(['status' => 0, 'updated_at' => now()]);
            }
            return;
        }
        if ($hasUsers) {
            DB::table('seller_users')->where('seller_id', $sellerId)->delete();
        }
        if ($adminIds) {
            if (PanelNotificationAccess::readsReady()) {
                DB::table('panel_notification_reads')->whereIn('admin_id', $adminIds)->delete();
            }
            DB::table('admins')->whereIn('id', $adminIds)->delete();
        }
        $roleIds = DB::table('roles')->where('seller_id', $sellerId)->pluck('id')->all();
        if ($roleIds) {
            DB::table('role_has_permissions')->whereIn('role_id', $roleIds)->delete();
            DB::table('roles')->whereIn('id', $roleIds)->delete();
        }
    }

    /** Names of the permissions a Seller role may hold: the Seller role's (id 3) permissions. */
    public static function grantableNames(): array
    {
        return DB::table('role_has_permissions')->join('permissions', 'permissions.id', '=', 'role_has_permissions.permission_id')
            ->where('role_has_permissions.role_id', \App\Models\Role::$roleSeller)
            ->pluck('permissions.name')->map(fn ($n) => (string) $n)->unique()->values()->all();
    }

    /** Every permission name in the matrix. */
    public static function matrixNames(): array
    {
        $names = [];
        foreach (self::MATRIX as [, , , $items]) {
            foreach ($items as [, , , $ops]) {
                foreach ($ops as $name) {
                    $names[] = $name;
                }
            }
        }
        return array_values(array_unique($names));
    }

    /** Permissions a seller may put in its roles: in the matrix and held by the Seller role. */
    public static function assignableNames(): array
    {
        return array_values(array_intersect(self::matrixNames(), self::grantableNames()));
    }

    /**
     * The role editor matrix: [{group, label_key, label, items:[{key, label_key, label, operations:{view?, add?, edit?,
     * delete?}}]}]. Operations the Seller role does not hold are left out (and items / groups left empty).
     */
    public static function matrix(): array
    {
        $held = self::grantableNames();
        $out = [];
        foreach (self::MATRIX as [$group, $groupKey, $groupLabel, $items]) {
            $rows = [];
            foreach ($items as [$key, $labelKey, $label, $ops]) {
                $ops = array_filter($ops, fn ($name) => in_array($name, $held, true));
                if ($ops) {
                    $rows[] = ['key' => $key, 'label_key' => $labelKey, 'label' => $label, 'operations' => $ops];
                }
            }
            if ($rows) {
                $out[] = ['group' => $group, 'label_key' => $groupKey, 'label' => $groupLabel, 'items' => $rows];
            }
        }
        return $out;
    }
}
