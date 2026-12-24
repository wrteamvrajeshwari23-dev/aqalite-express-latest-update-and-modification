<template>
    <div class="hb-fx-style">
        <label class="hb-fx-lbl">{{ tr('effect', 'Effect') }}</label>
        <AppSelect size="sm" :model-value="value.effect || 'none'" @update:model-value="value.effect = $event"
            :options="effectOptions" :searchable="false" :allow-empty="false" />
        <template v-if="type !== 'none'">
            <label class="hb-fx-lbl">{{ tr('show_on_platforms', 'Show on') }}</label>
            <div class="hb-fx-plats" role="group" :aria-label="tr('show_on_platforms', 'Show on')">
                <label v-for="p in platformOptions" :key="p.value" class="form-check hb-fx-plat">
                    <input type="checkbox" class="form-check-input" :checked="platformOn(p.value)"
                        :disabled="platformOn(p.value) && onlyPlatformLeft" @change="togglePlatform(p.value)">
                    <span class="form-check-label">{{ p.text }}</span>
                </label>
            </div>
            <template v-if="header">
                <label class="hb-fx-lbl">{{ tr('effect_scope', 'Show effect on') }}</label>
                <ChoiceChips :model-value="value.effect_scope || 'header'" @update:model-value="value.effect_scope = $event" :options="scopeOptions" />
            </template>
            <template v-if="type === 'image'">
                <HbImageUpload :label="tr('effect_image_label', 'Effect image')" :max-size-mb="1"
                    :model-value="value.effect_image || ''" @update:model-value="value.effect_image = $event" />
                <small class="hb-fx-note">{{ tr('effect_image_hint', 'Use a small image with a transparent background, for example a heart, leaf or lamp.') }}</small>
            </template>
            <template v-if="type === 'image'">
                <label class="hb-fx-lbl">{{ tr('effect_direction', 'Movement') }}</label>
                <AppSelect size="sm" :model-value="value.effect_direction || 'down'" @update:model-value="value.effect_direction = $event"
                    :options="directionOptions" :searchable="false" :allow-empty="false" />
                <template v-if="!corner">
                    <label class="hb-fx-lbl">{{ tr('effect_position', 'Position') }}</label>
                    <ChoiceChips :model-value="position" @update:model-value="value.effect_position = $event" :options="positionOptions" />
                </template>
                <small v-else class="hb-fx-note">{{ tr('effect_corner_hint', 'The picture tilts towards where it goes, so use one that faces right.') }}</small>
                <template v-if="sideways">
                    <label class="hb-fx-lbl">{{ tr('effect_path', 'Path') }}</label>
                    <ChoiceChips :model-value="value.effect_path || 'straight'" @update:model-value="value.effect_path = $event" :options="pathOptions" />
                    <small v-if="value.effect_direction === 'back_and_forth'" class="hb-fx-note">{{ tr('effect_mirror_hint', 'The picture is mirrored on the way back, so use one that faces right.') }}</small>
                </template>
            </template>
            <template v-if="!['gradient', 'waves'].includes(type)">
                <label class="hb-fx-lbl">{{ tr('effect_intensity', 'Amount') }}</label>
                <ChoiceChips :model-value="amount" @update:model-value="value.effect_intensity = $event" :options="intensityOptions" />
            </template>
            <template v-if="type !== 'dots'">
                <label class="hb-fx-lbl">{{ tr('effect_speed', 'Speed') }}</label>
                <ChoiceChips :model-value="value.effect_speed || 'normal'" @update:model-value="value.effect_speed = $event" :options="speedOptions" />
            </template>
            <div v-if="type !== 'image'" class="hb-fx-colors">
                <div>
                    <label class="hb-fx-lbl">{{ tr('effect_color', 'Effect colour') }}</label>
                    <ColorInput show-hex :model-value="value.effect_color" @update:model-value="value.effect_color = $event" />
                </div>
                <div>
                    <label class="hb-fx-lbl">{{ tr('dark_theme', 'Dark theme') }}</label>
                    <ColorInput show-hex :model-value="value.effect_color_dark" @update:model-value="value.effect_color_dark = $event" />
                </div>
            </div>
        </template>
    </div>
</template>

<script>
import ChoiceChips from './ChoiceChips.vue';
import ColorInput from './ColorInput.vue';
import HbImageUpload from './HbImageUpload.vue';

const EFFECTS = {
    none: 'None', dots: 'Interactive dots', particles: 'Floating particles', snow: 'Snow', confetti: 'Confetti',
    bubbles: 'Rising bubbles', sparkles: 'Sparkles', fireworks: 'Rocket fireworks', gradient: 'Moving gradient', waves: 'Waves', image: 'Own image',
};

export default {
    name: 'EffectStyleFields',
    components: { ChoiceChips, ColorInput, HbImageUpload },
    // The area config or a calendar entry: the effect_* keys are written into it.
    props: {
        value: { type: Object, required: true },
        // The home header can also show an effect over the whole screen.
        header: { type: Boolean, default: false },
    },
    computed: {
        type() { return this.value.effect || 'none'; },
        sideways() { return this.type === 'image' && ['left_to_right', 'right_to_left', 'back_and_forth'].includes(this.value.effect_direction); },
        corner() { return /_to_(top|bottom)_/.test(this.value.effect_direction || ''); },
        amount() {
            const v = this.value.effect_intensity || 'normal';
            return v === 'single' && this.type === 'dots' ? 'normal' : v;
        },
        directionOptions() {
            return [['down', 'Falling'], ['left_to_right', 'Left to right'], ['right_to_left', 'Right to left'], ['back_and_forth', 'Back and forth'],
                ['bottom_left_to_top_right', 'Bottom left to top right'], ['bottom_right_to_top_left', 'Bottom right to top left'],
                ['top_left_to_bottom_right', 'Top left to bottom right'], ['top_right_to_bottom_left', 'Top right to bottom left']]
                .map(([id, name]) => ({ id, name: this.tr('direction_' + id, name) }));
        },
        pathOptions() {
            return [['straight', 'Straight'], ['wave', 'Wave'], ['bounce', 'Bounce']].map(([value, label]) => ({ value, label: this.tr('path_' + value, label) }));
        },
        position() {
            const v = this.value.effect_position;
            if (this.sideways) return !v || v === 'full' ? 'bottom' : v;
            return v || 'full';
        },
        positionOptions() {
            const full = this.sideways ? [] : [['full', 'Everywhere']];
            return [...full, ['top', 'Top'], ['middle', 'Middle'], ['bottom', 'Bottom']].map(([value, label]) => ({ value, label: this.tr('position_' + value, label) }));
        },
        effectOptions() {
            return Object.keys(EFFECTS).map(id => ({ id, name: this.tr('effect_' + id, EFFECTS[id]) }));
        },
        platformOptions() {
            return [['app', 'App'], ['tablet', 'Tablet'], ['web', 'Web']].map(([value, text]) => ({ value, text: this.tr(value, text) }));
        },
        // At least one device stays on: an effect that shows nowhere is "None".
        onlyPlatformLeft() { return ['app', 'tablet', 'web'].filter(k => this.platformOn(k)).length <= 1; },
        scopeOptions() {
            return [['header', 'Header only'], ['screen', 'Whole home screen']].map(([value, label]) => ({ value, label: this.tr('effect_scope_' + value, label) }));
        },
        speedOptions() {
            return [['slow', 'Slow'], ['normal', 'Normal'], ['fast', 'Fast']].map(([value, label]) => ({ value, label: this.tr('speed_' + value, label) }));
        },
        intensityOptions() {
            const single = this.type === 'dots' ? [] : [['single', 'Single']];
            return [...single, ['few', 'Few'], ['normal', 'Normal'], ['many', 'Many']].map(([value, label]) => ({ value, label: this.tr('intensity_' + value, label) }));
        },
    },
    methods: {
        tr(key, fallback) { const v = this.__(key); return v && v !== key ? v : fallback; },
        platformOn(key) { return !this.value.effect_platforms || this.value.effect_platforms[key] !== false; },
        togglePlatform(key) {
            const next = { app: true, tablet: true, web: true, ...(this.value.effect_platforms || {}) };
            next[key] = !this.platformOn(key);
            this.value.effect_platforms = next;
        },
    },
};
</script>

<style scoped>
.hb-fx-plats { display: flex; flex-wrap: wrap; gap: 14px; }
.hb-fx-plat { display: flex; align-items: center; gap: 6px; margin: 0; padding: 0; font-size: 12px; color: var(--ui-text); }
.hb-fx-plat .form-check-input { margin: 0; }
.hb-fx-style { display: grid; gap: 6px; }
.hb-fx-lbl { margin: 4px 0 0; font-size: 12px; font-weight: 600; color: var(--ui-text); }
.hb-fx-colors { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; }
.hb-fx-note { color: var(--ui-text-muted); }
</style>
