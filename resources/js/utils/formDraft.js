/**
 * Draft autosave for long panel forms (Store settings, Category, Popup offer, Blog, Promo code ...).
 *
 * While the form is being edited its values are saved to localStorage (debounced 1 s), per panel + login + form +
 * record. When the form opens again and a draft newer than the record exists, <form-draft-banner> offers
 * "Restore / Discard". A successful save clears the draft. Passwords, secrets, tokens and files are never stored.
 * (The registration pages keep their own short-lived cache, mixins/RegisterDraftCache.js.)
 *
 * Use in a form component:
 *
 *   import FormDraft from '../../utils/formDraft.js';
 *   import FormDraftBanner from '../../components/FormDraftBanner.vue';
 *   mixins: [FormDraft], components: { FormDraftBanner },
 *   methods: {
 *       formDraftKey()      { return 'promo_code:' + (this.id || 'new'); }   // required
 *       formDraftValues()   { return { promo_code: this.promo_code, ... }; } // required: plain data only
 *       applyFormDraft(v)   { Object.assign(this, v); }                      // required
 *       formDraftRecordTime() { return this.record && this.record.updated_at; } // optional: drafts older than this are dropped
 *   }
 *   - after the form's data is loaded:  this.startFormDraft();
 *   - after a successful save:          this.clearFormDraft();
 *   - template:  <form-draft-banner :draft="formDraft" @restore="restoreFormDraft" @discard="discardFormDraft" />
 */
import Auth from '../Auth.js';
import { currentPanel } from '../PanelStorage';

const PREFIX = 'formdraft:';
const MAX_AGE_MS = 14 * 24 * 60 * 60 * 1000; // drafts older than 14 days are dropped
const SAVE_DELAY_MS = 1000;
// Changes in the first moment after opening come from the form itself (editors normalising HTML, pickers filling in
// defaults), not from the person: they move the baseline instead of making a draft.
const SETTLE_MS = 800;
const SECRET_KEY = /(pass(word)?|secret|token|api_?key|private_?key|auth_?key|(^|_)key$|salt|otp|cvv|purchase_code|licen[cs]e)/i;

/** Full storage key: panel + login + form key. */
export function draftStorageKey(formKey) {
    const user = (Auth && Auth.user) || {};
    return PREFIX + currentPanel() + ':' + (user.id || 0) + ':' + formKey;
}

/** Copy of `value` without files, blobs, functions or secret-looking keys (deep). */
export function sanitizeDraft(value, depth = 0) {
    if (depth > 8 || value === undefined || typeof value === 'function') return undefined;
    if (typeof File !== 'undefined' && value instanceof File) return undefined;
    if (typeof Blob !== 'undefined' && value instanceof Blob) return undefined;
    if (value === null || typeof value !== 'object') {
        // blob: URLs point at a picked file that is gone after a reload
        return typeof value === 'string' && value.startsWith('blob:') ? undefined : value;
    }
    if (value instanceof Date) return value.toISOString();
    if (Array.isArray(value)) {
        return value.map(v => sanitizeDraft(v, depth + 1)).filter(v => v !== undefined);
    }
    const out = {};
    Object.keys(value).forEach((k) => {
        if (SECRET_KEY.test(k)) return;
        const v = sanitizeDraft(value[k], depth + 1);
        if (v !== undefined) out[k] = v;
    });
    return out;
}

export function readDraft(formKey) {
    try {
        const key = draftStorageKey(formKey);
        const raw = window.localStorage.getItem(key);
        if (!raw) return null;
        const draft = JSON.parse(raw);
        if (!draft || !draft.savedAt || !draft.values || Date.now() - draft.savedAt > MAX_AGE_MS) {
            window.localStorage.removeItem(key);
            return null;
        }
        return draft;
    } catch (e) {
        return null;
    }
}

export function writeDraft(formKey, values) {
    try {
        const savedAt = Date.now();
        window.localStorage.setItem(draftStorageKey(formKey), JSON.stringify({ savedAt, values }));
        return savedAt;
    } catch (e) {
        return null; // storage full or blocked: the form still works, it is just not kept
    }
}

export function removeDraft(formKey) {
    try { window.localStorage.removeItem(draftStorageKey(formKey)); } catch (e) { /* ignore */ }
}

/** Drop this login's expired drafts (once per page load). */
let pruned = false;
function pruneOldDrafts() {
    if (pruned) return;
    pruned = true;
    try {
        const ls = window.localStorage;
        for (let i = ls.length - 1; i >= 0; i--) {
            const k = ls.key(i);
            if (!k || !k.startsWith(PREFIX)) continue;
            try {
                const d = JSON.parse(ls.getItem(k));
                if (!d || !d.savedAt || Date.now() - d.savedAt > MAX_AGE_MS) ls.removeItem(k);
            } catch (e) { ls.removeItem(k); }
        }
    } catch (e) { /* ignore */ }
}

function toMs(t) {
    if (!t) return 0;
    if (typeof t === 'number') return t;
    const ms = Date.parse(String(t).replace(' ', 'T'));
    return isNaN(ms) ? 0 : ms;
}

export default {
    data() {
        return {
            formDraft: null,          // { savedAt } while a draft waits for Restore / Discard (shown by the banner)
            formDraftActive: false,   // autosave running
            formDraftBaseline: null,  // JSON of the values when the form was opened (unchanged = no draft)
            formDraftKeyUsed: null,
            formDraftStartedAt: 0,
            formDraftTimer: null,
            formDraftUnwatch: null,
        };
    },
    methods: {
        _fdSnapshot() {
            try { return JSON.stringify(sanitizeDraft(this.formDraftValues())); } catch (e) { return null; }
        },
        /** Call once the form's data is loaded (again after loading another record). */
        startFormDraft() {
            if (typeof this.formDraftKey !== 'function' || typeof this.formDraftValues !== 'function') return;
            pruneOldDrafts();
            this.stopFormDraft();
            this.formDraftKeyUsed = this.formDraftKey();
            this.formDraftBaseline = this._fdSnapshot();
            this.formDraftStartedAt = Date.now();
            const draft = readDraft(this.formDraftKeyUsed);
            const recordTime = typeof this.formDraftRecordTime === 'function' ? toMs(this.formDraftRecordTime()) : 0;
            if (draft && recordTime && draft.savedAt <= recordTime) {
                removeDraft(this.formDraftKeyUsed); // the record was saved after this draft: it is stale
            } else if (draft && JSON.stringify(draft.values) !== this.formDraftBaseline) {
                // Wait for Restore / Discard; autosave starts after the choice so the old draft is not overwritten.
                this.formDraft = { savedAt: draft.savedAt };
                return;
            }
            this._fdWatch();
        },
        _fdWatch() {
            this.formDraftActive = true;
            if (!this.formDraftUnwatch) {
                this.formDraftUnwatch = this.$watch(() => this._fdSnapshot(), (json) => {
                    if (!this.formDraft && Date.now() - (this.formDraftStartedAt || 0) < SETTLE_MS) {
                        this.formDraftBaseline = json;
                        return;
                    }
                    this._fdQueue();
                });
            }
        },
        _fdQueue() {
            clearTimeout(this.formDraftTimer);
            this.formDraftTimer = setTimeout(() => this._fdSave(), SAVE_DELAY_MS);
        },
        _fdSave() {
            if (!this.formDraftActive || !this.formDraftKeyUsed) return;
            const json = this._fdSnapshot();
            if (json === null) return;
            if (json === this.formDraftBaseline) {
                removeDraft(this.formDraftKeyUsed); // back to what was loaded: nothing to keep
                return;
            }
            writeDraft(this.formDraftKeyUsed, JSON.parse(json));
        },
        restoreFormDraft() {
            const draft = this.formDraftKeyUsed ? readDraft(this.formDraftKeyUsed) : null;
            this.formDraft = null;
            this.formDraftStartedAt = 0; // the restored values are the person's: never taken as the baseline
            if (draft && typeof this.applyFormDraft === 'function') {
                try {
                    this.applyFormDraft(draft.values);
                } catch (e) {
                    removeDraft(this.formDraftKeyUsed);
                }
            }
            this._fdWatch();
        },
        discardFormDraft() {
            if (this.formDraftKeyUsed) removeDraft(this.formDraftKeyUsed);
            this.formDraft = null;
            this._fdWatch();
        },
        /** After a successful save. */
        clearFormDraft() {
            clearTimeout(this.formDraftTimer);
            const key = this.formDraftKeyUsed || (typeof this.formDraftKey === 'function' ? this.formDraftKey() : null);
            if (key) removeDraft(key);
            this.formDraft = null;
            this.formDraftBaseline = this._fdSnapshot();
        },
        stopFormDraft() {
            clearTimeout(this.formDraftTimer);
            if (this.formDraftUnwatch) { this.formDraftUnwatch(); this.formDraftUnwatch = null; }
            this.formDraftActive = false;
            this.formDraft = null;
        },
    },
    beforeUnmount() {
        // Leaving with a change still waiting for its 1 s delay: keep it.
        if (this.formDraftTimer && this.formDraftActive) {
            clearTimeout(this.formDraftTimer);
            this._fdSave();
        }
        this.stopFormDraft();
    },
};
