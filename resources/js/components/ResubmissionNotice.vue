<template>
    <div v-if="review && Number(review.status) === 2" class="rs-notice" role="status">
        <i class="bi bi-exclamation-triangle rs-notice-icon" aria-hidden="true"></i>
        <div class="rs-notice-body">
            <strong class="rs-notice-title">{{ __('your_request_needs_changes', 'Your request needs changes') }}</strong>
            <p v-if="review.remark" class="rs-notice-reason">
                <span class="rs-notice-label">{{ __('reason', 'Reason') }}:</span> {{ review.remark }}
            </p>
            <small class="rs-notice-hint">{{ __('correct_details_and_resubmit_hint', 'Correct the details below and press Resubmit. Your request then goes back for review.') }}</small>
        </div>
        <button type="button" class="btn btn-sm btn-outline-secondary rs-notice-logout" @click="$emit('logout')">
            <i class="bi bi-box-arrow-right" aria-hidden="true"></i> {{ __('logout', 'Logout') }}
        </button>
    </div>
</template>

<script>
/**
 * Top notice on the seller / delivery boy registration form in "resubmission mode" (request rejected, may be
 * corrected): "Your request needs changes" + the latest reason. `review` = registration_details response `review`.
 */
export default {
    name: 'ResubmissionNotice',
    props: {
        review: { type: Object, default: null },
    },
    emits: ['logout'],
};
</script>

<style scoped>
.rs-notice {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    margin-bottom: 20px;
    padding: 14px 16px;
    border: 1px solid color-mix(in srgb, var(--theme-warn-500) 40%, transparent);
    border-radius: var(--ui-radius);
    background: color-mix(in srgb, var(--theme-warn-500) 10%, var(--ui-surface));
    text-align: start;
}

.rs-notice-icon {
    flex: 0 0 auto;
    margin-top: 2px;
    color: var(--theme-warn-500);
    font-size: 20px;
}

.rs-notice-body {
    display: flex;
    flex: 1 1 auto;
    flex-direction: column;
    gap: 4px;
    min-width: 0;
}

.rs-notice-title {
    color: var(--ui-heading);
    font-size: 15px;
}

.rs-notice-reason {
    margin: 0;
    color: var(--ui-text);
    white-space: pre-line;
    overflow-wrap: anywhere;
}

.rs-notice-label {
    font-weight: 600;
    color: var(--ui-heading);
}

.rs-notice-hint {
    color: var(--ui-text-muted);
}

.rs-notice-logout {
    flex: 0 0 auto;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    white-space: nowrap;
}

@media (max-width: 575.98px) {
    .rs-notice {
        flex-wrap: wrap;
    }

    .rs-notice-logout {
        width: 100%;
        justify-content: center;
    }
}
</style>
