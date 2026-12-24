<?php

namespace App\Console\Commands;

use App\Helpers\CommonHelper;
use App\Http\Controllers\API\ScheduledReportApiController;
use App\Mail\ScheduledReportMail;
use App\Models\Setting;
use App\Support\ReportRecurrence;
use App\Support\ScheduledReportBuilder;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * The one scheduler of Reports > Scheduled reports. Runs every minute (app/Console/Kernel.php).
 *
 * 1. Claim: every active schedule with next_run_at <= now is locked, one run row is created for its occurrence
 *    (unique schedule + scheduled_at, so an occurrence is created once even if two runs overlap) and next_run_at moves
 *    to the following occurrence (null when the schedule has ended) in the same transaction. Missed runs (server or
 *    cron down): only the latest missed occurrence is sent, then the schedule carries on normally.
 * 2. Send: each pending run builds its reports once (one e-mail holds every report of the schedule) and mails every recipient separately (one delivery row each).
 *    Failed recipients alone are retried, up to MAX_ATTEMPTS, RETRY_MINUTES apart. Before sending, the schedule is
 *    checked again: a run of a disabled or deleted schedule is skipped. The schedule never advances on e-mail
 *    completion, only on its own occurrences (no drift).
 * Mail uses Store Settings > Mail; while it is not set up nothing is sent and runs wait (no attempt is used up).
 *
 *   php artisan panel:send-scheduled-reports            claim what is due and send pending runs
 *   php artisan panel:send-scheduled-reports --id=5     send schedule #5 now (a manual run; its schedule is unchanged)
 *   php artisan panel:send-scheduled-reports --dry-run  list what is due, change nothing, send nothing
 */
class SendScheduledReports extends Command
{
    protected $signature = 'panel:send-scheduled-reports {--id= : Send one schedule now} {--dry-run : List what is due without sending}';

    protected $description = 'E-mail the scheduled reports that are due (every N hours / days / weeks / months / years)';

    private const BATCH = 200;
    public const MAX_ATTEMPTS = 3;
    private const RETRY_MINUTES = 10;

    public function handle(): int
    {
        $now = now()->utc();

        if ($this->option('dry-run')) {
            $due = DB::table('scheduled_reports')->where('is_active', 1)->whereNotNull('next_run_at')
                ->where('next_run_at', '<=', $now)->orderBy('next_run_at')->limit(self::BATCH)->get();
            foreach ($due as $s) {
                $this->line("#{$s->id} {$s->report}: due " . $s->next_run_at . ' UTC -> ' . implode(', ', ReportRecurrence::parseRecipients($s->recipient_emails ?: $s->email)));
            }
            $this->info('Dry run: ' . $due->count() . ' schedule(s) due, ' . DB::table('scheduled_report_runs')->whereIn('status', ['pending', 'partial'])->count() . ' run(s) waiting.');
            return self::SUCCESS;
        }

        if ($this->option('id')) {
            $runId = $this->manualRun((int) $this->option('id'), $now);
            if (!$runId) {
                $this->error('Schedule not found.');
                return self::FAILURE;
            }
        } else {
            $this->claimDue($now);
        }
        $this->sendPending($now, $this->option('id') ? (int) $runId : null);
        return self::SUCCESS;
    }

    /** Step 1: one run per due occurrence; next_run_at moves on in the same transaction. */
    private function claimDue(Carbon $now): void
    {
        $ids = DB::table('scheduled_reports')->where('is_active', 1)->whereNotNull('next_run_at')
            ->where('next_run_at', '<=', $now)->orderBy('next_run_at')->limit(self::BATCH)->pluck('id');
        foreach ($ids as $id) {
            try {
                DB::transaction(function () use ($id, $now) {
                    $s = DB::table('scheduled_reports')->where('id', $id)->where('is_active', 1)
                        ->whereNotNull('next_run_at')->where('next_run_at', '<=', $now)->lockForUpdate()->first();
                    if (!$s) {
                        return; // claimed by an overlapping run, disabled or edited meanwhile
                    }
                    // Missed-run policy: the latest occurrence that is already due, not a backlog of stale reports.
                    $occurrence = Carbon::parse($s->next_run_at, 'UTC');
                    for ($i = 0; $i < 10000; $i++) {
                        $later = ReportRecurrence::next($s, $occurrence);
                        if (!$later || $later->gt($now)) {
                            break;
                        }
                        $occurrence = $later;
                    }
                    $previous = DB::table('scheduled_report_runs')->where('schedule_id', $s->id)
                        ->where('scheduled_at', '<', $occurrence)->max('scheduled_at');
                    [$start, $end] = ReportRecurrence::period($s, $occurrence, $previous ? Carbon::parse($previous, 'UTC') : null);
                    DB::table('scheduled_report_runs')->insertOrIgnore([
                        'schedule_id' => $s->id,
                        'scheduled_at' => $occurrence,
                        'period_start' => $start->toDateString(),
                        'period_end' => $end->toDateString(),
                        'status' => 'pending',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                    DB::table('scheduled_reports')->where('id', $s->id)->update([
                        'next_run_at' => ReportRecurrence::next($s, $occurrence), // null: the schedule has ended
                        'updated_at' => now(),
                    ]);
                });
            } catch (\Throwable $e) {
                Log::error('Scheduled report not claimed: ' . $e->getMessage(), ['schedule_id' => $id]);
            }
        }
    }

    /** --id: a run "now" for one schedule (does not move its next_run_at). */
    private function manualRun(int $id, Carbon $now): ?int
    {
        $s = DB::table('scheduled_reports')->where('id', $id)->first();
        if (!$s) {
            return null;
        }
        $at = $now->copy()->startOfMinute();
        $previous = DB::table('scheduled_report_runs')->where('schedule_id', $id)->where('scheduled_at', '<', $at)->max('scheduled_at');
        [$start, $end] = ReportRecurrence::period($s, $at, $previous ? Carbon::parse($previous, 'UTC') : null);
        DB::table('scheduled_report_runs')->insertOrIgnore([
            'schedule_id' => $id, 'scheduled_at' => $at, 'period_start' => $start->toDateString(),
            'period_end' => $end->toDateString(), 'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]);
        return (int) DB::table('scheduled_report_runs')->where('schedule_id', $id)->where('scheduled_at', $at)->value('id');
    }

    /** Step 2: build each waiting run once and deliver it to every recipient that has not received it. */
    private function sendPending(Carbon $now, ?int $onlyRunId): void
    {
        $runs = DB::table('scheduled_report_runs')
            ->when($onlyRunId, fn ($q) => $q->where('id', $onlyRunId), fn ($q) => $q->whereIn('status', ['pending', 'partial'])
                ->where(fn ($w) => $w->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', $now)))
            ->orderBy('scheduled_at')->limit(self::BATCH)->get();
        if ($runs->isEmpty()) {
            $this->info('No scheduled reports to send.');
            return;
        }

        $from = trim((string) Setting::get_value('smtp_from_mail'));
        $host = trim((string) Setting::get_value('smtp_host'));
        if ($host === '' || !filter_var($from, FILTER_VALIDATE_EMAIL)) {
            Log::warning('Scheduled reports not sent: SMTP is not configured (Store Settings > Mail).', ['waiting' => $runs->count()]);
            $this->warn('Mail is not configured; runs wait.');
            return;
        }
        CommonHelper::applyMailConfig();
        $appName = (string) (Setting::get_value('app_name') ?: config('app.name'));

        foreach ($runs as $run) {
            // Claim the run (an overlapping scheduler run leaves it alone).
            $claimed = DB::table('scheduled_report_runs')->where('id', $run->id)->where('status', $run->status)
                ->update(['status' => 'sending', 'updated_at' => now()]);
            if (!$claimed) {
                continue;
            }
            try {
                $this->sendRun($run, $appName, $from, (bool) $onlyRunId);
            } catch (\Throwable $e) {
                Log::error('Scheduled report run failed: ' . $e->getMessage(), ['run_id' => $run->id]);
                $this->finishRun($run, 'error', mb_substr($e->getMessage(), 0, 500));
            } finally {
                auth('api')->forgetUser();
            }
        }
    }

    private function sendRun(object $run, string $appName, string $from, bool $manual): void
    {
        $s = DB::table('scheduled_reports')->where('id', $run->schedule_id)->first();
        // Recheck before sending: a disabled / deleted schedule sends nothing more (a manual --id run still sends).
        if (!$s || (!$manual && !(int) $s->is_active)) {
            DB::table('scheduled_report_runs')->where('id', $run->id)->update(['status' => 'skipped', 'error' => 'Schedule disabled or deleted.', 'updated_at' => now()]);
            return;
        }
        // Each report of the schedule the owner may still use (a report whose permission was removed is left out).
        $owner = null;
        $keys = [];
        foreach (ScheduledReportApiController::reportList($s) as $key) {
            $user = ScheduledReportBuilder::owner((object) array_merge((array) $s, ['report' => $key]));
            if ($user) {
                $owner = $user;
                $keys[] = $key;
            }
        }
        if (!$owner) {
            // The login is gone, inactive or lost the report's permission: pause until someone edits it.
            DB::table('scheduled_reports')->where('id', $s->id)->update(['is_active' => 0, 'next_run_at' => null, 'updated_at' => now()]);
            DB::table('scheduled_report_runs')->where('id', $run->id)->update(['status' => 'skipped', 'error' => 'Owner may no longer use this report; schedule paused.', 'updated_at' => now()]);
            $this->line("#{$s->id}: owner may no longer use this report; paused.");
            return;
        }

        // Recipients are fixed on the first attempt (an edit later does not change who this occurrence goes to).
        $recipients = ReportRecurrence::parseRecipients($s->recipient_emails ?: $s->email);
        foreach ($recipients as $email) {
            DB::table('scheduled_report_deliveries')->insertOrIgnore([
                'run_id' => $run->id, 'email' => $email, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $deliveries = DB::table('scheduled_report_deliveries')->where('run_id', $run->id)->where('status', '!=', 'sent')
            ->where('attempts', '<', self::MAX_ATTEMPTS)->get();
        if ($deliveries->isEmpty()) {
            $this->finishRun($run);
            return;
        }

        // The report is built once per run and sent to each recipient separately.
        $tz = ReportRecurrence::tz();
        $period = [Carbon::parse($run->period_start, $tz)->startOfDay(), Carbon::parse($run->period_end, $tz)->endOfDay()];
        $reports = [];
        foreach ($keys as $key) {
            $reports[] = ScheduledReportBuilder::build((object) array_merge((array) $s, ['report' => $key]), $owner, null, $period);
        }
        $label = ReportRecurrence::summary($s, count($recipients));
        $label = explode(' · ', $label)[0]; // "Every 1 month on date 31"

        foreach ($deliveries as $delivery) {
            try {
                Mail::to($delivery->email)->send(new ScheduledReportMail($reports, $label, $from, $appName));
                DB::table('scheduled_report_deliveries')->where('id', $delivery->id)->update([
                    'status' => 'sent', 'attempts' => $delivery->attempts + 1, 'error' => null, 'sent_at' => now(), 'updated_at' => now(),
                ]);
            } catch (\Throwable $e) {
                DB::table('scheduled_report_deliveries')->where('id', $delivery->id)->update([
                    'status' => 'failed', 'attempts' => $delivery->attempts + 1, 'error' => mb_substr($e->getMessage(), 0, 500), 'updated_at' => now(),
                ]);
                Log::warning('Scheduled report e-mail failed: ' . $e->getMessage(), ['run_id' => $run->id, 'email' => $delivery->email]);
            }
        }
        $this->finishRun($run);
    }

    /** Run status from its deliveries: sent (all), partial (retry later), failed (no retry left). */
    private function finishRun(object $run, ?string $forced = null, ?string $error = null): void
    {
        $rows = DB::table('scheduled_report_deliveries')->where('run_id', $run->id)->get(['status', 'attempts', 'error']);
        $sent = $rows->where('status', 'sent')->count();
        $retryable = $rows->filter(fn ($d) => $d->status !== 'sent' && $d->attempts < self::MAX_ATTEMPTS)->count();
        $attempts = (int) $run->attempts + 1;

        if ($forced === 'error') {
            // The report itself could not be built: retry the whole run a few times.
            $status = $attempts >= self::MAX_ATTEMPTS ? 'failed' : 'pending';
        } elseif ($rows->isNotEmpty() && $sent === $rows->count()) {
            $status = 'sent';
        } else {
            $status = $retryable > 0 ? 'partial' : 'failed';
            $error = $error ?: optional($rows->firstWhere('status', 'failed'))->error;
        }
        DB::table('scheduled_report_runs')->where('id', $run->id)->update([
            'status' => $status,
            'attempts' => $attempts,
            'error' => $error ? mb_substr($error, 0, 500) : null,
            'next_attempt_at' => in_array($status, ['pending', 'partial'], true) ? now()->utc()->addMinutes(self::RETRY_MINUTES) : null,
            'updated_at' => now(),
        ]);
        if ($sent > 0) {
            DB::table('scheduled_reports')->where('id', $run->schedule_id)->update(['last_sent_at' => now()]);
        }
        $this->line("Run #{$run->id} (schedule #{$run->schedule_id}): {$status}, {$sent}/{$rows->count()} sent.");
    }
}
