// Download a CSV from an authenticated API endpoint (a plain link cannot send the Bearer token).
// The server streams the file; on refusal it answers JSON { status: 0, message } which is shown.
import axios from 'axios';
import { parseCsv, saveBlob } from './tableExport';
import { demoBlocksExport, demoDownloadError } from './demoMode';

function fetchCsv(apiUrl, path, params) {
    if (demoBlocksExport()) return Promise.reject(demoDownloadError());
    return axios.get(apiUrl + path, { params, responseType: 'blob' }).then(async (res) => {
        const type = (res.headers && res.headers['content-type']) || '';
        if (type.includes('application/json')) {
            const data = JSON.parse(await res.data.text());
            throw new Error((data && data.message) || (window.__ ? window.__('export_failed', 'Export failed') : 'Export failed'));
        }
        return res;
    });
}

export function downloadCsv(apiUrl, path, params = {}, fallbackName = 'export.csv') {
    return fetchCsv(apiUrl, path, params).then((res) => {
        const disposition = (res.headers && res.headers['content-disposition']) || '';
        const match = /filename\*?=(?:UTF-8'')?"?([^";]+)"?/i.exec(disposition);
        const name = match ? decodeURIComponent(match[1]) : fallbackName;
        saveBlob(res.data, name);
        return name;
    });
}

/** The same server CSV, read as a table ({ columns, rows }) for the other export formats. */
export function loadCsvTable(apiUrl, path, params = {}) {
    return fetchCsv(apiUrl, path, params).then(async res => parseCsv(await res.data.text()));
}
