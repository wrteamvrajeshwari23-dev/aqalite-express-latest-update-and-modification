<template>
    <div class="snav">
        <!-- Menu search: finds items and sub-items; opens the matching sections while typing -->
        <div class="snav-search" role="search">
            <i class="bi bi-search snav-search-icon" aria-hidden="true"></i>
            <input ref="search" v-model="query" type="search" class="form-control snav-search-input" autocomplete="off" name="menu-search" data-lpignore="true" data-1p-ignore
                readonly @pointerdown="$event.target.readOnly = false" @focus="$event.target.readOnly = false" @blur="$event.target.readOnly = true"
                :placeholder="tr('search_menu', 'Search menu…')" :aria-label="tr('search_menu', 'Search menu…')"
                @keydown.esc="query = ''" @keydown.enter.prevent="openFirstResult">
            <button v-if="query" type="button" class="snav-search-clear" :aria-label="tr('clear', 'Clear')" @click="clearSearch">
                <i class="bi bi-x" aria-hidden="true"></i>
            </button>
        </div>

        <!-- Fold / unfold every section at once: one toggle that offers what is possible now (hidden while searching) -->
        <div v-if="!searching && shownGroups.length > 1" class="snav-tools">
            <button type="button" class="snav-tool" :aria-label="allExpanded ? tr('collapse_all', 'Collapse all') : tr('expand_all', 'Expand all')"
                @click="setAll(!allExpanded)">
                <i class="bi" :class="allExpanded ? 'bi-chevron-contract' : 'bi-chevron-expand'" aria-hidden="true"></i>
                <span>{{ allExpanded ? tr('collapse_all', 'Collapse all') : tr('expand_all', 'Expand all') }}</span>
            </button>
        </div>

        <ul class="menu">
            <template v-for="g in shownGroups" :key="g.id">
                <li class="sidebar-title snav-title" :class="{ 'is-closed': !g.expanded }">
                    <button type="button" class="snav-title-btn" :aria-expanded="String(g.expanded)" :disabled="searching"
                        @click="toggleGroup(g.id)">
                        <span class="snav-title-text">{{ g.label }}</span>
                        <!-- a folded section still shows what waits in it -->
                        <span v-if="!g.expanded && groupCount(g)" class="snav-title-badge">{{ fmt(groupCount(g)) }}</span>
                        <i v-if="!searching" class="bi bi-chevron-down snav-title-chev" aria-hidden="true"></i>
                    </button>
                </li>
                <li v-for="it in g.items" :key="g.id + ':' + it.key" class="sidebar-item"
                    :class="{ 'active': itemActive(it), 'has-sub': hasSub(it), 'open': isOpen(g, it), 'snav-folded': !g.expanded, 'is-pinned': isPinned(it) }">
                    <a v-if="hasSub(it)" href="#" class="sidebar-link" role="button" :aria-expanded="String(isOpen(g, it))"
                        :title="it.name" @click.prevent="toggleItem(g, it)">
                        <i :class="`fa fa-${it.icon}`" aria-hidden="true"></i>
                        <span class="snav-label">{{ it.name }}</span>
                        <span v-if="itemCount(it)" class="snav-badge">{{ fmt(itemCount(it)) }}</span>
                    </a>
                    <router-link v-else class="sidebar-link" :to="it.url" :title="it.name" @click="navigated">
                        <i :class="`fa fa-${it.icon}`" aria-hidden="true"></i>
                        <span class="snav-label">{{ it.name }}</span>
                        <span v-if="itemCount(it)" class="snav-badge">{{ fmt(itemCount(it)) }}</span>
                    </router-link>

                    <button v-if="!searching" type="button" class="snav-pin" :class="{ 'on': isPinned(it) }"
                        :title="isPinned(it) ? tr('unpin_menu_item', 'Unpin') : tr('pin_menu_item', 'Pin to top')"
                        :aria-label="(isPinned(it) ? tr('unpin_menu_item', 'Unpin') : tr('pin_menu_item', 'Pin to top')) + ': ' + it.name"
                        :aria-pressed="String(isPinned(it))" @click.stop="togglePin(it)">
                        <i class="bi" :class="isPinned(it) ? 'bi-star-fill' : 'bi-star'" aria-hidden="true"></i>
                    </button>

                    <ul v-if="hasSub(it)" class="submenu" :class="{ 'active': isOpen(g, it) }">
                        <li v-for="sub in shownSubs(it)" :key="sub.url" class="submenu-item" :class="{ 'active': isActive(sub.url) }">
                            <router-link :to="sub.url" @click="navigated">
                                <span class="snav-label">{{ sub.name }}</span>
                                <span v-if="subCount(sub)" class="snav-badge">{{ fmt(subCount(sub)) }}</span>
                            </router-link>
                        </li>
                    </ul>
                </li>
            </template>
            <li v-if="searching && !shownGroups.length" class="snav-empty">
                {{ tr('no_menu_match', 'Nothing in the menu matches') }} “{{ query.trim() }}”
            </li>
        </ul>
    </div>
</template>

<script>
/**
 * Side menu for the admin, seller and delivery boy panels: named sections that fold, a "Pinned" section the user fills
 * with the star on any item, a menu search, Expand all / Collapse all, one open submenu at a time, and count badges.
 *
 * Keeps the old sidebar classes (sidebar-title / sidebar-item / sidebar-link / submenu) so the existing light and dark
 * styles, RTL and the "Minimize" icon rail keep working; new parts are styled in custom-egrocer.scss ("Side menu").
 *
 * groups: [{ id, label, items: [{ key, name, icon, url | submenu: [{ name, url, badge?, tone? }], badge?, tone?,
 *            activePaths?: [url] }] }]  - already filtered by the user's permissions.
 * counts: { badgeKey: number }; every count badge is solid, in the module's theme colour.
 * Pins and folded sections are remembered per panel in localStorage.
 */
export default {
    name: 'SidebarNav',
    props: {
        groups: { type: Array, required: true },
        counts: { type: Object, default: () => ({}) },
        panel: { type: String, required: true },
        defaultPins: { type: Array, default: () => [] },
    },
    emits: ['navigate'],
    data() {
        return {
            query: '',
            openKey: '',
            closed: this.load('closed', {}),
            pins: this.load('pins', null),
        };
    },
    computed: {
        searching() {
            return this.query.trim().length > 0;
        },
        q() {
            return this.query.trim().toLowerCase();
        },
        allItems() {
            const map = {};
            this.groups.forEach(g => g.items.forEach(it => { map[it.key] = it; }));
            return map;
        },
        pinKeys() {
            return (this.pins || this.defaultPins).filter(k => this.allItems[k]);
        },
        shownGroups() {
            if (this.searching) {
                return this.groups
                    .map(g => ({ ...g, expanded: true, items: g.items.filter(it => this.matches(it)) }))
                    .filter(g => g.items.length);
            }
            const out = [];
            if (this.pinKeys.length) {
                out.push({
                    id: 'pinned', label: this.tr('menu_pinned', 'Pinned'), expanded: !this.closed.pinned,
                    items: this.pinKeys.map(k => this.allItems[k]),
                });
            }
            this.groups.forEach(g => {
                if (g.items.length) out.push({ ...g, expanded: !this.closed[g.id] });
            });
            return out;
        },
        allExpanded() {
            return this.shownGroups.every(g => g.expanded);
        },
        allCollapsed() {
            return this.shownGroups.every(g => !g.expanded) && !this.openKey;
        },
    },
    watch: {
        '$route.path': { immediate: true, handler() { this.openCurrent(); } },
        // Menus are permission filtered once login data arrives: open the current page's submenu then.
        groups() { if (!this.openKey) this.openCurrent(); },
    },
    methods: {
        // Open the submenu that holds the current page: under Pinned when it is pinned and Pinned is open,
        // else in its own section (unfolding that section).
        openCurrent() {
            const g = this.groups.find(gr => gr.items.some(it => this.subActive(it)));
            if (!g) return;
            const owner = g.items.find(it => this.subActive(it));
            if (this.pinKeys.includes(owner.key) && !this.closed.pinned) {
                this.openKey = 'pinned:' + owner.key;
                return;
            }
            this.openKey = g.id + ':' + owner.key;
            if (this.closed[g.id]) this.closed = { ...this.closed, [g.id]: false };
        },
        tr(key, fallback) {
            const t = typeof __ === 'function' ? __(key) : key;
            return t && t !== key ? t : fallback;
        },
        storageKey(what) {
            return `panel_menu_${what}_${this.panel}`;
        },
        load(what, fallback) {
            try {
                const v = JSON.parse(localStorage.getItem(this.storageKey(what)));
                return v === null || v === undefined ? fallback : v;
            } catch (e) {
                return fallback;
            }
        },
        save(what, value) {
            try { localStorage.setItem(this.storageKey(what), JSON.stringify(value)); } catch (e) { /* private mode */ }
        },
        hasSub(it) {
            return Array.isArray(it.submenu) && it.submenu.length > 0;
        },
        isActive(url) {
            return !!url && this.$route.path === url;
        },
        subActive(it) {
            return this.hasSub(it) && it.submenu.some(s => s.url && this.$route.path.indexOf(s.url) === 0);
        },
        itemActive(it) {
            if (this.hasSub(it)) return this.subActive(it);
            return this.isActive(it.url) || (it.activePaths || []).some(p => this.$route.path.indexOf(p) === 0);
        },
        isOpen(g, it) {
            if (!this.hasSub(it)) return false;
            if (this.searching) return true;
            return this.openKey === g.id + ':' + it.key;
        },
        isPinned(it) {
            return this.pinKeys.includes(it.key);
        },
        labelMatches(text) {
            return String(text || '').toLowerCase().indexOf(this.q) !== -1;
        },
        matches(it) {
            return this.labelMatches(it.name) || (this.hasSub(it) && it.submenu.some(s => this.labelMatches(s.name)));
        },
        shownSubs(it) {
            if (!this.searching || this.labelMatches(it.name)) return it.submenu;
            return it.submenu.filter(s => this.labelMatches(s.name));
        },
        subCount(sub) {
            return sub.badge ? Number(this.counts[sub.badge] || 0) : 0;
        },
        itemCount(it) {
            if (it.badge) return Number(this.counts[it.badge] || 0);
            return this.hasSub(it) ? it.submenu.reduce((n, s) => n + this.subCount(s), 0) : 0;
        },
        groupCount(g) {
            return g.items.reduce((n, it) => n + this.itemCount(it), 0);
        },
        fmt(n) {
            return n > 99 ? '99+' : String(n);
        },
        toggleItem(g, it) {
            const k = g.id + ':' + it.key;
            this.openKey = this.openKey === k ? '' : k;
        },
        toggleGroup(id) {
            this.closed = { ...this.closed, [id]: !this.closed[id] };
            this.save('closed', this.closed);
        },
        // Expand all: every section unfolded. Collapse all: every section folded and the open submenu closed.
        setAll(open) {
            const closed = {};
            if (!open) this.shownGroups.forEach(g => { closed[g.id] = true; });
            this.closed = closed;
            if (!open) this.openKey = '';
            this.save('closed', closed);
        },
        togglePin(it) {
            const list = this.pinKeys.slice();
            const at = list.indexOf(it.key);
            if (at === -1) list.push(it.key); else list.splice(at, 1);
            this.pins = list;
            this.save('pins', list);
        },
        clearSearch() {
            this.query = '';
            this.$refs.search && this.$refs.search.focus();
        },
        // Enter in the search box opens the first matching page.
        openFirstResult() {
            if (!this.searching) return;
            for (const g of this.shownGroups) {
                for (const it of g.items) {
                    const url = this.hasSub(it) ? (this.shownSubs(it)[0] || {}).url : it.url;
                    if (url) {
                        this.$router.push(url).catch(() => { });
                        this.navigated();
                        return;
                    }
                }
            }
        },
        navigated() {
            this.query = '';
            this.$emit('navigate');
        },
    },
};
</script>
