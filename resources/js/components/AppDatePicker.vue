<template>
    <div class="app-date" :class="[size ? 'app-date--' + size : '', { 'is-disabled': disabled, 'is-open': open }]">
        <!-- keeps native "required" form validation working -->
        <input v-if="required || name" class="app-date__native" tabindex="-1" aria-hidden="true" :name="name" :required="required" :value="modelValue ? String(modelValue) : ''">
        <button :id="id" ref="trigger" type="button" class="app-date__trigger" :disabled="disabled" :aria-expanded="open ? 'true' : 'false'"
            aria-haspopup="dialog" :aria-label="ariaLabel || placeholderText" @click="togglePanel">
            <svg class="app-date__icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M7 2v2H5a2 2 0 0 0-2 2v13a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6a2 2 0 0 0-2-2h-2V2h-2v2H9V2H7Zm-2 7h14v10H5V9Z"/></svg>
            <span class="app-date__text" :class="{ 'is-placeholder': !display }">{{ display || placeholderText }}</span>
            <span v-if="clearable && modelValue && !disabled && !required" class="app-date__clear" role="button" tabindex="0"
                :aria-label="__('clear', 'Clear')" @click.stop="clear" @keydown.enter.stop.prevent="clear">×</span>
        </button>

        <Teleport to="body">
            <div v-if="open" ref="panel" class="app-cal-panel" :class="'is-' + pos.placement" :style="panelStyle" role="dialog"
                :aria-label="placeholderText">
                <template v-if="view === 'days'">
                    <CalendarMonth :month="month" :selected="datePart" :min="minDate" :max="maxDate"
                        @pick="pick" @prev="shift(-1)" @next="shift(1)" @title="view = 'years'" />
                </template>
                <div v-else class="cal-years">
                    <div class="cal-month__head">
                        <button type="button" class="cal-nav" :aria-label="__('previous', 'Previous')" @click="yearPage -= 12">‹</button>
                        <span class="cal-month__title">{{ yearPage }} – {{ yearPage + 11 }}</span>
                        <button type="button" class="cal-nav" :aria-label="__('next', 'Next')" @click="yearPage += 12">›</button>
                    </div>
                    <div class="cal-years__grid">
                        <button v-for="y in 12" :key="y" type="button" class="cal-chip"
                            :class="{ 'is-selected': yearPage + y - 1 === Number(month.slice(0, 4)) }"
                            @click="pickYear(yearPage + y - 1)">{{ yearPage + y - 1 }}</button>
                    </div>
                    <div class="cal-years__grid cal-years__grid--months">
                        <button v-for="(m, i) in monthNames" :key="m" type="button" class="cal-chip"
                            :class="{ 'is-selected': i + 1 === Number(month.slice(5)) }" @click="pickMonth(i)">{{ m }}</button>
                    </div>
                </div>
                <div v-if="time" class="cal-time">
                    <label :for="uid + '-time'">{{ __('time', 'Time') }}</label>
                    <input :id="uid + '-time'" v-model="timeValue" type="time" class="cal-time__input" @change="emitValue(datePart || today)">
                </div>
                <div class="cal-foot">
                    <button type="button" class="cal-link" :disabled="!!((minDate && today < minDate) || (maxDate && today > maxDate))"
                        @click="pick(today)">{{ __('today', 'Today') }}</button>
                    <button v-if="clearable && !required" type="button" class="cal-link" @click="clear">{{ __('clear', 'Clear') }}</button>
                    <button v-if="time" type="button" class="cal-btn" @click="closePanel">{{ __('done', 'Done') }}</button>
                </div>
            </div>
        </Teleport>
    </div>
</template>

<script>
import moment from 'moment';
import CalendarMonth from './date/CalendarMonth.vue';
import popover from './date/popover';

let seq = 0;

/**
 * Single-date picker used everywhere instead of <input type="date"> / type="datetime-local".
 * v-model: 'YYYY-MM-DD' (or 'YYYY-MM-DDTHH:mm' with `time`), '' when empty. Emits 'change' after the update.
 * min / max: 'YYYY-MM-DD' (a datetime string is also accepted; its date part is used).
 */
export default {
    name: 'AppDatePicker',
    components: { CalendarMonth },
    mixins: [popover],
    props: {
        modelValue: { type: [String, Date], default: '' },
        time: { type: Boolean, default: false },
        min: { type: String, default: '' },
        max: { type: String, default: '' },
        placeholder: { type: String, default: '' },
        displayFormat: { type: String, default: '' },
        clearable: { type: Boolean, default: true },
        required: { type: Boolean, default: false },
        disabled: { type: Boolean, default: false },
        size: { type: String, default: '' },
        id: { type: String, default: undefined },
        name: { type: String, default: undefined },
        ariaLabel: { type: String, default: '' },
    },
    emits: ['update:modelValue', 'change'],
    data() {
        return { uid: 'appdate' + (++seq), month: moment().format('YYYY-MM'), view: 'days', yearPage: 0, timeValue: '09:00' };
    },
    computed: {
        parsed() {
            if (!this.modelValue) return null;
            const m = this.modelValue instanceof Date ? moment(this.modelValue) : moment(this.modelValue, ['YYYY-MM-DDTHH:mm:ss', 'YYYY-MM-DDTHH:mm', 'YYYY-MM-DD HH:mm:ss', 'YYYY-MM-DD'], true);
            return m.isValid() ? m : null;
        },
        datePart() { return this.parsed ? this.parsed.format('YYYY-MM-DD') : ''; },
        minDate() { return (this.min || '').slice(0, 10); },
        maxDate() { return (this.max || '').slice(0, 10); },
        today() { return moment().format('YYYY-MM-DD'); },
        display() {
            if (!this.parsed) return '';
            return this.parsed.format(this.displayFormat || (this.time ? 'DD MMM YYYY, hh:mm A' : 'DD MMM YYYY'));
        },
        placeholderText() { return this.placeholder || (this.time ? this.__('select_date_time', 'Select date & time') : this.__('select_date', 'Select date')); },
        monthNames() { return moment.monthsShort(); },
    },
    methods: {
        onOpened() {
            this.view = 'days';
            this.month = (this.datePart || this.clampToday()).slice(0, 7);
            if (this.parsed && this.time) this.timeValue = this.parsed.format('HH:mm');
            const y = Number(this.month.slice(0, 4));
            this.yearPage = y - (y % 12);
            this.$nextTick(this.place);
        },
        clampToday() {
            if (this.maxDate && this.today > this.maxDate) return this.maxDate;
            if (this.minDate && this.today < this.minDate) return this.minDate;
            return this.today;
        },
        shift(n) { this.month = moment(this.month + '-01').add(n, 'month').format('YYYY-MM'); },
        pickYear(y) { this.month = y + this.month.slice(4); },
        pickMonth(i) { this.month = this.month.slice(0, 5) + String(i + 1).padStart(2, '0'); this.view = 'days'; this.$nextTick(this.place); },
        pick(date) {
            this.month = date.slice(0, 7);
            this.emitValue(date);
            if (!this.time) { this.closePanel(); this.$refs.trigger && this.$refs.trigger.focus(); }
        },
        emitValue(date) {
            const v = this.time ? date + 'T' + (this.timeValue || '00:00') : date;
            this.$emit('update:modelValue', v);
            this.$nextTick(() => this.$emit('change', v));
        },
        clear() {
            this.$emit('update:modelValue', '');
            this.$nextTick(() => this.$emit('change', ''));
            this.closePanel();
        },
    },
};
</script>
