<template>
    <!-- Order view: internal staff notes + status / change history. Customers never see this. -->
    <div ref="root" class="card od-card osa-card">
        <div class="od-card-header">
            <h5 class="od-card-title">
                <i class="bi bi-journal-text me-2 text-primary" aria-hidden="true"></i>
                {{ __('team_notes_history', 'Team notes & history') }}
            </h5>
            <span class="osa-private" :title="__('staff_notes_private_hint', 'Only your team sees this; customers never do.')">
                <i class="bi bi-lock" aria-hidden="true"></i> {{ __('internal', 'Internal') }}
            </span>
        </div>
        <underline-tabs v-model="tab" id-prefix="osa" :label="__('team_notes_history', 'Team notes & history')" :tabs="tabs" />
        <div class="card-body od-card-body">
            <div v-show="tab === 'notes'" id="osa-panel-notes" role="tabpanel" aria-labelledby="osa-tab-notes">
                <order-staff-notes v-if="visible" :order-id="orderId" :seller="seller" :can-write="canWrite"
                    @count="noteCount = $event" />
            </div>
            <div v-show="tab === 'history'" id="osa-panel-history" role="tabpanel" aria-labelledby="osa-tab-history">
                <!-- Loaded the first time the tab opens. -->
                <order-history-timeline v-if="visible && historyOpened" :order-id="orderId" :seller="seller" :version="version" />
            </div>
        </div>
    </div>
</template>

<script>
import UnderlineTabs from '../UnderlineTabs.vue';
import OrderStaffNotes from './OrderStaffNotes.vue';
import OrderHistoryTimeline from './OrderHistoryTimeline.vue';

/**
 * <order-staff-activity-card :order-id="id" :seller="isSellerRoute" :can-write="..." :version="statusKey" />
 * Nothing is fetched until the card scrolls into view (IntersectionObserver), so the order page loads as before.
 */
export default {
    name: 'OrderStaffActivityCard',
    components: { UnderlineTabs, OrderStaffNotes, OrderHistoryTimeline },
    props: {
        orderId: { type: [Number, String], required: true },
        seller: { type: Boolean, default: false },
        canWrite: { type: Boolean, default: false },
        version: { type: String, default: '' },
    },
    data() {
        return { tab: 'notes', visible: false, historyOpened: false, noteCount: null, observer: null };
    },
    computed: {
        tabs() {
            return [
                { key: 'notes', label: this.__('staff_notes', 'Staff notes'), icon: 'bi bi-chat-left-text', count: this.noteCount || null },
                { key: 'history', label: this.__('history', 'History'), icon: 'bi bi-clock-history' },
            ];
        },
    },
    watch: {
        tab(v) { if (v === 'history') this.historyOpened = true; },
    },
    mounted() {
        if (typeof IntersectionObserver === 'undefined') {
            this.visible = true;
            return;
        }
        this.observer = new IntersectionObserver((entries) => {
            if (entries.some(e => e.isIntersecting)) {
                this.visible = true;
                this.observer.disconnect();
                this.observer = null;
            }
        }, { rootMargin: '200px' });
        this.observer.observe(this.$refs.root);
    },
    beforeUnmount() {
        if (this.observer) this.observer.disconnect();
    },
};
</script>

<style scoped>
.osa-card .od-card-header {
    justify-content: space-between;
    border-bottom: 0;
}

.osa-private {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    padding: 2px 8px;
    border-radius: 999px;
    font-size: 11px;
    font-weight: 600;
    color: var(--ui-text-muted);
    background: var(--ui-surface-muted);
    border: 1px solid var(--ui-border);
    white-space: nowrap;
}

/* Lock icon centred with the label (the icon font's own baseline offset lifts it) */
.osa-private .bi {
    display: inline-flex;
    align-items: center;
    line-height: 1;
}
.osa-private .bi::before {
    vertical-align: 0;
    line-height: 1;
}
</style>
