/**
 * Amount payable for an order. remaining_final is set to final_total when the order is placed and is updated after
 * cancels / returns; older or imported orders have it empty, so fall back to final_total.
 */
export function payableTotal(order) {
    if (!order) return 0;
    const r = order.remaining_final;
    return (r === null || r === undefined || r === '') ? (order.final_total ?? 0) : r;
}

/** Sum of payableTotal over a list, as a 2-decimal string (the format the list footers already show). */
export function sumPayable(list) {
    return (list || []).reduce((sum, o) => sum + (parseFloat(payableTotal(o)) || 0), 0).toFixed(2);
}

/**
 * b-table field formatter for a remaining_final column. b-table calls it with one { value, key, item } object,
 * ApiDataTable's export with (value, key, row): the row is read from either.
 */
export const payableFormatter = (cell, key, row) => payableTotal(row || (cell && cell.item));
