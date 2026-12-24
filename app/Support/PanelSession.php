<?php

namespace App\Support;

use App\Models\Admin;
use App\Models\Role;
use Illuminate\Http\Request;

/**
 * The admin, seller and delivery boy panels keep separate sign-ins in one browser, so an admin can stay signed in
 * while a seller or delivery boy signs in in another tab.
 *  - Token cookie per panel: panel_token_admin, panel_token_seller, panel_token_delivery_boy (PanelTokenCookie).
 *  - The panel of a request: the X-Panel header the panel's axios sends, else the page path (/seller…, /delivery_boy…).
 *  - Page loads (welcome.blade.php) read the user of that panel from the session key panel_user.<panel>.
 */
class PanelSession
{
    public const PANELS = ['admin', 'seller', 'delivery_boy'];
    public const LEGACY_COOKIE = 'panel_token';

    public static function panelForRole($roleId): string
    {
        return match ((int) $roleId) {
            Role::$roleSeller => 'seller',
            Role::$roleDeliveryBoy => 'delivery_boy',
            default => 'admin',
        };
    }

    public static function panelFromPath(string $path): string
    {
        $path = '/' . ltrim(strtolower($path), '/');
        if ($path === '/seller' || str_starts_with($path, '/seller/')) {
            return 'seller';
        }
        if ($path === '/delivery_boy' || str_starts_with($path, '/delivery_boy/')) {
            return 'delivery_boy';
        }
        return 'admin';
    }

    public static function panelFromRequest(Request $request): ?string
    {
        $panel = strtolower((string) $request->headers->get('X-Panel', ''));
        if (in_array($panel, self::PANELS, true)) {
            return $panel;
        }
        // No header (a request the panel's axios did not make): the panel page it came from.
        $referer = (string) $request->headers->get('referer', '');
        $path = $referer !== '' ? (string) parse_url($referer, PHP_URL_PATH) : '';
        return $path !== '' ? self::panelFromPath($path) : null;
    }

    public static function cookieName(string $panel): string
    {
        return 'panel_token_' . (in_array($panel, self::PANELS, true) ? $panel : 'admin');
    }

    public static function cookieNames(): array
    {
        return array_merge(array_map([self::class, 'cookieName'], self::PANELS), [self::LEGACY_COOKIE]);
    }

    /** The signed-in user of the panel this page belongs to (page loads), or null. */
    public static function pageUser(Request $request): ?Admin
    {
        if (!$request->hasSession()) {
            return null;
        }
        $panel = self::panelFromPath($request->path());
        $id = (int) $request->session()->get('panel_user.' . $panel, 0);
        if ($id > 0) {
            $user = Admin::find($id);
            if ($user && self::panelForRole($user->role_id) === $panel) {
                return $user;
            }
        }
        // Sessions from before this change: the single web login, when it belongs to this panel.
        $user = auth('web')->user();
        return $user instanceof Admin && self::panelForRole($user->role_id) === $panel ? $user : null;
    }
}
