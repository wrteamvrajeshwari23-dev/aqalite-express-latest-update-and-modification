<template>
    <div>
        <div class="page-heading">
            <page-header :title="__('firebase_settings')" :crumbs="[{ label: __('settings'), to: '/system_settings' }]" />
            <section class="section">
                <form id="api_key_form" method="post" enctype="multipart/form-data" @submit.prevent="saveRecord">
                    <div class="card">
                        <div class="card-header">
                            <h4 class="card-title float-none">{{ __('firebase_setup_keys') }}</h4>
                            <p class="text-muted small mb-0 mt-1">{{ tr('firebase_settings_desc', 'Firebase project keys and service-account file used for push notifications and phone login.') }} <span class="text-danger">*</span> {{ __('required_fields') }}.</p>
                        </div>
                        <div class="card-body">
                            <div class="row">
                                <div class="col-12"><h5 class="settings-subsection-title mt-0">{{ __('firebase_setup_keys_form') }}</h5></div>
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label for="firebase_apiKey">{{ __('apikey') }}<span class="text-danger text-xs">*</span></label>
                                        <input type="text" class="form-control" name="firebase_apiKey" id="firebase_apiKey" v-model="firebase.firebase_apiKey" :placeholder="__('apikey')">
                                    </div>
                                </div>

                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label for="authDomain">{{ __('authdomain') }}<span class="text-danger text-xs">*</span></label>
                                        <input type="text" class="form-control" name="authDomain" id="authDomain" v-model="firebase.authDomain" :placeholder="__('authdomain')">
                                    </div>
                                </div>

                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label for="projectId">{{ __('projectid') }} <span class="text-danger text-xs">*</span></label>
                                        <input type="text" class="form-control" name="projectId" id="projectId" v-model="firebase.projectId" :placeholder="__('projectid')">
                                    </div>
                                </div>

                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label for="storageBucket">{{ __('storagebucket') }}<span class="text-danger text-xs">*</span></label>
                                        <input type="text" class="form-control" name="storageBucket" id="storageBucket" v-model="firebase.storageBucket" :placeholder="__('storagebucket')">
                                    </div>
                                </div>

                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label for="messagingSenderId"> {{ __('messagingsenderid') }}<span class="text-danger text-xs">*</span></label>
                                        <input type="text" class="form-control" name="messagingSenderId" id="messagingSenderId" v-model="firebase.messagingSenderId" :placeholder="__('messagingsenderid')">
                                    </div>
                                </div>

                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label for="appId"> {{ __('appid') }}<span class="text-danger text-xs">*</span></label>
                                        <input type="text" class="form-control" name="appId" id="appId" v-model="firebase.appId" :placeholder="__('appid')">
                                    </div>
                                </div>

                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label for="measurementId">{{ __('measurementid') }}<span class="text-danger text-xs">*</span></label>
                                        <input type="text" class="form-control" name="measurementId" id="measurementId" v-model="firebase.measurementId" :placeholder="__('measurementid')">
                                    </div>
                                </div>



                                <div class="col-12">
                                    <h5 class="settings-subsection-title settings-subsection-title--divided">{{ __('firebase_json_file_upload') }}</h5>
                                </div>

                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label for="jsonFile">{{ __('firebase_json_file') }} 
                                            <span v-if="fileExists" class="text-success ms-2">
                                                <i class="fa fa-check-circle"></i> {{ __('file_exists') }}
                                            </span>
                                            <span v-else class="text-danger ms-2">
                                                <i class="fa fa-times-circle"></i> {{ __('file_not_exists') }}
                                            </span>
                                        </label>
                                        <p class="text-muted small mb-1">
                                            {{ __('supported_formats') }}: JSON
                                        </p>
                                        <span v-if="jsonFileError" class="error">{{ jsonFileError }}</span>
                                        <file-drop-zone id="jsonFile" name="jsonFile" accept=".json,application/json"
                                            @change="handleFileUpload" />
                                    </div>
                                </div>
                            </div>
                            <div class="d-flex justify-content-end border-top pt-3 mt-2">
                                <b-button type="submit" variant="primary" :disabled="isLoading">{{ __('update') }}
                                    <b-spinner v-if="isLoading" small :label="__('spinning', 'Spinning')"></b-spinner>
                                </b-button>
                            </div>
                        </div>
                    </div>
                </form>
            </section>
        </div>
    </div>
</template>
<script>
import axios from "axios";

export default {
    data: function () {
        return {
            isLoading: false,
            fileExists: false,

            editorConfig: {},
            firebase: {
                firebase_apiKey:"",
                authDomain:"",
                databaseURL:"",
                projectId:"",
                storageBucket:"",
                messagingSenderId:"",
                appId:"",
                measurementId:"",
                firebase_vapid_key:"",
                jsonFile:"",

            },
            record: null,
            jsonFileError: null
        }
    },
    created: function () {
        if(this.$isDemo != 1) {
            this.getFirebaseData();
        }
    },
    methods: {
        tr(key, fallback) { const v = this.__(key); return v && v !== key ? v : fallback; },
        getFirebaseData() {
            axios.get(this.$apiUrl + '/firebase').then((response) => {
                if(response.data.data) {
                    this.record = response.data.data;
                    this.record.map((item, index) => {
                        if (item.variable === 'file_exists') {
                            // Handle file existence status
                            this.fileExists = (item.value === '1');
                        } else if (item.value === '0' || item.value === '1') {
                            this.firebase[item.variable] = (item.value === '0') ? 0 : 1;
                        } else {
                            this.firebase[item.variable] = item.value;
                        }
                    });
                }
            }).catch(error => {
                if (error.request.statusText) {
                    this.showError(error.request.statusText);
                }else if (error.message) {
                    this.showError(error.message);
                } else {
                    this.showError(__('something_went_wrong'));
                }
            });
        },

        // JSON type (.json / application/json) is checked by <file-drop-zone>.
        handleFileUpload(file) {
            if (!file) return;
            this.jsonFileError = null;
            this.firebase.jsonFile = file;
            this.fileExists = true;
        },

        saveRecord: function(){
            this.isLoading = true;

            let object = this.firebase;
            let formData = new FormData();
            for (let key in object) {
                formData.append(key, object[key]);
            }

            let url = this.$apiUrl + '/firebase/save';
            let vm = this;

            axios.post(url, formData).then(res => {

                let data = res.data;
                if (data.status === 1) {
                    this.showMessage("success", data.message);
                    // Refresh data to get updated file status
                    vm.getFirebaseData();
                    setTimeout(
                        function() {
                            vm.$swal.close();
                            vm.$router.push({path:'/firebase-settings'});
                            vm.isLoading = false;
                        }, 100);
                }else{
                    vm.showError(data.message);
                    vm.isLoading = false;
                }


            }).catch(error => {
                if (error.request.statusText) {
                    this.showError(error.request.statusText);
                }else if (error.message) {
                    this.showError(error.message);
                } else {
                    this.showError(__('something_went_wrong'));
                }
                vm.isLoading = true;
            });

        }
    }
}
</script>

<style scoped>
.settings-subsection-title {
    font-size: 15px;
    font-weight: 700;
    color: var(--ui-heading);
    margin: 0 0 12px;
}
.settings-subsection-title--divided {
    margin-top: 8px;
    padding-top: 16px;
    border-top: 1px solid var(--ui-border);
}
</style>
