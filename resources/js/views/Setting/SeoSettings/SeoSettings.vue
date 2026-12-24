<template>
    <div>
        <div class="page-heading">
            <page-header :title="__('seo_settings')" :crumbs="[{ label: __('settings'), to: '/system_settings' }]" />

            <div class="row">
                <div class="col-12 col-md-12 order-md-1 order-last">
                    <div class="figma-main-section-card">
                        <div class="card-body p-0">
                            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 figma-action-bar-row">
                                <div class="flex-grow-1">
                                    <search-box v-model="filter" @input="onFilterChange" />
                                </div>
                                <div class="d-flex gap-2 align-items-center flex-wrap">
                                    <button class="btn btn-figma-filter d-flex align-items-center gap-2" @click="create_new=true" v-if="$can('seo_settings_create')">
                                        <i class="fa fa-plus"></i>
                                        <span>{{ __('add_seo_page') }}</span>
                                    </button>
                                    <button class="btn btn-figma-filter d-flex align-items-center gap-2" @click="getSeoSettings()" v-b-tooltip.hover :title="__('refresh')">
                                        <i class="fa fa-refresh"></i>
                                        <span>{{ __('refresh') }}</span>
                                    </button>
                                </div>
                            </div>

                            <data-table
                                :items="translatedSeoSettings"
                                :fields="fields"
                                :filter="filter"
                                server-search
                                v-model:sort-by="sortBy"
                                v-model:sort-desc="sortDesc"
                                :sort-direction="sortDirection"
                                :busy="isLoading"
                                :total-rows="totalRows"
                                v-model:current-page="currentPage"
                                v-model:per-page="perPage"
                                :page-options="pageOptions"
                            >
                                <template #empty>
                                    <empty-state v-if="loadError" icon="exclamation-triangle" compact :title="__('could_not_load', 'Could not load the list')"
                                        :action-label="__('retry', 'Retry')" action-icon="arrow-clockwise" @action="getSeoSettings()" />
                                    <empty-state v-else-if="filter" icon="search" compact :title="__('no_matches', 'No matches')"
                                        :text="__('no_matches_text', 'Nothing matches your search or filters.')" />
                                    <empty-state v-else icon="globe" compact :title="__('no_data_found', 'No data found')" />
                                </template>
                                <template #cell(schema_markup)="row">
                                    <div v-if="shouldTruncate(row.item.schema_markup)">
                                        <span v-if="!expandedSchema[row.item.id]">
                                            {{ getTruncatedText(row.item.schema_markup) }}
                                            <a href="#" @click.prevent="toggleSchemaExpansion(row.item.id)" class="text-primary small">{{ __('view_more', 'View More') }}</a>
                                        </span>
                                        <span v-else>
                                            {{ row.item.schema_markup }}
                                            <a href="#" @click.prevent="toggleSchemaExpansion(row.item.id)" class="text-primary small">{{ __('view_less', 'View Less') }}</a>
                                        </span>
                                    </div>
                                    <span v-else>{{ row.item.schema_markup }}</span>
                                </template>

                                <template #cell(meta_description)="row">
                                    <div v-if="shouldTruncate(row.item.meta_description)">
                                        <span v-if="!expandedMeta[row.item.id]">
                                            {{ getTruncatedText(row.item.meta_description) }}
                                            <a href="#" @click.prevent="toggleMetaExpansion(row.item.id)" class="text-primary small">{{ __('view_more', 'View More') }}</a>
                                        </span>
                                        <span v-else>
                                            {{ row.item.meta_description }}
                                            <a href="#" @click.prevent="toggleMetaExpansion(row.item.id)" class="text-primary small">{{ __('view_less', 'View Less') }}</a>
                                        </span>
                                    </div>
                                    <span v-else>{{ row.item.meta_description }}</span>
                                </template>

                                <template #cell(page_type)="row">{{ __(row.item.page_type) }}</template>

                                <template #cell(og_image)="row">
                                    <img v-if="row.item.og_image_url" :src="row.item.og_image_url" height="50" alt="" />
                                    <span v-else class="text-muted">—</span>
                                </template>
                               
                                <template #cell(actions)="row">
                                    <row-actions center :can-edit="$can('seo_settings_update')" :can-delete="$can('seo_settings_delete')"
                                        @edit="edit_record = row.item" @delete="deleteSeoSettings(row.index,row.item.id)" />
                                </template>
                            </data-table>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Add / Edit -->
        <app-edit-record
            v-if="create_new || edit_record"
            :record="edit_record"
            @modalClose="hideModal()"
        ></app-edit-record>
    </div>

</template>
<script>

import EditRecord from './Edit.vue';
export default {
    components: {
        'app-edit-record' : EditRecord,
    },
    data: function() {
        return {
            fields: [
                { key: 'id', label: __('id'), class: 'text-left', sortable: true, sortDirection: 'asc' },
                { key: 'page_type', label: __('page_type'), class: 'text-left', sortable: true, sortDirection: 'desc' },
                { key: 'meta_title', label: __('meta_title'), class: 'text-left', sortable: true },
                { key: 'meta_keyword', label: __('meta_keywords'), class: 'text-left', sortable: true },
                { key: 'schema_markup', label: __('schema_markup'),  class: 'text-left' },
                { key: 'meta_description', label: __('meta_description'),  class: 'text-left' },
                 { key: 'og_image', label: __('og_image'),  class: 'text-center' },
                { key: 'actions', label: __('actions'), class: 'text-center'}
            ],
            totalRows: 1,
            currentPage: 1,
            perPage: this.$perPage,
            pageOptions: this.$pageOptions,
            sortBy: 'id',
            sortDesc: true,
            sortDirection: 'asc',
            filter: null,
            filterOn: [],
            page: 1,

            seo_settings: [],
            isLoading: false,
            loadError: false,
            sectionStyle : 'style_1',
          
            create_new : null,
            edit_record : null,
            settingModalShow:false,
            
            // View more functionality data
            expandedSchema: {},
            expandedMeta: {},
            maxLength: 100,     
    activeLanguages: [],
    currentLanguageId: null,
        }
    },
    computed: {
      
    translatedSeoSettings() {
        if (!this.currentLanguageId) return this.seo_settings;

        return this.seo_settings.map(item => {
            const translated = { ...item };

            if (item.translations && Array.isArray(item.translations)) {
                const t = item.translations.find(
                    tr => tr.language_id === this.currentLanguageId
                );

                if (t) {
                    translated.meta_title =
                        t.meta_title?.trim() !== '' ? t.meta_title : item.meta_title;

                    translated.meta_keyword =
                        t.meta_keyword?.trim() !== '' ? t.meta_keyword : item.meta_keyword;

                    translated.schema_markup =
                        t.schema_markup?.trim() !== '' ? t.schema_markup : item.schema_markup;

                    translated.meta_description =
                        t.meta_description?.trim() !== '' ? t.meta_description : item.meta_description;
                }
            }

            return translated;
        });
    },

        pageStart() {
            if (this.totalRows === 0) return 0;
            return (this.currentPage - 1) * this.perPage + 1;
        },
        pageEnd() {
            return Math.min(this.currentPage * this.perPage, this.totalRows);
        },
        sortOptions() {
            // Create an options list from our fields
            return this.fields
                .filter(f => f.sortable)
                .map(f => {
                    return { text: f.label, value: f.key }
                })
        },
    },
    mounted() {
       
    },
    watch: {
        $route(to, from) {
            this.showCreateModal();
        },
        currentPage(newPage) {
            this.getSeoSettings();
        },
        perPage(newPerPage) {
            this.getSeoSettings();
        }
    },
    created: function() {
        this.$eventBus.$on('SeoSettingSaved', (message) => {
        this.showMessage('success', message);
        this.getSeoSettings();
        this.create_new = null;
    });

    this.fetchActiveLanguages().then(() => {
        this.getSeoSettings();
    });
},
    methods: {
        fetchActiveLanguages() {
    return axios.get(this.$apiUrl + '/active_languages')
        .then(response => {
            if (response.data.data && Array.isArray(response.data.data)) {
                this.activeLanguages = response.data.data;

                const appLocale = window.appLocale || 'en';

                let currentLang = this.activeLanguages.find(
                    l => l.code === appLocale
                );

                if (!currentLang) {
                    currentLang = this.activeLanguages.find(
                        l => l.is_default === 1
                    );
                }

                this.currentLanguageId = currentLang ? currentLang.id : null;
            }
        });
},


        // Search starts again from page 1 (the page watcher reloads when not on page 1); it runs on the server
        onFilterChange() {
            if (this.currentPage !== 1) {
                this.currentPage = 1;
            } else {
                this.getSeoSettings();
            }
        },
        getSeoSettings(){
            this.isLoading = true;
            this.loadError = false;
            const params = {
                offset: this.currentPage,
                limit: this.perPage,
                filter: this.filter || undefined
            };
            axios.get(this.$apiUrl + '/seo_settings', { params }) 
                .then((response) => {
                    this.isLoading = false
                    let data = response.data;
                    this.seo_settings = data.data;
                    this.totalRows = data.total
                })
                .catch((error) => {
                    this.isLoading = false;
                    this.seo_settings = [];
                    this.totalRows = 0;
                    this.loadError = true;
                    this.showError((error && error.response && error.response.data && error.response.data.message)
                        || this.__('could_not_load', 'Could not load the list'));
                });
        },
        

        deleteSeoSettings(index, id){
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
                        id : id
                    }
                    axios.post(this.$apiUrl + '/seo_settings/delete',postData)
                        .then((response) => {
                            this.isLoading = false
                            let data = response.data;
                            this.seo_settings.splice(index, 1)
                            this.showMessage('success', data.message);
                        });
                }
            });
        },
        showCreateModal(){
            let create = this.$route.params.create;
            if(create){
                this.create_new = true;
            }
        },
        hideModal() {
            this.create_new = false
            this.edit_record = false
             this.getSeoSettings();
        },
        
        // View more functionality methods
        toggleSchemaExpansion(id) {
            this.expandedSchema[id] = !this.expandedSchema[id];
        },
        
        toggleMetaExpansion(id) {
            this.expandedMeta[id] = !this.expandedMeta[id];
        },
        
        shouldTruncate(text) {
            return text && text.length > this.maxLength;
        },
        
        getTruncatedText(text) {
            if (!text) return '';
            return text.length > this.maxLength ? text.substring(0, this.maxLength) + '...' : text;
        },
    }
};
</script>
