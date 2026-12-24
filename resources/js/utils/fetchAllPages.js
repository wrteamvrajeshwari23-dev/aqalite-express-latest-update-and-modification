import axios from 'axios';

const t = (key, fallback) => {
    const v = typeof window !== 'undefined' && window.__ ? window.__(key) : key;
    return v && v !== key ? v : fallback;
};

/**
 * Every row of a paged list API (for exports): asks page 1, 2, ... with `perPage` rows until `total` rows are in
 * (or `max` rows, so a huge range cannot hang the browser). The API answers { status, total, data: [...] }.
 * Returns { rows, capped, total }: capped = more rows matched than `max` (only the first `max` are in rows).
 */
export async function fetchAllPages(url, params = {}, { perPage = 100, max = 10000 } = {}) {
    const rows = [];
    let total = 0;
    let more = false;
    for (let page = 1; rows.length < max; page += 1) {
        let data;
        try {
            ({ data } = await axios.get(url, { params: { ...params, page, per_page: perPage } }));
        } catch (e) {
            const msg = e && e.response && e.response.data && e.response.data.message;
            throw new Error(msg || t('export_load_failed', 'Could not load the rows to export'));
        }
        if (!data || !data.status) {
            throw new Error((data && data.message) || t('export_load_failed', 'Could not load the rows to export'));
        }
        const batch = Array.isArray(data.data) ? data.data : [];
        rows.push(...batch);
        total = Number(data.total) || 0;
        more = batch.length === perPage && (total ? rows.length < total : true);
        if (!batch.length || batch.length < perPage || (total && rows.length >= total)) break;
    }
    const capped = total > max || (rows.length >= max && more);
    return { rows: rows.slice(0, max), capped, total: total || rows.length };
}

/** Notice for an export that stopped at the row limit. */
export function cappedNotice(max = 10000) {
    return t('export_capped', 'Only the first :max rows were exported. Narrow the filters (e.g. the date range) to export the rest.')
        .replace(':max', Number(max).toLocaleString());
}
