<template>
    <div class="row g-3" role="status" :aria-label="label">
        <div v-for="n in count" :key="n" :class="colClass">
            <div class="sk-card" :class="{ 'sk-card--media': media }">
                <skeleton-block v-if="media" class="sk-card__media" height="auto"></skeleton-block>
                <div class="d-flex align-items-center gap-2 min-w-0">
                    <skeleton-block v-if="icon && !media" width="40" height="40" radius="10px" class="flex-shrink-0"></skeleton-block>
                    <div class="flex-grow-1 d-flex flex-column gap-2 min-w-0">
                        <skeleton-block width="55%" height="0.65rem"></skeleton-block>
                        <skeleton-block width="35%" height="1.1rem"></skeleton-block>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>

<script>
import SkeletonBlock from './SkeletonBlock.vue';
import { loadingLabel } from './label';

// KPI / stat tiles (icon + label + value), or media cards (image + two lines) for grid views.
export default {
    name: 'SkeletonCards',
    components: { SkeletonBlock },
    props: {
        count: { type: Number, default: 4 },
        colClass: { type: [String, Array, Object], default: 'col-6 col-md-3' },
        icon: { type: Boolean, default: true },
        media: { type: Boolean, default: false },
    },
    computed: { label: loadingLabel },
};
</script>
