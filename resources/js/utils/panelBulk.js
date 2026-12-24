import axios from 'axios';

/**
 * Bulk action on selected list rows: confirm, POST { ids, ...payload }, then show the result (how many changed and
 * why each skipped row was refused). Used with <bulk-action-bar> on the admin lists (PanelBulkApiController answers
 * { status, message, data: { done, skipped, errors: [{ id, message }] } }).
 *
 *   runBulk(this, { url: '/customers/bulk_status', ids, payload: { status: 0 }, text: 'Deactivate 3 customers?' })
 *       .then(changed => { if (changed) { this.selected = []; this.getCustomers(); } });
 *
 * Options: danger (red confirm button), confirmLabel, remark: 'required' | 'optional' (asks for a remark sent as
 * payload.remark), remarkLabel, ack (a checkbox text that must be ticked first, for permanent deletes), html (instead
 * of text). Resolves true when the request was sent (even if some rows were skipped).
 */
const t = (key, fallback) => {
    const v = typeof window !== 'undefined' && window.__ ? window.__(key) : key;
    return v && v !== key ? v : fallback;
};
const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

export function runBulk(vm, { url, ids, payload = {}, title, text, html, danger = false, confirmLabel, remark = null, remarkLabel, ack }) {
    const ask = {
        title: title || t('are_you_sure', 'Are you sure?'),
        text: text || '',
        html: html || undefined,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: confirmLabel || t('yes_sure', 'Yes, sure'),
        cancelButtonText: t('cancel', 'Cancel'),
        confirmButtonColor: danger ? 'var(--theme-error-500)' : 'var(--theme-primary-500)',
            };
    if (remark) {
        Object.assign(ask, {
            input: 'textarea',
            inputLabel: remarkLabel || t('remark', 'Remark'),
            inputAttributes: { maxlength: 500 },
            inputValidator: v => (remark === 'required' && !String(v || '').trim() ? t('remark_required', 'Please enter a remark.') : undefined),
        });
    }
    if (ack) {
        Object.assign(ask, {
            input: 'checkbox',
            inputValue: 0,
            inputPlaceholder: ack,
            inputValidator: v => (v ? undefined : t('delete_category_tick_first', 'Tick the box to confirm.')),
        });
    }
    return vm.$swal.fire(ask).then(res => {
        if (!res.isConfirmed) return false;
        const body = { ...payload, ids };
        if (remark) body.remark = String(res.value || '').trim();
        if (ack && !res.value) return false;
        return axios.post(vm.$apiUrl + url, body).then(({ data }) => {
            const d = (data && data.data) || {};
            if (!data || (data.status !== 1 && !d.errors)) {
                vm.showError((data && data.message) || t('something_went_wrong', 'Something went wrong'));
                return false;
            }
            const lines = (d.errors || []).slice(0, 8).map(e => '#' + esc(e.id) + ': ' + esc(e.message));
            if ((d.errors || []).length > 8) lines.push('…');
            const summary = t('bulk_result', ':done changed, :skipped skipped')
                .replace(':done', d.done || 0).replace(':skipped', d.skipped || 0);
            vm.$swal.fire({
                icon: d.done ? (d.skipped ? 'warning' : 'success') : 'error',
                title: summary,
                html: lines.length ? '<div class="text-start small">' + lines.join('<br>') + '</div>' : '',
                confirmButtonColor: 'var(--theme-primary-500)',
            });
            return true;
        }).catch(e => {
            const msg = e && e.response && e.response.data && e.response.data.message;
            vm.showError(msg || t('something_went_wrong', 'Something went wrong'));
            return false;
        });
    });
}

/** Toggle every id of the visible page in/out of `selected` (header checkbox). */
export function togglePage(selected, pageIds, checked) {
    if (checked) return [...new Set([...selected, ...pageIds])];
    const drop = new Set(pageIds);
    return selected.filter(id => !drop.has(id));
}
