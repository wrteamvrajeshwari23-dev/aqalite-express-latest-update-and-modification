<template>
    <div>
        <div>
            <page-header :title="__('social_media')" :crumbs="[{ label: __('settings'), to: '/system_settings' }]" />
            <section class="section">
                <div class="figma-main-section-card">
                    <div class="card-body p-0">
                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 figma-action-bar-row">
                            <div class="flex-grow-1">
                                <search-box v-model="filter" @input="onFilterChange" />
                            </div>
                            <div class="d-flex gap-2 align-items-center flex-wrap">
                                <button class="btn btn-figma-filter d-flex align-items-center gap-2" @click="create_new=true" v-if="$can('manage_social_media_create')">
                                    <i class="fa fa-plus"></i>
                                    <span>{{ __('add') }}</span>
                                </button>
                                <button class="btn btn-figma-filter d-flex align-items-center gap-2" @click="getSocialMedia()" v-b-tooltip.hover :title="__('refresh')">
                                    <i class="fa fa-refresh"></i>
                                    <span>{{ __('refresh') }}</span>
                                </button>
                            </div>
                        </div>

                        <data-table
                                :items="socialMedia"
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
                                        :action-label="__('retry', 'Retry')" action-icon="arrow-clockwise" @action="getSocialMedia()" />
                                    <empty-state v-else-if="filter" icon="search" compact :title="__('no_matches', 'No matches')"
                                        :text="__('no_matches_text', 'Nothing matches your search or filters.')" />
                                    <empty-state v-else icon="share" compact :title="__('no_data_found', 'No data found')" />
                                </template>
                                <template #cell(icon)="row">
                                    <img v-if="row.item.icon && row.item.icon.startsWith('http')" :src="row.item.icon"
                                        class="social-icon-thumb" />
                                    <i v-else-if="row.item.icon" v-bind:class="row.item.icon"></i>
                                    <span v-else>—</span>
                                </template>

                                <template #cell(actions)="row">
                                    <row-actions center :can-edit="$can('manage_social_media_update')" :can-delete="$can('manage_social_media_delete')"
                                        @edit="edit_record = row.item" @delete="deleteSocialMedia(row.index,row.item.id)" />
                                </template>
                        </data-table>
                    </div>
                </div>
            </section>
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
import EditRecord from './Edit';
export default {
    components: {
        'app-edit-record' : EditRecord,
    },
    data: function() {
        return {
            fields: [
                { key: 'id', label:  __('id') , sortable: true, sortDirection: 'desc', class: 'text-left' },
                { key: 'icon', label:  __('icon') , sortable: false, class: 'text-left' },
                { key: 'name', label:  __('name') , sortable: true, class: 'text-left' },
                { key: 'link', label: __('link') , sortable: true, class: 'text-left' },
                { key: 'actions', label:  __('actions'), class: 'text-center' }
            ],
            totalRows: 1,
            currentPage: 1,
            perPage: this.$perPage,
            pageOptions: this.$pageOptions, 
            sortBy: '',
            sortDesc: false,
            sortDirection: 'asc',
            filter: null,
            filterOn: [],
            page: 1,
            per_page: 10,
            isLoading: false,
            loadError: false,

            sectionStyle : 'style_1',
            max_visible_units : 12,
            max_col_in_single_row : 3,
            create_new : null,
            edit_record : null,

            socialMedia: [],
        };
    },
    computed: {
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
        }
    },
    mounted() {
        // Set the initial number of items
        this.totalRows = this.socialMedia.length
    },
    created: function() {
        this.$eventBus.$on('socialMediaSaved', (message) => {
            this.showMessage("success", message);
            this.getSocialMedia();
            this.create_new = null;
        });
        this.getSocialMedia();
    },
    watch: {
        currentPage() {
            this.getSocialMedia();
        },
        perPage() {
            if (this.currentPage !== 1) {
                this.currentPage = 1;
            } else {
                this.getSocialMedia();
            }
        },
    },
    methods: {
        // Filters start again from page 1 (the page watcher reloads when not on page 1)
        onFilterChange() {
            if (this.currentPage !== 1) {
                this.currentPage = 1;
            } else {
                this.getSocialMedia();
            }
        },
        getSocialMedia(){
            this.isLoading = true;
            this.loadError = false;
            axios.get(this.$apiUrl + '/social_media', {
                params: { limit: this.perPage, page: this.currentPage, search: this.filter || undefined }
            })
                .then((response) => {
                    this.socialMedia = response.data.data;
                    this.totalRows = response.data.total
                    this.isLoading = false
                })
                .catch((error) => {
                    this.isLoading = false;
                    this.socialMedia = [];
                    this.totalRows = 0;
                    this.loadError = true;
                    this.showError((error && error.response && error.response.data && error.response.data.message)
                        || this.__('could_not_load', 'Could not load the list'));
                });
        },
        deleteSocialMedia(index, id){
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
                    axios.post(this.$apiUrl + '/social_media/delete',postData)
                        .then((response) => {
                            this.isLoading = false
                            this.socialMedia.splice(index, 1)
                            this.showSuccess(response.data.message)
                        });
                }
            });
        },
        hideModal() {
            this.create_new = false
            this.edit_record = false
        },
    }
};
</script>

<style scoped>
/* !important: the shared "#main .table tbody td img" rule (id selector) would otherwise win */
.social-icon-thumb {
    width: 24px !important;
    height: 24px !important;
    object-fit: contain !important;
}
</style>
