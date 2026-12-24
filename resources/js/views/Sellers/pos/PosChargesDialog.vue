<template>
    <!-- Extra charges of the bill (F7): name and amount per charge; edits apply only with Apply. -->
    <pos-dialog :title="__('add_additional_charges')" icon="bi bi-plus-circle" width="560px" @close="$emit('close')">
        <form id="posChargesForm" novalidate @submit.prevent="apply">
            <div v-for="(charge, index) in rows" :key="charge.key" class="pcd-row">
                <div class="pcd-row-head">
                    <span class="pd-label mb-0">{{ __('charge') }} #{{ index + 1 }}</span>
                    <button v-if="index > 0" type="button" class="pd-x" @click="remove(index)" :aria-label="__('remove', 'Remove') + ' #' + (index + 1)">
                        <i class="bi bi-trash" aria-hidden="true"></i>
                    </button>
                </div>
                <div class="pcd-fields">
                    <div>
                        <label class="pd-label" :for="'pcdName' + index">{{ __('charge_name') }} <span class="req">*</span></label>
                        <input :id="'pcdName' + index" type="text" class="form-control" :placeholder="__('enter_charge_name', 'Enter Charge Name')"
                            v-model="charge.charge_name" maxlength="191" :class="{ 'is-invalid': charge.errName }" @input="charge.errName = ''">
                        <div v-if="charge.errName" class="pd-error">{{ charge.errName }}</div>
                    </div>
                    <div>
                        <label class="pd-label" :for="'pcdAmount' + index">{{ __('amount') }} <span class="req">*</span></label>
                        <div class="input-group">
                            <span class="input-group-text">{{ $currency }}</span>
                            <input :id="'pcdAmount' + index" type="number" class="form-control" v-model="charge.amount" min="0" step="0.01"
                                :class="{ 'is-invalid': charge.errAmount }" @input="charge.errAmount = ''">
                        </div>
                        <div v-if="charge.errAmount" class="pd-error">{{ charge.errAmount }}</div>
                    </div>
                </div>
            </div>
            <button type="button" class="pd-btn w-100" @click="add">
                <i class="bi bi-plus me-1" aria-hidden="true"></i>{{ __('add_another_charge') }}
            </button>
        </form>
        <template #footer>
            <button type="button" class="pd-btn" @click="$emit('close')">{{ __('cancel') }}</button>
            <button type="button" class="pd-btn pd-danger" @click="$emit('clear')">{{ __('clear_all_charges') }}</button>
            <button type="submit" form="posChargesForm" class="pd-btn pd-primary">{{ __('apply_charges') }}</button>
        </template>
    </pos-dialog>
</template>

<script>
import PosDialog from './PosDialog.vue';

let seq = 0;
const row = (c = {}) => ({ key: 'c' + (seq += 1), charge_name: String(c.charge_name || ''), amount: c.amount === undefined ? 0 : c.amount, errName: '', errAmount: '' });

export default {
    name: 'PosChargesDialog',
    components: { PosDialog },
    props: {
        charges: { type: Array, default: () => [] },
    },
    emits: ['apply', 'clear', 'close'],
    data() {
        const rows = (this.charges || []).map(c => row(c));
        return { rows: rows.length ? rows : [row()] };
    },
    methods: {
        add() { this.rows.push(row()); },
        remove(index) { this.rows.splice(index, 1); },
        apply() {
            let bad = false;
            this.rows.forEach(c => {
                c.errName = String(c.charge_name || '').trim() ? '' : this.__('charge_name_is_required', 'Charge name is required');
                c.errAmount = Number(c.amount) > 0 ? '' : this.__('amount_must_be_greater_than_0', 'Amount must be greater than 0');
                if (c.errName || c.errAmount) bad = true;
            });
            if (bad) return;
            this.$emit('apply', this.rows.map(c => ({ charge_name: String(c.charge_name).trim(), amount: c.amount })));
        },
    },
};
</script>

<style scoped>
.pcd-row { padding-bottom: 12px; margin-bottom: 12px; border-bottom: 1px solid var(--ui-border); }
.pcd-row-head { display: flex; align-items: center; justify-content: space-between; min-height: 32px; margin-bottom: 6px; }
.pcd-row-head .pd-x { font-size: 16px; }
.pcd-row-head .pd-x:hover { color: var(--theme-error-500); }
.pcd-fields { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
.pd-btn.pd-danger { color: var(--theme-error-500); border-color: color-mix(in srgb, var(--theme-error-500) 45%, var(--ui-border-strong)); }
.pd-btn.pd-danger:hover { color: var(--theme-error-500); border-color: var(--theme-error-500); }
@media (max-width: 575.98px) { .pcd-fields { grid-template-columns: 1fr; } }
</style>
