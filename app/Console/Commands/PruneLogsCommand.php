<?php

namespace App\Console\Commands;

use App\Services\LogFileService;
use Illuminate\Console\Command;

/**
 * Keep only the last N days of daily log files (Settings > Logs > "Keep logs for").
 * Scheduled daily in App\Console\Kernel; also runs when the Logs page opens or the setting is saved.
 */
class PruneLogsCommand extends Command
{
    protected $signature = 'logs:prune';

    protected $description = 'Delete daily log files older than the "keep logs for" setting';

    public function handle(LogFileService $logs): int
    {
        $deleted = $logs->prune();
        $this->info('Keeping ' . $logs->retentionDays() . ' day(s) of logs. Deleted: ' . ($deleted ? implode(', ', $deleted) : 'none'));
        return self::SUCCESS;
    }
}
