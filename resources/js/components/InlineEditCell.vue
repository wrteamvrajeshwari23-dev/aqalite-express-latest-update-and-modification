<template>
    <span class="iec" :class="{ 'is-editing': editing, 'is-saving': saving }">
        <span v-if="editing" class="iec-edit">
            <input ref="input" v-model="draft" class="form-control form-control-sm iec-input" type="number"
                :min="min" :step="step" :placeholder="placeholder" :disabled="saving" :aria-label="label"
                @keydown.enter.prevent="commit" @keydown.esc.prevent="cancel" @blur="commit" />
            <span v-if="saving" class="spinner-border spinner-border-sm iec-spinner" role="status" aria-hidden="true"></span>
        </span>
        <button v-else-if="editable" type="button" class="iec-value" :title="__('click_to_edit', 'Click to edit')"
            :aria-label="(label ? label + ': ' : '') + __('click_to_edit', 'Click to edit')" @click="start">
            <span v-if="isEmpty" class="iec-placeholder">{{ placeholder || '-' }}</span>
            <span v-else>{{ prefix }}{{ display }}</span>
            <i class="bi bi-pencil iec-pen" aria-hidden="true"></i>
        </button>
        <span v-else class="iec-static">
            <span v-if="isEmpty" class="iec-placeholder">{{ placeholder || '-' }}</span>
            <span v-else>{{ prefix }}{{ display }}</span>
        </span>
    </span>
</template>

<script>
/**
 * One table cell that turns into a small number input on click.
 * Enter or leaving the field saves, Esc cancels. While saving a spinner shows; when the save fails the old value stays
 * (the parent changes its row only after `save` resolves).
 *
 * Props:
 *   value       - current value (number / string / null)
 *   save        - function(newValue) => Promise; resolve = saved, reject(message) = failed (message shown as a toast)
 *   type        - 'int' (whole numbers) or 'money' (2 decimals)
 *   allowEmpty  - an empty input saves null (e.g. "use the store default")
 *   placeholder - text shown when the value is empty
 *   editable    - false = plain text
 *   prefix      - shown before the value (e.g. currency)
 *   format      - optional function(value) => display text
 */
export default {
    name: 'InlineEditCell',
    props: {
        value: { type: [Number, String], default: null },
        save: { type: Function, required: true },
        type: { type: String, default: 'int' },
        allowEmpty: { type: Boolean, default: false },
        placeholder: { type: String, default: '' },
        editable: { type: Boolean, default: true },
        prefix: { type: String, default: '' },
        label: { type: String, default: '' },
        min: { type: [Number, String], default: 0 },
        format: { type: Function, default: null },
    },
    data() {
        return { editing: false, saving: false, draft: '' };
    },
    computed: {
        isEmpty() {
            return this.value === null || this.value === undefined || this.value === '';
        },
        step() {
            return this.type === 'money' ? '0.01' : '1';
        },
        display() {
            return this.format ? this.format(this.value) : this.value;
        },
    },
    methods: {
        start() {
            if (!this.editable || this.saving) return;
            this.draft = this.isEmpty ? '' : String(this.value);
            this.editing = true;
            this.$nextTick(() => {
                const el = this.$refs.input;
                if (el) { el.focus(); try { el.select(); } catch (e) { /* number inputs in some browsers */ } }
            });
        },
        cancel() {
            if (this.saving) return;
            this.editing = false;
        },
        // Local check before the call; the server validates again.
        validate(raw) {
            if (raw === '') {
                return this.allowEmpty ? null : __('this_field_is_required', 'This field is required.');
            }
            const n = Number(raw);
            if (!isFinite(n)) return __('enter_a_valid_number', 'Enter a valid number.');
            if (n < Number(this.min)) return __('value_must_be_0_or_more', 'The value must be 0 or more.');
            if (this.type === 'int' && Math.floor(n) !== n) return __('enter_a_whole_number', 'Enter a whole number.');
            return null;
        },
        commit() {
            if (!this.editing || this.saving) return;
            const raw = String(this.draft === null || this.draft === undefined ? '' : this.draft).trim();
            const current = this.isEmpty ? '' : String(this.value);
            if (raw === current || (raw !== '' && current !== '' && Number(raw) === Number(current))) {
                this.editing = false; // nothing changed
                return;
            }
            const error = this.validate(raw);
            if (error) {
                this.showMessage('error', error);
                this.editing = false; // roll back to the saved value
                return;
            }
            const next = raw === '' ? null : (this.type === 'int' ? parseInt(raw, 10) : Math.round(Number(raw) * 100) / 100);
            this.saving = true;
            Promise.resolve()
                .then(() => this.save(next))
                .then(() => { this.editing = false; })
                .catch((err) => {
                    const msg = typeof err === 'string' ? err
                        : (err && err.response && err.response.data && err.response.data.message) || (err && err.message) || __('update_failed');
                    this.showMessage('error', msg);
                    this.editing = false; // the old value stays
                })
                .finally(() => { this.saving = false; });
        },
    },
};
</script>

<style scoped>
.iec {
    display: inline-flex;
    align-items: center;
    max-width: 100%;
}

.iec-value {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    min-height: 30px;
    padding: 2px 8px;
    border: 1px dashed transparent;
    border-radius: var(--ui-radius-sm);
    background: transparent;
    color: var(--ui-text);
    font: inherit;
    cursor: text;
}

.iec-value:hover,
.iec-value:focus-visible {
    border-color: var(--ui-border-strong);
    background: var(--ui-surface-muted);
    outline: none;
}

.iec-value:focus-visible {
    box-shadow: 0 0 0 2px color-mix(in srgb, var(--theme-primary-500) 35%, transparent);
}

.iec-pen {
    font-size: 11px;
    color: var(--ui-text-muted);
    opacity: 0;
    transition: opacity 0.15s;
}

.iec-value:hover .iec-pen,
.iec-value:focus-visible .iec-pen {
    opacity: 1;
}

.iec-placeholder {
    color: var(--ui-text-muted);
    font-style: italic;
}

.iec-edit {
    position: relative;
    display: inline-flex;
    align-items: center;
}

.iec-input {
    width: 104px;
    min-height: 30px;
    height: 30px;
    padding-right: 26px;
    background: var(--ui-surface);
    color: var(--ui-text);
    border: 1px solid var(--theme-primary-500);
    border-radius: var(--ui-radius-sm);
}

.iec-input:focus {
    box-shadow: 0 0 0 2px color-mix(in srgb, var(--theme-primary-500) 25%, transparent);
}

.iec-spinner {
    position: absolute;
    right: 8px;
    width: 12px;
    height: 12px;
    border-width: 2px;
    color: var(--theme-primary-500);
}
</style>
