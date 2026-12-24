<template>
    <div class="api-data-table figma-main-section-card">
        <div v-if="searchable || exportable || $slots.toolbar" class="api-dt-toolbar figma-action-bar-row">
            <div v-if="searchable" class="figma-search-container api-dt-search">
                <i class="fa fa-search text-muted"></i>
                <input v-model="search" type="text" class="figma-search-input" :placeholder="searchPlaceholder || __('search')">
            </div>
            <div class="api-dt-actions">
                <slot name="toolbar"></slot>
                <ExportMenu v-if="exportable" :load="exportData" :filename="exportName" :title="exportTitle"
                    :disabled="!totalRows" />
            </div>
        </div>

        <data-table :items="rows" :fields="fields" :busy="loading" :total-rows="totalRows"
            :current-page="page" :per-page="perPage" :empty-text="emptyText || __('no_records_found')"
            :stacked="stacked" v-bind="$attrs"
            @update:current-page="page = $event; load()" @update:per-page="perPage = $event; page = 1; load()">
            <template v-for="(_, name) in cellSlots" #[name]="slotData">
                <slot :name="name" v-bind="slotData"></slot>
            </template>
        </data-table>
    </div>
</template>

<script>
import axios from 'axios';
import ExportMenu from './ExportMenu.vue';

/**
 * <data-table> that loads its own rows from an endpoint returning {status, data: [...], total}.
 * Sends page, limit, search and `params`; reloads when url/params change. Optional search box and
 * export menu (CSV, Excel, PDF, Print, Copy) of all pages and the visible columns; a field's
 * `exportValue(row)` or `formatter` is used when given, otherwise the raw value.
 *
 *   <api-data-table :url="$apiUrl + '/sellers/view/' + id + '/orders'" :fields="fields"
 *       :params="{ module_id }" export-name="seller-orders">
 *       <template #cell(status)="{ item }">…</template>
 *   </api-data-table>
 */
export default {
    name: 'ApiDataTable',
    components: { ExportMenu },
    inheritAttrs: false,
    props: {
        url: { type: String, required: true },
        fields: { type: Array, required: true },
        params: { type: Object, default: () => ({}) },
        searchable: { type: Boolean, default: true },
        searchPlaceholder: { type: String, default: '' },
        exportable: { type: Boolean, default: true },
        exportName: { type: String, default: 'export' },
        exportTitle: { type: String, default: '' },
        initialPerPage: { type: Number, default: 10 },
        emptyText: { type: String, default: '' },
        stacked: { type: [String, Boolean], default: 'md' },
    },
    emits: ['loaded'],
    data() {
        return { rows: [], totalRows: 0, page: 1, perPage: this.initialPerPage, search: '', loading: false, seq: 0, timer: null };
    },
    computed: {
        // Only cell/head slots go to the table; `toolbar` stays here.
        cellSlots() {
            const out = {};
            Object.keys(this.$slots).forEach(n => { if (n !== 'toolbar') out[n] = this.$slots[n]; });
            return out;
        },
    },
    watch: {
        url() { this.page = 1; this.load(); },
        params: { deep: true, handler() { this.page = 1; this.load(); } },
        search() {
            clearTimeout(this.timer);
            this.timer = setTimeout(() => { this.page = 1; this.load(); }, 350);
        },
    },
    mounted() { this.load(); },
    beforeUnmount() { clearTimeout(this.timer); },
    methods: {
        query(extra = {}) {
            const p = { ...this.params, page: this.page, limit: this.perPage, ...extra };
            if (this.search.trim()) p.search = this.search.trim();
            return p;
        },
        load() {
            const seq = ++this.seq;
            this.loading = true;
            return axios.get(this.url, { params: this.query() }).then(res => {
                if (seq !== this.seq) return; // a newer request superseded this one
                const d = res.data || {};
                if (d.status === 1 || d.status === true) {
                    this.rows = Array.isArray(d.data) ? d.data : [];
                    this.totalRows = Number(d.total) || this.rows.length;
                } else {
                    this.rows = [];
                    this.totalRows = 0;
                    if (d.message) this.showError(d.message);
                }
                this.$emit('loaded', { total: this.totalRows, rows: this.rows });
            }).catch(() => {
                if (seq === this.seq) { this.rows = []; this.totalRows = 0; }
            }).finally(() => {
                if (seq === this.seq) this.loading = false;
            });
        },
        reload() { return this.load(); },
        // Every row matching the search and params (100 per request, up to 10,000), as labels + plain values.
        async exportData() {
            const all = [];
            const limit = 100;
            for (let p = 1; p <= 100; p++) {
                const res = await axios.get(this.url, { params: this.query({ page: p, limit }) });
                const rows = (res.data && Array.isArray(res.data.data)) ? res.data.data : [];
                all.push(...rows);
                if (rows.length < limit || all.length >= (Number(res.data.total) || 0)) break;
            }
            const cols = this.fields.filter(f => typeof f === 'object' ? f.key !== 'actions' && f.export !== false : f !== 'actions')
                .map(f => (typeof f === 'object' ? f : { key: f, label: f }));
            const value = (f, row) => {
                const v = f.exportValue ? f.exportValue(row) : (f.formatter ? f.formatter(row[f.key], f.key, row) : row[f.key]);
                return v === null || v === undefined ? '' : v;
            };
            return { columns: cols.map(f => f.label || f.key), rows: all.map(row => cols.map(f => value(f, row))) };
        },
    },
};
</script>

<style scoped>
.api-dt-toolbar {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: .5rem;
}
.api-dt-search { flex: 1 1 260px; max-width: 420px; }
.api-dt-actions { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; margin-inline-start: auto; }
</style>
