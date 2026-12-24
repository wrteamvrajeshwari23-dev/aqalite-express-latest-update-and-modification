/**
 * Paste files (Ctrl/Cmd + V) into any upload box in the panel.
 *
 * Which upload box gets the paste: the one under the mouse, else the one last clicked / focused, else the only upload
 * box on screen. The pasted files are checked against that field's own `accept` list (e.g. image/*, .xlsx,.xls,
 * application/json) and script / web-page files are always refused (same list as the server's BlockScriptUploads).
 * Accepted files are put on the field's <input type="file"> and a normal `change` event is fired, so every page's
 * existing upload handler (validation, preview, file name) runs exactly as for a picked file.
 * Pastes into text fields and the rich-text editor are left alone.
 */

export const BLOCKED_EXT = ['php', 'php3', 'php4', 'php5', 'php7', 'php8', 'pht', 'phtml', 'phar', 'phps', 'cgi',
    'htaccess', 'html', 'htm', 'xhtml', 'shtml', 'xht', 'js', 'mjs', 'hta', 'swf'];

const ZONE_ACTIVE_CLASS = 'paste-target';

let hovered = null;      // upload input under the mouse
let lastUsed = null;     // upload input last clicked / focused

const t = (key, fallback) => {
    const v = window.__ ? window.__(key) : key;
    return v && v !== key ? v : fallback;
};

const isVisible = el => !!el && el.isConnected && !!(el.offsetParent || el.getClientRects().length);

/** The file input an element belongs to: a label[for], a zone wrapping the input, or a zone next to it. */
function fileInputFor(start) {
    let el = start instanceof Element ? start : null;
    for (let depth = 0; el && depth < 6; depth++, el = el.parentElement) {
        if (el.matches('input[type=file]')) return el;
        if (el.matches('label[for]')) {
            const target = document.getElementById(el.getAttribute('for'));
            if (target && target.matches('input[type=file]')) return target;
        }
        if (el.matches('.file-input-div, .settings-upload, .form-group, [class*="upload"], [class*="dropzone"]')) {
            const inside = el.querySelectorAll('input[type=file]');
            if (inside.length === 1) return inside[0];
        }
    }
    return null;
}

/** The visible drop zone for an input (to highlight it), or the input's parent. */
function zoneFor(input) {
    if (!input) return null;
    if (input.id) {
        const label = document.querySelector(`label[for="${CSS.escape(input.id)}"]`);
        if (label && isVisible(label)) return label;
    }
    const parent = input.parentElement;
    return (parent && parent.querySelector('.file-input-div')) || parent;
}

function visibleFileInputs() {
    // Inside an open modal, only its inputs count.
    const modal = [...document.querySelectorAll('.modal.show')].pop();
    const scope = modal || document;
    return [...scope.querySelectorAll('input[type=file]')].filter(i => !i.disabled && isVisible(zoneFor(i) || i));
}

function pickTarget() {
    const candidates = visibleFileInputs();
    if (hovered && candidates.includes(hovered)) return hovered;
    if (lastUsed && candidates.includes(lastUsed)) return lastUsed;
    return candidates.length === 1 ? candidates[0] : null;
}

export const extOf = name => ((name || '').split('.').length > 1 ? name.split('.').pop().toLowerCase() : '');

/** Does the file match the input's accept list ("image/*", ".pdf", "application/json", ...)? */
export function matchesAccept(file, accept) {
    const tokens = (accept || '').split(',').map(s => s.trim().toLowerCase()).filter(Boolean);
    if (!tokens.length) return true;
    const type = (file.type || '').toLowerCase();
    const ext = extOf(file.name);
    return tokens.some(tok => {
        if (tok.startsWith('.')) return ext === tok.slice(1);
        if (tok.endsWith('/*')) return type.startsWith(tok.slice(0, -1));
        return type === tok;
    });
}

/** Pasted screenshots arrive as "image.png" with a generic name: give them a readable one. */
export function named(file, index) {
    if (file.name && file.name !== 'image.png' && file.name !== 'blob') return file;
    const ext = (file.type.split('/')[1] || 'png').replace('jpeg', 'jpg').replace('svg+xml', 'svg');
    const stamp = new Date().toISOString().replace(/[-:T]/g, '').slice(0, 14);
    try {
        return new File([file], `pasted-${stamp}${index ? '-' + index : ''}.${ext}`, { type: file.type, lastModified: Date.now() });
    } catch (e) {
        return file;
    }
}

/** "image/*,application/pdf" -> "images, PDF"; ".xlsx,.xls" -> "XLSX, XLS". */
export function readableAccept(accept) {
    const names = { 'image/*': t('images', 'images'), 'application/pdf': 'PDF', 'application/json': 'JSON',
        'text/csv': 'CSV', 'image/svg+xml': 'SVG', 'video/*': t('videos', 'videos'), 'audio/*': t('audio', 'audio') };
    const out = [];
    accept.split(',').map(x => x.trim().toLowerCase()).filter(Boolean).forEach(tok => {
        const label = names[tok] || (tok.startsWith('.') ? tok.slice(1).toUpperCase() : (tok.split('/')[1] || tok).toUpperCase());
        if (!out.includes(label)) out.push(label);
    });
    return out.join(', ');
}

function flash(input) {
    const zone = zoneFor(input);
    if (!zone) return;
    zone.classList.add(ZONE_ACTIVE_CLASS);
    setTimeout(() => zone.classList.remove(ZONE_ACTIVE_CLASS), 900);
}

/*
 * Paste hint. With more than one upload box on screen (page or open modal) a paste needs a target, so each box shows
 * "Hover here, then press Ctrl+V to paste" (and "Paste now (Ctrl+V)" while hovered). Drop zones show it inside the
 * box (data attributes + CSS ::after); plain file inputs get it as their tooltip. One box: no hint, paste works anywhere.
 */
const IS_MAC = /Mac|iPhone|iPad/.test(navigator.platform || navigator.userAgent || '');
const KEY = IS_MAC ? '\u2318V' : 'Ctrl+V';
const HINT_ZONE = '.file-input-div, .hb-upload';

function hintTexts() {
    return {
        idle: t('paste_upload_hover_hint', 'Hover here, then press :key to paste').replace(':key', KEY),
        active: t('paste_upload_hover_active', 'Paste now (:key)').replace(':key', KEY),
    };
}

function hintTargetFor(input) {
    const zone = zoneFor(input);
    if (zone && zone.matches && zone.matches(HINT_ZONE)) return zone;
    const near = input.closest(HINT_ZONE) || (input.parentElement && input.parentElement.querySelector(HINT_ZONE));
    return near || null;
}

function refreshHints() {
    const texts = hintTexts();
    const scopes = [document, ...document.querySelectorAll('.modal.show')];
    const want = new Map(); // element -> 'zone' | 'input'
    scopes.forEach(scope => {
        const inputs = [...scope.querySelectorAll('input[type=file]')].filter(i => {
            if (i.disabled) return false;
            if (scope === document && i.closest('.modal')) return false; // modal inputs are counted in their modal
            return isVisible(zoneFor(i) || i);
        });
        if (inputs.length < 2) return;
        inputs.forEach(i => {
            const zone = hintTargetFor(i);
            if (zone) want.set(zone, 'zone');
            else if (isVisible(i)) want.set(i, 'input');
        });
    });
    document.querySelectorAll('[data-paste-hint]').forEach(el => {
        if (!want.has(el)) { el.removeAttribute('data-paste-hint'); el.removeAttribute('data-paste-hint-active'); }
    });
    document.querySelectorAll('input[type=file][data-paste-title]').forEach(el => {
        if (!want.has(el)) { if (el.title === el.getAttribute('data-paste-title')) el.removeAttribute('title'); el.removeAttribute('data-paste-title'); }
    });
    want.forEach((kind, el) => {
        if (kind === 'zone') {
            if (el.getAttribute('data-paste-hint') !== texts.idle) el.setAttribute('data-paste-hint', texts.idle);
            if (el.getAttribute('data-paste-hint-active') !== texts.active) el.setAttribute('data-paste-hint-active', texts.active);
        } else if (!el.title || el.hasAttribute('data-paste-title')) {
            el.title = texts.idle;
            el.setAttribute('data-paste-title', texts.idle);
        }
    });
}

let hintTimer = null;
const scheduleHints = () => { clearTimeout(hintTimer); hintTimer = setTimeout(refreshHints, 200); };

export function installPasteUpload(toast) {
    // Keep the hints in step with what is on screen (route changes, tabs, modals opening).
    const start = () => {
        new MutationObserver(scheduleHints).observe(document.body, { childList: true, subtree: true, attributes: true, attributeFilter: ['class', 'style'] });
        scheduleHints();
    };
    if (document.body) start(); else document.addEventListener('DOMContentLoaded', start);

    const say = (type, message) => { try { toast && toast.open({ type, message }); } catch (e) { /* no toast */ } };

    document.addEventListener('mouseover', e => {
        const input = fileInputFor(e.target);
        hovered = input && !input.disabled ? input : null;
    }, true);
    document.addEventListener('pointerdown', e => {
        const input = fileInputFor(e.target);
        if (input) lastUsed = input;
    }, true);
    document.addEventListener('focusin', e => {
        const input = fileInputFor(e.target);
        if (input) lastUsed = input;
    }, true);

    document.addEventListener('paste', e => {
        const files = [...((e.clipboardData && e.clipboardData.files) || [])];
        if (!files.length) return;
        // Typing places and the rich-text editor handle their own paste.
        const active = document.activeElement;
        if (active && (active.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(active.tagName)) && !(active.matches && active.matches('input[type=file]'))) return;
        if (e.target && e.target.closest && e.target.closest('.tox, .tox-tinymce, [contenteditable="true"]')) return;

        const input = pickTarget();
        if (!input) {
            const count = visibleFileInputs().length;
            if (count > 1) {
                e.preventDefault();
                say('info', t('paste_upload_choose_box', 'Point at or click the upload box first, then paste.'));
            }
            return;
        }
        e.preventDefault();

        const accept = input.getAttribute('accept') || '';
        const picked = input.multiple ? files : files.slice(0, 1);
        const refused = picked.filter(f => BLOCKED_EXT.includes(extOf(f.name)) || !matchesAccept(f, accept));
        if (refused.length) {
            const allowed = accept ? readableAccept(accept) : t('paste_upload_safe_files', 'images and documents');
            say('error', t('paste_upload_wrong_type', 'This file type is not allowed here. Allowed: :types').replace(':types', allowed));
            return;
        }

        try {
            const dt = new DataTransfer();
            picked.forEach((f, i) => dt.items.add(named(f, i)));
            input.files = dt.files;
        } catch (err) {
            say('error', t('paste_upload_not_supported', 'Pasting files is not supported in this browser. Click to upload instead.'));
            return;
        }
        input.dispatchEvent(new Event('input', { bubbles: true }));
        input.dispatchEvent(new Event('change', { bubbles: true }));
        flash(input);
    });
}
