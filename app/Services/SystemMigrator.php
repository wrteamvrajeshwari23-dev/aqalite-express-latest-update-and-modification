<?php

namespace App\Services;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Database step of a system update: migrations + the seeders that keep roles, permissions and languages in sync. */
class SystemMigrator
{
    /**
     * Runs every step and logs each one. On failure the exact step, exception, file:line and the
     * artisan output so far are logged (and re-thrown as a RuntimeException carrying the same text,
     * which the migration route returns to the Super Admin).
     */
    public static function run(): void
    {
        // One update at a time: the seeders empty and refill tables, so two runs would break each other.
        // A file lock works with every cache driver and is released even if PHP dies.
        $lock = fopen(storage_path('framework/system-update.lock'), 'c');
        if ($lock && !flock($lock, LOCK_EX | LOCK_NB)) {
            fclose($lock);
            throw new \RuntimeException('The database update is already running. Wait a few minutes, then reload the page.');
        }

        // The updater runs inside an auth:api request, which switches the default guard to 'api'; roles,
        // permissions and the seeders all use 'web'. Pin it for the duration of the update.
        $previousGuard = config('auth.defaults.guard');
        config(['auth.defaults.guard' => 'web']);
        try {
            self::runSteps();
        } finally {
            config(['auth.defaults.guard' => $previousGuard]);
            if ($lock) {
                flock($lock, LOCK_UN);
                fclose($lock);
            }
        }
    }

    private static function runSteps(): void
    {
        self::step('migrate', 'migrate', ['--force' => true, '--no-interaction' => true]);

        // RoleSeeder truncates and reinserts the 4 fixed roles, so it is safe to run on every update
        // (PermissionSeeder needs those roles to exist).
        foreach (['RoleSeeder', 'PermissionCategoriesSeeder', 'PermissionSeeder', 'LanguageSeeder', 'NotificationTemplatesSeeder'] as $seeder) {
            self::step('seed ' . $seeder, 'db:seed', ['--class' => $seeder, '--force' => true, '--no-interaction' => true]);
        }
        Log::info('[SystemMigrator] database update finished');
    }

    private static function step(string $label, string $command, array $args): void
    {
        Log::info('[SystemMigrator] start: ' . $label);
        try {
            $code = Artisan::call($command, $args);
            $output = trim(Artisan::output());
            if ($code !== 0) {
                throw new \RuntimeException("exit code $code. Output: " . $output);
            }
            Log::info('[SystemMigrator] done: ' . $label, ['output' => $output]);
        } catch (Throwable $e) {
            $message = sprintf('[SystemMigrator] FAILED at "%s": %s: %s (%s:%d)', $label, get_class($e), $e->getMessage(), $e->getFile(), $e->getLine());
            Log::error($message, ['trace' => $e->getTraceAsString()]);
            error_log($message); // also reaches the web server / PHP error log if storage/logs is not writable
            throw new \RuntimeException($message, 0, $e);
        }
    }
}
