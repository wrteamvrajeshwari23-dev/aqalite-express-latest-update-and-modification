<template>
    <div class="hb-tri">
        <label v-if="label" class="hb-lbl mb-1 d-inline-flex align-items-center gap-1">
            {{ label }}
            <Info v-if="hint" :size="13" class="hb-info" v-b-tooltip.hover :title="hint" />
        </label>
        <div class="hb-aspect-grid">
            <div v-for="p in plats" :key="p.k" class="hb-aspect-col">
                <span class="hb-aspect-plat">{{ p.t }}</span>
                <AppSelect size="sm" :searchable="false"
                    :options="options"
                    :model-value="selectOf(p.k)"
                    @update:model-value="pick(p.k, $event)" />
                <!-- Custom: the ratio is any w:h the user types, not one of the presets. -->
                <div v-if="selectOf(p.k) === CUSTOM" class="hb-aspect-custom">
                    <input type="number" class="form-control form-control-sm" min="1" step="1"
                        :aria-label="__('width')" :value="partOf(p.k, 0)"
                        @input="setPart(p.k, 0, $event.target.value)">
                    <span class="hb-aspect-sep">:</span>
                    <input type="number" class="form-control form-control-sm" min="1" step="1"
                        :aria-label="__('height')" :value="partOf(p.k, 1)"
                        @input="setPart(p.k, 1, $event.target.value)">
                </div>
            </div>
        </div>
    </div>
</template>

<script>
import { Info } from 'lucide-vue-next';
import AppSelect from '../../../components/AppSelect.vue';

// Width-independent image sizing: the ratio is applied via CSS aspect-ratio in
// the preview AND by the app/web, so a banner keeps the same proportions on any
// screen width. Value stored as a "w:h" string.
const ASPECT_OPTIONS = [
    // Wide (width > height)
    { id: '21:9', name: '21:9 (' + __('aspect_ultra_wide', 'Ultra-wide') + ')' },
    { id: '4:1', name: '4:1 (' + __('aspect_strip', 'Strip') + ')' },
    { id: '3:1', name: '3:1 (' + __('aspect_slim_banner', 'Slim banner') + ')' },
    { id: '2:1', name: '2:1 (' + __('banner', 'Banner') + ')' },
    { id: '16:9', name: '16:9 (' + __('aspect_wide', 'Wide') + ')' },
    { id: '3:2', name: '3:2 (' + __('aspect_photo', 'Photo') + ')' },
    { id: '4:3', name: '4:3 (' + __('aspect_standard', 'Standard') + ')' },
    // Square
    { id: '1:1', name: '1:1 (' + __('aspect_square', 'Square') + ')' },
    // Tall (height > width)
    { id: '3:4', name: '3:4 (' + __('aspect_tall', 'Tall') + ')' },
    { id: '2:3', name: '2:3 (' + __('aspect_tall_photo', 'Tall photo') + ')' },
    { id: '4:5', name: '4:5 (' + __('aspect_portrait', 'Portrait') + ')' },
    { id: '9:16', name: '9:16 (' + __('aspect_full_portrait', 'Full portrait') + ')' },
];

const CUSTOM = 'custom';

export default {
    name: 'PlatformAspectInput',
    components: { Info, AppSelect },
    props: {
        label: { type: String, default: '' },
        hint: { type: String, default: '' },
        modelValue: { type: Object, default: () => ({ app: '16:9', web: '16:9', tablet: '16:9' }) },
    },
    emits: ['update:modelValue'],
    data() {
        return {
            CUSTOM,
            options: [...ASPECT_OPTIONS, { id: CUSTOM, name: __('custom') }],
            customOn: {},
            plats: [
                { k: 'app', t: __('app', 'App') },
                { k: 'tablet', t: __('tablet', 'Tablet') },
                { k: 'web', t: __('web', 'Web') },
            ],
        };
    },
    methods: {
        valOf(k) {
            return (this.modelValue && this.modelValue[k]) || '16:9';
        },
        // A stored ratio that is not a preset is by definition a custom one.
        selectOf(k) {
            const v = this.valOf(k);
            if (this.customOn[k]) return CUSTOM;
            return ASPECT_OPTIONS.some(o => o.id === v) ? v : CUSTOM;
        },
        partOf(k, i) {
            const n = parseFloat(String(this.valOf(k)).split(':')[i]);
            return n > 0 ? n : (i === 0 ? 16 : 9);
        },
        pick(k, v) {
            if (v === CUSTOM) {
                // Keep the ratio it already had; only the editor changes.
                this.customOn = { ...this.customOn, [k]: true };
                this.update(k, this.valOf(k));
                return;
            }
            this.customOn = { ...this.customOn, [k]: false };
            this.update(k, v);
        },
        setPart(k, i, raw) {
            const n = Math.max(1, Math.round(Number(raw) || 0));
            const parts = [this.partOf(k, 0), this.partOf(k, 1)];
            parts[i] = n;
            this.customOn = { ...this.customOn, [k]: true };
            this.update(k, parts[0] + ':' + parts[1]);
        },
        update(k, v) {
            const next = { ...(this.modelValue || {}) };
            next[k] = v || '16:9';
            this.$emit('update:modelValue', next);
        },
    },
};
</script>

<style scoped>
.hb-lbl {
    font-size: .8rem;
    font-weight: 600;
    color: var(--ui-text);
    margin-bottom: .35rem;
}
.hb-info { color: var(--ui-text-muted); cursor: help; flex-shrink: 0; }
.hb-info:hover { color: var(--theme-primary-500); }
/* App | Tablet | Web side by side: one compact row instead of three stacked full-width selects. */
.hb-aspect-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: .6rem;
}
.hb-aspect-col { min-width: 0; }
.hb-aspect-plat {
    display: block;
    font-size: .72rem;
    font-weight: 500;
    color: var(--ui-text-muted);
    margin-bottom: .25rem;
}
.hb-aspect-custom {
    display: flex;
    align-items: center;
    gap: .3rem;
    margin-top: .35rem;
}
.hb-aspect-custom .form-control { min-width: 0; height: 32px !important; min-height: 32px !important; padding: 0 6px !important; font-size: 12px !important; }
.hb-aspect-sep { color: var(--ui-text-muted); font-size: .8rem; }
@media (max-width: 575.98px) {
    .hb-aspect-grid { grid-template-columns: 1fr; }
}
</style>
