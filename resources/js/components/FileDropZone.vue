<template>
    <!-- The one upload box: drop, click or paste (utils/pasteUpload.js finds the input inside). -->
    <div class="file-drop-zone" :class="{ 'file-drop-zone--compact': compact }">
        <input :id="inputId" ref="input" type="file" class="d-none" :name="name || null" :accept="accept || null"
            :multiple="multiple" :disabled="disabled" @change="onInputChange" />
        <label :for="inputId" class="file-input-div bg-gray-100"
            :class="{ 'file-drop-zone--over': dragOver, 'file-drop-zone--disabled': disabled, 'd-block': block && plain, 'file-drop-zone__box': !plain }"
            @dragenter.prevent="dragOver = true" @dragover.prevent="dragOver = true" @dragleave.prevent="dragOver = false"
            @drop.prevent="onDrop">
            <slot :files="selected" :names="selectedNames">
                <template v-if="selectedNames.length">
                    <span class="file-drop-zone__name">{{ __('selected_file_name') }} {{ selectedNames.join(', ') }}</span>
                </template>
                <template v-else-if="placeholderName">
                    <span class="file-drop-zone__name">{{ placeholderName }}</span>
                </template>
                <template v-else>
                    <i class="fa fa-cloud-upload-alt file-drop-zone__icon" :class="{ 'fa-2x': !compact }" aria-hidden="true"></i>
                    <span class="file-drop-zone__text">{{ text || __('drop_files_here_or_click_to_upload') }}</span>
                </template>
            </slot>
        </label>
        <div v-if="previewable.length" class="file-drop-zone__preview">
            <button v-for="p in previewable" :key="p.url" type="button" class="file-drop-zone__preview-btn"
                @click="openPreview(p)">
                <i :class="p.image ? 'bi bi-eye' : 'bi bi-box-arrow-up-right'" aria-hidden="true"></i>
                {{ __('preview', 'Preview') }}<span v-if="previewable.length > 1"> {{ p.name }}</span>
            </button>
        </div>
        <div v-if="hint" class="file-drop-zone__hint">{{ hint }}</div>
        <div v-if="error && showError" class="file-drop-zone__error text-danger">{{ error }}</div>
    </div>
</template>

<script>
import { BLOCKED_EXT, extOf, matchesAccept, readableAccept } from '../utils/pasteUpload.js';

let uid = 0;

/**
 * Shared upload box (drag & drop, click, paste). Checks the files against `accept`, refuses script / web-page files
 * and files over `maxSize` (MB), shows the chosen file name(s) and an error line.
 *
 *   <file-drop-zone accept="image/*" :max-size="2" @change="setImage" />          // change -> File (or File[] if multiple)
 *   <file-drop-zone v-model="form.image" accept="image/*" />                         // v-model -> File / File[] / null
 *
 * Pages keep their own preview and save code; `change` is only emitted for accepted files. `error` is emitted
 * (and shown under the box) for refused ones. Call clear() through a ref to reset it.
 */
export default {
    name: 'FileDropZone',
    props: {
        modelValue: { default: undefined },
        accept: { type: String, default: 'image/*' },
        multiple: { type: Boolean, default: false },
        maxSize: { type: Number, default: null }, // MB
        id: { type: String, default: '' },
        name: { type: String, default: '' },
        disabled: { type: Boolean, default: false },
        compact: { type: Boolean, default: false },
        block: { type: Boolean, default: false },
        text: { type: String, default: '' },
        hint: { type: String, default: '' },
        // Name to show when nothing new is picked (e.g. the file already saved).
        placeholderName: { type: String, default: '' },
        // false: the page shows errors itself (e.g. as a toast from @error); the line under the box is hidden.
        showError: { type: Boolean, default: true },
        // true: the slot content is laid out by the page (e.g. the home builder tile); otherwise the box content is
        // one centred column (a centred row when compact).
        plain: { type: Boolean, default: false },
    },
    emits: ['update:modelValue', 'change', 'error'],
    data() {
        return {
            inputId: this.id || ('file-drop-zone-' + (++uid)),
            selected: [],
            error: '',
            dragOver: false,
            urls: [],
        };
    },
    computed: {
        selectedNames() {
            return this.selected.map(f => f && f.name).filter(Boolean);
        },
        // Picked files the browser can show: images (overlay) and PDFs / text (new tab).
        previewable() {
            return this.selected.map((f, i) => {
                if (!(f instanceof File)) return null;
                const image = /^image\//.test(f.type);
                const doc = /^(application\/pdf|text\/)/.test(f.type);
                return (image || doc) && this.urls[i] ? { url: this.urls[i], name: f.name, image } : null;
            }).filter(Boolean);
        },
    },
    beforeUnmount() {
        this.urls.forEach(u => u && URL.revokeObjectURL(u));
    },
    watch: {
        selected(list) {
            this.urls.forEach(u => u && URL.revokeObjectURL(u));
            this.urls = list.map(f => (f instanceof File ? URL.createObjectURL(f) : null));
        },
        // Parent cleared or replaced the value (v-model): follow it.
        modelValue(value) {
            if (value === undefined) return;
            const list = Array.isArray(value) ? value : (value ? [value] : []);
            if (list.every(v => v instanceof File) || !list.length) this.selected = list;
            if (!list.length && this.$refs.input) this.$refs.input.value = '';
        },
    },
    methods: {
        tr(key, fallback) {
            const v = window.__ ? window.__(key) : key;
            return v && v !== key ? v : fallback;
        },
        check(file) {
            if (BLOCKED_EXT.includes(extOf(file.name)) || !matchesAccept(file, this.accept)) {
                return this.tr('paste_upload_wrong_type', 'This file type is not allowed here. Allowed: :types')
                    .replace(':types', this.accept ? readableAccept(this.accept) : this.tr('paste_upload_safe_files', 'images and documents'));
            }
            if (this.maxSize && file.size > this.maxSize * 1024 * 1024) {
                return this.tr('file_too_large', 'File is too large. Maximum size is :size MB.').replace(':size', this.maxSize);
            }
            return '';
        },
        take(files) {
            this.dragOver = false;
            let list = [...(files || [])];
            if (!list.length) return;
            if (!this.multiple) list = list.slice(0, 1);
            for (const f of list) {
                const msg = this.check(f);
                if (msg) {
                    this.error = msg;
                    this.$emit('error', msg);
                    if (this.$refs.input) this.$refs.input.value = '';
                    return;
                }
            }
            this.error = '';
            this.selected = list;
            const value = this.multiple ? list : list[0];
            this.$emit('update:modelValue', value);
            this.$emit('change', value);
        },
        onInputChange(e) {
            this.take(e.target.files);
        },
        onDrop(e) {
            if (this.disabled) return;
            this.take(e.dataTransfer && e.dataTransfer.files);
        },
        openPreview(p) {
            if (p.image && window.openUploadPreview) window.openUploadPreview(p.url, p.name);
            else window.open(p.url, '_blank', 'noopener');
        },
        /** Open the file picker. */
        open() {
            if (this.$refs.input && !this.disabled) this.$refs.input.click();
        },
        /** Forget the picked file(s) and any error. */
        clear() {
            this.selected = [];
            this.error = '';
            if (this.$refs.input) this.$refs.input.value = '';
        },
    },
};
</script>

<style>
.file-drop-zone .file-input-div {
    cursor: pointer;
    margin-bottom: 0;
    width: 100%;
}

.file-drop-zone .file-input-div.file-drop-zone--over {
    border-color: var(--theme-primary-500) !important;
    border-style: solid !important;
    background-color: var(--ui-primary-soft) !important;
    color: var(--theme-primary-700) !important;
}
body.theme-dark .file-drop-zone .file-input-div.file-drop-zone--over {
    background-color: color-mix(in srgb, var(--theme-primary-500) 14%, var(--theme-neutral-900)) !important;
    color: var(--theme-neutral-50) !important;
}

.file-drop-zone .file-input-div.file-drop-zone--disabled {
    cursor: not-allowed;
    opacity: .6;
}

/* Box content (icon, text, file name, paste hint, or a page's own slot content): one centred column whatever the
   page around it does, so wide boxes don't leave the icon in a corner. `plain` boxes keep the page's layout. */
.file-drop-zone .file-input-div.file-drop-zone__box {
    display: flex !important;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 6px;
    min-height: 120px;
    padding: 18px 16px !important;
    text-align: center;
    line-height: 1.4;
}

.file-drop-zone__box > br {
    display: none;
}

.file-drop-zone__box .file-drop-zone__icon,
.file-drop-zone__box > i.fa,
.file-drop-zone__box > i.bi {
    display: block;
    margin: 0 !important;
    line-height: 1;
}

/* Icon in a soft primary circle (large boxes); compact boxes keep the bare icon */
.file-drop-zone__box .file-drop-zone__icon {
    display: inline-flex !important;
    align-items: center;
    justify-content: center;
    width: 48px;
    height: 48px;
    margin: 0 0 2px;
    border-radius: 50%;
    font-size: 20px !important;
    line-height: 1;
    background: color-mix(in srgb, var(--theme-primary-500) 12%, transparent);
}
.file-drop-zone--compact .file-drop-zone__box .file-drop-zone__icon {
    width: auto;
    height: auto;
    font-size: 15px !important;
    background: none;
}
.file-input-div:hover .file-drop-zone__icon,
.file-input-div.file-drop-zone--over .file-drop-zone__icon {
    background: color-mix(in srgb, var(--theme-primary-500) 20%, transparent);
}
body.theme-dark .file-drop-zone__box .file-drop-zone__icon {
    background: color-mix(in srgb, var(--theme-primary-400) 16%, transparent);
}
body.theme-dark .file-drop-zone--compact .file-drop-zone__box .file-drop-zone__icon { background: none; }
.file-drop-zone__text { font-weight: 600; }

.file-drop-zone__box .file-drop-zone__text,
.file-drop-zone__box .file-drop-zone__name {
    display: block;
    max-width: 100%;
}

.file-drop-zone__box[data-paste-hint]::after {
    margin-top: 0 !important;
}

.file-drop-zone--compact .file-input-div {
    padding: 10px 14px !important;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-wrap: wrap;
    font-size: 13px !important;
}

.file-drop-zone--compact .file-input-div.file-drop-zone__box {
    flex-direction: row;
    min-height: 0;
    gap: 8px;
}

.file-drop-zone--compact .file-input-div.file-drop-zone__box[data-paste-hint]::after {
    flex-basis: 100%;
}

.file-drop-zone__name {
    overflow-wrap: anywhere;
}

.file-drop-zone__preview {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
    margin-top: 6px;
}

.file-drop-zone__preview-btn {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 3px 10px;
    font-size: 12.5px;
    font-weight: 600;
    color: var(--theme-primary-700);
    background: var(--ui-surface);
    border: 1px solid var(--ui-border);
    border-radius: 8px;
    cursor: pointer;
}

.file-drop-zone__preview-btn:hover {
    border-color: var(--theme-primary-500);
}

body.theme-dark .file-drop-zone__preview-btn {
    color: var(--theme-primary-300);
    background: var(--theme-neutral-800);
    border-color: var(--theme-neutral-600);
}

.file-drop-zone__hint {
    margin-top: 4px;
    font-size: 12px;
    color: var(--ui-text-subtle);
}

.file-drop-zone__error {
    margin-top: 4px;
    font-size: 12.5px;
}
</style>
