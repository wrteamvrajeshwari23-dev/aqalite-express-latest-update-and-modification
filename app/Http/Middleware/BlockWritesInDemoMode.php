<?php

namespace App\Http\Middleware;

use App\Helpers\CommonHelper;
use Closure;
use Illuminate\Http\Request;

/**
 * Demo mode (DEMO_MODE=1 in .env): the panels are read-only for everyone except the Super Admin, who keeps full rights.
 * With DEMO_OWNER_EMAIL set in .env, only the Super Admin with that email keeps them; other Super Admins are read-only.
 * Pages and forms open as usual; every request that would add, edit or delete something
 * (POST / PUT / PATCH / DELETE) is refused with the usual error response
 * { status: 0, message } and the header X-Demo-Mode-Blocked: 1, so the panel shows its demo notice.
 *
 * Allowed: signing out, device notification tokens, status look-ups and previews that save nothing.
 * Other admin roles, sellers and delivery boys can open everything but not save.
 *
 * Downloads (GET) in demo mode, with the same refusal:
 *   - database downloads (database_backup_download, database_backups/download): refused for everyone, Super Admin too;
 *   - list and report exports (EXPORT_PATHS): only the Super Admin may export; everyone else gets the demo warning.
 * Invoices, receipts and sample import files are documents, not exports, and stay available.
 */
class BlockWritesInDemoMode
{
    /** Route names that save nothing (or only the session) and stay usable in demo mode. */
    private const ALLOWED_ROUTES = [
        'seller.logout',
        'delivery_boy.logout',
        'seller.add_fcm_token',
        'seller.update_fcm_token',
        'delivery_boy.add_fcm_token',
        'delivery_boy.update_fcm_token',
        'sellers.get_seller_status',
        'delivery_boys.get_status',
        'custom_fields.update_preview',
    ];

    /** Database downloads: never in demo mode (a dump holds every customer's data and every key). */
    private const DATABASE_DOWNLOAD_PATHS = '#^(database_backup_download|database_backups/download)$#';

    /** List and report exports (admin and seller panels): Super Admin only in demo mode. */
    private const EXPORT_PATHS = '#^(seller/)?(exports/[a-z_]+|reports/[a-z_]+/export|orders/export|products/export|sales_reports/export_excel|products/download_product_data_excel)$#';

    public function handle(Request $request, Closure $next)
    {
        if (!isDemoModeOn()) {
            return $next($request);
        }

        if (in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true)) {
            $path = strtolower(trim($request->path(), '/'));
            $path = str_starts_with($path, 'api/') ? substr($path, 4) : $path;
            if (preg_match(self::DATABASE_DOWNLOAD_PATHS, $path)) {
                return self::refusal('demo_mode_download_blocked', 'This is a demo, so the database cannot be downloaded.');
            }
            if (preg_match(self::EXPORT_PATHS, $path) && !self::isSuperAdmin()) {
                return self::refusal('demo_mode_export_blocked', 'This is a demo, so exports are turned off. Only the Super Admin can export.');
            }
            return $next($request);
        }

        if (self::isSuperAdmin()) {
            return $next($request);
        }

        $route = $request->route();
        $name = $route ? $route->getName() : null;
        if ($name && in_array($name, self::ALLOWED_ROUTES, true)) {
            return $next($request);
        }

        return self::refusal();
    }

    /** Super Admin: role_id 1 (the first role RoleSeeder inserts) or the Spatie "Super Admin" role, as SuperAdminOnly. */
    public static function isSuperAdmin(): bool
    {
        // The API guard explicitly: SetLang runs before the route's auth middleware, when the default (web) guard
        // knows no one yet.
        $user = auth('api')->user() ?? auth()->user();
        if (!$user || !isset($user->role_id)) {
            return false;
        }
        $isSuperAdmin = (int) $user->role_id === 1 || (method_exists($user, 'hasRole') && $user->hasRole('Super Admin'));
        $ownerEmail = strtolower(trim((string) config('runtime.demo_owner_email')));
        if (!$isSuperAdmin || $ownerEmail === '') {
            return $isSuperAdmin;
        }
        return strtolower(trim((string) ($user->email ?? ''))) === $ownerEmail;
    }

    /**
     * The one demo-mode refusal used everywhere in the panels: same message and the X-Demo-Mode-Blocked header,
     * so the panel shows its demo notice (SweetAlert) instead of an error.
     */
    public static function refusal(string $key = 'demo_mode_action_blocked', ?string $fallback = null)
    {
        $message = __($key);
        if ($message === $key) {
            $message = $fallback ?? 'This is a demo, so changes are turned off. You can open every page and form, but adding, editing and deleting is disabled to keep the demo the same for everyone.';
        }

        return CommonHelper::responseError($message)->header('X-Demo-Mode-Blocked', '1');
    }
}
