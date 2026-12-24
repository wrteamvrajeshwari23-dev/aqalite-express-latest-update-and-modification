<template>
    <!-- POS calculator (F6). Keys work too: digits, + - * /, Enter =, Backspace, Esc closes. -->
    <div ref="box" class="pc" role="dialog" aria-modal="true" tabindex="-1" :aria-label="__('calculator', 'Calculator')" @keydown.stop>
        <div class="pc-head">
            <span><i class="bi bi-calculator" aria-hidden="true"></i>{{ __('calculator', 'Calculator') }}</span>
            <button type="button" class="pc-close" @click="$emit('close')" :aria-label="__('close', 'Close')"><i class="bi bi-x" aria-hidden="true"></i></button>
        </div>
        <div class="pc-screen" aria-live="polite">
            <small>{{ expression || ' ' }}</small>
            <strong>{{ display }}</strong>
        </div>
        <button type="button" class="pc-total" @click="useTotal">{{ __('cart_total', 'Cart total') }}: {{ $currency }}{{ $money(total) }}</button>
        <div class="pc-keys">
            <button v-for="k in keys" :key="k.label" type="button" :class="k.cls" @click="press(k.key)" :aria-label="k.aria || k.label">{{ k.label }}</button>
        </div>
        <button type="button" class="pc-use" @click="$emit('use', result)" :disabled="!(result > 0)">
            {{ __('pos_use_as_received', 'Use as amount received') }}
        </button>
    </div>
</template>

<script>
export default {
    name: 'PosCalculator',
    props: { total: { type: Number, default: 0 } },
    emits: ['close', 'use'],
    data() {
        return { current: '0', stored: null, op: null, fresh: false, expression: '' };
    },
    computed: {
        keys() {
            return [
                { label: 'C', key: 'C', cls: 'pc-fn' }, { label: '⌫', key: 'Backspace', cls: 'pc-fn', aria: 'Backspace' },
                { label: '%', key: '%', cls: 'pc-fn' }, { label: '÷', key: '/', cls: 'pc-op' },
                { label: '7', key: '7' }, { label: '8', key: '8' }, { label: '9', key: '9' }, { label: '×', key: '*', cls: 'pc-op' },
                { label: '4', key: '4' }, { label: '5', key: '5' }, { label: '6', key: '6' }, { label: '−', key: '-', cls: 'pc-op' },
                { label: '1', key: '1' }, { label: '2', key: '2' }, { label: '3', key: '3' }, { label: '+', key: '+', cls: 'pc-op' },
                { label: '±', key: 'neg', cls: 'pc-fn' }, { label: '0', key: '0' }, { label: '.', key: '.' }, { label: '=', key: '=', cls: 'pc-eq' },
            ];
        },
        result() {
            const n = parseFloat(this.current);
            return Number.isFinite(n) ? Math.round(n * 100) / 100 : 0;
        },
        display() {
            const n = parseFloat(this.current);
            if (!Number.isFinite(n)) return this.current;
            return this.current.endsWith('.') ? this.current : String(Math.round(n * 1e8) / 1e8);
        },
    },
    mounted() {
        window.addEventListener('keydown', this.onKey, true);
        // Focus moves into the calculator and back to where it was when it closes.
        this.returnFocus = document.activeElement;
        this.$nextTick(() => { if (this.$refs.box) this.$refs.box.focus(); });
    },
    beforeUnmount() {
        window.removeEventListener('keydown', this.onKey, true);
        const back = this.returnFocus;
        if (back && back.focus && document.contains(back)) setTimeout(() => { try { back.focus({ preventScroll: true }); } catch (e) { /* gone */ } }, 0);
    },
    methods: {
        onKey(e) {
            const map = { Enter: '=', '=': '=', Escape: 'Escape', Backspace: 'Backspace', Delete: 'C' };
            const k = map[e.key] || e.key;
            if (k === 'Escape') { e.preventDefault(); e.stopPropagation(); this.$emit('close'); return; }
            if (/^[0-9.]$/.test(k) || ['+', '-', '*', '/', '%', '=', 'Backspace', 'C'].includes(k)) {
                const t = e.target;
                if (t && ['INPUT', 'TEXTAREA'].includes(t.tagName)) return;
                e.preventDefault();
                e.stopPropagation();
                this.press(k);
            }
        },
        calc(a, b, op) {
            switch (op) {
                case '+': return a + b;
                case '-': return a - b;
                case '*': return a * b;
                case '/': return b === 0 ? 0 : a / b;
                default: return b;
            }
        },
        press(k) {
            if (/^[0-9]$/.test(k)) {
                this.current = (this.fresh || this.current === '0') ? k : this.current + k;
                this.fresh = false;
            } else if (k === '.') {
                if (this.fresh) { this.current = '0.'; this.fresh = false; } else if (!this.current.includes('.')) this.current += '.';
            } else if (k === 'C') {
                Object.assign(this, { current: '0', stored: null, op: null, fresh: false, expression: '' });
            } else if (k === 'Backspace') {
                this.current = this.current.length > 1 ? this.current.slice(0, -1) : '0';
            } else if (k === 'neg') {
                this.current = this.current.startsWith('-') ? this.current.slice(1) : (this.current === '0' ? '0' : '-' + this.current);
            } else if (k === '%') {
                const n = parseFloat(this.current) || 0;
                this.current = String(this.stored !== null ? (this.stored * n) / 100 : n / 100);
            } else if (['+', '-', '*', '/'].includes(k)) {
                const n = parseFloat(this.current) || 0;
                this.stored = (this.stored !== null && this.op && !this.fresh) ? this.calc(this.stored, n, this.op) : n;
                this.op = k;
                this.fresh = true;
                this.current = String(this.stored);
                this.expression = `${this.stored} ${{ '+': '+', '-': '−', '*': '×', '/': '÷' }[k]}`;
            } else if (k === '=') {
                if (this.op === null || this.stored === null) return;
                const n = parseFloat(this.current) || 0;
                this.expression = `${this.stored} ${{ '+': '+', '-': '−', '*': '×', '/': '÷' }[this.op]} ${n} =`;
                this.current = String(this.calc(this.stored, n, this.op));
                this.stored = null;
                this.op = null;
                this.fresh = true;
            }
        },
        useTotal() {
            this.current = String(Math.round(this.total * 100) / 100);
            this.fresh = true;
        },
    },
};
</script>

<style scoped>
.pc {
    position: fixed; bottom: 70px; inset-inline-end: 24px; z-index: 1070; width: 300px; padding: 14px;
    background: var(--ui-surface); color: var(--ui-text); border: 1px solid var(--ui-border); border-radius: 16px;
    box-shadow: 0 24px 60px rgba(0, 0, 0, .35);
}
.pc:focus { outline: none; }
.pc:focus-visible { outline: 2px solid var(--theme-primary-500); outline-offset: 2px; }
.pc-head { display: flex; align-items: center; justify-content: space-between; margin-bottom: 10px; font-weight: 700; color: var(--ui-heading); }
.pc-head i { margin-inline-end: 8px; }
.pc-close { border: 0; background: transparent; color: var(--ui-text-muted); width: 30px; height: 30px; border-radius: 8px; }
.pc-close:hover { background: var(--ui-surface-muted); color: var(--ui-text); }
.pc-screen {
    display: flex; flex-direction: column; align-items: flex-end; padding: 10px 14px; border-radius: 12px; min-height: 72px;
    background: var(--ui-surface-muted); border: 1px solid var(--ui-border); direction: ltr;
}
.pc-screen small { color: var(--ui-text-muted); font-size: 12px; min-height: 16px; }
.pc-screen strong { font-size: 30px; font-weight: 700; color: var(--ui-heading); line-height: 1.2; word-break: break-all; }
.pc-total {
    width: 100%; margin: 10px 0; padding: 8px; border-radius: 10px; font-weight: 600;
    border: 1px solid var(--ui-border-strong); background: var(--ui-surface); color: var(--ui-text);
}
.pc-total:hover { border-color: var(--theme-primary-500); color: var(--theme-primary-600); }
.pc-keys { display: grid; grid-template-columns: repeat(4, 1fr); gap: 8px; direction: ltr; }
.pc-keys button {
    height: 48px; border-radius: 12px; font-size: 18px; font-weight: 600;
    border: 1px solid var(--ui-border); background: var(--ui-surface-muted); color: var(--ui-text);
}
.pc-keys button:hover { border-color: var(--theme-primary-500); }
.pc-keys button:focus-visible, .pc-total:focus-visible, .pc-use:focus-visible { outline: 2px solid var(--theme-primary-500); outline-offset: 2px; }
.pc-keys .pc-fn { color: var(--ui-text-muted); }
.pc-keys .pc-op { color: var(--theme-primary-600); background: var(--ui-primary-soft); }
.pc-keys .pc-eq { background: var(--theme-primary-500); border-color: var(--theme-primary-500); color: #fff; }
.pc-use {
    width: 100%; margin-top: 10px; padding: 10px; border-radius: 12px; font-weight: 600;
    border: 1px solid var(--theme-primary-500); background: var(--ui-primary-soft); color: var(--theme-primary-600);
}
.pc-use:disabled { opacity: .5; }
</style>
