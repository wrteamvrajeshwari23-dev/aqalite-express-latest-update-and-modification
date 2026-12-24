<template>
    <!-- Seller panel: add / edit one of the seller's own delivery boys (seller delivery_fleet routes).
         Used by the shared Delivery Boys list (views/DeliveryBoys/DeliveryBoys.vue) in seller mode.
         Parent: ref="riderDialog", then this.$refs.riderDialog.open(item | null); emits "saved" after a successful save. -->
    <b-modal id="add-driver-modal" ref="driver-modal" :title="editingId ? __('edit_delivery_boy', 'Edit Delivery Boy') : __('add_delivery_boy', 'Add Delivery Boy')"
        no-close-on-backdrop static size="lg" scrollable>
        <template #footer>
            <div class="d-flex justify-content-end gap-2 w-100">
                <b-button variant="outline-secondary" @click="$refs['driver-modal'].hide()">{{ __('cancel') }}</b-button>
                <b-button variant="primary" :disabled="isSaving" @click="saveRecord">
                    {{ __('save') }}
                    <b-spinner v-if="isSaving" small></b-spinner>
                </b-button>
            </div>
        </template>

        <div class="row">
            <div class="col-md-6 form-group mb-3">
                <label class="form-label">{{ __('name', 'Name') }}<span class="text-danger">*</span></label>
                <input type="text" class="form-control" v-model="form.name">
            </div>
            <div class="col-md-6 form-group mb-3">
                <label class="form-label">{{ __('mobile', 'Mobile') }}<span class="text-danger">*</span></label>
                <input type="text" class="form-control" v-model="form.mobile">
            </div>
            <template v-if="!editingId">
                <div class="col-md-6 form-group mb-3">
                    <label class="form-label">{{ __('email', 'Email') }}<span class="text-danger">*</span></label>
                    <input type="email" class="form-control" v-model="form.email" autocomplete="off">
                </div>
                <div class="col-md-6 form-group mb-3">
                    <label class="form-label">{{ __('password', 'Password') }}<span class="text-danger">*</span></label>
                    <input type="password" class="form-control" v-model="form.password" autocomplete="new-password">
                </div>
            </template>
            <div class="col-12 form-group mb-3">
                <label class="form-label">{{ __('cities', 'Cities') }}<span class="text-danger">*</span></label>
                <AppSelect v-model="form.cities" :options="cityOptions" multiple :placeholder="__('select_cities', 'Select cities')" />
                <small class="text-muted">{{ __('only_cities_your_store_serves_listed', 'Only the cities your store serves are listed.') }}</small>
            </div>

            <div class="col-12">
                <div class="form-subsection mb-3">
                    <h6 class="form-subsection-title">{{ __('delivery_boy_bonus_details') }}</h6>
                    <div class="row">
                        <div class="col-md-6 form-group mb-3">
                            <label class="form-label">{{ __('bonus_type') }}<span class="text-danger">*</span></label>
                            <AppSelect v-model="form.bonus_type" :placeholder="__('select')"
                                :options="[{ id: '1', name: __('commission') }, { id: '0', name: __('fixed_salaried') }]" />
                        </div>
                        <template v-if="form.bonus_type == 1">
                            <div class="col-md-6 form-group mb-3">
                                <label class="form-label">{{ __('bonus_percentage') }}<span class="text-danger">*</span></label>
                                <input type="number" min="0.1" max="100" step="0.1" class="form-control" v-model="form.bonus_percentage">
                            </div>
                            <div class="col-md-6 form-group mb-0">
                                <label class="form-label">{{ __('minimum_bonus_amount') }}</label>
                                <input type="number" min="0" step="0.1" class="form-control" v-model="form.bonus_min_amount">
                                <small class="text-muted">{{ __('set_0_if_you_want_to_remove_limit') }}</small>
                            </div>
                            <div class="col-md-6 form-group mb-0">
                                <label class="form-label">{{ __('maximum_bonus_amount') }}</label>
                                <input type="number" min="0" step="0.1" class="form-control" v-model="form.bonus_max_amount">
                                <small class="text-muted">{{ __('set_0_if_you_want_to_remove_limit') }}</small>
                            </div>
                        </template>
                    </div>
                </div>
            </div>

            <template v-if="customFields.length">
                <div class="col-12"><h6 class="form-subsection-title">{{ __('custom_fields') }}</h6></div>
                <div class="col-md-6 form-group mb-3" v-for="field in customFields" :key="field.id">
                    <label class="form-label">{{ fieldLabel(field) }}<span class="text-danger" v-if="field.is_required">*</span></label>
                    <input v-if="field.type === 'text'" type="text" class="form-control" v-model="customFieldValues[field.id]">
                    <custom-field-date v-else-if="field.type === 'date'" v-model="customFieldValues[field.id]" :placeholder="fieldLabel(field)"></custom-field-date>
                    <input v-else-if="field.type === 'number'" type="number" class="form-control" v-model="customFieldValues[field.id]">
                    <textarea v-else-if="field.type === 'textarea'" class="form-control" rows="3" v-model="customFieldValues[field.id]"></textarea>
                    <AppSelect v-else-if="field.type === 'dropdown'" v-model="customFieldValues[field.id]"
                        :options="field.options || []" :placeholder="__('select')" />
                    <file-drop-zone v-else-if="field.type === 'file'" compact accept=""
                        :model-value="customFieldFiles[field.id] || null" @change="customFieldFiles[field.id] = $event || null" />
                </div>
            </template>
        </div>
    </b-modal>
</template>

<script>
import axios from "axios";

const emptyForm = () => ({ name: '', mobile: '', email: '', password: '', cities: [], bonus_type: '', bonus_percentage: '', bonus_min_amount: 0, bonus_max_amount: 0 });

export default {
    name: 'SellerRiderDialog',
    props: {
        // The cities the seller's store serves ({ id, name }), from GET seller/delivery_fleet/cities.
        cityOptions: { type: Array, default: () => [] },
    },
    emits: ['saved'],
    data() {
        return {
            isSaving: false,
            editingId: null,
            form: emptyForm(),
            customFields: [],
            languages: [],
            customFieldValues: {},
            customFieldFiles: {},
        };
    },
    created() {
        this.getCustomFields();
    },
    methods: {
        // Field name in the current app language (falls back to the default-language name).
        fieldLabel(field) {
            const locale = window.appLocale || 'en';
            const lang = this.languages.find(l => l.code === locale);
            const tr = lang ? (field.translations || []).find(t => t.language_id === lang.id) : null;
            return tr && tr.name && tr.name.trim() !== '' ? tr.name : field.name;
        },
        getCustomFields() {
            axios.get(this.$apiUrl + '/active_languages').then((res) => {
                this.languages = res.data.data || [];
            }).catch(() => {});
            axios.get(this.$apiUrl + '/custom_fields/list', { params: { module: 'delivery_boy', active_only: 1 } })
                .then((response) => {
                    this.customFields = response.data.data || [];
                }).catch(() => {});
        },
        setCustomFieldValues(existing) {
            const values = {};
            this.customFields.forEach(f => {
                const v = existing[f.id];
                values[f.id] = (f.type !== 'file' && v !== undefined) ? v : '';
            });
            this.customFieldValues = values;
            this.customFieldFiles = {};
        },
        // item = a row of GET seller/delivery_fleet (edit) or null (add).
        open(item) {
            if (item) {
                this.editingId = item.id;
                this.form = {
                    name: item.name, mobile: item.mobile, email: item.email, password: '',
                    cities: this.cityOptions.filter(c => (item.city_ids || []).includes(c.id)).map(c => c.id), // city ids
                    bonus_type: item.bonus_type === null || item.bonus_type === undefined ? '' : String(item.bonus_type),
                    bonus_percentage: item.bonus_percentage || '',
                    bonus_min_amount: item.bonus_min_amount || 0,
                    bonus_max_amount: item.bonus_max_amount || 0,
                };
                this.setCustomFieldValues(item.custom_field_values || {});
            } else {
                this.editingId = null;
                this.form = emptyForm();
                this.setCustomFieldValues({});
            }
            this.$refs['driver-modal'].show();
        },
        saveRecord() {
            if (!this.form.name || !this.form.mobile) {
                this.showError(__('name_and_mobile_are_required', 'Name and mobile are required'));
                return;
            }
            if (!this.form.cities.length) {
                this.showError(__('please_select_at_least_one_city', 'Please select at least one city'));
                return;
            }
            if (!this.editingId && (!this.form.email || !this.form.password)) {
                this.showError(__('email_and_password_are_required', 'Email and password are required'));
                return;
            }

            if (this.form.bonus_type === '') {
                this.showError(__('bonus_type') + ' ' + __('is_required'));
                return;
            }
            if (this.form.bonus_type == 1) {
                const min = parseFloat(this.form.bonus_min_amount) || 0;
                const max = parseFloat(this.form.bonus_max_amount) || 0;
                if (!(parseFloat(this.form.bonus_percentage) > 0)) {
                    this.showError(__('bonus_percentage') + ' ' + __('is_required'));
                    return;
                }
                if (min < 0 || max < 0 || (max !== 0 && min > max)) {
                    this.showError(__('min_bonus_greater_than_max_bonus', 'Minimum bonus amount cannot be greater than maximum bonus amount.'));
                    return;
                }
            }

            for (const field of this.customFields) {
                if (field.is_required) {
                    const filled = field.type === 'file'
                        ? (this.customFieldFiles[field.id] || (this.customFieldValues[field.id] && this.editingId))
                        : String(this.customFieldValues[field.id] ?? '').trim() !== '';
                    if (!filled) {
                        this.showError(field.name + ' ' + __('is_required'));
                        return;
                    }
                }
            }

            const formData = new FormData();
            formData.append('bonus_type', this.form.bonus_type);
            if (this.form.bonus_type == 1) {
                formData.append('bonus_percentage', this.form.bonus_percentage);
                formData.append('bonus_min_amount', this.form.bonus_min_amount || 0);
                formData.append('bonus_max_amount', this.form.bonus_max_amount || 0);
            }
            formData.append('name', this.form.name);
            formData.append('mobile', this.form.mobile);
            this.form.cities.forEach(id => formData.append('city_ids[]', id));

            const textValues = {};
            this.customFields.forEach(field => {
                if (field.type === 'file') {
                    if (this.customFieldFiles[field.id]) formData.append('custom_field_file_' + field.id, this.customFieldFiles[field.id]);
                } else {
                    textValues[field.id] = this.customFieldValues[field.id];
                }
            });
            formData.append('custom_field_values', JSON.stringify(textValues));

            let url = this.$apiUrl + '/seller/delivery_fleet/save';
            if (this.editingId) {
                url = this.$apiUrl + '/seller/delivery_fleet/update';
                formData.append('id', this.editingId);
            } else {
                formData.append('email', this.form.email);
                formData.append('password', this.form.password);
            }

            this.isSaving = true;
            axios.post(url, formData).then((res) => {
                this.isSaving = false;
                if (res.data.status === 1) {
                    this.showMessage('success', res.data.message);
                    this.$refs['driver-modal'].hide();
                    this.$emit('saved');
                } else {
                    this.showError(res.data.message);
                }
            }).catch((error) => {
                this.isSaving = false;
                this.showError(error.response?.data?.message || this.__('something_went_wrong'));
            });
        },
    },
};
</script>

<style scoped>
/* Grouped block inside the add / edit modal (bonus details) */
.form-subsection {
    padding: 16px;
    background: var(--ui-surface-muted);
    border: 1px solid var(--ui-border);
    border-radius: var(--ui-radius-lg);
}
</style>
