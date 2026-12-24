<template>
    <div>
        <div class="page-heading">
            <page-header :title="__('blogs')" />

            <div class="row">
                <div class="col-12 col-md-12 order-md-1 order-last">
                    <div class="card figma-main-section-card">
                        <div class="card-body p-0">
                            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 figma-action-bar-row">
                                <div class="d-flex align-items-center gap-2 flex-grow-1 flex-wrap">
                                    <search-box v-model="filter" @input="onSearch" />
                                    <div class="figma-filter-select-container">
                                        <AppSelect v-model="selectedCategory" class="figma-select" :allow-empty="false"
                                            :options="[{ id: '', name: __('all_categories') }, ...(translatedCategories || []).map(c => ({ id: c.id, name: c.name }))]"
                                            @change="getBlogs()" />
                                    </div>
                                </div>
                                <div class="d-flex gap-2 align-items-center flex-wrap">
                                    <div class="view-toggle" role="group" :aria-label="__('view')">
                                        <button type="button" class="view-toggle-btn" :class="{ active: viewMode === 'grid' }" @click="setViewMode('grid')" v-b-tooltip.hover :title="__('grid_view')"><i class="bi bi-grid-3x3-gap-fill"></i></button>
                                        <button type="button" class="view-toggle-btn" :class="{ active: viewMode === 'list' }" @click="setViewMode('list')" v-b-tooltip.hover :title="__('list_view')"><i class="bi bi-list-ul"></i></button>
                                    </div>
                                    <button class="btn btn-figma-columns d-flex align-items-center gap-2" @click="getBlogs()" v-b-tooltip.hover :title="__('refresh')">
                                        <i class="fa fa-refresh"></i>
                                        <span>{{ __('refresh') }}</span>
                                    </button>
                                    <button class="btn btn-figma-filter d-flex align-items-center gap-2" @click="openAddModal" v-if="$can('blog_create')">
                                        <i class="fa fa-plus"></i>
                                        <span>{{ __('add_blog') }}</span>
                                    </button>
                                </div>
                            </div>

                            <bulk-action-bar v-if="canBulk && viewMode !== 'grid'" :count="selected.length" @clear="selected = []">
                                <template v-if="$can('blog_update')">
                                    <button type="button" class="btn btn-primary" :disabled="bulkBusy" @click="bulkStatus(1)">
                                        <i class="bi bi-check-circle"></i> {{ __('activate', 'Activate') }}
                                    </button>
                                    <button type="button" class="btn btn-outline-secondary" :disabled="bulkBusy" @click="bulkStatus(0)">
                                        <i class="bi bi-slash-circle"></i> {{ __('deactivate', 'Deactivate') }}
                                    </button>
                                </template>
                                <button v-if="$can('blog_delete')" type="button" class="btn btn-outline-danger" :disabled="bulkBusy" @click="bulkDelete">
                                    <i class="bi bi-trash"></i> {{ __('delete', 'Delete') }}
                                </button>
                            </bulk-action-bar>

                            <!-- Grid view (same rows, search, sort and handlers as the list view) -->
                            <div v-if="viewMode === 'grid'">
                                <skeleton-grid v-if="isLoading"></skeleton-grid>
                                <template v-else-if="!gridBlogs.length">
                                    <empty-state v-if="filtersActive" icon="search" :title="__('no_matches', 'No matches')"
                                        :text="__('no_matches_text', 'Nothing matches your search or filters.')">
                                        <button type="button" class="btn btn-outline-secondary btn-sm" @click="clearFilters">{{ __('clear_filters', 'Clear filters') }}</button>
                                    </empty-state>
                                    <empty-state v-else icon="journal-text" :title="__('no_blogs_yet', 'No blogs yet')"
                                        :text="__('no_blogs_yet_text', 'Write a blog post to share news, guides and offers with your customers.')"
                                        :action-label="$can('blog_create') ? __('add_blog') : ''" @action="openAddModal" />
                                </template>
                                <div v-skeleton-source="{ key: 'grid', repeat: '.item-card, .item-card-draggable' }" v-else class="item-grid">
                                    <div v-for="blog in pagedItems(gridBlogs)" :key="blog.id" class="item-card">
                                        <div class="item-card-media item-card-media--cover">
                                            <img :src="blog.image_url || $placeholderImage" alt="" />
                                            <div class="item-card-badges">
                                                <span class="badge bg-success" v-if="blog.status == 1">{{ __('active') }}</span>
                                                <span class="badge bg-danger" v-if="blog.status == 0">{{ __('deactive') }}</span>
                                            </div>
                                        </div>
                                        <div class="item-card-body">
                                            <div class="item-card-title" :title="blog.title">{{ blog.title }}</div>
                                            <div v-if="blog.slug" class="item-card-meta" :title="'/' + blog.slug">/{{ blog.slug }}</div>
                                            <div v-if="blog.category" class="item-card-stats">
                                                <span class="item-card-chip"><i class="bi bi-folder2"></i>{{ blog.category.name }}</span>
                                            </div>
                                        </div>
                                        <div class="item-card-footer">
                                            <span class="item-card-meta">#{{ blog.id }}</span>
                                            <div class="item-card-actions">
                                                <row-actions :can-edit="$can('blog_update')" :can-delete="$can('blog_delete')"
                                                    @edit="edit_record = blog" @delete="deleteBlog(blog)" />
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <data-table v-else :items="translatedBlogs" :fields="visibleFields" :filter="filter" server-search
                                :filter-included-fields="filterOn" v-model:sort-by="sortBy" v-model:sort-desc="sortDesc"
                                :sort-direction="sortDirection" :busy="isLoading" hide-footer>

                                    <template #head(select)>
                                        <input type="checkbox" class="form-check-input" :checked="pageAllSelected" :aria-label="__('select_all', 'Select all')"
                                            @change="selected = togglePage(selected, (blogs || []).map(b => b.id), $event.target.checked)">
                                    </template>
                                    <template #cell(select)="row">
                                        <input type="checkbox" class="form-check-input" v-model="selected" :value="row.item.id" :aria-label="__('select', 'Select')">
                                    </template>
                                    <template #empty>
                                        <empty-state v-if="filtersActive" icon="search" compact :title="__('no_matches', 'No matches')"
                                            :text="__('no_matches_text', 'Nothing matches your search or filters.')">
                                            <button type="button" class="btn btn-outline-secondary btn-sm" @click="clearFilters">{{ __('clear_filters', 'Clear filters') }}</button>
                                        </empty-state>
                                        <empty-state v-else icon="journal-text" compact :title="__('no_blogs_yet', 'No blogs yet')"
                                            :text="__('no_blogs_yet_text', 'Write a blog post to share news, guides and offers with your customers.')"
                                            :action-label="$can('blog_create') ? __('add_blog') : ''" @action="openAddModal" />
                                    </template>

                                    <template #cell(image)="row">
                                        <img :src="row.item.image_url || $placeholderImage" class="blog-thumb" alt="" />
                                    </template>

                                    <template #cell(title)="row">
                                        <span class="blog-title">{{ row.item.title }}</span>
                                        <small v-if="row.item.slug" class="d-block text-muted">/{{ row.item.slug }}</small>
                                    </template>

                                    <template #cell(category)="row">
                                        <span v-if="row.item.category" class="blog-category-pill">{{ row.item.category.name }}</span>
                                        <span v-else>-</span>
                                    </template>

                                    <template #cell(status)="row">
                                        <span class='badge bg-success' v-if="row.item.status == 1">{{ __('active') }}</span>
                                        <span class='badge bg-danger' v-if="row.item.status == 0">{{ __('deactive')
                                        }}</span>
                                    </template>

                                    <template #cell(actions)="row">
                                        <row-actions :can-edit="$can('blog_update')" :can-delete="$can('blog_delete')"
                                            @edit="edit_record = row.item" @delete="deleteBlog(row.item)" />
                                    </template>
                            </data-table>

                            <table-pager v-model:current-page="currentPage" v-model:per-page="perPage"
                                :total-rows="totalRows" :page-options="pageOptions" />
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Create/Edit Blog Modal -->
        <b-modal v-model="create_new" :title="edit_record.id ? __('edit_blog') : __('add_blog')" size="xl"
            :no-footer="true" @hide="resetForm" id="blog-modal" no-trap>
            <form @submit.prevent="saveBlog" enctype="multipart/form-data" id="blog-form" novalidate>
                <form-draft-banner :draft="formDraft" @restore="restoreFormDraft" @discard="discardFormDraft" />

                <b-tabs v-model:index="activeLanguageTab" v-if="languages.length" :key="languagesKey">
                    <b-tab v-for="(lang, index) in languages" :key="lang.id">
                        <!-- TAB TITLE -->
                        <template #title>
                            <span :class="{ 'text-primary': lang.is_default }">
                                {{ lang.name }}
                            </span>
                        </template>

                        <!-- Translate buttons -->
                        <div class="my-3" v-if="lang.is_default && languages.length > 1">
                            <b-button size="sm" variant="outline-primary" class="mr-2" @click="translateEmpty(lang)"
                                v-b-tooltip.hover
                                :title="__('only_empty_fields_will_be_translated_existing_content_will_not_be_changed')"
                                :disabled="loadingEmpty">
                                <span v-if="!loadingEmpty">{{ __('translate_empty_fields') }}</span>
                                <b-spinner v-else small></b-spinner>
                            </b-button>
                            <b-button size="sm" variant="outline-danger" @click="translateOverwrite(lang)"
                                v-b-tooltip.hover
                                :title="__('all_fields_will_be_translated_and_existing_content_will_be_overwritten')"
                                :disabled="loadingOverwrite">
                                <span v-if="!loadingOverwrite">{{ __('translate_and_overwrite') }}</span>
                                <b-spinner v-else small></b-spinner>
                            </b-button>
                            <div v-if="translateSuccessMessage" class="text-success mt-2 font-weight-bold">
                                {{ translateSuccessMessage }}
                            </div>
                        </div>
                        <!-- Translate buttons END -->

                        <!-- Default Language Tab - Show All Fields -->
                        <template v-if="lang.is_default">
                            <!-- Basic Information Section -->
                            <div class="row">
                                <!-- Left Column -->
                                <div class="col-md-6">
                                    <!-- Title -->
                                    <div class="form-group">
                                        <label for="title">{{ __('title') }} <span class="text-danger">*</span></label>
                                        <input type="text" class="form-control" id="title"
                                            v-model="translations[lang.id].title" :placeholder="__('enter_blog_title')"
                                            @keyup="createSlug(lang.id)" required />
                                    </div>

                                    <!-- Category -->
                                    <div class="form-group">
                                        <label for="category_id">{{ __('category') }} <span
                                                class="text-danger">*</span></label>
                                        <AppSelect id="category_id" v-model="form.category_id" :placeholder="__('select_category')"
                                            :options="(translatedCategories || []).map(c => ({ id: c.id, name: c.name }))" />
                                    </div>

                                    <!-- Image (uses common file upload template) -->
                                    <div class="form-group">
                                        <label for="image">{{ __('image') }} <span class="text-danger"
                                                v-if="!edit_record.id || !form.image_url">*</span></label>
                                        <p class="text-muted small mb-2">
                                            {{ __('supported_formats') }}: JPG, PNG, GIF ({{ __('max_size') }}: 2MB)
                                        </p>
                                        <file-drop-zone id="image" v-model="form.image"
                                            accept="image/jpeg,image/png,image/jpg,image/gif,image/webp" :max-size="2"
                                            @change="setBlogImage" />
                                        <div class="row mt-2" v-if="form.image_url">
                                            <div class="col-12 col-sm-8">
                                                <img class="custom-imag blog-preview" :src="form.image_url"
                                                    :alt="__('image')" />
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Right Column -->
                                <div class="col-md-6">
                                    <!-- Slug -->
                                    <div class="form-group">
                                        <label for="slug">{{ __('slug') }} <span class="text-danger">*</span></label>
                                        <input type="text" class="form-control" id="slug" v-model="form.slug"
                                            :placeholder="__('enter_slug')" required />
                                    </div>

                                    <!-- Status -->
                                    <div class="form-group">
                                        <label>{{ __('status') }}</label>
                                        <div class="mt-1">
                                            <b-form-radio-group v-model="form.status" :options="[
                                                { text: __('deactivate'), 'value': 0 },
                                                { text: __('activate'), 'value': 1 },
                                            ]" buttons button-variant="outline-primary" required></b-form-radio-group>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Content Description Section -->
                            <div class="row">
                                <div class="col-md-12">
                                    <!-- Short Description with AI Button -->
                                    <div class="form-group">
                                        <label for="short_description">{{ __('short_description') }} <span
                                                class="text-danger">*</span></label>
                                        <div class="d-flex flex-column flex-sm-row align-items-stretch align-items-sm-start gap-2">
                                            <div class="flex-grow-1">
                                                <textarea class="form-control" id="short_description"
                                                    v-model="translations[lang.id].short_description" rows="3"
                                                    :placeholder="__('short_description')" required></textarea>
                                            </div>
                                            <div>
                                                <button type="button" class="btn btn-success" @click="generateWithAI"
                                                    :disabled="aiLoading" v-b-tooltip.hover :title="__('generate_with_ai', 'Generate with AI')">
                                                    <span v-if="aiLoading">
                                                        <i class="fa fa-spinner fa-spin"></i> {{ __('ai_generating_short', 'AI...') }}
                                                    </span>
                                                    <span v-else>
                                                        <i class="fa fa-magic"></i> {{ __('generate_with_ai') }}
                                                    </span>
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="row">
                                <div class="col-md-12">
                                    <!-- Description -->
                                    <div class="form-group">
                                        <label for="description">{{ __('description') }} <span
                                                class="text-danger">*</span></label>
                                        <rich-editor v-model="translations[lang.id].description"
                                            @update:model-value="updateDescriptionValidation"
                                            :placeholder="__('enter_blog_description')" />
                                        <input type="text" id="description_validation" v-model="descriptionValidation"
                                            class="form-control desc-validation-input"
                                            tabindex="-1" :aria-label="__('description_validation', 'Description validation')" required />
                                    </div>
                                </div>
                            </div>

                            <!-- Tags (default language tab: after description) -->
                            <div class="row">
                                <div class="col-md-12">
                                    <div class="form-group">
                                        <label for="tags" class="control-label">
                                            {{ __('tags') }} ( {{ __('these_tags_help_you_in_search_result') }} )
                                        </label>
                                        <AppSelect :key="'blog-tags-' + lang.id" :model-value="getTagIdsForLang(lang.id)"
                                            @update:model-value="setTagIdsForLang(lang.id, $event)" :placeholder="__('select_tags', 'Select Tags')"
                                            :options="getSelect2TagOptions(lang.id)" label-key="text" multiple taggable />

                                        <div v-if="getTagsOptionsForLang(lang.id).length === 0"
                                            class="text-muted small mt-1">{{
                                                __('no_tags_available', 'No tags available for this language.') }}</div>

                                    </div>
                                </div>
                            </div>

                            <!-- Meta Information Section -->
                            <div class="row">
                                <div class="col-md-12">
                                    <div class="form-group">
                                        <label for="meta_title">{{ __('meta_title') }}</label>
                                        <input type="text" class="form-control" id="meta_title"
                                            v-model="translations[lang.id].meta_title"
                                            :placeholder="__('enter_meta_title')" />
                                    </div>
                                </div>
                            </div>

                            <div class="row">
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label for="meta_keywords">{{ __('meta_keywords') }}</label>
                                        <textarea class="form-control" id="meta_keywords"
                                            v-model="translations[lang.id].meta_keywords" rows="3"
                                            :placeholder="__('enter_meta_keywords')"></textarea>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label for="meta_description">{{ __('meta_description') }}</label>
                                        <textarea class="form-control" id="meta_description"
                                            v-model="translations[lang.id].meta_description" rows="3"
                                            :placeholder="__('enter_meta_description')"></textarea>
                                    </div>
                                </div>
                            </div>
                        </template>

                        <!-- Other Language Tabs - Show Only Translatable Fields -->
                        <template v-else>
                            <div class="row">
                                <div class="col-md-12">
                                    <div class="form-group">
                                        <label for="title">{{ __('title') }}</label>
                                        <input type="text" class="form-control" id="title"
                                            v-model="translations[lang.id].title"
                                            :placeholder="__('enter_blog_title')" />
                                    </div>
                                </div>
                            </div>

                            <div class="row">
                                <div class="col-md-12">
                                    <div class="form-group">
                                        <label for="short_description">{{ __('short_description') }}</label>
                                        <textarea class="form-control" id="short_description"
                                            v-model="translations[lang.id].short_description" rows="3"
                                            :placeholder="__('short_description')"></textarea>
                                    </div>
                                </div>
                            </div>

                            <div class="row">
                                <div class="col-md-12">
                                    <div class="form-group">
                                        <label for="description">{{ __('description') }}</label>
                                        <rich-editor v-model="translations[lang.id].description" />
                                    </div>
                                </div>
                            </div>

                            <!-- Tags (other language tabs: after description) -->
                            <div class="row">
                                <div class="col-md-12">
                                    <div class="form-group">
                                        <label for="tags" class="control-label">
                                            {{ __('tags') }} ( {{ __('these_tags_help_you_in_search_result') }} )
                                        </label>
                                        <AppSelect :key="'blog-tags-' + lang.id" :model-value="getTagIdsForLang(lang.id)"
                                            @update:model-value="setTagIdsForLang(lang.id, $event)" :placeholder="__('select_tags', 'Select Tags')"
                                            :options="getSelect2TagOptions(lang.id)" label-key="text" multiple taggable />
                                        <div v-if="getTagsOptionsForLang(lang.id).length === 0"
                                            class="text-muted small mt-1">{{ __('no_tags_available', 'No tags available for this language.') }}</div>
                                    </div>
                                </div>
                            </div>

                            <div class="row">
                                <div class="col-md-12">
                                    <div class="form-group">
                                        <label for="meta_title">{{ __('meta_title') }}</label>
                                        <input type="text" class="form-control" id="meta_title"
                                            v-model="translations[lang.id].meta_title"
                                            :placeholder="__('enter_meta_title')" />
                                    </div>
                                </div>
                            </div>

                            <div class="row">
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label for="meta_keywords">{{ __('meta_keywords') }}</label>
                                        <textarea class="form-control" id="meta_keywords"
                                            v-model="translations[lang.id].meta_keywords" rows="3"
                                            :placeholder="__('enter_meta_keywords')"></textarea>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label for="meta_description">{{ __('meta_description') }}</label>
                                        <textarea class="form-control" id="meta_description"
                                            v-model="translations[lang.id].meta_description" rows="3"
                                            :placeholder="__('enter_meta_description')"></textarea>
                                    </div>
                                </div>
                            </div>
                        </template>
                    </b-tab>
                </b-tabs>

                <div class="d-flex justify-content-end gap-2 pt-3 mt-2 border-top modal-form-actions">
                    <button type="button" class="btn btn-outline-secondary" @click="create_new = false; resetForm()">{{
                        __('cancel')
                    }}</button>
                    <button type="submit" class="btn btn-primary" :disabled="isSubmitting">
                        <span v-if="isSubmitting">{{ __('saving') }}...</span>
                        <span v-else>{{ __('save') }}</span>
                    </button>
                </div>
            </form>
        </b-modal>
    </div>
</template>

<script>
import axios from 'axios';
import TranslationHelper from '../../mixins/TranslationHelper.js';
import ViewModeMixin from '../../mixins/ViewModeMixin';
import FormDraft from '../../utils/formDraft.js';
import FormDraftBanner from '../../components/FormDraftBanner.vue';
import { runBulk, togglePage } from '../../utils/panelBulk';
import { undoableDelete } from '../../utils/undoDelete';

export default {
    mixins: [TranslationHelper, ViewModeMixin, FormDraft],
    components: { FormDraftBanner },
    name: 'Blogs',
    data() {

        return {
            languages: [],
            activeLanguageTab: 0,
            languagesKey: 0,
            blogs: [],
            categories: [],
            create_new: false,
            edit_record: {},
            aiLoading: false,
            aiPrompt: '',
            form: {
                title: '',
                slug: '',
                category_id: '',
                image: null,
                image_url: '',
                description: '',
                short_description: '',
                meta_title: '',
                // meta_keywords: '',
                // meta_description: '',
                status: 1,
                translations: {},
                currentLanguageId: null,
                activeLanguages: []
            },
            tags: [],
            /** Tags per language so dropdown options are ready when switching tabs: { [languageId]: [{ id, name }] } */
            tagsByLanguage: {},
            /** Tag IDs per language: { [languageId]: ['1','2'] } so each tab keeps its own selection */
            tagIdsByLanguage: {},
            isLoading: false,
            isSubmitting: false,
            filter: '',
            filterOn: ['title', 'description'],
            sortBy: 'id',
            sortDesc: true,
            sortDirection: 'desc',
            selectedCategory: '',
            fields: [
                { key: 'id', label: __('id'), sortable: true, class: 'text-center' },
                { key: 'image', label: __('image'), class: 'text-center' },
                { key: 'title', label: __('title'), sortable: true, class: 'text-center' },
                { key: 'category', label: __('category'), class: 'text-center' },
                { key: 'status', label: __('status'), class: 'text-center' },
                { key: 'actions', label: __('actions'), class: 'text-center' }
            ],
            perPage: 10,
            currentPage: 1,
            // getBlogs() loads one page from the API (limit/page), so the grid shows the array as is
            serverPagination: true,
            totalRows: 0,
            pageOptions: [5, 10, 15, 20, 25, 50, 100],
            descriptionValidation: '',
            translations: {},
            translatableFields: ['title', 'short_description', 'description', 'meta_title', 'meta_keywords', 'meta_description'],
            translateSuccessMessage: '',
            loadingEmpty: false,
            loadingOverwrite: false,
            selected: [],
            bulkBusy: false,
        }
    },
    computed: {
        defaultLanguageId() {
            const d = this.languages.find(l => l.is_default);
            return d ? d.id : null;
        },
        pageStart() {
            if (this.totalRows === 0) return 0;
            return (this.currentPage - 1) * this.perPage + 1;
        },
        pageEnd() {
            return Math.min(this.currentPage * this.perPage, this.totalRows);
        },
        translatedCategories() {
            if (!this.currentLanguageId || !Array.isArray(this.categories)) {
                return this.categories;
            }

            return this.categories.map(cat => {
                const c = { ...cat };

                if (Array.isArray(cat.translations)) {
                    const tr = cat.translations.find(
                        t => t.language_id === this.currentLanguageId
                    );

                    if (tr?.name?.trim()) {
                        c.name = tr.name;
                    }
                }

                return c;
            });
        },

        // Grid view rows: translatedBlogs with the list view's search (title/description) + sort applied
        // The API already searched (title, text ...), so the grid only sorts the page it returned.
        gridBlogs() {
            return this.gridSort(Array.isArray(this.translatedBlogs) ? this.translatedBlogs : []);
        },
        canBulk() {
            return this.$can('blog_update') || this.$can('blog_delete');
        },
        visibleFields() {
            return this.canBulk ? [{ key: 'select', label: '', class: 'text-center' }, ...this.fields] : this.fields;
        },
        pageAllSelected() {
            const rows = Array.isArray(this.blogs) ? this.blogs : [];
            return rows.length > 0 && rows.every(b => this.selected.includes(b.id));
        },
        filtersActive() {
            return !!((this.filter && String(this.filter).trim()) || this.selectedCategory);
        },
        translatedBlogs() {
            if (!this.currentLanguageId || !Array.isArray(this.blogs)) {
                return this.blogs;
            }

            return this.blogs.map(blog => {
                const translatedBlog = { ...blog };

                // Translate blog fields
                if (Array.isArray(blog.translations)) {
                    const tr = blog.translations.find(
                        t => t.language_id === this.currentLanguageId
                    );
                    if (tr?.title) translatedBlog.title = tr.title;
                }

                // Attach translated category name
                if (blog.category) {
                    const catTr = blog.category.translations?.find(
                        t => t.language_id === this.currentLanguageId
                    );
                    translatedBlog.category = {
                        ...blog.category,
                        name: catTr?.name || blog.category.name || '-'
                    };
                }

                return translatedBlog;
            });
        },


        /** Select2 settings for tags dropdown. No dropdownParent: with one set to a scrollable
         * container (modal body), select2 computes the dropdown's position from the container's
         * un-scrolled top instead of its actual scroll position, landing the dropdown far from the
         * field once the modal is scrolled. Default body-append + the global z-index override
         * below keeps it above the modal without that bug. */
        tagSelectSettings() {
            return {
                tags: true,
                multiple: true,
                width: '100%',
                tokenSeparators: [',', ';'],
                placeholder: __('select_tags')
            };
        }
    },
    mounted() {
        this.getLanguages();
        this.fetchActiveLanguages().then(() => {
            this.getBlogs();
            this.getCategories();
        });

        this.getTags();
    },
    methods: {
        /*--------------------generateWithAI------------------------*/
        async generateWithAI() {
            // Get title from default language
            const defaultLang = this.languages.find(l => l.is_default);
            if (!defaultLang) {
                this.showError(__('default_language_not_found'));
                return;
            }

            const defaultTitle = this.translations[defaultLang.id]?.title || '';
            if (!defaultTitle) {
                this.showError(__('please_fill_default_language_required_fields'));
                return;
            }

            this.aiLoading = true;

            try {
                const response = await axios.post(this.$apiUrl + '/google_gemini', {
                    title: defaultTitle,
                    source: 'web'
                });

                if (response.data.status === 1) {
                    const data = response.data.data;

                    // Update default language translations
                    if (data.title) {
                        this.translations[defaultLang.id]['title'] = data.title;
                    }
                    if (data.short_description) {
                        this.translations[defaultLang.id]['short_description'] = data.short_description;
                    }
                    if (data.description) {
                        this.translations[defaultLang.id]['description'] = data.description;
                    }

                    // Create slug from default language title
                    this.createSlug(defaultLang.id);
                    this.updateDescriptionValidation();
                } else {
                    this.showError(response.data.message || __('ai_generation_failed', 'AI generation failed'));
                }

            } catch (e) {
                this.showError(__('ai_generation_failed', 'AI generation failed'));
            } finally {
                this.aiLoading = false;
            }
        },


        // Get category name helper method
        getCategoryName(categoryId) {
            const category = this.translatedCategories.find(cat => cat.id === categoryId);
            return category ? category.name : '';
        },

        // Fetch active languages
        async fetchActiveLanguages() {
            try {
                const res = await axios.get(this.$apiUrl + '/active_languages');

                if (res.data.status === 1 && Array.isArray(res.data.data)) {
                    this.activeLanguages = res.data.data;

                    const appLocale = window.appLocale || 'en';

                    const currentLang = this.activeLanguages.find(
                        l => l.code === appLocale
                    );

                    if (currentLang) {
                        this.currentLanguageId = currentLang.id;
                    } else {
                        const def = this.activeLanguages.find(l => l.is_default === 1);
                        if (def) this.currentLanguageId = def.id;
                    }
                }
            } catch (e) {
                console.error('Language load failed', e);
            }
        },

        // Initialize translations for all languages
        initTranslations() {
            this.translations = {};
            this.languages.forEach(lang => {
                this.translations[lang.id] = {
                    title: '',
                    description: '',
                    short_description: '',
                    meta_title: '',
                    meta_keywords: '',
                    meta_description: ''
                };
            });
        },

        // Unsaved draft of the blog form (utils/formDraft.js). Text fields only: not the image, not the tags (loaded later).
        formDraftKey() {
            return 'blog:' + ((this.edit_record && this.edit_record.id) || 'new');
        },
        formDraftRecordTime() {
            return this.edit_record && this.edit_record.updated_at;
        },
        formDraftValues() {
            return {
                slug: this.form.slug,
                category_id: this.form.category_id,
                status: this.form.status,
                translations: this.translations,
            };
        },
        applyFormDraft(v) {
            ['slug', 'category_id', 'status'].forEach(k => { if (v[k] !== undefined) this.form[k] = v[k]; });
            if (v.translations && typeof v.translations === 'object') {
                Object.keys(v.translations).forEach(id => {
                    if (this.translations[id] && v.translations[id]) {
                        this.translations[id] = { ...this.translations[id], ...v.translations[id] };
                    }
                });
                this.languagesKey++; // re-render the tabs (editors) with the restored text
                this.$nextTick(() => { this.updateDescriptionValidation(); });
            }
        },

        // Open add modal - reset form and initialize translations
        openAddModal() {
            this.resetForm();
            this.initTranslations();
            this.initTagIdsByLanguage();
            this.activeLanguageTab = 0;
            this.languagesKey++;
            this.create_new = true;
            this.$nextTick(() => {
                this.getAllTagsForModal();
                this.loadTagIdsFromSession();
            });
        },

        // Get all blogs
        async getBlogs() {
            this.isLoading = true;
            try {
                const params = {
                    limit: this.perPage,
                    page: this.currentPage
                };

                if (this.selectedCategory) {
                    params.category_id = this.selectedCategory;
                }
                // Searched on the server (all pages), not only in the loaded page.
                if (this.filter && String(this.filter).trim()) {
                    params.search = String(this.filter).trim();
                }

                const response = await axios.post(
                    this.$apiUrl + '/blogs',
                    params
                );

                if (response.data.status === 1) {
                    this.blogs = response.data.data;
                    this.totalRows = response.data.total;
                } else {
                    this.showError(response.data.message);
                }
            } catch (error) {
                this.showError(__('something_went_wrong'));
            } finally {
                this.isLoading = false;
            }
        },

        async getLanguages() {
            try {
                const res = await axios.get(this.$apiUrl + '/active_languages');
                if (res.data.status === 1) {
                    this.languages = res.data.data;
                    this.initTranslations();
                }
            } catch (e) {
                console.error('Error loading languages', e);
            }
        },

        async getCategories() {
            const res = await axios.get(this.$apiUrl + '/blog_categories/dropdown');
            if (res.data.status === 1) {
                this.categories = res.data.data;
            }
        },
        /** Fetch tags for one language (used when modal is closed, e.g. list view). */
        async getTags(languageId) {
            try {
                const lid = languageId ?? this.languages[this.activeLanguageTab]?.id ?? this.currentLanguageId ?? null;
                const url = lid ? `${this.$apiUrl}/blog_tags?language_id=${lid}` : `${this.$apiUrl}/blog_tags`;
                const response = await axios.get(url);
                if (response.data.status === 1) {
                    this.tags = response.data.data;
                }
            } catch (error) {
                console.error('Error fetching blog tags:', error);
            }
        },
        /** Load all tags and group by language_id so every tab has options ready and selection persists when switching tabs */
        async getAllTagsForModal() {
            if (!this.languages.length) return;
            try {
                const res = await axios.get(`${this.$apiUrl}/blog_tags?all=1`);
                if (res.data.status !== 1 || !Array.isArray(res.data.data)) return;
                const byLang = {};
                this.languages.forEach(lang => {
                    byLang[lang.id] = res.data.data.filter(t => t.language_id === lang.id);
                });
                this.tagsByLanguage = byLang;
            } catch (e) {
                console.error('Error fetching all tags for modal:', e);
            }
        },
        /** Options for one language (for Tags multi-select). Returns { value, text } for b-form-select. */
        getTagsOptionsForLang(langId) {
            if (!langId) return [];
            const list = (this.create_new && this.tagsByLanguage[langId]) ? this.tagsByLanguage[langId] : this.tags;
            const baseOptions = list.length ? list.map(tag => ({ value: String(tag.id), text: tag?.name ?? String(tag.id) })) : [];
            if (!this.create_new) return baseOptions;
            const selectedIds = this.getTagIdsForLang(langId);
            const existingIds = new Set(baseOptions.map(o => o.value));
            selectedIds.forEach(sid => {
                const id = String(sid);
                if (id && !existingIds.has(id)) {
                    existingIds.add(id);
                    baseOptions.push({ value: id, text: id });
                }
            });
            return baseOptions;
        },
        /** Options for Select2: same as getTagsOptionsForLang but with { id, text } (Select2 expects id, not value). Shows only tags for this language tab. */
        getSelect2TagOptions(langId) {
            return this.getTagsOptionsForLang(langId).map(o => ({ id: o.value, text: o.text }));
        },
        /** Get tag IDs for one language (for Select2 :value). Each tab has its own list. */
        getTagIdsForLang(langId) {
            const list = this.tagIdsByLanguage[langId];
            if (Array.isArray(list)) return list;
            if (list != null && list !== '') return [].concat(list);
            return [];
        },
        /** Set tag IDs for one language (for Select2 @input). Keeps selections separate per tab; persists to sessionStorage. */
        setTagIdsForLang(langId, value) {
            const arr = Array.isArray(value) ? value : (value ? [value] : []);
            const trimmed = arr.map(id => id != null ? String(id).trim() : '').filter(Boolean);
            if (trimmed.length === 0) {
                const currentLangId = this.languages[this.activeLanguageTab]?.id;
                if (currentLangId !== langId) return;
            }
            this.tagIdsByLanguage[langId] = trimmed;
            this.saveTagIdsToSession();
        },
        /** Init tag IDs per language so each tab has its own array. */
        initTagIdsByLanguage() {
            this.tagIdsByLanguage = {};
            this.languages.forEach(lang => {
                this.tagIdsByLanguage[lang.id] = [];
            });
        },
        /** SessionStorage key for tag selections (add vs edit so they don't mix). */
        getBlogTagsSessionKey() {
            return (this.edit_record && this.edit_record.id) ? `blog_form_tag_ids_${this.edit_record.id}` : 'blog_form_tag_ids_new';
        },
        /** Persist current tag selections to sessionStorage so they survive tab switches. */
        saveTagIdsToSession() {
            if (!this.create_new) return;
            try {
                const key = this.getBlogTagsSessionKey();
                sessionStorage.setItem(key, JSON.stringify(this.tagIdsByLanguage));
            } catch (e) { /* ignore */ }
        },
        /** Restore tag selections from sessionStorage (e.g. after tab switch). */
        loadTagIdsFromSession() {
            if (!this.create_new || !this.languages.length) return;
            try {
                const key = this.getBlogTagsSessionKey();
                const raw = sessionStorage.getItem(key);
                if (!raw) return;
                const parsed = JSON.parse(raw);
                if (parsed && typeof parsed === 'object') {
                    this.languages.forEach(lang => {
                        const val = parsed[lang.id] ?? parsed[String(lang.id)];
                        if (Array.isArray(val)) {
                            this.tagIdsByLanguage[lang.id] = val.map(id => String(id));
                        }
                    });
                }
            } catch (e) { /* ignore */ }
        },
        /** Clear sessionStorage for tag selections (after save or reset). */
        clearTagIdsSession() {
            try {
                sessionStorage.removeItem('blog_form_tag_ids_new');
                if (this.edit_record && this.edit_record.id) {
                    sessionStorage.removeItem(`blog_form_tag_ids_${this.edit_record.id}`);
                }
            } catch (e) { /* ignore */ }
        },

        // Type and size (JPEG/PNG/GIF/WEBP, 2 MB) are checked by <file-drop-zone>.
        setBlogImage(file) {
            if (!file) return;
            this.form.image = file;
            this.form.image_url = URL.createObjectURL(file);
        },

        switchToDefaultLanguageTab() {
            const defaultLangIndex = this.languages.findIndex(lang => lang.id === this.defaultLanguageId);
            if (defaultLangIndex !== -1) {
                this.showError(__('please_fill_default_language_required_fields'));
                this.activeLanguageTab = defaultLangIndex;
            }
        },

        async saveBlog(event) {
            this.updateDescriptionValidation();

            // Validate required fields for default language
            const defaultLang = this.languages.find(l => l.is_default);
            if (defaultLang) {
                const defaultTranslation = this.translations[defaultLang.id];

                // Validate title
                if (!defaultTranslation?.title || !defaultTranslation.title.trim()) {
                    this.showError(__('please_fill_default_language_required_fields'));
                    // this.activeLanguageTab = this.languages.findIndex(l => l.is_default);
                    this.switchToDefaultLanguageTab();
                    return;
                }

                // Validate short description
                if (!defaultTranslation?.short_description || !defaultTranslation.short_description.trim()) {
                    this.showError(__('please_fill_default_language_required_fields'));
                    this.activeLanguageTab = this.languages.findIndex(l => l.is_default);
                    return;
                }

                // Validate description (strip HTML tags for validation)
                const descriptionText = (defaultTranslation?.description || '').replace(/<[^>]*>/g, '').trim();
                if (!descriptionText) {
                    this.showError(__('please_fill_default_language_required_fields'));
                    this.activeLanguageTab = this.languages.findIndex(l => l.is_default);
                    return;
                }
            }

            const formEl = event.target;
            if (!formEl.checkValidity()) {
                const firstInvalid = formEl.querySelector(':invalid');
                if (firstInvalid) {
                    firstInvalid.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    setTimeout(() => {
                        firstInvalid.focus();
                        firstInvalid.reportValidity();
                    }, 100);
                } else {
                    formEl.reportValidity();
                }
                return;
            }

            this.isSubmitting = true;

            try {
                const formData = new FormData();

                // Get default language translation for main blog fields
                const defaultLang = this.languages.find(l => l.is_default);
                const defaultTranslation = defaultLang ? this.translations[defaultLang.id] : null;

                // Basic fields
                formData.append('slug', this.form.slug);
                formData.append('category_id', this.form.category_id);
                formData.append('status', this.form.status);

                // Image
                if (this.form.image) {
                    formData.append('image', this.form.image);
                }

                // Tags: send per-language so backend can create new tags with correct language_id
                this.languages.forEach(lang => {
                    const ids = this.getTagIdsForLang(lang.id);
                    const str = Array.isArray(ids) ? ids.filter(Boolean).map(String).join(',') : (ids || '');
                    if (str) formData.append(`tag_ids_by_language[${lang.id}]`, str);
                });
                // Every tag removed while editing: send an empty list, otherwise the old tags were kept.
                if (this.edit_record.id && !this.languages.some(lang => formData.has(`tag_ids_by_language[${lang.id}]`))) {
                    formData.append('tag_ids', '');
                }

                // Send only translations that have actual data (not empty)
                // This prevents storing empty translation records
                Object.keys(this.translations).forEach(langId => {
                    const tr = this.translations[langId];

                    // Check if translation has any meaningful data
                    const hasData = (tr.title && tr.title.trim() !== '') ||
                        (tr.description && tr.description.trim() !== '') ||
                        (tr.short_description && tr.short_description.trim() !== '') ||
                        (tr.meta_title && tr.meta_title.trim() !== '') ||
                        (tr.meta_keywords && tr.meta_keywords.trim() !== '') ||
                        (tr.meta_description && tr.meta_description.trim() !== '');

                    // Only send translations that have data
                    if (hasData) {
                        formData.append(`translations[${langId}][title]`, tr.title || '');
                        formData.append(`translations[${langId}][description]`, tr.description || '');
                        formData.append(`translations[${langId}][short_description]`, tr.short_description || '');
                        formData.append(`translations[${langId}][meta_title]`, tr.meta_title || '');
                        formData.append(`translations[${langId}][meta_keywords]`, tr.meta_keywords || '');
                        formData.append(`translations[${langId}][meta_description]`, tr.meta_description || '');
                    }
                });

                let response;
                if (this.edit_record.id) {
                    response = await axios.post(
                        `${this.$apiUrl}/blogs/update/${this.edit_record.id}`,
                        formData,
                        { headers: { 'Content-Type': 'multipart/form-data' } }
                    );
                } else {
                    response = await axios.post(
                        `${this.$apiUrl}/blogs/save`,
                        formData,
                        { headers: { 'Content-Type': 'multipart/form-data' } }
                    );
                }

                if (response.data.status === 1) {
                    this.clearFormDraft();
                    this.showMessage('success', response.data.message);
                    this.create_new = false;
                    this.resetForm();
                    this.getBlogs();
                    this.getAllTagsForModal();
                } else {
                    this.showError(response.data.message);
                }

            } catch (error) {
                this.showError(__('something_went_wrong'));
            } finally {
                this.isSubmitting = false;
            }
        },

        togglePage,
        // A new search starts on page 1 (the page watcher reloads when not on page 1).
        onSearch() {
            if (this.currentPage !== 1) this.currentPage = 1;
            else this.getBlogs();
        },
        clearFilters() {
            this.filter = '';
            this.selectedCategory = '';
            this.onSearch();
        },
        // One blog: hidden at once with an Undo toast, then deleted (with its cover and embedded images).
        deleteBlog(item) {
            undoableDelete({
                message: this.__('blog_deleted', 'Blog deleted') + (item.title ? ': ' + item.title : ''),
                hide: () => {
                    this.blogs = (this.blogs || []).filter(b => b.id !== item.id);
                    this.selected = this.selected.filter(id => id !== item.id);
                },
                restore: () => this.getBlogs(),
                commit: () => axios.post(this.$apiUrl + '/blogs/delete/' + item.id, {}),
            }).then(done => { if (done) this.getBlogs(); });
        },
        bulkStatus(status) {
            this.bulkBusy = true;
            runBulk(this, {
                url: '/blogs/bulk_status', ids: this.selected, payload: { status },
                text: (status ? this.__('activate_selected_blogs', 'Activate :count blogs?') : this.__('deactivate_selected_blogs', 'Deactivate :count blogs? They are hidden on the website.')).replace(':count', this.selected.length),
            }).then(changed => {
                if (changed) { this.selected = []; this.getBlogs(); }
            }).finally(() => { this.bulkBusy = false; });
        },
        // Permanent, so it keeps a confirmation (cover and embedded images go too, unless other content uses them).
        bulkDelete() {
            this.bulkBusy = true;
            runBulk(this, {
                url: '/blogs/bulk_delete', ids: this.selected, danger: true,
                title: this.__('delete_selected_blogs_title', 'Delete :count blogs?').replace(':count', this.selected.length),
                text: this.__('delete_selected_blogs_text', 'The blogs are deleted permanently with their translations and images (images other content still uses are kept).'),
                confirmLabel: this.__('delete_permanently', 'Delete permanently'),
            }).then(changed => {
                if (changed) { this.selected = []; this.getBlogs(); }
            }).finally(() => { this.bulkBusy = false; });
        },

        resetForm() {
            this.clearTagIdsSession();
            this.form = {
                title: '',
                slug: '',
                category_id: '',
                image: null,
                image_url: '',
                description: '',
                short_description: '',
                meta_title: '',
                meta_keywords: '',
                meta_description: '',
                status: 1
            };
            this.edit_record = {};
            this.tagIdsByLanguage = {};
            this.descriptionValidation = '';
            this.initTranslations();
            if (this.languages.length) this.initTagIdsByLanguage();
        },

        // Create slug from title (for default language only)
        createSlug(langId) {
            // Only create slug from default language title
            if (langId) {
                const defaultLang = this.languages.find(l => l.is_default);
                if (defaultLang && defaultLang.id === langId) {
                    const title = this.translations[langId]?.title || '';
                    if (title !== "") {
                        let slug = title.toLowerCase()
                            .replace(/[^\w ]+/g, '')
                            .replace(/ +/g, '-');
                        this.form.slug = slug;
                    }
                }
            } else {
                // Fallback for old code that doesn't pass langId
                const defaultLang = this.languages.find(l => l.is_default);
                if (defaultLang && this.translations[defaultLang.id]?.title) {
                    const title = this.translations[defaultLang.id].title;
                    if (title !== "") {
                        let slug = title.toLowerCase()
                            .replace(/[^\w ]+/g, '')
                            .replace(/ +/g, '-');
                        this.form.slug = slug;
                    }
                }
            }
        },

        updateDescriptionValidation() {
            const defaultLang = this.languages.find(l => l.is_default);
            if (!defaultLang) return;

            const html = this.translations[defaultLang.id]?.description || '';
            this.descriptionValidation = html.replace(/<[^>]*>/g, '').trim();
        },
        normalizeTagIds(tagValue) {
            if (Array.isArray(tagValue)) {
                return tagValue
                    .map(tagId => {
                        if (tagId === null || tagId === undefined) {
                            return '';
                        }
                        return tagId.toString().trim();
                    })
                    .filter(tagId => tagId !== '');
            }

            if (typeof tagValue === 'string') {
                return tagValue
                    .split(',')
                    .map(tagId => tagId.trim())
                    .filter(tagId => tagId !== '');
            }

            return [];
        }
    },
    watch: {
        // Draft autosave while the blog form is open
        create_new(open) {
            if (open) {
                this.$nextTick(() => this.startFormDraft());
            } else {
                this.stopFormDraft();
            }
        },
        edit_record: {
            handler(newVal) {
                if (!newVal.id) return;

                this.form = {
                    slug: newVal.slug || '',
                    category_id: newVal.category_id || '',
                    status: newVal.status,
                    image: null,
                    image_url: newVal.image_url || ''
                };

                this.initTranslations();
                this.initTagIdsByLanguage();

                // Populate tags per language: fetch all tags, group by language for dropdown, and split blog.tags into each tab
                axios.get(`${this.$apiUrl}/blog_tags?all=1`).then(res => {
                    if (res.data.status === 1 && Array.isArray(res.data.data)) {
                        const allTags = res.data.data;
                        const byLang = {};
                        this.languages.forEach(lang => {
                            byLang[lang.id] = allTags.filter(t => t.language_id === lang.id);
                        });
                        this.tagsByLanguage = byLang;
                        if (newVal.tags && newVal.tags.trim()) {
                            const idToLang = {};
                            allTags.forEach(t => { idToLang[String(t.id)] = t.language_id; });
                            const blogTagIds = newVal.tags.split(',').map(id => id.trim()).filter(Boolean);
                            blogTagIds.forEach(tid => {
                                const langId = idToLang[String(tid)];
                                if (langId != null) {
                                    const list = this.getTagIdsForLang(langId);
                                    const sid = String(tid);
                                    if (!list.includes(sid)) this.setTagIdsForLang(langId, list.concat(sid));
                                }
                            });
                        }
                        this.saveTagIdsToSession();
                    }
                }).catch(() => { });

                // Tab switch watcher will restore from session when user changes tabs

                // Get default language for fallback
                const defaultLang = this.languages.find(l => l.is_default);

                // Load translations from API response - only populate languages that have translations
                if (Array.isArray(newVal.translations) && newVal.translations.length > 0) {
                    newVal.translations.forEach(tr => {
                        if (this.translations[tr.language_id]) {
                            // Only populate if translation has data
                            const hasData = (tr.title && tr.title.trim() !== '') ||
                                (tr.description && tr.description.trim() !== '') ||
                                (tr.short_description && tr.short_description.trim() !== '');

                            if (hasData) {
                                this.translations[tr.language_id] = {
                                    title: tr.title || '',
                                    description: tr.description || '',
                                    short_description: tr.short_description || '',
                                    meta_title: tr.meta_title || '',
                                    meta_keywords: tr.meta_keywords || '',
                                    meta_description: tr.meta_description || ''
                                };
                            }
                        }
                    });
                }

                // Apply fallback only for default language if no translation exists
                // Other languages will remain empty if no translation exists
                if (defaultLang) {
                    const defaultTranslation = this.translations[defaultLang.id];

                    // Check if default language translation is missing or empty
                    const isMissing = !defaultTranslation ||
                        (!defaultTranslation.title && !defaultTranslation.description && !defaultTranslation.short_description);

                    if (isMissing) {
                        // Use main table data as fallback only for default language
                        this.translations[defaultLang.id] = {
                            title: newVal.title || '',
                            description: newVal.description || '',
                            short_description: newVal.short_description || '',
                            meta_title: newVal.meta_title || '',
                            meta_keywords: newVal.meta_keywords || '',
                            meta_description: newVal.meta_description || ''
                        };
                    } else {
                        // Fill in any empty fields in default language translation with main table data
                        this.translations[defaultLang.id] = {
                            title: defaultTranslation.title || newVal.title || '',
                            description: defaultTranslation.description || newVal.description || '',
                            short_description: defaultTranslation.short_description || newVal.short_description || '',
                            meta_title: defaultTranslation.meta_title || newVal.meta_title || '',
                            meta_keywords: defaultTranslation.meta_keywords || newVal.meta_keywords || '',
                            meta_description: defaultTranslation.meta_description || newVal.meta_description || ''
                        };
                    }
                }

                this.create_new = true;
                this.activeLanguageTab = 0;
                this.languagesKey++;
                this.$nextTick(() => { this.updateDescriptionValidation(); });
            },
            deep: true
        },
        activeLanguageTab() {
            if (this.create_new && this.languages.length) {
                this.saveTagIdsToSession();
                this.loadTagIdsFromSession();
            }
        },
        currentPage() {
            this.getBlogs();
        },

        perPage() {
            this.currentPage = 1;
            this.getBlogs();
        }
    }
}
</script>

<style scoped>
/* Invisible input that only carries the description "required" validation */
.desc-validation-input {
    height: 2px;
    min-height: 0 !important; /* global inputs are 40px tall */
    padding: 0;
    margin-top: 2px;
    border: 0;
    font-size: 1px;
    line-height: 2px;
    opacity: 0;
}

.blog-thumb {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 72px;
    aspect-ratio: 16 / 10;
    height: auto;
    object-fit: cover;
    border-radius: var(--ui-radius) !important;
    border: 1px solid var(--ui-border);
    background: var(--ui-surface-muted);
    vertical-align: middle;
}

.blog-thumb-empty {
    color: var(--ui-text-subtle);
    font-size: 16px !important;
}

.blog-title {
    font-weight: 700;
    color: var(--ui-heading);
}

.blog-category-pill {
    display: inline-block;
    padding: 3px 10px;
    font-size: 11px !important;
    font-weight: 600;
    white-space: nowrap;
    color: var(--theme-primary-700);
    background: var(--ui-primary-soft);
    border: 1px solid color-mix(in srgb, var(--theme-primary-500) 25%, transparent);
    border-radius: var(--ui-radius-sm);
}

.blog-preview {
    display: block;
    width: 100%;
    aspect-ratio: 16 / 10;
    height: auto;
    object-fit: cover;
    border-radius: var(--ui-radius-lg);
    border: 1px solid var(--ui-border);
    background: var(--ui-surface-muted);
}

.modal-form-actions {
    border-color: var(--ui-border) !important;
}
</style>
