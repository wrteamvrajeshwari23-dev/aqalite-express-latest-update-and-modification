<template>
    <div class="sk-text" role="status" :aria-label="label">
        <skeleton-block v-for="n in lines" :key="n" :height="lineHeight"
            :width="n === lines && lines > 1 ? lastWidth : width"></skeleton-block>
    </div>
</template>

<script>
import SkeletonBlock from './SkeletonBlock.vue';
import { loadingLabel } from './label';

// A paragraph of placeholder lines; the last line is shorter so it reads like text.
export default {
    name: 'SkeletonText',
    components: { SkeletonBlock },
    props: {
        lines: { type: Number, default: 3 },
        width: { type: String, default: '100%' },
        lastWidth: { type: String, default: '60%' },
        lineHeight: { type: String, default: '0.75rem' },
    },
    computed: { label: loadingLabel },
};
</script>
