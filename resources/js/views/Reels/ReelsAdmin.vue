<template>
    <div>
        <page-header :title="tr('reels', 'Scroll & Shop')" spacing="mb-3" />

        <div class="ra-bar">
            <div class="ra-tabs" role="tablist">
                <button type="button" role="tab" :aria-selected="tab === 'reports' ? 'true' : 'false'" :class="{ 'is-active': tab === 'reports' }" @click="switchTab('reports')">
                    <i class="bi bi-flag" aria-hidden="true"></i>{{ tr('reports', 'Reports') }}<span v-if="pendingCount" class="ra-count">{{ pendingCount }}</span>
                </button>
                <button type="button" role="tab" :aria-selected="tab === 'reels' ? 'true' : 'false'" :class="{ 'is-active': tab === 'reels' }" @click="switchTab('reels')">
                    <i class="bi bi-film" aria-hidden="true"></i>{{ tr('all_reels', 'All Scroll & Shop videos') }}
                </button>
            </div>
            <router-link v-if="$can('manage_reels')" to="/video-settings" class="btn btn-sm btn-outline-secondary ra-settings"><i class="bi bi-gear"></i>{{ tr('settings', 'Settings') }}</router-link>
        </div>

        <div class="card">
            <div class="card-header ra-filters">
                <search-box v-model="f.search" :debounce="300" container-class="ra-search" :aria-label="tr('search', 'Search')"
                    :placeholder="tab === 'reports' ? tr('reel_store_or_customer', 'Video, store or customer') : tr('reel_or_store', 'Video title or store')" @input="reload" />
                <div class="ra-filters-end">
                    <AppSelect v-if="tab === 'reports'" class="ra-filter" size="sm" v-model="f.reportStatus" :allow-empty="false" :aria-label="tr('status', 'Status')" @change="reload"
                        :options="[{ id: 'pending', name: tr('open', 'Open') }, { id: 'actioned', name: tr('actioned', 'Action taken') }, { id: 'rejected', name: tr('rejected', 'Rejected') }, { id: '', name: tr('all', 'All') }]" />
                    <template v-else>
                        <label class="form-check m-0 ra-check"><input class="form-check-input" type="checkbox" v-model="f.reported" @change="reload"><span class="form-check-label">{{ tr('with_open_reports', 'With open reports') }}</span></label>
                        <AppSelect class="ra-filter" size="sm" v-model="f.status" :allow-empty="false" :aria-label="tr('status', 'Status')" @change="reload"
                            :options="[{ id: '', name: tr('all_statuses', 'All statuses') }, ...['active', 'hidden', 'disabled', 'deleted'].map(s => ({ id: s, name: statusText(s) }))]" />
                    </template>
                </div>
            </div>
            <div class="card-body">
                <div v-if="loading" class="text-center py-4"><b-spinner small /></div>

                <!-- Reports -->
                <div v-else-if="tab === 'reports'" class="table-responsive">
                    <table class="table ra-table mb-0">
                        <thead><tr><th scope="col">{{ tr('reel', 'Video') }}</th><th scope="col">{{ tr('reason', 'Reason') }}</th><th scope="col">{{ tr('reported_by', 'Reported by') }}</th><th scope="col">{{ tr('status', 'Status') }}</th><th scope="col" class="text-end">{{ tr('action', 'Action') }}</th></tr></thead>
                        <tbody>
                            <tr v-for="r in rows" :key="r.id">
                                <td>
                                    <button type="button" class="ra-reel" @click="preview(r)">
                                        <span class="ra-thumb"><img v-if="r.thumbnail" :src="r.thumbnail" alt=""><i v-else class="bi bi-play-btn" aria-hidden="true"></i></span>
                                        <span><b>{{ r.reel_title || ('#' + r.reel_id) }}</b><small>{{ r.store_name }} · <span :class="'ra-st is-' + r.reel_status">{{ statusText(r.reel_status) }}</span></small></span>
                                    </button>
                                </td>
                                <td><b class="ra-reason">{{ r.reason_text }}</b><small v-if="r.details" class="ra-details">{{ r.details }}</small></td>
                                <td>{{ r.customer || '—' }}<small class="d-block ra-muted">{{ dateText(r.created_at) }}</small></td>
                                <td><span class="ra-badge" :class="'is-' + r.status">{{ reportStatusText(r) }}</span><small v-if="r.admin_note" class="ra-details">{{ r.admin_note }}</small></td>
                                <td class="text-end text-nowrap">
                                    <template v-if="r.status === 'pending' && $can('manage_reels') && r.reel_status !== 'deleted'">
                                        <b-button size="sm" variant="outline-secondary" @click="ask('reject', r)">{{ tr('reject_report', 'Reject') }}</b-button>
                                        <b-button size="sm" variant="outline-danger" class="ms-1" @click="ask('disable', r)">{{ tr('disable_reel', 'Disable video') }}</b-button>
                                        <b-button size="sm" variant="danger" class="ms-1" @click="ask('delete', r)">{{ tr('delete_reel', 'Delete video') }}</b-button>
                                    </template>
                                </td>
                            </tr>
                            <tr v-if="!rows.length"><td colspan="5" class="p-0">
                                <empty-state v-if="f.search || f.reelId" icon="search" compact :title="tr('no_matches', 'No matches')"
                                    :text="tr('try_other_search_or_filters', 'Try another search or filter.')"
                                    :action-label="tr('clear_filters', 'Clear filters')" @action="clearFilters" />
                                <empty-state v-else icon="flag" compact
                                    :title="f.reportStatus === 'pending' ? tr('no_open_reel_reports', 'No open reports.') : tr('no_data_found', 'No data found')"
                                    :text="tr('reel_reports_empty_text', 'Reports customers send about reels show here for you to review.')"
                                    :action-label="tr('all_reels', 'All Scroll & Shop videos')" @action="switchTab('reels')" />
                            </td></tr>
                        </tbody>
                    </table>
                </div>

                <!-- Reels -->
                <div v-else class="table-responsive">
                    <table class="table ra-table mb-0">
                        <thead><tr><th scope="col">{{ tr('reel', 'Video') }}</th><th scope="col">{{ tr('store', 'Store') }}</th><th scope="col" class="text-end">{{ tr('views', 'Views') }}</th><th scope="col" class="text-end">{{ tr('likes', 'Likes') }}</th><th scope="col" class="text-end">{{ tr('reports', 'Reports') }}</th><th scope="col">{{ tr('status', 'Status') }}</th><th scope="col" class="text-end">{{ tr('action', 'Action') }}</th></tr></thead>
                        <tbody>
                            <tr v-for="r in rows" :key="r.id">
                                <td>
                                    <button type="button" class="ra-reel" @click="preview(r)">
                                        <span class="ra-thumb"><img v-if="r.thumbnail" :src="r.thumbnail" alt=""><i v-else class="bi bi-play-btn" aria-hidden="true"></i></span>
                                        <span><b>{{ r.title || ('#' + r.id) }}</b><small>{{ timeText(r.duration) }} · {{ tr('n_products', ':n products').replace(':n', r.products_count) }}</small></span>
                                    </button>
                                </td>
                                <td>{{ r.store_name }}</td>
                                <td class="text-end">{{ num(r.views_count) }}</td>
                                <td class="text-end">{{ num(r.likes_count) }}</td>
                                <td class="text-end"><button v-if="r.pending_reports" type="button" class="ra-link" @click="showReportsFor(r)">{{ r.pending_reports }} {{ tr('open', 'open') }}</button><span v-else>{{ r.reports_count }}</span></td>
                                <td><span class="ra-st" :class="'is-' + r.status">{{ statusText(r.status) }}</span></td>
                                <td class="text-end text-nowrap">
                                    <template v-if="$can('manage_reels') && r.status !== 'deleted'">
                                        <b-button v-if="r.status === 'disabled'" size="sm" variant="outline-secondary" @click="ask('enable', r)">{{ tr('enable', 'Enable') }}</b-button>
                                        <b-button v-else size="sm" variant="outline-danger" @click="ask('disable', r)">{{ tr('disable', 'Disable') }}</b-button>
                                        <button type="button" class="btn btn-sm ra-icon" :aria-label="tr('delete', 'Delete')" @click="ask('delete', r)"><i class="bi bi-trash"></i></button>
                                    </template>
                                </td>
                            </tr>
                            <tr v-if="!rows.length"><td colspan="7" class="p-0">
                                <empty-state v-if="f.search || f.status || f.reported" icon="search" compact :title="tr('no_matches', 'No matches')"
                                    :text="tr('try_other_search_or_filters', 'Try another search or filter.')"
                                    :action-label="tr('clear_filters', 'Clear filters')" @action="clearFilters" />
                                <empty-state v-else icon="film" compact :title="tr('no_reels_yet', 'No Scroll & Shop videos yet.')"
                                    :text="tr('reels_empty_text', 'Sellers add videos from their panel; they show here once uploaded.')"
                                    :action-label="$can('manage_reels') ? tr('reel_settings', 'Scroll & Shop settings') : ''" action-to="/video-settings" />
                            </td></tr>
                        </tbody>
                    </table>
                </div>

                <table-pager v-if="!loading && total" :current-page="page" :per-page="limit" :total-rows="total" :page-options="pageOptions"
                    @update:current-page="p => { offset = (p - 1) * limit; load(); }"
                    @update:per-page="n => { limit = Number(n) || 20; reload(); }" />
            </div>
        </div>

        <b-modal v-model="player.show" :title="player.title" no-footer size="sm" @hidden="player.src = ''">
            <video v-if="player.src" :src="player.src" controls autoplay playsinline class="ra-player"></video>
        </b-modal>

        <b-modal v-model="decision.show" :title="decision.title" no-footer>
            <p class="ra-decision-text">{{ decision.text }}</p>
            <template v-if="decision.action !== 'enable'">
                <label class="form-label" for="ra_note">{{ decision.action === 'reject' ? tr('note_optional', 'Note (optional, internal)') : tr('reason_sent_to_seller', 'Reason (sent to the seller)') }}</label>
                <textarea id="ra_note" class="form-control" rows="3" maxlength="255" v-model="decision.note" :placeholder="decision.placeholder"></textarea>
            </template>
            <div class="d-flex justify-content-end gap-2 mt-3">
                <b-button variant="outline-secondary" @click="decision.show = false">{{ __('cancel', 'Cancel') }}</b-button>
                <b-button :variant="decision.action === 'delete' || decision.action === 'disable' ? 'danger' : 'primary'" :disabled="decision.busy" @click="confirm">
                    <b-spinner v-if="decision.busy" small /> {{ decision.button }}
                </b-button>
            </div>
        </b-modal>
    </div>
</template>

<script>
import axios from 'axios';

export default {
    name: 'ReelsAdmin',
    data() {
        return {
            tab: 'reports', rows: [], total: 0, offset: 0, limit: 20, loading: false, pendingCount: 0, pageOptions: [10, 20, 50, 100],
            f: { reportStatus: 'pending', status: '', reported: false, search: '', reelId: null },
            player: { show: false, src: '', title: '' },
            decision: { show: false, action: '', row: null, note: '', busy: false, title: '', text: '', button: '', placeholder: '' },
        };
    },
    computed: {
        page() { return Math.floor(this.offset / this.limit) + 1; },
    },
    created() { this.load(); this.countPending(); },
    methods: {
        tr(key, fallback) { const v = this.__(key); return v && v !== key ? v : fallback; },
        num(n) { return Number(n || 0).toLocaleString(); },
        timeText(s) { s = Math.round(Number(s) || 0); return Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0'); },
        dateText(v) { const d = new Date(String(v).replace(' ', 'T')); return isNaN(d) ? (v || '') : d.toLocaleString(undefined, { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }); },
        statusText(s) { return { active: this.tr('active', 'Active'), hidden: this.tr('hidden_by_seller', 'Hidden by seller'), disabled: this.tr('disabled', 'Disabled'), deleted: this.tr('deleted', 'Deleted') }[s] || s; },
        reportStatusText(r) {
            if (r.status === 'actioned') return r.action === 'deleted' ? this.tr('reel_deleted', 'Video deleted') : this.tr('reel_disabled', 'Video disabled');
            return { pending: this.tr('open', 'Open'), rejected: this.tr('rejected', 'Rejected') }[r.status] || r.status;
        },
        switchTab(t) { this.tab = t; this.f.reelId = null; this.f.search = ''; this.reload(); },
        clearFilters() {
            this.f.search = ''; this.f.reelId = null;
            if (this.tab === 'reels') { this.f.status = ''; this.f.reported = false; }
            this.reload();
        },
        reload() { this.offset = 0; this.load(); },
        load() {
            this.loading = true;
            const reports = this.tab === 'reports';
            const params = reports
                ? { status: this.f.reportStatus || 'all', reel_id: this.f.reelId || undefined, search: this.f.search || undefined, offset: this.offset, limit: this.limit }
                : { status: this.f.status || undefined, reported: this.f.reported ? 1 : undefined, search: this.f.search || undefined, offset: this.offset, limit: this.limit };
            const req = this.listReq = (this.listReq || 0) + 1;
            axios.get(this.$apiUrl + '/reels' + (reports ? '/reports' : ''), { params })
                .then(({ data }) => {
                    if (req !== this.listReq) return; // a newer search / tab / page answered first
                    if (data.status === 1) { this.rows = data.data; this.total = data.total; } else this.showError(data.message);
                })
                .catch(() => { if (req === this.listReq) this.showError(this.tr('something_went_wrong', 'Something went wrong')); })
                .finally(() => { if (req === this.listReq) this.loading = false; });
        },
        countPending() {
            axios.get(this.$apiUrl + '/reels/reports', { params: { status: 'pending', limit: 1 } }).then(({ data }) => { if (data.status === 1) this.pendingCount = data.total; }).catch(() => {});
        },
        showReportsFor(r) { this.tab = 'reports'; this.f.reportStatus = 'pending'; this.f.reelId = r.id; this.f.search = ''; this.offset = 0; this.load(); },
        preview(r) { this.player = { show: true, src: r.video, title: r.title || r.reel_title || ('#' + (r.reel_id || r.id)) }; },
        ask(action, row) {
            const t = {
                reject: [this.tr('reject_report', 'Reject report'), this.tr('reject_report_text', 'The video stays as it is. The seller is not told.'), this.tr('reject_report', 'Reject report')],
                disable: [this.tr('disable_reel', 'Disable video'), this.tr('disable_reel_text', 'Customers no longer see the video. The seller gets an e-mail, notification and SMS with your reason. You can enable it again later.'), this.tr('disable_reel', 'Disable video')],
                enable: [this.tr('enable_reel', 'Enable video'), this.tr('enable_reel_text', 'The video shows in the feed again (unless the seller hid it).'), this.tr('enable', 'Enable')],
                delete: [this.tr('delete_reel', 'Delete video'), this.tr('delete_reel_text', 'The video is removed for good. The seller gets an e-mail, notification and SMS with your reason.'), this.tr('delete_reel', 'Delete video')],
            }[action];
            this.decision = { show: true, action, row, note: '', busy: false, title: t[0], text: t[1], button: t[2],
                placeholder: row.reason_text ? row.reason_text : this.tr('reason_placeholder', 'e.g. Misleading product claims') };
        },
        confirm() {
            const d = this.decision;
            d.busy = true;
            const body = { action: d.action, note: d.note || (d.action !== 'reject' && d.row.reason_text ? d.row.reason_text : '') };
            if (this.tab === 'reports') body.report_id = d.row.id; else body.reel_id = d.row.id;
            axios.post(this.$apiUrl + '/reels/moderate', body).then(({ data }) => {
                if (data.status !== 1) { this.showError(data.message); return; }
                this.showMessage('success', data.message);
                d.show = false;
                this.load(); this.countPending();
            }).catch(() => this.showError(this.tr('something_went_wrong', 'Something went wrong'))).finally(() => { d.busy = false; });
        },
    },
};
</script>

<style scoped>
.ra-bar { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; margin-bottom: 14px; }
.ra-settings { display: inline-flex; align-items: center; gap: 6px; margin-inline-start: auto; }
.ra-tabs { display: flex; flex-wrap: wrap; gap: 6px; }
.ra-tabs button { display: inline-flex; align-items: center; gap: 6px; border: 1px solid var(--ui-border); background: var(--ui-surface); color: var(--ui-text); border-radius: 999px; padding: 6px 14px; font-size: 0.875rem; }
.ra-tabs button:hover:not(.is-active) { background: var(--ui-surface-muted); }
.ra-tabs button.is-active { background: var(--ui-primary-soft); color: var(--ui-heading); font-weight: 600; border-color: var(--theme-primary-500); }
.ra-tabs button:focus-visible { outline: 2px solid var(--theme-primary-500); outline-offset: 2px; }
.ra-count { min-width: 20px; padding: 0 6px; border-radius: 999px; font-size: 0.72rem; line-height: 18px; text-align: center; color: var(--theme-error-600); border: 1px solid var(--theme-error-600); }
:global(body.theme-dark) .ra-count { color: var(--theme-error-400); border-color: var(--theme-error-400); }
.ra-filters { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; justify-content: space-between; }
.ra-filters :deep(.ra-search) { min-width: 220px; flex: 0 1 320px; }
.ra-filters-end { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; }
.ra-filter { width: auto; min-width: 170px; }
.ra-check { display: inline-flex; gap: 6px; align-items: center; color: var(--ui-text); }
.ra-table th { color: var(--ui-text-muted); font-weight: 600; font-size: 0.8rem; border-color: var(--ui-border); }
.ra-table td { color: var(--ui-text); border-color: var(--ui-border); vertical-align: middle; }
.ra-reel { display: flex; align-items: center; gap: 10px; border: 0; background: transparent; padding: 0; text-align: start; color: inherit; }
.ra-reel b { display: block; color: var(--ui-heading); font-weight: 600; }
.ra-reel small, .ra-muted { color: var(--ui-text-muted); font-size: 0.78rem; }
.ra-reel:focus-visible { outline: 2px solid var(--theme-primary-500); outline-offset: 2px; border-radius: 6px; }
.ra-thumb { width: 40px; height: 56px; border-radius: 6px; overflow: hidden; flex-shrink: 0; display: grid; place-items: center; border: 1px solid var(--ui-border); background: var(--ui-surface-muted); color: var(--ui-text-muted); }
.ra-thumb img { width: 100%; height: 100%; object-fit: cover; }
.ra-reason { color: var(--ui-heading); font-weight: 600; }
.ra-details { display: block; color: var(--ui-text-muted); font-size: 0.78rem; max-width: 280px; white-space: normal; }
.ra-badge, .ra-st { display: inline-block; padding: 1px 9px; border-radius: 999px; font-size: 0.75rem; font-weight: 600; border: 1px solid var(--ui-border-strong); color: var(--ui-text); }
.ra-st { padding: 0 7px; }
.ra-badge.is-pending, .ra-st.is-disabled, .ra-st.is-deleted { color: var(--theme-error-600); border-color: var(--theme-error-600); }
.ra-badge.is-rejected, .ra-st.is-hidden { color: var(--ui-text-muted); }
.ra-st.is-active { color: var(--theme-success-700); border-color: var(--theme-success-500); }
:global(body.theme-dark) .ra-badge.is-pending, :global(body.theme-dark) .ra-st.is-disabled, :global(body.theme-dark) .ra-st.is-deleted { color: var(--theme-error-400); border-color: var(--theme-error-400); }
:global(body.theme-dark) .ra-st.is-active { color: var(--theme-success-400); border-color: var(--theme-success-400); }
.ra-link { border: 0; background: transparent; padding: 0; color: var(--theme-error-600); font-weight: 600; text-decoration: underline; }
:global(body.theme-dark) .ra-link { color: var(--theme-error-400); }
.ra-icon { color: var(--ui-text-muted); border: 1px solid transparent; margin-inline-start: 4px; }
.ra-icon:hover { color: var(--theme-error-600); border-color: var(--ui-border); background: var(--ui-surface-muted); }
:global(body.theme-dark) .ra-icon:hover { color: var(--theme-error-400); }
.ra-player { display: block; width: 100%; max-height: 70vh; background: #000; border-radius: 8px; }
.ra-decision-text { color: var(--ui-text); }
</style>
