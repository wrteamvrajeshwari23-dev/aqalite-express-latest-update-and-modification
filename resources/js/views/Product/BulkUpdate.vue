<template>
    <div>
        <div class="page-heading">
            <page-header :title="__('bulk_update')" :home-to="isSellerRoute ? '/seller/dashboard' : '/dashboard'"
                spacing="mb-2" />

            <section class="section">
                <div class="figma-main-section-card bulk-card mb-4">
                    <div class="card-header">
                        <h4 class="card-title mb-0">{{ __('product_bulk_update_form') }}</h4>
                    </div>
                    <div class="card-body p-3 p-md-4">
                        <div class="alert alert-info mb-4">
                            <div class="d-flex flex-column gap-2">
                                <p class="mb-0 fw-bold">{{
                                    __('always_download_and_use_new_sample_file_if_you_did_updated_admin_panel_version')
                                }}</p>
                                <p class="mb-0">{{ __('read_and_follow_instructions_carefully_before_proceed') }}</p>
                                <p class="mb-0"><b>{{ __('instruction') }}:</b></p>
                                <p class="mb-0">-- {{ __('download_product_data_file_as_excel') }}</p>
                                <p class="mb-0">-- {{
                                    __('change_product_name_price_stock_related_information_and_update') }}</p>
                            </div>
                        </div>
                        <!-- Row-level validation errors table (same as BulkUpload) -->
                        <div v-if="rowErrors.length">
                            <div>
                                <div class="alert alert-danger" ref="rowErrorsAlert">
                                    <p class="mb-2">{{
                                        __('validation_failed_for_some_rows_please_review_and_fix_the_following') }}</p>
                                    <div class="table-responsive">
                                        <table class="table table-sm table-bordered">
                                            <thead>
                                                <tr>
                                                    <th class="text-dark" style="width: 80px;">{{ __('row') }}</th>
                                                    <th class="text-dark">{{ __('errors') }}</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <tr v-for="item in rowErrors" :key="'row-' + item.row">
                                                    <td class="text-dark">{{ item.row }}</td>
                                                    <td>
                                                        <ul class="mb-0 ps-3">
                                                            <li v-for="err in item.errors" :key="err"
                                                                class="text-dark">{{ err }}</li>
                                                        </ul>
                                                    </td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div>
                            <!-- form start -->
                            <form method="post" ref="my-form" @submit.prevent="saveRecord"
                                enctype="multipart/form-data">
                                <div>
                                    <div class="form-group mb-0">
                                        <label for="upload_file">{{ __('upload_file') }} {{ __('excel_file')
                                            }} <i class="text-danger">*</i></label>
                                        <p class="text-muted small mb-2">
                                            {{ __('supported_formats') }}: XLSX, XLS
                                        </p>
                                        <span v-if="fileError" class="error">{{ fileError }}</span>
                                        <file-drop-zone id="upload_file" name="upload_file" ref="file_csv" accept=".xlsx,.xls"
                                            @change="handleFileUpload" />
                                    </div>
                                </div>
                                <div class="bulk-form-actions">
                                    <div class="d-flex flex-wrap gap-2">
                                        <a @click="downloadProductDataExcel" v-b-tooltip.hover :title="__('download_excel', 'Download Excel')"
                                            class="btn btn-sm btn-outline-primary" :disabled="isLoadingDownload">
                                            <template v-if="isLoadingDownload">
                                                <b-spinner small :label="__('spinning', 'Spinning')"></b-spinner> {{ __('downloading', 'Downloading') }}...
                                            </template>
                                            <template v-else>
                                                <i class="fa fa-download"></i> {{ __('download_product_data_file') }}
                                            </template>
                                        </a>
                                    </div>
                                    <div class="d-flex flex-wrap gap-2">
                                        <button type="reset" class="btn btn-outline-secondary">
                                            <i class="fa fa-undo" aria-hidden="true"></i> {{ __('clear') }}
                                        </button>
                                        <button type="submit" class="btn btn-primary" id="submit_btn" name="btnAdd"
                                            :disabled="isLoading">
                                            <i class="fa fa-upload" v-if="!isLoading"></i> {{ __('update') }}
                                            <b-spinner v-if="isLoading" small :label="__('spinning', 'Spinning')"></b-spinner>
                                        </button>
                                    </div>
                                </div>
                            </form>
                            <!-- form end -->
                        </div>
                    </div>
                </div>
            </section>
        </div>
    </div>
</template>
<script>
import axios from "axios";
import { demoBlocksExport } from '../../utils/demoMode';

export default {
    data: function () {
        return {
            isLoading: false,
            isLoadingDownload: false,
            sampleFileurl: this.$baseUrl + '/sample-file/products.csv',
            instructionsFileurl: this.$baseUrl + '/sample-file/products.txt',
            file: null,
            fileError: null,
            rowErrors: [],
        }
    },
    computed: {
        isSellerRoute() {
            // Use this.$route to access the current route
            return this.$route.path.startsWith('/seller/');
        },
    },
    created: function () {

    },
    mounted() {

    },
    methods: {
        // Type (.xlsx / .xls) is checked by <file-drop-zone>.
        handleFileUpload(file) {
            if (!file) return;
            this.fileError = null;
            this.file = file;
            this.rowErrors = [];
        },
        downloadProductDataExcel() {
            // Demo mode: exporting product data is for the Super Admin only.
            if (demoBlocksExport()) return;
            this.isLoadingDownload = true;
            axios({
                url: this.$apiUrl + '/products/download_product_data_excel',
                method: 'get',
                responseType: 'blob',

            }).then((response) => {
                this.isLoadingDownload = false;
                // Create a blob URL from the response
                const url = window.URL.createObjectURL(new Blob([response.data], {
                    type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
                }));
                const link = document.createElement('a');
                link.href = url;
                link.setAttribute('download', 'products_data.xlsx'); // Set the download file name as .xlsx
                document.body.appendChild(link);
                link.click();
                // Clean up: remove the link and revoke the blob URL
                link.parentNode.removeChild(link);
                window.URL.revokeObjectURL(url);
            }).catch(error => {
                this.isLoadingDownload = false;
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
            let vm = this;
            this.isLoading = true;
            let formData = new FormData();
            formData.append('file', this.file);
            let url = this.$apiUrl + '/products/bulk_update';
            axios.post(url, formData, {
                headers: {
                    'Content-Type': 'multipart/form-data'
                }
            }).then(res => {
                let data = res.data;
                if (data.status === 1) {
                    this.showMessage("success", data.message);
                    this.$refs.file_csv.clear();
                    this.file = null;
                    this.rowErrors = [];
                    vm.isLoading = false;
                } else {
                    if (Array.isArray(data.data) && data.data.length) {
                        // Row-level validation errors — show in the table
                        vm.showError(data.message || __('validation_failed_for_some_rows', 'Validation failed for some rows.'));
                        vm.rowErrors = data.data;
                    } else {
                        // Unexpected server / DB error — show as a single friendly row
                        vm.rowErrors = [{
                            row: '—',
                            errors: [data.message || __('unexpected_error_check_data', 'An unexpected error occurred. Please check your data and try again.')]
                        }];
                    }
                    vm.$nextTick(() => {
                        if (vm.$refs.rowErrorsAlert && typeof vm.$refs.rowErrorsAlert.scrollIntoView === 'function') {
                            vm.$refs.rowErrorsAlert.scrollIntoView({ behavior: 'smooth', block: 'start' });
                        } else {
                            window.scrollTo({ top: 0, behavior: 'smooth' });
                        }
                    });
                    vm.isLoading = false;
                }
            }).catch(error => {
                vm.isLoading = false;
                if (error.request.statusText) {
                    this.showError(error.request.statusText);
                } else if (error.message) {
                    this.showError(error.message);
                } else {
                    this.showError(__('something_went_wrong', 'Something went wrong!'));
                }
            });
        }
    }
};
</script>

<style scoped>
.bulk-card > .card-header {
    padding: 14px 20px !important;
    border-bottom: 1px solid var(--ui-border);
    background: transparent;
}

.bulk-card > .card-header .card-title {
    font-size: 16px;
    font-weight: 700;
    color: var(--ui-heading);
}

.bulk-form-actions {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
    margin-top: 20px;
    padding-top: 16px;
    border-top: 1px solid var(--ui-border);
}

.bulk-form-actions .btn {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    cursor: pointer;
}

@media (max-width: 575.98px) {
    .bulk-form-actions > .d-flex {
        width: 100%;
    }

    .bulk-form-actions > .d-flex > .btn {
        flex: 1 1 auto;
        justify-content: center;
    }
}
</style>
