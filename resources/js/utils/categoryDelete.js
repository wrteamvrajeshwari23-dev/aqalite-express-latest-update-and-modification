import axios from 'axios';

/**
 * Delete-category dialog shared by the admin and seller category pages.
 * Shows what goes with the category (sub-categories, products, variants, images), asks the admin to tick
 * "I understand", then deletes everything (server: CategoryApiController::delete with confirm=1).
 * Resolves true when the category was deleted.
 */
export function confirmCategoryDelete(vm, id) {
    const t = (k, f) => { const v = window.__ ? window.__(k) : k; return v && v !== k ? v : f; };
    const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const fill = (s, d) => s.replace(/:(\w+)/g, (m, k) => (k in d ? d[k] : m));

    return axios.get(vm.$apiUrl + '/categories/delete_preview', { params: { id } }).then(({ data }) => {
        if (!data || data.status !== 1) { vm.showError((data && data.message) || t('something_went_wrong', 'Something went wrong')); return false; }
        const d = data.data;
        const doDelete = () => {
            vm.isLoading = true;
            return axios.post(vm.$apiUrl + '/categories/delete', { id, confirm: 1 }).then(({ data: r }) => {
                if (r.status !== 1) { vm.showError(r.message); return false; }
                vm.showMessage('success', r.message);
                return true;
            }).catch(() => { vm.showError(t('something_went_wrong', 'Something went wrong')); return false; })
              .finally(() => { vm.isLoading = false; });
        };
        if (d.blocked) {
            vm.$swal.fire({ title: t('cannot_delete', 'Cannot delete'), html: esc(d.blocked), icon: 'warning',
                confirmButtonText: t('ok', 'OK'), confirmButtonColor: 'var(--theme-error-500)' });
            return false;
        }
        // Nothing below it (no sub-categories, no products): delete right away, no dialog.
        if (!d.sub_categories && !d.products) {
            return doDelete();
        }
        const rows = [
            [t('sub_categories', 'Sub-categories'), d.sub_categories],
            [t('products', 'Products'), d.products],
            [t('variants', 'Variants'), d.variants],
            [t('images', 'Images'), d.images],
        ].map(([l, n]) => '<li><b>' + n + '</b> ' + esc(l) + '</li>').join('');
        const html = '<p class="mb-2">' + fill(t('delete_category_warning', 'Deleting <b>:name</b> also deletes everything below it, permanently:'), { name: esc(d.name) }) + '</p>'
            + '<ul class="text-start d-inline-block mb-2" style="padding-left:18px">' + rows + '</ul>'
            + '<p class="mb-0 small">' + esc(t('delete_category_files_note', 'Every product goes with its variants, and all category, product and variant images are removed from this server and from external storage. Past orders keep their details.')) + '</p>';
        const checkLabel = t('delete_category_agree_label', 'I agree to delete this category, its nested categories and all products that belong to them.');

        return vm.$swal.fire({
            title: t('delete_category_title', 'Delete this category?'),
            html,
            icon: 'warning',
            input: 'checkbox',
            inputValue: 0,
            inputPlaceholder: checkLabel,
            showCancelButton: true,
            confirmButtonText: t('delete_permanently', 'Delete permanently'),
            cancelButtonText: t('cancel', 'Cancel'),
            confirmButtonColor: 'var(--theme-error-500)',
                        // Delete stays disabled until the box is ticked.
            didOpen: () => {
                const btn = vm.$swal.getConfirmButton();
                const box = vm.$swal.getInput();
                btn.disabled = true;
                if (box) box.addEventListener('change', () => { btn.disabled = !box.checked; });
            },
            inputValidator: v => (v ? undefined : t('delete_category_tick_first', 'Tick the box to confirm.')),
        }).then(res => {
            if (!res.isConfirmed || !res.value) return false;
            return doDelete();
        });
    }).catch(() => { vm.showError(t('something_went_wrong', 'Something went wrong')); return false; });
}
