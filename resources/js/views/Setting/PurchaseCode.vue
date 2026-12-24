<template>
    <div>
        <div class="page-heading">
            <page-header :title="__('purchase_code')" :crumbs="[{ label: __('settings'), to: '/system_settings' }]" />
            <section class="section">
                <form id="api_key_form" method="post" enctype="multipart/form-data" @submit.prevent="saveRecord">
                    <div class="card">
                        <div class="card-header">
                            <h4 class="card-title float-none">{{ __('validate_the_authentic_purchase_of_egrocer') }}</h4>
                            <p class="text-muted small mb-0 mt-1">{{ tr('purchase_code_desc', 'Register this installation with your purchase code to unlock updates and support.') }}</p>
                        </div>
                        <div class="card-body">
                            <skeleton-form v-if="isLoading" :fields="2"></skeleton-form>
                            <div class="row" v-if="!isLoading">
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label for="purchase_code">{{ __('enter_the_purchase_code') }}</label>
                                        <input type="text" name="purchase_code" id="purchase_code" v-model="purchase_code" required :placeholder="__('enter_purchase_code_here', 'Enter the purchase code here')" class="form-control" :disabled="hasValid">
                                    </div>
                                    <div v-if="hasValid">
                                        <label class="alert alert-success d-block mb-0">
                                            {{ __('purchase_code_verified_successfully') }}!
                                        </label>
                                    </div>
                                </div>
                            </div>
                            <div class="d-flex justify-content-end border-top pt-3 mt-2" v-if="!isLoading && !hasValid">
                                <button type="reset" class="btn btn-outline-secondary">{{ __('clear') }}</button>
                                <button type="submit" class="btn btn-primary ml-2" name="btnValidate" :disabled="isValidation">
                                    {{ __('validate_now') }}
                                    <b-spinner small :label="__('spinning', 'Spinning')" v-if="isValidation"></b-spinner>
                                </button>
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
            isLoading:true,
            purchase_code:"",
            hasValid:false,
            isValidation:false,
        }
    },
    created: function () {
        this.getRecord();
    },
    methods: {
        tr(key, fallback) { const v = this.__(key); return v && v !== key ? v : fallback; },

        getRecord: function(){
            let url = this.$apiUrl +'/store_settings/purchase_code';
            axios.get(url).then((response) => {
                let data = response.data;
                this.isLoading = false;
                if (data.status && data.data!=''){
                    this.purchase_code = data.data;
                    this.hasValid = true;
                }
            }).catch(error => {
                if (error.request.statusText) {
                    this.showError(error.request.statusText);
                }else if (error.message) {
                    this.showError(error.message);
                } else {
                    this.showError(__('something_went_wrong', 'Something went wrong!'));
                }
            });
        },

        saveRecord: function(){
            // POST: the code is saved only when the licence server confirms it.
            let url = this.$apiUrl + '/store_settings/purchase_code';
            this.isValidation = true;
            axios.post(url, { purchase_code: (this.purchase_code || '').trim() }).then((response) => {
                this.isValidation = false;
                let data = response.data;
                if (data.status === 1) {
                    this.showMessage("success", data.message);
                    this.hasValid = true;
                } else {
                    this.showError(data.message);
                }
            }).catch(error => {
                this.isValidation = false;
                if (error.request.statusText) {
                    this.showError(error.request.statusText);
                }else if (error.message) {
                    this.showError(error.message);
                } else {
                    this.showError(__('something_went_wrong', 'Something went wrong!'));
                }
            });
        }
    }
}
</script>
