// Header keys a theme writes. Everything else in the header (module buttons, images) is left alone.
export const KEYS = ['background_theme', 'background_fill', 'background_gradient', 'background_gradient_dark', 'text_color', 'text_color_dark',
    'effect', 'effect_color', 'effect_color_dark', 'effect_speed', 'effect_intensity', 'effect_direction', 'effect_position', 'effect_path',
    'effect_image', 'effect_scope', 'effect_second', 'effect_more', 'cta_animation'];

const grad = (angle, ...stops) => ({
    type: 'linear', angle,
    stops: stops.map((color, i) => ({ color, position: Math.round((i * 100) / (stops.length - 1)) })),
});

// One calm two-tone gradient and one effect per theme, so the header stays easy to read.
export const THEMES = [
    { key: 'diwali', label: 'theme_diwali', name: 'Diwali',
        light: grad(135, '#F97316', '#B91C1C'), dark: grad(135, '#7C2D12', '#450A0A'),
        text: '#FFFFFF', textDark: '#FFFFFF',
        fx: { effect: 'sparkles', effect_color: '#FDE68A', effect_speed: 'slow', effect_intensity: 'normal' }, fx2: null, cta: 'pulse' },
    { key: 'holi', label: 'theme_holi', name: 'Holi',
        light: grad(135, '#EC4899', '#8B5CF6'), dark: grad(135, '#831843', '#4C1D95'),
        text: '#FFFFFF', textDark: '#FFFFFF',
        fx: { effect: 'confetti', effect_color: '#FDE047', effect_speed: 'normal', effect_intensity: 'normal' }, fx2: null, cta: 'bounce' },
    { key: 'christmas', label: 'theme_christmas', name: 'Christmas',
        light: grad(160, '#B91C1C', '#14532D'), dark: grad(160, '#7F1D1D', '#052E16'),
        text: '#FFFFFF', textDark: '#FFFFFF',
        fx: { effect: 'snow', effect_color: '#FFFFFF', effect_speed: 'slow', effect_intensity: 'normal' }, fx2: null, cta: 'pulse' },
    { key: 'eid', label: 'theme_eid', name: 'Eid',
        light: grad(150, '#047857', '#134E4A'), dark: grad(150, '#064E3B', '#042F2E'),
        text: '#FDE68A', textDark: '#FDE68A',
        fx: { effect: 'sparkles', effect_color: '#FCD34D', effect_speed: 'slow', effect_intensity: 'normal' }, fx2: null, cta: 'pulse' },
    { key: 'new_year', label: 'theme_new_year', name: 'New Year',
        light: grad(160, '#1E1B4B', '#7C3AED'), dark: grad(160, '#0F0D2E', '#4C1D95'),
        text: '#FFFFFF', textDark: '#FFFFFF',
        fx: { effect: 'fireworks', effect_color: '#FCD34D', effect_speed: 'normal', effect_intensity: 'normal' }, fx2: null, cta: 'bounce' },
    { key: 'independence', label: 'theme_independence', name: 'Independence Day',
        light: grad(180, '#FF9933', '#FFFFFF', '#138808'), dark: grad(180, '#9A4A0A', '#2B2B2B', '#0A4A06'),
        text: '#14213D', textDark: '#FFFFFF',
        fx: { effect: 'confetti', effect_color: '#1E3A8A', effect_speed: 'normal', effect_intensity: 'few' }, fx2: null, cta: 'pulse' },
];


const copy = (v) => JSON.parse(JSON.stringify(v));

/** Writes a theme into a header config (the module home or one category tab). */
export function applyTheme(cfg, t) {
    const fx = { effect_direction: 'down', effect_position: 'full', effect_path: 'straight', effect_scope: 'header', ...t.fx };
    KEYS.forEach(k => { delete cfg[k]; });
    Object.assign(cfg, {
        background_theme: 'color',
        background_fill: 'gradient',
        background_gradient: copy(t.light),
        background_gradient_dark: copy(t.dark),
        text_color: t.text,
        text_color_dark: t.textDark,
        cta_animation: t.cta,
    }, fx);
    if (t.fx2) cfg.effect_second = { effect_direction: 'down', effect_scope: 'header', ...t.fx2 };
}
