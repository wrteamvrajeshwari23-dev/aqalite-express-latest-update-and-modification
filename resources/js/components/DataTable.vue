<template>
    <div class="data-table">
        <!-- own scroll box: wide tables scroll sideways, the footer below stays put -->
        <div class="data-table__scroll">
        <b-table v-bind="tableAttrs" :items="items" :fields="fields" :busy="busy"
            :current-page="localPaging ? currentPage : undefined" :per-page="localPaging ? perPage : undefined"
            :stacked="stacked" :small="small" :bordered="false" show-empty :tbody-tr-class="tbodyTrClass"
            :empty-text="shownEmptyText" :empty-filtered-text="emptyFilteredText || undefined"
            :class="['figma-table', 'figma-order-table', 'mb-0', tableClass]">

            <!-- Pages keep their own cells/heads; every slot they pass is forwarded as-is. -->
            <template v-for="(_, name) in $slots" #[name]="slotData">
                <slot :name="name" v-bind="slotData"></slot>
            </template>

            <!-- busy: <b-table> (BTableCompat) draws skeleton rows itself -->

            <template v-if="!$slots.empty" #empty="scope">
                <div class="data-table__state">
                    <i class="fa fa-inbox fa-2x d-block mb-2"></i>
                    <span>{{ scope.emptyText }}</span>
                </div>
            </template>

            <template v-if="!$slots.emptyfiltered" #emptyfiltered="scope">
                <div class="data-table__state">
                    <i class="fa fa-search fa-2x d-block mb-2"></i>
                    <span>{{ scope.emptyFilteredText }}</span>
                </div>
            </template>
        </b-table>
        </div>

        <table-pager v-if="!hideFooter" :current-page="currentPage" :per-page="perPage" :total-rows="totalRows"
            :page-options="pageOptions" @update:current-page="$emit('update:currentPage', $event)"
            @update:per-page="$emit('update:perPage', $event)">
            <template #start><slot name="footer-start"></slot></template>
            <template #end><slot name="footer-end"></slot></template>
        </table-pager>
    </div>
</template>

<script>
/**
 * Shared list table: <b-table> with the standard look, skeleton loading rows, empty states and the
 * footer (per page, item count, pagination). Pages pass their fields/items and cell slots.
 *
 *   <data-table :items="rows" :fields="fields" :busy="isLoading" :total-rows="totalRows"
 *       v-model:current-page="currentPage" v-model:per-page="perPage">
 *       <template #cell(actions)="row">...</template>
 *   </data-table>
 *
 * Server-side paging (API returns one page): default. Client-side paging (all rows loaded):
 * add `local-paging`. Any other b-table prop/event (filter, sort-by.sync, @filtered, ...) passes through.
 *
 * Search on a server-paged list: add `server-search` next to `:filter`. The page sends the text to the API
 * (which searches all pages and returns the matching total); the table then does NOT filter the loaded
 * page again in the browser (that only searched the current page and left the count at the full total),
 * and an empty result shows "no records matching your request". Without `server-search` a :filter on
 * a server-paged table only filters the visible page.
 */
export default {
    name: 'DataTable',
    inheritAttrs: false,
    props: {
        items: { type: [Array, Function], default: () => [] },
        fields: { type: Array, default: null },
        busy: { type: Boolean, default: false },
        totalRows: { type: [Number, String], default: 0 },
        currentPage: { type: [Number, String], default: 1 },
        perPage: { type: [Number, String], default: 10 },
        pageOptions: { type: Array, default: null },
        localPaging: { type: Boolean, default: false },
        hideFooter: { type: Boolean, default: false },
        stacked: { type: [String, Boolean], default: 'md' },
        small: { type: Boolean, default: true },
        tableClass: { type: [String, Array, Object], default: '' },
        tbodyTrClass: { type: [String, Array, Object, Function], default: () => 'figma-tr align-middle' },
        emptyText: { type: String, default: '' },
        emptyFilteredText: { type: String, default: '' },
        serverSearch: { type: Boolean, default: false },
    },
    computed: {
        // b-table props/events from the page; with server-search the client-side filter is left out
        tableAttrs() {
            if (!this.serverSearch) return this.$attrs;
            const out = { ...this.$attrs };
            ['filter', 'filter-included-fields', 'filterIncludedFields', 'filter-function', 'filterFunction'].forEach(k => delete out[k]);
            return out;
        },
        shownEmptyText() {
            const q = this.$attrs.filter;
            if (this.serverSearch && q !== null && q !== undefined && String(q).trim() !== '') {
                return this.emptyFilteredText || (typeof window.__ === 'function'
                    ? window.__('no_records_matching_your_request') : 'There are no records matching your request');
            }
            return this.emptyText || undefined;
        },
    },
};
</script>
