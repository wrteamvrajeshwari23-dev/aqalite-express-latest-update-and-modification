/**
 * Cash register shift for the POS (mixin for PointOfSale.vue): open with a starting cash amount, cash in / out,
 * close with the counted cash (expected vs counted). With the register in use, nobody sells before the opening cash is entered.
 * Also the Return dialog.
 */
import { sellerUserCan } from '../../../SellerUser.js';
import PosDialog from './PosDialog.vue';
import PosReturn from './PosReturn.vue';
import PosBills from './PosBills.vue';

export default {
    components: { PosDialog, PosReturn, PosBills },
    data() {
        return {
            register: null,            // open register summary (api/seller/pos/register/current) or null
            registerLoaded: false,
            companyInvoiceEnabled: false, // seller POS setting "Company invoice" (api/seller/pos/settings)
            registerEnabled: true,     // seller POS setting "Use open / close register" (api/seller/pos/settings)
            registerForm: { opening_cash: '', note: '' },
            cashMove: null,            // { type: 'in' | 'out', amount, reason } while the dialog is open
            closeForm: null,           // { counted_cash, note } while the close dialog is open
            closedSummary: null,       // last closed register (shown after closing)
            showReturn: false,
            returnOrderId: null,      // bill to open straight away in the Return dialog (from the Bills list)
            showBills: false,         // Previous bill: the bills of this register session
            registerBusy: false,
            regErrors: { opening: '', cash: '', counted: '' }, // inline errors of the register dialogs
        };
    },
    computed: {
        authUser() {
            try { return JSON.parse(localStorage.getItem('user')) || {}; } catch (e) { return {}; }
        },
        /** Seller users need the matching Seller role permission; the owner may do everything. */
        canUseRegister() { return sellerUserCan('seller_pos_register_open'); },
        canSell() { return sellerUserCan('seller_pos_sell'); },
        canEditBill() { return sellerUserCan('seller_pos_order_update'); },
        /** A seller user (a login the seller created, not the owner). */
        isSellerUser() {
            if (typeof window !== 'undefined' && window.IsSellerUser === true) return true;
            return this.authUser.is_seller_user === true;
        },
        /** With the register in use, nothing is sold before the opening cash is entered (owner and staff alike). */
        needsRegister() {
            return this.registerLoaded && this.registerEnabled && !this.register && !this.closedSummary;
        },
        /** Cash the drawer holds now (cash out may not exceed it; the server checks it too). */
        cashInDrawer() {
            return Math.max(0, Math.round(this.expectedCash * 100) / 100);
        },
        cashOutTooHigh() {
            return !!this.cashMove && this.cashMove.type === 'out' && Number(this.cashMove.amount) > this.cashInDrawer;
        },
        expectedCash() {
            return this.register ? Number(this.register.expected_cash || 0) : 0;
        },
        closeDifference() {
            if (!this.closeForm || this.closeForm.counted_cash === '') return null;
            return Math.round((Number(this.closeForm.counted_cash) - this.expectedCash) * 100) / 100;
        },
        registerOpenedAt() {
            if (!this.register || !this.register.opened_at) return '';
            const d = new Date(String(this.register.opened_at).replace(' ', 'T'));
            return isNaN(d) ? this.register.opened_at : d.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
        },
    },
    mounted() {
        this.loadRegister();
    },
    methods: {
        apiError(err, fallback) {
            const msg = err && err.response && err.response.data && err.response.data.message;
            toastr.error(msg || fallback || this.__('something_went_wrong', 'Something went wrong'));
        },
        loadRegister() {
            // The seller decides in POS settings whether the open / close register is used (default: yes).
            const setting = axios.get('/api/seller/pos/settings').then(({ data }) => {
                if (data && data.status && data.data) {
                    this.registerEnabled = !!data.data.register_enabled;
                    this.companyInvoiceEnabled = !!data.data.company_invoice;
                }
            }).catch(() => { /* older API: register stays in use */ });
            return Promise.all([setting, axios.get('/api/seller/pos/register/current')]).then(([, { data }]) => {
                this.register = data && data.status ? (data.data || null) : null;
            }).catch(() => { this.register = null; }).finally(() => { this.registerLoaded = true; });
        },
        openRegister() {
            const amount = parseFloat(this.registerForm.opening_cash);
            if (String(this.registerForm.opening_cash).trim() === '' || Number.isNaN(amount) || amount < 0) {
                this.regErrors.opening = this.__('pos_enter_opening_cash', 'Enter the starting cash amount (0 or more)');
                return;
            }
            this.registerBusy = true;
            axios.post('/api/seller/pos/register/open', { opening_cash: amount, note: this.registerForm.note || null }).then(({ data }) => {
                if (data && data.status) {
                    this.register = data.data;
                    this.registerForm = { opening_cash: '', note: '' };
                } else {
                    toastr.error(data && data.message);
                    this.loadRegister();
                }
            }).catch(err => this.apiError(err)).finally(() => { this.registerBusy = false; });
        },
        startCashMove(type = 'in') {
            if (!this.register) return;
            this.cashMove = { type, amount: '', reason: '' };
            this.regErrors.cash = '';
            this.loadRegister(); // current drawer cash for the cash out limit
        },
        saveCashMove() {
            const amount = parseFloat(this.cashMove.amount);
            if (!(amount > 0)) { this.regErrors.cash = this.__('pos_enter_amount', 'Enter an amount greater than 0'); return; }
            if (this.cashMove.type === 'out' && amount > this.cashInDrawer) {
                toastr.error(this.__('pos_cash_out_not_enough', 'Not enough cash in the drawer.') + ' ' + this.__('pos_cash_in_drawer', 'Cash in drawer') + ': ' + this.$currency + this.$money(this.cashInDrawer));
                return;
            }
            this.registerBusy = true;
            axios.post('/api/seller/pos/register/cash_movement', { type: this.cashMove.type, amount, reason: this.cashMove.reason || null }).then(({ data }) => {
                if (data && data.status) {
                    this.register = data.data;
                    this.cashMove = null;
                } else {
                    toastr.error(data && data.message);
                }
            }).catch(err => this.apiError(err)).finally(() => { this.registerBusy = false; });
        },
        startCloseRegister() {
            if (!this.register) return;
            this.regErrors.counted = '';
            this.loadRegister().then(() => { if (this.register) this.closeForm = { counted_cash: '', note: '' }; });
        },
        closeRegister() {
            const counted = parseFloat(this.closeForm.counted_cash);
            if (String(this.closeForm.counted_cash).trim() === '' || Number.isNaN(counted) || counted < 0) {
                this.regErrors.counted = this.__('pos_enter_counted_cash', 'Enter the counted cash (0 or more)');
                return;
            }
            this.registerBusy = true;
            axios.post('/api/seller/pos/register/close', { counted_cash: counted, note: this.closeForm.note || null }).then(({ data }) => {
                if (data && data.status) {
                    this.closedSummary = data.data;
                    this.closeForm = null;
                    this.register = null;
                } else {
                    toastr.error(data && data.message);
                }
            }).catch(err => this.apiError(err)).finally(() => { this.registerBusy = false; });
        },
        /** Sale saved / return saved: refresh the shift totals (expected cash). */
        refreshRegisterTotals() {
            if (this.register) this.loadRegister();
        },
        /** Leave the POS without asking (end of shift); held bills stay saved on this device. */
        exitPos() {
            window.location.href = '/seller/dashboard';
        },
        openReturnModal() {
            this.returnOrderId = null;
            this.showReturn = true;
        },
        closeReturn() {
            this.showReturn = false;
            this.returnOrderId = null;
        },
        /** Bills dialog actions */
        billsPrint(id) {
            this.printBill(id, false);
        },
        billsReturn(id) {
            this.showBills = false;
            this.returnOrderId = id;
            this.showReturn = true;
        },
        billsEdit(id) {
            const order = (this.previousOrders || []).find(o => Number(o.id) === Number(id));
            if (!order || !this.canEditBill) return;
            this.showBills = false;
            this.loadPreviousOrder(order);
        },
        printReturnReceipt(url) {
            this.printInvoice(null, url);
        },
    },
};
