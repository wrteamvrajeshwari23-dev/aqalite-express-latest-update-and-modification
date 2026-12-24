<template>
    <!-- keyed: BTable caches its list of cell slots, so it is rebuilt when placeholder rows come or go -->
    <BTable ref="table" :key="skeleton ? 'skeleton' : 'rows'" :must-sort="true" v-bind="boundAttrs" :sort-by="bvnSortBy" :filterable="filterIncludedFields"
        :initial-sort-direction="initialSortDirection" :empty-text="emptyText || translatedEmptyText"
        :empty-filtered-text="emptyFilteredText || translatedEmptyFilteredText" @update:sort-by="onSortBy">
        <!-- BootstrapVue's row-details / toggleDetails / detailsShowing are row-expansion / toggleExpansion /
             expansionShowing in bootstrap-vue-next: pages keep the old names. -->
        <template v-for="name in forwardedSlots" #[slotTarget(name)]="slotProps">
            <slot :name="name" v-bind="legacyScope(slotProps)"></slot>
        </template>
        <!-- Busy: placeholder rows rendered as real rows of this table (same cells, padding and column
             widths), each cell holding a shimmer bar as tall as the real content was last time. -->
        <template v-for="(name, index) in skeletonCellSlots" :key="name" #[name]>
            <!-- the real cell's ghost (same thumbs, badges, buttons, lines) when this table was seen before -->
            <span v-if="cellGhost(index)" class="sk-ghost" aria-hidden="true" v-html="cellGhost(index)"></span>
            <span v-else class="sk-cell" :style="cellStyle(index)">
                <skeleton-block :width="barWidth(index)" height="0.75rem"></skeleton-block>
            </span>
        </template>
        <template v-if="skeleton && colWidths" #table-colgroup>
            <col v-for="(w, i) in colWidths" :key="i" :style="{ width: w + '%' }">
        </template>
        <!-- Tables without a field list fall back to generic skeleton rows. -->
        <template v-if="!skeletonPossible" #table-busy>
            <skeleton-table :columns="5" :rows="5"></skeleton-table>
        </template>
    </BTable>
</template>

<script>
import { BTable } from 'bootstrap-vue-next';
import { pageKey, widthBucket, recall, remember } from './skeleton/sizeMemory';
import { childrenGhost } from './skeleton/ghost';

const BAR_WIDTHS = ['70%', '55%', '82%', '48%', '64%', '76%', '40%', '58%'];
// Content height of a typical row before this table has ever been seen (two lines of text).
const DEFAULT_CELL_HEIGHT = 37;

// Registered as <b-table>. BootstrapVue's table took sort-by (a column key) and sort-desc (a boolean) with
// .sync, filter-included-fields and sort-direction; bootstrap-vue-next takes sort-by as [{ key, order }] and
// filterable. This keeps the old interface so the panel's tables and their sort state stay as they are.
export default {
    name: 'BTableCompat',
    components: { BTable },
    inheritAttrs: false,
    props: {
        sortBy: { type: String, default: undefined },
        sortDesc: { type: Boolean, default: false },
        sortDirection: { type: String, default: undefined },
        filterIncludedFields: { type: Array, default: undefined },
        emptyText: { type: String, default: undefined },
        emptyFilteredText: { type: String, default: undefined },
    },
    emits: ['update:sortBy', 'update:sortDesc', 'sort-changed'],
    data() {
        return {
            viewportWidth: window.innerWidth,
            routeKey: pageKey(),
            bucket: widthBucket(),
            memoryVersion: 0,
        };
    },
    watch: {
        // Real rows just replaced the placeholders (or arrived): remember their size for next time.
        busy(now) {
            if (!now) this.scheduleCapture();
        },
    },
    mounted() {
        this.onResize = () => {
            this.viewportWidth = window.innerWidth;
            this.bucket = widthBucket();
        };
        window.addEventListener('resize', this.onResize, { passive: true });
        if (!this.busy) this.scheduleCapture();
    },
    updated() {
        if (!this.busy) this.scheduleCapture();
    },
    beforeUnmount() {
        window.removeEventListener('resize', this.onResize);
        cancelAnimationFrame(this.captureFrame);
    },
    computed: {
        busy() {
            const busy = this.$attrs.busy;
            return busy === true || busy === '' || busy === 'true';
        },
        fieldList() {
            const fields = this.$attrs.fields;
            return Array.isArray(fields) && fields.length ? fields : null;
        },
        fieldKeys() {
            return (this.fieldList || []).map((f) => (typeof f === 'string' ? f : f.key));
        },
        // Item providers (functions) manage their own rows; only array tables get placeholder rows.
        skeletonPossible() {
            const items = this.$attrs.items;
            return !!this.fieldList && (items === undefined || Array.isArray(items));
        },
        skeleton() {
            return this.busy && this.skeletonPossible;
        },
        stackedNow() {
            const stacked = this.$attrs.stacked;
            if (stacked === true || stacked === '') return true;
            const max = { sm: 576, md: 768, lg: 992, xl: 1200, xxl: 1400 }[stacked];
            return !!max && this.viewportWidth < max;
        },
        memoryKey() {
            return 'table|' + this.routeKey + '|' + this.fieldKeys.join(',') + '|' + (this.stackedNow ? 's' : 't') + '|' + this.bucket;
        },
        memory() {
            this.memoryVersion; // re-read after a capture
            return recall(this.memoryKey);
        },
        boundAttrs() {
            if (!this.skeleton) return this.$attrs;
            const attrs = {};
            Object.keys(this.$attrs).forEach((name) => {
                // placeholder rows must not reach the page's row handlers
                if (!/^on(Row|Update:currentPage|Filtered)/i.test(name)) attrs[name] = this.$attrs[name];
            });
            ['tbody-tr-class', 'per-page', 'current-page'].forEach((name) => delete attrs[name]);
            attrs.class = [this.$attrs.class, 'b-table-skeleton'];
            return Object.assign(attrs, this.skeletonOverrides);
        },
        skeletonRowCount() {
            if (this.memory && this.memory.rows) return this.memory.rows;
            const perPage = Number(this.$attrs['per-page'] ?? this.$attrs.perPage);
            return perPage > 0 ? Math.min(perPage, 10) : 5;
        },
        skeletonOverrides() {
            const safe = (fn) => (typeof fn === 'function'
                ? (...args) => { try { return fn(...args); } catch (e) { return ''; } }
                : fn);
            const trClass = this.$attrs['tbody-tr-class'] ?? this.$attrs.tbodyTrClass;
            return {
                items: Array.from({ length: this.skeletonRowCount }, (_, i) => ({ __skeleton: i + 1 })),
                // formatters / class callbacks were written for real rows: keep only the layout bits
                fields: this.fieldList.map((f) => (typeof f === 'string' ? f : {
                    key: f.key, label: f.label, class: f.class, thClass: f.thClass, thStyle: f.thStyle,
                    tdClass: typeof f.tdClass === 'function' ? undefined : f.tdClass,
                    sortable: f.sortable, stickyColumn: f.stickyColumn, isRowHeader: f.isRowHeader,
                    variant: f.variant, headerTitle: f.headerTitle,
                })),
                tbodyTrClass: safe(trClass),
                filter: undefined,
                currentPage: 1,
                perPage: 0,
                busy: false,
            };
        },
        skeletonCellSlots() {
            return this.skeleton ? this.fieldKeys.map((key) => 'cell(' + key + ')') : [];
        },
        // While the placeholder rows show, the page's own cell / row-details / empty slots are not used.
        forwardedSlots() {
            return Object.keys(this.$slots).filter((name) => name !== 'table-busy'
                && !(this.skeleton && (name.startsWith('cell(') || name === 'row-details' || name === 'empty'
                    || name === 'emptyfiltered' || (name === 'table-colgroup' && this.colWidths))));
        },
        colWidths() {
            if (!this.memory || this.stackedNow || !this.memory.cols || this.$slots['table-colgroup']) return null;
            return this.memory.cols.length === this.fieldKeys.length ? this.memory.cols : null;
        },
        bvnSortBy() {
            return this.sortBy ? [{ key: this.sortBy, order: this.sortDesc ? 'desc' : 'asc' }] : [];
        },
        initialSortDirection() {
            return ['asc', 'desc'].includes(this.sortDirection) ? this.sortDirection : undefined;
        },
        translatedEmptyText() {
            return typeof window.__ === 'function' ? window.__('no_records_to_show') : 'There are no records to show';
        },
        translatedEmptyFilteredText() {
            return typeof window.__ === 'function' ? window.__('no_records_matching_your_request') : 'There are no records matching your request';
        },
    },
    methods: {
        slotTarget(name) {
            return name === 'row-details' ? 'row-expansion' : name;
        },
        legacyScope(scope) {
            const p = scope || {};
            if (!p.toggleExpansion) return p;
            return { ...p, toggleDetails: p.toggleExpansion, detailsShowing: p.expansionShowing };
        },
        cellStyle(index) {
            const cells = this.memory && this.memory.cells;
            const h = cells && cells[index] != null ? cells[index] : DEFAULT_CELL_HEIGHT;
            return { height: h + 'px' };
        },
        cellGhost(index) {
            const html = this.memory && this.memory.html;
            return html && html[index] ? html[index] : '';
        },
        barWidth(index) {
            return BAR_WIDTHS[index % BAR_WIDTHS.length];
        },
        scheduleCapture() {
            if (!this.skeletonPossible) return;
            cancelAnimationFrame(this.captureFrame);
            this.$nextTick(() => {
                this.captureFrame = requestAnimationFrame(() => this.capture());
            });
        },
        capture() {
            const root = this.$refs.table && this.$refs.table.$el;
            const table = root && (root.tagName === 'TABLE' ? root : root.querySelector && root.querySelector('table'));
            if (!table || this.busy) return;
            const rows = [...table.tBodies[0]?.rows || []].filter((tr) => !tr.classList.contains('b-table-details')
                && !tr.classList.contains('b-table-empty-row') && !tr.classList.contains('b-table-busy-slot')
                && !tr.classList.contains('b-table-top-row') && !tr.classList.contains('b-table-bottom-row'));
            if (!rows.length || rows[0].cells.length !== this.fieldKeys.length) return;
            const tableWidth = table.getBoundingClientRect().width;
            if (!tableWidth) return;
            // a typical row: one of median height (a single long, wrapping name must not make every
            // placeholder row tall), the fullest of those so optional badges / thumbs are included
            const heights = rows.map((tr) => Math.round(tr.getBoundingClientRect().height));
            const median = [...heights].sort((a, b) => a - b)[Math.floor(heights.length / 2)];
            const typical = rows.filter((tr, i) => heights[i] === median)
                .reduce((a, b) => (b.getElementsByTagName('*').length > a.getElementsByTagName('*').length ? b : a));
            const cells = [...typical.cells].map((td) => {
                const cs = getComputedStyle(td);
                return Math.max(0, Math.round(td.clientHeight - parseFloat(cs.paddingTop) - parseFloat(cs.paddingBottom)));
            });
            const cols = [...rows[0].cells].map((td) => Math.round(td.getBoundingClientRect().width / tableWidth * 10000) / 100);
            // ghost of that row's cells (no text or values kept, see skeleton/ghost.js)
            let html = [...typical.cells].map((td) => childrenGhost(td));
            if (html.join('').length > 60000) html = null;
            remember(this.memoryKey, { rows: rows.length, cells, cols, html });
            this.memoryVersion++;
        },
        onSortBy(value) {
            const active = (value || []).find((sort) => sort.order);
            const key = active ? active.key : undefined;
            const desc = active ? active.order === 'desc' : false;
            this.$emit('update:sortBy', key);
            this.$emit('update:sortDesc', desc);
            this.$emit('sort-changed', { sortBy: key, sortDesc: desc });
        },
    },
};
</script>
