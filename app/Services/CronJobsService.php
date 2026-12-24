<?php

namespace App\Services;

use App\Support\Background;
use Illuminate\Console\Application as ConsoleApplication;
use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * Settings > System > Cron Jobs: the real schedule of App\Console\Kernel, setup commands built for this server,
 * and "Run now" for tasks that are in the schedule (nothing else can be run: the id is looked up in the schedule).
 */
class CronJobsService
{
    /** Seconds a "Run now" may take before it is stopped. */
    public const RUN_TIMEOUT = 120;

    /** Plain-English description per scheduled command (falls back to the command's own description). */
    private const DESCRIPTIONS = [
        'scheduler-heartbeat' => 'Records that the scheduler is running (shown on this page and on System Status).',
        'cart:notification' => 'Sends abandoned-cart reminder notifications that are due.',
        'sellers:credit-earnings' => 'Credits delivered order items to seller wallets and ends expired seller subscriptions.',
        'stock-alerts:scan' => 'Sends back-in-stock and price-drop alerts to customers who asked for them.',
        'chat:ai-tag' => 'Tags recent customer chats by topic with AI (only when AI and chat AI are on).',
        'promo:credit-cashback' => 'Credits promo code cashback to customer wallets once the return period is over.',
        'rewards:sync' => 'Expires, unlocks and voids spin-the-wheel spins and scratch cards to match their orders.',
        'queue:work' => 'Processes queued jobs (push notifications, emails, SMS) when no queue worker is running.',
        'popup:update-status' => 'Turns popup offers on or off by their start and end dates.',
        'logs:prune' => 'Deletes log files older than the "Keep logs for" setting (Settings > Logs).',
        'activity-logs:prune' => 'Deletes admin activity entries older than their retention period.',
        'home-layout:run-schedule' => 'Publishes scheduled home page drafts and switches closed home pages to their alternates.',
        'shipping:sync-tracking' => 'Refreshes Shiprocket tracking of open shipments and moves their orders along.',
        'plugins:verify-licences' => 'Checks the purchase codes of installed add-ons again.',
        'auto-assign:sweep-timeouts' => 'Expires unanswered delivery boy offers and moves auto-assign to the next round.',
        'echopay:sync' => 'Confirms EchoPay payments the customer did not come back from.',
        'orders:expire-pending' => 'Cancels unpaid online orders after the pending-order time and returns their stock.',
        'users:prune-unverified' => 'Removes email accounts never verified within 7 days (and with no orders).',
        'panel:notify-low-stock' => 'Sends one low-stock bell notification to admin staff and each seller.',
        'panel:send-scheduled-reports' => 'E-mails the daily and weekly scheduled reports that are due.',
    ];

    /** Short description per job class in app/Jobs (falls back to the class name in words). */
    private const JOBS = [
        'ProcessReferralBonusAfterReturnPeriod' => 'Credits the referral bonus once the referred order\'s return period is over.',
        'SendBulkEmailJob' => 'Admin "Send Email": mails the chosen customers, 200 at a time.',
        'SendBulkPushJob' => 'Admin "Send notification": pushes to many devices, 500 tokens at a time.',
        'SendCartNotification' => 'Sends abandoned-cart reminder notifications.',
        'SendCartRemindersJob' => '"Send reminder" on Abandoned Carts: reminds up to 200 customers per job.',
        'SendEmailJob' => 'Order emails (placed, status changes) to the customer.',
        'SendMailJob' => 'One email through the store SMTP settings.',
        'SendOrderNotificationsJob' => 'Order notifications to the customer, seller and admin.',
        'SendProductRequestNotificationJob' => 'Notifies a customer about their product request.',
        'SendPushJob' => 'One push notification to a few devices.',
        'SendSmsJob' => 'One SMS through the active SMS gateway.',
        'SendStockAlertsJob' => 'Sends up to 200 back-in-stock / price-drop alerts.',
    ];

    public const RUN_ALL_ID = 'schedule-run';
    public const QUEUE_ID = 'process-queue';

    /** PHP CLI binary for commands shown to the admin (never the FPM / Apache binary). */
    public function phpBinary(): string
    {
        $candidates = [];
        $found = (new PhpExecutableFinder())->find(false);
        $which = (new ExecutableFinder())->find('php');
        // Same binary reachable through PATH (e.g. /usr/bin/php -> /usr/bin/php8.3): show the stable PATH name, which
        // keeps working after a PHP upgrade.
        if ($found && $which && @realpath($found) === @realpath($which)) {
            $found = $which;
        }
        if ($found) {
            $candidates[] = $found;
        }
        $candidates[] = PHP_BINDIR . DIRECTORY_SEPARATOR . 'php';
        if ($which) {
            $candidates[] = $which;
        }
        foreach ($candidates as $bin) {
            if (!preg_match('/(fpm|httpd|apache|cgi)/i', basename($bin)) && @is_executable($bin)) {
                return $bin;
            }
        }
        return 'php';
    }

    public function status(): array
    {
        $last = Cache::get('scheduler_last_run');
        $lastAt = $last ? \Carbon\Carbon::parse($last) : null;
        $driver = (string) config('queue.default');
        $jobsTable = config('queue.connections.database.table', 'jobs');
        return [
            'cron_active' => $lastAt !== null && $lastAt->diffInMinutes(now(), true) <= 5,
            'last_heartbeat' => $lastAt?->toDateTimeString(),
            'last_heartbeat_human' => $lastAt?->diffForHumans(),
            'queue_driver' => $driver,
            'worker_alive' => Background::workerAlive(),
            'pending_jobs' => Schema::hasTable($jobsTable) ? DB::table($jobsTable)->count() : null,
            'failed_jobs' => Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->count() : null,
        ];
    }

    public function setup(): array
    {
        $php = $this->phpBinary();
        $base = base_path();
        $queues = Background::queues();
        $artisan = $base . DIRECTORY_SEPARATOR . 'artisan';
        $worker = "{$php} {$artisan} queue:work --queue={$queues} --sleep=3 --tries=3 --max-time=3600";
        $user = function_exists('posix_getpwuid') && function_exists('posix_geteuid') ? (posix_getpwuid(posix_geteuid())['name'] ?? 'www-data') : 'www-data';
        $logs = storage_path('logs/worker.log');
        $supervisor = "[program:emarket-worker]\n"
            . "process_name=%(program_name)s_%(process_num)02d\n"
            . "command={$worker}\n"
            . "autostart=true\nautorestart=true\nstopasgroup=true\nkillasgroup=true\n"
            . "user={$user}\nnumprocs=1\nredirect_stderr=true\n"
            . "stdout_logfile={$logs}\nstopwaitsecs=3600\n";
        return [
            'php_binary' => $php,
            'base_path' => $base,
            'crontab' => "* * * * * cd {$base} && {$php} artisan schedule:run >> /dev/null 2>&1",
            'panel_command' => "cd {$base} && {$php} artisan schedule:run >> /dev/null 2>&1",
            'panel_php_command' => "{$php} {$artisan} schedule:run",
            'artisan_path' => $artisan,
            'worker' => $worker,
            'supervisor' => $supervisor,
            'queue_restart' => "{$php} {$artisan} queue:restart",
            'queues' => $queues,
        ];
    }

    /** Scheduled tasks of App\Console\Kernel, with an id used by "Run now". */
    public function tasks(): array
    {
        $tasks = [];
        foreach ($this->events() as $id => $event) {
            $name = $this->commandName($event);
            $tasks[] = [
                'id' => $id,
                'command' => $name,
                'full_command' => $event instanceof CallbackEvent ? $name : $this->artisanArgs($event),
                'description' => $this->describe($event, $name),
                'expression' => $event->expression,
                'frequency' => $this->humanExpression($event->expression),
                'next_run' => $this->nextRun($event),
                'without_overlapping' => (bool) $event->withoutOverlapping,
                'running' => $event->withoutOverlapping && $this->isRunning($event),
                // The heartbeat only records "the cron ran": running it by hand would show the cron as Active when it is not.
                'runnable' => !$event instanceof CallbackEvent,
            ];
        }
        return $tasks;
    }

    public function jobs(): array
    {
        $jobs = [];
        foreach (glob(app_path('Jobs') . '/*.php') ?: [] as $file) {
            $class = basename($file, '.php');
            $jobs[] = [
                'class' => $class,
                'description' => self::JOBS[$class] ?? trim(preg_replace('/(?<!^)[A-Z]/', ' $0', preg_replace('/Job$/', '', $class))) . '.',
            ];
        }
        return $jobs;
    }

    /**
     * Run one scheduled task, "run all due tasks" or "process queued jobs". $id must match an id of tasks() or one of
     * the two fixed ids; anything else is refused (null).
     *
     * @return array{ok:bool,output:string,duration:float,exit_code:int|null}|null
     */
    public function run(string $id): ?array
    {
        if ($id === self::RUN_ALL_ID) {
            return $this->runArtisan('schedule:run');
        }
        if ($id === self::QUEUE_ID) {
            $connection = config('queue.default') === 'sync' ? 'database' : config('queue.default');
            return $this->runArtisan('queue:work ' . $connection . ' --queue=' . Background::queues()
                . ' --stop-when-empty --max-time=60 --tries=3', true);
        }
        $events = $this->events();
        if (!isset($events[$id])) {
            return null;
        }
        $event = $events[$id];
        if ($event->withoutOverlapping && $this->isRunning($event)) {
            return ['ok' => false, 'output' => 'This task is running right now. Try again when it has finished.', 'duration' => 0.0, 'exit_code' => null];
        }
        if ($event instanceof CallbackEvent) {
            return null;
        }
        $args = $this->artisanArgs($event);
        return $this->runArtisan($args, str_starts_with($args, 'queue:work'));
    }

    /**
     * Runs "php artisan <args>" in its own process (so it can be stopped after RUN_TIMEOUT and a queue worker does not
     * run inside this web request). Falls back to Artisan::call when no PHP CLI binary or proc_open is available.
     */
    private function runArtisan(string $args, bool $isWorker = false): array
    {
        @set_time_limit(self::RUN_TIMEOUT + 30);
        $start = microtime(true);
        $php = $this->phpBinary();
        if (function_exists('proc_open') && $php !== 'php') {
            $process = Process::fromShellCommandline(
                escapeshellarg($php) . ' artisan ' . $args . ' --no-interaction --no-ansi',
                base_path(),
                // A worker started here exits when the queue is empty: it must not report itself as a permanent worker.
                $isWorker ? [Background::SPAWNED_ENV => '1'] : null,
                null,
                self::RUN_TIMEOUT
            );
            try {
                $process->run();
                $output = $process->getOutput() . $process->getErrorOutput();
                $code = $process->getExitCode();
            } catch (\Symfony\Component\Process\Exception\ProcessTimedOutException $e) {
                return ['ok' => false, 'output' => $this->trim($process->getOutput()) . "\nStopped after " . self::RUN_TIMEOUT . ' seconds.', 'duration' => round(microtime(true) - $start, 2), 'exit_code' => null];
            } catch (\Throwable $e) {
                return ['ok' => false, 'output' => $e->getMessage(), 'duration' => round(microtime(true) - $start, 2), 'exit_code' => null];
            }
            return ['ok' => $code === 0, 'output' => $this->trim($output), 'duration' => round(microtime(true) - $start, 2), 'exit_code' => $code];
        }

        try {
            $code = Artisan::call($args);
            $output = Artisan::output();
        } catch (\Throwable $e) {
            return ['ok' => false, 'output' => $e->getMessage(), 'duration' => round(microtime(true) - $start, 2), 'exit_code' => 1];
        }
        return ['ok' => $code === 0, 'output' => $this->trim($output), 'duration' => round(microtime(true) - $start, 2), 'exit_code' => $code];
    }

    private function trim(string $output): string
    {
        $output = trim(preg_replace('/\e\[[\d;]*m/', '', $output));
        if (mb_strlen($output) > 4000) {
            $output = '…' . mb_substr($output, -4000);
        }
        return $output === '' ? 'Done (no output).' : $output;
    }

    /** @return array<string, Event> keyed by a stable id (hash of the command and expression) */
    private function events(): array
    {
        $schedule = new Schedule(config('app.timezone'));
        $kernel = app(\Illuminate\Contracts\Console\Kernel::class);
        // The console Kernel's protected schedule() fills our own Schedule instance (no side effects: nothing runs).
        (function (Schedule $s) {
            $this->schedule($s);
        })->call($kernel, $schedule);

        $events = [];
        foreach ($schedule->events() as $event) {
            $key = ($event instanceof CallbackEvent ? 'cb:' . $event->description : $this->artisanArgs($event)) . '|' . $event->expression;
            $events[substr(sha1($key), 0, 12)] = $event;
        }
        return $events;
    }

    /** "cart:notification --x" from "'php' 'artisan' cart:notification --x". */
    private function artisanArgs(Event $event): string
    {
        $prefix = trim(ConsoleApplication::formatCommandString(''));
        $command = (string) $event->command;
        return trim(str_starts_with($command, $prefix) ? substr($command, strlen($prefix)) : $command);
    }

    private function commandName(Event $event): string
    {
        if ($event instanceof CallbackEvent) {
            return $event->description ?: 'closure';
        }
        return strtok($this->artisanArgs($event), ' ') ?: '';
    }

    private function describe(Event $event, string $name): string
    {
        if (isset(self::DESCRIPTIONS[$name])) {
            return self::DESCRIPTIONS[$name];
        }
        if (!$event instanceof CallbackEvent) {
            try {
                $all = Artisan::all();
                if (isset($all[$name]) && $all[$name]->getDescription()) {
                    return $all[$name]->getDescription();
                }
            } catch (\Throwable $e) {
            }
        }
        return $event->description ?: $name;
    }

    private function isRunning(Event $event): bool
    {
        try {
            return $event->mutex->exists($event);
        } catch (\Throwable $e) {
            return false;
        }
    }

    private function nextRun(Event $event): ?string
    {
        try {
            return $event->nextRunDate()->toDateTimeString();
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** "* * * * *" -> "Every minute", "30 2 * * *" -> "Daily at 02:30", otherwise the expression itself. */
    public function humanExpression(string $expr): string
    {
        $p = preg_split('/\s+/', trim($expr));
        if (count($p) !== 5) {
            return $expr;
        }
        [$min, $hour, $dom, $mon, $dow] = $p;
        $restAny = $dom === '*' && $mon === '*' && $dow === '*';
        $days = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
        $at = fn ($h, $m) => sprintf('%02d:%02d', (int) $h, (int) $m);

        if ($restAny && $hour === '*') {
            if ($min === '*') {
                return 'Every minute';
            }
            if (preg_match('/^\*\/(\d+)$/', $min, $m)) {
                return 'Every ' . $m[1] . ' minutes';
            }
            if (preg_match('/^\d+$/', $min)) {
                return (int) $min === 0 ? 'Hourly' : 'Hourly at :' . sprintf('%02d', (int) $min);
            }
        }
        if ($restAny && preg_match('/^\d+$/', $min) && preg_match('/^\*\/(\d+)$/', $hour, $m)) {
            return 'Every ' . $m[1] . ' hours';
        }
        if (preg_match('/^\d+$/', $min) && preg_match('/^\d+$/', $hour)) {
            if ($restAny) {
                return 'Daily at ' . $at($hour, $min);
            }
            if ($dom === '*' && $mon === '*' && preg_match('/^[0-7]$/', $dow)) {
                return 'Weekly on ' . $days[(int) $dow] . ' at ' . $at($hour, $min);
            }
            if (preg_match('/^\d+$/', $dom) && $mon === '*' && $dow === '*') {
                return 'Monthly on day ' . (int) $dom . ' at ' . $at($hour, $min);
            }
        }
        return $expr;
    }
}
