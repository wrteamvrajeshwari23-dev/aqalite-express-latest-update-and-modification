/**
 * Export a table (column labels + rows of plain values) in the formats the panel offers:
 *   csv   - UTF-8 with BOM (opens correctly in Excel, any language)
 *   xlsx  - real Excel workbook: bold frozen header, filters, column widths, numbers as numbers
 *   pdf   - clean printable document (title, date, row count, repeated header, page numbers) opened in the
 *           browser's print window, where "Save as PDF" is chosen; rendered by the browser, so ₹ and every
 *           language print correctly
 *   print - the same document, to print on paper
 *   copy  - tab-separated to the clipboard, to paste into Excel / Google Sheets
 *
 *   exportTable('xlsx', { title: 'Orders', filename: 'orders', columns: ['ID', 'Total'], rows: [[1, '₹250']] });
 */
import { buildXlsx } from './xlsxWriter';
import { demoBlocksExport, demoDownloadError } from './demoMode';

export const EXPORT_FORMATS = ['csv', 'xlsx', 'pdf', 'print', 'copy'];

const text = v => (v === null || v === undefined ? '' : String(v));
const baseName = name => text(name).replace(/\.(csv|xlsx|xls|pdf)$/i, '') || 'export';
const esc = s => text(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');

export function saveBlob(blob, filename) {
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = filename;
    document.body.appendChild(a);
    a.click();
    a.remove();
    setTimeout(() => URL.revokeObjectURL(url), 1500);
}

export function toCsv(columns, rows) {
    const cell = v => {
        const s = text(v);
        return /[",\n\r]/.test(s) ? '"' + s.replace(/"/g, '""') + '"' : s;
    };
    return [columns, ...rows].map(r => r.map(cell).join(',')).join('\r\n');
}

/** RFC 4180 CSV -> { columns, rows }. Handles quotes, escaped quotes, commas and line breaks inside quotes, BOM. */
export function parseCsv(input) {
    const src = text(input).replace(/^﻿/, '');
    const out = [];
    let row = [];
    let field = '';
    let quoted = false;
    for (let i = 0; i < src.length; i++) {
        const ch = src[i];
        if (quoted) {
            if (ch === '"') {
                if (src[i + 1] === '"') { field += '"'; i++; } else quoted = false;
            } else field += ch;
        } else if (ch === '"') quoted = true;
        else if (ch === ',') { row.push(field); field = ''; }
        else if (ch === '\n' || ch === '\r') {
            if (ch === '\r' && src[i + 1] === '\n') i++;
            row.push(field); out.push(row); row = []; field = '';
        } else field += ch;
    }
    if (field !== '' || row.length) { row.push(field); out.push(row); }
    const rows = out.filter(r => r.some(c => c !== ''));
    return { columns: rows[0] || [], rows: rows.slice(1) };
}

function printDocument({ title, columns, rows, subtitle }) {
    const wide = columns.length > 6;
    const numeric = columns.map((_, c) => rows.length > 0
        && rows.every(r => /^[-+]?[^\d\s]{0,3}\s?[\d,]+(\.\d+)?%?$/.test(text(r[c]).trim()) || text(r[c]).trim() === ''));
    const head = columns.map((h, c) => `<th${numeric[c] ? ' class="num"' : ''}>${esc(h)}</th>`).join('');
    const body = rows.length
        ? rows.map(r => `<tr>${columns.map((_, c) => `<td${numeric[c] ? ' class="num"' : ''}>${esc(r[c])}</td>`).join('')}</tr>`).join('')
        : `<tr><td colspan="${columns.length || 1}" class="empty">${esc(window.__ ? window.__('no_records_found') : 'No records found')}</td></tr>`;
    const dir = document.documentElement.getAttribute('dir') || 'ltr';
    return `<!DOCTYPE html><html dir="${dir}"><head><meta charset="utf-8"><title>${esc(title)}</title>
<style>
@page { size: A4 ${wide ? 'landscape' : 'portrait'}; margin: 12mm 10mm 14mm; }
* { box-sizing: border-box; }
body { font-family: -apple-system, "Segoe UI", Roboto, "Noto Sans", "Helvetica Neue", Arial, sans-serif; color: #111827; margin: 0; font-size: ${wide ? 9 : 10}pt; }
header { display: flex; justify-content: space-between; align-items: flex-end; gap: 12px; border-bottom: 2px solid #111827; padding-bottom: 6px; margin-bottom: 10px; }
h1 { font-size: 15pt; margin: 0; }
.meta { color: #4b5563; font-size: 8.5pt; text-align: end; }
table { width: 100%; border-collapse: collapse; }
thead { display: table-header-group; }
tr { break-inside: avoid; }
th { background: #f3f4f6; text-align: start; font-weight: 700; border-bottom: 1px solid #9ca3af; }
th, td { padding: 4px 6px; border-bottom: 1px solid #e5e7eb; vertical-align: top; word-break: break-word; }
tbody tr:nth-child(even) td { background: #fafafa; }
.num { text-align: end; white-space: nowrap; font-variant-numeric: tabular-nums; }
.empty { text-align: center; color: #6b7280; padding: 16px; }
* { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
</style></head><body>
<header><h1>${esc(title)}</h1><div class="meta">${esc(subtitle)}</div></header>
<table><thead><tr>${head}</tr></thead><tbody>${body}</tbody></table>
</body></html>`;
}

function openPrint(doc, title) {
    return new Promise(resolve => {
        const frame = document.createElement('iframe');
        frame.setAttribute('aria-hidden', 'true');
        frame.style.cssText = 'position:fixed;right:0;bottom:0;width:0;height:0;border:0;visibility:hidden;';
        document.body.appendChild(frame);
        const pageTitle = document.title;
        let finished = false;
        const done = () => {
            if (finished) return;
            finished = true;
            document.title = pageTitle;
            setTimeout(() => frame.remove(), 500);
            resolve();
        };
        frame.onload = () => {
            const win = frame.contentWindow;
            // The browser suggests the page title as the PDF file name.
            document.title = title;
            win.addEventListener('afterprint', done, { once: true });
            win.focus();
            win.print();
            // Some browsers never fire afterprint for iframes: clean up anyway.
            setTimeout(done, 60000);
        };
        frame.srcdoc = doc;
    });
}

async function copyRows(columns, rows) {
    const tsv = [columns, ...rows].map(r => r.map(v => text(v).replace(/[\t\r\n]+/g, ' ')).join('\t')).join('\n');
    if (navigator.clipboard && window.isSecureContext) {
        await navigator.clipboard.writeText(tsv);
        return;
    }
    const area = document.createElement('textarea');
    area.value = tsv;
    area.style.cssText = 'position:fixed;opacity:0;';
    document.body.appendChild(area);
    area.select();
    const ok = document.execCommand('copy');
    area.remove();
    if (!ok) throw new Error('copy failed');
}

/**
 * @param {string} format one of EXPORT_FORMATS
 * @param {{ title?: string, filename?: string, columns: string[], rows: Array<Array<*>> }} table
 */
export async function exportTable(format, { title = '', filename = 'export', columns = [], rows = [] }) {
    // Demo mode: only the Super Admin may export (ExportMenu checks first; this guards any other caller).
    if (demoBlocksExport()) throw demoDownloadError();
    const name = baseName(filename);
    const heading = title || name.replace(/[-_]+/g, ' ').replace(/\b\w/g, c => c.toUpperCase());
    const stamp = new Date().toLocaleString();
    const countLabel = window.__ ? window.__('rows') : 'rows';
    switch (format) {
    case 'csv':
        saveBlob(new Blob(['﻿' + toCsv(columns, rows)], { type: 'text/csv;charset=utf-8' }), name + '.csv');
        break;
    case 'xlsx':
        saveBlob(buildXlsx({ sheetName: heading, columns, rows }), name + '.xlsx');
        break;
    case 'pdf':
    case 'print':
        await openPrint(printDocument({ title: heading, columns, rows, subtitle: `${stamp} · ${rows.length} ${countLabel}` }),
            format === 'pdf' ? name : heading);
        break;
    case 'copy':
        await copyRows(columns, rows);
        break;
    default:
        throw new Error('Unknown export format: ' + format);
    }
}
