<template>
    <div>
        <page-header :title="isSeller ? __('store_pages', 'Store pages') : __('page_builder')" />

        <section class="section">
            <div class="card figma-main-section-card">
                <div class="card-header bg-transparent">
                    <h4 class="card-title mb-0 figma-card-title section-card-title">{{ isSeller ? __('store_pages', 'Store pages') : __('custom_pages') }}</h4>
                    <small class="text-muted">{{ isSeller ? __('store_pages_hint', 'Design your own store pages with your products. The store page opens from your store card and store links; it shows a grid of your products until you change it.') : __('custom_pages_hint') }}</small>
                </div>
                <div class="card-body p-0">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 figma-action-bar-row">
                        <div class="flex-grow-1">
                            <search-box v-model="filter" />
                        </div>
                        <div class="d-flex flex-wrap gap-2">
                            <button class="btn btn-figma-columns d-flex align-items-center gap-2" @click="loadPages()"
                                v-b-tooltip.hover :title="__('refresh')">
                                <i class="fa fa-refresh"></i><span>{{ __('refresh') }}</span>
                            </button>
                            <button class="btn btn-figma-filter d-flex align-items-center gap-2" @click="openCreate"
                                v-if="$can(mode.perm + '_create')">
                                <i class="fa fa-plus"></i><span>{{ __('create_page') }}</span>
                            </button>
                        </div>
                    </div>

                    <data-table :items="pages" :fields="fields" :filter="filter" :busy="isLoading" :empty-text="__('no_pages_yet')" hide-footer>
                        <template #cell(name)="row">
                            <router-link v-if="$can(mode.perm + '_update')" :to="mode.base + '/edit/' + row.item.id"
                                class="fw-semibold text-body text-decoration-none">{{ row.item.name }}</router-link>
                            <span v-else class="fw-semibold">{{ row.item.name }}</span>
                            <span v-if="isSeller && row.item.is_default" class="figma-status-pill bg-primary ms-2"
                                v-b-tooltip.hover :title="__('store_page_hint', 'Opened from your store card and store links')">{{ __('store_page', 'Store page') }}</span>
                        </template>
                        <template #cell(slug)="row">
                            <code class="small">{{ row.item.slug }}</code>
                        </template>
                        <template #cell(status)="row">
                            <span class="figma-status-pill" :class="row.item.status === 'published' ? 'bg-success' : 'bg-secondary'">
                                {{ row.item.status === 'published' ? __('published') : __('draft') }}
                            </span>
                            <!-- Store pages: the draft publishes itself at this time -->
                            <div v-if="isSeller && row.item.scheduled_publish_at" class="small text-muted mt-1 d-flex align-items-center justify-content-center gap-1">
                                <i class="bi bi-clock"></i> {{ __('publishes') }} {{ fmt(row.item.scheduled_publish_at) }}
                                <button v-if="$can(mode.perm + '_update')" type="button" class="btn btn-link btn-sm p-0 text-danger"
                                    v-b-tooltip.hover :title="__('cancel_schedule')" :aria-label="__('cancel_schedule')"
                                    @click="cancelPublishSchedule(row.item)"><i class="bi bi-x"></i></button>
                            </div>
                        </template>
                        <template #cell(schedule)="row">
                            <div class="pb-sched-cell">{{ scheduleText(row.item) }}</div>
                        </template>
                        <template #cell(schedule_state)="row">
                            <span class="figma-status-pill" :class="stateClass(row.item.schedule_state)">{{ stateLabel(row.item.schedule_state) }}</span>
                        </template>
                        <template #cell(published_at)="row">
                            <small class="text-muted">{{ row.item.published_at_formatted || formatLocal(row.item.published_at) || '—' }}</small>
                        </template>
                        <template #cell(active)="row">
                            <div class="form-check form-switch m-0 d-inline-block">
                                <input type="checkbox" class="form-check-input" :checked="!!row.item.is_active"
                                    :disabled="row.item.status !== 'published' || !$can(mode.perm + '_update') || (isSeller && row.item.is_default)"
                                    @change="toggleActive(row.item, $event.target.checked)">
                            </div>
                        </template>
                        <template #cell(actions)="row">
                            <row-actions center :edit-to="mode.base + '/edit/' + row.item.id"
                                :can-edit="$can(mode.perm + '_update')" :can-delete="$can(mode.perm + '_delete') && !(isSeller && row.item.is_default)"
                                @delete="confirmDelete(row.item)">
                                <button v-if="isSeller && !row.item.is_default && $can(mode.perm + '_update')"
                                    class="figma-action-btn" @click="openSchedule(row.item)" v-b-tooltip.hover
                                    :title="__('store_page_schedule', 'Store page schedule')">
                                    <i class="bi bi-calendar-range"></i>
                                </button>
                                <button v-if="isSeller && !row.item.is_default && row.item.status === 'published' && row.item.is_active && $can(mode.perm + '_update')"
                                    class="figma-action-btn" @click="makeStorePage(row.item)" v-b-tooltip.hover
                                    :title="__('make_store_page', 'Make it the store page')">
                                    <i class="bi bi-shop"></i>
                                </button>
                                <button v-if="$can(mode.perm + '_create')" class="figma-action-btn"
                                    @click="clonePage(row.item)" v-b-tooltip.hover :title="__('clone')">
                                    <i class="bi bi-files"></i>
                                </button>
                            </row-actions>
                        </template>
                    </data-table>
                </div>
            </div>
        </section>

        <LiveScheduleModal v-if="isSeller" v-model="scheduleOpen" :layout="scheduleRow" store
            api="/seller/page_builder" fallback-field="fallback_page_id" @saved="loadPages" />

        <b-modal v-model="create.show" :title="__('create_page')" centered
            :ok-title="__('create')" :cancel-title="__('cancel')" :ok-disabled="!create.name.trim() || create.saving"
            @ok.prevent="doCreate">
            <label class="form-label small fw-semibold" for="pb_new_name">{{ __('name') }} <span class="text-danger">*</span></label>
            <input id="pb_new_name" type="text" class="form-control" v-model="create.name" maxlength="191"
                :placeholder="__('page_name_placeholder')" @keyup.enter="doCreate">
        </b-modal>
    </div>
</template>

<script>
import axios from 'axios';
import LiveScheduleModal from '../HomeBuilder/components/LiveScheduleModal.vue';
import { formatUtc, trf } from '../HomeBuilder/scheduleHelpers.js';
import { forwardArrow } from '../../utils/direction';

/** Admin Page Builder vs seller Store pages (route meta.builder = 'seller'); same map as PageBuilderEditor. */
const BUILDER_MODES = {
    admin: { api: '/page_layouts', base: '/page_builder', perm: 'page_builder' },
    seller: { api: '/seller/page_builder', base: '/seller/store_pages', perm: 'seller_page_builder' },
};

export default {
    name: 'PageBuilder',
    components: { LiveScheduleModal },
    data() {
        const seller = this.$route.meta.builder === 'seller';
        return {
            scheduleOpen: false,
            scheduleRow: null,
            pages: [],
            isLoading: false,
            filter: '',
            create: { show: false, name: '', saving: false },
            fields: [
                { key: 'name', label: __('name'), sortable: false },
                { key: 'slug', label: __('slug'), sortable: false },
                { key: 'status', label: __('status'), class: 'text-center', sortable: false },
                { key: 'published_at', label: __('published_at'), class: 'text-center', sortable: false },
                // Store pages: live window and what customers see now
                ...(seller ? [
                    { key: 'schedule', label: __('schedule'), class: 'text-center', sortable: false },
                    { key: 'schedule_state', label: __('state'), class: 'text-center', sortable: false },
                ] : []),
                { key: 'active', label: __('active'), class: 'text-center', sortable: false },
                { key: 'actions', label: __('actions'), class: 'text-center', sortable: false },
            ],
        };
    },
    computed: {
        isSeller() {
            return this.$route.meta.builder === 'seller';
        },
        mode() {
            return BUILDER_MODES[this.isSeller ? 'seller' : 'admin'];
        },
    },
    created() {
        this.loadPages();
    },
    methods: {
        formatLocal(iso) {
            if (!iso) return '';
            const d = new Date(iso);
            return isNaN(d.getTime()) ? '' : d.toLocaleString();
        },
        loadPages() {
            this.isLoading = true;
            axios.get(this.$apiUrl + this.mode.api)
                .then(res => { this.pages = res.data?.data || []; })
                .catch(() => { this.pages = []; })
                .finally(() => { this.isLoading = false; });
        },
        openCreate() {
            this.create = { show: true, name: '', saving: false };
        },
        doCreate() {
            const name = this.create.name.trim();
            if (!name || this.create.saving) return;
            this.create.saving = true;
            axios.post(this.$apiUrl + this.mode.api + '/save', { name })
                .then(res => {
                    if (res.data?.status === 0) {
                        this.showError(res.data?.message || __('something_went_wrong'));
                        return;
                    }
                    this.create.show = false;
                    const id = res.data?.data?.id;
                    if (id) this.$router.push(`${this.mode.base}/edit/${id}`);
                    else this.loadPages();
                })
                .catch(err => { this.showError(err.response?.data?.message || __('something_went_wrong')); })
                .finally(() => { this.create.saving = false; });
        },
        clonePage(page) {
            const form = new FormData();
            form.append('id', page.id);
            axios.post(this.$apiUrl + this.mode.api + '/clone', form)
                .then(res => {
                    if (res.data?.status === 0) {
                        this.showError(res.data?.message || __('something_went_wrong'));
                        return;
                    }
                    this.showMessage('success', __('page_cloned_successfully'));
                    const id = res.data?.data?.id;
                    if (id) this.$router.push(`${this.mode.base}/edit/${id}`);
                    else this.loadPages();
                })
                .catch(err => { this.showError(err.response?.data?.message || __('something_went_wrong')); });
        },
        toggleActive(page, checked) {
            const form = new FormData();
            form.append('id', page.id);
            form.append('is_active', checked ? 1 : 0);
            axios.post(this.$apiUrl + this.mode.api + '/toggle_active', form)
                .then(res => {
                    if (res.data?.status === 0) {
                        this.showError(res.data.message || __('something_went_wrong'));
                        page.is_active = !checked; // revert UI
                        return;
                    }
                    page.is_active = checked;
                    this.showMessage('success', res.data?.message || __('page_status_updated'));
                })
                .catch(err => {
                    page.is_active = !checked; // revert UI
                    this.showError(err.response?.data?.message || __('something_went_wrong'));
                });
        },
        confirmDelete(page) {
            this.$swal.fire({
                title: __('are_you_sure'),
                text: __('this_page_will_be_deleted') + ' ' + __('builder_delete_images_note', 'Images uploaded for it in the builder are deleted from this server, external storage and the Media library. Images another page or template still uses are kept.'),
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: __('yes_delete'),
                cancelButtonText: __('cancel'),
            }).then(result => {
                if (result.isConfirmed) this.deletePage(page, false);
            });
        },
        // First pass reports who still redirects to the page; a second confirm forces it.
        deletePage(page, force) {
            const form = new FormData();
            form.append('id', page.id);
            if (force) form.append('force', 1);
            axios.post(this.$apiUrl + this.mode.api + '/delete', form)
                .then(res => {
                    if (res.data?.status === 0) {
                        this.showError(res.data.message || __('something_went_wrong'));
                        return;
                    }
                    if (res.data?.data?.in_use) {
                        this.confirmForceDelete(page, res.data.data.used_by || []);
                        return;
                    }
                    this.showMessage('success', res.data?.message || __('page_deleted_successfully'));
                    this.loadPages();
                })
                .catch(err => { this.showError(err.response?.data?.message || __('something_went_wrong')); });
        },
        confirmForceDelete(page, usedBy) {
            this.$swal.fire({
                title: __('page_in_use'),
                html: '<p>' + __('page_in_use_by') + '</p><p><b>' + usedBy.map(n => this.escapeHtml(n)).join('</b>, <b>') + '</b></p><p>' + __('page_in_use_delete_anyway') + '</p>',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: __('yes_delete'),
                cancelButtonText: __('cancel'),
                confirmButtonColor: '#d33',
            }).then(result => {
                if (result.isConfirmed) this.deletePage(page, true);
            });
        },
        fmt(v) { return formatUtc(v); },
        // "Always on (store page)" / "Live 03 Dec, 10:00 → Closes 05 Dec, 22:00 → then After sale"
        scheduleText(r) {
            if (r.is_default) return __('always_on_store_page', 'Always on (store page)');
            if (!r.starts_at && !r.ends_at) return __('opened_by_link', 'By link only');
            const parts = [r.starts_at ? trf('live_x', { time: this.fmt(r.starts_at) }) : __('live_now')];
            if (r.ends_at) {
                parts.push(trf('closes_x', { time: this.fmt(r.ends_at) }));
                parts.push(trf('then_x', { name: r.fallback_page ? r.fallback_page.name : __('your_store_page', 'Your store page') }));
            }
            return parts.join(' ' + forwardArrow() + ' ');
        },
        stateLabel(s) {
            return { live: __('live'), scheduled: __('scheduled'), closed: __('closed'), open: __('open_by_link', 'Open'), inactive: __('inactive') }[s] || __('inactive');
        },
        stateClass(s) {
            return { live: 'bg-success', scheduled: 'bg-info', closed: 'bg-secondary', open: 'bg-primary', inactive: 'bg-warning' }[s] || 'bg-warning';
        },
        openSchedule(row) {
            this.scheduleRow = row;
            this.scheduleOpen = true;
        },
        cancelPublishSchedule(row) {
            const form = new FormData();
            form.append('id', row.id);
            form.append('scheduled_publish_at', '');
            axios.post(this.$apiUrl + this.mode.api + '/schedule', form)
                .then(res => {
                    if (res.data?.status === 0) { this.showError(res.data.message || __('something_went_wrong')); return; }
                    this.showMessage('success', res.data?.message || __('page_schedule_cancelled'));
                    this.loadPages();
                })
                .catch(err => { this.showError(err.response?.data?.message || __('something_went_wrong')); });
        },
        // Store pages: make a live page the one opened from the store card.
        makeStorePage(page) {
            const form = new FormData();
            form.append('id', page.id);
            axios.post(this.$apiUrl + this.mode.api + '/set_default', form)
                .then(res => {
                    if (res.data?.status === 0) {
                        this.showError(res.data.message || __('something_went_wrong'));
                        return;
                    }
                    this.showMessage('success', res.data?.message || __('store_page_updated'));
                    this.loadPages();
                })
                .catch(err => { this.showError(err.response?.data?.message || __('something_went_wrong')); });
        },
        escapeHtml(s) {
            return String(s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
        },
    },
};
</script>

<style scoped>
/* Schedule text: wraps inside the column instead of widening the table */
.pb-sched-cell { max-width: 260px; margin: 0 auto; font-size: .8rem; line-height: 1.35; color: var(--ui-text-muted); white-space: normal; }
</style>
