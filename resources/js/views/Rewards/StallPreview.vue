<template>
    <!-- Spin wheel "market stall" as the customer sees it, on a phone, tablet or website screen, in the app's light or dark mode.
         Colours are campaign data (from the module palette or the fixed colour, see stallTheme.js), not panel colours. -->
    <div ref="box" class="sp">
        <div class="sp-frame" :class="'is-' + device" :style="frameStyle">
            <div class="sp-screen" :style="screenStyle">
                <!-- home page behind the popup -->
                <div v-if="device === 'mobile'" class="sp-page sp-page-mobile" aria-hidden="true">
                    <i :style="blk(2)" class="b-bar"></i>
                    <div class="b-row4"><i v-for="n in 4" :key="n" :style="blk(1)"></i></div>
                    <i :style="blk(2)" class="b-hero"></i><i :style="blk(1)" class="b-card"></i><i :style="blk(1)" class="b-card"></i>
                </div>
                <div v-else-if="device === 'tablet'" class="sp-page sp-page-tablet" aria-hidden="true">
                    <i :style="blk(2)" class="b-bar"></i>
                    <div class="b-row6"><i v-for="n in 6" :key="n" :style="blk(1)"></i></div>
                    <i :style="blk(2)" class="b-hero"></i>
                    <div class="b-grid2"><i v-for="n in 4" :key="n" :style="blk(1)"></i></div>
                </div>
                <div v-else class="sp-page sp-page-web" aria-hidden="true">
                    <div class="b-chrome" :style="{ background: c.screen.block }"><i v-for="n in 3" :key="n" :style="{ background: c.screen.block2 }"></i><b :style="{ background: c.screen.bar }"></b></div>
                    <div class="b-nav" :style="{ background: c.screen.bar, borderColor: c.screen.block2 }"><i :style="blk(2)"></i><b :style="blk(1)"></b><i :style="blk(1)" class="b-links"></i></div>
                    <div class="b-body"><i :style="blk(2)" class="b-hero"></i><div class="b-row5"><i v-for="n in 5" :key="n" :style="blk(1)"></i></div></div>
                </div>

                <div class="sp-scrim"></div>

                <div class="sp-stage" :class="{ 'is-top': device === 'mobile' }">
                    <span class="sp-close" aria-hidden="true"><svg width="16" height="16" viewBox="0 0 16 16"><path d="M3 3 L13 13 M13 3 L3 13" stroke="#ffffff" stroke-width="2.2" stroke-linecap="round" /></svg></span>

                    <div class="sp-stall">
                        <svg viewBox="0 0 344 78" width="344" height="78" class="sp-awning" aria-hidden="true">
                            <rect x="-4" y="0" width="352" height="14" rx="7" :fill="c.frame" />
                            <path v-for="s in stripes" :key="'s' + s.x" :d="s.shadow" fill="#000000" fill-opacity="0.18" />
                            <g v-for="s in stripes" :key="'f' + s.x"><rect :x="s.x" y="12" width="43" height="42" :fill="s.fill" /><path :d="s.scallop" :fill="s.fill" /></g>
                            <rect x="0" y="12" width="344" height="6" fill="#000000" fill-opacity="0.12" />
                            <g v-if="rim === 'marquee'"><g v-for="(s, i) in stripes" :key="'b' + s.x" :class="i % 2 ? 'sp-blink-b' : 'sp-blink-a'">
                                <circle :cx="s.x + 21.5" cy="76" r="7" :fill="c.bulb" fill-opacity="0.3" /><circle :cx="s.x + 21.5" cy="76" r="3.6" :fill="c.bulb" /></g></g>
                        </svg>

                        <div class="sp-board" :style="{ background: c.board, borderColor: c.border }">
                            <div class="sp-head">
                                <span class="sp-sign" :style="{ background: c.sign, color: c.signText }">{{ title || tr('spin_and_win', 'Spin & Win') }}</span>
                                <span v-if="subtitle" class="sp-sub" :style="{ color: c.sub }">{{ subtitle }}</span>
                            </div>

                            <div class="sp-wheel">
                                <svg viewBox="-134 -140 268 274" width="262" height="268" role="img" :aria-label="ariaLabel" class="sp-svg">
                                    <defs>
                                        <linearGradient :id="uid + 'gl'" x1="0" y1="0" x2="0.35" y2="1"><stop offset="0" :stop-color="rimLight" /><stop offset="0.5" :stop-color="c.rim" /><stop offset="1" :stop-color="rimDark" /></linearGradient>
                                        <linearGradient :id="uid + 'mt'" x1="0" y1="0" x2="1" y2="1"><stop offset="0" :stop-color="rimLight" /><stop offset="0.22" :stop-color="rimDark" /><stop offset="0.42" :stop-color="rimLight" /><stop offset="0.6" :stop-color="c.rim" /><stop offset="0.8" :stop-color="rimDark" /><stop offset="1" :stop-color="rimLight" /></linearGradient>
                                        <radialGradient :id="uid + 'sh'" cx="0" cy="-30" r="120" gradientUnits="userSpaceOnUse"><stop offset="0" stop-color="#ffffff" stop-opacity="0.4" /><stop offset="1" stop-color="#ffffff" stop-opacity="0" /></radialGradient>
                                    </defs>
                                    <circle r="122" :fill="rimFill" />
                                    <circle v-if="rim === 'candy'" r="113" fill="none" :stroke="c.rim2" stroke-width="18" :stroke-dasharray="candyDash" />
                                    <path v-if="rim !== 'candy'" :d="highlight" fill="none" stroke="#ffffff" stroke-opacity="0.5" stroke-width="7.6" stroke-linecap="round" />
                                    <g v-if="rim === 'studs'"><g v-for="(s, i) in ring(24, 113, 7.5)" :key="'st' + i"><circle :cx="s[0]" :cy="s[1]" r="4.6" :fill="c.rim2" /><circle :cx="s[0] - 1.2" :cy="s[1] - 1.2" r="1.6" fill="#ffffff" fill-opacity="0.75" /></g></g>
                                    <g v-if="rim === 'marquee'"><g v-for="(s, i) in ring(20, 113, 0)" :key="'mq' + i" :class="i % 2 ? 'sp-blink-b' : 'sp-blink-a'"><circle :cx="s[0]" :cy="s[1]" r="9" :fill="c.bulb" fill-opacity="0.3" /><circle :cx="s[0]" :cy="s[1]" r="5.4" :fill="c.bulb" /></g></g>

                                    <g ref="rotG" class="sp-rot" :style="rotStyle">
                                        <g v-for="(p, i) in slices" :key="'sl' + i">
                                            <path :d="p.d" :fill="p.fill" :stroke="c.lineColor" stroke-width="1.6" />
                                            <g :transform="p.itf"><path :d="p.icon" fill="none" :stroke="c.label" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" /></g>
                                            <text :transform="p.gtf" :fill="c.label" :font-size="labelPx" font-weight="800" text-anchor="middle" class="sp-label">
                                                <tspan v-for="(ln, j) in p.lines" :key="j" x="0" :dy="ln.dy">{{ ln.t }}</tspan>
                                            </text>
                                        </g>
                                        <circle r="104" :fill="'url(#' + uid + 'sh)'" pointer-events="none" />
                                        <g v-if="rim === 'pegs'"><circle v-for="(g, i) in pegs" :key="'pg' + i" :cx="g[0]" :cy="g[1]" r="4.2" :fill="c.rim2" stroke="#000000" stroke-opacity="0.3" stroke-width="1" /></g>
                                    </g>

                                    <circle r="30" :fill="c.hub" :stroke="c.rim" stroke-width="5" />
                                    <circle r="24" fill="none" stroke="#ffffff" stroke-opacity="0.35" stroke-width="1.5" />
                                    <path d="M -11 -5 h22 l-2 17 h-18 Z M -6 -5 v-3 a6 6 0 0 1 12 0 v3" fill="none" :stroke="c.hubIcon" stroke-width="2.6" stroke-linejoin="round" stroke-linecap="round" />
                                </svg>
                                <!-- price tag pointer (points at the segment on the right) -->
                                <svg viewBox="0 0 84 104" width="84" height="104" class="sp-tag" aria-hidden="true">
                                    <g :class="tagClass" :style="tagStyle">
                                        <path d="M 70 -50 C 72 10, 46 50, 34 79" fill="none" :stroke="c.string" stroke-width="2" stroke-linecap="round" />
                                        <path d="M 4 80 L 22 63 H 74 A 7 7 0 0 1 81 70 V 90 A 7 7 0 0 1 74 97 H 22 Z" :fill="c.tag" stroke="#000000" stroke-opacity="0.2" stroke-width="1.5" stroke-linejoin="round" />
                                        <circle cx="31" cy="80" r="4" :fill="c.board" />
                                        <text x="57" y="84.5" text-anchor="middle" :fill="c.tagText" font-weight="800" font-size="13">{{ tr('deal', 'DEAL') }}</text>
                                    </g>
                                </svg>
                            </div>

                            <div class="sp-tickets" role="img" :aria-label="ticketsLeft + ' / ' + tickets + ' ' + tr('spins_left', 'spins left')">
                                <svg v-for="i in tickets" :key="'t' + i" viewBox="0 0 76 38" width="66" height="33" aria-hidden="true">
                                    <path d="M6 1 H70 A5 5 0 0 0 75 6 V14 A5 5 0 0 0 75 24 V32 A5 5 0 0 0 70 37 H6 A5 5 0 0 0 1 32 V24 A5 5 0 0 0 1 14 V6 A5 5 0 0 0 6 1 Z"
                                        :fill="i <= used ? 'none' : c.strong" :stroke="i <= used ? c.sub : c.strong" stroke-width="1.5" :stroke-dasharray="i <= used ? '4 3' : 'none'" />
                                    <line x1="22" y1="6" x2="22" y2="32" :stroke="i <= used ? c.sub : c.strongText" stroke-opacity="0.45" stroke-dasharray="2 3" />
                                    <text x="48" y="23" text-anchor="middle" :fill="i <= used ? c.sub : c.strongText" font-weight="800" font-size="11">{{ i <= used ? tr('used', 'USED') : tr('spin', 'SPIN') + ' ' + i }}</text>
                                    <circle v-if="i <= used" cx="12" cy="19" r="4" :fill="c.board" :stroke="c.sub" stroke-opacity="0.4" />
                                </svg>
                            </div>

                            <button type="button" class="sp-btn" :class="[canSpin && !reduce ? 'sp-btn-' + fx.button_effect : '', { 'is-pressed': spinning }]" :style="[{ '--k': c.strong, color: c.strongText }, btnShape]" :disabled="!canSpin" @click="$emit('spin')">
                                <svg v-if="canSpin" class="sp-btn-ico" viewBox="0 0 24 24" aria-hidden="true"><path d="M20 12a8 8 0 1 1-2.34-5.66" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" /><path d="M20 4v5h-5" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" /></svg>
                                {{ spinning ? tr('spinning', 'Spinning…') : ticketsLeft ? (buttonText || tr('spin_button_default', 'SPIN')) : tr('new_tickets_tomorrow', 'New tickets tomorrow') }}
                            </button>
                        </div>
                    </div>

                    <div class="sp-basket">
                        <span class="sp-basket-ic" :style="{ background: c.strong, color: c.strongText }">
                            <svg width="20" height="20" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 9 H21 L19 20 H5 Z M8 9 L11 3 M16 9 L13 3 M9 13 V16 M15 13 V16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" /></svg>
                        </span>
                        <span class="sp-basket-t"><small>{{ tr('in_your_basket', 'IN YOUR BASKET') }}</small><b>{{ currency }}{{ balance }} {{ tr('won', 'won') }}</b></span>
                    </div>
                </div>

                <div v-if="won && confetti && won.reward_type !== 'none' && !reduce" class="sp-confetti" aria-hidden="true">
                    <i v-for="(p, i) in confettiPieces" :key="i" :style="p"></i>
                </div>
                <div v-if="won" class="sp-receipt-wrap" :class="{ 'is-bottom': device === 'mobile' }">
                    <div class="sp-receipt" :class="'sp-reveal-' + fx.reveal_effect" :style="{ '--rc-bg': c.receipt.bg }">
                        <svg viewBox="0 0 312 10" width="312" height="10" aria-hidden="true"><path :d="zig(true)" :fill="c.receipt.bg" /></svg>
                        <div class="sp-receipt-body" :style="{ background: c.receipt.bg, color: c.receipt.ink }">
                            <div class="rc-top" :style="{ color: c.receipt.muted }"><span>{{ title || tr('spin_and_win', 'Spin & Win') }}</span><span>{{ today }}</span></div>
                            <div class="rc-line" :style="{ borderColor: c.receipt.line }"></div>
                            <span class="rc-kicker" :style="{ color: c.receipt.muted }">{{ won.reward_type === 'none' ? tr('so_close', 'SO CLOSE') : tr('you_won', 'YOU WON') }}</span>
                            <span class="rc-prize" :style="{ color: c.ink }">{{ won.label }}</span>
                            <span class="rc-note">{{ note(won) }}</span>
                            <div class="rc-line" :style="{ borderColor: c.receipt.line }"></div>
                            <div class="rc-foot">
                                <span :style="{ color: c.receipt.muted }">{{ tr('code', 'CODE') }}<b :style="{ color: c.receipt.ink }">{{ code }}</b></span>
                                <svg viewBox="0 0 120 34" width="120" height="34" aria-hidden="true"><rect v-for="(b, i) in bars" :key="i" :x="b[0]" y="0" :width="b[1]" height="34" :fill="c.receipt.ink" /></svg>
                            </div>
                            <button type="button" class="sp-btn" :style="[{ '--k': c.strong, color: c.strongText }, btnShape]" @click="won = null">{{ tr('collect', 'Collect') }}</button>
                        </div>
                        <svg viewBox="0 0 312 10" width="312" height="10" aria-hidden="true"><path :d="zig(false)" :fill="c.receipt.bg" /></svg>
                    </div>
                </div>
            </div>
        </div>
        <button v-if="used" type="button" class="btn btn-sm btn-link sp-reset" @click="reset">{{ tr('reset_preview', 'Reset preview') }}</button>
    </div>
</template>

<script>
import { buildStall, shade } from './stallTheme';

const DEVICES = { mobile: { w: 390, h: 844 }, tablet: { w: 768, h: 1024 }, web: { w: 1440, h: 900 } };
const ICONS = {
    coupon: 'M -10 -6 H 10 V -2 A 2 2 0 0 0 10 2 V 6 H -10 V 2 A 2 2 0 0 0 -10 -2 Z M -3 -6 V 6',
    wallet: 'M -10 -6 H 7 A 3 3 0 0 1 10 -3 V 6 A 3 3 0 0 1 7 9 H -10 Z M 3 0 H 10 V 4 H 3 Z M -10 -6 L 4 -10 L 6 -6',
    tryagain: 'M -9 0 A 9 9 0 1 0 9 0 A 9 9 0 1 0 -9 0 M -4 5 Q 0 1 4 5 M -3.5 -3 H -3.4 M 3.5 -3 H 3.6',
    coin: 'M -8 -4 A 8 4 0 1 0 8 -4 A 8 4 0 1 0 -8 -4 M -8 -4 V 3 A 8 4 0 0 0 8 3 V -4 M -8 0 A 8 4 0 0 0 8 0',
};
const TYPE_ICON = { wallet: 'wallet', promo_code: 'coupon', cashback: 'coin', none: 'tryagain' };
const BARS = [2, 1, 3, 1, 1, 2, 4, 1, 2, 1, 3, 2, 1, 1, 4, 2, 1, 3, 1, 2, 2, 1, 3, 1, 1, 4, 1, 2, 3, 1];
const pt = (r, deg) => { const a = deg * Math.PI / 180; return [+(r * Math.cos(a)).toFixed(2), +(r * Math.sin(a)).toFixed(2)]; };
let n = 0;

export default {
    name: 'StallPreview',
    props: {
        palette: { type: Object, required: true },           // primary 50-950
        colors: { type: Object, default: () => ({}) },       // admin overrides per part (see buildStall)
        segmentColors: { type: Array, default: null },       // each segment's own colour ("Pick each"); null = from the design
        rim: { type: String, default: 'pegs' },
        dark: Boolean,                                       // the customer app's dark mode
        device: { type: String, default: 'mobile' },         // mobile | tablet | web
        segments: { type: Array, default: () => [] },        // [{ label, reward_type, value }] in wheel order
        title: String, subtitle: String, buttonText: String,
        spinsPerDay: { type: Number, default: 1 },
        spinSeconds: { type: Number, default: 5 },
        effects: { type: Object, default: () => ({}) },      // spin_effect, tag_effect, idle_effect, button_effect, reveal_effect
        confetti: { type: Boolean, default: true },
        codePrefix: { type: String, default: 'SPIN' },
        currency: { type: String, default: '' },
    },
    emits: ['spin', 'done'],
    data() { return { uid: 'sp' + (++n) + '-', avail: 390, rot: 0, idle: 0, tagKick: 0, duration: 0, spinning: false, used: 0, balance: 0, won: null, code: '',
        reduce: !!(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) }; },
    computed: {
        c() {
            const c = buildStall(this.palette, this.rim, this.dark, Math.max(this.segments.length, 1), this.colors);
            return this.segmentColors ? { ...c, segs: this.segmentColors } : c;
        },
        dev() { return DEVICES[this.device] || DEVICES.mobile; },
        scale() { return Math.min(1, this.avail / this.dev.w); },
        frameStyle() { return { width: Math.round(this.dev.w * this.scale) + 'px', height: Math.round(this.dev.h * this.scale) + 'px', borderRadius: Math.round({ mobile: 36, tablet: 28, web: 12 }[this.device] * this.scale) + 'px' }; },
        screenStyle() { return { width: this.dev.w + 'px', height: this.dev.h + 'px', transform: `scale(${this.scale})`, background: this.c.screen.bg }; },
        tickets() { return this.spinsPerDay > 0 ? Math.min(this.spinsPerDay, 5) : 3; },
        ticketsLeft() { return Math.max(0, this.tickets - this.used); },
        canSpin() { return !this.spinning && this.ticketsLeft > 0 && this.segments.length >= 2; },
        per() { return 360 / Math.max(this.segments.length, 1); },
        slices() {
            const k = this.segments.length, per = this.per;
            return this.segments.map((s, i) => {
                const [x0, y0] = pt(104, -90 - per / 2 + i * per), [x1, y1] = pt(104, -90 + per / 2 + i * per);
                return {
                    d: `M 0 0 L ${x0} ${y0} A 104 104 0 ${per > 180 ? 1 : 0} 1 ${x1} ${y1} Z`, fill: this.c.segs[i],
                    icon: ICONS[TYPE_ICON[s.reward_type] || 'coupon'], itf: `rotate(${i * per} 0 0) translate(0 -84)`, gtf: `rotate(${i * per} 0 0) translate(0 -60)`,
                    lines: this.lines(s.label, k),
                };
            });
        },
        pegs() { return this.segments.map((_, i) => pt(107, -90 - this.per / 2 + i * this.per)); },
        labelPx() { const k = this.segments.length; return k > 10 ? 6 : k > 8 ? 6.5 : 7.5; },
        rimLight() { return shade(this.c.rim, 0.6); },
        rimDark() { return shade(this.c.rim, -0.5); },
        rimFill() { return this.rim === 'metal' ? `url(#${this.uid}mt)` : this.rim === 'candy' ? this.c.rim : `url(#${this.uid}gl)`; },
        highlight() { const [a, b] = pt(113, 200), [x, y] = pt(113, 285); return `M ${a} ${b} A 113 113 0 0 1 ${x} ${y}`; },
        candyDash() { const s = (2 * Math.PI * 113 / 48).toFixed(2); return s + ' ' + s; },
        stripes() {
            return Array.from({ length: 8 }, (_, i) => { const x = i * 43; return { x, fill: this.c.stripes[i % 2], scallop: `M ${x} 54 A 21.5 21.5 0 0 0 ${x + 43} 54 Z`, shadow: `M ${x} 58 A 21.5 21.5 0 0 0 ${x + 43} 58 Z` }; });
        },
        fx() { return { spin_effect: 'smooth', tag_effect: 'swing', idle_effect: 'sway', button_effect: 'pulse', reveal_effect: 'slide',
            button_radius: 14, button_corners: null, button_width: 100, ...(this.effects || {}) }; },
        /** Spin / Collect button: corner radius (one for all, or one per corner; 0 square, 28 pill) and width (40-100 %, centred). */
        btnShape() {
            const r = Math.max(0, Math.min(28, Number(this.fx.button_radius) || 0));
            const k = (v) => Math.max(0, Math.min(28, Number(v) || 0)) + 'px';
            const corners = Array.isArray(this.fx.button_corners) && this.fx.button_corners.length === 4 ? this.fx.button_corners.map(k).join(' ') : `${r}px`;
            const radius = corners;
            const w = Math.max(40, Math.min(100, Number(this.fx.button_width) || 100));
            return { borderRadius: radius, width: w + '%', marginLeft: 'auto', marginRight: 'auto' };
        },
        rotStyle() {
            const ease = this.fx.spin_effect === 'bounce' ? 'cubic-bezier(0.2, 0.85, 0.25, 1.08)' : 'cubic-bezier(0.12, 0.7, 0.1, 1)';
            return { transform: `rotate(${this.rot + this.idle}deg)`, transition: this.duration ? `transform ${this.duration}s ${ease}` : 'none' };
        },
        /** Price tag: its waiting animation, a fast swing while spinning, or a click per passing segment ("Peg ticks"). */
        tagClass() {
            if (this.reduce) return '';
            if (this.spinning) return this.fx.spin_effect === 'ticks' ? 'sp-tag-kick' : 'sp-tag-swing-fast';
            return this.fx.tag_effect === 'none' ? '' : 'sp-tag-' + this.fx.tag_effect;
        },
        tagStyle() { return this.spinning && this.fx.spin_effect === 'ticks' ? { transform: `rotate(${this.tagKick}deg)` } : {}; },
        confettiPieces() {
            const cols = [this.c.tag, this.c.strong, this.c.bulb, this.c.sign, '#ffffff'];
            return Array.from({ length: 36 }, (_, i) => ({ left: ((i * 37) % 100) + '%', background: cols[i % cols.length],
                animationDelay: ((i * 53) % 60) / 100 + 's', animationDuration: 1.6 + ((i * 29) % 9) / 10 + 's', transform: `rotate(${(i * 47) % 360}deg)` }));
        },
        bars() { let x = 0; return BARS.map(w => { const r = [x, w * 1.3]; x += w * 1.3 + 2.4; return r; }); },
        today() { return new Date().toLocaleDateString(undefined, { day: '2-digit', month: '2-digit', year: 'numeric' }); },
        ariaLabel() { return (this.title || 'Wheel') + ': ' + this.segments.map(s => s.label).join(', '); },
    },
    watch: {
        spinsPerDay() { this.reset(); },
    },
    mounted() {
        this.loop();
        this.measure();
        if (window.ResizeObserver) { this.ro = new ResizeObserver(() => this.measure()); this.ro.observe(this.$refs.box); }
    },
    beforeUnmount() { if (this.ro) this.ro.disconnect(); clearTimeout(this.tm); clearTimeout(this.kt); cancelAnimationFrame(this.raf); },
    methods: {
        tr(k, fallback) { const v = this.__ ? this.__(k) : k; return v && v !== k ? v : fallback; },
        measure() { if (this.$refs.box) this.avail = Math.max(200, this.$refs.box.clientWidth); },
        blk(level) { return { background: level === 2 ? this.c.screen.block2 : this.c.screen.block }; },
        ring(count, r, offset) { return Array.from({ length: count }, (_, i) => pt(r, i * 360 / count + offset)); },
        lines(label, k) {
            const max = k > 8 ? 10 : 12;
            const w = String(label || '').toUpperCase().split(/\s+/).filter(Boolean);
            const cut = (s) => (s.length > max ? s.slice(0, max - 1) + '…' : s);
            if (w.length < 2) return [{ t: cut(w[0] || '…'), dy: 0 }];
            const half = Math.ceil(w.length / 2);
            return [{ t: cut(w.slice(0, half).join(' ')), dy: -4 }, { t: cut(w.slice(half).join(' ')), dy: 10 }];
        },
        zig(top) { let d = top ? 'M 0 10' : 'M 0 0'; for (let x = 0; x < 312; x += 12) d += top ? ` L ${x + 6} 0 L ${x + 12} 10` : ` L ${x + 6} 10 L ${x + 12} 0`; return d + ' Z'; },
        note(s) {
            return {
                wallet: this.tr('stall_note_wallet', 'Added to your wallet. Spend it on any order.'),
                promo_code: this.tr('stall_note_promo', 'Saved to My coupons. Use it on your next order.'),
                cashback: this.tr('stall_note_cashback', 'Your cashback code is saved to My coupons.'),
            }[s.reward_type] || this.tr('stall_note_none', 'No deal this time. Your next ticket could be lucky.');
        },
        /**
         * One animation loop: the waiting wheel (sway / slow turn) and, during a "Peg ticks" spin, a tag click each
         * time a segment boundary passes the tag (read from the wheel's current, transitioning angle).
         */
        loop() {
            const step = (t) => {
                this.raf = requestAnimationFrame(step);
                if (this.reduce) { this.idle = 0; return; }
                if (!this.spinning) {
                    if (this.fx.idle_effect === 'sway') this.idle = Math.sin(t / 650) * 5;
                    else { this.idle = 0; if (this.fx.idle_effect === 'turn') this.rot += 0.08; }
                    return;
                }
                if (this.fx.spin_effect !== 'ticks' || !this.$refs.rotG) return;
                const m = /matrix\(([^,]+),\s*([^,]+)/.exec(getComputedStyle(this.$refs.rotG).transform || '');
                if (!m) return;
                const seg = Math.floor(((Math.atan2(+m[2], +m[1]) * 180 / Math.PI) + 360 + this.per / 2) / this.per);
                if (seg !== this.lastSeg) {
                    this.lastSeg = seg;
                    this.tagKick = -16;
                    clearTimeout(this.kt);
                    this.kt = setTimeout(() => { this.tagKick = 0; }, 70);
                }
            };
            this.raf = requestAnimationFrame(step);
        },
        /** Turn the wheel so segment `index` stops under the price tag on the right (as the apps do with segment_index). */
        spinTo(index) {
            const k = this.segments.length;
            if (k < 2 || !this.canSpin) return;
            const reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            const jitter = (Math.random() - 0.5) * this.per * 0.5;
            const target = 90 - index * this.per + jitter;
            const now = ((this.rot % 360) + 360) % 360;
            const delta = (((target - now) % 360) + 360) % 360;
            this.duration = reduce ? 0.6 : this.spinSeconds;
            this.idle = 0;
            this.lastSeg = null;
            this.spinning = true;
            this.won = null;
            this.rot += (reduce ? 360 : 360 * 6) + delta;
            clearTimeout(this.tm);
            this.tm = setTimeout(() => {
                const s = this.segments[index];
                this.spinning = false;
                this.duration = 0;
                this.tagKick = 0;
                this.used++;
                if (s.reward_type === 'wallet') this.balance = Math.round((this.balance + Number(s.value || 0)) * 100) / 100;
                this.code = (this.codePrefix || 'SPIN') + '-' + (1000 + Math.floor(Math.random() * 9000));
                this.won = s;
                this.$emit('done', index);
            }, this.duration * 1000 + 50);
        },
        reset() { clearTimeout(this.tm); this.used = 0; this.balance = 0; this.won = null; this.spinning = false; },
    },
};
</script>

<style scoped>
.sp { width: 100%; display: flex; flex-direction: column; align-items: center; gap: 6px; }
.sp-frame { position: relative; overflow: hidden; flex: none; border: 1px solid var(--ui-border-strong); box-shadow: 0 16px 36px rgba(0, 0, 0, 0.18); }
.sp-screen { position: absolute; left: 0; top: 0; transform-origin: 0 0; overflow: hidden; }
.sp-page { position: absolute; inset: 0; display: flex; flex-direction: column; }
.sp-page i, .sp-page b { display: block; }
.sp-page-mobile { padding: 18px; gap: 12px; }
.sp-page-mobile .b-bar { height: 34px; border-radius: 8px; }
.sp-page-mobile .b-row4 { display: grid; grid-template-columns: repeat(4, 1fr); gap: 10px; }
.sp-page-mobile .b-row4 i { height: 70px; border-radius: 10px; }
.sp-page-mobile .b-hero { height: 200px; border-radius: 14px; }
.sp-page-mobile .b-card { height: 140px; border-radius: 14px; }
.sp-page-tablet { padding: 24px; gap: 16px; }
.sp-page-tablet .b-bar { height: 48px; border-radius: 10px; }
.sp-page-tablet .b-row6 { display: grid; grid-template-columns: repeat(6, 1fr); gap: 12px; }
.sp-page-tablet .b-row6 i { height: 84px; border-radius: 12px; }
.sp-page-tablet .b-hero { height: 280px; border-radius: 16px; }
.sp-page-tablet .b-grid2 { display: grid; grid-template-columns: repeat(2, 1fr); gap: 16px; }
.sp-page-tablet .b-grid2 i { height: 220px; border-radius: 14px; }
.sp-page-web .b-chrome { height: 36px; display: flex; align-items: center; gap: 8px; padding: 0 16px; }
.sp-page-web .b-chrome i { width: 12px; height: 12px; border-radius: 50%; }
.sp-page-web .b-chrome b { margin-left: 16px; width: 420px; height: 20px; border-radius: 6px; }
.sp-page-web .b-nav { height: 72px; display: flex; align-items: center; gap: 28px; padding: 0 64px; border-bottom: 1px solid; }
.sp-page-web .b-nav i { width: 120px; height: 28px; border-radius: 6px; }
.sp-page-web .b-nav b { flex: 1; height: 40px; border-radius: 8px; }
.sp-page-web .b-nav .b-links { width: 220px; height: 20px; }
.sp-page-web .b-body { padding: 28px 64px; display: flex; flex-direction: column; gap: 24px; }
.sp-page-web .b-hero { height: 300px; border-radius: 18px; }
.sp-page-web .b-row5 { display: grid; grid-template-columns: repeat(5, 1fr); gap: 20px; }
.sp-page-web .b-row5 i { height: 260px; border-radius: 14px; }
.sp-scrim { position: absolute; inset: 0; background: rgba(10, 10, 10, 0.58); }
.sp-stage { position: absolute; inset: 0; display: flex; flex-direction: column; align-items: center; justify-content: center; padding-bottom: 20px; }
.sp-stage.is-top { justify-content: flex-start; padding: 70px 0 0; }
.sp-close { position: absolute; top: 16px; right: 16px; width: 44px; height: 44px; border-radius: 50%; border: 1px solid rgba(255, 255, 255, 0.5); background: rgba(0, 0, 0, 0.35); display: flex; align-items: center; justify-content: center; }
.sp-stall { width: 344px; }
.sp-awning { display: block; overflow: visible; }
.sp-board { margin: -8px 6px 0; padding: 26px 18px 18px; border: 3px solid; border-top: 0; border-radius: 0 0 26px 26px; display: flex; flex-direction: column; align-items: center; gap: 10px; box-shadow: 0 16px 32px rgba(0, 0, 0, 0.35); }
.sp-head { display: flex; flex-direction: column; align-items: center; gap: 4px; text-align: center; }
.sp-sign { padding: 4px 16px 6px; border-radius: 10px; font-size: 24px; font-weight: 800; transform: rotate(-2deg); box-shadow: 0 3px 0 rgba(0, 0, 0, 0.25); max-width: 290px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.sp-sub { font-size: 13px; font-weight: 700; }
.sp-wheel { position: relative; width: 262px; }
.sp-svg { display: block; overflow: visible; }
.sp-rot { transform-origin: 0 0; }
.sp-label { letter-spacing: 0.2px; }
.sp-tag { position: absolute; left: 238px; top: 54px; overflow: visible; }
.sp-tag > g { transform-origin: 70px 0; }
.sp-tag-swing { animation: sp-swing 2.4s ease-in-out infinite; }
.sp-tag-swing-fast { animation: sp-swing 0.25s ease-in-out infinite; }
.sp-tag-wiggle { animation: sp-wiggle 2.2s ease-in-out infinite; }
.sp-tag-bounce { animation: sp-bounce 1.4s ease-in-out infinite; }
.sp-tag-glow { animation: sp-glow 1.6s ease-in-out infinite; }
.sp-tag-kick { transition: transform 0.12s ease-out; }
.sp-tickets { display: flex; gap: 8px; flex-wrap: wrap; justify-content: center; }
/* Spin button: a softly raised key. A darker base (the 4px lip) sits under the cap; pressing pushes the cap down onto it,
   and it stays down while the wheel spins. Every shade comes from the stall colour (--k), so module / custom colours follow. */
.sp-btn { --k: #ff9900; --lip: color-mix(in srgb, var(--k) 65%, #000000);
    position: relative; overflow: hidden; display: flex; align-items: center; justify-content: center; gap: 8px;
    width: 100%; min-height: 50px; margin-bottom: 4px; border: 0; border-radius: 14px; cursor: pointer;
    font-size: 18px; font-weight: 800; letter-spacing: 0.03em;
    background-color: var(--k);
    background-image: linear-gradient(180deg, color-mix(in srgb, var(--k) 90%, #ffffff), var(--k));
    box-shadow: 0 4px 0 var(--lip), 0 6px 12px -6px rgba(0, 0, 0, 0.3), inset 0 1px 0 rgba(255, 255, 255, 0.25);
    transform: translateY(0); transition: transform 0.09s ease, box-shadow 0.09s ease, filter 0.2s ease; }
.sp-btn-ico { width: 18px; height: 18px; flex: 0 0 auto; }
.sp-btn.is-pressed .sp-btn-ico { animation: sp-turn 0.8s linear infinite; }
.sp-btn:hover:not(:disabled) { filter: brightness(1.04); }
.sp-btn:active:not(:disabled), .sp-btn.is-pressed { transform: translateY(3px); box-shadow: 0 1px 0 var(--lip), 0 2px 4px -2px rgba(0, 0, 0, 0.25), inset 0 1px 2px rgba(0, 0, 0, 0.12); }
.sp-btn.is-pressed { opacity: 1; cursor: progress; }
.sp-btn:disabled:not(.is-pressed) { cursor: not-allowed; filter: grayscale(0.5); opacity: 0.7; }
.sp-btn:focus-visible { outline: 3px solid #ffffff; outline-offset: 2px; }
.sp-basket { margin-top: 16px; display: flex; align-items: center; gap: 10px; padding: 8px 16px 8px 10px; border-radius: 999px; background: rgba(255, 255, 255, 0.12); border: 1px solid rgba(255, 255, 255, 0.35); }
.sp-basket-ic { width: 36px; height: 36px; border-radius: 50%; display: flex; align-items: center; justify-content: center; }
.sp-basket-t { display: flex; flex-direction: column; line-height: 1.15; }
.sp-basket-t small { font-size: 11px; font-weight: 800; letter-spacing: 0.14em; color: #d7d7d7; }
.sp-basket-t b { font-size: 19px; color: #ffffff; font-variant-numeric: tabular-nums; }
.sp-receipt-wrap { position: absolute; inset: 0; background: rgba(0, 0, 0, 0.35); display: flex; align-items: center; justify-content: center; }
.sp-receipt-wrap.is-bottom { align-items: flex-end; padding-bottom: 26px; }
.sp-receipt { width: 312px; filter: drop-shadow(0 14px 24px rgba(0, 0, 0, 0.45)); }
.sp-receipt > svg { display: block; }
.sp-receipt-body { padding: 10px 22px 16px; display: flex; flex-direction: column; gap: 8px; font-family: var(--bs-font-monospace, monospace); }
.rc-top { display: flex; justify-content: space-between; font-size: 11px; }
.rc-line { border-top: 2px dashed; }
.rc-kicker { font-size: 12px; font-weight: 700; }
.rc-prize { font-family: inherit; font-size: 28px; font-weight: 800; line-height: 1.05; }
.rc-note { font-size: 12px; line-height: 1.5; }
.rc-foot { display: flex; justify-content: space-between; align-items: flex-end; gap: 12px; }
.rc-foot > span { display: flex; flex-direction: column; font-size: 11px; }
.rc-foot b { font-size: 15px; letter-spacing: 0.08em; }
.sp-blink-a, .sp-blink-b { animation: sp-blink 1s steps(1) infinite; }
.sp-blink-b { animation-delay: 0.5s; }
.sp-reset { padding: 0; font-size: 0.8rem; }
@keyframes sp-blink { 50% { opacity: 0.2; } }
.sp-btn-pulse { animation: sp-pulse 1.6s ease-in-out infinite; }
.sp-btn-shine::after { content: ''; position: absolute; top: 0; bottom: 0; left: -40%; width: 30%; background: linear-gradient(100deg, transparent, rgba(255, 255, 255, 0.55), transparent); transform: skewX(-20deg); animation: sp-shine 2.4s ease-in-out infinite; }
.sp-reveal-slide { animation: sp-up 0.45s cubic-bezier(0.2, 0.8, 0.2, 1); }
.sp-reveal-pop { animation: sp-pop 0.4s cubic-bezier(0.2, 1.4, 0.4, 1); }
.sp-confetti { position: absolute; inset: 0; overflow: hidden; pointer-events: none; z-index: 2; }
.sp-confetti i { position: absolute; top: -20px; width: 9px; height: 14px; border-radius: 2px; animation: sp-fall 2s ease-in forwards; }
.sp-receipt-wrap { z-index: 1; }
@keyframes sp-swing { 0%, 100% { transform: rotate(0); } 50% { transform: rotate(-6deg); } }
@keyframes sp-wiggle { 0%, 70%, 100% { transform: rotate(0); } 75% { transform: rotate(-10deg); } 80% { transform: rotate(8deg); } 85% { transform: rotate(-6deg); } 90% { transform: rotate(4deg); } }
@keyframes sp-bounce { 0%, 100% { transform: translateY(0); } 50% { transform: translateY(-8px); } }
@keyframes sp-glow { 0%, 100% { filter: drop-shadow(0 0 0 rgba(255, 255, 255, 0)); } 50% { filter: drop-shadow(0 0 7px rgba(255, 255, 255, 0.95)); } }
@keyframes sp-pulse { 0%, 100% { filter: drop-shadow(0 0 0 transparent); } 50% { filter: drop-shadow(0 0 6px color-mix(in srgb, var(--k) 55%, transparent)); } }
@keyframes sp-turn { to { transform: rotate(360deg); } }
@keyframes sp-shine { 0% { left: -40%; } 60%, 100% { left: 130%; } }
@keyframes sp-up { from { transform: translateY(110%); } to { transform: translateY(0); } }
@keyframes sp-pop { from { transform: scale(0.6); opacity: 0; } to { transform: scale(1); opacity: 1; } }
@keyframes sp-fall { to { transform: translateY(1100px) rotate(540deg); opacity: 0.9; } }
@media (prefers-reduced-motion: reduce) {
    .sp-blink-a, .sp-blink-b, .sp-receipt, .sp-tag-swing, .sp-tag-swing-fast, .sp-tag-wiggle, .sp-tag-bounce, .sp-tag-glow, .sp-btn-pulse, .sp-btn-shine::after, .sp-btn-ico { animation: none !important; }
    .sp-btn { transition: none; }
}
</style>
