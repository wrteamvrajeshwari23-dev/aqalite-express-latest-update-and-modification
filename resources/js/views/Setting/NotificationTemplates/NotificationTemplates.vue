<template>
    <div>
      <div class="page-heading">
        <page-header :title="__('notification_templates')" :crumbs="[{ label: __('settings'), to: '/system_settings' }]" />
  
        <div class="row">
          <div class="col-12 col-md-12 order-md-1 order-last">
            <div class="figma-main-section-card">
              <div class="card-body p-0">
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 figma-action-bar-row">
                    <div class="flex-grow-1">
                        <search-box v-model="filter" />
                    </div>
                    <div class="d-flex gap-2 align-items-center flex-wrap">
                        <button class="btn btn-figma-filter d-flex align-items-center gap-2" @click="getTemplates()" v-b-tooltip.hover :title="__('refresh')">
                            <i class="fa fa-refresh"></i>
                            <span>{{ __('refresh') }}</span>
                        </button>
                    </div>
                </div>

                  <data-table
                    :items="templates"
                    :fields="fields"
                    :filter="filter"
                    :filter-included-fields="filterOn"
                    v-model:sort-by="sortBy"
                    v-model:sort-desc="sortDesc"
                    :sort-direction="sortDirection"
                    :busy="isLoading"
                    :total-rows="totalRows"
                    v-model:current-page="currentPage"
                    v-model:per-page="perPage"
                    :page-options="pageOptions"
                  >
                    <template #cell(type)="row">
                      <code class="template-key">{{ row.item.type }}</code>
                    </template>
                    <template #cell(placeholders)="row">
                      <small class="text-muted">{{ (row.item.placeholders || []).join(', ') || '-' }}</small>
                    </template>
                    <template #cell(actions)="row">
                      <row-actions center @edit="openEdit(row.item)">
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
  
      <app-edit-record v-if="editRecord" :record="editRecord" @modalClose="editRecord = null" @saved="onTemplateSaved"></app-edit-record>
  
      <template-test-dialog v-if="testing" kind="push" :template="testing" @close="testing = null" />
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
    data() {
      return {
        testing: null, // template being test-sent
        fields: [
          { key: 'id', label: __('id'), class: 'text-left', sortable: true, thStyle: { width: '5%' } },
          { key: 'type', label: __('type'), class: 'text-left', sortable: true, thStyle: { width: '22%' } },
          { key: 'placeholders', label: __('placeholders'), class: 'text-left', thStyle: { width: '38%' } },
          { key: 'actions', label: __('actions'), class: 'text-center', thStyle: { width: '10%' } },
        ],
        totalRows: 1,
        currentPage: 1,
        perPage: this.$perPage || 10,
        pageOptions: this.$pageOptions || [10, 25, 50, 100],
        sortBy: 'id',
        sortDesc: false,
        sortDirection: 'asc',
        filter: null,
        filterOn: ['type'],
        templates: [],
        isLoading: false,
        editRecord: null,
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
    watch: {
      currentPage() {
        this.getTemplates();
      },
      perPage() {
        this.getTemplates();
      },
    },
    created() {
      this.getTemplates();
    },
    methods: {
      getTemplates() {
        this.isLoading = true;
        const params = {
          offset: this.currentPage,
          limit: this.perPage,
          filter: this.filter || '',
        };
        axios.get(this.$apiUrl + '/notification_templates', { params }).then((response) => {
          this.isLoading = false;
          const data = response.data;
          this.templates = data.data || [];
          this.totalRows = data.total || 0;
        }).catch(() => {
          this.isLoading = false;
        });
      },
      openEdit(record) {
        this.editRecord = record;
      },
      onTemplateSaved() {
        this.editRecord = null;
        this.showMessage('success', this.__('notification_template_updated_successfully'));
        this.getTemplates();
      },
    },
  };
  </script>

<style scoped>
/* Template type key: neutral chip instead of Bootstrap's default pink <code> */
.template-key {
  display: inline-block;
  padding: 2px 8px;
  border: 1px solid var(--ui-border);
  border-radius: var(--ui-radius-sm);
  background: var(--ui-surface-muted);
  color: var(--ui-heading);
  font-size: 12px;
}
</style>
