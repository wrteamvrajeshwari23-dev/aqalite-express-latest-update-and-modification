/*
 * "Ghost" skeletons: after real content has rendered, a copy of its markup is kept with every
 * piece of data taken out - each text run becomes a shimmer bar as wide as the text was, each
 * image / icon / chart becomes a shimmer block of the same size, form controls lose their values.
 * Classes, inline styles and Vue's scoped-style attributes stay, so the page's own CSS lays the
 * ghost out exactly like the real thing: same boxes, paddings, rows and columns.
 *
 * Nothing readable is stored (no text, values, links, titles, image URLs) - only structure and sizes.
 *
 *   <div v-skeleton-source="'order-view'">...real content...</div>
 *   <skeleton-ghost name="order-view">...fallback skeleton for the very first visit...</skeleton-ghost>
 *
 * With { key, repeat: '.item-card' } only the first matching child is kept, plus how many there were,
 * so a grid or list ghost repeats one card N times inside the real container's shell.
 */
import { pageKey, widthBucket } from './sizeMemory';

const STORAGE_KEY = 'skeleton_ghosts_v1';
const MAX_GHOSTS = 30;
const MAX_HTML = 200000;
const MEDIA = new Set(['img', 'svg', 'canvas', 'video', 'iframe', 'picture', 'object', 'embed']);
const SKIP = new Set(['script', 'style', 'template', 'noscript', 'link', 'meta']);
const VOID = new Set(['area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'source', 'track', 'wbr']);
const KEEP_ATTRS = new Set(['class', 'style', 'colspan', 'rowspan', 'type', 'rows', 'cols', 'size', 'width', 'height', 'dir']);

let store = null;
const listeners = new Set();

function load() {
    if (store) return store;
    try {
        store = JSON.parse(window.localStorage.getItem(STORAGE_KEY) || '{}') || {};
    } catch (e) {
        store = {};
    }
    return store;
}

function persist() {
    try {
        const entries = Object.entries(store).sort((a, b) => b[1].t - a[1].t).slice(0, MAX_GHOSTS);
        store = Object.fromEntries(entries);
        window.localStorage.setItem(STORAGE_KEY, JSON.stringify(store));
    } catch (e) {
        // quota: drop the oldest half and keep going in memory
        const entries = Object.entries(store).sort((a, b) => b[1].t - a[1].t);
        store = Object.fromEntries(entries.slice(0, Math.ceil(entries.length / 2)));
    }
}

export function ghostKey(name) {
    return pageKey() + '|' + name + '|' + widthBucket();
}

export function recallGhost(name) {
    return load()[ghostKey(name)] || null;
}

export function onGhostSaved(fn) {
    listeners.add(fn);
    return () => listeners.delete(fn);
}

const esc = (v) => String(v).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;');
const px = (n) => Math.round(n * 10) / 10 + 'px';

function attrsOf(el, extraStyle) {
    let out = '';
    let style = '';
    for (const { name, value } of el.attributes) {
        if (name === 'style') {
            style = value.replace(/url\([^)]*\)/gi, 'none');
        } else if (KEEP_ATTRS.has(name) || name.startsWith('data-v-')) {
            out += ' ' + name + '="' + esc(value) + '"';
        }
    }
    style = [style, extraStyle].filter(Boolean).join(';');
    if (style) out += ' style="' + esc(style) + '"';
    return out;
}

function textGhost(node) {
    const text = node.nodeValue;
    if (!text.trim()) return text.length ? ' ' : '';
    const range = document.createRange();
    range.selectNodeContents(node);
    const rects = [...range.getClientRects()].filter((r) => r.width > 0.5);
    if (!rects.length) return '';
    // one bar per rendered line, each as wide as that line of text
    // (a hair narrower than the text, so a bar never wraps where the text did not)
    return rects.map((r) => '<span class="sk-inline" style="width:' + px(Math.max(1, r.width - 1.5)) + '">&#8203;</span>').join('<br>');
}

function mediaGhost(el) {
    const r = el.getBoundingClientRect();
    if (!r.width || !r.height) return '';
    const cs = getComputedStyle(el);
    const display = cs.display === 'block' || cs.display === 'flex' ? 'block' : 'inline-block';
    const cls = el.getAttribute('class') || '';
    const scope = [...el.attributes].filter((a) => a.name.startsWith('data-v-')).map((a) => ' ' + a.name).join('');
    // outer box keeps the element's own classes (margins, alignment) at its measured size; the
    // shimmer is an inner fill, so a class that paints its own background cannot hide it
    return '<span class="' + esc(cls) + '"' + scope + ' style="display:' + display + ';width:' + px(r.width)
        + ';height:' + px(r.height) + ';border-radius:' + cs.borderRadius + ';vertical-align:' + cs.verticalAlign
        + ';padding:0;border:0;background:none;flex-shrink:0;overflow:hidden"><span class="sk" style="width:100%;height:100%;border-radius:inherit"></span></span>';
}

function elementGhost(el) {
    const tag = el.tagName.toLowerCase();
    if (SKIP.has(tag)) return '';
    if (MEDIA.has(tag)) return mediaGhost(el);
    if (tag === 'input' || tag === 'textarea' || tag === 'select') {
        const r = el.getBoundingClientRect();
        const size = 'width:' + px(r.width) + ';height:' + px(r.height);
        if (tag === 'select') return '<select' + attrsOf(el, size) + ' disabled tabindex="-1"><option></option></select>';
        if (tag === 'textarea') return '<textarea' + attrsOf(el, size) + ' disabled tabindex="-1"></textarea>';
        return '<input' + attrsOf(el) + ' disabled tabindex="-1">';
    }
    let html = '<' + tag + attrsOf(el) + '>';
    if (VOID.has(tag)) return html;
    html += childrenGhost(el);
    return html + '</' + tag + '>';
}

export function childrenGhost(el) {
    let html = '';
    for (const child of el.childNodes) {
        if (child.nodeType === 3) html += textGhost(child);
        else if (child.nodeType === 1) html += elementGhost(child);
    }
    return html;
}

/** Build and keep the ghost of a real, rendered element. */
export function captureGhost(el, name, repeat) {
    if (!el || !el.isConnected || !el.getClientRects().length) return;
    let ghost;
    if (repeat) {
        const items = [...el.children].filter((c) => c.matches(repeat));
        if (!items.length) return;
        const tag = el.tagName.toLowerCase();
        ghost = {
            open: '<' + tag + attrsOf(el) + '>',
            // the fullest item (most optional bits shown): grid rows stretch to the tallest card, and
            // stretched cards all report the same height, so pick by content rather than by size
            item: elementGhost(items.reduce((a, b) => (b.getElementsByTagName('*').length > a.getElementsByTagName('*').length ? b : a))),
            close: '</' + tag + '>',
            count: items.length,
        };
        if (ghost.item.length > MAX_HTML) return;
    } else {
        ghost = { html: elementGhost(el) };
        if (ghost.html.length > MAX_HTML) return;
    }
    ghost.t = Date.now();
    load()[ghostKey(name)] = ghost;
    persist();
    listeners.forEach((fn) => fn(name));
}

/** v-skeleton-source="'name'" or v-skeleton-source="{ key: 'name', repeat: '.item-card' }" */
export const skeletonSource = {
    mounted(el, binding) {
        schedule(el, binding);
    },
    updated(el, binding) {
        schedule(el, binding);
    },
    beforeUnmount(el) {
        clearTimeout(el.__skGhostTimer);
    },
};

function schedule(el, binding) {
    const value = binding.value;
    const name = typeof value === 'string' ? value : value && value.key;
    if (!name) return;
    const repeat = typeof value === 'object' ? value.repeat : null;
    clearTimeout(el.__skGhostTimer);
    // let images, charts and late bits settle; at most one capture per element every few seconds
    const wait = el.__skGhostLast && Date.now() - el.__skGhostLast < 4000 ? 4000 : 700;
    el.__skGhostTimer = setTimeout(() => {
        el.__skGhostLast = Date.now();
        captureGhost(el, name, repeat);
    }, wait);
}
