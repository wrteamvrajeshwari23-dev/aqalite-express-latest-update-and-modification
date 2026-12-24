<template>
    <div>
        <div class="page-heading">
            <page-header :title="tr('tax_settings', 'Tax Settings')" />
            <p class="text-muted mb-3">{{ tr('tax_settings_desc', 'Tax categories and the rules each jurisdiction charges') }}</p>

            <section class="section">
                <div class="card figma-main-section-card">
                    <div class="card-body p-0">
                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 px-3 pt-2 border-bottom">
                            <b-tabs v-model:index="tabIndex" nav-class="border-0" class="flex-grow-1">
                                <b-tab :title="tr('tax_categories', 'Tax Categories')" />
                                <b-tab :title="tr('tax_rules', 'Tax Rules')" />
                            </b-tabs>
                            <button class="btn btn-figma-filter d-flex align-items-center gap-2 mb-2" @click="openAdd">
                                <i class="fa fa-plus"></i><span>{{ __('add') }}</span>
                            </button>
                        </div>

                        <div v-if="tab === 'rules' && rules.length === 0 && !isLoading && !filterCountry" class="alert alert-warning m-3 mb-0">
                            {{ tr('tax_rules_empty_hint', 'No tax rules yet. Products whose category has no matching rule are not taxed.') }}
                        </div>

                        <!-- Filter bar -->
                        <div class="d-flex flex-wrap gap-2 align-items-center p-3">
                            <div class="tax-filter">
                                <AppSelect v-model="filterStatus" :allow-empty="false" @change="reload"
                                    :options="[{ id: 'all', name: tr('all_statuses', 'All Statuses') }, { id: '1', name: __('active') }, { id: '0', name: __('deactive') }]" />
                            </div>
                            <div v-if="tab === 'rules'" class="tax-filter tax-filter--country">
                                <AppSelect v-model="filterCountry" :options="[{ id: '', name: tr('all_countries', 'All Countries') }, ...(countries || []).map(c => ({ id: c.id, name: c.name }))]"
                                    :allow-empty="false" :placeholder="tr('all_countries', 'All Countries')" @update:model-value="$nextTick(reload)" />
                            </div>
                            <div v-if="tab === 'rules'" class="tax-filter">
                                <AppSelect v-model="filterCategory" :allow-empty="false" @change="reload"
                                    :options="[{ id: '', name: tr('all_categories', 'All Categories') }, ...(categoriesAll || []).map(c => ({ id: c.id, name: c.title }))]" />
                            </div>
                            <div class="flex-grow-1"></div>
                            <search-box v-model="filter" :placeholder="__('search')" @input="reload" />
                            <button class="btn btn-figma-columns" @click="getRecords" :title="__('refresh')"><i class="fa fa-refresh"></i></button>
                        </div>

                        <!-- Categories -->
                        <data-table v-if="tab === 'categories'" :items="categories" :fields="categoryFields" :busy="isLoading"
                            :total-rows="totalRows" v-model:current-page="currentPage" v-model:per-page="perPage"
                            :page-options="pageOptions">
                            <template #head(products_count)="data">
                                <span v-b-tooltip.hover.top :title="tr('tax_category_products_tooltip', 'Number of products that use this tax category. A category used by products cannot be deleted.')">
                                    {{ data.label }} <i class="fa fa-info-circle text-muted ms-1" aria-hidden="true"></i>
                                </span>
                            </template>
                            <template #cell(status)="row">
                                <span v-if="row.item.status == 1" class="badge bg-success">{{ __('active') }}</span>
                                <span v-else class="badge bg-danger">{{ __('deactive') }}</span>
                            </template>
                            <template #cell(actions)="row">
                                <row-actions center @edit="editCategory(row.item)" @delete="deleteCategory(row.item)" />
                            </template>
                        </data-table>

                        <!-- Rules -->
                        <data-table v-else :items="rules" :fields="ruleFields" :busy="isLoading" :total-rows="totalRows"
                            v-model:current-page="currentPage" v-model:per-page="perPage" :page-options="pageOptions">
                            <template #cell(jurisdiction)="row">
                                <strong>{{ row.item.country ? row.item.country.name : '' }}</strong><br>
                                <small class="text-muted">{{ row.item.state || tr('whole_country', 'Whole country') }}</small>
                            </template>
                            <template #cell(category)="row">{{ row.item.category ? row.item.category.title : '' }}</template>
                            <template #cell(place_of_supply)="row">{{ placeLabel(row.item.place_of_supply) }}</template>
                            <template #cell(components)="row">
                                <span v-for="(c, i) in row.item.components" :key="i" class="badge bg-light text-dark me-1">{{ c.name }} {{ +c.percentage }}%</span>
                            </template>
                            <template #cell(total_rate)="row"><strong>{{ +row.item.total_rate }}%</strong></template>
                            <template #cell(status)="row">
                                <span v-if="row.item.status == 1" class="badge bg-success">{{ __('active') }}</span>
                                <span v-else class="badge bg-danger">{{ __('deactive') }}</span>
                            </template>
                            <template #cell(actions)="row">
                                <row-actions center @edit="editRule(row.item)" @delete="deleteRule(row.item)" />
                            </template>
                        </data-table>
                    </div>
                </div>
            </section>
        </div>

        <!-- Category modal -->
        <b-modal v-model="showCategory" :title="catForm.id ? tr('edit_tax_category', 'Edit Tax Category') : tr('add_tax_category', 'Add Tax Category')"
            no-close-on-backdrop no-fade>
            <form @submit.prevent="saveCategory" novalidate>
                <div class="form-group mb-3">
                    <label>{{ __('name') }} <i class="text-danger">*</i></label>
                    <input class="form-control" v-model="catForm.title" :placeholder="tr('eg_standard_rate', 'e.g. Standard Rate')">
                    <small class="text-muted">{{ tr('tax_category_name_hint', 'Admin-only label. Customers see the tax component name (CGST, VAT) set on the tax rule.') }}</small>
                </div>
                <div class="form-group mb-3">
                    <label>{{ tr('code', 'Code') }} <i class="text-danger">*</i></label>
                    <input class="form-control" v-model="catForm.code" placeholder="GST_5">
                    <small class="text-muted">{{ tr('tax_category_code_hint', 'A stable identifier used by imports and integrations. Letters, numbers and underscores.') }}</small>
                </div>
                <div class="form-group mb-3">
                    <label>{{ tr('description', 'Description') }}</label>
                    <input class="form-control" v-model="catForm.description">
                </div>
                <div class="form-group" v-if="catForm.id">
                    <label class="d-block">{{ __('status') }}</label>
                    <b-form-radio-group v-model="catForm.status" buttons button-variant="outline-primary"
                        :options="[{ text: __('deactivate'), value: 0 }, { text: __('activate'), value: 1 }]" />
                </div>
            </form>
            <template #footer>
                <div class="d-flex justify-content-end gap-2 w-100">
                    <b-button variant="primary" :disabled="saving" @click="saveCategory">{{ __('save') }}</b-button>
                    <b-button variant="secondary" @click="showCategory = false">{{ __('cancel') }}</b-button>
                </div>
            </template>
        </b-modal>

        <!-- Rule modal -->
        <b-modal v-model="showRule" size="lg" :title="ruleForm.id ? tr('edit_tax_rule', 'Edit Tax Rule') : tr('add_tax_rule', 'Add Tax Rule')"
            no-close-on-backdrop no-fade scrollable>
            <form @submit.prevent="saveRule" novalidate>
                <div class="row">
                    <div class="form-group col-md-6 mb-3">
                        <label>{{ __('country') }} <i class="text-danger">*</i></label>
                        <AppSelect v-model="ruleForm.country_id" :options="(countries || []).map(c => ({ id: c.id, name: c.name }))"
                            :placeholder="tr('select_country', 'Select country')" />
                    </div>
                    <div class="form-group col-md-6 mb-3">
                        <label>{{ tr('state_province_region', 'State / Province / Region') }}</label>
                        <AppSelect v-if="stateOptions.length" v-model="ruleForm.state" :allow-empty="false"
                            :options="[{ id: '', name: tr('whole_country', 'Whole country') }, ...stateOptions.map(st => ({ id: st, name: st }))]" />
                        <input v-else class="form-control" v-model="ruleForm.state" :disabled="!ruleForm.country_id"
                            :placeholder="tr('whole_country', 'Whole country')">
                        <small class="text-muted">{{ tr('tax_rule_state_hint', 'Leave empty to apply the rule to the whole country.') }}</small>
                    </div>
                    <div class="form-group col-md-6 mb-3">
                        <label>{{ tr('tax_category', 'Tax Category') }} <i class="text-danger">*</i></label>
                        <AppSelect v-model="ruleForm.tax_id" :placeholder="tr('select_category', 'Select category')"
                            :options="(categoriesAll || []).map(c => ({ id: c.id, name: c.title }))" />
                        <small class="text-muted">{{ tr('tax_rule_category_hint', 'The category this rate applies to. Products with no tax category are not taxed.') }}</small>
                    </div>
                    <div class="form-group col-md-6 mb-3">
                        <label>{{ tr('place_of_supply', 'Place of Supply') }} <i class="text-danger">*</i></label>
                        <AppSelect v-model="ruleForm.place_of_supply" :allow-empty="false"
                            :options="['any', 'same', 'different'].map(v => ({ id: v, name: placeLabel(v) }))" />
                        <small class="text-muted">{{ tr('place_of_supply_hint', "Which rule applies depends on whether the customer is in the seller's own region. Intra and inter rules must total the same rate, or the cart total would change when the customer picks an address.") }}</small>
                    </div>
                    <div class="form-group col-12 mb-3">
                        <label class="d-block">{{ __('status') }}</label>
                        <b-form-radio-group v-model="ruleForm.status" buttons button-variant="outline-primary"
                            :options="[{ text: __('deactivate'), value: 0 }, { text: __('activate'), value: 1 }]" />
                    </div>
                </div>
                <hr>
                <div class="d-flex justify-content-between align-items-start mb-2">
                    <div>
                        <label class="mb-0">{{ tr('tax_components', 'Tax Components') }} <i class="text-danger">*</i></label>
                        <div class="small text-muted">{{ tr('tax_components_hint', 'Components are added together and all apply to the same amount. Two rows of 9% make 18%.') }}</div>
                    </div>
                    <b-button variant="outline-primary" size="sm" @click="addComponent"><i class="fa fa-plus"></i> {{ tr('add_component', 'Add Component') }}</b-button>
                </div>
                <div class="row mb-2" v-for="(c, i) in ruleForm.components" :key="i">
                    <div class="col-md-6"><label v-if="i === 0">{{ tr('component_name', 'Component Name') }}</label><input class="form-control" v-model="c.name" placeholder="CGST"></div>
                    <div class="col-md-4"><label v-if="i === 0">{{ __('percentage') }}</label><input type="number" min="0.001" max="100" step="0.001" class="form-control" v-model.number="c.percentage"></div>
                    <div class="col-md-2 d-flex align-items-end"><b-button variant="outline-danger" size="sm" :disabled="ruleForm.components.length === 1" @click="ruleForm.components.splice(i, 1)"><i class="fa fa-trash"></i></b-button></div>
                </div>
            </form>
            <template #footer>
                <div class="d-flex justify-content-between align-items-center w-100">
                    <span>{{ tr('total_rate', 'Total Rate') }}: <strong>{{ totalRate }}%</strong></span>
                    <div class="d-flex gap-2">
                        <b-button variant="primary" :disabled="saving" @click="saveRule">{{ __('save') }}</b-button>
                        <b-button variant="secondary" @click="showRule = false">{{ __('cancel') }}</b-button>
                    </div>
                </div>
            </template>
        </b-modal>
    </div>
</template>

<script>
import axios from 'axios';

// Translated text, falling back to English when a language file has no entry yet.
const tr = (key, fallback) => { const v = __(key); return v && v !== key ? v : fallback; };

const blankRule = () => ({ id: null, tax_id: '', country_id: '', state: '', place_of_supply: 'any', status: 1, components: [{ name: '', percentage: '' }] });

export default {
    data() {
        return {
            tabIndex: this.$route.query.tab === 'rules' ? 1 : 0,
            categories: [], rules: [], categoriesAll: [], countries: [], states: [], countryStates: [],
            isLoading: false, saving: false, totalRows: 0, currentPage: 1, perPage: this.$perPage, pageOptions: this.$pageOptions,
            filter: '', filterStatus: 'all', filterCountry: '', filterCategory: '',
            defaultLanguageId: null,
            showCategory: false, catForm: { id: null, title: '', code: '', description: '', status: 1 },
            showRule: false, ruleForm: blankRule(),
            categoryFields: [
                { key: 'id', label: __('id'), class: 'text-center' },
                { key: 'title', label: __('name'), class: 'text-center' },
                { key: 'code', label: tr('code', 'Code'), class: 'text-center' },
                { key: 'products_count', label: __('products'), class: 'text-center' },
                { key: 'status', label: __('status'), class: 'text-center' },
                { key: 'actions', label: __('actions'), class: 'text-center' },
            ],
            ruleFields: [
                { key: 'jurisdiction', label: tr('jurisdiction', 'Jurisdiction'), class: 'text-center' },
                { key: 'category', label: tr('tax_category', 'Tax Category'), class: 'text-center' },
                { key: 'place_of_supply', label: tr('place_of_supply', 'Place of Supply'), class: 'text-center' },
                { key: 'components', label: tr('tax_components', 'Tax Components'), class: 'text-center' },
                { key: 'total_rate', label: tr('total_rate', 'Total Rate'), class: 'text-center' },
                { key: 'status', label: __('status'), class: 'text-center' },
                { key: 'actions', label: __('actions'), class: 'text-center' },
            ],
        };
    },
    computed: {
        tab() { return this.tabIndex === 1 ? 'rules' : 'categories'; },
        // Saved state that is not in the country's list stays selectable.
        stateOptions() {
            const list = this.countryStates.slice();
            const cur = this.ruleForm.state;
            if (list.length && cur && !list.includes(cur)) list.unshift(cur);
            return list;
        },
        totalRate() { return +this.ruleForm.components.reduce((s, c) => s + (parseFloat(c.percentage) || 0), 0).toFixed(3); },
    },
    watch: {
        tabIndex() {
            this.$router.replace({ query: { ...this.$route.query, tab: this.tab } });
            this.currentPage = 1;
            this.getRecords();
        },
        'ruleForm.country_id'(id, old) {
            if (old !== undefined && old !== '' && id !== old && this.showRule && this._stateFor !== id) this.ruleForm.state = '';
            this.loadStates(id);
        },
        currentPage() { this.getRecords(); },
        perPage() { this.currentPage === 1 ? this.getRecords() : (this.currentPage = 1); },
    },
    created() {
        axios.get(this.$apiUrl + '/active_languages').then(r => {
            const d = (r.data.data || []).find(l => l.is_default == 1) || (r.data.data || [])[0];
            this.defaultLanguageId = d ? d.id : null;
        });
        axios.get(this.$apiUrl + '/products/taxes/rules/options').then(r => {
            this.countries = r.data.data.countries; this.states = r.data.data.states;
        });
        this.loadAllCategories();
        this.getRecords();
    },
    methods: {
        tr(key, fallback) { const v = this.__(key); return v && v !== key ? v : fallback; },
        placeLabel(p) {
            return { any: this.tr('pos_any', 'Any'), same: this.tr('pos_same', 'Same region (branch and customer)'), different: this.tr('pos_different', 'Different region (branch vs customer)') }[p] || p;
        },
        loadStates(countryId) {
            this.countryStates = [];
            if (!countryId) return;
            axios.get(this.$apiUrl + '/products/taxes/rules/states', { params: { country_id: countryId } })
                .then(r => { if (this.ruleForm.country_id === countryId) this.countryStates = r.data.data || []; });
        },
        reload() { this.currentPage = 1; this.getRecords(); },
        loadAllCategories() {
            axios.get(this.$apiUrl + '/products/taxes', { params: { limit: 0 } }).then(r => { this.categoriesAll = r.data.data; });
        },
        getRecords() {
            this.isLoading = true;
            const params = { limit: this.perPage, offset: (this.currentPage - 1) * this.perPage, search: this.filter || undefined, status: this.filterStatus };
            let url = '/products/taxes';
            if (this.tab === 'rules') {
                url += '/rules';
                params.country_id = this.filterCountry || undefined;
                params.tax_id = this.filterCategory || undefined;
            }
            axios.get(this.$apiUrl + url, { params }).then(r => {
                this[this.tab === 'rules' ? 'rules' : 'categories'] = r.data.data;
                this.totalRows = r.data.total;
            }).finally(() => { this.isLoading = false; });
        },
        openAdd() { this.tab === 'rules' ? this.editRule() : this.editCategory(); },

        editCategory(item) {
            this.catForm = item ? { id: item.id, title: item.title, code: item.code || '', description: item.description || '', status: +item.status } : { id: null, title: '', code: '', description: '', status: 1 };
            this.showCategory = true;
        },
        saveCategory() {
            if (!this.catForm.title || !this.catForm.code) { return this.showMessage('error', this.tr('name_and_code_required', 'Name and code are required.')); }
            this.saving = true;
            const fd = new FormData();
            fd.append('language_id', this.defaultLanguageId);
            ['title', 'code', 'description'].forEach(k => fd.append(k, this.catForm[k] || ''));
            if (this.catForm.id) { fd.append('id', this.catForm.id); fd.append('status', this.catForm.status); }
            axios.post(this.$apiUrl + '/products/taxes/save', fd).then(r => {
                if (r.data.error || r.data.status === 0) { return this.showMessage('error', r.data.message); }
                this.showMessage('success', r.data.message);
                this.showCategory = false; this.getRecords(); this.loadAllCategories();
            }).finally(() => { this.saving = false; });
        },
        // Fill a translated message (with :count) or fall back to English when the key is missing.
        usageMsg(key, fallback, count) {
            const t = __(key);
            return (t && t !== key ? t : fallback).replace(':count', count);
        },
        // One dialog only: an item in use cannot be deleted, so say why instead of asking first.
        cannotDelete(html) {
            this.$swal.fire({ title: __('cannot_delete', 'Cannot delete'), html, icon: 'warning',
                confirmButtonText: __('ok', 'OK'), confirmButtonColor: 'var(--theme-error-500)' });
        },
        deleteCategory(item) {
            if ((item.products_count || 0) > 0) {
                return this.cannotDelete(this.usageMsg('tax_category_used_by_products_cannot_be_deleted', 'This tax category is used by :count product(s) and cannot be deleted. Move those products to another tax category first.', item.products_count));
            }
            this.confirmDelete(() => axios.post(this.$apiUrl + '/products/taxes/delete', { id: item.id }).then(r => {
                this.showMessage(r.data.status === 1 ? 'success' : 'error', r.data.message); this.getRecords(); this.loadAllCategories();
            }));
        },

        editRule(item) {
            this.ruleForm = item ? {
                id: item.id, tax_id: item.tax_id, country_id: item.country_id, state: item.state || '',
                place_of_supply: item.place_of_supply, status: +item.status,
                components: item.components.map(c => ({ name: c.name, percentage: +c.percentage })),
            } : blankRule();
            this._stateFor = this.ruleForm.country_id;
            this.showRule = true;
        },
        addComponent() { this.ruleForm.components.push({ name: '', percentage: '' }); },
        saveRule() {
            const f = this.ruleForm;
            if (!f.tax_id || !f.country_id) { return this.showMessage('error', this.tr('country_category_required', 'Country and tax category are required.')); }
            if (f.components.some(c => !(parseFloat(c.percentage) > 0))) { return this.showMessage('error', this.tr('component_percentage_required', 'Every component percentage must be greater than 0.')); }
            if (f.components.some(c => !c.name)) { return this.showMessage('error', this.tr('component_name_required', 'Every component needs a name.')); }
            this.saving = true;
            axios.post(this.$apiUrl + '/products/taxes/rules/save', f).then(r => {
                if (r.data.error || r.data.status === 0) { return this.showMessage('error', r.data.message); }
                this.showMessage('success', r.data.message);
                this.showRule = false; this.getRecords(); this.loadAllCategories();
            }).catch(e => this.showMessage('error', (e.response && e.response.data && e.response.data.message) || this.tr('error', 'Error')))
              .finally(() => { this.saving = false; });
        },
        deleteRule(item) {
            if ((item.products_count || 0) > 0) {
                return this.cannotDelete(this.usageMsg('tax_rule_in_use_cannot_be_deleted', 'This tax rule belongs to a tax category used by :count product(s) and cannot be deleted. Move those products to another tax category first.', item.products_count));
            }
            this.confirmDelete(() => axios.post(this.$apiUrl + '/products/taxes/rules/delete', { id: item.id }).then(r => {
                this.showMessage(r.data.status === 1 ? 'success' : 'error', r.data.message); this.getRecords(); this.loadAllCategories();
            }));
        },

        confirmDelete(fn) {
            this.$swal.fire({
                title: __('are_you_sure'), text: __('you_want_be_able_to_revert_this'), icon: 'warning',
                confirmButtonText: __('yes_sure'), cancelButtonText: __('cancel'), showCancelButton: true,
                confirmButtonColor: 'var(--theme-error-500)',             }).then(res => { if (res.value) fn(); });
        },
    },
};
</script>

<style scoped>
/* Filter dropdowns: wide enough that the label never runs under the arrow. */
.tax-filter {
    min-width: 190px;
}
</style>
