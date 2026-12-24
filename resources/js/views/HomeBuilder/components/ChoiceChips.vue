<template>
    <div class="hb-chips" :class="{ 'has-pics': hasPics }" :style="{ '--cols': cols || options.length }" role="radiogroup">
        <button v-for="o in options" :key="String(o.value)" type="button" class="hb-chip"
            :class="{ 'is-on': isOn(o.value) }" role="radio" :aria-checked="isOn(o.value)"
            @click="$emit('update:modelValue', o.value)">
            <span v-if="o.pic" class="hb-chip-pic" aria-hidden="true">
                <i v-for="(bar, n) in o.pic" :key="n" :style="{ width: bar[0] + 'px', height: bar[1] + 'px', opacity: bar[2] || 1 }"></i>
            </span>
            <span class="hb-chip-text">{{ o.label }}</span>
        </button>
    </div>
</template>

<script>
/**
 * Single-choice buttons. Options: [{ value, label, pic? }]. `pic` draws a tiny diagram from bars:
 * [[width, height, opacity?], ...] - used for the carousel styles; without pics it is a segmented toggle.
 */
export default {
    name: 'ChoiceChips',
    props: {
        modelValue: { type: [String, Number, Boolean], default: null },
        options: { type: Array, required: true },
        cols: { type: Number, default: 0 },
    },
    emits: ['update:modelValue'],
    computed: {
        hasPics() {
            return this.options.some(o => o.pic);
        },
    },
    methods: {
        isOn(v) {
            return String(v) === String(this.modelValue);
        },
    },
};
</script>

<style scoped>
.hb-chips {
    display: grid;
    grid-template-columns: repeat(var(--cols), minmax(0, 1fr));
    gap: 6px;
}
.hb-chip {
    min-width: 0;
    min-height: 34px;
    height: auto;
    line-height: 1.15;
    text-align: center;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 4px;
    border: 1px solid var(--ui-border);
    border-radius: 9px;
    background: var(--ui-surface);
    color: var(--ui-text-muted);
    font-size: 12px;
    font-weight: 700;
    padding: 0 6px;
    transition: border-color .15s, background-color .15s, color .15s;
}
.has-pics .hb-chip { height: auto; padding: 8px 4px 6px; font-size: 10.5px; }
.hb-chip:hover { border-color: color-mix(in srgb, var(--theme-primary-500) 50%, var(--ui-border)); }
.hb-chip.is-on {
    border-color: var(--theme-primary-500);
    background: color-mix(in srgb, var(--theme-primary-500) 10%, var(--ui-surface));
    color: var(--theme-primary-600, var(--theme-primary-500));
    box-shadow: 0 0 0 2px color-mix(in srgb, var(--theme-primary-500) 14%, transparent);
}
.hb-chip-text { max-width: 100%; overflow-wrap: anywhere; padding: 4px 0; }
.hb-chip-pic {
    height: 22px;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 2px;
}
.hb-chip-pic i {
    display: block;
    border-radius: 3px;
    background: color-mix(in srgb, var(--ui-text-muted) 45%, transparent);
}
.hb-chip.is-on .hb-chip-pic i { background: var(--theme-primary-500); }
</style>
