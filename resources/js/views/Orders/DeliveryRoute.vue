<template>
    <!-- Delivery boy panel "My Route": the stops in the suggested order beside the live route map. -->
    <div class="page-heading">
        <page-header :title="__('my_route', 'My Route')" home-to="/delivery_boy" spacing="mb-3" />
        <section class="section">
            <div class="figma-main-section-card mb-3">
                <div class="mr-toolbar">
                    <status-filter-chips v-model="tab" class="mr-chips" :options="tabs" :label="__('orders', 'Orders')" />
                    <button type="button" class="btn btn-figma-filter mr-btn" :disabled="loading" @click="load">
                        <i class="bi bi-arrow-clockwise" aria-hidden="true"></i> {{ __('refresh', 'Refresh') }}
                    </button>
                </div>
                <p class="mr-hint"><i class="bi bi-info-circle" aria-hidden="true"></i> {{ __('route_hint', 'Your out for delivery orders in the shortest suggested order. Open an order to mark it delivered; the route then moves to the next stop.') }}</p>
            </div>

            <div v-if="loading && !stops.length && !waiting.length" class="text-center py-5" role="status">
                <span class="spinner-border text-primary" aria-hidden="true"></span>
                <span class="visually-hidden">{{ __('please_wait', 'Please wait') }}</span>
            </div>

            <template v-else-if="tab === 'current'">
                <div v-if="!stops.length" class="figma-main-section-card">
                    <empty-state icon="signpost-2" :title="__('no_route_orders', 'No orders out for delivery.')" />
                </div>
                <div v-else class="mr-layout">
                    <div class="mr-column">
                        <!-- The stop to go to now -->
                        <article class="mr-hero">
                            <div class="mr-row">
                                <span class="badge bg-primary">{{ __('next_stop', 'Next stop') }}</span>
                                <strong class="mr-total">{{ money(next.total) }}</strong>
                            </div>
                            <h2 class="mr-hero-name">{{ next.customer }}</h2>
                            <div class="mr-muted">#{{ next.id }} · {{ next.payment_method }}<template v-if="slot(next)"> · {{ slot(next) }}</template></div>
                            <div class="mr-hero-address"><i class="bi bi-geo-alt-fill" aria-hidden="true"></i> <span>{{ next.address }}</span></div>
                            <div class="mr-hero-actions">
                                <a v-if="next.latitude && next.longitude" class="btn btn-primary mr-btn mr-hero-main" :href="directions(next)" target="_blank" rel="noopener"><i class="bi bi-cursor" aria-hidden="true"></i> {{ __('navigate', 'Navigate') }}</a>
                                <a v-if="next.mobile" class="btn btn-figma-filter mr-btn" :href="'tel:' + next.mobile"><i class="bi bi-telephone" aria-hidden="true"></i> {{ __('call', 'Call') }}</a>
                                <router-link class="btn btn-figma-filter mr-btn" :to="orderLink(next)"><i class="bi bi-eye" aria-hidden="true"></i> {{ __('view_order', 'View order') }}</router-link>
                                <a v-if="fullRoute" class="btn btn-figma-filter mr-btn mr-hero-full" :href="fullRoute.url" target="_blank" rel="noopener"><i class="bi bi-signpost-split" aria-hidden="true"></i> {{ __('open_full_route', 'Open full route in Google Maps') }} ({{ fullRoute.count }})</a>
                            </div>
                        </article>

                        <div v-if="stops.length > 1" class="figma-main-section-card">
                            <ol class="mr-list" start="2">
                                <li v-for="(stop, i) in stops.slice(1)" :key="stop.id" class="mr-stop">
                                    <span class="mr-seq" aria-hidden="true">{{ i + 2 }}</span>
                                    <div class="mr-info">
                                        <div class="mr-row">
                                            <strong class="mr-name">{{ stop.customer }}</strong>
                                            <span class="mr-total">{{ money(stop.total) }}</span>
                                        </div>
                                        <div class="mr-muted">#{{ stop.id }} · {{ stop.payment_method }}<template v-if="slot(stop)"> · {{ slot(stop) }}</template></div>
                                        <div class="mr-muted mr-clamp" :title="stop.address">{{ stop.address }}</div>
                                        <div class="mr-actions">
                                            <a v-if="stop.mobile" class="mr-icon" :href="'tel:' + stop.mobile" :title="__('call', 'Call')" :aria-label="__('call', 'Call')"><i class="bi bi-telephone" aria-hidden="true"></i></a>
                                            <a v-if="stop.latitude && stop.longitude" class="mr-icon" :href="directions(stop)" target="_blank" rel="noopener" :title="__('navigate', 'Navigate')" :aria-label="__('navigate', 'Navigate')"><i class="bi bi-cursor" aria-hidden="true"></i></a>
                                            <router-link class="mr-icon" :to="orderLink(stop)" :title="__('view_order', 'View order')" :aria-label="__('view_order', 'View order')"><i class="bi bi-eye" aria-hidden="true"></i></router-link>
                                        </div>
                                    </div>
                                </li>
                            </ol>
                            <div v-if="canLoadMore" class="mr-more">
                                <button type="button" class="btn btn-figma-filter mr-btn mr-more-btn" :disabled="loading" @click="loadMore">
                                    <span v-if="loading" class="spinner-border spinner-border-sm" aria-hidden="true"></span>
                                    <i v-else class="bi bi-chevron-down" aria-hidden="true"></i>
                                    {{ __('load_more', 'Load more') }}
                                    <span class="mr-muted">{{ shownCount }} / {{ totalCount }}</span>
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Keyed by the next stop: a delivered order starts a fresh map for the one after it. -->
                    <div ref="map" class="mr-map">
                        <rider-live-map :key="next.id" :order-id="next.id" fit-all />
                    </div>
                </div>
            </template>

            <div v-else class="figma-main-section-card">
                <empty-state v-if="!waiting.length" icon="inbox" :title="__('no_upcoming_orders', 'No upcoming orders.')" />
                <ul v-else class="mr-grid">
                    <li v-for="order in waiting" :key="order.id" class="mr-card">
                        <div class="mr-row">
                            <span class="badge bg-secondary">{{ statusName(order.status) }}</span>
                            <span class="mr-total">{{ money(order.total) }}</span>
                        </div>
                        <strong class="mr-name">{{ order.customer }}</strong>
                        <div class="mr-muted">#{{ order.id }} · {{ order.payment_method }}<template v-if="slot(order)"> · {{ slot(order) }}</template></div>
                        <div class="mr-muted mr-clamp" :title="order.address">{{ order.address }}</div>
                        <router-link class="btn btn-figma-filter mr-btn mr-card-btn" :to="orderLink(order)"><i class="bi bi-eye" aria-hidden="true"></i> {{ __('view_order', 'View order') }}</router-link>
                    </li>
                </ul>
                <div v-if="canLoadMore" class="mr-more">
                    <button type="button" class="btn btn-figma-filter mr-btn mr-more-btn" :disabled="loading" @click="loadMore">
                        <span v-if="loading" class="spinner-border spinner-border-sm" aria-hidden="true"></span>
                        <i v-else class="bi bi-chevron-down" aria-hidden="true"></i>
                        {{ __('load_more', 'Load more') }}
                        <span class="mr-muted">{{ shownCount }} / {{ totalCount }}</span>
                    </button>
                </div>
            </div>
        </section>
    </div>
</template>

<script>
import axios from 'axios';
import EmptyState from '../../components/EmptyState.vue';
import RiderLiveMap from '../../components/RiderLiveMap.vue';
import StatusFilterChips from '../../components/Orders/StatusFilterChips.vue';


export default {
    name: 'DeliveryRoute',
    components: { EmptyState, RiderLiveMap, StatusFilterChips },
    data() {
        return {
            tab: 'current', routePoints: [], stops: [], stopsTotal: 0, waiting: [], waitingTotal: 0, limit: 20, loading: true, timer: null,
        };
    },
    computed: {
        next() {
            return this.stops[0];
        },
        // Google Maps directions through the next delivery points, starting from the phone's own position. A link
        // takes 9 waypoints and a destination; the server sends one point per place.
        fullRoute() {
            const points = this.routePoints.map(p => p.join(','));
            if (points.length < 2) return null;
            const query = new URLSearchParams({ api: '1', travelmode: 'driving', destination: points[points.length - 1], waypoints: points.slice(0, -1).join('|') });
            return { url: 'https://www.google.com/maps/dir/?' + query, count: points.length };
        },
        tabs() {
            return [
                { value: 'current', label: __('current_orders', 'Current orders'), count: this.stopsTotal, tone: 'warn' },
                { value: 'upcoming', label: __('upcoming', 'Upcoming'), count: this.waitingTotal, tone: 'info' },
            ];
        },
        shownCount() {
            return this.tab === 'current' ? this.stops.length : this.waiting.length;
        },
        totalCount() {
            return this.tab === 'current' ? this.stopsTotal : this.waitingTotal;
        },
        canLoadMore() {
            return this.shownCount < this.totalCount && this.limit < 200;
        },
    },
    created() {
        this.load();
        // The suggested order follows the rider as they move.
        this.timer = setInterval(this.load, 30000);
    },
    beforeUnmount() {
        clearInterval(this.timer);
    },
    methods: {
        money(v) {
            return (this.$currency || '') + ' ' + this.$money(v);
        },
        directions(stop) {
            return 'https://www.google.com/maps/dir/?api=1&destination=' + stop.latitude + ',' + stop.longitude;
        },
        orderLink(order) {
            return '/delivery_boy/orders/view/' + order.id;
        },
        // Orders without a chosen slot carry "N/A".
        slot(order) {
            return order.delivery_time && order.delivery_time !== 'N/A' ? order.delivery_time : '';
        },
        statusName(status) {
            return { 2: __('received', 'Received'), 3: __('processed', 'Processed'), 4: __('shipped', 'Shipped') }[status] || '';
        },
        loadMore() {
            this.limit += 20;
            this.load();
        },
        load() {
            this.loading = true;
            axios.get(this.$deliveryBoyApiUrl + '/my_route', { params: { limit: this.limit } })
                .then(({ data }) => {
                    if (!data || data.status !== 1 || !data.data) return;
                    this.stops = data.data.stops || [];
                    this.routePoints = data.data.route_points || [];
                    this.stopsTotal = data.data.stops_total || 0;
                    this.waiting = data.data.waiting || [];
                    this.waitingTotal = data.data.waiting_total || 0;
                })
                .catch(() => this.showError(__('something_went_wrong', 'Something went wrong!')))
                .finally(() => { this.loading = false; });
        },
    },
};
</script>

<style scoped>
.mr-toolbar { display: flex; align-items: center; justify-content: space-between; gap: .5rem; flex-wrap: wrap; padding: .25rem 1rem .25rem 0; }
.mr-chips { border-bottom: 0; }
.mr-hint { margin: 0; padding: .65rem 1.25rem; border-top: 1px solid var(--ui-border); color: var(--ui-text-muted); font-size: .8125rem; }
.mr-btn { display: inline-flex; align-items: center; justify-content: center; gap: .4rem; }
.mr-muted { color: var(--ui-text-muted); font-size: .8125rem; }
.mr-row { display: flex; align-items: center; justify-content: space-between; gap: .75rem; }
.mr-name { min-width: 0; overflow: hidden; white-space: nowrap; text-overflow: ellipsis; }
.mr-total { font-weight: 700; white-space: nowrap; font-variant-numeric: tabular-nums; }
.mr-clamp { display: -webkit-box; overflow: hidden; overflow-wrap: anywhere; -webkit-box-orient: vertical; -webkit-line-clamp: 2; line-clamp: 2; }

/* One column on phones and tablets (map right after the next stop); list beside a map that stays in view on wide screens. */
.mr-layout { display: flex; flex-direction: column; gap: 1rem; }
.mr-column { display: contents; }
.mr-hero { order: 1; }
.mr-map { order: 2; min-width: 0; }
.mr-column > .figma-main-section-card { order: 3; }
.mr-map :deep(.rider-live-map-card) { margin-bottom: 0 !important; }
@media (min-width: 1200px) {
    .mr-layout { display: grid; grid-template-columns: minmax(0, 5fr) minmax(0, 6fr); align-items: start; }
    .mr-column { display: flex; flex-direction: column; gap: 1rem; min-width: 0; }
    .mr-map { position: sticky; top: 90px; }
    .mr-map :deep(.rider-live-map-card [dir="ltr"]) { height: max(360px, calc(100vh - 190px)) !important; }
}

.mr-hero { display: flex; flex-direction: column; gap: .4rem; padding: 1.25rem; border: 2px solid var(--theme-primary-500); border-radius: var(--ui-radius-lg); background: color-mix(in srgb, var(--theme-primary-500) 6%, var(--ui-surface)); color: var(--ui-text); }
.mr-hero .mr-total { font-size: 1.35rem; }
.mr-hero-name { margin: 0; font-size: 1.25rem; font-weight: 700; color: var(--ui-text); overflow-wrap: anywhere; }
.mr-hero-address { display: flex; gap: .5rem; margin-top: .25rem; overflow-wrap: anywhere; }
.mr-hero-address i { color: var(--theme-primary-500); }
.mr-hero-actions { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .5rem; margin-top: .75rem; }
.mr-hero-main { grid-column: 1 / -1; min-height: 44px; font-weight: 600; }
.mr-hero-full { grid-column: 1 / -1; }

.mr-list { margin: 0; padding: 0; list-style: none; }
.mr-stop { position: relative; display: flex; gap: .85rem; padding: .9rem 1.25rem; color: var(--ui-text); }
.mr-stop + .mr-stop { border-top: 1px solid var(--ui-border); }
.mr-seq { flex: 0 0 1.85rem; height: 1.85rem; border-radius: 50%; border: 1px solid var(--theme-primary-500); color: var(--theme-primary-500); font-size: .8125rem; font-weight: 700; line-height: calc(1.85rem - 2px); text-align: center; }
.mr-info { flex: 1; min-width: 0; }
.mr-actions { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; margin-top: .6rem; }
.mr-icon { display: inline-flex; align-items: center; justify-content: center; gap: .4rem; min-width: 38px; height: 36px; border: 1px solid var(--ui-border-strong); border-radius: var(--ui-radius); background: var(--ui-surface); color: var(--ui-text); }
.mr-icon:hover { border-color: var(--theme-primary-500); background: color-mix(in srgb, var(--theme-primary-500) 12%, var(--ui-surface)); color: var(--theme-primary-500); }

.mr-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(280px, 100%), 1fr)); gap: 1rem; margin: 0; padding: 1.25rem; list-style: none; }
.mr-card { display: flex; flex-direction: column; gap: .35rem; min-width: 0; padding: 1rem; border: 1px solid var(--ui-border); border-radius: var(--ui-radius-lg); color: var(--ui-text); }
.mr-card-btn { margin-top: auto; }

.mr-more { display: flex; justify-content: center; width: 100%; padding: .85rem 1.25rem; border-top: 1px solid var(--ui-border); }
.mr-more-btn { min-width: 14rem; }
</style>
