<template>
    <AppDatePicker :model-value="modelValue || ''" :display-format="format" :placeholder="placeholder" class="custom-field-date"
        @update:model-value="$emit('update:modelValue', $event)" />
</template>

<script>
import axios from 'axios';

// The store's date format (Store Settings) is fetched once and shared by every instance.
let formatPromise = null;
const loadFormat = (apiUrl) => {
    if (!formatPromise) {
        formatPromise = axios.get(apiUrl + '/custom_fields/date_format')
            .then(res => res.data.data || 'd-m-Y')
            .catch(() => 'd-m-Y');
    }
    return formatPromise;
};

// PHP date() tokens -> moment tokens
const toMomentFormat = (php) => php.replace(/d|m|M|Y/g, t => ({ d: 'DD', m: 'MM', M: 'MMM', Y: 'YYYY' }[t]));

export default {
    // value is stored as YYYY-MM-DD; only the display follows the store format
    emits: ['update:modelValue'],
    props: { modelValue: { default: '' }, placeholder: { type: String, default: '' } },
    data() {
        return { format: 'DD-MM-YYYY' };
    },
    created() {
        loadFormat(this.$apiUrl).then(f => { this.format = toMomentFormat(f); });
    },
};
</script>
