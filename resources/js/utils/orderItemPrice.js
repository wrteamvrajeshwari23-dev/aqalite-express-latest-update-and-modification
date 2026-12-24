/*
 * Order item prices, one way for every order screen (normal and self-pickup orders).
 * The API (CommonHelper::getOrderDetails) sends, with tax included:
 *   price               original price of one unit
 *   discounted_price    selling price of one unit (0 when there was no discount)
 *   charged_unit_price  what one unit really cost (tax and add-ons included): charged_unit_price x quantity = sub_total
 *   tax_amount          tax on one unit
 * Use as methods: `methods: { ...orderItemPriceMethods, ... }`.
 */
const num = v => {
    const n = Number(v);
    return Number.isFinite(n) ? n : 0;
};

export const orderItemPriceMethods = {
    /** 1234.5 -> "1,234.50" */
    money(v) {
        return num(v).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    },
    /** Price of one unit as charged: always x quantity = the line total. */
    chargedUnitPrice(item) {
        if (item.charged_unit_price !== undefined && item.charged_unit_price !== null) return num(item.charged_unit_price);
        const qty = num(item.quantity);
        return qty > 0 ? num(item.sub_total) / qty : num(item.discounted_price) || num(item.price);
    },
    /** Selling price of one unit with tax (without add-ons). */
    sellingUnitPrice(item) {
        return num(item.discounted_price) > 0 ? num(item.discounted_price) : num(item.price);
    },
    /** True when the item was sold below its original price (show the original struck through). */
    itemHasDiscount(item) {
        return num(item.discounted_price) > 0 && num(item.discounted_price) < num(item.price);
    },
};
