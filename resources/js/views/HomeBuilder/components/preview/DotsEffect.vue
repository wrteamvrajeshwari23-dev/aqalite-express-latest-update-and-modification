<template>
    <canvas class="hb-dots-fx" :style="color ? { color } : null" aria-hidden="true"></canvas>
</template>

<script>
// Plain dot field. Dots move away from the pointer, scatter on a tap / click and spring back.
const REACH = 34;   // pointer push radius (px)
const BURST = 90;   // click scatter radius (px)

export default {
    name: 'DotsEffect',
    props: {
        color: { type: String, default: '' },
        gap: { type: Number, default: 10 },
    },
    mounted() {
        const canvas = this.$el;
        this.dots = [];
        this.rings = [];
        this.pointer = null;
        this.still = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        // The overlay ignores clicks (the preview stays clickable), so the pointer is read from the area under it.
        this.host = canvas.closest('.hb-fx-screen') ? canvas.closest('.hb-device-screen') : canvas.parentElement.parentElement;
        this.host.addEventListener('pointermove', this.onMove, { passive: true });
        this.host.addEventListener('pointerleave', this.onLeave, { passive: true });
        this.host.addEventListener('pointerdown', this.onDown, { passive: true });
        this.observer = new ResizeObserver(this.build);
        this.observer.observe(canvas);
        this.build();
        if (!this.still) this.frame = requestAnimationFrame(this.step);
    },
    beforeUnmount() {
        cancelAnimationFrame(this.frame);
        this.observer.disconnect();
        this.host.removeEventListener('pointermove', this.onMove);
        this.host.removeEventListener('pointerleave', this.onLeave);
        this.host.removeEventListener('pointerdown', this.onDown);
    },
    methods: {
        build() {
            const canvas = this.$el;
            const w = canvas.offsetWidth, h = canvas.offsetHeight;
            const ratio = Math.min(window.devicePixelRatio || 1, 2);
            canvas.width = Math.round(w * ratio);
            canvas.height = Math.round(h * ratio);
            canvas.getContext('2d').setTransform(ratio, 0, 0, ratio, 0, 0);
            const dots = [];
            const gap = this.gap;
            for (let y = gap / 2; y < h; y += gap) {
                for (let x = gap / 2; x < w; x += gap) dots.push({ hx: x, hy: y, x, y, vx: 0, vy: 0 });
            }
            this.dots = dots;
            this.draw(0);
        },
        point(e) {
            const rect = this.$el.getBoundingClientRect();
            // The preview frame may be scaled down.
            const scale = rect.width ? this.$el.offsetWidth / rect.width : 1;
            return { x: (e.clientX - rect.left) * scale, y: (e.clientY - rect.top) * scale };
        },
        onMove(e) { this.pointer = this.point(e); },
        onLeave() { this.pointer = null; },
        onDown(e) {
            if (this.still) return;
            const at = this.point(e);
            this.push(at, BURST, 9);
            this.rings.push({ ...at, born: performance.now() });
        },
        push(at, radius, force) {
            for (const d of this.dots) {
                const dx = d.x - at.x, dy = d.y - at.y;
                const dist = Math.hypot(dx, dy) || 1;
                if (dist > radius) continue;
                const f = (1 - dist / radius) * force;
                d.vx += dx / dist * f;
                d.vy += dy / dist * f;
            }
        },
        step(now) {
            if (this.pointer) this.push(this.pointer, REACH, 0.9);
            for (const d of this.dots) {
                d.vx = (d.vx + (d.hx - d.x) * 0.045) * 0.84;
                d.vy = (d.vy + (d.hy - d.y) * 0.045) * 0.84;
                d.x += d.vx;
                d.y += d.vy;
            }
            this.draw(now);
            this.frame = requestAnimationFrame(this.step);
        },
        draw(now) {
            const canvas = this.$el;
            const ctx = canvas.getContext('2d');
            const color = getComputedStyle(canvas).color;
            ctx.clearRect(0, 0, canvas.offsetWidth, canvas.offsetHeight);
            ctx.fillStyle = ctx.strokeStyle = color;
            ctx.globalAlpha = 0.22;
            ctx.beginPath();
            for (const d of this.dots) {
                ctx.moveTo(d.x + 1.1, d.y);
                ctx.arc(d.x, d.y, 1.1, 0, Math.PI * 2);
            }
            ctx.fill();
            this.rings = this.rings.filter(r => now - r.born < 600);
            for (const r of this.rings) {
                const t = Math.max(0, now - r.born) / 600;
                ctx.globalAlpha = 1 - t;
                ctx.beginPath();
                ctx.arc(r.x, r.y, t * BURST, 0, Math.PI * 2);
                ctx.stroke();
            }
            ctx.globalAlpha = 1;
        },
    },
};
</script>

<style scoped>
.hb-dots-fx { position: absolute; inset: 0; width: 100%; height: 100%; display: block; }
</style>
