<template>
    <BDropdown v-model="open" class="saved-views" strategy="fixed" placement="bottom-end" :offset="6" no-caret lazy
        :variant="null" toggle-class="btn btn-figma-filter d-inline-flex align-items-center gap-2" menu-class="saved-views__menu"
        :aria-label="__('saved_views', 'Saved views')">
        <template #button-content>
            <i class="bi bi-bookmark"></i>
            <span>{{ activeName || __('views', 'Views') }}</span>
            <i class="bi bi-chevron-down saved-views__caret" aria-hidden="true"></i>
        </template>
        <li class="saved-views__head" role="presentation">{{ __('saved_views', 'Saved views') }}</li>
        <li v-if="!views.length" class="saved-views__empty" role="presentation">
            {{ __('saved_views_empty', 'Save the current filters to open them again with one click.') }}
        </li>
        <li v-for="view in views" :key="view.name" role="presentation" class="saved-views__row">
            <button type="button" class="dropdown-item saved-views__item" :class="{ 'is-active': view.name === activeName }"
                role="menuitem" @click="applyView(view)">
                <i class="bi bi-funnel"></i>
                <span class="saved-views__name">{{ view.name }}</span>
            </button>
            <button type="button" class="saved-views__remove" :aria-label="__('delete', 'Delete') + ' ' + view.name"
                @click.stop="remove(view)">
                <i class="bi bi-x"></i>
            </button>
        </li>
        <li role="presentation" class="saved-views__save">
            <form class="d-flex gap-2" @submit.prevent="save">
                <input v-model.trim="name" type="text" class="form-control form-control-sm" maxlength="40"
                    :placeholder="__('view_name', 'View name')" :aria-label="__('view_name', 'View name')" @click.stop>
                <button type="submit" class="btn btn-primary btn-sm text-nowrap" :disabled="!name">{{ __('save', 'Save') }}</button>
            </form>
        </li>
    </BDropdown>
</template>

<script>
import { getPref, setPref, syncPrefs } from '../utils/panelPrefs';

const MAX_VIEWS = 20;

/**
 * Saved views for a list: named sets of filters, per login (localStorage + server).
 *   <saved-views storage-key="orders" :current="currentFilters" @apply="applyFilters" />
 * `current` is a plain object of the list's filter values; `apply(filters)` gets one back when a view is picked.
 */
export default {
    name: 'SavedViews',
    props: {
        storageKey: { type: String, required: true },
        current: { type: Object, required: true },
    },
    emits: ['apply'],
    data() {
        return { open: false, name: '', views: [] };
    },
    computed: {
        prefKey() {
            return 'views:' + this.storageKey;
        },
        activeName() {
            const now = JSON.stringify(this.normalize(this.current));
            const hit = this.views.find(v => JSON.stringify(this.normalize(v.filters)) === now);
            return hit ? hit.name : '';
        },
    },
    created() {
        this.views = getPref(this.prefKey, []);
        syncPrefs([this.prefKey]).then(changed => {
            if (this.prefKey in changed) this.views = changed[this.prefKey] || [];
        });
    },
    methods: {
        normalize(filters) {
            const out = {};
            Object.keys(filters || {}).sort().forEach(k => {
                const v = filters[k];
                if (v !== '' && v !== null && v !== undefined && !(Array.isArray(v) && !v.length)) out[k] = v;
            });
            return out;
        },
        persist() {
            setPref(this.prefKey, this.views.length ? this.views : null);
        },
        save() {
            if (!this.name) return;
            const view = { name: this.name, filters: JSON.parse(JSON.stringify(this.current)) };
            this.views = [view, ...this.views.filter(v => v.name !== this.name)].slice(0, MAX_VIEWS);
            this.persist();
            this.name = '';
            this.open = false;
        },
        remove(view) {
            this.views = this.views.filter(v => v.name !== view.name);
            this.persist();
        },
        applyView(view) {
            this.open = false;
            this.$emit('apply', JSON.parse(JSON.stringify(view.filters)));
        },
    },
};
</script>

<style scoped>
.saved-views__caret { font-size: 11px; }
:deep(.saved-views__menu) {
    min-width: 260px;
    max-width: 320px;
    padding: 6px 0;
    border: 1px solid var(--ui-border);
    background: var(--ui-surface);
    box-shadow: var(--ui-shadow);
    border-radius: var(--ui-radius);
}
.saved-views__head {
    padding: 6px 14px 4px;
    font-size: 11px;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: .04em;
    color: var(--ui-text-muted);
}
.saved-views__empty { padding: 4px 14px 8px; font-size: 12px; color: var(--ui-text-muted); }
.saved-views__row { display: flex; align-items: center; padding-right: 6px; }
.saved-views__item {
    flex: 1;
    min-width: 0;
    display: flex;
    align-items: center;
    gap: 8px;
    color: var(--ui-text);
    font-size: 13px;
}
.saved-views__item.is-active { background: var(--ui-primary-soft); color: var(--theme-primary-500); }
.saved-views__name { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.saved-views__remove {
    flex: none;
    width: 26px;
    height: 26px;
    border: 1px solid transparent;
    border-radius: var(--ui-radius-sm);
    background: none;
    color: var(--ui-text-muted);
}
.saved-views__remove:hover, .saved-views__remove:focus-visible {
    border-color: var(--ui-border);
    color: var(--theme-error-500);
    outline: none;
}
.saved-views__save { margin-top: 6px; padding: 8px 12px 4px; border-top: 1px solid var(--ui-border); }
</style>
