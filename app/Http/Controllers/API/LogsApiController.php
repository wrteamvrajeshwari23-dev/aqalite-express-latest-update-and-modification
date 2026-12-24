<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\Setting;
use App\Services\LogFileService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * Date-wise application logs for the admin panel (Settings > System > Logs).
 * Every action needs a logged-in Super Admin (routes sit in the auth:api group), and nothing is shown in demo mode.
 */
class LogsApiController extends Controller
{
    public function __construct(private LogFileService $logs)
    {
    }

    /** Days that have logs (newest first) and the retention setting. Old days are pruned first. */
    public function index()
    {
        if ($denied = $this->denyUnlessSuperAdmin()) {
            return $denied;
        }

        $this->logs->prune();

        return CommonHelper::responseWithData([
            'dates' => $this->logs->dates(),
            'retention_days' => $this->logs->retentionDays(),
            'max_retention_days' => LogFileService::MAX_RETENTION_DAYS,
        ]);
    }

    /** Entries of one day: ?level=error&search=text&page=1&per_page=50 */
    public function entries(Request $request, string $date)
    {
        if ($denied = $this->denyUnlessSuperAdmin()) {
            return $denied;
        }
        if (!$this->logs->isValidDate($date)) {
            return CommonHelper::responseError(__('invalid_log_date'));
        }

        $page = max(1, (int) $request->input('page', 1));
        $perPage = min(200, max(10, (int) $request->input('per_page', 50)));
        $result = $this->logs->entries($date, $request->input('level'), $request->input('search'), $page, $perPage);

        return CommonHelper::responseWithData($result + ['date' => $date, 'page' => $page, 'per_page' => $perPage]);
    }

    public function download(string $date)
    {
        if ($denied = $this->denyUnlessSuperAdmin()) {
            return $denied;
        }
        $path = $this->logs->pathFor($date);
        if (!$path || !is_file($path)) {
            return CommonHelper::responseError(__('log_file_not_found'));
        }
        return response()->download($path, basename($path), ['Content-Type' => 'text/plain']);
    }

    public function delete(string $date)
    {
        if ($denied = $this->denyUnlessSuperAdmin()) {
            return $denied;
        }
        if (!$this->logs->delete($date)) {
            return CommonHelper::responseError(__('log_file_not_found'));
        }
        return CommonHelper::responseSuccess('log_deleted_successfully');
    }

    /** Save how many days of logs to keep (whole number 1-365), then delete older days right away. */
    public function saveSettings(Request $request)
    {
        if ($denied = $this->denyUnlessSuperAdmin()) {
            return $denied;
        }

        $max = LogFileService::MAX_RETENTION_DAYS;
        $validator = Validator::make($request->all(), [
            'retention_days' => ['required', 'regex:/^\d+$/', 'integer', 'min:1', "max:{$max}"],
        ], [
            'retention_days.required' => __('log_retention_days_required'),
            'retention_days.regex' => __('log_retention_days_whole_number'),
            'retention_days.integer' => __('log_retention_days_whole_number'),
            'retention_days.min' => __('log_retention_days_whole_number'),
            'retention_days.max' => __('log_retention_days_max'),
        ]);
        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }

        $days = (int) $request->retention_days;
        $setting = Setting::firstOrNew(['variable' => LogFileService::RETENTION_SETTING]);
        $setting->value = (string) $days;
        $setting->save();

        $deleted = $this->logs->prune($days);

        return CommonHelper::responseSuccessWithData('log_settings_saved_successfully', [
            'retention_days' => $days,
            'deleted_dates' => $deleted,
            'dates' => $this->logs->dates(),
        ]);
    }

    private function denyUnlessSuperAdmin()
    {
        // Demo mode: logs hold server paths, SQL and request data, so nobody sees them (the Super Admin included).
        if (isDemoModeOn()) {
            $message = __('logs_hidden_in_demo_text');
            if ($message === 'logs_hidden_in_demo_text') {
                $message = 'Logs are not available in the demo. They can contain private server details, so they are hidden here. Thank you for understanding.';
            }
            return response()->json(['status' => 0, 'message' => $message, 'data' => []], 403);
        }

        // The main Super Admin only: a zone Super Admin (admins.zone_ids) does not see logs of the whole store.
        $user = auth()->user();
        if (!$user || !\App\Support\AdminZones::isMainSuperAdmin($user)) {
            return response()->json(['status' => 0, 'message' => __('unauthorized'), 'data' => []], 403);
        }
        return null;
    }
}
