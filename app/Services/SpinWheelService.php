<?php

namespace App\Services;

use App\Models\OrderStatusList;
use App\Models\PromoCode;
use App\Models\RewardSpin;
use App\Models\SpinWheelCampaign;
use App\Models\SpinWheelSegment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Spin the wheel: a home-page game (no order or checkout needed), one live campaign per module.
 *
 * A campaign holds the rules (spins a day, lifetime spins, delivered orders needed, dates, daily wallet budget), the
 * design made in the admin UI builder (theme) and where the apps / website show it (placement). Its segments carry the
 * prizes (wallet money, a personal promo code, a personal cashback promo code created on the win, or nothing), a weight (chance) and an optional winner limit.
 * Results are decided on the server; weights are never sent to the apps.
 */
class SpinWheelService
{
    public const MIN_SEGMENTS = 2;
    public const MAX_SEGMENTS = 12;

    /** UI builder: every design value, with its default. */
    public const THEME_DEFAULTS = [
        'preset' => 'royal',
        'style' => 'gradient',          // gradient | flat
        'background' => '#1e1b4b',      // card / popup background
        'background_2' => '#4338ca',    // second gradient colour
        'rim' => '#f59e0b',
        'segment_border' => '#ffffff',
        'pointer' => '#ef4444',
        'lights' => 1,
        'light_color' => '#fde68a',
        'label_color' => '#ffffff',
        'label_size' => 'md',           // sm | md | lg
        'hub_color' => '#ffffff',
        'button_bg' => '#f59e0b',
        'button_text_color' => '#1f2937',
        'title_color' => '#ffffff',
        'subtitle_color' => '#c7d2fe',
        'spin_seconds' => 5,            // 3 - 10
        'confetti' => 1,
        'sound' => 1,
        'vibrate' => 1,
    ];

    /** Ready-made looks for the builder (each overrides part of THEME_DEFAULTS). */
    public const PRESETS = [
        'royal' => ['background' => '#1e1b4b', 'background_2' => '#4338ca', 'rim' => '#f59e0b', 'pointer' => '#ef4444', 'light_color' => '#fde68a',
            'button_bg' => '#f59e0b', 'button_text_color' => '#1f2937', 'title_color' => '#ffffff', 'subtitle_color' => '#c7d2fe', 'hub_color' => '#ffffff', 'segment_border' => '#ffffff', 'label_color' => '#ffffff'],
        'fresh' => ['background' => '#064e3b', 'background_2' => '#10b981', 'rim' => '#fef3c7', 'pointer' => '#f97316', 'light_color' => '#ffffff',
            'button_bg' => '#fef3c7', 'button_text_color' => '#064e3b', 'title_color' => '#ffffff', 'subtitle_color' => '#d1fae5', 'hub_color' => '#fef3c7', 'segment_border' => '#ecfdf5', 'label_color' => '#ffffff'],
        'candy' => ['background' => '#831843', 'background_2' => '#ec4899', 'rim' => '#ffffff', 'pointer' => '#facc15', 'light_color' => '#fef9c3',
            'button_bg' => '#facc15', 'button_text_color' => '#831843', 'title_color' => '#ffffff', 'subtitle_color' => '#fce7f3', 'hub_color' => '#ffffff', 'segment_border' => '#ffffff', 'label_color' => '#ffffff'],
        'midnight' => ['background' => '#0f172a', 'background_2' => '#1e293b', 'rim' => '#38bdf8', 'pointer' => '#22d3ee', 'light_color' => '#67e8f9',
            'button_bg' => '#22d3ee', 'button_text_color' => '#0f172a', 'title_color' => '#f8fafc', 'subtitle_color' => '#94a3b8', 'hub_color' => '#e2e8f0', 'segment_border' => '#0f172a', 'label_color' => '#ffffff'],
        'sunset' => ['background' => '#7c2d12', 'background_2' => '#f97316', 'rim' => '#fde047', 'pointer' => '#dc2626', 'light_color' => '#fef08a',
            'button_bg' => '#fde047', 'button_text_color' => '#7c2d12', 'title_color' => '#ffffff', 'subtitle_color' => '#ffedd5', 'hub_color' => '#ffffff', 'segment_border' => '#ffffff', 'label_color' => '#ffffff'],
    ];

    /**
     * Market stall design (UI builder): where the colours come from and the rim. Stored in the campaign's theme JSON next to
     * the keys above, but never sent in the customer payload (its shape is frozen); the apps get the colour keys above
     * filled from the palette instead (see theme() with a module id).
     */
    public const DESIGN_DEFAULTS = [
        'color_mode' => 'module',       // module (the module's theme palette) | fixed (one colour on every module)
        'fixed_color' => '#ff9900',     // main colour for fixed mode; shades 50-950 come from ThemeService::generatePalette
        'rim_style' => 'pegs',          // pegs | studs | gloss | metal | marquee | candy
        'colors' => [],                 // admin overrides per part (see COLOR_PARTS); missing = from the palette
        'segment_color_mode' => 'design',   // design (palette) | custom (each segment's own colour)
        'spin_effect' => 'smooth',      // see EFFECTS
        'tag_effect' => 'swing',
        'idle_effect' => 'sway',
        'button_effect' => 'pulse',
        'reveal_effect' => 'slide',
        'button_radius' => 14,          // px, every corner (0 = square, 28 = pill)
        'button_corners' => null,       // null = same radius on all corners; [top-left, top-right, bottom-right, bottom-left] px
        'button_width' => 100,          // % of the stall width (40-100), centred
    ];


    /** Animation choices of the stall (first = fallback). */
    public const EFFECTS = [
        'spin_effect' => ['smooth', 'bounce', 'ticks'],          // ticks = the price tag clicks on every segment it passes
        'tag_effect' => ['swing', 'wiggle', 'bounce', 'glow', 'none'],
        'idle_effect' => ['sway', 'turn', 'none'],               // the wheel while it waits for a spin
        'button_effect' => ['pulse', 'shine', 'none'],
        'reveal_effect' => ['slide', 'pop'],                     // how the prize receipt appears
    ];

    /** Stall parts whose colour the admin may override. */
    public const COLOR_PARTS = ['awning', 'tag', 'label', 'board', 'sign', 'frame', 'button', 'bulbs'];   // tag = price-tag pointer, label = prize text

    public const RIM_STYLES = ['pegs', 'studs', 'gloss', 'metal', 'marquee', 'candy'];

    /** Neutral steps the stall uses (same as the theme's neutral palette). */
    private const NEUTRAL = ['50' => '#ffffff', '100' => '#f7f7f7', '400' => '#bbbbbb', '700' => '#414141', '800' => '#212121', '900' => '#0d0d0d'];

    /** Where the game appears in the apps and the website. */
    public const PLACEMENT_DEFAULTS = [
        'home_popup' => 1,              // open by itself on the home screen
        'popup_frequency' => 'daily',   // once | daily | every_visit
        'popup_delay' => 3,             // seconds after the home screen opens
        'floating_button' => 1,         // a small wheel button on the home screen
        'floating_position' => 'right', // left | right
        'home_banner' => 0,             // a banner card in the home sections
        'show_to_guests' => 1,          // guests see the wheel and are asked to sign in to spin
    ];

    // ---------------------------------------------------------------- normalising (admin input and stored JSON)

    public static function design($in): array
    {
        $in = is_array($in) ? $in : [];
        $mode = ($in['color_mode'] ?? '') === 'fixed' ? 'fixed' : 'module';
        $fixed = $in['fixed_color'] ?? '';
        return [
            'color_mode' => $mode,
            'fixed_color' => is_string($fixed) && preg_match('/^#[0-9a-fA-F]{6}$/', $fixed) ? strtolower($fixed) : self::DESIGN_DEFAULTS['fixed_color'],
            'rim_style' => in_array($in['rim_style'] ?? '', self::RIM_STYLES, true) ? $in['rim_style'] : self::DESIGN_DEFAULTS['rim_style'],
            'colors' => self::colorOverrides($in['colors'] ?? []),
            'segment_color_mode' => ($in['segment_color_mode'] ?? $in['segment_colors'] ?? '') === 'custom' ? 'custom' : 'design',
            // The radius alone sets the shape; designs saved with the old shape choice keep their look (pill = 28, square = 0).
            'button_radius' => $radius = max(0, min(28, (int) (['pill' => 28, 'square' => 0][$in['button_shape'] ?? ''] ?? $in['button_radius'] ?? self::DESIGN_DEFAULTS['button_radius']))),
            'button_corners' => self::buttonCorners($in, $radius),
            'button_width' => max(40, min(100, (int) ($in['button_width'] ?? self::DESIGN_DEFAULTS['button_width']))),
        ] + self::effects($in);
    }

    /** Per-corner radii (4 x 0-28 px) or null for "same for all corners". The old Leaf shape becomes [r, 4, r, 4]; old Pill / Square use one radius. */
    private static function buttonCorners(array $in, int $radius): ?array
    {
        if (($in['button_shape'] ?? '') === 'leaf') {
            return [$radius, 4, $radius, 4];
        }
        if (in_array($in['button_shape'] ?? '', ['pill', 'square'], true)) {
            return null;
        }
        $c = $in['button_corners'] ?? null;
        if (!is_array($c) || count($c) !== 4) {
            return null;
        }
        return array_map(fn ($v) => max(0, min(28, (int) $v)), array_values($c));
    }

    private static function effects(array $in): array
    {
        $out = [];
        foreach (self::EFFECTS as $k => $opts) {
            $out[$k] = in_array($in[$k] ?? null, $opts, true) ? $in[$k] : (self::DESIGN_DEFAULTS[$k] ?? $opts[0]);
        }
        return $out;
    }

    private static function colorOverrides($in): array
    {
        $out = [];
        foreach (self::COLOR_PARTS as $k) {
            $v = is_array($in) ? ($in[$k] ?? null) : null;
            if (is_string($v) && preg_match('/^#[0-9a-fA-F]{6}$/', $v)) {
                $out[$k] = strtolower($v);
            }
        }
        return $out;
    }

    /** Primary palette (50-950) the stall is coloured from: the module's theme palette, or one generated from the fixed colour. */
    public static function palette(array $design, int $moduleId): array
    {
        static $byModule = [];
        $themes = app(ThemeService::class);
        if ($design['color_mode'] === 'fixed') {
            return array_map('strtolower', $themes->generatePalette($design['fixed_color']));
        }
        return $byModule[$moduleId] ??= array_map('strtolower', $themes->buildThemePayload($moduleId, false)['primary']);
    }

    private static function luminance(string $hex): float
    {
        $c = array_map(function ($i) use ($hex) {
            $v = hexdec(substr($hex, $i, 2)) / 255;
            return $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
        }, [1, 3, 5]);
        return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
    }

    private static function contrast(string $a, string $b): float
    {
        $x = self::luminance($a);
        $y = self::luminance($b);
        return (max($x, $y) + 0.05) / (min($x, $y) + 0.05);
    }

    /**
     * Stall colours from a palette (same rules as the builder preview, resources/js/views/Rewards/stallTheme.js):
     * the legacy theme colour keys the apps read, and one colour per segment (darker shades that keep white labels
     * readable, 3:1 or more, alternating with neutral 800 / 700).
     */
    public static function stallColors(array $p, string $rim, int $count, array $over = []): array
    {
        $white = self::NEUTRAL['50'];
        $onColor = fn ($bg) => self::contrast($bg, $white) >= self::contrast($bg, self::NEUTRAL['900']) ? $white : self::NEUTRAL['900'];
        $steps = ['500', '600', '700', '800', '900', '950'];
        $strong = $p['950'];
        foreach ($steps as $k) {
            if (self::contrast($p[$k], $white) >= 4.5) { $strong = $p[$k]; break; }
        }
        $deep = [];
        foreach ($steps as $k) {
            if (self::contrast($p[$k], $white) >= 3) {
                $dup = false;
                foreach ($deep as $d) { $dup = $dup || abs(self::luminance($d) - self::luminance($p[$k])) < 0.02; }
                if (!$dup) { $deep[] = $p[$k]; }
            }
        }
        $deep = $deep ?: [$p['950']];
        $segments = [];
        for ($i = 0; $i < $count; $i++) {
            $segments[] = $i % 2 ? [self::NEUTRAL['800'], self::NEUTRAL['700']][intdiv($i, 2) % 2] : $deep[intdiv($i, 2) % count($deep)];
        }
        $strong = $over['button'] ?? $strong;
        $awning = $over['awning'] ?? ($rim === 'marquee' ? $p['800'] : $p['500']);
        return [
            'theme' => [
                'style' => 'gradient', 'background' => $over['frame'] ?? $p['900'], 'background_2' => $p['700'], 'rim' => $awning,
                'segment_border' => $over['board'] ?? $p['50'], 'pointer' => $over['tag'] ?? $over['awning'] ?? $p['500'], 'lights' => $rim === 'marquee' ? 1 : 0, 'light_color' => $over['bulbs'] ?? $p['200'],
                'label_color' => $over['label'] ?? $white, 'hub_color' => $over['sign'] ?? $p['800'], 'button_bg' => $strong, 'button_text_color' => $onColor($strong),
                'title_color' => $white, 'subtitle_color' => $p['100'],
            ],
            'segments' => $segments,
        ];
    }

    /**
     * Legacy theme keys. With $moduleId the colour keys are filled from the stall design's palette, so the apps (which
     * read these keys) follow the module colour or the fixed colour.
     */
    public static function theme($in, ?int $moduleId = null): array
    {
        $in = is_array($in) ? $in : [];
        $out = [];
        foreach (self::THEME_DEFAULTS as $k => $d) {
            $v = $in[$k] ?? $d;
            if (is_string($d) && str_starts_with($d, '#')) {
                $out[$k] = is_string($v) && preg_match('/^#[0-9a-fA-F]{6}$/', $v) ? strtolower($v) : $d;
            } elseif (in_array($k, ['lights', 'confetti', 'sound', 'vibrate'], true)) {
                $out[$k] = filter_var($v, FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
            } elseif ($k === 'spin_seconds') {
                $out[$k] = max(3, min(10, (int) $v));
            } elseif ($k === 'style') {
                $out[$k] = $v === 'flat' ? 'flat' : 'gradient';
            } elseif ($k === 'label_size') {
                $out[$k] = in_array($v, ['sm', 'md', 'lg'], true) ? $v : 'md';
            } elseif ($k === 'preset') {
                $out[$k] = isset(self::PRESETS[$v]) ? $v : 'custom';
            }
        }
        if ($moduleId !== null) {
            $d = self::design($in);
            $out = array_merge($out, self::stallColors(self::palette($d, $moduleId), $d['rim_style'], 1, $d['colors'])['theme']);
        }
        return $out;
    }

    /**
     * The stall look the customer apps and the website draw: rim style, animation effects, button shape and the colour
     * overrides as saved, plus the palette they fall back to. Every key is always sent (campaigns saved before these settings get the defaults). `theme`
     * keeps its frozen shape; this is an added field.
     */
    public static function customerDesign($theme, ?int $moduleId = null): array
    {
        $d = self::design($theme);
        return [
            'rim_style' => $d['rim_style'],
            'spin_effect' => $d['spin_effect'],
            'tag_effect' => $d['tag_effect'],
            'idle_effect' => $d['idle_effect'],
            'button_effect' => $d['button_effect'],
            'reveal_effect' => $d['reveal_effect'],
            'button_radius' => $d['button_radius'],
            'button_corners' => $d['button_corners'],
            'button_width' => $d['button_width'],
            'colors' => (object) $d['colors'],   // {} when the admin changed none; keys from COLOR_PARTS
            // Shades 50-950 (hex) of the primary colour the stall is drawn from: the module's theme colour, or the campaign's fixed colour.
            // A part the admin did not override takes its shade of this palette (same rules as stallTheme.js buildStall).
            'palette' => $moduleId !== null ? (object) self::palette($d, $moduleId) : (object) [],
        ];
    }

    public static function placement($in): array
    {
        $in = is_array($in) ? $in : [];
        $out = [];
        foreach (self::PLACEMENT_DEFAULTS as $k => $d) {
            $v = $in[$k] ?? $d;
            if ($k === 'popup_frequency') {
                $out[$k] = in_array($v, ['once', 'daily', 'every_visit'], true) ? $v : 'daily';
            } elseif ($k === 'floating_position') {
                $out[$k] = $v === 'left' ? 'left' : 'right';
            } elseif ($k === 'popup_delay') {
                $out[$k] = max(0, min(60, (int) $v));
            } else {
                $out[$k] = filter_var($v, FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
            }
        }
        return $out;
    }

    /** live | scheduled | ended | inactive */
    public static function state(SpinWheelCampaign $c): string
    {
        if (!$c->is_active) {
            return 'inactive';
        }
        if ($c->start_at && $c->start_at->isFuture()) {
            return 'scheduled';
        }
        if ($c->end_at && $c->end_at->isPast()) {
            return 'ended';
        }
        return 'live';
    }

    /** The module's live campaign with at least two active segments, or null. */
    public static function live(int $moduleId): ?SpinWheelCampaign
    {
        $c = SpinWheelCampaign::withoutGlobalScope('module')->where('module_id', $moduleId)->where('is_active', 1)
            ->where(fn ($q) => $q->whereNull('start_at')->orWhere('start_at', '<=', now()))
            ->where(fn ($q) => $q->whereNull('end_at')->orWhere('end_at', '>=', now()))
            ->orderByDesc('id')->first();
        if (!$c || self::activeSegments($c)->count() < self::MIN_SEGMENTS) {
            return null;
        }
        return $c;
    }

    public static function activeSegments(SpinWheelCampaign $c)
    {
        return SpinWheelSegment::withoutGlobalScope('module')->where('campaign_id', $c->id)->where('status', 1)->orderBy('sort')->orderBy('id')->get();
    }

    // ---------------------------------------------------------------- customer

    private static function spinsToday(int $userId, int $campaignId): int
    {
        return RewardSpin::where('user_id', $userId)->where('campaign_id', $campaignId)->where('status', 'used')->where('used_at', '>=', today())->count();
    }

    private static function spinsEver(int $userId, int $campaignId): int
    {
        return RewardSpin::where('user_id', $userId)->where('campaign_id', $campaignId)->where('status', 'used')->count();
    }

    /** Orders of the customer with every kept item delivered / picked up. */
    public static function deliveredOrders(int $userId): int
    {
        $done = [OrderStatusList::$delivered, OrderStatusList::$selfPickupPicked];
        $gone = [OrderStatusList::$cancelled, OrderStatusList::$returned];
        return (int) DB::table('orders as o')->where('o.user_id', $userId)
            ->whereExists(fn ($q) => $q->from('order_items as i')->whereColumn('i.order_id', 'o.id')->whereNull('i.deleted_at')->whereIn('i.active_status', $done))
            ->whereNotExists(fn ($q) => $q->from('order_items as i')->whereColumn('i.order_id', 'o.id')->whereNull('i.deleted_at')
                ->whereNotIn('i.active_status', array_merge($done, $gone)))
            ->count();
    }

    /** Why the customer cannot spin now (translation key), or null. */
    private static function blocked(?int $userId, SpinWheelCampaign $c): ?string
    {
        if (!$userId) {
            return 'login_to_spin';
        }
        if ($c->min_delivered_orders > 0 && self::deliveredOrders($userId) < $c->min_delivered_orders) {
            return 'spin_wheel_min_orders';
        }
        if ($c->max_spins_per_user > 0 && self::spinsEver($userId, $c->id) >= $c->max_spins_per_user) {
            return 'spin_lifetime_limit_reached';
        }
        if ($c->spins_per_day > 0 && self::spinsToday($userId, $c->id) >= $c->spins_per_day) {
            return 'spin_daily_limit_reached';
        }
        return null;
    }

    /**
     * Segment colours from the stall design: segment id => colour (empty = each segment keeps its own colour). The colour
     * follows the prize's place among ALL prizes, on or off, so turning one prize off never recolours the others.
     */
    public static function segmentColors(SpinWheelCampaign $c): array
    {
        $d = self::design($c->theme);
        if ($d['segment_color_mode'] === 'custom') {
            return [];
        }
        $ids = SpinWheelSegment::withoutGlobalScope('module')->where('campaign_id', $c->id)->orderBy('sort')->orderBy('id')->pluck('id')->all();
        if (!$ids) {
            return [];
        }
        $colors = self::stallColors(self::palette($d, (int) $c->module_id), $d['rim_style'], count($ids))['segments'];
        return array_combine($ids, array_slice($colors, 0, count($ids)));
    }

    private static function segmentPayload(SpinWheelSegment $s, ?string $color = null): array
    {
        return ['id' => $s->id, 'label' => $s->label, 'color' => $color ?? $s->color, 'reward_type' => $s->reward_type,
            'value_type' => $s->value_type, 'value' => (float) $s->value];
    }

    /** Everything the home screen needs to draw and run the wheel (guests included). */
    public function wheel(?int $userId, int $moduleId): array
    {
        $c = self::live($moduleId);
        if (!$c || (!$userId && !self::placement($c->placement)['show_to_guests'])) {
            return ['enabled' => false, 'campaign' => null, 'segments' => [], 'user' => null, 'history' => []];
        }
        $blocked = self::blocked($userId, $c);
        $segments = self::activeSegments($c);
        $colors = self::segmentColors($c);
        $left = null;
        if ($userId && $c->spins_per_day > 0) {
            $left = max(0, $c->spins_per_day - self::spinsToday($userId, $c->id));
            if ($c->max_spins_per_user > 0) {
                $left = min($left, max(0, $c->max_spins_per_user - self::spinsEver($userId, $c->id)));
            }
        }
        return [
            'enabled' => true,
            'campaign' => [
                'id' => $c->id, 'title' => $c->title, 'subtitle' => (string) $c->subtitle, 'button_text' => $c->button_text ?: 'SPIN',
                'terms' => (string) $c->terms, 'start_at' => $c->start_at?->toIso8601String(), 'end_at' => $c->end_at?->toIso8601String(),
                'spins_per_day' => (int) $c->spins_per_day, 'max_spins_per_user' => (int) $c->max_spins_per_user,
                'min_delivered_orders' => (int) $c->min_delivered_orders,
                'theme' => self::theme($c->theme, (int) $c->module_id), 'design' => self::customerDesign($c->theme, (int) $c->module_id), 'placement' => self::placement($c->placement),
            ],
            'segments' => $segments->values()->map(fn ($s) => self::segmentPayload($s, $colors[$s->id] ?? null)),
            'user' => [
                'logged_in' => (bool) $userId,
                'can_spin' => $blocked === null,
                'reason' => $blocked,
                'spins_left_today' => $left,                           // null = no daily limit
                'next_spin_at' => $blocked === 'spin_daily_limit_reached' ? today()->addDay()->toIso8601String() : null,
                'delivered_orders' => $userId && $c->min_delivered_orders > 0 ? self::deliveredOrders($userId) : null,
            ],
            'history' => $userId ? $this->history($userId, 10) : [],
        ];
    }

    private function historyQuery(int $userId, ?int $moduleId)
    {
        return RewardSpin::where('user_id', $userId)->where('status', 'used')->whereNotNull('campaign_id')
            ->when($moduleId, fn ($q) => $q->whereIn('campaign_id', SpinWheelCampaign::withoutGlobalScope('module')->where('module_id', $moduleId)->select('id')));
    }

    /** The customer's spins on one module's campaigns ($moduleId null: every module), newest first, with the slice they landed on. */
    public function history(int $userId, int $limit = 20, ?int $moduleId = null, int $offset = 0): array
    {
        $rows = $this->historyQuery($userId, $moduleId)->orderByDesc('used_at')->orderByDesc('id')->offset($offset)->limit($limit)
            ->get(['id', 'campaign_id', 'segment_id', 'label', 'reward_type', 'reward_value', 'promo_code_id', 'used_at']);
        $byCampaign = [];
        return $rows->map(function ($r) use (&$byCampaign) {
            if (!array_key_exists($r->campaign_id, $byCampaign)) {
                $c = SpinWheelCampaign::withoutGlobalScope('module')->find($r->campaign_id);
                $byCampaign[$r->campaign_id] = $c ? self::activeSegments($c) : null;
            }
            return $this->result($r, $byCampaign[$r->campaign_id]);
        })->all();
    }

    public function historyCount(int $userId, ?int $moduleId = null): int
    {
        return $this->historyQuery($userId, $moduleId)->count();
    }

    private function result(RewardSpin $r, $segments = null): array
    {
        $promo = $r->promo_code_id ? PromoCode::withoutGlobalScopes()->where('id', $r->promo_code_id)->first(['promo_code', 'end_date', 'minimum_order_amount', 'discount_type', 'max_discount_amount']) : null;
        return [
            'spin_id' => $r->id,
            'segment_id' => $r->segment_id,
            'segment_index' => $segments && $r->segment_id && ($i = $segments->values()->search(fn ($g) => $g->id === $r->segment_id)) !== false ? $i : null,   // where the wheel must stop (null: that prize is off now)
            'label' => $r->label,
            'reward_type' => $r->reward_type,
            'reward_value' => (float) $r->reward_value,
            'won' => $r->reward_type !== 'none',
            'promo_code' => $promo?->promo_code,
            'promo_valid_till' => $promo?->end_date,
            'promo_min_order_amount' => $promo ? (float) $promo->minimum_order_amount : null,
            'promo_discount_type' => $promo?->discount_type,
            'promo_max_amount' => $promo && (float) $promo->max_discount_amount > 0 ? (float) $promo->max_discount_amount : null,
            'used_at' => $r->used_at?->toIso8601String(),
        ];
    }

    /**
     * Spin once. $token (from the app, per tap) makes a retried request return the same result instead of a new spin.
     * Throws \RuntimeException(translation key) when the customer cannot spin.
     */
    public function spin(int $userId, int $moduleId, ?string $token = null): array
    {
        $token = $token !== null && preg_match('/^[A-Za-z0-9_\-]{8,64}$/', $token) ? $token : null;
        if ($token && ($done = RewardSpin::where('user_id', $userId)->where('request_token', $token)->first())) {
            $c = SpinWheelCampaign::withoutGlobalScope('module')->find($done->campaign_id);
            return $this->result($done, $c ? self::activeSegments($c) : null) + ['repeated' => true, 'spins_left_today' => null];
        }
        $c = self::live($moduleId);
        if (!$c) {
            throw new \RuntimeException('spin_wheel_not_available');
        }
        $result = DB::transaction(function () use ($userId, $c, $token, $moduleId) {
            // Serialise spins of one campaign so winner limits and the daily budget cannot be overrun.
            $c = SpinWheelCampaign::withoutGlobalScope('module')->whereKey($c->id)->lockForUpdate()->first();
            if ($why = self::blocked($userId, $c)) {
                throw new \RuntimeException($why);
            }
            $segments = self::activeSegments($c);
            $wins = RewardSpin::where('campaign_id', $c->id)->where('status', 'used')->whereNotNull('segment_id')
                ->selectRaw('segment_id, COUNT(*) n')->groupBy('segment_id')->pluck('n', 'segment_id');
            $budgetSpent = $c->daily_budget > 0 && (float) RewardSpin::where('campaign_id', $c->id)->where('reward_type', 'wallet')
                ->where('used_at', '>=', today())->sum('reward_value') >= $c->daily_budget;
            $pool = $segments->reject(fn ($s) => ($s->winner_limit > 0 && ($wins[$s->id] ?? 0) >= $s->winner_limit)
                || ($budgetSpent && $s->reward_type === 'wallet'));
            $segment = RewardService::pick($pool) ?? $pool->firstWhere('reward_type', 'none') ?? $segments->firstWhere('reward_type', 'none');
            if (!$segment) {
                throw new \RuntimeException('spin_wheel_not_available');   // every prize used up and no "no luck" segment
            }
            // For checking the prize chances: what could be won on this spin (id:weight) and what was picked.
            Log::info('[SpinWheel] campaign ' . $c->id . ' user ' . $userId . ' picked ' . $segment->id . ' (' . $segment->reward_type . ') from '
                . $pool->map(fn ($s) => $s->id . ':' . (int) $s->weight)->implode(','));
            $spin = RewardSpin::create(['user_id' => $userId, 'campaign_id' => $c->id, 'request_token' => $token, 'source' => 'wheel',
                'status' => 'used', 'available_at' => now(), 'used_at' => now(), 'segment_id' => $segment->id, 'label' => $segment->label]);
            $prize = $segment->reward_type === 'wallet' ? $segment->replicate()->forceFill(['value_type' => 'amount']) : $segment;
            $r = app(RewardService::class)->grant($userId, $prize, 0.0, $moduleId, 'spin', $spin->id, (string) $c->code_prefix);
            $spin->forceFill(['reward_type' => $r['reward_type'], 'reward_value' => $r['reward_value'], 'promo_code_id' => $r['promo_code_id']])->save();
            return [$spin, $segments, $c];
        });
        [$spin, $segments, $c] = $result;
        if ($spin->reward_type !== 'none') {
            app(RewardService::class)->notify($userId, 'spin_wheel_won', $moduleId, (int) $spin->id);
        }
        $left = $c->spins_per_day > 0 ? max(0, $c->spins_per_day - self::spinsToday($userId, $c->id)) : null;
        return $this->result($spin, $segments) + ['repeated' => false, 'spins_left_today' => $left];
    }
}
