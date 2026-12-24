<template>
    <b-modal ref="my-modal" :title="modal_title" @hidden="$emit('modalClose')" size="lg" scrollable no-close-on-backdrop
        no-fade static id="mymodal">
        <template #footer><div class="d-flex justify-content-end gap-2 w-100">
            <b-button variant="outline-secondary" @click="hideModal">{{ __('cancel') }}</b-button>
            <b-button variant="primary" @click="$refs['dummy_submit'].click()" :disabled="isLoading">
                <i class="bi bi-cursor-fill" aria-hidden="true"></i> {{ __('send', 'Send') }}
                <b-spinner v-if="isLoading" small :label="__('spinning', 'Spinning')"></b-spinner>
            </b-button>
        </div></template>
        <form ref="my-form" @submit.prevent="saveRecord">


            <div class="row">

                <div class="form-group col-12 col-md-6">
                    <label for="type">{{ __('type') }} <span class="text-danger">*</span></label>
                    <AppSelect id="type" v-model="type" :placeholder="__('select_type')"
                        :options="notificationTypeOptions" />
                </div>
                <div class="form-group col-12 col-md-6">
                    <label for="title"> {{ __('title') }} <span class="text-danger">*</span></label>
                    <input type="text" name="title" id="title" required v-model="title" class="form-control"
                        :placeholder="__('title')">
                </div>

                <div class="form-group col-12" v-if="type === 'url'">
                    <label for="type_link"> {{ __('type_link') }} <span class="text-danger">*</span></label>
                    <input id="type_link" type="url" class="form-control" v-model="type_link" :placeholder="__('type_link')">
                </div>
                <!--customer-->
                <div class="form-group col-12" v-if="type === 'user'">
                    <label> {{ __('customer') }} <span class="text-danger">*</span></label>
                    <AppSelect v-model="typeIdsList" :placeholder="__('select_customer')" :options="userOptions" label-key="label" multiple
                        :internal-search="false" :loading="loadingUsers" @search-change="searchUsers" />
                </div>
                <!--sellers-->
                <div class="form-group col-12" v-if="type === 'seller'">
                    <label> {{ __('seller') }} <span class="text-danger">*</span></label>
                    <AppSelect v-model="typeIdsList" :placeholder="__('select_seller')" :options="sellers_options" label-key="text" multiple />
                </div>
                <!--delivery boys-->
                <div class="form-group col-12" v-if="type === 'delivery_boy'">
                    <label> {{ __('delivery_boys') }} <span class="text-danger">*</span></label>
                    <AppSelect v-model="typeIdsList" :placeholder="__('select_delivery_boy')" :options="delivery_boys_options" label-key="text" multiple />
                </div>

                <div class="form-group col-12" v-if="type === 'category'">
                    <label for="category"> {{ __('categories') }} <span class="text-danger">*</span></label>
                    <AppSelect id="category" v-model="type_id" :placeholder="__('select_category')"
                        :options="(categories || []).map(c => ({ id: c.id, name: c.name }))" />
                </div>
                <div class="form-group col-12" v-if="type === 'product'">
                    <label for="product"> {{ __('products') }} <span class="text-danger">*</span></label>
                    <AppSelect id="product" v-model="type_id" :options="(products || []).map(x => ({ id: x.id, name: x.name }))"
                        :placeholder="__('select_product')" />
                </div>

                <!--store: opens the store page in the customer app-->
                <div class="form-group col-12" v-if="type === 'store'">
                    <label for="store"> {{ __('store') }} <span class="text-danger">*</span></label>
                    <AppSelect id="store" v-model="type_id" :options="(sellers || []).map(x => ({ id: x.id, name: x.store_name || x.name }))"
                        :placeholder="__('select_store')" />
                </div>

                <div class="form-group col-12">
                    <label for="message"> {{ __('message') }} <span class="text-danger">*</span></label>
                    <textarea name="message" id="message" v-model="message" rows="5" class="form-control"
                        :placeholder="__('enter_notification_message_here')"></textarea>
                </div>

                <div class="form-group col-12">
                    <div class="form-check">
                        <input name="include_image" id="include_image" v-model="include_image" type="checkbox"
                            class="form-check-input">
                        <label for="include_image" class="form-check-label">{{ __('include_image') }}</label>
                    </div>
                </div>
                <div class="form-group col-12" v-if="(include_image === true && id) || include_image === true">


                    <!-- The name stays shown if the box is hidden and shown again. -->
                    <file-drop-zone name="notification_image" accept="image/*"
                        :placeholder-name="image && image.name ? __('selected_file_name') + ' ' + image.name : ''"
                        @change="handleFileUpload" />
                    <div class="row mt-2" v-if="image_url">
                        <div class="col-6 col-md-3">
                            <img class="custom-image" :src="image_url" :title="__('notification_image', 'Notification image')" :alt="__('notification_image', 'Notification image')" />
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

// Types the API sends to every customer (NotificationsApiController@save: default, category, product, store, url).
const BROADCAST_TYPES = ['default', 'category', 'product', 'store', 'url'];

export default {
    mixins: [CustomerSearchMixin],
    props: ['record', 'users', 'sellers', 'delivery_boys', 'categories', 'products'],
        data: function () {
        return {
            isLoading: false,
            id: this.record ? this.record.id : null,
            type: this.record ? this.record.type : "",
            type_ids: this.record ? this.record.type_id : [],
            type_id: this.record ? this.record.type_id : 0,
            type_link: this.record ? this.record.type_link : "",
            title: this.record ? this.record.title : "",
            message: this.record ? this.record.message : "",
            include_image: false,
            image: this.record ? this.record.image : "",
            image_url: this.record ? this.record.image : "",

        };
    },
    computed: {
        notificationTypeOptions() {
            return ['default', 'category', 'product', 'store', 'user', 'seller', 'delivery_boy', 'url'].map(id => ({
                id, name: id === 'user' ? __('customer') : __(id),
            }));
        },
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
            if (!this.id) return __('send_notification');
            return __('edit') + ' ' + __('notification');
        },

        sellers_options: function () {
            var temp = [];
            this.sellers.forEach(seller => {
                temp.push({ id: seller.id, text: seller.name })
            });
            return temp;
        },

        delivery_boys_options: function () {
            var temp = [];
            this.delivery_boys.forEach(delivery_boy => {
                temp.push({ id: delivery_boy.id, text: delivery_boy.name })
            });
            return temp;
        },

    },
    methods: {
        showModal() {
            this.$refs['my-modal'].show()
        },
        hideModal() {
            this.$refs['my-modal'].hide()
        },
        handleFileUpload(file) {
            if (!file) return;
            this.image = file;
            this.image_url = URL.createObjectURL(this.image);
        },
        saveRecord: function () {
            // The dropdowns have no native "required": check them here.
            if (!this.type) { this.showError(__('select_type', 'Select type')); return; }
            if (['user', 'seller', 'delivery_boy'].includes(this.type) && !this.typeIdsList.length) {
                this.showError(__('please_select_at_least_one', 'Select at least one recipient.')); return;
            }
            if (['category', 'product', 'store'].includes(this.type) && (!this.type_id || this.type_id === '0')) {
                this.showError(this.type === 'category' ? __('select_category') : (this.type === 'store' ? __('select_store') : __('select_product'))); return;
            }
            // These types go to every customer with the app: ask first.
            if (BROADCAST_TYPES.includes(this.type)) {
                this.$swal.fire({
                    title: __('send_to_all_customers', 'Send to all customers?'),
                    text: __('send_to_all_customers_text', 'This notification goes to every customer who uses the app. It cannot be recalled.'),
                    icon: 'question',
                    showCancelButton: true,
                    confirmButtonText: __('send', 'Send'),
                    cancelButtonText: __('cancel'),
                    confirmButtonColor: 'var(--theme-primary-500)',
                                    }).then(result => { if (result.value) this.sendNotification(); });
                return;
            }
            this.sendNotification();
        },
        sendNotification() {
            let vm = this;
            this.isLoading = true;
            let formData = new FormData();
            if (this.id) {
                formData.append('id', this.id);
            }
            formData.append('type', this.type);
            const typeIds = Array.isArray(this.type_ids) ? this.type_ids.join(',') : (this.type_ids || '');
            formData.append('type_ids', typeIds);
            formData.append('type_id', this.type_id);
            formData.append('type_link', this.type_link);
            formData.append('title', this.title);
            formData.append('message', this.message);
            formData.append('include_image', this.include_image);
            formData.append('image', this.image);
            let url = this.$apiUrl + '/notifications/save';
            if (this.id) {
                url = this.$apiUrl + '/notifications/update';
            }
            axios.post(url, formData, {
                headers: {
                    'Content-Type': 'multipart/form-data'
                }
            }).then(res => {
                let data = res.data;
                if (data.status === 1) {
                    let notification = data.data;
                    vm.isLoading = false;

                    // Saved but no push (no device registered): say so and close. The form used to stay open, and each
                    // further Send saved the notification again.
                    if (notification && notification?.status === 0) {
                        this.$swal.fire({
                            icon: 'warning',
                            title: __('notification_saved_successfully'),
                            text: this.__('notification_saved_no_push', 'No push was sent: the selected recipients have no app or browser registered for notifications. Customers still see it in their notification list. Do not send it again.'),
                        });
                        vm.$eventBus.$emit('notificationRefresh');
                        vm.hideModal();
                        vm.$router.push({ path: '/notifications' });
                        return;
                    }

                    vm.$eventBus.$emit('notificationSaved', data.message);
                    vm.hideModal();
                    vm.$router.push({ path: '/notifications' });
                } else {
                    vm.showError(data.message);
                    vm.isLoading = false;
                }
            }).catch(error => {
                vm.isLoading = false;

                if (error.response?.data?.message) {
                    this.showError(error.response.data.message);
                } else if (error.message) {
                    this.showError(error.message);
                } else if (error.request?.statusText && error.request.statusText !== "" && typeof error.request.statusText !== 'undefined') {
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

<style scoped>
#message {
    min-height: 120px;
}
.form-check-label {
    color: var(--ui-text);
    font-size: 13px;
    cursor: pointer;
}
</style>
