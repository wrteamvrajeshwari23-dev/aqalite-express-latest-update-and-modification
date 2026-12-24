<template>
    <!-- Order status actions: the current status, then one "next step" card per allowed next status (normally one).
         Locked orders (payment pending, completed) show the reason instead. Used by the order and self pickup pages. -->
    <div class="osa">
        <div class="osa-current">
            <span class="osa-current__label">{{ __('current_status', 'Current status') }}</span>
            <span class="osa-current__pill">{{ currentLabel }}</span>
        </div>

        <div v-if="locked" class="osa-locked" role="note">
            <span class="osa-icon osa-icon--muted" aria-hidden="true"><i class="bi bi-lock"></i></span>
            <span class="osa-locked__text">{{ lockedNote }}</span>
        </div>

        <template v-else>
            <button v-for="opt in options" :key="'osa-' + opt.id" type="button" class="osa-step"
                :disabled="busy" :aria-label="statusActionLabel(opt.id, opt.name)" @click="$emit('select', opt.id)">
                <span class="osa-icon" aria-hidden="true">
                    <b-spinner v-if="busy && Number(busyId) === Number(opt.id)" small></b-spinner>
                    <i v-else :class="statusActionIcon(opt.id)"></i>
                </span>
                <span class="osa-step__text">
                    <span class="osa-step__caption">{{ __('next_step', 'Next step') }}</span>
                    <span class="osa-step__title">{{ statusActionLabel(opt.id, opt.name) }}</span>
                </span>
                <i class="bi bi-arrow-right osa-step__arrow" aria-hidden="true"></i>
            </button>
        </template>
    </div>
</template>

<script>
import { orderStatusActionMethods } from "../../utils/orderStatusAction";

export default {
    name: 'OrderStatusAction',
    props: {
        currentLabel: { type: String, default: '' },
        options: { type: Array, default: () => [] },   // [{ id, name }] allowed next statuses
        locked: { type: Boolean, default: false },
        lockedNote: { type: String, default: '' },
        busy: { type: Boolean, default: false },
        busyId: { type: [Number, String], default: null },
    },
    emits: ['select'],
    methods: { ...orderStatusActionMethods },
};
</script>

<style scoped>
.osa { display: flex; flex-direction: column; gap: 10px; }

.osa-current { display: flex; align-items: center; justify-content: space-between; gap: 8px; }
.osa-current__label { font-size: 13px; color: var(--ui-text-muted); }
.osa-current__pill {
    font-size: 12px; font-weight: 600; padding: 3px 10px; border-radius: 999px;
    color: var(--ui-heading);
    background: var(--ui-surface-muted);
    border: 1px solid var(--ui-border);
}

.osa-icon {
    flex-shrink: 0; width: 40px; height: 40px; border-radius: var(--ui-radius-sm);
    display: inline-flex; align-items: center; justify-content: center; font-size: 18px;
    color: var(--theme-primary-500);
    background: color-mix(in srgb, var(--theme-primary-500) 14%, transparent);
}
.osa-icon--muted { color: var(--ui-text-muted); background: var(--ui-surface-muted); }

.osa-step {
    display: flex; align-items: center; gap: 12px; width: 100%; text-align: start;
    padding: 12px 14px; border-radius: var(--ui-radius);
    background: var(--ui-primary-soft);
    border: 1px solid color-mix(in srgb, var(--theme-primary-500) 45%, var(--ui-border));
    color: var(--ui-text);
    transition: transform .15s ease, box-shadow .15s ease, border-color .15s ease, background-color .15s ease;
}
.osa-step:hover:not(:disabled) {
    transform: translateY(-1px);
    border-color: var(--theme-primary-500);
    box-shadow: var(--ui-shadow);
}
.osa-step:hover:not(:disabled) .osa-icon { color: #fff; background: var(--theme-primary-500); }
.osa-step:hover:not(:disabled) .osa-step__arrow { transform: translateX(3px); color: var(--theme-primary-500); }
.osa-step:focus-visible { outline: 2px solid var(--theme-primary-500); outline-offset: 2px; }
.osa-step:disabled { opacity: .65; cursor: progress; }

.osa-step__text { display: flex; flex-direction: column; min-width: 0; flex: 1; }
.osa-step__caption { font-size: 11px; text-transform: uppercase; letter-spacing: .04em; color: var(--ui-text-muted); }
.osa-step__title { font-size: 15px; font-weight: 600; color: var(--ui-heading); }
.osa-step__arrow { font-size: 18px; color: var(--ui-text-muted); transition: transform .15s ease, color .15s ease; }

.osa-locked {
    display: flex; align-items: center; gap: 12px; padding: 12px 14px; border-radius: var(--ui-radius);
    background: var(--ui-surface-muted);
    border: 1px dashed var(--ui-border-strong);
}
.osa-locked__text { font-size: 13px; color: var(--ui-text-muted); }

@media (prefers-reduced-motion: reduce) {
    .osa-step, .osa-step__arrow { transition: none; }
    .osa-step:hover:not(:disabled) { transform: none; }
}
</style>
