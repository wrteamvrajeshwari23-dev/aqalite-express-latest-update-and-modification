<template>
    <div class="ui-segmented" :class="{ 'is-disabled': disabled }" role="radiogroup" :aria-label="label || null"
        :aria-labelledby="labelledby || null" :id="id || null">
        <button v-for="(opt, i) in normalized" :key="String(opt.value)" ref="seg" type="button" role="radio"
            class="ui-segmented__option" :class="{ 'is-active': isActive(opt) }" :aria-checked="isActive(opt) ? 'true' : 'false'"
            :tabindex="isActive(opt) || (activeIndex === -1 && i === 0) ? 0 : -1" :disabled="disabled || !!opt.disabled"
            :title="opt.disabled && opt.hint ? opt.hint : null"
            @click="select(opt)" @keydown="onKey($event, i)">
            <i v-if="opt.icon" :class="opt.icon" aria-hidden="true"></i>
            {{ opt.label }}
        </button>
    </div>
</template>

<script>
/**
 * Segmented control: one container with equal-width options (radio group). Used on the invoice settings pages.
 *
 *   <segmented-control v-model="f.mode" :options="[{ value: 'color', label: 'Colour', icon: 'bi bi-palette' }, { value: 'x', label: 'X', disabled: true, hint: 'Why' }, ...]"
 *       label="Colours" />
 *
 * Keyboard: Tab focuses the selected option, arrow keys move and select (like native radios).
 */
export default {
    name: 'SegmentedControl',
    props: {
        modelValue: { type: [String, Number, Boolean], default: '' },
        options: { type: Array, default: () => [] },
        label: { type: String, default: '' },
        labelledby: { type: String, default: '' },
        id: { type: String, default: '' },
        disabled: { type: Boolean, default: false },
    },
    emits: ['update:modelValue', 'change'],
    computed: {
        normalized() {
            return this.options.map(o => (o !== null && typeof o === 'object') ? o : { value: o, label: String(o) });
        },
        activeIndex() {
            return this.normalized.findIndex(o => this.isActive(o));
        },
    },
    methods: {
        isActive(opt) {
            return String(opt.value) === String(this.modelValue);
        },
        select(opt) {
            if (this.disabled || opt.disabled || this.isActive(opt)) return;
            this.$emit('update:modelValue', opt.value);
            this.$emit('change', opt.value);
        },
        onKey(e, i) {
            const n = this.normalized.length;
            let next = null;
            if (e.key === 'ArrowRight' || e.key === 'ArrowDown') next = (i + 1) % n;
            else if (e.key === 'ArrowLeft' || e.key === 'ArrowUp') next = (i - 1 + n) % n;
            else if (e.key === 'Home') next = 0;
            else if (e.key === 'End') next = n - 1;
            if (next === null) return;
            e.preventDefault();
            // Skip options that can not be chosen (option.disabled).
            const step = (e.key === 'ArrowLeft' || e.key === 'ArrowUp' || e.key === 'End') ? -1 : 1;
            for (let tries = 0; tries < n && this.normalized[next].disabled; tries++) next = (next + step + n) % n;
            if (this.normalized[next].disabled) return;
            this.select(this.normalized[next]);
            this.$nextTick(() => this.$refs.seg && this.$refs.seg[next] && this.$refs.seg[next].focus());
        },
    },
};
</script>

<style scoped>
.ui-segmented {
    display: flex;
    align-items: stretch;
    gap: 3px;
    width: 100%;
    min-height: 40px;
    padding: 3px;
    background: var(--ui-surface-muted);
    border: 1px solid var(--ui-border-strong);
    border-radius: var(--ui-radius);
}

.ui-segmented__option {
    flex: 1 1 0;
    min-width: 0;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    padding: 6px 10px;
    font-size: 13px;
    font-weight: 600;
    line-height: 1.2;
    text-align: center;
    /* A long label wraps onto two lines in a narrow box (it ran over the next option), the control grows with it */
    white-space: normal;
    overflow-wrap: anywhere;
    color: var(--ui-text-muted);
    background: transparent;
    border: 0;
    border-radius: calc(var(--ui-radius) - 3px);
    cursor: pointer;
    transition: background-color .15s ease, color .15s ease, box-shadow .15s ease;
}

/* Icon centred on the label, whatever icon font or global icon rule applies */
.ui-segmented__option > i { flex: none; display: inline-flex; align-items: center; justify-content: center; width: 1em; height: 1em; margin: 0; padding: 0; position: static; font-size: 14px; line-height: 1; }
.ui-segmented__option > i::before { display: block; margin: 0; line-height: 1; vertical-align: 0; }

.ui-segmented__option:hover:not(.is-active):not(:disabled) {
    color: var(--ui-heading);
    background: color-mix(in srgb, var(--ui-heading) 6%, transparent);
}

.ui-segmented__option.is-active {
    color: var(--theme-primary-500);
    background: var(--ui-surface);
    box-shadow: 0 1px 2px color-mix(in srgb, var(--theme-neutral-950) 18%, transparent),
        0 0 0 1px var(--ui-border);
}

.ui-segmented__option:focus-visible {
    outline: 2px solid var(--theme-primary-500);
    outline-offset: 1px;
}

.ui-segmented.is-disabled {
    opacity: .6;
}

/* One option that can not be chosen right now (shown, greyed out) */
.ui-segmented:not(.is-disabled) .ui-segmented__option:disabled {
    opacity: .5;
    cursor: not-allowed;
}
</style>
