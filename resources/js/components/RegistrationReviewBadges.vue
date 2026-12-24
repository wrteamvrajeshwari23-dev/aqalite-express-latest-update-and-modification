<template>
    <span v-if="visible" class="rr-badges" @click.stop>
        <button v-if="shownCount > 0 || isRejected" type="button" class="rr-badge rr-badge--rejected" @click="open"
            :title="__('rejection_history', 'Rejection history')">
            <i class="bi bi-clock-history" aria-hidden="true"></i>
            {{ shownCount > 0 ? __('rejected_n_times', 'Rejected :count×').replace(':count', shownCount) : __('rejection_history', 'Rejection history') }}
        </button>
        <span v-if="resubmitted" class="rr-badge rr-badge--resubmitted">
            <i class="bi bi-arrow-repeat" aria-hidden="true"></i>{{ __('resubmitted', 'Resubmitted') }}
        </span>

        <b-modal v-model="show" :title="__('rejection_history', 'Rejection history')" size="md">
            <div v-if="loading" class="rr-state"><b-spinner small></b-spinner></div>
            <div v-else-if="!history.length" class="rr-state">{{ __('no_rejections_yet', 'This request has not been rejected yet.') }}</div>
            <ol v-else class="rr-history">
                <li v-for="h in history" :key="h.rejection_no" class="rr-history-item">
                    <div class="rr-history-head">
                        <span class="rr-history-no">#{{ h.rejection_no }}</span>
                        <span class="rr-history-date">{{ h.date }}</span>
                        <span v-if="h.permanent" class="rr-badge rr-badge--permanent">{{ __('permanent', 'Permanent') }}</span>
                    </div>
                    <div class="rr-history-reason">{{ h.reason || '—' }}</div>
                </li>
            </ol>

            <div v-if="manage && isRejected && summary" class="rr-manage">
                <div class="rr-manage-text">
                    <strong>{{ isBlocked ? __('blocked', 'Blocked') : __('can_correct_and_resubmit', 'Can correct and resubmit') }}</strong>
                    <small>{{ isBlocked
                        ? __('block_request_note', 'They cannot sign in or register again with this email until you unblock them.')
                        : __('can_correct_and_resubmit_note', 'They can sign in, fix their details and send the request again.') }}</small>
                </div>
                <b-button size="sm" :variant="isBlocked ? 'outline-primary' : 'outline-danger'" @click="blockOrUnblock">
                    <i class="bi me-1" :class="isBlocked ? 'bi-unlock' : 'bi-slash-circle'" aria-hidden="true"></i>
                    {{ isBlocked ? __('unblock', 'Unblock') : __('block', 'Block') }}
                </b-button>
            </div>
            <template #footer>
                <b-button variant="outline-secondary" @click="show = false">{{ __('close', 'Close') }}</b-button>
            </template>
        </b-modal>
    </span>
</template>

<script>
import axios from 'axios';
import { blockRequest, unblockRequest } from '../utils/rejectChoice';

/**
 * Registration review badges for one seller / delivery boy request: "Rejected 2×" (opens the short rejection
 * history: #, date, reason) and "Resubmitted". With `manage`, the history dialog of a rejected request offers Block
 * (reject permanently, status 4) and of a blocked one Unblock (back to Rejected, may resubmit).
 *
 *   <registration-review-badges type="seller" :id="item.id" :count="item.rejection_count"
 *       :resubmitted="item.status == 0 && !!item.resubmitted_at" />
 *   <registration-review-badges type="delivery_boy" :id="boy.id" autoload manage @changed="reload" />
 */
export default {
    name: 'RegistrationReviewBadges',
    props: {
        type: { type: String, required: true }, // 'seller' | 'delivery_boy'
        id: { type: [Number, String], required: true },
        count: { type: [Number, String], default: null },
        resubmitted: { type: Boolean, default: false },
        status: { type: [Number, String], default: null },
        manage: { type: Boolean, default: false },
        // Load the summary on mount (view pages); lists pass count / resubmitted instead.
        autoload: { type: Boolean, default: false },
    },
    emits: ['changed'],
    data() {
        return { show: false, loading: false, saving: false, summary: null, history: [] };
    },
    computed: {
        base() {
            return this.$apiUrl + (this.type === 'seller' ? '/sellers' : '/delivery_boys');
        },
        shownCount() {
            if (this.summary) return Number(this.summary.rejection_count) || 0;
            return Number(this.count) || 0;
        },
        currentStatus() {
            const s = this.summary ? this.summary.status : this.status;
            return s === null || s === '' ? null : Number(s);
        },
        // Rejected (2) or Blocked (4 = rejected permanently)
        isRejected() {
            return this.currentStatus === 2 || this.currentStatus === 4;
        },
        isBlocked() {
            return this.currentStatus === 4;
        },
        visible() {
            return this.shownCount > 0 || this.resubmitted || this.isRejected;
        },
    },
    watch: {
        id() { if (this.autoload) this.load(); },
    },
    mounted() {
        if (this.autoload) this.load();
    },
    methods: {
        load() {
            this.loading = true;
            return axios.get(this.base + '/rejection_history', { params: { id: this.id } }).then(res => {
                const data = res.data || {};
                if (data.status === 1 && data.data) {
                    this.summary = data.data;
                    this.history = data.data.history || [];
                }
            }).finally(() => { this.loading = false; });
        },
        open() {
            this.show = true;
            this.load();
        },
        blockOrUnblock() {
            const args = { type: this.type, id: this.id, name: '', remark: this.summary ? this.summary.remark : '' };
            this.show = false;
            (this.isBlocked ? unblockRequest(this, args) : blockRequest(this, args)).then(done => {
                if (!done) return;
                this.$emit('changed');
                this.load();
            });
        },
    },
};
</script>

<style>
/* Registration review badges (lists, cards, view pages). Theme variables only; tinted chips keep a real border. */
.rr-badges {
    display: inline-flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: center;
    gap: 4px;
}

.rr-badge {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    padding: 3px 8px;
    border-radius: var(--ui-radius-sm);
    font-size: 11px;
    font-weight: 600;
    line-height: 1.3;
    white-space: nowrap;
    border: 1px solid transparent;
}

button.rr-badge {
    cursor: pointer;
    font-family: inherit;
}

.rr-badge--rejected {
    color: var(--theme-warn-500);
    background: color-mix(in srgb, var(--theme-warn-500) 12%, transparent);
    border-color: color-mix(in srgb, var(--theme-warn-500) 35%, transparent);
}

button.rr-badge--rejected:hover,
button.rr-badge--rejected:focus-visible {
    background: color-mix(in srgb, var(--theme-warn-500) 22%, transparent);
    outline: none;
}

.rr-badge--resubmitted {
    color: var(--theme-info-500);
    background: color-mix(in srgb, var(--theme-info-500) 12%, transparent);
    border-color: color-mix(in srgb, var(--theme-info-500) 35%, transparent);
}

.rr-badge--permanent {
    color: var(--theme-error-500);
    background: color-mix(in srgb, var(--theme-error-500) 12%, transparent);
    border-color: color-mix(in srgb, var(--theme-error-500) 35%, transparent);
}

.rr-state {
    padding: 12px 0;
    color: var(--ui-text-muted);
    text-align: center;
}

.rr-history {
    list-style: none;
    margin: 0;
    padding: 0 !important; /* modal / global ol padding would indent the rows and their dividers */
    border: 1px solid var(--ui-border);
    border-radius: var(--ui-radius);
    background: var(--ui-surface);
}

.rr-history-item {
    margin: 0;
    padding: 10px 12px;
}

.rr-history-item + .rr-history-item {
    border-top: 1px solid var(--ui-border);
}

.rr-history-head {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 8px;
    font-size: 13px;
}

.rr-history-no {
    font-weight: 700;
    color: var(--ui-heading);
}

.rr-history-date {
    color: var(--ui-text-muted);
}

.rr-history-reason {
    margin-top: 4px;
    color: var(--ui-text);
    font-size: 13px;
    white-space: pre-line;
    overflow-wrap: anywhere;
}

.rr-manage {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    margin-top: 14px;
    padding: 10px 12px;
    border: 1px solid var(--ui-border);
    border-radius: var(--ui-radius);
    background: var(--ui-surface-muted);
}

.rr-manage-text {
    display: flex;
    flex-direction: column;
    gap: 2px;
    min-width: 0;
    color: var(--ui-heading);
    font-size: 13px;
}

.rr-manage-text small {
    color: var(--ui-text-muted);
}

/* Reject dialog (SweetAlert): "Ask to correct and resubmit" / "Reject permanently" */
.rr-reject-text {
    margin: 0 0 10px;
    color: var(--ui-text);
}

.rr-reject-choice {
    display: flex;
    flex-direction: column;
    gap: 8px;
    text-align: start;
}

.rr-reject-option {
    display: flex !important; /* SweetAlert's own label / input rules would stack the radio above the text */
    flex-direction: row !important;
    align-items: flex-start;
    gap: 10px;
    margin: 0;
    padding: 10px 12px;
    border: 1px solid var(--ui-border-strong);
    border-radius: var(--ui-radius);
    background: var(--ui-surface);
    cursor: pointer;
}

.rr-reject-option:has(input:checked) {
    border-color: var(--theme-primary-500);
    background: var(--ui-primary-soft);
}

.rr-reject-option input {
    display: inline-block !important;
    width: auto !important;
    height: auto !important;
    margin: 3px 0 0 !important;
    flex: 0 0 auto;
    accent-color: var(--theme-primary-500);
}

.rr-reject-option span {
    display: flex;
    flex-direction: column;
    gap: 2px;
    color: var(--ui-heading);
    font-size: 14px;
    font-weight: 600;
}

.rr-reject-option small {
    color: var(--ui-text-muted);
    font-size: 12px;
    font-weight: 400;
}
</style>
