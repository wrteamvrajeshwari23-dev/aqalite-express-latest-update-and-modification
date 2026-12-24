/**
 * The panel's one file preview (images, documents, receipts, prescriptions, upload thumbnails).
 *
 * Open it from code or templates:
 *   $preview(url)                          one file (template global; window.openPreview outside Vue)
 *   $preview(url, 'Receipt')               with a name for the title bar
 *   $preview([url1, url2, ...], 1)         a gallery, starting at the second item (prev / next, arrow keys)
 *   $preview([{ url, name }, ...], 0)      a gallery with names
 *
 * Or without any script: a link with `data-preview` opens its href here instead of a new tab
 *   <a :href="url" target="_blank" data-preview data-preview-name="Address Proof">…</a>
 * Links with the same `data-preview-group` value form one gallery. Cmd / Ctrl / Shift / middle click still opens a new
 * tab, and the link keeps working if this script is not loaded.
 *
 * Images are shown in the overlay; any other file (PDF, document) gets a file card with "Open in new tab" (private
 * documents are served with a sandbox policy, so a PDF cannot be framed here).
 *
 * Upload thumbnails: any <img> that sits in the same form block as an upload box (<file-drop-zone>) gets the
 * `upload-preview-img` class (bordered tile, zoom cursor) and opens here when clicked. Images inside the drop zone itself
 * are left alone (clicking there opens the file picker).
 */

const BLOCK = '.form-group, .settings-upload, .mb-3, .col-12, .col-md-6, .col, .hb-upload, .attr-value-row';
const IMAGE_EXT = /\.(png|jpe?g|gif|webp|bmp|avif|svg)$/i;
const FILE_EXT = /\.([a-z0-9]{2,5})$/i;

let overlay = null;
let items = [];
let index = 0;
let returnFocus = null;

const t = (key, fallback) => {
    const v = window.__ ? window.__(key) : key;
    return v && v !== key ? v : fallback;
};

const pathOf = url => String(url || '').split('#')[0].split('?')[0];

function fileName(url) {
    const last = pathOf(url).split('/').pop() || '';
    try { return decodeURIComponent(last).slice(0, 80); } catch (e) { return last.slice(0, 80); }
}

/** image | file | unknown (no extension: tried as an image, shown as a file card if it does not load). */
function kindOf(url) {
    if (/^(data:image\/|blob:)/i.test(url)) return 'image';
    const path = pathOf(url);
    if (IMAGE_EXT.test(path)) return 'image';
    return FILE_EXT.test(path) ? 'file' : 'unknown';
}

function normalize(list, name) {
    const arr = Array.isArray(list) ? list : [list];
    return arr
        .map(it => (typeof it === 'string' ? { url: it, name: arr.length === 1 ? name : '' } : { url: it && (it.url || it.src), name: it && it.name }))
        .filter(it => it.url);
}

function isPreviewThumb(img) {
    if (!(img instanceof HTMLImageElement) || img.closest('.file-drop-zone label, .upload-preview-overlay')) return false;
    let el = img.parentElement;
    for (let i = 0; el && i < 4; i++, el = el.parentElement) {
        if (el.matches(BLOCK) && el.querySelector('.file-drop-zone')) return true;
    }
    return false;
}

function close() {
    if (!overlay || !overlay.classList.contains('is-open')) return;
    overlay.classList.remove('is-open');
    overlay.querySelector('.upload-preview-stage img').removeAttribute('src');
    document.removeEventListener('keydown', onKey, true);
    items = [];
    if (returnFocus && document.contains(returnFocus)) returnFocus.focus({ preventScroll: true });
    returnFocus = null;
}

function step(delta) {
    if (items.length < 2) return;
    index = (index + delta + items.length) % items.length;
    render();
}

function onKey(e) {
    if (e.key === 'Escape') { e.stopPropagation(); e.preventDefault(); close(); return; }
    if (items.length > 1 && (e.key === 'ArrowLeft' || e.key === 'ArrowRight')) {
        e.stopPropagation();
        e.preventDefault();
        const rtl = document.documentElement.dir === 'rtl';
        step((e.key === 'ArrowRight') !== rtl ? 1 : -1);
        return;
    }
    if (e.key === 'Tab') {
        // Keep keyboard focus inside the dialog.
        const focusable = [...overlay.querySelectorAll('a[href], button')].filter(el => el.offsetParent !== null);
        if (!focusable.length) return;
        const first = focusable[0];
        const last = focusable[focusable.length - 1];
        if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
        else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
    }
}

function build() {
    overlay = document.createElement('div');
    overlay.className = 'upload-preview-overlay';
    overlay.setAttribute('role', 'dialog');
    overlay.setAttribute('aria-modal', 'true');
    overlay.innerHTML = `
        <div class="upload-preview-box">
            <div class="upload-preview-bar">
                <span class="upload-preview-name" id="upload-preview-name"></span>
                <span class="upload-preview-count"></span>
                <a class="upload-preview-open" target="_blank" rel="noopener"></a>
                <button type="button" class="upload-preview-close">&times;</button>
            </div>
            <div class="upload-preview-stage">
                <img alt="">
                <div class="upload-preview-file">
                    <i class="bi bi-file-earmark-text"></i>
                    <span class="upload-preview-file-name"></span>
                    <span class="upload-preview-file-hint"></span>
                    <a class="upload-preview-file-open btn btn-primary btn-sm" target="_blank" rel="noopener"></a>
                </div>
                <button type="button" class="upload-preview-nav is-prev"><i class="bi bi-chevron-left"></i></button>
                <button type="button" class="upload-preview-nav is-next"><i class="bi bi-chevron-right"></i></button>
            </div>
        </div>`;
    overlay.setAttribute('aria-labelledby', 'upload-preview-name');
    overlay.addEventListener('click', e => { if (e.target === overlay) close(); });
    overlay.querySelector('.upload-preview-close').addEventListener('click', close);
    overlay.querySelector('.upload-preview-nav.is-prev').addEventListener('click', () => step(-1));
    overlay.querySelector('.upload-preview-nav.is-next').addEventListener('click', () => step(1));
    overlay.querySelector('.upload-preview-stage img').addEventListener('error', e => {
        // A link without an extension that is not an image after all: show it as a file.
        if (e.target.getAttribute('src') && items[index] && kindOf(items[index].url) === 'unknown') showFile(items[index]);
    });
    document.body.appendChild(overlay);
}

function showFile(item) {
    const stage = overlay.querySelector('.upload-preview-stage');
    stage.classList.add('is-file');
    stage.querySelector('img').removeAttribute('src');
    stage.querySelector('.upload-preview-file-name').textContent = item.name || fileName(item.url);
    stage.querySelector('.upload-preview-file-hint').textContent = t('file_preview_not_available', 'This file cannot be shown here. Open it in a new tab to view it.');
    const open = stage.querySelector('.upload-preview-file-open');
    open.href = item.url;
    open.textContent = t('open_in_new_tab', 'Open in new tab');
}

function render() {
    const item = items[index];
    const stage = overlay.querySelector('.upload-preview-stage');
    const img = stage.querySelector('img');
    const many = items.length > 1;

    overlay.querySelector('.upload-preview-name').textContent = item.name || fileName(item.url);
    overlay.querySelector('.upload-preview-count').textContent = many ? `${index + 1} / ${items.length}` : '';
    const open = overlay.querySelector('.upload-preview-open');
    open.href = item.url;
    open.textContent = t('open_in_new_tab', 'Open in new tab');
    overlay.querySelector('.upload-preview-close').setAttribute('aria-label', t('close', 'Close'));
    overlay.querySelector('.upload-preview-nav.is-prev').setAttribute('aria-label', t('previous', 'Previous'));
    overlay.querySelector('.upload-preview-nav.is-next').setAttribute('aria-label', t('next', 'Next'));
    stage.classList.toggle('has-nav', many);

    if (kindOf(item.url) === 'file') {
        showFile(item);
    } else {
        stage.classList.remove('is-file');
        img.src = item.url;
        img.alt = item.name || '';
    }
}

export function openPreview(list, start = 0) {
    const name = typeof start === 'string' ? start : '';
    const next = normalize(list, name);
    if (!next.length) return;
    if (!overlay) build();
    const wasOpen = overlay.classList.contains('is-open');
    items = next;
    index = Math.min(Math.max(typeof start === 'number' ? start : 0, 0), items.length - 1);
    if (!wasOpen) returnFocus = document.activeElement;
    render();
    overlay.classList.add('is-open');
    if (!wasOpen) document.addEventListener('keydown', onKey, true);
    overlay.querySelector('.upload-preview-close').focus({ preventScroll: true });
}

/** Kept for <file-drop-zone> and older callers. */
export function openUploadPreview(url, name) {
    openPreview(url, name || '');
}

function previewLinkItems(link) {
    const urlOf = a => a.getAttribute('data-preview') || a.getAttribute('href');
    const group = link.getAttribute('data-preview-group');
    if (!group) return { list: [{ url: urlOf(link), name: link.getAttribute('data-preview-name') || '' }], start: 0 };
    const links = [...document.querySelectorAll('[data-preview-group]')].filter(a => a.getAttribute('data-preview-group') === group);
    return {
        list: links.map(a => ({ url: urlOf(a), name: a.getAttribute('data-preview-name') || '' })),
        start: Math.max(links.indexOf(link), 0),
    };
}

/*
 * List images: an image in a table cell, a grid card's media box, the category tree or the other list rows below opens
 * the preview when clicked (class `list-preview-img`: zoom cursor + hover ring). Left alone: images inside a link /
 * button / label (their click already does something), places where clicking the image means something else
 * (`LIST_SKIP`), tiny icons, placeholders, and any image opted out with `data-no-preview`.
 */
const LIST_SCOPE = 'td, .item-card-media, .tree-node-thumb, .tc-thumb, .dash-list-row, .dash-item-thumb, .oim-thumb, '
    + '.cart-item, .product-order-item, .rp-product, .order-item-row';
const LIST_SKIP = 'a, button, label, [data-no-preview], .file-drop-zone, .upload-preview-overlay, .pos-products-grid, '
    + '.hb-banner-item-head, .dash-sold-icon';

function isPlaceholder(img) {
    const src = img.currentSrc || img.src || '';
    return !src || /placeholder|no[-_]image/i.test(src) || (img.complete && !img.naturalWidth);
}

function isListImage(img) {
    if (!(img instanceof HTMLImageElement) || !img.closest(LIST_SCOPE) || img.closest(LIST_SKIP)) return false;
    if (isPreviewThumb(img) || isPlaceholder(img)) return false;
    const box = img.getBoundingClientRect();
    return !(box.width && box.height && (box.width < 20 || box.height < 20)); // icons (login type, flags in chips)
}

function listImageName(img) {
    if (img.alt && img.alt !== 'Image') return img.alt;
    const card = img.closest('.item-card, .category-tree-node, .dash-list-row, tr');
    const title = card && card.querySelector('.item-card-title, .tree-node-name, .tc-name, .dash-list-name');
    if (title) return title.textContent.trim().slice(0, 80);
    if (card && card.tagName === 'TR') {
        // Table row: the first cell with real text (skips the checkbox, ID and image cells).
        const text = [...card.cells].map(td => td.innerText.trim().split('\n')[0]).find(s => s && !/^[#\d\s.,:/-]+$/.test(s));
        if (text) return text.slice(0, 80);
    }
    return '';
}

let markTimer = null;
function markThumbs() {
    document.querySelectorAll('img').forEach(img => {
        const want = isPreviewThumb(img);
        if (want !== img.classList.contains('upload-preview-img')) img.classList.toggle('upload-preview-img', want);
        if (want && !img.title) img.title = t('click_to_preview', 'Click to preview');

        const list = !want && isListImage(img);
        if (list !== img.classList.contains('list-preview-img')) img.classList.toggle('list-preview-img', list);
        if (list && !img.title) img.title = t('click_to_preview', 'Click to preview');
    });
}

export function installUploadPreview(app) {
    window.openPreview = openPreview;
    window.openUploadPreview = openUploadPreview;
    if (app && app.config) app.config.globalProperties.$preview = openPreview;

    document.addEventListener('click', e => {
        // Links marked data-preview: preview instead of a new tab (a modified / middle click keeps the browser's behaviour).
        const link = e.target instanceof Element ? e.target.closest('[data-preview]') : null;
        if (link && !e.defaultPrevented && e.button === 0 && !e.metaKey && !e.ctrlKey && !e.shiftKey && !e.altKey) {
            const { list, start } = previewLinkItems(link);
            if (list[0] && list[0].url) {
                e.preventDefault();
                e.stopPropagation();
                openPreview(list, start);
            }
            return;
        }

        const img = e.target instanceof HTMLImageElement ? e.target : null;
        if (!img || !isPreviewThumb(img)) return;
        const src = img.currentSrc || img.src;
        if (!src || /placeholder/.test(src) && !img.naturalWidth) return;
        e.preventDefault();
        e.stopPropagation();
        openPreview(src, img.alt && img.alt !== 'Image' ? img.alt : '');
    }, true);

    // List images: bubble phase, after the page's own handlers, so a page that opens its own preview (a gallery with an
    // index) keeps it; this only acts when nothing opened the preview during this click.
    document.addEventListener('click', e => {
        const img = e.target instanceof HTMLImageElement ? e.target : null;
        if (!img || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
        if (overlay && overlay.classList.contains('is-open')) return;
        if (!isListImage(img)) return;
        e.preventDefault();
        openPreview(img.currentSrc || img.src, listImageName(img));
    });

    const start = () => {
        new MutationObserver(() => { clearTimeout(markTimer); markTimer = setTimeout(markThumbs, 250); })
            .observe(document.body, { childList: true, subtree: true, attributes: true, attributeFilter: ['src'] });
        markThumbs();
    };
    if (document.body) start(); else document.addEventListener('DOMContentLoaded', start);
}
