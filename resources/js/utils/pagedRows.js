/**
 * Every row of a list API that pages with `limit` plus `page` or `offset` (for <ExportMenu :load>).
 *
 *   const rows = await loadPagedRows(async ({ limit, page, offset }) => {
 *       const { data } = await axios.get(url, { params: { ...filters, limit, page } });
 *       return { rows: data.data.items, total: data.total };
 *   });
 *
 * Stops when a page comes back short, `total` rows are in, or `max` rows (so a huge list cannot hang the browser).
 */
export async function loadPagedRows(fetchPage, { limit = 200, max = 10000 } = {}) {
    const all = [];
    for (let page = 1; all.length < max; page += 1) {
        const { rows, total } = await fetchPage({ limit, page, offset: (page - 1) * limit });
        const batch = Array.isArray(rows) ? rows : [];
        all.push(...batch);
        if (batch.length < limit || (Number(total) > 0 && all.length >= Number(total))) break;
    }
    return all.slice(0, max);
}
