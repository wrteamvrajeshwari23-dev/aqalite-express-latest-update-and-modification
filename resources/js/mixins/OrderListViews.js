import moment from 'moment';

/**
 * Saved views for the order lists (admin orders, self-pickup orders, delivery boy orders): what a view keeps and how
 * it is applied. The list needs dateRange, deliveryDateRange (optional), seller, status, search, currentPage and
 * handleFilterChange(); `type` (delivery boy "To deliver" chip) is kept too when the list has it. Its template uses
 *   <saved-views storage-key="orders" :current="viewFilters" @apply="applyView" />
 */
const day = d => (d != null && moment(d).isValid()) ? moment(d).format('YYYY-MM-DD') : '';
const hasType = vm => Object.prototype.hasOwnProperty.call(vm.$data, 'type');
const hasStage = vm => Object.prototype.hasOwnProperty.call(vm.$data, 'stage'); // OrderStageFilter chips
const date = v => (v ? moment(v, 'YYYY-MM-DD').toDate() : null);

export default {
    computed: {
        viewFilters() {
            const delivery = this.deliveryDateRange || {};
            const view = {
                startDate: day(this.dateRange && this.dateRange.startDate), endDate: day(this.dateRange && this.dateRange.endDate),
                startDeliveryDate: day(delivery.startDate), endDeliveryDate: day(delivery.endDate),
                seller: this.seller || '', status: this.status || '', search: this.search || '',
            };
            if (hasType(this)) view.type = this.type || '';
            if (hasStage(this)) view.stage = this.stage || '';
            return view;
        },
    },
    methods: {
        applyView(f) {
            this.dateRange = { startDate: date(f.startDate), endDate: date(f.endDate) };
            if (this.deliveryDateRange) {
                this.deliveryDateRange = { startDate: date(f.startDeliveryDate), endDate: date(f.endDeliveryDate) };
            }
            this.seller = f.seller || '';
            this.status = f.status || '';
            this.search = f.search || '';
            if (hasType(this)) this.type = f.type || '';
            // Views saved before the stage chips existed open under "All" (they showed every order).
            if (hasStage(this)) this.stage = f.stage !== undefined ? f.stage : '';
            if ('showFilters' in this) this.showFilters = !!(f.startDate || f.startDeliveryDate || f.seller || f.status);
            if (this.currentPage !== 1) this.currentPage = 1;
            this.handleFilterChange();
        },
    },
};
