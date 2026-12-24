<?php

namespace App\Support\HomeBuilder;

/**
 * Home Builder header: colours of the module buttons (Ecommerce, Grocery, ...) shown in the header.
 *
 * Stored on every header config (module layout, and each category tab):
 *   module_colors_enabled    bool  off (default, and for layouts saved before it existed) = system theme colours
 *   module_colors_dark_same  bool  on = the dark theme uses the light colours (the *_dark keys are kept blank)
 *   module_active_bg_color / _icon_ / _text_  selected button: background, icon, text  (+ "_dark" twin each)
 *   module_bg_color / module_icon_color / module_text_color   other buttons: background, icon, text (+ "_dark")
 *
 * While enabled every light colour is required (and every dark one unless "same as light"), each a #RGB, #RRGGBB or
 * #RRGGBBAA hex. While disabled nothing is required: valid colours are kept so switching back on restores them, but
 * the customer API sends blanks so the apps / website use their own theme colours.
 */
class ModuleButtonColors
{
    /** Light-theme keys; each has a "<key>_dark" twin. Order = editor order. */
    public const KEYS = [
        'module_active_bg_color', 'module_active_icon_color', 'module_active_text_color',
        'module_bg_color', 'module_icon_color', 'module_text_color',
    ];

    public const COLOR_PATTERN = '/^#([0-9A-Fa-f]{3}|[0-9A-Fa-f]{6}|[0-9A-Fa-f]{8})$/';

    /** Translation key of each light key's label, for error messages. */
    private const LABELS = [
        'module_active_bg_color' => 'selected_button_background',
        'module_active_icon_color' => 'selected_button_icon',
        'module_active_text_color' => 'selected_button_text',
        'module_bg_color' => 'other_buttons_background',
        'module_icon_color' => 'other_buttons_icon',
        'module_text_color' => 'other_buttons_text',
    ];

    public static function isColor($value): bool
    {
        return is_string($value) && preg_match(self::COLOR_PATTERN, trim($value)) === 1;
    }

    private static function bool($value): bool
    {
        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * "Dark theme: same as light": the stored flag, or (layouts saved before the flag existed) on while every dark
     * colour is blank.
     */
    private static function darkSame(array $cfg): bool
    {
        if (array_key_exists('module_colors_dark_same', $cfg)) {
            return self::bool($cfg['module_colors_dark_same']);
        }
        foreach (self::KEYS as $k) {
            if (trim((string) ($cfg[$k . '_dark'] ?? '')) !== '') {
                return false;
            }
        }
        return true;
    }

    /** Every key present with its type (admin API read, and the shape a save stores). Missing flag = off. */
    public static function withDefaults(array $cfg): array
    {
        $cfg['module_colors_enabled'] = self::bool($cfg['module_colors_enabled'] ?? false);
        $cfg['module_colors_dark_same'] = self::darkSame($cfg);
        foreach (self::KEYS as $k) {
            $cfg[$k] = trim((string) ($cfg[$k] ?? ''));
            $cfg[$k . '_dark'] = trim((string) ($cfg[$k . '_dark'] ?? ''));
        }
        return $cfg;
    }

    /**
     * Save-time check of one header config. Returns [field => message]; empty when valid.
     * $where names the config in the message (e.g. a category tab), '' for a module layout.
     */
    public static function errors(array $cfg, string $where = ''): array
    {
        if (!self::bool($cfg['module_colors_enabled'] ?? false)) {
            return [];
        }
        $themes = ['' => __('light_theme')];
        if (!self::darkSame($cfg)) {
            $themes['_dark'] = __('dark_theme');
        }
        $prefix = $where !== '' ? $where . ' — ' : '';
        $errors = [];
        foreach ($themes as $suffix => $themeName) {
            foreach (self::KEYS as $k) {
                $label = __(self::LABELS[$k]);
                $value = trim((string) ($cfg[$k . $suffix] ?? ''));
                if ($value === '') {
                    $errors[$k . $suffix] = $prefix . __('module_button_color_required', ['field' => $label, 'theme' => $themeName]);
                } elseif (!self::isColor($value)) {
                    $errors[$k . $suffix] = $prefix . __('module_button_color_invalid', ['field' => $label, 'theme' => $themeName]);
                }
            }
        }
        return $errors;
    }

    /**
     * Stored shape after a valid save: flags as booleans, colours trimmed and upper-cased; "same as light" blanks
     * the dark colours; while disabled an invalid colour is dropped (nothing is required then).
     */
    public static function clean(array $cfg): array
    {
        $cfg = self::withDefaults($cfg);
        foreach (self::KEYS as $k) {
            foreach ([$k, $k . '_dark'] as $key) {
                $cfg[$key] = self::isColor($cfg[$key]) ? strtoupper($cfg[$key]) : '';
            }
            if ($cfg['module_colors_dark_same']) {
                $cfg[$k . '_dark'] = '';
            }
        }
        return $cfg;
    }

    /**
     * Customer API fields. Disabled: flag false and every colour blank (clients use their system theme colours).
     * Enabled: all twelve colours filled — a dark colour is the light one when "same as light" is on (or left blank).
     */
    public static function apiFields(array $cfg): array
    {
        $enabled = self::bool($cfg['module_colors_enabled'] ?? false);
        $same = self::darkSame($cfg);
        $out = ['module_colors_enabled' => $enabled, 'module_colors_dark_same' => $same];
        foreach (self::KEYS as $k) {
            $light = $enabled && self::isColor($cfg[$k] ?? '') ? strtoupper(trim($cfg[$k])) : '';
            $dark = $enabled && !$same && self::isColor($cfg[$k . '_dark'] ?? '') ? strtoupper(trim($cfg[$k . '_dark'])) : '';
            $out[$k] = $light;
            $out[$k . '_dark'] = $dark !== '' ? $dark : $light;
        }
        return $out;
    }

    /** Blank fields (empty layout / new config). */
    public static function blank(): array
    {
        $out = ['module_colors_enabled' => false, 'module_colors_dark_same' => true];
        foreach (self::KEYS as $k) {
            $out[$k] = '';
            $out[$k . '_dark'] = '';
        }
        return $out;
    }
}
