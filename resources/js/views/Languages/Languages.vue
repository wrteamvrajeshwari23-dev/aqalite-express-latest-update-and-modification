<template>
    <div>
        <div class="page-heading">
            <page-header :title="__('manage_languages')" />

            <div class="row">
                <div class="col-12 col-md-12 order-md-1 order-last">
                    <div class="figma-main-section-card">
                        <div class="card-body p-0">
                            <!-- Download Samples Bar -->
                            <div
                                class="d-flex justify-content-between align-items-center flex-wrap gap-2 figma-action-bar-row border-bottom-0 pb-0">
                                <div class="d-flex align-items-center gap-2 flex-grow-1 flex-wrap">
                                    <span class="text-muted small fw-bold text-uppercase">{{ __('download_sample_files')
                                        }}:</span>
                                    <button class="btn btn-sm btn-outline-primary"
                                        @click="downloadSampleFile('customer.json', getSystemTypeName(1))">
                                        <i class="fa fa-download me-1"></i> {{ __('customer_app') }}
                                    </button>
                                    <button class="btn btn-sm btn-outline-primary"
                                        @click="downloadSampleFile('partner.json', getSystemTypeName(2))">
                                        <i class="fa fa-download me-1"></i> {{ __('partner_app') }}
                                    </button>
                                    <button class="btn btn-sm btn-outline-primary"
                                        @click="downloadSampleFile('web.json', getSystemTypeName(3))">
                                        <i class="fa fa-download me-1"></i> {{ __('website') }}
                                    </button>
                                    <button class="btn btn-sm btn-outline-primary"
                                        @click="downloadSampleFile('panel.json', getSystemTypeName(4))">
                                        <i class="fa fa-download me-1"></i> {{ __('admin_panel') }}
                                    </button>
                                </div>
                            </div>

                            <!-- Core Action Bar -->
                            <div
                                class="d-flex justify-content-between align-items-center flex-wrap gap-2 figma-action-bar-row">
                                <div class="d-flex align-items-center gap-2 flex-grow-1 flex-wrap">
                                    <search-box v-model="filter" />
                                </div>
                                <div class="d-flex gap-2 align-items-center flex-wrap">
                                    <button class="btn btn-figma-columns d-flex align-items-center gap-2"
                                        @click="showSupportedLanguages = true">
                                        <i class="fa fa-list"></i>
                                        <span>{{ __('supported_languages_list') }}</span>
                                    </button>
                                    <button class="btn btn-figma-columns d-flex align-items-center gap-2"
                                        @click="getRecords()" v-b-tooltip.hover :title="__('refresh')">
                                        <i class="fa fa-refresh"></i>
                                        <span>{{ __('refresh') }}</span>
                                    </button>
                                    <router-link to="/languages/create"
                                        class="btn btn-figma-filter d-flex align-items-center gap-2"
                                        v-if="$can('language_create')">
                                        <i class="fa fa-plus"></i>
                                        <span>{{ __('add_language') }}</span>
                                    </router-link>
                                </div>
                            </div>

                            <data-table :items="groupedLanguages" :fields="languageFields" local-paging
                                :total-rows="totalRows" v-model:current-page="currentPage" v-model:per-page="perPage"
                                :page-options="pageOptions" :filter="filter" :filter-included-fields="filterOn"
                                v-model:sort-by="sortBy" v-model:sort-desc="sortDesc" :sort-direction="sortDirection"
                                :busy="isLoading">

                                    <template #cell(name)="row">
                                        <span class="lang-name">{{ row.item.name }}</span>
                                    </template>

                                    <template #cell(code)="row">
                                        <span class="text-muted text-uppercase">{{ row.item.code }}</span>
                                    </template>

                                    <template #cell(is_default)="row">
                                        <span v-if="row.item.has_default" class="badge bg-success">{{ __('yes')
                                        }}</span>
                                        <span v-else class="badge bg-secondary">{{ __('no') }}</span>
                                    </template>

                                    <template #cell(status)="row">
                                        <span v-if="row.item.status == 1" class="badge bg-success">{{ __('active')
                                        }}</span>
                                        <span v-else class="badge bg-danger">{{ __('inactive') }}</span>
                                    </template>

                                    <template #cell(actions)="row">
                                        <row-actions :can-edit="$can('language_update')"
                                            :can-delete="$can('language_delete')" @edit="openEditModal(row.item)"
                                            @delete="deleteLanguageGroup(row.item)" />
                                    </template>
                            </data-table>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Add / Edit -->
        <app-edit-record v-if="create_new || edit_record" :record="edit_record" :system_types="system_types"
            :supported_languages="supported_languages"
            :used_language_ids="languages.map(l => l.supported_language_id)" @modalClose="hideModal()"></app-edit-record>

        <!-- Edit Language Modal - Shows supported language, display name, is_default, and 4 Edit buttons -->
        <b-modal ref="edit-language-modal" :title="__('edit_language')" @hidden="closeEditModal" size="lg" scrollable
            no-close-on-backdrop no-fade static :modal-class="{ 'lang-modal--behind': !!jsonEditRecord }">
            <div v-if="selectedLanguageGroup" class="row">
                <div class="form-group col-md-6">
                    <label for="edit_supported_language">{{ __('supported_language') }}</label>
                    <input type="text" id="edit_supported_language" class="form-control"
                        :value="selectedLanguageGroup.name + ' (' + selectedLanguageGroup.code + ')'" readonly>
                </div>

                <div class="form-group col-md-6">
                    <label for="edit_display_name">{{ __('display_name') }}<span class="text-danger">*</span></label>
                    <input type="text" id="edit_display_name" class="form-control" v-model="editDisplayName"
                        :placeholder="__('enter_display_name')">
                </div>

                <div class="form-group col-md-6 d-flex align-items-end">
                    <div class="form-check mb-2">
                        <input name="edit_is_default" id="edit_is_default" v-model="editIsDefault" true-value="1"
                            false-value="0" type="checkbox" class="form-check-input">
                        <label for="edit_is_default" class="form-check-label">{{ __('set_as_a_default_language')
                        }}</label>
                    </div>
                </div>

                <div class="form-group col-md-6">
                    <label>{{ __('status') }}</label>
                    <div class="text-left mt-1">
                        <b-form-radio-group v-model="editStatus" :options="[
                            { text: __('deactivate'), 'value': 0 },
                            { text: __('activate'), 'value': 1 },
                        ]" buttons button-variant="outline-primary" required></b-form-radio-group>
                    </div>
                </div>

                <div class="form-group col-md-12">
                    <label class="mb-2 lang-name">{{ __('edit_json_data_for_system_types') }}</label>
                    <div class="row">
                        <div class="col-md-6 mb-3" v-for="systemType in system_types" :key="systemType.id">
                            <button class="btn btn-outline-primary w-100 mb-2"
                                @click="openJsonEditModal(systemType, selectedLanguageGroup)">
                                <i class="fa fa-pencil-alt"></i> {{ __('edit') }} {{ systemType.name }}
                            </button>

                            <!-- Drag-and-drop JSON upload; applied when the language is saved -->
                            <file-drop-zone :ref="'edit_json_file_' + systemType.id" accept=".json,application/json"
                                @change="handleEditJsonFile($event, systemType.id)">
                                <!-- Name comes from editJsonFiles, so it follows what will be saved (and the reset on close). -->
                                <span v-if="editJsonFiles[systemType.id]" class="file-drop-zone__name">
                                    {{ __('selected_file_name') }} {{ editJsonFiles[systemType.id].name }}
                                </span>
                                <template v-else>
                                    <i class="fa fa-cloud-upload-alt fa-2x d-block mb-1" aria-hidden="true"></i>
                                    <span>{{ __('drop_files_here_or_click_to_upload') }}</span>
                                </template>
                            </file-drop-zone>
                        </div>
                    </div>
                </div>
            </div>
            <template #footer>
                <div class="d-flex justify-content-end gap-2 w-100">
                    <b-button variant="outline-secondary" @click="closeEditModal">{{ __('cancel') }}</b-button>
                    <b-button variant="primary" @click="saveLanguageSettings" :disabled="isSaving">
                        {{ __('save') }}
                        <b-spinner v-if="isSaving" small :label="__('loading', 'Loading...')"></b-spinner>
                    </b-button>
                </div>
            </template>
        </b-modal>

        <app-json-edit v-if="jsonEditRecord" :record="jsonEditRecord" :system_type="jsonEditSystemType" :reference-record="jsonReferenceRecord"
            @modalClose="closeJsonEditModal" @jsonSaved="closeEditModal"></app-json-edit>

        <!-- Supported Languages Modal -->
        <b-modal v-model="showSupportedLanguages" :title="__('supported_languages_list')" size="lg" no-footer
            scrollable>
            <div class="mb-3">
                <search-box v-model="filterSL" type="search" />
            </div>
            <data-table :items="supported_languages" :fields="supported_languages_fields" :filter="filterSL"
                v-model:sort-by="sortBySL" v-model:sort-desc="sortDescSL" :sort-direction="sortDirectionSL"
                :busy="isLoading" hide-footer>
            </data-table>
        </b-modal>
    </div>

</template>
<script>

import EditRecord from './Edit.vue';
import JsonEdit from './JsonEdit.vue';
import axios from "axios";


export default {
    components: {
        'app-edit-record': EditRecord,
        'app-json-edit': JsonEdit,
    },
    data: function () {
        return {
            fields: [
                { key: 'id', label: __('id'), class: 'text-center', sortable: true, sortDirection: 'desc' },
                { key: 'name', label: __('name'), class: 'text-center' },
                { key: 'code', label: __('code'), class: 'text-center' },
                { key: 'is_default', label: __('default'), class: 'text-center' },
                { key: 'actions', label: __('actions'), class: 'text-center' }
            ],
            languageFields: [
                { key: 'name', label: __('language'), class: 'text-nowrap', sortable: true },
                { key: 'code', label: __('code'), class: 'text-nowrap', sortable: true },
                { key: 'is_default', label: __('default'), class: 'text-nowrap', sortable: true },
                { key: 'status', label: __('status'), class: 'text-nowrap', sortable: true },
                { key: 'actions', label: __('actions'), class: 'text-nowrap' }
            ],
            totalRows: 1,
            currentPage: 1,
            perPage: this.$perPage,
            pageOptions: this.$pageOptions,
            sortBy: 'id',
            sortDesc: true,
            sortDirection: 'desc',
            filter: null,
            filterOn: ['name', 'code'],
            page: 1,

            isLoading: false,
            sectionStyle: 'style_1',
            max_visible_units: 12,
            max_col_in_single_row: 3,

            languages: [],
            system_types: [],
            system_type: "",
            supported_languages: [],
            supported_languages_fields: [
                { key: 'id', label: __('id'), sortable: true, sortDirection: 'asc' },
                { key: 'name', label: __('name') },
                { key: 'code', label: __('code') },
                { key: 'type', label: __('type') }
            ],
            sortBySL: 'id',
            sortDescSL: false,
            sortDirectionSL: 'asc',
            filterSL: null,
            showSupportedLanguages: false,
            isSystemRefreshing: false,


            create_new: null,
            edit_record: null,
            selectedLanguageGroup: null,
            editDisplayName: '',
            editIsDefault: 0,
            editStatus: 1,
            isSaving: false,
            jsonEditRecord: null,
            jsonEditSystemType: null,
            editJsonFiles: {},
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
        },
        // The text shown beside each key in the translations editor: the default language's file of the same system
        // type (English when no default is set). None when the default language itself is being edited.
        jsonReferenceRecord() {
            if (!this.jsonEditRecord) return null;
            const sameType = this.languages.filter(l => String(l.system_type) === String(this.jsonEditRecord.system_type));
            const ref = sameType.find(l => Number(l.is_default) === 1) || sameType.find(l => l.code === 'en');
            return ref && ref.id !== this.jsonEditRecord.id ? ref : null;
        },
        groupedLanguages() {
            const grouped = {};

            this.languages.forEach(lang => {
                const key = lang.supported_language_id;

                if (!grouped[key]) {
                    grouped[key] = {
                        id: lang.supported_language_id,
                        supported_language_id: lang.supported_language_id,
                        name: lang.name || lang.display_name || lang.code || '',
                        code: lang.code,
                        type: lang.type,
                        display_name: lang.display_name,
                        has_default: false,
                        status: lang.status,
                        languages: []
                    };
                }

                grouped[key].languages.push(lang);

                if (lang.is_default == 1) {
                    grouped[key].has_default = true;
                }
            });

            return Object.values(grouped).sort((a, b) => {
                return String(a.name || '').localeCompare(String(b.name || ''));
            });
        }
    },
    mounted() {
        // Set the initial number of items
        this.totalRows = this.groupedLanguages.length
    },
    watch: {
        $route(to, from) {
            this.showCreateModal();
        },
        groupedLanguages: {
            handler(newVal) {
                this.totalRows = newVal.length;
            },
            immediate: true
        }
    },
    created: function () {
        this.showCreateModal();
        this.$eventBus.$on('recordSaved', (message) => {
            this.showMessage('success', message);
            this.getRecords();
            this.create_new = null;
        });
        this.getRecords();
        this.getSupportedLanguages();
    },
    methods: {

        getRecords() {
            this.isLoading = true
            axios.get(this.$apiUrl + '/languages')
                .then((response) => {
                    this.isLoading = false
                    let data = response.data;
                    this.languages = data.data || [];
                }).catch(error => {
                    this.isLoading = false;
                    if (error?.request?.statusText) {
                        this.showError(error.request.statusText);
                    } else if (error.message) {
                        this.showError(error.message);
                    } else {
                        this.showError(__('something_went_wrong', 'Something went wrong!'));
                    }
                });
        },
        getSupportedLanguages() {
            this.isLoading = true
            axios.get(this.$apiUrl + '/languages/supported_languages')
                .then((response) => {
                    this.isLoading = false
                    let data = response.data;

                    this.system_types = data.data.system_types;
                    this.system_types = this.system_types; // this line is remove System type admin panel.

                    this.supported_languages = data.data.supported_languages;
                }).catch(error => {
                    this.isLoading = false;
                    if (error?.request?.statusText) {
                        this.showError(error.request.statusText);
                    } else if (error.message) {
                        this.showError(error.message);
                    } else {
                        this.showError(__('something_went_wrong', 'Something went wrong!'));
                    }
                });
        },
        downloadJSON(row) {
            const data = this.convertInJsonData(row.json_data);

            const json = JSON.stringify(data, null, 2);
            const blob = new Blob([json], { type: 'application/json' });
            const url = URL.createObjectURL(blob);

            const link = document.createElement('a');
            link.href = url;
            link.download = row.code + '.json';
            link.click();

            // Clean up the object URL
            URL.revokeObjectURL(url);
        },

        convertInJsonData(data) {
            data = JSON.parse(data);
            if (Array.isArray(data)) {
                data = data[0];
            }
            return data;
        },

        deleteRecord(index, id) {
            this.$swal.fire({
                title: __('are_you_sure', 'Are you Sure?'),
                text: __('you_want_be_able_to_revert_this', 'You won\'t be able to revert this'),
                confirmButtonText: __('yes_sure', 'Yes, Sure'),
                cancelButtonText: __('cancel', 'Cancel'),
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: 'var(--theme-error-500)',
                            }).then(result => {
                if (result.value) {
                    this.isLoading = true
                    let postData = {
                        id: id
                    }
                    axios.post(this.$apiUrl + '/languages/delete', postData)
                        .then((response) => {
                            this.isLoading = false

                            let data = response.data;


                            if (data.status === 1) {
                                this.getRecords();
                                this.showMessage('success', data.message);
                            } else {
                                this.showError(data.message);
                            }

                        }).catch(error => {
                            this.isLoading = false;
                            if (error?.request?.statusText) {
                                this.showError(error.request.statusText);
                            } else if (error.message) {
                                this.showError(error.message);
                            } else {
                                this.showError(__('something_went_wrong', 'Something went wrong!'));
                            }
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
            this.$router.push({ path: '/languages' });
        },
        openEditModal(languageGroup) {
            this.selectedLanguageGroup = languageGroup;
            this.editDisplayName = languageGroup.display_name || '';
            this.editIsDefault = languageGroup.has_default ? 1 : 0;
            // Get status from the first language in the group (all should have the same status)
            this.editStatus = languageGroup.languages[0]?.status ?? 1;
            this.$refs['edit-language-modal'].show();
        },
        closeEditModal() {
            this.editJsonFiles = {};
            this.selectedLanguageGroup = null;
            this.editDisplayName = '';
            this.editIsDefault = 0;
            this.editStatus = 1;
            this.$refs['edit-language-modal'].hide();
        },
        // <file-drop-zone> hands over the picked .json File; an unreadable file clears the box again.
        handleEditJsonFile(file, systemTypeId) {
            if (!file) return;
            const reader = new FileReader();
            reader.onload = (e) => {
                try {
                    const parsed = JSON.parse(e.target.result);
                    this.editJsonFiles[systemTypeId] = { name: file.name, data: JSON.stringify(parsed) };
                } catch (err) {
                    delete this.editJsonFiles[systemTypeId];
                    [].concat(this.$refs['edit_json_file_' + systemTypeId] || []).forEach(zone => zone && zone.clear());
                    this.showError(__('invalid_json_format') + ': ' + err.message);
                }
            };
            reader.readAsText(file);
        },
        openJsonEditModal(systemType, languageGroup) {
            const langRecord = languageGroup.languages.find(l => l.system_type == systemType.id);

            if (langRecord) {
                this.jsonEditRecord = langRecord;
                this.jsonEditSystemType = systemType;
            } else {
                this.jsonEditRecord = {
                    id: null,
                    supported_language_id: languageGroup.supported_language_id,
                    system_type: systemType.id,
                    json_data: '{}',
                    display_name: languageGroup.display_name,
                    is_default: 0,
                    status: 1
                };
                this.jsonEditSystemType = systemType;
            }
        },
        closeJsonEditModal() {
            this.jsonEditRecord = null;
            this.jsonEditSystemType = null;
            this.getRecords();
        },
        saveLanguageSettings() {
            if (!this.selectedLanguageGroup) return;

            this.isSaving = true;

            const updatePromises = this.selectedLanguageGroup.languages.map(lang => {
                const formData = new FormData();
                formData.append('id', lang.id);
                formData.append('system_type', lang.system_type);
                formData.append('supported_language', lang.supported_language_id);
                formData.append('display_name', this.editDisplayName);
                const uploaded = this.editJsonFiles[lang.system_type];
                formData.append('json_data', uploaded ? uploaded.data : lang.json_data);
                formData.append('is_default', this.editIsDefault);
                formData.append('status', this.editStatus);

                return axios.post(this.$apiUrl + '/languages/update', formData);
            });

            // A file dropped for a system type this language has no row for yet creates that row.
            const existingTypes = this.selectedLanguageGroup.languages.map(l => String(l.system_type));
            Object.keys(this.editJsonFiles).filter(id => !existingTypes.includes(String(id))).forEach(id => {
                const formData = new FormData();
                formData.append('system_type', id);
                formData.append('supported_language', this.selectedLanguageGroup.supported_language_id);
                formData.append('json_data', this.editJsonFiles[id].data);
                formData.append('display_name', this.editDisplayName);
                formData.append('is_default', 0);
                formData.append('status', this.editStatus);
                updatePromises.push(axios.post(this.$apiUrl + '/languages/update_json', formData));
            });

            Promise.all(updatePromises)
                .then(responses => {
                    for (let i = 0; i < responses.length; i++) {
                        const response = responses[i];
                        const data = response.data;

                        if (data.status !== 1) {
                            this.isSaving = false;
                            const errorMessage = data.message || __('something_went_wrong');
                            this.showError(errorMessage);
                            return;
                        }
                    }

                    this.isSaving = false;
                    const message = responses[0]?.data?.message || __('language_updated_successfully');
                    this.showMessage('success', message);
                    this.closeEditModal();
                    this.getRecords();
                })
                .catch(error => {
                    this.isSaving = false;

                    let errorMessage = __('something_went_wrong');

                    if (error.response && error.response.data) {
                        if (error.response.data.message) {
                            errorMessage = error.response.data.message;
                        } else if (error.response.data.error) {
                            errorMessage = error.response.data.error;
                        }
                    } else if (error.request && error.request.statusText) {
                        errorMessage = error.request.statusText;
                    } else if (error.message) {
                        errorMessage = error.message;
                    }

                    this.showError(errorMessage);
                });
        },
        // Get system type name by ID
        getSystemTypeName(systemTypeId) {
            const systemType = this.system_types.find(st => st.id == systemTypeId);
            return systemType ? systemType.name : '';
        },
        downloadSampleFile(fileName, systemTypeName) {
            const fileUrl = this.$baseUrl + '/sample-file/' + fileName;

            // Create a temporary anchor element to trigger download
            const link = document.createElement('a');
            link.href = fileUrl;
            link.download = fileName;
            link.target = '_blank';

            // Append to body, click, and remove
            document.body.appendChild(link);
            link.click();
            document.body.removeChild(link);

            // Show success message
            this.showMessage('success', __('sample_file_downloaded') + ': ' + systemTypeName);
        },
        deleteLanguageGroup(languageGroup) {
            const languageName = languageGroup.name;
            const deletedCode = languageGroup.code;

            this.$swal.fire({
                title: __('are_you_sure'),
                text: __('you_will_not_be_able_to_revert_this'),
                confirmButtonText: __('yes_sure'),
                cancelButtonText: __('cancel'),
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: 'var(--theme-error-500)',
                            }).then(result => {
                if (result.value) {
                    this.isLoading = true;
                    // Backend deletes every row sharing this supported_language_id in one shot
                    // (all system-type entries for this language), so a single request is
                    // enough - sending one per row raced against that: the first call's delete
                    // already wiped the rest, so their calls came back "language_not_found" and
                    // got treated as a failure even though the language was fully deleted.
                    axios.post(this.$apiUrl + '/languages/delete', { id: languageGroup.languages[0].id })
                        .then((response) => {
                            this.isLoading = false;
                            this.getRecords();
                            const failed = response.data && response.data.status !== 1;
                            if (failed) {
                                this.showError(response.data.message || __('something_went_wrong'));
                            } else {
                                this.showMessage('success', response.data?.message || __('language_deleted_successfully'));
                                this.$eventBus.$emit('languagesUpdated');
                            }

                            // The header language dropdown persists its selection in
                            // localStorage independently of this page - if the language just
                            // deleted was the one currently active there, it's left pointing at
                            // a code that no longer exists. Reload so it falls back to default.
                            if (!failed && deletedCode && window.localStorage.getItem('lang') === deletedCode) {
                                window.localStorage.removeItem('lang');
                                window.location.reload();
                            }
                        })
                        .catch(error => {
                            this.isLoading = false;
                            this.getRecords();
                            if (error.response && error.response.data && error.response.data.message) {
                                this.showError(error.response.data.message);
                            } else {
                                this.showError(__('something_went_wrong'));
                            }
                        });
                }
            });
        },
    },
    beforeUnmount() {
        this.$eventBus.$off('recordSaved');
    }
};
</script>

<style scoped>
.lang-name {
    font-weight: 600;
    color: var(--ui-heading);
}
</style>
