<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Role;
use App\Models\Setting;
use App\Support\AdminZones;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * Activity log pages (rows written by App\Support\ActivityRecorder):
 *  - Admin panel, Logs > Admin activity: panel "admin" rows. Main Super Admin only (not zone Super Admins), and not in
 *    demo mode (same rule as the system logs). Also sets how many days rows are kept (for both panels).
 *  - Seller panel, Activity log: that store's rows (the owner and its staff logins). The store owner only.
 */
class ActivityLogApiController extends Controller
{
    private const ACTIONS = ['create', 'update', 'delete', 'login', 'login_fail'];

    public function list(Request $request)
    {
        if ($denied = $this->denyUnlessMainSuperAdmin()) {
            return $denied;
        }
        return $this->listFor($request, ActivityLog::query()->where('panel', 'admin'));
    }

    public function meta()
    {
        if ($denied = $this->denyUnlessMainSuperAdmin()) {
            return $denied;
        }
        return CommonHelper::responseWithData($this->metaFor(ActivityLog::query()->where('panel', 'admin')) + [
            'retention_days' => ActivityLog::retentionDays(),
            'max_retention_days' => ActivityLog::MAX_RETENTION_DAYS,
        ]);
    }

    public function saveSettings(Request $request)
    {
        if ($denied = $this->denyUnlessMainSuperAdmin()) {
            return $denied;
        }
        $max = ActivityLog::MAX_RETENTION_DAYS;
        $validator = Validator::make($request->all(), [
            'retention_days' => ['required', 'regex:/^\d+$/', 'integer', 'min:1', "max:{$max}"],
        ], [
            'retention_days.required' => __('log_retention_days_required'),
            'retention_days.regex' => __('log_retention_days_whole_number'),
            'retention_days.integer' => __('log_retention_days_whole_number'),
            'retention_days.min' => __('log_retention_days_whole_number'),
            'retention_days.max' => str_replace([':max', '{max}'], (string) $max, __('activity_log_retention_days_max') !== 'activity_log_retention_days_max'
                ? __('activity_log_retention_days_max') : 'Keep logs for at most :max days.'),
        ]);
        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }
        $days = (int) $request->retention_days;
        $setting = Setting::firstOrNew(['variable' => ActivityLog::RETENTION_SETTING]);
        $setting->value = (string) $days;
        $setting->save();
        $deleted = ActivityLog::prune($days);

        return CommonHelper::responseSuccessWithData('activity_log_settings_saved', ['retention_days' => $days, 'deleted' => $deleted]);
    }

    /** Clear Logs: deletes admin activity older than 7 / 30 / 90 days, or everything (0). Main Super Admin only. */
    public function destroy(Request $request)
    {
        if ($denied = $this->denyUnlessMainSuperAdmin()) {
            return $denied;
        }
        return $this->clearFor($request, ActivityLog::query()->where('panel', 'admin'));
    }

    public function sellerList(Request $request)
    {
        if ($denied = $this->denyInDemo()) {
            return $denied;
        }
        if (!$sellerId = $this->ownStoreId()) {
            return response()->json(['status' => 0, 'message' => __('unauthorized'), 'data' => []], 403);
        }
        return $this->listFor($request, ActivityLog::query()->where('panel', 'seller')->where('seller_id', $sellerId));
    }

    /** Clear Logs: deletes the store's activity older than 7 / 30 / 90 days, or everything (0). Store owner only. */
    public function sellerDestroy(Request $request)
    {
        if ($denied = $this->denyInDemo()) {
            return $denied;
        }
        if (!$sellerId = $this->ownStoreId()) {
            return response()->json(['status' => 0, 'message' => __('unauthorized'), 'data' => []], 403);
        }
        return $this->clearFor($request, ActivityLog::query()->where('panel', 'seller')->where('seller_id', $sellerId));
    }

    public function sellerMeta()
    {
        if ($denied = $this->denyInDemo()) {
            return $denied;
        }
        if (!$sellerId = $this->ownStoreId()) {
            return response()->json(['status' => 0, 'message' => __('unauthorized'), 'data' => []], 403);
        }
        return CommonHelper::responseWithData($this->metaFor(ActivityLog::query()->where('panel', 'seller')->where('seller_id', $sellerId)) + [
            'retention_days' => ActivityLog::retentionDays(),
        ]);
    }

    private function clearFor(Request $request, $query)
    {
        $validator = Validator::make($request->all(), ['older_than_days' => 'required|in:0,7,30,90']);
        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }
        $days = (int) $request->older_than_days;
        if ($days > 0) {
            $query->where('created_at', '<', now()->subDays($days));
        }
        $deleted = $query->delete();

        return CommonHelper::responseSuccessWithData('activity_log_deleted', ['deleted' => $deleted]);
    }

    /** Validates the filter inputs and applies them to the query; returns an error response or null. */
    private function applyFilters(Request $request, $query)
    {
        $validator = Validator::make($request->all(), [
            'action' => 'nullable|in:' . implode(',', self::ACTIONS),
            'module' => 'nullable|string|max:100',
            'admin_id' => 'nullable|integer|min:1',
            'search' => 'nullable|string|max:100',
            'date_from' => 'nullable|date_format:Y-m-d',
            'date_to' => 'nullable|date_format:Y-m-d',
            'page' => 'nullable|integer|min:1',
            'per_page' => 'nullable|integer|min:5|max:100',
        ]);
        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }

        if ($request->filled('action')) {
            $query->where('action', $request->action);
        }
        if ($request->filled('module')) {
            $query->where('module', $request->module);
        }
        if ($request->filled('admin_id')) {
            $query->where('admin_id', (int) $request->admin_id);
        }
        if ($request->filled('date_from')) {
            $query->where('created_at', '>=', $request->date_from . ' 00:00:00');
        }
        if ($request->filled('date_to')) {
            $query->where('created_at', '<=', $request->date_to . ' 23:59:59');
        }
        if ($request->filled('search')) {
            $like = '%' . addcslashes($request->search, '%_\\') . '%';
            $query->where(function ($q) use ($like) {
                $q->where('user_name', 'like', $like)->orWhere('user_email', 'like', $like)
                    ->orWhere('record_label', 'like', $like)->orWhere('record_id', 'like', $like)
                    ->orWhere('module', 'like', $like)->orWhere('path', 'like', $like);
            });
        }

        return null;
    }

    private function listFor(Request $request, $query)
    {
        if ($error = $this->applyFilters($request, $query)) {
            return $error;
        }

        $perPage = (int) $request->input('per_page', 25);
        $page = (int) $request->input('page', 1);
        $total = (clone $query)->count();
        $rows = $query->orderByDesc('created_at')->orderByDesc('id')->forPage($page, $perPage)
            ->get(['id', 'admin_id', 'user_name', 'user_email', 'role_name', 'action', 'module', 'record_id', 'record_label',
                'method', 'path', 'changes', 'request_data', 'ip', 'user_agent', 'created_at']);

        return CommonHelper::responseWithData([
            'rows' => $rows->map(fn ($r) => [
                'id' => $r->id,
                'admin_id' => $r->admin_id,
                'user_name' => $r->user_name,
                'user_email' => $r->user_email,
                'role_name' => $r->role_name,
                'action' => $r->action,
                'module' => $r->module,
                'record_id' => $r->record_id,
                'record_label' => $r->record_label,
                'method' => $r->method,
                'path' => $r->path,
                'changes' => $r->changes ?: [],
                'request_data' => $r->request_data ?: [],
                'ip' => $r->ip,
                'user_agent' => $r->user_agent,
                'created_at' => optional($r->created_at)->toIso8601String(),
            ])->values(),
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
        ]);
    }

    /** People and modules that appear in the log (for the filters). */
    private function metaFor($query): array
    {
        $users = (clone $query)->whereNotNull('admin_id')
            ->selectRaw('admin_id, MAX(user_name) as user_name, MAX(user_email) as user_email, MAX(created_at) as last_at')
            ->groupBy('admin_id')->orderByDesc('last_at')->limit(300)->get()
            ->map(fn ($u) => ['admin_id' => (int) $u->admin_id, 'user_name' => $u->user_name, 'user_email' => $u->user_email])->values();
        $modules = (clone $query)->distinct()->orderBy('module')->limit(300)->pluck('module')->values();
        return ['users' => $users, 'modules' => $modules];
    }

    /** Seller activity log in demo mode: hidden (it holds visitors' sign-ins, e-mails, IP addresses and what they typed). */
    private function denyInDemo()
    {
        if (!isDemoModeOn()) {
            return null;
        }
        $message = __('activity_log_hidden_in_demo_text');
        if ($message === 'activity_log_hidden_in_demo_text') {
            $message = 'The activity log is not available in the demo. It records visitors\' sign-ins and actions, so it is hidden here. Thank you for understanding.';
        }
        return response()->json(['status' => 0, 'message' => $message, 'data' => []], 403);
    }

    private function denyUnlessMainSuperAdmin()
    {
        if (isDemoModeOn()) {
            $message = __('logs_hidden_in_demo_text');
            if ($message === 'logs_hidden_in_demo_text') {
                $message = 'Logs are not available in the demo. They can contain private server details, so they are hidden here. Thank you for understanding.';
            }
            return response()->json(['status' => 0, 'message' => $message, 'data' => []], 403);
        }
        if (!AdminZones::isMainSuperAdmin(auth()->user())) {
            return response()->json(['status' => 0, 'message' => __('unauthorized'), 'data' => []], 403);
        }
        return null;
    }

    /** The store of a seller owner login (not its staff logins), else null. */
    private function ownStoreId(): ?int
    {
        $user = auth()->user();
        if (!$user || (int) $user->role_id !== Role::$roleSeller || (method_exists($user, 'isSellerUser') && $user->isSellerUser())) {
            return null;
        }
        return optional($user->seller)->id ?: null;
    }
}
