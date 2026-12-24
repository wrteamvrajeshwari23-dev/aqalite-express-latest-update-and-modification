<template>
    <div>
        <page-header :title="__('send_email')" />
        <section class="section">
            <div class="figma-main-section-card">
                <div class="card-body p-0">
                    <!-- Modern Filter Action Bar -->
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 figma-action-bar-row">
                        <div class="flex-grow-1">
                            <search-box v-model="filter" :placeholder="__('search', 'Search...')" @input="onFilterChange" />
                        </div>
                        <div class="d-flex gap-2">
                            <button class="btn btn-figma-columns d-flex align-items-center gap-2" @click="getEmails()"
                                v-b-tooltip.hover :title="__('refresh')">
                                <i class="fa fa-refresh"></i>
                                <span>{{ __('refresh') }}</span>
                            </button>
                            <button class="btn btn-figma-filter d-flex align-items-center gap-2"
                                @click="create_new = true" v-if="$can('send_email')">
                                <i class="fa fa-plus"></i>
                                <span>{{ __('send_email') }}</span>
                            </button>
                        </div>
                    </div>
                        <data-table :items="emails" :fields="fields"
                            :filter="filter" server-search v-model:sort-by="sortBy"
                            v-model:sort-desc="sortDesc" :sort-direction="sortDirection"
                            :busy="isLoading" :total-rows="totalRows" v-model:current-page="currentPage"
                            v-model:per-page="perPage" :page-options="pageOptions">
                            <template #cell(image)="row">
                                <img :src="row.item.image ? ($storageUrl + row.item.image) : $placeholderImage" height="40" />
                            </template>

                            <template #empty>
                                <empty-state v-if="loadError" icon="exclamation-triangle" compact :title="__('could_not_load', 'Could not load the list')"
                                    :action-label="__('retry', 'Retry')" action-icon="arrow-clockwise" @action="getEmails()" />
                                <empty-state v-else-if="filter" icon="search" compact :title="__('no_matches', 'No matches')"
                                    :text="__('no_matches_text', 'Nothing matches your search or filters.')" />
                                <empty-state v-else icon="envelope" compact :title="__('no_data_found', 'No data found')" />
                            </template>

                            <template #cell(actions)="row">
                                <row-actions :can-delete="$can('delete_send_email')"
                                    @delete="deleteEmail(row.index, row.item.id)" />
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
                        </data-table>

                </div>
            </div>
        </section>

        <!-- Add / Edit -->
        <app-edit-record v-if="create_new || edit_record" :record="edit_record" :users="users"
            :email_templates="email_templates" @modalClose="hideModal()"></app-edit-record>
    </div>
</template>

<script>
import EditRecord from './Edit';
export default {
    components: {
        'app-edit-record': EditRecord,
    },
    data: function () {
        return {
            fields: [
                { key: 'id', label: __('id'), sortable: true, sortDirection: 'desc' },
                { key: 'title', label: __('title'), sortable: true },
                { key: 'message', label: __('message'), sortable: true },
                { key: 'type', label: __('type') },
                { key: 'type_id', label: __('type_id') },
                { key: 'image', label: __('image') },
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

            users: [],
            emails: [],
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
        this.totalRows = this.emails.length
    },
    watch: {
        $route(to, from) {
            this.showCreateModal();
        },
        currentPage() {
            this.getEmails();
        },
        perPage() {
            if (this.currentPage !== 1) {
                this.currentPage = 1;
            } else {
                this.getEmails();
            }
        },
    },
    created: function () {
        if (!this.$can('manage_emails')) {
            this.showError(__('you_do_not_have_permission_to_view_this_page', 'You do not have permission to view this page.'));
            this.$router.back();
        }
        this.showCreateModal();
        this.$eventBus.$on('emailSaved', (message) => {
            this.showMessage("success", message);
            this.getEmails();
            this.create_new = null;
        });
        this.getEmails();
    },
    methods: {
        // Filters start again from page 1 (the page watcher reloads when not on page 1)
        onFilterChange() {
            if (this.currentPage !== 1) {
                this.currentPage = 1;
            } else {
                this.getEmails();
            }
        },
        getEmails() {
            this.isLoading = true;
            this.loadError = false;
            axios.get(this.$apiUrl + '/emails', {
                // search runs on the server (all pages)
                params: { limit: this.perPage, page: this.currentPage, search: this.filter || undefined }
            })
                .then((response) => {
                    this.isLoading = false
                    this.users = response.data.data.users;
                    this.email_templates = response.data.data.email_templates;
                    this.emails = response.data.data.emails;
                    this.totalRows = response.data.total
                })
                .catch((error) => {
                    this.isLoading = false;
                    this.emails = [];
                    this.totalRows = 0;
                    this.loadError = true;
                    this.showError((error && error.response && error.response.data && error.response.data.message)
                        || this.__('could_not_load', 'Could not load the list'));
                });
        },
        deleteEmail(index, id) {
            this.$swal.fire({
                title: __('are_you_sure'),
                text: __('email_delete_warning', 'The email record, its attachment and images uploaded into its message are deleted permanently, from this server, external storage and the Media library. Files other content still uses are kept.'),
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
                    axios.post(this.$apiUrl + '/emails/delete', postData)
                        .then((response) => {
                            this.isLoading = false
                            this.emails.splice(index, 1)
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
            this.$router.push({ path: '/emails' });
        },
    }
};
</script>
