<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;
use App\Console\Commands\SendCartNotificationCommand;
class Kernel extends ConsoleKernel
{
    protected $commands = [
        SendCartNotificationCommand::class,
    ];
    /**
     * Define the application's command schedule.
     *
     * @param  \Illuminate\Console\Scheduling\Schedule  $schedule
     * @return void
     */
    protected function schedule(Schedule $schedule)
    {
        // Heartbeat for the System Status page ("scheduler last run").
        $schedule->call(fn () => \Illuminate\Support\Facades\Cache::forever('scheduler_last_run', now()->toDateTimeString()))
            ->everyMinute()->name('scheduler-heartbeat')->withoutOverlapping();
        $schedule->command('cart:notification')->everyMinute();
        // Seller earnings + subscription expiry (used to run only when an admin opened the dashboard).
        $schedule->command('sellers:credit-earnings')->everyFifteenMinutes()->withoutOverlapping();
        // Back-in-stock and price-drop alerts (Customers > Stock Alerts)
        $schedule->command('stock-alerts:scan')->everyFiveMinutes()->withoutOverlapping();
        // AI topic tags for customer chats (only runs work when AI and chat AI are on)
        $schedule->command('chat:ai-tag')->everyThirtyMinutes()->withoutOverlapping();
        // Promo code cashback to the wallet once the return period is over
        $schedule->command('promo:credit-cashback')->hourly()->withoutOverlapping();
        $schedule->command('rewards:sync')->everyFifteenMinutes()->withoutOverlapping();
        // With QUEUE_CONNECTION=sync jobs already run inside the request, so a worker has nothing
        // to pick up and only boots the whole app every minute. Skip it there; installs that use a
        // real queue (database/redis) should run a Supervisor worker instead of this cron fallback.
        if (config('queue.default') !== 'sync') {
            // Named queues, most urgent first (App\Support\Background). Failed jobs retry 3 times, 1 then 5 minutes apart.
            $schedule->command('queue:work --queue=' . \App\Support\Background::queues() . ' --stop-when-empty --max-time=55 --tries=3 --backoff=60,300')
                ->everyMinute()->withoutOverlapping();
        }
        $schedule->command('popup:update-status')->everyMinute();
        // Keep only the last N days of logs (Settings > Logs > "Keep logs for").
        $schedule->command('logs:prune')->daily();
        $schedule->command('activity-logs:prune')->dailyAt('02:30')->withoutOverlapping();
        // Home Builder: publish scheduled drafts, hand closed home pages over to their alternates.
        $schedule->command('home-layout:run-schedule')->everyMinute()->withoutOverlapping();
        // Add-ons: Shiprocket tracking (orders follow the courier without the webhook too) and purchase code re-checks.
        $schedule->command('shipping:sync-tracking')->everyThirtyMinutes()->withoutOverlapping();
        $schedule->command('plugins:verify-licences')->dailyAt('03:15')->withoutOverlapping();
        $schedule->command('auto-assign:sweep-timeouts')->everyMinute();
        // Unpaid online orders stop holding stock after pending_order_expiry_minutes (default 24 h).
        $schedule->command('echopay:sync')->everyTwoMinutes()->withoutOverlapping();
        $schedule->command('orders:expire-pending')->everyFifteenMinutes()->withoutOverlapping();
        // Email accounts never verified within 7 days (and with no orders) stop holding their address.
        $schedule->command('users:prune-unverified')->daily();
        // Low stock: one bell digest to admin staff and each seller for variants that newly reached their limit.
        $schedule->command('panel:notify-low-stock')->hourly()->withoutOverlapping();
        // Scheduled reports: e-mails the daily / weekly reports that are due (store SMTP; skipped while SMTP is not set up).
        $schedule->command('panel:send-scheduled-reports')->everyMinute()->withoutOverlapping(); // one scheduler for every report recurrence
        // Maintenance Mode schedule: switches the website / app maintenance flags on and off at their start / end.
        $schedule->command('maintenance:apply')->everyMinute()->withoutOverlapping();
    }

    /**
     * Register the commands for the application.
     *
     * @return void
     */
    protected function commands()
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}
