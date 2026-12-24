<?php

namespace App\Support;

use Illuminate\Support\Facades\Log;

/**
 * Writes one "[Unauthorized]" line to the log for every "Unauthorized access!" answer, to find out why it happened.
 * Ids and the route only: no token, name, email or request data.
 */
class AccessDenialLog
{
    public static function write(): void
    {
        try {
            $request = request();
            $user = auth('api')->user();
            $roleId = (int) ($user->role_id ?? 0);
            // The login the browser tab believes it is (sent by the panel): different from `user_id` means the person
            // signed in as someone else in another tab of the same browser.
            $tabUserId = (int) $request->header('X-Panel-User');

            $deniedAt = null;
            foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 8) as $frame) {
                $file = $frame['file'] ?? '';
                if ($file !== '' && $file !== __FILE__ && !str_ends_with($file, 'CommonHelper.php')) {
                    $deniedAt = str_replace(base_path() . '/', '', $file) . ':' . ($frame['line'] ?? 0);
                    break;
                }
            }

            Log::warning('[Unauthorized]', [
                'method' => $request->method(),
                'path' => $request->path(),
                'record_id' => is_scalar($request->input('id')) ? $request->input('id') : null,
                'user_id' => $user->id ?? null,
                'role_id' => $roleId ?: null,
                'seller_id' => $roleId === 3 ? ($user->seller->id ?? null) : null,
                'tab_user_id' => $tabUserId ?: null,
                'tab_mismatch' => $tabUserId && $user && $tabUserId !== (int) $user->id,
                'page' => parse_url((string) $request->headers->get('referer'), PHP_URL_PATH),
                'denied_at' => $deniedAt,
            ]);
        } catch (\Throwable $e) {
            Log::warning('[Unauthorized] details not available: ' . $e->getMessage());
        }
    }
}
