<?php

namespace App\Support;

use Carbon\Carbon;
use Carbon\CarbonInterface;

/**
 * Recurrence of a scheduled report (Reports > Scheduled reports): one model for every schedule.
 *
 *   repeat_interval  N >= 1
 *   repeat_unit      hour | day | week | month | year
 *   repeat_on        week: weekday codes (mon..sun); month / year: dates 1-31; hour / day: []
 *   repeat_months    year: months 1-12 (empty: the activation month)
 *   send_time        HH:mm, application-local (for hour: the first sending time, then every N hours)
 *   end_date         Y-m-d, inclusive, application-local; null = no end
 *   activated_at     UTC: the recurrence anchor (set when the schedule is enabled or its recurrence changes)
 *
 * Rules (anchored, so sending late never makes the schedule drift):
 *   hour   every N elapsed hours from send_time on the activation day
 *   day    every N calendar days from the activation date, at send_time
 *   week   every N weeks from the activation week (Monday start), on the chosen weekdays
 *   month  every N months from the activation month, on the chosen dates
 *   year   every N years in the chosen months (else the activation month), on the chosen dates
 * A date that a month does not have falls back to its last day (29/30/31 in a 28-day February -> one send on the 28th).
 * Never before activation; never after the end date. Times are local to the application timezone (Settings >
 * system timezone); a local time skipped by daylight saving moves forward, an ambiguous one is used once (the earlier).
 * Every returned moment is UTC.
 */
class ReportRecurrence
{
    public const UNITS = ['hour', 'day', 'week', 'month', 'year'];
    public const WEEKDAYS = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];
    public const MAX_INTERVAL = 999;

    /** Safety cap on the search loop (a valid schedule finds its next send within a few steps). */
    private const MAX_STEPS = 5000;

    public static function tz(): string
    {
        return (string) (config('app.timezone') ?: 'UTC');
    }

    /** repeat_on as a clean array for the unit (weekday codes in week order, or sorted unique dates 1-31). */
    public static function normalizeRepeatOn(string $unit, $repeatOn): array
    {
        if (is_string($repeatOn)) {
            $decoded = json_decode($repeatOn, true);
            $repeatOn = is_array($decoded) ? $decoded : [];
        }
        $repeatOn = is_array($repeatOn) ? $repeatOn : [];
        if ($unit === 'week') {
            $codes = array_map(fn ($v) => strtolower(trim((string) $v)), $repeatOn);
            return array_values(array_filter(self::WEEKDAYS, fn ($d) => in_array($d, $codes, true)));
        }
        if ($unit === 'month' || $unit === 'year') {
            $dates = array_unique(array_map('intval', array_filter($repeatOn, fn ($v) => is_numeric($v))));
            $dates = array_values(array_filter($dates, fn ($d) => $d >= 1 && $d <= 31));
            sort($dates);
            return $dates;
        }
        return [];
    }

    /** Months 1-12 of a year schedule, sorted and unique (JSON or array). */
    public static function normalizeMonths($months): array
    {
        if (is_string($months)) {
            $decoded = json_decode($months, true);
            $months = is_array($decoded) ? $decoded : [];
        }
        $out = array_unique(array_map('intval', array_filter((array) $months, fn ($v) => is_numeric($v))));
        $out = array_values(array_filter($out, fn ($m) => $m >= 1 && $m <= 12));
        sort($out);
        return $out;
    }

    /** The dates a target month really has: each chosen date capped at the month's length, de-duplicated. */
    public static function resolveDates(array $dates, int $daysInMonth): array
    {
        $out = array_unique(array_map(fn ($d) => min((int) $d, $daysInMonth), $dates));
        sort($out);
        return array_values($out);
    }

    /**
     * The first send strictly after $after (and not before activation, not after the end date), in UTC; null when
     * the schedule has no send left.
     */
    public static function next(object $s, CarbonInterface $after): ?Carbon
    {
        $tz = self::tz();
        $unit = (string) $s->repeat_unit;
        $n = max(1, (int) $s->repeat_interval);
        if (!in_array($unit, self::UNITS, true) || empty($s->activated_at)) {
            return null;
        }
        $anchorUtc = Carbon::parse($s->activated_at, 'UTC');
        $anchor = $anchorUtc->copy()->setTimezone($tz);
        // Strictly after $floor; never before activation (an occurrence exactly at activation counts).
        $floor = Carbon::parse($after)->utc();
        if ($floor->lt($anchorUtc)) {
            $floor = $anchorUtc->copy()->subSecond();
        }
        [$hour, $minute] = self::timeParts((string) $s->send_time);
        $repeatOn = self::normalizeRepeatOn($unit, $s->repeat_on ?? []);
        $at = fn (int $y, int $m, int $d) => Carbon::create($y, $m, $d, $hour, $minute, 0, $tz)->utc();

        $candidate = null;
        switch ($unit) {
            case 'hour':
                // Elapsed hours from send_time on the activation day (daylight saving does not shift the cycle).
                $base = $at($anchor->year, $anchor->month, $anchor->day);
                $step = $n * 3600;
                $diff = $floor->getTimestamp() - $base->getTimestamp();
                $k = $diff < 0 ? 0 : intdiv($diff, $step) + 1;
                $candidate = $base->copy()->addSeconds($k * $step);
                while ($candidate->lte($floor)) {
                    $candidate->addSeconds($step);
                }
                break;

            case 'day':
                $start = $anchor->copy()->startOfDay();
                $days = (int) floor($start->diffInDays($floor->copy()->setTimezone($tz)->startOfDay(), false));
                for ($k = max(0, intdiv(max(0, $days), $n) - 1), $i = 0; $i < self::MAX_STEPS; $k++, $i++) {
                    $day = $start->copy()->addDays($k * $n);
                    $c = $at($day->year, $day->month, $day->day);
                    if ($c->gt($floor)) {
                        $candidate = $c;
                        break;
                    }
                }
                break;

            case 'week':
                if (!$repeatOn) {
                    return null;
                }
                $weekStart = $anchor->copy()->startOfDay()->startOfWeek(CarbonInterface::MONDAY);
                $offsets = array_map(fn ($code) => array_search($code, self::WEEKDAYS, true), $repeatOn);
                $weeks = (int) floor($weekStart->diffInWeeks($floor->copy()->setTimezone($tz), false));
                for ($k = max(0, intdiv(max(0, $weeks), $n) - 1), $i = 0; $i < self::MAX_STEPS && !$candidate; $k++, $i++) {
                    $week = $weekStart->copy()->addWeeks($k * $n);
                    foreach ($offsets as $offset) {
                        $day = $week->copy()->addDays($offset);
                        $c = $at($day->year, $day->month, $day->day);
                        if ($c->gt($floor)) {
                            $candidate = $c;
                            break;
                        }
                    }
                }
                break;

            case 'month':
                if (!$repeatOn) {
                    return null;
                }
                $first = $anchor->copy()->startOfMonth();
                $local = $floor->copy()->setTimezone($tz);
                $months = ($local->year - $first->year) * 12 + ($local->month - $first->month);
                for ($k = max(0, intdiv(max(0, $months), $n) - 1), $i = 0; $i < self::MAX_STEPS && !$candidate; $k++, $i++) {
                    $month = $first->copy()->addMonthsNoOverflow($k * $n);
                    foreach (self::resolveDates($repeatOn, $month->daysInMonth) as $d) {
                        $c = $at($month->year, $month->month, $d);
                        if ($c->gt($floor)) {
                            $candidate = $c;
                            break;
                        }
                    }
                }
                break;

            case 'year':
                if (!$repeatOn) {
                    return null;
                }
                $chosenMonths = self::normalizeMonths($s->repeat_months ?? []) ?: [$anchor->month];
                $years = max(0, $floor->copy()->setTimezone($tz)->year - $anchor->year);
                for ($k = max(0, intdiv($years, $n) - 1), $i = 0; $i < self::MAX_STEPS && !$candidate; $k++, $i++) {
                    $year = $anchor->year + $k * $n;
                    foreach ($chosenMonths as $m) {
                        $days = Carbon::create($year, $m, 1, 0, 0, 0, $tz)->daysInMonth;
                        foreach (self::resolveDates($repeatOn, $days) as $d) {
                            $c = $at($year, $m, $d);
                            if ($c->gt($floor)) {
                                $candidate = $c;
                                break 2;
                            }
                        }
                    }
                }
                break;
        }

        if (!$candidate) {
            return null;
        }
        if (!empty($s->end_date)) {
            $end = Carbon::parse((string) $s->end_date, $tz)->endOfDay();
            if ($candidate->copy()->setTimezone($tz)->gt($end)) {
                return null;
            }
        }
        return $candidate;
    }

    /**
     * The period a send covers, as local dates [start, end] for the report pages: from the previous send ($previous,
     * else one interval back) up to the day before this send; an hourly report also covers the send day so far.
     */
    public static function period(object $s, CarbonInterface $occurrence, ?CarbonInterface $previous = null): array
    {
        $tz = self::tz();
        $n = max(1, (int) $s->repeat_interval);
        $occ = Carbon::parse($occurrence)->setTimezone($tz);
        if ($previous) {
            $prev = Carbon::parse($previous)->setTimezone($tz);
        } else {
            $prev = match ((string) $s->repeat_unit) {
                'hour' => $occ->copy()->subHours($n),
                'week' => $occ->copy()->subWeeks($n),
                'month' => $occ->copy()->subMonthsNoOverflow($n),
                'year' => $occ->copy()->subYearsNoOverflow($n),
                default => $occ->copy()->subDays($n),
            };
        }
        $start = $prev->copy()->startOfDay();
        $end = $s->repeat_unit === 'hour' ? $occ->copy()->endOfDay() : $occ->copy()->subDay()->endOfDay();
        if ($end->lt($start)) {
            $end = $start->copy()->endOfDay();
        }
        return [$start, $end];
    }

    /** "Every 1 month on date 31 · 2 recipients · 09:00 · No end date" (also shown in the e-mail). */
    public static function summary(object $s, int $recipients): string
    {
        $unit = (string) $s->repeat_unit;
        $n = max(1, (int) $s->repeat_interval);
        $repeatOn = self::normalizeRepeatOn($unit, $s->repeat_on ?? []);
        $text = 'Every ' . $n . ' ' . $unit . ($n === 1 ? '' : 's');
        if ($unit === 'week' && $repeatOn) {
            $text .= ' on ' . implode(', ', array_map('ucfirst', $repeatOn));
        } elseif (in_array($unit, ['month', 'year'], true) && $repeatOn) {
            if ($unit === 'year') {
                $months = self::normalizeMonths($s->repeat_months ?? []);
                if (!$months && !empty($s->activated_at)) {
                    $months = [(int) Carbon::parse($s->activated_at, 'UTC')->setTimezone(self::tz())->month];
                }
                if ($months) {
                    $text .= ' in ' . implode(', ', array_map(fn ($m) => Carbon::create(2000, $m, 1)->format('M'), $months));
                }
            }
            $text .= ' on ' . (count($repeatOn) === 1 ? 'date ' : 'dates ') . implode(', ', $repeatOn);
        }
        $parts = [$text, $recipients . ' recipient' . ($recipients === 1 ? '' : 's'),
            ($unit === 'hour' ? 'from ' : '') . substr((string) $s->send_time, 0, 5),
            !empty($s->end_date) ? 'Until ' . Carbon::parse((string) $s->end_date)->format('d M Y') : 'No end date'];
        return implode(' · ', $parts);
    }

    /** Recipient list from a comma / newline separated string or an array: trimmed, lower-cased, unique. */
    public static function parseRecipients($value): array
    {
        if (is_string($value) && str_starts_with(trim($value), '[')) {
            $decoded = json_decode($value, true);
            $value = is_array($decoded) ? $decoded : $value;
        }
        $items = is_array($value) ? $value : preg_split('/[,;\n\r]+/', (string) $value);
        $out = [];
        foreach ($items as $item) {
            $email = strtolower(trim((string) $item));
            if ($email !== '' && !in_array($email, $out, true)) {
                $out[] = $email;
            }
        }
        return $out;
    }

    public static function validTime(string $time): bool
    {
        return (bool) preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time);
    }

    private static function timeParts(string $time): array
    {
        if (!self::validTime(substr($time, 0, 5))) {
            return [9, 0];
        }
        return [(int) substr($time, 0, 2), (int) substr($time, 3, 2)];
    }
}
