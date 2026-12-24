<template>
    <div>
        <page-header :title="__('attributes')" :home-to="isSeller ? '/seller/dashboard' : '/dashboard'" />

        <section class="section">
            <div class="card figma-main-section-card">
                <div class="card-body p-0">
                    <!-- Modern Filter Action Bar -->
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 figma-action-bar-row">
                        <div class="flex-grow-1">
                            <search-box v-model="filter" :placeholder="__('search', 'Search...')" @input="getRecords()" />
                        </div>
                        <div class="d-flex flex-wrap gap-2">
                            <button class="btn btn-figma-columns d-flex align-items-center gap-2" @click="getRecords()"
                                v-b-tooltip.hover :title="__('refresh')">
                                <i class="fa fa-refresh"></i>
                                <span>{{ __('refresh', 'Refresh') }}</span>
                            </button>
                            <button v-if="$sellerCan('seller_attribute_create')" class="btn btn-figma-filter d-flex align-items-center gap-2"
                                @click="edit_record = true">
                                <i class="fa fa-plus"></i>
                                <span>{{ __('add_attribute') }}</span>
                            </button>
                        </div>
                    </div>
                    <data-table :items="translatedAttributes" :fields="fields" v-model:sort-by="sortBy"
                        v-model:sort-desc="sortDesc" :sort-direction="sortDirection" :busy="isLoading" hide-footer>

                        <template #cell(id)="row">
                            {{ row.item.id }}
                        </template>

                        <template #cell(name)="row">
                            <div>{{ row.item.name }}</div>
                            <small v-if="isInUse(row.item)" class="text-muted">
                                <i class="fa fa-link"></i>
                                {{ __('used_in') }} {{ row.item.categories_count }}
                                {{ row.item.categories_count == 1 ? __('category') : __('categories') }}
                            </small>
                        </template>

                        <template #cell(values)="row">
                            <div class="d-flex flex-wrap gap-1 justify-content-center align-items-center">
                                <span v-for="value in row.item.values" :key="value.id"
                                    class="attr-chip">
                                    <span v-if="row.item.type === 'color' && value.color_code"
                                        class="attr-chip-dot" :style="{ background: value.color_code }"></span>
                                    <img v-else-if="row.item.type === 'image' && value.image_url" :src="value.image_url"
                                        class="attr-value-img">
                                    {{ value.value }}
                                    <small v-if="value.short_code" class="text-muted">({{ value.short_code }})</small>
                                </span>
                                <span v-if="!row.item.values || row.item.values.length === 0"
                                    class="text-muted">-</span>
                            </div>
                        </template>

                        <template #cell(owner)="row">
                            <span v-if="row.item.is_mine" class="badge bg-secondary">{{ __('mine', 'Mine') }}</span>
                            <div v-else-if="row.item.seller_id">
                                <div>{{ row.item.seller ? row.item.seller.name : __('seller', 'Seller') }}</div>
                                <small class="text-muted">{{ __('id') }} - {{ row.item.seller_id }}</small>
                            </div>
                            <span v-else class="badge bg-primary">{{ __('global', 'Global') }}</span>
                        </template>

                        <template #cell(status)="row">
                            <span v-if="row.item.status == 1" class="badge bg-success">{{ __('active') }}</span>
                            <span v-else class="badge bg-danger">{{ __('deactive') }}</span>
                        </template>

                        <template #cell(actions)="row">
                            <row-actions v-if="canManage(row.item)" :can-edit="$sellerCan('seller_attribute_update')" @edit="edit_record = row.item">
                                <!-- Delete is admin-only, EXCEPT a seller may delete their own attribute (is_mine).
                                     While it is used in categories, clicking explains why it cannot be deleted. -->
                                <button v-if="(!isSeller || row.item.is_mine) && $sellerCan('seller_attribute_delete')" class="figma-action-btn"
                                    @click="deleteRecord(row.index, row.item.id)"
                                    v-b-tooltip.hover
                                    :title="isInUse(row.item) ? inUseText(row.item) : __('delete')">
                                    <base-icon name="Type=Default" hoverName="Type=Hover" width="24" height="24" />
                                </button>
                            </row-actions>
                            <span v-else class="text-muted small">{{ __('managed_by_admin', 'Managed by admin') }}</span>
                        </template>
                    </data-table>
                </div>
                <table-pager v-model:current-page="currentPage" v-model:per-page="perPage"
                    :total-rows="totalRows" :page-options="pageOptions" />
            </div>
        </section>

        <!-- Add / Edit -->
        <app-edit-record v-if="edit_record" :record="edit_record" @modalClose="edit_record = null"
            @saved="onAttributeSaved"></app-edit-record>
    </div>
</template>

<script>
import Auth from '../../../Auth.js';
import EditRecord from './Edit.vue';

export default {
    components: {
        'app-edit-record': EditRecord,
    },
    data() {
        return {
            fields: [
                { key: 'id', label: __('id'), class: 'text-center', sortable: true, sortDirection: 'desc' },
                { key: 'name', label: __('name'), class: 'text-center' },
                { key: 'values', label: __('values'), class: 'text-center' },
                { key: 'owner', label: __('owner', 'Owner'), class: 'text-center' },
                {
                    key: 'status', label: __('status'), class: 'text-center', formatter: (value) => {
                        return value == 1 ? __('active') : __('deactive');
                    }
                },
                { key: 'actions', label: __('actions') }
            ],
            totalRows: 0,
            currentPage: 1,
            perPage: this.$perPage || 10,
            pageOptions: this.$pageOptions || [5, 10, 15, 20],
            sortBy: '',
            sortDesc: false,
            sortDirection: 'asc',
            filter: null,
            filterOn: ['id', 'name', 'status'],
            isLoading: true, // until the first load finishes: skeleton instead of "no records"
            attributes: [],
            edit_record: null,
            currentLanguageId: null,
            activeLanguages: [],
        }
    },

    computed: {
        isSeller() {
            return !!(Auth.user && Auth.user.role && Auth.user.role.name === 'Seller' && Auth.user.seller !== null);
        },
        currentSellerId() {
            return this.isSeller ? Auth.user.seller.id : null;
        },
        translatedAttributes() {
            if (!this.currentLanguageId || this.attributes.length === 0) {
                return this.attributes;
            }

            return this.attributes.map(attribute => {
                const translatedAttribute = { ...attribute };

                if (attribute.translations && Array.isArray(attribute.translations)) {
                    const translation = attribute.translations.find(
                        t => Number(t.language_id) === Number(this.currentLanguageId)
                    );
                    if (translation && translation.name && translation.name.trim() !== '') {
                        translatedAttribute.name = translation.name;
                    }
                }

                return translatedAttribute;
            });
        },
    },
    created() {
        this.fetchActiveLanguages().then(() => {
            this.getRecords();
        });
    },
    watch: {
        currentPage() {
            this.getRecords();
        },
        perPage() {
            this.getRecords();
        }
    },
    methods: {
        // Used only to decide whether deleting needs the "used in categories" confirm dialog -
        // the backend is the real gate, this just avoids an unnecessary round trip for admin.
        isInUse(attribute) {
            return (attribute.categories_count || 0) > 0;
        },
        // Admin manages everything; a seller only their own (seller_id matches) - a global
        // attribute (seller_id null) stays admin-only even when a seller can see/use it.
        // Note: this only gates edit - delete is admin-only regardless (see !isSeller in template).
        canManage(attribute) {
            if (!this.isSeller) {
                return true;
            }
            return attribute.seller_id === this.currentSellerId;
        },

        fetchActiveLanguages() {
            return axios.get(this.$apiUrl + '/active_languages')
                .then(response => {
                    this.activeLanguages = response.data.data || [];

                    const appLocale = window.appLocale || 'en';

                    const currentLanguage = this.activeLanguages.find(
                        lang => lang.code === appLocale
                    );

                    if (currentLanguage) {
                        this.currentLanguageId = currentLanguage.id;
                    } else {
                        const defaultLang = this.activeLanguages.find(l => l.is_default === 1);
                        if (defaultLang) {
                            this.currentLanguageId = defaultLang.id;
                        }
                    }
                });
        },

        getRecords() {
            this.isLoading = true;
            axios.get(this.$apiUrl + '/products/attributes', {
                params: {
                    page: this.currentPage,
                    per_page: this.perPage,
                    filter: this.filter
                }
            }).then((response) => {
                this.isLoading = false;
                const data = response.data;
                this.attributes = data.data;
                this.totalRows = data.total;
            }).catch(() => {
                this.isLoading = false;
            });
        },
        onAttributeSaved(message) {
            this.showMessage('success', message);
            this.getRecords();
            this.edit_record = null;
        },

// Fill a translated message (with :count) or fall back to English when the key is missing.
        usageMsg(key, fallback, count) {
            const t = __(key);
            return (t && t !== key ? t : fallback).replace(':count', count);
        },
        inUseText(attribute) {
            const n = attribute.categories_count || 0;
            const key = n === 1 ? 'attribute_used_in_one_category_cannot_be_deleted' : 'attribute_used_in_categories_cannot_be_deleted';
            const fallback = n === 1
                ? 'This attribute is currently in use. Please remove it from all associated categories before deleting it.'
                : 'This attribute is used in :count categories. Remove it from all of them first, then you can delete it.';
            const t = __(key);
            return (t && t !== key ? t : fallback).replace(':count', n);
        },
        // An attribute used in categories cannot be deleted (admin or seller): say so right away, list the
        // categories, and stop. Otherwise one normal confirm. The backend applies the same rules.
        deleteRecord(index, id) {
            const attribute = this.attributes[index];
            if (attribute && this.isInUse(attribute)) {
                const names = (attribute.categories || []).map(c => c.name).filter(Boolean);
                this.$swal.fire({
                    title: __('cannot_delete', 'Cannot delete'),
                    html: this.inUseText(attribute) + (names.length ? '<br><br><b>' + __('categories', 'Categories') + ':</b> ' + names.join(', ') : ''),
                    icon: 'warning',
                    confirmButtonText: __('ok', 'OK'),
                    confirmButtonColor: 'var(--theme-error-500)',
                });
                return;
            }
            if (attribute && (attribute.products_count || 0) > 0) {
                this.$swal.fire({
                    title: __('cannot_delete', 'Cannot delete'),
                    html: this.usageMsg('attribute_used_by_products_cannot_be_deleted',
                        'This attribute is used by :count product(s) and cannot be deleted. Remove it from those products first.', attribute.products_count),
                    icon: 'warning',
                    confirmButtonText: __('ok', 'OK'),
                    confirmButtonColor: 'var(--theme-error-500)',
                });
                return;
            }
            const inUse = attribute && this.isInUse(attribute);

            const ownerLabel = attribute && attribute.seller_id
                ? ((attribute.seller && (attribute.seller.store_name || attribute.seller.name)) || __('seller', 'Seller'))
                : (__('global', 'Global'));

            const html = inUse
                ? `${__('attribute_in_use_confirm_delete')}<br>`
                    + `<b>${__('categories', 'Categories')}:</b> ${attribute.categories.map(c => c.name).join(', ')}<br>`
                    + `<b>${__('owner', 'Owner')}:</b> ${ownerLabel}<br><br>`
                    + `${__('you_want_be_able_to_revert_this')}`
                : __('you_want_be_able_to_revert_this');

            this.$swal.fire({
                title: __('are_you_sure'),
                html,
                confirmButtonText: __('yes_sure'),
                cancelButtonText: __('cancel'),
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: inUse ? 'var(--theme-error-500)' : 'var(--theme-primary-500)',
                            }).then(result => {
                if (result.value) {
                    this.isLoading = true;
                    axios.post(this.$apiUrl + '/products/attributes/delete', { id })
                        .then((response) => {
                            this.isLoading = false;
                            if (response.data.status === 0) {
                                this.showError(response.data.message);
                                this.getRecords();
                                return;
                            }
                            this.attributes.splice(index, 1);
                            this.showMessage('success', response.data.message);
                        }).catch(() => {
                            this.isLoading = false;
                        });
                }
            });
        },
    }
};
</script>

<style scoped>
.attr-chip {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    padding: 2px 8px;
    border: 1px solid var(--ui-border);
    border-radius: var(--ui-radius-sm);
    background: var(--ui-surface-muted);
    color: var(--ui-text);
    font-size: 11px;
    font-weight: 600;
    line-height: 18px;
    white-space: nowrap;
}

.attr-chip-dot {
    display: inline-block;
    width: 10px;
    height: 10px;
    border-radius: 50%;
    border: 1px solid var(--ui-border-strong);
}

.attr-value-img {
    width: 16px;
    height: 16px;
    object-fit: cover;
    border-radius: 4px;
}

.figma-action-btn.is-disabled,
.figma-action-btn:disabled {
    opacity: 0.35;
    cursor: not-allowed;
    pointer-events: auto;
    /* keep pointer events so the "why" tooltip still shows on hover */
}
</style>
