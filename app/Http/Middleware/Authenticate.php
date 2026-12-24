<?php

namespace App\Http\Middleware;

use Illuminate\Auth\Middleware\Authenticate as Middleware;
use App\Models\Admin;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class Authenticate extends Middleware
{
    /**
     * Get the path the user should be redirected to when they are not authenticated.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return string|null
     */
    /**
     * Every refused login is logged (never the token itself) so a "401 after login" can be traced: was a token or the
     * panel_token cookie even sent, and did the cookie reach the Authorization header (PanelTokenCookie)?
     */
    protected function unauthenticated($request, array $guards)
    {
        $authorization = (string) $request->headers->get('Authorization', '');
        Log::warning('Auth 401', [
            'path' => $request->path(),
            'method' => $request->method(),
            'guards' => $guards,
            'has_authorization_header' => $authorization !== '',
            'authorization_length' => strlen($authorization),
            'has_panel_token_cookie' => $request->cookies->has(PanelTokenCookie::COOKIE),
            'panel_token_cookie_length' => strlen((string) $request->cookies->get(PanelTokenCookie::COOKIE, '')),
            'x_requested_with' => (string) $request->headers->get('X-Requested-With', ''),
            'host' => $request->getHost(),
            'secure' => $request->isSecure(),
        ]);

        $this->logTokenProblem($authorization);

        parent::unauthenticated($request, $guards);
    }

    /**
     * Why was a token that did arrive refused? Reads the (unsigned) claims of the JWT and looks the token and its user up,
     * so the log says: expired, token row missing / revoked, user missing, or the signature check failed. No secret
     * (token, key) is written.
     */
    private function logTokenProblem(string $authorization): void
    {
        try {
            $jwt = trim(preg_replace('/^Bearer\s+/i', '', $authorization));
            $parts = explode('.', $jwt);
            if (count($parts) !== 3) {
                Log::warning('Auth 401 token', ['reason' => 'not a JWT (expected 3 parts)', 'parts' => count($parts)]);
                return;
            }
            $claims = json_decode((string) base64_decode(strtr($parts[1], '-_', '+/')), true) ?: [];
            $jti = (string) ($claims['jti'] ?? '');
            $sub = $claims['sub'] ?? null;
            $row = $jti !== '' ? DB::table('oauth_access_tokens')->where('id', $jti)->first() : null;
            $client = $row ? DB::table('oauth_clients')->where('id', $row->client_id)->first() : null;
            Log::warning('Auth 401 token', [
                'aud' => $claims['aud'] ?? null,
                'sub' => $sub,
                'iat' => isset($claims['iat']) ? gmdate('Y-m-d H:i:s', (int) $claims['iat']) . ' UTC' : null,
                'exp' => isset($claims['exp']) ? gmdate('Y-m-d H:i:s', (int) $claims['exp']) . ' UTC' : null,
                'expired_by_clock' => isset($claims['exp']) ? ((int) $claims['exp'] < time()) : null,
                'now' => gmdate('Y-m-d H:i:s') . ' UTC',
                'token_row_found' => (bool) $row,
                'token_revoked' => $row ? (bool) $row->revoked : null,
                'token_expires_at' => $row->expires_at ?? null,
                'token_user_id' => $row->user_id ?? null,
                'client_found' => (bool) $client,
                'client_revoked' => $client ? (bool) $client->revoked : null,
                'client_provider' => $client->provider ?? null,
                'client_grant_types' => $client->grant_types ?? null,
                'user_id_equals_client_id' => $row ? ((string) $row->user_id === (string) $row->client_id) : null,
                'user_found' => $sub !== null ? Admin::withoutGlobalScopes()->whereKey($sub)->exists() : null,
                'user_found_with_scopes' => $sub !== null ? Admin::whereKey($sub)->exists() : null,
                'public_key_file' => is_file(storage_path('oauth-public.key')),
                'private_key_file' => is_file(storage_path('oauth-private.key')),
            ]);
        } catch (\Throwable $e) {
            Log::warning('Auth 401 token: could not inspect', ['error' => $e->getMessage()]);
        }
    }

    protected function redirectTo($request)
    {
        if (! $request->expectsJson()) {
            return route('login');
        }
    }
}
