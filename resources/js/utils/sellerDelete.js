import axios from 'axios';

/**
 * Seller delete dialog (admin Sellers list, "Deleted sellers" tab, and the seller's own Delete account).
 * opts: { previewUrl, previewParams, deleteUrl, method ('post'|'get'), payload, permanent }
 * Shows what goes (products, variants, images) and, when products exist or the delete is permanent, needs the
 * "I agree" box ticked. Resolves true when the server deleted the seller.
 */
export function confirmSellerDelete(vm, opts) {
    const t = (k, f) => { const v = window.__ ? window.__(k) : k; return v && v !== k ? v : f; };
    const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const fail = () => { vm.showError(t('something_went_wrong', 'Something went wrong')); return false; };
    // Wallet: one general, diplomatic line (no amount). Any remaining balance is lost after deleting.
    const walletLine = () => '<p class="mb-2 small text-danger"><i class="fa fa-wallet me-1" aria-hidden="true"></i>'
        + esc(t('delete_wallet_general_note', 'If there is any amount in the wallet, it will be lost. It cannot be withdrawn and this cannot be undone once you confirm the delete.')) + '</p>';


    return axios.get(opts.previewUrl, { params: opts.previewParams || {} }).then(({ data }) => {
        if (!data || data.status !== 1) { vm.showError((data && data.message) || t('something_went_wrong', 'Something went wrong')); return false; }
        const d = data.data;
        const needsAgree = opts.permanent || d.products > 0;
        const list = '<ul class="text-start d-inline-block mb-2" style="padding-left:18px">'
            + [[t('products', 'Products'), d.products], [t('variants', 'Variants'), d.variants], [t('images', 'Images'), d.images]]
                .map(([l, n]) => '<li><b>' + n + '</b> ' + esc(l) + '</li>').join('') + '</ul>';
        const permList = '<ul class="text-start d-inline-block mb-2" style="padding-left:18px">'
            + [[t('media_library_files', 'Media library files'), d.media || 0], [t('seller_files', 'Seller files (logo, documents, attribute images)'), d.seller_files || 0],
               [t('products', 'Products'), d.products], [t('images', 'Images'), d.images]]
                .map(([l, n]) => '<li><b>' + n + '</b> ' + esc(l) + '</li>').join('') + '</ul>';
        const html = opts.permanent
            ? '<p class="mb-2">' + t('seller_permanent_delete_warning', 'This removes <b>:name</b> for good: their login, logo, invoice logo, documents, Media library files and attribute images, and any products still listed with all variants and images.').replace(':name', esc(d.name)) + '</p>'
                + permList + walletLine(d) + '<p class="mb-0 small">' + esc(t('seller_delete_orders_note', 'Files are removed from this server and from external storage. Orders, payouts and commissions are kept. This cannot be undone.')) + '</p>'
            : '<p class="mb-2">' + t('seller_delete_warning', 'Deleting <b>:name</b> also deletes all their products, permanently:').replace(':name', esc(d.name)) + '</p>'
                + list + walletLine(d) + '<p class="mb-0 small">' + esc(t('seller_delete_files_note', 'Every product goes with its variants, and all product and variant images are removed from this server and from external storage. The seller moves to "Deleted sellers"; orders, payouts and commissions are kept.')) + '</p>';

        const swalOpts = {
            title: opts.permanent ? t('delete_seller_permanently_title', 'Delete this seller permanently?') : t('delete_seller_title', 'Delete this seller?'),
            html,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: opts.permanent ? t('delete_permanently', 'Delete permanently') : t('delete', 'Delete'),
            cancelButtonText: t('cancel', 'Cancel'),
            confirmButtonColor: 'var(--theme-error-500)',
                    };
        if (needsAgree) {
            Object.assign(swalOpts, {
                input: 'checkbox',
                inputValue: 0,
                inputPlaceholder: opts.permanent
                    ? t('seller_permanent_agree_label', 'I agree to delete this seller permanently, with all their media and images. This cannot be undone.')
                    : t('seller_delete_agree_label', 'I agree to delete this seller and all their products, with every variant and image.'),
                didOpen: () => {
                    const btn = vm.$swal.getConfirmButton();
                    const box = vm.$swal.getInput();
                    btn.disabled = true;
                    if (box) box.addEventListener('change', () => { btn.disabled = !box.checked; });
                },
                inputValidator: v => (v ? undefined : t('delete_category_tick_first', 'Tick the box to confirm.')),
            });
        }
        return vm.$swal.fire(swalOpts).then(res => {
            if (!res.isConfirmed || (needsAgree && !res.value)) return false;
            vm.isLoading = true;
            const payload = Object.assign({ confirm: 1 }, opts.payload || {});
            const req = opts.method === 'get' ? axios.get(opts.deleteUrl, { params: payload }) : axios.post(opts.deleteUrl, payload);
            return req.then(({ data: r }) => {
                if (r.status !== 1) { vm.showError(r.message); return false; }
                vm.showMessage('success', r.message);
                return true;
            }).catch(fail).finally(() => { vm.isLoading = false; });
        });
    }).catch(fail);
}
