import axios from 'axios';

const t = (k, f) => { const v = window.__ ? window.__(k) : k; return v && v !== k ? v : f; };
const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
const fill = (s, d) => s.replace(/:(\w+)/g, (m, k) => (k in d ? d[k] : m));

function post(vm, url, payload) {
    vm.isLoading = true;
    return axios.post(url, payload).then(({ data: r }) => {
        if (r.status !== 1) { vm.showError(r.message); return false; }
        vm.showMessage('success', r.message);
        return true;
    }).catch(() => { vm.showError(t('something_went_wrong', 'Something went wrong')); return false; })
      .finally(() => { vm.isLoading = false; });
}

/** Delete one blog: says its cover and embedded images are removed too. Resolves true when deleted. */
export function confirmBlogDelete(vm, id) {
    return axios.get(vm.$apiUrl + '/blogs/delete_preview/' + id).then(({ data }) => {
        const d = data && data.status === 1 ? data.data : { images: 0 };
        const html = '<p class="mb-2">' + esc(t('blog_delete_warning', 'This blog is deleted permanently with its translations and view counts.')) + '</p>'
            + (d.images > 0
                ? '<p class="mb-0 small">' + fill(esc(t('blog_delete_images_note', ':count image(s) of this blog (cover and images in the text) are deleted from this server, from external storage and from the Media library. Images other content still uses are kept.')), { count: '<b>' + d.images + '</b>' }) + '</p>'
                : '');
        return vm.$swal.fire({
            title: t('blog_delete_title', 'Delete this blog?'),
            html,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: t('delete_permanently', 'Delete permanently'),
            cancelButtonText: t('cancel', 'Cancel'),
            confirmButtonColor: 'var(--theme-error-500)',
                    }).then(res => (res.isConfirmed ? post(vm, vm.$apiUrl + '/blogs/delete/' + id, {}) : false));
    }).catch(() => { vm.showError(t('something_went_wrong', 'Something went wrong')); return false; });
}

/**
 * Delete a blog category. Empty: deleted right away. With blogs: lists the blogs and images that go with it and needs
 * the "I agree" box (server: confirm=1). Resolves true when deleted.
 */
export function confirmBlogCategoryDelete(vm, id) {
    const url = vm.$apiUrl + '/blog_categories/delete/' + id;
    return axios.get(vm.$apiUrl + '/blog_categories/delete_preview/' + id).then(({ data }) => {
        if (!data || data.status !== 1) { vm.showError((data && data.message) || t('something_went_wrong', 'Something went wrong')); return false; }
        const d = data.data;
        if (!d.blogs) {
            return post(vm, url, {});
        }
        const rows = [[t('blogs', 'Blogs'), d.blogs], [t('images', 'Images'), d.images]]
            .map(([l, n]) => '<li><b>' + n + '</b> ' + esc(l) + '</li>').join('');
        const html = '<p class="mb-2">' + fill(t('blog_category_delete_warning', 'Deleting <b>:name</b> also deletes every blog in it, permanently:'), { name: esc(d.name) }) + '</p>'
            + '<ul class="text-start d-inline-block mb-2" style="padding-left:18px">' + rows + '</ul>'
            + '<p class="mb-0 small">' + esc(t('blog_category_delete_files_note', 'Blog cover images and images in the blog text are deleted from this server, from external storage and from the Media library. Images other content still uses are kept.')) + '</p>';
        return vm.$swal.fire({
            title: t('blog_category_delete_title', 'Delete this blog category?'),
            html,
            icon: 'warning',
            input: 'checkbox',
            inputValue: 0,
            inputPlaceholder: t('blog_category_delete_agree', 'I agree to delete this category and all blogs that belong to it.'),
            showCancelButton: true,
            confirmButtonText: t('delete_permanently', 'Delete permanently'),
            cancelButtonText: t('cancel', 'Cancel'),
            confirmButtonColor: 'var(--theme-error-500)',
                        didOpen: () => {
                const btn = vm.$swal.getConfirmButton();
                const box = vm.$swal.getInput();
                btn.disabled = true;
                if (box) box.addEventListener('change', () => { btn.disabled = !box.checked; });
            },
            inputValidator: v => (v ? undefined : t('delete_category_tick_first', 'Tick the box to confirm.')),
        }).then(res => (res.isConfirmed && res.value ? post(vm, url, { confirm: 1, agreement: 1 }) : false));
    }).catch(() => { vm.showError(t('something_went_wrong', 'Something went wrong')); return false; });
}
