<?php

namespace App\Support;

use Closure;
use Illuminate\Support\Facades\Cache;

/**
 * Runs slow work (SMTP, Firebase, SMS gateways) outside the request.
 *
 * - A queue worker is running (QUEUE_CONNECTION is not "sync" and the worker or the scheduler checked in within the
 *   last 3 minutes): the job goes onto the named queue and a worker sends it.
 * - Already inside a queue job: run it now (the worker is the background; "after the response" would mean "when this
 *   worker exits").
 * - No worker, web request: the job is stored in the database queue and a one-off `queue:work --stop-when-empty`
 *   process is started once the response is out, so the request never runs push / mail / SMS itself. Before, that work
 *   ran in the web process after the response: under `php artisan serve` (one request at a time) or busy PHP-FPM/Apache
 *   workers the next click waited behind it. Turn off with BACKGROUND_SPAWN_WORKER=false.
 * - Spawning not possible (exec disabled, Windows, no jobs table): after the response, as before.
 *
 * Queues, most urgent first: high, notifications, mail, sms, default (see Console\Kernel).
 * Jobs must carry plain values (ids, strings, arrays), never request(), auth() or unsaved models.
 */
class Background
{
    public const HIGH = 'high';
    public const NOTIFICATIONS = 'notifications';
    public const MAIL = 'mail';
    public const SMS = 'sms';
    public const DEFAULT = 'default';

    /** Cache key the worker writes on every loop (AppServiceProvider). */
    public const WORKER_HEARTBEAT = 'queue_worker_last_seen';

    /** Set when a one-off worker is started, cleared by that worker's first loop. */
    public const SPAWN_UNCONFIRMED = 'background_spawn_unconfirmed';

    /** Environment marker of a one-off worker: it must not report itself as a permanent worker. */
    public const SPAWNED_ENV = 'BACKGROUND_SPAWNED_WORKER';

    public static function workerAlive(): bool
    {
        if (config('queue.default') === 'sync') {
            return false;
        }
        foreach ([self::WORKER_HEARTBEAT, 'scheduler_last_run'] as $key) {
            $seen = Cache::get($key);
            if ($seen && now()->diffInSeconds(\Carbon\Carbon::parse($seen), true) <= 180) {
                return true;
            }
        }
        return false;
    }

    /** True while a queue worker is running a job (set by AppServiceProvider's Queue::before / after hooks). */
    public static bool $inWorker = false;

    /** A detached worker is already booked to start when this request ends. */
    private static bool $spawnBooked = false;

    /** Queue a job object (ShouldQueue) on the given queue, or run it after the response. */
    public static function job(object $job, string $queue = self::DEFAULT): void
    {
        self::send($job, $queue);
    }

    /**
     * Queue a closure. Everything it captures is serialised: capture ids, plain values or saved models (models are
     * stored as their id and fetched again in the worker, with the relations that were loaded).
     */
    public static function call(Closure $work, string $queue = self::DEFAULT): void
    {
        self::send($work, $queue);
    }

    private static function send(object $work, string $queue): void
    {
        if (self::workerAlive()) {
            dispatch($work)->onQueue($queue);
            return;
        }
        if (self::$inWorker) {
            rescue(fn () => dispatch_sync($work), report: true);
            return;
        }
        if (self::canSpawnWorker()) {
            try {
                dispatch($work)->onConnection('database')->onQueue($queue);
                self::bookWorker();
                return;
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('[Background] database queue unavailable, running after the response: ' . $e->getMessage());
            }
        }
        dispatch($work)->afterResponse();
    }

    private static function canSpawnWorker(): bool
    {
        static $can = null;
        if ($can !== null) {
            return $can;
        }
        if (app()->runningInConsole() || app()->runningUnitTests() || !filter_var(env('BACKGROUND_SPAWN_WORKER', true), FILTER_VALIDATE_BOOLEAN)
            || DIRECTORY_SEPARATOR !== '/' || !function_exists('exec')
            || in_array('exec', array_map('trim', explode(',', (string) ini_get('disable_functions'))), true)
            || !config('queue.connections.database')) {
            return $can = false;
        }
        $can = (bool) Cache::remember('background_jobs_table_ok', 3600, fn () => \Illuminate\Support\Facades\Schema::hasTable(config('queue.connections.database.table', 'jobs')) ? 1 : 0)
            && self::phpBinary() !== null && !self::spawnBroken();
        return $can;
    }

    /**
     * A started worker confirms itself on its first loop (AppServiceProvider). Not confirmed within a minute: it could
     * not start here (wrong PHP binary, missing extension...), so jobs run after the response again for 10 minutes.
     */
    private static function spawnBroken(): bool
    {
        if (Cache::has('background_spawn_broken')) {
            return true;
        }
        $pendingSince = Cache::get(self::SPAWN_UNCONFIRMED);
        if ($pendingSince && time() - (int) $pendingSince > 60) {
            Cache::forget(self::SPAWN_UNCONFIRMED);
            Cache::put('background_spawn_broken', 1, 600);
            \Illuminate\Support\Facades\Log::error('[Background] a started queue worker never ran (PHP binary: ' . self::phpBinary()
                . '). Notifications run after the response for the next 10 minutes. Set up the cron / queue worker, or BACKGROUND_SPAWN_WORKER=false.');
            return true;
        }
        return false;
    }

    private static function phpBinary(): ?string
    {
        static $bin = false;
        if ($bin === false) {
            $found = (new \Symfony\Component\Process\PhpExecutableFinder())->find(false);
            // Under PHP-FPM / mod_php the finder may return the FPM or Apache binary, which can't run artisan.
            $bin = ($found && !preg_match('/(fpm|httpd|apache)/i', basename($found)) && is_executable($found)) ? $found : null;
        }
        return $bin;
    }

    /** Start one worker per request, after the response (and any open DB transaction) has finished. */
    private static function bookWorker(): void
    {
        if (self::$spawnBooked) {
            return;
        }
        self::$spawnBooked = true;
        app()->terminating(function () {
            self::$spawnBooked = false;
            // The whole group is redirected: with "cd x && cmd > /dev/null &" the backgrounded subshell keeps PHP's output pipe
            // open and exec() waits until the worker exits.
            $cmd = sprintf(
                '(cd %s && exec env ' . self::SPAWNED_ENV . '=1 nohup %s artisan queue:work database --queue=%s --stop-when-empty --max-time=300 --tries=3 --backoff=60,300) > /dev/null 2>&1 < /dev/null &',
                escapeshellarg(base_path()), escapeshellarg(self::phpBinary()), escapeshellarg(self::queues())
            );
            Cache::add(self::SPAWN_UNCONFIRMED, time(), 3600);
            try {
                exec($cmd);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::error('[Background] could not start a queue worker: ' . $e->getMessage());
            }
        });
    }

    /** Queues the cron worker processes, in priority order. */
    public static function queues(): string
    {
        return implode(',', [self::HIGH, self::NOTIFICATIONS, self::MAIL, self::SMS, self::DEFAULT]);
    }
}
