<template>
    <div class="hb-banner-item">
        <div class="hb-banner-item-head" @click="open = !open">
            <span class="hb-item-grip" @click.stop :title="__('drag_to_reorder')"><GripVertical :size="15" /></span>
            <div class="hb-item-thumb" :class="{ 'is-empty': !thumb }">
                <img v-if="thumb" :src="thumb" alt="">
                <span v-else>{{ __('no_image') }}</span>
            </div>
            <div class="hb-item-meta">
                <b>{{ __('banner') }} {{ index + 1 }}</b>
                <span :class="{ 'is-warn': !thumb }">
                    <img v-if="sellerTarget && sellerTarget.image_url" :src="sellerTarget.image_url" alt="" class="hb-item-seller-logo">{{ summary }}
                </span>
            </div>
            <div class="hb-item-actions" @click.stop>
                <button type="button" class="hb-icon-btn" :class="{ 'is-on': open }" :title="__('edit')" @click="open = !open">
                    <Pencil :size="14" />
                </button>
                <button type="button" class="hb-icon-btn is-danger" :title="__('delete')" @click="$emit('remove')">
                    <Trash2 :size="14" />
                </button>
            </div>
        </div>

        <div v-if="open" class="hb-banner-item-body">
            <div class="row g-2 mb-2">
                <div class="col-4">
                    <HbImageUpload :label="__('app')" :model-value="item.image.app"
                        @update:model-value="item.image.app = $event" />
                </div>
                <div class="col-4">
                    <HbImageUpload :label="__('tablet')" :model-value="item.image.tablet"
                        @update:model-value="item.image.tablet = $event" />
                </div>
                <div class="col-4">
                    <HbImageUpload :label="__('web')" :model-value="item.image.web"
                        @update:model-value="item.image.web = $event" />
                </div>
            </div>

            <div class="row g-2">
                <div class="col-md-5">
                    <label class="hb-lbl">{{ __('redirect_type') }}</label>
                    <AppSelect size="sm" v-model="item.redirect_type"
                        :options="redirectTypeOptions" :searchable="false" :allow-empty="false" />
                </div>

                <div class="col-md-7" v-if="hasRedirectTarget">
                    <label class="hb-lbl">{{ __('redirect_target') }}</label>
                    <AppSelect size="sm" v-if="item.redirect_type === 'product'"
                        :model-value="item.redirect_id"
                        @update:model-value="item.redirect_id = $event"
                        :options="allProducts" :placeholder="__('select_product')" />
                    <AppSelect size="sm" v-else-if="item.redirect_type === 'category'"
                        :model-value="item.redirect_id"
                        @update:model-value="item.redirect_id = $event"
                        :options="allCategories" :placeholder="__('select_category')" />
                    <AppSelect size="sm" v-else-if="item.redirect_type === 'brand'"
                        :model-value="item.redirect_id"
                        @update:model-value="item.redirect_id = $event"
                        :options="allBrands" :placeholder="__('select_brand')" />
                    <SellerSelect v-else-if="item.redirect_type === 'seller'"
                        :model-value="item.redirect_id"
                        @update:model-value="item.redirect_id = $event"
                        :sellers="allSellers" />
                    <AppSelect size="sm" v-else-if="item.redirect_type === 'page'"
                        :model-value="item.redirect_id"
                        @update:model-value="item.redirect_id = $event"
                        :options="allPages" :placeholder="__('select_page')" />
                    <input v-else type="text" class="form-control form-control-sm" v-model="item.redirect_url"
                        placeholder="https://">
                </div>
            </div>

            <RedirectFilterPicker v-if="item.redirect_type === 'products'" :target="item"
                :all-categories="allCategories" :all-brands="allBrands"
                :languages="languages" :active-lang="activeLang" />
        </div>
    </div>
</template>

<script>
import HbImageUpload from './HbImageUpload.vue';
import RedirectFilterPicker from './RedirectFilterPicker.vue';
import SellerSelect from './SellerSelect.vue';
import { redirectTypeOptions, resolveImageUrl } from '../homeBuilderHelpers.js';
import { forwardArrow } from '../../../utils/direction';
import { GripVertical, Pencil, Trash2 } from 'lucide-vue-next';

export default {
    name: 'BannerItemRow',
    components: { GripVertical, Pencil, Trash2, HbImageUpload, RedirectFilterPicker, SellerSelect },
    // Link types this builder allows (seller store pages limit them), null = all.
    inject: { hbRedirectTypes: { default: null } },
    props: {
        item: { type: Object, required: true },
        index: { type: Number, required: true },
        count: { type: Number, required: true },
        allProducts: { type: Array, default: () => [] },
        allCategories: { type: Array, default: () => [] },
        allBrands: { type: Array, default: () => [] },
        allPages: { type: Array, default: () => [] },
        // The module's approved sellers (seller redirect target).
        allSellers: { type: Array, default: () => [] },
        languages: { type: Array, default: () => [] },
        activeLang: { type: [Number, String], default: null },
    },
    emits: ['remove', 'move-up', 'move-down'],
    watch: {
        // Switching to "Seller" must not keep another type's id (it would be read as a seller id).
        'item.redirect_type'(type, old) {
            if (type === 'seller' && old !== 'seller'
                && !this.allSellers.some(o => String(o.id) === String(this.item.redirect_id))) {
                this.item.redirect_id = '';
            }
        },
    },
    computed: {
        // Everything except 'none' and 'products' points at one record the admin picks.
        hasRedirectTarget() {
            return !!this.item.redirect_type && !['none', 'products'].includes(this.item.redirect_type);
        },
        // Fixed option set — no search box needed.
        redirectTypeOptions() {
            return redirectTypeOptions(this.hbRedirectTypes);
        },
        thumb() {
            const img = this.item.image || {};
            const path = img.app || img.web || img.tablet || '';
            return path ? resolveImageUrl(path) : '';
        },
        /** The picked seller of a `seller` redirect (its logo is shown next to the summary). */
        sellerTarget() {
            if (this.item.redirect_type !== 'seller') return null;
            return this.allSellers.find(o => String(o.id) === String(this.item.redirect_id)) || null;
        },
        /** "→ Category · Fruits", or what is missing. */
        summary() {
            const type = this.item.redirect_type || 'none';
            const typeName = (this.redirectTypeOptions.find(o => o.id === type) || {}).name || type;
            let target = '';
            if (type === 'url') target = this.item.redirect_url || '';
            else if (type === 'products') target = __('filtered_products');
            else if (type !== 'none') {
                const list = { product: this.allProducts, category: this.allCategories, brand: this.allBrands, page: this.allPages, seller: this.allSellers }[type] || [];
                const hit = list.find(o => String(o.id) === String(this.item.redirect_id));
                target = hit ? hit.name : '';
            }
            const link = type === 'none' ? __('no_link') : forwardArrow() + ' ' + typeName + (target ? ' · ' + target : '');
            return this.thumb ? link : __('image_missing') + ' · ' + link;
        },
    },
    data() {
        return { open: false };
    },
};
</script>

<style scoped>
.hb-lbl {
    display: block;
    font-size: .78rem;
    font-weight: 600;
    color: var(--ui-text);
    margin-bottom: .3rem;
}
.hb-banner-item {
    border: 1px solid var(--ui-border);
    border-radius: 10px;
    margin-bottom: .45rem;
    background: var(--ui-surface);
}
.hb-banner-item-head {
    display: flex;
    align-items: center;
    gap: .6rem;
    padding: .45rem .5rem;
    cursor: pointer;
}
.hb-item-grip { color: var(--ui-text-muted); cursor: grab; display: inline-flex; opacity: .7; }
.hb-item-grip:active { cursor: grabbing; }
.hb-item-thumb {
    flex: 0 0 64px;
    width: 64px;
    height: 36px;
    border-radius: 6px;
    overflow: hidden;
    background: var(--ui-surface-muted);
    display: grid;
    place-items: center;
}
.hb-item-thumb img { width: 100%; height: 100%; object-fit: cover; }
.hb-item-thumb.is-empty {
    border: 1.5px dashed var(--ui-border);
    font-size: 9.5px;
    font-weight: 700;
    color: var(--ui-text-muted);
}
.hb-item-meta { flex: 1; min-width: 0; line-height: 1.25; }
.hb-item-meta b { display: block; font-size: .8rem; color: var(--ui-text); }
.hb-item-meta span {
    display: block;
    font-size: .72rem;
    color: var(--ui-text-muted);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
.hb-item-seller-logo {
    width: 14px;
    height: 14px;
    border-radius: 3px;
    object-fit: cover;
    vertical-align: -2px;
    margin-inline-end: .3rem;
    border: 1px solid var(--ui-border);
}
.hb-item-meta span.is-warn { color: #EA580C !important; }
.hb-item-actions { display: flex; gap: .3rem; }
.hb-icon-btn {
    width: 28px;
    height: 28px;
    display: inline-grid;
    place-items: center;
    border: 1px solid var(--ui-border);
    border-radius: 7px;
    background: var(--ui-surface);
    color: var(--ui-text-muted);
}
.hb-icon-btn:hover, .hb-icon-btn.is-on { color: var(--theme-primary-500); border-color: var(--theme-primary-500); }
.hb-icon-btn.is-danger:hover { color: var(--theme-error-500, #dc2626); border-color: var(--theme-error-500, #dc2626); }
.hb-banner-item-body {
    padding: .7rem .75rem .75rem;
    border-top: 1px solid var(--ui-border);
}
</style>
