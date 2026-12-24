<template>
    <!-- Product details (ⓘ on a card): picture, description, quantity and its sizes as tiles; a tile adds that size. -->
    <pos-dialog :title="product.name" icon="bi bi-box-seam" width="760px" autofocus=".ppd-qty input" @close="$emit('close')">
        <div class="ppd">
            <div class="ppd-img">
                <img :src="product.image_url || $placeholderImage" :alt="product.name">
            </div>
            <div class="ppd-info">
                <h4 class="ppd-name">{{ product.name }}</h4>
                <p v-if="description" class="ppd-desc">{{ description }}</p>

                <div class="pd-field ppd-qty-field">
                    <label class="pd-label" for="ppdQty">{{ __('quantity') }}</label>
                    <div class="ppd-qty">
                        <button type="button" @click="qty = Math.max(1, qty - 1)" :aria-label="__('decrease', 'Decrease')">−</button>
                        <input id="ppdQty" type="number" min="1" step="1" inputmode="numeric" v-model.number="qty" @change="qty = Math.max(1, parseInt(qty, 10) || 1)">
                        <button type="button" @click="qty = (parseInt(qty, 10) || 0) + 1" :aria-label="__('increase', 'Increase')">+</button>
                    </div>
                </div>

                <!-- Sizes as tiles: a click adds that size to the bill (add-ons are asked next when the product has them) -->
                <div v-if="product.variants && product.variants.length" class="pd-field mb-0">
                    <span class="pd-label">{{ __('variant') }} <small class="ppd-hint">· {{ __('pos_tap_to_add', 'Tap a size to add it') }}</small></span>
                    <div class="ppd-var-grid">
                        <button v-for="v in product.variants" :key="v.id" type="button" class="ppd-var"
                            :class="{ 'is-out': !usable(v) }" :disabled="!usable(v)" @click="$emit('add', v, Math.max(1, parseInt(qty, 10) || 1))">
                            <span class="ppd-var-name">{{ label(v) || __('default', 'Default') }}</span>
                            <span class="ppd-var-price">
                                <s v-if="Number(v.discounted_price) > 0 && Number(v.discounted_price) < Number(v.price)">{{ $currency }}{{ $money(v.price) }}</s>
                                <strong>{{ $currency }}{{ $money(Number(v.discounted_price) > 0 ? v.discounted_price : v.price) }}</strong>
                            </span>
                            <span class="ppd-var-stock" :class="{ 'is-out': !usable(v) }">
                                <template v-if="!usable(v)">{{ __('out_of_stock', 'Out of stock') }}</template>
                                <template v-else-if="product.is_unlimited_stock">{{ __('in_stock', 'In stock') }}</template>
                                <template v-else>{{ v.stock }} {{ __('in_stock_lower', 'in stock') }}</template>
                            </span>
                            <span v-if="inCart[v.id] > 0" class="ppd-var-cart">{{ inCart[v.id] }} {{ __('in_cart', 'in cart') }}</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </pos-dialog>
</template>

<script>
import PosDialog from './PosDialog.vue';

/** Product description as plain text (it is saved as HTML from the editor). */
function htmlToText(html) {
    if (!html) return '';
    try {
        const doc = new DOMParser().parseFromString(String(html), 'text/html');
        return (doc.body.textContent || '').replace(/\s+/g, ' ').trim();
    } catch (e) {
        return String(html).replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim();
    }
}

export default {
    name: 'PosProductDialog',
    components: { PosDialog },
    props: {
        product: { type: Object, required: true },
        cart: { type: Array, default: () => [] },
    },
    emits: ['add', 'close'],
    data() {
        return { qty: 1 };
    },
    computed: {
        description() { return htmlToText(this.product.description); },
        /** variant id => quantity in the bill */
        inCart() {
            const map = {};
            this.cart.forEach(i => { map[i.product_variant_id] = (map[i.product_variant_id] || 0) + Number(i.quantity || 0); });
            return map;
        },
    },
    methods: {
        usable(v) {
            return Number(v.status) !== 0 && (this.product.is_unlimited_stock || Number(v.stock) > 0);
        },
        label(v) {
            return `${v.measurement || ''}${v.measurement_unit_name ? ' ' + v.measurement_unit_name : ''}`.trim();
        },
    },
};
</script>

<style scoped>
.ppd { display: grid; grid-template-columns: minmax(0, 5fr) minmax(0, 7fr); gap: 18px; }
.ppd-img {
    display: flex; align-items: center; justify-content: center; min-height: 200px; padding: 12px; border-radius: 12px;
    border: 1px solid var(--ui-border); background: color-mix(in srgb, var(--theme-primary-500) 6%, var(--ui-surface));
}
.ppd-img img { max-width: 100%; max-height: 260px; object-fit: contain; border-radius: 8px; }
.ppd-name { margin: 0 0 6px; font-size: 20px; font-weight: 700; color: var(--ui-heading); }
/* A long description scrolls inside its own box, so Quantity and the sizes stay in view, and it never touches them */
.ppd-desc {
    color: var(--ui-text-muted); white-space: pre-line; font-size: 14px; line-height: 1.5;
    margin: 0 0 18px; padding-inline-end: 8px; max-height: 200px; overflow-y: auto;
}
.ppd-info .pd-field { margin-bottom: 18px; }
.ppd-info .pd-field.mb-0 { margin-bottom: 0 !important; }
.ppd-qty-field { display: flex; align-items: center; flex-wrap: wrap; gap: 8px 14px; padding-top: 14px; border-top: 1px solid var(--ui-border); }
.ppd-qty-field .pd-label { margin: 0; }
.ppd-info .pd-field .pd-label { margin-bottom: 8px; }
.ppd-qty-field .pd-label { margin-bottom: 0; }
.ppd-hint { font-weight: 500; color: var(--ui-text-muted); }
.ppd-qty {
    display: inline-flex; align-items: center; height: 40px; border-radius: 10px; overflow: hidden;
    border: 1px solid var(--ui-border-strong); background: var(--ui-surface);
}
.ppd-qty button { width: 40px; height: 100%; border: 0; background: var(--ui-surface-muted); color: var(--ui-heading); font-size: 18px; font-weight: 600; }
.ppd-qty button:hover { background: var(--ui-primary-soft); color: var(--theme-primary-600); }
.ppd-qty input {
    width: 64px; height: 100%; border: 0; border-inline: 1px solid var(--ui-border-strong); text-align: center;
    background: var(--ui-surface); color: var(--ui-heading); font-weight: 600; -moz-appearance: textfield;
}
.ppd-qty input::-webkit-inner-spin-button, .ppd-qty input::-webkit-outer-spin-button { -webkit-appearance: none; margin: 0; }
.ppd-qty button:focus-visible, .ppd-qty input:focus-visible { outline: 2px solid var(--theme-primary-500); outline-offset: -2px; }
.ppd-var-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(140px, 1fr)); gap: 10px; }
.ppd-var {
    position: relative; display: flex; flex-direction: column; align-items: flex-start; gap: 2px; padding: 10px 12px; text-align: start;
    border: 1px solid var(--ui-border-strong); border-radius: 12px; background: var(--ui-surface); color: var(--ui-text);
    transition: border-color .15s ease, background-color .15s ease;
}
.ppd-var:hover:not(:disabled) { border-color: var(--theme-primary-500); background: var(--ui-primary-soft); }
.ppd-var:focus-visible { outline: 2px solid var(--theme-primary-500); outline-offset: 2px; }
.ppd-var:disabled { opacity: .5; cursor: not-allowed; }
.ppd-var-name { font-size: 14px; font-weight: 600; color: var(--ui-heading); }
.ppd-var-price { display: flex; align-items: baseline; gap: 6px; }
.ppd-var-price s { font-size: 12px; color: var(--ui-text-muted); }
.ppd-var-price strong { font-size: 16px; color: var(--ui-heading); }
.ppd-var-stock { font-size: 12px; color: var(--theme-success-500); }
.ppd-var-stock.is-out { color: var(--theme-error-500); }
.ppd-var-cart {
    position: absolute; top: 8px; inset-inline-end: 8px; padding: 0 7px; border-radius: 999px; font-size: 11px; font-weight: 700;
    background: var(--theme-primary-500); color: #fff;
}
@media (max-width: 767.98px) {
    .ppd { grid-template-columns: 1fr; }
    .ppd-img { min-height: 140px; }
}
</style>
