<template>
    <b-modal ref="my-modal" :title="modal_title" @hidden="$emit('modalClose')" no-fade static size="lg">
        <template #footer><div class="d-flex justify-content-end gap-2 w-100">
            <b-button variant="outline-secondary" class="rr-btn" @click="hideModal">{{ __('cancel') }}</b-button>
            <b-button variant="primary" class="rr-btn" @click="$refs['dummy_submit'].click()" :disabled="isLoading">{{ __('save') }}
                <b-spinner v-if="isLoading" small :label="__('spinning')"></b-spinner>
            </b-button>
        </div></template>
        <form ref="my-form" @submit.prevent="saveRecord">
            <div class="row">
                <div class="col-md-12">
                    <div class="form-group">

                        <!-- Customer Details for Delivery Boy -->
                        <div v-if="login_user.role_id == 4 && order_details"
                            class="rr-section mb-3">
                            <h6 class="rr-section-title">
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="none"
                                    xmlns="http://www.w3.org/2000/svg" class="me-2 text-primary d-inline-block align-middle">
                                    <path d="M20 21C20 16.5817 16.4183 13 12 13C7.58172 13 4 16.5817 4 21"
                                        stroke="currentColor" stroke-width="2" stroke-linecap="round"
                                        stroke-linejoin="round" />
                                    <circle cx="12" cy="7" r="4" stroke="currentColor" stroke-width="2"
                                        stroke-linecap="round" stroke-linejoin="round" />
                                </svg>
                                {{ __('customer_details', 'Customer Details') }}
                            </h6>
                            <div class="row">
                                <div class="col-md-6 mb-2">
                                    <span class="small text-muted d-block">{{ __('name') }}</span>
                                    <span class="fw-bold small">{{ record.customer_name || record.name }}</span>
                                </div>
                                <div class="col-md-6 mb-2">
                                    <span class="small text-muted d-block">{{ __('mobile') }}</span>
                                    <!-- Tap to call (masked numbers are shown but not dialled) -->
                                    <a v-if="pickupTel" :href="pickupTel" class="fw-bold small">{{ pickupPhone }}</a>
                                    <span v-else class="fw-bold small">{{ pickupPhone || '-' }}</span>
                                </div>
                                <div class="col-12">
                                    <span class="small text-muted d-block">{{ __('address') }}</span>
                                    <span class="fw-bold small text-wrap d-block">{{ order_details.order_address
                                        }}</span>
                                    <a v-if="pickupMapsUrl" :href="pickupMapsUrl" target="_blank" rel="noopener noreferrer"
                                        class="btn btn-sm btn-outline-primary mt-2">
                                        <i class="bi bi-signpost-2" aria-hidden="true"></i> {{ __('open_in_maps', 'Open in Maps') }}
                                    </a>
                                </div>
                            </div>
                        </div>

                        <!-- Return Item Summary -->
                        <div class="rr-section mb-3">
                            <h6 class="rr-section-title">
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="none"
                                    xmlns="http://www.w3.org/2000/svg" class="me-2 text-primary d-inline-block align-middle">
                                    <path d="M12 2L2 7L12 12L22 7L12 2Z" stroke="currentColor" stroke-width="2"
                                        stroke-linecap="round" stroke-linejoin="round" />
                                    <path d="M2 17L12 22L22 17" stroke="currentColor" stroke-width="2"
                                        stroke-linecap="round" stroke-linejoin="round" />
                                    <path d="M2 12L12 17L22 12" stroke="currentColor" stroke-width="2"
                                        stroke-linecap="round" stroke-linejoin="round" />
                                </svg>
                                {{ __('return_item', 'Return Item') }}
                            </h6>
                            <div class="d-flex align-items-center">
                                <div class="flex-grow-1">
                                    <div class="fw-bold small text-dark mb-1">{{ record.product_name }}</div>
                                    <div class="small text-muted"><bdi>{{ record.variant_name }}</bdi> | {{ __('quantity') }}: {{
                                        record.quantity }}</div>
                                    <div class="small text-primary fw-bold mt-1">{{ $currency }} {{ $money(record.sub_total) }}
                                    </div>
                                </div>
                            </div>
                            <!-- The customer's own words, so the decision is made with the reason in view -->
                            <div v-if="record.reason" class="rr-reason mt-2">
                                <span class="small text-muted d-block">{{ __('customer_reason', "Customer's reason") }}</span>
                                <p class="rr-reason__text mb-0">{{ record.reason }}</p>
                            </div>
                            <div v-if="reasonImages.length" class="rr-reason-images mt-2">
                                <a v-for="(img, i) in reasonImages" :key="i" :href="img" target="_blank" rel="noopener"
                                    :aria-label="__('open_image', 'Open image') + ' ' + (i + 1)">
                                    <img :src="img" alt="" loading="lazy">
                                </a>
                            </div>
                        </div>

                        <label id="rr-status-label" class="form-label rr-label mb-2">{{ __('status') }} <span
                                class="text-danger">*</span></label>
                        <!-- Status choices as a keyboard radio group: Tab lands on the chosen card, arrow keys move.
                             Each role sees only its own steps (statusOptions). -->
                        <div class="row g-2" role="radiogroup" aria-labelledby="rr-status-label"
                            @keydown="onStatusKey">
                            <div v-for="opt in statusOptions" :key="opt.value" class="col-lg-3 col-md-4 col-6 mb-2">
                                <button type="button" role="radio" ref="statusBtn"
                                    class="card h-100 border-2 status-card w-100"
                                    :class="isStatus(opt.value) ? opt.cls : 'border-light'"
                                    :aria-checked="isStatus(opt.value) ? 'true' : 'false'"
                                    :tabindex="isStatus(opt.value) || (!hasStatusChoice && opt === statusOptions[0]) ? 0 : -1"
                                    @click="returnRequest.status = opt.value">
                                    <span
                                        class="card-body text-center d-flex flex-column justify-content-center align-items-center rr-status-body w-100">
                                        <i class="bi rr-status-icon" :class="opt.icon" aria-hidden="true"></i>
                                        <span class="fw-bold small">{{ opt.label }}</span>
                                    </span>
                                </button>
                            </div>
                        </div>
                    </div>

                    <input type="hidden" v-model="returnRequest.order_id">

                    <!-- Show delivery boy assignment only if user is not delivery boy and status is Delivery Boy Assigned -->
                    <div class="form-group mt-4" v-if="returnRequest.status == 4 && login_user.role_id != 4">
                        <label for="delivery_boy_id" class="form-label rr-label">{{ __('assign_delivery_boy') }} <span
                                class="text-danger">*</span></label>
                        <AppSelect id="delivery_boy_id" v-model="returnRequest.delivery_boy_id" :options="(deliveryBoys || []).map(b => ({ id: b.id, name: getDisplayName(b.name) }))"
                            :placeholder="__('select_delivery_boy')" />
                    </div>

                    <!-- Show cancellation reason only if status is Cancelled -->
                    <div class="form-group mt-4" v-if="returnRequest.status == 7">
                        <label for="cancellation_reason" class="form-label rr-label">{{ __('cancellation_reason') }}
                            <span class="text-danger">*</span></label>
                        <textarea name="cancellation_reason" id="cancellation_reason"
                            v-model="returnRequest.cancellation_reason" class="form-control"
                            :placeholder="__('enter_cancellation_reason', 'Enter cancellation reason')" rows="3" required></textarea>
                    </div>
                </div>

                <div class="col-md-12 mt-4">
                    <div class="form-group">
                        <!-- A rejection needs a reason (status 3 = Rejected): the "*" makes the form check it before saving. -->
                        <label for="remark" class="form-label rr-label">{{ __('remark') }} <i class="text-danger" v-if="String(returnRequest.status) === '3'">*</i></label>
                        <textarea name="remark" id="remark" ref="remark" v-model="returnRequest.remark" class="form-control"
                            :class="{ 'is-invalid': remarkError }" :aria-invalid="remarkError ? 'true' : null"
                            aria-describedby="remark-error"
                            :placeholder="__('enter_remark', 'Enter Remark')" rows="3"></textarea>
                        <div v-if="remarkError" id="remark-error" class="invalid-feedback d-block">{{ remarkError }}</div>
                    </div>
                </div>
            </div>
            <button ref="dummy_submit" class="d-none"></button>
        </form>
    </b-modal>
</template>

<script>
import { orderMapsUrl } from '../../utils/orderContact';
import axios from 'axios';
import Auth from '../../Auth.js';

// Empty notes show as an empty box (older saves stored the text "null")
const savedText = v => (v && v !== 'null' ? v : '');

export default {
    props: ['record'],
    data: function () {
        return {
            isLoading: false,
            login_user: Auth.user,
            deliveryBoys: '',
            delivery_boy_id: '',
            returnRequest: {
                id: this.record ? this.record.id : null,
                status: this.record ? this.record.status : "",
                order_id: this.record ? this.record.order_id : "",
                delivery_boy_id: this.record ? this.record.delivery_boy_id : 0,
                remark: this.record ? savedText(this.record.remarks) : "",
                cancellation_reason: this.record ? savedText(this.record.cancellation_reason) : "",
            },
            order_details: null,
            remarkError: '',
            // status when the modal opened: the approve confirmation only asks when the status really changes to approved
            initialStatus: this.record ? String(this.record.status) : '',
        };
    },
    computed: {
        // Return pickup (delivery boy): the customer's number as a tel: link and the order address as a Maps link
        pickupPhone() {
            return String(this.record?.customer_mobile || this.order_details?.order_mobile || '').trim();
        },
        pickupTel() {
            const p = this.pickupPhone;
            if (!p || p.includes('*')) return '';
            const digits = p.replace(/[^0-9+]/g, '');
            return digits ? 'tel:' + digits : '';
        },
        pickupMapsUrl() {
            return orderMapsUrl({ ...(this.order_details || {}), order_address: this.order_details?.order_address });
        },
        // Status cards per role: seller = pending / assigned / approve / reject, delivery boy = pickup steps, admin = all.
        statusOptions() {
            const all = {
                1: { icon: 'bi-arrow-repeat', cls: 'border-warning bg-warning bg-opacity-10', label: this.__('pending') },
                4: { icon: 'bi-person', cls: 'border-info bg-info bg-opacity-10', label: this.__('delivery_boy_assigned') },
                5: { icon: 'bi-truck', cls: 'border-primary bg-primary bg-opacity-10', label: this.__('out_for_pickup') },
                6: { icon: 'bi-box-seam', cls: 'border-secondary bg-secondary bg-opacity-10', label: this.__('received_from_customer') },
                8: { icon: 'bi-shop', cls: 'border-dark bg-dark bg-opacity-10', label: this.__('return_to_seller') },
                2: { icon: 'bi-check-circle', cls: 'border-success bg-success bg-opacity-10', label: this.__('approve') },
                3: { icon: 'bi-x-circle', cls: 'border-danger bg-danger bg-opacity-10', label: this.__('reject') },
                7: { icon: 'bi-slash-circle', cls: 'border-danger bg-danger bg-opacity-10', label: this.__('cancelled') },
            };
            const role = Number(this.login_user.role_id);
            const order = role === 3 ? [1, 4, 2, 3] : (role === 4 ? [5, 6, 8, 7] : [1, 4, 5, 6, 8, 2, 3, 7]);
            return order.map(v => ({ value: String(v), ...all[v] }));
        },
        hasStatusChoice() {
            return this.statusOptions.some(o => this.isStatus(o.value));
        },
        // Images sent with the request, if the API returns any (string list, JSON string or comma list)
        reasonImages() {
            let v = this.record && (this.record.images || this.record.image_urls);
            if (!v) return [];
            if (typeof v === 'string') {
                try { v = JSON.parse(v); } catch (e) { v = v.split(','); }
            }
            return (Array.isArray(v) ? v : []).map(x => String(x || '').trim()).filter(Boolean);
        },
        modal_title: function () {
            let title = this.returnRequest.id ? __('edit') : __('add');
            title += ' ' + __('return_requests');
            return title;
        },
    },
    methods: {
        isStatus(v) {
            return String(this.returnRequest.status) === String(v);
        },
        // Arrow keys move the choice (and focus) like a native radio group
        onStatusKey(e) {
            const step = { ArrowRight: 1, ArrowDown: 1, ArrowLeft: -1, ArrowUp: -1 }[e.key];
            if (!step) return;
            e.preventDefault();
            const opts = this.statusOptions;
            const cur = opts.findIndex(o => this.isStatus(o.value));
            const rtl = document.documentElement.dir === 'rtl' && (e.key === 'ArrowLeft' || e.key === 'ArrowRight');
            const next = ((cur < 0 ? 0 : cur + (rtl ? -step : step)) + opts.length) % opts.length;
            this.returnRequest.status = opts[next].value;
            this.$nextTick(() => {
                const btns = this.$refs.statusBtn || [];
                if (btns[next]) btns[next].focus();
            });
        },
        // Approve refunds the item: ask first and show the amount (item total; the wallet credit can be lower after
        // order-level discounts, the server works out the exact figure).
        confirmApprove() {
            if (String(this.returnRequest.status) !== '2' || this.initialStatus === '2') return Promise.resolve(true);
            const amount = this.$currency + ' ' + this.$money(this.record.sub_total);
            return this.$swal.fire({
                title: this.__('approve_return_q', 'Approve this return?'),
                text: this.__('approve_return_refund_text', 'Up to :amount will be refunded to the customer wallet. This cannot be undone.')
                    .replace(':amount', amount),
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: this.__('approve_and_refund', 'Approve and refund'),
                cancelButtonText: this.__('cancel', 'Cancel'),
                confirmButtonColor: 'var(--theme-error-500)',
                            }).then(res => !!res.isConfirmed);
        },
        getDisplayName(name) {
            if (name == null) return '';
            if (typeof name === 'string') return name;
            if (typeof name === 'object' && !Array.isArray(name)) {
                const appLocale = window.appLocale || (window.localStorage && window.localStorage.getItem('lang')) || 'en';
                const forLocale = name[appLocale];
                if (forLocale != null && String(forLocale).trim() !== '') return String(forLocale).trim();
                const firstNonEmpty = Object.values(name).find(val => val != null && String(val).trim() !== '');
                return firstNonEmpty != null ? String(firstNonEmpty).trim() : '';
            }
            return '';
        },
        showModal() {
            this.$refs['my-modal'].show();
            this.getOrder();
        },
        hideModal() {
            this.$refs['my-modal'].hide()
        },

        getOrder() {
            this.isLoading = true

            axios.get(this.$apiUrl + '/orders/view/' + this.record.order_id)
                .then((response) => {

                    this.isLoading = false
                    let data = response.data;
                    if (data.status === 1) {
                        this.deliveryBoys = response.data.data.deliveryBoys;
                        this.order_details = response.data.data.order;
                    } else {
                        this.showError(data.message);
                        setTimeout(() => {
                            this.$router.back();
                        }, 1000);
                    }
                }).catch(error => {
                    this.isLoading = false;
                    if (error.request && error.request.statusText) {
                        this.showError(error.request.statusText);
                    } else if (error.message) {
                        this.showError(error.message);
                    } else {
                        this.showError(__('something_went_wrong', 'Something went wrong!'));
                    }
                });
        },

        saveRecord: function () {
            this.remarkError = '';
            if (!this.hasStatusChoice) {
                this.showError(this.__('select_status', 'Please select a status'));
                return;
            }
            // Reject needs a remark the customer can read
            if (String(this.returnRequest.status) === '3' && !String(this.returnRequest.remark || '').trim()) {
                this.remarkError = this.__('reject_remark_required', 'Enter a remark to tell the customer why the return is rejected.');
                this.showError(this.remarkError);
                this.$nextTick(() => this.$refs.remark && this.$refs.remark.focus());
                return;
            }
            this.confirmApprove().then(ok => { if (ok) this.submitRecord(); });
        },
        submitRecord() {
            let vm = this;
            this.isLoading = true;
            let formObject = this.returnRequest;
            let formData = new FormData();
            for (let key in formObject) {
                formData.append(key, formObject[key] ?? '');
            }

            // Determine API endpoint based on user role
            let url = this.$apiUrl + '/return_requests/update';
            if (this.login_user.role_id == 3) { // Seller
                url = this.$apiUrl + '/seller/return_request_status_update';
            } else if (this.login_user.role_id == 4) { // Delivery Boy
                url = this.$apiUrl + '/delivery_boy/return_request_status_update';
            }
            // Admin (role_id 1, 2) uses default /return_requests/update

            axios.post(url, formData).then(res => {
                let data = res.data;
                if (data.status === 1) {
                    this.$eventBus.$emit('returnRequestSaved', data.message);
                    this.hideModal();
                } else {
                    vm.showError(data.message);
                    vm.isLoading = false;
                }
            }).catch(error => {
                vm.isLoading = false;
                const msg = error && error.response && error.response.data && error.response.data.message;
                if (msg) {
                    this.showError(msg);
                } else if (error.request && error.request.statusText) {
                    this.showError(error.request.statusText);
                } else if (error.message) {
                    this.showError(error.message);
                } else {
                    this.showError(__('something_went_wrong', 'Something went wrong!'));
                }
            });
        }

    },
    watch: {
        'returnRequest.status'() { this.remarkError = ''; },
        'returnRequest.remark'(v) { if (String(v || '').trim()) this.remarkError = ''; },
    },
    mounted() {
        this.showModal();
    }
}
</script>

<style scoped>
/* Section blocks (same look as order detail cards) */
.rr-section {
    padding: 14px 16px;
    background: var(--ui-surface-muted);
    border: 1px solid var(--ui-border);
    border-radius: var(--ui-radius-lg);
    font-size: 13px;
}

.rr-section-title {
    display: flex;
    align-items: center;
    margin-bottom: 10px;
    font-family: var(--ui-font);
    font-weight: 700;
    font-size: 14px;
    color: var(--ui-heading);
}

.rr-label {
    font-family: var(--ui-font);
    font-weight: 600;
    font-size: 13px;
    color: var(--ui-heading);
}

.rr-btn {
    height: 38px;
    padding: 0 16px;
    font-size: 13px;
    font-weight: 600;
    border-radius: var(--ui-radius);
}

.status-card {
    /* reset button look (the cards are <button role="radio">) */
    padding: 0;
    font: inherit;
    text-align: center;
    cursor: pointer !important;
    transition: all 0.2s ease-in-out !important;
    border: 1px solid var(--ui-border) !important;
    border-radius: var(--ui-radius) !important;
}

.status-card:focus-visible {
    outline: 2px solid var(--theme-primary-500) !important;
    outline-offset: 2px;
}

.status-card:hover {
    transform: translateY(-1px) !important;
    box-shadow: var(--ui-shadow) !important;
}

.rr-status-body {
    padding: 10px 8px;
    gap: 4px;
}

.rr-status-icon {
    font-size: 18px;
    line-height: 1;
}

.rr-status-body .small {
    font-size: 12px;
    line-height: 16px;
}

/* Active status overrides to combat .card !important rules in global CSS */
.status-card.bg-warning {
    background-color: color-mix(in srgb, var(--theme-warn-500) 15%, transparent) !important;
    border: 2px solid var(--theme-warn-500) !important;
    color: var(--theme-warn-800) !important;
}

.status-card.bg-info {
    background-color: color-mix(in srgb, var(--theme-info-400) 15%, transparent) !important;
    border: 2px solid var(--theme-info-500) !important;
    color: var(--theme-info-700) !important;
}

.status-card.bg-success {
    background-color: color-mix(in srgb, var(--theme-success-500) 15%, transparent) !important;
    border: 2px solid var(--theme-success-500) !important;
    color: var(--theme-success-800) !important;
}

.status-card.bg-danger {
    background-color: color-mix(in srgb, var(--theme-error-500) 15%, transparent) !important;
    border: 2px solid var(--theme-error-500) !important;
    color: var(--theme-error-800) !important;
}

.status-card.bg-primary {
    background-color: color-mix(in srgb, var(--theme-primary-500) 15%, transparent) !important;
    border: 2px solid var(--theme-primary-500) !important;
    color: var(--theme-primary-700) !important;
}

.status-card.bg-secondary {
    background-color: color-mix(in srgb, var(--theme-neutral-500) 15%, transparent) !important;
    border: 2px solid var(--theme-neutral-500) !important;
    color: var(--theme-neutral-700) !important;
}

/* Return to Seller: the heading colour flips with the theme, so the outline shows in light and dark */
.status-card.bg-dark {
    background-color: color-mix(in srgb, var(--ui-heading) 12%, transparent) !important;
    border: 2px solid var(--ui-heading) !important;
    color: var(--ui-heading) !important;
}

/* Inactive states / fallback border-light styling */
.status-card.border-light {
    border: 1px solid var(--ui-border) !important;
    background-color: var(--ui-surface) !important;
    color: var(--ui-text) !important;
}

/* Customer's reason + images in the item summary */
.rr-reason {
    padding-top: 8px;
    border-top: 1px solid var(--ui-border);
}
.rr-reason__text {
    color: var(--ui-text);
    white-space: pre-line;
    word-break: break-word;
}
body.theme-dark .rr-reason__text {
    color: var(--ui-text) !important;
}
.rr-reason-images {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
}
.rr-reason-images img {
    width: 64px;
    height: 64px;
    object-fit: cover;
    border: 1px solid var(--ui-border);
    border-radius: var(--ui-radius-sm);
}
</style>
