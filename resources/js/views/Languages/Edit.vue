<template>
    <b-modal ref="my-modal" :title="modal_title" @hidden="$emit('modalClose')" size="lg" scrollable no-close-on-backdrop
        no-fade static>
        <template #footer><div class="d-flex justify-content-end gap-2 w-100">
            <b-button variant="outline-secondary" @click="hideModal">{{ __('cancel') }}</b-button>
            <b-button variant="primary" @click="$refs['dummy_submit'].click()" :disabled="isLoading">{{ __('save') }}
                <b-spinner v-if="isLoading" small :label="__('spinning')"></b-spinner>
            </b-button>
        </div></template>
        <form ref="my-form" @submit.prevent="saveRecord">

            <div class="row">
                <!-- System Type - Only show when editing (id exists) -->
                <div class="form-group col-12" v-if="id">
                    <label for="seller">{{ __('system_type') }}</label>
                    <AppSelect id="seller" v-model="system_type" disabled :placeholder="__('select_system_type')"
                        :options="(system_types || []).map(i => ({ id: i.id, name: i.name }))" />
                    <small class="text-muted">{{ __('system_type_cannot_be_changed_when_editing') }}</small>
                </div>
                    <div class="form-group col-12 col-md-6">
                        <label for="supported_language">{{ __('supported_language') }} <span
                            class="text-danger">*</span></label>
                        <AppSelect id="supported_language" v-model="supported_language" :disabled="!!id" :placeholder="__('select_supported_language')"
                            :options="supportedLanguageOptions" />
                        <small v-if="id" class="text-muted">{{ __('supported_language_cannot_be_changed_when_editing')
                            }}</small>
                    </div>

                    <div class="form-group col-12 col-md-6">
                        <label for="display_name">{{ __('display_name') }}<span class="text-danger">*</span></label>
                        <input name="display_name" id="display_name" v-model="display_name" class="form-control" :placeholder="__('display_name')">
                    </div>
                <!-- When creating (no id), show JSON file inputs for all system types -->
                <template v-if="!id">

                    <div class="form-group col-12 col-md-6" v-for="systemType in system_types" :key="systemType.id">
                        <label :for="'json_file_' + systemType.id">{{ __('json_file') }} - {{ systemType.name }} <span
                                class="text-danger">*</span></label>
                        <span v-if="getError('json_data_' + systemType.id)" class="text-danger small d-block mb-1">{{
                            getError('json_data_' + systemType.id) }}</span>

                        <file-drop-zone :id="'json_file_' + systemType.id" :name="'json_file_' + systemType.id"
                            :ref="'json_file_' + systemType.id" accept=".json,application/json"
                            @change="handleFileUpload($event, systemType.id)" />

                        <div class="form-group mt-2" v-if="getJsonData('json_data_' + systemType.id)">
                            <label :for="'json_data_' + systemType.id">{{ __('json_data') }} - {{ systemType.name
                                }}</label>
                            <textarea data-fv-skip readonly class="form-control" rows="5"
                                :value="getJsonData('json_data_' + systemType.id)" :name="'json_data_' + systemType.id"
                                :id="'json_data_' + systemType.id"></textarea>
                        </div>
                    </div>
                </template>

                <!-- When editing (id exists), show single JSON file input with theme's drag-and-drop -->
                <template v-else>
                    <div class="form-group col-12">
                        <label for="json_file">{{ __('json_file') }}</label>
                        <span v-if="error" class="text-danger small d-block mb-1">{{ error }}</span>

                        <file-drop-zone id="json_file" name="json_file" ref="json_file" accept=".json,application/json"
                            @change="handleFileUpload($event)" />

                        <div class="form-group mt-2" v-if="json_data">
                            <label for="json_data">{{ __('json_data') }}</label>
                            <textarea data-fv-skip readonly class="form-control" rows="10" v-model="json_data" name="json_data"
                                id="json_data"></textarea>
                        </div>
                    </div>
                </template>
                <div class="form-group col-12 col-md-6 d-flex align-items-end">
                    <div class="form-check mb-2">
                        <input name="is_default" id="is_default" v-model="is_default" true-value="1" false-value="0"
                            :checked="is_default" type="checkbox" class="form-check-input">
                        <label for="is_default" class="form-check-label">{{ __('set_as_a_default_language') }}</label>
                    </div>
                </div>
                <div class="form-group col-12 col-md-6">
                    <label>{{ __('status') }}</label>
                    <div class="text-left mt-1">
                        <b-form-radio-group v-model="status" :options="[
                            { text: __('deactivate'), 'value': 0 },
                            { text: __('activate'), 'value': 1 },
                        ]" buttons button-variant="outline-primary" required></b-form-radio-group>
                    </div>
                </div>
            </div>
            <button ref="dummy_submit" class="d-none"></button>
        </form>
    </b-modal>
</template>

<script>
import axios from 'axios';

export default {
    props: ['record', 'system_types', 'supported_languages', 'used_language_ids'],
    data: function () {
        return {
            isLoading: false,

            id: this.record ? this.record.id : null,
            system_type: this.record ? this.record.system_type : "",
            supported_language: this.record ? this.record.supported_language_id : "",
            display_name: this.record ? this.record.display_name : "",
            json_file: "",
            json_data: this.record ? this.record.json_data : "",
            is_default: this.record ? this.record.is_default : 0,
            status: this.record ? this.record.status : 1,
            error: null,
            jsonDataObjects: {},
            errors: {},
        };
    },
    computed: {
        // Languages that are already added are greyed out when adding a new one, so the admin does not
        // fill the form and upload 4 files only to hear "already exists" (ADMIN-113). The server check stays.
        supportedLanguageOptions() {
            const used = new Set((this.used_language_ids || []).map(v => String(v)));
            return (this.supported_languages || []).map(i => {
                const taken = !this.id && used.has(String(i.id));
                return { id: i.id, name: taken ? `${i.name} (${__('already_added', 'already added')})` : i.name, disabled: taken };
            });
        },
        modal_title: function () {
            let title = this.id ? __('edit_language') : __('add_language');
            return title;
        },
    },

    methods: {
        showModal() {
            this.$refs['my-modal'].show()
        },
        hideModal() {
            this.$refs['my-modal'].hide()
        },
        getError(key) {
            return this.errors[key] || '';
        },
        getJsonData(key) {
            return this.jsonDataObjects[key] || '';
        },

        // <file-drop-zone> hands over the picked .json File; an unreadable file clears the box again.
        clearZone(refName) {
            [].concat(this.$refs[refName] || []).forEach(zone => zone && zone.clear && zone.clear());
        },
        handleFileUpload(file, systemTypeId = null) {
            if (!file) {
                return;
            }
            if (systemTypeId) {
                const reader = new FileReader();
                reader.onload = () => {
                    const jsonDataKey = 'json_data_' + systemTypeId;
                    try {
                        const jsonData = JSON.parse(reader.result);
                        this.jsonDataObjects[jsonDataKey] = JSON.stringify(jsonData, null, 2);
                        this.errors[jsonDataKey] = "";
                    } catch (error) {
                        this.errors[jsonDataKey] = __('invalid_json_file_upload_valid', 'Invalid JSON file. Please upload a valid JSON file.');
                        this.jsonDataObjects[jsonDataKey] = "";
                        this.clearZone('json_file_' + systemTypeId);
                    }
                };
                reader.readAsText(file);
            } else {
                this.json_file = file;

                const reader = new FileReader();
                reader.onload = () => {
                    try {
                        const jsonData = JSON.parse(reader.result);
                        this.json_data = JSON.stringify(jsonData);
                        this.error = "";
                    } catch (error) {
                        this.error = __('invalid_json_file_upload_valid', 'Invalid JSON file. Please upload a valid JSON file.');
                        this.json_data = "";
                        this.json_file = null;
                        this.clearZone('json_file');
                    }
                };
                reader.readAsText(file);
            }
        },
        saveRecord: function () {
            let vm = this;

            if (!this.supported_language) {
                this.showError(__('supported_language_is_required', 'Supported language is required.'));
                return;
            }

            if (!this.id) {
                let hasAllJsonData = true;
                let missingSystemTypes = [];

                this.system_types.forEach(systemType => {
                    const jsonDataKey = 'json_data_' + systemType.id;
                    if (!this.jsonDataObjects[jsonDataKey]) {
                        hasAllJsonData = false;
                        missingSystemTypes.push(systemType.name);
                    }
                });

                if (!hasAllJsonData) {
                    this.showError(__('upload_json_files_for_all_system_types_missing', 'Please upload JSON files for all system types. Missing:') + " " + missingSystemTypes.join(", "));
                    return;
                }
            } else {
                if (!this.json_data) {
                    this.showError(__('json_data_is_required', 'JSON data is required.'));
                    return;
                }
            }

            this.isLoading = true;
            let formData = new FormData();

            if (this.id) {
                formData.append('id', this.id);
                formData.append('system_type', this.system_type);
                formData.append('supported_language', this.supported_language);
                formData.append('display_name', this.display_name);
                formData.append('json_data', this.json_data);
                formData.append('is_default', this.is_default);
                formData.append('status', this.status);

                let url = this.$apiUrl + '/languages/update';
                axios.post(url, formData).then(res => {
                    let data = res.data;
                    if (data.status === 1) {
                        this.$eventBus.$emit('recordSaved', data.message);
                        this.$eventBus.$emit('languagesUpdated');
                        vm.$router.push({ path: '/languages' });
                        this.hideModal();
                    } else {
                        vm.showError(data.message);
                        vm.isLoading = false;
                    }
                }).catch(error => {
                    vm.isLoading = false;

                    let errorMessage = __('something_went_wrong', 'Something went wrong!');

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
            } else {
                formData.append('supported_language', this.supported_language);
                formData.append('display_name', this.display_name);
                formData.append('is_default', this.is_default);
                formData.append('status', this.status);

                this.system_types.forEach(systemType => {
                    const jsonDataKey = 'json_data_' + systemType.id;
                    if (this.jsonDataObjects[jsonDataKey]) {
                        formData.append(jsonDataKey, this.jsonDataObjects[jsonDataKey]);
                    }
                });

                let url = this.$apiUrl + '/languages/save';
                axios.post(url, formData).then(res => {
                    let data = res.data;
                    if (data.status === 1) {
                        this.$eventBus.$emit('recordSaved', data.message);
                        this.$eventBus.$emit('languagesUpdated');
                        vm.$router.push({ path: '/languages' });
                        this.hideModal();
                    } else {
                        vm.showError(data.message);
                        vm.isLoading = false;
                    }
                }).catch(error => {
                    vm.isLoading = false;

                    let errorMessage = __('something_went_wrong', 'Something went wrong!');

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
            }
        }
    },
    mounted() {
        this.showModal();
    }
}
</script>

<style scoped>
.image_preview {
    margin-top: 5px;
}
</style>
