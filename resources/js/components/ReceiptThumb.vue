<template>
    <button v-if="url && !broken" type="button" class="receipt-thumb" :style="{ width: size + 'px', height: size + 'px' }"
        :aria-label="label" :title="label" @click.stop="open">
        <img :src="url" :alt="label" loading="lazy" @error="broken = true" />
    </button>
    <a v-else-if="url" :href="url" target="_blank" rel="noopener" class="receipt-thumb receipt-thumb--file"
        :style="{ width: size + 'px', height: size + 'px' }" :aria-label="label" :title="label" @click.prevent="open">
        <i class="bi bi-file-earmark-image" aria-hidden="true"></i>
    </a>
    <span v-else class="receipt-thumb__none">{{ placeholder }}</span>
</template>

<script>
/**
 * Small receipt / proof image in a table cell. Click opens it in the panel's file preview ($preview).
 * No URL: shows `placeholder` (no broken image). An image that fails to load becomes a file icon that still opens.
 *
 *   <receipt-thumb :url="row.item.receipt_image_url" />
 *   <receipt-thumb :url="record.receipt_image_url" :size="72" :name="__('receipt_image')" />
 *
 * Props: url (String), name (String, alt text / preview title; default "Receipt image"), size (Number px, default 40),
 * placeholder (String, default '-').
 */
export default {
    name: 'ReceiptThumb',
    props: {
        url: { type: String, default: '' },
        name: { type: String, default: '' },
        size: { type: Number, default: 40 },
        placeholder: { type: String, default: '-' },
    },
    data() {
        return { broken: false };
    },
    computed: {
        label() {
            return this.name || this.__('receipt_image', 'Receipt image');
        },
    },
    watch: {
        url() {
            this.broken = false;
        },
    },
    methods: {
        open() {
            if (typeof this.$preview === 'function') {
                this.$preview(this.url, this.label);
            } else {
                window.open(this.url, '_blank', 'noopener');
            }
        },
    },
};
</script>

<style scoped>
.receipt-thumb {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 0;
    overflow: hidden;
    border: 1px solid var(--ui-border);
    border-radius: var(--ui-radius-sm);
    background: var(--ui-surface-muted);
    color: var(--ui-text-muted);
    cursor: zoom-in;
    vertical-align: middle;
}

.receipt-thumb img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.receipt-thumb:hover,
.receipt-thumb:focus-visible {
    border-color: var(--theme-primary-500);
}

.receipt-thumb:focus-visible {
    outline: 2px solid var(--theme-primary-500);
    outline-offset: 2px;
}

.receipt-thumb--file i {
    font-size: 18px;
}

.receipt-thumb__none {
    color: var(--ui-text-muted);
}

:global(body.theme-dark) .receipt-thumb__none {
    color: var(--ui-text-muted) !important;
}
</style>
