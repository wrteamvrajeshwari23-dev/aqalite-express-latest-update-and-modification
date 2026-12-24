<template>
    <div>
        <page-header :title="__('email_templates')" />
        <section class="section">
            <div class="figma-main-section-card">
                <div class="card-body p-0">
                    <!-- Modern Filter Action Bar -->
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 figma-action-bar-row">
                        <div class="flex-grow-1">
                            <search-box v-model="filter" :placeholder="__('search', 'Search...')" />
                        </div>
                        <div class="d-flex gap-2">
                            <button class="btn btn-figma-columns d-flex align-items-center gap-2"
                                @click="getEmailTemplates()" v-b-tooltip.hover :title="__('refresh')">
                                <i class="fa fa-refresh"></i>
                                <span>{{ __('refresh') }}</span>
                            </button>
                            <button class="btn btn-figma-filter d-flex align-items-center gap-2"
                                @click="create_new = true" v-if="$can('create_email_template')">
                                <i class="fa fa-plus"></i>
                                <span>{{ __('create_email_template', 'Create Email Template') }}</span>
                            </button>
                        </div>
                    </div>
                    <data-table :items="email_templates" :fields="fields" local-paging
                        v-model:current-page="currentPage" v-model:per-page="perPage" :total-rows="totalRows"
                        :page-options="pageOptions" :filter="filter" :filter-included-fields="filterOn"
                        v-model:sort-by="sortBy" v-model:sort-desc="sortDesc" :sort-direction="sortDirection"
                        :busy="isLoading">
                        <template #empty>
                            <empty-state v-if="loadError" icon="exclamation-triangle" compact :title="__('could_not_load', 'Could not load the list')"
                                :action-label="__('retry', 'Retry')" action-icon="arrow-clockwise" @action="getEmailTemplates()" />
                            <empty-state v-else icon="envelope" compact :title="__('no_data_found', 'No data found')" />
                        </template>
                        <template #cell(image)="row">
                            <img :src="row.item.image ? ($storageUrl + row.item.image) : $placeholderImage" height="40" />
                        </template>

                        <template #cell(message)="row">
                            <div>
                                <span :id="'bonus' + row.item.id" class="figma-action-btn" tabindex="0" :aria-label="__('message')">
                                    <i class="fa fa-eye"></i>
                                </span>
                                <b-popover :target="'bonus' + row.item.id" hover focus placement="left">
                                    <div v-html="row.item.message"></div>
                                </b-popover>
                            </div>
                        </template>

                        <template #cell(actions)="row">
                            <row-actions :can-edit="$can('update_email_template')" :can-delete="$can('delete_email_template')"
                                @edit="edit_record = row.item" @delete="deleteEmailTemplate(row.index, row.item.id)" />
                        </template>
                    </data-table>
                </div>
            </div>
        </section>

        <!-- Add / Edit -->
        <app-edit-record v-if="create_new || edit_record" :record="edit_record"
            @modalClose="hideModal()"></app-edit-record>
    </div>
</template>

<script>
import EditRecord from './EditEmailTemplate';
export default {
    components: {
        'app-edit-record': EditRecord,
    },
    data: function () {
        return {
            fields: [
                { key: 'id', label: __('id'), sortable: true, sortDirection: 'desc' },
                { key: 'type', label: __('type'), sortable: true },
                { key: 'message', label: __('message'), sortable: true },
                { key: 'updated_at', label: __('last_updated'), formatter: (v) => window.$dateTime(v) },
                { key: 'actions', label: __('actions') }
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
            isLoading: false,

            sectionStyle: 'style_1',
            max_visible_units: 12,
            max_col_in_single_row: 3,
            create_new: null,
            edit_record: null,
            email_templates: [],
            loadError: false,
        }
    },
    computed: {
        sortOptions() {
            // Create an options list from our fields
            return this.fields
                .filter(f => f.sortable)
                .map(f => {
                    return { text: f.label, value: f.key }
                })
        },
        pageEnd() {
            return Math.min(this.currentPage * this.perPage, this.totalRows);
        }
    },
    mounted() {
        // Set the initial number of items
        this.totalRows = this.email_templates.length
    },
    watch: {
        $route(to, from) {
            this.showCreateModal();
        }
    },
    created: function () {
        if (!this.$can('email_templates')) {
            this.showError(__('you_do_not_have_permission_to_view_this_page', 'You do not have permission to view this page.'));
            this.$router.back();
        }
        this.showCreateModal();
        this.$eventBus.$on('emailSaved', (message) => {
            this.showMessage("success", message);
            this.getEmailTemplates();
            this.create_new = null;
        });
        this.getEmailTemplates();
    },
    methods: {
        getEmailTemplates() {
            this.isLoading = true;
            this.loadError = false;
            axios.get(this.$apiUrl + '/email_templates')
                .then((response) => {
                    this.isLoading = false
                    this.email_templates = response.data.data.email_templates;
                    this.totalRows = this.email_templates.length
                })
                .catch((error) => {
                    this.isLoading = false;
                    this.email_templates = [];
                    this.totalRows = 0;
                    this.loadError = true;
                    this.showError((error && error.response && error.response.data && error.response.data.message)
                        || this.__('could_not_load', 'Could not load the list'));
                });
        },
        deleteEmailTemplate(index, id) {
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
                    axios.post(this.$apiUrl + '/email_templates/delete', postData)
                        .then((response) => {
                            this.isLoading = false
                            this.email_templates.splice(index, 1)
                            this.showMessage("success", response.data.message);
                        });
                }
            });
        },
        showCreateModal() {
            let create = this.$route.params.create;
            if (create) {
                this.create_new = true;
            }
        },
        hideModal() {
            this.create_new = false
            this.edit_record = false
            this.$router.push({ path: '/email_templates' });
        },
    }
};
</script>