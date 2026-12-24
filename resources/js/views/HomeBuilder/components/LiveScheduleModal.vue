<template>
    <!-- When a home page is shown to customers: go-live time, optional closing time and the
         home page that takes over once it closes. Times are entered in local time and sent
         to the API as UTC "Y-m-d H:i:s". -->
    <b-modal :model-value="modelValue" @update:model-value="$emit('update:modelValue', $event)"
        :title="store ? __('store_page_schedule', 'Store page schedule') : __('home_page_schedule')" centered size="md"
        :ok-title="__('save')" :cancel-title="__('cancel')" :ok-disabled="saving || !valid"
        @ok.prevent="save">
        <div v-if="layout" class="hb-sched">
            <p class="text-muted small mb-3">{{ store ? __('store_page_schedule_note', 'While it is live this page is your store page (opened from your store card). When it closes, another page takes over automatically.') : __('home_page_schedule_note') }}</p>

            <label class="form-label small fw-semibold" for="hb_live_from">{{ __('go_live_from') }}</label>
            <AppDatePicker time id="hb_live_from" v-model="startsAt" />
            <small class="text-muted d-block mt-1">{{ __('go_live_from_hint') }}</small>

            <div class="form-check form-switch mt-3 mb-2 ps-0 d-flex align-items-center gap-2">
                <input id="hb_close_toggle" class="form-check-input ms-0 mt-0" type="checkbox" role="switch" v-model="closing">
                <label class="form-check-label small fw-semibold" for="hb_close_toggle">{{ __('set_closing_time') }}</label>
            </div>

            <template v-if="closing">
                <label class="form-label small fw-semibold" for="hb_close_at">{{ __('close_at') }}</label>
                <AppDatePicker time id="hb_close_at" v-model="endsAt" :min="startsAt || nowLocal" />
                <small v-if="endsAt && !endAfterStart" class="text-danger d-block mt-1">{{ __('close_time_must_be_after_start') }}</small>

                <label class="form-label small fw-semibold mt-3">{{ __('switch_after_closing') }}</label>
                <AppSelect v-model="fallbackId" :allow-empty="false"
                    :options="[{ id: '', name: defaultName }, ...(fallbackOptions || []).map(o => ({ id: o.id, name: o.name }))]" />
                <small class="text-muted d-block mt-1">{{ store ? __('switch_after_closing_store_hint', 'If empty, your store page is shown after closing.') : __('switch_after_closing_hint') }}</small>
            </template>

            <div class="hb-sched-summary mt-3">
                <CalendarClock :size="15" />
                <span>{{ summary }}</span>
            </div>
        </div>
    </b-modal>
</template>

<script>
import axios from 'axios';
import { CalendarClock } from 'lucide-vue-next';
import { utcToLocalInput, localInputToUtc, formatUtc, trf } from '../scheduleHelpers.js';

export default {
    name: 'LiveScheduleModal',
    components: { CalendarClock },
    props: {
        modelValue: { type: Boolean, default: false },
        // Row from GET /home_layouts (or the editor's layout): id, starts_at, ends_at, fallback_layout_id.
        layout: { type: Object, default: null },
        // Seller store pages: api '/seller/page_builder', fallbackField 'fallback_page_id', store true.
        api: { type: String, default: '/home_layouts' },
        fallbackField: { type: String, default: 'fallback_layout_id' },
        store: { type: Boolean, default: false },
    },
    emits: ['update:modelValue', 'saved'],
    data() {
        return { startsAt: '', endsAt: '', closing: false, fallbackId: '', options: [], saving: false };
    },
    computed: {
        nowLocal() { return utcToLocalInput(new Date().toISOString()); },
        defaultName() {
            return this.store ? __('your_store_page', 'Your store page') : __('module_default_home_page');
        },
        endAfterStart() {
            if (!this.endsAt) return true;
            const end = new Date(this.endsAt).getTime();
            const start = this.startsAt ? new Date(this.startsAt).getTime() : Date.now();
            return end > start;
        },
        valid() {
            return !this.closing || (this.endsAt && this.endAfterStart);
        },
        fallbackOptions() {
            return (this.options || [])
                .filter(o => !this.layout || Number(o.id) !== Number(this.layout.id))
                .map(o => ({
                    id: o.id,
                    name: o.name + (o.is_default ? ' (' + (this.store ? __('store_page', 'Store page') : __('default')) + ')' : '') + (o.status !== 'published' ? ' (' + __('draft') + ')' : ''),
                }));
        },
        summary() {
            const from = this.startsAt ? formatUtc(localInputToUtc(this.startsAt)) : __('immediately');
            if (!this.closing || !this.endsAt) return trf('live_from_x_always_on', { from });
            const alt = this.fallbackOptions.find(o => String(o.id) === String(this.fallbackId));
            return trf('live_from_x_until_y_then_z', {
                from,
                until: formatUtc(localInputToUtc(this.endsAt)),
                then: alt ? alt.name : this.defaultName,
            });
        },
    },
    watch: {
        modelValue(open) { if (open) this.load(); },
    },
    methods: {
        load() {
            const l = this.layout || {};
            this.startsAt = utcToLocalInput(l.starts_at);
            this.endsAt = utcToLocalInput(l.ends_at);
            this.closing = !!l.ends_at;
            this.fallbackId = l[this.fallbackField] || '';
            axios.get(this.$apiUrl + this.api + '/options')
                .then(res => { this.options = res.data?.data || []; })
                .catch(() => { this.options = []; });
        },
        save() {
            if (!this.layout || !this.valid) return;
            this.saving = true;
            const form = new FormData();
            form.append('id', this.layout.id);
            form.append('starts_at', this.startsAt ? localInputToUtc(this.startsAt) : '');
            form.append('ends_at', this.closing && this.endsAt ? localInputToUtc(this.endsAt) : '');
            form.append(this.fallbackField, this.closing && this.fallbackId ? this.fallbackId : '');
            axios.post(this.$apiUrl + this.api + '/set_schedule', form)
                .then(res => {
                    if (!res.data?.status) {
                        this.showError(res.data?.message || __('something_went_wrong'));
                        return;
                    }
                    this.showMessage('success', res.data?.message || (this.store ? __('page_schedule_saved') : __('home_page_schedule_saved')));
                    this.$emit('saved', res.data?.data || null);
                    this.$emit('update:modelValue', false);
                })
                .catch(err => this.showError(err.response?.data?.message || __('something_went_wrong')))
                .finally(() => { this.saving = false; });
        },
    },
};
</script>

<style scoped>
.hb-sched-summary {
    display: flex;
    gap: .5rem;
    align-items: flex-start;
    font-size: .8rem;
    color: var(--ui-text);
    background: var(--ui-surface-muted);
    border: 1px solid var(--ui-border);
    border-radius: .5rem;
    padding: .6rem .75rem;
}
</style>
