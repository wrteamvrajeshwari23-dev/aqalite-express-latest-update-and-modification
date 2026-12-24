<?php

namespace App\Casts;

use Carbon\Carbon;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;

/**
 * A timestamp stored as UTC wall time, whatever the app's runtime timezone (the store timezone setting changes it):
 * read as UTC, written converted to UTC. Schedule times compare correctly with Carbon::now().
 */
class UtcDateTime implements CastsAttributes
{
    public function get($model, string $key, $value, array $attributes)
    {
        return ($value === null || $value === '') ? null : Carbon::parse($value, 'UTC');
    }

    public function set($model, string $key, $value, array $attributes)
    {
        if ($value === null || $value === '') {
            return null;
        }
        $c = $value instanceof \DateTimeInterface ? Carbon::instance($value) : Carbon::parse($value, 'UTC');
        return $c->copy()->setTimezone('UTC')->format('Y-m-d H:i:s');
    }
}
