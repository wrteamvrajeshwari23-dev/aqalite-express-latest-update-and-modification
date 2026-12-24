<template>
    <!-- Order Groups page (admin /order_groups, seller /seller/order_groups): one delivery boy for a whole group. -->
    <div class="page-heading">
        <page-header :title="__('order_groups', 'Order Groups')" :home-to="pick({ seller: '/seller/dashboard' })" spacing="mb-3" />
        <section class="section">
            <div class="figma-main-section-card">
                <div class="og-toolbar">
                    <div class="og-toolbar-text">
                        <strong>{{ totalRows }} {{ __('order_groups', 'Order Groups') }}</strong>
                        <span>{{ __('order_groups_hint', 'Unassigned orders for the same delivery date and slot, listed in a suggested delivery order.') }}</span>
                    </div>
                    <button type="button" class="btn btn-figma-filter d-flex align-items-center gap-2" :disabled="loading || !!busyKey" @click="load">
                        <i class="bi bi-arrow-clockwise" aria-hidden="true"></i> {{ __('refresh', 'Refresh') }}
                    </button>
                </div>

                <div class="card-body og-body">
                    <div v-if="loading && !groups.length" class="text-center py-5" role="status">
                        <span class="spinner-border text-primary" aria-hidden="true"></span>
                        <span class="visually-hidden">{{ __('please_wait', 'Please wait') }}</span>
                    </div>
                    <empty-state v-else-if="!groups.length" icon="collection" :title="__('no_order_groups', 'No orders to group right now.')" />

                    <div v-else class="og-grid" :class="{ 'is-loading': loading }">
                        <article v-for="group in groups" :key="group.key" class="og-card">
                            <header class="og-card-head">
                                <div class="og-row">
                                    <div class="og-when">
                                        <span class="og-date"><i class="bi bi-calendar3" aria-hidden="true"></i> {{ slotDate(group.delivery_time) }}</span>
                                        <span class="og-muted">{{ slotTime(group.delivery_time) || '\u00a0' }}</span>
                                    </div>
                                    <strong class="og-total">{{ money(group.total) }}</strong>
                                </div>
                                <div class="og-chips">
                                    <span class="og-chip og-chip--count">{{ group.orders.length }} {{ __('orders', 'Orders') }}</span>
                                    <span v-for="store in group.stores.slice(0, 2)" :key="store" class="og-chip" :title="store">{{ store }}</span>
                                    <span v-if="group.stores.length > 2" class="og-chip" :title="group.stores.slice(2).join(', ')">+{{ group.stores.length - 2 }}</span>
                                </div>
                            </header>

                            <label v-if="canAssign" class="og-all">
                                <input type="checkbox" class="form-check-input" :checked="selected(group).length === group.orders.length" :disabled="!!busyKey"
                                    :indeterminate.prop="selected(group).length > 0 && selected(group).length < group.orders.length"
                                    @change="toggleAll(group, $event.target.checked)">
                                <span>{{ __('select_all', 'Select all') }}</span>
                                <span class="og-muted">{{ selected(group).length }} / {{ group.orders.length }}</span>
                            </label>

                            <ol class="og-list" :class="{ 'is-expanded': expanded[group.key] }">
                                <li v-for="(order, i) in visibleOrders(group)" :key="order.id" class="og-stop">
                                    <input v-if="canAssign" type="checkbox" class="form-check-input og-check" :checked="!skipped[order.id]" :disabled="!!busyKey"
                                        :aria-label="__('select', 'Select') + ' #' + order.id" @change="skipped[order.id] = !$event.target.checked">
                                    <span class="og-seq" aria-hidden="true">{{ i + 1 }}</span>
                                    <div class="og-stop-body">
                                        <div class="og-row">
                                            <router-link class="og-id" :to="panelPath('/orders/view/' + order.id)">#{{ order.id }}</router-link>
                                            <span class="og-amount">{{ money(order.total) }}</span>
                                        </div>
                                        <div v-if="group.stores.length > 1" class="og-store">{{ order.store }}</div>
                                        <div class="og-address" :title="order.address">{{ order.address }}</div>
                                    </div>
                                </li>
                            </ol>
                            <button type="button" class="og-more" :class="{ 'is-hidden': group.orders.length <= preview }" :aria-expanded="expanded[group.key] ? 'true' : 'false'"
                                @click="expanded[group.key] = !expanded[group.key]">
                                {{ expanded[group.key] ? __('show_less', 'Show less') : __('show_all', 'Show all') + ' (' + group.orders.length + ')' }}
                                <i class="bi" :class="expanded[group.key] ? 'bi-chevron-up' : 'bi-chevron-down'" aria-hidden="true"></i>
                            </button>

                            <footer v-if="canAssign" class="og-assign">
                                <AppSelect v-model="picked[group.key]" :options="group.riders" :disabled="!!busyKey"
                                    :placeholder="__('select_delivery_boy', 'Select delivery boy')" />
                                <button type="button" class="btn btn-primary" :disabled="!picked[group.key] || !selected(group).length || !!busyKey" @click="assign(group)">
                                    <template v-if="busyKey === group.key">
                                        <span class="spinner-border spinner-border-sm" aria-hidden="true"></span> {{ done }} / {{ selected(group).length }}
                                    </template>
                                    <template v-else>{{ __('assign', 'Assign') }} ({{ selected(group).length }})</template>
                                </button>
                            </footer>
                        </article>
                    </div>
                </div>
                <table-pager v-if="totalRows > 0" v-model:current-page="currentPage" v-model:per-page="perPage"
                    :total-rows="totalRows" :page-options="[12, 24, 48]" />
            </div>
        </section>
    </div>
</template>

<script>
import axios from 'axios';
import PanelContext from '../../mixins/PanelContext';
import EmptyState from '../../components/EmptyState.vue';

// Stops a card shows before "Show all".
const PREVIEW = 4;

export default {
    name: 'OrderGroups',
    mixins: [PanelContext],
    components: { EmptyState },
    data() {
        return { groups: [], loading: true, totalRows: 0, currentPage: 1, perPage: 12, picked: {}, expanded: {}, skipped: {}, busyKey: '', done: 0, preview: PREVIEW };
    },
    computed: {
        canAssign() {
            return this.panelCan('order_update', 'order_update');
        },
    },
    watch: {
        currentPage() { this.load(); },
        perPage() { this.load(); },
    },
    created() {
        this.load();
    },
    methods: {
        money(v) {
            return (this.$currency || '') + ' ' + this.$money(v);
        },
        // The API sends the slot as "dd-mm-yyyy Morning ...": the date part in the panel's format, the rest as is.
        slotDate(slot) {
            const m = /^(\d{2})-(\d{2})-(\d{4})/.exec(slot || '');
            return m ? this.$date(m[3] + '-' + m[2] + '-' + m[1]) : (slot || '—');
        },
        slotTime(slot) {
            const m = /^\d{2}-\d{2}-\d{4}\s*(.*)$/.exec(slot || '');
            return m ? m[1] : '';
        },
        visibleOrders(group) {
            return this.expanded[group.key] ? group.orders : group.orders.slice(0, PREVIEW);
        },
        // Every order is ticked until the user unticks it.
        selected(group) {
            return group.orders.filter(o => !this.skipped[o.id]);
        },
        toggleAll(group, on) {
            group.orders.forEach(o => { this.skipped[o.id] = !on; });
        },
        load() {
            const url = this.isSellerPanel ? this.$sellerApiUrl + '/order_groups' : this.$apiUrl + '/orders/groups';
            this.loading = true;
            axios.get(url, { params: { page: this.currentPage, per_page: this.perPage } })
                .then(({ data }) => {
                    const ok = data && data.status === 1 && Array.isArray(data.data);
                    this.groups = ok ? data.data : [];
                    this.totalRows = ok ? Number(data.total || 0) : 0;
                    // The last group of the last page was just assigned: step back a page.
                    const last = Math.max(1, Math.ceil(this.totalRows / this.perPage));
                    if (this.currentPage > last) this.currentPage = last;
                })
                .catch(() => { this.groups = []; this.totalRows = 0; })
                .finally(() => { this.loading = false; });
        },
        // One normal assign call per order, so every rule, bonus and notification is the same as assigning by hand.
        async assign(group) {
            const url = (this.isSellerPanel ? this.$sellerApiUrl : this.$apiUrl + '/orders') + '/assign_delivery_boy';
            const riderId = this.picked[group.key];
            const rider = group.riders.find(r => r.id === riderId) || {};
            const orders = this.selected(group);
            // A group has no size limit and every assign sends notifications: ask first.
            const answer = await this.$swal.fire({
                title: __('are_you_sure', 'Are you sure?'),
                text: __('bulk_assign_rider_confirm', 'Assign the selected orders to') + ' "' + (rider.name || '') + '" (' + orders.length + ')',
                icon: 'question', showCancelButton: true,
                confirmButtonText: __('yes_sure', 'Yes, sure'), cancelButtonText: __('cancel', 'Cancel'),
                confirmButtonColor: 'var(--theme-primary-500)',
            });
            if (!answer.value) return;
            const failed = [];
            const reasons = new Set();
            this.busyKey = group.key;
            this.done = 0;
            for (const order of orders) {
                try {
                    const { data } = await axios.post(url, { order_id: order.id, delivery_boy_id: riderId });
                    if (!data || data.status !== 1) {
                        failed.push(order.id);
                        reasons.add((data && data.message) || __('something_went_wrong', 'Something went wrong!'));
                    }
                } catch (e) {
                    failed.push(order.id);
                    reasons.add((e.response && e.response.data && e.response.data.message) || __('something_went_wrong', 'Something went wrong!'));
                }
                this.done++;
                // Nothing went through and the first few failed alike (demo mode, blocked delivery boy): stop.
                if (failed.length >= 3 && reasons.size === 1 && failed.length === orders.indexOf(order) + 1) break;
            }
            this.busyKey = '';
            // What is left stays in the group, ticked again, for another delivery boy.
            group.orders.forEach(o => { delete this.skipped[o.id]; });
            delete this.picked[group.key];
            if (failed.length) this.showError(failed.slice(0, 8).map(id => '#' + id).join(', ') + (failed.length > 8 ? ' …' : '') + ': ' + [...reasons].join(' '));
            else this.showMessage('success', __('bulk_assign_summary', ':done assigned, :failed failed').replace(':done', orders.length).replace(':failed', 0));
            this.load();
        },
    },
};
</script>

<style scoped>
.og-toolbar { display: flex; align-items: center; justify-content: space-between; gap: 1rem; flex-wrap: wrap; padding: 1rem 1.25rem; border-bottom: 1px solid var(--ui-border); }
.og-toolbar-text { display: flex; flex-direction: column; min-width: 0; color: var(--ui-text); }
.og-toolbar-text span, .og-muted { color: var(--ui-text-muted); font-size: .8125rem; }
/* The list card gives its body no padding: space between the toolbar, the cards and the card edge. */
.og-body { padding: 1.25rem !important; }
.og-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(340px, 100%), 1fr)); gap: 1rem; }
.og-grid.is-loading { opacity: .6; pointer-events: none; }
.og-card { display: flex; flex-direction: column; min-width: 0; border: 1px solid var(--ui-border); border-radius: var(--ui-radius-lg); background: var(--ui-surface); color: var(--ui-text); }
.og-card-head { display: flex; flex-direction: column; gap: .6rem; padding: .85rem 1rem; border-bottom: 1px solid var(--ui-border); border-radius: var(--ui-radius-lg) var(--ui-radius-lg) 0 0; background: var(--ui-surface-muted); }
.og-row { display: flex; align-items: baseline; justify-content: space-between; gap: .75rem; }
.og-when { display: flex; flex-direction: column; min-width: 0; }
.og-date { font-weight: 700; }
.og-total, .og-amount { white-space: nowrap; font-variant-numeric: tabular-nums; }
.og-total { font-size: 1.05rem; }
.og-chips { display: flex; gap: .35rem; min-width: 0; }
.og-chip { min-width: 0; max-width: 100%; overflow: hidden; padding: .1rem .6rem; border: 1px solid var(--ui-border); border-radius: 999px; background: var(--ui-surface); font-size: .75rem; white-space: nowrap; text-overflow: ellipsis; }
.og-chip--count { flex: none; border-color: var(--theme-primary-500); color: var(--theme-primary-500); font-weight: 700; }
/* One fixed height for every card's list (four stops); "Show all" scrolls inside it instead of growing the card. */
.og-all { display: flex; align-items: center; gap: .65rem; margin: 0; padding: .55rem 1rem; border-bottom: 1px solid var(--ui-border); font-size: .8125rem; font-weight: 600; cursor: pointer; }
.og-all .og-muted { margin-left: auto; }
.og-all .form-check-input, .og-check { flex: none; margin: .25rem 0 0; cursor: pointer; }
.og-all .form-check-input { margin-top: 0; }
.og-list { height: 22rem; margin: 0; padding: 0 1rem; overflow: hidden; list-style: none; }
.og-list.is-expanded { overflow-y: auto; }
.og-stop { display: flex; gap: .65rem; padding: .65rem 0; }
.og-stop + .og-stop { border-top: 1px solid var(--ui-border); }
.og-seq { flex: 0 0 1.5rem; height: 1.5rem; border: 1px solid var(--ui-border-strong); border-radius: 50%; color: var(--ui-text-muted); font-size: .75rem; line-height: calc(1.5rem - 2px); text-align: center; }
.og-stop-body { flex: 1; min-width: 0; }
.og-id { font-weight: 700; }
.og-amount { font-size: .8125rem; }
.og-store { overflow: hidden; font-size: .8125rem; font-weight: 600; white-space: nowrap; text-overflow: ellipsis; }
.og-address { overflow: hidden; color: var(--ui-text-muted); font-size: .8125rem; white-space: nowrap; text-overflow: ellipsis; }
.og-more { padding: .55rem 1rem; border: 0; border-top: 1px solid var(--ui-border); background: transparent; color: var(--theme-primary-500); font-size: .8125rem; font-weight: 600; }
.og-more.is-hidden { visibility: hidden; }
.og-more:hover { background: var(--ui-surface-muted); }
.og-assign { display: flex; align-items: center; gap: .5rem; margin-top: auto; padding: .85rem 1rem; border-top: 1px solid var(--ui-border); }
.og-assign > :first-child { flex: 1; min-width: 0; }
.og-assign .btn { min-width: 6rem; white-space: nowrap; }
</style>
