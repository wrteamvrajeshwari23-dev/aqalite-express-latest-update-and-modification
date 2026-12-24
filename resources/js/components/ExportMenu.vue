<template>
    <BDropdown v-model="open" class="export-menu" :disabled="disabled || busy" strategy="fixed" placement="bottom-end"
        :offset="6" no-caret lazy :variant="null" toggle-class="btn btn-figma-filter d-inline-flex align-items-center gap-2"
        menu-class="export-menu__list" :aria-label="label || __('export')">
        <template #button-content>
            <b-spinner v-if="busy" small></b-spinner>
            <Download v-else :size="16" aria-hidden="true" />
            <span>{{ label || __('export') }}</span>
            <ChevronDown :size="14" class="export-menu__caret" aria-hidden="true" />
        </template>
        <li class="export-menu__head" role="presentation">
            <span class="export-menu__title">{{ __('export_as', 'Export as') }}</span>
            <span class="export-menu__hint">{{ hint || __('export_menu_hint', 'All rows matching the current filters') }}</span>
        </li>
        <li v-for="f in items" :key="f.id" role="presentation">
            <button type="button" class="dropdown-item export-menu__item" role="menuitem" :data-format="f.id" @click="run(f.id)">
                <span class="export-menu__icon"><component :is="f.icon" :size="16" aria-hidden="true" /></span>
                <span class="export-menu__text">
                    <span class="export-menu__name">{{ f.name }}</span>
                    <span class="export-menu__desc">{{ f.desc }}</span>
                </span>
                <span v-if="f.ext" class="export-menu__ext">{{ f.ext }}</span>
            </button>
        </li>
    </BDropdown>
</template>

<script>
import { Download, ChevronDown, FileText, FileSpreadsheet, FileDown, Printer, ClipboardCopy } from 'lucide-vue-next';
import { exportTable, EXPORT_FORMATS } from '../utils/tableExport';
import { demoBlocksExport } from '../utils/demoMode';

/**
 * Export dropdown for lists: CSV, Excel, PDF, Print, Copy.
 *   <ExportMenu :load="loadAll" filename="orders" :title="__('orders')" />
 * `load(format)` returns (a promise of) { columns: [labels], rows: [[values]] } with every row to export; `format`
 * lets a page give raw numbers for 'xlsx' and display text ('₹1,250.00') for the others.
 * `handlers` (optional) { csv: fn, pdf: fn, ... } download that format themselves (e.g. a server-made file).
 * `csv()` (optional, older form of handlers.csv) downloads the server's own CSV.
 */
export default {
    name: 'ExportMenu',
    components: { Download, ChevronDown },
    props: {
        load: { type: Function, required: true },
        csv: { type: Function, default: null },
        handlers: { type: Object, default: () => ({}) },
        filename: { type: String, default: 'export' },
        title: { type: String, default: '' },
        formats: { type: Array, default: () => EXPORT_FORMATS },
        disabled: { type: Boolean, default: false },
        label: { type: String, default: '' },
        hint: { type: String, default: '' },
    },
    data() {
        return { open: false, busy: false };
    },
    computed: {
        items() {
            const all = [
                { id: 'csv', icon: FileText, ext: '.csv', name: 'CSV', desc: this.__('export_csv_desc', 'Plain data, opens anywhere') },
                { id: 'xlsx', icon: FileSpreadsheet, ext: '.xlsx', name: this.__('export_excel', 'Excel'), desc: this.__('export_excel_desc', 'Spreadsheet with filters and number columns') },
                { id: 'pdf', icon: FileDown, ext: '.pdf', name: 'PDF', desc: this.handlers.pdf ? this.__('export_pdf_file_desc', 'Report layout, downloads directly') : this.__('export_pdf_desc', 'Pick “Save as PDF” in the print window') },
                { id: 'print', icon: Printer, name: this.__('print', 'Print'), desc: this.__('export_print_desc', 'Printable table with page header') },
                { id: 'copy', icon: ClipboardCopy, name: this.__('copy', 'Copy'), desc: this.__('export_copy_desc', 'Paste into Excel or Google Sheets') },
            ];
            return all.filter(f => this.formats.includes(f.id));
        },
    },
    methods: {
        async run(format) {
            if (this.busy) return;
            this.open = false;
            // Demo mode: only the Super Admin may export; everyone else gets the demo warning.
            if (demoBlocksExport()) return;
            this.busy = true;
            try {
                const own = this.handlers[format] || (format === 'csv' ? this.csv : null);
                if (own) {
                    await own();
                    return;
                }
                const data = await this.load(format);
                const columns = (data && data.columns) || [];
                const rows = (data && data.rows) || [];
                await exportTable(format, { title: this.title, filename: this.filename, columns, rows });
                if (format === 'copy') {
                    const msg = this.__('rows_copied', ':count rows copied').replace(':count', rows.length);
                    if (this.showSuccess) this.showSuccess(msg);
                }
            } catch (e) {
                this.showError((e && e.message) || this.__('something_went_wrong'));
            } finally {
                this.busy = false;
            }
        },
    },
};
</script>

<style>
/* Export menu. Selectors start at .dropdown-menu.export-menu__list so the global .dropdown-item rules do not win. */
.export-menu__caret { opacity: .7; transition: transform .15s ease; }
.export-menu .show > .dropdown-toggle .export-menu__caret,
.export-menu .dropdown-toggle[aria-expanded="true"] .export-menu__caret { transform: rotate(180deg); }

.dropdown-menu.export-menu__list {
    width: 320px;
    max-width: calc(100vw - 24px);
    padding: 6px;
    background: var(--ui-surface);
    border: 1px solid var(--ui-border);
    border-radius: var(--ui-radius);
    box-shadow: 0 12px 32px color-mix(in srgb, #000 12%, transparent);
    z-index: 1070;
}
.dropdown-menu.export-menu__list .export-menu__head {
    display: flex;
    flex-direction: column;
    gap: 2px;
    padding: 6px 10px 8px;
    margin-bottom: 4px;
    border-bottom: 1px solid var(--ui-border);
}
.dropdown-menu.export-menu__list .export-menu__title {
    font-size: 11px;
    font-weight: 700;
    letter-spacing: .04em;
    text-transform: uppercase;
    color: var(--ui-text-muted);
}
.dropdown-menu.export-menu__list .export-menu__hint { font-size: 12px; color: var(--ui-text-muted); }
.dropdown-menu.export-menu__list .export-menu__item {
    display: flex;
    align-items: center;
    gap: 12px;
    width: 100%;
    padding: 8px 10px;
    border-radius: var(--ui-radius-sm);
    white-space: normal;
    text-align: start;
    color: var(--ui-text);
    background: transparent;
    transition: background-color .12s ease;
}
.dropdown-menu.export-menu__list .export-menu__icon {
    flex: 0 0 34px;
    width: 34px;
    height: 34px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: 9px;
    border: 1px solid var(--ui-border);
    background: var(--ui-surface-muted);
    color: var(--theme-primary-600);
    transition: background-color .12s ease, border-color .12s ease, color .12s ease;
}
.dropdown-menu.export-menu__list .export-menu__text { flex: 1 1 auto; display: flex; flex-direction: column; min-width: 0; line-height: 1.3; }
.dropdown-menu.export-menu__list .export-menu__name { font-size: 13px; font-weight: 600; color: var(--ui-text); }
.dropdown-menu.export-menu__list .export-menu__desc { font-size: 12px; color: var(--ui-text-muted); }
.dropdown-menu.export-menu__list .export-menu__ext {
    flex: 0 0 auto;
    font-size: 10.5px;
    font-weight: 600;
    padding: 2px 6px;
    border-radius: 999px;
    border: 1px solid var(--ui-border);
    color: var(--ui-text-muted);
}
.dropdown-menu.export-menu__list .export-menu__item:hover,
.dropdown-menu.export-menu__list .export-menu__item:focus-visible {
    background: var(--ui-primary-soft);
    outline: none;
}
.dropdown-menu.export-menu__list .export-menu__item:hover .export-menu__icon,
.dropdown-menu.export-menu__list .export-menu__item:focus-visible .export-menu__icon {
    background: var(--theme-primary-500);
    border-color: var(--theme-primary-500);
    color: #fff;
}
.dropdown-menu.export-menu__list .export-menu__item:hover .export-menu__name { color: var(--theme-primary-700); }

body.theme-dark .dropdown-menu.export-menu__list {
    background: var(--theme-neutral-800);
    border-color: var(--theme-neutral-600);
    box-shadow: 0 14px 36px color-mix(in srgb, #000 55%, transparent);
}
body.theme-dark .dropdown-menu.export-menu__list .export-menu__head { border-bottom-color: var(--theme-neutral-600); }
body.theme-dark .dropdown-menu.export-menu__list .export-menu__icon {
    background: var(--theme-neutral-700);
    border-color: var(--theme-neutral-600);
    color: var(--theme-primary-500);
}
body.theme-dark .dropdown-menu.export-menu__list .export-menu__icon svg { color: var(--theme-primary-500); }
body.theme-dark .dropdown-menu.export-menu__list .export-menu__item:hover .export-menu__icon svg,
body.theme-dark .dropdown-menu.export-menu__list .export-menu__item:focus-visible .export-menu__icon svg { color: #fff; }
body.theme-dark .dropdown-menu.export-menu__list .export-menu__name { color: var(--theme-neutral-50); }
body.theme-dark .dropdown-menu.export-menu__list .export-menu__desc,
body.theme-dark .dropdown-menu.export-menu__list .export-menu__hint,
body.theme-dark .dropdown-menu.export-menu__list .export-menu__title { color: var(--theme-neutral-300); }
body.theme-dark .dropdown-menu.export-menu__list .export-menu__ext { border-color: var(--theme-neutral-600); color: var(--theme-neutral-300); }
body.theme-dark .dropdown-menu.export-menu__list .export-menu__item:hover,
body.theme-dark .dropdown-menu.export-menu__list .export-menu__item:focus-visible {
    background: color-mix(in srgb, var(--theme-primary-500) 16%, var(--theme-neutral-800));
}
body.theme-dark .dropdown-menu.export-menu__list .export-menu__item:hover .export-menu__name { color: var(--theme-primary-200); }
</style>
