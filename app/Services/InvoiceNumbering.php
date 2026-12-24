<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Invoice numbers (Invoice & Receipt Settings > Invoice numbering / Return numbering). Off by default.
 *
 * Format tokens, in braces:
 *  - any mix of D, M and Y is a date of the document: {DD} 05, {D} 5, {MM} 03, {M} 3, {MMM} Mar, {MMMM} March,
 *    {YY} 26, {YYYY} 2026, and combinations with - / . or spaces: {DDMMYY} 050326, {DD-MMMM-YYYY} 05-March-2026;
 *  - {SEQ} the running number, left-padded with zeros to the chosen digits;
 *  - {ORDER} the order id (invoices) or return id (returns); {SELLER} the seller id (empty for admin invoices).
 * Example: INV/{YYYY}/{MM}/{SEQ} -> INV/2026/12/00042.
 *
 * A number is given the first time the document is generated and stored in invoice_numbers, so a re-print shows the
 * same number. Counters are per document type and per seller (admin invoices: their own counter) and restart as
 * chosen: never, yearly, monthly or daily (by the document date).
 */
class InvoiceNumbering
{
    public const RESETS = ['never', 'yearly', 'monthly', 'daily'];
    private const TABLE = 'invoice_numbers';

    /** The stored number of a document, giving one when numbering is on and it has none yet. Null when off. */
    public static function assign(string $docType, int $refId, array $numbering, Carbon $date, ?int $sellerId = null): ?string
    {
        if (empty($numbering['enabled']) || $refId <= 0 || !Schema::hasTable(self::TABLE)) {
            return null;
        }
        $scope = (int) ($sellerId ?? 0);
        $existing = DB::table(self::TABLE)->where('doc_type', $docType)->where('seller_id', $scope)->where('ref_id', $refId)->value('number');
        if ($existing !== null) {
            return $existing;
        }
        $period = self::periodKey((string) ($numbering['reset'] ?? 'never'), $date);
        try {
            return DB::transaction(function () use ($docType, $refId, $numbering, $date, $scope, $period) {
                // Lock this counter's rows so two documents generated at the same moment cannot get the same sequence.
                $last = DB::table(self::TABLE)->where('doc_type', $docType)->where('seller_id', $scope)->where('period', $period)
                    ->lockForUpdate()->max('sequence');
                $sequence = max((int) $last + 1, max(1, (int) ($numbering['start'] ?? 1)));
                $number = self::format((string) $numbering['format'], $date, $sequence, (int) ($numbering['digits'] ?? 5), $refId, $scope ?: null);
                DB::table(self::TABLE)->insert([
                    'doc_type' => $docType, 'seller_id' => $scope, 'ref_id' => $refId, 'period' => $period,
                    'sequence' => $sequence, 'number' => $number, 'created_at' => now(), 'updated_at' => now(),
                ]);
                return $number;
            });
        } catch (\Illuminate\Database\UniqueConstraintViolationException $e) {
            // Generated twice at once: the other request stored it first.
            return DB::table(self::TABLE)->where('doc_type', $docType)->where('seller_id', $scope)->where('ref_id', $refId)->value('number');
        }
    }

    /** The number the next document would get (settings preview); nothing is stored. */
    public static function preview(string $docType, array $numbering, ?int $sellerId = null, ?Carbon $date = null): string
    {
        $date = $date ?: now();
        $scope = (int) ($sellerId ?? 0);
        $last = Schema::hasTable(self::TABLE)
            ? (int) DB::table(self::TABLE)->where('doc_type', $docType)->where('seller_id', $scope)->where('period', self::periodKey((string) ($numbering['reset'] ?? 'never'), $date))->max('sequence')
            : 0;
        $sequence = max($last + 1, max(1, (int) ($numbering['start'] ?? 1)));
        return self::format((string) ($numbering['format'] ?? '{SEQ}'), $date, $sequence, (int) ($numbering['digits'] ?? 5), 1001, $scope ?: null);
    }

    public static function format(string $format, Carbon $date, int $sequence, int $digits, int $refId = 0, ?int $sellerId = null): string
    {
        $digits = min(max($digits, 1), 10);
        $out = preg_replace_callback('/\{([^{}]{1,30})\}/', function ($m) use ($date, $sequence, $digits, $refId, $sellerId) {
            $token = $m[1];
            $upper = strtoupper(trim($token));
            if ($upper === 'SEQ') {
                return str_pad((string) $sequence, $digits, '0', STR_PAD_LEFT);
            }
            if ($upper === 'ORDER' || $upper === 'RETURN') {
                return (string) $refId;
            }
            if ($upper === 'SELLER') {
                return $sellerId ? (string) $sellerId : '';
            }
            if (preg_match('/^[DMYdmy\-\/. _]+$/', $token)) {
                return self::date($token, $date);
            }
            return $m[0]; // unknown token: kept as typed
        }, $format);
        return mb_substr(trim((string) $out), 0, 100);
    }

    /** "DD-MMMM-YYYY" -> "05-March-2026" (D/M/Y case-insensitive). */
    private static function date(string $pattern, Carbon $date): string
    {
        return preg_replace_callback('/D+|M+|Y+|d+|m+|y+/', function ($m) use ($date) {
            $run = strtoupper($m[0]);
            $len = strlen($run);
            return match ($run[0]) {
                'D' => $len >= 2 ? $date->format('d') : $date->format('j'),
                'M' => match (true) { $len >= 4 => $date->translatedFormat('F'), $len === 3 => $date->translatedFormat('M'), $len === 2 => $date->format('m'), default => $date->format('n') },
                'Y' => $len >= 3 ? $date->format('Y') : $date->format('y'),
            };
        }, $pattern);
    }

    private static function periodKey(string $reset, Carbon $date): string
    {
        return match ($reset) {
            'yearly' => $date->format('Y'),
            'monthly' => $date->format('Y-m'),
            'daily' => $date->format('Y-m-d'),
            default => 'all',
        };
    }

    /** Validation of a format: one {SEQ} at least, only known tokens. Null when valid, else the error key. */
    public static function formatError(string $format): ?string
    {
        if (trim($format) === '' || mb_strlen($format) > 60) {
            return 'invoice_number_format_invalid';
        }
        if (!preg_match('/\{\s*SEQ\s*\}/i', $format)) {
            return 'invoice_number_format_needs_seq';
        }
        preg_match_all('/\{([^{}]*)\}/', $format, $m);
        foreach ($m[1] as $token) {
            $u = strtoupper(trim($token));
            if (!in_array($u, ['SEQ', 'ORDER', 'RETURN', 'SELLER'], true) && !preg_match('/^[DMYdmy\-\/. _]+$/', $token)) {
                return 'invoice_number_format_unknown_token';
            }
        }
        return null;
    }
}
