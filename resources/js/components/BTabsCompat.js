import { h, Fragment } from 'vue';
import { BTabs, BTab } from 'bootstrap-vue-next';
import { singleLanguage } from '../utils/languageCount';

// Registered as <b-tabs>. bootstrap-vue-next's BTabs picks the active tab once, when it mounts. Pages build their
// tabs with v-for over data that arrives later (languages from the API), so BTabs mounted with zero tabs and
// never activated one: the tab titles showed but every pane stayed empty. Re-keying on the number of tabs
// remounts it once the tabs exist, so the saved index is applied to a real tab.
//
// Language tabs: a tab list built from a list (v-for) with a single tab, while the system has only one language,
// hides its tab bar (one "English" tab says nothing); the pane shows as usual. With two or more languages the
// tabs show again.
function countTabs(nodes) {
    let n = 0;
    for (const node of nodes || []) {
        if (!node) continue;
        if (node.type === BTab) n++;
        else if (node.type === Fragment && Array.isArray(node.children)) n += countTabs(node.children);
    }
    return n;
}

/** Tabs that come from a v-for (a Fragment), as language tabs do; a hand-written single <b-tab> is left alone. */
function listTabs(nodes) {
    let n = 0;
    for (const node of nodes || []) {
        if (node && node.type === Fragment && Array.isArray(node.children)) n += countTabs(node.children);
    }
    return n;
}

export default {
    name: 'BTabsCompat',
    inheritAttrs: false,
    setup(props, { attrs, slots }) {
        return () => {
            const nodes = slots.default?.();
            const count = countTabs(nodes);
            const hideNav = count === 1 && listTabs(nodes) === 1 && singleLanguage();
            const props = { ...attrs, key: count };
            if (hideNav) props.navWrapperClass = [attrs.navWrapperClass || attrs['nav-wrapper-class'], 'd-none'];
            return h(BTabs, props, slots);
        };
    },
};
