import axios from 'axios';

/**
 * Delivery boy delete dialog (admin list, registration requests, seller fleet, own Delete account).
 * opts: { deleteUrl, payload, method ('post'|'get'), permanent, name }
 * Needs the "I agree" box ticked; sends confirm=1 and agreement=1. Resolves true when deleted.
 */
export function confirmDeliveryBoyDelete(vm, opts) {
    const t = (k, f) => { const v = window.__ ? window.__(k) : k; return v && v !== k ? v : f; };
    const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    // Wallet: one general, diplomatic line (no amount). Any remaining balance is lost after deleting.
    const walletLine = () => '<p class="mb-2 small text-danger"><i class="fa fa-wallet me-1" aria-hidden="true"></i>'
        + esc(t('delete_wallet_general_note', 'If there is any amount in the wallet, it will be lost. It cannot be withdrawn and this cannot be undone once you confirm the delete.')) + '</p>';
    const load = opts.previewUrl
        ? axios.get(opts.previewUrl, { params: opts.previewParams || {} }).then(({ data }) => (data && data.status === 1 ? data.data : {})).catch(() => ({}))
        : Promise.resolve({});
    return load.then(d => openDialog(vm, opts, d || {}, t, esc, walletLine));
}

function openDialog(vm, opts, d, t, esc, walletLine) {
    const name = (d.name || opts.name) ? '<b>' + esc(d.name || opts.name) + '</b>' : t('this_delivery_boy', 'this delivery boy');
    const extra = walletLine(d) + (Number(d.active_orders || 0) > 0
        ? '<p class="mb-2 small text-warning"><i class="fa fa-motorcycle me-1" aria-hidden="true"></i>' + t('delete_active_orders_warning', ':count active order(s) are still assigned to this delivery boy.').replace(':count', d.active_orders) + '</p>' : '');
    const html = opts.permanent
        ? '<p class="mb-2">' + t('delivery_boy_permanent_delete_warning', 'This removes :name for good: their login, uploaded documents and images.').replace(':name', name) + '</p>'
            + extra + '<p class="mb-0 small">' + esc(t('delivery_boy_delete_history_note', 'Files are removed from this server and from external storage. Orders, cash collections and payouts are kept. This cannot be undone.')) + '</p>'
        : '<p class="mb-2">' + t('delivery_boy_delete_warning', 'Deleting :name switches off their login and removes them from the lists. Their email can be used to register again.').replace(':name', name) + '</p>'
            + extra + '<p class="mb-0 small">' + esc(t('delivery_boy_soft_delete_note', 'Orders, cash collections and payouts are kept.')) + '</p>';

    return vm.$swal.fire({        title: opts.permanent ? t('delete_delivery_boy_permanently_title', 'Delete this delivery boy permanently?') : t('delete_delivery_boy_title', 'Delete this delivery boy?'),
        html,
        icon: 'warning',
        input: 'checkbox',
        inputValue: 0,
        inputPlaceholder: opts.permanent
            ? t('delivery_boy_permanent_agree_label', 'I agree to delete this delivery boy permanently, with their documents and images. This cannot be undone.')
            : t('delivery_boy_delete_agree_label', 'I agree to delete this delivery boy account.'),
        showCancelButton: true,
        confirmButtonText: opts.permanent ? t('delete_permanently', 'Delete permanently') : t('delete', 'Delete'),
        cancelButtonText: t('cancel', 'Cancel'),
        confirmButtonColor: 'var(--theme-error-500)',
                didOpen: () => {
            const btn = vm.$swal.getConfirmButton();
            const box = vm.$swal.getInput();
            btn.disabled = true;
            if (box) box.addEventListener('change', () => { btn.disabled = !box.checked; });
        },
        inputValidator: v => (v ? undefined : t('delete_category_tick_first', 'Tick the box to confirm.')),
    }).then(res => {
        if (!res.isConfirmed || !res.value) return false;
        vm.isLoading = true;
        const payload = Object.assign({ confirm: 1, agreement: 1 }, opts.payload || {});
        const req = opts.method === 'get' ? axios.get(opts.deleteUrl, { params: payload }) : axios.post(opts.deleteUrl, payload);
        return req.then(({ data: r }) => {
            if (r.status !== 1) { vm.showError(r.message); return false; }
            vm.showMessage('success', r.message);
            return true;
        }).catch(() => { vm.showError(t('something_went_wrong', 'Something went wrong')); return false; })
          .finally(() => { vm.isLoading = false; });
    });
}
