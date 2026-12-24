<template>
    <div :id="id" ref="dropzoneElement" class="vue-dropzone dropzone">
        <div v-if="useCustomSlot" class="dz-message">
            <slot></slot>
        </div>
    </div>
</template>

<script>
import Dropzone from 'dropzone';
import 'dropzone/dist/dropzone.css';

Dropzone.autoDiscover = false;

// Replaces vue2-dropzone (Vue 2 only) with the same surface Media.vue uses: the options prop, a custom
// message slot, the vdropzone-success event and getQueuedFiles/processQueue/removeAllFiles via ref.
export default {
    name: 'VueDropzone',
    props: {
        id: { type: String, required: true },
        options: { type: Object, required: true },
        useCustomSlot: { type: Boolean, default: false },
    },
    emits: ['vdropzone-success'],
    mounted() {
        this.dropzone = new Dropzone(this.$refs.dropzoneElement, { ...this.options });
        this.dropzone.on('success', (file, response) => this.$emit('vdropzone-success', file, response));
    },
    beforeUnmount() {
        if (this.dropzone) {
            this.dropzone.destroy();
        }
    },
    methods: {
        getQueuedFiles() {
            return this.dropzone.getQueuedFiles();
        },
        processQueue() {
            this.dropzone.processQueue();
        },
        removeAllFiles(cancelIfNecessary) {
            this.dropzone.removeAllFiles(cancelIfNecessary);
        },
    },
};
</script>
