<?php

namespace App\Console\Commands;

use App\Helpers\MediaStorage;
use App\Models\Setting;
use Illuminate\Console\Command;

class SyncMediaToExternal extends Command
{
    protected $signature = 'media:sync-to-external {--dry-run : List files that would be copied without copying}';
    protected $description = 'Copy files from local storage/app/public to the external storage bucket (keeps local copies)';

    public function handle(): int
    {
        if (!MediaStorage::isConfigured()) {
            $this->error('External storage is not configured. Save credentials in Settings > External Storage first.');
            return self::FAILURE;
        }

        $local = MediaStorage::local();
        $external = MediaStorage::external();
        $dry = (bool) $this->option('dry-run');

        $copied = $skipped = $failed = 0;
        foreach ($local->allFiles() as $path) {
            if (str_starts_with(basename($path), '.')) {
                continue;
            }
            try {
                if ($external->exists($path)) {
                    $skipped++;
                    continue;
                }
                if ($dry) {
                    $this->line('would copy ' . $path);
                } else {
                    $stream = $local->readStream($path);
                    $external->writeStream($path, $stream);
                    if (is_resource($stream)) {
                        fclose($stream);
                    }
                }
                $copied++;
            } catch (\Throwable $e) {
                $failed++;
                $this->warn("failed {$path}: " . strtok($e->getMessage(), "\n"));
            }
        }

        $this->info(($dry ? 'Dry run: ' : '') . "copied {$copied}, already there {$skipped}, failed {$failed}");

        // Once every local file is in the bucket, URLs can stop falling back to local copies.
        if (!$dry) {
            Setting::set_value('external_storage_synced', $failed === 0 ? 1 : 0);
        }
        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
