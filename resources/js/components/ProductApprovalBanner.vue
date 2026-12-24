<template>
    <div v-if="state === 0 || state === 2" class="pab" :class="state === 2 ? 'pab--rejected' : 'pab--pending'" role="status">
        <i class="bi pab-icon" :class="state === 2 ? 'bi-x-octagon' : 'bi-hourglass-split'" aria-hidden="true"></i>
        <div class="pab-body">
            <template v-if="state === 0">
                <strong class="pab-title">{{ __('waiting_for_review', 'Waiting for review') }}</strong>
                <span class="pab-text">{{ __('waiting_for_review_hint', 'An admin checks this product before customers can see it.') }}</span>
            </template>
            <template v-else>
                <strong class="pab-title">{{ __('rejected', 'Rejected') }}<template v-if="remark">: </template></strong>
                <span v-if="remark" class="pab-text pab-remark">{{ remark }}</span>
                <span v-else-if="!loading" class="pab-text">{{ __('rejected_no_reason', 'No reason was given.') }}</span>
                <span v-if="seller" class="pab-text pab-hint">{{ __('resubmit_hint', 'Fix the product and save it, then send it for review again.') }}</span>
            </template>
        </div>
        <button v-if="state === 2 && seller" type="button" class="btn btn-sm pab-action" :disabled="busy" @click="resubmit">
            <span v-if="busy" class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>
            <i v-else class="bi bi-arrow-repeat me-1" aria-hidden="true"></i>{{ __('resubmit_for_review', 'Resubmit for review') }}
        </button>
    </div>
</template>

<script>
/**
 * Approval state of one product on the edit / view pages: amber "Waiting for review" (is_approved 0) or
 * "Rejected: <reason>" (is_approved 2). The reason comes from GET [seller/]products/review_status/{id}
 * (routes/panel/product_review.php). A seller can send a rejected product back with "Resubmit for review"
 * (POST seller/products/resubmit); the parent gets @resubmitted and should set its own is_approved to 0.
 * <product-approval-banner :product-id="id" :status="record.is_approved" seller @resubmitted="..." />
 */
import axios from 'axios';

export default {
    name: 'ProductApprovalBanner',
    props: {
        productId: { type: [Number, String], default: null },
        status: { type: [Number, String], default: null },
        seller: { type: Boolean, default: false },
    },
    emits: ['resubmitted'],
    data() {
        return { remark: '', loading: false, busy: false };
    },
    computed: {
        state() {
            if (!this.productId || this.status === null || this.status === undefined || this.status === '') return null;
            return Number(this.status);
        },
        base() {
            return this.$apiUrl + (this.seller ? '/seller/products' : '/products');
        },
    },
    watch: {
        state: { immediate: true, handler(v) { if (v === 2) this.loadReason(); } },
        productId() { if (this.state === 2) this.loadReason(); },
    },
    methods: {
        loadReason() {
            this.loading = true;
            this.remark = '';
            axios.get(this.base + '/review_status/' + this.productId)
                .then(({ data }) => {
                    if (data && data.status && data.data) this.remark = data.data.remark || '';
                })
                .catch(() => {})
                .finally(() => { this.loading = false; });
        },
        resubmit() {
            this.$swal.fire({
                title: this.__('resubmit_for_review', 'Resubmit for review'),
                text: this.__('resubmit_confirm', 'Send this product to the admin for review again?'),
                icon: 'question', showCancelButton: true,
                confirmButtonText: this.__('resubmit', 'Resubmit'), cancelButtonText: this.__('cancel', 'Cancel'),
                confirmButtonColor: 'var(--theme-primary-500)',
            }).then(result => {
                if (!result.value) return;
                this.busy = true;
                axios.post(this.$apiUrl + '/seller/products/resubmit', { id: this.productId })
                    .then(({ data }) => {
                        if (data && data.status) {
                            this.showSuccess(data.message);
                            this.$emit('resubmitted', 0);
                        } else {
                            this.showError(data && data.message);
                        }
                    })
                    .catch(error => this.showError(error))
                    .finally(() => { this.busy = false; });
            });
        },
    },
};
</script>

<style scoped>
.pab {
    display: flex;
    align-items: flex-start;
    flex-wrap: wrap;
    gap: 8px 12px;
    margin-bottom: 12px;
    padding: 10px 12px;
    border-radius: var(--ui-radius);
    border: 1px solid color-mix(in srgb, var(--pab-tone) 45%, transparent);
    background: color-mix(in srgb, var(--pab-tone) 10%, transparent);
    color: var(--ui-text);
    font-size: 13px;
}
.pab--pending { --pab-tone: var(--theme-warn-500); }
.pab--rejected { --pab-tone: var(--theme-error-500); }
.pab-icon { color: var(--pab-tone); font-size: 16px; line-height: 1.3; }
.pab-body { flex: 1 1 220px; min-width: 0; display: flex; flex-wrap: wrap; gap: 2px 6px; align-items: baseline; }
.pab-title { color: var(--ui-heading); }
.pab-text { color: var(--ui-text); }
.pab-remark { white-space: pre-line; word-break: break-word; }
.pab-hint { flex-basis: 100%; color: var(--ui-text-muted); }
.pab-action {
    background: var(--ui-surface);
    color: var(--ui-text);
    border: 1px solid var(--ui-border-strong);
    align-self: center;
}
.pab-action:hover,
.pab-action:focus-visible { background: var(--ui-surface-muted); color: var(--ui-heading); }
:global(body.theme-dark) .pab .pab-text { color: var(--ui-text) !important; }
:global(body.theme-dark) .pab .pab-hint { color: var(--ui-text-muted) !important; }
</style>
