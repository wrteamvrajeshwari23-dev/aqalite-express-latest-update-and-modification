<template>
    <div class="sk-list" role="status" :aria-label="label">
        <div v-for="n in rows" :key="n" class="sk-list__row">
            <skeleton-block v-if="avatar" circle width="40" class="flex-shrink-0"></skeleton-block>
            <div class="flex-grow-1 d-flex flex-column gap-2 min-w-0">
                <skeleton-block :width="n % 2 ? '70%' : '55%'" height="0.75rem"></skeleton-block>
                <skeleton-block :width="n % 2 ? '40%' : '30%'" height="0.6rem"></skeleton-block>
            </div>
            <skeleton-block v-if="trailing" width="56" height="0.75rem" class="flex-shrink-0"></skeleton-block>
        </div>
    </div>
</template>

<script>
import SkeletonBlock from './SkeletonBlock.vue';
import { loadingLabel } from './label';

// Rows of avatar + two lines (+ trailing value), e.g. "top sellers" style lists.
export default {
    name: 'SkeletonList',
    components: { SkeletonBlock },
    props: {
        rows: { type: Number, default: 4 },
        avatar: { type: Boolean, default: true },
        trailing: { type: Boolean, default: true },
    },
    computed: { label: loadingLabel },
};
</script>
