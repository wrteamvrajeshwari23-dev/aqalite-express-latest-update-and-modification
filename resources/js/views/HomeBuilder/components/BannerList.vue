<template>
    <div class="hb-banner-list">
        <draggable :list="items" :item-key="keyOf" handle=".hb-item-grip" :animation="150" tag="div" ghost-class="hb-drag-ghost">
            <template #item="{ element, index }">
                <BannerItemRow :item="element" :index="index" :count="items.length"
                    :all-products="allProducts" :all-categories="allCategories" :all-brands="allBrands" :all-pages="allPages" :all-sellers="allSellers"
                    :languages="languages" :active-lang="activeLang"
                    @remove="items.splice(index, 1)" />
            </template>
        </draggable>
        <p v-if="!items.length" class="hb-empty">{{ __('no_banners_added') }}</p>
        <button type="button" class="hb-add-row" @click="items.push(newBannerItem())">
            <Plus :size="15" /> {{ __('add_banner') }}
        </button>
    </div>
</template>

<script>
import draggable from 'vuedraggable';
import { Plus } from 'lucide-vue-next';
import BannerItemRow from './BannerItemRow.vue';
import { newBannerItem } from '../homeBuilderHelpers.js';

// Stable keys for drag & drop without writing an id into the saved banner data.
const keys = new WeakMap();
let seq = 0;

/** Banner items of a banner slider / grid banner: drag to reorder, inline edit, add. Mutates `items` in place. */
export default {
    name: 'BannerList',
    components: { draggable, Plus, BannerItemRow },
    props: {
        items: { type: Array, required: true },
        allProducts: { type: Array, default: () => [] },
        allCategories: { type: Array, default: () => [] },
        allBrands: { type: Array, default: () => [] },
        allPages: { type: Array, default: () => [] },
        allSellers: { type: Array, default: () => [] },
        languages: { type: Array, default: () => [] },
        activeLang: { type: [Number, String], default: null },
    },
    methods: {
        newBannerItem,
        keyOf(item) {
            if (!keys.has(item)) keys.set(item, 'b' + (++seq));
            return keys.get(item);
        },
    },
};
</script>

<style scoped>
.hb-empty { font-size: .78rem; color: var(--ui-text-muted); margin: 0 0 .5rem; }
.hb-add-row {
    width: 100%;
    height: 36px;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: .35rem;
    border: 1.5px dashed var(--theme-primary-500);
    border-radius: 10px;
    background: color-mix(in srgb, var(--theme-primary-500) 7%, var(--ui-surface));
    color: var(--theme-primary-600, var(--theme-primary-500));
    font-weight: 700;
    font-size: .82rem;
}
.hb-add-row:hover { background: color-mix(in srgb, var(--theme-primary-500) 13%, var(--ui-surface)); }
:deep(.hb-drag-ghost) { opacity: .45; }
</style>
