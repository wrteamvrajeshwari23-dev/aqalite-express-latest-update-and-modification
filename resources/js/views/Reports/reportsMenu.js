/**
 * One list of every report page per panel, in topic groups (the order of REPORT_GROUP_ORDER in reportConfig.js,
 * then Point of sale and Scheduled). Used by:
 *  - the sidebar Reports menu (admin TheContainer, seller TheContainerSeller): reportsSidebarItems(panel)
 *  - the Reports overview page with grouped cards (ReportsOverview.vue): reportSections(panel)
 *
 * The older list pages (/sales_reports, /product_sales_reports) are named "(detailed)" so they no longer read like
 * duplicates of the Sales report / Product performance reports. Every existing URL stays as it was.
 *
 * Entry: { key, url, permission, ownerOnly?, icon, title, desc, group }
 */
import { REPORTS, REPORT_GROUP_ORDER, FALLBACK_LABELS } from './reportConfig.js';

function tr(key, fallback) {
    const v = window.__ ? window.__(key, fallback) : fallback;
    return v && v !== key ? v : (fallback || FALLBACK_LABELS[key] || key);
}

const GROUP_LABELS = {
    sales: ['report_group_sales', 'Sales & orders'],
    catalog: ['report_group_catalog', 'Products & stock'],
    people: ['report_group_people', 'Customers & delivery'],
    marketing: ['report_group_marketing', 'Marketing'],
    tax: ['report_group_tax', 'Tax'],
    pos: ['report_group_pos', 'Point of sale'],
    scheduled: ['report_group_scheduled', 'Scheduled e-mails'],
};
const GROUP_ORDER = [...REPORT_GROUP_ORDER, 'pos', 'scheduled'];

/** The pages that are not ReportPage reports, per panel. */
function extraReports(panel) {
    const seller = panel === 'seller';
    const p = seller ? '/seller' : '';
    const list = [
        {
            key: 'sales_detailed', group: 'sales', url: p + '/sales_reports', permission: 'sales_reports', icon: 'fas fa-list-alt',
            title: tr('sales_detailed', 'Sales (detailed)'),
            desc: tr('sales_detailed_desc', 'Every sold order item with tax, cost and margin.'),
        },
        {
            key: 'product_sales_detailed', group: 'catalog', url: p + '/product_sales_reports', permission: 'product_sales_reports', icon: 'fas fa-boxes',
            title: tr('product_sales_detailed', 'Product sales (detailed)'),
            desc: tr('product_sales_detailed_desc', 'Units sold and amount per product variant.'),
        },
        {
            key: 'scheduled', group: 'scheduled', url: p + '/scheduled_reports', permission: 'sales_reports', icon: 'fas fa-envelope-open-text',
            title: tr('scheduled_reports', 'Scheduled reports'),
            desc: tr('scheduled_reports_desc', 'Reports e-mailed to you daily, weekly or monthly.'),
        },
    ];
    if (seller) {
        list.push(
            {
                key: 'pos', group: 'pos', url: '/seller/pos_reports', permission: 'seller_pos_report', icon: 'fas fa-cash-register',
                title: tr('pos_reports', 'POS reports'), desc: tr('pos_reports_desc', 'Point of sale takings by day and payment method.'),
            },
            {
                key: 'pos_returns', group: 'pos', url: '/seller/pos_returns_report', permission: 'seller_pos_report', icon: 'fas fa-undo',
                title: tr('pos_returns_report', 'POS returns report'), desc: tr('pos_returns_report_desc', 'Items returned at the counter and the refunds.'),
            },
            {
                key: 'pos_users', group: 'pos', url: '/seller/pos_user_reports', ownerOnly: true, icon: 'fas fa-user-tag',
                title: tr('pos_sales_by_user', 'POS sales by user'), desc: tr('pos_sales_by_user_desc', 'Counter sales per seller user.'),
            },
        );
    } else {
        list.push({
            key: 'commission', group: 'sales', url: '/commission_reports', permission: 'commission_reports', icon: 'fas fa-percent',
            title: tr('commission_reports', 'Commission reports'), desc: tr('commission_reports_desc', 'Commission earned on each seller order item.'),
        });
    }
    return list;
}

/** Every report of the panel ('admin' | 'seller'), in group order. */
export function allReports(panel) {
    const seller = panel === 'seller';
    const base = seller ? '/seller/reports' : '/reports';
    const fromConfig = Object.entries(REPORTS).map(([type, r]) => ({
        key: type, group: r.group, url: base + '/' + type, icon: r.icon,
        // Admin: one permission per report (report_<type>); seller panel: sales_reports
        permission: seller ? 'sales_reports' : 'report_' + type,
        title: tr(r.title, FALLBACK_LABELS[r.title]), desc: tr(r.subtitle, FALLBACK_LABELS[r.subtitle]),
    }));
    const all = [...fromConfig, ...extraReports(panel)];
    return GROUP_ORDER.flatMap(g => all.filter(r => r.group === g));
}

/** Overview URL (the grouped cards page) of the panel. */
export function reportsOverviewUrl(panel) {
    return panel === 'seller' ? '/seller/reports/overview' : '/reports/overview';
}

/**
 * Sidebar submenu entries: "All reports" first, then every report in group order.
 * The containers filter them by permission as they do for other items.
 */
export function reportsSidebarItems(panel) {
    const seller = panel === 'seller';
    const overview = seller
        // Seller users: shown when their role has any report permission (owners always see it)
        ? { name: tr('all_reports', 'All reports'), url: reportsOverviewUrl(panel), permission: ['sales_reports', 'product_sales_reports', 'seller_pos_report'] }
        // Admin: anyReport = shown when the user may open at least one report (TheContainer checks it)
        : { name: tr('all_reports', 'All reports'), url: reportsOverviewUrl(panel), anyReport: true };
    return [overview, ...allReports(panel).map(r => ({
        name: r.title, url: r.url, permission: r.permission, ...(r.ownerOnly ? { ownerOnly: true } : {}),
    }))];
}

/** Groups for the overview page: [{ key, title, reports: [...] }] with only the allowed reports. */
export function reportSections(panel, allowed) {
    const list = allReports(panel).filter(allowed);
    return GROUP_ORDER.map(g => ({
        key: g, title: tr(GROUP_LABELS[g][0], GROUP_LABELS[g][1]), reports: list.filter(r => r.group === g),
    })).filter(s => s.reports.length);
}
