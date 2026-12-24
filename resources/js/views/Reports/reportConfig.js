/**
 * Every report (admin /reports/:type, seller /seller/reports/:type), each listed in the sidebar
 * Reports menu via reportMenuItems(). ReportPage.vue is generic: it renders the KPIs and rows the API returns, using the chart and
 * column definitions below. Adding a report = one method in ReportsApiController + one entry here.
 *
 * col.format: text | money | number | percent | badge | product (image + name) | date
 * col.link:   product | customer | delivery_boy | order — opens that record (row.link_id or row[col.linkId])
 * col.adminOnly: hidden in the seller panel (e.g. the seller column)
 */
export const REPORTS = {
    sales: {
        title: 'sales_report', subtitle: 'sales_report_desc', icon: 'fas fa-chart-line', group: 'sales',
        orderTypeFilter: true,
        chart: { type: 'area', labelKey: 'period', valueKey: 'revenue', valueFormat: 'money', title: 'revenue_over_time' },
        columns: [
            { key: 'period', label: 'period', format: 'date' },
            { key: 'orders', label: 'orders', format: 'number' },
            { key: 'revenue', label: 'revenue', format: 'money' },
            { key: 'aov', label: 'average_order_value', format: 'money' },
        ],
    },
    orders: {
        title: 'orders_report', subtitle: 'orders_report_desc', icon: 'fas fa-shopping-bag', group: 'sales',
        orderTypeFilter: true,
        chart: { type: 'bar', labelKey: 'status', valueKey: 'items', title: 'order_items_by_status' },
        columns: [
            { key: 'status', label: 'status', format: 'text' },
            { key: 'orders', label: 'orders', format: 'number' },
            { key: 'items', label: 'items', format: 'number' },
            { key: 'share', label: 'share', format: 'percent' },
        ],
    },
    payment: {
        title: 'payment_report', subtitle: 'payment_report_desc', icon: 'fas fa-credit-card', group: 'sales',
        orderTypeFilter: true,
        chart: { type: 'donut', labelKey: 'method', valueKey: 'revenue', valueFormat: 'money', title: 'revenue_by_payment_method' },
        columns: [
            { key: 'method', label: 'payment_method', format: 'text' },
            { key: 'orders', label: 'orders', format: 'number' },
            { key: 'revenue', label: 'revenue', format: 'money' },
            { key: 'share', label: 'share', format: 'percent' },
        ],
    },
    products: {
        title: 'product_performance', subtitle: 'product_performance_desc', icon: 'fas fa-box-open', group: 'catalog',
        chart: { type: 'bar', labelKey: 'name', valueKey: 'revenue', valueFormat: 'money', limit: 10, horizontal: true, title: 'top_products_by_revenue' },
        columns: [
            { key: 'name', label: 'product', format: 'product', link: 'product' },
            { key: 'seller', label: 'seller', format: 'text', adminOnly: true },
            { key: 'units', label: 'units_sold', format: 'number' },
            { key: 'orders', label: 'orders', format: 'number' },
            // revenue - tax = net revenue; net revenue - cost = profit; margin = profit / net revenue
            { key: 'revenue', label: 'revenue_incl_tax', format: 'money' },
            { key: 'tax', label: 'tax', format: 'money' },
            { key: 'net_revenue', label: 'net_revenue_excl_tax', format: 'money' },
            { key: 'cost', label: 'cost', format: 'money' },
            { key: 'profit', label: 'profit', format: 'money' },
            { key: 'margin', label: 'margin', format: 'percent' },
        ],
    },
    category: {
        title: 'category_report', subtitle: 'category_report_desc', icon: 'fas fa-layer-group', group: 'catalog',
        chart: { type: 'bar', labelKey: 'category', valueKey: 'revenue', valueFormat: 'money', limit: 10, title: 'revenue_by_category' },
        columns: [
            { key: 'category', label: 'category', format: 'text' },
            { key: 'orders', label: 'orders', format: 'number' },
            { key: 'units', label: 'units_sold', format: 'number' },
            { key: 'products', label: 'products', format: 'number' },
            { key: 'revenue', label: 'revenue_incl_tax', format: 'money' },
            { key: 'net_revenue', label: 'net_revenue_excl_tax', format: 'money' },
            { key: 'profit', label: 'profit', format: 'money' },
            { key: 'margin', label: 'margin', format: 'percent' },
            { key: 'share', label: 'share', format: 'percent' },
        ],
    },
    inventory: {
        title: 'inventory_report', subtitle: 'inventory_report_desc', icon: 'fas fa-warehouse', group: 'catalog',
        pointInTime: true, // live stock: no period filter
        stateFilter: true,
        columns: [
            { key: 'name', label: 'product', format: 'product', link: 'product' },
            { key: 'seller', label: 'seller', format: 'text', adminOnly: true },
            { key: 'stock', label: 'stock', format: 'number' },
            { key: 'min_alert', label: 'low_stock_limit', format: 'number' },
            {
                key: 'state', label: 'status', format: 'badge',
                map: { in_stock: 'success', low_stock: 'warning', out_of_stock: 'danger', unlimited: 'info' },
            },
            // stock x cost price = stock value (at cost); the selling price is shown for reference
            { key: 'unit_price', label: 'selling_price', format: 'money' },
            { key: 'cost_price', label: 'cost_price', format: 'money' },
            { key: 'stock_value', label: 'stock_value_at_cost', format: 'money' },
        ],
    },
    customers: {
        title: 'customer_report', subtitle: 'customer_report_desc', icon: 'fas fa-users', group: 'people',
        chart: { type: 'bar', labelKey: 'name', valueKey: 'spent', valueFormat: 'money', limit: 10, horizontal: true, title: 'top_customers_by_spend' },
        columns: [
            { key: 'name', label: 'customer', format: 'text', link: 'customer' },
            { key: 'mobile', label: 'mobile', format: 'text' },
            { key: 'orders', label: 'orders', format: 'number' },
            { key: 'spent', label: 'total_spent', format: 'money' },
            { key: 'aov', label: 'average_order_value', format: 'money' },
            { key: 'last_order', label: 'last_order', format: 'date' },
        ],
    },
    delivery: {
        title: 'delivery_boy_report', subtitle: 'delivery_boy_report_desc', icon: 'fas fa-motorcycle', group: 'people',
        orderTypeFilter: true,
        chart: { type: 'bar', labelKey: 'name', valueKey: 'delivered', limit: 10, title: 'deliveries_by_delivery_boy' },
        columns: [
            { key: 'name', label: 'delivery_boy', format: 'text', link: 'delivery_boy' },
            { key: 'mobile', label: 'mobile', format: 'text' },
            { key: 'assigned', label: 'assigned', format: 'number' },
            { key: 'delivered', label: 'delivered', format: 'number' },
            { key: 'success_rate', label: 'success_rate', format: 'percent' },
            { key: 'returns', label: 'returns', format: 'number' },
            { key: 'earnings', label: 'earnings', format: 'money' },
            { key: 'cash_collected', label: 'cash_collected', format: 'money' },
            { key: 'cash_in_hand', label: 'cash_in_hand', format: 'money' },
        ],
    },
    returns: {
        title: 'returns_refunds', subtitle: 'returns_refunds_desc', icon: 'fas fa-undo-alt', group: 'people',
        orderTypeFilter: true,
        chart: { type: 'donut', from: 'chart_rows', labelKey: 'status', valueKey: 'count', title: 'returns_by_status' },
        columns: [
            { key: 'id', label: 'id', format: 'number' },
            { key: 'order_id', label: 'order_id', format: 'number', link: 'order', linkId: 'order_id' },
            { key: 'customer', label: 'customer', format: 'text', link: 'customer', linkId: 'customer_id' },
            { key: 'product', label: 'product', format: 'text', link: 'product', linkId: 'product_id' },
            { key: 'quantity', label: 'quantity', format: 'number' },
            { key: 'reason', label: 'reason', format: 'text' },
            { key: 'status', label: 'status', format: 'text' },
            { key: 'refund_amount', label: 'refund_amount', format: 'money' },
            { key: 'date', label: 'date', format: 'date' },
        ],
    },
    promo: {
        title: 'promo_report', subtitle: 'promo_report_desc', icon: 'fas fa-ticket-alt', group: 'marketing',
        orderTypeFilter: true,
        chart: { type: 'bar', labelKey: 'code', valueKey: 'discount', valueFormat: 'money', limit: 10, title: 'discount_by_promo_code' },
        columns: [
            { key: 'code', label: 'promo_code', format: 'text' },
            { key: 'title', label: 'title', format: 'text' },
            { key: 'discount_type', label: 'discount_type', format: 'text' },
            { key: 'uses', label: 'redemptions', format: 'number' },
            { key: 'users', label: 'customers', format: 'number' },
            { key: 'discount', label: 'total_discount', format: 'money' },
            { key: 'avg_discount', label: 'average_discount', format: 'money' },
            { key: 'order_value', label: 'order_value', format: 'money' },
            { key: 'active', label: 'status', format: 'badge', map: { active: 'success', inactive: 'secondary' } },
        ],
    },
    tax: {
        title: 'tax_report', subtitle: 'tax_report_desc', icon: 'fas fa-file-invoice-dollar', group: 'tax',
        orderTypeFilter: true,
        chart: { type: 'area', from: 'chart_rows', labelKey: 'period', valueKey: 'tax', valueFormat: 'money', title: 'tax_collected_over_time' },
        drill: { to: 'tax_orders', params: { tax_head: 'tax_head', rate: 'rate' } },
        columns: [
            { key: 'tax_head', label: 'tax_head', format: 'text' },
            { key: 'rate', label: 'rate', format: 'percent' },
            { key: 'taxable_value', label: 'taxable_value', format: 'money' },
            { key: 'total_tax', label: 'tax_collected', format: 'money' },
            { key: 'reversed', label: 'tax_reversed', format: 'money' },
            { key: 'net_tax', label: 'net_tax_payable', format: 'money' },
            { key: 'orders', label: 'orders', format: 'number' },
        ],
    },
    tax_orders: {
        title: 'order_wise_tax_report', subtitle: 'order_wise_tax_report_desc', icon: 'fas fa-receipt', group: 'tax',
        orderTypeFilter: true,
        chart: { type: 'bar', labelKey: 'order_id', valueKey: 'total_tax', valueFormat: 'money', limit: 10, title: 'top_orders_by_tax' },
        columns: [
            { key: 'order_id', label: 'order_id', format: 'number', link: 'order', linkId: 'order_id' },
            { key: 'date', label: 'date', format: 'date' },
            { key: 'customer', label: 'customer', format: 'text', link: 'customer', linkId: 'customer_id' },
            { key: 'channel', label: 'order_type', format: 'label' },
            { key: 'components', label: 'tax_components', format: 'text' },
            { key: 'taxable_value', label: 'taxable_value', format: 'money' },
            { key: 'total_tax', label: 'tax_collected', format: 'money' },
            { key: 'reversed_tax', label: 'tax_reversed', format: 'money' },
            { key: 'line_total', label: 'total', format: 'money' },
            { key: 'status', label: 'status', format: 'text' },
        ],
    },
};

/** Topic order of the reports in the sidebar Reports menu. */
export const REPORT_GROUP_ORDER = ['sales', 'catalog', 'people', 'marketing', 'tax'];

/**
 * Sidebar Reports menu entries, one per report, in topic order.
 * base: '/reports' (admin) or '/seller/reports' (seller panel).
 */
// Admin panel: each report has its own permission (report_<type>); the seller panel keeps sales_reports.
export function reportMenuItems(base, seller = false) {
    const label = key => { const v = window.__ ? window.__(key) : key; return v && v !== key ? v : (FALLBACK_LABELS[key] || key); };
    return REPORT_GROUP_ORDER.flatMap(group => Object.entries(REPORTS)
        .filter(([, r]) => r.group === group)
        .map(([type, r]) => ({ name: label(r.title), icon: 'grid-fill', url: base + '/' + type, permission: seller ? 'sales_reports' : 'report_' + type })));
}

export const PERIODS = [
    { key: 'today', label: 'today' },
    { key: 'yesterday', label: 'yesterday' },
    { key: 'last_7_days', label: 'last_7_days' },
    { key: 'last_30_days', label: 'last_30_days' },
    { key: 'this_month', label: 'this_month' },
    { key: 'last_month', label: 'last_month' },
    { key: 'this_year', label: 'this_year' },
    { key: 'all', label: 'all_time' },
];

export const ORDER_TYPES = [
    { id: 'all', label: 'all_order_types' },
    { id: 'doorstep', label: 'home_delivery' },
    { id: 'express', label: 'quick_delivery' },
    { id: 'selfpickup', label: 'self_pickup' },
];

/** English fallbacks for labels that may not exist in the language files yet. */
export const FALLBACK_LABELS = {
    sales_report: 'Sales Report', orders_report: 'Orders Report', product_performance: 'Product Performance',
    customer_report: 'Customer Report', inventory_report: 'Inventory Report', returns_refunds: 'Returns & Refunds',
    delivery_boy_report: 'Delivery Boy Report', payment_report: 'Payment Report', category_report: 'Category Report',
    promo_report: 'Promo / Coupons Report', tax_report: 'Tax Report', order_wise_tax_report: 'Order-wise Tax Report',
    sales_report_desc: 'Revenue, orders and average order value over time.',
    orders_report_desc: 'How many orders and items are in each status.',
    payment_report_desc: 'Orders and revenue by payment method, COD versus online.',
    product_performance_desc: 'Best-selling products with units, revenue, cost and profit.',
    category_report_desc: 'Revenue, units and profit by product category.',
    inventory_report_desc: 'Live stock levels with low and out-of-stock alerts.',
    customer_report_desc: 'Top customers by spend, orders and last order.',
    delivery_boy_report_desc: 'Deliveries, success rate, earnings and cash per delivery boy.',
    returns_refunds_desc: 'Return requests, their status and refunded amounts.',
    promo_report_desc: 'Coupon redemptions, customers and discount given.',
    tax_report_desc: 'Tax collected by tax head and rate, for accounting.',
    order_wise_tax_report_desc: 'Taxable value and tax for every order.',
    revenue_incl_tax: 'Revenue (incl. tax)', net_revenue_excl_tax: 'Net revenue (excl. tax)',
    selling_price: 'Selling price', stock_value_at_cost: 'Stock value (at cost)',
    left_out_price_check: 'Left out of stock value (price looks wrong)',
    pickup_in_progress: 'Pickup in progress',
    report_dates_swapped: 'The end date was before the start date, so the dates were swapped.',
    report_dates_invalid: 'The dates in the link could not be read, so the last 30 days are shown.',
};
