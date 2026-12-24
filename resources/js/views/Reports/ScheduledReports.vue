<template>
    <div>
        <page-header :title="__('scheduled_reports', 'Scheduled reports')" :crumbs="[{ label: __('reports'), to: base + '/reports' }]"
            :home-to="isSeller ? '/seller/dashboard' : '/dashboard'" spacing="mb-4">
            <template #subtitle>
                <p class="text-muted small mb-0">{{ __('scheduled_reports_desc', 'Get a report by e-mail on your own schedule: a short summary with the full report attached as a CSV file.') }}</p>
            </template>
            <template #actions>
                <button type="button" class="btn btn-primary btn-sm d-inline-flex align-items-center gap-2" :disabled="loading || atLimit"
                    :title="atLimit ? limitText : ''" @click="openForm(null)">
                    <i class="bi bi-plus"></i> {{ __('add_schedule', 'Add schedule') }}
                </button>
            </template>
        </page-header>

        <div class="card figma-card">
            <div class="card-body p-0">
                <data-table :items="rows" :fields="fields" :busy="loading" hide-footer>
                    <template #cell(report)="row">
                        <span class="sr-report"><i class="bi bi-calendar-check" aria-hidden="true"></i>{{ (row.item.reports || [row.item.report]).map(reportLabel).join(', ') }}</span>
                    </template>
                    <template #cell(schedule)="row">
                        <span class="sr-summary">{{ summaryFor(row.item, row.item.recipient_emails.length, row.item.anchor_month) }}</span>
                    </template>
                    <template #cell(recipients)="row">
                        <span class="sr-email" :title="row.item.recipient_emails.join(', ')">{{ row.item.recipient_emails[0] }}</span>
                        <span v-if="row.item.recipient_emails.length > 1" class="sr-more">+{{ row.item.recipient_emails.length - 1 }}</span>
                    </template>
                    <template #cell(last_sent_at)="row">
                        <span v-if="row.item.last_sent_at">{{ formatDate(row.item.last_sent_at) }}</span>
                        <span v-else class="text-muted">{{ __('not_sent_yet', 'Not sent yet') }}</span>
                        <span v-if="row.item.last_run_status === 'partial' || row.item.last_run_status === 'failed'"
                            class="figma-status-pill ms-1" :class="row.item.last_run_status === 'failed' ? 'status-cancelled' : 'status-pending'">
                            {{ row.item.last_run_status === 'failed' ? __('failed', 'Failed') : __('partly_sent', 'Partly sent') }}
                        </span>
                    </template>
                    <template #cell(is_active)="row">
                        <div class="form-check form-switch m-0">
                            <input :id="'sr-active-' + row.item.id" class="form-check-input" type="checkbox" role="switch"
                                :checked="!!row.item.is_active" :disabled="busyId === row.item.id"
                                :aria-label="__('active', 'Active')" @change="toggleActive(row.item, $event.target.checked)">
                        </div>
                    </template>
                    <template #cell(actions)="row">
                        <div class="d-inline-flex gap-1">
                            <button type="button" class="figma-action-btn" :aria-label="__('edit', 'Edit')" :title="__('edit', 'Edit')" @click="openForm(row.item)">
                                <i class="bi bi-pencil"></i>
                            </button>
                            <button type="button" class="figma-action-btn" :aria-label="__('delete', 'Delete')" :title="__('delete', 'Delete')" @click="remove(row.item)">
                                <i class="bi bi-trash"></i>
                            </button>
                        </div>
                    </template>
                    <template #empty>
                        <empty-state icon="envelope" compact :title="__('no_scheduled_reports', 'No scheduled reports yet')"
                            :text="__('no_scheduled_reports_text', 'Add one to receive a report in your inbox on a schedule you choose.')"
                            :action-label="__('add_schedule', 'Add schedule')" @action="openForm(null)" />
                    </template>
                </data-table>
            </div>
            <div v-if="rows.length" class="card-footer sr-foot">
                <i class="bi bi-clock-history" aria-hidden="true"></i>
                <span>{{ __('scheduled_reports_timing_v2', 'Each report covers the time since the previous one and is sent within a minute of its time.') }}
                    {{ rows.length }} / {{ max }}</span>
            </div>
        </div>

        <b-modal v-model="formOpen" :title="form.id ? __('edit_schedule', 'Edit schedule') : __('add_schedule', 'Add schedule')" no-close-on-backdrop>
            <form id="scheduled-report-form" novalidate @submit.prevent="save">
                <div class="mb-3">
                    <label class="form-label" for="sr-report">{{ __('reports', 'Reports') }}</label>
                    <AppSelect id="sr-report" v-model="form.reports" :options="reportOptions" multiple
                        :placeholder="__('choose_reports', 'Choose one or more reports')" @change="errors.reports = ''" />
                    <div v-if="errors.reports" class="invalid-feedback d-block">{{ errors.reports }}</div>
                    <div v-else class="form-text">{{ __('choose_reports_help', 'All chosen reports arrive together in one e-mail, each as its own CSV file.') }}</div>
                </div>
                <div class="sr-toggle-row mb-3">
                    <label class="form-label mb-0" for="sr-form-active">{{ __('automatic_report_sending', 'Automatic report sending') }}</label>
                    <div class="form-check form-switch m-0">
                        <input id="sr-form-active" v-model="form.is_active" class="form-check-input" type="checkbox" role="switch">
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="sr-recipients">{{ __('recipient_emails', 'Recipient emails') }}</label>
                    <!-- data-fv-skip: a comma-separated list, checked by validate() (the global check expects one address) -->
                    <textarea id="sr-recipients" data-fv-skip v-model="form.recipients" class="form-control" rows="2" :class="{ 'is-invalid': errors.recipients }"
                        :placeholder="'admin@example.com, manager@example.com'" autocomplete="off" @input="errors.recipients = ''"></textarea>
                    <div v-if="errors.recipients" class="invalid-feedback d-block">{{ errors.recipients }}</div>
                    <div v-else class="form-text">{{ __('recipient_emails_help', 'Separate addresses with commas. Each one gets its own e-mail.') }}</div>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-5">
                        <label class="form-label" for="sr-interval">{{ __('repeat_every', 'Repeat every') }}</label>
                        <input id="sr-interval" v-model.number="form.repeat_interval" type="number" min="1" max="999" step="1" inputmode="numeric"
                            class="form-control" :class="{ 'is-invalid': errors.interval }" @input="errors.interval = ''">
                    </div>
                    <div class="col-7">
                        <label class="form-label" for="sr-unit">{{ __('repeat_unit', 'Repeat unit') }}</label>
                        <AppSelect id="sr-unit" v-model="form.repeat_unit" :options="unitOptions" :allow-empty="false" @change="onUnitChange" />
                    </div>
                    <div v-if="errors.interval" class="col-12 invalid-feedback d-block mt-0">{{ errors.interval }}</div>
                </div>

                <div v-if="form.repeat_unit === 'week'" class="mb-3">
                    <span class="form-label d-block" id="sr-weekdays-label">{{ __('repeat_on', 'Repeat on') }}</span>
                    <div class="sr-days" role="group" aria-labelledby="sr-weekdays-label">
                        <button v-for="d in weekdays" :key="d.code" type="button" class="sr-day" :class="{ 'is-on': form.repeat_on.includes(d.code) }"
                            :aria-pressed="form.repeat_on.includes(d.code) ? 'true' : 'false'" :aria-label="d.long" @click="toggleOn(d.code)">{{ d.short }}</button>
                    </div>
                    <div v-if="errors.repeat_on" class="invalid-feedback d-block">{{ errors.repeat_on }}</div>
                </div>
                <div v-if="form.repeat_unit === 'year'" class="mb-3">
                    <div class="d-flex align-items-center justify-content-between">
                        <span class="form-label mb-1" id="sr-months-label">{{ __('repeat_in_months', 'Months') }}</span>
                        <button v-if="form.repeat_months.length" type="button" class="btn btn-link btn-sm p-0" @click="form.repeat_months = []">{{ __('clear', 'Clear') }}</button>
                    </div>
                    <div class="sr-months" role="group" aria-labelledby="sr-months-label">
                        <button v-for="m in monthList" :key="m.value" type="button" class="sr-date" :class="{ 'is-on': form.repeat_months.includes(m.value) }"
                            :aria-pressed="form.repeat_months.includes(m.value) ? 'true' : 'false'" :aria-label="m.long" @click="toggleMonth(m.value)">{{ m.short }}</button>
                    </div>
                    <div v-if="errors.repeat_months" class="invalid-feedback d-block">{{ errors.repeat_months }}</div>
                </div>
                <div v-if="form.repeat_unit === 'month' || form.repeat_unit === 'year'" class="mb-3">
                    <div class="d-flex align-items-center justify-content-between">
                        <span class="form-label mb-1" id="sr-dates-label">{{ __('repeat_on', 'Repeat on') }}</span>
                        <button v-if="form.repeat_on.length" type="button" class="btn btn-link btn-sm p-0" @click="form.repeat_on = []">{{ __('clear', 'Clear') }}</button>
                    </div>
                    <div class="sr-dates" role="group" aria-labelledby="sr-dates-label">
                        <button v-for="d in 31" :key="d" type="button" class="sr-date" :class="{ 'is-on': form.repeat_on.includes(d) }"
                            :aria-pressed="form.repeat_on.includes(d) ? 'true' : 'false'" @click="toggleOn(d)">{{ d }}</button>
                    </div>
                    <div v-if="errors.repeat_on" class="invalid-feedback d-block">{{ errors.repeat_on }}</div>
                    <div class="form-text">{{ __('repeat_dates_help', 'If a selected date does not exist in a month, the report will automatically be sent on the last day of that month.') }}</div>
                </div>

                <div class="mb-3">
                    <label class="form-label" for="sr-time">{{ __('sending_time', 'Sending time') }}</label>
                    <input id="sr-time" v-model="form.send_time" type="time" step="60" class="form-control sr-time" :class="{ 'is-invalid': errors.send_time }"
                        required @input="errors.send_time = ''">
                    <div v-if="errors.send_time" class="invalid-feedback d-block">{{ errors.send_time }}</div>
                    <div v-else-if="form.repeat_unit === 'hour'" class="form-text">{{ __('sending_time_hour_help', 'The first sending time; then every chosen number of hours.') }}</div>
                </div>

                <div class="mb-3">
                    <div class="form-check">
                        <input id="sr-has-end" v-model="form.has_end" class="form-check-input" type="checkbox" @change="errors.end_date = ''">
                        <label class="form-check-label" for="sr-has-end">{{ __('set_end_date', 'Set end date') }}</label>
                    </div>
                    <input v-if="form.has_end" id="sr-end" v-model="form.end_date" type="date" class="form-control mt-2 sr-time" :min="today"
                        :aria-label="__('end_date', 'End date')" :class="{ 'is-invalid': errors.end_date }" @input="errors.end_date = ''">
                    <div v-if="errors.end_date" class="invalid-feedback d-block">{{ errors.end_date }}</div>
                </div>

                <div class="sr-summary-box" aria-live="polite">
                    <i class="bi bi-calendar-event" aria-hidden="true"></i>
                    <span>{{ formSummary }}</span>
                </div>
            </form>
            <template #footer>
                <b-button variant="outline-secondary" @click="formOpen = false">{{ __('cancel', 'Cancel') }}</b-button>
                <b-button variant="primary" type="submit" form="scheduled-report-form" :disabled="saving">
                    <b-spinner v-if="saving" small class="me-1" />{{ __('save', 'Save') }}
                </b-button>
            </template>
        </b-modal>
    </div>
</template>

<script>
import axios from 'axios';
import moment from 'moment';
import { undoableDelete } from '../../utils/undoDelete';

const UNITS = ['hour', 'day', 'week', 'month', 'year'];
const WEEKDAYS = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];
const WEEKDAY_NAMES = { mon: 'Monday', tue: 'Tuesday', wed: 'Wednesday', thu: 'Thursday', fri: 'Friday', sat: 'Saturday', sun: 'Sunday' };
const EMAIL_RE = /^[^\s@,;]+@[^\s@,;]+\.[^\s@,;]+$/;

/** Comma / semicolon / newline separated -> trimmed, lower-case, unique (the server does the same). */
function parseRecipients(value) {
    const out = [];
    String(value || '').split(/[,;\n\r]+/).forEach(v => {
        const e = v.trim().toLowerCase();
        if (e && !out.includes(e)) out.push(e);
    });
    return out;
}
/** Weekdays in week order, dates ascending. */
function sortOn(unit, list) {
    if (unit === 'week') return WEEKDAYS.filter(d => (list || []).includes(d));
    if (unit === 'month' || unit === 'year') return [...new Set((list || []).map(Number))].sort((a, b) => a - b);
    return [];
}
function sortMonths(list) {
    return [...new Set((list || []).map(Number))].filter(m => m >= 1 && m <= 12).sort((a, b) => a - b);
}
function emptyForm() {
    return { id: null, reports: ['sales'], is_active: true, recipients: '', repeat_interval: 1, repeat_unit: 'day', repeat_on: [],
        send_time: '09:00', has_end: false, end_date: '', anchor_month: null, repeat_months: [] };
}
function formFromRow(row) {
    return {
        id: row.id, reports: (row.reports && row.reports.length) ? [...row.reports] : [row.report], is_active: !!row.is_active, recipients: (row.recipient_emails || []).join(', '),
        repeat_interval: Number(row.repeat_interval) || 1, repeat_unit: row.repeat_unit || 'day',
        repeat_on: sortOn(row.repeat_unit, row.repeat_on || []),
        // A year schedule saved before months were chosen shows its anchor month picked.
        repeat_months: row.repeat_unit === 'year' ? sortMonths((row.repeat_months && row.repeat_months.length) ? row.repeat_months : (row.anchor_month ? [row.anchor_month] : [])) : [],
        send_time: (row.send_time || '09:00').slice(0, 5),
        has_end: !!row.end_date, end_date: row.end_date || '', anchor_month: row.anchor_month || null,
    };
}

// Same order and titles as the Reports menu (reportConfig.js), then Commission; low_stock: old schedules only.
const REPORT_LABELS = {
    sales: ['sales_report', 'Sales report'],
    orders: ['orders_report', 'Orders report'],
    payment: ['payment_report', 'Payment report'],
    products: ['product_performance', 'Product performance'],
    category: ['category_report', 'Category report'],
    inventory: ['inventory_report', 'Inventory report'],
    customers: ['customer_report', 'Customer report'],
    delivery: ['delivery_boy_report', 'Delivery boy report'],
    returns: ['returns_refunds', 'Returns & refunds'],
    promo: ['promo_report', 'Promo code report'],
    tax: ['tax_report', 'Tax report'],
    tax_orders: ['order_wise_tax_report', 'Order-wise tax report'],
    commission: ['commission_reports', 'Commission report'],
    low_stock: ['low_stock_report', 'Low stock report'],
};

/**
 * Reports > Scheduled reports (admin /scheduled_reports, seller /seller/scheduled_reports).
 * API: [seller/]sales_reports/scheduled (list), .../save, .../delete — ScheduledReportApiController. The e-mails are sent
 * by panel:send-scheduled-reports (every minute). Recurrence: every N hour | day | week | month | year
 * (App\\Support\\ReportRecurrence); the form keeps the same rules as the server (recipients, dates 1-31, weekdays).
 */
export default {
    name: 'ScheduledReports',
    data() {
        return {
            rows: [],
            reports: [],
            max: 10,
            defaultEmail: '',
            loading: true,
            saving: false,
            busyId: null,
            formOpen: false,
            original: null,
            today: '',
            errors: {},
            form: emptyForm(),
        };
    },
    computed: {
        isSeller() {
            return this.$route.path.startsWith('/seller');
        },
        base() {
            return this.isSeller ? '/seller' : '';
        },
        api() {
            return (this.isSeller ? this.$sellerApiUrl : this.$apiUrl) + '/sales_reports/scheduled';
        },
        atLimit() {
            return this.rows.length >= this.max;
        },
        limitText() {
            return this.__('scheduled_reports_limit', 'You can keep up to :max scheduled reports. Delete one first.').replace(':max', this.max);
        },
        fields() {
            return [
                { key: 'report', label: this.__('reports', 'Reports') },
                { key: 'schedule', label: this.__('schedule', 'Schedule') },
                { key: 'recipients', label: this.__('recipients', 'Recipients') },
                { key: 'last_sent_at', label: this.__('last_sent', 'Last sent') },
                { key: 'is_active', label: this.__('active', 'Active'), class: 'text-center' },
                { key: 'actions', label: this.__('action', 'Action'), class: 'text-center' },
            ];
        },
        reportOptions() {
            // Offered reports, plus a retired one the open schedule still has (so it shows and can be removed).
            const keys = [...this.reports, ...(this.form.reports || []).filter(r => !this.reports.includes(r))];
            return keys.map(r => ({ id: r, name: this.reportLabel(r) }));
        },
        unitOptions() {
            return UNITS.map(u => ({ id: u, name: this.__('unit_' + u, u.charAt(0).toUpperCase() + u.slice(1)) }));
        },
        weekdays() {
            return WEEKDAYS.map(code => ({
                code,
                short: this.__('weekday_short_' + code, code.charAt(0).toUpperCase() + code.slice(1)),
                long: this.__('weekday_' + code, WEEKDAY_NAMES[code]),
            }));
        },
        monthList() {
            return Array.from({ length: 12 }, (_, i) => ({
                value: i + 1,
                short: moment().month(i).format('MMM'),
                long: moment().month(i).format('MMMM'),
            }));
        },
        recipientList() {
            return parseRecipients(this.form.recipients);
        },
        // Live "Every 1 month on date 31 · 2 recipients · 09:00 · No end date". A year schedule repeats in the month it
        // is switched on: the current month for a new or changed recurrence, else the month it was anchored to.
        formSummary() {
            const f = this.form;
            const month = this.recurrenceChanged ? new Date().getMonth() + 1 : f.anchor_month;
            return this.summaryFor({ ...f, end_date: f.has_end ? f.end_date : null }, this.recipientList.length, month);
        },
        recurrenceChanged() {
            const o = this.original;
            if (!o) return true;
            const f = this.form;
            return o.repeat_interval !== Number(f.repeat_interval) || o.repeat_unit !== f.repeat_unit || o.send_time !== f.send_time
                || JSON.stringify(o.repeat_on) !== JSON.stringify(sortOn(f.repeat_unit, f.repeat_on))
                || JSON.stringify(o.repeat_months) !== JSON.stringify(sortMonths(f.repeat_months)) || (!o.is_active && f.is_active);
        },
    },
    created() {
        this.load();
    },
    methods: {
        reportLabel(key) {
            const l = REPORT_LABELS[key];
            return l ? this.__(l[0], l[1]) : key;
        },
        formatDate(value) {
            return moment(value).format('DD MMM YYYY, hh:mm A');
        },
        load() {
            this.loading = true;
            return axios.get(this.api).then(res => {
                if (res.data.status === 1) {
                    const d = res.data.data;
                    this.rows = d.rows || [];
                    this.reports = d.reports || [];
                    this.max = d.max || 10;
                    this.defaultEmail = d.default_email || '';
                    this.today = d.today || '';
                } else {
                    this.showError(res.data.message);
                }
            }).catch(() => this.showError(this.__('something_went_wrong', 'Something went wrong!')))
                .finally(() => { this.loading = false; });
        },
        openForm(row) {
            if (!row && this.atLimit) {
                this.showError(this.limitText);
                return;
            }
            this.errors = {};
            this.form = row ? formFromRow(row) : { ...emptyForm(), reports: this.reports.slice(0, 1), recipients: this.defaultEmail };
            this.original = row ? { ...formFromRow(row), repeat_on: sortOn(row.repeat_unit, row.repeat_on), is_active: !!row.is_active } : null;
            this.formOpen = true;
        },
        onUnitChange() {
            // Hour / day have no days; week uses weekday codes, month / year dates: start the selection fresh.
            this.form.repeat_on = [];
            this.errors.repeat_on = '';
            // Year: start with the current month picked (the old "activation month" rule, now visible and editable).
            this.form.repeat_months = this.form.repeat_unit === 'year' ? [new Date().getMonth() + 1] : [];
            this.errors.repeat_months = '';
        },
        toggleMonth(value) {
            const list = this.form.repeat_months;
            this.form.repeat_months = list.includes(value) ? list.filter(v => v !== value) : sortMonths([...list, value]);
            this.errors.repeat_months = '';
        },
        toggleOn(value) {
            const list = this.form.repeat_on;
            this.form.repeat_on = list.includes(value) ? list.filter(v => v !== value) : sortOn(this.form.repeat_unit, [...list, value]);
            this.errors.repeat_on = '';
        },
        summaryFor(s, recipients, anchorMonth) {
            const n = Math.max(1, parseInt(s.repeat_interval, 10) || 1);
            const unitWord = this.__(n === 1 ? 'unit_' + s.repeat_unit + '_one' : 'unit_' + s.repeat_unit + '_many', s.repeat_unit + (n === 1 ? '' : 's'));
            let text = this.__('every', 'Every') + ' ' + n + ' ' + unitWord;
            const on = sortOn(s.repeat_unit, s.repeat_on || []);
            if (s.repeat_unit === 'week' && on.length) {
                text += ' ' + this.__('on_word', 'on') + ' ' + on.map(c => this.__('weekday_short_' + c, c.charAt(0).toUpperCase() + c.slice(1))).join(', ');
            } else if ((s.repeat_unit === 'month' || s.repeat_unit === 'year') && on.length) {
                if (s.repeat_unit === 'year') {
                    const months = (s.repeat_months && s.repeat_months.length) ? sortMonths(s.repeat_months) : (anchorMonth ? [anchorMonth] : []);
                    if (months.length) text += ' ' + this.__('in_word', 'in') + ' ' + months.map(m => moment().month(m - 1).format('MMM')).join(', ');
                }
                text += ' ' + this.__('on_word', 'on') + ' ' + (on.length === 1 ? this.__('date_word', 'date') : this.__('dates_word', 'dates')) + ' ' + on.join(', ');
            }
            const people = recipients + ' ' + (recipients === 1 ? this.__('recipient', 'recipient') : this.__('recipients_lower', 'recipients'));
            const time = (s.repeat_unit === 'hour' ? this.__('from_word', 'from') + ' ' : '') + (s.send_time || '--:--').slice(0, 5);
            const end = s.end_date ? this.__('until', 'Until') + ' ' + moment(s.end_date).format('DD MMM YYYY') : this.__('no_end_date', 'No end date');
            return [text, people, time, end].join(' · ');
        },
        validate() {
            const e = {};
            const f = this.form;
            if (!(f.reports || []).length) e.reports = this.__('choose_one_report', 'Choose at least one report.');
            const list = this.recipientList;
            const bad = list.filter(x => !EMAIL_RE.test(x));
            if (bad.length) e.recipients = this.__('invalid_emails', 'Invalid e-mail address:') + ' ' + bad.slice(0, 3).join(', ');
            else if (!list.length) e.recipients = this.__('add_one_recipient', 'Add at least one recipient e-mail.');
            const n = Number(f.repeat_interval);
            if (!Number.isInteger(n) || n < 1 || n > 999) e.interval = this.__('repeat_every_invalid', 'Repeat every must be a whole number from 1 to 999.');
            if (f.repeat_unit === 'week' && !f.repeat_on.length) e.repeat_on = this.__('choose_weekday', 'Choose at least one weekday.');
            if (f.repeat_unit === 'year' && !f.repeat_months.length) e.repeat_months = this.__('choose_month', 'Choose at least one month.');
            if ((f.repeat_unit === 'month' || f.repeat_unit === 'year') && !f.repeat_on.length) e.repeat_on = this.__('choose_date', 'Choose at least one date.');
            if (!/^([01]\d|2[0-3]):[0-5]\d$/.test((f.send_time || '').slice(0, 5))) e.send_time = this.__('enter_sending_time', 'Enter a sending time.');
            if (f.has_end && !f.end_date) e.end_date = this.__('choose_end_date', 'Choose the end date or turn it off.');
            else if (f.has_end && f.is_active && this.today && f.end_date < this.today) e.end_date = this.__('end_date_past', 'The end date cannot be in the past.');
            this.errors = e;
            return !Object.keys(e).length;
        },
        payload(f) {
            return {
                id: f.id, reports: f.reports, is_active: f.is_active ? 1 : 0,
                recipient_emails: parseRecipients(f.recipients).join(', '),
                repeat_interval: Number(f.repeat_interval), repeat_unit: f.repeat_unit,
                repeat_on: ['hour', 'day'].includes(f.repeat_unit) ? [] : sortOn(f.repeat_unit, f.repeat_on),
                repeat_months: f.repeat_unit === 'year' ? sortMonths(f.repeat_months) : [],
                send_time: (f.send_time || '').slice(0, 5), end_date: f.has_end ? f.end_date : '',
            };
        },
        save() {
            if (!this.validate()) return;
            this.saving = true;
            axios.post(this.api + '/save', this.payload(this.form)).then(res => {
                if (res.data.status === 1) {
                    this.showSuccess(res.data.message);
                    this.formOpen = false;
                    this.load();
                } else {
                    this.showError(res.data.message);
                }
            }).catch(() => this.showError(this.__('something_went_wrong', 'Something went wrong!')))
                .finally(() => { this.saving = false; });
        },
        toggleActive(row, active) {
            this.busyId = row.id;
            axios.post(this.api + '/save', this.payload({ ...formFromRow(row), is_active: active }))
                .then(res => {
                    if (res.data.status === 1) this.load(); // re-enabling resets the schedule's anchor
                    else { this.showError(res.data.message); this.load(); }
                })
                .catch(() => this.showError(this.__('something_went_wrong', 'Something went wrong!')))
                .finally(() => { this.busyId = null; });
        },
        remove(row) {
            undoableDelete({
                message: this.__('schedule_deleted', 'Schedule deleted') + ': ' + (row.reports || [row.report]).map(this.reportLabel).join(', '),
                hide: () => { this.rows = this.rows.filter(r => r.id !== row.id); },
                restore: () => this.load(),
                commit: () => axios.post(this.api + '/delete', { id: row.id }),
            }).then(done => { if (done) this.load(); });
        },
    },
};
</script>

<style scoped>
.sr-report { display: inline-flex; align-items: center; gap: 8px; font-weight: 600; color: var(--ui-heading); }
.sr-report .bi { color: var(--theme-primary-500); }
.sr-email { word-break: break-all; color: var(--ui-text); }
.sr-foot {
    display: flex;
    align-items: flex-start;
    gap: 8px;
    padding: 10px 16px;
    border-top: 1px solid var(--ui-border);
    background: var(--ui-surface-muted);
    color: var(--ui-text-muted);
    font-size: 13px;
}
.sr-foot .bi { margin-top: 2px; }
.sr-summary { color: var(--ui-text); font-size: 13px; }
.sr-more {
    margin-left: 6px; padding: 1px 7px; border-radius: 999px; font-size: 11.5px; font-weight: 700;
    background: var(--ui-surface-muted); border: 1px solid var(--ui-border); color: var(--ui-text-muted);
}
.sr-toggle-row { display: flex; align-items: center; justify-content: space-between; gap: 12px; }
.sr-time { max-width: 180px; }

/* Weekday and date toggles (aria-pressed buttons) */
.sr-days { display: flex; flex-wrap: wrap; gap: 6px; }
.sr-dates { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: 6px; }
.sr-months { display: grid; grid-template-columns: repeat(6, minmax(0, 1fr)); gap: 6px; }
.sr-day, .sr-date {
    height: 36px; border-radius: var(--ui-radius, 8px); border: 1px solid var(--ui-border-strong);
    background: var(--ui-surface); color: var(--ui-text); font-size: 13px; font-weight: 600; cursor: pointer;
    transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease;
}
.sr-day { min-width: 48px; padding: 0 10px; }
.sr-day:hover:not(.is-on), .sr-date:hover:not(.is-on) { background: var(--ui-surface-muted); }
.sr-day:focus-visible, .sr-date:focus-visible { outline: 2px solid var(--theme-primary-500); outline-offset: 2px; }
.sr-day.is-on, .sr-date.is-on { background: var(--theme-primary-500); border-color: var(--theme-primary-500); color: #fff; }

.sr-summary-box {
    display: flex; align-items: flex-start; gap: 8px; padding: 10px 12px; border-radius: var(--ui-radius, 8px);
    background: var(--ui-primary-soft); border: 1px solid var(--ui-border); color: var(--ui-heading); font-size: 13px; font-weight: 600;
}
.sr-summary-box .bi { color: var(--theme-primary-500); margin-top: 1px; }

/* The global dark reset forces light text on spans: keep these colours */
:global(body.theme-dark) .sr-summary-box span { color: var(--ui-heading) !important; }
:global(body.theme-dark) .sr-day.is-on, :global(body.theme-dark) .sr-date.is-on { color: #fff !important; }
:global(body.theme-dark) .sr-more { color: var(--ui-text-muted) !important; }
</style>
