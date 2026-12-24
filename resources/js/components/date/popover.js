/**
 * Shared pop-up behaviour for the date pickers. The panel is teleported to <body> with position: fixed,
 * so cards, tables and modals can never clip it. It opens below the field and flips above only when
 * there is not enough room below; it follows the field on scroll / resize and closes on outside click or Esc.
 * Needs refs: `trigger` (the field) and `panel` (the pop-up).
 */
export default {
    data() {
        return { open: false, pos: { top: 0, left: 0, minWidth: 0, placement: 'bottom' } };
    },
    computed: {
        panelStyle() {
            return { top: this.pos.top + 'px', left: this.pos.left + 'px', minWidth: this.pos.minWidth + 'px' };
        },
    },
    methods: {
        openPanel() {
            if (this.disabled || this.open) return;
            this.open = true;
            this.$nextTick(() => {
                this.place();
                window.addEventListener('scroll', this.place, true);
                window.addEventListener('resize', this.place);
                document.addEventListener('mousedown', this.onOutside, true);
                window.addEventListener('keydown', this.onKey, true);
                if (this.onOpened) this.onOpened();
            });
        },
        closePanel() {
            if (!this.open) return;
            this.open = false;
            window.removeEventListener('scroll', this.place, true);
            window.removeEventListener('resize', this.place);
            document.removeEventListener('mousedown', this.onOutside, true);
            window.removeEventListener('keydown', this.onKey, true);
            if (this.onClosed) this.onClosed();
        },
        togglePanel() {
            this.open ? this.closePanel() : this.openPanel();
        },
        place() {
            const t = this.$refs.trigger, p = this.$refs.panel;
            if (!t || !p) return;
            const r = t.getBoundingClientRect();
            const ph = p.offsetHeight, pw = p.offsetWidth, gap = 6, vw = window.innerWidth, vh = window.innerHeight;
            const below = vh - r.bottom, above = r.top;
            const placement = below >= ph + gap || below >= above ? 'bottom' : 'top';
            let top = placement === 'bottom' ? r.bottom + gap : r.top - ph - gap;
            top = Math.max(8, Math.min(top, vh - ph - 8));
            // Align to the field's start edge: left in LTR, right in RTL (Arabic); flip when it would overflow.
            const rtl = getComputedStyle(t).direction === 'rtl';
            let left = rtl ? r.right - pw : r.left;
            if (rtl && left < 8) left = Math.min(r.left, vw - pw - 8);
            if (!rtl && left + pw > vw - 8) left = Math.max(8, r.right - pw);
            left = Math.max(8, left);
            this.pos = { top, left, minWidth: Math.min(r.width, vw - 16), placement };
        },
        onOutside(e) {
            const t = this.$refs.trigger, p = this.$refs.panel;
            if ((t && t.contains(e.target)) || (p && p.contains(e.target))) return;
            this.closePanel();
        },
        onKey(e) {
            // Capture phase + stopPropagation: Esc closes only the calendar, not the modal it sits in.
            if (e.key === 'Escape') { e.stopPropagation(); e.preventDefault(); this.closePanel(); if (this.$refs.trigger) this.$refs.trigger.focus(); }
        },
    },
    beforeUnmount() {
        this.closePanel();
    },
};
