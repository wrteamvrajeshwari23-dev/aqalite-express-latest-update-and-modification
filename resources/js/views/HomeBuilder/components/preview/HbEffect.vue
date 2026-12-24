<template>
    <div v-if="effect && effect !== 'none'" class="hb-fx" :class="line ? ['is-line', lineClass, corner ? 'is-corner' : 'path-' + path] : ['is-' + effect]" :style="rootStyle" aria-hidden="true">
        <template v-if="effect === 'waves'">
            <span class="hb-fx-wave"></span><span class="hb-fx-wave is-back"></span>
        </template>
        <DotsEffect v-if="effect === 'dots'" :key="intensity" :color="color" :gap="gap" />
        <!-- The key restarts the show when a setting changes. -->
        <FireworksEffect v-if="effect === 'fireworks'" :key="intensity + color" :color="color" :factor="factor" :intensity="intensity" :tall="tall" />
        <i v-for="p in pieces" :key="p.key" :style="p.style"></i>
    </div>
</template>

<script>
import DotsEffect from './DotsEffect.vue';
import FireworksEffect from './FireworksEffect.vue';

const COUNTS = { particles: 22, snow: 26, confetti: 24, bubbles: 14, sparkles: 16 };
const AMOUNT = { few: 0.5, normal: 1, many: 1.8 };
const DOT_GAP = { few: 15, normal: 10, many: 7 };
const LINE_COUNT = { single: 1, few: 2, normal: 4, many: 7 };
const CONFETTI = ['#ef4444', '#f59e0b', '#22c55e', '#3b82f6', '#a855f7', '#ec4899'];
const SPEED = { slow: 1.8, normal: 1, fast: 0.55 };
// Smallest and largest piece (px) and the time (s) a far piece takes, per effect.
const SIZES = { particles: [5, 12], snow: [3, 9], confetti: [4, 7], bubbles: [6, 20], sparkles: [9, 20] };
const TIMES = { particles: 8, snow: 10, confetti: 7, bubbles: 10, sparkles: 4 };
// Fixed pseudo-random spread, so the pieces do not jump on every re-render.
const rnd = (i, salt) => { const x = Math.sin(i * 127.1 + salt * 311.7) * 43758.5453; return x - Math.floor(x); };

export default {
    name: 'HbEffect',
    components: { DotsEffect, FireworksEffect },
    props: {
        effect: { type: String, default: 'none' },
        color: { type: String, default: '' },
        speed: { type: String, default: 'normal' },
        intensity: { type: String, default: 'normal' },
        image: { type: String, default: '' },
        direction: { type: String, default: 'down' },
        position: { type: String, default: '' },
        path: { type: String, default: 'straight' },
        // A whole screen instead of a header or section: more pieces, longer way to travel.
        tall: { type: Boolean, default: false },
    },
    computed: {
        gap() { return DOT_GAP[this.intensity] || DOT_GAP.normal; },
        factor() { return SPEED[this.speed] || 1; },
        rootStyle() {
            const style = { '--fx': this.color || 'currentColor', '--fx-time': this.factor };
            // Falling pictures can be kept to one half of the area.
            const band = { top: ['0', '45%'], middle: ['25%', '25%'], bottom: ['45%', '0'] }[this.position];
            if (band && this.effect === 'image' && !this.line) [style.top, style.bottom] = band;
            return style;
        },
        corner() { return this.lineClass?.startsWith('to-c'); },
        // Own image moving sideways or corner to corner instead of falling.
        line() { return this.effect === 'image' && !!this.lineClass; },
        lineClass() {
            return { left_to_right: 'to-right', right_to_left: 'to-left', back_and_forth: 'to-both',
                bottom_left_to_top_right: 'to-c-ne', bottom_right_to_top_left: 'to-c-nw', top_left_to_bottom_right: 'to-c-se', top_right_to_bottom_left: 'to-c-sw' }[this.direction];
        },
        pieces() {
            if (this.line) {
                const count = LINE_COUNT[this.intensity] || LINE_COUNT.normal;
                return Array.from({ length: count }, (_, i) => this.runner(i, count));
            }
            if (this.effect === 'image') {
                const count = (LINE_COUNT[this.intensity] || LINE_COUNT.normal) * (this.tall && this.intensity !== 'single' ? 2 : 1);
                return Array.from({ length: count }, (_, i) => this.piece(i, count));
            }
            const count = this.intensity === 'single' && COUNTS[this.effect] ? 1
                : Math.round((COUNTS[this.effect] || 0) * (AMOUNT[this.intensity] || 1) * (this.tall ? 2 : 1));
            return Array.from({ length: count }, (_, i) => this.piece(i, count));
        },
    },
    methods: {
        // Evenly spaced along one line, same size and speed.
        runner(i, count) {
            const size = count === 1 ? 54 : 32;
            // Twice as wide as high, so wide pictures (a sleigh, a bike) are not shrunk.
            const width = size * 2;
            const duration = 9 * this.factor;
            const top = { top: this.path === 'straight' ? '8px' : '28px', middle: `calc(50% - ${size / 2}px)`, bottom: `calc(100% - ${size + (this.path === 'wave' ? 20 : 6)}px)` };
            return {
                key: this.direction + count + '-' + i,
                style: {
                    top: top[this.position] || top.bottom,
                    width: width + 'px', height: size + 'px',
                    '--w': width + 'px',
                    // Corner to corner: a header is wide and flat, a whole screen is steep.
                    '--tilt': (this.tall ? 55 : 20) + 'deg', '--h': size + 'px',
                    '--run': duration + 's',
                    '--delay': (-i / count * duration) + 's',
                    backgroundImage: `url("${this.image}")`,
                },
            };
        },
        // depth: 0 = far (small, faint, slow), 1 = near. Gives the layer a sense of space.
        piece(i, count) {
            const type = this.effect;
            // A single piece is the near, large one.
            const depth = count === 1 ? 1.6 : rnd(i, 3);
            const [min, max] = SIZES[type] || [0, 0];
            const size = min + depth * (max - min);
            const duration = ((TIMES[type] || 9) - depth * (TIMES[type] || 9) * 0.4 + rnd(i, 4) * 2) * this.factor * (this.tall ? 1.8 : 1);
            const sway = (2.5 + rnd(i, 6) * 2.5) * this.factor;
            const style = {
                // One slot per piece with some jitter: even spread, no clumps.
                left: ((i + rnd(i, 1)) / count * 100) + '%',
                top: (rnd(i, 2) * 90) + '%',
                width: size + 'px', height: size + 'px',
                animationDuration: `${duration}s, ${sway}s`,
                animationDelay: `${-rnd(i, 5) * duration}s, ${-rnd(i, 7) * sway}s`,
                '--o': Math.min(1, 0.45 + depth * 0.5).toFixed(2),
                '--sway': (6 + depth * 12) * (rnd(i, 8) > 0.5 ? 1 : -1) + 'px',
                '--turn': (rnd(i, 9) > 0.5 ? 1 : -1) * (360 + rnd(i, 10) * 360) + 'deg',
            };
            if (type === 'snow' && depth < 0.35) style.filter = 'blur(1px)';
            if (type === 'confetti') {
                style.height = (size * (i % 3 === 0 ? 1 : 1.8)) + 'px';
                if (i % 3 === 0) style.borderRadius = '50%';
                if (!this.color) style.background = CONFETTI[i % CONFETTI.length];
            }
            if (type === 'image') {
                // Same count, size and strength in every movement as in the sideways ones.
                const high = this.intensity === 'single' ? 54 : 32;
                const time = 9 * this.factor * (this.tall ? 1.8 : 1);
                // Evenly spaced in time and height, so a few pictures never bunch up or all hide at once.
                const delay = `${-(i + 0.5) / count * time}s`;
                style.height = high + 'px';
                style['--o'] = 1;
                style.top = ((i + 0.5) / count * 70) + '%';
                style.animationDuration = `${time}s, ${sway}s`;
                style.animationDelay = `${delay}, ${-rnd(i, 7) * sway}s`;
                style.backgroundImage = `url("${this.image}")`;
                style.width = (high * 2) + 'px'; // room for wide pictures; square ones keep their size
            }
            return { key: type + i, style };
        },
    },
};
</script>

<style scoped>
.hb-fx { position: absolute; inset: 0; overflow: hidden; border-radius: inherit; pointer-events: none; z-index: 1; }
.hb-fx i { position: absolute; display: block; border-radius: 50%; background: var(--fx); opacity: var(--o); }

/* Falling and rising pieces fade in and out at the edges instead of popping. */
.is-snow, .is-confetti, .is-image, .is-bubbles {
    -webkit-mask-image: linear-gradient(transparent, #000 14%, #000 84%, transparent);
    mask-image: linear-gradient(transparent, #000 14%, #000 84%, transparent);
}

.is-particles i { background: radial-gradient(circle, var(--fx) 0 35%, color-mix(in srgb, var(--fx) 35%, transparent) 55%, transparent 72%); animation-name: fx-float, fx-sway; animation-timing-function: ease-in-out; animation-iteration-count: infinite; }
.is-snow i { background: radial-gradient(circle, var(--fx) 0 45%, transparent 72%); animation-name: fx-fall, fx-sway; animation-timing-function: linear, ease-in-out; animation-iteration-count: infinite; }
.is-confetti i { border-radius: 1px; animation-name: fx-fall, fx-flip; animation-timing-function: linear; animation-iteration-count: infinite; }
.is-image i { border-radius: 0; background-color: transparent; background-position: center; background-size: contain; background-repeat: no-repeat; animation-name: fx-fall, fx-rock; animation-timing-function: linear, ease-in-out; animation-iteration-count: infinite; }
.is-line i { border-radius: 0; opacity: 1; background-color: transparent; background-position: center; background-size: contain; background-repeat: no-repeat; animation: var(--run) linear var(--delay) infinite; }
.hb-fx.is-line.to-right i { animation-name: fx-ltr; }
.hb-fx.is-line.to-left i { animation-name: fx-rtl; }
.hb-fx.is-line.to-both i { animation-name: fx-bounce; animation-duration: calc(var(--run) * 2); }
.hb-fx.is-line.path-wave i, .hb-fx.is-line.path-bounce i { animation-duration: var(--run), 1.6s; animation-delay: var(--delay), var(--delay); animation-timing-function: linear, ease-in-out; }
.hb-fx.is-line.path-bounce i { animation-duration: var(--run), .8s; animation-timing-function: linear, cubic-bezier(.3, .7, .6, 1); }
.hb-fx.is-line.to-right.path-wave i { animation-name: fx-ltr, fx-weave; }
.hb-fx.is-line.to-left.path-wave i { animation-name: fx-rtl, fx-weave; }
.hb-fx.is-line.to-both.path-wave i { animation-name: fx-bounce, fx-weave; animation-duration: calc(var(--run) * 2), 1.6s; }
.hb-fx.is-line.to-right.path-bounce i { animation-name: fx-ltr, fx-hop; }
.hb-fx.is-line.to-left.path-bounce i { animation-name: fx-rtl, fx-hop; }
.hb-fx.is-line.to-both.path-bounce i { animation-name: fx-bounce, fx-hop; animation-duration: calc(var(--run) * 2), .8s; }
.hb-fx.is-line.to-c-ne i { animation-name: fx-c-ne; rotate: calc(-1 * var(--tilt)); }
.hb-fx.is-line.to-c-nw i { animation-name: fx-c-nw; rotate: var(--tilt); scale: -1 1; }
.hb-fx.is-line.to-c-se i { animation-name: fx-c-se; rotate: var(--tilt); }
.hb-fx.is-line.to-c-sw i { animation-name: fx-c-sw; rotate: calc(-1 * var(--tilt)); scale: -1 1; }
.is-bubbles i { background: radial-gradient(circle at 32% 30%, color-mix(in srgb, var(--fx) 75%, transparent) 0 8%, color-mix(in srgb, var(--fx) 10%, transparent) 30%, color-mix(in srgb, var(--fx) 22%, transparent) 100%); border: 1px solid color-mix(in srgb, var(--fx) 55%, transparent); animation-name: fx-rise, fx-sway; animation-timing-function: linear, ease-in-out; animation-iteration-count: infinite; }
.is-sparkles i { border-radius: 0; clip-path: polygon(50% 0, 61% 39%, 100% 50%, 61% 61%, 50% 100%, 39% 61%, 0 50%, 39% 39%); animation-name: fx-twinkle, fx-sway; animation-timing-function: ease-in-out; animation-iteration-count: infinite; }
.is-gradient { background: linear-gradient(115deg, transparent 25%, color-mix(in srgb, var(--fx) 10%, transparent) 38%, color-mix(in srgb, var(--fx) 24%, transparent) 46%, color-mix(in srgb, var(--fx) 10%, transparent) 54%, transparent 68%); background-size: 280% 100%; animation: fx-sweep calc(7s * var(--fx-time)) ease-in-out infinite; }
.hb-fx-wave { position: absolute; inset-inline: 0; bottom: 0; height: 30px; background: linear-gradient(color-mix(in srgb, var(--fx) 26%, transparent), color-mix(in srgb, var(--fx) 12%, transparent));
    -webkit-mask: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 160 30' preserveAspectRatio='none'%3E%3Cpath d='M0 15C40 0 40 0 80 15S120 30 160 15V30H0Z'/%3E%3C/svg%3E") repeat-x 0 0 / 160px 100%;
    mask: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 160 30' preserveAspectRatio='none'%3E%3Cpath d='M0 15C40 0 40 0 80 15S120 30 160 15V30H0Z'/%3E%3C/svg%3E") repeat-x 0 0 / 160px 100%;
    animation: fx-wave calc(5s * var(--fx-time)) linear infinite; }
.hb-fx-wave.is-back { height: 42px; opacity: .5; animation-duration: calc(8s * var(--fx-time)); animation-direction: reverse; }

@keyframes fx-ltr { from { left: calc(-1 * var(--w)); } to { left: 100%; } }
@keyframes fx-rtl { from { left: 100%; } to { left: calc(-1 * var(--w)); } }
@keyframes fx-bounce { 0% { left: 0; transform: scaleX(1); } 49.9% { left: calc(100% - var(--w)); transform: scaleX(1); } 50% { left: calc(100% - var(--w)); transform: scaleX(-1); } 99.9% { left: 0; transform: scaleX(-1); } 100% { left: 0; transform: scaleX(1); } }
@keyframes fx-weave { 0%, 100% { translate: 0 -16px; } 50% { translate: 0 16px; } }
@keyframes fx-hop { 0%, 100% { translate: 0 0; } 50% { translate: 0 -20px; } }
@keyframes fx-c-ne { from { left: calc(-1 * var(--w)); top: 100%; } to { left: 100%; top: calc(-1 * var(--h)); } }
@keyframes fx-c-nw { from { left: 100%; top: 100%; } to { left: calc(-1 * var(--w)); top: calc(-1 * var(--h)); } }
@keyframes fx-c-se { from { left: calc(-1 * var(--w)); top: calc(-1 * var(--h)); } to { left: 100%; top: 100%; } }
@keyframes fx-c-sw { from { left: 100%; top: calc(-1 * var(--h)); } to { left: calc(-1 * var(--w)); top: 100%; } }
@keyframes fx-fall { from { top: -12%; } to { top: 106%; } }
@keyframes fx-rise { from { top: 106%; } to { top: -18%; } }
@keyframes fx-sway { 0%, 100% { translate: 0 0; } 50% { translate: var(--sway) 0; } }
@keyframes fx-float { 0%, 100% { transform: translateY(0); opacity: calc(var(--o) * .4); } 50% { transform: translateY(-16px); opacity: var(--o); } }
@keyframes fx-flip { from { transform: rotate3d(1, 1, .6, 0deg); } to { transform: rotate3d(1, 1, .6, var(--turn)); } }
@keyframes fx-rock { 0%, 100% { translate: 0 0; rotate: -14deg; } 50% { translate: var(--sway) 0; rotate: 14deg; } }
@keyframes fx-twinkle { 0%, 100% { opacity: 0; transform: scale(.2) rotate(0); } 50% { opacity: var(--o); transform: scale(1) rotate(45deg); } }
@keyframes fx-sweep { from { background-position: 160% 0; } to { background-position: -60% 0; } }
@keyframes fx-wave { from { -webkit-mask-position: 0 0; mask-position: 0 0; } to { -webkit-mask-position: 160px 0; mask-position: 160px 0; } }

@media (prefers-reduced-motion: reduce) {
    .hb-fx, .hb-fx * { animation: none !important; }
}
</style>
