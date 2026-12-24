<template>
    <div class="hb-season">
        <div class="hb-season-grid">
            <button v-for="t in themes" :key="t.key" type="button" class="hb-season-card" :class="{ 'is-on': isOn(t) }"
                :aria-pressed="isOn(t) ? 'true' : 'false'" @click="apply(t)">
                <span class="hb-season-swatch" :style="{ background: css(t.light) }">
                    <b class="hb-season-aa" :style="{ color: t.text }">Aa</b>
                    <i class="hb-season-dot" :style="{ background: t.fx.effect_color }"></i>
                    <i class="hb-season-dot is-2" :style="{ background: t.fx.effect_color }"></i>
                    <i class="hb-season-dot is-3" :style="{ background: t.fx.effect_color }"></i>
                </span>
                <span class="hb-season-name">{{ tr(t.label, t.name) }}</span>
            </button>
        </div>
        <button v-if="canApplyAll && current()" type="button" class="btn btn-sm btn-outline-primary hb-season-all"
            @click="$emit('apply-all', current().key)">
            {{ tr('apply_theme_all_categories', 'Apply this theme to all categories') }}
        </button>
        <div v-if="undo" class="hb-season-undo">
            <small>{{ tr('seasonal_applied', 'Theme applied to the header, effect and button animation. Save to keep it.') }}</small>
            <button type="button" class="btn btn-sm btn-outline-secondary" @click="revert">{{ tr('undo', 'Undo') }}</button>
        </div>
        <small v-else class="hb-season-note">{{ tr('seasonal_hint', 'One click sets the header colours, text colour, effect and button animation. You can still change each one below, and the effect calendar can switch the effect on dates.') }}</small>
    </div>
</template>

<script>
import { THEMES, KEYS, applyTheme } from './seasonalThemes.js';

export default {
    name: 'SeasonalThemes',
    // The header config (module home or the active category tab): the theme is written into it.
    props: {
        cfg: { type: Object, required: true },
        // Category-wise home with more than one tab: offer "apply to all categories".
        canApplyAll: { type: Boolean, default: false },
    },
    emits: ['apply-all'],
    data() {
        return { themes: THEMES, undo: null };
    },
    watch: {
        cfg() { this.undo = null; },
    },
    methods: {
        tr(key, fallback) { const v = this.__(key); return v && v !== key ? v : fallback; },
        css(g) {
            return 'linear-gradient(' + g.angle + 'deg, ' + g.stops.map(s => s.color + ' ' + s.position + '%').join(', ') + ')';
        },
        current() { return THEMES.find(t => this.isOn(t)) || null; },
        isOn(t) {
            const g = this.cfg.background_gradient;
            return !!g && JSON.stringify(g) === JSON.stringify(t.light) && this.cfg.effect === t.fx.effect;
        },
        apply(t) {
            const cfg = this.cfg;
            // Clicking the theme that is on again takes it off: back to what the header was before the theme (or, for a theme
            // saved earlier, the theme's settings are cleared), so the header can be set by hand.
            if (this.isOn(t)) {
                if (this.undo) this.revert();
                else KEYS.forEach(k => { delete cfg[k]; });
                return;
            }
            if (!this.undo) {
                this.undo = Object.fromEntries(KEYS.map(k => [k, cfg[k] === undefined ? undefined : JSON.parse(JSON.stringify(cfg[k]))]));
            }
            applyTheme(cfg, t);
        },
        revert() {
            const cfg = this.cfg;
            KEYS.forEach(k => { delete cfg[k]; });
            Object.entries(this.undo).forEach(([k, v]) => { if (v !== undefined) cfg[k] = v; });
            this.undo = null;
        },
    },
};
</script>

<style scoped>
.hb-season { display: grid; gap: 8px; }
.hb-season-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(104px, 1fr)); gap: 8px; }
.hb-season-card { display: grid; gap: 6px; padding: 6px; text-align: center; cursor: pointer; background: var(--ui-surface); color: var(--ui-text);
    border: 1px solid var(--ui-border); border-radius: 10px; font-size: .8rem; font-weight: 600; }
.hb-season-card:hover { border-color: color-mix(in srgb, var(--theme-primary-500) 50%, var(--ui-border)); }
.hb-season-card.is-on { border-color: var(--theme-primary-500); background: color-mix(in srgb, var(--theme-primary-500) 10%, var(--ui-surface)); box-shadow: 0 0 0 2px color-mix(in srgb, var(--theme-primary-500) 14%, transparent); }
.hb-season-swatch { position: relative; display: block; height: 56px; border-radius: 8px; border: 1px solid var(--ui-border); overflow: hidden; }
.hb-season-aa { position: absolute; left: 10px; bottom: 7px; font-size: 1.05rem; font-weight: 800; line-height: 1; }
.hb-season-dot { position: absolute; width: 6px; height: 6px; border-radius: 50%; top: 10px; right: 14px; opacity: .95; }
.hb-season-dot.is-2 { top: 22px; right: 28px; width: 4px; height: 4px; opacity: .8; }
.hb-season-dot.is-3 { top: 32px; right: 10px; width: 5px; height: 5px; opacity: .7; }
.hb-season-all { justify-self: start; }
.hb-season-undo { display: flex; align-items: center; justify-content: space-between; gap: 8px; }
.hb-season-note, .hb-season-undo small { color: var(--ui-text-muted); font-size: .75rem; }
</style>
