<template>
    <div class="hb-tri">
        <label v-if="label" class="hb-lbl mb-1 d-inline-flex align-items-center gap-1">
            {{ label }}
            <Info v-if="hint" :size="13" class="hb-info" v-b-tooltip.hover :title="hint" />
        </label>
        <!-- App | Tablet | Web side by side as compact steppers. -->
        <div class="hb-tri-col">
            <NumberStepper v-for="p in plats" :key="p.k" :label="__(p.k, p.t)" :suffix="suffix"
                :min="min" :max="max" :step="step"
                :model-value="modelValue && modelValue[p.k] !== '' && modelValue[p.k] != null ? modelValue[p.k] : min"
                @update:model-value="update(p.k, $event)" />
        </div>
    </div>
</template>

<script>
import { Info } from 'lucide-vue-next';
import NumberStepper from './NumberStepper.vue';
export default {
    name: 'PlatformTriInput',
    components: { Info, NumberStepper },
    props: {
        label: { type: String, default: '' },
        hint: { type: String, default: '' },
        modelValue: { type: Object, default: () => ({ app: '', web: '', tablet: '' }) },
        min: { type: Number, default: 0 },
        max: { type: Number, default: 100 },
        step: { type: Number, default: 1 },
        suffix: { type: String, default: 'px' },
    },
    emits: ['update:modelValue'],
    data() {
        return {
            plats: [
                { k: 'app', t: 'App' },
                { k: 'tablet', t: 'Tablet' },
                { k: 'web', t: 'Web' },
            ],
        };
    },
    methods: {
        update(k, v) {
            const next = { ...(this.modelValue || {}) };
            next[k] = v === '' ? '' : Number(v);
            this.$emit('update:modelValue', next);
        },
    },
};
</script>

<style scoped>
.hb-lbl {
    display: block;
    font-size: .78rem;
    font-weight: 600;
    color: var(--ui-text);
    margin-bottom: .3rem;
}
.hb-info {
    color: var(--ui-text-muted);
    cursor: help;
    flex-shrink: 0;
}
.hb-info:hover {
    color: var(--theme-primary-500);
}
.hb-tri-col {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: .5rem;
}
</style>
