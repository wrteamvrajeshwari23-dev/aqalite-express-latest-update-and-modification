/**
 * Keeps an unfinished registration form in localStorage for 5 minutes.
 *
 * Every edit saves the form (debounced) with a timestamp; reopening the page within 5 minutes of
 * the last edit restores it, anything older is deleted. A timer also deletes it when the 5 minutes
 * run out while the page stays open, and a successful registration deletes it straight away.
 *
 * The component provides:
 *   draftKey               - localStorage key, e.g. 'emarket.register.seller'
 *   draftValues()          - plain object of the fields to keep (never passwords or files)
 *   applyDraft(values)     - puts saved values back into the form
 * and calls startDraftCache() once its form is ready, clearDraft() after a successful submit.
 */
const DRAFT_TTL_MS = 5 * 60 * 1000;

export default {
    data() {
        return {
            draftRestored: false,
            draftSaveTimer: null,
            draftExpiryTimer: null,
            draftUnwatch: null,
        };
    },
    methods: {
        readDraft() {
            try {
                const raw = window.localStorage.getItem(this.draftKey);
                if (!raw) return null;
                const draft = JSON.parse(raw);
                if (!draft || !draft.savedAt || Date.now() - draft.savedAt > DRAFT_TTL_MS) {
                    window.localStorage.removeItem(this.draftKey);
                    return null;
                }
                return draft;
            } catch (e) {
                return null;
            }
        },
        // Restore a recent draft, then save on every edit.
        startDraftCache() {
            const draft = this.readDraft();
            if (draft && draft.values) {
                try {
                    this.applyDraft(draft.values);
                    this.draftRestored = true;
                    this.scheduleDraftExpiry(draft.savedAt);
                } catch (e) {
                    this.clearDraft();
                }
            }
            if (!this.draftUnwatch) {
                this.draftUnwatch = this.$watch(() => JSON.stringify(this.draftValues()), () => this.queueDraftSave());
            }
        },
        queueDraftSave() {
            clearTimeout(this.draftSaveTimer);
            this.draftSaveTimer = setTimeout(() => this.saveDraft(), 400);
        },
        saveDraft() {
            const values = this.draftValues();
            const hasContent = Object.values(values).some(v =>
                v !== null && v !== undefined && v !== '' && !(Array.isArray(v) && !v.length)
                && !(typeof v === 'object' && !Array.isArray(v) && !Object.keys(v).length));
            try {
                if (!hasContent) {
                    window.localStorage.removeItem(this.draftKey);
                    return;
                }
                const savedAt = Date.now();
                window.localStorage.setItem(this.draftKey, JSON.stringify({ savedAt, values }));
                this.scheduleDraftExpiry(savedAt);
            } catch (e) {
                // Storage full or blocked: the form still works, it just is not kept.
            }
        },
        // Delete the draft when its 5 minutes run out, even if the page stays open.
        scheduleDraftExpiry(savedAt) {
            clearTimeout(this.draftExpiryTimer);
            const left = Math.max(0, savedAt + DRAFT_TTL_MS - Date.now());
            this.draftExpiryTimer = setTimeout(() => {
                try { window.localStorage.removeItem(this.draftKey); } catch (e) { /* ignore */ }
                this.draftRestored = false;
            }, left);
        },
        clearDraft() {
            clearTimeout(this.draftSaveTimer);
            clearTimeout(this.draftExpiryTimer);
            try { window.localStorage.removeItem(this.draftKey); } catch (e) { /* ignore */ }
            this.draftRestored = false;
        },
    },
    beforeUnmount() {
        clearTimeout(this.draftSaveTimer);
        clearTimeout(this.draftExpiryTimer);
        if (this.draftUnwatch) this.draftUnwatch();
    },
};
