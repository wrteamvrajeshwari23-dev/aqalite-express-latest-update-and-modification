<template>

    <div>

        <div class="page-heading">
            <page-header :title="__('manage_sms_templates')" :crumbs="[{ label: __('settings'), to: '/system_settings' }]" />

            <div class="row">
                <div class="col-12 col-md-12 order-md-1 order-last">
                    <div class="figma-main-section-card">
                        <div class="card-body p-0">
                            <div
                                class="d-flex justify-content-between align-items-center flex-wrap gap-2 figma-action-bar-row">
                                <div class="flex-grow-1">
                                    <search-box v-model="filter" @input="onFilterChange" />
                                </div>
                                <div class="d-flex gap-2 align-items-center flex-wrap">
                                    <button class="btn btn-figma-filter d-flex align-items-center gap-2"
                                        @click="getSmsTemplates()" v-b-tooltip.hover :title="__('refresh')">
                                        <i class="fa fa-refresh"></i>
                                        <span>{{ __('refresh') }}</span>
                                    </button>
                                </div>
                            </div>

                            <data-table :items="sms_templates" :fields="fields" :filter="filter" server-search
                                v-model:sort-by="sortBy" v-model:sort-desc="sortDesc"
                                :sort-direction="sortDirection" :busy="isLoading" :total-rows="totalRows"
                                v-model:current-page="currentPage" v-model:per-page="perPage" :page-options="pageOptions">
                                    <template #empty>
                                        <empty-state v-if="loadError" icon="exclamation-triangle" compact :title="__('could_not_load', 'Could not load the list')"
                                            :action-label="__('retry', 'Retry')" action-icon="arrow-clockwise" @action="getSmsTemplates()" />
                                        <empty-state v-else-if="filter" icon="search" compact :title="__('no_matches', 'No matches')"
                                            :text="__('no_matches_text', 'Nothing matches your search or filters.')" />
                                        <empty-state v-else icon="chat-left-text" compact :title="__('no_data_found', 'No data found')" />
                                    </template>
                                    <template #cell(message)="row">
                                        <div class="sms-cell sms-cell--message">{{ row.item.message }}</div>
                                    </template>
                                    <template #cell(placeholders)="row">
                                        <small class="sms-cell sms-cell--vars text-muted">{{ (row.item.placeholders || []).join(', ') || '-' }}</small>
                                    </template>
                                    <template #cell(updated_at)="row">
                                        {{ $dateTime(row.item.updated_at) }}
                                    </template>

                                    <template #cell(actions)="row">
                                        <row-actions center :can-edit="$can('sms_templates_update')" @edit="edit_record = row.item">
                                            <button type="button" class="figma-action-btn" v-b-tooltip.hover :title="__('send_test_to_me', 'Send test to me')"
                                            :aria-label="__('send_test_to_me', 'Send test to me')" @click="testing = row.item">
                                            <i class="far fa-paper-plane"></i>
                                        </button>
                                        </row-actions>
                                    </template>
                            </data-table>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Add / Edit -->
        <app-edit-record v-if="edit_record" :record="edit_record" @modalClose="edit_record = null"></app-edit-record>
        <!-- Send test to me -->
        <template-test-dialog v-if="testing" kind="sms" :template="testing" @close="testing = null" />
    </div>

</template>
<script>

import EditRecord from './Edit.vue';
import TemplateTestDialog from '../../../components/TemplateTestDialog.vue';
export default {
    components: {
        'app-edit-record': EditRecord,
        TemplateTestDialog,
    },
    data: function () {
        return {
            fields: [
                { key: 'id', label: __('id'), class: 'text-left', sortable: true, sortDirection: 'desc', thStyle: { width: '5%' } },
                { key: 'type', label: __('type'), class: 'text-left', sortable: true, thStyle: { width: '20%' } },
                { key: 'message', label: __('message'), class: 'text-left', sortable: true, thStyle: { width: '35%' } },
                { key: 'placeholders', label: __('placeholders'), class: 'text-left', thStyle: { width: '20%' } },
                { key: 'updated_at', label: __('last_updated'), class: 'text-left', thStyle: { width: '10%' } },
                { key: 'actions', label: __('actions'), class: 'text-center', thStyle: { width: '10%' } }
            ],
            totalRows: 1,
            currentPage: 1,
            perPage: this.$perPage,
            pageOptions: this.$pageOptions,
            sortBy: 'id',
            sortDesc: false,
            sortDirection: 'asc',
            filter: null,
            filterOn: [],
            page: 1,
            sms_templates: [],
            loadError: false,
            isLoading: false,
            edit_record: null,
            testing: null, // template being test-sent
            settingModalShow: false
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
    },
    mounted() {

    },
    watch: {
        currentPage() {
            this.getSmsTemplates();
        },
        perPage() {
            this.getSmsTemplates();
        }
    },
    created: function () {
        this.$eventBus.$on('SmsTemplatesSaved', (message) => {
            this.showMessage("success", message);
            this.getSmsTemplates();
            this.create_new = null;
        });
        this.getSmsTemplates();
    },
    methods: {

        // Search starts again from page 1 (the page watcher reloads when not on page 1); it runs on the server
        onFilterChange() {
            if (this.currentPage !== 1) {
                this.currentPage = 1;
            } else {
                this.getSmsTemplates();
            }
        },
        getSmsTemplates() {
            this.isLoading = true;
            this.loadError = false;
            const params = {
                offset: this.currentPage,
                limit: this.perPage,
                filter: this.filter || undefined
            };
            axios.get(this.$apiUrl + '/sms_templates', { params })
                .then((response) => {
                    this.isLoading = false
                    let data = response.data;
                    this.sms_templates = data.data
                    this.totalRows = data.total
                })
                .catch((error) => {
                    this.isLoading = false;
                    this.sms_templates = [];
                    this.totalRows = 0;
                    this.loadError = true;
                    this.showError((error && error.response && error.response.data && error.response.data.message)
                        || this.__('could_not_load', 'Could not load the list'));
                });
        }

    }
};
</script>

<style scoped>
/* Long messages wrap, so the Placeholders column stays in view (the table cells do not wrap by default). */
.sms-cell {
    display: block;
    white-space: normal;
    overflow-wrap: anywhere;
}

.sms-cell--message {
    min-width: 280px;
}

.sms-cell--vars {
    min-width: 180px;
}
</style>
