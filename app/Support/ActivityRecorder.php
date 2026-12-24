<?php

namespace App\Support;

use App\Models\Role;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Activity log of the admin and seller panels: who created, edited or deleted what, and when.
 *
 * RecordPanelActivity (alias panel.audit, panel API group) calls start() before a write request and finish() after it.
 * While a request runs, the Eloquent created / updated / deleted events of that request are collected with the fields
 * that changed (old -> new). After a successful answer (HTTP 2xx/3xx and no "status": 0 in the JSON) one activity_logs
 * row is written. Failed and refused requests are not logged (their changes were rolled back by panel.guard).
 *
 *  - Admin panel: every admin-type login (Super Admin, Admin, custom roles), panel "admin".
 *  - Seller panel: the seller and its staff logins, panel "seller" with seller_id = the store. Each store sees its own.
 *  - Delivery boy logins are not logged.
 *  - Only creates, edits and deletes: reads, previews, downloads, exports, AI drafts, test sends and "mark as read" are
 *    skipped. A request counts when its path names the action (save / add / update / delete ...), when the panel
 *    permission map treats it as a write, or when it changed a record.
 *  - Passwords, tokens, keys, OTPs and card fields are stored as "••••"; long values are cut; files are kept as name +
 *    size. Writes done with the query builder (DB::table) have no old/new values: the submitted fields show what was sent.
 * Logging never breaks a request: any error here is reported to the log file and the answer goes out unchanged.
 */
class ActivityRecorder
{
    private const MASK = '••••';
    private const SECRET = '/(pass(word)?|secret|token|api_?key|private|otp|pin$|cvv|cvc|card_?(number|no)|salt|auth_?key|_key$|^key$)/i';
    private const IGNORED_FIELDS = ['created_at', 'updated_at', 'remember_token', 'last_login', 'last_login_at', 'last_active_at'];
    private const IGNORED_MODELS = ['App\\Models\\ActivityLog', 'App\\Models\\AdminToken', 'Laravel\\Passport\\'];
    private const SKIP_PATH = '/(^|\/)(ai_[a-z_]*|preview|update_preview|download|invoice_download|delivery_receipt_download|export|exports?|test_mail|send_test|test|mark_?as_?read|read_all|mark_all_read|seen|typing|search|suggest|check|validate|calculate|generate_slug|logout|login)(\/|$)/i';
    private const VERB_DELETE = '/(^|\/)(delete|remove|destroy|multiple_delete|bulk_delete|delete_[a-z_]+|remove_[a-z_]+)(\/|$)/i';
    private const VERB_CREATE = '/(^|\/)(save|add|store|create|clone|upload|editor_upload|duplicate|import)(\/|$)/i';
    private const VERB_UPDATE = '/(^|\/)(update|edit|toggle|status|change_status|set_[a-z_]+|update_[a-z_]+|approve|reject|publish|unpublish|schedule|restore|assign|reorder|updateorder|sort|enable|disable|activate|deactivate|settings|reset|mark_[a-z_]+|cancel|refund|credit|debit|transfer|settle|verify|block|unblock)(\/|$)/i';
    private const MAX_EVENTS = 30;
    private const MAX_FIELDS = 40;
    private const MAX_VALUE = 300;
    private const MAX_REQUEST_KEYS = 80;

    private static bool $booted = false;
    private static bool $active = false;
    private static array $events = [];

    /** Register the model listeners once (AppServiceProvider::boot). They do nothing outside a panel write. */
    public static function boot(): void
    {
        if (self::$booted) {
            return;
        }
        self::$booted = true;
        foreach (['created' => 'create', 'updated' => 'update', 'deleted' => 'delete'] as $event => $action) {
            Event::listen('eloquent.' . $event . ': *', function (string $name, array $payload) use ($action) {
                if (self::$active && ($payload[0] ?? null) instanceof Model) {
                    self::collect($payload[0], $action);
                }
            });
        }
    }

    public static function start(): void
    {
        self::$events = [];
        self::$active = true;
    }

    /** Stop collecting and write the log row for this request (if it was a successful create / edit / delete). */
    public static function finish(Request $request, ?Response $response): void
    {
        self::$active = false;
        $events = self::$events;
        self::$events = [];
        try {
            $row = $response ? self::row($request, $response, $events) : null;
            if ($row) {
                DB::table('activity_logs')->insert($row);
            }
        } catch (\Throwable $e) {
            Log::warning('[ActivityLog] could not record ' . $request->method() . ' ' . $request->path() . ': ' . $e->getMessage());
        }
    }

    private static function collect(Model $model, string $action): void
    {
        $class = get_class($model);
        foreach (self::IGNORED_MODELS as $ignored) {
            if (str_starts_with($class, $ignored)) {
                return;
            }
        }
        if (count(self::$events) >= self::MAX_EVENTS) {
            return;
        }
        // Masked by name only (passwords, tokens, keys, OTPs...). A model's hidden list is not used: models hide
        // plain columns such as status or seller_id from API output, which are not secrets.
        $fields = [];
        if ($action === 'update') {
            foreach ($model->getChanges() as $field => $new) {
                if (in_array($field, self::IGNORED_FIELDS, true) || count($fields) >= self::MAX_FIELDS) {
                    continue;
                }
                $secret = (bool) preg_match(self::SECRET, $field);
                $fields[$field] = $secret ? [self::MASK, self::MASK] : [self::value($model->getOriginal($field)), self::value($new)];
            }
            if (!$fields) {
                return;   // only timestamps / login stamps changed
            }
        } else {
            foreach ($model->getAttributes() as $field => $value) {
                if (in_array($field, self::IGNORED_FIELDS, true) || count($fields) >= self::MAX_FIELDS) {
                    continue;
                }
                $secret = (bool) preg_match(self::SECRET, $field);
                $shown = $secret ? self::MASK : self::value($value);
                $fields[$field] = $action === 'create' ? [null, $shown] : [$shown, null];
            }
        }
        self::$events[] = [
            'model' => class_basename($class),
            'id' => $model->getKey(),
            'action' => $action,
            'label' => self::modelLabel($model),
            'fields' => $fields,
        ];
    }

    /**
     * Panel sign-in (admin and seller panel / seller app): action "login", or "login_fail" (the column holds 10 characters) for a wrong password on an
     * existing panel account. Delivery boy logins are not logged. Never breaks the login.
     */
    public static function recordLogin($user, Request $request, bool $success): void
    {
        try {
            if (!$user || (int) $user->role_id === Role::$roleDeliveryBoy) {
                return;
            }
            $panel = (int) $user->role_id === Role::$roleSeller ? 'seller' : 'admin';
            $sellerId = $panel === 'seller' ? optional($user->seller)->id : null;
            if ($panel === 'seller' && !$sellerId) {
                return;
            }
            DB::table('activity_logs')->insert([
                'panel' => $panel,
                'seller_id' => $sellerId,
                'admin_id' => $user->id,
                'user_name' => mb_substr((string) ($user->username ?? ''), 0, 191) ?: null,
                'user_email' => mb_substr((string) ($user->email ?? ''), 0, 191) ?: null,
                'role_name' => mb_substr(self::roleName($user), 0, 191) ?: null,
                'action' => $success ? 'login' : 'login_fail',
                'module' => 'auth',
                'record_id' => (string) $user->id,
                'record_label' => $success ? 'Signed in' : 'Wrong password',
                'method' => $request->method(),
                'path' => mb_substr((string) $request->path(), 0, 255),
                'changes' => null,
                'request_data' => json_encode(['platform' => $request->input('platform') ?: ($request->header('X-Requested-With') ? 'web' : 'app')]),
                'ip' => mb_substr((string) $request->ip(), 0, 45) ?: null,
                'user_agent' => mb_substr((string) $request->userAgent(), 0, 255) ?: null,
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            Log::warning('Activity log (login) failed: ' . $e->getMessage());
        }
    }

    private static function row(Request $request, Response $response, array $events): ?array
    {
        if (!in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            return null;
        }
        $user = auth('api')->user();
        if (!$user) {
            return null;
        }
        $roleId = (int) $user->role_id;
        if ($roleId === Role::$roleDeliveryBoy) {
            return null;
        }
        if (!self::succeeded($response)) {
            return null;
        }

        $path = PanelPermissionMap::path($request);
        $segs = array_values(array_filter(explode('/', strtolower($path)), 'strlen'));
        $panel = $roleId === Role::$roleSeller ? 'seller' : 'admin';
        if ($panel === 'seller' && ($segs[0] ?? '') === 'seller') {
            array_shift($segs);
        }
        $tail = implode('/', array_slice($segs, 1));
        if (!$segs || preg_match(self::SKIP_PATH, implode('/', $segs))) {
            return null;
        }

        $action = self::action($request, $tail, $events);
        if ($action === null) {
            return null;
        }

        $sellerId = null;
        if ($panel === 'seller') {
            $sellerId = optional($user->seller)->id;
            if (!$sellerId) {
                return null;
            }
        }

        $main = self::mainEvent($events, $action);
        $recordId = $request->input('id');
        if (!is_scalar($recordId) || $recordId === '') {
            $recordId = null;
            foreach ($segs as $seg) {
                if (ctype_digit($seg)) {
                    $recordId = $seg;
                }
            }
        }
        $recordId = $recordId ?? ($main['id'] ?? null);
        $label = $main['label'] ?? null;
        if ($label === null) {
            foreach (['name', 'title', 'question', 'username', 'store_name', 'promo_code', 'code', 'variable'] as $key) {
                $v = $request->input($key);
                if (is_scalar($v) && trim((string) $v) !== '') {
                    $label = mb_substr(trim((string) $v), 0, 150);
                    break;
                }
            }
        }

        return [
            'panel' => $panel,
            'seller_id' => $sellerId,
            'admin_id' => $user->id,
            'user_name' => mb_substr((string) ($user->username ?? ''), 0, 191) ?: null,
            'user_email' => mb_substr((string) ($user->email ?? ''), 0, 191) ?: null,
            'role_name' => mb_substr(self::roleName($user), 0, 191) ?: null,
            'action' => $action,
            'module' => mb_substr(self::module($segs), 0, 100),
            'record_id' => $recordId !== null ? mb_substr((string) $recordId, 0, 64) : null,
            'record_label' => $label !== null ? mb_substr((string) $label, 0, 255) : null,
            'method' => $request->method(),
            'path' => mb_substr($path, 0, 255),
            'changes' => $events ? json_encode(array_map(fn ($e) => array_diff_key($e, ['label' => 1]), $events), JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR) : null,
            'request_data' => json_encode(self::requestData($request), JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR),
            'ip' => mb_substr((string) $request->ip(), 0, 45) ?: null,
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 255) ?: null,
            'created_at' => now(),
        ];
    }

    /** HTTP 2xx/3xx and, for JSON answers, no failure status (the panel APIs answer errors with "status": 0). */
    private static function succeeded(Response $response): bool
    {
        if ($response->getStatusCode() >= 400) {
            return false;
        }
        $type = (string) $response->headers->get('Content-Type');
        if (!str_contains($type, 'json')) {
            return true;
        }
        $body = json_decode((string) $response->getContent(), true);
        if (is_array($body) && array_key_exists('status', $body)) {
            return !in_array($body['status'], [0, false, '0', 'error', 'failed'], true);
        }
        return true;
    }

    private static function action(Request $request, string $tail, array $events): ?string
    {
        $all = $tail;
        if ($request->method() === 'DELETE' || preg_match(self::VERB_DELETE, $all)) {
            return 'delete';
        }
        if (preg_match(self::VERB_CREATE, $all)) {
            return $request->filled('id') || preg_match('/(^|\/)\d+(\/|$)/', $all) ? 'update' : 'create';
        }
        if (preg_match(self::VERB_UPDATE, $all) || $request->method() === 'PUT' || $request->method() === 'PATCH') {
            return 'update';
        }
        if ($events) {
            $actions = array_column($events, 'action');
            if (in_array('delete', $actions, true) && !in_array('create', $actions, true)) {
                return 'delete';
            }
            return in_array('create', $actions, true) && !in_array('update', $actions, true) ? 'create' : 'update';
        }
        // A write the permission map protects (settings pages post to their own path without a verb).
        return PanelPermissionMap::required($request) !== null ? 'update' : null;
    }

    /** The event that best describes the request: the first one with the same action, else the first. */
    private static function mainEvent(array $events, string $action): ?array
    {
        foreach ($events as $e) {
            if ($e['action'] === $action) {
                return $e;
            }
        }
        return $events[0] ?? null;
    }

    private static function module(array $segs): string
    {
        $parts = [$segs[0]];
        $second = $segs[1] ?? null;
        if ($second !== null && isset($segs[2]) && !ctype_digit($second)
            && !preg_match(self::VERB_CREATE, $second) && !preg_match(self::VERB_UPDATE, $second) && !preg_match(self::VERB_DELETE, $second)) {
            $parts[] = $second;
        }
        return implode('/', $parts);
    }

    private static function roleName($user): string
    {
        try {
            if (method_exists($user, 'isSellerUser') && $user->isSellerUser()) {
                $own = DB::table('roles')->where('id', $user->sellerRoleId())->value('name');
                return 'Seller staff' . ($own ? ' · ' . $own : '');
            }
            if ((int) $user->role_id === Role::$roleSeller) {
                return 'Seller (owner)';
            }
            $name = (string) optional($user->role)->name;
            if ($name === Role::$roleNameSuperAdmin && !empty($user->zone_ids)) {
                return 'Zone Super Admin';
            }
            return $name;
        } catch (\Throwable $e) {
            return '';
        }
    }

    private static function modelLabel(Model $model): string
    {
        $name = null;
        foreach (['name', 'title', 'question', 'username', 'store_name', 'label', 'promo_code', 'code', 'order_id', 'variable', 'email'] as $key) {
            $v = $model->getAttribute($key);
            if (is_string($v) && str_starts_with(ltrim($v), '{')) {
                $decoded = json_decode($v, true);
                $v = is_array($decoded) ? reset($decoded) : $v;
            } elseif (is_array($v)) {
                $v = reset($v);
            }
            if (is_scalar($v) && trim((string) $v) !== '') {
                $name = mb_substr(trim((string) $v), 0, 120);
                break;
            }
        }
        $label = \Illuminate\Support\Str::headline(class_basename($model)) . ' #' . $model->getKey();
        return $name !== null ? $label . ' · ' . $name : $label;
    }

    private static function value($value)
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d H:i:s');
        }
        if (is_array($value) || is_object($value)) {
            $value = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
        }
        if (is_string($value) && mb_strlen($value) > self::MAX_VALUE) {
            return mb_substr($value, 0, self::MAX_VALUE) . '…';
        }
        return $value;
    }

    /** Submitted fields: secrets masked, long values cut, files as "name (size KB)". */
    private static function requestData(Request $request): array
    {
        $count = 0;
        $walk = function ($data, int $depth) use (&$walk, &$count) {
            $out = [];
            foreach ($data as $key => $value) {
                if (++$count > self::MAX_REQUEST_KEYS) {
                    $out['…'] = 'more fields not shown';
                    break;
                }
                if (is_string($key) && preg_match(self::SECRET, $key)) {
                    $out[$key] = self::MASK;
                } elseif ($value instanceof UploadedFile) {
                    $out[$key] = 'file: ' . mb_substr($value->getClientOriginalName(), 0, 100) . ' (' . max(1, (int) round($value->getSize() / 1024)) . ' KB)';
                } elseif (is_array($value)) {
                    $out[$key] = $depth >= 3 ? self::value($value) : $walk($value, $depth + 1);
                } else {
                    $out[$key] = self::value($value);
                }
            }
            return $out;
        };
        return $walk(array_replace_recursive($request->all(), $request->allFiles()), 0);
    }
}
