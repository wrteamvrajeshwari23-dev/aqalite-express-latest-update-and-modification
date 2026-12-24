<template>
    <b-modal ref="json-edit-modal" :title="modal_title" @hidden="$emit('modalClose')" @hide="onHide" size="xl" scrollable
        no-close-on-backdrop no-fade static>
        <template #footer><div class="d-flex justify-content-between align-items-center flex-wrap gap-2 w-100">
            <span class="tr-editor__status" :class="{ 'is-dirty': isDirty }">
                <i :class="isDirty ? 'fas fa-circle' : 'fas fa-check-circle'" aria-hidden="true"></i>
                {{ isDirty ? __('unsaved_changes', 'Unsaved changes') : __('no_changes_yet', 'No changes yet') }}
            </span>
            <div class="d-flex gap-2">
                <b-button variant="outline-secondary" @click="hideModal">{{ __('cancel') }}</b-button>
                <b-button variant="primary" @click="saveRecord" :disabled="isLoading">{{ __('save') }}
                    <b-spinner v-if="isLoading" small :label="__('spinning', 'Spinning')"></b-spinner>
                </b-button>
            </div>
        </div></template>

        <!-- Editor / Raw JSON switch -->
        <div class="tr-editor__tabs" role="tablist">
            <button type="button" role="tab" class="tr-editor__tab" :class="{ active: mode === 'grid' }"
                :aria-selected="mode === 'grid' ? 'true' : 'false'" @click="switchMode('grid')">
                <i class="bi bi-list-ul"></i> {{ __('translations', 'Translations') }}
            </button>
            <button type="button" role="tab" class="tr-editor__tab" :class="{ active: mode === 'raw' }"
                :aria-selected="mode === 'raw' ? 'true' : 'false'" @click="switchMode('raw')">
                <i class="bi bi-code-slash"></i> {{ __('raw_json', 'Raw JSON') }}
            </button>
        </div>

        <!-- Key / value grid -->
        <div v-if="mode === 'grid'" class="tr-editor">
            <div class="tr-editor__toolbar">
                <div class="tr-editor__search">
                    <search-box v-model="search" :debounce="250" :placeholder="__('search_key_or_text', 'Search key or text...')"
                        @input="page = 1" />
                </div>
                <div class="tr-editor__filters" role="group" :aria-label="__('filter', 'Filter')">
                    <button type="button" class="tr-chip" :class="{ active: filterMode === 'all' }" @click="setFilter('all')">
                        {{ __('all', 'All') }} <span class="tr-chip__count">{{ rows.length }}</span>
                    </button>
                    <button type="button" class="tr-chip" :class="{ active: filterMode === 'missing' }" @click="setFilter('missing')"
                        :disabled="!hasReference">
                        {{ __('missing_or_untranslated', 'Missing / untranslated') }} <span class="tr-chip__count">{{ missingCount }}</span>
                    </button>
                    <button type="button" class="tr-chip" :class="{ active: filterMode === 'changed' }" @click="setFilter('changed')">
                        {{ __('changed', 'Changed') }} <span class="tr-chip__count">{{ changedCount }}</span>
                    </button>
                </div>
            </div>
            <p v-if="!hasReference" class="tr-editor__hint">
                {{ __('translations_no_reference', 'This is the default language, so there is no reference text to compare with.') }}
            </p>
            <p v-else class="tr-editor__hint">
                {{ __('translations_reference_hint', 'Grey text under each key is the default language. Missing keys are added when you fill them in.') }}
            </p>

            <div class="tr-grid" role="table" data-fv-skip>
                <div class="tr-grid__head" role="row">
                    <span role="columnheader">{{ __('key', 'Key') }}</span>
                    <span role="columnheader">{{ __('translation', 'Translation') }}</span>
                </div>
                <div v-for="row in pagedRows" :key="row.key" class="tr-grid__row" role="row"
                    :class="{ 'is-missing': isMissing(row), 'is-changed': isChanged(row) }">
                    <div class="tr-grid__key" role="cell">
                        <code class="tr-grid__code">{{ row.key }}</code>
                        <span v-if="!(row.key in original)" class="badge bg-warning tr-grid__badge">{{ __('missing', 'Missing') }}</span>
                        <div v-if="hasReference && reference[row.key] !== undefined" class="tr-grid__ref">{{ refText(row.key) }}</div>
                    </div>
                    <div class="tr-grid__value" role="cell">
                        <textarea v-if="typeof values[row.key] === 'string' || values[row.key] === undefined" class="form-control tr-grid__input"
                            :rows="rowsFor(row.key)" spellcheck="false" :aria-label="row.key"
                            :value="values[row.key] === undefined ? '' : values[row.key]"
                            :placeholder="hasReference && reference[row.key] !== undefined ? refText(row.key) : ''"
                            @input="setValue(row.key, $event.target.value)"></textarea>
                        <div v-else class="tr-grid__complex">
                            <code>{{ JSON.stringify(values[row.key]) }}</code>
                            <small class="d-block">{{ __('edit_in_raw_json', 'Edit this value in Raw JSON.') }}</small>
                        </div>
                    </div>
                </div>
                <empty-state v-if="!filteredRows.length" icon="search" compact :title="__('no_matches', 'No matches')"
                    :text="__('no_matches_text', 'Nothing matches your search or filters.')" />
            </div>
            <table-pager v-if="filteredRows.length" v-model:current-page="page" v-model:per-page="perPage"
                :total-rows="filteredRows.length" :page-options="[25, 50, 100, 200]" />
        </div>

        <!-- Raw JSON fallback (whole file) -->
        <form v-else ref="my-form" @submit.prevent="saveRecord">
            <div class="json-editor" :class="{ 'json-editor--invalid': error }">
                <div class="json-editor__head">
                    <label for="json_data" class="mb-0">{{ system_type ? system_type.name : '' }} <span class="text-danger">*</span></label>
                    <span v-if="!error && json_data" class="badge bg-success">
                        <i class="fa fa-check-circle"></i> {{ __('valid_json_format') }}
                    </span>
                    <span v-else-if="error" class="badge bg-danger">
                        <i class="fa fa-exclamation-circle"></i> {{ __('invalid_json_format', 'Invalid JSON format') }}
                    </span>
                </div>
                <!-- data-fv-skip: a whole language file, far longer than the global 5000 character text area limit -->
                <textarea data-fv-skip class="form-control json-editor__input" rows="20" spellcheck="false" v-model="json_data"
                    name="json_data" id="json_data" :class="{ 'is-invalid': error }" @input="validateJson"
                    placeholder='{"key": "value"}'></textarea>
            </div>
            <small v-if="error" class="text-danger d-block mt-2">{{ error }}</small>
        </form>
    </b-modal>
</template>

<script>
import axios from 'axios';

/**
 * Translations editor for one language file (language + system type): a key / value grid with search, the default
 * language's text under each key, a "Missing / untranslated" filter and paging (files hold ~5000 keys), plus a
 * "Raw JSON" tab for the whole file. Saves the same flat JSON object to languages/update_json as before.
 * referenceRecord: the default language's record of the same system type (Languages.vue), or null.
 */
function parseJson(value) {
    if (!value) return {};
    if (typeof value === 'object') return value;
    try {
        const parsed = JSON.parse(value);
        return parsed && typeof parsed === 'object' && !Array.isArray(parsed) ? parsed : {};
    } catch (e) {
        return null;
    }
}

export default {
    props: ['record', 'system_type', 'referenceRecord'],
    emits: ['modalClose', 'jsonSaved'],
    data: function () {
        const parsed = parseJson(this.record && this.record.json_data);
        const original = parsed || {};
        const reference = this.referenceRecord && (!this.record || this.referenceRecord.id !== this.record.id)
            ? (parseJson(this.referenceRecord.json_data) || {}) : {};
        return {
            isLoading: false,
            id: this.record ? this.record.id : null,
            system_type_id: this.record ? this.record.system_type : (this.system_type ? this.system_type.id : null),
            supported_language_id: this.record ? this.record.supported_language_id : null,
            // A file that is not valid JSON opens in the Raw JSON tab, unchanged
            mode: parsed ? 'grid' : 'raw',
            json_data: parsed ? JSON.stringify(original, null, 2) : String((this.record && this.record.json_data) || ''),
            error: null,
            original: Object.freeze({ ...original }),
            reference: Object.freeze(reference),
            values: { ...original },
            rawEdited: false,
            search: '',
            filterMode: 'all',
            page: 1,
            perPage: 50,
            closeConfirmed: false,
        };
    },
    computed: {
        modal_title: function () {
            let title = __('edit_json_data');
            if (this.system_type) {
                title += ' - ' + this.system_type.name;
            }
            return title;
        },
        hasReference() {
            return Object.keys(this.reference).length > 0;
        },
        // Every key of this file, then the default language's keys this file does not have yet
        rows() {
            const keys = Object.keys(this.values);
            const seen = new Set(keys);
            Object.keys(this.reference).forEach(k => { if (!seen.has(k)) keys.push(k); });
            return keys.map(key => ({ key }));
        },
        missingCount() {
            return this.rows.filter(r => this.isMissing(r)).length;
        },
        changedCount() {
            return this.rows.filter(r => this.isChanged(r)).length;
        },
        filteredRows() {
            const q = (this.search || '').trim().toLowerCase();
            return this.rows.filter(r => {
                if (this.filterMode === 'missing' && !this.isMissing(r)) return false;
                if (this.filterMode === 'changed' && !this.isChanged(r)) return false;
                if (!q) return true;
                const v = this.values[r.key];
                return r.key.toLowerCase().includes(q)
                    || (typeof v === 'string' && v.toLowerCase().includes(q))
                    || (this.reference[r.key] !== undefined && this.refText(r.key).toLowerCase().includes(q));
            });
        },
        pagedRows() {
            const start = (this.page - 1) * this.perPage;
            return this.filteredRows.slice(start, start + this.perPage);
        },
        isDirty() {
            return this.rawEdited || this.changedCount > 0;
        },
    },
    watch: {
        perPage() { this.page = 1; },
    },
    methods: {
        showModal() {
            this.$refs['json-edit-modal'].show()
        },
        hideModal() {
            this.$refs['json-edit-modal'].hide()
        },
        // Cancel / X / Esc with edits: ask before throwing them away
        onHide(e) {
            if (this.closeConfirmed || this.isLoading || !this.isDirty) return;
            if (e && typeof e.preventDefault === 'function') e.preventDefault();
            this.$swal.fire({
                title: __('unsaved_changes', 'Unsaved changes'),
                text: __('discard_translation_changes', 'Close without saving your translation changes?'),
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: __('leave_without_saving', 'Leave without saving'),
                cancelButtonText: __('stay_on_page', 'Stay on page'),
                confirmButtonColor: 'var(--theme-error-500)',
            }).then(r => {
                if (r.isConfirmed) {
                    this.closeConfirmed = true;
                    this.hideModal();
                }
            });
        },
        refText(key) {
            const v = this.reference[key];
            return typeof v === 'string' ? v : JSON.stringify(v);
        },
        // Empty, absent, or still the same text as the default language (when that text has letters to translate)
        isMissing(row) {
            if (!this.hasReference) return false;
            const v = this.values[row.key];
            if (v === undefined || v === null || (typeof v === 'string' && v.trim() === '')) return true;
            const ref = this.reference[row.key];
            return typeof ref === 'string' && typeof v === 'string' && /[A-Za-z]{2,}/.test(ref) && v.trim() === ref.trim();
        },
        isChanged(row) {
            const now = this.values[row.key];
            const was = this.original[row.key];
            if (was === undefined) return now !== undefined && now !== '';
            return typeof was === 'string' ? now !== was : JSON.stringify(now) !== JSON.stringify(was);
        },
        rowsFor(key) {
            const len = Math.max(String(this.values[key] ?? '').length, String(this.reference[key] ?? '').length);
            return len > 160 ? 4 : (len > 70 ? 2 : 1);
        },
        setValue(key, value) {
            this.values[key] = value;
        },
        setFilter(mode) {
            this.filterMode = mode;
            this.page = 1;
        },
        // Raw JSON <-> grid: the grid's object is written out / read back, so both show the same data.
        switchMode(mode) {
            if (mode === this.mode) return;
            if (mode === 'raw') {
                this.json_data = JSON.stringify(this.payloadObject(), null, 2);
                this.error = null;
                this.mode = 'raw';
                return;
            }
            const parsed = parseJson(this.json_data);
            if (parsed === null) {
                this.showError(__('fix_json_before_switching', 'Fix the JSON before going back to the translations list.'));
                return;
            }
            this.values = { ...parsed };
            this.mode = 'grid';
        },
        // The file as saved: this file's keys (edited), plus default-language keys filled in here.
        payloadObject() {
            const out = {};
            Object.keys(this.values).forEach(k => {
                const v = this.values[k];
                if (!(k in this.original) && (v === undefined || v === '')) return;
                out[k] = v;
            });
            return out;
        },
        validateJson() {
            this.rawEdited = true;
            if (!this.json_data || this.json_data.trim() === '') {
                this.error = null;
                return;
            }

            try {
                JSON.parse(this.json_data);
                this.error = null;
            } catch (e) {
                this.error = __('invalid_json_format', 'Invalid JSON format') + ': ' + e.message;
            }
        },
        saveRecord: function () {
            let payload;
            if (this.mode === 'raw') {
                if (!this.json_data || this.json_data.trim() === '') {
                    this.showError(__('json_data_is_required', 'JSON data is required.'));
                    return;
                }
                try {
                    payload = JSON.stringify(JSON.parse(this.json_data));
                } catch (e) {
                    this.showError(__('invalid_json_format', 'Invalid JSON format') + ': ' + e.message);
                    return;
                }
            } else {
                payload = JSON.stringify(this.payloadObject());
            }

            this.isLoading = true;
            let formData = new FormData();

            if (this.id) {
                formData.append('id', this.id);
            }

            formData.append('system_type', this.system_type_id);
            formData.append('supported_language', this.supported_language_id);
            formData.append('json_data', payload);
            formData.append('display_name', this.record ? this.record.display_name : '');
            formData.append('is_default', this.record ? this.record.is_default : 0);
            formData.append('status', this.record ? this.record.status : 1);

            let url = this.$apiUrl + '/languages/update_json';
            axios.post(url, formData).then(res => {
                let data = res.data;
                if (data.status === 1) {
                    this.closeConfirmed = true;
                    this.$eventBus.$emit('recordSaved', data.message);
                    this.hideModal();
                    this.$emit('jsonSaved');
                    this.$emit('modalClose');
                } else {
                    this.showError(data.message);
                    this.isLoading = false;
                }
            }).catch(error => {
                this.isLoading = false;
                if (error?.response?.data?.message) {
                    this.showError(error.response.data.message);
                } else if (error?.request?.statusText) {
                    this.showError(error.request.statusText);
                } else if (error.message) {
                    this.showError(error.message);
                } else {
                    this.showError(__("something_went_wrong"));
                }
            });
        }
    },
    mounted() {
        this.showModal();
    }
}
</script>

<style scoped>
.tr-editor__tabs {
    display: flex;
    gap: 4px;
    margin-bottom: 14px;
    border-bottom: 1px solid var(--ui-border);
}

.tr-editor__tab {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 8px 14px;
    border: 0;
    border-bottom: 2px solid transparent;
    margin-bottom: -1px;
    background: transparent;
    color: var(--ui-text-muted);
    font-size: 13.5px;
    font-weight: 600;
}

.tr-editor__tab:hover {
    color: var(--ui-heading);
}

.tr-editor__tab.active {
    color: var(--theme-primary-500);
    border-bottom-color: var(--theme-primary-500);
}

.tr-editor__toolbar {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 10px;
    margin-bottom: 8px;
}

.tr-editor__search {
    flex: 1 1 260px;
    min-width: 0;
}

.tr-editor__filters {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
}

.tr-chip {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 6px 12px;
    border-radius: 999px;
    border: 1px solid var(--ui-border-strong);
    background: var(--ui-surface);
    color: var(--ui-text);
    font-size: 12.5px;
    font-weight: 600;
}

.tr-chip:hover:not(:disabled) {
    border-color: var(--theme-primary-500);
}

.tr-chip.active {
    background: var(--ui-primary-soft);
    border-color: var(--theme-primary-500);
    color: var(--theme-primary-500);
}

.tr-chip:disabled {
    opacity: .55;
}

.tr-chip__count {
    padding: 0 6px;
    border-radius: 999px;
    background: var(--ui-surface-muted);
    color: var(--ui-text-muted);
    font-size: 11px;
}

.tr-editor__hint {
    margin: 0 0 10px;
    font-size: 12.5px;
    color: var(--ui-text-muted);
}

.tr-grid {
    border: 1px solid var(--ui-border);
    border-radius: var(--ui-radius-lg);
    overflow: hidden;
    background: var(--ui-surface);
}

.tr-grid__head,
.tr-grid__row {
    display: grid;
    grid-template-columns: minmax(0, 2fr) minmax(0, 3fr);
    gap: 12px;
    padding: 8px 12px;
}

.tr-grid__head {
    background: var(--ui-surface-muted);
    border-bottom: 1px solid var(--ui-border);
    font-size: 12px;
    font-weight: 700;
    color: var(--ui-heading);
    text-transform: uppercase;
    letter-spacing: .02em;
}

.tr-grid__row + .tr-grid__row {
    border-top: 1px solid var(--ui-border);
}

.tr-grid__row.is-missing {
    box-shadow: inset 3px 0 0 var(--theme-warn-500);
}

.tr-grid__row.is-changed {
    box-shadow: inset 3px 0 0 var(--theme-primary-500);
}

.tr-grid__key {
    min-width: 0;
}

.tr-grid__code {
    font-size: 12px;
    color: var(--ui-heading);
    background: transparent;
    word-break: break-all;
}

.tr-grid__badge {
    margin-inline-start: 6px;
    font-size: 10px;
}

.tr-grid__ref {
    margin-top: 4px;
    font-size: 12.5px;
    color: var(--ui-text-muted);
    white-space: pre-wrap;
    word-break: break-word;
}

.tr-grid__input {
    font-size: 13px;
    line-height: 1.5;
    min-height: 34px;
    resize: vertical;
}

.tr-grid__complex {
    font-size: 12px;
    color: var(--ui-text-muted);
    word-break: break-all;
}

.tr-editor__status {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    font-size: 13px;
    color: var(--ui-text-muted);
}

.tr-editor__status i {
    color: var(--theme-success-500);
}

.tr-editor__status.is-dirty {
    color: var(--ui-heading);
    font-weight: 600;
}

.tr-editor__status.is-dirty i {
    color: var(--theme-warn-500);
    font-size: 9px;
}

:global(body.theme-dark) .tr-editor__status span,
:global(body.theme-dark) .tr-chip__count {
    color: var(--ui-text-muted) !important;
}

@media (max-width: 767.98px) {
    .tr-grid__head {
        display: none;
    }

    .tr-grid__row {
        grid-template-columns: minmax(0, 1fr);
        gap: 6px;
    }
}

.json-editor {
    border: 1px solid var(--ui-border-strong);
    border-radius: var(--ui-radius-lg);
    background: var(--ui-surface);
    overflow: hidden;
}

.json-editor--invalid {
    border-color: var(--theme-error-500);
}

.json-editor__head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 8px;
    padding: 10px 14px;
    background: var(--ui-surface-muted);
    border-bottom: 1px solid var(--ui-border);
}

.json-editor__head label {
    font-size: 13px;
    font-weight: 600;
    color: var(--ui-heading);
}

.json-editor__input,
.json-editor__input:focus,
.json-editor__input.is-invalid {
    border: 0;
    border-radius: 0;
    box-shadow: none;
    font-size: 13px;
    line-height: 1.6;
    min-height: 360px;
    resize: vertical;
    background: var(--ui-surface);
    color: var(--ui-text);
}
</style>
