<template>
    <div>
        <page-header :title="__('send_notification')" />

        <section class="section">
            <div class="figma-main-section-card">
                <div class="card-body p-0">
                    <!-- Modern Filter Action Bar -->
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 figma-action-bar-row">
                        <div class="flex-grow-1">
                            <search-box v-model="filter" :placeholder="__('search', 'Search...')" @input="onFilterChange" />
                        </div>
                        <div class="d-flex gap-2">
                            <button class="btn btn-figma-columns d-flex align-items-center gap-2"
                                @click="getNotifications()" v-b-tooltip.hover :title="__('refresh')">
                                <i class="fa fa-refresh"></i>
                                <span>{{ __('refresh') }}</span>
                            </button>
                            <button class="btn btn-figma-filter d-flex align-items-center gap-2"
                                @click="create_new = true" v-if="$can('send_notification')">
                                <i class="fa fa-plus"></i>
                                <span>{{ __('send_notification') }}</span>
                            </button>
                        </div>
                    </div>

                    <data-table :items="notifications" :fields="fields"
                        :filter="filter" server-search :filter-included-fields="filterOn" v-model:sort-by="sortBy"
                        v-model:sort-desc="sortDesc" :sort-direction="sortDirection"
                        :busy="isLoading" :total-rows="totalRows" v-model:current-page="currentPage"
                        v-model:per-page="perPage" :page-options="pageOptions">

                            <template #cell(message)="row">
                                <span class="notif-message" :title="row.item.message">{{ row.item.message }}</span>
                            </template>

                            <template #cell(type)="row">
                                <span class="text-capitalize">{{ row.item.type === 'user' ? __('customer') : __(row.item.type, row.item.type) }}</span>
                            </template>

                            <!-- Target: the customer / seller / delivery boy / category / product name from the lists this page
                                 already loads; the raw id is kept as a hint (and shown alone when the row is not in the list). -->
                            <template #cell(type_id)="row">
                                <template v-if="row.item.type_id && row.item.type_id != 0">
                                    <span v-if="targetName(row.item)" :title="'#' + row.item.type_id">{{ targetName(row.item) }}</span>
                                    <span v-else>#{{ row.item.type_id }}</span>
                                </template>
                                <span v-else class="text-muted">&mdash;</span>
                            </template>

                            <template #cell(type_link)="row">
                                <span v-if="row.item.type_link" class="notif-message" :title="row.item.type_link">{{ row.item.type_link }}</span>
                                <span v-else class="text-muted">&mdash;</span>
                            </template>

                            <template #cell(image)="row">
                                <img :src="row.item.image ? ($storageUrl + row.item.image) : $placeholderImage" class="notif-thumb" :alt="row.item.image ? row.item.title : ''" />
                            </template>

                            <template #cell(date_sent)="row">
                                <span v-if="row.item.date_sent" class="text-nowrap">{{ row.item.date_sent }}</span>
                                <span v-else class="text-muted">&mdash;</span>
                            </template>

                            <template #cell(actions)="row">
                                <row-actions :can-delete="$can('notification_delete')" @delete="deleteNotification(row.item.id)">
                                    <button v-if="$can('send_notification')" type="button" class="figma-action-btn" v-b-tooltip.hover
                                        :title="__('send_again', 'Send again')" :aria-label="__('send_again', 'Send again')" @click="sendAgain(row.item)">
                                        <i class="bi bi-arrow-repeat" aria-hidden="true"></i>
                                    </button>
                                </row-actions>
                            </template>
                    </data-table>
                </div>
            </div>
        </section>

        <!-- Add / Edit -->
        <app-edit-record v-if="create_new || edit_record" :record="edit_record" :users="users" :sellers="sellers"
            :delivery_boys="delivery_boys" :categories="categories" :products="products"
            @modalClose="hideModal()"></app-edit-record>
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
                { key: 'type_id', label: __('target', 'Target') },
                { key: 'type_link', label: __('link') },
                { key: 'image', label: __('image') },
                { key: 'date_sent', label: __('date_sent', 'Sent on'), sortable: true },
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
            sellers: [],
            delivery_boys: [],
            categories: [],
            products: [],
            notifications: [],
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
        pageStart() {
            if (this.totalRows === 0) return 0;
            return (this.currentPage - 1) * this.perPage + 1;
        },
        pageEnd() {
            return Math.min(this.currentPage * this.perPage, this.totalRows);
        }
    },
    watch: {
        $route(to, from) {
            this.showCreateModal();
        },
        currentPage() {
            this.getNotifications();
        },
        perPage() {
            if (this.currentPage !== 1) {
                this.currentPage = 1;
            } else {
                this.getNotifications();
            }
        },
    },
    created: function () {
        this.showCreateModal();
        this.notificationSavedHandler = (message) => {
            this.showMessage("success", message);
            this.getNotifications();
            this.create_new = null;
        };
        this.$eventBus.$on('notificationSaved', this.notificationSavedHandler);
        // Sent with a warning (modal stays open): refresh the list behind it.
        this.notificationRefreshHandler = () => this.getNotifications();
        this.$eventBus.$on('notificationRefresh', this.notificationRefreshHandler);
        this.getNotifications();
    },
    beforeUnmount() {
        this.$eventBus.$off('notificationSaved', this.notificationSavedHandler);
        this.$eventBus.$off('notificationRefresh', this.notificationRefreshHandler);
    },
    methods: {
        // A new search starts again from page 1 (the page watcher reloads when not on page 1)
        onFilterChange() {
            if (this.currentPage !== 1) {
                this.currentPage = 1;
            } else {
                this.getNotifications();
            }
        },
        getNotifications() {
            this.isLoading = true
            axios.get(this.$apiUrl + '/notifications', { params: { limit: this.perPage, page: this.currentPage, search: this.filter || undefined } })
                .then((response) => {
                    this.isLoading = false
                    this.users = response.data.data.users;
                    this.sellers = response.data.data.sellers;
                    this.delivery_boys = response.data.data.delivery_boys;
                    this.categories = response.data.data.categories;
                    this.products = response.data.data.products;
                    this.notifications = response.data.data.notifications;
                    this.totalRows = response.data.total
                }).catch((error) => {
                    this.isLoading = false;
                    this.showError(error.response?.data?.message || error.message || __('something_went_wrong'));
                });
        },
        deleteNotification(id) {
            this.$swal.fire({
                title: __('are_you_sure'),
                text: __('notification_delete_warning', 'The notification and its uploaded image are deleted permanently, from this server, external storage and the Media library.'),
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
                    axios.post(this.$apiUrl + '/notifications/delete', postData)
                        .then((response) => {
                            this.isLoading = false
                            this.showMessage("success", response.data.message);
                            // reload the page (step back when the deleted row was the last one on it)
                            if (this.notifications.length <= 1 && this.currentPage > 1) {
                                this.currentPage--;
                            } else {
                                this.getNotifications();
                            }
                        }).catch((error) => {
                            this.isLoading = false;
                            this.showError(error.response?.data?.message || error.message || __('something_went_wrong'));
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
        // Name of the row's target from the loaded lists (customers, sellers, delivery boys, categories, products).
        targetName(item) {
            const list = { user: this.users, seller: this.sellers, delivery_boy: this.delivery_boys,
                category: this.categories, product: this.products, store: this.sellers }[item.type];
            if (!Array.isArray(list)) return '';
            const found = list.find(x => x && String(x.id) === String(item.type_id));
            if (!found) return '';
            let name = (item.type === 'store' && found.store_name) || found.name;
            if (name && typeof name === 'object') name = name[window.appLocale] || name.en || Object.values(name)[0];
            return name || '';
        },
        // Opens the send form filled from a sent notification (a NEW send: no id, so it is not an edit; the image is
        // not carried over and can be attached again).
        sendAgain(item) {
            const multi = ['user', 'seller', 'delivery_boy'].includes(item.type);
            const target = item.type_id && item.type_id != 0 ? Number(item.type_id) : 0;
            this.edit_record = {
                id: null,
                type: item.type,
                // Edit.vue reads both the recipients list and the single category / product id from type_id.
                type_id: multi ? (target ? [target] : []) : target,
                type_link: item.type_link || '',
                title: item.title || '',
                message: item.message || '',
                image: '',
            };
            this.create_new = false;
        },
        hideModal() {
            this.create_new = false
            this.edit_record = false
            this.$router.push({ path: '/notifications' });
        },
    }
};
</script>

<style scoped>
.notif-message {
    display: inline-block;
    max-width: 260px;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    vertical-align: middle;
}
.notif-thumb {
    width: 40px;
    height: 40px;
    object-fit: cover;
    border-radius: var(--ui-radius);
    border: 1px solid var(--ui-border);
}

/* Phones: stacked card rows, let long text use the row width and wrap instead of overflowing */
@media (max-width: 767.98px) {
    .notif-message {
        max-width: 100%;
        white-space: normal;
        overflow-wrap: anywhere;
        text-align: end;
    }
}
</style>
