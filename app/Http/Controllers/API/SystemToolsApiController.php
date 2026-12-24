<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Http\Middleware\BlockWritesInDemoMode;
use App\Services\CronJobsService;
use App\Services\DatabaseBackupService;
use App\Support\AdminZones;
use App\Support\PanelUser;
use Illuminate\Http\Request;

/**
 * Settings > System > Cron Jobs and Database Backup (routes/panel/system.php), plus the sidebar "Download Database".
 * Main Super Admin only (a zone Super Admin and custom roles are refused). In demo mode nothing here is available:
 * a backup holds every customer's data and "Run now" would change the shared demo.
 */
class SystemToolsApiController extends Controller
{
    public function __construct(private CronJobsService $cron, private DatabaseBackupService $backups)
    {
    }

    // ===== Cron jobs =====

    public function cronOverview()
    {
        if ($denied = $this->deny()) {
            return $denied;
        }
        return CommonHelper::responseWithData([
            'status' => $this->cron->status(),
            'setup' => $this->cron->setup(),
            'tasks' => $this->cron->tasks(),
            'jobs' => $this->cron->jobs(),
            'run_timeout' => CronJobsService::RUN_TIMEOUT,
            'run_all_id' => CronJobsService::RUN_ALL_ID,
            'queue_id' => CronJobsService::QUEUE_ID,
        ]);
    }

    /** POST id: a task id from cronOverview (or run_all_id / queue_id). Free text is never run. */
    public function cronRun(Request $request)
    {
        if ($denied = $this->deny(true)) {
            return $denied;
        }
        $id = (string) $request->input('id', '');
        if (!preg_match('/^[a-z0-9-]{1,40}$/', $id)) {
            return CommonHelper::responseError('This task is not in the schedule.');
        }
        $result = $this->cron->run($id);
        if ($result === null) {
            return CommonHelper::responseError('This task is not in the schedule.');
        }
        return response()->json([
            'status' => $result['ok'] ? 1 : 0,
            'message' => $result['ok'] ? 'Task finished.' : 'Task did not finish successfully.',
            'data' => $result + ['status' => $this->cron->status()],
        ]);
    }

    // ===== Database backup =====

    public function backupList()
    {
        if ($denied = $this->deny()) {
            return $denied;
        }
        return CommonHelper::responseWithData([
            'backups' => $this->backups->list(),
            'max_backups' => DatabaseBackupService::MAX_BACKUPS,
            'gzip' => function_exists('gzopen'),
        ]);
    }

    public function backupCreate()
    {
        if ($denied = $this->deny(true)) {
            return $denied;
        }
        try {
            $file = $this->backups->create();
        } catch (\Throwable $e) {
            report($e);
            return CommonHelper::responseError('Could not create the backup: ' . $e->getMessage());
        }
        return CommonHelper::responseSuccessWithData('Backup created.', [
            'backup' => $file,
            'backups' => $this->backups->list(),
        ]);
    }

    public function backupDownload(Request $request)
    {
        // Demo mode: the shared demo warning (the demo middleware already refuses it first).
        if ($denied = $this->deny(true)) {
            return $denied;
        }
        $path = $this->backups->pathFor((string) $request->query('file', ''));
        if (!$path) {
            return response()->json(['status' => 0, 'message' => 'Backup not found.', 'data' => []], 404);
        }
        $name = basename($path);
        return response()->download($path, $name, [
            'Content-Type' => str_ends_with($name, '.gz') ? 'application/gzip' : 'application/sql',
            'Cache-Control' => 'no-store',
        ]);
    }

    public function backupDelete(Request $request)
    {
        if ($denied = $this->deny(true)) {
            return $denied;
        }
        if (!$this->backups->delete((string) $request->input('file', ''))) {
            return CommonHelper::responseError('Backup not found.');
        }
        return CommonHelper::responseSuccessWithData('Backup deleted.', ['backups' => $this->backups->list()]);
    }

    /**
     * Sidebar "Download Database": a fresh .sql dump streamed straight to the browser (nothing is kept on the server).
     * Main Super Admin, or an admin-side role holding database_backup_download that is not limited to zones.
     */
    public function downloadNow()
    {
        if (isDemoModeOn()) {
            return BlockWritesInDemoMode::refusal();
        }
        $user = auth()->user();
        $allowed = $user && (AdminZones::isMainSuperAdmin($user)
            || (PanelUser::isAdminStaff($user) && (int) $user->role_id !== \App\Models\Role::$roleSuperAdmin
                && !AdminZones::decode($user->zone_ids ?? null) && PanelUser::can('database_backup_download', $user)));
        if (!$allowed) {
            return response()->json(['status' => 0, 'message' => __('unauthorized'), 'data' => []], 403);
        }
        $name = $this->backups->downloadName();
        $response = response()->streamDownload(function () {
            $this->backups->dump(function (string $chunk) {
                echo $chunk;
                if (ob_get_level() > 0) {
                    @ob_flush();
                }
                flush();
            });
        }, $name, ['Content-Type' => 'application/sql', 'Cache-Control' => 'no-store']);
        // Quoted: the sidebar reads the name with /filename="(.+?)"/.
        $response->headers->set('Content-Disposition', 'attachment; filename="' . $name . '"');
        return $response;
    }

    /** Main Super Admin only; demo mode refuses everything (writes with the shared demo refusal). */
    private function deny(bool $write = false)
    {
        if (isDemoModeOn()) {
            if ($write) {
                return BlockWritesInDemoMode::refusal();
            }
            return response()->json(['status' => 0, 'message' => 'Not available in the demo.', 'data' => ['demo' => true]], 403);
        }
        $user = auth()->user();
        if (!$user || !AdminZones::isMainSuperAdmin($user)) {
            return response()->json(['status' => 0, 'message' => __('unauthorized'), 'data' => []], 403);
        }
        return null;
    }
}
