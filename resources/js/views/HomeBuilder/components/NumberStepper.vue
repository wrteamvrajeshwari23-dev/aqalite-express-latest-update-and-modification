<template>
    <div class="hb-stepper-wrap">
        <label v-if="label" class="hb-stepper-label">{{ label }}</label>
        <div class="hb-stepper" :class="{ 'is-disabled': disabled }">
            <button type="button" class="hb-stepper-btn" :disabled="disabled || num <= min" :aria-label="__('decrease')"
                @pointerdown.prevent="startHold(-1, $event)" @pointerup="stopHold" @pointerleave="onLeave"
                @pointercancel="stopHold" @click="keyStep(-1, $event)">
                <span aria-hidden="true">−</span>
            </button>
            <div class="hb-stepper-value">
                <input type="number" class="hb-stepper-input" :min="min" :max="max" :step="step" :value="num"
                    :disabled="disabled" :style="{ width: inputWidth }" @change="set($event.target.value)"
                    @keydown.up.prevent="set(num + step)" @keydown.down.prevent="set(num - step)">
                <span v-if="suffix" class="hb-stepper-unit">{{ suffix }}</span>
            </div>
            <button type="button" class="hb-stepper-btn" :disabled="disabled || num >= max" :aria-label="__('increase')"
                @pointerdown.prevent="startHold(1, $event)" @pointerup="stopHold" @pointerleave="onLeave"
                @pointercancel="stopHold" @click="keyStep(1, $event)">
                <span aria-hidden="true">+</span>
            </button>
        </div>
    </div>
</template>

<script>
/**
 * Compact −/+ number box with a unit, for spacing-type values. Emits a clamped Number.
 * Press and hold − or + to keep changing the value: one step at once, then repeating after a short pause and
 * speeding up the longer it is held. Stops on release, when the pointer leaves the button, or at min / max.
 * Keyboard: Enter / Space on the buttons, arrow keys in the field.
 */
const HOLD_DELAY = 380;   // ms before repeating starts
const HOLD_SLOW = 90;     // ms between steps at first
const HOLD_FAST = 35;     // ms between steps after FAST_AFTER repeats
const FAST_AFTER = 10;

export default {
    name: 'NumberStepper',
    props: {
        modelValue: { type: [Number, String], default: 0 },
        min: { type: Number, default: 0 },
        max: { type: Number, default: 100 },
        step: { type: Number, default: 1 },
        label: { type: String, default: '' },
        suffix: { type: String, default: 'px' },
        disabled: { type: Boolean, default: false },
    },
    emits: ['update:modelValue'],
    data() {
        return { holdTimer: null, holdCount: 0, holdValue: null };
    },
    computed: {
        num() {
            const n = Number(this.modelValue);
            return Number.isFinite(n) ? n : this.min;
        },
        // The field is as wide as its number (plus room for one more digit), so number and unit sit together.
        inputWidth() {
            const digits = Math.max(String(this.num).length, String(this.max).length, 1);
            return `calc(${digits}ch + 6px)`;
        },
    },
    beforeUnmount() {
        this.stopHold();
    },
    methods: {
        clamp(v) {
            let n = Number(v);
            if (!Number.isFinite(n)) n = this.min;
            n = Math.min(this.max, Math.max(this.min, n));
            // Keep decimals only when the step has them (e.g. 0.5 s).
            const decimals = (String(this.step).split('.')[1] || '').length;
            return Number(n.toFixed(decimals));
        },
        set(v) {
            const n = this.clamp(v);
            this.holdValue = n;
            this.$emit('update:modelValue', n);
        },
        startHold(dir, e) {
            if (this.disabled || (e && e.button !== undefined && e.button !== 0)) return;
            this.stopHold();
            if (e && e.currentTarget && e.currentTarget.setPointerCapture && e.pointerId !== undefined) {
                try { e.currentTarget.setPointerCapture(e.pointerId); } catch (err) { /* not capturable */ }
            }
            this.holdValue = this.num;
            this.holdCount = 0;
            const tick = () => {
                const next = this.clamp((this.holdValue ?? this.num) + dir * this.step);
                if (next === this.holdValue) { this.stopHold(); return; } // reached min / max
                this.set(next);
            };
            tick();
            const repeat = () => {
                tick();
                if (!this.holdTimer) return;
                this.holdCount++;
                this.holdTimer = setTimeout(repeat, this.holdCount >= FAST_AFTER ? HOLD_FAST : HOLD_SLOW);
            };
            this.holdTimer = setTimeout(repeat, HOLD_DELAY);
        },
        // Capturing the pointer fires a leave event right away; only a real leave (not captured) stops the hold.
        onLeave(e) {
            const t = e && e.currentTarget;
            if (t && t.hasPointerCapture && e.pointerId !== undefined && t.hasPointerCapture(e.pointerId)) return;
            this.stopHold();
        },
        stopHold() {
            if (this.holdTimer) clearTimeout(this.holdTimer);
            this.holdTimer = null;
        },
        // Pointer presses are handled by startHold; a click with detail 0 comes from the keyboard (Enter / Space).
        keyStep(dir, e) {
            if (e && e.detail === 0) this.set(this.num + dir * this.step);
        },
    },
};
</script>

<style scoped>
.hb-stepper-wrap { min-width: 0; }
.hb-stepper-label {
    display: block;
    font-size: .72rem;
    font-weight: 600;
    color: var(--ui-text-muted);
    margin-bottom: .25rem;
}
/* Compact control: does not stretch across wide columns; number and unit stay together in the middle. */
.hb-stepper {
    display: flex;
    align-items: stretch;
    width: 100%;
    max-width: 168px;
    height: 34px;
    border: 1px solid var(--ui-border);
    border-radius: 9px;
    overflow: hidden;
    background: var(--ui-surface);
    transition: border-color .15s ease, box-shadow .15s ease;
}
.hb-stepper:focus-within {
    border-color: var(--theme-primary-500);
    box-shadow: 0 0 0 3px color-mix(in srgb, var(--theme-primary-500) 18%, transparent);
}
.hb-stepper.is-disabled { opacity: .55; }
.hb-stepper-btn {
    flex: 0 0 32px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border: 0;
    background: var(--ui-surface-muted);
    color: var(--ui-text);
    font-weight: 700;
    font-size: 16px;
    line-height: 1;
    cursor: pointer;
    user-select: none;
    touch-action: manipulation;
    transition: background-color .12s ease, color .12s ease;
}
.hb-stepper-btn:first-child { border-right: 1px solid var(--ui-border); }
.hb-stepper-btn:last-child { border-left: 1px solid var(--ui-border); }
.hb-stepper-btn:hover:not(:disabled) {
    color: var(--theme-primary-600);
    background: color-mix(in srgb, var(--theme-primary-500) 10%, var(--ui-surface-muted));
}
.hb-stepper-btn:active:not(:disabled) {
    background: color-mix(in srgb, var(--theme-primary-500) 20%, var(--ui-surface-muted));
}
.hb-stepper-btn:focus-visible {
    outline: 2px solid var(--theme-primary-500);
    outline-offset: -2px;
}
.hb-stepper-btn:disabled { cursor: not-allowed; opacity: .45; }
.hb-stepper-value {
    flex: 1 1 auto;
    min-width: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 2px;
    padding: 0 4px;
}
.hb-stepper-input {
    flex: 0 1 auto;
    min-width: 2ch;
    max-width: 100%;
    height: 100%;
    border: 0 !important;
    background: transparent !important;
    text-align: end;
    font-weight: 700;
    font-size: 13px;
    font-variant-numeric: tabular-nums;
    color: var(--ui-text);
    padding: 0;
    box-shadow: none !important;
    outline: none;
    -moz-appearance: textfield;
}
.hb-stepper-input::-webkit-outer-spin-button,
.hb-stepper-input::-webkit-inner-spin-button { -webkit-appearance: none; margin: 0; }
.hb-stepper-unit {
    font-size: 11px;
    font-weight: 600;
    color: var(--ui-text-muted);
}
body.theme-dark .hb-stepper {
    border-color: var(--theme-neutral-600);
    background: var(--theme-neutral-900);
}
body.theme-dark .hb-stepper-btn {
    background: var(--theme-neutral-800);
    color: var(--theme-neutral-100);
}
body.theme-dark .hb-stepper-btn:first-child { border-right-color: var(--theme-neutral-600); }
body.theme-dark .hb-stepper-btn:last-child { border-left-color: var(--theme-neutral-600); }
body.theme-dark .hb-stepper-btn:hover:not(:disabled) {
    color: var(--theme-primary-300);
    background: var(--theme-neutral-700);
}
</style>
