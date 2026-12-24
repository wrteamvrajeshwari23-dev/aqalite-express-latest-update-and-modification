import { vBTooltip } from 'bootstrap-vue-next/directives';

// bootstrap-vue-next's tooltip prints `title` as text and has no `html` option, so tooltips written as
// v-b-tooltip="{ html: true, title: '<strong>..</strong>' }" showed the raw tags. Those are drawn here
// as a Bootstrap .tooltip; every other use goes straight to the library directive.
const isHtml = (value) => value && typeof value === 'object' && value.html === true;

function show(el) {
    const state = el.$__htmlTip;
    hide(el);
    if (!state || !state.html) return;
    const tip = document.createElement('div');
    tip.className = 'tooltip bs-tooltip-auto show html-tooltip';
    tip.setAttribute('role', 'tooltip');
    tip.style.cssText = 'position:fixed;top:0;left:0;z-index:2000;pointer-events:none;max-width:320px;';
    const inner = document.createElement('div');
    inner.className = 'tooltip-inner text-start';
    inner.style.maxWidth = '320px';
    inner.innerHTML = state.html;
    tip.appendChild(inner);
    document.body.appendChild(tip);

    const r = el.getBoundingClientRect();
    const t = tip.getBoundingClientRect();
    const gap = 8;
    let top = r.top - t.height - gap;
    if (top < 4) top = r.bottom + gap;
    let left = r.left + r.width / 2 - t.width / 2;
    left = Math.max(4, Math.min(left, window.innerWidth - t.width - 4));
    tip.style.top = `${top}px`;
    tip.style.left = `${left}px`;
    state.tip = tip;
}

function hide(el) {
    const state = el.$__htmlTip;
    if (state && state.tip) {
        state.tip.remove();
        state.tip = null;
    }
}

const htmlTip = {
    mounted(el, binding) {
        el.$__htmlTip = { html: binding.value.title, tip: null, enter: () => show(el), leave: () => hide(el) };
        el.addEventListener('mouseenter', el.$__htmlTip.enter);
        el.addEventListener('mouseleave', el.$__htmlTip.leave);
        el.addEventListener('click', el.$__htmlTip.leave);
    },
    updated(el, binding) {
        if (el.$__htmlTip) el.$__htmlTip.html = binding.value.title;
    },
    beforeUnmount(el) {
        const s = el.$__htmlTip;
        if (!s) return;
        hide(el);
        el.removeEventListener('mouseenter', s.enter);
        el.removeEventListener('mouseleave', s.leave);
        el.removeEventListener('click', s.leave);
        el.$__htmlTip = null;
    },
};

export const vBTooltipHtml = {
    mounted(el, binding, vnode) {
        el.$__html = isHtml(binding.value);
        (el.$__html ? htmlTip : vBTooltip).mounted?.(el, binding, vnode);
    },
    updated(el, binding, vnode) {
        const html = isHtml(binding.value);
        if (html !== el.$__html) {
            // switched kind: tear down the old one, set up the new one
            (el.$__html ? htmlTip : vBTooltip).beforeUnmount?.(el, binding, vnode);
            el.$__html = html;
            (html ? htmlTip : vBTooltip).mounted?.(el, binding, vnode);
            return;
        }
        (html ? htmlTip : vBTooltip).updated?.(el, binding, vnode);
    },
    beforeUnmount(el, binding, vnode) {
        (el.$__html ? htmlTip : vBTooltip).beforeUnmount?.(el, binding, vnode);
    },
};
