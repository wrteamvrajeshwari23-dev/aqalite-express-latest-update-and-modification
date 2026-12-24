<template>
    <!-- Order page: promo code cashback (wallet credit after the return period, or redeemed early = returns closed). -->
    <div v-if="cashback" class="card od-card">
        <div class="od-card-header">
            <h5 class="od-card-title">
                <i class="bi bi-wallet2 me-2" aria-hidden="true"></i>
                {{ __('promo_cashback', 'Promo cashback') }}
            </h5>
            <span class="ocb-status" :class="'is-' + statusKey">{{ statusLabel }}</span>
        </div>
        <div class="card-body od-card-body text-start">
            <div class="od-info-row">
                <div class="od-info-label">{{ __('cashback_amount', 'Cashback amount') }}</div>
                <div class="od-info-value ocb-amount">
                    {{ money(cashback.status === 'pending' ? cashback.due_amount : cashback.amount) }}
                    <small v-if="cashback.status === 'pending' && cashback.due_amount < cashback.amount" class="ocb-was">
                        {{ __('cashback_was', 'was') }} {{ money(cashback.amount) }}
                    </small>
                </div>
            </div>
            <div v-if="cashback.status === 'pending'" class="od-info-row mb-0">
                <div class="od-info-label">{{ __('cashback_release', 'Credited to wallet') }}</div>
                <div class="od-info-value">{{ cashback.release_on ? dateText(cashback.release_on) : __('cashback_after_delivery_and_returns', 'After delivery, when the return period ends') }}</div>
            </div>
            <div v-else-if="cashback.status === 'credited'" class="od-info-row mb-0">
                <div class="od-info-label">{{ __('credited_on', 'Credited on') }}</div>
                <div class="od-info-value">{{ cashback.credited_at ? dateText(cashback.credited_at) : '—' }}</div>
            </div>
            <p v-else-if="cashback.status === 'cancelled'" class="ocb-note mb-0">{{ __('cashback_cancelled_note', 'No cashback: the items were cancelled or returned, or what was kept is below the code\'s minimum order.') }}</p>

            <div v-if="cashback.redeemed_early" class="ocb-alert" role="status">
                <i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i>
                <div>
                    <b>{{ __('cashback_redeemed_early', 'Cashback redeemed early') }}</b>
                    <span>{{ __('cashback_returns_closed_note', 'The customer took the cashback before the return period ended, so items in this order can no longer be returned.') }}</span>
                </div>
            </div>
        </div>
    </div>
</template>

<script>
export default {
    name: 'OrderCashbackCard',
    props: { cashback: { type: Object, default: null } },
    computed: {
        statusKey() { return this.cashback.redeemed_early ? 'early' : this.cashback.status; },
        statusLabel() {
            if (this.cashback.redeemed_early) return this.__('cashback_status_redeemed', 'Redeemed early');
            return {
                pending: this.__('cashback_status_pending', 'Pending'),
                credited: this.__('cashback_status_credited', 'Credited'),
                cancelled: this.__('cashback_status_cancelled', 'Cancelled'),
            }[this.cashback.status] || this.cashback.status;
        },
    },
    methods: {
        money(v) { return (this.$currency || '') + (this.$money ? this.$money(v || 0) : Number(v || 0).toFixed(2)); },
        dateText(v) {
            const d = new Date(String(v).length === 10 ? v + 'T00:00:00' : v);
            return isNaN(d) ? v : d.toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' });
        },
    },
};
</script>

<style scoped>
.ocb-status { font-size: 12px; font-weight: 600; padding: 2px 10px; border-radius: 999px; border: 1px solid var(--ui-border); color: var(--ui-text-muted); white-space: nowrap; }
.ocb-status.is-pending { color: var(--ui-text); border-color: var(--ui-border-strong); }
.ocb-status.is-credited { color: var(--theme-success-700); border-color: var(--theme-success-500); }
.ocb-status.is-early { color: var(--theme-error-600); border-color: var(--theme-error-600); }
:global(body.theme-dark) .ocb-status.is-credited { color: var(--theme-success-400); border-color: var(--theme-success-400); }
:global(body.theme-dark) .ocb-status.is-early { color: var(--theme-error-400); border-color: var(--theme-error-400); }
.ocb-amount { font-weight: 600; font-variant-numeric: tabular-nums; }
.ocb-was { margin-inline-start: 6px; color: var(--ui-text-muted); font-weight: 400; text-decoration: line-through; }
.ocb-note { color: var(--ui-text-muted); font-size: 13px; }
.ocb-alert { display: flex; gap: 10px; align-items: flex-start; margin-top: 12px; padding: 10px 12px; border-radius: 8px;
    border: 1px solid var(--theme-error-600); background: var(--ui-surface-muted); color: var(--ui-text); font-size: 13px; }
.ocb-alert i { color: var(--theme-error-600); font-size: 16px; line-height: 1.2; }
.ocb-alert b { display: block; color: var(--ui-heading); }
:global(body.theme-dark) .ocb-alert { border-color: var(--theme-error-400); }
:global(body.theme-dark) .ocb-alert i { color: var(--theme-error-400); }
</style>
