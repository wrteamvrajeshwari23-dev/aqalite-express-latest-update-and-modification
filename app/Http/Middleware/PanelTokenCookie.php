<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * The admin / seller / delivery boy web panel keeps its API token in an httpOnly cookie (`panel_token`), set by the
 * login route, so a script injected into the page cannot read and steal it (it used to sit in localStorage).
 *
 * This turns that cookie into the usual "Authorization: Bearer" header for the panel's own requests, so every
 * auth:api route works unchanged. The mobile apps keep sending the Bearer header themselves and never use the cookie.
 *
 * Cross-site safety: the cookie is SameSite=Strict, and it is only honoured for requests that carry
 * "X-Requested-With: XMLHttpRequest" (the panel's axios sends it; a form post or a plain link from another site cannot).
 * A real Authorization header always wins over the cookie.
 */
class PanelTokenCookie
{
    public const COOKIE = 'panel_token';

    public function handle(Request $request, Closure $next)
    {
        $debug = filter_var((config('runtime.panel_auth_debug') ?? false), FILTER_VALIDATE_BOOLEAN);
        $viaXhr = $request->headers->get('X-Requested-With') === 'XMLHttpRequest';
        if (!$request->headers->has('Authorization') && $viaXhr) {
            // One sign-in per panel (App\Support\PanelSession): the cookie of the panel that sent the request, else the
            // cookie from before panels had their own (still valid until it expires or the user signs out).
            $panel = \App\Support\PanelSession::panelFromRequest($request);
            $token = $panel ? $request->cookies->get(\App\Support\PanelSession::cookieName($panel)) : null;
            if (!is_string($token) || $token === '') {
                $token = $request->cookies->get(self::COOKIE);
            }
            if (is_string($token) && $token !== '') {
                $request->headers->set('Authorization', 'Bearer ' . $token);
                if ($debug) {
                    Log::info('PanelTokenCookie: cookie turned into the Authorization header', ['path' => $request->path(), 'cookie_length' => strlen($token)]);
                }
            } elseif ($debug) {
                Log::info('PanelTokenCookie: no panel_token cookie on this request', ['path' => $request->path()]);
            }
        } elseif ($debug && str_starts_with($request->path(), 'api/')) {
            Log::info('PanelTokenCookie: skipped', [
                'path' => $request->path(), 'has_authorization' => $request->headers->has('Authorization'), 'x_requested_with' => $viaXhr,
            ]);
        }

        return $next($request);
    }
}
