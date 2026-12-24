<template>
    <div class="settings-hub">
        <div class="page-heading">
            <div class="page-title">
                <div class="settings-hub-head">
                    <div class="settings-hub-head__text">
                        <h3>{{ __('settings') }}</h3>
                        <p class="text-subtitle mb-0">{{ tr('settings_hub_subtitle', 'Manage your store, delivery, payments, communication and system configuration.') }}</p>
                    </div>
                    <div class="settings-hub-tools">
                    <!-- Fold / unfold every group at once, like the side menu's toggle (hidden while searching) -->
                    <button v-if="!search && visibleGroups.length > 1" type="button" class="settings-hub-tool"
                        :aria-label="allExpanded ? tr('collapse_all', 'Collapse all') : tr('expand_all', 'Expand all')"
                        @click="setAll(!allExpanded)">
                        <i class="bi" :class="allExpanded ? 'bi-chevron-contract' : 'bi-chevron-expand'" aria-hidden="true"></i>
                        <span>{{ allExpanded ? tr('collapse_all', 'Collapse all') : tr('expand_all', 'Expand all') }}</span>
                    </button>
                    <button v-if="!search && customOrder" type="button" class="settings-hub-tool" @click="resetOrder"
                        :aria-label="tr('reset_order', 'Reset order')">
                        <i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i>
                        <span>{{ tr('reset_order', 'Reset order') }}</span>
                    </button>
                    <div class="figma-search-container settings-hub-search">
                        <i class="fa fa-search" aria-hidden="true"></i>
                        <input type="search" class="figma-search-input" v-model.trim="search"
                            :placeholder="tr('search_settings', 'Search settings…')"
                            :aria-label="tr('search_settings', 'Search settings…')" />
                    </div>
                    </div>
                </div>
            </div>
        </div>

        <section class="section">
            <!-- Groups and cards can be dragged into the order this login prefers (grip handles); not while searching -->
            <draggable :model-value="visibleGroups" item-key="key" handle=".settings-hub-grip--group" :animation="150"
                :disabled="!!search" ghost-class="settings-hub-ghost" :force-fallback="true" fallback-class="settings-hub-dragging" tag="div" @update:model-value="onGroupsMoved">
                <template #item="{ element: group }">
                    <div class="settings-hub-group" :class="{ 'is-collapsed': !isOpen(group) }">
                        <h6 class="settings-hub-group__title">
                            <span v-if="!search" class="settings-hub-grip settings-hub-grip--group" role="button" tabindex="-1"
                                :title="tr('drag_to_reorder', 'Drag to reorder')" :aria-label="tr('drag_to_reorder', 'Drag to reorder')">
                                <i class="bi bi-grip-vertical" aria-hidden="true"></i>
                            </span>
                            <button type="button" class="settings-hub-group__toggle" :aria-expanded="isOpen(group) ? 'true' : 'false'"
                                :aria-controls="'settings-group-' + group.key" @click="toggle(group)">
                                <span>{{ group.title }}</span>
                                <span class="settings-hub-group__count">{{ group.cards.length }}</span>
                                <i class="bi bi-chevron-down settings-hub-group__chevron" aria-hidden="true"></i>
                            </button>
                        </h6>
                        <draggable v-show="isOpen(group)" :id="'settings-group-' + group.key" class="settings-hub-grid"
                            :model-value="group.cards" item-key="key" handle=".settings-hub-grip--card" :animation="150"
                            :disabled="!!search" ghost-class="settings-hub-ghost" :force-fallback="true" fallback-class="settings-hub-dragging" tag="div"
                            @update:model-value="cards => onCardsMoved(group, cards)">
                            <template #item="{ element: card }">
                                <router-link :to="card.to" class="settings-hub-card">
                                    <span v-if="!search" class="settings-hub-grip settings-hub-grip--card" role="button" tabindex="-1"
                                        :title="tr('drag_to_reorder', 'Drag to reorder')" :aria-label="tr('drag_to_reorder', 'Drag to reorder')"
                                        @click.prevent.stop>
                                        <i class="bi bi-grip-vertical" aria-hidden="true"></i>
                                    </span>
                                    <span class="settings-hub-card__icon" aria-hidden="true">
                                        <i :class="card.icon"></i>
                                    </span>
                                    <span class="settings-hub-card__title">{{ card.title }}</span>
                                    <span class="settings-hub-card__desc" dir="auto">{{ card.desc }}</span>
                                    <span class="settings-hub-card__link">
                                        {{ tr('go_to_settings', 'Go to settings') }}
                                        <i class="fas fa-arrow-right settings-hub-card__arrow" aria-hidden="true"></i>
                                    </span>
                                </router-link>
                            </template>
                        </draggable>
                    </div>
                </template>
            </draggable>

            <div v-if="visibleGroups.length === 0" class="card">
                <div class="card-body settings-hub-empty">
                    <i class="fas fa-search" aria-hidden="true"></i>
                    <p class="mb-0">{{ tr('no_settings_found', 'No settings match your search.') }}</p>
                </div>
            </div>
        </section>
    </div>
</template>

<script>
import axios from 'axios';
import { settingsCatalog, canSeeSetting } from '../../utils/settingsCatalog.js';
import { getPref, setPref, syncPrefs } from '../../utils/panelPrefs';
import draggable from 'vuedraggable';

// Per login (panelPrefs: this browser at once, the server shortly after, so it follows the login):
//   settings_hub:collapsed  folded group keys (all open the first time)
//   settings_hub:order      { groups: [groupKey], cards: { groupKey: [cardKey] } } from dragging; new cards go last
const FOLD_PREF = 'settings_hub:collapsed';
const ORDER_PREF = 'settings_hub:order';
const asList = v => (Array.isArray(v) ? v : []);
const sortBy = (items, keys) => {
    const pos = new Map(asList(keys).map((k, i) => [k, i]));
    return [...items].sort((a, b) => (pos.has(a.key) ? pos.get(a.key) : 1e6) - (pos.has(b.key) ? pos.get(b.key) : 1e6));
};
const emptyOrder = () => ({ groups: [], cards: {} });
// Settings hub: one grouped grid of every setting page.
// Card list mirrors the sidebar entries that used to live in the "System" / "Web Settings"
// submenus (plus Theme / Delivery settings and the policy pages) with the same url and the same
// visibility check as the sidebar (sub.role ? $role('Super Admin') : sub.permission && $can(sub.permission)).
// Store Settings sections open /store_settings?section=<key>.
export default {
    name: 'SettingsHub',
    components: { draggable },
    data() {
        return {
            search: '',
            clearingCache: false,
            collapsed: asList(getPref(FOLD_PREF, [])),
            order: { ...emptyOrder(), ...(getPref(ORDER_PREF, null) || {}) },
        };
    },
    created() {
        // Another browser may have a newer order or fold state for this login.
        syncPrefs([FOLD_PREF, ORDER_PREF]).then(changed => {
            if (FOLD_PREF in changed) this.collapsed = asList(changed[FOLD_PREF]);
            if (ORDER_PREF in changed) this.order = { ...emptyOrder(), ...(changed[ORDER_PREF] || {}) };
        });
    },
    watch: {
        // The "Clear System Cache" card (and the command palette entry) open ?action=clear_cache
        '$route.query.action': {
            immediate: true,
            handler(action) {
                if (action === 'clear_cache') {
                    this.confirmClearCache();
                }
            },
        },
    },
    computed: {
        catalog() {
            return settingsCatalog(this);
        },
        visibleGroups() {
            const q = this.search.toLowerCase();
            const cardOrder = this.order.cards || {};
            return sortBy(this.catalog, this.order.groups)
                .map(group => ({
                    ...group,
                    cards: sortBy(group.cards, cardOrder[group.key]).filter(card => this.canSee(card) && (!q
                        || String(card.title).toLowerCase().includes(q)
                        || String(card.desc).toLowerCase().includes(q))),
                }))
                .filter(group => group.cards.length > 0);
        },
        customOrder() {
            return asList(this.order.groups).length > 0 || Object.keys(this.order.cards || {}).length > 0;
        },
        allExpanded() {
            return this.visibleGroups.every(g => !this.collapsed.includes(g.key));
        },
    },
    methods: {
        // While searching every matching group is open, so no match hides in a folded group.
        isOpen(group) {
            return !!this.search || !this.collapsed.includes(group.key);
        },
        toggle(group) {
            if (this.search) return;
            this.collapsed = this.collapsed.includes(group.key)
                ? this.collapsed.filter(k => k !== group.key)
                : [...this.collapsed, group.key];
            this.saveFolded();
        },
        setAll(open) {
            this.collapsed = open ? [] : this.visibleGroups.map(g => g.key);
            this.saveFolded();
        },
        saveFolded() {
            setPref(FOLD_PREF, this.collapsed);
        },
        onGroupsMoved(groups) {
            // Groups this user cannot see keep their place after the visible ones.
            const shown = groups.map(g => g.key);
            const rest = sortBy(this.catalog, this.order.groups).map(g => g.key).filter(k => !shown.includes(k));
            this.order = { ...this.order, groups: [...shown, ...rest] };
            setPref(ORDER_PREF, this.order);
        },
        onCardsMoved(group, cards) {
            const shown = cards.map(c => c.key);
            const all = this.catalog.find(g => g.key === group.key);
            const rest = all ? sortBy(all.cards, (this.order.cards || {})[group.key]).map(c => c.key).filter(k => !shown.includes(k)) : [];
            this.order = { ...this.order, cards: { ...(this.order.cards || {}), [group.key]: [...shown, ...rest] } };
            setPref(ORDER_PREF, this.order);
        },
        resetOrder() {
            this.order = emptyOrder();
            setPref(ORDER_PREF, null);
        },
        // Same request as the header's "Clear Cache" button (GET /clear), behind a confirmation.
        confirmClearCache() {
            const { action, ...query } = this.$route.query;
            this.$router.replace({ query }).catch(() => { });
            if (this.clearingCache || !this.$can('manage_store_settings')) {
                return;
            }
            this.$swal.fire({
                title: this.tr('clear_system_cache', 'Clear System Cache'),
                text: this.tr('clear_system_cache_confirm', 'Clear cached settings, translations, config, routes and views? The next page loads may be a little slower.'),
                icon: 'question',
                showCancelButton: true,
                confirmButtonText: this.tr('clear_cache', 'Clear Cache'),
                cancelButtonText: this.tr('cancel', 'Cancel'),
            }).then(result => {
                if (!result.isConfirmed) {
                    return;
                }
                this.clearingCache = true;
                axios.post(this.$apiUrl + '/clear')
                    .then(response => {
                        if (response.data.status === 1) {
                            this.showMessage('success', response.data.message);
                            setTimeout(() => window.location.reload(), 1500);
                        } else {
                            this.showError(response.data.message);
                        }
                    })
                    .catch(error => this.showError(error?.response?.data?.message || error.message))
                    .finally(() => { this.clearingCache = false; });
            });
        },
        // __() returns the key itself when a translation is missing - fall back to English text.
        tr(key, fallback) {
            const v = this.__(key);
            return v && v !== key ? v : fallback;
        },
        // Same visibility rule the sidebar uses for its sub-entries.
        canSee(card) {
            return canSeeSetting(this, card);
        },
    },
};
</script>

<style scoped>
.settings-hub-head {
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    gap: 16px;
    flex-wrap: wrap;
}
.settings-hub-head__text {
    min-width: 0;
}
.settings-hub-tools {
    display: flex;
    align-items: center;
    gap: 10px;
    flex: 0 1 auto;
    min-width: 0;
}
.settings-hub-search {
    flex: 0 1 320px;
    min-width: 220px;
}
/* Same pill as the side menu's Expand all / Collapse all toggle */
.settings-hub-tool {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    height: 38px; /* same height as the search box beside it */
    padding: 0 14px;
    border: 1px solid var(--ui-border);
    border-radius: 999px;
    background: var(--ui-surface);
    color: var(--ui-text-muted);
    font-family: var(--ui-font);
    font-size: 12px;
    font-weight: 500;
    line-height: 1;
    white-space: nowrap;
    transition: color .15s ease, border-color .15s ease, background-color .15s ease;
}
.settings-hub-tool i { font-size: 12px; line-height: 1; display: inline-flex; }
.settings-hub-tool:hover {
    border-color: var(--theme-primary-500);
    background: var(--ui-surface-muted);
    color: var(--theme-primary-600);
}
.settings-hub-tool:focus-visible { outline: 2px solid var(--theme-primary-500); outline-offset: 2px; }
body.theme-dark .settings-hub-tool { background: var(--theme-neutral-800); border-color: var(--theme-neutral-700); }
body.theme-dark .settings-hub-tool,
body.theme-dark .settings-hub-tool span,
body.theme-dark .settings-hub-tool i { color: var(--ui-text-muted) !important; }
body.theme-dark .settings-hub-tool:hover,
body.theme-dark .settings-hub-tool:hover span,
body.theme-dark .settings-hub-tool:hover i { color: var(--theme-primary-400) !important; border-color: var(--theme-primary-500); }
.settings-hub-search .figma-search-input {
    width: 100%;
}

.settings-hub-group {
    margin-bottom: 28px;
}
.settings-hub-group.is-collapsed {
    margin-bottom: 10px;
}
/* Group title is the fold button: whole row clickable, chevron turns when folded */
.settings-hub-group__toggle {
    display: flex;
    align-items: center;
    gap: 8px;
    width: 100%;
    padding: 6px 0;
    border: 0;
    border-bottom: 1px solid var(--ui-border);
    background: transparent;
    color: inherit;
    font: inherit;
    letter-spacing: inherit;
    text-transform: inherit;
    text-align: start;
    cursor: pointer;
}
.settings-hub-group__toggle:hover,
.settings-hub-group__toggle:hover span { color: var(--theme-primary-600); }
.settings-hub-group__toggle:focus-visible { outline: 2px solid var(--theme-primary-500); outline-offset: 2px; border-radius: 4px; }
.settings-hub-group__count {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 20px;
    height: 18px;
    padding: 0 6px;
    border-radius: 999px;
    background: var(--ui-surface-muted);
    border: 1px solid var(--ui-border);
    font-size: 11px;
    font-weight: 600;
    letter-spacing: 0;
}
.settings-hub-group__chevron {
    margin-inline-start: auto;
    font-size: 13px;
    transition: transform .18s ease;
}
.is-collapsed .settings-hub-group__chevron { transform: rotate(-90deg); }
[dir="rtl"] .is-collapsed .settings-hub-group__chevron { transform: rotate(90deg); }
body.theme-dark .settings-hub-group__toggle { border-bottom-color: var(--theme-neutral-700); }
body.theme-dark .settings-hub-group__toggle span,
body.theme-dark .settings-hub-group__toggle i { color: var(--ui-text-muted) !important; }
body.theme-dark .settings-hub-group__toggle:hover span,
body.theme-dark .settings-hub-group__toggle:hover i { color: var(--theme-primary-400) !important; }
body.theme-dark .settings-hub-group__count { background: var(--theme-neutral-800); border-color: var(--theme-neutral-700); }
.settings-hub-group__title {
    display: flex;
    align-items: center;
    gap: 4px;
    font-family: var(--ui-font);
    font-size: 12px;
    font-weight: 700;
    letter-spacing: .06em;
    text-transform: uppercase;
    color: var(--ui-text-muted);
    margin: 0 0 12px;
}
.is-collapsed .settings-hub-group__title { margin-bottom: 0; }

/* Drag to reorder: grip handles (group row, and top corner of a card on hover / keyboard focus) */
.settings-hub-grip {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 22px;
    height: 26px;
    border-radius: 6px;
    color: var(--ui-text-subtle);
    cursor: grab;
    flex: 0 0 auto;
    touch-action: none;
}
.settings-hub-grip:hover { color: var(--theme-primary-600); background: var(--ui-surface-muted); }
.settings-hub-grip:active { cursor: grabbing; }
.settings-hub-grip i { font-size: 15px; line-height: 1; }
.settings-hub-grip--card {
    position: absolute;
    top: 10px;
    inset-inline-end: 10px;
    opacity: 0;
    transition: opacity .15s ease;
}
.settings-hub-card:hover .settings-hub-grip--card,
.settings-hub-card:focus-within .settings-hub-grip--card { opacity: 1; }
@media (hover: none) { .settings-hub-grip--card { opacity: 1; } }
.settings-hub-ghost { opacity: .45; }
.settings-hub-dragging { opacity: .9; box-shadow: var(--ui-shadow-lg); }
.settings-hub-ghost.settings-hub-card { border-style: dashed; border-color: var(--theme-primary-500); }
body.theme-dark .settings-hub-grip,
body.theme-dark .settings-hub-grip i { color: var(--ui-text-subtle) !important; }
body.theme-dark .settings-hub-grip:hover,
body.theme-dark .settings-hub-grip:hover i { color: var(--theme-primary-400) !important; background: var(--theme-neutral-700); }
body.theme-dark .settings-hub-group__title {
    color: var(--ui-text-muted) !important; /* beats the global dark-mode heading colour reset */
}

.settings-hub-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 16px;
}
@media (max-width: 1199.98px) {
    .settings-hub-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); }
}
@media (max-width: 991.98px) {
    .settings-hub-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}
@media (max-width: 575.98px) {
    .settings-hub-grid { grid-template-columns: minmax(0, 1fr); gap: 12px; }
    #main .settings-hub-search { flex: 1 1 100%; min-width: 0; max-width: none; }
    .settings-hub-tools { flex: 1 1 100%; }
}

.settings-hub-card {
    position: relative;
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    gap: 6px;
    height: 100%;
    padding: 18px;
    background: var(--ui-surface);
    border: 1px solid var(--ui-border);
    border-radius: var(--ui-radius-lg);
    box-shadow: var(--ui-shadow);
    font-family: var(--ui-font);
    text-decoration: none;
    text-align: start;
    transition: transform .18s ease, box-shadow .18s ease, border-color .18s ease;
}
.settings-hub-card:hover,
.settings-hub-card:focus-visible {
    transform: translateY(-3px);
    box-shadow: var(--ui-shadow-lg);
    border-color: color-mix(in srgb, var(--theme-primary-500) 35%, var(--ui-border));
    text-decoration: none;
}
.settings-hub-card:focus-visible {
    outline: 2px solid var(--theme-primary-500);
    outline-offset: 2px;
}
body.theme-dark .settings-hub-card {
    background: var(--theme-neutral-800);
    border-color: var(--theme-neutral-700);
}

.settings-hub-card__icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 44px;
    height: 44px;
    border-radius: var(--ui-radius-lg);
    margin-bottom: 8px;
    font-size: 18px;
    flex: 0 0 auto;
    background: color-mix(in srgb, var(--theme-primary-500) 12%, transparent);
    color: var(--theme-primary-600);
}
body.theme-dark .settings-hub-card__icon i {
    color: var(--theme-primary-400) !important; /* global dark reset would turn the icon white */
}

.settings-hub-card__title {
    font-size: 15px;
    font-weight: 700;
    line-height: 1.3;
    color: var(--ui-heading);
}
.settings-hub-card__desc {
    font-size: 13px;
    font-weight: 400;
    line-height: 1.45;
    color: var(--ui-text-muted);
    flex: 1 1 auto;
}
.settings-hub-card__link {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    margin-top: 6px;
    font-size: 13px;
    font-weight: 600;
    color: var(--theme-primary-600);
}
.settings-hub-card__arrow {
    font-size: 11px;
    transition: transform .18s ease;
}
.settings-hub-card:hover .settings-hub-card__arrow {
    transform: translateX(3px);
}
[dir="rtl"] .settings-hub-card__arrow,
.rtl .settings-hub-card__arrow {
    transform: scaleX(-1);
}
[dir="rtl"] .settings-hub-card:hover .settings-hub-card__arrow,
.rtl .settings-hub-card:hover .settings-hub-card__arrow {
    transform: scaleX(-1) translateX(3px);
}
/* Global dark-mode reset forces light text on every span - keep the card's text hierarchy */
body.theme-dark .settings-hub-card__title { color: var(--ui-heading) !important; }
body.theme-dark .settings-hub-card__desc { color: var(--ui-text-muted) !important; }
body.theme-dark .settings-hub-card__link,
body.theme-dark .settings-hub-card__link i { color: var(--theme-primary-400) !important; }

.settings-hub-empty {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 8px;
    padding: 40px 16px !important;
    color: var(--ui-text-muted);
    text-align: center;
}
.settings-hub-empty i {
    font-size: 24px;
    color: var(--ui-text-subtle);
}
body.theme-dark .settings-hub-empty p { color: var(--ui-text-muted) !important; }
</style>
