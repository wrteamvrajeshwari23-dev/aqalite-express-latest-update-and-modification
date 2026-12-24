/**
 * POS cash tendering (mixin for PointOfSale.vue): amount received per bill, quick amounts and the change to give back.
 * Shown to the cashier only; nothing here is sent with the order.
 */
const STEPS = [1, 2, 5, 10, 20, 50, 100, 200, 500, 1000, 2000, 5000, 10000, 20000, 50000, 100000];

export default {
    data() {
        return {
            cashByTab: {}, // bill id => amount typed (string, '' = not entered)
        };
    },
    computed: {
        cashReceived: {
            get() {
                const id = this.getActiveTab && this.getActiveTab.id;
                return (id && this.cashByTab[id] !== undefined) ? this.cashByTab[id] : '';
            },
            set(value) {
                const id = this.getActiveTab && this.getActiveTab.id;
                if (id) this.cashByTab = { ...this.cashByTab, [id]: value };
            },
        },
        roundedTotal() {
            return Math.round(this.totals.total * 100) / 100;
        },
        /** "Exact" plus the next round amounts above the total (e.g. 1,240 -> 1,250 / 1,300 / 1,500 / 2,000). */
        quickCashAmounts() {
            const total = this.roundedTotal;
            if (!(total > 0)) return [];
            const out = [total];
            for (const step of STEPS) {
                const next = Math.ceil(total / step) * step;
                if (next > total && !out.includes(next)) out.push(next);
                if (out.length >= 5) break;
            }
            return out;
        },
        changeDue() {
            const received = parseFloat(this.cashReceived);
            if (Number.isNaN(received)) return 0;
            return Math.round((received - this.roundedTotal) * 100) / 100;
        },
    },
    watch: {
        // A bill that is emptied (paid, cleared) starts again without an amount.
        'cart.length'(length) {
            if (length === 0) this.cashReceived = '';
        },
    },
};
