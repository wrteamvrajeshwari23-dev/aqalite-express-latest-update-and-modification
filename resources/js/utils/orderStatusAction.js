/*
 * Button text for moving an order to its next status ("Mark as Shipped"), shared by the order and self pickup
 * order pages. Status ids: see App\Models\OrderStatusList. Unknown ids fall back to "Mark as <status name>".
 * Use as methods: `methods: { ...orderStatusActionMethods, ... }`.
 */
// Icon (Bootstrap Icons) for each target status, shown on the next-step card.
const ICONS = {
    2: 'bi bi-inbox', 3: 'bi bi-box-seam', 4: 'bi bi-truck', 5: 'bi bi-signpost-split', 6: 'bi bi-check2-circle',
    9: 'bi bi-hourglass-split', 10: 'bi bi-bag-check', 11: 'bi bi-person-check',
};

const ACTIONS = {
    2: ['mark_as_received', 'Mark as Received'],
    3: ['mark_as_processed', 'Mark as Processed'],
    4: ['mark_as_shipped', 'Mark as Shipped'],
    5: ['mark_as_out_for_delivery', 'Mark as Out for Delivery'],
    6: ['mark_as_delivered', 'Mark as Delivered'],
    9: ['mark_as_pending', 'Mark as Pending'],
    10: ['mark_as_ready_for_pickup', 'Mark as Ready for Pickup'],
    11: ['mark_as_picked_up', 'Mark as Picked Up'],
};

export const orderStatusActionMethods = {
    statusActionIcon(statusId) {
        return ICONS[Number(statusId)] || 'bi bi-arrow-right-circle';
    },
    statusActionLabel(statusId, statusName) {
        const action = ACTIONS[Number(statusId)];
        if (action) {
            const text = window.__ ? window.__(action[0], action[1]) : action[1];
            return text && text !== action[0] ? text : action[1];
        }
        return (window.__ ? window.__('mark_as', 'Mark as') : 'Mark as') + ' ' + (statusName || '');
    },
};
