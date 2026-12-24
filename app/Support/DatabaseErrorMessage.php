<?php

namespace App\Support;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Turns a raw database / framework error into a message an admin can act on, without SQL, table names, hosts or
 * file paths. Used everywhere an API answer could carry such text: the exception handler (uncaught QueryException),
 * CommonHelper::responseError() and the panel write guard (controllers that return $e->getMessage() themselves).
 *
 *   Data too long for column 'subtitle'       -> "The subtitle may not be greater than 255 characters."
 *   Numeric value out of range for 'per_km'   -> "The per km value is too large."
 *   Incorrect integer value ... column 'x'    -> "The x must be a number."
 *   Column 'x' cannot be null                 -> "The x field is required."
 *   Duplicate entry ... for key 'a_b_unique'  -> "This b already exists."
 *   anything else that looks internal         -> "Something went wrong" (translated)
 */
class DatabaseErrorMessage
{
    private const INTERNAL = '/SQLSTATE|\(SQL:|SQL: (insert|update|select|delete)|Connection: mysql|Stack trace|Illuminate\\\\|\/vendor\/|\/var\/www|\/home\/|\/Users\//i';

    /** True when the text carries internal details that must never reach the browser. */
    public static function isInternal($text): bool
    {
        return is_string($text) && $text !== '' && (bool) preg_match(self::INTERNAL, $text);
    }

    /** A readable message for an internal error text (logs the original). Non-internal text is returned unchanged. */
    public static function friendly($text): string
    {
        if (!self::isInternal($text)) {
            return (string) $text;
        }
        Log::error('Internal error hidden from API response: ' . Str::limit($text, 2000));

        $column = null;
        if (preg_match("/for column '([^']+)'/i", $text, $m) || preg_match("/Column '([^']+)' cannot be null/i", $text, $m)) {
            $column = $m[1];
        }
        $field = $column ? self::human($column) : null;

        if (stripos($text, 'Data too long') !== false && $field) {
            $max = self::columnLength(self::table($text), $column);
            return $max ? __('the_label_may_not_be_greater_than_max_characters', ['label' => $field, 'max' => $max]) : __('the_label_is_too_long', ['label' => $field]);
        }
        if (stripos($text, 'out of range') !== false && $field) {
            return __('the_label_value_is_too_large', ['label' => $field]);
        }
        if (preg_match('/Incorrect (integer|decimal|double) value/i', $text) && $field) {
            return __('the_label_must_be_a_number', ['label' => $field]);
        }
        if (stripos($text, 'cannot be null') !== false && $field) {
            return __('the_label_field_is_required', ['label' => $field]);
        }
        if (stripos($text, 'Duplicate entry') !== false) {
            if (preg_match("/for key '([^']+)'/i", $text, $k)) {
                $key = preg_replace('/^.*\./', '', $k[1]);
                $key = preg_replace('/(_unique|_index|_primary)$/', '', $key);
                $parts = explode('_', $key);
                return __('this_field_already_exists', ['field' => self::human(end($parts))]);
            }
            return __('this_record_already_exists');
        }
        if (stripos($text, 'foreign key constraint fails') !== false) {
            return __('this_record_is_still_used_elsewhere');
        }

        $generic = __('something_went_wrong');
        return $generic === 'something_went_wrong' ? 'Something went wrong!' : $generic;
    }

    /** "per_km_charge" -> "per km charge", "category_id" -> "category". */
    public static function human(string $column): string
    {
        $column = preg_replace('/_id$/', '', $column);
        return trim(str_replace('_', ' ', $column));
    }

    private static function table(string $text): ?string
    {
        if (preg_match('/(?:insert into|update|into) `([^`]+)`/i', $text, $m)) {
            return $m[1];
        }
        return null;
    }

    private static function columnLength(?string $table, string $column): ?int
    {
        if (!$table) {
            return null;
        }
        try {
            foreach (Schema::getColumns($table) as $col) {
                if (($col['name'] ?? null) === $column && preg_match('/\((\d+)\)/', (string) ($col['type'] ?? ''), $m)) {
                    return (int) $m[1];
                }
            }
        } catch (\Throwable $e) {
            // schema not readable: fall back to the generic "too long" text
        }
        return null;
    }
}
