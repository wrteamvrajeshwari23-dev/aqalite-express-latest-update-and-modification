<?php

namespace App\Support\HomeBuilder;

use Carbon\Carbon;

/**
 * Animated effect over the home header or a section. The apps and website draw it themselves; the API only
 * says which one: effect, effect_color(_dark) ('' = the area's text colour), effect_speed, effect_intensity
 * and, for the 'image' effect, effect_image_url, effect_direction and effect_position.
 *
 * The config holds a default effect plus an optional effect_calendar of dated entries (starts_at / ends_at in
 * UTC, optionally repeating every year). The first live entry wins; the server decides, so clients need no
 * date logic. Mirrored for the panel preview in effectHelpers.js.
 */
class HomeEffect
{
    public const TYPES = ['none', 'dots', 'particles', 'snow', 'confetti', 'bubbles', 'sparkles', 'fireworks', 'gradient', 'waves', 'image'];
    public const SPEEDS = ['slow', 'normal', 'fast'];
    public const INTENSITIES = ['few', 'normal', 'many'];
    public const DIRECTIONS = ['down', 'left_to_right', 'right_to_left', 'back_and_forth',
        'bottom_left_to_top_right', 'bottom_right_to_top_left', 'top_left_to_bottom_right', 'top_right_to_bottom_left'];
    /** Directions that run along one line (they have a path). */
    public const SIDEWAYS = ['left_to_right', 'right_to_left', 'back_and_forth'];
    /** Effects made of separate pieces: these also allow 'single' (one piece). */
    public const PIECES = ['particles', 'snow', 'confetti', 'bubbles', 'sparkles', 'fireworks', 'image'];
    public const PATHS = ['straight', 'wave', 'bounce'];
    public const POSITIONS = ['top', 'middle', 'bottom'];

    public const SCOPES = ['header', 'screen'];
    /** Gentle motion on the call-to-action buttons (Shop now, cart). The apps and website draw it. */
    public const CTA_ANIMATIONS = ['none', 'pulse', 'bounce', 'shake', 'wiggle', 'heartbeat', 'glow', 'float'];
    /**
     * The effect to show now, plus effect_second: another one drawn together with it. Any further effects (no limit)
     * are listed in effect_more, a key that is sent only when there are any.
     */
    public static function fields(array $cfg, ?string $device = null): array
    {
        $cfg = self::liveEntry($cfg) ?? $cfg;
        $second = $cfg['effect_second'] ?? null;
        $fields = self::layer($cfg, $device) + ['effect_second' => self::layer(is_array($second) ? $second : [], $device)];

        foreach (self::moreLayers($cfg, $device) as [, $layer]) {
            $fields['effect_more'][] = $layer;
        }

        return $fields;
    }

    /** Header fields: each effect also says whether it covers the header or the whole home screen. */
    public static function headerFields(array $cfg, ?string $device = null): array
    {
        $picked = self::liveEntry($cfg) ?? $cfg;
        $scope = static fn($layer): string => is_array($layer) && in_array($layer['effect_scope'] ?? '', self::SCOPES, true)
            ? $layer['effect_scope'] : 'header';

        $fields = self::fields($cfg, $device) + ['effect_scope' => $scope($picked)];
        $fields['effect_second']['effect_scope'] = $scope($picked['effect_second'] ?? null);
        foreach (self::moreLayers($picked, $device) as $i => [$saved]) {
            $fields['effect_more'][$i]['effect_scope'] = $scope($saved);
        }

        $fields['cta_animation'] = in_array($cfg['cta_animation'] ?? '', self::CTA_ANIMATIONS, true) ? $cfg['cta_animation'] : 'none';

        return $fields;
    }

    /** [saved config, cleaned layer] of each effect in effect_more that shows something. */
    private static function moreLayers(array $cfg, ?string $device = null): array
    {
        $more = $cfg['effect_more'] ?? null;
        $out = [];
        foreach (is_array($more) ? array_values($more) : [] as $saved) {
            if (is_array($saved) && ($layer = self::layer($saved, $device))['effect'] !== 'none') {
                $out[] = [$saved, $layer];
            }
        }

        return $out;
    }

    /** False when the effect is switched off for this device (effect_platforms: {app, tablet, web}); no device = on. */
    private static function shownOn(array $cfg, ?string $device): bool
    {
        $platforms = $cfg['effect_platforms'] ?? null;
        if ($device === null || !is_array($platforms) || !array_key_exists($device, $platforms)) {
            return true;
        }
        return filter_var($platforms[$device], FILTER_VALIDATE_BOOLEAN);
    }

    private static function layer(array $cfg, ?string $device = null): array
    {

        $text = static fn($value): string => trim((string) (is_scalar($value) ? $value : ''));
        $color = static function ($value) use ($text): string {
            $value = $text($value);
            return preg_match('/^#([0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})$/i', $value) ? $value : '';
        };
        $light = $color($cfg['effect_color'] ?? '');
        $dark = $color($cfg['effect_color_dark'] ?? '');
        $effect = in_array($cfg['effect'] ?? '', self::TYPES, true) && self::shownOn($cfg, $device) ? $cfg['effect'] : 'none';
        $image = $effect === 'image' ? $text($cfg['effect_image'] ?? '') : '';

        $direction = $effect === 'image' && in_array($cfg['effect_direction'] ?? '', self::DIRECTIONS, true) ? $cfg['effect_direction'] : 'down';
        $sideways = in_array($direction, self::SIDEWAYS, true);
        $intensities = in_array($effect, self::PIECES, true) ? array_merge(['single'], self::INTENSITIES) : self::INTENSITIES;

        return [
            'effect' => $effect === 'image' && $image === '' ? 'none' : $effect,
            'effect_color' => $light,
            'effect_color_dark' => $dark !== '' ? $dark : $light,
            'effect_speed' => in_array($cfg['effect_speed'] ?? '', self::SPEEDS, true) ? $cfg['effect_speed'] : 'normal',
            'effect_intensity' => in_array($cfg['effect_intensity'] ?? '', $intensities, true) ? $cfg['effect_intensity'] : 'normal',
            'effect_direction' => $direction,
            'effect_path' => $sideways && in_array($cfg['effect_path'] ?? '', self::PATHS, true) ? $cfg['effect_path'] : 'straight',
            // Sideways: the line it runs on. Other movements: the part of the area they stay in ('full' = all of it).
            'effect_position' => in_array($cfg['effect_position'] ?? '', self::POSITIONS, true) ? $cfg['effect_position']
                : ($sideways ? 'bottom' : 'full'),
            'effect_image_url' => $image,
        ];
    }

    private static function liveEntry(array $cfg): ?array
    {
        $calendar = $cfg['effect_calendar'] ?? null;
        foreach (is_array($calendar) ? $calendar : [] as $entry) {
            if (is_array($entry) && self::isLive($entry)) {
                return $entry;
            }
        }
        return null;
    }

    private static function isLive(array $entry): bool
    {
        $time = static function ($value): ?Carbon {
            if (!is_string($value) || trim($value) === '') {
                return null;
            }
            try {
                return Carbon::parse($value, 'UTC')->utc();
            } catch (\Exception $e) {
                return null;
            }
        };
        $from = $time($entry['starts_at'] ?? null);
        $until = $time($entry['ends_at'] ?? null);
        if ($from === null || $until === null || $until->lte($from)) {
            return false;
        }
        $now = Carbon::now('UTC');

        if (!filter_var($entry['yearly'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            return $now->gte($from) && $now->lt($until);
        }
        if ($now->lt($from)) {
            return false;
        }
        if ($until->gte($from->copy()->addYear())) {
            return true;
        }
        $day = static fn(Carbon $c): string => $c->format('m-d H:i:s');
        [$start, $end, $today] = [$day($from), $day($until), $day($now)];

        // A window such as 28 Dec to 3 Jan wraps over the new year.
        return $start <= $end ? ($today >= $start && $today < $end) : ($today >= $start || $today < $end);
    }
}
