import axios from 'axios';

/**
 * Delete-custom-field dialog (admin and seller Custom Fields page).
 * Any field type: shows how many records (sellers / delivery boys / customers / products) hold a value and that the
 * value is removed from all of them; a file field also lists the uploaded files that are deleted from storage and the
 * Media library. When the field holds values the "I agree" box must be ticked (server: confirm=1). An unused field
 * gets the plain "Are you sure?" dialog. Resolves true when the field was deleted.
 */
export function confirmCustomFieldDelete(vm, id) {
    const t = (k, f) => { const v = window.__ ? window.__(k) : k; return v && v !== k ? v : f; };
    const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const fill = (s, d) => s.replace(/:(\w+)/g, (m, k) => (k in d ? d[k] : m));
    const fail = () => { vm.showError(t('something_went_wrong', 'Something went wrong')); return false; };
    const MODULES = {
        seller: ['sellers', 'Sellers'],
        delivery_boy: ['delivery_boys', 'Delivery boys'],
        customer: ['customers', 'Customers'],
        product: ['products', 'Products'],
    };

    const doDelete = (agreed) => axios.post(vm.$apiUrl + '/custom_fields/delete', agreed ? { id, confirm: 1, agreement: 1 } : { id })
        .then(({ data: r }) => {
            if (r.status !== 1) { vm.showError(r.message); return false; }
            vm.showMessage('success', r.message);
            return true;
        }).catch(fail);

    return axios.get(vm.$apiUrl + '/custom_fields/delete_preview', { params: { id } }).then(({ data }) => {
        if (!data || data.status !== 1) { vm.showError((data && data.message) || t('something_went_wrong', 'Something went wrong')); return false; }
        const d = data.data;

        // Not used anywhere: the usual confirmation, no agreement box.
        if (!d.needs_agreement) {
            return vm.$swal.fire({
                title: t('are_you_sure', 'Are you sure?'),
                text: t('you_want_be_able_to_revert_this', "You won't be able to revert this!"),
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: t('yes_sure', 'Yes, sure'),
                cancelButtonText: t('cancel', 'Cancel'),
                confirmButtonColor: 'var(--theme-error-500)',
                            }).then(res => (res.isConfirmed ? doDelete(false) : false));
        }

        const mod = MODULES[d.module] || [d.module, d.module];
        const rows = [[t(mod[0], mod[1]), d.records]];
        if (d.is_file) rows.push([t('uploaded_files', 'Uploaded files'), d.files]);
        const list = '<ul class="text-start d-inline-block mb-2" style="padding-left:18px">'
            + rows.map(([l, n]) => '<li><b>' + n + '</b> ' + esc(l) + '</li>').join('') + '</ul>';
        const html = '<p class="mb-2">' + fill(t('custom_field_delete_warning', 'The field <b>:name</b> has values saved in these records. Deleting it removes the value from all of them, permanently:'), { name: esc(d.name) }) + '</p>'
            + list
            + '<p class="mb-0 small">' + esc(d.is_file
                ? t('custom_field_delete_files_note', 'Every uploaded file of this field is deleted from this server, from external storage and from the Media library. This cannot be undone.')
                : t('custom_field_delete_values_note', 'The saved values cannot be recovered after deleting. This cannot be undone.')) + '</p>';
        const checkLabel = d.is_file
            ? t('custom_field_delete_agree_files', 'I agree to delete this field, its saved values and all uploaded files.')
            : t('custom_field_delete_agree', 'I agree to delete this field and its saved values.');

        return vm.$swal.fire({
            title: t('custom_field_delete_title', 'Delete this custom field?'),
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
        }).then(res => (res.isConfirmed && res.value ? doDelete(true) : false));
    }).catch(fail);
}

/**
 * Before saving an edited custom field: if the edit removes saved values (a dropdown option removed or renamed, the
 * type or the module changed), show what is lost and require the "I agree" box. Resolves
 * { proceed: false } when cancelled, { proceed: true, agreed: bool } otherwise (agreed -> send confirm=1).
 */
export function confirmCustomFieldEdit(vm, payload) {
    const t = (k, f) => { const v = window.__ ? window.__(k) : k; return v && v !== k ? v : f; };
    const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const fill = (s, d) => s.replace(/:(\w+)/g, (m, k) => (k in d ? d[k] : m));
    const MODULES = { seller: ['sellers', 'Sellers'], delivery_boy: ['delivery_boys', 'Delivery boys'], customer: ['customers', 'Customers'], product: ['products', 'Products'] };

    return axios.post(vm.$apiUrl + '/custom_fields/update_preview', payload).then(({ data }) => {
        if (!data || data.status !== 1 || !data.data.needs_agreement) return { proceed: true, agreed: false };
        const d = data.data;
        const mod = MODULES[d.module] || [d.module, d.module];
        const modLabel = t(mod[0], mod[1]);
        let intro, items;
        if (d.reason === 'options') {
            intro = fill(t('custom_field_options_remove_warning', 'These options of <b>:name</b> are removed or renamed but are selected in saved records. The selection is cleared in those records, permanently:'), { name: esc(d.name) });
            items = d.removed_options.map(o => '<li><b>' + esc(o.option) + '</b>: ' + o.records + ' ' + esc(modLabel) + '</li>');
        } else {
            intro = fill(d.reason === 'module'
                ? t('custom_field_module_change_warning', 'Moving <b>:name</b> to another section removes every value saved for it, permanently:')
                : t('custom_field_type_change_warning', 'Changing the type of <b>:name</b> removes every value saved for it, permanently:'), { name: esc(d.name) });
            items = ['<li><b>' + d.records + '</b> ' + esc(modLabel) + '</li>'];
            if (d.files) items.push('<li><b>' + d.files + '</b> ' + esc(t('uploaded_files', 'Uploaded files')) + '</li>');
        }
        const html = '<p class="mb-2">' + intro + '</p>'
            + '<ul class="text-start d-inline-block mb-2" style="padding-left:18px">' + items.join('') + '</ul>'
            + '<p class="mb-0 small">' + esc(d.files
                ? t('custom_field_delete_files_note', 'Every uploaded file of this field is deleted from this server, from external storage and from the Media library. This cannot be undone.')
                : t('custom_field_edit_values_note', 'The removed values cannot be recovered after saving. This cannot be undone.')) + '</p>';
        return vm.$swal.fire({
            title: t('custom_field_edit_title', 'Saved values will be removed'),
            html,
            icon: 'warning',
            input: 'checkbox',
            inputValue: 0,
            inputPlaceholder: t('custom_field_edit_agree', 'I agree to save this change and remove the affected values.'),
            showCancelButton: true,
            confirmButtonText: t('save_changes', 'Save changes'),
            cancelButtonText: t('cancel', 'Cancel'),
            confirmButtonColor: 'var(--theme-error-500)',
                        didOpen: () => {
                const btn = vm.$swal.getConfirmButton();
                const box = vm.$swal.getInput();
                btn.disabled = true;
                if (box) box.addEventListener('change', () => { btn.disabled = !box.checked; });
            },
            inputValidator: v => (v ? undefined : t('delete_category_tick_first', 'Tick the box to confirm.')),
        }).then(res => (res.isConfirmed && res.value ? { proceed: true, agreed: true } : { proceed: false }));
    }).catch(() => ({ proceed: true, agreed: false }));
}
