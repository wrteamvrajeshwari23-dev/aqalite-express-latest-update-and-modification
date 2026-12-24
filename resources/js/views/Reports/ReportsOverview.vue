<template>
    <!-- Reports overview: every report of this panel as a card, in topic groups (admin /reports/overview,
         seller /seller/reports/overview). The report pages keep their own URLs. -->
    <div class="reports-overview">
        <page-header :title="tr('reports', 'Reports')" :home-to="seller ? '/seller/dashboard' : '/dashboard'" />
        <p class="reports-overview__intro">{{ tr('reports_overview_subtitle', 'Pick a report. Each one opens with its own date and filter options.') }}</p>

        <div class="figma-search-container reports-overview__search">
            <i class="fa fa-search" aria-hidden="true"></i>
            <input type="search" class="figma-search-input" v-model.trim="search"
                :placeholder="tr('search_reports', 'Search reports…')" :aria-label="tr('search_reports', 'Search reports…')" />
        </div>

        <section v-for="group in shownSections" :key="group.key" class="reports-overview__group"
            :aria-labelledby="'report-group-' + group.key">
            <h2 :id="'report-group-' + group.key" class="reports-overview__group-title">
                {{ group.title }} <span class="reports-overview__count">{{ group.reports.length }}</span>
            </h2>
            <div class="reports-overview__grid">
                <router-link v-for="r in group.reports" :key="r.key" :to="r.url" class="reports-overview__card">
                    <span class="reports-overview__icon" aria-hidden="true"><i :class="r.icon"></i></span>
                    <span class="reports-overview__title">{{ r.title }}</span>
                    <span class="reports-overview__desc" dir="auto">{{ r.desc }}</span>
                    <span class="reports-overview__link">
                        {{ tr('open_report', 'Open report') }}
                        <i class="fas fa-arrow-right reports-overview__arrow" aria-hidden="true"></i>
                    </span>
                </router-link>
            </div>
        </section>

        <empty-state v-if="!shownSections.length" icon="bar-chart"
            :title="search ? tr('no_report_matches', 'No report matches your search') : tr('no_reports_available', 'No reports available')"
            :text="search ? '' : tr('no_reports_available_text', 'Your role does not include any report.')" />
    </div>
</template>

<script>
import Auth from '../../Auth';
import { isSellerUser, sellerUserCan } from '../../SellerUser.js';
import { reportSections } from './reportsMenu.js';

export default {
    name: 'ReportsOverview',
    data() {
        return { search: '' };
    },
    computed: {
        seller() {
            return this.$route.path.indexOf('/seller') === 0;
        },
        sections() {
            const seller = this.seller;
            const sellerUser = seller && isSellerUser(Auth.user);
            // Same rules as the side menu: admin = the report's permission; seller owner = all; seller user = its role
            const allowed = r => seller
                ? (!sellerUser || (!r.ownerOnly && sellerUserCan(r.permission || 'sales_reports', Auth.user)))
                : !!(r.permission && this.$can(r.permission));
            return reportSections(seller ? 'seller' : 'admin', allowed);
        },
        shownSections() {
            const q = this.search.toLowerCase();
            if (!q) return this.sections;
            return this.sections
                .map(s => ({ ...s, reports: s.reports.filter(r => (r.title + ' ' + r.desc).toLowerCase().includes(q)) }))
                .filter(s => s.reports.length);
        },
    },
    methods: {
        tr(key, fallback) {
            const v = this.__(key, fallback);
            return v && v !== key ? v : fallback;
        },
    },
};
</script>

<style scoped>
.reports-overview__intro {
    margin: -4px 0 16px;
    color: var(--ui-text-muted);
    font-size: 14px;
}
.reports-overview__search {
    max-width: 360px;
    margin-bottom: 20px;
}
.reports-overview__search .figma-search-input { width: 100%; }

.reports-overview__group { margin-bottom: 28px; }
.reports-overview__group-title {
    display: flex;
    align-items: center;
    gap: 8px;
    margin: 0 0 12px;
    padding-bottom: 6px;
    border-bottom: 1px solid var(--ui-border);
    font-family: var(--ui-font);
    font-size: 12px;
    font-weight: 700;
    letter-spacing: .06em;
    text-transform: uppercase;
    color: var(--ui-text-muted);
}
.reports-overview__count {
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
    letter-spacing: 0;
}

.reports-overview__grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 16px;
}
@media (max-width: 1199.98px) { .reports-overview__grid { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
@media (max-width: 991.98px) { .reports-overview__grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
@media (max-width: 575.98px) {
    .reports-overview__grid { grid-template-columns: minmax(0, 1fr); gap: 12px; }
    .reports-overview__search { max-width: none; }
}

.reports-overview__card {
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
.reports-overview__card:hover,
.reports-overview__card:focus-visible {
    transform: translateY(-3px);
    box-shadow: var(--ui-shadow-lg);
    border-color: color-mix(in srgb, var(--theme-primary-500) 35%, var(--ui-border));
    text-decoration: none;
}
.reports-overview__card:focus-visible { outline: 2px solid var(--theme-primary-500); outline-offset: 2px; }

.reports-overview__icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 44px;
    height: 44px;
    margin-bottom: 8px;
    border-radius: var(--ui-radius-lg);
    font-size: 18px;
    background: color-mix(in srgb, var(--theme-primary-500) 12%, transparent);
    color: var(--theme-primary-600);
}
.reports-overview__title { font-size: 15px; font-weight: 700; line-height: 1.3; color: var(--ui-heading); }
.reports-overview__desc { flex: 1 1 auto; font-size: 13px; line-height: 1.45; color: var(--ui-text-muted); }
.reports-overview__link {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    margin-top: 6px;
    font-size: 13px;
    font-weight: 600;
    color: var(--theme-primary-600);
}
.reports-overview__arrow { font-size: 11px; transition: transform .18s ease; }
.reports-overview__card:hover .reports-overview__arrow { transform: translateX(3px); }
[dir="rtl"] .reports-overview__arrow { transform: scaleX(-1); }
[dir="rtl"] .reports-overview__card:hover .reports-overview__arrow { transform: scaleX(-1) translateX(3px); }

/* Dark theme: the global reset turns spans / headings / icons white; keep the hierarchy (same as SettingsHub) */
body.theme-dark .reports-overview__card { background: var(--theme-neutral-800); border-color: var(--theme-neutral-700); }
body.theme-dark .reports-overview__group-title { color: var(--ui-text-muted) !important; border-bottom-color: var(--theme-neutral-700); }
body.theme-dark .reports-overview__count { background: var(--theme-neutral-800); border-color: var(--theme-neutral-700); color: var(--ui-text-muted) !important; }
body.theme-dark .reports-overview__icon i { color: var(--theme-primary-400) !important; }
body.theme-dark .reports-overview__title { color: var(--ui-heading) !important; }
body.theme-dark .reports-overview__desc { color: var(--ui-text-muted) !important; }
body.theme-dark .reports-overview__link,
body.theme-dark .reports-overview__link i { color: var(--theme-primary-400) !important; }
</style>
