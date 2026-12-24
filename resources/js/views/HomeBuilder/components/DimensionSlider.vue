<template>
    <div class="dim-slider">
        <label v-if="label" class="dim-slider-label">{{ label }}</label>
        <div class="dim-slider-row">
            <input type="range" class="form-range dim-slider-range" :min="min" :max="max" :step="step"
                :value="num" @input="emitVal($event.target.value)" />
            <div class="input-group input-group-sm dim-slider-num" :style="numWidth ? { width: numWidth + 'px' } : {}">
                <input type="number" class="form-control" :min="min" :max="max" :step="step"
                    :value="num" @input="emitVal($event.target.value)" />
                <span v-if="suffix" class="input-group-text">{{ suffix }}</span>
            </div>
        </div>
    </div>
</template>

<script>
/**
 * Labeled range slider + manual number input, kept in sync. Emits a clamped Number.
 *   <DimensionSlider v-model="cfg.border_radius" :min="0" :max="50" label="Radius" suffix="px" />
 */
export default {
    name: 'DimensionSlider',
    props: {
        modelValue: { type: [Number, String], default: 0 },
        min: { type: Number, default: 0 },
        max: { type: Number, default: 100 },
        step: { type: Number, default: 1 },
        label: { type: String, default: '' },
        suffix: { type: String, default: 'px' },
        numWidth: { type: [Number, String], default: 0 },
    },
    emits: ['update:modelValue'],
    computed: {
        num() {
            const n = Number(this.modelValue);
            return Number.isFinite(n) ? n : this.min;
        },
    },
    methods: {
        emitVal(v) {
            let n = Number(v);
            if (!Number.isFinite(n)) n = this.min;
            if (n < this.min) n = this.min;
            if (n > this.max) n = this.max;
            this.$emit('update:modelValue', n);
        },
    },
};
</script>

<style scoped>
.dim-slider + .dim-slider { margin-top: .5rem; }
.dim-slider-label {
    display: block;
    font-size: .75rem;
    font-weight: 500;
    color: var(--ui-text-muted, #667085);
    margin-bottom: .25rem;
}
/* Slider takes the free space, the number box keeps a fixed width - global .input-group /
   .form-control widths must not squeeze the slider down to just its thumb. */
.dim-slider-row {
    display: grid;
    grid-template-columns: minmax(70px, 1fr) 104px;
    align-items: center;
    gap: .75rem;
}
.dim-slider-range {
    width: 100%;
    min-width: 0;
    margin: 0;
    accent-color: var(--theme-primary-500);
}
.dim-slider-num.input-group {
    width: 104px !important;
    flex-wrap: nowrap;
}
.dim-slider-num .form-control {
    min-width: 0;
    height: 34px !important;
    min-height: 34px !important;
    padding: 0 8px !important;
    font-size: 13px !important;
    border-radius: 8px 0 0 8px !important;
}
.dim-slider-num .form-control:last-child { border-radius: 8px !important; }
.dim-slider-num .input-group-text {
    height: 34px;
    padding: 0 8px;
    font-size: 12px;
    color: var(--ui-text-muted);
    background: var(--ui-surface-muted);
    border-color: var(--ui-border);
    border-radius: 0 8px 8px 0 !important;
}
/* Theme-coloured slider (Bootstrap's .form-range thumb is blue). */
.dim-slider-range::-webkit-slider-thumb { background: var(--theme-primary-500) !important; }
.dim-slider-range::-moz-range-thumb { background: var(--theme-primary-500) !important; }
.dim-slider-range::-webkit-slider-runnable-track { background: var(--ui-border) !important; }
.dim-slider-range::-moz-range-track { background: var(--ui-border); }
.dim-slider-range:focus::-webkit-slider-thumb { box-shadow: 0 0 0 .2rem color-mix(in srgb, var(--theme-primary-500) 25%, transparent); }
</style>
