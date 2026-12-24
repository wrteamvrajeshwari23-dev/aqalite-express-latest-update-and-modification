<template>
    <div>
        <page-header :title="__('home_builder')">
            <template #subtitle>
                <small v-if="moduleName" class="text-muted">{{ __('home_pages_of_module') }} <strong>{{ moduleName }}</strong></small>
            </template>
        </page-header>

        <!-- What customers see right now -->
        <div v-if="!isLoading && rows.length" class="hb-live-banner mb-3">
            <span class="hb-live-dot"></span>
            <span v-if="liveRow">{{ __('customers_currently_see') }} <strong>{{ layoutName(liveRow) }}</strong></span>
            <span v-else>{{ __('no_home_page_live') }}</span>
            <span v-if="nextChange" class="text-muted ms-md-auto small">{{ nextChange }}</span>
        </div>

        <section class="section">
            <div class="card figma-main-section-card">
                <div class="card-header bg-transparent">
                    <h4 class="card-title mb-0 figma-card-title section-card-title">{{ __('home_pages') }}</h4>
                </div>
                <div class="card-body p-0">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 figma-action-bar-row">
                        <div class="flex-grow-1">
                            <search-box v-model="filter" />
                        </div>
                        <div class="d-flex flex-wrap gap-2">
                            <button class="btn btn-figma-columns d-flex align-items-center gap-2" @click="getLayouts()"
                                v-b-tooltip.hover :title="__('refresh')">
                                <i class="fa fa-refresh"></i><span>{{ __('refresh') }}</span>
                            </button>
                            <button class="btn btn-figma-filter d-flex align-items-center gap-2" @click="wizardOpen = true"
                                v-if="$can('home_builder_create')">
                                <i class="fa fa-plus"></i><span>{{ __('create_home_page') }}</span>
                            </button>
                        </div>
                    </div>

                        <data-table hide-footer :items="filteredRows" :fields="fields" :busy="isLoading">
                            <template #empty>
                                <div class="text-center text-muted py-5">
                                    <LayoutTemplate :size="34" class="d-block mx-auto mb-2 opacity-50" />
                                    {{ __('no_home_pages_yet') }}
                                </div>
                            </template>

                            <template #cell(name)="row">
                                <div class="d-flex align-items-center gap-2">
                                    <router-link v-if="$can('home_builder_update')" :to="'/home_builder/edit/' + row.item.id"
                                        class="fw-semibold text-body text-decoration-none">{{ layoutName(row.item) }}</router-link>
                                    <span v-else class="fw-semibold">{{ layoutName(row.item) }}</span>
                                    <span v-if="row.item.is_default" class="hb-chip hb-chip-primary">{{ __('default') }}</span>
                                </div>
                                <small class="text-muted">{{ __('updated') }} {{ fmt(row.item.updated_at) }}</small>
                            </template>

                            <template #cell(home_type)="row">
                                <span class="hb-chip">
                                    <component :is="row.item.home_type === 'category' ? 'FolderTree' : 'LayoutTemplate'" :size="13" />
                                    {{ row.item.home_type === 'category' ? __('category_wise') : __('module_based') }}
                                </span>
                            </template>

                            <template #cell(status)="row">
                                <span class="figma-status-pill" :class="row.item.status === 'published' ? 'bg-success' : 'bg-secondary'">
                                    {{ row.item.status === 'published' ? __('published') : __('draft') }}
                                </span>
                                <div v-if="row.item.scheduled_publish_at" class="small text-muted mt-1 d-flex align-items-center justify-content-center gap-1">
                                    <CalendarClock :size="12" /> {{ __('publishes') }} {{ fmt(row.item.scheduled_publish_at) }}
                                    <button v-if="$can('home_builder_publish')" type="button" class="btn btn-link btn-sm p-0 text-danger"
                                        v-b-tooltip.hover :title="__('cancel_schedule')" @click="cancelPublishSchedule(row.item)"><X :size="12" /></button>
                                </div>
                            </template>

                            <template #cell(schedule)="row">
                                <div class="hb-sched-cell">{{ scheduleText(row.item) }}</div>
                            </template>

                            <template #cell(schedule_state)="row">
                                <span class="figma-status-pill" :class="stateClass(row.item.schedule_state)">
                                    {{ stateLabel(row.item.schedule_state) }}
                                </span>
                            </template>

                            <template #cell(is_active)="row">
                                <div class="form-check form-switch m-0 d-flex justify-content-center ps-0"
                                    v-b-tooltip.hover :title="activeHint(row.item)">
                                    <input type="checkbox" class="form-check-input" :checked="!!row.item.is_active"
                                        :disabled="row.item.status !== 'published' || row.item.is_default || !$can('home_builder_update')"
                                        @change="toggleActive(row.item, $event.target.checked, $event)">
                                </div>
                            </template>

                            <template #cell(actions)="row">
                                <div class="hb-row-actions">
                                    <button v-if="$can('home_builder_update')" class="figma-action-btn"
                                        @click="$router.push('/home_builder/edit/' + row.item.id)" v-b-tooltip.hover :title="__('edit')">
                                        <i class="bi bi-pencil-square"></i>
                                    </button>
                                    <button v-if="$can('home_builder_publish')" class="figma-action-btn"
                                        @click="openSchedule(row.item)" v-b-tooltip.hover :title="__('home_page_schedule')">
                                        <i class="bi bi-calendar-range"></i>
                                    </button>
                                    <button v-if="$can('home_builder_update') && row.item.status === 'published' && !row.item.is_default"
                                        class="figma-action-btn" @click="makeDefault(row.item)" v-b-tooltip.hover :title="__('make_default')">
                                        <i class="bi bi-star"></i>
                                    </button>
                                    <button v-if="$can('home_builder_create')" class="figma-action-btn"
                                        @click="cloneLayout(row.item)" v-b-tooltip.hover :title="__('clone')">
                                        <i class="bi bi-files"></i>
                                    </button>
                                    <button v-if="$can('home_builder_delete') && !row.item.is_default" class="figma-action-btn figma-delete-btn"
                                        @click="deleteLayout(row.item)" v-b-tooltip.hover :title="__('delete')">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </div>
                            </template>
                        </data-table>
                </div>
            </div>
        </section>

        <HomeBuilderWizard v-if="wizardOpen" :existing-layouts="rows" @complete="onWizardComplete" @close="wizardOpen = false" />
        <LiveScheduleModal v-model="scheduleOpen" :layout="scheduleRow" @saved="getLayouts" />
    </div>
</template>

<script>
import axios from 'axios';
import HomeBuilderWizard from './components/HomeBuilderWizard.vue';
import LiveScheduleModal from './components/LiveScheduleModal.vue';
import { formatUtc, trf } from './scheduleHelpers.js';
import { forwardArrow } from '../../utils/direction';
import { LayoutTemplate, FolderTree, CalendarClock, X } from 'lucide-vue-next';

export default {
    name: 'HomeBuilder',
    components: { HomeBuilderWizard, LiveScheduleModal, LayoutTemplate, FolderTree, CalendarClock, X },
    data() {
        return {
            rows: [],
            isLoading: false,
            filter: '',
            wizardOpen: false,
            scheduleOpen: false,
            scheduleRow: null,
            moduleName: '',
            modules: [],
            languageId: null,
        };
    },
    computed: {
        fields() {
            return [
                { key: 'name', label: __('name') },
                { key: 'home_type', label: __('type'), class: 'text-center' },
                { key: 'status', label: __('status'), class: 'text-center' },
                { key: 'schedule', label: __('schedule'), class: 'text-center' },
                { key: 'schedule_state', label: __('state'), class: 'text-center' },
                { key: 'is_active', label: __('active'), class: 'text-center' },
                { key: 'actions', label: __('action'), class: 'text-end' },
            ];
        },
        filteredRows() {
            const q = this.filter.trim().toLowerCase();
            return q ? this.rows.filter(r => String(r.name || '').toLowerCase().includes(q)) : this.rows;
        },
        liveRow() {
            return this.rows.find(r => r.is_live) || null;
        },
        // Next automatic switch the admin should know about.
        nextChange() {
            const live = this.liveRow;
            if (live && live.ends_at) {
                const alt = live.fallback_layout ? this.layoutName(live.fallback_layout) : __('module_default_home_page');
                return trf('switches_to_x_at_y', { name: alt, time: this.fmt(live.ends_at) });
            }
            const upcoming = this.rows
                .filter(r => r.schedule_state === 'scheduled' && r.starts_at)
                .sort((a, b) => String(a.starts_at).localeCompare(String(b.starts_at)))[0];
            return upcoming ? trf('x_goes_live_at_y', { name: this.layoutName(upcoming), time: this.fmt(upcoming.starts_at) }) : '';
        },
    },
    created() {
        this.getLayouts();
        Promise.all([
            axios.get(this.$apiUrl + '/modules'),
            axios.get(this.$apiUrl + '/active_languages'),
        ]).then(([res, langs]) => {
            const locale = window.appLocale || 'en';
            const lang = (langs.data?.data || []).find(l => l.code === locale);
            this.languageId = lang ? lang.id : null;
            this.modules = res.data?.data || [];
            const id = Number(localStorage.getItem('active_module_id')) || 0;
            const mod = this.modules.find(m => Number(m.id) === id);
            this.moduleName = mod ? this.moduleLabel(mod) : '';
        }).catch(() => {});
    },
    methods: {
        fmt(v) { return formatUtc(v); },
        // Module name in the panel language (falls back to the stored name).
        moduleLabel(mod) {
            const t = this.languageId && Array.isArray(mod.translations)
                ? mod.translations.find(x => x.language_id === this.languageId) : null;
            return (t && t.name) || mod.name;
        },
        // Layouts auto-created for a module are named "<module> Home" / "<module> Default Home".
        // Show those in the panel language; names typed by an admin are shown as they are.
        layoutName(layout) {
            const name = layout && layout.name ? String(layout.name) : '';
            for (const m of this.modules) {
                if (name === m.name + ' Home') return trf('module_home_name', { name: this.moduleLabel(m) });
                if (name === m.name + ' Default Home') return trf('module_default_home_name', { name: this.moduleLabel(m) });
            }
            return name;
        },
        getLayouts() {
            this.isLoading = true;
            axios.get(this.$apiUrl + '/home_layouts')
                .then(res => { const moduleId = Number(localStorage.getItem('active_module_id')) || 1;
                    this.rows = (res.data?.data || []).filter(r => Number(r.module_id) === moduleId); })
                .catch(() => this.showError(__('something_went_wrong')))
                .finally(() => { this.isLoading = false; });
        },
        scheduleText(r) {
            if (!r.starts_at && !r.ends_at) return r.is_default ? __('always_on_default') : __('always_on');
            const parts = [];
            parts.push(r.starts_at ? trf('live_x', { time: this.fmt(r.starts_at) }) : __('live_now'));
            if (r.ends_at) {
                parts.push(trf('closes_x', { time: this.fmt(r.ends_at) }));
                parts.push(trf('then_x', { name: r.fallback_layout ? this.layoutName(r.fallback_layout) : __('module_default_home_page') }));
            }
            return parts.join(' ' + forwardArrow() + ' ');
        },
        stateLabel(s) {
            return { live: __('live'), scheduled: __('scheduled'), closed: __('closed'), inactive: __('inactive') }[s] || __('inactive');
        },
        stateClass(s) {
            return { live: 'bg-success', scheduled: 'bg-info', closed: 'bg-secondary', inactive: 'bg-warning' }[s] || 'bg-warning';
        },
        activeHint(r) {
            if (r.is_default) return __('default_home_page_always_active');
            if (r.status !== 'published') return __('publish_before_activating');
            return r.is_active ? __('active') : __('inactive');
        },
        openSchedule(row) {
            this.scheduleRow = row;
            this.scheduleOpen = true;
        },
        post(url, data) {
            const form = new FormData();
            Object.keys(data).forEach(k => form.append(k, data[k] == null ? '' : data[k]));
            return axios.post(this.$apiUrl + url, form);
        },
        handle(promise, successKey) {
            return promise.then((res) => {
                if (!res.data?.status) { this.showError(res.data?.message || __('something_went_wrong')); return false; }
                this.showMessage('success', res.data?.message || __(successKey));
                this.getLayouts();
                return true;
            }).catch(err => { this.showError(err.response?.data?.message || __('something_went_wrong')); return false; });
        },
        onWizardComplete(payload) {
            axios.post(this.$apiUrl + '/home_layouts/save', payload).then((res) => {
                if (!res.data?.status || !res.data?.data?.id) {
                    this.showError(res.data?.message || __('something_went_wrong'));
                    return;
                }
                this.wizardOpen = false;
                this.$router.push('/home_builder/edit/' + res.data.data.id);
            }).catch(err => this.showError(err.response?.data?.message || __('something_went_wrong')));
        },
        toggleActive(row, value, ev) {
            this.handle(this.post('/home_layouts/toggle_active', { id: row.id, is_active: value ? 1 : 0 }), 'home_layout_status_updated')
                .then((ok) => { if (!ok && ev && ev.target) ev.target.checked = !value; });
        },
        makeDefault(row) {
            this.$swal.fire({
                title: __('make_default'), text: trf('make_x_default_confirm', { name: this.layoutName(row) }), icon: 'question',
                showCancelButton: true, confirmButtonText: __('yes_sure'), cancelButtonText: __('cancel'),
            }).then(r => { if (r.isConfirmed) this.handle(this.post('/home_layouts/set_default', { id: row.id }), 'default_home_page_updated'); });
        },
        cloneLayout(row) {
            this.$swal.fire({
                title: __('clone'), input: 'text', inputValue: row.name + ' (' + __('copy') + ')',
                showCancelButton: true, confirmButtonText: __('clone'), cancelButtonText: __('cancel'),
                inputValidator: v => (!v || !v.trim() ? __('required') : null),
            }).then(r => { if (r.isConfirmed) this.handle(this.post('/home_layouts/clone', { id: row.id, name: r.value.trim() }), 'home_layout_cloned_successfully'); });
        },
        cancelPublishSchedule(row) {
            this.handle(this.post('/home_layouts/schedule', { id: row.id, scheduled_publish_at: '' }), 'home_layout_schedule_cancelled');
        },
        deleteLayout(row) {
            this.$swal.fire({
                title: __('are_you_sure'), text: __('you_want_be_able_to_revert_this') + ' ' + __('builder_delete_images_note', 'Images uploaded for it in the builder are deleted from this server, external storage and the Media library. Images another page or template still uses are kept.'), icon: 'warning',
                showCancelButton: true, confirmButtonText: __('yes_delete_it'), cancelButtonText: __('cancel'),
            }).then(r => { if (r.isConfirmed) this.handle(this.post('/home_layouts/delete', { id: row.id }), 'home_layout_deleted_successfully'); });
        },
    },
};
</script>

<style scoped>
.hb-live-banner {
    display: flex;
    align-items: center;
    gap: .6rem;
    flex-wrap: wrap;
    padding: .7rem 1rem;
    border-radius: var(--ui-radius-lg, 12px);
    background: var(--ui-surface);
    border: 1px solid var(--ui-border);
    color: var(--ui-text);
    font-size: .9rem;
}
.hb-live-dot {
    width: 9px;
    height: 9px;
    border-radius: 50%;
    background: #22c55e;
    box-shadow: 0 0 0 4px color-mix(in srgb, #22c55e 20%, transparent);
    flex: none;
}
.hb-chip {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    font-size: .72rem;
    font-weight: 600;
    padding: 2px 9px;
    border-radius: 999px;
    color: var(--ui-text-muted);
    background: var(--ui-surface-muted);
    border: 1px solid var(--ui-border);
    white-space: nowrap;
}
.hb-chip-primary {
    color: var(--theme-primary-500);
    background: color-mix(in srgb, var(--theme-primary-500) 10%, transparent);
    border-color: color-mix(in srgb, var(--theme-primary-500) 35%, transparent);
}
.hb-sched-cell {
    font-size: .8rem;
    color: var(--ui-text-muted);
    min-width: 150px;
    max-width: 320px;
    margin-inline: auto;
    white-space: normal;
}
/* Row actions: three per line in a tidy grid below 1500px (five buttons wrapped 4 + 1 and squeezed the
   schedule column); one line on wide screens. */
.hb-row-actions {
    display: grid;
    grid-template-columns: repeat(3, auto);
    gap: 4px;
    justify-content: end;
}
/* v-b-tooltip adds an empty <span> after each button; keep it out of the grid cells */
:deep(.hb-row-actions > span) { position: absolute; width: 0; height: 0; }
@media (min-width: 1500px) {
    .hb-row-actions { display: flex; flex-wrap: nowrap; justify-content: flex-end; }
}
/* Wide screens have room: keep the schedule ("Live 03 Nov, 06:05 → Closes …") to about two lines.
   Below 1500px it keeps a 150px minimum (more would make the table scroll sideways at 1366px). */
@media (min-width: 1500px) {
    .hb-sched-cell { min-width: 200px; }
}
</style>
