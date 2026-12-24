<template>
    <!-- Seller (owner) only: what the owner and the store's seller users added, changed or deleted in the seller panel. -->
    <div>
        <div class="page-heading">
            <page-header :title="__('activity_log', 'Activity log')" home-to="/seller/dashboard" spacing="mb-2" />
            <!-- Demo mode: the log holds visitors' sign-ins, IP addresses and what they typed, so the API refuses it. -->
            <section v-if="demo" class="section">
                <div class="card settings-section-card">
                    <div class="card-body text-center py-5">
                        <i class="fas fa-lock demo-icon" aria-hidden="true"></i>
                        <h5 class="mt-3 mb-2" dir="auto">{{ __('activity_log_hidden_in_demo_title', 'The activity log is
                            hidden in the demo') }}</h5>
                        <p class="demo-text mb-0" dir="auto">{{ __('activity_log_hidden_in_demo_text', 'The activity log
                            is not available in the demo.It records visitors\' sign-ins and actions, so it is hidden
                            here. Thank you for understanding.') }}</p>
                    </div>
                </div>
            </section>
            <section v-else class="section">
                <activity-log-list base-url="/seller/activity_logs" can-delete
                    :title="__('activity_log', 'Activity log')"
                    :description="__('seller_activity_log_desc', 'What you and your seller users added, changed or deleted, and when.')" />
            </section>
        </div>
    </div>
</template>

<script>
import ActivityLogList from '../../components/ActivityLogList.vue';
import { isDemoMode } from '../../utils/demoMode';

export default {
    name: 'SellerActivityLogs',
    components: { ActivityLogList },
    data() {
        return { demo: isDemoMode() };
    },
};
</script>

<style scoped>
.demo-icon {
    font-size: 32px;
    color: var(--ui-text-muted);
}

.demo-text {
    max-width: 520px;
    margin-inline: auto;
    color: var(--ui-text-muted);
}
</style>
