<template>
    <div class="hb-upload">
        <label v-if="label" class="hb-upload-label">{{ label }}</label>

        <!-- Drop, click, paste and the type/size checks come from <file-drop-zone>; the tile is its content.
             The file is uploaded as soon as it is accepted. -->
        <file-drop-zone ref="dropZone" plain :show-error="false" accept="image/jpeg,image/png,image/jpg,image/gif,image/webp,image/svg+xml"
            :max-size="maxSizeMb > 0 ? maxSizeMb : null" @change="uploadFile" @error="showError">
            <div class="hb-upload-tile" :class="{ 'has-image': modelValue && !uploading }"
                role="button" tabindex="0" @keydown.enter.prevent="openPicker">
                <template v-if="uploading">
                    <b-spinner small></b-spinner>
                    <span class="hb-upload-text">{{ __('uploading') }}…</span>
                </template>
                <template v-else-if="modelValue">
                    <img :src="previewSrc" class="hb-upload-img" alt="">
                    <div class="hb-upload-actions">
                        <button type="button" class="hb-upload-btn" :title="__('change')" @click.stop.prevent="openPicker">
                            <RefreshCw :size="14" />
                        </button>
                        <button type="button" class="hb-upload-btn is-danger" :title="__('remove')"
                            @click.stop.prevent="$emit('update:modelValue', '')">
                            <X :size="14" />
                        </button>
                    </div>
                </template>
                <template v-else>
                    <ImagePlus :size="20" class="hb-upload-icon" />
                    <span class="hb-upload-text">{{ __('upload_image') }}</span>
                </template>
            </div>
        </file-drop-zone>

        <!-- The limit is stated before the upload, not only after one is refused. -->
        <small class="hb-upload-hint" :title="shortName || uploadHint">{{ modelValue && !uploading ? shortName : uploadHint }}</small>
    </div>
</template>

<script>
import axios from 'axios';
import { resolveImageUrl } from '../homeBuilderHelpers.js';
import { ImagePlus, RefreshCw, X } from 'lucide-vue-next';

export default {
    components: { ImagePlus, RefreshCw, X },
    name: 'HbImageUpload',
    props: {
        modelValue: { type: String, default: '' },
        label: { type: String, default: '' },
        endpoint: { type: String, default: '/home_layouts/upload_image' },
        // Must match the server rule on home_layouts/upload_image (max:10240 KB).
        maxSizeMb: { type: Number, default: 10 },
    },
    // An editor that keeps its uploads elsewhere (Page Builder) provides this once
    // instead of threading an endpoint through every block/item component.
    inject: { hbUploadEndpoint: { default: null } },
    emits: ['update:modelValue'],
    data() {
        return { uploading: false };
    },
    computed: {
        previewSrc() {
            return resolveImageUrl(this.modelValue);
        },
        shortName() {
            if (!this.modelValue) return '';
            const parts = this.modelValue.split('/');
            return parts[parts.length - 1] || this.modelValue;
        },
        maxSizeText() {
            return `${this.maxSizeMb} MB`;
        },
        uploadHint() {
            // eMarket's __() has no {placeholder} support: fill the template here.
            return String(__('allowed_types_and_max_size'))
                .replace('{types}', 'JPG, PNG, WEBP, SVG')
                .replace('{size}', this.maxSizeText);
        },
    },
    methods: {
        openPicker() {
            if (this.$refs.dropZone) this.$refs.dropZone.open();
        },
        // Type (JPG/PNG/GIF/WEBP/SVG) and size (maxSizeMb) are checked by <file-drop-zone>.
        uploadFile(file) {
            if (!file) return;
            // Forget the pick so the same file can be chosen again.
            if (this.$refs.dropZone) this.$refs.dropZone.clear();
            this.uploading = true;
            const form = new FormData();
            form.append('image', file);
            axios.post(this.$apiUrl + (this.hbUploadEndpoint || this.endpoint), form)
                .then(res => {
                    // Store the storage-relative path — URLs are resolved at display time.
                    const path = res.data?.data?.path || res.data?.data?.url;
                    if (path) this.$emit('update:modelValue', path);
                })
                .catch(err => {
                    this.showError(err.response?.data?.message || __('something_went_wrong'));
                })
                .finally(() => { this.uploading = false; });
        },
    },
};
</script>

<style scoped>
.hb-upload { min-width: 0; }
.hb-upload-label {
    display: block;
    font-size: .72rem;
    font-weight: 500;
    color: var(--ui-text-muted);
    margin-bottom: .25rem;
}
/* Compact tile: dashed when empty, the picture itself once uploaded. */
.hb-upload-tile {
    position: relative;
    height: 88px;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: .3rem;
    border: 1.5px dashed var(--ui-border-strong);
    border-radius: 10px;
    background: var(--ui-surface-muted);
    color: var(--ui-text-muted);
    cursor: pointer;
    overflow: hidden;
    transition: border-color .15s, background-color .15s, color .15s;
}
/* The drop zone's own box is only a wrapper here: the tile below is the visible box. */
.hb-upload :deep(.file-drop-zone .file-input-div.bg-gray-100),
.hb-upload :deep(.file-drop-zone .file-input-div.bg-gray-100:hover) {
    display: block;
    max-height: none;
    margin: 0;
    padding: 0 !important;
    border: 0 !important;
    border-radius: 0 !important;
    background: transparent !important;
    color: inherit !important;
    font-size: inherit !important;
    font-weight: inherit;
    text-align: inherit;
}
.hb-upload-tile:hover,
.hb-upload-tile:focus-visible,
.hb-upload :deep(.file-drop-zone--over .hb-upload-tile) {
    border-color: var(--theme-primary-500);
    color: var(--theme-primary-500);
    background: color-mix(in srgb, var(--theme-primary-500) 6%, var(--ui-surface));
    outline: none;
}
.hb-upload-tile.has-image {
    border-style: solid;
    background: repeating-conic-gradient(var(--ui-surface-muted) 0 25%, var(--ui-surface) 0 50%) 0 0 / 14px 14px;
}
.hb-upload-img { width: 100%; height: 100%; object-fit: contain; }
.hb-upload-text { font-size: .75rem; font-weight: 500; }
.hb-upload-actions {
    position: absolute;
    top: 6px;
    right: 6px;
    display: flex;
    gap: 4px;
    opacity: 0;
    transition: opacity .15s;
}
.hb-upload-tile:hover .hb-upload-actions,
.hb-upload-tile:focus-within .hb-upload-actions { opacity: 1; }
.hb-upload-btn {
    width: 26px;
    height: 26px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border: 0;
    border-radius: 6px;
    background: color-mix(in srgb, #111827 70%, transparent);
    color: #fff;
}
.hb-upload-btn.is-danger:hover { background: var(--theme-error-500, #dc2626); }
.hb-upload-hint {
    display: block;
    margin-top: .25rem;
    font-size: .7rem;
    color: var(--ui-text-muted);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
</style>
