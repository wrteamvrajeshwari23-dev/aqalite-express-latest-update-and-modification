<template>
    <!-- Product add / edit: videos shown in the customer product media slider, after the images. -->
    <div v-if="settings && settings.enabled" class="pv-field">
        <div class="pv-head">
            <label class="mb-0" :for="inputId"><b>{{ tr('product_videos', 'Product videos') }}</b></label>
            <small class="pv-limits">{{ limitsText }}</small>
        </div>

        <ul v-if="saved.length || pending.length" class="pv-list">
            <li v-for="(v, i) in saved" :key="'s' + v.id" class="pv-item">
                <video :src="v.url" :poster="v.thumbnail || undefined" preload="metadata" muted playsinline controls class="pv-video"></video>
                <div class="pv-meta">
                    <span>{{ timeText(v.duration) }} · {{ sizeText(v.size) }}</span>
                    <span class="pv-actions">
                        <button type="button" class="pv-btn" :disabled="i === 0 || busy" :aria-label="tr('move_up', 'Move up')" @click="move(i, -1)"><i class="bi bi-arrow-up"></i></button>
                        <button type="button" class="pv-btn" :disabled="i === saved.length - 1 || busy" :aria-label="tr('move_down', 'Move down')" @click="move(i, 1)"><i class="bi bi-arrow-down"></i></button>
                        <button type="button" class="pv-btn is-danger" :disabled="busy" :aria-label="tr('delete', 'Delete')" @click="removeSaved(v)"><i class="bi bi-trash"></i></button>
                    </span>
                </div>
            </li>
            <li v-for="(p, i) in pending" :key="'p' + p.key" class="pv-item is-pending">
                <video :src="p.preview" preload="metadata" muted playsinline controls class="pv-video"></video>
                <div class="pv-meta">
                    <span>{{ timeText(p.duration) }} · {{ sizeText(p.file.size) }}</span>
                    <span class="pv-actions">
                        <span class="pv-tag">{{ p.state === 'uploading' ? tr('uploading', 'Uploading…') : (p.error || tr('saved_with_product', 'Uploads when you save')) }}</span>
                        <button type="button" class="pv-btn is-danger" :disabled="p.state === 'uploading'" :aria-label="tr('remove', 'Remove')" @click="removePending(i)"><i class="bi bi-x"></i></button>
                    </span>
                </div>
            </li>
        </ul>

        <!-- Shared upload box: drop, paste or browse (several at once) -->
        <file-drop-zone v-if="slotsLeft > 0" :key="dropKey" :id="inputId" compact multiple :accept="accept" :max-size="maxMb" :show-error="false"
            :text="tr('add_video_drop', 'Add video: drop, paste or browse')" @change="pickVideos" @error="errors = [$event]" />
        <p v-for="(e, k) in errors" :key="k" class="pv-error" role="alert">{{ e }}</p>
    </div>
</template>

<script>
import axios from 'axios';
import PanelContext from '../mixins/PanelContext';

const MIME = { mp4: ['video/mp4', 'video/x-m4v'], webm: ['video/webm'], mov: ['video/quicktime'] };
let uid = 0;

export default {
    name: 'ProductVideosField',
    mixins: [PanelContext],
    props: {
        productId: { type: [Number, String], default: null },
        variantId: { type: [Number, String], default: 0 },   // 0 = videos of the whole product
        queue: { type: Array, default: null },   // waiting files kept by the parent, so they survive a re-mount
        active: { type: Boolean, default: true },   // a hidden variant panel loads when first opened
    },
    data() { return { settings: null, saved: [], pending: this.queue || [], errors: [], busy: false, dropKey: 0, inputId: 'pv_input_' + (++uid) }; },
    computed: {
        // The seller panel has its own routes (/seller/products/videos); the admin ones refuse a seller.
        base() { return this.$apiUrl + this.panelPath('/products/videos'); },
        accept() { return (this.settings.formats || []).flatMap(f => MIME[f] || []).join(','); },
        maxMb() { return Math.min(this.settings.max_size_mb, this.settings.server_limit_mb || Infinity); },
        slotsLeft() { return this.settings.max_videos - this.saved.length - this.pending.length; },
        limitsText() {
            return this.tr('product_video_limits', ':count videos, up to :mb MB and :sec seconds each (:formats)')
                .replace(':count', this.settings.max_videos).replace(':mb', this.maxMb).replace(':sec', this.settings.max_duration)
                .replace(':formats', (this.settings.formats || []).join(', ').toUpperCase());
        },
    },
    watch: {
        productId() { this.load(); },
        active(on) { if (on && !this.settings) this.load(); },
    },
    created() { this.load(); },
    beforeUnmount() { if (!this.queue) this.pending.forEach(p => URL.revokeObjectURL(p.preview)); },
    methods: {
        tr(key, fallback) { const v = this.__(key); return v && v !== key ? v : fallback; },
        timeText(s) { s = Math.round(Number(s) || 0); return Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0'); },
        sizeText(b) { return (Number(b || 0) / 1048576).toFixed(1) + ' MB'; },
        load() {
            if (!this.active) return;
            const params = this.productId ? { product_id: this.productId, product_variant_id: this.variantId || 0 } : {};
            axios.get(this.base, { params }).then(({ data }) => {
                if (data.status === 1) { this.settings = data.data.settings; this.saved = data.data.videos || []; }
            }).catch(() => {});
        },
        /** Duration and frame size from the browser, before anything is uploaded. */
        probe(file) {
            return new Promise(resolve => {
                const url = URL.createObjectURL(file);
                const v = document.createElement('video');
                v.preload = 'metadata';
                v.onloadedmetadata = () => resolve({ url, duration: v.duration, width: v.videoWidth, height: v.videoHeight });
                v.onerror = () => resolve({ url, duration: NaN, width: 0, height: 0 });
                v.src = url;
            });
        },
        // Not "pick": that is PanelContext's helper, which panelPath() uses; the same name broke the videos address.
        async pickVideos(list) {
            this.errors = [];
            const files = (Array.isArray(list) ? list : [list]).filter(f => f instanceof File);
            this.dropKey++;   // fresh box: the new videos show in the list above, not as names in the box
            for (const file of files) {
                if (this.slotsLeft <= 0) { this.errors.push(this.tr('product_video_limit_reached', 'This product already has the most videos allowed.')); break; }
                const ext = (file.name.split('.').pop() || '').toLowerCase();
                const fmt = Object.keys(MIME).find(f => MIME[f].includes(file.type)) || (ext === 'm4v' ? 'mp4' : ext);
                if (!(this.settings.formats || []).includes(fmt)) { this.errors.push(file.name + ': ' + this.tr('video_format_not_allowed', 'This video format is not allowed.')); continue; }
                if (file.size > this.maxMb * 1048576) { this.errors.push(file.name + ': ' + this.tr('video_too_large', 'The video is larger than allowed.') + ' (' + this.maxMb + ' MB)'); continue; }
                const m = await this.probe(file);
                if (!isFinite(m.duration) || m.duration <= 0) { URL.revokeObjectURL(m.url); this.errors.push(file.name + ': ' + this.tr('video_cannot_be_read', 'This video cannot be played in the browser.')); continue; }
                if (m.duration > this.settings.max_duration + 0.5) { URL.revokeObjectURL(m.url); this.errors.push(file.name + ': ' + this.tr('video_too_long', 'The video is longer than allowed.') + ' (' + this.settings.max_duration + 's)'); continue; }
                this.pending.push({ key: ++uid, file, preview: m.url, duration: m.duration, width: m.width, height: m.height, state: 'pending', error: '' });
            }
            if (this.productId) this.uploadPending(this.productId);
        },
        hasPending() { return this.pending.some(p => p.state !== 'done'); },
        /** Upload every waiting video to the product; resolves with the number that failed. */
        async uploadPending(productId, variantId = this.variantId) {
            let failed = 0;
            for (const p of [...this.pending]) {
                if (p.state === 'uploading') continue;
                p.state = 'uploading'; p.error = '';
                const fd = new FormData();
                fd.append('product_id', productId);
                fd.append('product_variant_id', variantId || 0);
                fd.append('video', p.file);
                fd.append('duration', p.duration);
                fd.append('width', p.width);
                fd.append('height', p.height);
                try {
                    const { data } = await axios.post(this.base + '/upload', fd, { headers: { 'Content-Type': 'multipart/form-data' } });
                    if (data.status !== 1) throw new Error(data.message);
                    this.saved.push(data.data);
                    URL.revokeObjectURL(p.preview);
                    this.pending.splice(this.pending.indexOf(p), 1);
                } catch (err) {
                    failed++;
                    p.state = 'pending';
                    p.error = (err.response && err.response.status === 413) ? this.tr('video_too_large', 'The video is larger than allowed.') : (err.message || this.tr('video_upload_failed', 'The video could not be uploaded.'));
                }
            }
            return failed;
        },
        removePending(i) { URL.revokeObjectURL(this.pending[i].preview); this.pending.splice(i, 1); },
        removeSaved(v) {
            this.busy = true;
            axios.post(this.base + '/delete', { id: v.id }).then(({ data }) => {
                if (data.status !== 1) { this.showError(data.message); return; }
                this.saved.splice(this.saved.findIndex(x => x.id === v.id), 1);
            }).catch(() => this.showError(this.tr('something_went_wrong', 'Something went wrong'))).finally(() => { this.busy = false; });
        },
        move(i, d) {
            const list = [...this.saved];
            [list[i], list[i + d]] = [list[i + d], list[i]];
            this.saved = list;
            this.busy = true;
            axios.post(this.base + '/sort', { product_id: this.productId, ids: list.map(v => v.id) })
                .catch(() => this.showError(this.tr('something_went_wrong', 'Something went wrong'))).finally(() => { this.busy = false; });
        },
    },
};
</script>

<style scoped>
.pv-field { margin-top: 4px; padding-top: 14px; border-top: 1px solid var(--ui-border); }
.pv-head { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: 6px 12px; margin-bottom: 10px; }
.pv-head b { color: var(--ui-heading); }
.pv-limits { color: var(--ui-text-muted); }
.pv-list { list-style: none; padding: 0; margin: 0 0 10px; display: grid; grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); gap: 10px; }
.pv-item { border: 1px solid var(--ui-border); border-radius: 8px; overflow: hidden; background: var(--ui-surface); }
.pv-item.is-pending { border-style: dashed; border-color: var(--ui-border-strong); }
.pv-video { display: block; width: 100%; aspect-ratio: 16 / 10; object-fit: contain; background: #000; }
.pv-meta { display: flex; align-items: center; justify-content: space-between; gap: 6px; padding: 6px 8px; font-size: 12px; color: var(--ui-text-muted); }
.pv-actions { display: inline-flex; align-items: center; gap: 2px; }
.pv-tag { font-size: 11.5px; color: var(--ui-text-muted); max-width: 120px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.pv-btn { border: 1px solid transparent; background: transparent; color: var(--ui-text-muted); border-radius: 6px; padding: 2px 6px; line-height: 1; }
.pv-btn:hover:not(:disabled) { color: var(--ui-heading); border-color: var(--ui-border); background: var(--ui-surface-muted); }
.pv-btn.is-danger:hover:not(:disabled) { color: var(--theme-error-600); }
:global(body.theme-dark) .pv-btn.is-danger:hover:not(:disabled) { color: var(--theme-error-400); }
.pv-btn:disabled { opacity: 0.4; }
.pv-btn:focus-visible, .pv-add:focus-within { outline: 2px solid var(--theme-primary-500); outline-offset: 2px; }
.pv-add { display: inline-flex; align-items: center; gap: 8px; cursor: pointer; padding: 8px 14px; border: 1px dashed var(--ui-border-strong); border-radius: 8px;
    color: var(--ui-text); background: var(--ui-surface-muted); margin: 0; }
.pv-add:hover { border-color: var(--theme-primary-500); color: var(--ui-heading); }
.pv-error { color: var(--theme-error-600); font-size: 13px; margin: 6px 0 0; }
:global(body.theme-dark) .pv-error { color: var(--theme-error-400); }
</style>
