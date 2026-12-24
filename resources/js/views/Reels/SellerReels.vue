<template>
    <div>
        <page-header :title="tr('reels', 'Scroll & Shop')" home-to="/seller/dashboard" />

        <section class="section">
            <div class="card figma-main-section-card">
                <div class="card-body p-0">
                    <div v-if="settings && !settings.enabled" class="data-table__state sr-state">
                        <i class="bi bi-film fa-2x d-block mb-2" aria-hidden="true"></i>
                        <span>{{ tr('reels_not_enabled_seller', 'Scroll & Shop is not turned on for your store yet. The marketplace admin can turn it on in Settings.') }}</span>
                    </div>

                    <template v-else>
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 figma-action-bar-row">
                        <div class="d-flex align-items-center gap-2 flex-grow-1 flex-wrap">
                            <div class="sr-type"><segmented-control v-model="status" :options="statusTabs" :label="tr('status', 'Status')" @update:model-value="offset = 0; load()" /></div>
                            <search-box v-model="search" container-class="sr-search" :placeholder="tr('search_reels', 'Search videos')" @input="offset = 0; load()" />
                        </div>
                        <div class="d-flex gap-2 align-items-center flex-wrap">
                            <button type="button" class="btn btn-figma-filter d-flex align-items-center gap-2" @click="load()">
                                <i class="fa fa-refresh" aria-hidden="true"></i><span>{{ __('refresh') }}</span>
                            </button>
                            <button v-if="settings && canAdd" type="button" class="btn btn-figma-filter d-flex align-items-center gap-2" @click="openEditor(null)">
                                <i class="fa fa-plus" aria-hidden="true"></i><span>{{ tr('add_reel', 'Add video') }}</span>
                            </button>
                        </div>
                    </div>

            <div v-if="loading" class="data-table__state sr-state"><b-spinner small /></div>
            <div v-else-if="!reels.length" class="data-table__state sr-state">
                <i :class="search || status ? 'fa fa-search' : 'bi bi-camera-video'" class="fa-2x d-block mb-2" aria-hidden="true"></i>
                <span>{{ search || status ? __('no_records_matching_your_request') : tr('no_reels_seller', 'No Scroll & Shop videos yet. Add a short video and attach the products it shows; customers can buy them right from the video.') }}</span>
            </div>
            <div v-else class="sr-grid">
                <article v-for="r in reels" :key="r.id" class="sr-card">
                    <button type="button" class="sr-media" :style="{ aspectRatio: cssRatio(r.aspect_ratio) }" :aria-label="tr('play', 'Play') + ': ' + r.title" @click="player = { show: true, src: r.video, title: r.title }">
                        <img v-if="r.thumbnail" :src="r.thumbnail" alt="">
                        <i class="bi bi-play-btn sr-play" aria-hidden="true"></i>
                        <span class="sr-time">{{ timeText(r.duration) }}</span>
                    </button>
                    <div class="sr-body">
                        <div class="sr-title-row">
                            <h6 class="sr-title">{{ r.title }}</h6>
                            <span class="sr-st" :class="'is-' + r.status">{{ statusText(r.status) }}</span>
                        </div>
                        <p v-if="r.status === 'disabled'" class="sr-disabled">{{ tr('reel_disabled_by_admin_note', 'Disabled by the admin') }}<template v-if="r.disabled_reason && r.disabled_reason !== 'auto_hidden_reports'">: {{ r.disabled_reason }}</template><template v-else-if="r.disabled_reason === 'auto_hidden_reports'"> ({{ tr('under_review', 'under review') }})</template></p>
                        <div class="sr-stats">
                            <span :title="tr('views', 'Views')"><i class="bi bi-eye" aria-hidden="true"></i> {{ num(r.views_count) }}<span class="visually-hidden"> {{ tr('views', 'Views') }}</span></span>
                            <span :title="tr('likes', 'Likes')"><i class="bi bi-heart" aria-hidden="true"></i> {{ num(r.likes_count) }}<span class="visually-hidden"> {{ tr('likes', 'Likes') }}</span></span>
                            <span :title="tr('products', 'Products')"><i class="bi bi-bag" aria-hidden="true"></i> {{ r.products.length }}<span class="visually-hidden"> {{ tr('products', 'Products') }}</span></span>
                        </div>
                        <div class="sr-actions">
                            <button v-if="canEdit" type="button" class="btn btn-sm btn-outline-secondary" @click="openEditor(r)"><i class="bi bi-pencil"></i> {{ tr('edit', 'Edit') }}</button>
                            <button v-if="canEdit && r.status !== 'disabled'" type="button" class="btn btn-sm btn-outline-secondary" @click="toggle(r)">
                                <i :class="r.status === 'active' ? 'bi bi-eye-slash' : 'bi bi-eye'"></i> {{ r.status === 'active' ? tr('hide', 'Hide') : tr('show', 'Show') }}
                            </button>
                            <button v-if="canDelete" type="button" class="btn btn-sm sr-del" :aria-label="tr('delete', 'Delete')" @click="remove(r)"><i class="bi bi-trash"></i></button>
                        </div>
                    </div>
                </article>
            </div>
            <div v-if="total > limit" class="sr-pager">
                <b-button size="sm" variant="outline-secondary" :disabled="offset === 0" @click="offset -= limit; load()">{{ tr('previous', 'Previous') }}</b-button>
                <span>{{ offset + 1 }}–{{ Math.min(offset + limit, total) }} / {{ total }}</span>
                <b-button size="sm" variant="outline-secondary" :disabled="offset + limit >= total" @click="offset += limit; load()">{{ tr('next', 'Next') }}</b-button>
            </div>
                    </template>
                </div>
            </div>
        </section>

        <b-modal v-model="player.show" :title="player.title" no-footer size="sm" @hidden="player.src = ''">
            <video v-if="player.src" :src="player.src" controls autoplay playsinline class="sr-player"></video>
        </b-modal>

        <!-- Add / edit -->
        <b-modal v-model="ed.show" :title="ed.id ? tr('edit_reel', 'Edit video') : tr('add_reel', 'Add video')" size="lg" no-footer no-close-on-backdrop @hidden="resetEditor">
            <form novalidate @submit.prevent="saveReel">
                <div class="sr-form">
                    <div class="sr-form-media">
                        <div class="sr-preview" :class="{ 'is-empty': !ed.preview }" :style="{ aspectRatio: cssRatio(settings && settings.aspect_ratio) }">
                            <video v-if="ed.preview" :src="ed.preview" :poster="ed.poster || undefined" controls muted playsinline></video>
                            <!-- Shared upload box: drop, paste or browse -->
                            <file-drop-zone v-else id="sr_video" class="sr-dz" :accept="videoAccept" :max-size="maxMb" :show-error="false"
                                @change="pickVideo" @error="ed.videoError = $event">
                                <i class="fa fa-cloud-upload-alt fa-2x file-drop-zone__icon" aria-hidden="true"></i>
                                <span class="file-drop-zone__text">{{ tr('drop_video_here', 'Drop, paste or click to choose a video') }}</span>
                                <small class="sr-muted">{{ limitsText }}</small>
                            </file-drop-zone>
                        </div>
                        <file-drop-zone v-if="ed.preview" id="sr_video_replace" class="mt-2" compact :accept="videoAccept" :max-size="maxMb" :show-error="false"
                            :text="tr('replace_video_drop', 'Replace video: drop, paste or browse')" @change="pickVideo" @error="ed.videoError = $event" />
                        <p v-if="ed.videoError" class="sr-error" role="alert">{{ ed.videoError }}</p>
                        <label class="form-label mt-3" for="sr_thumb">{{ tr('cover_image', 'Cover image') }} <small class="sr-muted">({{ tr('optional', 'optional') }})</small></label>
                        <file-drop-zone id="sr_thumb" ref="thumbBox" compact accept="image/jpeg,image/png,image/webp" :max-size="5" :show-error="false"
                            :text="tr('drop_cover_image', 'Drop, paste or browse an image')" @change="pickThumb" @error="ed.videoError = $event" />
                        <div v-if="ed.thumb || hasSavedCover" class="sr-cover">
                            <img v-if="!ed.thumb" :src="ed.savedThumb" :alt="tr('cover_image', 'Cover image')">
                            <button type="button" class="btn btn-sm btn-outline-danger" :disabled="ed.busy" @click="removeCover">
                                <i class="bi bi-trash"></i> {{ tr('remove_cover_image', 'Remove cover image') }}
                            </button>
                        </div>
                        <small class="sr-muted">{{ tr('cover_image_help', 'Without one, a frame from the video is used.') }}</small>
                    </div>
                    <div class="sr-form-fields">
                        <div class="mb-3">
                            <label class="form-label" for="sr_title">{{ tr('title', 'Title') }} *</label>
                            <input id="sr_title" class="form-control" maxlength="150" required v-model.trim="ed.title">
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="sr_desc">{{ tr('description', 'Description') }}</label>
                            <textarea id="sr_desc" class="form-control" rows="3" maxlength="1000" v-model.trim="ed.description"></textarea>
                        </div>
                        <div>
                            <label class="form-label" for="sr_prod">{{ tr('products_in_reel', 'Products in this video') }} * <small class="sr-muted">{{ ed.products.length }} / {{ settings && settings.max_products }}</small></label>
                            <div class="sr-picker">
                                <input id="sr_prod" type="search" class="form-control" v-model.trim="ed.q" :placeholder="tr('search_your_products', 'Search your products')" autocomplete="off"
                                    :disabled="ed.products.length >= (settings && settings.max_products)" @input="searchProducts">
                                <ul v-if="ed.results.length" class="sr-results" role="listbox" :aria-label="tr('products', 'Products')">
                                    <li v-for="p in ed.results" :key="p.id" role="option" :aria-selected="false">
                                        <button type="button" :disabled="ed.products.some(x => x.id === p.id)" @click="addProduct(p)">
                                            <img v-if="p.image" :src="p.image" alt=""><span>{{ p.name }}</span><small v-if="!p.status" class="sr-muted">{{ tr('inactive', 'Inactive') }}</small>
                                        </button>
                                    </li>
                                </ul>
                            </div>
                            <ol v-if="ed.products.length" class="sr-chosen">
                                <li v-for="(p, i) in ed.products" :key="p.id">
                                    <img v-if="p.image" :src="p.image" alt=""><span>{{ p.name }}</span>
                                    <button type="button" :disabled="i === 0" :aria-label="tr('move_up', 'Move up')" @click="moveProduct(i, -1)"><i class="bi bi-arrow-up"></i></button>
                                    <button type="button" :aria-label="tr('remove', 'Remove')" @click="ed.products.splice(i, 1)"><i class="bi bi-x"></i></button>
                                </li>
                            </ol>
                            <small class="sr-muted">{{ tr('reel_products_help', 'Shown under the video in this order; the first 3 show in the feed, "View all" opens the rest.') }}</small>
                        </div>
                    </div>
                </div>
                <div v-if="ed.progress" class="progress mt-3" role="progressbar" :aria-valuenow="ed.progress" aria-valuemin="0" aria-valuemax="100" :aria-label="tr('uploading', 'Uploading…')">
                    <div class="progress-bar" :style="{ width: ed.progress + '%' }">{{ ed.progress }}%</div>
                </div>
                <div class="d-flex justify-content-end gap-2 mt-3">
                    <b-button variant="outline-secondary" :disabled="ed.busy" @click="ed.show = false">{{ __('cancel', 'Cancel') }}</b-button>
                    <b-button type="submit" variant="primary" :disabled="ed.busy"><b-spinner v-if="ed.busy" small /> {{ __('save', 'Save') }}</b-button>
                </div>
            </form>
        </b-modal>
    </div>
</template>

<script>
import axios from 'axios';
import { sellerUserCan } from '../../SellerUser';
import SegmentedControl from '../../components/SegmentedControl.vue';

const blankEditor = () => ({ show: false, id: null, title: '', description: '', file: null, thumb: null, preview: '', poster: '', meta: null,
    videoError: '', savedVideo: '', savedThumb: '', removeThumb: false, autoThumb: null, products: [], q: '', results: [], busy: false, progress: 0 });

export default {
    components: { SegmentedControl },
    name: 'SellerReels',
    data() {
        return { settings: null, reels: [], total: 0, offset: 0, limit: 24, status: '', search: '', loading: true,
            player: { show: false, src: '', title: '' }, ed: blankEditor(), searchTimer: null };
    },
    computed: {
        videoAccept() { return 'video/mp4,video/webm,video/quicktime'; },
        base() { return this.$apiUrl + '/seller/reels'; },
        canAdd() { return this.can('product_create'); },
        canEdit() { return this.can('product_update'); },
        canDelete() { return this.can('product_delete'); },
        maxMb() { return this.settings ? Math.min(this.settings.max_size_mb, this.settings.server_limit_mb || Infinity) : 0; },
        /** The reel being edited has a cover that this save would keep. */
        hasSavedCover() { return !!this.ed.savedThumb && !this.ed.removeThumb && !this.ed.file; },
        limitsText() {
            if (!this.settings) return '';
            return this.tr('reel_limits', ':ratio, up to :sec s and :mb MB').replace(':ratio', this.settings.aspect_ratio)
                .replace(':sec', this.settings.max_duration).replace(':mb', this.maxMb);
        },
        statusTabs() {
            return [{ value: '', label: this.tr('all', 'All') }, { value: 'active', label: this.tr('active', 'Active') },
                { value: 'hidden', label: this.tr('hidden', 'Hidden') }, { value: 'disabled', label: this.tr('disabled', 'Disabled') }];
        },
    },
    created() { this.load(); },
    methods: {
        tr(key, fallback) { const v = this.__(key); return v && v !== key ? v : fallback; },
        can(p) { return sellerUserCan(p); },
        num(n) { return Number(n || 0).toLocaleString(); },
        timeText(s) { s = Math.round(Number(s) || 0); return Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0'); },
        cssRatio(r) { return String(r || '9:16').replace(':', ' / '); },
        statusText(s) { return { active: this.tr('active', 'Active'), hidden: this.tr('hidden', 'Hidden'), disabled: this.tr('disabled', 'Disabled') }[s] || s; },
        load() {
            this.loading = true;
            axios.get(this.base, { params: { status: this.status || undefined, search: this.search || undefined, offset: this.offset, limit: this.limit } })
                .then(({ data }) => {
                    if (data.status !== 1) { this.showError(data.message); return; }
                    this.settings = data.data.settings; this.reels = data.data.reels; this.total = data.total;
                })
                .catch(() => this.showError(this.tr('something_went_wrong', 'Something went wrong')))
                .finally(() => { this.loading = false; });
        },
        openEditor(r) {
            this.resetEditor();
            this.ed.show = true;
            if (r) Object.assign(this.ed, { id: r.id, title: r.title, description: r.description, preview: r.video, poster: r.thumbnail, savedVideo: r.video, savedThumb: r.thumbnail, products: [...r.products] });
        },
        resetEditor() {
            if (this.ed.file && this.ed.preview) URL.revokeObjectURL(this.ed.preview);
            this.ed = blankEditor();
        },
        probe(source) {
            return new Promise(resolve => {
                // A picked File, or the address of the reel's saved video.
                const url = typeof source === 'string' ? source : URL.createObjectURL(source);
                const v = document.createElement('video');
                v.preload = 'auto'; v.muted = true; v.playsInline = true;
                v.onloadedmetadata = () => { v.currentTime = Math.min(1, (v.duration || 0) / 2); };
                v.onseeked = () => {
                    let frame = null;
                    try {
                        const c = document.createElement('canvas');
                        const scale = Math.min(1, 720 / Math.max(v.videoWidth, v.videoHeight));
                        c.width = Math.round(v.videoWidth * scale); c.height = Math.round(v.videoHeight * scale);
                        c.getContext('2d').drawImage(v, 0, 0, c.width, c.height);
                        frame = c;
                    } catch (e) { frame = null; }
                    resolve({ url, duration: v.duration, width: v.videoWidth, height: v.videoHeight, frame });
                };
                v.onerror = () => resolve({ url, duration: NaN, width: 0, height: 0, frame: null });
                v.src = url;
            });
        },
        /** From <file-drop-zone> (type and size already checked there): read length and frame size, then preview. */
        async pickVideo(file) {
            if (!(file instanceof File)) return;
            this.ed.videoError = '';
            if (file.size > this.maxMb * 1048576) { this.ed.videoError = this.tr('video_too_large', 'The video is larger than allowed.') + ' (' + this.maxMb + ' MB)'; return; }
            const m = await this.probe(file);
            const fail = msg => { URL.revokeObjectURL(m.url); this.ed.videoError = msg; };
            if (!isFinite(m.duration) || m.duration <= 0) return fail(this.tr('video_cannot_be_read', 'This video cannot be played in the browser.'));
            if (m.duration > this.settings.max_duration + 0.5) return fail(this.tr('video_too_long', 'The video is longer than allowed.') + ' (' + this.settings.max_duration + 's)');
            if (this.settings.strict_ratio && m.width && m.height) {
                const [w, h] = this.settings.aspect_ratio.split(':').map(Number);
                if (Math.abs(m.width / m.height - w / h) / (w / h) > 0.05) {
                    return fail(this.tr('reel_wrong_aspect_ratio', 'The video must be :ratio (portrait for 9:16).').replace(':ratio', this.settings.aspect_ratio) + ' ' + m.width + '×' + m.height);
                }
            }
            if (this.ed.file && this.ed.preview) URL.revokeObjectURL(this.ed.preview);
            this.ed.file = file; this.ed.preview = m.url; this.ed.meta = m; this.ed.poster = '';
            this.ed.autoThumb = null;
            if (!this.ed.thumb) this.useFrame(m.frame);
        },
        pickThumb(f) {
            f = f instanceof File ? f : null;
            this.ed.thumb = f;
            if (f) this.ed.poster = URL.createObjectURL(f);
        },
        /** Use a video frame as the cover (when no image is chosen). */
        useFrame(frame) {
            if (!frame) return;
            const ed = this.ed;
            try {
                frame.toBlob(b => { if (b && ed === this.ed && !ed.thumb) { ed.autoThumb = b; ed.poster = URL.createObjectURL(b); } }, 'image/jpeg', 0.82);
            } catch (e) { /* video on another domain: the browser does not allow reading its frames */ }
        },
        /** First takes back a newly chosen image; otherwise removes the saved cover. */
        async removeCover() {
            const ed = this.ed;
            if (ed.thumb) {
                ed.thumb = null;
                this.$refs.thumbBox.clear();
                ed.poster = '';
                if (ed.file) this.useFrame(ed.meta.frame);
                else if (ed.removeThumb) this.useFrame((await this.probe(ed.savedVideo)).frame);
                else ed.poster = ed.savedThumb;
                return;
            }
            ed.removeThumb = true;
            ed.poster = '';
            const m = await this.probe(ed.savedVideo);
            if (ed === this.ed && !ed.file) this.useFrame(m.frame);
        },
        searchProducts() {
            clearTimeout(this.searchTimer);
            if (!this.ed.q) { this.ed.results = []; return; }
            this.searchTimer = setTimeout(() => {
                axios.get(this.base + '/products', { params: { search: this.ed.q } }).then(({ data }) => { if (data.status === 1) this.ed.results = data.data; }).catch(() => {});
            }, 250);
        },
        addProduct(p) {
            if (this.ed.products.length >= this.settings.max_products || this.ed.products.some(x => x.id === p.id)) return;
            this.ed.products.push(p);
            this.ed.q = ''; this.ed.results = [];
        },
        moveProduct(i, d) { const a = this.ed.products; [a[i], a[i + d]] = [a[i + d], a[i]]; this.ed.products = [...a]; },
        saveReel() {
            const ed = this.ed;
            if (!ed.title) { this.showError(this.tr('title_required', 'Enter a title.')); return; }
            if (!ed.id && !ed.file) { this.showError(this.tr('reel_video_required', 'Choose a video.')); return; }
            if (!ed.products.length) { this.showError(this.tr('reel_needs_products', 'Attach at least one product.')); return; }
            const fd = new FormData();
            if (ed.id) fd.append('id', ed.id);
            fd.append('title', ed.title);
            fd.append('description', ed.description || '');
            ed.products.forEach(p => fd.append('product_ids[]', p.id));
            if (ed.file) {
                fd.append('video', ed.file);
                fd.append('duration', ed.meta.duration); fd.append('width', ed.meta.width); fd.append('height', ed.meta.height);
            }
            if (ed.thumb) fd.append('thumbnail', ed.thumb);
            else if ((ed.file || ed.removeThumb) && ed.autoThumb) fd.append('thumbnail', new File([ed.autoThumb], 'cover.jpg', { type: 'image/jpeg' }));
            else if (ed.removeThumb) fd.append('remove_thumbnail', 1);
            ed.busy = true; ed.progress = ed.file ? 1 : 0;
            axios.post(this.base + '/save', fd, {
                headers: { 'Content-Type': 'multipart/form-data' },
                onUploadProgress: p => { if (ed.file && p.total) ed.progress = Math.max(1, Math.round(p.loaded / p.total * 100)); },
            }).then(({ data }) => {
                if (data.status !== 1) { this.showError(data.message); return; }
                this.showMessage('success', data.message);
                ed.show = false;
                this.load();
            }).catch(err => {
                this.showError(err.response && err.response.status === 413 ? this.tr('video_too_large', 'The video is larger than allowed.') : this.tr('something_went_wrong', 'Something went wrong'));
            }).finally(() => { ed.busy = false; ed.progress = 0; });
        },
        toggle(r) {
            axios.post(this.base + '/toggle', { id: r.id }).then(({ data }) => {
                if (data.status !== 1) { this.showError(data.message); return; }
                Object.assign(r, data.data);
            }).catch(() => this.showError(this.tr('something_went_wrong', 'Something went wrong')));
        },
        remove(r) {
            this.$swal.fire({
                title: this.__('are_you_sure'), text: this.tr('delete_reel_seller_text', 'The video, its likes and views are removed for good.'), icon: 'warning', showCancelButton: true,
                confirmButtonText: this.__('yes_sure'), cancelButtonText: this.__('cancel'),
                confirmButtonColor: 'var(--theme-error-500)',             }).then(res => {
                if (!res.value) return;
                axios.post(this.base + '/delete', { id: r.id }).then(({ data }) => {
                    if (data.status !== 1) { this.showError(data.message); return; }
                    this.showMessage('success', data.message);
                    this.load();
                }).catch(() => this.showError(this.tr('something_went_wrong', 'Something went wrong')));
            });
        },
    },
};
</script>

<style scoped>
.sr-type { flex: 0 0 auto; width: 380px; max-width: 100%; }
.sr-search { min-width: 220px; max-width: 320px; }
@media (max-width: 767.98px) { .sr-type, .sr-search { width: 100%; max-width: none; } }
.sr-state { padding: 48px 16px; }
.sr-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); gap: 14px; padding: 16px 20px 20px; }
.sr-card { border: 1px solid var(--ui-border); border-radius: 10px; overflow: hidden; background: var(--ui-surface); display: flex; flex-direction: column; }
.sr-media { position: relative; display: block; width: 100%; max-height: 360px; border: 0; padding: 0; background: var(--ui-surface-muted); overflow: hidden; }
.sr-media img { width: 100%; height: 100%; object-fit: cover; display: block; }
.sr-media:focus-visible { outline: 2px solid var(--theme-primary-500); outline-offset: -2px; }
.sr-play { position: absolute; inset: 0; display: grid; place-items: center; font-size: 2.2rem; color: #fff; text-shadow: 0 1px 6px rgba(0, 0, 0, 0.5); }
.sr-time { position: absolute; inset-inline-end: 6px; bottom: 6px; padding: 1px 6px; border-radius: 4px; font-size: 11px; color: #fff; background: rgba(0, 0, 0, 0.6); }
.sr-body { padding: 10px 12px 12px; display: grid; gap: 6px; }
.sr-title-row { display: flex; align-items: flex-start; justify-content: space-between; gap: 8px; }
.sr-title { margin: 0; color: var(--ui-heading); font-size: 0.9rem; font-weight: 600; line-height: 1.3; word-break: break-word; }
.sr-st { flex-shrink: 0; padding: 0 8px; border-radius: 999px; font-size: 0.72rem; font-weight: 600; border: 1px solid var(--ui-border-strong); color: var(--ui-text-muted); }
.sr-st.is-active { color: var(--theme-success-700); border-color: var(--theme-success-500); }
.sr-st.is-disabled { color: var(--theme-error-600); border-color: var(--theme-error-600); }
:global(body.theme-dark) .sr-st.is-active { color: var(--theme-success-400); border-color: var(--theme-success-400); }
:global(body.theme-dark) .sr-st.is-disabled { color: var(--theme-error-400); border-color: var(--theme-error-400); }
.sr-disabled { margin: 0; font-size: 0.78rem; color: var(--theme-error-600); }
:global(body.theme-dark) .sr-disabled { color: var(--theme-error-400); }
.sr-stats { display: flex; align-items: center; gap: 14px; color: var(--ui-text-muted); font-size: 0.8rem; }
.sr-stats span { display: inline-flex; align-items: center; gap: 5px; line-height: 1; }
.sr-stats i { display: inline-flex; font-size: 0.95rem; line-height: 1; }
.sr-actions { display: flex; align-items: stretch; gap: 6px; }
.sr-actions .btn { display: inline-flex; flex: 1 1 0; min-width: 0; height: 34px; margin: 0; padding: 0 8px; align-items: center; justify-content: center; gap: 6px; white-space: nowrap; }
.sr-actions .sr-del { flex: 0 0 34px; padding: 0; margin-inline-start: auto; color: var(--ui-text-muted); border: 1px solid var(--ui-border); }
.sr-del:hover { color: var(--theme-error-600); background: var(--ui-surface-muted); }
:global(body.theme-dark) .sr-del:hover { color: var(--theme-error-400); }
.sr-pager { display: flex; justify-content: flex-end; align-items: center; gap: 10px; padding: 0 20px 16px; color: var(--ui-text-muted); font-size: 0.85rem; }
.sr-player { display: block; width: 100%; max-height: 70vh; background: #000; border-radius: 8px; }
.sr-form { display: grid; grid-template-columns: 220px minmax(0, 1fr); gap: 18px; }
.sr-preview { width: 100%; max-height: 380px; border-radius: 10px; overflow: hidden; border: 1px dashed var(--ui-border-strong); background: var(--ui-surface-muted); }
.sr-preview video { width: 100%; height: 100%; object-fit: contain; background: #000; display: block; }
.sr-preview.is-empty { border: 0; background: none; }
/* Shared upload box fills the 9:16 frame */
.sr-dz, .sr-dz :deep(.file-input-div) { height: 100%; max-height: none; }
.sr-dz :deep(.file-input-div)::after { flex: none; }   /* shared hint rule uses flex-basis 100%, which is full height in a column */
.sr-muted { color: var(--ui-text-muted); font-size: 0.78rem; }
.sr-cover { display: flex; align-items: center; gap: 10px; margin: 8px 0; }
.sr-cover img { width: 44px; height: 44px; object-fit: cover; border-radius: 6px; border: 1px solid var(--ui-border); }
.sr-cover .btn { display: inline-flex; align-items: center; gap: 6px; margin: 0; }
.sr-error { color: var(--theme-error-600); font-size: 0.82rem; margin: 6px 0 0; }
:global(body.theme-dark) .sr-error { color: var(--theme-error-400); }
.sr-picker { position: relative; }
.sr-results { position: absolute; z-index: 5; inset-inline: 0; top: calc(100% + 4px); list-style: none; margin: 0; padding: 4px; max-height: 240px; overflow: auto;
    background: var(--ui-surface); border: 1px solid var(--ui-border-strong); border-radius: 8px; box-shadow: 0 8px 24px rgba(0, 0, 0, 0.12); }
.sr-results button { display: flex; align-items: center; gap: 8px; width: 100%; border: 0; background: transparent; color: var(--ui-text); text-align: start; padding: 6px 8px; border-radius: 6px; }
.sr-results button:hover:not(:disabled), .sr-results button:focus-visible { background: var(--ui-surface-muted); outline: none; }
.sr-results button:disabled { opacity: 0.5; }
.sr-results img, .sr-chosen img { width: 28px; height: 28px; object-fit: cover; border-radius: 4px; border: 1px solid var(--ui-border); }
.sr-chosen { list-style: decimal inside; padding: 0; margin: 8px 0 4px; border: 1px solid var(--ui-border); border-radius: 8px; }
.sr-chosen li { display: flex; align-items: center; gap: 8px; padding: 6px 8px; color: var(--ui-text); font-size: 0.85rem; }
.sr-chosen li + li { border-top: 1px solid var(--ui-border); }
.sr-chosen li span { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.sr-chosen button { border: 1px solid transparent; background: transparent; color: var(--ui-text-muted); border-radius: 6px; padding: 1px 6px; }
.sr-chosen button:hover:not(:disabled) { border-color: var(--ui-border); color: var(--ui-heading); }
.sr-chosen button:disabled { opacity: 0.35; }
@media (max-width: 767.98px) { .sr-form { grid-template-columns: 1fr; } .sr-preview { max-width: 240px; margin: 0 auto; } .sr-search { width: 100%; } }
</style>
