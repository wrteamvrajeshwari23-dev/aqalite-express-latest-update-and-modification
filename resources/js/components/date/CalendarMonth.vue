<template>
    <div class="cal-month">
        <div class="cal-month__head">
            <button v-if="showPrev" type="button" class="cal-nav" :aria-label="__('previous_month', 'Previous month')" @click="$emit('prev')">‹</button>
            <span v-else class="cal-nav cal-nav--ghost"></span>
            <button type="button" class="cal-month__title" @click="$emit('title')">{{ title }}</button>
            <button v-if="showNext" type="button" class="cal-nav" :aria-label="__('next_month', 'Next month')" @click="$emit('next')">›</button>
            <span v-else class="cal-nav cal-nav--ghost"></span>
        </div>
        <div class="cal-grid" role="grid">
            <span v-for="d in weekdays" :key="'w' + d" class="cal-wd">{{ d }}</span>
            <button v-for="c in cells" :key="c.key" type="button" class="cal-day" :disabled="c.disabled"
                :class="{
                    'is-out': !c.inMonth, 'is-today': c.today, 'is-selected': c.selected,
                    'is-start': c.start, 'is-end': c.end, 'is-in-range': c.inRange,
                }"
                :aria-pressed="c.selected || c.start || c.end ? 'true' : 'false'" :aria-label="c.label"
                @click="$emit('pick', c.date)" @mouseenter="$emit('hover', c.date)">
                {{ c.day }}
            </button>
        </div>
    </div>
</template>

<script>
import moment from 'moment';
import { CALENDAR_WEEK_START } from '../../config/ui';

/**
 * One month of days, shared by <AppDatePicker> and <AppDateRange>. Dates are 'YYYY-MM-DD' strings.
 * selected: single date; start/end/hover: range (hover previews the end while picking).
 */
export default {
    name: 'CalendarMonth',
    props: {
        month: { type: String, required: true }, // 'YYYY-MM'
        selected: { type: String, default: '' },
        start: { type: String, default: '' },
        end: { type: String, default: '' },
        hover: { type: String, default: '' },
        min: { type: String, default: '' },
        max: { type: String, default: '' },
        showPrev: { type: Boolean, default: true },
        showNext: { type: Boolean, default: true },
    },
    emits: ['pick', 'hover', 'prev', 'next', 'title'],
    computed: {
        title() {
            return moment(this.month + '-01').format('MMMM YYYY');
        },
        weekdays() {
            const names = moment.weekdaysMin();
            return [...Array(7)].map((_, i) => names[(i + CALENDAR_WEEK_START) % 7]);
        },
        cells() {
            const first = moment(this.month + '-01');
            const lead = (first.day() - CALENDAR_WEEK_START + 7) % 7;
            const cursor = first.clone().subtract(lead, 'days');
            const today = moment().format('YYYY-MM-DD');
            let a = this.start, b = this.end || (this.start && this.hover ? this.hover : '');
            if (a && b && b < a) [a, b] = [b, a];
            return [...Array(42)].map(() => {
                const date = cursor.format('YYYY-MM-DD');
                const cell = {
                    key: date, date, day: cursor.date(), label: cursor.format('LL'),
                    inMonth: cursor.format('YYYY-MM') === this.month,
                    today: date === today,
                    disabled: !!((this.min && date < this.min) || (this.max && date > this.max)),
                    selected: !!this.selected && date === this.selected,
                    start: !!a && date === a,
                    end: !!b && date === b,
                    inRange: !!a && !!b && date > a && date < b,
                };
                cursor.add(1, 'day');
                return cell;
            });
        },
    },
};
</script>
