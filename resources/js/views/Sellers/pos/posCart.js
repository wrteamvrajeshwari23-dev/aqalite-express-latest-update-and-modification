/**
 * POS bills and cart (mixin for PointOfSale.vue): held bills (tabs) saved on this device, the bill being edited
 * (previous bill), cart lines, quantities and the bill totals (one computed object, worked out as the server does).
 */
const TABS_KEY = 'pos_tabs';
const HISTORY_KEY = 'pos_previous_orders';

/**
 * Storage keys of the signed-in seller. One browser can be used by several sellers: each gets its own held bills
 * and previous bills. A seller's staff logins share the seller's (seller.id is the employer).
 */
export function posStorageKeys() {
    let user = null;
    try { user = JSON.parse(localStorage.getItem('user') || 'null'); } catch (e) { user = null; }
    const owner = user && user.seller && user.seller.id ? 's' + user.seller.id : 'u' + ((user && user.id) || 0);
    return { tabs: TABS_KEY + '_' + owner, history: HISTORY_KEY + '_' + owner };
}

/** Bills saved under the old keys, shared by every seller of this browser: their owner is unknown, so they are removed. */
function dropSharedBills() {
    try { localStorage.removeItem(TABS_KEY); localStorage.removeItem(HISTORY_KEY); } catch (e) { /* storage blocked */ }
}
const MAX_TABS = 5;
const PAY_METHODS = ['cash', 'card', 'upi'];

let uidSeq = 0;
/** Stable id of a cart line (Vue key; survives reorders and removals). */
export function lineUid() {
    uidSeq += 1;
    return 'l' + Date.now().toString(36) + uidSeq.toString(36);
}

export function emptyBill() {
    return { cart: [], selectedUser: null, discount: { percentage: 0, amount: 0 }, additionalCharges: [], paymentMethod: 'cash', business: { on: false, name: '', taxId: '' } };
}

export function newTab() {
    return { id: 'tab-' + Date.now() + '-' + (uidSeq += 1), ...emptyBill() };
}

const isObj = v => !!v && typeof v === 'object' && !Array.isArray(v);
const num = (v, d = 0) => { const n = Number(v); return Number.isFinite(n) ? n : d; };

/** A saved cart line, checked; null when it cannot be used. */
function normalizeLine(raw) {
    if (!isObj(raw) || !raw.product_id || !raw.product_variant_id || !isObj(raw.variant)) return null;
    const addons = Array.isArray(raw.selected_addons) ? raw.selected_addons.filter(isObj) : [];
    const line = {
        ...raw,
        uid: typeof raw.uid === 'string' && raw.uid ? raw.uid : lineUid(),
        quantity: Math.max(1, parseInt(raw.quantity, 10) || 1),
        price: num(raw.price),
        base_price: num(raw.base_price, num(raw.price)),
        addon_price: num(raw.addon_price),
        selected_addons: addons,
        selected_addon_ids: Array.isArray(raw.selected_addon_ids) ? raw.selected_addon_ids : addons.map(a => a.id),
    };
    delete line.variants; // size list of the old line size switcher (no longer used)
    return line;
}

function normalizeBill(raw) {
    const bill = emptyBill();
    if (!isObj(raw)) return bill;
    bill.cart = (Array.isArray(raw.cart) ? raw.cart : []).map(normalizeLine).filter(Boolean);
    bill.selectedUser = isObj(raw.selectedUser) && raw.selectedUser.id ? raw.selectedUser : null;
    if (isObj(raw.discount)) bill.discount = { percentage: num(raw.discount.percentage), amount: num(raw.discount.amount) };
    bill.additionalCharges = (Array.isArray(raw.additionalCharges) ? raw.additionalCharges : [])
        .filter(c => isObj(c)).map(c => ({ charge_name: String(c.charge_name || ''), amount: num(c.amount) }));
    bill.paymentMethod = PAY_METHODS.includes(raw.paymentMethod) ? raw.paymentMethod : 'cash';
    if (isObj(raw.business)) bill.business = { on: !!raw.business.on, name: String(raw.business.name || ''), taxId: String(raw.business.taxId || '') };
    return bill;
}

/** Held bills read back from the device: damaged or unknown data gives one empty bill instead of a blank POS. */
export function readTabs(key) {
    let raw = null;
    try { raw = JSON.parse(localStorage.getItem(key) || 'null'); } catch (e) { raw = null; }
    const tabs = (Array.isArray(raw) ? raw : []).filter(isObj).slice(0, MAX_TABS).map(t => {
        const tab = { id: typeof t.id === 'string' && t.id ? t.id : newTab().id, ...normalizeBill(t) };
        if (typeof t.clientRef === 'string' && typeof t.clientRefSig === 'string') {
            tab.clientRef = t.clientRef;
            tab.clientRefSig = t.clientRefSig;
        }
        return tab;
    });
    return tabs.length ? tabs : [newTab()];
}

/** Bills placed on this device (Previous bills > Edit), newest first; damaged entries are skipped. */
export function readHistory(key) {
    let raw = null;
    try { raw = JSON.parse(localStorage.getItem(key) || 'null'); } catch (e) { raw = null; }
    return (Array.isArray(raw) ? raw : []).filter(o => isObj(o) && o.id && Array.isArray(o.items)).map(o => {
        const bill = normalizeBill({ ...o, cart: o.items, selectedUser: o.user });
        return { ...o, items: bill.cart, user: bill.selectedUser, discount: bill.discount, additionalCharges: bill.additionalCharges, paymentMethod: bill.paymentMethod, business: bill.business };
    });
}

function store(key, value) {
    try { localStorage.setItem(key, JSON.stringify(value)); } catch (e) { /* storage full or blocked: this visit only */ }
}

/** Bill discount as the server works it out: amount + subtotal × % / 100, never more than the subtotal. */
export function billDiscount(subtotal, discount) {
    const d = discount || {};
    if (subtotal <= 0) return 0;
    const pct = Math.min(100, Math.max(0, num(d.percentage)));
    return Math.min(subtotal, Math.max(0, num(d.amount)) + subtotal * pct / 100);
}

/**
 * Round to 2 places exactly like the server (PHP 8.4 round(), half away from zero): take the lower cent, then
 * compare the value with the half-cent edge worked out in floating point, as PHP does. So 1.0049999999999999
 * (20.10 x 5%) gives 1.01 and 3.0149999999999997 (1.005 x 3) gives 3.01, the same as the server; Math.round alone
 * would differ in such cases and the server would answer "total changed".
 */
export function money(v) {
    const n = num(v);
    const abs = Math.abs(n);
    const low = Math.floor(abs * 100);
    if (low / 100 === abs) return n;
    const rounded = (abs >= (low + 0.5) / 100 ? low + 1 : low) / 100;
    return n < 0 ? -rounded : rounded;
}

export default {
    data() {
        return {
            // Fixed for the life of the screen: a sign-in as another seller elsewhere never moves these bills to them.
            posKeys: posStorageKeys(),
            tabs: [newTab()],
            activeTabIndex: 0,
            previousOrders: [],           // bills placed on this device (local history)
            viewingPreviousOrder: false,
            currentViewingOrder: null,
            previousOrderData: emptyBill(), // the previous bill being edited (kept apart from the held bills)
        };
    },
    computed: {
        getActiveTab() {
            return this.viewingPreviousOrder ? this.previousOrderData : this.tabs[this.activeTabIndex];
        },
        cart: {
            get() { return this.getActiveTab.cart; },
            set(value) { this.getActiveTab.cart = value; },
        },
        selectedUser: {
            get() { return this.getActiveTab.selectedUser; },
            set(value) { this.getActiveTab.selectedUser = value; },
        },
        discount: {
            get() { return this.getActiveTab.discount; },
            set(value) { this.getActiveTab.discount = value; },
        },
        additionalCharges: {
            get() { return this.getActiveTab.additionalCharges; },
            set(value) { this.getActiveTab.additionalCharges = value; },
        },
        business: {
            get() { return this.getActiveTab.business; },
        },
        paymentMethod: {
            get() { return this.getActiveTab.paymentMethod; },
            set(value) { this.getActiveTab.paymentMethod = value; },
        },
        /**
         * Totals of the bill, as the server works them out (SellerPosController): tax of each line after its share of
         * the discount, times its product's rate; added = tax not in the price (added to the total), included = tax
         * already inside "tax included" prices (shown only).
         */
        totals() {
            // Same steps and rounding as SellerPosController::posQuote, so the screen and the server never differ:
            // each line rounded, subtotal and discount rounded, tax per line on its share after the discount
            // (rounded), the total rounded once.
            const cart = this.cart || [];
            const lineTotals = cart.map(i => money(num(i.price) * num(i.quantity)));
            const subtotal = money(lineTotals.reduce((s, v) => s + v, 0));
            const discount = money(billDiscount(subtotal, this.discount));
            const kept = subtotal > 0 ? (subtotal - discount) / subtotal : 1;
            let added = 0;
            let included = 0;
            cart.forEach((item, n) => {
                const pct = num(item.tax_percentage);
                if (pct <= 0) return;
                const net = lineTotals[n] * kept;
                const tax = money(item.tax_included ? net * pct / (100 + pct) : net * pct / 100);
                if (item.tax_included) included += tax; else added += tax;
            });
            const charges = money((this.additionalCharges || []).reduce((s, c) => s + Math.max(0, num(c.amount)), 0));
            const total = money(subtotal - discount + added + charges);
            return { subtotal, discount, taxAdded: money(added), taxIncluded: money(included), charges, total };
        },
        /** product id => quantity in the current bill (all its lines). */
        inCartMap() {
            const map = {};
            (this.cart || []).forEach(i => { map[i.product_id] = (map[i.product_id] || 0) + num(i.quantity); });
            return map;
        },
        /** variant id => index of its cart line without add-ons (the line a tap / scan adds to). */
        plainLineIndex() {
            const map = {};
            (this.cart || []).forEach((i, n) => {
                if ((!i.selected_addons || !i.selected_addons.length) && map[i.product_variant_id] === undefined) map[i.product_variant_id] = n;
            });
            return map;
        },
    },
    methods: {
        // Kept as methods for the code that asks for one figure.
        calculateSubtotal() { return this.totals.subtotal; },
        calculateFinalTotal() { return this.totals.total; },

        // ------------------------------------------------------------------ storage
        loadTabsFromStorage() {
            dropSharedBills();
            this.tabs = readTabs(this.posKeys.tabs);
            this.activeTabIndex = 0;
        },
        saveTabsToStorage() {
            store(this.posKeys.tabs, this.tabs);
        },
        loadPreviousOrders() {
            this.previousOrders = readHistory(this.posKeys.history);
        },
        /** A bill placed on this device; `serverItems` (pos_order_item_id per line, in the order sent) lets it be edited by line. */
        saveOrderToHistory(orderId, bill, serverItems) {
            const order = {
                id: orderId,
                date: new Date().toISOString(),
                items: this.withLineIds(bill.cart, serverItems),
                user: bill.selectedUser,
                discount: { ...bill.discount },
                additionalCharges: JSON.parse(JSON.stringify(bill.additionalCharges || [])),
                paymentMethod: bill.paymentMethod,
                business: { ...bill.business },
                subtotal: this.totals.subtotal,
                total: this.totals.total,
            };
            const list = [order, ...readHistory(this.posKeys.history).filter(o => Number(o.id) !== Number(orderId))].slice(0, 20);
            store(this.posKeys.history, list);
            this.previousOrders = list;
        },
        /** The edited bill was saved: its local copy takes the new lines (with their ids) and totals. */
        updateOrderInHistory(orderId, bill, serverItems) {
            const index = this.previousOrders.findIndex(o => Number(o.id) === Number(orderId));
            if (index === -1) return;
            const items = this.withLineIds(bill.cart, serverItems);
            Object.assign(this.previousOrders[index], {
                items,
                discount: { ...bill.discount },
                additionalCharges: JSON.parse(JSON.stringify(bill.additionalCharges || [])),
                paymentMethod: bill.paymentMethod,
                business: { ...bill.business },
                user: bill.selectedUser,
                subtotal: this.totals.subtotal,
                total: this.totals.total,
            });
            store(this.posKeys.history, this.previousOrders);
        },
        /** Copies of the lines with the server's pos_order_item_id (answer items come in the order the lines were sent). */
        withLineIds(cart, serverItems) {
            const ids = Array.isArray(serverItems) ? serverItems : [];
            const used = new Set();
            return (cart || []).map((line, n) => {
                const copy = JSON.parse(JSON.stringify(line));
                let match = ids[n] && Number(ids[n].product_variant_id) === Number(line.product_variant_id) ? ids[n] : null;
                if (!match) {
                    const key = (line.selected_addon_ids || []).map(Number).sort().join(',');
                    match = ids.find(it => !used.has(it) && Number(it.product_variant_id) === Number(line.product_variant_id)
                        && (it.selected_addon_ids || []).map(Number).sort().join(',') === key) || null;
                }
                if (match && match.pos_order_item_id) {
                    used.add(match);
                    copy.pos_order_item_id = Number(match.pos_order_item_id);
                }
                return copy;
            });
        },

        // ------------------------------------------------------------------ lines
        // qty: how many to add (quantity multiplier / scanner); returns false when stock does not allow it.
        pushVariantToCart(product, variant, selectedAddons, qty = 1) {
            qty = Math.max(1, parseInt(qty, 10) || 1);
            const basePrice = Number(variant.discounted_price) > 0 ? Number(variant.discounted_price) : Number(variant.price);
            const addonPrice = selectedAddons.reduce((sum, addon) => sum + num(addon.price), 0);

            // Different add-on selections on the same size stay separate lines; only lines without add-ons merge.
            const plain = this.plainLineIndex[variant.id];
            const existingIndex = selectedAddons.length === 0 && plain !== undefined ? plain : -1;
            if (existingIndex !== -1) {
                const line = this.cart[existingIndex];
                if (!product.is_unlimited_stock && line.quantity + qty > variant.stock) {
                    toastr.error(this.__('not_enough_stock_available'));
                    return false;
                }
                line.quantity += qty;
            } else {
                if (!product.is_unlimited_stock && (variant.stock <= 0 || qty > variant.stock)) {
                    toastr.error(this.__('not_enough_stock_available'));
                    return false;
                }
                this.cart.push({
                    uid: lineUid(),
                    product_id: product.id,
                    product_variant_id: variant.id,
                    name: product.name,
                    variant_name: `${variant.measurement}${variant.measurement_unit_name ? ' ' + variant.measurement_unit_name : ''}`,
                    price: basePrice + addonPrice,
                    base_price: basePrice,
                    addon_price: addonPrice,
                    selected_addons: selectedAddons,
                    selected_addon_ids: selectedAddons.map(addon => addon.id),
                    quantity: qty,
                    image: product.image_url,
                    variant,                                          // stock of the size (quantity checks)
                    is_unlimited_stock: product.is_unlimited_stock,
                    tax_percentage: Number(product.tax_percentage) || 0, // product tax (store default region)
                    tax_title: product.tax_title || '',
                    tax_included: !!product.tax_included,              // price already includes the tax
                });
            }
            this.posBeep(true);
            this.saveTabsToStorage();
            return true;
        },
        removeFromCart(index) {
            this.cart.splice(index, 1);
            this.saveTabsToStorage();
        },
        increaseQuantity(index, item) {
            if (!item) return;
            item.quantity = Math.max(1, parseInt(item.quantity, 10) || 1);
            if (!item.is_unlimited_stock) {
                const stock = item.variant ? Number(item.variant.stock) : 0;
                if (item.quantity >= stock || (item.max_stock && item.quantity >= item.max_stock)) {
                    toastr.error(this.__('not_enough_stock_available'));
                    return;
                }
            }
            item.quantity += 1;
            this.saveTabsToStorage();
            this.posBeep(true);
        },
        decreaseQuantity(index) {
            const item = this.cart[index];
            if (item && item.quantity > 1) {
                item.quantity = (parseInt(item.quantity, 10) || 2) - 1;
                this.saveTabsToStorage();
                this.posBeep(true);
            }
        },
        /** Quantity typed in a line: a whole number from 1 up to the stock. */
        updateCartItem(index) {
            const item = this.cart[index];
            if (!item) return;
            item.quantity = Math.max(1, parseInt(item.quantity, 10) || 1);
            if (!item.is_unlimited_stock) {
                const stock = item.variant ? Math.floor(Number(item.variant.stock)) : 0;
                if (item.quantity > stock) {
                    toastr.error(this.__('not_enough_stock_available'));
                    item.quantity = Math.max(1, stock);
                }
                if (item.max_stock && item.quantity > item.max_stock) {
                    toastr.error(this.__('not_enough_stock_available'));
                    item.quantity = item.max_stock;
                }
            }
            this.saveTabsToStorage();
            this.posBeep(true);
        },
        clearDiscountSilent() {
            this.discount = { percentage: 0, amount: 0 };
            this.saveTabsToStorage();
        },
        clearAdditionalChargesSilent() {
            this.additionalCharges = [];
            this.saveTabsToStorage();
        },

        // ------------------------------------------------------------------ held bills (tabs)
        addNewTab() {
            if (this.tabs.length >= MAX_TABS) {
                toastr.warning(this.__('maximum_5_tabs_allowed', 'Maximum 5 tabs allowed'));
                return;
            }
            this.tabs.push(newTab());
            this.activeTabIndex = this.tabs.length - 1;
            // A new bill (F8 / +) leaves the previous bill being edited, as switching bills does (it is kept to come back to).
            this.viewingPreviousOrder = false;
            this.saveTabsToStorage();
        },
        closeTab(index) {
            if (this.viewingPreviousOrder && this.activeTabIndex === index) {
                toastr.warning(this.__('cannot_close_tab_while_viewing_previous_bill', 'Cannot close tab while viewing a previous bill'));
                return;
            }
            if (this.tabs.length === 1) {
                toastr.info(this.__('cannot_close_last_tab', 'Cannot close last tab'));
                return;
            }
            if (this.tabs[index].cart.length > 0) {
                this.$swal.fire({
                    title: this.__('are_you_sure'),
                    text: this.__('this_bill_has_items_do_you_want_to_discard_it'),
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonText: this.__('yes_sure'),
                    cancelButtonText: this.__('cancel'),
                }).then((result) => {
                    if (result.isConfirmed) this.doCloseTab(index);
                });
            } else {
                this.doCloseTab(index);
            }
        },
        doCloseTab(index) {
            if (this.activeTabIndex === index) {
                this.activeTabIndex = index > 0 ? index - 1 : 0;
            } else if (this.activeTabIndex > index) {
                this.activeTabIndex--;
            }
            this.tabs.splice(index, 1);
            this.saveTabsToStorage();
        },
        switchTab(index) {
            if (index < 0 || index >= this.tabs.length) return;
            // Leaving a previous bill keeps it (currentViewingOrder / previousOrderData), so the cashier can come back.
            this.viewingPreviousOrder = false;
            this.activeTabIndex = index;
            this.saveTabsToStorage();
        },
        clearCart() {
            if (this.viewingPreviousOrder) {
                this.$swal.fire({
                    title: this.__('clear_previous_order'),
                    text: this.__('this_will_clear_all_items_from_the_previous_order_view_are_you_sure'),
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonText: this.__('yes_sure'),
                    cancelButtonText: this.__('cancel'),
                }).then((result) => {
                    if (result.isConfirmed) this.doCartClear();
                });
            } else {
                this.doCartClear();
            }
        },
        /** Empty the bill (lines, discount, charges, customer); a previous bill being edited is left. */
        doCartClear() {
            this.cart = [];
            this.clearDiscountSilent();
            this.clearAdditionalChargesSilent();
            this.selectedUser = null;
            this.getActiveTab.business = { on: false, name: '', taxId: '' };
            this.saveTabsToStorage();
            if (this.viewingPreviousOrder) {
                this.viewingPreviousOrder = false;
                this.currentViewingOrder = null;
            }
        },

        // ------------------------------------------------------------------ previous bill (edit)
        loadPreviousOrder(order) {
            this.viewingPreviousOrder = true;
            this.currentViewingOrder = order;
            // Its own id: the amount received (posCash) is kept per bill id.
            this.previousOrderData = { id: 'prev-' + order.id, ...normalizeBill({
                cart: JSON.parse(JSON.stringify(order.items || [])),
                selectedUser: order.user,
                discount: order.discount,
                additionalCharges: order.additionalCharges,
                paymentMethod: order.paymentMethod,
                business: order.business,
            }) };
        },
        exitPreviousBillView() {
            this.viewingPreviousOrder = false;
            toastr.info(this.__('returned_to_regular_mode', 'Returned to regular mode'));
        },
    },
};
