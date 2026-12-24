<?php

namespace App\Http\Middleware;

use App\Helpers\CommonHelper;
use App\Models\Role;
use Closure;
use Illuminate\Http\Request;

/**
 * Server-side panel guard for every logged-in API route (auth:api).
 *
 * Sellers and delivery boys sign in against the same `admins` table as admins, so before this
 * guard their tokens could call any admin endpoint (system users, roles, settings, wallets, …).
 *
 *  - Admin roles (Super Admin, Admin, custom roles): unchanged.
 *  - Sellers: their own api/seller/* routes, plus the shared endpoints the seller panel uses for
 *    its own data (products, orders, media, …; those controllers already scope to the seller).
 *  - Delivery boys: their own api/delivery_boy/* routes, plus a few shared look-ups.
 *  - Rejected sellers / delivery boys whose request may be corrected (can_resubmit = 1, "resubmission mode"): only
 *    their own registration form (details, registration_details, status), logout and the look-ups that form needs.
 *    Blocked (status 4, "rejected permanently"): logout only. Decided by the account's current status, so a token
 *    issued at login for resubmission stops working for anything else and widens again only after approval.
 *  - Seller users (admins.seller_id, see App\Models\Admin): exactly the seller rules (they read as their seller), minus
 *    the owner-only endpoints (SellerUserAccess::OWNER_ONLY: Seller roles, Seller users, the POS sales-by-user report, profile ...);
 *    refused on every call while the seller user, its role or its seller is not active. What their role allows is
 *    checked next by EnforcePanelPermissions.
 *  Everything else answers "Unauthorized access!".
 */
class EnsurePanelAccess
{
    /** Shared with the seller panel, whole prefixes (read-only look-ups and the seller's own notification / language calls). */
    private const SELLER_SHARED = [
        'order_statuses' => 'GET', 'countries' => 'GET', 'cities' => 'GET', 'active_languages' => 'GET',
        'system_languages' => 'GET', 'change_language' => '*', 'clear_language_session' => '*', 'modules' => 'GET',
        'map' => '*', 'notification_read' => '*', 'get_top_notifications' => 'GET', 'panel_notification' => '*',
        'withdrawal_requests/get' => 'GET', 'pos/invoice_link' => 'GET',
        'supported_language' => 'GET', 'logout' => '*', 'admin_settings' => 'GET',
    ];

    /**
     * Shared admin-API routes the seller panel really calls, one exact "METHOD path" each. `{id}` stands for one
     * numeric segment. Anything under products / orders / media / custom_fields / categories / store_settings that is not
     * listed here (product approval, product ordering, tax rules, deleting orders, category writes, the licence code,
     * the other store settings pages, ...) is refused, so a route added later is closed to sellers until it is listed.
     * The controllers behind these still scope every row to the calling seller.
     */
    private const SELLER_EXACT = [
        // products
        'GET products', 'GET products/active', 'GET products/ratings', 'GET products/product_info',
        'GET products/tags', 'GET products/taxes', 'GET products/brands', 'GET products/brands/get', 'GET products/attributes',
        'GET products/attributes/get', 'GET products/addons', 'GET products/get_product_variants', 'GET products/edit/{id}',
        'GET products/download_product_data_excel', 'GET products/download_sample_file_excel',
        'GET products/taxes/rules', 'GET products/taxes/rules/options', 'GET products/taxes/rules/states',
        'POST products/save', 'POST products/update', 'POST products/delete', 'POST products/multiple_delete',
        'POST products/change', 'POST products/bulk_update', 'POST products/bulk_upload', 'POST products/update_variant_stock',
        'POST products/attributes/save', 'POST products/attributes/update', 'POST products/attributes/delete',
        'POST products/addons/save', 'POST products/addons/update', 'POST products/addons/delete',
        'POST products/brands/save', 'POST products/brands/update', 'POST products/brands/delete',
        'POST products/taxes/save', 'POST products/taxes/update', 'POST products/taxes/delete',
        // orders
        'GET orders', 'GET orders/self_pickup', 'GET orders/view/{id}', 'GET orders/invoice', 'GET orders/invoice/{id}',
        'GET orders/weekly_sales',
        'POST orders/assign_delivery_boy', 'POST orders/cancel_order_item', 'POST orders/delivery_receipt_download',
        'POST orders/invoice_download', 'POST orders/regenerate_delivery_otp', 'POST orders/update_items_status',
        'POST orders/update_parcel_link', 'POST orders/update_self_pickup_status', 'POST orders/update_status',
        // Shiprocket: the mode / add-on state (seller menu "Settings > Shiprocket", order page) and the order page's
        // shipment card; ShiprocketApiController keeps a seller to its own items and its own (or the store's) account
        'GET shiprocket/status', 'GET orders/shiprocket/context', 'GET orders/shiprocket/pickup_address',
        'POST orders/shiprocket/quote', 'POST orders/shiprocket/book', 'POST orders/shiprocket/waybill',
        'POST orders/shiprocket/pickup', 'POST orders/shiprocket/label', 'POST orders/shiprocket/cancel',
        'POST orders/shiprocket/refresh', 'POST orders/shiprocket/register_pickup',
        // Uber Direct: UberDirectApiController keeps a seller to its own items
        'GET orders/uber/delivery', 'POST orders/uber/quote', 'POST orders/uber/dispatch', 'POST orders/uber/cancel',
        'POST orders/uber/refresh',
        // media
        'GET media', 'POST media/save', 'POST media/delete', 'POST media/multiple_delete', 'POST media/editor_upload',
        // custom fields (scoped to the seller's own in the controller)
        'GET custom_fields/list', 'GET custom_fields/date_format', 'GET custom_fields/delete_preview',
        'POST custom_fields/save', 'POST custom_fields/update', 'POST custom_fields/update_status',
        'POST custom_fields/update_preview', 'POST custom_fields/delete',
        // categories: read only (global data)
        'GET categories', 'GET categories/active', 'GET categories/main', 'GET categories/options',
        'GET categories/options_json', 'GET categories/seller_categories', 'GET categories/product_count',
        // the seller's own username / password (Settings > Change username & password); the controller changes only the caller's login
        'POST system_users/change_password',
        // store settings: the read-only pieces a seller screen shows
        'GET store_settings', 'GET store_settings/get_additional_charges', 'GET store_settings/invoice_settings',
        // AI on / off and what Seller AI access allows this seller (no keys or provider settings)
        'GET ai_settings/status',
    ];

    /**
     * Admin-only actions inside the shared prefixes above (global data, not the seller's own):
     * category ordering, product ordering, tax rules, deleting orders / order items.
     * (categories/save|update|delete are refused below because categories are global; brands and taxes are
     * owner-scoped in their controllers.)
     */
    private const SELLER_DENIED = [
        'categories/updateOrder',
        // Categories are global and the seller panel only reads them: sellers cannot create, change or delete one.
        'categories/save', 'categories/update', 'categories/delete',
        // Brands and taxes carry an owner (`seller_id`): a seller changes only its own, enforced in BrandsApiController and
        // TaxesApiController (and a tax only while no other seller's product charges it).
        'products/updateOrder', 'products/taxes/rules/save', 'products/taxes/rules/delete',
        'orders/delete', 'orders/delete_item',
        // Licence purchase code: admin only.
        'store_settings/purchase_code',
        // Admin review of withdrawal requests (lists everyone's, approves / deletes any); sellers keep add/get/get_balance.
        'seller/withdrawal_requests', 'seller/withdrawal_requests/update', 'seller/withdrawal_requests/delete',
    ];

    /** Shared with the delivery boy panel. */
    private const DELIVERY_SHARED = [
        'order_statuses' => 'GET', 'cities' => 'GET', 'active_languages' => 'GET', 'system_languages' => 'GET',
        'change_language' => '*', 'clear_language_session' => '*', 'custom_fields/list' => 'GET', 'modules' => 'GET',
        'map' => '*', 'notification_read' => '*', 'get_top_notifications' => 'GET', 'panel_notification' => '*',
        'supported_language' => 'GET', 'logout' => '*', 'admin_settings' => 'GET',
        'system_users/change_password' => 'POST', // own username / password (Settings page)
    ];

    /**
     * Shared admin-API routes the delivery boy's order page (Orders/ViewOrder.vue) calls, one exact "METHOD path" each.
     * OrdersApiController::orderAccessDenied() limits both to orders assigned or offered to the rider, and
     * orders/update_status is the same method as the rider's own delivery_boy/update_status.
     */
    private const DELIVERY_EXACT = [
        'GET orders/view/{id}', 'POST orders/update_status',
        // Invoice PDF on the rider's order page (Invoice > Download / Print); same access rule as the order view.
        'POST orders/invoice_download',
    ];

    /** Rejected seller in resubmission mode: own registration form + what it needs to load. */
    private const SELLER_RESUBMIT = [
        'seller/details' => 'POST', 'seller/registration_details' => 'GET', 'seller/get_seller_status' => 'POST',
        'seller/logout' => '*', 'logout' => '*', 'cities' => 'GET', 'categories' => 'GET', 'modules' => 'GET',
        'custom_fields/list' => 'GET', 'active_languages' => 'GET', 'system_languages' => 'GET', 'supported_language' => 'GET',
        'change_language' => '*', 'clear_language_session' => '*', 'admin_settings' => 'GET', 'map' => '*',
    ];

    /** Rejected delivery boy in resubmission mode. */
    private const DELIVERY_RESUBMIT = [
        'delivery_boy/details' => 'POST', 'delivery_boy/registration_details' => 'GET', 'delivery_boy/get_delivery_boy_status' => 'POST',
        'delivery_boy/logout' => '*', 'logout' => '*', 'cities' => 'GET', 'modules' => 'GET', 'custom_fields/list' => 'GET',
        'active_languages' => 'GET', 'system_languages' => 'GET', 'supported_language' => 'GET', 'change_language' => '*',
        'clear_language_session' => '*', 'admin_settings' => 'GET', 'map' => '*',
    ];

    /** True when the access token in use was issued by the customers' Passport client. */
    private static function isCustomerToken($user): bool
    {
        try {
            $token = method_exists($user, 'token') ? $user->token() : null;
            // Passport 13 hands out an AccessToken (client_id, no relation); older versions a Token model with client().
            $clientId = $token ? ($token->oauth_client_id ?? $token->client_id ?? null) : null;
            $client = $clientId ? \Laravel\Passport\Passport::client()->newQuery()->find($clientId) : null;
            if (!$client && $token && method_exists($token, 'client')) {
                $client = $token->client;
            }
            if (!$client) {
                return false;
            }
            $provider = $client->provider ?? null;
            return $provider === 'users' || ($provider === null && (string) $client->name === 'eMarket Customers');
        } catch (\Throwable $e) {
            return false;
        }
    }

    public function handle(Request $request, Closure $next)
    {
        $user = auth('api')->user();
        if (!$user) {
            return $next($request); // auth:api answers unauthenticated requests
        }

        // A customer's token is never a panel login. With a Passport client that has no provider (an install upgraded from an
        // older Passport) the token of customer 7 would be read as panel user 7: the user must be a panel account and its
        // token must come from a client that is not the customers' one.
        if (!($user instanceof \App\Models\Admin) || self::isCustomerToken($user)) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $roleId = (int) ($user->role_id ?? 0);
        // Decode first: the router decodes %xx, so "orders/%64elete" must be judged as "orders/delete".
        $path = \App\Support\PanelPermissionMap::path($request);

        // A save / update route reads `id` as one record. An array there (id[]=1) was taken as "no id" by some
        // checks and as a record by others, so it is refused up front.
        if (!in_array($request->method(), ['GET', 'HEAD'], true)
            && preg_match('#(^|/)(save|update|add|clone)#', $path)
            && is_array($request->input('id'))) {
            return CommonHelper::responseError('invalid_id');
        }

        // Seller users: refused while the seller user, its role or its seller is not active (sign-out always works);
        // never the owner-only endpoints. Otherwise they continue as their seller (role_id reads 3) below.
        $isSellerUser = method_exists($user, 'isSellerUser') && $user->isSellerUser();
        if ($isSellerUser) {
            $lowerPath = strtolower(trim($path, '/'));
            if (!in_array($lowerPath, ['logout', 'seller/logout'], true)) {
                if ($reason = \App\Support\SellerUserAccess::blockReason($user)) {
                    return response()->json(['status' => 0, 'message' => __($reason), 'reason' => $reason], 403);
                }
                if (\App\Support\SellerUserAccess::ownerOnly($lowerPath, $request->method())) {
                    return response()->json(['status' => 0, 'message' => __('seller_user_owner_only')], 403);
                }
            }
        }

        // Rejected (2): resubmission mode (own form only). Blocked (4, also "rejected permanently"): logout only.
        if (($roleId === Role::$roleSeller && !$isSellerUser) || $roleId === Role::$roleDeliveryBoy) {
            $subject = \App\Services\RegistrationReviewService::subjectFor($user);
            if ($subject && in_array((int) $subject->status, [2, 4], true)) {
                $rules = (int) $subject->status === 4
                    ? ['logout' => '*', 'seller/logout' => '*', 'delivery_boy/logout' => '*']
                    : ($roleId === Role::$roleSeller ? self::SELLER_RESUBMIT : self::DELIVERY_RESUBMIT);
                return $this->allowed(strtolower(trim($path, '/')), $request->method(), $rules)
                    ? $next($request)
                    : CommonHelper::responseError('unauthorized_access_2');
            }
        }

        if ($roleId === Role::$roleSeller) {
            if (in_array(strtolower(trim($path, '/')), array_map('strtolower', self::SELLER_DENIED), true)) {
                return CommonHelper::responseError('unauthorized_access_2');
            }
            // The seller's own profile page (/seller/profile) loads and saves through the admin seller endpoints:
            // allowed for their own seller record only, never another seller's.
            $ownSellerId = (int) ($user->seller->id ?? 0);
            $lower = strtolower(trim($path, '/'));
            if ($request->isMethod('GET') && preg_match('#^sellers/edit/(\d+)$#', $lower, $m)) {
                return $ownSellerId && (int) $m[1] === $ownSellerId ? $next($request) : CommonHelper::responseError('unauthorized_access_2');
            }
            if ($request->isMethod('POST') && $lower === 'sellers/update') {
                return $ownSellerId && (int) $request->input('id') === $ownSellerId ? $next($request) : CommonHelper::responseError('unauthorized_access_2');
            }
            if ($this->starts($path, 'seller/') || $this->allowed($path, $request->method(), self::SELLER_SHARED) || $this->exact($lower, $request->method(), self::SELLER_EXACT)) {
                return $next($request);
            }
        } elseif ($roleId === Role::$roleDeliveryBoy) {
            // The rider's own profile page loads through the admin endpoint: GET only, own record only.
            // delivery_boys/update stays closed: it also changes status, bonus and city, which a rider must not.
            if ($request->isMethod('GET') && preg_match('#^delivery_boys/edit/(\d+)$#', strtolower(trim($path, '/')), $m)) {
                // Every rider row of this login (a login can have more than one row; the app may hold any of them).
                $ownIds = \App\Models\DeliveryBoy::where('admin_id', $user->id)->pluck('id')->map(fn ($v) => (int) $v)->all();
                $ownId = $ownIds[0] ?? 0;
                if (in_array((int) $m[1], $ownIds, true)) {
                    return $next($request);
                }
                \Illuminate\Support\Facades\Log::warning('Delivery boy profile refused', ['path' => $path, 'admin_id' => $user->id, 'own_delivery_boy_ids' => $ownIds]);
                return CommonHelper::responseError('unauthorized_access_2');
            }
            if ($this->starts($path, 'delivery_boy/') || $this->allowed($path, $request->method(), self::DELIVERY_SHARED)
                || $this->exact(strtolower(trim($path, '/')), $request->method(), self::DELIVERY_EXACT)) {
                return $next($request);
            }
        } else {
            // Admin roles: the role's permissions now gate writes on the server too (see PanelPermissionMap).
            if (\App\Support\PanelPermissionMap::allows($user, $request)) {
                return $next($request);
            }
            return CommonHelper::responseError('unauthorized_access_2');
        }

        return CommonHelper::responseError('unauthorized_access_2');
    }

    private function exact(string $path, string $method, array $routes): bool
    {
        $method = strtoupper($method) === 'HEAD' ? 'GET' : strtoupper($method);
        foreach ($routes as $route) {
            [$m, $p] = explode(' ', $route, 2);
            if ($m !== $method) {
                continue;
            }
            if ($path === $p || (str_contains($p, '{id}') && preg_match('#^' . str_replace('\\{id\\}', '\\d+', preg_quote($p, '#')) . '$#', $path))) {
                return true;
            }
        }
        return false;
    }

    private function starts(string $path, string $prefix): bool
    {
        return $path === rtrim($prefix, '/') || str_starts_with($path, $prefix);
    }

    private function allowed(string $path, string $method, array $rules): bool
    {
        foreach ($rules as $prefix => $methods) {
            if ($path === $prefix || str_starts_with($path, $prefix . '/')) {
                return $methods === '*' || strtoupper($method) === $methods || ($methods === 'GET' && strtoupper($method) === 'HEAD');
            }
        }
        return false;
    }
}
