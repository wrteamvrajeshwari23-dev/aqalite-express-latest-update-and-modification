<template>
    <div class="sk-table" :class="{ 'sk-table--bare': bare }" role="status" :aria-label="label">
        <div v-if="header" class="sk-table__row sk-table__row--head">
            <skeleton-block v-for="c in cols" :key="'h' + c" class="sk-table__cell" height="0.65rem"
                :width="c === 1 ? '40%' : '55%'"></skeleton-block>
        </div>
        <div v-for="r in rows" :key="r" class="sk-table__row">
            <div v-for="c in cols" :key="c" class="sk-table__cell">
                <div v-if="c === 1 && avatar" class="d-flex align-items-center gap-2">
                    <skeleton-block circle width="32"></skeleton-block>
                    <skeleton-block :width="widthFor(r, c)" height="0.7rem"></skeleton-block>
                </div>
                <skeleton-block v-else :width="widthFor(r, c)" height="0.7rem"></skeleton-block>
            </div>
        </div>
    </div>
</template>

<script>
import SkeletonBlock from './SkeletonBlock.vue';
import { loadingLabel } from './label';

// Placeholder rows for a table that is loading. Used centrally by <b-table> (BTableCompat) for
// every busy table, and directly for lists that are not tables.
const WIDTHS = ['72%', '48%', '86%', '60%', '38%', '66%', '54%', '80%'];

export default {
    name: 'SkeletonTable',
    components: { SkeletonBlock },
    props: {
        rows: { type: Number, default: 5 },
        columns: { type: Number, default: 5 },
        header: { type: Boolean, default: false },
        avatar: { type: Boolean, default: false },
        bare: { type: Boolean, default: false },
    },
    computed: {
        label: loadingLabel,
        // Very wide tables would turn into slivers; cap the placeholder columns.
        cols() {
            return Math.min(Math.max(this.columns || 1, 1), 8);
        },
    },
    methods: {
        widthFor(r, c) {
            return WIDTHS[(r * 3 + c * 5) % WIDTHS.length];
        },
    },
};
</script>
