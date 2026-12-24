<template>
    <div>
        <div class="page-heading">
            <page-header :title="__('notification')" :home-to="getDashboardPath()" spacing="mb-4" />

            <section class="section">
                <div class="figma-main-section-card">
                    <div class="card-body p-0">
                        <!-- Modern Filter Action Bar -->
                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 figma-action-bar-row">
                            <div class="flex-grow-1">
                                <search-box v-model="filter" :placeholder="__('search', 'Search...')" />
                            </div>
                            <div class="d-flex gap-2 ms-auto">
                                <button v-if="hasUnread" type="button" class="btn btn-figma-filter d-flex align-items-center gap-2"
                                    :disabled="markingAll" @click="confirmMarkAllAsRead()">
                                    <i class="bi bi-check2-all" aria-hidden="true"></i>
                                    <span>{{ __('mark_all_as_read', 'Mark all as read') }}</span>
                                </button>
                                <button type="button" class="btn btn-figma-filter d-flex align-items-center gap-2"
                                    @click="getNotifications()" v-b-tooltip.hover :title="__('refresh')">
                                    <i class="fa fa-refresh"></i>
                                    <span>{{ __('refresh', 'Refresh') }}</span>
                                </button>
                            </div>
                        </div>

                        <!-- Table -->
                        <data-table :items="notifications" :fields="fields" v-model:sort-by="sortBy" v-model:sort-desc="sortDesc"
                            :sort-direction="sortDirection" :busy="isLoading" hide-footer table-class="notif-table" :stacked="false"
                            :tbody-tr-class="(item) => ['figma-tr align-middle', item && item.read_at == null ? 'notif-unread' : '']">
                            <template #empty>
                                <empty-state v-if="loadError" icon="exclamation-triangle" compact :title="__('could_not_load', 'Could not load the list')"
                                    :action-label="__('retry', 'Retry')" action-icon="arrow-clockwise" @action="getNotifications()" />
                                <empty-state v-else-if="filter" icon="search" compact :title="__('no_records_matching_your_request')" />
                                <empty-state v-else icon="bell-slash" compact :title="__('no_notifications_yet', 'No notifications yet')"
                                    :text="__('no_notifications_text', 'New orders, requests and alerts will appear here.')" />
                            </template>
                            <template #cell(title)="row">
                                <div class="d-flex align-items-center gap-3 text-start">
                                    <span class="notif-icon flex-shrink-0">
                                        <i class="fa fa-bell"></i>
                                    </span>
                                    <div class="notif-main flex-grow-1">
                                        <router-link v-if="row.item.data && row.item.data.order_id" :to="getOrderViewPath(row.item.data.order_id)"
                                            :class="row.item.read_at == null ? 'notif-title--unread' : 'notif-title--read'"
                                            @click.prevent="markAsRead(row.item, $event)"
                                            class="notif-title">
                                            {{ row.item.data.text }}
                                        </router-link>
                                        <a v-else href="#" class="notif-title" :class="row.item.read_at == null ? 'notif-title--unread' : 'notif-title--read'"
                                            @click.prevent="markAsRead(row.item, $event)">{{ row.item.data && row.item.data.text }}</a>
                                        <!-- Phones: the date sits under the title (the date column is hidden) -->
                                        <span class="notif-date-sm">{{ $dateTime(row.item.created_at) }}</span>
                                    </div>
                                    <span v-if="row.item.read_at == null" class="notif-dot flex-shrink-0"
                                        :title="__('unread', 'Unread')"></span>
                                </div>
                            </template>

                            <template #cell(created_at)="row">
                                <span class="text-muted small text-nowrap">{{ $dateTime(row.item.created_at) }}</span>
                            </template>

                        </data-table>
                    </div>

                    <!-- Footer -->
                    <table-pager v-model:current-page="currentPage" v-model:per-page="perPage"
                        :total-rows="totalRows" :page-options="pageOptions" />
                </div>
            </section>
        </div>
    </div>
</template>

<script>
export default {
    components: {
        // InfiniteLoading,
    },
    data: function () {
        return {
            fields: [
                { key: 'title', label: __('title'), class: 'text-left' },
                { key: 'created_at', label: __('date'), class: 'notif-col-date' }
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
            searchTimer: null,
            page: 1,
            isLoading: false,
            loadError: false,
            markingAll: false,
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
        // The list holds one page; the button shows when any row on it is unread (the server marks every notification).
        hasUnread() {
            return (this.notifications || []).some(n => n && n.read_at == null);
        },
        pageEnd() {
            return Math.min(this.currentPage * this.perPage, this.totalRows);
        },
    },
    mounted() {
        this.totalRows = this.notifications.length
    },
    created: function () {
        this.getNotifications();
    },
    watch: {
        currentPage() {
            this.getNotifications();
        },
        perPage() {
            this.getNotifications();
        },
        // Search is done by the server (all pages), so wait for a pause in typing, go back to
        // page 1 and reload.
        filter() {
            clearTimeout(this.searchTimer);
            this.searchTimer = setTimeout(() => {
                if (this.currentPage !== 1) {
                    this.currentPage = 1; // its watcher reloads
                } else {
                    this.getNotifications();
                }
            }, 350);
        },
    },
    methods: {
        getNotifications() {
            this.isLoading = true
            this.loadError = false
            let param = {
                page: this.currentPage,
                per_page: this.perPage,
                search: this.filter || ''
            }
            axios.get(this.$apiUrl + '/panel_notification', {
                params: param
            }).then((response) => {
                this.isLoading = false;
                let data = response.data;
                this.notifications = data.data || [];
                this.totalRows = response.data.total
            }).catch((error) => {
                this.isLoading = false;
                this.notifications = [];
                this.totalRows = 0;
                this.loadError = true;
                this.showError((error && error.response && error.response.data && error.response.data.message)
                    || this.__('could_not_load', 'Could not load the list'));
            });
        },
        confirmMarkAllAsRead() {
            this.$swal.fire({
                title: this.__('are_you_sure'),
                text: this.__('do_you_want_to_mark_all_notifications_as_read'),
                icon: 'question',
                showCancelButton: true,
                confirmButtonText: this.__('yes_sure'),
                cancelButtonText: this.__('cancel'),
                confirmButtonColor: 'var(--theme-primary-500)',
                            }).then((result) => {
                if (result.value) this.markAllAsRead();
            });
        },
        // Same call as the header bell (VerticalHeader): no id = every notification of this login.
        markAllAsRead() {
            this.markingAll = true;
            axios.post(this.$apiUrl + '/notification_read')
                .then((response) => {
                    this.showMessage('success', (response.data && response.data.message)
                        || this.__('all_notifications_marked_as_read', 'All notifications marked as read'));
                    this.getNotifications();
                    window.dispatchEvent(new Event('panel-notifications-read')); // header bell count
                })
                .catch(() => {
                    this.showError(this.__('failed_to_mark_all_notifications_as_read', 'Failed to mark all notifications as read'));
                })
                .finally(() => { this.markingAll = false; });
        },
        async markAsRead(item, event) {
            if (item.read_at === null) {
                try {
                    await axios.post(this.$apiUrl + '/notification_read', { id: item.id });
                    item.read_at = new Date().toISOString(); // Update locally for immediate UI change
                    window.dispatchEvent(new Event('panel-notifications-read')); // header bell count
                } catch (error) {
                    /* the page still opens; the row stays unread */
                }
            }
            // Low stock digest: open Stock Management filtered to low stock.
            if (item.data && ['low_stock', 'product_rejected'].includes(item.data.type) && item.data.url) {
                this.$router.push(item.data.url);
                return;
            }
            // Only order notifications open a page (a registration / other notification has no order to show).
            if (item.data && item.data.order_id) {
                this.$router.push(this.getOrderViewPath(item.data.order_id));
            }
        },
        getDashboardPath() {
            if (this.$route.path.startsWith('/seller')) {
                return '/seller';
            } else if (this.$route.path.startsWith('/delivery_boy')) {
                return '/delivery_boy';
            } else {
                return '/dashboard';
            }
        },
        getOrderViewPath(orderId) {
            if (this.$route.path.startsWith('/seller')) {
                return '/seller/orders/view/' + orderId;
            } else if (this.$route.path.startsWith('/delivery_boy')) {
                return '/delivery_boy/orders/view/' + orderId;
            } else {
                return '/orders/view/' + orderId;
            }
        }
    }
};
</script>

<style scoped>
/* Notification rows: icon tile + title + unread dot; unread rows get a soft primary tint */
.notif-icon {
    width: 36px;
    height: 36px;
    border-radius: 10px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    background: var(--ui-surface-muted);
    color: var(--ui-text-muted);
    font-size: 14px;
}

.notif-unread .notif-icon {
    background: var(--ui-primary-soft);
    color: var(--theme-primary-600);
}

.notif-title {
    font-size: 13px;
    line-height: 1.4;
    text-decoration: none;
}

/* #main prefix: the global "#main .table tbody td a" rule colours every table link primary */
#main .notif-title--unread {
    font-weight: 700 !important; /* beats the global "td a" 600 weight */
    color: var(--ui-heading) !important;
}

#main .notif-title--read {
    font-weight: 400 !important;
    color: var(--ui-text-muted) !important;
}

#main .notif-title:hover {
    color: var(--theme-primary-600) !important;
}

.notif-dot {
    width: 8px;
    height: 8px;
    border-radius: 50%;
    background: var(--theme-primary-500);
}

.notif-main {
    min-width: 0;
    display: flex;
    flex-direction: column;
    gap: 2px;
}

.notif-title {
    overflow-wrap: anywhere;
}

.notif-date-sm {
    display: none;
    font-size: 12px;
    color: var(--ui-text-muted);
}

/* Phones: a plain list (icon, title with the date under it, unread dot); no header row, no date column */
@media (max-width: 767.98px) {
    .notif-table :deep(thead),
    .notif-table :deep(.notif-col-date) {
        display: none;
    }

    .notif-date-sm {
        display: block;
    }

    .notif-table :deep(tbody td) {
        padding: 12px 14px !important;
    }

    .notif-icon {
        width: 32px;
        height: 32px;
    }
}

.notif-table :deep(tr.notif-unread > td) {
    background: color-mix(in srgb, var(--theme-primary-500) 5%, var(--ui-surface)) !important; /* beats the global white td background */
}
</style>
