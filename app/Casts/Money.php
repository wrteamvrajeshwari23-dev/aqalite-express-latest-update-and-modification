<?php

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;

/**
 * Money kept in float / double columns: rounded to 2 decimals when read and when saved, so floating-point noise
 * (472.0500000000001, 1962.300048828125) never reaches the panel or the apps and does not build up on repeated
 * additions. Stays a number in JSON; null stays null.
 */
class Money implements CastsAttributes
{
    public function get($model, string $key, $value, array $attributes)
    {
        return $value === null ? null : round((float) $value, 2);
    }

    public function set($model, string $key, $value, array $attributes)
    {
        return $value === null || $value === '' ? $value : round((float) $value, 2);
    }
}
