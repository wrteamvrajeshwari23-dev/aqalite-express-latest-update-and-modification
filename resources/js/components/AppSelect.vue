<template>
    <div class="app-select" :class="rootClass">
        <!-- Tags only: chips + a text box inside the field, no list to pick from. -->
        <div v-if="tagsOnly" class="app-select__field app-select__field--tags" :class="{ 'is-disabled': disabled }"
            @click="focusTagInput">
            <span v-for="item in selection" :key="String(item[trackBy])" class="app-select__chip">
                <span class="app-select__chip-text">{{ item[labelKey] }}</span>
                <button v-if="canRemove" type="button" class="app-select__chip-x" :aria-label="__('remove', 'Remove')"
                    :disabled="disabled" @click.stop="remove(item)">&times;</button>
            </span>
            <input ref="tagInput" v-model="query" type="text" class="app-select__tag-input" :disabled="disabled"
                :placeholder="selection.length ? '' : (placeholder || __('press_enter_to_add', 'Type and press Enter'))"
                @keydown.enter.prevent="commitQuery" @keydown.backspace="onBackspace" @blur="commitQuery"
                @input="onQueryInput">
        </div>

        <BDropdown v-else v-model="open" :disabled="disabled" :teleport-to="teleportTarget" strategy="fixed"
            placement="bottom-start" :offset="4" :auto-close="multiple ? 'outside' : true" no-caret lazy
            :variant="null" toggle-class="app-select__field" menu-class="app-select__menu" wrapper-class="app-select__dropdown"
            :aria-label="placeholder || __('select', 'Select')" @shown="onShown" @hidden="onHidden">
            <template #button-content>
                <span class="app-select__value">
                    <template v-if="multiple && selection.length">
                        <span v-for="item in selection" :key="String(item[trackBy])" class="app-select__chip">
                            <span class="app-select__chip-text">{{ item[labelKey] }}</span>
                            <span v-if="canRemove" class="app-select__chip-x" role="button" tabindex="-1"
                                :aria-label="__('remove', 'Remove')" @click.stop.prevent="remove(item)"
                                @keydown.stop>&times;</span>
                        </span>
                    </template>
                    <span v-else-if="!multiple && selection" class="app-select__single">
                        <slot name="singleLabel" :option="selection">{{ selection[labelKey] }}</slot>
                    </span>
                    <span v-else class="app-select__placeholder">{{ placeholder || __('select', 'Select') }}</span>
                </span>
                <span class="app-select__caret" aria-hidden="true"></span>
            </template>

            <li role="presentation" class="app-select__panel" :style="panelStyle">
                <div v-if="isSearchable" class="app-select__search">
                    <input ref="search" v-model="query" type="text" class="app-select__search-input" autocomplete="off"
                        :placeholder="taggable ? (tagPlaceholder || __('press_enter_to_add', 'Type and press Enter to add')) : __('search', 'Search')"
                        @input="onQueryInput">
                </div>
                <ul ref="list" class="app-select__list" role="listbox" :aria-multiselectable="multiple || null"
                    tabindex="-1" :style="{ maxHeight: maxHeight + 'px' }">
                    <li v-for="(option, i) in filtered" :key="String(option[trackBy])" role="option"
                        class="app-select__option"
                        :class="{ 'is-active': i === active, 'is-selected': isSelected(option), 'is-disabled': option.disabled }"
                        :aria-selected="isSelected(option)" :aria-disabled="option.disabled || null"
                        @mousedown.prevent @mouseenter="active = i" @click="pick(option)">
                        <span class="app-select__option-label"><slot name="option" :option="option">{{ option[labelKey] }}</slot></span>
                        <span v-if="multiple && isSelected(option)" class="app-select__check" aria-hidden="true"></span>
                    </li>
                    <li v-if="canAddTag" class="app-select__option app-select__option--add"
                        :class="{ 'is-active': active === filtered.length }" @mousedown.prevent @click="commitQuery">
                        {{ __('press_enter_to_add', 'Press Enter to add') }}: <strong>{{ query.trim() }}</strong>
                    </li>
                    <li v-if="loading" class="app-select__note">
                        <span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>{{ __('loading', 'Loading…') }}
                    </li>
                    <li v-else-if="!filtered.length && !canAddTag" class="app-select__note">{{ __('no_records_found', 'No records found') }}</li>
                </ul>
            </li>
        </BDropdown>
    </div>
</template>

<script>
import { BDropdown } from 'bootstrap-vue-next';
import { DROPDOWN_SEARCH_MIN_ITEMS } from '../config/ui';

/**
 * Project-wide dropdown, built on Bootstrap's dropdown (bootstrap-vue-next BDropdown, positioned by floating-ui).
 * The menu is teleported out of the field's containers (into the open modal, or <body>), so it is never cut off and
 * never changes the size of anything around it; floating-ui flips it above the field when there is no room below
 * and keeps it inside the window. Callers bind plain ids (`v-model="form.zone_id"`), not option objects.
 *
 *   <AppSelect v-model="form.zone_id" :options="zones" />                 search shown when > DROPDOWN_SEARCH_MIN_ITEMS items
 *   <AppSelect v-model="status" :options="['Open', 'Closed']" />          plain values work too
 *   <AppSelect v-model="x" :options="opts" @change="reload" />            change fires after the value updates
 *   <AppSelect v-model="ids" :options="users" multiple />                 chips
 *   <AppSelect v-model="tags" :options="tagOpts" multiple taggable />     free tags (Enter, "," or ";")
 *   <AppSelect v-model="words" multiple taggable tags-only />             chips, no list
 *
 * Slots: #option="{ option }" (list rows), #singleLabel="{ option }" (chosen value of a single select).
 */
export default {
    name: 'AppSelect',
    components: { BDropdown },
    props: {
        // Plain id (single) or array of ids (multiple).
        modelValue: { type: [Number, String, Array], default: '' },
        options: { type: Array, default: () => [] },
        placeholder: { type: String, default: '' },
        // null = automatic: search only when the list has more than DROPDOWN_SEARCH_MIN_ITEMS items (config/ui.js).
        searchable: { type: Boolean, default: null },
        // Height of the option list in px (the menu also shrinks to fit the window).
        maxHeight: { type: Number, default: 300 },
        // 'sm' for compact spots (per-page pickers, table toolbars, builder panels).
        size: { type: String, default: '' },
        multiple: { type: Boolean, default: false },
        allowEmpty: { type: Boolean, default: true },
        disabled: { type: Boolean, default: false },
        // Let the user create options by typing; the typed text becomes the value (mix of ids and free strings).
        taggable: { type: Boolean, default: false },
        // Free-text chips only: no list at all.
        tagsOnly: { type: Boolean, default: false },
        tagPlaceholder: { type: String, default: '' },
        labelKey: { type: String, default: 'name' },
        trackBy: { type: String, default: 'id' },
        // false: the caller answers @search-change by fetching matches itself (options are shown unfiltered).
        internalSearch: { type: Boolean, default: true },
        loading: { type: Boolean, default: false },
    },
    // `change` fires after update:modelValue, so a page's handler already sees the new value.
    emits: ['update:modelValue', 'change', 'search-change'],
    data() {
        return {
            open: false,
            query: '',
            active: -1,
            addedOptions: [], // tags typed before the parent's option list catches up
            teleportTarget: 'body',
            fieldWidth: 0,
        };
    },
    computed: {
        rootClass() {
            const sm = this.size === 'sm' || /form-(select|control)-sm/.test(String(this.$attrs.class || ''));
            return {
                'app-select--sm': sm,
                'app-select--multiple': this.multiple,
                'is-open': this.open,
                'is-disabled': this.disabled,
            };
        },
        // Plain values ('Open', 5) become { id, name }; `disabled: true` greys an option out.
        normalizedOptions() {
            return (this.options || []).map(o => (o === null || typeof o !== 'object')
                ? { [this.trackBy]: o, [this.labelKey]: String(o) }
                : o);
        },
        mergedOptions() {
            if (this.tagsOnly) return [];
            if (!this.taggable) return this.normalizedOptions;
            const seen = new Set(this.normalizedOptions.map(o => String(o[this.trackBy])));
            return [...this.normalizedOptions, ...this.addedOptions.filter(o => !seen.has(String(o[this.trackBy])))];
        },
        isSearchable() {
            if (this.searchable === true || this.searchable === false) return this.searchable;
            if (this.taggable || this.tagsOnly || !this.internalSearch) return true;
            return this.normalizedOptions.length > DROPDOWN_SEARCH_MIN_ITEMS;
        },
        selectedIds() {
            if (this.multiple || this.tagsOnly) return (Array.isArray(this.modelValue) ? this.modelValue : []).map(String);
            const v = this.modelValue;
            return v === null || v === undefined || v === '' ? [] : [String(v)];
        },
        // Option objects for the chosen value(s); a typed tag not (yet) in the list is kept as { id: text, name: text }.
        selection() {
            const find = id => this.mergedOptions.find(o => String(o[this.trackBy]) === id)
                || ((this.taggable || this.tagsOnly) ? { [this.trackBy]: id, [this.labelKey]: id } : null);
            if (this.multiple || this.tagsOnly) return this.selectedIds.map(find).filter(Boolean);
            return this.selectedIds.length ? find(this.selectedIds[0]) : null;
        },
        filtered() {
            const q = this.query.trim().toLowerCase();
            if (!q || !this.internalSearch) return this.mergedOptions;
            return this.mergedOptions.filter(o => String(o[this.labelKey] ?? '').toLowerCase().includes(q));
        },
        canAddTag() {
            const q = this.query.trim();
            if (!this.taggable || !q) return false;
            return !this.mergedOptions.some(o => String(o[this.labelKey]).toLowerCase() === q.toLowerCase());
        },
        // The menu is never narrower than its field; long options wrap at the wider of 360px and the field.
        panelStyle() {
            if (!this.fieldWidth) return null;
            return { minWidth: this.fieldWidth + 'px', maxWidth: `min(${Math.max(360, this.fieldWidth)}px, calc(100vw - 24px))` };
        },
        canRemove() {
            return !this.disabled && (this.allowEmpty || this.selection.length > 1);
        },
    },
    beforeUnmount() {
        this.detachScroll();
        this.detachMenuKeys();
    },
    mounted() {
        // Inside a modal the menu goes into that modal (keeps its focus trap and stacking); elsewhere into <body>.
        const modal = this.$el && this.$el.closest ? this.$el.closest('.modal') : null;
        if (modal) this.teleportTarget = modal;
    },
    methods: {
        isSelected(option) {
            return this.selectedIds.includes(String(option[this.trackBy]));
        },
        emitValue(value) {
            this.$emit('update:modelValue', value);
            this.$nextTick(() => this.$emit('change', value));
        },
        // fromKey: chosen with Enter. Enter on the already-chosen option keeps it (a click on it clears it, as before).
        pick(option, fromKey = false) {
            if (!option || option.disabled) return;
            const id = option[this.trackBy];
            if (this.multiple) {
                const current = Array.isArray(this.modelValue) ? this.modelValue.slice() : [];
                const at = current.map(String).indexOf(String(id));
                if (at >= 0) {
                    if (!this.allowEmpty && current.length <= 1) return;
                    current.splice(at, 1);
                } else {
                    current.push(id);
                }
                this.emitValue(current);
                return; // multiple: stays open, keeps the search text
            }
            if (this.isSelected(option)) {
                if (this.allowEmpty && !fromKey) this.emitValue('');
            } else {
                this.emitValue(id);
            }
            this.open = false;
        },
        remove(item) {
            if (!this.canRemove) return;
            const id = String(item[this.trackBy]);
            this.emitValue((Array.isArray(this.modelValue) ? this.modelValue : []).filter(v => String(v) !== id));
        },
        onQueryInput() {
            this.active = this.filtered.length || this.canAddTag ? 0 : -1;
            // Tag fields: "," or ";" turns what was typed before it into a tag.
            if ((this.taggable || this.tagsOnly) && /[,;]/.test(this.query)) {
                const parts = this.query.split(/[,;]/);
                this.query = parts.pop();
                this.addTags(parts);
            }
            this.$emit('search-change', this.query);
        },
        commitQuery() {
            const q = this.query.trim();
            if (!q || !(this.taggable || this.tagsOnly)) return;
            this.addTags([q]);
            this.query = '';
        },
        addTags(list) {
            const values = list.map(v => String(v || '').trim()).filter(Boolean);
            if (!values.length) return;
            const current = Array.isArray(this.modelValue) ? this.modelValue.slice() : [];
            let last = null;
            values.forEach(val => {
                // An existing option with that label is picked instead of creating a duplicate.
                const existing = this.mergedOptions.find(o => String(o[this.labelKey]).toLowerCase() === val.toLowerCase());
                const id = existing ? existing[this.trackBy] : val;
                if (!existing && !this.addedOptions.some(o => String(o[this.trackBy]) === val)) {
                    this.addedOptions.push({ [this.trackBy]: val, [this.labelKey]: val });
                }
                if (!current.map(String).includes(String(id))) current.push(id);
                last = id;
            });
            this.emitValue(this.multiple || this.tagsOnly ? current : last);
        },
        onBackspace() {
            if (this.query || !this.selection.length) return;
            this.remove(this.selection[this.selection.length - 1]);
        },
        focusTagInput() {
            if (this.$refs.tagInput && !this.disabled) this.$refs.tagInput.focus();
        },
        onShown() {
            // Keys inside the open menu are handled by onPanelKey. Listened for on window in the capture phase, which runs
            // before Bootstrap's global dropdown script (bootstrap.bundle, document capture): that script grabs arrow /
            // Escape keys on any .dropdown-menu and throws on this teleported one. Keys elsewhere are left alone.
            const menu = this.$refs.list && this.$refs.list.closest('.dropdown-menu');
            if (menu && !this._menuKeys) {
                this._menuEl = menu;
                this._menuKeys = e => { if (this._menuEl && this._menuEl.contains(e.target)) this.onPanelKey(e); };
                window.addEventListener('keydown', this._menuKeys, true);
            }
            const toggle = this.$el.querySelector('.app-select__field');
            this.fieldWidth = toggle ? Math.round(toggle.getBoundingClientRect().width) : 0;
            const selectedAt = this.filtered.findIndex(o => this.isSelected(o));
            this.active = selectedAt >= 0 ? selectedAt : (this.filtered.length ? 0 : -1);
            this.$nextTick(() => {
                if (this.$refs.search) this.$refs.search.focus();
                else if (this.$refs.list) this.$refs.list.focus();
                this.scrollActiveIntoView();
                requestAnimationFrame(this.watchScroll);
            });
        },
        // The menu sits outside the field's containers and cannot follow it when a panel or modal body scrolls,
        // so it closes as soon as the field moves. Scrolling inside the list is not affected.
        watchScroll() {
            const toggle = this.$el && this.$el.querySelector && this.$el.querySelector('.app-select__field');
            if (!this.open || !toggle || this._onScroll) return;
            const top = toggle.getBoundingClientRect().top;
            this._onScroll = e => {
                if (this._menuEl && this._menuEl.contains(e.target)) return;
                if (Math.abs(toggle.getBoundingClientRect().top - top) > 4) this.open = false;
            };
            window.addEventListener('scroll', this._onScroll, true);
        },
        detachScroll() {
            if (this._onScroll) window.removeEventListener('scroll', this._onScroll, true);
            this._onScroll = null;
        },
        detachMenuKeys() {
            if (this._menuKeys) window.removeEventListener('keydown', this._menuKeys, true);
            this._menuEl = null;
            this._menuKeys = null;
        },
        onHidden() {
            this.detachScroll();
            this.detachMenuKeys();
            if (!this.multiple || this.taggable) this.query = '';
            this.active = -1;
        },
        onPanelKey(e) {
            // Handled here only (see onShown): nothing else on the page sees keys typed in the menu.
            e.stopPropagation();
            const last = this.filtered.length - (this.canAddTag ? 0 : 1);
            if (e.key === 'ArrowDown') {
                e.preventDefault();
                this.active = Math.min(last, this.active + 1);
                this.scrollActiveIntoView();
            } else if (e.key === 'ArrowUp') {
                e.preventDefault();
                this.active = Math.max(0, this.active - 1);
                this.scrollActiveIntoView();
            } else if (e.key === 'Enter') {
                e.preventDefault();
                if (this.active >= 0 && this.active < this.filtered.length) this.pick(this.filtered[this.active], true);
                else if (this.canAddTag) this.commitQuery();
            } else if (e.key === 'Escape') {
                e.preventDefault();
                this.open = false;
                const toggle = this.$el.querySelector('.app-select__field');
                if (toggle) toggle.focus();
            } else if (e.key === 'Tab') {
                this.open = false;
            }
        },
        scrollActiveIntoView() {
            this.$nextTick(() => {
                const el = this.$refs.list && this.$refs.list.querySelector('.app-select__option.is-active');
                if (el) el.scrollIntoView({ block: 'nearest' });
            });
        },
    },
};
</script>

<style>
/* ---------- Field (the dropdown toggle) ---------- */
.app-select {
    position: relative;
    width: 100%;
    min-width: 0;
    font-size: 14px;
}
/* Pages may pass .form-select / .form-control (+ -sm) on the component: size hints only, never a second box. */
.app-select:is(.form-select, .form-control, .form-select-sm, .form-control-sm) {
    padding: 0 !important;
    border: 0 !important;
    background: none !important;
    box-shadow: none !important;
    height: auto !important;
    min-height: 0 !important;
}
.app-select__dropdown { display: block; width: 100%; }
.app-select .app-select__field {
    display: flex !important;
    align-items: center;
    gap: 8px;
    width: 100%;
    min-height: 40px;
    /* Logical sides: the caret sits at the inline end (inset-inline-end), so the room for it must follow the
       reading direction too, or in Arabic (RTL) the caret is drawn over the text. */
    padding: 4px 0 !important;
    padding-inline: 12px 34px !important;
    /* Same border, radius and text size as .form-control inputs, so a select next to an input looks the same
       (a global .btn rule made the text 16px). */
    border: 1px solid var(--ui-border-strong) !important;
    border-radius: var(--ui-radius) !important;
    background: var(--ui-surface) !important;
    color: var(--ui-text) !important;
    font-size: 14px !important;
    font-weight: 400;
    text-align: start;
    line-height: 1.3;
    position: relative;
    box-shadow: none !important;
    transition: border-color .15s ease, box-shadow .15s ease;
}
.app-select .app-select__field:hover:not(:disabled):not(.is-disabled) { border-color: var(--ui-border-strong, var(--ui-border)) !important; }
.app-select .app-select__field:focus-visible,
.app-select.is-open .app-select__field,
.app-select .app-select__field--tags:focus-within {
    border-color: var(--theme-primary-500) !important;
    box-shadow: 0 0 0 3px color-mix(in srgb, var(--theme-primary-500) 18%, transparent) !important;
    outline: none;
}
.app-select .app-select__field:disabled,
.app-select .app-select__field.is-disabled { opacity: .6; cursor: not-allowed; }
/* Small: same 34px height as the other compact controls (builder steppers, inputs, table toolbars). */
.app-select--sm { font-size: 13px; }
.app-select.app-select--sm .app-select__field { min-height: 34px; padding: 3px 0 !important; padding-inline: 10px 30px !important; font-size: 13px !important; }
.app-select__value {
    flex: 1 1 auto;
    min-width: 0;
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 6px;
}
.app-select__single,
.app-select__placeholder {
    display: block;
    max-width: 100%;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
.app-select__placeholder { color: var(--ui-text-subtle); }
.app-select__caret {
    position: absolute;
    inset-inline-end: 12px;
    top: 50%;
    width: 0;
    height: 0;
    margin-top: -2px;
    border-left: 5px solid transparent;
    border-right: 5px solid transparent;
    border-top: 5px solid var(--ui-text-muted);
    transition: transform .15s ease;
    pointer-events: none;
}
.app-select.is-open .app-select__caret { transform: rotate(180deg); }

/* Chips (multiple / tags) */
.app-select__chip {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    max-width: 100%;
    padding: 2px 4px 2px 8px;
    border-radius: 6px;
    background: color-mix(in srgb, var(--theme-primary-500) 14%, var(--ui-surface));
    color: var(--ui-text);
    font-size: 12.5px;
    line-height: 1.4;
}
.app-select__chip-text { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.app-select__chip-x {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 18px;
    height: 18px;
    border: 0;
    border-radius: 4px;
    background: transparent;
    color: var(--ui-text-muted);
    font-size: 15px;
    line-height: 1;
    cursor: pointer;
}
.app-select__chip-x:hover { background: color-mix(in srgb, var(--theme-primary-500) 22%, transparent); color: var(--ui-text); }

/* Tags-only field: chips and the text box share the field */
.app-select .app-select__field--tags { cursor: text; flex-wrap: wrap; padding-inline-end: 12px !important; gap: 6px; }
.app-select__tag-input {
    flex: 1 1 80px;
    min-width: 80px;
    border: 0 !important;
    outline: none;
    background: transparent !important;
    color: var(--ui-text);
    font-size: inherit;
    padding: 2px 0;
    box-shadow: none !important;
}

/* ---------- Menu (teleported; positioned by floating-ui) ---------- */
.app-select__menu.dropdown-menu {
    z-index: 1070;
    padding: 4px;
    border: 1px solid var(--ui-border);
    border-radius: 8px;
    background: var(--ui-surface);
    box-shadow: 0 10px 28px color-mix(in srgb, #000 16%, transparent);
    max-width: calc(100vw - 16px);
    overflow: hidden;
}
.app-select__panel { list-style: none; display: flex; flex-direction: column; min-width: 160px; }
.app-select__search { padding: 4px 4px 6px; }
.app-select__search-input {
    width: 100%;
    height: 34px;
    padding: 0 10px;
    border: 1px solid var(--ui-border);
    border-radius: 6px;
    background: var(--ui-surface-muted);
    color: var(--ui-text);
    font-size: 13px;
    outline: none;
}
.app-select__search-input:focus { border-color: var(--theme-primary-500); }
.app-select__list {
    list-style: none;
    margin: 0;
    padding: 0;
    overflow-y: auto;
    overflow-x: hidden;
    outline: none;
}
.app-select__option {
    display: flex;
    align-items: center;
    gap: 8px;
    min-height: 34px;
    padding: 7px 10px;
    border-radius: 6px;
    font-size: 13px;
    line-height: 1.35;
    color: var(--ui-text);
    cursor: pointer;
    white-space: normal;
    overflow-wrap: anywhere;
}
.app-select__option-label { flex: 1 1 auto; min-width: 0; }
.app-select__option.is-active { background: color-mix(in srgb, var(--theme-primary-500) 12%, var(--ui-surface)); }
.app-select__option.is-selected { font-weight: 600; background: color-mix(in srgb, var(--theme-primary-500) 20%, var(--ui-surface)); }
.app-select__option.is-selected.is-active { background: color-mix(in srgb, var(--theme-primary-500) 26%, var(--ui-surface)); }
.app-select__option.is-disabled { opacity: .45; cursor: not-allowed; }
.app-select__option--add { color: var(--theme-primary-700); }
.app-select__check {
    flex: 0 0 auto;
    width: 6px;
    height: 11px;
    margin-inline-end: 4px;
    border: solid var(--theme-primary-600);
    border-width: 0 2px 2px 0;
    transform: rotate(45deg);
}
.app-select__note { padding: 10px; font-size: 13px; color: var(--ui-text-subtle); text-align: center; }

/* ---------- Dark theme ---------- */
body.theme-dark .app-select .app-select__field {
    background: var(--theme-neutral-900) !important;
    border-color: var(--theme-neutral-700) !important;
    color: var(--theme-neutral-100) !important;
}
body.theme-dark .app-select__caret { border-top-color: var(--theme-neutral-400); }
/* Dark: the open list is a step lighter than the cards with a clear edge and shadow, so it reads as a panel on top */
body.theme-dark .app-select__menu.dropdown-menu {
    background: var(--theme-neutral-800) !important;
    border: 1px solid var(--theme-neutral-600) !important;
    box-shadow: 0 14px 36px color-mix(in srgb, #000 55%, transparent) !important;
}
body.theme-dark .app-select__search-input {
    background: var(--theme-neutral-900);
    border-color: var(--theme-neutral-700);
    color: var(--theme-neutral-100);
}
body.theme-dark .app-select__option { color: var(--theme-neutral-100); }
body.theme-dark .app-select__option.is-active { background: var(--theme-neutral-700); }
body.theme-dark .app-select__option.is-selected { background: color-mix(in srgb, var(--theme-primary-500) 26%, var(--theme-neutral-900)); }
body.theme-dark .app-select__option--add { color: var(--theme-primary-300); }
body.theme-dark .app-select__check { border-color: var(--theme-primary-300); }
body.theme-dark .app-select__chip { background: var(--theme-neutral-700); color: var(--theme-neutral-100); }
body.theme-dark .app-select__tag-input { color: var(--theme-neutral-100); }
</style>
