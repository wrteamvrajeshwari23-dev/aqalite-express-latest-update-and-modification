<template>
    <div class="row g-4" role="status" :aria-label="label">
        <div v-for="n in fields" :key="n" :class="columns > 1 ? 'col-12 col-md-6' : 'col-12'" class="d-flex flex-column gap-2">
            <skeleton-block :width="n % 2 ? '30%' : '22%'" height="0.65rem"></skeleton-block>
            <skeleton-block height="var(--ui-control-h, 40px)" radius="var(--ui-radius, 8px)"></skeleton-block>
        </div>
        <div v-if="textarea" class="col-12 d-flex flex-column gap-2">
            <skeleton-block width="20%" height="0.65rem"></skeleton-block>
            <skeleton-block height="120px" radius="var(--ui-radius, 8px)"></skeleton-block>
        </div>
    </div>
</template>

<script>
import SkeletonBlock from './SkeletonBlock.vue';
import { loadingLabel } from './label';

// Form placeholder: label + input pairs (one or two columns), optionally a textarea/editor.
export default {
    name: 'SkeletonForm',
    components: { SkeletonBlock },
    props: {
        fields: { type: Number, default: 4 },
        columns: { type: Number, default: 2 },
        textarea: { type: Boolean, default: false },
    },
    computed: { label: loadingLabel },
};
</script>
