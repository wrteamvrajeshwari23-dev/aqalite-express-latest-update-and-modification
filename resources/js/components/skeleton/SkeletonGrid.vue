<template>
    <!-- the real grid's ghost when this page's grid has been seen before, else generic cards -->
    <skeleton-ghost name="grid">
    <div class="item-grid" :class="gridClass" role="status" :aria-label="label">
        <div v-for="n in count" :key="n" class="sk-card sk-card--media">
            <skeleton-block v-if="media" class="sk-card__media" height="auto"></skeleton-block>
            <skeleton-block width="70%" height="0.8rem"></skeleton-block>
            <skeleton-block width="45%" height="0.65rem"></skeleton-block>
            <div class="d-flex gap-2 mt-1">
                <skeleton-block width="64px" height="1.4rem" radius="999px"></skeleton-block>
                <skeleton-block width="48px" height="1.4rem" radius="999px"></skeleton-block>
            </div>
        </div>
    </div>
    </skeleton-ghost>
</template>

<script>
import SkeletonBlock from './SkeletonBlock.vue';
import SkeletonGhost from './SkeletonGhost.vue';
import { loadingLabel } from './label';

// Card grid placeholder for the list pages' grid view (uses the same .item-grid layout).
export default {
    name: 'SkeletonGrid',
    components: { SkeletonBlock, SkeletonGhost },
    props: {
        count: { type: Number, default: 8 },
        media: { type: Boolean, default: true },
        gridClass: { type: [String, Array, Object], default: '' },
    },
    computed: { label: loadingLabel },
};
</script>
