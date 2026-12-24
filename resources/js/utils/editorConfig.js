// Single source of the TinyMCE settings used by <rich-editor> (components/RichEditor.vue).
// Change the toolbar, plugins, font sizes, default height or image upload here and every
// rich-text field in the panel follows. The light / dark look is applied by EditorTheme.js.

import { isRtl } from './direction';

export const EDITOR_PLUGINS = [
    'autolink', 'lists', 'link', 'charmap', 'anchor', 'searchreplace', 'visualblocks',
    'media', 'table', 'wordcount', 'image', 'code', 'codesample',
];

export const EDITOR_TOOLBAR = 'undo redo | blocks fontfamily fontsize | bold italic underline strikethrough | '
    + 'link image media table | align lineheight | numlist bullist indent outdent | charmap | code | removeformat';

export const EDITOR_FONT_SIZES = '8pt 10pt 12pt 14pt 16pt 18pt 24pt 36pt 48pt';

export const EDITOR_HEIGHT = 400;

/** Images pasted, dropped or picked in the editor are uploaded to /media/editor_upload. */
export function editorUploadOptions(apiUrl) {
    const upload = (file, filename, onProgress) => {
        const formData = new FormData();
        formData.append('file', file, filename);
        return window.axios.post(apiUrl + '/media/editor_upload', formData, {
            onUploadProgress: e => { if (onProgress && e.lengthComputable) onProgress(e.loaded / e.total * 100); },
        });
    };
    return {
        convert_urls: false,
        automatic_uploads: true,
        file_picker_types: 'image',
        images_upload_handler: (blobInfo, progress) => upload(blobInfo.blob(), blobInfo.filename(), progress)
            .then(res => {
                if (res.data && res.data.location) return res.data.location;
                throw new Error((window.__ ? window.__('invalid_upload_response', 'Invalid upload response') : 'Invalid upload response'));
            })
            .catch(err => {
                throw (err.response && err.response.data && err.response.data.error) || err.message || (window.__ ? window.__('upload_failed', 'Upload failed') : 'Upload failed');
            }),
        file_picker_callback: (callback, value, meta) => {
            if (meta.filetype !== 'image') return;
            const input = document.createElement('input');
            input.setAttribute('type', 'file');
            input.setAttribute('accept', 'image/*');
            input.onchange = () => {
                const file = input.files[0];
                if (!file) return;
                upload(file, file.name)
                    .then(res => callback(res.data.location, { title: file.name }))
                    .catch(error => console.error('Image upload failed:', error));
            };
            input.click();
        },
    };
}

/**
 * RTL panel: mirror TinyMCE's own toolbar and menus too. No Arabic language pack ships with the self-hosted
 * editor, so register an empty right-to-left language (labels stay English) instead of loading langs/ar.js.
 */
function rtlUiOptions() {
    if (!isRtl() || !window.tinymce || typeof window.tinymce.addI18n !== 'function') return {};
    window.tinymce.addI18n('panel_rtl', { _dir: 'rtl' });
    return { language: 'panel_rtl', language_load: false };
}

/**
 * Full TinyMCE init object.
 * opts: { apiUrl, height, readonly, imageUpload, toolbar, plugins, extra }
 * readonly → no menu, toolbar or status bar (view pages). extra is merged last for one-off needs.
 */
export function editorConfig(opts = {}) {
    const base = {
        // Self-hosted TinyMCE 8 under its open-source GPLv2+ licence (public/assets/js/tinymce).
        // Without a key TinyMCE 8 opens the editor read-only.
        license_key: 'gpl',
        promotion: false, // hide the "Get all features" upgrade button
        height: opts.height || EDITOR_HEIGHT,
        plugins: opts.plugins || EDITOR_PLUGINS,
        toolbar: opts.toolbar === null || opts.toolbar === undefined ? EDITOR_TOOLBAR : opts.toolbar,
        font_size_formats: EDITOR_FONT_SIZES,
        // Content direction follows the panel language (Arabic -> right-to-left typing and alignment).
        directionality: isRtl() ? 'rtl' : 'ltr',
        ...rtlUiOptions(),
        // Phones: wrap the toolbar onto several rows instead of a sideways-scrolling one.
        ...(window.innerWidth < 576 ? { toolbar_mode: 'wrap' } : {}),
    };
    if (opts.readonly) {
        Object.assign(base, { menubar: false, toolbar: false, statusbar: false, readonly: true });
    } else if (opts.imageUpload !== false) {
        Object.assign(base, editorUploadOptions(opts.apiUrl));
    }
    return { ...base, ...(opts.extra || {}) };
}
