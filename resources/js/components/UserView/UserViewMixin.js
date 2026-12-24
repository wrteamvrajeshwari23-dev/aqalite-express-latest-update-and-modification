// Shared behaviour of the customer / delivery boy / seller "View" dashboards. A page sets
// `apiBase` (e.g. '/customers/view/'), implements applySummary(data) and fieldsFor(tab), and
// renders the shared components registered here.
import axios from 'axios';
import UserViewShell from './UserViewShell.vue';
import UserProfileHeader from './UserProfileHeader.vue';
import KpiTiles from './KpiTiles.vue';
import ViewTabs from './ViewTabs.vue';
import UserAnalytics from './UserAnalytics.vue';
import { orderStatusPill, txnTypePill, withdrawalPill } from './userView.js';

export default {
    components: { UserViewShell, UserProfileHeader, KpiTiles, ViewTabs, UserAnalytics },
    data() {
        return {
            id: this.$route.params.id,
            apiBase: '',
            loading: true,
            stats: {},
            counts: {},
            perm: {},
            cur: this.$currency || '',
            tab: this.$route.query.tab || '',
            moduleId: localStorage.getItem('active_module_id') || 'all',
            analytics: {},
            analyticsLoading: false,
            savingStatus: false,
        };
    },
    computed: {
        tabParams() { return { module_id: this.moduleId }; },
    },
    watch: {
        tab(t) {
            if (t && this.$route.query.tab !== t) this.$router.replace({ query: { ...this.$route.query, tab: t } });
            if (t === 'analytics') this.loadAnalytics();
        },
        moduleId() { this.loadSummary(); if (this.tab === 'analytics') this.loadAnalytics(); },
        '$route.params.id'(id) { if (id && id !== this.id) { this.id = id; this.loadSummary(); } },
    },
    created() { this.loadSummary(true); },
    methods: {
        tabUrl(tab) { return this.$apiUrl + this.apiBase + this.id + '/' + tab; },
        loadSummary(first = false) {
            if (first) this.loading = true;
            return axios.get(this.$apiUrl + this.apiBase + this.id, { params: this.tabParams }).then(res => {
                const d = res.data || {};
                if (d.status !== 1) { this.showError(d.message); return; }
                const data = d.data || {};
                this.stats = data.stats || {};
                this.counts = data.counts || {};
                this.perm = data.permissions || {};
                if (data.currency) this.cur = data.currency;
                this.applySummary(data);
                // Open the first tab the admin may see (or keep the one in the URL if allowed).
                const visible = (this.tabs || []).filter(t => !t.hidden).map(t => t.key);
                if (!visible.includes(this.tab)) this.tab = visible[0] || '';
                else if (this.tab === 'analytics' && first) this.loadAnalytics();
            }).catch(() => this.showError(__('something_went_wrong')))
                .finally(() => { this.loading = false; });
        },
        loadAnalytics() {
            this.analyticsLoading = true;
            axios.get(this.tabUrl('analytics'), { params: this.tabParams }).then(res => {
                this.analytics = (res.data && res.data.status === 1) ? res.data.data : {};
            }).finally(() => { this.analyticsLoading = false; });
        },
        // Shared panel format (2 decimals, thousand separators): ₹18,039.36, not ₹18039.36.
        money(v) { return (this.cur || '') + this.$money(v || 0); },
        orderPill(s) { return orderStatusPill(s); },
        txnPill(t) { return txnTypePill(t); },
        withdrawalPill(s) { return withdrawalPill(s); },
        // success / failed / pending / 1 / 0 / accepted / rejected → pill
        genericStatus(s) {
            const v = String(s ?? '').toLowerCase();
            if (['success', '1', 'approved', 'accepted', 'active', 'paid'].includes(v)) return { label: __(v === '1' ? 'success' : v), tone: 'success' };
            if (['failed', 'failure', 'rejected', 'cancelled', '2'].includes(v)) return { label: __(v === '2' ? 'rejected' : v), tone: 'danger' };
            if (['pending', '0', 'awaiting'].includes(v)) return { label: __('pending'), tone: 'warning' };
            return { label: s === null || s === undefined || s === '' ? '—' : String(s), tone: 'info' };
        },
        confirmStatus(text) {
            return this.$confirmAction(text, { confirmText: __('yes') });
        },
    },
};
