<template>
    <AppSelect size="sm" :model-value="modelValue" @update:model-value="$emit('update:modelValue', $event)"
        :options="sellers" :searchable="true" :placeholder="__('select_seller')">
        <template #option="{ option }">
            <span class="hb-seller-opt">
                <span class="hb-seller-logo">
                    <img v-if="option.image_url" :src="option.image_url" alt="" loading="lazy">
                    <Store v-else :size="12" />
                </span>
                <span class="hb-seller-name">{{ option.name }}</span>
            </span>
        </template>
        <template #singleLabel="{ option }">
            <span class="hb-seller-opt">
                <span class="hb-seller-logo">
                    <img v-if="option.image_url" :src="option.image_url" alt="">
                    <Store v-else :size="12" />
                </span>
                <span class="hb-seller-name">{{ option.name }}</span>
            </span>
        </template>
    </AppSelect>
    <p v-if="!sellers.length" class="hb-seller-empty">{{ __('no_approved_sellers_in_module', 'No approved sellers in this module.') }}</p>
</template>

<script>
import { Store } from 'lucide-vue-next';

/**
 * Seller target of a `seller` redirect: the current module's approved sellers only
 * (the list comes from /home_layouts/picker_data), searchable, with logo + store name.
 */
export default {
    name: 'SellerSelect',
    components: { Store },
    props: {
        modelValue: { type: [Number, String], default: '' },
        sellers: { type: Array, default: () => [] },
    },
    emits: ['update:modelValue'],
};
</script>

<style scoped>
.hb-seller-opt {
    display: inline-flex;
    align-items: center;
    gap: .45rem;
    min-width: 0;
    max-width: 100%;
}
.hb-seller-logo {
    flex: 0 0 22px;
    width: 22px;
    height: 22px;
    border-radius: 5px;
    overflow: hidden;
    border: 1px solid var(--ui-border);
    background: var(--ui-surface-muted);
    color: var(--ui-text-muted);
    display: inline-grid;
    place-items: center;
}
.hb-seller-logo img { width: 100%; height: 100%; object-fit: cover; }
.hb-seller-name {
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
.hb-seller-empty {
    margin: .3rem 0 0;
    font-size: .72rem;
    color: var(--ui-text-muted);
}
</style>
