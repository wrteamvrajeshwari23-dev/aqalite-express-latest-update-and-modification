<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Carbon;

/**
 * Date-wise application logs.
 *
 * Laravel writes one file per day (config/logging.php "daily" channel): storage/logs/laravel-YYYY-MM-DD.log.
 * This service lists those days, reads the entries of one day, deletes days, and keeps only the last
 * N days (Setting "log_retention_days"). An old single laravel.log is split into daily files once.
 */
class LogFileService
{
    public const RETENTION_SETTING = 'log_retention_days';
    public const DEFAULT_RETENTION_DAYS = 7;
    public const MAX_RETENTION_DAYS = 365;

    /** Longest stack trace / message body returned for one entry. */
    private const MAX_DETAIL_BYTES = 20000;

    private const FILE_PATTERN = '/^laravel-(\d{4}-\d{2}-\d{2})\.log$/';
    private const ENTRY_HEADER = '/^\[(\d{4}-\d{2}-\d{2})[ T](\d{2}:\d{2}:\d{2})[^\]]*\]\s+([\w-]+)\.(\w+):\s?(.*)$/';

    public function directory(): string
    {
        return storage_path('logs');
    }

    public function retentionDays(): int
    {
        $days = (int) Setting::get_value(self::RETENTION_SETTING);
        return $days >= 1 ? min($days, self::MAX_RETENTION_DAYS) : self::DEFAULT_RETENTION_DAYS;
    }

    /** Path of the daily file for a Y-m-d date, or null when the date is not valid. */
    public function pathFor(string $date): ?string
    {
        if (!$this->isValidDate($date)) {
            return null;
        }
        return $this->directory() . DIRECTORY_SEPARATOR . "laravel-{$date}.log";
    }

    public function isValidDate(string $date): bool
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return false;
        }
        [$y, $m, $d] = array_map('intval', explode('-', $date));
        return checkdate($m, $d, $y);
    }

    /**
     * Every day that has a log file, newest first: [date, size, modified_at].
     */
    public function dates(): array
    {
        $days = [];
        foreach (glob($this->directory() . '/laravel-*.log') ?: [] as $path) {
            if (preg_match(self::FILE_PATTERN, basename($path), $m) && $this->isValidDate($m[1])) {
                $days[] = [
                    'date' => $m[1],
                    'size' => filesize($path) ?: 0,
                    'modified_at' => date('Y-m-d H:i:s', filemtime($path) ?: time()),
                ];
            }
        }
        usort($days, fn ($a, $b) => strcmp($b['date'], $a['date']));
        return $days;
    }

    /**
     * Entries of one day, newest first, filtered by level and search text, one page at a time.
     * Returns [entries, total, level_counts]. Only the requested page carries the full detail text.
     */
    public function entries(string $date, ?string $level, ?string $search, int $page, int $perPage): array
    {
        $path = $this->pathFor($date);
        if (!$path || !is_file($path)) {
            return ['entries' => [], 'total' => 0, 'level_counts' => []];
        }

        $level = $level ? strtolower($level) : null;
        $search = $search !== null && $search !== '' ? mb_strtolower($search) : null;

        // Pass 1: index every entry (offset, length, header fields) without keeping the bodies.
        $index = [];
        $counts = [];
        $handle = fopen($path, 'rb');
        $current = null;
        $offset = 0;
        while (($line = fgets($handle)) !== false) {
            $length = strlen($line);
            if (preg_match(self::ENTRY_HEADER, rtrim($line, "\r\n"), $m)) {
                if ($current) {
                    $index[] = $current;
                }
                $current = [
                    'time' => $m[2],
                    'env' => $m[3],
                    'level' => strtolower($m[4]),
                    'message' => mb_substr($m[5], 0, 500),
                    'offset' => $offset,
                    'length' => $length,
                ];
            } elseif ($current) {
                $current['length'] += $length;
            } else {
                // Text before the first header (e.g. a raw PHP warning) becomes its own entry.
                $current = ['time' => '', 'env' => '', 'level' => 'info', 'message' => mb_substr(trim($line), 0, 500), 'offset' => $offset, 'length' => $length];
            }
            $offset += $length;
        }
        if ($current) {
            $index[] = $current;
        }

        foreach ($index as $entry) {
            $counts[$entry['level']] = ($counts[$entry['level']] ?? 0) + 1;
        }

        // Filter (search needs the body, read it only for entries that pass the level filter).
        $matches = [];
        foreach (array_reverse($index) as $entry) {
            if ($level && $entry['level'] !== $level) {
                continue;
            }
            if ($search !== null) {
                $body = $this->readSlice($handle, $entry['offset'], min($entry['length'], self::MAX_DETAIL_BYTES * 5));
                if (!str_contains(mb_strtolower($body), $search)) {
                    continue;
                }
            }
            $matches[] = $entry;
        }

        $total = count($matches);
        $pageEntries = array_slice($matches, max(0, ($page - 1) * $perPage), $perPage);
        foreach ($pageEntries as &$entry) {
            $text = $this->readSlice($handle, $entry['offset'], min($entry['length'], self::MAX_DETAIL_BYTES));
            // Detail = everything after the first line (context JSON, stack trace).
            $newline = strpos($text, "\n");
            $entry['detail'] = $newline === false ? '' : rtrim(substr($text, $newline + 1));
            $entry['truncated'] = $entry['length'] > self::MAX_DETAIL_BYTES;
            unset($entry['offset'], $entry['length']);
        }
        unset($entry);
        fclose($handle);

        return ['entries' => $pageEntries, 'total' => $total, 'level_counts' => $counts];
    }

    public function delete(string $date): bool
    {
        $path = $this->pathFor($date);
        return $path && is_file($path) && @unlink($path);
    }

    /**
     * Delete daily files older than the retention window (today counts as day 1).
     * Returns the dates that were deleted.
     */
    public function prune(?int $days = null): array
    {
        $this->splitLegacyLog();

        $days = $days ?? $this->retentionDays();
        $oldestKept = Carbon::today()->subDays($days - 1)->toDateString();
        $deleted = [];
        foreach ($this->dates() as $day) {
            if ($day['date'] < $oldestKept && $this->delete($day['date'])) {
                $deleted[] = $day['date'];
            }
        }
        return $deleted;
    }

    /**
     * One-time move: split the old single storage/logs/laravel.log into laravel-YYYY-MM-DD.log files
     * (older entries go before anything already in that day's file), then remove laravel.log.
     */
    public function splitLegacyLog(): void
    {
        $legacy = $this->directory() . DIRECTORY_SEPARATOR . 'laravel.log';
        if (!is_file($legacy) || filesize($legacy) === 0) {
            if (is_file($legacy)) {
                @unlink($legacy);
            }
            return;
        }

        $lock = fopen($legacy, 'rb');
        if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
            return; // another request is splitting it
        }

        $fallbackDate = date('Y-m-d', filemtime($legacy) ?: time());
        $parts = []; // date => temp file handle
        $date = $fallbackDate;
        while (($line = fgets($lock)) !== false) {
            if (preg_match(self::ENTRY_HEADER, rtrim($line, "\r\n"), $m) && $this->isValidDate($m[1])) {
                $date = $m[1];
            }
            if (!isset($parts[$date])) {
                $parts[$date] = fopen($this->directory() . "/.split-{$date}.tmp", 'wb');
            }
            fwrite($parts[$date], $line);
        }

        foreach ($parts as $day => $handle) {
            $target = $this->pathFor($day);
            if (is_file($target)) {
                $existing = fopen($target, 'rb');
                stream_copy_to_stream($existing, $handle);
                fclose($existing);
            }
            fclose($handle);
            rename($this->directory() . "/.split-{$day}.tmp", $target);
        }

        flock($lock, LOCK_UN);
        fclose($lock);
        @unlink($legacy);
    }

    private function readSlice($handle, int $offset, int $length): string
    {
        if ($length <= 0) {
            return '';
        }
        fseek($handle, $offset);
        return (string) fread($handle, $length);
    }
}
