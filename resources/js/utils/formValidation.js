/**
 * One inline form validator for the whole panel. Nothing is configured per input: every rule comes from what the form
 * already shows.
 *
 * When: a Save / Update / Submit / Create / Send click (or a form submit) is checked first. If anything is wrong the
 * request is NOT sent: each bad field gets a red outline and a message under it, and the first one is focused.
 * Server answers (duplicates, API errors) still show as before once the form itself is valid.
 *
 * Which fields: every visible control in the dialog / form / card of the button: inputs, textareas, selects,
 * <AppSelect>, <AppDatePicker>, <file-drop-zone> and the rich text editor. Hidden fields (other language tabs,
 * collapsed sections) are skipped.
 *
 * Rules, read from the form itself:
 *   required      the label has a "*" (or the control has the required attribute); spaces only counts as empty
 *   length        maxlength, else 191 characters for one-line text (1000 for long text such as descriptions,
 *                 keywords, links, addresses), 5000 for text areas
 *   numbers       min / max attributes, else 0 .. 99,999,999.99 (stock up to 100,000); price, salary and amount
 *                 above 0; a label with % up to 100; latitude / longitude may be negative
 *   by label      email (full address with a domain), mobile / phone / contact number (7-15 digits), dial code,
 *                 link / URL (http or https only), slug, hex colour, password (8+ with a letter and a number),
 *                 confirm password (same as password), date of birth (18+), options ("a, b" without empty items)
 *   pairs         discounted price <= price, minimum <= maximum, from < to, start < end (per row)
 *   repeated rows the same value / name / short code / title / question twice in one form; overlapping From-To rows
 *   files         checked when picked: the accept list, real image content (a text file renamed .png is refused),
 *                 size and dimensions from the hint under the field ("square, larger than 350px*350px & smaller
 *                 than 550px*550px", "max 2 MB"); bad files are dropped, good ones in the same selection kept
 *
 * Opt-outs on any element: data-fv-skip (field or whole block), data-fv-max / data-fv-min / data-fv-optional.
 */

const LOOSE_ERROR_MS = 5000;
const SUBMIT_WORDS = /^(save|update|submit|create|send|confirm|apply|publish|upload)\b/i;
const CONTROL = 'input, textarea, select, .app-select, .app-date, .file-drop-zone, .tox-tinymce';
const SKIP_INPUT_TYPES = ['hidden', 'checkbox', 'radio', 'button', 'submit', 'reset', 'range', 'color', 'search', 'image'];
const LONG_TEXT = /(schema|description|keyword|address|url|link|markup|json|script|answer|message|content|note|remark|reason|bio|about|tags?|meta)/;

const t = (key, fallback, vars = {}) => {
    let s = window.__ ? window.__(key) : key;
    if (!s || s === key) s = fallback;
    Object.keys(vars).forEach(k => { s = s.split(':' + k).join(vars[k]); });
    return s;
};

const visible = el => !!(el && el.offsetParent !== null && !el.closest('[data-fv-skip]'));
const norm = s => String(s || '').replace(/\*/g, '').replace(/\(.*?\)/g, '').replace(/[₹$€£:]/g, '').replace(/\s+/g, ' ').trim().toLowerCase();

// ----- fields ---------------------------------------------------------------------------------------------------

function labelText(label) {
    const clone = label.cloneNode(true);
    clone.querySelectorAll('.text-danger, i, small, .badge, .tooltip, [data-fv-hint]').forEach(n => { if (n.textContent.trim() === '*') n.remove(); });
    clone.querySelectorAll('code, kbd, small').forEach(n => n.remove()); // hints such as [Customer Name] or the help line under a label
    return clone.textContent.replace(/\*/g, '').replace(/\s+/g, ' ').trim();
}

function controlFor(label) {
    if (label.htmlFor) {
        const el = document.getElementById(label.htmlFor);
        if (el) {
            // A textarea replaced by the rich text editor is hidden: use the visible editor next to it.
            if (el.offsetParent === null) {
                const editor = el.parentElement && el.parentElement.querySelector('.tox-tinymce');
                if (editor) return editor;
            }
            return el.closest('.app-select, .app-date, .file-drop-zone') || el;
        }
    }
    const inside = label.querySelector('input:not([type=checkbox]):not([type=radio]), textarea, select');
    if (inside) return null; // a label wrapping its own checkbox / text is not a field label
    // The first control after the label inside its block (label's parent, then grandparent).
    for (let box = label.parentElement, depth = 0; box && depth < 2; box = box.parentElement, depth++) {
        const all = [...box.querySelectorAll(CONTROL)].filter(c => (label.compareDocumentPosition(c) & Node.DOCUMENT_POSITION_FOLLOWING)
            && (c.matches('.tox-tinymce, .app-select, .app-date, .file-drop-zone') || c.offsetParent !== null));
        const found = all.find(c => !c.closest('.app-select, .app-date, .file-drop-zone, .tox-tinymce') || c.matches('.app-select, .app-date, .file-drop-zone, .tox-tinymce'));
        if (found) {
            // Another field label between this label and the control means the control is not ours.
            const between = [...box.querySelectorAll('label')].filter(l => l !== label
                && (label.compareDocumentPosition(l) & Node.DOCUMENT_POSITION_FOLLOWING)
                && (l.compareDocumentPosition(found) & Node.DOCUMENT_POSITION_FOLLOWING)
                && !l.closest('.file-drop-zone') && !l.querySelector('input'));
            if (between.length) return null;
            return found.closest('.app-select, .app-date, .file-drop-zone, .tox-tinymce') || found;
        }
    }
    return null;
}

function usable(ctrl) {
    if (!ctrl || !visible(ctrl.matches('.tox-tinymce') ? ctrl : (ctrl.matches('input, textarea, select') && ctrl.offsetParent === null ? null : ctrl) || ctrl)) {
        if (!ctrl || !(ctrl.matches('.tox-tinymce, .app-select, .app-date, .file-drop-zone') && visible(ctrl))) return false;
    }
    if (ctrl.matches('input')) {
        if (SKIP_INPUT_TYPES.includes(ctrl.type) && ctrl.type !== 'file') return false;
        if (ctrl.type === 'file') return false; // files are checked when picked; required files via their drop zone
        if (/^search/i.test(ctrl.placeholder || '')) return false;
    }
    if (ctrl.matches('input, textarea, select') && (ctrl.disabled || (ctrl.readOnly && !ctrl.dataset.fvGuard))) return false;
    if (ctrl.closest('.app-select, .app-date') && !ctrl.matches('.app-select, .app-date')) return false;
    return !ctrl.closest('[data-fv-skip], .swal2-container, .dataTable-top, thead');
}

function collect(scope) {
    const fields = [];
    const used = new Set();
    scope.querySelectorAll('label').forEach(label => {
        if (!visible(label) || label.closest('.file-drop-zone, .form-check, .swal2-container')) return;
        const ctrl = controlFor(label);
        if (!ctrl || used.has(ctrl) || !usable(ctrl)) return;
        used.add(ctrl);
        const raw = label.textContent;
        fields.push({ ctrl, label: labelText(label) || ctrl.placeholder || '', labelEl: label, required: /\*/.test(raw) || ctrl.required === true });
    });
    // A file box revealed by a ticked "Include image / file / attachment" checkbox is required, labelled or not.
    const includeTicked = [...scope.querySelectorAll('input[type=checkbox]')].some(cb => cb.checked && visible(cb)
        && /include\s+(image|file|attachment|photo)/i.test(((cb.closest('label, .form-check') || cb.parentElement || {}).textContent || '')));
    scope.querySelectorAll('.file-drop-zone').forEach(zone => {
        if (!visible(zone)) return;
        const existing = fields.find(f => f.ctrl === zone);
        if (existing) { if (includeTicked) existing.required = true; return; }
        if (!includeTicked && !zone.__fvBad) return;
        used.add(zone);
        fields.push({ ctrl: zone, label: t('image', 'Image'), labelEl: null, required: includeTicked });
    });
    // Controls without a label still get their attribute rules (required, type=email, min/max, maxlength).
    scope.querySelectorAll('input, textarea, select').forEach(ctrl => {
        if (used.has(ctrl) || !usable(ctrl) || !visible(ctrl)) return;
        // Unlabelled text boxes still get the length check (e.g. a reason box in a dialog).
        if (!(ctrl.required || ctrl.maxLength > 0 || ctrl.matches('textarea') || ctrl.type === 'text' || ctrl.type === 'email' || ctrl.type === 'url' || ctrl.type === 'number' || ctrl.type === 'tel')) return;
        used.add(ctrl);
        fields.push({ ctrl, label: ctrl.getAttribute('aria-label') || ctrl.placeholder || ctrl.name || '', labelEl: null, required: ctrl.required });
    });
    return fields;
}

function valueOf(f) {
    const c = f.ctrl;
    if (c.matches('.app-select')) {
        if (c.querySelector('.app-select__chip')) return [...c.querySelectorAll('.app-select__chip-text')].map(x => x.textContent.trim()).join(', ');
        const single = c.querySelector('.app-select__single');
        if (single && !c.querySelector('.app-select__placeholder')) return single.textContent.trim();
        return c.querySelector('.app-select__placeholder') ? '' : (c.textContent || '').trim();
    }
    if (c.matches('.app-date')) {
        const native = c.querySelector('.app-date__native');
        if (native && native.value) return native.value;
        const txt = c.querySelector('.app-date__text');
        return txt && !txt.classList.contains('is-placeholder') ? txt.textContent.trim() : '';
    }
    if (c.matches('.file-drop-zone')) {
        if (c.querySelector('.file-drop-zone__name')) return 'file';
        const block = (f.labelEl && f.labelEl.parentElement) || c.parentElement;
        const existing = block && [...block.querySelectorAll('img')].some(img => !c.contains(img) && img.getAttribute('src'));
        return existing ? 'file' : '';
    }
    if (c.matches('.tox-tinymce')) {
        const frame = c.querySelector('iframe');
        try { return (frame && frame.contentDocument && frame.contentDocument.body.innerText || '').trim(); } catch (e) { return 'x'; }
    }
    return c.value == null ? '' : String(c.value);
}

// ----- rules ----------------------------------------------------------------------------------------------------

/**
 * A colour picker belonging to this text box: in its wrapper, which holds no other text box and no select (a row such
 * as a spin-wheel segment has a picker, a label box and a type select side by side: that label is not a colour).
 */
function hasOwnPicker(c) {
    for (let p = c.parentElement, i = 0; p && i < 2; i++, p = p.parentElement) {
        if (p.querySelectorAll('input[type=text], input:not([type])').length > 1 || p.querySelector('select')) return false;
        if (p.querySelector('input[type=color]')) return true;
    }
    return false;
}

function fieldError(f, all) {
    const c = f.ctrl;
    const name = f.label || t('this_field', 'This field');
    const lab = norm(f.label + ' ' + (c.placeholder || '') + ' ' + (c.name || ''));
    const raw = valueOf(f);
    const v = typeof raw === 'string' ? raw.trim() : raw;

    // A required file box that refused the picked file keeps its message until a valid file is chosen. An optional one
    // does not block saving: the refused file was never taken, so the form is saved without it.
    if (c.matches('.file-drop-zone') && !v && f.required && c.__fvFileError) return c.__fvFileError;
    if (c.dataset.fvOptional === undefined && f.required && !v) return t('fv_required', ':field is required.', { field: name });
    if (!v) return null;
    if (c.matches('.app-select, .app-date, .file-drop-zone, .tox-tinymce')) return null;

    // length
    if (c.matches('input, textarea') && c.type !== 'number') {
        const max = Number(c.dataset.fvMax) || (c.maxLength > 0 ? c.maxLength : (/(reason|remark|note|comment)/.test(lab) ? 500 : (c.matches('textarea') ? 5000 : (LONG_TEXT.test(lab) ? 1000 : 191))));
        if (v.length > max) return t('fv_max_chars', ':field may not be longer than :max characters.', { field: name, max });
    }

    // Phone-like fields are digits but not amounts: the phone rule below applies, not the number limits.
    const isPhone = /(mobile|phone|contact number|support number|whatsapp)/.test(lab) && !/(code|country)/.test(lab);
    const isNumber = !isPhone && (c.type === 'number' || (/^-?\d+(\.\d+)?$/.test(v) && /(price|amount|charge|salary|stock|discount|commission|bonus|limit|fee|cost|percent|%|quantity|qty)/.test(lab)));
    if (isNumber) {
        const n = Number(v);
        if (Number.isNaN(n)) return t('fv_number', ':field must be a number.', { field: name });
        const allowNegative = /(lat|lng|long|offset)/.test(lab);
        const min = c.dataset.fvMin !== undefined ? Number(c.dataset.fvMin) : (c.min !== '' && c.min != null ? Number(c.min) : (allowNegative ? -Infinity : 0));
        const max = c.dataset.fvMax !== undefined ? Number(c.dataset.fvMax) : (c.max !== '' && c.max != null ? Number(c.max) : (/stock/.test(lab) ? 100000 : (/(%|percent)/.test(lab) ? 100 : 99999999.99)));
        if (/(stock|quantity|\bqty\b|count|usage|no\. of|number of)/.test(lab) && !Number.isInteger(n)) return t('fv_whole_number', ':field must be a whole number.', { field: name });
        if (n < min) return t('fv_min_number', ':field must be at least :min.', { field: name, min });
        if (n > max) return t('fv_max_number', ':field may not be greater than :max.', { field: name, max: max.toLocaleString() });
        if (n === 0 && /(^|\s)(price|salary|amount)\b/.test(lab) && !/(discount|special|minimum|min |max|order|free|wallet)/.test(lab) && f.required) {
            return t('fv_greater_zero', ':field must be greater than 0.', { field: name });
        }
        return null;
    }

    if (c.type === 'email' || (/e-?mail/.test(lab) && !/(template|subject|type|password|token|secret|key)/.test(lab) && c.type !== 'password')) {
        if (!/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(v)) return t('fv_email', ':field must be a valid email address (name@example.com).', { field: name });
    } else if (c.type === 'tel' || isPhone) {
        if (!/^\+?\d{7,15}$/.test(v.replace(/[\s\-()]/g, ''))) return t('fv_phone', ':field must be 7 to 15 digits.', { field: name });
    } else if (/dial code|calling code/.test(lab)) {
        if (!/^\+?\d{1,4}$/.test(v)) return t('fv_dial_code', ':field must be + followed by 1 to 4 digits.', { field: name });
    } else if (c.type === 'url' || (/(\blink\b|\burl\b|website)/.test(lab) && !/(image|logo|icon|video)/.test(lab))) {
        if (!/^(https?:\/\/[^\s]+|\/[^\s]*)$/i.test(v)) return t('fv_url', ':field must be a link starting with http:// or https://.', { field: name });
    } else if (/(promo|coupon) code/.test(lab)) {
        if (!/^[A-Za-z0-9_-]+$/.test(v)) return t('fv_promo_code', ':field may only contain letters, numbers, - and _ (no spaces).', { field: name });
    } else if (/\bslug\b/.test(lab)) {
        if (!/^[\p{Ll}\p{Lo}\p{N}]+(?:[-_][\p{Ll}\p{Lo}\p{N}]+)*$/u.test(v)) return t('fv_slug', ':field may only contain lowercase letters, numbers, hyphens and underscores.', { field: name });
    } else if (c.type === 'text' && (/(colou?r|hex)/.test(lab) || /^#/.test(c.placeholder || '') || hasOwnPicker(c))) {
        if (!/^(#([0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})|transparent)$/i.test(v)) return t('fv_colour', ':field must be a colour like #1a2b3c.', { field: name });
    } else if (/confirm.*password|password.*confirm/.test(lab)) {
        const pw = all.find(o => o !== f && /password/.test(norm(o.label)) && !/(confirm|current|old|smtp|mail)/.test(norm(o.label)));
        if (pw && valueOf(pw) !== raw) return t('fv_password_match', ':field does not match the password.', { field: name });
    } else if (c.type === 'password' && !/(current|old|smtp|mail|token|secret|key)/.test(lab)) {
        if (v.length < 8 || !/[A-Za-z]/.test(v) || !/\d/.test(v)) return t('fv_password', ':field must be at least 8 characters with a letter and a number.', { field: name });
    } else if (/(birth|\bdob\b)/.test(lab)) {
        const d = new Date(v);
        const limit = new Date(); limit.setFullYear(limit.getFullYear() - 18);
        if (!Number.isNaN(d.getTime()) && d > limit) return t('fv_age', ':field must be at least 18 years ago.', { field: name });
    } else if (/\boptions?\b/.test(lab) && v.includes(',')) {
        if (v.split(',').some(p => !p.trim())) return t('fv_options', ':field must not contain empty items.', { field: name });
    }
    return null;
}

/** Pairs inside the same row: discounted price <= price, min <= max, from < to, start < end. */
function pairErrors(fields) {
    const out = new Map();
    const num = f => { const x = valueOf(f).trim(); if (x === '') return null; if (/^-?\d+(\.\d+)?$/.test(x)) return Number(x); if (/^\d{1,2}:\d{2}/.test(x)) { const [h, m] = x.split(':'); return Number(h) * 60 + parseInt(m, 10) + (/pm/i.test(x) && Number(h) < 12 ? 720 : 0); } const d = Date.parse(x); return Number.isNaN(d) ? null : d; };
    const near = (a, b) => { let p = a.ctrl.parentElement; for (let i = 0; p && i < 6; i++, p = p.parentElement) { if (p.contains(b.ctrl)) return i; } return 99; };
    const swaps = [['minimum', 'maximum', 'le'], ['min', 'max', 'le'], ['from', 'to', 'lt'], ['start', 'end', 'lt']];
    fields.forEach(a => {
        const la = norm(a.label);
        if (/discount/.test(la) && /price/.test(la)) {
            const b = fields.filter(o => o !== a && /price/.test(norm(o.label)) && !/discount/.test(norm(o.label))).sort((x, y) => near(a, x) - near(a, y))[0];
            const x = num(a), y = b && num(b);
            if (b && near(a, b) < 99 && x != null && y != null && y > 0 && x > y) out.set(a, t('fv_discount_price', ':field must be less than or equal to :other.', { field: a.label, other: b.label }));
            return;
        }
        swaps.forEach(([lo, hi, op]) => {
            const re = new RegExp('(^|\\s)' + lo + '(\\s|$)');
            if (!re.test(la)) return;
            const want = la.replace(re, '$1' + hi + '$2');
            const b = fields.filter(o => o !== a && norm(o.label) === want).sort((x, y) => near(a, x) - near(a, y))[0];
            if (!b || near(a, b) >= 99) return;
            const x = num(a), y = num(b);
            if (x == null || y == null) return;
            if (op === 'le' && x > y) out.set(b, t('fv_min_max', ':field must be greater than or equal to :other.', { field: b.label, other: a.label }));
            if (op === 'lt' && y <= x) out.set(b, t('fv_after', ':field must be after :other.', { field: b.label, other: a.label }));
        });
    });
    // Repeated rows: the same value twice, and From-To rows that overlap.
    const groups = {};
    fields.forEach(f => { const k = norm(f.label); if (/^(value|name|short code|title|question|option|component name|attribute value)$/.test(k)) (groups[k] = groups[k] || []).push(f); });
    Object.values(groups).forEach(list => {
        if (list.length < 2) return;
        const seen = {};
        list.forEach(f => { const v = valueOf(f).trim().toLowerCase(); if (!v) return; if (seen[v]) out.set(f, t('fv_duplicate', '":value" is already used in another row.', { value: valueOf(f).trim() })); seen[v] = true; });
    });
    const froms = fields.filter(f => /^from\b/.test(norm(f.label))), tos = fields.filter(f => /^to\b/.test(norm(f.label)));
    if (froms.length > 1 && froms.length === tos.length) {
        const rows = froms.map((f, i) => ({ f, a: num(f), b: num(tos[i]) })).filter(r => r.a != null && r.b != null).sort((x, y) => x.a - y.a);
        for (let i = 1; i < rows.length; i++) if (rows[i].a < rows[i - 1].b) out.set(rows[i].f, t('fv_overlap', 'This range overlaps the range :from - :to.', { from: rows[i - 1].a, to: rows[i - 1].b }));
    }
    return out;
}

// ----- messages on the page -------------------------------------------------------------------------------------

function anchorOf(ctrl) {
    return ctrl.closest('.input-group') || ctrl;
}

function clearError(ctrl) {
    const a = anchorOf(ctrl);
    a.classList.remove('fv-invalid');
    ctrl.classList.remove('is-invalid');
    const next = a.nextElementSibling;
    if (next && next.classList.contains('fv-error')) next.remove();
}

function showError(ctrl, message) {
    clearError(ctrl);
    const a = anchorOf(ctrl);
    a.classList.add('fv-invalid');
    if (ctrl.matches('input, textarea, select')) ctrl.classList.add('is-invalid');
    const msg = document.createElement('div');
    msg.className = 'fv-error';
    msg.setAttribute('role', 'alert');
    msg.textContent = message;
    a.insertAdjacentElement('afterend', msg);
}

function validateScope(scope) {
    const fields = collect(scope);
    let first = null;
    const pairs = pairErrors(fields);
    fields.forEach(f => {
        const err = fieldError(f, fields) || pairs.get(f) || null;
        if (err) {
            showError(f.ctrl, err);
            f.ctrl.__fvBad = true;
            if (!first) first = f.ctrl;
        } else if (f.ctrl.__fvBad) {
            clearError(f.ctrl);
            f.ctrl.__fvBad = false;
        }
    });
    if (first) {
        first.scrollIntoView({ block: 'center', behavior: 'smooth' });
        const focusable = first.matches('input, textarea, select') ? first : first.querySelector('button, input, [tabindex]');
        if (focusable) setTimeout(() => focusable.focus({ preventScroll: true }), 250);
    }
    return !first;
}

// ----- files ----------------------------------------------------------------------------------------------------

const IMAGE_EXT = /\.(png|jpe?g|gif|webp|bmp|avif)$/i;
function magicIsImage(bytes) {
    const b = new Uint8Array(bytes);
    const hex = [...b.slice(0, 12)].map(x => x.toString(16).padStart(2, '0')).join('');
    return hex.startsWith('89504e47') || hex.startsWith('ffd8ff') || hex.startsWith('47494638') || hex.startsWith('424d')
        || (hex.startsWith('52494646') && hex.slice(16, 24) === '57454250') || hex.slice(8, 16) === '66747970';
}
function imageSize(file) {
    return new Promise(resolve => {
        const url = URL.createObjectURL(file);
        const img = new Image();
        img.onload = () => { resolve({ w: img.naturalWidth, h: img.naturalHeight }); URL.revokeObjectURL(url); };
        img.onerror = () => { resolve(null); URL.revokeObjectURL(url); };
        img.src = url;
    });
}
function hintFor(input) {
    let box = input.closest('.file-drop-zone') || input;
    for (let i = 0; box && i < 4; i++, box = box.parentElement) {
        const text = (box.textContent || '').toLowerCase();
        if (/\d+\s*px|\d+\s*mb|\bsquare\b/.test(text)) return text;
    }
    return '';
}
async function fileProblems(input, files) {
    const accept = (input.getAttribute('accept') || '').split(',').map(s => s.trim().toLowerCase()).filter(Boolean);
    const hint = hintFor(input);
    const dims = hint.match(/larger than\s*(\d+)\s*px\s*[*x×]\s*(\d+)\s*px.*?smaller than\s*(\d+)\s*px\s*[*x×]\s*(\d+)\s*px/);
    const square = /\bsquare\b/.test(hint);
    const mb = (input.dataset.fvMaxMb && Number(input.dataset.fvMaxMb)) || ((hint.match(/(\d+(?:\.\d+)?)\s*mb/) || [])[1] ? Number(hint.match(/(\d+(?:\.\d+)?)\s*mb/)[1]) : null);
    const bad = [];
    for (const file of files) {
        const name = file.name;
        const ext = (name.split('.').pop() || '').toLowerCase();
        if (accept.length && !accept.some(a => a === '.' + ext || a === file.type || (a.endsWith('/*') && file.type.startsWith(a.slice(0, -1))))) {
            bad.push(t('fv_file_type', ':file is not an allowed file type.', { file: name }));
            continue;
        }
        if (mb && file.size > mb * 1024 * 1024) {
            bad.push(t('fv_file_size', ':file is larger than :mb MB.', { file: name, mb }));
            continue;
        }
        if (IMAGE_EXT.test(name) || /^image\/(png|jpe?g|gif|webp|bmp|avif)$/.test(file.type)) {
            const head = await file.slice(0, 12).arrayBuffer();
            if (!magicIsImage(head)) { bad.push(t('fv_file_not_image', ':file is not a real image.', { file: name })); continue; }
            if (dims || square) {
                const s = await imageSize(file);
                if (s) {
                    if (square && s.w !== s.h) { bad.push(t('fv_file_square', ':file must be square (it is :w×:h).', { file: name, w: s.w, h: s.h })); continue; }
                    if (dims && (s.w < +dims[1] || s.h < +dims[2] || s.w > +dims[3] || s.h > +dims[4])) {
                        bad.push(t('fv_file_dims', ':file must be between :a×:b and :c×:d pixels (it is :w×:h).', { file: name, a: dims[1], b: dims[2], c: dims[3], d: dims[4], w: s.w, h: s.h }));
                        continue;
                    }
                }
            }
        }
    }
    return bad;
}
// Side limits ("350-550") of an upload box that asks for a square image, else ''. Taken from data-crop-square, or
// from the box's own hint text ("square image larger than 350px*350px & smaller than 550px*550px").
function cropRule(input) {
    const set = input.closest('[data-crop-square]');
    if (set) return set.dataset.cropSquare;
    const hint = hintFor(input);
    if (!/\bsquare\b/.test(hint)) return '';
    const min = (hint.match(/larger than\s*(\d+)\s*px/) || [])[1] || 1;
    const max = (hint.match(/smaller than\s*(\d+)\s*px/) || [])[1] || 4096;
    return min + '-' + max;
}
async function checkFiles(input, files, done) {
    let list = [...files];
    const rule = cropRule(input);
    if (rule) {
        const { cropFiles } = await import('./imageCrop.js');
        // Inside a dialog the popup opens in that dialog, so its focus trap lets the crop tool be used.
        list = await cropFiles(list, rule, input.closest('.modal') || document.body);
    }
    const problems = await fileProblems(input, list);
    const zone = input.closest('.file-drop-zone') || input;
    // A hidden picker opened by an icon button (e.g. the chat attach buttons) has no field to correct: its message
    // goes away by itself, and as soon as another file is picked from any of the neighbouring pickers.
    const loose = zone === input && input.offsetParent === null;
    if (loose && input.parentElement) {
        input.parentElement.querySelectorAll(':scope > .fv-error').forEach(n => n.remove());
        clearTimeout(input.parentElement.__fvTimer);
    }
    if (problems.length) { showError(zone, problems.join(' ')); zone.__fvBad = true; zone.__fvFileError = problems.join(' '); }
    else { clearError(zone); zone.__fvBad = false; zone.__fvFileError = null; }
    if (loose && problems.length && input.parentElement) {
        input.parentElement.__fvTimer = setTimeout(() => { clearError(input); input.__fvBad = false; }, LOOSE_ERROR_MS);
    }
    const okFiles = [];
    for (const f of list) { if (!(await fileProblems(input, [f])).length) okFiles.push(f); }
    done(okFiles);
}

// ----- wiring ---------------------------------------------------------------------------------------------------

function scopeOf(el) {
    return el.closest('.modal-content, [role=dialog], form, .card-body, .card, section, main') || document.body;
}

function isSubmitTrigger(btn) {
    if (!btn || btn.disabled || btn.closest('[data-fv-skip], .swal2-container, .dropdown-menu, tbody, .nav, .pagination, .app-select')) return false;
    if (btn.dataset.fvSubmit !== undefined) return true;
    const text = (btn.textContent || btn.value || '').replace(/\s+/g, ' ').trim().toLowerCase();
    return SUBMIT_WORDS.test(text);
}

function onLoginPage() {
    return /login|forgot|reset-password|install/i.test(location.pathname);
}

import axios from 'axios';

/**
 * Server refusals (validation guard, database errors) arrive as HTTP 200 + {status: 0, message} with the header
 * X-Form-Refused. Some forms only look at the HTTP status, so they would report "saved": turn the answer into a failed
 * request that carries the message everywhere a form reads it (response.data.message, request.statusText, message),
 * and show it once ourselves for forms whose error branch shows nothing.
 */
function installRefusalInterceptor() {
    axios.interceptors.response.use(response => {
        const refused = response && response.headers && (response.headers['x-form-refused'] || (response.headers.get && response.headers.get('x-form-refused')));
        if (!refused) return response;
        const message = (response.data && response.data.message) || t('something_went_wrong', 'Something went wrong!');
        if (window.Swal) {
            window.Swal.fire({ icon: 'error', title: t('error', 'Error!'), text: message });
        }
        const error = new Error(message);
        error.response = response;
        error.request = { statusText: message, status: response.status };
        error.fvShown = true;
        // Remember what we just showed: globals.showError (app.js) skips a duplicate / generic "Something went wrong"
        // that a form's .catch shows right after, which would otherwise replace this real message in the same dialog.
        window.__fvLastShown = { at: Date.now(), message };
        return Promise.reject(error);
    });
}

export function installFormValidation() {
    installRefusalInterceptor();
    // Our messages replace the browser's own bubbles.
    const prep = () => {
        if (onLoginPage()) return;
        document.querySelectorAll('form:not([novalidate])').forEach(f => { f.noValidate = true; });
        // Create / edit forms: never fill the admin's own saved login into someone else's account fields. Chrome ignores
        // autocomplete=off for saved logins, so the account fields stay read-only until they are focused (Chrome does not
        // autofill read-only fields) and anything Chrome already filled is cleared.
        const guard = i => {
            if (i.dataset.fvGuard) return;
            i.dataset.fvGuard = '1';
            i.autocomplete = i.type === 'password' ? 'new-password' : 'off';
            i.readOnly = true;
            // Once the user has been in the field it is theirs: it is never cleared below (a typed password used to be
            // wiped when focus moved on, e.g. to the role drop-down, so the form could not be saved).
            const open = () => { i.readOnly = false; i.dataset.fvTouched = '1'; };
            i.addEventListener('focus', open, { once: true });
            i.addEventListener('pointerdown', open, { once: true });
            i.addEventListener('input', e => { if (e.isTrusted) i.dataset.fvTouched = '1'; });
        };
        const accountFields = [...document.querySelectorAll('form input[type=password], .modal input[type=password]')];
        accountFields.forEach(pw => {
            guard(pw);
            const box = pw.closest('form, .modal-content, .card') || document;
            box.querySelectorAll('input[type=email], input[autocomplete=username], input[autocomplete=email]').forEach(guard);
            [...box.querySelectorAll('input')].filter(i => /e-?mail/i.test((i.placeholder || '') + ' ' + (i.name || '') + ' ' + (i.id || ''))).forEach(guard);
            // Chrome takes the text / phone field just before the password as the "username" and puts the saved login
            // there (a Mobile field got an e-mail address): guard the fields that come before the password too.
            [...box.querySelectorAll('input[type=text], input[type=tel], input:not([type])')]
                .filter(i => i.compareDocumentPosition(pw) & Node.DOCUMENT_POSITION_FOLLOWING)
                .forEach(guard);
        });
        const clearAutofill = () => document.querySelectorAll('input[data-fv-guard]:not([data-fv-touched])').forEach(i => {
            let filled = false;
            try { filled = i.matches(':-webkit-autofill') || i.matches(':autofill'); } catch (e) { filled = false; }
            if (filled && document.activeElement !== i) { i.value = ''; i.dispatchEvent(new Event('input', { bubbles: true })); }
        });
        clearAutofill();
        [300, 900, 2000].forEach(ms => setTimeout(clearAutofill, ms));
    };
    let timer = null;
    const start = () => { prep(); new MutationObserver(() => { clearTimeout(timer); timer = setTimeout(prep, 200); }).observe(document.body, { childList: true, subtree: true }); };
    if (document.body) start(); else document.addEventListener('DOMContentLoaded', start);

    // Save / Submit buttons that are not form submits.
    document.addEventListener('click', e => {
        if (onLoginPage()) return;
        const btn = e.target instanceof Element ? e.target.closest('button, input[type=submit], a.btn') : null;
        if (!btn || !isSubmitTrigger(btn) || (btn.type === 'submit' && btn.form)) return;
        if (!validateScope(scopeOf(btn))) {
            e.preventDefault();
            e.stopImmediatePropagation();
        }
    }, true);

    // Form submits (Enter key or a submit button).
    document.addEventListener('submit', e => {
        if (onLoginPage() || !(e.target instanceof HTMLFormElement) || e.target.closest('[data-fv-skip]')) return;
        if (!validateScope(e.target)) {
            e.preventDefault();
            e.stopImmediatePropagation();
        }
    }, true);

    // Fix-as-you-type: a field that showed an error is re-checked on every change.
    const recheck = e => {
        const el = e.target instanceof Element ? e.target : null;
        if (!el) return;
        const ctrl = el.closest('.app-select, .app-date, .file-drop-zone') || el;
        const bad = ctrl.__fvBad || el.classList.contains('is-invalid');
        if (!bad) return;
        const scope = scopeOf(ctrl);
        const f = collect(scope).find(x => x.ctrl === ctrl);
        if (!f) { clearError(ctrl); return; }
        const err = fieldError(f, collect(scope));
        if (err) showError(ctrl, err); else { clearError(ctrl); ctrl.__fvBad = false; }
    };
    document.addEventListener('input', recheck, true);
    document.addEventListener('change', recheck, true);
    document.addEventListener('click', e => { const z = e.target instanceof Element && e.target.closest('.app-select, .app-date'); if (z && z.__fvBad) setTimeout(() => recheck({ target: z }), 300); }, true);

    // Files: checked when picked; bad files are dropped before the page sees them.
    document.addEventListener('change', e => {
        const input = e.target;
        if (!(input instanceof HTMLInputElement) || input.type !== 'file' || !input.files || !input.files.length || input.__fvChecked || input.closest('[data-fv-skip]')) return;
        e.stopImmediatePropagation();
        checkFiles(input, input.files, ok => {
            const dt = new DataTransfer();
            ok.forEach(f => dt.items.add(f));
            input.files = dt.files;
            if (!ok.length) { input.value = ''; return; }
            input.__fvChecked = true;
            input.dispatchEvent(new Event('change', { bubbles: true }));
            input.__fvChecked = false;
        });
    }, true);
    document.addEventListener('drop', e => {
        const zone = e.target instanceof Element ? e.target.closest('.file-drop-zone') : null;
        const input = zone && zone.querySelector('input[type=file]');
        if (!input || !e.dataTransfer || !e.dataTransfer.files.length || zone.closest('[data-fv-skip]')) return;
        e.preventDefault();
        e.stopImmediatePropagation();
        checkFiles(input, e.dataTransfer.files, ok => {
            if (!ok.length) return;
            const dt = new DataTransfer();
            ok.forEach(f => dt.items.add(f));
            input.files = dt.files;
            input.__fvChecked = true;
            input.dispatchEvent(new Event('change', { bubbles: true }));
            input.__fvChecked = false;
        });
    }, true);

    window.validateForm = el => validateScope(el instanceof Element ? el : document.body);
}
