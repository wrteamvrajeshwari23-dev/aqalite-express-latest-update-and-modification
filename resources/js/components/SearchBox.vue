<template>
    <div class="figma-search-container" :class="containerClass">
        <i class="fa fa-search text-muted"></i>
        <input v-bind="$attrs" :value="modelValue" :type="type" class="figma-search-input"
            :placeholder="placeholder || __('search')" @input="onInput">
    </div>
</template>

<script>
/**
 * The list search box. <search-box v-model="filter" @input="onFilterChange" />
 * Other attributes and listeners (id, @keyup.enter, @input, …) go to the <input>.
 * debounce (ms, default 350): delay before v-model updates, so server-side search sends one request.
 */
export default {
    name: 'SearchBox',
    inheritAttrs: false,
    props: {
        modelValue: { type: [String, Number], default: '' },
        placeholder: { type: String, default: '' },
        type: { type: String, default: 'text' },
        // Wait this long after the last keystroke so a server-side search sends one request, not one per key.
        // Pass :debounce="0" for an instant update.
        debounce: { type: Number, default: 350 },
        // Class for the outer box (attributes go to the <input>).
        containerClass: { type: [String, Array, Object], default: '' },
    },
    // `input` is re-emitted AFTER update:modelValue, so a page's @input handler sees the new value.
    emits: ['update:modelValue', 'input'],
    data() { return { timer: null }; },
    beforeUnmount() { clearTimeout(this.timer); },
    methods: {
        onInput(e) {
            const v = e.target.value;
            const fire = () => { this.$emit('update:modelValue', v); this.$emit('input', e); };
            if (!this.debounce) { fire(); return; }
            clearTimeout(this.timer);
            this.timer = setTimeout(fire, this.debounce);
        },
    },
};
</script>
