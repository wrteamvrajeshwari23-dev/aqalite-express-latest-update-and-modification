<template>
    <div class="hb-fx-layers">
        <EffectStyleFields :value="value" :header="header" />

        <div v-for="(layer, i) in layers" :key="keyOf(layer)" class="hb-fx-second">
            <div class="hb-fx-second-head">
                <span>{{ tr('effect_number', 'Effect :number').replace(':number', i + 2) }}</span>
                <button type="button" class="btn btn-sm btn-outline-danger" :title="__('remove')" :aria-label="__('remove')" @click="remove(i)">×</button>
            </div>
            <EffectStyleFields :value="layer" :header="header" />
        </div>
        <button type="button" class="btn btn-sm btn-outline-secondary" @click="add">
            + {{ tr('effect_add_more', 'Add another effect together') }}
        </button>
    </div>
</template>

<script>
import EffectStyleFields from './EffectStyleFields.vue';

export default {
    name: 'EffectLayers',
    components: { EffectStyleFields },
    // The area config or a calendar entry: its effect_* keys, effect_second and effect_more (3rd onwards).
    props: {
        value: { type: Object, required: true },
        header: { type: Boolean, default: false },
    },
    computed: {
        layers() { return [this.value.effect_second, ...(this.value.effect_more || [])].filter(Boolean); },
    },
    created() {
        this.keys = new WeakMap(); // a removed effect must not hand its fields' state to the next one
        this.lastKey = 0;
    },
    methods: {
        keyOf(layer) {
            if (!this.keys.has(layer)) this.keys.set(layer, ++this.lastKey);
            return this.keys.get(layer);
        },
        add() { this.save([...this.layers, { effect: 'snow' }]); },
        remove(i) { this.save(this.layers.filter((_, n) => n !== i)); },
        // The first of the list is effect_second (what older apps read), the others are effect_more.
        save([second, ...more]) {
            if (second) this.value.effect_second = second;
            else delete this.value.effect_second;
            if (more.length) this.value.effect_more = more;
            else delete this.value.effect_more;
        },
        tr(key, fallback) { const v = this.__(key); return v && v !== key ? v : fallback; },
    },
};
</script>

<style scoped>
.hb-fx-layers { display: grid; gap: 8px; }
.hb-fx-second { display: grid; gap: 6px; padding: 10px; border: 1px dashed var(--ui-border-strong); border-radius: 10px; }
.hb-fx-second-head { display: flex; align-items: center; justify-content: space-between; font-size: 12px; font-weight: 700; color: var(--ui-text); }
</style>
