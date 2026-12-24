<template>
    <div class="figma-table-footer table-pager flex-wrap gap-3">
        <div class="d-flex align-items-center gap-3 flex-wrap">
            <div v-if="!hidePerPage" class="d-flex align-items-center gap-2">
                <label class="showing-results-text mb-0">{{ __('per_page') }}</label>
                <AppSelect :model-value="perPage" :options="perPageOptions" size="sm" :allow-empty="false"
                    class="table-pager__per-page" @update:model-value="changePerPage" />
            </div>
            <table-count :current-page="currentPage" :per-page="perPage" :total-rows="totalRows"></table-count>
            <slot name="start"></slot>
        </div>
        <div class="d-flex align-items-center gap-3">
            <slot name="end"></slot>
            <app-pagination :model-value="currentPage" :total-rows="totalRows" :per-page="perPage" align="end"
                class="figma-pagination mb-0" no-ellipsis
                @update:model-value="$emit('update:currentPage', $event)"></app-pagination>
        </div>
    </div>
</template>

<script>
/**
 * The one list footer: "Per page" select, "Showing 1-10 of N" and pagination. Used inside
 * <data-table> and on its own under grid views that share the list's paging:
 *
 *   <table-pager v-model:current-page="currentPage" v-model:per-page="perPage" :total-rows="totalRows" />
 *
 * Change the footer's look here and every list follows.
 */
// Grid view page sizes, in rows.
const GRID_ROWS = [1, 2, 3, 5, 10];

export default {
    name: 'TablePager',
    props: {
        currentPage: { type: [Number, String], default: 1 },
        perPage: { type: [Number, String], default: 10 },
        totalRows: { type: [Number, String], default: 0 },
        pageOptions: { type: Array, default: null },
        hidePerPage: { type: Boolean, default: false },
    },
    emits: ['update:currentPage', 'update:perPage'],
    data() {
        return { gridCols: 0 };
    },
    computed: {
        // Page sizes as dropdown options; entries may be numbers or { value, text }.
        // Grid view: whole rows only, 1, 2, 3, 5 and 10 rows of the grid's current column count (7 per row: 7…70).
        perPageOptions() {
            if (this.gridCols > 1) {
                return GRID_ROWS.map(r => r * this.gridCols).map(n => ({ id: n, name: String(n) }));
            }
            const list = (this.pageOptions || this.$pageOptions || []).map(o =>
                (o && typeof o === 'object') ? { id: o.value, name: String(o.text ?? o.value) } : { id: o, name: String(o) });
            // Back from grid view with a row-based size (e.g. 14): keep it selectable.
            const current = Number(this.perPage);
            if (current && !list.some(o => Number(o.id) === current)) {
                list.push({ id: current, name: String(current) });
                list.sort((a, b) => Number(a.id) - Number(b.id));
            }
            return list;
        },
    },
    watch: {
        // Entering grid view or the column count changed: move to the next whole-row page size.
        gridCols(cols) {
            if (cols > 1 && Number(this.perPage) % cols !== 0) {
                const sizes = GRID_ROWS.map(r => r * cols);
                const next = sizes.find(n => n >= Number(this.perPage)) || sizes[sizes.length - 1];
                this.changePerPage(next);
            }
        },
    },
    mounted() {
        // The grid this pager belongs to: the .item-grid in the same card (shown in grid view, absent in list view).
        this.scope = this.$el.closest('.figma-main-section-card, .card, section') || this.$el.parentElement;
        this.measure = () => {
            cancelAnimationFrame(this.frame);
            this.frame = requestAnimationFrame(() => {
                const grid = this.scope && [...this.scope.querySelectorAll('.item-grid')].find(g => g.offsetParent !== null);
                if (grid !== this.grid) {
                    if (this.sizeObserver) this.sizeObserver.disconnect();
                    this.grid = grid;
                    if (grid && window.ResizeObserver) {
                        this.sizeObserver = new ResizeObserver(() => this.measure());
                        this.sizeObserver.observe(grid);
                    }
                }
                const cols = grid ? getComputedStyle(grid).gridTemplateColumns.split(' ').filter(Boolean).length : 0;
                if (cols !== this.gridCols) this.gridCols = cols;
            });
        };
        if (this.scope && window.MutationObserver) {
            this.domObserver = new MutationObserver(() => this.measure());
            this.domObserver.observe(this.scope, { childList: true, subtree: true });
        }
        window.addEventListener('resize', this.measure);
        this.measure();
    },
    beforeUnmount() {
        cancelAnimationFrame(this.frame);
        if (this.domObserver) this.domObserver.disconnect();
        if (this.sizeObserver) this.sizeObserver.disconnect();
        window.removeEventListener('resize', this.measure);
    },
    methods: {
        // A new page size starts again from page 1 (the old page may no longer exist).
        changePerPage(v) {
            this.$emit('update:perPage', Number(v));
            if (Number(this.currentPage) !== 1) this.$emit('update:currentPage', 1);
        },
    },
};
</script>
