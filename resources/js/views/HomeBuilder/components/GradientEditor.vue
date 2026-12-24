<template>
    <!-- Gradient editor: type, angle, flip / rotate, and any number of colour stops (2-10).
         Value: { type, angle, stops: [{ color: '#RRGGBB[AA]', position: 0-100 }] } (see homeBuilderHelpers). -->
    <div class="hb-grad">
        <!-- One row: type, angle (dial + degrees), flip, rotate. -->
        <div class="hb-grad-tools">
            <slot name="lead"></slot>
            <select class="form-select form-select-sm hb-grad-type" :value="g.type" :aria-label="__('gradient_type', 'Gradient type')"
                @change="set({ type: $event.target.value })">
                <option v-for="o in typeOptions" :key="o.value" :value="o.value">{{ o.label }}</option>
            </select>
            <template v-if="usesAngle">
                <span class="hb-grad-dial" ref="dial" role="slider" tabindex="0" :aria-label="__('angle', 'Angle')"
                    aria-valuemin="0" aria-valuemax="359" :aria-valuenow="g.angle"
                    v-b-tooltip.hover :title="__('drag_to_set_angle', 'Drag to set the angle')"
                    @pointerdown.prevent="startDial" @keydown.left.prevent="set({ angle: toAngle(g.angle - 1) })"
                    @keydown.right.prevent="set({ angle: toAngle(g.angle + 1) })">
                    <i :style="{ transform: 'rotate(' + g.angle + 'deg)' }"></i>
                </span>
                <div class="hb-grad-deg">
                    <input type="number" min="0" max="359" class="form-control form-control-sm" :value="g.angle"
                        :aria-label="__('angle', 'Angle')" @change="set({ angle: toAngle($event.target.value) })">
                    <span aria-hidden="true">°</span>
                </div>
            </template>
            <span v-else class="hb-grad-note">{{ __('gradient_from_center', 'Spreads out from the centre') }}</span>
            <span class="hb-grad-actions">
                <button type="button" class="hb-grad-icon" v-b-tooltip.hover :title="__('flip_gradient', 'Flip gradient')"
                    :aria-label="__('flip_gradient', 'Flip gradient')" @click="flip">
                    <ArrowLeftRight :size="15" />
                </button>
                <button v-if="usesAngle" type="button" class="hb-grad-icon" v-b-tooltip.hover
                    :title="__('rotate_gradient', 'Rotate gradient')" :aria-label="__('rotate_gradient', 'Rotate gradient')"
                    @click="set({ angle: toAngle(g.angle + 90) })">
                    <RotateCw :size="15" />
                </button>
            </span>
            <slot name="trail"></slot>
        </div>

        <!-- Stop bar: click an empty spot to add a stop there, drag a handle to move it; "+" adds one in the widest gap. -->
        <div class="hb-grad-barrow">
            <div class="hb-grad-bar" ref="bar" @click="onBarClick" v-b-tooltip.hover
                :title="__('gradient_bar_hint', 'Click to add a colour, drag a handle to move it')">
                <span class="hb-grad-bar-fill" :style="{ background: barCss }"></span>
                <button v-for="(s, i) in g.stops" :key="'h' + i" type="button" class="hb-grad-handle"
                    :class="{ 'is-on': i === selected }" :style="{ left: s.position + '%' }"
                    :aria-label="__('gradient_stop', 'Stop') + ' ' + (i + 1) + ': ' + s.position + '%'"
                    @click.stop="selected = i" @pointerdown.stop="startDrag(i, $event)"
                    @keydown.left.prevent="nudge(i, -1)" @keydown.right.prevent="nudge(i, 1)">
                    <span :style="{ background: s.color }"></span>
                </button>
            </div>
            <button type="button" class="hb-grad-icon" :disabled="g.stops.length >= max"
                v-b-tooltip.hover :title="__('add_stop', 'Add stop')" :aria-label="__('add_stop', 'Add stop')" @click="addStop()">
                <Plus :size="15" />
            </button>
        </div>

        <!-- Stops: position, colour, opacity, remove. -->
        <div class="hb-grad-rows">
            <div v-for="(s, i) in g.stops" :key="'r' + i" class="hb-grad-row" :class="{ 'is-on': i === selected }"
                @focusin="selected = i" @click="selected = i">
                <div class="hb-grad-num">
                    <input type="number" min="0" max="100" class="form-control form-control-sm" :value="s.position"
                        :aria-label="__('position', 'Position')" v-b-tooltip.hover :title="__('position', 'Position')"
                        @change="setStop(i, { position: toPct($event.target.value) }, true)">
                    <span aria-hidden="true">%</span>
                </div>
                <ColorInput show-hex class="hb-grad-color" :model-value="s.color"
                    @update:model-value="setStop(i, { color: $event })" />
                <div class="hb-grad-num">
                    <input type="number" min="0" max="100" class="form-control form-control-sm" :value="opacityOf(s.color)"
                        :aria-label="__('opacity', 'Opacity')" v-b-tooltip.hover :title="__('opacity', 'Opacity')"
                        @change="setStop(i, { color: withOpacity(s.color, $event.target.value) })">
                    <span aria-hidden="true">%</span>
                </div>
                <button type="button" class="hb-grad-icon hb-grad-del" :disabled="g.stops.length <= 2"
                    v-b-tooltip.hover :title="__('remove_stop', 'Remove stop')" :aria-label="__('remove_stop', 'Remove stop')"
                    @click.stop="removeStop(i)">
                    <Minus :size="15" />
                </button>
            </div>
        </div>
    </div>
</template>

<script>
import { ArrowLeftRight, RotateCw, Plus, Minus } from 'lucide-vue-next';
import ColorInput from './ColorInput.vue';
import { normalizeGradient, gradientUsesAngle, GRADIENT_MAX_STOPS } from '../homeBuilderHelpers';

let seq = 0;

function rgba(color) {
    const c = String(color || '#000000');
    return {
        r: parseInt(c.slice(1, 3), 16), g: parseInt(c.slice(3, 5), 16), b: parseInt(c.slice(5, 7), 16),
        a: c.length === 9 ? parseInt(c.slice(7, 9), 16) : 255,
    };
}
function toHex({ r, g, b, a }) {
    const h = (n) => Math.round(n).toString(16).padStart(2, '0');
    return ('#' + h(r) + h(g) + h(b) + (a >= 255 ? '' : h(a))).toUpperCase();
}

export default {
    name: 'GradientEditor',
    components: { ColorInput, ArrowLeftRight, RotateCw, Plus, Minus },
    props: {
        modelValue: { type: Object, default: null },
    },
    emits: ['update:modelValue'],
    data() {
        return { selected: 0, drag: null, uid: 'hbg' + (++seq), max: GRADIENT_MAX_STOPS };
    },
    computed: {
        g() { return normalizeGradient(this.modelValue); },
        usesAngle() { return gradientUsesAngle(this.g.type); },
        typeOptions() {
            return [
                { value: 'linear', label: this.__('linear', 'Linear') },
                { value: 'radial', label: this.__('radial', 'Radial') },
                { value: 'angular', label: this.__('angular', 'Angular') },
                { value: 'diamond', label: this.__('diamond', 'Diamond') },
            ];
        },
        // The bar always shows the stops left to right, whatever the type.
        barCss() {
            const sorted = [...this.g.stops].sort((a, b) => a.position - b.position);
            return `linear-gradient(90deg, ${sorted.map(s => `${s.color} ${s.position}%`).join(', ')})`;
        },
    },
    beforeUnmount() { this.stopDrag(); this.stopDial(); },
    methods: {
        emit(next) { this.$emit('update:modelValue', next); },
        set(patch) { this.emit({ ...this.g, ...patch }); },
        toAngle(v) { return ((Math.round(Number(v) || 0) % 360) + 360) % 360; },
        toPct(v) { return Math.min(100, Math.max(0, Math.round(Number(v) || 0))); },
        setStop(i, patch, resort = false) {
            let stops = this.g.stops.map((s, n) => (n === i ? { ...s, ...patch } : s));
            if (resort) {
                const moved = stops[i];
                stops = [...stops].sort((a, b) => a.position - b.position);
                this.selected = stops.indexOf(moved);
            }
            this.set({ stops });
        },
        opacityOf(color) { return Math.round((rgba(color).a / 255) * 100); },
        withOpacity(color, pct) {
            const c = rgba(color);
            return toHex({ ...c, a: (this.toPct(pct) / 100) * 255 });
        },
        // Colour of the gradient at a position, so a new stop blends in instead of jumping.
        colorAt(pos) {
            const s = [...this.g.stops].sort((a, b) => a.position - b.position);
            if (pos <= s[0].position) return s[0].color;
            for (let n = 1; n < s.length; n++) {
                if (pos <= s[n].position) {
                    const a = rgba(s[n - 1].color), b = rgba(s[n].color);
                    const span = s[n].position - s[n - 1].position || 1;
                    const t = (pos - s[n - 1].position) / span;
                    const mix = (k) => a[k] + (b[k] - a[k]) * t;
                    return toHex({ r: mix('r'), g: mix('g'), b: mix('b'), a: mix('a') });
                }
            }
            return s[s.length - 1].color;
        },
        addStop(pos = null) {
            if (this.g.stops.length >= this.max) return;
            if (pos === null) {
                // Middle of the widest gap between neighbouring stops.
                const s = [...this.g.stops].map(x => x.position).sort((a, b) => a - b);
                let best = 0, at = 50;
                for (let n = 1; n < s.length; n++) {
                    if (s[n] - s[n - 1] > best) { best = s[n] - s[n - 1]; at = Math.round((s[n] + s[n - 1]) / 2); }
                }
                pos = at;
            }
            const stop = { color: this.colorAt(pos), position: pos };
            const stops = [...this.g.stops, stop].sort((a, b) => a.position - b.position);
            this.selected = stops.indexOf(stop);
            this.set({ stops });
        },
        removeStop(i) {
            if (this.g.stops.length <= 2) return;
            this.selected = Math.max(0, Math.min(this.selected, this.g.stops.length - 2));
            this.set({ stops: this.g.stops.filter((_, n) => n !== i) });
        },
        flip() {
            const stops = this.g.stops.map(s => ({ ...s, position: 100 - s.position })).sort((a, b) => a.position - b.position);
            this.selected = Math.max(0, stops.length - 1 - this.selected);
            this.set({ stops });
        },
        // Angle dial: the angle from the dial's centre to the pointer (0 = up, clockwise); Shift snaps to 15°.
        startDial(e) {
            this.onDial(e);
            window.addEventListener('pointermove', this.onDial);
            window.addEventListener('pointerup', this.stopDial);
        },
        onDial(e) {
            const r = this.$refs.dial && this.$refs.dial.getBoundingClientRect();
            if (!r) return;
            const dx = e.clientX - (r.left + r.width / 2), dy = e.clientY - (r.top + r.height / 2);
            let a = Math.atan2(dx, -dy) * 180 / Math.PI;
            if (e.shiftKey) a = Math.round(a / 15) * 15;
            this.set({ angle: this.toAngle(a) });
        },
        stopDial() {
            window.removeEventListener('pointermove', this.onDial);
            window.removeEventListener('pointerup', this.stopDial);
        },
        nudge(i, d) { this.setStop(i, { position: this.toPct(this.g.stops[i].position + d) }); },
        posFromEvent(e) {
            const r = this.$refs.bar.getBoundingClientRect();
            return this.toPct(((e.clientX - r.left) / (r.width || 1)) * 100);
        },
        onBarClick(e) {
            if (this.drag && this.drag.moved) return;
            this.addStop(this.posFromEvent(e));
        },
        startDrag(i, e) {
            this.selected = i;
            this.drag = { i, moved: false };
            window.addEventListener('pointermove', this.onDrag);
            window.addEventListener('pointerup', this.stopDrag);
        },
        onDrag(e) {
            if (!this.drag) return;
            this.drag.moved = true;
            this.setStop(this.drag.i, { position: this.posFromEvent(e) });
        },
        stopDrag() {
            window.removeEventListener('pointermove', this.onDrag);
            window.removeEventListener('pointerup', this.stopDrag);
            if (this.drag && this.drag.moved) {
                // Keep the list in position order once the handle is dropped.
                const i = this.drag.i;
                setTimeout(() => { this.drag = null; }, 0);
                this.setStop(i, {}, true);
            } else {
                this.drag = null;
            }
        },
    },
};
</script>

<style scoped>
.hb-grad { display: flex; flex-direction: column; gap: 8px; }
.hb-grad-note { flex: 1 1 120px; font-size: .75rem; color: var(--ui-text-muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }

/* Row 1: type, dial, degrees, flip / rotate. */
.hb-grad-tools { display: flex; align-items: center; gap: 6px; flex-wrap: wrap; }
.hb-grad-type { width: auto; min-width: 104px; height: 30px; padding-block: 0; font-size: .8rem; }
.hb-grad-actions { display: flex; gap: 4px; margin-inline-start: auto; }

.hb-grad-dial {
    position: relative; flex: 0 0 30px; width: 30px; height: 30px; border-radius: 50%; cursor: grab; touch-action: none;
    border: 1px solid var(--ui-border-strong); background: var(--ui-surface);
}
.hb-grad-dial:active { cursor: grabbing; }
.hb-grad-dial:focus-visible { outline: 2px solid var(--theme-primary-500); outline-offset: 2px; }
/* Needle from the centre towards the gradient's direction. */
.hb-grad-dial i {
    position: absolute; left: 50%; top: 50%; width: 2px; height: 11px; margin-left: -1px; margin-top: -11px;
    background: var(--theme-primary-500); border-radius: 2px; transform-origin: 50% 100%;
}
.hb-grad-dial::after {
    content: ''; position: absolute; left: 50%; top: 50%; width: 6px; height: 6px; margin: -3px 0 0 -3px;
    border-radius: 50%; background: var(--theme-primary-500);
}

.hb-grad-icon {
    display: inline-flex; align-items: center; justify-content: center;
    width: 30px; height: 30px; flex: 0 0 30px; padding: 0;
    border: 1px solid var(--ui-border); border-radius: var(--ui-radius-sm);
    background: var(--ui-surface); color: var(--ui-text);
    transition: color .12s ease, border-color .12s ease, background-color .12s ease;
}
.hb-grad-icon:hover:not(:disabled) {
    color: var(--theme-primary-600); border-color: var(--theme-primary-500);
    background: color-mix(in srgb, var(--theme-primary-500) 10%, var(--ui-surface));
}
.hb-grad-icon:focus-visible { outline: 2px solid var(--theme-primary-500); outline-offset: 2px; }
.hb-grad-icon:disabled { opacity: .4; cursor: not-allowed; }
.hb-grad-del { width: 26px; height: 26px; flex-basis: 26px; border-color: transparent; background: transparent; color: var(--ui-text-muted); }
.hb-grad-del:hover:not(:disabled) { color: var(--theme-danger-500, #dc3545); border-color: transparent; background: var(--ui-surface-muted); }

/* Number with a unit inside the field on the end side (RTL safe). */
.hb-grad-deg, .hb-grad-num { position: relative; flex: 0 0 auto; }
.hb-grad-deg { width: 62px; }
.hb-grad-num { width: 52px; }
.hb-grad-deg input, .hb-grad-num input {
    height: 30px; padding-block: 0; padding-inline: 8px 18px; font-size: .8rem; -moz-appearance: textfield;
}
.hb-grad-deg input::-webkit-inner-spin-button, .hb-grad-num input::-webkit-inner-spin-button { -webkit-appearance: none; margin: 0; }
.hb-grad-deg span, .hb-grad-num span {
    position: absolute; inset-inline-end: 7px; top: 50%; transform: translateY(-50%);
    font-size: .72rem; color: var(--ui-text-muted); pointer-events: none;
}

/* Row 2: stop bar + add. Checkerboard behind so transparent stops stay visible. */
.hb-grad-barrow { display: flex; align-items: center; gap: 8px; padding-inline: 7px 0; }
.hb-grad-bar {
    position: relative; flex: 1; height: 22px; cursor: copy; direction: ltr;
    border: 1px solid var(--ui-border-strong); border-radius: 6px;
    background-color: var(--ui-surface);
    background-image:
        linear-gradient(45deg, #ccc 25%, transparent 25%),
        linear-gradient(-45deg, #ccc 25%, transparent 25%),
        linear-gradient(45deg, transparent 75%, #ccc 75%),
        linear-gradient(-45deg, transparent 75%, #ccc 75%);
    background-size: 8px 8px;
    background-position: 0 0, 0 4px, 4px -4px, -4px 0;
}
.hb-grad-bar-fill { position: absolute; inset: 0; border-radius: inherit; }
.hb-grad-handle {
    position: absolute; top: 50%; width: 14px; height: 28px; padding: 2px;
    transform: translate(-50%, -50%); cursor: ew-resize; touch-action: none;
    border: 0; border-radius: 5px; background: var(--ui-surface);
    box-shadow: 0 0 0 1px var(--ui-border-strong), 0 1px 3px rgba(0, 0, 0, .3);
}
.hb-grad-handle span { display: block; width: 100%; height: 100%; border-radius: 3px; }
.hb-grad-handle.is-on { box-shadow: 0 0 0 2px var(--theme-primary-500), 0 1px 3px rgba(0, 0, 0, .3); z-index: 1; }
.hb-grad-handle:focus-visible { outline: 2px solid var(--theme-primary-500); outline-offset: 2px; }

/* Rows: position · colour · opacity · remove. */
/* Stops sit two per line on a wide panel, one per line when narrow. */
.hb-grad-rows { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 285px), 1fr)); gap: 2px 8px; }
.hb-grad-row {
    display: flex; align-items: center; gap: 5px; padding: 2px 3px;
    border: 1px solid transparent; border-radius: var(--ui-radius-sm);
}
.hb-grad-row.is-on { background: var(--ui-primary-soft); border-color: color-mix(in srgb, var(--theme-primary-500) 40%, var(--ui-border)); }
.hb-grad-color { flex: 1 1 auto; min-width: 0; }
.hb-grad-color :deep(.hb-color-text) { height: 30px !important; min-height: 30px !important; min-width: 0; font-size: .8rem; }
.hb-grad-color :deep(.hb-color-swatch) { width: 30px; height: 30px; flex-basis: 30px; padding: 2px; border-radius: 7px; }
</style>
