<template>
    <div class="sk-page" role="status" :aria-label="label" aria-busy="true">
        <div v-if="heading" class="sk-page__heading">
            <div class="d-flex flex-column gap-2 flex-grow-1">
                <skeleton-block width="220px" height="1.35rem" style="max-width: 60%"></skeleton-block>
                <skeleton-block width="160px" height="0.65rem" style="max-width: 40%"></skeleton-block>
            </div>
            <skeleton-block v-if="variant === 'list'" width="120px" height="38px" radius="var(--ui-radius, 8px)"></skeleton-block>
        </div>

        <!-- Dashboard: KPI strip, chart + side list, second KPI row -->
        <template v-if="variant === 'dashboard'">
            <skeleton-cards :count="4" class="mb-3"></skeleton-cards>
            <div class="row g-3 mb-3">
                <div class="col-12 col-xl-8">
                    <div class="sk-panel">
                        <skeleton-block width="140px" height="0.9rem" class="mb-3"></skeleton-block>
                        <skeleton-chart :height="240"></skeleton-chart>
                    </div>
                </div>
                <div class="col-12 col-xl-4">
                    <div class="sk-panel h-100">
                        <skeleton-block width="120px" height="0.9rem" class="mb-3"></skeleton-block>
                        <skeleton-list :rows="5" :trailing="false"></skeleton-list>
                    </div>
                </div>
            </div>
            <skeleton-cards :count="6" col-class="col-6 col-md-4 col-xl-2"></skeleton-cards>
        </template>

        <!-- Detail (order / product view): header strip, items on the left, summary cards on the right -->
        <template v-else-if="variant === 'detail'">
            <div class="sk-panel mb-3">
                <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                    <skeleton-block width="180px" height="1.2rem"></skeleton-block>
                    <skeleton-block width="84px" height="1.4rem" radius="999px"></skeleton-block>
                    <skeleton-block width="84px" height="1.4rem" radius="999px"></skeleton-block>
                </div>
                <div class="row g-3">
                    <div v-for="n in 4" :key="n" class="col-6 col-md-3 d-flex flex-column gap-2">
                        <skeleton-block width="50%" height="0.6rem"></skeleton-block>
                        <skeleton-block width="75%" height="0.8rem"></skeleton-block>
                    </div>
                </div>
            </div>
            <div class="row g-3">
                <div class="col-12 col-lg-8">
                    <div class="sk-panel">
                        <skeleton-block width="140px" height="0.9rem" class="mb-3"></skeleton-block>
                        <skeleton-list :rows="4"></skeleton-list>
                    </div>
                </div>
                <div class="col-12 col-lg-4 d-flex flex-column gap-3">
                    <div v-for="n in 2" :key="n" class="sk-panel">
                        <skeleton-block width="110px" height="0.9rem" class="mb-3"></skeleton-block>
                        <skeleton-text :lines="4"></skeleton-text>
                    </div>
                </div>
            </div>
        </template>

        <!-- Form (create / edit pages, settings) -->
        <template v-else-if="variant === 'form'">
            <div class="sk-panel">
                <skeleton-block width="160px" height="0.95rem" class="mb-4"></skeleton-block>
                <skeleton-form :fields="fields" textarea></skeleton-form>
            </div>
        </template>

        <!-- List (default): toolbar + table -->
        <template v-else>
            <div class="sk-panel sk-panel--flush">
                <div class="sk-panel__toolbar">
                    <skeleton-block width="240px" height="38px" radius="var(--ui-radius, 8px)" style="max-width: 50%"></skeleton-block>
                    <div class="d-flex gap-2">
                        <skeleton-block width="90px" height="38px" radius="var(--ui-radius, 8px)"></skeleton-block>
                        <skeleton-block width="90px" height="38px" radius="var(--ui-radius, 8px)"></skeleton-block>
                    </div>
                </div>
                <skeleton-table :rows="rows" :columns="columns" header></skeleton-table>
            </div>
        </template>
    </div>
</template>

<script>
import SkeletonBlock from './SkeletonBlock.vue';
import SkeletonText from './SkeletonText.vue';
import SkeletonTable from './SkeletonTable.vue';
import SkeletonCards from './SkeletonCards.vue';
import SkeletonList from './SkeletonList.vue';
import SkeletonChart from './SkeletonChart.vue';
import SkeletonForm from './SkeletonForm.vue';
import { loadingLabel } from './label';

// Whole-page placeholder in the shape of the page that is on its way:
// variant = list (default) | dashboard | detail | form.
export default {
    name: 'SkeletonPage',
    components: { SkeletonBlock, SkeletonText, SkeletonTable, SkeletonCards, SkeletonList, SkeletonChart, SkeletonForm },
    props: {
        variant: { type: String, default: 'list' },
        heading: { type: Boolean, default: true },
        rows: { type: Number, default: 8 },
        columns: { type: Number, default: 6 },
        fields: { type: Number, default: 6 },
    },
    computed: { label: loadingLabel },
};
</script>
