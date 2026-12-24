<template>
    <!-- Add-ons of a product before it goes into the bill. Option price = the price charged (offer price when lower);
         the regular price is shown struck through when it is higher. -->
    <pos-dialog :title="product.name" icon="bi bi-plus-square" width="520px" @close="$emit('close')">
        <div v-for="group in groups" :key="group.id" class="pad-group">
            <div class="pd-label pad-group-head">
                {{ group.name }}
                <span v-if="group.is_required" class="req">*</span>
                <small v-if="rule(group)" class="pad-rule" :class="{ 'is-full': full(group) }">{{ rule(group) }}</small>
            </div>
            <div v-for="option in group.options" :key="option.id" class="form-check">
                <input v-if="group.selection_type === 'single'" class="form-check-input" type="radio" :name="'addon-group-' + group.id"
                    :id="'addon-option-' + option.id" :checked="selections[group.id] === option.id" @click="selectSingle(group.id, option.id)">
                <input v-else class="form-check-input" type="checkbox" :id="'addon-option-' + option.id"
                    :checked="(selections[group.id] || []).includes(option.id)"
                    :disabled="full(group) && !(selections[group.id] || []).includes(option.id)"
                    @change="toggleMulti(group, option.id, $event.target.checked)">
                <label class="form-check-label" :for="'addon-option-' + option.id">
                    {{ option.name }}
                    <span v-if="Number(option.price) > 0 || Number(option.original_price) > 0" class="pad-price">
                        (+<s v-if="Number(option.original_price) > Number(option.price)">{{ $currency }}{{ $money(option.original_price) }}</s>
                        {{ $currency }}{{ $money(option.price) }})
                    </span>
                </label>
            </div>
        </div>
        <template #footer>
            <button type="button" class="pd-btn" @click="$emit('close')">{{ __('cancel') }}</button>
            <button type="button" class="pd-btn pd-primary" :disabled="!valid" @click="confirm">{{ __('add_to_cart') }}</button>
        </template>
    </pos-dialog>
</template>

<script>
import PosDialog from './PosDialog.vue';

export default {
    name: 'PosAddonDialog',
    components: { PosDialog },
    props: {
        product: { type: Object, required: true },
    },
    emits: ['confirm', 'close'],
    data() {
        const selections = {};
        (this.product.addon_groups || []).forEach(group => {
            selections[group.id] = group.selection_type === 'single' ? null : [];
        });
        return { selections };
    },
    computed: {
        groups() { return this.product.addon_groups || []; },
        /** Required groups and minimum picks are met (Add stays disabled until then). */
        valid() {
            return this.groups.every(group => {
                const n = this.picked(group).length;
                if (group.is_required && n === 0) return false;
                if (group.selection_type === 'multiple') {
                    if (group.max_select && n > group.max_select) return false;
                    if (group.is_required && group.min_select && n < group.min_select) return false;
                }
                return true;
            });
        },
    },
    methods: {
        picked(group) {
            const sel = this.selections[group.id];
            return group.selection_type === 'single' ? (sel ? [sel] : []) : (sel || []);
        },
        // Native radios never fire an event for a re-click on the selected option, so @click toggles it off by hand.
        selectSingle(groupId, optionId) {
            this.selections[groupId] = this.selections[groupId] === optionId ? null : optionId;
        },
        toggleMulti(group, optionId, checked) {
            if (checked && this.full(group)) return; // limit reached
            const current = this.selections[group.id] || [];
            this.selections[group.id] = checked ? [...current, optionId] : current.filter(id => id !== optionId);
        },
        /** "Choose up to 3", "Choose 1 to 3", "Choose at least 2" for a multiple-choice group. */
        rule(group) {
            if (group.selection_type !== 'multiple') return '';
            const min = group.is_required ? Number(group.min_select) || 0 : 0;
            const max = Number(group.max_select) || 0;
            if (min > 0 && max > 0) return min === max ? this.__('pos_addon_choose_exactly', 'Choose :n').replace(':n', max) : this.__('pos_addon_choose_range', 'Choose :min to :max').replace(':min', min).replace(':max', max);
            if (max > 0) return this.__('pos_addon_choose_up_to', 'Choose up to :n').replace(':n', max);
            if (min > 0) return this.__('pos_addon_choose_at_least', 'Choose at least :n').replace(':n', min);
            return '';
        },
        /** The group's maximum is picked: its other options are disabled. */
        full(group) {
            const max = Number(group.max_select) || 0;
            return group.selection_type === 'multiple' && max > 0 && (this.selections[group.id] || []).length >= max;
        },
        confirm() {
            if (!this.valid) return;
            const addons = [];
            this.groups.forEach(group => {
                this.picked(group).forEach(id => {
                    const option = (group.options || []).find(o => o.id === id);
                    if (option) addons.push({ id: option.id, name: option.name, price: Number(option.price) || 0 });
                });
            });
            this.$emit('confirm', addons);
        },
    },
};
</script>

<style scoped>
.pad-group { margin-bottom: 16px; }
.pad-group:last-child { margin-bottom: 0; }
.pad-group-head { flex-wrap: wrap; gap: 8px; }
.pad-rule { font-weight: 500; font-size: 12px; color: var(--ui-text-muted); }
.pad-rule.is-full { color: var(--theme-primary-600); }
.pad-price { color: var(--ui-text-muted); }
.pad-price s { margin-inline-end: 2px; }
.form-check-label { color: var(--ui-text); }
.form-check-input:disabled + .form-check-label { opacity: .5; }
</style>
