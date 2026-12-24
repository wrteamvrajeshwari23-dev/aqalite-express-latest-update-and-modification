<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Support\PanelUser;
use App\Support\ReportRecurrence;
use App\Support\ScheduledReportBuilder;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Reports > Scheduled reports: e-mail a report on a recurrence (every N hour | day | week | month | year, App\\Support\\
 * ReportRecurrence) to several recipients; sent by panel:send-scheduled-reports (every minute).
 *
 *  - Admin panel (sales_reports/scheduled...): rows of the login (admin_id); each report needs the report page's own
 *    permission (ScheduledReportBuilder::PERMISSIONS). Zone logins get their zones' figures.
 *  - Seller panel (seller/sales_reports/scheduled...): rows of the store (seller_id), shared by the owner and the
 *    seller users with sales_reports; commission is admin only. The report runs as the store owner.
 * At most 10 schedules per login (admin) or per store (seller).
 */
class ScheduledReportApiController extends Controller
{
    public const MAX_PER_OWNER = 10;
    public const MAX_RECIPIENTS = 20;

    public function adminList()
    {
        return PanelUser::isAdminStaff() ? $this->listFor(null) : CommonHelper::responseError('unauthorized_access_2');
    }

    public function adminSave(Request $request)
    {
        return PanelUser::isAdminStaff() ? $this->saveFor(null, $request) : CommonHelper::responseError('unauthorized_access_2');
    }

    public function adminDelete(Request $request)
    {
        return PanelUser::isAdminStaff() ? $this->deleteFor(null, $request) : CommonHelper::responseError('unauthorized_access_2');
    }

    public function sellerList()
    {
        $sellerId = PanelUser::sellerId();
        return $sellerId ? $this->listFor($sellerId) : CommonHelper::responseError('unauthorized_access_2');
    }

    public function sellerSave(Request $request)
    {
        $sellerId = PanelUser::sellerId();
        return $sellerId ? $this->saveFor($sellerId, $request) : CommonHelper::responseError('unauthorized_access_2');
    }

    public function sellerDelete(Request $request)
    {
        $sellerId = PanelUser::sellerId();
        return $sellerId ? $this->deleteFor($sellerId, $request) : CommonHelper::responseError('unauthorized_access_2');
    }

    /* ---------------------------------------------------------------- shared */

    private function owned(?int $sellerId)
    {
        $q = DB::table('scheduled_reports');
        return $sellerId ? $q->where('seller_id', $sellerId) : $q->whereNull('seller_id')->where('admin_id', (int) auth()->id());
    }

    private function listFor(?int $sellerId)
    {
        $allowed = ScheduledReportBuilder::allowedReports(auth()->user());
        if (!$allowed) {
            return CommonHelper::responseError('unauthorized_access_2');
        }
        $rows = $this->owned($sellerId)->orderBy('id')->limit(self::MAX_PER_OWNER * 2)
            ->get(['id', 'report', 'reports', 'email', 'recipient_emails', 'repeat_interval', 'repeat_unit', 'repeat_on', 'repeat_months', 'send_time',
                'end_date', 'activated_at', 'is_active', 'last_sent_at', 'created_at']);
        // Latest run per schedule: its status shows next to "Last sent" (partly sent / failed).
        $lastRuns = DB::table('scheduled_report_runs')->whereIn('schedule_id', $rows->pluck('id'))
            ->whereIn('id', DB::table('scheduled_report_runs')->selectRaw('MAX(id)')->groupBy('schedule_id'))
            ->get(['schedule_id', 'status', 'error'])->keyBy('schedule_id');
        $tz = ReportRecurrence::tz();
        $rows = $rows->map(function ($r) use ($lastRuns, $tz) {
            $recipients = ReportRecurrence::parseRecipients($r->recipient_emails ?: $r->email);
            $r->recipient_emails = $recipients;
            $r->reports = self::reportList($r);
            $r->repeat_on = ReportRecurrence::normalizeRepeatOn((string) $r->repeat_unit, $r->repeat_on);
            $r->repeat_months = ReportRecurrence::normalizeMonths($r->repeat_months);
            $r->summary = ReportRecurrence::summary($r, count($recipients));
            // Year schedules repeat in the month they were switched on: the form shows it in the summary.
            $r->anchor_month = $r->activated_at ? (int) Carbon::parse($r->activated_at, 'UTC')->setTimezone($tz)->month : null;
            $r->is_active = (int) $r->is_active;
            $run = $lastRuns->get($r->id);
            $r->last_run_status = $run->status ?? null;
            unset($r->activated_at, $r->email);
            return $r;
        });
        return CommonHelper::responseWithData([
            'rows' => $rows,
            'reports' => $allowed,
            'units' => ReportRecurrence::UNITS,
            'max' => self::MAX_PER_OWNER,
            'max_recipients' => self::MAX_RECIPIENTS,
            'default_email' => (string) (auth()->user()->email ?? ''),
            'today' => now()->setTimezone(ReportRecurrence::tz())->toDateString(),
        ], $rows->count());
    }

    private function saveFor(?int $sellerId, Request $request)
    {
        // Several reports in one schedule (one e-mail per send); `report` alone is still accepted.
        $reports = self::cleanReports($request->input('reports', $request->input('report')));
        $active = filter_var($request->input('is_active', true), FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
        $unit = (string) $request->input('repeat_unit');
        $interval = filter_var($request->input('repeat_interval'), FILTER_VALIDATE_INT);
        $sendTime = substr(trim((string) $request->input('send_time')), 0, 5);
        $repeatOn = ReportRecurrence::normalizeRepeatOn($unit, $request->input('repeat_on', []));
        $endDate = trim((string) $request->input('end_date')) ?: null;
        $months = $unit === 'year' ? ReportRecurrence::normalizeMonths($request->input('repeat_months', [])) : [];
        $today = now()->setTimezone(ReportRecurrence::tz())->toDateString();

        if (!$reports) {
            return CommonHelper::responseError('Choose at least one report.');
        }
        // A retired report (low_stock) an existing schedule already has may stay on it, while the login still has its permission.
        $allowed = ScheduledReportBuilder::allowedReports(auth()->user());
        if ($id = (int) $request->input('id')) {
            $existing = $this->owned($sellerId)->where('id', $id)->first();
            foreach ($existing ? self::reportList($existing) : [] as $old) {
                if (in_array($old, ScheduledReportBuilder::RETIRED, true)
                    && ($sellerId || PanelUser::can(ScheduledReportBuilder::PERMISSIONS[$old], auth()->user()))) {
                    $allowed[] = $old;
                }
            }
        }
        if (array_diff($reports, $allowed)) {
            return CommonHelper::responseError('You are not allowed to schedule this report.');
        }
        $report = $reports[0];
        // Recipients: every non-empty entry must be valid (none is dropped silently); at least one.
        $recipients = ReportRecurrence::parseRecipients($request->input('recipient_emails', ''));
        $invalid = array_values(array_filter($recipients, fn ($e) => strlen($e) > 191 || !filter_var($e, FILTER_VALIDATE_EMAIL)));
        if ($invalid) {
            return CommonHelper::responseError('Invalid e-mail address: ' . implode(', ', array_slice($invalid, 0, 3)));
        }
        if (!$recipients) {
            return CommonHelper::responseError('Add at least one recipient e-mail.');
        }
        if (count($recipients) > self::MAX_RECIPIENTS) {
            return CommonHelper::responseError('Up to ' . self::MAX_RECIPIENTS . ' recipients per schedule.');
        }
        if ($interval === false || $interval < 1 || $interval > ReportRecurrence::MAX_INTERVAL) {
            return CommonHelper::responseError('Repeat every must be a whole number from 1 to ' . ReportRecurrence::MAX_INTERVAL . '.');
        }
        if (!in_array($unit, ReportRecurrence::UNITS, true)) {
            return CommonHelper::responseError('Choose hour, day, week, month or year.');
        }
        if (!ReportRecurrence::validTime($sendTime)) {
            return CommonHelper::responseError('Enter a sending time as HH:mm.');
        }
        // Raw values are checked too, so an unknown weekday or date 0 / 32 is refused instead of ignored.
        $rawOn = (array) $request->input('repeat_on', []);
        if ($unit === 'week' && (!$repeatOn || count($rawOn) !== count($repeatOn))) {
            return CommonHelper::responseError($repeatOn ? 'Unknown weekday.' : 'Choose at least one weekday.');
        }
        if (in_array($unit, ['month', 'year'], true) && (!$repeatOn || count(array_unique(array_map('strval', $rawOn))) !== count($repeatOn))) {
            return CommonHelper::responseError($repeatOn ? 'Dates must be from 1 to 31.' : 'Choose at least one date.');
        }
        $rawMonths = (array) $request->input('repeat_months', []);
        if ($unit === 'year' && (!$months || count(array_unique(array_map('strval', $rawMonths))) !== count($months))) {
            return CommonHelper::responseError($months ? 'Months must be from 1 to 12.' : 'Choose at least one month.');
        }
        if ($endDate !== null) {
            $parsed = \DateTime::createFromFormat('Y-m-d', $endDate);
            if (!$parsed || $parsed->format('Y-m-d') !== $endDate) {
                return CommonHelper::responseError('Enter a valid end date.');
            }
            if ($active && $endDate < $today) {
                return CommonHelper::responseError('The end date cannot be in the past.');
            }
        }

        $values = [
            'report' => $report,                           // first report (legacy column, not null)
            'reports' => json_encode($reports),
            'email' => $recipients[0],                     // legacy column (not null): first recipient
            'frequency' => $unit,                          // legacy column (not null): the unit
            'recipient_emails' => json_encode($recipients),
            'repeat_interval' => $interval,
            'repeat_unit' => $unit,
            'repeat_on' => json_encode($repeatOn),
            'repeat_months' => json_encode($months),
            'send_time' => $sendTime,
            'end_date' => $endDate,
            'is_active' => $active,
            'updated_at' => now(),
        ];
        // Admin schedules report on the module open when saved, once the table has a module_id column.
        if (!$sellerId && Schema::hasColumn('scheduled_reports', 'module_id')) {
            $values['module_id'] = (int) ($request->header('X-Module-Id') ?: 1);
        }

        $id = (int) $request->input('id');
        $row = null;
        if ($id > 0) {
            $row = $this->owned($sellerId)->where('id', $id)->first();
            if (!$row) {
                return CommonHelper::responseError('Schedule not found.');
            }
        } elseif ($this->owned($sellerId)->count() >= self::MAX_PER_OWNER) {
            return CommonHelper::responseError('You can keep up to ' . self::MAX_PER_OWNER . ' scheduled reports. Delete one first.');
        }

        // Anchor: reset when the schedule is (re-)enabled or its recurrence changes; a recipient / report / end date
        // edit keeps it. Next send: recomputed from now (a disabled schedule has none).
        $nowUtc = now()->utc();
        $recurrenceChanged = !$row || (int) $row->repeat_interval !== $interval || (string) $row->repeat_unit !== $unit
            || ReportRecurrence::normalizeRepeatOn($unit, $row->repeat_on) !== $repeatOn
            || ReportRecurrence::normalizeMonths($row->repeat_months ?? []) !== $months
            || substr((string) $row->send_time, 0, 5) !== $sendTime;
        $reEnabled = $row && !(int) $row->is_active && $active;
        $values['activated_at'] = ($recurrenceChanged || $reEnabled || empty($row->activated_at)) ? $nowUtc->copy() : $row->activated_at;
        $values['next_run_at'] = null;
        if ($active) {
            $next = ReportRecurrence::next((object) $values, $nowUtc->copy()->subSecond());
            if (!$next) {
                return CommonHelper::responseError('No sending time is left before the end date. Change the end date or the schedule.');
            }
            $values['next_run_at'] = $next;
        }
        // Changed reports start fresh: "Last sent" belonged to the other report(s).
        if ($row && self::reportList($row) !== $reports) {
            $values['last_sent_at'] = null;
        }

        if ($row) {
            DB::table('scheduled_reports')->where('id', $id)->update($values);
        } else {
            $id = DB::table('scheduled_reports')->insertGetId($values + [
                'admin_id' => $sellerId ? null : (int) auth()->id(),
                'seller_id' => $sellerId,
                'last_sent_at' => null,
                'created_at' => now(),
            ]);
        }
        return CommonHelper::responseSuccessWithData('Schedule saved.', ['id' => $id]);
    }

    /** Reports of a schedule: the `reports` list, else the single legacy `report`. */
    public static function reportList(object $row): array
    {
        $list = self::cleanReports($row->reports ?? null);
        return $list ?: self::cleanReports($row->report ?? null);
    }

    /** Array, JSON or a single key -> unique report keys in the order given. */
    private static function cleanReports($value): array
    {
        if (is_string($value)) {
            $decoded = json_decode($value, true);
            $value = is_array($decoded) ? $decoded : [$value];
        }
        $out = [];
        foreach ((array) $value as $item) {
            $key = trim((string) $item);
            if ($key !== '' && !in_array($key, $out, true)) {
                $out[] = $key;
            }
        }
        return $out;
    }

    private function deleteFor(?int $sellerId, Request $request)
    {
        if (!ScheduledReportBuilder::allowedReports(auth()->user())) {
            return CommonHelper::responseError('unauthorized_access_2');
        }
        $id = (int) $request->input('id');
        $deleted = $this->owned($sellerId)->where('id', $id)->delete();
        if ($deleted) {
            // Its send history goes with it (a queued run would otherwise find no schedule and be skipped anyway).
            $runIds = DB::table('scheduled_report_runs')->where('schedule_id', $id)->pluck('id');
            DB::table('scheduled_report_deliveries')->whereIn('run_id', $runIds)->delete();
            DB::table('scheduled_report_runs')->where('schedule_id', $id)->delete();
        }
        return $deleted ? CommonHelper::responseSuccess('Schedule deleted.') : CommonHelper::responseError('Schedule not found.');
    }
}
