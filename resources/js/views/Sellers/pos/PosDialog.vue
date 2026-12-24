<template>
    <!-- Lightweight POS dialog (register, cash in/out, returns…). Esc or the backdrop closes it unless `locked`.
         Focus stays inside while it is open and goes back to where it was when it closes. -->
    <div class="pd-backdrop" @mousedown.self="!locked && $emit('close')">
        <div ref="box" class="pd" role="dialog" aria-modal="true" :aria-label="title" :style="{ width: width }" tabindex="-1">
            <div class="pd-head">
                <h3><i v-if="icon" :class="icon" aria-hidden="true"></i>{{ title }}</h3>
                <button v-if="!locked" type="button" class="pd-x" @click="$emit('close')" :aria-label="__('close', 'Close')">
                    <i class="bi bi-x" aria-hidden="true"></i>
                </button>
            </div>
            <div class="pd-body"><slot></slot></div>
            <div v-if="$slots.footer" class="pd-foot"><slot name="footer"></slot></div>
        </div>
    </div>
</template>

<script>
const FOCUSABLE = 'a[href], button:not([disabled]), input:not([disabled]):not([type=hidden]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';

export default {
    name: 'PosDialog',
    props: {
        title: { type: String, default: '' },
        icon: { type: String, default: '' },
        width: { type: String, default: '520px' },
        locked: { type: Boolean, default: false },
        // Element to focus first (selector inside the dialog); default: first field, else the primary button.
        autofocus: { type: String, default: '' },
        // Where the focus goes when it closes if nothing usable had the focus when it opened (e.g. add-ons opened in
        // place of product details): selectors tried in order, the first one found on the page wins.
        returnFocus: { type: [String, Array], default: '' },
    },
    emits: ['close'],
    mounted() {
        this.openerEl = document.activeElement;
        window.addEventListener('keydown', this.onKey, true);
        this.$nextTick(() => {
            const box = this.$refs.box;
            if (!box) return;
            const first = (this.autofocus && box.querySelector(this.autofocus))
                || box.querySelector('.pd-body input:not([type=hidden]):not([disabled]), .pd-body select, .pd-body textarea, button.pd-primary:not([disabled])');
            (first || box).focus();
        });
    },
    beforeUnmount() {
        window.removeEventListener('keydown', this.onKey, true);
        const opener = this.openerEl;
        const usable = el => !!(el && el !== document.body && el.focus && document.contains(el));
        // Back to the button that opened it (unless another dialog took the focus meanwhile).
        if (!document.activeElement || this.$el.contains(document.activeElement) || document.activeElement === document.body) {
            setTimeout(() => {
                const back = usable(opener) ? opener : this.fallbackFocus();
                if (!back) return;
                // Not when another dialog opened in its place (e.g. product details -> add-ons): focus stays there.
                const open = document.querySelectorAll('.pd-backdrop');
                if (open.length && !open[open.length - 1].contains(back)) return;
                try { back.focus({ preventScroll: true }); } catch (e) { /* gone */ }
            }, 0);
        }
    },
    methods: {
        /** The first `returnFocus` selector found on the page (used when the opener cannot take the focus back). */
        fallbackFocus() {
            const list = Array.isArray(this.returnFocus) ? this.returnFocus : [this.returnFocus];
            for (const selector of list) {
                const el = selector ? document.querySelector(selector) : null;
                if (el && el.focus) return el;
            }
            return null;
        },
        /** Only the dialog on top answers keys (one can open over another). */
        isTop() {
            const all = document.querySelectorAll('.pd-backdrop');
            return all.length > 0 && all[all.length - 1] === this.$el;
        },
        onKey(e) {
            // A SweetAlert pop-up (confirm / error) over the dialog owns the keyboard: Esc closes the pop-up, not this.
            if (!this.isTop() || document.body.classList.contains('swal2-shown')) return;
            if (e.key === 'Escape' && !this.locked) {
                e.preventDefault();
                e.stopImmediatePropagation();
                this.$emit('close');
                return;
            }
            if (e.key === 'Tab') {
                // Keep the focus inside the dialog.
                const box = this.$refs.box;
                const list = Array.from(box.querySelectorAll(FOCUSABLE)).filter(el => el.offsetParent !== null || el === document.activeElement);
                if (!list.length) { e.preventDefault(); box.focus(); return; }
                const first = list[0];
                const last = list[list.length - 1];
                const active = document.activeElement;
                if (!box.contains(active)) { e.preventDefault(); first.focus(); }
                else if (e.shiftKey && (active === first || active === box)) { e.preventDefault(); last.focus(); }
                else if (!e.shiftKey && active === last) { e.preventDefault(); first.focus(); }
            }
        },
    },
};
</script>

<style>
.pd-backdrop {
    position: fixed; inset: 0; z-index: 1065; display: flex; align-items: center; justify-content: center; padding: 16px;
    background: rgba(15, 23, 42, .5);
}
.pd {
    max-width: 100%; max-height: calc(100vh - 32px); display: flex; flex-direction: column;
    background: var(--ui-surface); color: var(--ui-text); border: 1px solid var(--ui-border); border-radius: 16px;
    box-shadow: 0 24px 60px rgba(0, 0, 0, .35);
}
.pd-head { display: flex; align-items: center; justify-content: space-between; gap: 10px; padding: 14px 18px; border-bottom: 1px solid var(--ui-border); }
.pd .pd-head h3 { margin: 0; font-size: 17px !important; line-height: 1.3; font-weight: 700; color: var(--ui-heading); display: flex; align-items: center; gap: 10px; }
.pd .pd-head h3 i { font-size: 18px; color: var(--theme-primary-500); }
.pd .bi::before { vertical-align: 0; }
.pd-btn, .pd-x { display: inline-flex; align-items: center; justify-content: center; }
.pd-head h3 i, .pd-btn i, .pd-x i { line-height: 1; }
.pd-x { width: 32px; height: 32px; padding: 0; border: 0; border-radius: 8px; background: transparent; color: var(--ui-text-muted); font-size: 22px; }
.pd-x:hover { background: var(--ui-surface-muted); color: var(--ui-text); }
.pd-body { padding: 14px 18px; overflow: auto; }
.pd-foot { display: flex; flex-wrap: wrap; justify-content: flex-end; gap: 8px; padding: 12px 18px; border-top: 1px solid var(--ui-border); }
.pd-btn {
    min-height: 40px; padding: 0 18px; border-radius: 10px; font-weight: 600; font-size: 14px;
    border: 1px solid var(--ui-border-strong); background: var(--ui-surface); color: var(--ui-text);
}
.pd-btn:hover:not(:disabled) { border-color: var(--theme-primary-500); color: var(--theme-primary-600); }
.pd-btn:disabled { opacity: .5; cursor: not-allowed; }
.pd-btn.pd-primary { background: var(--theme-primary-500); border-color: var(--theme-primary-500); color: #fff; }
.pd-btn.pd-primary:hover:not(:disabled) { background: var(--theme-primary-600); color: #fff; }
.pd:focus { outline: none; }
.pd-btn:focus-visible, .pd-x:focus-visible { outline: 2px solid var(--theme-primary-500); outline-offset: 2px; }
/* Small screens: the footer buttons share the dialog width equally and wrap their text instead of running out of it */
@media (max-width: 575.98px) {
    .pd-backdrop { padding: 10px; }
    .pd-head, .pd-body { padding-inline: 14px; }
    .pd-foot { flex-wrap: nowrap; padding: 10px 14px; }
    .pd-foot .pd-btn { flex: 1 1 0; min-width: 0; padding: 6px 8px; font-size: 13px; line-height: 1.2; text-align: center; }
}
.pd-label { display: flex; align-items: center; gap: 4px; font-size: 13px; font-weight: 600; color: var(--ui-heading); margin-bottom: 6px; }
.pd-label .req { color: var(--theme-error-500); }
.pd-field { margin-bottom: 14px; }
.pd .form-control, .pd .form-select { border-color: var(--ui-border-strong); background-color: var(--ui-surface); color: var(--ui-text); }
.pd .input-group-text { border-color: var(--ui-border-strong); background: var(--ui-surface-muted); color: var(--ui-text-muted); }
.pd-hint { font-size: 12px; color: var(--ui-text-muted); }
.pd-error { margin-top: 4px; font-size: 12px; color: var(--theme-error-500); }
.pd .form-control.is-invalid { border-color: var(--theme-error-500) !important; }
.pd-summary { display: grid; grid-template-columns: 1fr auto; gap: 6px 16px; padding: 12px 14px; border: 1px solid var(--ui-border); border-radius: 12px; background: var(--ui-surface-muted); font-size: 13px; }
.pd-summary span:nth-child(even) { text-align: end; font-weight: 600; color: var(--ui-heading); }
.pd-summary .pd-strong { font-weight: 700; color: var(--ui-heading); font-size: 15px; }
.pd-pos { color: var(--theme-success-500) !important; }
.pd-neg { color: var(--theme-error-500) !important; }
.pd-seg { display: grid; grid-template-columns: repeat(3, 1fr); gap: 6px; }
.pd-seg button {
    height: 38px; border-radius: 10px; border: 1px solid var(--ui-border-strong); background: var(--ui-surface); color: var(--ui-text); font-weight: 600; font-size: 13px;
}
.pd-seg button.active { border-color: var(--theme-primary-500); background: var(--ui-primary-soft); color: var(--theme-primary-600); }
</style>
