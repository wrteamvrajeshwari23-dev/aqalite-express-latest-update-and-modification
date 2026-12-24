<template>
    <div>
        <div>
            <page-header :title="__('frequently_asked_questions')" />
            <section class="section">
                <div class="card figma-main-section-card">
                    <div class="card-body p-0">
                        <div
                            class="d-flex justify-content-between align-items-center flex-wrap gap-2 figma-action-bar-row">
                            <div class="flex-grow-1">
                                <search-box v-model="filter" type="search" />
                            </div>
                            <div class="d-flex gap-2">
                                <button class="btn btn-figma-columns d-flex align-items-center gap-2" @click="getFaqs()"
                                    v-b-tooltip.hover :title="__('refresh')">
                                    <i class="fa fa-refresh"></i>
                                    <span>{{ __('refresh') }}</span>
                                </button>
                                <button class="btn btn-figma-filter d-flex align-items-center gap-2"
                                    @click="create_new = true" v-if="$can('faq_create')">
                                    <i class="fa fa-plus"></i>
                                    <span>{{ __('add') }}</span>
                                </button>
                            </div>
                        </div>

                        <data-table :items="translatedFaqs" :fields="fields" local-paging
                                v-model:current-page="currentPage" v-model:per-page="perPage"
                                :total-rows="totalRows" :page-options="pageOptions"
                                :filter="filter" :filter-included-fields="filterOn" @filtered="rows => { totalRows = rows.length; currentPage = 1; }"
                                v-model:sort-by="sortBy" v-model:sort-desc="sortDesc" :sort-direction="sortDirection"
                                :busy="isLoading">
                                <template #head()="data">
                                    <span class="figma-th">{{ data.label }}</span>
                                </template>
                                <template #cell(faqs)="row">
                                    <a href="javascript:void(0)" class="faq-question">{{ row.item.question }}</a>
                                    <div class="faq-answer">
                                        <p class="mb-0"
                                            v-if="!shouldTruncate(row.item.answer) || expandedFaqs[row.item.id]">
                                            {{ row.item.answer }}
                                        </p>
                                        <p class="mb-0" v-else>
                                            {{ getTruncatedText(row.item.answer) }}
                                        </p>
                                        <!-- View More/Less Link -->
                                        <a v-if="shouldTruncate(row.item.answer)"
                                            @click="toggleFaqExpansion(row.item.id)" href="javascript:void(0)"
                                            class="faq-toggle">
                                            {{ expandedFaqs[row.item.id] ? __('view_less') : __('view_more') }}
                                        </a>
                                    </div>
                                </template>
                                <template #cell(actions)="row">
                                    <row-actions :can-edit="$can('faq_update')" :can-delete="$can('faq_delete')"
                                        @edit="edit_record = row.item" @delete="deleteSocialMedia(row.index, row.item.id)" />
                                </template>
                        </data-table>
                    </div>
                </div>
            </section>
        </div>
        <!-- Add / Edit -->
        <app-edit-record v-if="create_new || edit_record" :record="edit_record"
            @modalClose="hideModal()"></app-edit-record>
    </div>
</template>
<script>
import EditRecord from './Edit';
import axios from "axios";

export default {
    components: {
        'app-edit-record': EditRecord,
    },
    data: function () {
        return {
            fields: [
                { key: 'faqs', label: __('frequently_asked_questions'), sortable: true, class: 'faq-cell' },
                { key: 'actions', label: __('actions'), class: 'faq-actions-cell' }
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

            isLoading: true, // until the first load finishes: skeleton instead of "no records"
            sectionStyle: 'style_1',
            max_visible_units: 12,
            max_col_in_single_row: 3,
            create_new: null,
            edit_record: null,
            faqs: [],
            expandedFaqs: {}, // Track which FAQs are expanded
            maxLength: 200, // Maximum characters to show before truncation
            currentLanguageId: null,
            activeLanguages: [],

        }
    },
    computed: {
        translatedFaqs() {
            const list = Array.isArray(this.faqs) ? this.faqs : [];

            if (!this.currentLanguageId || list.length === 0) {
                return list;
            }

            return list.map(faq => {
                const translatedFaq = { ...faq };

                if (faq.translations && Array.isArray(faq.translations)) {
                    const translation = faq.translations.find(
                        t => t.language_id === this.currentLanguageId
                    );

                    if (translation) {
                        if (translation.question && translation.question.trim() !== '') {
                            translatedFaq.question = translation.question;
                        }

                        if (translation.answer && translation.answer.trim() !== '') {
                            translatedFaq.answer = translation.answer;
                        }
                    }
                }

                return translatedFaq;
            });
        }
        ,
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
        this.totalRows = this.faqs.length
    },
    created() {
        this.$eventBus.$on('faqSaved', (message) => {
            this.showMessage("success", message);
            this.getFaqs();
            this.create_new = null;
        });

        this.fetchActiveLanguages().then(() => {
            this.getFaqs();
        });
    },
    methods: {
        fetchActiveLanguages() {
            return axios.get(this.$apiUrl + '/active_languages')
                .then(response => {
                    if (response.data.data && Array.isArray(response.data.data)) {
                        this.activeLanguages = response.data.data;

                        const appLocale = window.appLocale || 'en';

                        const currentLanguage = this.activeLanguages.find(
                            lang => lang.code === appLocale
                        );

                        if (currentLanguage) {
                            this.currentLanguageId = currentLanguage.id;
                        } else {
                            const defaultLanguage = this.activeLanguages.find(
                                lang => lang.is_default === 1
                            );
                            if (defaultLanguage) {
                                this.currentLanguageId = defaultLanguage.id;
                            }
                        }
                    }
                })
                .catch(error => {
                    console.error('Error loading languages:', error);
                });
        },
        getFaqs() {
            this.isLoading = true;

            const params = {
                offset: this.currentPage,
                limit: this.perPage,
                filter: this.filter
            };

            axios.get(this.$apiUrl + '/faqs', { params })
                .then(response => {
                    const data = response.data || {};
                    this.faqs = Array.isArray(data.data) ? data.data : [];
                    // The list is paged in the page (local-paging) and the server returns every FAQ, so count the rows
                    // here; the old code used the server's default total of 1 ("Showing 1-1 of 1", ADMIN-131).
                    this.totalRows = this.faqs.length;
                    this.isLoading = false;
                })
                .catch(() => {
                    this.faqs = [];
                    this.totalRows = 0;
                    this.isLoading = false;
                });
        },

        deleteSocialMedia(index, id) {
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
                    axios.post(this.$apiUrl + '/faqs/delete', postData)
                        .then((response) => {
                            this.isLoading = false
                            this.faqs.splice(index, 1)
                            //this.showSuccess(response.data.message)
                            this.showMessage("success", response.data.message);
                        });
                }
            });
        },
        hideModal() {
            this.create_new = false
            this.edit_record = false
        },
        // Toggle FAQ expansion state
        toggleFaqExpansion(faqId) {
            this.expandedFaqs[faqId] = !this.expandedFaqs[faqId];
        },
        // Check if FAQ answer should be truncated
        shouldTruncate(answer) {
            return answer && answer.length > this.maxLength;
        },
        // Get truncated text for display
        getTruncatedText(answer) {
            if (!answer) return '';
            return answer.length > this.maxLength ? answer.substring(0, this.maxLength) + '...' : answer;
        },
    }
};
</script>

<style scoped>
/* #main prefix: global table link colours use an id selector */
#main .table tbody td .faq-question {
    display: block;
    margin-bottom: 4px;
    white-space: normal;
    overflow-wrap: anywhere;
    font-size: 13px;
    font-weight: 700 !important;
    color: var(--ui-heading) !important;
}

.faq-answer p {
    color: var(--ui-text-muted);
    line-height: 1.5;
    white-space: normal;
    overflow-wrap: anywhere; /* long answers wrap onto the next lines instead of widening the table */
}

#main .table tbody td .faq-toggle {
    display: inline-block;
    margin-top: 4px;
    font-size: 12px !important;
    cursor: pointer;
    color: var(--theme-primary-600) !important;
}
</style>

<!-- The table cells are rendered by the data-table component, so these cannot be scoped. -->
<style>
/* Question and answer wrap inside the column; the Actions column stays visible on the right, no sideways scroll. */
.table td.faq-cell {
    white-space: normal;
    min-width: 0;
    width: 100%;
    max-width: 0; /* with width:100% this lets the cell shrink to the table instead of growing with its text */
}
.table td.faq-actions-cell,
.table th.faq-actions-cell {
    white-space: nowrap;
    width: 1%;
}
</style>
