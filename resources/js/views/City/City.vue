<template>
    <div>
        <div class="page-heading">
            <page-header :title="__('manage_citys_center_points_latitude_longitude')" :current="__('manage_cities')" />

            <div class="row">
                <div class="col-12 col-md-12 order-md-1 order-last">
                    <div class="figma-main-section-card">
                        <div class="card-body p-0">
                            <div
                                class="d-flex justify-content-between align-items-center flex-wrap gap-2 figma-action-bar-row">
                                <div class="d-flex align-items-center gap-2 flex-grow-1 flex-wrap">
                                    <search-box v-model="filter" />
                                </div>
                                <div class="d-flex gap-2 align-items-center flex-wrap">
                                    <button class="btn btn-figma-columns d-flex align-items-center gap-2"
                                        @click="getRecords()" v-b-tooltip.hover :title="__('refresh')">
                                        <i class="fa fa-refresh"></i>
                                        <span>{{ __('refresh') }}</span>
                                    </button>
                                    <router-link to="/cities/create"
                                        class="btn btn-figma-filter d-flex align-items-center gap-2"
                                        v-if="$can('city_create')">
                                        <i class="fa fa-plus"></i>
                                        <span>{{ __('add_new_city') }}</span>
                                    </router-link>
                                </div>
                            </div>

                            <data-table id="my-table" ref="table" :items="translatedCities" :fields="fields"
                                :filter="filter" :filter-included-fields="filterOn" v-model:sort-by="sortBy"
                                v-model:sort-desc="sortDesc" :sort-direction="sortDirection"
                                @sort-changed="getRecords" :busy="isLoading"
                                :empty-text="__('there_are_no_cities_to_show', 'There are no cities to show')" :key="tableKey"
                                :total-rows="totalRows" v-model:current-page="currentPage" v-model:per-page="perPage"
                                :page-options="pageOptions" @update:current-page="getRecords">
                                    <template #cell(actions)="row">
                                        <row-actions :edit-to="{ name: 'EditCity', params: { id: row.item.id } }"
                                            :can-edit="$can('city_update')" :can-delete="$can('city_delete')"
                                            @delete="deleteRecord(row.index, row.item.id)" />
                                    </template>
                            </data-table>
                        </div>
                    </div>
                </div>
            </div>
        </div>

    </div>

</template>
<script>
import axios from "axios";
import moment from "moment";
import { computed } from 'vue';

export default {
    components: {
    },
    data: function () {
        return {
            isLoading: true, // until the first load finishes: skeleton instead of "no records"

            fields: [
                { key: 'id', label: __('id'), sortable: true, sortDirection: 'desc' },
                { key: 'name', label: __('name'), sortable: true, sortDirection: 'desc' },
                { key: 'zone', label: __('zone'), sortable: true, sortDirection: 'desc' },
                { key: 'state', label: __('state'), sortable: true, sortDirection: 'desc' },
                { key: 'latitude', label: __('latitude'), sortable: true, sortDirection: 'desc' },
                { key: 'longitude', label: __('longitude'), sortable: true, sortDirection: 'desc' },
                { key: 'geolocation_type', label: __('geolocation_type'), sortable: true, sortDirection: 'desc' },
                { key: 'actions', label: __('actions') }
            ],

            totalRows: 1,

            currentPage: 1,
            perPage: this.$perPage,
            pageOptions: this.$pageOptions,
            offset: 0,

            sortBy: 'id',
            sortDesc: true,
            sortDirection: 'desc',

            filter: null,
            filterOn: [],

            cities: [],
            tableKey: 0, // For forcing table re-render
            currentLanguageId: null,
            activeLanguages: [],
        }
    },
    mounted() {
    },
    created() {
        this.fetchActiveLanguages().then(() => {
            this.getRecords();
        });
    },
    computed: {
        pageEnd() {
            return Math.min(this.currentPage * this.perPage, this.totalRows);
        },
        translatedCities() {
            if (!this.currentLanguageId || !Array.isArray(this.cities)) return this.cities;

            return this.cities.map(city => {
                const c = { ...city };
                if (city.translations && Array.isArray(city.translations)) {
                    const translation = city.translations.find(t => t.language_id === this.currentLanguageId);
                    if (translation && translation.zone && translation.zone.trim() !== '') {
                        c.zone = translation.zone;
                    }
                }
                return c;
            });
        }
    },

    watch: {
        currentPage(newPage) {
            this.getRecords();
        },
        perPage(newPerPage) {
            this.getRecords();
        },
        filter(newFilter, oldFilter) {
            this.currentPage = 1;
            this.getRecords();
        }
    },
    methods: {
        fetchActiveLanguages() {
            return axios.get(this.$apiUrl + '/active_languages')
                .then(response => {
                    if (response.data.data && Array.isArray(response.data.data)) {
                        this.activeLanguages = response.data.data;

                        const appLocale = window.appLocale || 'en';
                        const currentLanguage = this.activeLanguages.find(
                            lang => lang.code === appLocale
                        );

                        if (currentLanguage) {
                            this.currentLanguageId = currentLanguage.id;
                        } else {
                            const defaultLanguage = this.activeLanguages.find(
                                lang => lang.is_default === 1
                            );
                            if (defaultLanguage) this.currentLanguageId = defaultLanguage.id;
                        }
                    }
                }).catch(err => console.error('Error loading languages:', err));
        },

        getRecords() {
            this.isLoading = true
            let vm = this;

            // Calculate proper offset for CityApiController
            const calculatedOffset = this.perPage * (this.currentPage - 1);

            const params = {
                offset: calculatedOffset,
                limit: this.perPage,
                search: this.filter,
                sort_by: this.sortBy,
                sort_dir: this.sortDirection
            };

            axios.get(this.$apiUrl + '/cities', { params })
                .then((response) => {
                    this.isLoading = false
                    let data = response.data;

                    // Handle the nested response structure from CityApiController
                    this.cities = data.data.cities || [];
                    this.totalRows = data.data.total || 0;

                    // Force table re-render
                    this.tableKey++;

                }).catch(error => {
                    vm.isLoading = false;

                    if (error?.request?.statusText) {
                        this.showError(error?.request?.statusText);
                    } else if (error.message) {
                        this.showError(error.message);
                    } else {
                        this.showError(__('something_went_wrong'));
                    }
                });
        },

        deleteRecord(index, id) {
            this.$swal.fire({
                title: __('are_you_sure'),
                text: __('you_want_be_able_to_revert_this'),
                confirmButtonText: __('yes_sure'),
                cancelButtonText: __('cancel'),
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: 'var(--theme-error-500)',
                            }).then(result => {
                if (result.value) {
                    this.isLoading = true
                    let postData = {
                        id: id
                    }
                    axios.post(this.$apiUrl + '/cities/delete', postData)
                        .then((response) => {
                            this.isLoading = false
                            let data = response.data;
                            this.cities.splice(index, 1)
                            this.showMessage('success', data.message);
                        });
                }
            });
        },
    }
};
</script>
