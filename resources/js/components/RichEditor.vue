<template>
    <editor v-bind="$attrs" :model-value="modelValue" :disabled="disabled || readonly" :init="config"
        @update:model-value="$emit('update:modelValue', $event)" />
</template>

<script>
import Editor from '@tinymce/tinymce-vue';
import { editorConfig } from '../utils/editorConfig.js';

/**
 * The one TinyMCE editor of the panel. Every rich-text field uses it, so plugins, toolbar, height,
 * image upload and the light / dark theme are set in one place (utils/editorConfig.js).
 *
 *   <rich-editor v-model="description" :placeholder="__('enter_description')" />
 *   <rich-editor :model-value="html" readonly :height="260" />          (view-only)
 *   <rich-editor v-model="body" :init="{ menubar: false }" />           (one-off extra options)
 *
 * Other attributes (placeholder, id, @init, …) pass through to the TinyMCE component.
 */
export default {
    name: 'RichEditor',
    components: { editor: Editor },
    inheritAttrs: false,
    props: {
        modelValue: { type: String, default: '' },
        height: { type: [Number, String], default: 400 },
        readonly: { type: Boolean, default: false },
        disabled: { type: Boolean, default: false },
        imageUpload: { type: Boolean, default: true },
        toolbar: { type: [String, Boolean], default: null },
        plugins: { type: Array, default: null },
        init: { type: Object, default: () => ({}) },
    },
    emits: ['update:modelValue'],
    data() {
        // TinyMCE reads its config once when it mounts, so it is built once here.
        return {
            config: editorConfig({
                apiUrl: this.$apiUrl,
                height: this.height,
                readonly: this.readonly,
                imageUpload: this.imageUpload,
                toolbar: this.toolbar,
                plugins: this.plugins,
                extra: this.init,
            }),
        };
    },
};
</script>
