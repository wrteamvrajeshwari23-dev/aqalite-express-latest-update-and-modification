<template>
    <b-modal ref="my-modal" :title="modal_title" @hidden="$emit('modalClose')" size="lg" scrollable no-close-on-backdrop
        no-fade static id="mymodal" no-trap>
        <template #footer><div class="d-flex justify-content-end gap-2 w-100">
            <b-button variant="outline-secondary" @click="hideModal">{{ __('cancel') }}</b-button>
            <b-button variant="primary" @click="$refs['dummy_submit'].click()" :disabled="isLoading">{{ __('save') }}
                <b-spinner v-if="isLoading" small :label="__('spinning', 'Spinning')"></b-spinner>
            </b-button>
        </div></template>
        <form ref="my-form" @submit.prevent="saveRecord">

            <div v-if="emailError" class="alert alert-warning alert-dismissible fade show"
                role="alert">
                <strong><i class="bi bi-exclamation-triangle"></i> {{ __('warning') }}</strong>
                {{ emailErrorMessage }}
                <button type="button" class="btn-close" data-bs-dismiss="alert" :aria-label="__('close', 'Close')"></button>
            </div>

            <div class="row">

                <div class="form-group col-12 col-md-6">
                    <label for="type">{{ __('type') }} <i class="text-danger">*</i></label>
                    <AppSelect id="type" v-model="type" :placeholder="__('select_type')"
                        :options="[{ id: 'default', name: __('default') }, { id: 'user', name: __('customer') }]" />
                </div>

                <div class="form-group col-12 col-md-6">
                    <label for="title"> {{ __('title') }} <i class="text-danger">*</i></label>
                    <input type="text" name="title" id="title" required v-model="title" class="form-control"
                        :placeholder="__('title')">
                </div>

                <div class="form-group col-12" v-if="type === 'user'">
                    <label> {{ __('customer') }}<small class="text-muted ml-1">({{ __('ex_100_205_360', 'Ex: 100, 205, 360') }})</small></label>
                    <AppSelect v-model="typeIdsList" :placeholder="__('select_customer')" :options="userOptions" label-key="label" multiple
                        :internal-search="false" :loading="loadingUsers" @search-change="searchUsers" />

                </div>

                <div class="form-group col-12">
                    <label for="message"> {{ __('message') }} <i class="text-danger">*</i> <code>[Customer Name]</code></label>
                    <div class="type-list d-flex flex-wrap gap-2 mb-2">
                        <span v-for="template in email_templates_options" :key="template.id"
                            :class="['btn', { 'btn-primary': selected_template_id === template.id, 'btn-outline-primary': selected_template_id !== template.id }, 'btn-sm']"
                            @click="selectTemplate(template)">
                            {{ template.type }}
                        </span>
                    </div>
                    <div class="mb-3">
                        <rich-editor :placeholder="__('enter_message', 'Enter message')" v-model="message" />
                    </div>
                </div>

                <div class="form-group col-12">
                    <div class="form-check">
                        <input name="include_header_footer" id="include_header_footer" v-model="include_header_footer" type="checkbox"
                            class="form-check-input">
                        <label for="include_header_footer" class="form-check-label">{{ __('include_default_header_footer', 'Add default header and footer') }}</label>
                    </div>
                    <small class="form-text text-muted d-block">
                        {{ include_header_footer
                            ? __('include_default_header_footer_on', 'Header: store logo and name. Footer: store address, support email, support number and copyright from Store Settings.')
                            : __('include_default_header_footer_off', 'The mail will contain only your message, without the store header and footer.') }}
                    </small>
                </div>

                <div class="form-group col-12">
                    <div class="form-check">
                        <input name="include_image" id="include_image" v-model="include_image" type="checkbox"
                            class="form-check-input">
                        <label for="include_image" class="form-check-label">{{ __('include_image') }}</label>
                    </div>
                </div>
                <div class="form-group col-12" v-if="(include_image === true && id) || include_image === true">

                    <!-- Image or PDF attachment; the name stays shown if the box is hidden and shown again. -->
                    <file-drop-zone name="email_image" accept="image/*,application/pdf"
                        :placeholder-name="image && image.name ? __('selected_file_name') + ' ' + image.name : ''"
                        @change="handleFileUpload" />
                    <div class="row mt-2" v-if="image_url">
                        <div class="col-6 col-md-3">
                            <img class="custom-image" :src="image_url" :title="__('store_logo', 'Store Logo')" :alt="__('store_logo', 'Store Logo')" />
                        </div>
                    </div>
                </div>
            </div>
            <button ref="dummy_submit" class="d-none"></button>
        </form>
    </b-modal>
</template>

<script>
import axios from 'axios';
import CustomerSearchMixin from '../../mixins/CustomerSearchMixin';
export default {
    mixins: [CustomerSearchMixin],
    props: ['record', 'users', 'email_templates'],
    components: {
        },
    data: function () {
        return {
            isLoading: false,
            id: this.record ? this.record.id : null,
            type: this.record ? this.record.type : "",
            type_ids: this.record ? this.record.type_id : [],
            type_id: this.record ? this.record.type_id : 0,
            selected_template_id: null, // template whose text was put in the message (button highlight)
            title: this.record ? this.record.title : "",
            message: this.record ? this.record.message : "",
            include_image: false,
            include_header_footer: true, // store logo / name on top, contact details and copyright at the bottom
            image: this.record ? this.record.image : "",
            image_url: this.record ? this.record.image : "",

            emailError: false,
            emailErrorMessage: "",
        };
    },
    computed: {
        // Recipients as an array for the dropdown; saved as before (comma-joined ids).
        typeIdsList: {
            get() {
                const v = this.type_ids;
                if (Array.isArray(v)) return v;
                return v === null || v === undefined || v === '' ? [] : String(v).split(',').filter(Boolean);
            },
            set(val) { this.type_ids = val; },
        },
        modal_title: function () {
            let title = this.id ? __('edit') : __('add');
            title += " ";
            title += __('email');
            return title;
        },
        email_templates_options() {
            return this.email_templates.map(template => ({
                id: template.id,
                type: template.type,
                title: template.title,
                message: template.message,
            }));
        },
    },
    methods: {
        showModal() {
            this.$refs['my-modal'].show()
        },
        hideModal() {
            this.$refs['my-modal'].hide()
        },
        selectTemplate(template) {
            this.selected_template_id = template.id;
            this.message = template.message;
        },
        handleFileUpload(file) {
            if (!file) return;
            this.image = file;
            this.image_url = URL.createObjectURL(this.image);
        },
        saveRecord: function () {
            let vm = this;
            // The dropdowns have no native "required": check them here.
            if (!this.type) { this.showError(__('select_type', 'Select type')); return; }
            if (this.type === 'user' && !this.typeIdsList.length) { this.showError(__('select_customer', 'Select customer')); return; }
            this.isLoading = true;
            let formData = new FormData();
            if (this.id) {
                formData.append('id', this.id);
            }
            formData.append('type', this.type);
            formData.append('type_ids', this.type_ids);
            formData.append('type_id', this.type_id);
            // Only send a link when there is one; a missing value used to go out as the text "undefined" (ADMIN-102).
            if (this.type_link !== undefined && this.type_link !== null && String(this.type_link).trim() !== '') {
                formData.append('type_link', this.type_link);
            }
            formData.append('title', this.title);
            formData.append('message', this.message);
            formData.append('include_image', this.include_image);
            formData.append('include_header_footer', this.include_header_footer);
            formData.append('image', this.image);
            let url = this.$apiUrl + '/emails/save';
            if (this.id) {
                url = this.$apiUrl + '/emails/update';
            }
            axios.post(url, formData, {
                headers: {
                    'Content-Type': 'multipart/form-data'
                }
            }).then(res => {
                let data = res.data;
                if (data.status === 1) {
                    let email = data.data;

                    if (email && email?.status === 0) {
                        this.emailError = true;
                        this.emailErrorMessage = email.message;
                    }

                    setTimeout(function () {
                        vm.$eventBus.$emit('emailSaved', data.message);
                        vm.hideModal();
                        vm.$swal.close();
                        vm.$router.push({ path: '/emails' });
                    }, 2000);
                } else {
                    vm.showError(data.message);
                    vm.isLoading = false;
                }
            }).catch(error => {
                vm.isLoading = false;

                if (error.message) {
                    this.showError(error.message);
                } else if (error.request.statusText && error.request.statusText !== "" && typeof error.request.statusText !== 'undefined') {
                    this.showError(error.request.statusText);
                } else {
                    this.showError(__('something_went_wrong', 'Something went wrong!'));
                }
            });
        }
    },
    watch: {
        // The customer picker loads its first matches only when it is shown
        type: { immediate: true, handler(t) { if (t === 'user') this.loadCustomers(); } },
    },
    mounted() {
        this.seedCustomers(this.users);
        this.showModal();
    }
}
</script>

<style scoped></style>
