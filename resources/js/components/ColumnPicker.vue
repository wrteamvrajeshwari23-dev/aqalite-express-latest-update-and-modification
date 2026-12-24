<template>
    <b-dropdown variant="figma-columns" no-caret lazy toggle-class="btn-figma-columns d-flex align-items-center gap-2"
        v-b-tooltip.hover :title="__('columns')">
        <template #button-content>
            <i class="fa fa-th-list"></i>
            <span>{{ __('columns') }}</span>
        </template>
        <b-dropdown-form class="column-picker p-2">
            <div v-for="field in choosable" :key="field.key" class="form-check mb-2">
                <input type="checkbox" :id="uid + '-' + field.key" :checked="!field.hidden" class="form-check-input"
                    @change="toggle(field)">
                <label class="form-check-label ms-2" :for="uid + '-' + field.key">{{ field.label }}</label>
            </div>
            <button v-if="hasHidden" type="button" class="column-picker__reset" @click="reset">
                <i class="bi bi-arrow-counterclockwise"></i> {{ __('show_all_columns', 'Show all columns') }}
            </button>
        </b-dropdown-form>
    </b-dropdown>
</template>

<script>
import { getPref, setPref, syncPrefs } from '../utils/panelPrefs';

let seq = 0;

/**
 * "Columns" dropdown for a table that remembers which columns are hidden, per login (localStorage + server).
 *   <column-picker :fields="orderFields" storage-key="orders" />
 * Works on the table's own field list (b-table / data-table fields with `key`, `label`, `hidden`): it sets `hidden` on
 * the field objects, as the order lists already did. Fields listed in `fixed` (default: select, actions) are never
 * offered. Hidden columns are applied before the first paint, then the server copy is checked in the background.
 */
export default {
    name: 'ColumnPicker',
    props: {
        fields: { type: Array, required: true },
        storageKey: { type: String, required: true },
        fixed: { type: Array, default: () => ['select', 'actions', 'action'] },
    },
    data() {
        return { uid: 'colpick-' + (++seq) };
    },
    computed: {
        prefKey() {
            return 'list:' + this.storageKey + ':hidden';
        },
        choosable() {
            return this.fields.filter(f => f && f.key && !this.fixed.includes(f.key));
        },
        hasHidden() {
            return this.choosable.some(f => f.hidden);
        },
    },
    created() {
        this.apply(getPref(this.prefKey, null));
        syncPrefs([this.prefKey]).then(changed => {
            if (this.prefKey in changed) this.apply(changed[this.prefKey]);
        });
    },
    methods: {
        apply(hiddenKeys) {
            if (!Array.isArray(hiddenKeys)) return;
            this.choosable.forEach(f => { f.hidden = hiddenKeys.includes(f.key); });
        },
        save() {
            const hidden = this.choosable.filter(f => f.hidden).map(f => f.key);
            setPref(this.prefKey, hidden.length ? hidden : null);
        },
        toggle(field) {
            field.hidden = !field.hidden;
            this.save();
        },
        reset() {
            this.choosable.forEach(f => { f.hidden = false; });
            this.save();
        },
    },
};
</script>

<style scoped>
.column-picker { min-width: 200px; max-height: 320px; overflow-y: auto; }
.column-picker__reset {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    margin-top: 4px;
    padding: 4px 0;
    border: 0;
    background: none;
    color: var(--theme-primary-500);
    font-size: 13px;
}
.column-picker__reset:hover, .column-picker__reset:focus-visible { text-decoration: underline; outline: none; }
</style>
