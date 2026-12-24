<template>
    <!-- The wheel as the apps / website draw it, from the campaign's design (UI builder). The colours are campaign data. -->
    <div class="wp" :class="['wp-' + variant, { 'is-spinning': spinning }]" :style="cardStyle">
        <div v-if="variant !== 'mini' && variant !== 'icon'" class="wp-text" :class="{ 'wp-text-side': variant === 'banner' }">
            <h6 :style="{ color: t.title_color }">{{ title || '—' }}</h6>
            <p v-if="subtitle" :style="{ color: t.subtitle_color }">{{ subtitle }}</p>
        </div>
        <svg :viewBox="'-130 -134 260 264'" class="wp-svg" role="img" :aria-label="ariaLabel">
            <defs>
                <radialGradient :id="uid + 'gl'" cx="0" cy="0" r="104" gradientUnits="userSpaceOnUse">
                    <stop offset="0%" stop-color="#ffffff" stop-opacity="0.35" />
                    <stop offset="55%" stop-color="#ffffff" stop-opacity="0.08" />
                    <stop offset="100%" stop-color="#000000" stop-opacity="0.18" />
                </radialGradient>
            </defs>
            <circle r="122" :fill="t.rim" />
            <circle r="122" fill="none" stroke="#000" stroke-opacity="0.15" stroke-width="2" />
            <g v-if="t.lights" class="wp-lights">
                <circle v-for="i in 16" :key="i" :cx="pt((i - 1) / 16 * 2 * Math.PI, 113)[0]" :cy="pt((i - 1) / 16 * 2 * Math.PI, 113)[1]" r="4.2"
                    :fill="t.light_color" :class="i % 2 ? 'wp-l1' : 'wp-l2'" />
            </g>
            <g class="wp-rot" :style="rotStyle">
                <template v-if="segs.length">
                    <g v-for="(s, i) in segs" :key="i">
                        <path :d="slice(i)" :fill="s.color || '#999999'" :stroke="t.segment_border" stroke-width="1.6" />
                        <text v-if="variant !== 'icon'" :transform="labelAt(i)" :fill="t.label_color" :font-size="fontSize" class="wp-label">{{ short(s.label) }}</text>
                    </g>
                </template>
                <circle v-else r="104" fill="#9ca3af" />
                <circle v-if="t.style === 'gradient'" r="104" :fill="'url(#' + uid + 'gl)'" pointer-events="none" />
            </g>
            <circle r="20" :fill="t.hub_color" :stroke="t.rim" stroke-width="4" />
            <circle r="6" :fill="t.rim" />
            <path d="M -13 -131 L 13 -131 L 0 -100 Z" :fill="t.pointer" stroke="#000" stroke-opacity="0.2" stroke-width="1.5" stroke-linejoin="round" />
        </svg>
        <button v-if="variant !== 'mini' && variant !== 'icon'" type="button" class="wp-btn" :style="{ background: t.button_bg, color: t.button_text_color }"
            :disabled="spinning || segs.length < 2" @click="$emit('spin')">{{ buttonText || 'SPIN' }}</button>
    </div>
</template>

<script>
let n = 0;
export default {
    name: 'WheelPreview',
    props: {
        segments: { type: Array, default: () => [] },   // [{ label, color }] in wheel order
        theme: { type: Object, default: () => ({}) },
        title: String, subtitle: String, buttonText: String,
        variant: { type: String, default: 'card' },     // card (popup) | banner | mini | icon
    },
    emits: ['spin', 'done'],
    data() { return { uid: 'wp' + (++n) + '-', rotation: 0, spinning: false, duration: 0 }; },
    computed: {
        t() { return this.theme || {}; },
        segs() { return this.segments || []; },
        cardStyle() {
            if (this.variant === 'mini' || this.variant === 'icon') return {};
            const bg = this.t.style === 'flat' ? this.t.background : `linear-gradient(160deg, ${this.t.background}, ${this.t.background_2 || this.t.background})`;
            return { background: bg };
        },
        rotStyle() {
            return { transform: `rotate(${this.rotation}deg)`, transition: this.duration ? `transform ${this.duration}s cubic-bezier(0.15, 0.85, 0.12, 1)` : 'none' };
        },
        fontSize() {
            const base = { sm: 9, md: 11, lg: 13 }[this.t.label_size] || 11;
            return this.segs.length > 8 ? base - 2 : base;
        },
        ariaLabel() { return (this.title || 'Wheel') + ': ' + this.segs.map(s => s.label).join(', '); },
    },
    methods: {
        pt(a, r) { return [Math.sin(a) * r, -Math.cos(a) * r]; },
        slice(i) {
            const k = this.segs.length, a0 = (i / k) * 2 * Math.PI, a1 = ((i + 1) / k) * 2 * Math.PI;
            const [x0, y0] = this.pt(a0, 104), [x1, y1] = this.pt(a1, 104);
            return `M0 0 L${x0.toFixed(2)} ${y0.toFixed(2)} A104 104 0 ${a1 - a0 > Math.PI ? 1 : 0} 1 ${x1.toFixed(2)} ${y1.toFixed(2)} Z`;
        },
        labelAt(i) { return `rotate(${((i + 0.5) / this.segs.length) * 360}) translate(0 -66) rotate(90)`; },
        short(l) { const s = String(l || ''); return s.length > 12 ? s.slice(0, 11) + '…' : s; },
        /** Turn the wheel so segment `index` stops under the pointer (as the apps do with the server's segment_index). */
        spinTo(index) {
            const k = this.segs.length;
            if (k < 2 || this.spinning) return;
            const reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            const centre = ((index + 0.5) / k) * 360;
            const jitter = (Math.random() - 0.5) * (300 / k) * 0.6;   // not always the exact middle
            const now = ((this.rotation % 360) + 360) % 360;
            const delta = ((360 - centre + jitter - now) % 360 + 360) % 360;
            this.duration = reduce ? 0.6 : Number(this.t.spin_seconds || 5);
            this.spinning = true;
            this.rotation += (reduce ? 360 : 360 * 6) + delta;
            setTimeout(() => { this.spinning = false; this.$emit('done', index); }, this.duration * 1000 + 50);
        },
    },
};
</script>

<style scoped>
.wp { border-radius: 18px; padding: 16px 14px 18px; display: flex; flex-direction: column; align-items: center; gap: 10px; text-align: center; }
.wp-mini, .wp-icon { padding: 0; background: none; }
.wp-text h6 { margin: 0; font-weight: 800; font-size: 1.15rem; letter-spacing: 0.01em; }
.wp-text p { margin: 4px 0 0; font-size: 0.8rem; line-height: 1.35; }
.wp-svg { width: 100%; max-width: 260px; height: auto; display: block; overflow: visible; }
.wp-mini .wp-svg { max-width: 120px; }
.wp-icon .wp-svg { max-width: 54px; }
.wp-rot { transform-origin: 0px 0px; }
.wp-label { text-anchor: middle; dominant-baseline: middle; font-weight: 700; paint-order: stroke; stroke: rgba(0, 0, 0, 0.3); stroke-width: 2px; }
.wp-btn { border: 0; border-radius: 999px; padding: 9px 34px; font-weight: 800; letter-spacing: 0.06em; box-shadow: 0 4px 0 rgba(0, 0, 0, 0.25); }
.wp-btn:disabled { opacity: 0.75; }
.wp-btn:focus-visible { outline: 3px solid #ffffff; outline-offset: 2px; }
.wp-banner { flex-direction: row; text-align: start; padding: 12px 14px; gap: 12px; }
.wp-banner .wp-svg { max-width: 96px; order: -1; }
.wp-banner .wp-text { flex: 1; }
.wp-banner .wp-text h6 { font-size: 0.95rem; }
.wp-banner .wp-text p { font-size: 0.72rem; }
.wp-banner .wp-btn { padding: 6px 16px; font-size: 0.78rem; }
.is-spinning .wp-l1 { animation: wp-blink 0.35s steps(1) infinite; }
.is-spinning .wp-l2 { animation: wp-blink 0.35s steps(1) infinite reverse; }
@keyframes wp-blink { 50% { opacity: 0.25; } }
@media (prefers-reduced-motion: reduce) { .is-spinning .wp-l1, .is-spinning .wp-l2 { animation: none; } }
</style>
