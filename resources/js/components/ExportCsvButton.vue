<template>
    <ExportMenu :load="loadTable" :csv="downloadServerCsv" :filename="filename" :title="title" />
</template>

<script>
import ExportMenu from './ExportMenu.vue';
import { downloadCsv, loadCsvTable } from '../utils/listExport';

/**
 * Toolbar export for lists with a server CSV export: all rows matching the current filters, as CSV (the server's own
 * file), Excel, PDF, Print or Copy (built from that same CSV, so every format has the same rows and columns).
 *   <export-csv-button path="/exports/orders" :params="() => ({ status, search })" filename="orders.csv" />
 */
export default {
    name: 'ExportCsvButton',
    components: { ExportMenu },
    props: {
        path: { type: String, required: true },
        params: { type: [Object, Function], default: () => ({}) },
        filename: { type: String, default: 'export.csv' },
        title: { type: String, default: '' },
    },
    methods: {
        // Drop empty filters so the server sees only what is set.
        cleanParams() {
            const params = typeof this.params === 'function' ? this.params() : this.params;
            return Object.fromEntries(Object.entries(params || {}).filter(([, v]) => v !== '' && v !== null && v !== undefined));
        },
        downloadServerCsv() {
            return downloadCsv(this.$apiUrl, this.path, this.cleanParams(), this.filename);
        },
        loadTable() {
            return loadCsvTable(this.$apiUrl, this.path, this.cleanParams());
        },
    },
};
</script>
