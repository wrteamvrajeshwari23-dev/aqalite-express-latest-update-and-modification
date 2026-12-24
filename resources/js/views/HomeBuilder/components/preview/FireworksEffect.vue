<template>
    <canvas class="hb-fireworks"></canvas>
</template>

<script>
const PALETTE = ['#ef4444', '#f59e0b', '#22c55e', '#3b82f6', '#a855f7', '#ec4899'];
const ROCKETS = { single: 1, few: 2, normal: 3, many: 5 };
const SHAPES = ['peony', 'ring', 'double', 'willow'];
const pick = (list) => list[Math.floor(Math.random() * list.length)];

// Rockets that rise with a trail and burst into sparks that slow down, fall and fade.
export default {
    name: 'FireworksEffect',
    props: {
        color: { type: String, default: '' },
        factor: { type: Number, default: 1 },
        intensity: { type: String, default: 'normal' },
        tall: { type: Boolean, default: false },
    },
    mounted() {
        this.rockets = [];
        this.sparks = [];
        this.wait = 0;
        this.last = 0;
        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
        this.frame = requestAnimationFrame(this.tick);
    },
    beforeUnmount() {
        cancelAnimationFrame(this.frame);
    },
    methods: {
        tick(now) {
            this.frame = requestAnimationFrame(this.tick);
            // Seconds since the last frame, scaled by the speed setting.
            const dt = Math.min(0.05, (now - (this.last || now)) / 1000) / this.factor;
            this.last = now;
            const canvas = this.$el;
            const w = canvas.clientWidth, h = canvas.clientHeight;
            if (!w || !h) return;
            const ratio = window.devicePixelRatio || 1;
            if (canvas.width !== Math.round(w * ratio) || canvas.height !== Math.round(h * ratio)) {
                canvas.width = Math.round(w * ratio);
                canvas.height = Math.round(h * ratio);
            }
            const ctx = canvas.getContext('2d');
            ctx.setTransform(ratio, 0, 0, ratio, 0, 0);
            ctx.clearRect(0, 0, w, h);
            ctx.lineCap = 'round';
            this.launch(dt, w, h);
            this.rockets = this.rockets.filter((r) => this.rise(ctx, r, dt));
            this.sparks = this.sparks.filter((s) => this.fly(ctx, s, dt));
        },
        launch(dt, w, h) {
            this.wait -= dt;
            if (this.wait > 0) return;
            const count = (ROCKETS[this.intensity] || ROCKETS.normal) * (this.tall && this.intensity !== 'single' ? 2 : 1);
            this.wait = (2.2 / count) * (0.7 + Math.random() * 0.6);
            const peak = h * (0.18 + Math.random() * (this.tall ? 0.4 : 0.22));
            const x = w * (0.1 + Math.random() * 0.8);
            this.rockets.push({ x, from: h, y: h, peak, drift: (Math.random() - 0.5) * 30, age: 0, trail: [],
                color: this.color || pick(PALETTE), reach: Math.min(w * 0.18, h * (this.tall ? 0.14 : 0.42)) });
        },
        rise(ctx, r, dt) {
            r.age += dt;
            const t = Math.min(1, r.age / 0.9);
            r.y = r.from + (r.peak - r.from) * (1 - (1 - t) * (1 - t)); // slows near the top
            r.x += r.drift * dt;
            this.trace(ctx, r, r.color, 2.5, 1, 9);
            if (t < 1) return true;
            this.burst(r);
            return false;
        },
        burst(r) {
            const shape = pick(SHAPES);
            const second = this.color || pick(PALETTE);
            const total = shape === 'ring' ? 32 : 60;
            for (let i = 0; i < total; i++) {
                const angle = (i / total) * Math.PI * 2 + (shape === 'ring' ? 0 : Math.random() * 0.2);
                const inner = shape === 'double' && i % 2;
                const spread = shape === 'ring' ? 1 : inner ? 0.5 : 0.65 + Math.random() * 0.35;
                // With drag 3, a spark travels about speed / 3 before stopping.
                const speed = r.reach * 3 * spread * (shape === 'willow' ? 0.8 : 1);
                this.sparks.push({ x: r.x, y: r.y, vx: Math.cos(angle) * speed, vy: Math.sin(angle) * speed, age: 0, trail: [],
                    life: (shape === 'willow' ? 1.9 : 1.2) * (0.8 + Math.random() * 0.4),
                    gravity: shape === 'willow' ? 130 : 60,
                    length: shape === 'willow' ? 14 : 6,
                    color: inner ? second : r.color });
            }
        },
        fly(ctx, s, dt) {
            s.age += dt;
            if (s.age >= s.life) return false;
            const drag = Math.exp(-3 * dt);
            s.vx *= drag;
            s.vy = s.vy * drag + s.gravity * dt;
            s.x += s.vx * dt;
            s.y += s.vy * dt;
            const left = 1 - s.age / s.life;
            // Twinkle while dying out.
            this.trace(ctx, s, s.color, 2.2, Math.min(1, left * 1.8) * (left < 0.35 && Math.random() < 0.3 ? 0.3 : 1), s.length);
            return true;
        },
        // The head dot and a tail that gets thinner and fainter.
        trace(ctx, p, color, width, alpha, length) {
            p.trail.push([p.x, p.y]);
            if (p.trail.length > length) p.trail.shift();
            ctx.strokeStyle = ctx.fillStyle = color;
            for (let i = 1; i < p.trail.length; i++) {
                const part = i / p.trail.length;
                ctx.globalAlpha = alpha * part * 0.8;
                ctx.lineWidth = width * part;
                ctx.beginPath();
                ctx.moveTo(...p.trail[i - 1]);
                ctx.lineTo(...p.trail[i]);
                ctx.stroke();
            }
            ctx.globalAlpha = alpha;
            ctx.beginPath();
            ctx.arc(p.x, p.y, width * 0.7, 0, Math.PI * 2);
            ctx.fill();
            ctx.globalAlpha = 1;
        },
    },
};
</script>

<style scoped>
.hb-fireworks { position: absolute; inset: 0; width: 100%; height: 100%; }
</style>
