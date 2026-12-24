<template>
    <div class="app-date app-date--range" :class="[size ? 'app-date--' + size : '', { 'is-disabled': disabled, 'is-open': open }]">
        <button :id="id" ref="trigger" type="button" class="app-date__trigger" :disabled="disabled" :aria-expanded="open ? 'true' : 'false'"
            aria-haspopup="dialog" :aria-label="ariaLabel || placeholderText" @click="togglePanel">
            <svg class="app-date__icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M7 2v2H5a2 2 0 0 0-2 2v13a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6a2 2 0 0 0-2-2h-2V2h-2v2H9V2H7Zm-2 7h14v10H5V9Z"/></svg>
            <span class="app-date__text" :class="{ 'is-placeholder': !display }">{{ display || placeholderText }}</span>
            <span v-if="clearable && hasValue && !disabled" class="app-date__clear" role="button" tabindex="0"
                :aria-label="__('clear', 'Clear')" @click.stop="clear" @keydown.enter.stop.prevent="clear">×</span>
        </button>

        <Teleport to="body">
            <div v-if="open" ref="panel" class="app-cal-panel app-cal-panel--range" :class="['is-' + pos.placement, { 'is-custom': custom }]"
                :style="panelStyle" role="dialog" :aria-label="placeholderText">
                <div v-if="presetList.length" class="cal-presets" role="listbox">
                    <button v-for="p in presetList" :key="p.key" type="button" class="cal-preset" role="option"
                        :class="{ 'is-selected': !custom && activeKey === p.key }" :aria-selected="!custom && activeKey === p.key ? 'true' : 'false'"
                        @click="applyPreset(p)">
                        <span>{{ p.text }}</span><small>{{ p.hint }}</small>
                    </button>
                    <button v-if="allowCustom" type="button" class="cal-preset" role="option"
                        :class="{ 'is-selected': custom || activeKey === 'custom' }" @click="startCustom">
                        <span>{{ __('custom_range', 'Custom range') }}</span><small>{{ __('pick_start_end', 'Pick start and end') }}</small>
                    </button>
                </div>
                <div v-if="custom" class="cal-custom">
                    <div class="cal-custom__months">
                        <CalendarMonth :month="month" :start="draftStart" :end="draftEnd" :hover="hoverDate" :min="minStr" :max="maxStr"
                            :show-next="single" @pick="pickDay" @hover="hoverDate = $event" @prev="shift(-1)" @next="shift(1)" />
                        <CalendarMonth v-if="!single" :month="nextMonth" :start="draftStart" :end="draftEnd" :hover="hoverDate"
                            :min="minStr" :max="maxStr" :show-prev="false" @pick="pickDay" @hover="hoverDate = $event" @next="shift(1)" />
                    </div>
                    <div class="cal-foot">
                        <span class="cal-foot__summary">{{ draftSummary }}</span>
                        <button type="button" class="cal-link" @click="closePanel">{{ __('cancel', 'Cancel') }}</button>
                        <button type="button" class="cal-btn" :disabled="!draftStart" @click="applyCustom">{{ __('apply', 'Apply') }}</button>
                    </div>
                </div>
            </div>
        </Teleport>
    </div>
</template>

<script>
import moment from 'moment';
import CalendarMonth from './date/CalendarMonth.vue';
import popover from './date/popover';
import { DATE_RANGE_PRESETS } from '../config/ui';

const F = 'YYYY-MM-DD';

/**
 * Date range picker used everywhere instead of vue3-daterange-picker.
 * Fixed ranges come from DATE_RANGE_PRESETS (config/ui.js); "Custom range" opens a two-month calendar.
 * v-model: { startDate, endDate } as Date objects (start 00:00, end 23:59:59.999), both null when empty,
 * the same shape the old picker used, so existing moment(...).format() code keeps working.
 * Emits 'change' (after the parent's value is updated) and 'preset' with the chosen preset key.
 */
export default {
    name: 'AppDateRange',
    components: { CalendarMonth },
    mixins: [popover],
    props: {
        modelValue: { type: Object, default: () => ({ startDate: null, endDate: null }) },
        presets: { type: Array, default: () => DATE_RANGE_PRESETS },
        allowCustom: { type: Boolean, default: true },
        minDate: { type: [String, Date], default: '' },
        maxDate: { type: [String, Date], default: '' },
        placeholder: { type: String, default: '' },
        clearable: { type: Boolean, default: true },
        disabled: { type: Boolean, default: false },
        size: { type: String, default: '' },
        id: { type: String, default: undefined },
        ariaLabel: { type: String, default: '' },
    },
    emits: ['update:modelValue', 'change', 'preset'],
    data() {
        return { custom: false, draftStart: '', draftEnd: '', hoverDate: '', month: moment().format('YYYY-MM'), single: false };
    },
    computed: {
        start() { const v = this.modelValue && this.modelValue.startDate; return v ? moment(v).format(F) : ''; },
        end() { const v = this.modelValue && this.modelValue.endDate; return v ? moment(v).format(F) : (this.start || ''); },
        hasValue() { return !!this.start; },
        minStr() { return this.minDate ? moment(this.minDate).format(F) : ''; },
        maxStr() { return this.maxDate ? moment(this.maxDate).format(F) : ''; },
        presetList() {
            return this.presets.map(p => {
                const [s, e] = this.presetDates(p);
                return { ...p, text: this.__(p.label, p.fallback), s, e, hint: '\u2066' + (s === e ? moment(s).format('DD MMM') : moment(s).format('DD MMM YY') + ' – ' + moment(e).format('DD MMM YY')) + '\u2069' };
            });
        },
        activeKey() {
            if (!this.hasValue) return '';
            const p = this.presetList.find(x => x.s === this.start && x.e === this.end);
            return p ? p.key : 'custom';
        },
        display() {
            if (!this.hasValue) return '';
            const p = this.presetList.find(x => x.key === this.activeKey);
            const span = this.start === this.end ? moment(this.start).format('DD MMM YYYY')
                : moment(this.start).format('DD MMM YYYY') + ' – ' + moment(this.end).format('DD MMM YYYY');
            // LRI…PDI keeps "24 Oct 2026 – 23 Nov 2026" in reading order inside Arabic (RTL) text; invisible in LTR
            return p ? p.text + ' · ' + '\u2066' + span + '\u2069' : '\u2066' + span + '\u2069';
        },
        placeholderText() { return this.placeholder || this.__('select_date_range', 'Select date range'); },
        nextMonth() { return moment(this.month + '-01').add(1, 'month').format('YYYY-MM'); },
        draftSummary() {
            if (!this.draftStart) return this.__('pick_start_date', 'Pick the start date');
            if (!this.draftEnd) return '\u2066' + moment(this.draftStart).format('DD MMM YYYY') + '\u2069' + ' – ' + this.__('pick_end_date', 'pick the end date');
            return '\u2066' + moment(this.draftStart).format('DD MMM YYYY') + ' – ' + moment(this.draftEnd).format('DD MMM YYYY') + '\u2069';
        },
    },
    methods: {
        presetDates(p) {
            const today = moment();
            let s = today.clone();
            if (p.amount > 0) s = today.clone().subtract(p.amount, p.unit).add(1, 'day');
            if (this.minStr && s.format(F) < this.minStr) s = moment(this.minStr);
            return [s.format(F), today.format(F)];
        },
        onOpened() {
            this.single = window.innerWidth < 640;
            // No fixed ranges given (e.g. a "Custom range" chip): open straight into the calendar.
            this.custom = this.activeKey === 'custom' || (!this.presets.length && this.allowCustom);
            this.draftStart = this.custom ? this.start : '';
            this.draftEnd = this.custom ? this.end : '';
            this.hoverDate = '';
            const base = this.custom && this.start ? this.start : moment().format(F);
            this.month = moment(base).subtract(this.single || this.custom ? 0 : 1, 'month').format('YYYY-MM');
            if (!this.single && this.custom && this.start.slice(0, 7) === moment().format('YYYY-MM')) this.month = moment(this.start).subtract(1, 'month').format('YYYY-MM');
            this.$nextTick(this.place);
        },
        startCustom() {
            this.custom = true;
            this.draftStart = this.hasValue ? this.start : '';
            this.draftEnd = this.hasValue ? this.end : '';
            const anchor = this.draftEnd || moment().format(F);
            this.month = moment(anchor).subtract(this.single ? 0 : 1, 'month').format('YYYY-MM');
            this.$nextTick(this.place);
        },
        shift(n) { this.month = moment(this.month + '-01').add(n, 'month').format('YYYY-MM'); },
        pickDay(d) {
            if (!this.draftStart || this.draftEnd) { this.draftStart = d; this.draftEnd = ''; return; }
            if (d < this.draftStart) { this.draftEnd = this.draftStart; this.draftStart = d; } else this.draftEnd = d;
        },
        applyPreset(p) {
            this.emitRange(p.s, p.e, p.key);
            this.closePanel();
        },
        applyCustom() {
            this.emitRange(this.draftStart, this.draftEnd || this.draftStart, 'custom');
            this.closePanel();
        },
        emitRange(s, e, key) {
            const v = { startDate: moment(s, F).startOf('day').toDate(), endDate: moment(e, F).endOf('day').toDate() };
            this.$emit('update:modelValue', v);
            this.$emit('preset', key);
            this.$nextTick(() => this.$emit('change', v));
        },
        clear() {
            const v = { startDate: null, endDate: null };
            this.$emit('update:modelValue', v);
            this.$emit('preset', '');
            this.$nextTick(() => this.$emit('change', v));
            this.closePanel();
        },
    },
};
</script>
