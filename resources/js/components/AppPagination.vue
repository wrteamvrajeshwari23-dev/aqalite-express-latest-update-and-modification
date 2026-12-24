<template>
    <b-pagination v-bind="$attrs">
        <template #first-text><ChevronFirst :size="17" :stroke-width="2.25" aria-hidden="true" /></template>
        <template #prev-text><ChevronLeft :size="17" :stroke-width="2.25" aria-hidden="true" /></template>
        <template #next-text><ChevronRight :size="17" :stroke-width="2.25" aria-hidden="true" /></template>
        <template #last-text><ChevronLast :size="17" :stroke-width="2.25" aria-hidden="true" /></template>
    </b-pagination>
</template>

<script>
import { ChevronFirst, ChevronLeft, ChevronRight, ChevronLast } from 'lucide-vue-next';

/**
 * The panel's pager: Bootstrap's <b-pagination> with icon buttons for first, previous, next and last page.
 * Every prop and event is passed through ($attrs), e.g.
 *   <app-pagination v-model="page" :total-rows="total" :per-page="perPage" class="figma-pagination" />
 * The buttons keep their "Go to first page" / … labels for screen readers.
 */
export default {
    name: 'AppPagination',
    components: { ChevronFirst, ChevronLeft, ChevronRight, ChevronLast },
    inheritAttrs: false,
};
</script>

<style>
/* Pager icons at full size (a global rule sizes small svg icons to 13px) */
.pagination .page-item .page-link svg {
    display: block;
    flex-shrink: 0;
    width: 17px !important;
    height: 17px !important;
}
</style>
