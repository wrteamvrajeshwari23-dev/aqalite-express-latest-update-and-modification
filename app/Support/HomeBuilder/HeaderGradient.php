<?php

namespace App\Support\HomeBuilder;

/**
 * Home Builder header gradient (background_fill = "gradient").
 *
 * Stored shape (same as homeBuilderHelpers.js):
 *   { type: linear|radial|angular|diamond, angle: 0-359, stops: [{ color: "#RRGGBB" | "#RRGGBBAA", position: 0-100 }] }
 * - angle follows CSS: 0 = towards the top, 90 = towards the right (clockwise). Used by linear and angular.
 * - radial and diamond spread from the centre; 100% reaches the middle of each edge.
 * - 2 to 10 stops; colours with an alpha byte are #RRGGBBAA (CSS order), like the other Home Builder colours.
 */
class HeaderGradient
{
    public const TYPES = ['linear', 'radial', 'angular', 'diamond'];
    public const MAX_STOPS = 10;

    /** Clean gradient (stops sorted by position), or null when it has fewer than 2 valid stops. */
    public static function normalize($value): ?array
    {
        if (!is_array($value)) {
            return null;
        }
        $stops = [];
        foreach ((array) ($value['stops'] ?? []) as $stop) {
            $color = is_array($stop) ? strtoupper(trim((string) ($stop['color'] ?? ''))) : '';
            if (!preg_match('/^#([0-9A-F]{6}|[0-9A-F]{8})$/', $color)) {
                continue;
            }
            $stops[] = ['color' => $color, 'position' => max(0, min(100, (int) round((float) ($stop['position'] ?? 0))))];
            if (count($stops) >= self::MAX_STOPS) {
                break;
            }
        }
        if (count($stops) < 2) {
            return null;
        }
        usort($stops, fn ($a, $b) => $a['position'] <=> $b['position']);

        $type = in_array($value['type'] ?? '', self::TYPES, true) ? $value['type'] : 'linear';
        $angle = ((int) round((float) ($value['angle'] ?? 180)) % 360 + 360) % 360;

        return ['type' => $type, 'angle' => $angle, 'stops' => $stops];
    }

    /** CSS background value for the website (same string the panel preview draws). */
    public static function css(?array $g): string
    {
        if (!$g) {
            return '';
        }
        $list = function (float $scale = 1.0) use ($g): string {
            return implode(', ', array_map(
                fn ($s) => $s['color'] . ' ' . self::num($s['position'] * $scale) . '%',
                $g['stops']
            ));
        };

        switch ($g['type']) {
            case 'radial':
                return 'radial-gradient(ellipse closest-side at center, ' . $list() . ')';
            case 'angular':
                return 'conic-gradient(from ' . $g['angle'] . 'deg at center, ' . $list() . ')';
            case 'diamond':
                // Four mirrored quadrants, each a corner-to-corner linear gradient.
                $stops = $list(0.5);
                return implode(', ', array_map(
                    fn ($c) => "linear-gradient(to {$c}, {$stops}) {$c} / 50.5% 50.5% no-repeat",
                    ['top left', 'top right', 'bottom left', 'bottom right']
                ));
            default:
                return 'linear-gradient(' . $g['angle'] . 'deg, ' . $list() . ')';
        }
    }

    /**
     * Header gradient keys added to an API header block (module layout or category tab).
     * When the fill is a gradient, background_color(_dark) becomes the first stop's colour so apps that
     * do not read gradients yet still show a matching colour.
     */
    public static function apiFields(array $cfg, string $color, string $colorDark): array
    {
        $light = self::normalize($cfg['background_gradient'] ?? null);
        $isGradient = ($cfg['background_fill'] ?? 'solid') === 'gradient' && $light !== null
            && ($cfg['background_theme'] ?? 'color') !== 'image';
        if (!$isGradient) {
            return [
                'background_fill' => 'solid',
                'background_gradient' => null,
                'background_gradient_dark' => null,
                'background_gradient_css' => '',
                'background_gradient_dark_css' => '',
                'background_color' => $color,
                'background_color_dark' => $colorDark,
            ];
        }
        // A blank dark gradient means "same as the light theme".
        $dark = self::normalize($cfg['background_gradient_dark'] ?? null) ?? $light;

        return [
            'background_fill' => 'gradient',
            'background_gradient' => $light,
            'background_gradient_dark' => $dark,
            'background_gradient_css' => self::css($light),
            'background_gradient_dark_css' => self::css($dark),
            'background_color' => substr($light['stops'][0]['color'], 0, 7),
            'background_color_dark' => substr($dark['stops'][0]['color'], 0, 7),
        ];
    }

    /** Default gradient offered when the admin first switches a header to "Gradient". */
    public static function defaultGradient(): array
    {
        return ['type' => 'linear', 'angle' => 180, 'stops' => [
            ['color' => '#FF7A00', 'position' => 0], ['color' => '#FFE94B', 'position' => 100],
        ]];
    }

    /**
     * Home Builder (admin) API: a stored header config with the gradient and module button colour keys always
     * present, so layouts saved before they existed come back in the same shape (solid fill, default gradient,
     * dark = same as light, module button colours off = system theme colours).
     */
    public static function withDefaults($cfg)
    {
        if (!is_array($cfg)) {
            return $cfg;
        }
        $cfg['background_fill'] = ($cfg['background_fill'] ?? 'solid') === 'gradient' ? 'gradient' : 'solid';
        $cfg['background_gradient'] = self::normalize($cfg['background_gradient'] ?? null) ?? self::defaultGradient();
        $cfg['background_gradient_dark'] = self::normalize($cfg['background_gradient_dark'] ?? null);
        // Header module button colours (on/off switch, background/icon/text, light + dark); see ModuleButtonColors.
        return ModuleButtonColors::withDefaults($cfg);
    }

    /** withDefaults() for every tab config of a category-wise layout map ({ tabKey: config }). */
    public static function mapWithDefaults($map)
    {
        if (!is_array($map)) {
            return $map;
        }
        foreach ($map as $key => $cfg) {
            if (is_array($cfg) && (isset($cfg['sections']) || isset($cfg['background_theme']))) {
                $map[$key] = self::withDefaults($cfg);
            }
        }
        return $map;
    }

    private static function num(float $n): string
    {
        return rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');
    }
}
