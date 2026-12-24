<template>
    <div class="card border mb-4 rider-live-map-card"
        style="width: 100%; border-radius: 16px; border: 1px solid var(--ui-border) !important; overflow: hidden; padding: 0;">
        <div style="padding: 16px; border-bottom: 1px solid var(--ui-border); display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap;">
            <span style="font-family: var(--ui-font); font-weight: 600; font-size: 16px; line-height: 24px;">
                <i class="bi bi-geo-alt me-2"></i>{{ __('live_tracking', 'Live Tracking') }}
            </span>
            <span class="text-muted small" v-if="summary">{{ summary }}</span>
        </div>
        <div style="position: relative;">
            <!-- A map is not mirrored: in an RTL panel Leaflet placed its tiles and markers wrongly. -->
            <div ref="mapEl" dir="ltr" style="width: 100%; height: 360px;"></div>
            <div v-if="message" class="rider-live-map-message">{{ message }}</div>
        </div>
    </div>
</template>

<script>
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import axios from 'axios';

/**
 * Live map for the delivery boy's order page: rider position, delivery address and the road
 * route between them, refreshed every few seconds from GET delivery_boy/live_tracking_route
 * (the same reply the customer app reads from customer/live_tracking_route).
 *
 * The map picture follows the Map Provider setting: Google Maps when it is Google (the script is
 * already loaded app-wide by vue2-google-maps), OpenStreetMap when it is OSM - so with Google
 * selected, no OpenStreetMap service is used here.
 */
export default {
    name: 'RiderLiveMap',
    props: {
        orderId: { type: [Number, String], required: true },
        refreshSeconds: { type: Number, default: 10 },
        fitAll: { type: Boolean, default: false }, // the first view shows every stop, not only the next one
    },
    data() {
        return {
            useGoogle: window.mapProvider !== 'osm',
            timer: null,
            loading: false, // a slow reply must not stack up requests
            fitted: false,
            allFitted: false,
            summary: '',
            message: '',
        };
    },
    // Map objects stay out of data(): inside Vue's reactive proxy Leaflet could not move or remove its markers, so
    // they stayed where they were while the map zoomed.
    created() {
        this.map = null;
        this.riderMarker = null;
        this.destMarker = null;
        this.routeLine = null;
        this.stopLayers = []; // numbered stops and the later legs, redrawn on every refresh
    },
    mounted() {
        this.start();
    },
    beforeUnmount() {
        if (this.timer) clearInterval(this.timer);
        if (this.useGoogle) {
            [this.riderMarker, this.destMarker, this.routeLine, ...this.stopLayers].forEach((o) => o && o.setMap && o.setMap(null));
        } else if (this.map) {
            this.map.remove();
        }
        this.map = null;
    },
    methods: {
        start() {
            if (this.useGoogle && typeof this.$gmapApiPromiseLazy === 'function') {
                this.$gmapApiPromiseLazy().then(() => {
                    this.initGoogleMap();
                    this.beginPolling();
                }).catch(() => {
                    // Google script could not load (key / network) - fall back to OpenStreetMap.
                    this.useGoogle = false;
                    this.initOsmMap();
                    this.beginPolling();
                });
            } else {
                this.useGoogle = false;
                this.initOsmMap();
                this.beginPolling();
            }
        },
        beginPolling() {
            this.loadRoute();
            this.timer = setInterval(this.loadRoute, this.refreshSeconds * 1000);
        },

        // ---------- map setup ----------
        initGoogleMap() {
            this.map = new window.google.maps.Map(this.$refs.mapEl, {
                center: { lat: 23.0225, lng: 72.5714 },
                zoom: 13,
                mapTypeControl: false,
                streetViewControl: false,
                fullscreenControl: false,
            });
        },
        initOsmMap() {
            this.map = L.map(this.$refs.mapEl).setView([23.0225, 72.5714], 13);
            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                maxZoom: 19,
                attribution: '&copy; OpenStreetMap contributors',
            }).addTo(this.map);
        },
        emojiIcon(emoji) {
            return L.divIcon({
                html: '<div style="font-size:28px;line-height:28px;">' + emoji + '</div>',
                className: 'rider-live-map-icon',
                iconSize: [28, 28],
                iconAnchor: [14, 14],
            });
        },

        // ---------- data ----------
        loadRoute() {
            if (this.loading) return;
            this.loading = true;
            axios.get(this.$deliveryBoyApiUrl + '/live_tracking_route', { params: { order_id: this.orderId } })
                .then((response) => {
                    const res = response.data;
                    if (res.status !== 1 || !res.data) {
                        this.message = res.message || (this.__('live_tracking_not_available', 'Live location is not available yet.'));
                        return;
                    }
                    this.message = '';
                    this.draw(res.data);
                })
                .catch(() => {
                    this.message = this.__('live_tracking_not_available', 'Live location is not available yet.');
                })
                .finally(() => { this.loading = false; });
        },
        draw(data) {
            if (!this.map) return;
            const rider = [Number(data.driver.latitude), Number(data.driver.longitude)];
            const dest = [Number(data.destination.latitude), Number(data.destination.longitude)];
            const coords = (data.route && data.route.coordinates) ? data.route.coordinates : [rider, dest];

            if (this.useGoogle) {
                this.drawGoogle(rider, dest, coords);
            } else {
                this.drawOsm(rider, dest, coords);
            }

            const stops = data.stops || [];
            this.drawStops(stops);
            if (this.fitAll && !this.allFitted && stops.length > 1) this.fitStops(rider, stops);

            const route = data.route || {};
            const parts = [];
            if (stops.length > 1) {
                const mine = stops.findIndex((s) => Number(s.order_id) === Number(this.orderId));
                if (mine >= 0) parts.push(this.__('delivery_stop', 'Stop') + ' ' + stops[mine].sequence + ' / ' + (data.stops_total || stops.length));
            }
            if (route.distance) parts.push((route.distance / 1000).toFixed(1) + ' ' + this.__('km', 'km'));
            if (route.duration) parts.push(Math.max(1, Math.round(route.duration / 60)) + ' ' + this.__('min', 'min'));
            this.summary = parts.join(' · ');
        },
        // One marker per delivery point, named by order id: orders for the same address would hide each other's
        // markers. It reads "#28", or "#28 +9" when nine more orders go to that point.
        pointKey(stop) {
            return Number(stop.latitude).toFixed(4) + ',' + Number(stop.longitude).toFixed(4);
        },
        stopLabels(stops) {
            const points = {};
            stops.forEach((stop, i) => {
                const key = this.pointKey(stop);
                (points[key] = points[key] || []).push(i);
            });
            const labels = stops.map(() => '');
            Object.values(points).forEach((at) => {
                labels[at[0]] = '#' + stops[at[0]].order_id + (at.length > 1 ? ' +' + (at.length - 1) : '');
            });
            return labels;
        },
        // Every order id at that point, shown on hover / tap.
        stopTitle(stops, stop) {
            const key = this.pointKey(stop);
            return stops.filter((s) => this.pointKey(s) === key).map((s) => '#' + s.order_id).join(', ');
        },
        pillWidth(text) {
            return 16 + text.length * 7;
        },
        // Google markers take an image: the same pill as the OpenStreetMap one, drawn as SVG.
        pillImage(text, width, color) {
            const svg = '<svg xmlns="http://www.w3.org/2000/svg" width="' + width + '" height="24">'
                + '<rect x="1" y="1" width="' + (width - 2) + '" height="22" rx="11" fill="' + color + '" stroke="white" stroke-width="2"/>'
                + '<text x="50%" y="16" text-anchor="middle" fill="white" font-family="sans-serif" font-size="12" font-weight="700">' + text + '</text></svg>';
            return 'data:image/svg+xml;charset=UTF-8,' + encodeURIComponent(svg);
        },
        // Once, so the rider can still pan and zoom afterwards.
        fitStops(rider, stops) {
            const points = [rider, ...stops.map((s) => [Number(s.latitude), Number(s.longitude)])];
            if (this.useGoogle) {
                const bounds = new window.google.maps.LatLngBounds();
                points.forEach((p) => bounds.extend({ lat: p[0], lng: p[1] }));
                this.map.fitBounds(bounds, 60);
            } else {
                this.map.fitBounds(L.latLngBounds(points).pad(0.2));
            }
            this.allFitted = true;
        },
        // Several orders: number every stop and draw the legs after the first one. The first leg to this order is
        // the main route line; while another order comes first, the leg to it is drawn here. On the whole-route view
        // (fitAll) every leg is solid, so they read as one path; on one order's page the later legs are lighter.
        drawStops(stops) {
            this.stopLayers.forEach((layer) => (this.useGoogle ? layer.setMap(null) : layer.remove()));
            this.stopLayers = [];
            if (stops.length < 2) return;
            const color = this.$themeColor('primary-500');
            const current = Number(stops[0].order_id) === Number(this.orderId);
            const labels = this.stopLabels(stops);
            stops.forEach((stop, i) => {
                const at = [Number(stop.latitude), Number(stop.longitude)];
                const path = (stop.coordinates || []).map((c) => [Number(c[0]), Number(c[1])]);
                const number = labels[i]; // empty when an earlier marker covers this point
                if (this.useGoogle) {
                    const gm = window.google.maps;
                    if (i > 0 || !current) {
                        this.stopLayers.push(new gm.Polyline({ path: path.map((c) => ({ lat: c[0], lng: c[1] })), map: this.map,
                            strokeColor: color, strokeOpacity: this.legOpacity(i), strokeWeight: 5 }));
                    }
                    if (number) {
                        const width = this.pillWidth(number);
                        this.stopLayers.push(new gm.Marker({ position: { lat: at[0], lng: at[1] }, map: this.map, zIndex: 10,
                            title: this.stopTitle(stops, stop),
                            icon: { url: this.pillImage(number, width, color), anchor: new gm.Point(width / 2, 12) } }));
                    }
                } else {
                    if (i > 0 || !current) {
                        this.stopLayers.push(L.polyline(path, { color, weight: 5, opacity: this.legOpacity(i) }).addTo(this.map));
                    }
                    if (number) {
                        const width = this.pillWidth(number);
                        this.stopLayers.push(L.marker(at, { zIndexOffset: 500, icon: L.divIcon({ className: 'rider-live-map-icon', iconSize: [width, 24], iconAnchor: [width / 2, 12],
                            html: '<div style="width:' + width + 'px;height:24px;border-radius:12px;background:' + color + ';color:#fff;border:2px solid #fff;font-weight:700;font-size:12px;line-height:20px;text-align:center;white-space:nowrap;">' + number + '</div>' }) }).bindTooltip(this.stopTitle(stops, stop)).addTo(this.map));
                    }
                }
            });
        },
        legOpacity(i) {
            return this.fitAll || i === 0 ? 0.9 : 0.4;
        },
        drawGoogle(rider, dest, coords) {
            const gm = window.google.maps;
            const riderPos = { lat: rider[0], lng: rider[1] };
            const destPos = { lat: dest[0], lng: dest[1] };
            const path = coords.map((c) => ({ lat: Number(c[0]), lng: Number(c[1]) }));
            // An invisible circle icon + an emoji label gives an emoji marker without extra image files.
            const hiddenIcon = { path: gm.SymbolPath.CIRCLE, scale: 0 };

            if (this.riderMarker) {
                this.riderMarker.setPosition(riderPos);
            } else {
                this.riderMarker = new gm.Marker({ position: riderPos, map: this.map, icon: hiddenIcon, label: { text: '🛵', fontSize: '26px' } });
            }
            if (this.destMarker) {
                this.destMarker.setPosition(destPos);
            } else {
                this.destMarker = new gm.Marker({ position: destPos, map: this.map, icon: hiddenIcon, label: { text: '📍', fontSize: '26px' } });
            }
            if (this.routeLine) {
                this.routeLine.setPath(path);
            } else {
                this.routeLine = new gm.Polyline({ path, map: this.map, strokeColor: this.$themeColor('primary-500'), strokeOpacity: 0.9, strokeWeight: 5 });
            }

            // Fit the view once, so the rider can still pan and zoom without it snapping back.
            if (!this.fitted) {
                const bounds = new gm.LatLngBounds();
                bounds.extend(riderPos);
                bounds.extend(destPos);
                this.map.fitBounds(bounds, 60);
                this.fitted = true;
            }
        },
        drawOsm(rider, dest, coords) {
            if (this.riderMarker) {
                this.riderMarker.setLatLng(rider);
            } else {
                this.riderMarker = L.marker(rider, { icon: this.emojiIcon('🛵') }).addTo(this.map);
            }
            if (this.destMarker) {
                this.destMarker.setLatLng(dest);
            } else {
                this.destMarker = L.marker(dest, { icon: this.emojiIcon('📍') }).addTo(this.map);
            }
            if (this.routeLine) {
                this.routeLine.setLatLngs(coords);
            } else {
                this.routeLine = L.polyline(coords, { color: this.$themeColor('primary-500'), weight: 5, opacity: 0.9 }).addTo(this.map);
            }
            if (!this.fitted) {
                this.map.fitBounds(L.latLngBounds([rider, dest]).pad(0.3));
                this.fitted = true;
            }
        },
    },
};
</script>

<style scoped>
.rider-live-map-message {
    position: absolute;
    left: 50%;
    top: 50%;
    transform: translate(-50%, -50%);
    z-index: 500;
    padding: 8px 14px;
    border-radius: 8px;
    font-size: 14px;
    background: rgba(0, 0, 0, 0.65);
    color: #fff;
    text-align: center;
}
</style>
<style>
.rider-live-map-icon {
    background: transparent;
    border: none;
}
</style>
