<template>
    <div class="city-editor">
        <div class="page-heading">
            <page-header :title="__('manage_city')" :current="(city.id ? __('edit') : __('create')) + ' ' + __('city')">
                <template #subtitle>
                    <p class="ce-subtitle">{{ tr('city_editor_subtitle', 'Find the city, draw where you deliver, then set its delivery charges.') }}</p>
                </template>
            </page-header>

            <div class="row g-4">
                <!-- ================= Form ================= -->
                <div class="col-12 col-xl-5">
                    <form ref="my-form" @submit.prevent="saveRecord" novalidate class="ce-form">
                        <b-tabs :key="renderKey" v-model:index="activeLanguageTab" content-class="mt-0" nav-class="ce-lang-tabs"
                            v-if="languages.length > 0">
                            <b-tab v-for="language in languages" :key="language.id" :title="language.name">
                                <template #title>
                                    <span :class="{ 'text-primary font-weight-bold': language.is_default }">{{ language.name }}</span>
                                </template>

                                <!-- Translate buttons -->
                                <div class="ce-translate" v-if="language.is_default && languages.length > 1 && language.name">
                                    <b-button size="sm" variant="outline-primary" @click="translateEmpty(language)" v-b-tooltip.hover
                                        :title="__('only_empty_fields_will_be_translated_existing_content_will_not_be_changed')" :disabled="loadingEmpty">
                                        <span v-if="!loadingEmpty">{{ __('translate_empty_fields') }}</span>
                                        <b-spinner v-else small></b-spinner>
                                    </b-button>
                                    <b-button size="sm" variant="outline-danger" @click="translateOverwrite(language)" v-b-tooltip.hover
                                        :title="__('all_fields_will_be_translated_and_existing_content_will_be_overwritten')" :disabled="loadingOverwrite">
                                        <span v-if="!loadingOverwrite">{{ __('translate_and_overwrite') }}</span>
                                        <b-spinner v-else small></b-spinner>
                                    </b-button>
                                    <div v-if="translateSuccessMessage" class="text-success w-100 font-weight-bold">{{ translateSuccessMessage }}</div>
                                </div>

                                <!-- ---------- Step 1: find the city ---------- -->
                                <div class="ce-step" v-if="language.is_default">
                                    <div class="ce-step__head">
                                        <span class="ce-step__num" :class="{ done: !!city.name }">
                                            <i v-if="city.name" class="fas fa-check" aria-hidden="true"></i><template v-else>1</template>
                                        </span>
                                        <div>
                                            <h5 class="ce-step__title">{{ tr('city_step_find', 'Find the city') }}</h5>
                                            <p class="ce-step__desc">{{ __('search_your_city_where_you_will_deliver_the_food_and_to_find_co_ordinates') }}</p>
                                        </div>
                                    </div>

                                    <div class="form-group ce-search" v-if="mapProvider === 'google'">
                                        <label for="city_name" class="visually-hidden">{{ __('search_city') }}</label>
                                        <i class="fa fa-search ce-search__icon" aria-hidden="true"></i>
                                        <google-place-search :placeholder="__('search_city_on_map')" @place_changed="setPlace" input-id="city_name"></google-place-search>
                                        <input type="hidden" v-model="city.formatted_address">
                                    </div>
                                    <div class="form-group ce-search position-relative" v-if="mapProvider === 'osm'">
                                        <label for="osm_city_name" class="visually-hidden">{{ __('search_city') }}</label>
                                        <i class="fa fa-search ce-search__icon" aria-hidden="true"></i>
                                        <input type="search" class="form-control" id="osm_city_name" :placeholder="__('search_city_on_map')"
                                            :value="osmCityQuery" @input="onOsmCityQueryInput($event.target.value)" autocomplete="off">
                                        <ul v-if="osmCitySuggestions.length" class="list-group osm-suggestions">
                                            <li v-for="s in osmCitySuggestions" :key="s.placePrediction.placeId"
                                                class="list-group-item list-group-item-action osm-suggestion-item"
                                                @mousedown.prevent="selectOsmCitySuggestion(s)">
                                                <i class="fa fa-map-marker-alt me-2 text-muted" aria-hidden="true"></i>{{ s.placePrediction.text.text }}
                                            </li>
                                        </ul>
                                        <input type="hidden" v-model="city.formatted_address">
                                    </div>

                                    <!-- Filled in from the search (read-only) -->
                                    <div class="ce-found" :class="{ empty: !city.name }">
                                        <div class="ce-found__row">
                                            <div class="ce-field">
                                                <label for="name">{{ __('city_name') }} <span class="text-danger">*</span></label>
                                                <input type="text" class="form-control" name="name" id="name" v-model="city.name"
                                                    :placeholder="tr('filled_from_search', 'Filled from the search')" required readonly>
                                            </div>
                                            <div class="ce-field">
                                                <label for="state">{{ __('state_name') }} <span class="text-danger">*</span></label>
                                                <input type="text" class="form-control" name="state" id="state" v-model="city.state"
                                                    :placeholder="tr('filled_from_search', 'Filled from the search')" required readonly>
                                            </div>
                                        </div>
                                        <div class="ce-found__row">
                                            <div class="ce-field">
                                                <label for="latitude">{{ __('latitude') }} <span class="text-danger">*</span></label>
                                                <input type="text" class="form-control ce-mono" name="latitude" id="latitude" v-model="city.latitude"
                                                    :placeholder="'—'" required readonly>
                                            </div>
                                            <div class="ce-field">
                                                <label for="longitude">{{ __('longitude') }} <span class="text-danger">*</span></label>
                                                <input type="text" class="form-control ce-mono" name="longitude" id="longitude" v-model="city.longitude"
                                                    :placeholder="'—'" required readonly>
                                            </div>
                                        </div>
                                        <p class="ce-hint mb-0"><i class="fas fa-lock" aria-hidden="true"></i>
                                            {{ tr('city_fields_auto', 'These fill in automatically when you pick a city from the search.') }}</p>
                                    </div>
                                </div>

                                <!-- ---------- Step 2 (in the map card) is the delivery area ---------- -->

                                <!-- ---------- Step 3: zone (translated) ---------- -->
                                <div class="ce-step">
                                    <div class="ce-step__head" v-if="language.is_default">
                                        <span class="ce-step__num" :class="{ done: stepZoneDone }">
                                            <i v-if="stepZoneDone" class="fas fa-check" aria-hidden="true"></i><template v-else>3</template>
                                        </span>
                                        <div>
                                            <h5 class="ce-step__title">{{ tr('city_step_zone', 'Zone') }}</h5>
                                            <p class="ce-step__desc">{{ tr('city_step_zone_desc', 'The zone name customers see.') }}</p>
                                        </div>
                                    </div>
                                    <div class="row">
                                        <div class="form-group col-12" :class="{ 'col-md-6': language.is_default }">
                                            <label :for="'zone_' + language.id">{{ __('zone_name') }} <span v-if="language.is_default" class="text-danger">*</span></label>
                                            <input type="text" class="form-control" name="zone" :id="'zone_' + language.id"
                                                v-model="translations[language.id].zone" :required="language.is_default == 1 ? true : undefined"
                                                :placeholder="tr('zone_name_placeholder', 'e.g. Ahmedabad West')">
                                        </div>
                                    </div>
                                </div>

                                <!-- ---------- Step 4: delivery charges ---------- -->
                                <div class="ce-step" v-if="language.is_default">
                                    <div class="ce-step__head">
                                        <span class="ce-step__num" :class="{ done: stepChargesDone }">
                                            <i v-if="stepChargesDone" class="fas fa-check" aria-hidden="true"></i><template v-else>4</template>
                                        </span>
                                        <div>
                                            <h5 class="ce-step__title">{{ tr('city_step_charges', 'Delivery charges') }}</h5>
                                            <p class="ce-step__desc">{{ tr('city_step_charges_desc', 'Choose how delivery is charged in this city.') }}</p>
                                        </div>
                                    </div>

                                    <div class="ce-methods" role="radiogroup" :aria-label="__('delivery_charge_methods')">
                                        <label v-for="m in chargeMethods" :key="m.value" class="ce-method" :class="{ active: city.delivery_charge_method === m.value }">
                                            <input type="radio" name="delivery_charge_method" class="visually-hidden" :value="m.value" v-model="city.delivery_charge_method">
                                            <i :class="m.icon" aria-hidden="true"></i>
                                            <span class="ce-method__title">{{ m.title }}</span>
                                            <span class="ce-method__desc">{{ m.desc }}</span>
                                        </label>
                                    </div>
                                    <select class="d-none" id="delivery_charge_method" v-model="city.delivery_charge_method" aria-hidden="true" tabindex="-1">
                                        <option value=""></option><option value="fixed_charge"></option><option value="per_km_charge"></option><option value="range_wise_charges"></option><option value="courier_charges"></option>
                                    </select>

                                    <div class="row">
                                        <div class="form-group col-12 col-md-6" v-if="city.delivery_charge_method === 'fixed_charge' || city.delivery_charge_method === 'courier_charges'">
                                            <label for="fixed_charge">{{ __('fix_delivery_charges') }} <span class="text-danger">*</span></label>
                                            <div class="input-group">
                                                <span class="input-group-text">{{ $currency }}</span>
                                                <input type="number" class="form-control" name="fixed_charge" id="fixed_charge" v-model="city.fixed_charge"
                                                    placeholder="40" min="0" max="999999999" step="any">
                                            </div>
                                            <small class="form-text text-muted" v-if="city.delivery_charge_method === 'courier_charges'">
                                                {{ tr('courier_charges_fixed_hint', 'Used instead of the courier charge when Shiprocket is off, the add-on is off or removed, or Shiprocket gives no rate. Must be more than 0.') }}
                                            </small>
                                        </div>
                                        <div class="form-group col-12 col-md-6" v-if="city.delivery_charge_method === 'per_km_charge'">
                                            <label for="per_km_charge">{{ __('per_km_delivery_charges') }} <span class="text-danger">*</span></label>
                                            <div class="input-group">
                                                <span class="input-group-text">{{ $currency }}</span>
                                                <input type="number" class="form-control" name="per_km_charge" id="per_km_charge" v-model="city.per_km_charge"
                                                    placeholder="8" min="0" max="999999999" step="any">
                                                <span class="input-group-text">/ km</span>
                                            </div>
                                            <input type="text" class="form-control d-none" name="boundary_points" id="boundary_points" v-model="city.boundary_points">
                                        </div>
                                        <div class="form-group col-12 col-md-6">
                                            <label for="min_amount_for_free_delivery">{{ __('minimum_amount_for_free_delivery') }} <span class="text-danger">*</span></label>
                                            <div class="input-group">
                                                <span class="input-group-text">{{ $currency }}</span>
                                                <input type="number" class="form-control" name="min_amount_for_free_delivery" id="min_amount_for_free_delivery"
                                                    v-model="city.min_amount_for_free_delivery" placeholder="499" min="0" max="999999999" required>
                                            </div>
                                            <small class="ce-hint">{{ tr('free_delivery_hint', 'Orders at or above this amount are delivered free.') }}</small>
                                        </div>
                                    </div>

                                    <!-- Range-wise charges -->
                                    <div class="ce-ranges" v-if="city.delivery_charge_method === 'range_wise_charges'">
                                        <div class="ce-ranges__head">
                                            <span>{{ __('range_wise_delivery_charges') }} <span class="text-danger">*</span></span>
                                            <button type="button" class="btn btn-sm btn-outline-primary" @click="addRow">
                                                <i class="fa fa-plus" aria-hidden="true"></i> {{ __('add_row') }}
                                            </button>
                                        </div>
                                        <p class="ce-hint">{{ __('set_proper_ranges_for_delivery_charge_do_not_repeat_the_range_value_to_next_range_for_e_g_1_3_4_6') }}</p>
                                        <div class="ce-range ce-range--labels">
                                            <span></span><span>{{ __('from_range') }} (km)</span><span>{{ __('to_range') }} (km)</span><span>{{ __('price') }}</span><span></span>
                                        </div>
                                        <div class="ce-range" v-for="(range, index) in city.range_wise_charges" :key="index">
                                            <span class="ce-range__index">{{ index + 1 }}</span>
                                            <input type="number" class="form-control" name="from_range[]" v-model="range.from_range" :placeholder="__('from_range')" min="0" max="999999999">
                                            <input type="number" class="form-control" name="to_range[]" v-model="range.to_range" :placeholder="__('to_range')" min="0" max="999999999">
                                            <div class="input-group">
                                                <span class="input-group-text">{{ $currency }}</span>
                                                <input type="number" class="form-control" name="price[]" v-model="range.price" :placeholder="__('price')" min="0" max="999999999" step="any">
                                            </div>
                                            <button type="button" class="figma-action-btn figma-delete-btn ce-range__remove" v-if="index !== 0"
                                                v-b-tooltip.hover :title="__('remove_row')" @click="remove(index)"><i class="fa fa-times" aria-hidden="true"></i></button>
                                            <span v-else></span>
                                        </div>
                                    </div>

                                    <div class="form-group d-none">
                                        <input type="number" class="form-control" name="max_deliverable_distance" v-model="city.max_deliverable_distance" min="0" max="999999999">
                                    </div>
                                </div>
                            </b-tab>
                        </b-tabs>

                        <div class="ce-savebar">
                            <span class="ce-savebar__status">
                                <i :class="readyCount === 4 ? 'fas fa-check-circle text-success' : 'far fa-circle'" aria-hidden="true"></i>
                                {{ readyCount }} / 4 {{ tr('steps_complete', 'steps complete') }}
                            </span>
                            <div class="d-flex gap-2">
                                <button type="reset" class="btn btn-outline-secondary">{{ __('clear') }}</button>
                                <button type="submit" class="btn btn-primary"><i class="fa fa-check me-1" aria-hidden="true"></i>{{ __('save') }}</button>
                            </div>
                        </div>
                    </form>
                </div>

                <!-- ================= Map (step 2) ================= -->
                <div class="col-12 col-xl-7">
                    <div class="card ce-map-card mb-0">
                        <div class="ce-map-card__head">
                            <div class="ce-step__head mb-0">
                                <span class="ce-step__num" :class="{ done: boundaryDrawn }">
                                    <i v-if="boundaryDrawn" class="fas fa-check" aria-hidden="true"></i><template v-else>2</template>
                                </span>
                                <div>
                                    <h5 class="ce-step__title">{{ tr('city_step_area', 'Draw the delivery area') }}</h5>
                                    <p class="ce-step__desc">{{ tr('city_step_area_desc', 'Choose polygon or circle on the map, then click around the area you deliver to.') }}</p>
                                </div>
                            </div>
                            <span class="ce-badge" :class="boundaryDrawn ? 'ok' : 'todo'">
                                <i :class="boundaryDrawn ? 'fas fa-draw-polygon' : 'far fa-dot-circle'" aria-hidden="true"></i> {{ boundaryLabel }}
                            </span>
                        </div>
                        <div class="ce-map-card__body">
                            <div class="ce-map-tools" v-if="mapProvider === 'google'">
                                <button type="button" id="remove-line" class="btn btn-sm btn-outline-primary"><i class="fa fa-undo me-1"></i>{{ __('remove_newly_added_line') }}</button>
                                <button type="button" id="clear-line" class="btn btn-sm btn-outline-danger"><i class="fa fa-eraser me-1"></i>{{ __('clear_map') }}</button>
                                <button type="button" id="add-line" class="btn btn-sm btn-outline-success"><i class="fa fa-history me-1"></i>{{ __('restore_old_map') }}</button>
                            </div>
                            <div id="map" class="city-map city-map--google" v-if="mapProvider === 'google'">
                                <GmapMap :zoom="13" :center="center" :mapTypeControl=true :drawingControl=true class="city-gmap" ref="mapRef">
                                    <GmapMarker :key="index" v-for="(m, index) in markers" :position="google && m.position"
                                        @click="center = m.position" :clickable="true" :draggable="true" />
                                    <gmap-info-window :options="{ maxWidth: 300, pixelOffset: { width: 0, height: -35 } }"
                                        :position="infoWindow.position" :opened="infoWindow.open" @closeclick="infoWindow.open = false">
                                        <div v-html="infoWindow.template"></div>
                                    </gmap-info-window>
                                </GmapMap>
                            </div>
                            <div id="osm_map" class="city-map" v-else>
                                <osm-map-picker ref="osmCityMap" :lat="city.latitude" :lng="city.longitude" height="640px"
                                    :show-search-box="false" :click-to-place="false" :draggable-marker="false" :enable-drawing="true"
                                    @location-selected="onOsmLocationSelected" @suggestions-updated="osmCitySuggestions = $event"
                                    @boundary-changed="onOsmBoundaryChanged">
                                </osm-map-picker>
                            </div>
                            <div v-if="city.formatted_address" class="city-address">
                                <i class="fa fa-map-marker-alt" aria-hidden="true"></i>
                                <span class="title">{{ city.formatted_address }}</span>
                            </div>
                            <div class="form-group d-none">
                                <textarea name="vertices" id="vertices" v-model="vertices" class="form-control" cols="10" rows="2"></textarea>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
<script>
import axios from "axios";
import { gmapApi } from '../../utils/gmapApi';
import { escapeHtml } from '../../utils/escapeHtml';
import TranslationHelper from '../../mixins/TranslationHelper.js';
import UnsavedChanges from '../../mixins/UnsavedChanges';

export default {
    // Leaving with unsaved edits (fields, zone names or a drawn / cleared delivery area) asks first.
    mixins: [TranslationHelper, UnsavedChanges],
    data: function () {
        return {

            center: { lat: 0, lng: 0 },
            currentPlace: null,
            markers: [],
            osmCityQuery: '',
            osmCitySuggestions: [],
            city: {
                id: "",
                latitude: "",
                longitude: "",
                name: "",
                state: "",
                zone: "",
                formatted_address: "",
                time_to_travel: "",
                min_amount_for_free_delivery: "",
                max_deliverable_distance: "",
                delivery_charge_method: "",
                fixed_charge: "",
                per_km_charge: "",
                range_wise_charges: [
                    { from_range: "", to_range: "", price: "" }
                ],
                boundary_points: "",
                geolocation_type: "",
                radius: "",

            },
            boundary_points: "",
            formatted_address: "",
            infoWindow: {
                position: { lat: 0, lng: 0 },
                open: false,
                template: ''
            },
            map: "",
            drawingManager: "",
            vertices: "",
            geolocation_type: "",
            googleMapsLoaded: false,
            languages: [],
            translations: {},
            defaultLanguageId: null,
            activeLanguageTab: 0,
            renderKey: 0,
            // Counts delivery-area edits made on the map (draw / clear / restore): the drawn shape itself is a map
            // object, so the unsaved-changes guard watches this number instead.
            zoneEdits: 0,
            saveFromGuard: false,

            // Translate buttons
            translatableFields: ['zone'],
            translateSuccessMessage: '',
            loadingEmpty: false,
            loadingOverwrite: false,
            courierAvailable: false, // Shiprocket add-on running and not set to Disable
        }
    },
    mounted() {
        let vm = this;
        axios.get((this.$apiUrl || '/api') + '/shiprocket/status')
            .then(r => { const d = (r.data && r.data.data) || {}; vm.courierAvailable = !!d.addon_ready && d.mode !== 'disabled'; })
            .catch(() => { vm.courierAvailable = false; });
        // The Google map only renders when mapProvider is 'google'; other providers have no drawing manager.
        if (!this.$refs.mapRef) {
            return;
        }
        this.$refs.mapRef.$mapPromise.then((map) => {
            vm.map = map;
            vm.drawingManager = new google.maps.drawing.DrawingManager({
                drawingMode: google.maps.drawing.OverlayType.POLYGON,
                drawingControl: true,
                drawingControlOptions: {
                    position: google.maps.ControlPosition.TOP_CENTER,
                    drawingModes: [google.maps.drawing.OverlayType.POLYGON,
                    google.maps.drawing.OverlayType.CIRCLE,]
                },
                polygonOptions: {
                    editable: true,
                },
                circleOptions: {
                    fillColor: '#666666',
                    fillOpacity: 0.5,
                    strokeWeight: 1,
                    clickable: true,
                    editable: true,
                    draggable: true,
                    zIndex: 1
                }
            });
            vm.drawingManager.setMap(vm.map);
            google.maps.event.addListener(vm.drawingManager, "overlaycomplete", function (event) {
                var newShape = event.overlay;
                newShape.type = event.type;
            });
            google.maps.event.addListener(vm.drawingManager, "overlaycomplete", function (event) {
                if (event.type == "circle") {
                    var circle_points = [];
                    vm.radius = event.overlay.getRadius();
                    var lat = event.overlay.getCenter().lat();
                    var lng = event.overlay.getCenter().lng();
                    circle_points.push({
                        "lat": lat,
                        "lng": lng,
                    });
                    vm.geolocation_type = event.type;
                    vm.vertices = JSON.stringify(circle_points);
                    vm.zoneEdits++;
                } else {
                    vm.geolocation_type = event.type;
                    vm.vertices = event.overlay.getPath().getArray();
                    vm.zoneEdits++;
                    vm.overlayClickListener(event.overlay);
                }
            });
            google.maps.event.addListener(this.drawingManager, "overlaycomplete", function (event) {
                vm.overlayRemoveListener(event.overlay, false);
            });
        });
        this.waitForGoogleMaps();
    },
    computed: {
        google() {
            return gmapApi(); // This will return the google object once the API is loaded
        },
        mapProvider() {
            return window.mapProvider === 'osm' ? 'osm' : 'google';
        },
        chargeMethods() {
            return [
                { value: 'fixed_charge', icon: 'fas fa-tag', title: this.__('fixed_delivery_charges'), desc: this.tr('fixed_charge_desc', 'One price for every order') },
                { value: 'per_km_charge', icon: 'fas fa-route', title: this.__('per_km_delivery_charges'), desc: this.tr('per_km_charge_desc', 'Price per km of distance') },
                { value: 'range_wise_charges', icon: 'fas fa-layer-group', title: this.__('range_wise_delivery_charges'), desc: this.tr('range_charge_desc', 'Different price per distance band') },
                // Only while the Shiprocket add-on runs and Shiprocket is not Disabled (a city already on it keeps it visible)
                ...((this.courierAvailable || this.city.delivery_charge_method === 'courier_charges')
                    ? [{ value: 'courier_charges', icon: 'fas fa-truck', title: this.tr('courier_charges_shiprocket', 'Courier charges (Shiprocket)'), desc: this.tr('courier_charges_desc', 'The courier rate; Fixed charge if there is none') }]
                    : []),
            ];
        },
        // Boundary drawn on the map (Google or OSM both fill `vertices`).
        boundaryDrawn() {
            const v = this.vertices;
            return Array.isArray(v) ? v.length > 0 : !!(v && String(v).trim() && String(v).trim() !== '[]');
        },
        boundaryLabel() {
            if (!this.boundaryDrawn) return this.tr('boundary_not_drawn', 'Not drawn yet');
            if (this.geolocation_type === 'circle') return this.tr('boundary_circle', 'Circle drawn');
            let points = 0;
            try { points = Array.isArray(this.vertices) ? this.vertices.length : (JSON.parse(this.vertices) || []).length; } catch (e) { points = 0; }
            return this.tr('boundary_polygon', 'Polygon') + (points ? ' · ' + points + ' ' + this.tr('points', 'points') : '');
        },
        stepZoneDone() {
            return !!(this.translations && Object.values(this.translations).some(t => t && t.zone));
        },
        stepChargesDone() {
            const c = this.city;
            const filled = v => v !== '' && v !== null && v !== undefined;
            if (!c.delivery_charge_method || !filled(c.min_amount_for_free_delivery)) return false;
            if (c.delivery_charge_method === 'fixed_charge') return filled(c.fixed_charge);
            if (c.delivery_charge_method === 'courier_charges') return parseFloat(c.fixed_charge) > 0;
            if (c.delivery_charge_method === 'per_km_charge') return filled(c.per_km_charge);
            return (c.range_wise_charges || []).some(r => filled(r.from_range) && filled(r.to_range) && filled(r.price));
        },
        readyCount() {
            return [!!this.city.name, this.boundaryDrawn, this.stepZoneDone, this.stepChargesDone].filter(Boolean).length;
        },
    },
    created: function () {
        this.city.id = this.$route.params.id;
        this.$apiUrl = '/api';

        this.fetchActiveLanguages()
            .then(() => {
                this.initializeTranslations();

                if (this.city.id) {
                    this.loadCityWithTranslations().then(() => this.captureFormBaseline());
                } else {
                    this.captureFormBaseline();
                }


                this.isLoadingData = false;
            });

    },
    methods: {
        tr(key, fallback) {
            const v = this.__(key);
            return v && v !== key ? v : fallback;
        },
        // UnsavedChanges: what the guard compares with the state after loading / saving
        formState() {
            return { city: this.city, translations: this.translations, zoneEdits: this.zoneEdits };
        },
        // "Save changes" in the leave dialog: save and stay on the route the user picked (no redirect to the list)
        async submitForm() {
            this.saveFromGuard = true;
            try {
                return await this.saveRecord();
            } finally {
                this.saveFromGuard = false;
            }
        },
        fetchActiveLanguages() {
            return axios.get(this.$apiUrl + '/active_languages')
                .then(response => {
                    // Give every language its translation slot before the language rows render,
                    // since the template binds translations[language.id].zone directly.
                    const translations = { ...this.translations };
                    response.data.data.forEach(language => {
                        if (!translations[language.id]) {
                            translations[language.id] = { name: '', zone: '' };
                        }
                    });
                    this.translations = translations;
                    this.languages = response.data.data;

                    const defaultLang = this.languages.find(l => l.is_default === 1);
                    if (defaultLang) {
                        this.defaultLanguageId = defaultLang.id;
                    }
                });
        },

        initializeTranslations() {
            const allTranslations = {};
            this.languages.forEach(language => {
                allTranslations[language.id] = {
                    name: '',
                    zone: '',
                };
            });
            this.translations = allTranslations;
        },
        validateDefaultLanguage() {

            // Validate normal city name
            if (!this.city.name || this.city.name.trim() === '') {
                this.showError(this.tr('please_enter_city_name', 'Please enter city name'));
                this.switchToDefaultLanguageTab();
                return false;
            }

            // Validate default language zone
            const defaultTranslation = this.translations[this.defaultLanguageId];

            if (!defaultTranslation.zone || defaultTranslation.zone.trim() === '') {
                this.showError(this.tr('please_enter_zone_name_in_default_language', 'Please enter zone name in default language'));
                this.switchToDefaultLanguageTab();
                return false;
            }

            // Validate Minimum Amount for Free Delivery - required
            if (this.city.min_amount_for_free_delivery === '' || this.city.min_amount_for_free_delivery === null || this.city.min_amount_for_free_delivery === undefined) {
                this.showError(__('minimum_amount_for_free_delivery') + ' ' + __('is_required'));
                this.switchToDefaultLanguageTab(true);
                return false;
            }

            // Validate Delivery Charge Methods - required
            if (!this.city.delivery_charge_method || this.city.delivery_charge_method.trim() === '') {
                this.showError(__('delivery_charge_methods') + ' ' + __('is_required'));
                this.switchToDefaultLanguageTab(true);
                return false;
            }

            // Validate delivery charge method specific fields
            if (this.city.delivery_charge_method === 'fixed_charge') {
                if (this.city.fixed_charge === '' || this.city.fixed_charge === null || this.city.fixed_charge === undefined) {
                    this.showError(__('fix_delivery_charges') + ' ' + __('is_required'));
                    this.switchToDefaultLanguageTab(true);
                    return false;
                }
            } else if (this.city.delivery_charge_method === 'courier_charges') {
                if (!(parseFloat(this.city.fixed_charge) > 0)) {
                    this.showError(this.tr('fixed_charge_required_for_courier_charges', 'Fixed charge is required (more than 0) when Courier charges is chosen.'));
                    this.switchToDefaultLanguageTab(true);
                    return false;
                }
            } else if (this.city.delivery_charge_method === 'per_km_charge') {
                if (this.city.per_km_charge === '' || this.city.per_km_charge === null || this.city.per_km_charge === undefined) {
                    this.showError(__('per_km_delivery_charges') + ' ' + __('is_required'));
                    this.switchToDefaultLanguageTab(true);
                    return false;
                }
            } else if (this.city.delivery_charge_method === 'range_wise_charges') {
                const ranges = this.city.range_wise_charges || [];
                const hasValidRange = ranges.some(r => (r.from_range !== '' && r.from_range != null) && (r.to_range !== '' && r.to_range != null) && (r.price !== '' && r.price != null));
                if (!hasValidRange) {
                    this.showError(__('range_wise_delivery_charges') + ' ' + __('is_required'));
                    this.switchToDefaultLanguageTab(true);
                    return false;
                }
            }

            return true;
        },


        addRow() {
            this.city.range_wise_charges.push({ from_range: "", to_range: "", price: "" })
        },
        remove(index) {
            this.city.range_wise_charges.splice(index, 1)
        },
        extractState(components, formattedAddress) {
            const comps = Array.isArray(components) ? components : [];
            const find = (type) => comps.find(c => (c.types || []).includes(type));
            const match = find('administrative_area_level_1') || find('administrative_area_level_2') || find('locality');
            if (match && (match.long_name || match.short_name)) {
                return match.long_name || match.short_name;
            }
            // Fallback: second-to-last part of the address, minus any ZIP/postal code
            const parts = (formattedAddress || '').split(',').map(p => p.trim()).filter(Boolean);
            const part = parts.length > 1 ? parts[parts.length - 2] : (parts[0] || '');
            return part.replace(/\s*\d[\d-]*\s*$/, '').trim();
        },
        setPlace(place) {
            this.currentPlace = place;
            this.addMarker()
        },
        addMarker() {
            if (this.currentPlace) {
                const marker = {
                    lat: this.currentPlace.geometry.location.lat(),
                    lng: this.currentPlace.geometry.location.lng(),
                };
                this.markers.push({ position: marker });
                this.center = marker;
                this.city.latitude = this.currentPlace.geometry.location.lat();
                this.city.longitude = this.currentPlace.geometry.location.lng();
                this.city.name = this.currentPlace.name;

                this.city.state = this.extractState(this.currentPlace.address_components, this.currentPlace.formatted_address) || this.city.state;

                this.city.formatted_address = this.currentPlace.formatted_address;
                this.infoWindow.position = { lat: this.city.latitude, lng: this.city.longitude }
                this.infoWindow.template = `<b>${escapeHtml(this.city.name)}</b><br>${escapeHtml(this.city.formatted_address)}`
                this.infoWindow.open = true;
                this.currentPlace = null;
            }
        },

        onOsmLocationSelected(payload) {
            this.city.latitude = payload.lat;
            this.city.longitude = payload.lng;
            this.city.name = payload.name || this.city.name;

            this.city.state = this.extractState(payload.address_components, payload.formatted_address) || this.city.state;

            this.city.formatted_address = payload.formatted_address;
        },
        onOsmCityQueryInput(text) {
            this.osmCityQuery = text;
            if (this.$refs.osmCityMap) {
                this.$refs.osmCityMap.setQueryAndSearch(text);
            }
        },
        selectOsmCitySuggestion(suggestion) {
            this.osmCityQuery = suggestion.placePrediction.text.text;
            this.osmCitySuggestions = [];
            if (this.$refs.osmCityMap) {
                this.$refs.osmCityMap.selectSuggestion(suggestion);
            }
        },
        onOsmBoundaryChanged(payload) {
            this.zoneEdits++;
            this.geolocation_type = payload.geolocation_type || 'polygon';
            this.radius = payload.radius;

            if (payload.geolocation_type === 'circle') {
                this.vertices = JSON.stringify(payload.vertices);
            } else {
                this.vertices = payload.vertices;
            }
        },

        loadCityWithTranslations() {

            return axios.get(this.$apiUrl + '/cities/edit/' + this.city.id)
                .then(response => {

                    const city = response.data.data;

                    if (!city) {
                        this.showError(this.tr('city_not_found', 'City not found'));
                        return;
                    }

                    // Load base fields
                    Object.keys(this.city).forEach(key => {

                        if (key === 'range_wise_charges') {
                            this.city[key] = city[key] ? JSON.parse(city[key]) : [];
                        }
                        else if (key !== 'zone') {
                            this.city[key] = city[key] || '';
                        }

                    });
                    let updatedTranslations = { ...this.translations };

                    if (city.translations && Array.isArray(city.translations)) {

                        city.translations.forEach(trans => {

                            updatedTranslations[trans.language_id] = {
                                zone: trans.zone || ''
                            };

                        });
                    }

                    // Fallback for default language
                    this.languages.forEach(language => {

                        if (language.is_default) {

                            if (!updatedTranslations[language.id]?.zone) {

                                updatedTranslations[language.id] = {
                                    zone: city.zone || ''
                                };

                            }

                        }

                    });

                    this.translations = updatedTranslations;

                    // Force re-render 
                    this.renderKey++;

                    this.setMap();

                })
                .catch(error => {
                    console.error("Error loading city:", error);
                    this.showError(this.tr('failed_to_load_city', 'Failed to load city'));
                });
        }
        ,

        validateDefaultLanguageForTranslation() {
            return this.validateDefaultLanguage();
        },
        overlayClickListener(overlay) {
            google.maps.event.addListener(overlay, "mouseup", function (event) {
                this.vertices = overlay.getPath().getArray();
            });
        },
        overlayRemoveListener(overlay, is_restore = false, drawed_map = "", not_remove = false, boundary_points = "") {
            let vm = this;
            if (is_restore == true) {
                document.getElementById("add-line").addEventListener("click", addLine);
            }
            document.getElementById("clear-line").addEventListener("click", clearLine);
            if (not_remove == false) {
                document.getElementById("remove-line").addEventListener("click", removeLine);
            }
            function clearLine() {
                overlay.setMap(null);
                vm.vertices = "";
                vm.zoneEdits++;
            }
            function removeLine() {
                overlay.setMap(null);
                vm.vertices = "";
                vm.zoneEdits++;
            }
            function addLine() {
                if (drawed_map != "") {
                    overlay.setMap(drawed_map);
                } else {
                    overlay.setMap(map);
                }
                vm.vertices = boundary_points;
                vm.zoneEdits++;
            }
        },
        waitForGoogleMaps() {
            const checkGoogleMaps = setInterval(() => {
                if (gmapApi() && gmapApi().maps) {
                    this.googleMapsLoaded = true;
                    clearInterval(checkGoogleMaps);
                    this.setMap();
                }
            }, 100); // Check every 100ms
        },
        setMap() {

            if (!this.city.latitude || !this.city.longitude) {
                return; 
            }

            const lat = parseFloat(this.city.latitude);
            const lng = parseFloat(this.city.longitude);

            if (isNaN(lat) || isNaN(lng)) {
                console.error("Invalid coordinates", this.city.latitude, this.city.longitude);
                return;
            }

            const marker = { lat, lng };

            this.markers = []; // clear old markers
            this.markers.push({ position: marker });

            this.center = marker;

            this.infoWindow.position = marker;
            this.infoWindow.template = `<b>${escapeHtml(this.city.name)}</b><br>${escapeHtml(this.city.formatted_address)}`;
            this.infoWindow.open = true;

            if (this.mapProvider === 'osm') {
                if (!this.city.boundary_points || !this.city.id) {
                    return;
                }
                let osmBoundaryPoints = this.city.boundary_points;
                if (typeof osmBoundaryPoints === 'string') {
                    try {
                        osmBoundaryPoints = JSON.parse(osmBoundaryPoints);
                    } catch (e) {
                        return;
                    }
                }
                if (!osmBoundaryPoints || typeof osmBoundaryPoints !== 'object') {
                    return;
                }
                const osmPoints = Array.isArray(osmBoundaryPoints) ? osmBoundaryPoints : [osmBoundaryPoints];
                if (osmPoints.length === 0) return;

                this.geolocation_type = this.city.geolocation_type || 'polygon';
                this.radius = this.city.radius;
                this.vertices = this.city.geolocation_type === 'circle' ? this.city.boundary_points : osmPoints;

                this.$nextTick(() => {
                    if (this.$refs.osmCityMap) {
                        this.$refs.osmCityMap.restoreBoundary({
                            geolocation_type: this.city.geolocation_type || 'polygon',
                            vertices: osmPoints,
                            radius: this.city.radius,
                        });
                    }
                });
                return;
            }

            if (!this.map || !this.city.boundary_points || !this.city.id) {
                return;
            }
            let boundaryPoints = this.city.boundary_points;
            if (typeof boundaryPoints === 'string') {
                try {
                    boundaryPoints = JSON.parse(boundaryPoints);
                } catch (e) {
                    return;
                }
            }
            if (!boundaryPoints || typeof boundaryPoints !== 'object') {
                return;
            }
            const points = Array.isArray(boundaryPoints) ? boundaryPoints : [boundaryPoints];
            if (points.length === 0) return;

            this.geolocation_type = this.city.geolocation_type || 'polygon';
            this.radius = this.city.radius;

            if (this.city.geolocation_type === 'circle') {
                this.vertices = this.city.boundary_points;
                const cityCircle = new google.maps.Circle({
                    strokeColor: '#FF0000',
                    strokeOpacity: 0.8,
                    strokeWeight: 2,
                    fillColor: '#FF0000',
                    fillOpacity: 0.35,
                    map: this.map,
                    center: points[0],
                    radius: this.city.radius ? Math.sqrt(parseFloat(this.city.radius)) * 100 : 1000,
                });
                this.overlayRemoveListener(cityCircle, true, this.map, true, this.city.boundary_points);
            } else {
                this.vertices = points;
                const polygon = new google.maps.Polygon({
                    paths: points,
                    strokeColor: '#FF0000',
                    strokeOpacity: 0.8,
                    strokeWeight: 2,
                    fillColor: '#FF0000',
                    fillOpacity: 0.35,
                    editable: true,
                    geodesic: true,
                });
                polygon.setMap(this.map);
                this.overlayRemoveListener(polygon, true, this.map, true, points);
            }
        },

        switchToDefaultLanguageTab(skipError = false) {
            const defaultLangIndex = this.languages.findIndex(language => language.id === this.defaultLanguageId);
            if (defaultLangIndex !== -1) {
                if (!skipError) {
                    this.showError(__('please_fill_default_language_required_fields'));
                }
                this.activeLanguageTab = defaultLangIndex;
            }
        },

        async saveRecord() {

            if (!this.validateDefaultLanguage()) return false;

            if (!this.vertices) {
                this.showError(this.tr('draw_deliverable_area_on_map', 'Draw Deliverable area on Map'));
                return false;
            }

            this.isLoading = true;

            let cityId = this.city.id;

            const languagesToSave = [];

            const defaultLang = this.languages.find(l => l.is_default);
            if (defaultLang) {
                languagesToSave.push(defaultLang);
            }

            this.languages.forEach(language => {
                if (language.is_default) return;

                const trans = this.translations[language.id];
                if (trans.zone && trans.zone.trim() !== '') {
                    languagesToSave.push(language);
                }
            });

            try {

                for (let language of languagesToSave) {

                    let formData = new FormData();

                    // Always send ID only if valid
                    if (cityId && cityId !== "") {
                        formData.append("id", cityId);
                    }

                    // ALWAYS send base fields for default language
                    if (language.is_default) {

                        for (let key in this.city) {

                            if (key === 'range_wise_charges') {
                                formData.append(key, JSON.stringify(this.city[key]));
                            } else {
                                formData.append(key, this.city[key] ?? '');
                            }

                        }

                        formData.append("geolocation_type", this.geolocation_type);
                        formData.append("radius", this.radius);

                        if (this.geolocation_type === 'circle') {
                            formData.append("boundary_points", this.vertices);
                        } else {
                            formData.append("boundary_points", JSON.stringify(this.vertices));
                        }
                    }

                    // Always send translation fields
                    formData.append("language_id", language.id);
                    formData.append("zone", this.translations[language.id].zone || '');

                    const response = await axios.post(this.$apiUrl + '/cities/save', formData);

                    if (!cityId && response.data.data?.id) {
                        cityId = response.data.data.id;
                    }
                }

                this.showMessage("success", __('city_saved_successfully'));
                this.captureFormBaseline(); // saved: leaving no longer asks

                if (!this.saveFromGuard) {
                    setTimeout(() => {
                        this.$router.push({ path: '/cities' });
                    }, 1500);
                }
                return true;

            } catch (error) {

                if (error.response?.data?.message) {
                    this.showError(error.response.data.message);
                } else {
                    this.showError(this.tr('something_went_wrong', 'Something went wrong!'));
                }
                return false;

            } finally {
                this.isLoading = false;
            }
        }

    }
};
</script>

<style scoped>
/* ---------- City editor: numbered steps + map ---------- */
.ce-subtitle { margin: 2px 0 0; color: var(--ui-text-muted); font-size: 13.5px; }
.ce-form { background: var(--ui-surface); border: 1px solid var(--ui-border); border-radius: var(--ui-radius-lg, 12px); box-shadow: var(--ui-shadow); }
.ce-form :deep(.ce-lang-tabs) { padding: 10px 20px 0; border-bottom: 1px solid var(--ui-border); }
.ce-translate { display: flex; flex-wrap: wrap; gap: 8px; padding: 14px 20px 0; }
.ce-step { padding: 20px; border-bottom: 1px solid var(--ui-border); }
.ce-step:last-child { border-bottom: 0; }
.ce-step__head { display: flex; gap: 12px; align-items: flex-start; margin-bottom: 14px; }
.ce-step__num {
    flex: none; width: 30px; height: 30px; border-radius: 50%; display: grid; place-items: center; font-weight: 700; font-size: 13px;
    background: var(--ui-surface-muted); color: var(--ui-heading); border: 1px solid var(--ui-border);
}
.ce-step__num.done { background: var(--theme-success-500); border-color: var(--theme-success-500); color: #fff; }
.ce-step__title { margin: 2px 0 2px; font-size: 15.5px; font-weight: 700; color: var(--ui-heading); }
.ce-step__desc { margin: 0; font-size: 13px; color: var(--ui-text-muted); }
.ce-hint { display: block; margin-top: 6px; font-size: 12.5px; color: var(--ui-text-muted); }
.ce-hint i { margin-right: 4px; }
.ce-mono { font-family: ui-monospace, Menlo, monospace; font-size: 13px; }

.ce-search { position: relative; margin-bottom: 14px; }
.ce-search__icon { position: absolute; left: 14px; top: 50%; transform: translateY(-50%); color: var(--ui-text-muted); z-index: 2; pointer-events: none; }
.ce-search :deep(input),
#main .ce-search :deep(input.form-control),
#main .ce-search :deep(input[type="search"]),
#main .ce-search :deep(input[type="text"]) { padding-left: 40px !important; height: 46px; font-size: 15px; }

.ce-found { padding: 14px; border-radius: var(--ui-radius, 8px); background: var(--ui-surface-muted); border: 1px solid var(--ui-border); }
.ce-found.empty { border-style: dashed; }
.ce-found__row { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 10px; }
.ce-field label { font-size: 12px; color: var(--ui-text-muted); margin-bottom: 4px; display: block; }
.ce-field .form-control[readonly] { background: var(--ui-surface) !important; cursor: default; }

.ce-methods { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 10px; margin-bottom: 16px; }
.ce-method {
    position: relative; display: flex; flex-direction: column; gap: 4px; padding: 12px; cursor: pointer; margin: 0;
    border: 1.5px solid var(--ui-border); border-radius: var(--ui-radius, 8px); background: var(--ui-surface);
    transition: border-color .15s, background .15s;
}
.ce-method:hover { border-color: var(--ui-border-strong); }
.ce-method > i { font-size: 17px; color: var(--ui-text-muted); margin-bottom: 4px; }
.ce-method__title { font-weight: 600; font-size: 13.5px; color: var(--ui-heading); line-height: 1.3; }
.ce-method__desc { font-size: 12px; color: var(--ui-text-muted); line-height: 1.35; }
.ce-method.active { border-color: var(--theme-primary-500, #f59e0b); background: var(--ui-primary-soft); }
.ce-method.active > i { color: var(--theme-primary-500, #f59e0b); }
.ce-method:focus-within { outline: 2px solid var(--theme-primary-500, #f59e0b); outline-offset: 2px; }

.ce-ranges { margin-top: 4px; }
.ce-ranges__head { display: flex; align-items: center; justify-content: space-between; gap: 8px; font-weight: 600; color: var(--ui-heading); }
.ce-range { display: grid; grid-template-columns: 26px 1fr 1fr 1.2fr 34px; gap: 8px; align-items: center; margin-bottom: 8px; }
.ce-range--labels span { font-size: 12px; color: var(--ui-text-muted); }
.ce-range__index { width: 24px; height: 24px; border-radius: 50%; display: grid; place-items: center; background: var(--ui-surface-muted); font-size: 12px; font-weight: 700; }
.ce-range__remove { width: 34px; height: 34px; }

.ce-savebar {
    position: sticky; bottom: 0; z-index: 4; display: flex; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap;
    padding: 14px 20px; border-top: 1px solid var(--ui-border); background: var(--ui-surface);
    border-radius: 0 0 var(--ui-radius-lg, 12px) var(--ui-radius-lg, 12px);
}
.ce-savebar__status { font-size: 13px; color: var(--ui-text-muted); display: inline-flex; gap: 8px; align-items: center; }

.ce-map-card { border: 1px solid var(--ui-border); border-radius: var(--ui-radius-lg, 12px); overflow: hidden; }
.ce-map-card__head { display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; padding: 18px 20px; border-bottom: 1px solid var(--ui-border); flex-wrap: wrap; }
.ce-map-card__body { padding: 16px 20px 20px; }
.ce-map-tools { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 12px; }
.ce-badge { display: inline-flex; align-items: center; gap: 6px; padding: 5px 12px; border-radius: 999px; font-size: 12.5px; font-weight: 600; white-space: nowrap; }
.ce-badge.todo { background: color-mix(in srgb, var(--theme-warn-500) 14%, transparent); color: var(--theme-warn-600); }
.ce-badge.ok { background: color-mix(in srgb, var(--theme-success-500) 14%, transparent); color: var(--theme-success-600); }
/* Dark theme: lighter text on the tinted pill (the dark reset would otherwise force plain light text on the span) */
:global(body.theme-dark) .ce-badge.todo { color: var(--theme-warn-400) !important; }
:global(body.theme-dark) .ce-badge.ok { color: var(--theme-success-400) !important; }

@media (max-width: 575.98px) {
    .ce-methods { grid-template-columns: 1fr; }
    .ce-found__row { grid-template-columns: 1fr; }
    .ce-range { grid-template-columns: 22px 1fr 1fr; }
    .ce-range .input-group { grid-column: 2 / 4; }
}

.osm-suggestions {
    position: absolute;
    top: 100%;
    left: 0;
    right: 0;
    z-index: 1000;
    max-height: 220px;
    overflow-y: auto;
    background: var(--ui-surface);
    border: 1px solid var(--ui-border-strong);
    border-top: none;
    border-radius: 0 0 var(--ui-radius) var(--ui-radius);
    box-shadow: var(--ui-shadow-lg);
}

.osm-suggestion-item {
    cursor: pointer;
}

.city-map--google {
    position: relative;
    overflow: hidden;
}

.city-gmap {
    width: 100%;
    height: 700px;
    margin-top: 5px;
}

.osm-suggestions .list-group-item {
    font-size: 13px;
    color: var(--ui-text);
    background: var(--ui-surface);
    border-color: var(--ui-border);
}

.form-actions {
    margin-top: 8px;
    padding-top: 16px;
    border-top: 1px solid var(--ui-border);
}

.range-row {
    margin-bottom: 10px;
}

.range-row .col {
    min-width: 0;
}

.range-index,
.range-to {
    font-size: 13px;
    color: var(--ui-text-muted);
}

.range-btn {
    width: 32px;
    height: 32px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
}

.city-map {
    border: 1px solid var(--ui-border);
    border-radius: var(--ui-radius);
}

.city-address {
    display: flex;
    align-items: flex-start;
    gap: 8px;
    padding: 10px 12px;
    font-size: 13px;
    font-weight: 600;
    color: var(--ui-heading);
    background: var(--ui-surface-muted);
    border-radius: var(--ui-radius);
}

.city-address i {
    color: var(--theme-primary-600);
    margin-top: 2px;
}

@media (max-width: 767.98px) {
    /* shorter map on phones */
    .city-gmap,
    #map :deep(.vue-map-container) {
        height: 420px;
    }
}
</style>
