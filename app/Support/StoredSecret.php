<?php

namespace App\Support;

use App\Models\Setting;

/**
 * Secrets kept in the settings table (SMTP password, Twilio auth token, ...) never go back to the browser.
 *
 *  - hide():  the page gets "" for the secret plus "<field>_is_set" (true when a value is saved), so it can show
 *             "saved, leave blank to keep" instead of the value.
 *  - submitted(): the value to save, or null when the field was left blank (= keep the saved one).
 *  - current(): the submitted value, or the saved one when the field was left blank (for checks and test sends).
 */
class StoredSecret
{
    /** @param array|\ArrayAccess $data settings keyed by variable */
    public static function hide(array $data, array $fields): array
    {
        foreach ($fields as $field) {
            $data[$field . '_is_set'] = trim((string) ($data[$field] ?? '')) !== '';
            $data[$field] = '';
        }
        return $data;
    }

    public static function submitted($value): ?string
    {
        $value = trim((string) $value);
        return $value === '' ? null : $value;
    }

    public static function current(string $field, $value): string
    {
        return self::submitted($value) ?? trim((string) Setting::get_value($field));
    }
}
