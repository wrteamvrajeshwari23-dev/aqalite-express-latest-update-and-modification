<template>
    <div class="hb-fx-fields">
        <EffectLayers :value="cfg" :header="header" />

        <div class="hb-fx-cal-head">
            <span class="hb-fx-lbl">{{ tr('effect_calendar', 'Effect calendar') }}</span>
            <button type="button" class="btn btn-sm btn-outline-primary" :disabled="entries.length >= max" @click="add">
                + {{ tr('effect_add_date', 'Add dates') }}
            </button>
        </div>
        <small class="hb-fx-note">{{ tr('effect_calendar_hint', 'On these dates the calendar effect replaces the effect above. If dates overlap, the first one in the list is used.') }}</small>

        <div v-for="(entry, i) in entries" :key="i" class="hb-fx-entry">
            <div class="hb-fx-entry-head">
                <input type="text" class="form-control form-control-sm" maxlength="40" v-model="entry.name"
                    :placeholder="tr('effect_entry_name', 'Name, for example New Year')">
                <button type="button" class="btn btn-sm btn-outline-danger" :title="__('remove')" :aria-label="__('remove')" @click="remove(i)">×</button>
            </div>
            <EffectLayers :value="entry" :header="header" />
            <label class="hb-fx-lbl">{{ tr('effect_from', 'Show from') }}</label>
            <AppDatePicker time size="sm" :model-value="local(entry.starts_at)" @update:model-value="setTime(entry, 'starts_at', $event)" />
            <label class="hb-fx-lbl">{{ tr('effect_until', 'Show until') }}</label>
            <AppDatePicker time size="sm" :model-value="local(entry.ends_at)" :min="local(entry.starts_at)" @update:model-value="setTime(entry, 'ends_at', $event)" />
            <label class="form-check hb-fx-check">
                <input type="checkbox" class="form-check-input" v-model="entry.yearly">
                <span class="form-check-label">{{ tr('effect_yearly', 'Repeat every year') }}</span>
            </label>
            <small class="hb-fx-status" :class="statusClass(entry)">{{ statusText(entry) }}</small>
            <button type="button" class="btn btn-sm btn-outline-secondary" :aria-pressed="previewing(entry) ? 'true' : 'false'"
                :class="{ active: previewing(entry) }" @click="togglePreview(entry)">
                {{ previewing(entry) ? tr('effect_stop_preview', 'Stop preview') : tr('effect_preview', 'Show in preview') }}
            </button>
        </div>
    </div>
</template>

<script>
import EffectLayers from './EffectLayers.vue';
import { utcToLocalInput, localInputToUtc, formatUtc } from '../scheduleHelpers.js';
import { effectPreview, entryState } from '../effectHelpers.js';

export default {
    name: 'EffectFields',
    components: { EffectLayers },
    // The header or block config: the default effect_* keys and effect_calendar.
    props: {
        cfg: { type: Object, required: true },
        header: { type: Boolean, default: false },
    },
    data() {
        return { max: 12 };
    },
    computed: {
        entries() { return this.cfg.effect_calendar || []; },
    },
    watch: {
        cfg() { effectPreview.entry = null; },
    },
    beforeUnmount() {
        effectPreview.entry = null;
    },
    methods: {
        tr(key, fallback) { const v = this.__(key); return v && v !== key ? v : fallback; },
        add() {
            if (!this.cfg.effect_calendar) this.cfg.effect_calendar = [];
            this.cfg.effect_calendar.push({ name: '', effect: 'snow', starts_at: '', ends_at: '', yearly: false });
        },
        remove(i) {
            if (this.previewing(this.entries[i])) effectPreview.entry = null;
            this.cfg.effect_calendar.splice(i, 1);
        },
        local(value) { return utcToLocalInput(value); },
        setTime(entry, key, value) { entry[key] = localInputToUtc(value); },
        previewing(entry) { return effectPreview.entry === entry; },
        togglePreview(entry) { effectPreview.entry = this.previewing(entry) ? null : entry; },
        statusClass(entry) {
            const state = entryState(entry);
            return { 'text-success': state === 'live', 'text-danger': ['ended', 'invalid', 'incomplete'].includes(state) };
        },
        statusText(entry) {
            switch (entryState(entry)) {
                case 'incomplete': return this.tr('effect_dates_needed', 'Select both dates, or it is not shown.');
                case 'invalid': return this.tr('effect_end_before_start', 'End time must be after start time.');
                case 'ended': return this.tr('effect_ended', 'Ended: customers do not see this effect.');
                case 'live': return this.tr('effect_live_now', 'Showing now');
                default: return entry.yearly && new Date() > new Date(this.local(entry.starts_at))
                    ? this.tr('effect_returns_yearly', 'Returns on the same dates every year.')
                    : this.tr('effect_starts_on', 'Starts on') + ' ' + formatUtc(entry.starts_at);
            }
        },
    },
};
</script>

<style scoped>
.hb-fx-fields { display: grid; gap: 6px; }
.hb-fx-lbl { margin: 4px 0 0; font-size: 12px; font-weight: 600; color: var(--ui-text); }
.hb-fx-cal-head { display: flex; align-items: center; justify-content: space-between; gap: 10px; margin-top: 8px; padding-top: 10px; border-top: 1px solid var(--ui-border); }
.hb-fx-cal-head .hb-fx-lbl { margin: 0; }
.hb-fx-note { color: var(--ui-text-muted); }
.hb-fx-entry { display: grid; gap: 6px; padding: 10px; border: 1px solid var(--ui-border); border-radius: 10px; background: var(--ui-surface); }
.hb-fx-entry-head { display: flex; gap: 8px; align-items: center; }
.hb-fx-check { display: flex; align-items: center; gap: 8px; margin: 4px 0 0; padding: 0; font-size: 12px; color: var(--ui-text); }
.hb-fx-check .form-check-input { margin: 0; }
.hb-fx-status { font-weight: 600; color: var(--ui-text); }
</style>
