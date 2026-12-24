<template>
    <div class="media-page">
        <div class="page-heading">
            <page-header :title="__('media')" :home-to="isSellerRoute ? '/seller/dashboard' : '/dashboard'" spacing="mb-2" />

            <section class="section">
                <!-- Upload form: hidden for a seller user whose Seller role has no Media "Add" -->
                <div class="figma-main-section-card mb-4" v-if="$sellerCan('seller_media_upload')">
                    <div class="card-header">
                        <h4 class="card-title mb-0">{{ __('media_upload_form') }}</h4>
                    </div>
                    <div class="card-body p-3 p-md-4">
                        <form method="POST" enctype="multipart/form-data" @submit.prevent="uploadImage()">
                            <!-- Shared upload box: drag and drop, paste (Ctrl/Cmd + V) or click; up to 10 images -->
                            <file-drop-zone ref="mediaDrop" multiple :accept="mediaAccept" :max-size="maxFileSizeMb"
                                :disabled="isUploading" @change="addFiles"
                                :hint="__('media_upload_hint', 'JPG, PNG, GIF or WebP, up to :size MB each, :count images at a time').replace(':size', maxFileSizeMb).replace(':count', maxFiles)">
                                <i class="fa fa-cloud-upload-alt file-drop-zone__icon" aria-hidden="true"></i>
                                <span class="file-drop-zone__text">{{ __('drop_files_here_or_click_to_upload') }}</span>
                            </file-drop-zone>

                            <!-- Upload queue: survives refreshes, uploads 10 at a time (utils/mediaUploadQueue.js) -->
                            <div v-if="queue.total || queue.status === 'retrying'" class="media-queue" role="status" aria-live="polite">
                                <div class="media-queue__head">
                                    <div class="media-queue__title">
                                        <b-spinner v-if="queue.running && !queue.paused" small class="me-2"></b-spinner>
                                        <span v-if="queue.status === 'done'">{{ __('media_queue_finished', 'Upload finished') }}</span>
                                        <span v-else-if="queue.paused">{{ __('media_queue_paused', 'Upload paused') }}</span>
                                        <span v-else-if="queue.status === 'retrying'">{{ __('media_queue_retrying', 'Connection lost, retrying…') }}</span>
                                        <span v-else>{{ __('media_queue_uploading', 'Uploading images') }}</span>
                                    </div>
                                    <div class="media-queue__eta" v-if="queue.waiting && queue.status !== 'done'">
                                        <template v-if="queue.etaSeconds">{{ __('media_queue_eta', 'About :time left').replace(':time', formatEta(queue.etaSeconds)) }}</template>
                                        <template v-else>{{ __('media_queue_eta_measuring', 'Estimating time…') }}</template>
                                    </div>
                                </div>
                                <div class="media-queue__bar" :aria-valuenow="queuePercent" aria-valuemin="0" aria-valuemax="100" role="progressbar">
                                    <span :style="{ width: queuePercent + '%' }"></span>
                                </div>
                                <div class="media-queue__stats">
                                    <span><b>{{ queue.uploaded }}</b> / {{ queue.total }} {{ __('media_queue_uploaded', 'uploaded') }}</span>
                                    <span><b>{{ queue.waiting }}</b> {{ __('media_queue_waiting', 'in queue') }}</span>
                                    <span v-if="queue.failed" class="is-failed"><b>{{ queue.failed }}</b> {{ __('media_queue_failed', 'failed') }}</span>
                                    <span v-if="queue.waiting && queue.batches">{{ __('media_queue_batch', 'Batch :n of :total').replace(':n', Math.min(queue.batch || 1, queue.batches)).replace(':total', queue.batches) }}</span>
                                    <span class="media-queue__note">{{ __('media_queue_note', 'Keeps going if you refresh or open another page') }}</span>
                                </div>
                                <ul v-if="queue.failedItems.length" class="media-queue__failed">
                                    <li v-for="f in queue.failedItems.slice(0, 5)" :key="f.id"><b>{{ f.name }}</b>: {{ f.error }}</li>
                                    <li v-if="queue.failedItems.length > 5">+{{ queue.failedItems.length - 5 }} {{ __('more', 'more') }}</li>
                                </ul>
                                <div class="media-queue__actions">
                                    <button v-if="queue.waiting && !queue.paused" type="button" class="btn btn-sm btn-outline-secondary" @click="queuePause">{{ __('pause', 'Pause') }}</button>
                                    <button v-if="queue.waiting && queue.paused" type="button" class="btn btn-sm btn-primary" @click="queueResume">{{ __('resume', 'Resume') }}</button>
                                    <button v-if="queue.failed" type="button" class="btn btn-sm btn-outline-secondary" @click="queueRetry">{{ __('retry_failed', 'Retry failed') }}</button>
                                    <button v-if="queue.waiting" type="button" class="btn btn-sm btn-outline-danger" @click="queueCancel">{{ __('media_queue_cancel', 'Cancel remaining') }}</button>
                                    <button v-if="!queue.waiting" type="button" class="btn btn-sm btn-outline-secondary" @click="queueDismiss">{{ __('close', 'Close') }}</button>
                                </div>
                            </div>

                            <!-- Chosen images, before upload: thumbnails with remove buttons -->
                            <div v-if="pendingFiles.length" class="media-pending">
                                <div v-for="(f, i) in pendingFiles" :key="f.name + f.size + i" class="media-pending__item">
                                    <img :src="previewUrls[i]" :alt="f.name" class="media-pending__thumb" loading="lazy">
                                    <span class="media-pending__name" :title="f.name">{{ f.name }}</span>
                                    <span class="media-pending__size">{{ f.size >= 1048576 ? (f.size / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(f.size / 1024)) + ' KB' }}</span>
                                    <button type="button" class="media-pending__remove" :disabled="isUploading"
                                        :aria-label="__('remove')" @click="removePending(i)">&times;</button>
                                </div>
                            </div>

                            <div class="d-flex align-items-center justify-content-end gap-2 mt-3">
                                <button v-if="pendingFiles.length && !isUploading" type="button" class="btn btn-outline-secondary"
                                    @click="clearPending">{{ __('clear', 'Clear') }}</button>
                                <button type="submit" :disabled="submitBtn === true || isUploading || !pendingFiles.length"
                                    class="btn btn-primary d-inline-flex align-items-center gap-2">
                                    <b-spinner v-if="isUploading" small :label="__('spinning', 'Spinning')"></b-spinner>
                                    <i v-else class="fa fa-upload"></i>
                                    {{ __('upload') }}<span v-if="pendingFiles.length">&nbsp;({{ pendingFiles.length }})</span>
                                </button>
                            </div>
                        </form>
                    </div>
                </div>

                <div class="figma-main-section-card">
                    <div class="card-header">
                        <h4 class="card-title mb-0">{{ __('media_list') }}</h4>
                    </div>
                    <div class="card-body p-0">
                        <div
                            class="d-flex justify-content-between align-items-center flex-wrap gap-3 figma-action-bar-row p-3">
                            <div class="flex-grow-1">
                                <search-box v-model="filter" @input="getMedia()" />
                            </div>
                            <div class="d-flex gap-2 align-items-center flex-wrap flex-shrink-0">
                                <button class="btn btn-figma-filter d-flex align-items-center gap-2 media-bulk-delete"
                                    @click="multipleDelete" :disabled="selectedItems.length === 0">
                                    <i class="bi bi-trash"></i>
                                    <span>{{ __('delete_selected_media') }}</span>
                                </button>
                                <label v-if="viewMode === 'grid'"
                                    class="btn btn-figma-filter d-flex align-items-center gap-2 mb-0 media-select-all">
                                    <input type="checkbox" v-model="all_select" @click="allSelectCheckBox"
                                        class="form-check-input m-0">
                                    <span>{{ __('select_all') }}</span>
                                </label>
                                <div class="view-toggle" role="group" :aria-label="__('view')">
                                    <button type="button" class="view-toggle-btn" :class="{ active: viewMode === 'grid' }" @click="setViewMode('grid')" v-b-tooltip.hover :title="__('grid_view')"><i class="bi bi-grid-3x3-gap-fill"></i></button>
                                    <button type="button" class="view-toggle-btn" :class="{ active: viewMode === 'list' }" @click="setViewMode('list')" v-b-tooltip.hover :title="__('list_view')"><i class="bi bi-list-ul"></i></button>
                                </div>
                                <button class="btn btn-figma-filter d-flex align-items-center gap-2" @click="getMedia()"
                                    v-b-tooltip.hover :title="__('refresh')">
                                    <i class="fa fa-refresh"></i>
                                    <span>{{ __('refresh') }}</span>
                                </button>
                            </div>
                        </div>

                        <div v-if="viewMode === 'grid'">
                            <skeleton-grid v-if="isLoading"></skeleton-grid>
                            <div v-else-if="gridMedia.length === 0" class="item-grid-state">
                                <i class="fa" :class="filter ? 'fa-search' : 'fa-inbox'"></i>
                                {{ filter ? __('no_records_matching_your_request') : __('no_records_to_show') }}
                            </div>
                            <div v-skeleton-source="{ key: 'grid', repeat: '.item-card, .item-card-draggable' }" v-else class="item-grid">
                                <div v-for="item in gridMedia" :key="item.id" class="item-card"
                                    :class="{ 'is-selected': selectedItems.includes(item.id) }">
                                    <label class="item-card-select mb-0">
                                        <input type="checkbox" v-model="selectedItems" @change="selectCheckBox"
                                            :value="item.id" :aria-label="item.name">
                                    </label>
                                    <div class="item-card-media item-card-media--cover">
                                        <img v-if="item.name && isImageFile(item) && !failedImages[item.id]"
                                            :src="$storageUrl + item.sub_directory + item.name" alt="" loading="lazy"
                                            @error="failedImages[item.id] = true" />
                                        <i v-else class="bi item-card-noimg" :class="fileIcon(item)"></i>
                                        <div class="item-card-badges" v-if="item.extension">
                                            <span class="badge bg-info text-uppercase">{{ item.extension }}</span>
                                        </div>
                                    </div>
                                    <div class="item-card-body">
                                        <div class="item-card-title media-card-name" :title="item.name">{{ item.name }}</div>
                                        <div class="item-card-meta">
                                            #{{ item.id }}<template v-if="item.type"> &middot; {{ item.type }}</template>
                                        </div>
                                        <div class="item-card-meta" v-if="item.size" :title="__('size')">
                                            <i class="bi bi-hdd"></i> {{ item.size }}
                                        </div>
                                        <div class="item-card-meta" v-if="item.sub_directory" :title="item.sub_directory">
                                            <i class="bi bi-folder2"></i> {{ item.sub_directory }}
                                        </div>
                                    </div>
                                    <div class="item-card-footer">
                                        <div class="item-card-actions">
                                            <row-actions :can-delete="$sellerCan('seller_media_delete')" @delete="deleteMedia(media.indexOf(item), item.id)">
                                                <button type="button" class="figma-action-btn"
                                                    :style="copies.includes(item.id) ? 'width: auto !important; min-width: 65px !important; padding: 0 8px !important;' : ''"
                                                    v-clipboard="() => item.sub_directory + item.name"
                                                    @click="copyPath(item.id)" v-b-tooltip.hover :title="__('copy')">
                                                    <span v-if="!copies.includes(item.id)">
                                                        <i class="bi bi-files"></i>
                                                    </span>
                                                    <span v-if="copies.includes(item.id)"
                                                        style="font-size: 12px; font-weight: 600;">{{ __('copied', 'Copied!') }}</span>
                                                </button>
                                            </row-actions>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                            <data-table v-else table-class="media-table" :items="media" :fields="fields"
                                :filter="filter" :filter-included-fields="filterOn" v-model:sort-by="sortBy"
                                v-model:sort-desc="sortDesc" :sort-direction="sortDirection"
                                :busy="isLoading" hide-footer>


                                <template #head(select)="row">
                                    <input type="checkbox" v-model="all_select" @click="allSelectCheckBox"
                                        class="form-check-input">
                                </template>
                                <template #cell(select)="row">
                                    <input type="checkbox" v-model="selectedItems" @change="selectCheckBox"
                                        :value="row.item.id" class="form-check-input">
                                </template>

                                <template #cell(image)="row">
                                    <img :src="$storageUrl + row.item.sub_directory + row.item.name"
                                        class="media-thumb" alt="" v-if="row.item.name && isImageFile(row.item) && !failedImages[row.item.id]"
                                        @error="failedImages[row.item.id] = true" />
                                    <i v-else class="bi media-thumb-fallback" :class="fileIcon(row.item)"></i>
                                </template>
                                <template #cell(actions)="row">
                                    <div class="d-flex gap-1 media-row-actions">
                                        <row-actions :can-delete="$sellerCan('seller_media_delete')" @delete="deleteMedia(media.indexOf(row.item), row.item.id)">
                                            <button type="button" class="figma-action-btn"
                                                :style="copies.includes(row.item.id) ? 'width: auto !important; min-width: 65px !important; padding: 0 8px !important;' : ''"
                                                v-clipboard="() => row.item.sub_directory + row.item.name"
                                                @click="copyPath(row.item.id)" v-b-tooltip.hover :title="__('copy')">
                                                <span v-if="!copies.includes(row.item.id)">
                                                    <i class="bi bi-files"></i>
                                                </span>
                                                <span v-if="copies.includes(row.item.id)"
                                                    style="font-size: 12px; font-weight: 600;">{{ __('copied', 'Copied!') }}</span>
                                            </button>
                                        </row-actions>
                                    </div>
                                </template>

                            </data-table>
                        <table-pager v-model:current-page="currentPage" v-model:per-page="perPage"
                            :total-rows="totalRows" :page-options="pageOptions" />

                    </div>
                </div>
            </section>
        </div>
    </div>
</template>
<script>
import axios from "axios";
import { queueState, enqueue as enqueueMedia, pause as pauseMediaQueue, resume as resumeMediaQueue, retryFailed as retryMediaQueue,
    cancelQueue as cancelMediaQueue, dismiss as dismissMediaQueue, restore as restoreMediaQueue, onBatchUploaded } from '../../utils/mediaUploadQueue';
import Auth from '../../Auth.js';
import ViewModeMixin from '../../mixins/ViewModeMixin';

export default {
    mixins: [ViewModeMixin],
    components: {
    },
    data: function () {
        return {
            login_user: Auth.user,
            seller_id: 0,

            // JPG / PNG / GIF / WebP, up to 2 MB each, up to 100 per selection; sent 10 per request by the queue.
            mediaAccept: 'image/jpeg,image/png,image/gif,image/webp',
            maxFileSizeMb: 2,
            maxFiles: 100,
            queue: queueState,
            pendingFiles: [],
            previewUrls: [],
            submitBtn: false,
            isUploading: false, // upload button only; isLoading is the media list
            fields: [
                { key: 'select', label: '', class: 'text-center' },
                { key: 'id', label: __('id'), sortable: true, sortDirection: 'desc', class: 'text-center' },
                { key: 'image', label: __('image'), sortable: true, class: 'text-center' },
                { key: 'name', label: __('name'), sortable: true, class: 'text-center' },
                { key: 'extension', label: __('extension'), sortable: true, class: 'text-center' },
                { key: 'type', label: __('type'), sortable: true, class: 'text-center' },
                { key: 'sub_directory', label: __('sub_directory'), sortable: true, class: 'text-center' },
                { key: 'size', label: __('size'), sortable: true, class: 'text-center' },
                { key: 'actions', label: __('actions') }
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

            isLoading: false,
            sectionStyle: 'style_1',
            max_visible_units: 12,
            max_col_in_single_row: 3,
            media: [],
            copyIcon: true,
            copies: [],
            selectedItems: [],
            all_select: false,
            failedImages: {},
            // The API returns one page at a time (grid view shows the array as is)
            serverPagination: true,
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
        // Grid view cards: same records, search and order as the b-table
        gridMedia() {
            return this.pagedItems(this.gridFilterSort(this.media));
        },
        queuePercent() {
            const q = this.queue;
            const total = q.bytesDone + q.bytesLeft;
            if (q.status === 'done' && !q.waiting) return 100;
            return total ? Math.min(100, Math.round((q.bytesDone / total) * 100)) : 0;
        },
        isSellerRoute() {
            // Use this.$route to access the current route
            return this.$route.path.startsWith('/seller/');
        },
    },
    created: function () {
        if (this.$roleSeller == this.login_user.role.name) {
            this.seller_id = this.login_user.seller.id;
        } else {
            this.seller_id = 0;
        }
        this.getMedia();
    },
    watch: {
        currentPage() {
            this.getMedia();
        },
        perPage() {
            if (this.currentPage !== 1) {
                this.currentPage = 1;
            } else {
                this.getMedia();
            }
        },
    },
    mounted() {
        // Reload the list after each uploaded batch; continue a queue left from before a refresh.
        this.offBatch = onBatchUploaded(() => this.getMedia());
        restoreMediaQueue().catch(() => { /* no IndexedDB */ });
    },
    beforeUnmount() {
        this.previewUrls.forEach(u => URL.revokeObjectURL(u));
        if (this.offBatch) this.offBatch();
    },
    methods: {
        // Grid view: same client-side search (b-table :filter over all fields) and sort as the list view.
        fileExtension(item) {
            const ext = item.extension || (item.name && item.name.indexOf('.') !== -1 ? item.name.split('.').pop() : '');
            return String(ext || '').toLowerCase().replace(/^\./, '');
        },
        isImageFile(item) {
            const type = String(item.type || '').toLowerCase();
            if (type.indexOf('image') !== -1) return true;
            return ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg', 'bmp', 'avif', 'ico'].includes(this.fileExtension(item));
        },
        fileIcon(item) {
            const ext = this.fileExtension(item);
            if (ext === 'pdf') return 'bi-file-earmark-richtext'; // no file-earmark-pdf in the bundled Bootstrap Icons
            if (['mp4', 'webm', 'mov', 'avi', 'mkv'].includes(ext)) return 'bi-file-earmark-play';
            if (['mp3', 'wav', 'ogg', 'm4a'].includes(ext)) return 'bi-file-earmark-music';
            if (['zip', 'rar', '7z', 'gz', 'tar'].includes(ext)) return 'bi-file-earmark-zip';
            if (['doc', 'docx', 'txt', 'rtf'].includes(ext)) return 'bi-file-earmark-text';
            if (['xls', 'xlsx', 'csv'].includes(ext)) return 'bi-file-earmark-spreadsheet';
            return 'bi-file-earmark';
        },
        getMedia() {
            this.isLoading = true;
            axios.get(this.$apiUrl + '/media', {
                params: {
                    page: this.currentPage,
                    per_page: this.perPage,
                    filter: this.filter,
                }
            })
                .then((response) => {
                    this.media = response.data.data;
                    this.totalRows = response.data.total;
                    this.isLoading = false;
                    // Page changed: re-derive "Select All" from the new page's rows
                    this.selectCheckBox();
                });
        },
        // Files from the upload box (drop, paste or pick) are added to the list; at most maxFiles, no duplicates.
        addFiles(value) {
            const incoming = (Array.isArray(value) ? value : [value]).filter(Boolean);
            const key = f => f.name + '|' + f.size + '|' + f.lastModified;
            const known = new Set(this.pendingFiles.map(key));
            const next = this.pendingFiles.concat(incoming.filter(f => !known.has(key(f))));
            if (next.length > this.maxFiles) {
                this.showError(__('media_upload_max_files', 'You can upload :count images at a time.').replace(':count', this.maxFiles));
            }
            this.setPending(next.slice(0, this.maxFiles));
            // The box only takes files in; the thumbnails below are the list (no second preview in the box).
            this.$nextTick(() => this.$refs.mediaDrop && this.$refs.mediaDrop.clear && this.$refs.mediaDrop.clear());
        },
        setPending(files) {
            this.previewUrls.forEach(u => URL.revokeObjectURL(u));
            this.pendingFiles = files;
            this.previewUrls = files.map(f => URL.createObjectURL(f));
        },
        removePending(i) {
            this.setPending(this.pendingFiles.filter((_, k) => k !== i));
        },
        clearPending() {
            this.setPending([]);
            if (this.$refs.mediaDrop && this.$refs.mediaDrop.clear) this.$refs.mediaDrop.clear();
        },
        // Hand the chosen images to the upload queue (stored in the browser, uploaded 10 at a time).
        async uploadImage() {
            if (!this.pendingFiles.length) {
                this.showError(__('media_upload_select', 'Select at least one image.'));
                return;
            }
            if (!queueState.supported) {
                this.showError(__('media_queue_unsupported', 'This browser cannot keep an upload queue. Use a current browser outside private mode.'));
                return;
            }
            this.isUploading = true;
            try {
                await enqueueMedia(this.pendingFiles);
                this.clearPending();
            } catch (e) {
                this.showError(__('media_queue_store_failed', 'Could not prepare the upload. Free some disk space and try again.'));
            } finally {
                this.isUploading = false;
            }
        },
        queuePause() { pauseMediaQueue(); },
        queueResume() { resumeMediaQueue(); },
        queueRetry() { retryMediaQueue(); },
        queueCancel() {
            this.$swal.fire({
                title: __('are_you_sure'),
                text: __('media_queue_cancel_text', 'Images still waiting are removed from the queue. Images already uploaded stay.'),
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: __('yes_sure'),
                cancelButtonText: __('cancel'),
            }).then(r => { if (r.isConfirmed) cancelMediaQueue(); });
        },
        queueDismiss() { dismissMediaQueue(); },
        formatEta(sec) {
            if (sec < 60) return __('media_queue_seconds', ':n sec').replace(':n', Math.max(5, Math.round(sec / 5) * 5));
            const m = Math.round(sec / 60);
            if (m < 60) return __('media_queue_minutes', ':n min').replace(':n', m);
            return __('media_queue_hours', ':h h :m min').replace(':h', Math.floor(m / 60)).replace(':m', m % 60);
        },
        deleteMedia(index, id) {
            this.$swal.fire({
                title: __('are_you_sure'),
                text: __('media_delete_warning', "The file is deleted permanently from this server and external storage. Anywhere its path was used (product descriptions, imports, pages) will no longer show it."),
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
                    axios.post(this.$apiUrl + '/media/delete', postData)
                        .then((response) => {
                            this.isLoading = false
                            // Reload: keeps the total / pagination right and drops the id from the selection.
                            this.selectedItems = this.selectedItems.filter(item => item !== id);
                            this.getMedia();
                            this.showMessage('success', response.data.message);
                        }).catch(() => {
                            this.isLoading = false;
                            this.showError(__('something_went_wrong'));
                        });
                }
            });
        },
        copyPath(id) {
            this.copies.push(id);
            setTimeout(() => {
                this.copies = this.copies.filter(item => item !== id);
            }, 2000);
        },

        allSelectCheckBox() {
            if (this.all_select == false) {
                this.all_select = true
                this.media.forEach(media => {
                    if (!this.selectedItems.includes(media.id)) {
                        this.selectedItems.push(media.id)
                    }
                });
            } else {
                this.all_select = false
                // Unselect only the current page's items
                const currentPageIds = this.media.map(media => media.id);
                this.selectedItems = this.selectedItems.filter(id => !currentPageIds.includes(id));
            }
        },
        selectCheckBox() {
            const selected = new Set(this.selectedItems);
            this.all_select = this.media.length > 0 && this.media.every(media => selected.has(media.id));
        },
        multipleDelete() {
            let uniqueSelectedItems = [...new Set(this.selectedItems)];
            if (uniqueSelectedItems.length !== 0) {
                this.$swal.fire({
                    title: __('are_you_sure'),
                    text: __('media_delete_selected_warning', "The selected files are deleted permanently from this server and external storage. Anywhere their paths were used (product descriptions, imports, pages) will no longer show them."),
                    confirmButtonText: __('yes_sure'),
                    cancelButtonText: __('cancel'),
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: 'var(--theme-error-500)',
                                    }).then(result => {
                    if (result.value) {
                        let ids = uniqueSelectedItems.toString();
                        this.isLoading = true
                        let postData = {
                            ids: ids
                        }
                        axios.post(this.$apiUrl + '/media/multiple_delete', postData)
                            .then((response) => {
                                this.isLoading = false
                                let data = response.data;
                                this.getMedia();
                                this.selectedItems = [];
                                this.all_select = false;
                                this.showMessage("success", data.message);

                            });
                    }
                });
            } else {
                this.showWarning(__('select_at_least_one_record', 'Select at least one record!'));
            }
        }
    }
};
</script>

<style scoped>

.media-page .figma-main-section-card > .card-header {
    padding: 14px 20px !important;
    border-bottom: 1px solid var(--ui-border);
    background: transparent;
}

.media-page .figma-main-section-card > .card-header .card-title {
    font-size: 16px;
    font-weight: 700;
    color: var(--ui-heading);
}

/* Upload queue progress */
.media-queue {
    margin-top: 14px;
    padding: 14px 16px;
    border: 1px solid var(--ui-border);
    border-left: 4px solid var(--theme-primary-500);
    border-radius: var(--ui-radius);
    background: var(--ui-surface);
    display: flex;
    flex-direction: column;
    gap: 10px;
}
.media-queue__head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 6px 16px; }
.media-queue__title { display: flex; align-items: center; font-weight: 700; color: var(--ui-text); }
.media-queue__eta { font-size: 13px; color: var(--ui-text-muted); font-variant-numeric: tabular-nums; }
.media-queue__bar { height: 8px; border-radius: 999px; background: var(--ui-surface-muted); overflow: hidden; }
.media-queue__bar span { display: block; height: 100%; border-radius: inherit; background: var(--theme-primary-500); transition: width .3s ease; }
.media-queue__stats { display: flex; flex-wrap: wrap; gap: 4px 18px; font-size: 13px; color: var(--ui-text-muted); font-variant-numeric: tabular-nums; }
.media-queue__stats b { color: var(--ui-text); }
.media-queue__stats .is-failed, .media-queue__stats .is-failed b { color: var(--theme-error-600); }
.media-queue__note { margin-left: auto; font-size: 12px; }
.media-queue__failed { margin: 0; padding-left: 18px; font-size: 12.5px; color: var(--ui-text-muted); }
.media-queue__actions { display: flex; flex-wrap: wrap; gap: 8px; }
body.theme-dark .media-queue { background: var(--theme-neutral-800); border-color: var(--theme-neutral-600); border-left-color: var(--theme-primary-500); }
body.theme-dark .media-queue__bar { background: var(--theme-neutral-700); }
body.theme-dark .media-queue__stats .is-failed, body.theme-dark .media-queue__stats .is-failed b { color: var(--theme-error-400); }

/* Chosen images before upload */
.media-pending {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
    gap: 10px;
    margin-top: 12px;
}

.media-pending__item {
    position: relative;
    display: flex;
    flex-direction: column;
    gap: 2px;
    padding: 8px;
    border: 1px solid var(--ui-border);
    border-radius: var(--ui-radius);
    background: var(--ui-surface);
    min-width: 0;
}

.media-pending__thumb {
    width: 100%;
    aspect-ratio: 4 / 3;
    object-fit: cover;
    border-radius: var(--ui-radius-sm);
    background: var(--ui-surface-muted);
    margin-bottom: 4px;
}

.media-pending__name {
    font-size: 12.5px;
    font-weight: 600;
    color: var(--ui-text);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.media-pending__size {
    font-size: 11.5px;
    color: var(--ui-text-muted);
}

.media-pending__remove {
    position: absolute;
    top: 12px;
    right: 12px;
    width: 26px;
    height: 26px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: 50%;
    border: 1px solid var(--ui-border);
    background: var(--ui-surface);
    color: var(--ui-text);
    font-size: 16px;
    line-height: 1;
    cursor: pointer;
}

.media-pending__remove:hover:not(:disabled) {
    border-color: var(--theme-error-500);
    color: var(--theme-error-600);
}

body.theme-dark .media-pending__item,
body.theme-dark .media-pending__remove {
    background: var(--theme-neutral-800);
    border-color: var(--theme-neutral-600);
}

/* Table: 40px thumbs, long file names wrap, compact actions never overflow */
.media-page :deep(.media-thumb) {
    width: 40px;
    height: 40px;
    object-fit: cover;
    border-radius: var(--ui-radius);
    border: 1px solid var(--ui-border);
    background: var(--ui-surface-muted);
}

.media-page :deep(.media-table thead th:first-child),
.media-page :deep(.media-table tbody td:first-child) {
    width: 44px;
}

.media-page :deep(.media-table td) {
    overflow-wrap: anywhere;
}

/* !important: legacy global .figma-action-btn forces 40px with !important */
.media-page :deep(.media-row-actions .figma-action-btn) {
    width: 32px !important;
    height: 32px !important;
    min-width: 32px;
    padding: 0 !important;
    font-size: 14px;
}

.media-page :deep(.media-row-actions) {
    flex-wrap: nowrap;
}

.media-page .item-card-actions {
    margin-left: auto;
}

.media-page .media-card-name {
    font-size: 13px;
    word-break: break-all;
}

.media-page .media-select-all {
    cursor: pointer;
}

.media-page .media-select-all .form-check-input {
    position: static;
    width: 16px;
    height: 16px;
}

.media-page .media-bulk-delete:not(:disabled),
.media-page .media-bulk-delete:not(:disabled) i {
    color: var(--theme-error-600) !important;
}

/* Phones: "Delete Selected Media" is too long for a half-width cell (it wrapped to 3 lines and
   spilled out of the button), so it takes its own full row; the label stays on one line. */
@media (max-width: 575.98px) {
    .media-page .media-bulk-delete,
    .media-page .media-select-all {
        grid-column: 1 / -1;
        justify-content: center;
    }

    .media-page .media-bulk-delete span {
        white-space: nowrap;
    }
}

.media-page .media-select-all {
    cursor: pointer;
    user-select: none;
}

.media-page .media-select-all .form-check-input {
    position: static !important;
    opacity: 1 !important;
    clip: auto !important;
    pointer-events: auto !important;
    width: 16px !important;
    height: 16px !important;
    margin: 0 !important;
    cursor: pointer !important;
    flex-shrink: 0 !important;
}

.media-page :deep(.media-thumb-fallback) {
    font-size: 20px;
    color: var(--ui-text-subtle);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 40px;
    height: 40px;
    border-radius: var(--ui-radius);
    background: var(--ui-surface-muted);
}

@media (min-width: 768px) {
    .media-page :deep(.media-table td:nth-child(4)) {
        min-width: 180px;
        max-width: 280px;
    }

    .media-page :deep(.media-table td:nth-child(8)),
    .media-page :deep(.media-table td:last-child) {
        white-space: nowrap;
        overflow-wrap: normal;
    }
}

@media (max-width: 767.98px) {
    .media-page :deep(.media-table tbody td:first-child) {
        width: auto;
    }
}
</style>
