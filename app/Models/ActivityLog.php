<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One create / edit / delete made in the admin panel or a seller panel (App\Support\ActivityRecorder writes the rows).
 * panel "admin" or "seller" (+ seller_id = the store). Rows older than the activity_log_retention_days setting are
 * deleted by the daily activity-logs:prune command.
 */
class ActivityLog extends Model
{
    public const UPDATED_AT = null;
    public const RETENTION_SETTING = 'activity_log_retention_days';
    public const DEFAULT_RETENTION_DAYS = 90;
    public const MAX_RETENTION_DAYS = 3650;

    protected $guarded = ['id'];

    protected $casts = [
        'changes' => 'array',
        'request_data' => 'array',
        'created_at' => 'datetime',
    ];

    public static function retentionDays(): int
    {
        $days = (int) (Setting::where('variable', self::RETENTION_SETTING)->value('value') ?: self::DEFAULT_RETENTION_DAYS);
        return max(1, min(self::MAX_RETENTION_DAYS, $days));
    }

    /** Delete rows older than the retention period; returns how many were deleted. */
    public static function prune(?int $days = null): int
    {
        $days = $days ?? self::retentionDays();
        $deleted = 0;
        do {   // in chunks, so a large table never locks for long
            $n = static::query()->where('created_at', '<', now()->subDays($days))->limit(5000)->delete();
            $deleted += $n;
        } while ($n === 5000);
        return $deleted;
    }
}
