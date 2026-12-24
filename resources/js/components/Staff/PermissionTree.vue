<template>
    <!--
        One permission editor for every panel's role dialog (admin Role/Edit.vue, seller roles).
        The parent passes the panel's permission list, already in this shape:
          groups: [{ key, label, items: [{ key, label, search?, values: { <op>: <permission value> } }] }]
        - Without `operations`: one checkbox per item (admin: each permission is one item, values: { on: id }).
        - With `operations` ([{ key, label }], e.g. View / Add / Edit / Delete): a chip per operation the item has,
          plus "All View", "All Add", ... toolbar chips (seller roles).
        - `link-view`: an item's other operations need its View (ticking one ticks View, unticking View unticks the rest).
        v-model is the array of selected permission values (ids or names, whatever the panel's API takes).
    -->
    <div class="perm-tree">
        <div class="perm-section-head">
            <h6 class="mb-0">{{ __('permission_access') }}</h6>
            <span class="figma-status-pill bg-primary">{{ selectedCount }} {{ __('selected') }}</span>
        </div>

        <!-- Toolbar: search, select every permission, per-operation columns, open / close every group -->
        <div class="perm-toolbar">
            <div v-if="searchable" class="perm-search">
                <!-- Enter must not submit the role form -->
                <search-box v-model="query" :debounce="0" :placeholder="__('search_permissions', 'Search permissions')"
                    :aria-label="__('search_permissions', 'Search permissions')" container-class="perm-search__box"
                    @keydown.enter.prevent />
                <button v-if="query" type="button" class="btn btn-sm btn-outline-secondary perm-search__clear"
                    :aria-label="__('clear_search', 'Clear search')" @click="query = ''">
                    <i class="bi bi-x" aria-hidden="true"></i>
                </button>
            </div>
            <label class="perm-toolbar__select">
                <input type="checkbox" class="form-check-input" :checked="allState === 'all'"
                    :indeterminate.prop="allState === 'some'" :disabled="!allValues.length"
                    @change="setValues(allValues, $event.target.checked)">
                <span>{{ __('select_all') }}</span>
            </label>
            <div class="d-flex align-items-center flex-wrap gap-2">
                <!-- Whole column at once: every View, every Add, ... -->
                <label v-for="op in operations" :key="op.key" class="perm-op-chip"
                    :class="{ 'is-on': columnState(op.key) === 'all' }">
                    <input class="form-check-input" type="checkbox" :checked="columnState(op.key) === 'all'"
                        :indeterminate.prop="columnState(op.key) === 'some'" :disabled="columnState(op.key) === 'none-available'"
                        @change="setValues(columnValues(op.key), $event.target.checked)">
                    <span>{{ __('all', 'All') }} {{ op.label }}</span>
                </label>
                <button type="button" class="btn btn-sm btn-outline-secondary perm-toolbar__expand"
                    :disabled="!groups.length" @click="setAllOpen(!allOpen)">
                    <i class="bi" :class="allOpen ? 'bi-arrows-collapse' : 'bi-arrows-expand'"></i>
                    {{ allOpen ? __('collapse_all') : __('expand_all') }}
                </button>
            </div>
        </div>

        <div v-if="loading" class="text-center py-4"><b-spinner small></b-spinner></div>
        <template v-else>
            <p v-if="query && !visibleGroups.length" class="perm-search__none text-muted mb-0">
                {{ __('no_permissions_match', 'No permission matches your search.') }}
            </p>
            <div class="row g-3 align-items-start">
                <div v-for="{ group, items } in visibleGroups" :key="group.key" class="col-12 col-lg-6">
                    <div class="perm-card" :class="{ 'perm-card--open': openGroups[group.key] }">
                        <!-- Header: group select-all, name, count; clicking anywhere else toggles the group -->
                        <div class="perm-card__head" role="button" tabindex="0"
                            :aria-expanded="openGroups[group.key] ? 'true' : 'false'"
                            @click="toggleGroupOpen(group.key)" @keydown.enter.prevent="toggleGroupOpen(group.key)"
                            @keydown.space.prevent="toggleGroupOpen(group.key)">
                            <input type="checkbox" class="form-check-input perm-card__select"
                                :checked="stateOf(groupValues(group)) === 'all'"
                                :indeterminate.prop="stateOf(groupValues(group)) === 'some'"
                                :aria-label="__('select_all') + ' ' + group.label"
                                @click.stop @change="setValues(groupValues(group), $event.target.checked)">
                            <span class="perm-card__title">{{ group.label }}</span>
                            <span class="perm-card__count">{{ countOf(groupValues(group)) }}/{{ groupValues(group).length }}</span>
                            <i class="bi bi-chevron-down perm-card__chevron"
                                :title="openGroups[group.key] ? __('collapse') : __('expand')"></i>
                        </div>
                        <b-collapse v-model="openGroups[group.key]">
                            <div class="perm-card__body">
                                <!-- Matrix: item name (selects the row) + its operation chips -->
                                <template v-if="operations.length">
                                    <div v-for="item in items" :key="item.key" class="perm-item">
                                        <label class="perm-item__name">
                                            <input class="form-check-input" type="checkbox" :checked="stateOf(itemValues(item)) === 'all'"
                                                :indeterminate.prop="stateOf(itemValues(item)) === 'some'"
                                                @change="setValues(itemValues(item), $event.target.checked)">
                                            <span>{{ item.label }}</span>
                                        </label>
                                        <div class="perm-item__ops">
                                            <template v-for="op in operations" :key="op.key">
                                                <label v-if="item.values[op.key] !== undefined" class="perm-op-chip"
                                                    :class="{ 'is-on': isOn(item.values[op.key]) }">
                                                    <input class="form-check-input" type="checkbox" :checked="isOn(item.values[op.key])"
                                                        @change="setValues([item.values[op.key]], $event.target.checked)">
                                                    <span>{{ op.label }}</span>
                                                </label>
                                            </template>
                                        </div>
                                    </div>
                                </template>
                                <!-- Flat: one checkbox per permission -->
                                <div v-else class="row g-2">
                                    <div v-for="item in items" :key="item.key" class="col-12 col-sm-6">
                                        <div class="form-check perm-check">
                                            <input class="form-check-input" type="checkbox" :id="uid + '_' + item.key"
                                                :checked="stateOf(itemValues(item)) === 'all'"
                                                @change="setValues(itemValues(item), $event.target.checked)">
                                            <label class="permission-label" :for="uid + '_' + item.key">{{ item.label }}</label>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </b-collapse>
                    </div>
                </div>
            </div>
        </template>
    </div>
</template>

<script>
let uidSeq = 0;

export default {
    name: 'PermissionTree',
    props: {
        modelValue: { type: Array, default: () => [] },
        groups: { type: Array, default: () => [] },
        operations: { type: Array, default: () => [] },
        linkView: { type: Boolean, default: false },
        loading: { type: Boolean, default: false },
        searchable: { type: Boolean, default: true },
    },
    emits: ['update:modelValue'],
    data() {
        uidSeq += 1;
        return {
            uid: 'perm' + uidSeq,
            query: '',
            openGroups: {}, // group key -> expanded; every group starts collapsed
        };
    },
    computed: {
        selectedSet() {
            return new Set(this.modelValue || []);
        },
        allValues() {
            const out = [];
            this.groups.forEach(g => this.groupValues(g).forEach(v => out.push(v)));
            return Array.from(new Set(out));
        },
        allState() {
            return this.stateOf(this.allValues);
        },
        selectedCount() {
            return this.countOf(this.allValues);
        },
        allOpen() {
            return this.groups.length > 0 && this.groups.every(g => this.openGroups[g.key]);
        },
        // All groups, or with a search only the matching items (a group whose own name matches keeps all of them);
        // groups with no match are hidden. The group checkbox still covers the whole group.
        visibleGroups() {
            const q = String(this.query || '').trim().toLowerCase();
            const groups = this.groups.map(group => ({ group, items: group.items || [] }));
            if (!q) return groups;
            const hit = (...texts) => texts.some(t => t !== undefined && t !== null && String(t).toLowerCase().includes(q));
            return groups
                .map(g => (hit(g.group.label, g.group.search) ? g : { ...g, items: g.items.filter(i => hit(i.label, i.search)) }))
                .filter(g => g.items.length);
        },
    },
    watch: {
        // Searching opens the groups that have a match, so the matches are visible right away.
        visibleGroups(groups) {
            if (this.query) groups.forEach(g => { this.openGroups[g.group.key] = true; });
        },
    },
    methods: {
        isOn(value) {
            return this.selectedSet.has(value);
        },
        itemValues(item) {
            return Object.values(item.values || {});
        },
        groupValues(group) {
            const out = [];
            (group.items || []).forEach(i => this.itemValues(i).forEach(v => out.push(v)));
            return Array.from(new Set(out));
        },
        columnValues(op) {
            const out = [];
            this.groups.forEach(g => (g.items || []).forEach(i => { if (i.values && i.values[op] !== undefined) out.push(i.values[op]); }));
            return out;
        },
        columnState(op) {
            return this.stateOf(this.columnValues(op));
        },
        countOf(values) {
            return values.filter(v => this.selectedSet.has(v)).length;
        },
        // 'all' | 'some' | 'none' for a list of values ('none-available' when the list is empty)
        stateOf(values) {
            if (!values.length) return 'none-available';
            const on = this.countOf(values);
            return on === 0 ? 'none' : (on === values.length ? 'all' : 'some');
        },
        setValues(values, on) {
            const set = new Set(this.modelValue || []);
            values.forEach(v => (on ? set.add(v) : set.delete(v)));
            if (this.linkView) {
                this.groups.forEach(g => (g.items || []).forEach(item => {
                    const ops = item.values || {};
                    if (ops.view === undefined) return;
                    const others = Object.keys(ops).filter(k => k !== 'view').map(k => ops[k]);
                    if (on && others.some(v => set.has(v))) set.add(ops.view);
                    if (!on && values.includes(ops.view)) others.forEach(v => set.delete(v));
                }));
            }
            this.$emit('update:modelValue', Array.from(set));
        },
        toggleGroupOpen(key) {
            this.openGroups[key] = !this.openGroups[key];
        },
        setAllOpen(open) {
            this.groups.forEach(g => { this.openGroups[g.key] = open; });
        },
    },
};
</script>

<style scoped>
.perm-section-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    margin: 4px 0 12px;
    padding-bottom: 10px;
    border-bottom: 1px solid var(--ui-border);
}

.perm-section-head h6 {
    font-size: 15px;
    font-weight: 700;
    color: var(--ui-heading);
}

.perm-toolbar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 8px;
    margin-bottom: 12px;
}

.perm-search {
    display: flex;
    align-items: center;
    gap: 6px;
    flex: 1 1 220px;
    min-width: 0;
}

.perm-search :deep(.perm-search__box) {
    flex: 1 1 auto;
    min-width: 0;
}

.perm-search__clear {
    flex: 0 0 auto;
}

.perm-search__none {
    font-size: 13px;
    margin: 4px 0 12px;
}

.perm-toolbar__select {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    margin: 0;
    font-size: 13px;
    font-weight: 600;
    color: var(--ui-heading);
    cursor: pointer;
}

.perm-toolbar__expand {
    display: inline-flex;
    align-items: center;
    gap: 6px;
}

.perm-card {
    background: var(--ui-surface);
    border: 1px solid var(--ui-border);
    border-radius: var(--ui-radius-lg);
    overflow: hidden;
}

.perm-card__head {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 10px 14px;
    background: var(--ui-surface-muted);
    cursor: pointer;
    user-select: none;
}

.perm-card--open .perm-card__head {
    border-bottom: 1px solid var(--ui-border);
}

.perm-card__head:focus-visible {
    outline: 2px solid var(--theme-primary-500);
    outline-offset: -2px;
}

.perm-card__select {
    flex-shrink: 0;
    cursor: pointer;
}

.perm-card__title {
    flex: 1;
    min-width: 0;
    font-size: 13px;
    font-weight: 700;
    color: var(--ui-heading);
}

.perm-card__count {
    flex-shrink: 0;
    font-size: 12px;
    font-weight: 600;
    color: var(--ui-text-muted);
}

.perm-card__chevron {
    flex-shrink: 0;
    font-size: 12px;
    color: var(--ui-text-muted);
    transition: transform 0.2s ease;
}

.perm-card--open .perm-card__chevron {
    transform: rotate(180deg);
}

.perm-card__body {
    padding: 12px 14px;
}

.form-check.perm-check {
    display: flex !important;
    align-items: center !important;
    flex-wrap: nowrap;
    gap: 8px;
    margin: 0;
    padding: 6px 8px !important;
    border-radius: var(--ui-radius-sm);
}

.perm-check:hover {
    background: var(--ui-primary-soft);
}

.form-check-input {
    flex-shrink: 0;
    margin-top: 0 !important;
    margin-left: 0 !important;
    margin-right: 0 !important;
}

.permission-label {
    flex: 1;
    min-width: 0;
    padding: 0;
    font-size: 13px;
    line-height: 1.3;
    color: var(--ui-text);
    word-break: break-word;
    white-space: normal;
    cursor: pointer;
}

/* One menu item per row: name (selects the row) + its operation chips */
.perm-item {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 6px 10px;
    padding: 6px 8px;
    border-radius: var(--ui-radius-sm);
}

.perm-item + .perm-item {
    border-top: 1px dashed var(--ui-border);
}

.perm-item:hover {
    background: var(--ui-primary-soft);
}

.perm-item__name {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    margin: 0;
    font-size: 13px;
    color: var(--ui-text);
    cursor: pointer;
    min-width: 0;
}

.perm-item__ops {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
    margin-inline-start: auto;
}

.perm-op-chip {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    margin: 0;
    padding: 3px 8px;
    font-size: 12px;
    font-weight: 600;
    color: var(--ui-text-muted);
    border: 1px solid var(--ui-border-strong);
    border-radius: 999px;
    background: var(--ui-surface);
    cursor: pointer;
    user-select: none;
    white-space: nowrap;
}

.perm-op-chip.is-on {
    color: var(--theme-primary-600);
    border-color: var(--theme-primary-500);
    background: var(--ui-primary-soft);
}

.perm-op-chip .form-check-input {
    width: 14px;
    height: 14px;
}

/* Checked / partial checkbox: theme colour + explicit icon (same in light and dark) */
.perm-tree input.form-check-input[type="checkbox"]:checked {
    background-color: var(--theme-primary-500) !important;
    border-color: var(--theme-primary-500) !important;
    background-repeat: no-repeat !important;
    background-position: center !important;
    background-size: 100% 100% !important;
    background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 20 20'%3e%3cpath fill='none' stroke='%23fff' stroke-linecap='round' stroke-linejoin='round' stroke-width='3' d='m6 10 3 3 6-6'/%3e%3c/svg%3e") !important;
}

.perm-tree input.form-check-input[type="checkbox"]:indeterminate {
    background-color: var(--theme-primary-500) !important;
    border-color: var(--theme-primary-500) !important;
    background-repeat: no-repeat !important;
    background-position: center !important;
    background-size: 100% 100% !important;
    background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 20 20'%3e%3cpath fill='none' stroke='%23fff' stroke-linecap='round' stroke-linejoin='round' stroke-width='3' d='M6 10h8'/%3e%3c/svg%3e") !important;
}
</style>
