<?php

namespace App\Console\Commands;

use App\Models\ActivityLog;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

class PruneActivityLogs extends Command
{
    protected $signature = 'activity-logs:prune';
    protected $description = 'Delete admin and seller activity log entries older than the retention period (Logs > Admin activity).';

    public function handle(): int
    {
        if (!Schema::hasTable('activity_logs')) {
            return self::SUCCESS;
        }
        $days = ActivityLog::retentionDays();
        $deleted = ActivityLog::prune($days);
        $this->info("Deleted {$deleted} activity log entries older than {$days} days.");
        return self::SUCCESS;
    }
}
