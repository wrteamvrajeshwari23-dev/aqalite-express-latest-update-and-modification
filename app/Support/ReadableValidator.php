<?php

namespace App\Support;

use Illuminate\Validation\Validator;

/**
 * Every validator in the app (registered in AppServiceProvider). Nested keys read as words in messages:
 *   translations.4.name      -> "name"                 (one per language: the language index means nothing to the admin)
 *   components.0.percentage  -> "percentage (row 1)"
 *   files.0                  -> "file 1"
 * Custom attribute names a controller sets still win.
 */
class ReadableValidator extends Validator
{
    public function getDisplayableAttribute($attribute)
    {
        $primary = $this->getPrimaryAttribute($attribute);
        if (isset($this->customAttributes[$attribute]) || isset($this->customAttributes[$primary]) || !str_contains($attribute, '.')) {
            return parent::getDisplayableAttribute($attribute);
        }

        $words = fn ($key) => trim(str_replace('_', ' ', preg_replace('/_id$/', '', $key)));

        if (preg_match('/^translations\.[^.]+\.(\w+)$/', $attribute, $m)) {
            return $words($m[1]);
        }
        if (preg_match('/^(\w+)\.(\d+)\.(\w+)$/', $attribute, $m)) {
            return $words($m[3]) . ' (row ' . ((int) $m[2] + 1) . ')';
        }
        if (preg_match('/^(\w+)\.(\d+)$/', $attribute, $m)) {
            return rtrim($words($m[1]), 's') . ' ' . ((int) $m[2] + 1);
        }
        return parent::getDisplayableAttribute($attribute);
    }
}
