<template>
    <!-- Available balance (wallet balance minus pending requests, from the list API) with the request buttons -->
    <div class="wr-balance-card">
        <div class="d-flex align-items-center gap-3 min-w-0">
            <span class="wr-balance-card__icon" aria-hidden="true"><i class="bi bi-wallet2"></i></span>
            <div class="min-w-0">
                <div class="wr-balance-card__label">{{ __('available_to_withdraw', 'Available to withdraw') }}</div>
                <div class="wr-balance-card__value">
                    <b-spinner v-if="loading" small></b-spinner>
                    <template v-else>{{ $currency }}{{ $money(balance) }}</template>
                </div>
                <div class="wr-balance-card__hint">{{ __('available_balance_hint', 'Wallet balance minus requests still pending') }}</div>
            </div>
        </div>
        <div v-if="canRequest" class="d-flex gap-2 flex-wrap wr-balance-card__actions">
            <button type="button" class="btn btn-outline-primary" :disabled="loading || Number(balance) <= 0"
                @click="$emit('request', balance)">
                {{ __('withdraw_all', 'Withdraw all') }}
            </button>
            <button type="button" class="btn btn-primary" :disabled="loading || Number(balance) <= 0" @click="$emit('request', null)">
                <i class="fa fa-plus" aria-hidden="true"></i> {{ __('request_withdrawal', 'Request withdrawal') }}
            </button>
        </div>
    </div>
</template>

<script>
/**
 * Seller / delivery boy wallet card on the shared withdrawal requests page.
 * Props: balance, loading, canRequest. Emits request(amount|null): "Withdraw all" passes the whole balance.
 */
export default {
    name: 'WithdrawalBalanceCard',
    props: {
        balance: { type: [Number, String], default: 0 },
        loading: { type: Boolean, default: false },
        canRequest: { type: Boolean, default: true },
    },
    emits: ['request'],
};
</script>

<style scoped>
.min-w-0 { min-width: 0; }

.wr-balance-card {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 16px;
    padding: 16px 20px;
    border: 1px solid var(--ui-border);
    border-radius: var(--ui-radius-lg);
    background: var(--ui-surface);
}

.wr-balance-card__icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex: 0 0 44px;
    width: 44px;
    height: 44px;
    border-radius: var(--ui-radius);
    background: color-mix(in srgb, var(--theme-success-500) 14%, transparent);
    color: var(--theme-success-700);
    font-size: 20px;
}

.wr-balance-card__label,
.wr-balance-card__hint { color: var(--ui-text-muted); font-size: 13px; }
.wr-balance-card__hint { font-size: 12px; }
.wr-balance-card__value { color: var(--ui-heading); font-size: 22px; font-weight: 700; line-height: 1.3; }

:global(body.theme-dark) .wr-balance-card :is(.wr-balance-card__label, .wr-balance-card__hint) { color: var(--ui-text-muted) !important; }
:global(body.theme-dark) .wr-balance-card__icon { color: var(--theme-success-400); }

@media (max-width: 767.98px) {
    .wr-balance-card__actions { width: 100%; }
    .wr-balance-card__actions .btn { flex: 1 1 auto; }
}
</style>
