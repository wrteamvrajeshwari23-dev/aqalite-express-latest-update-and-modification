/**
 * POS keyboard & barcode-scanner layer (mixin for PointOfSale.vue).
 *
 * Barcode scanners act as keyboards: they "type" the code very fast and finish with Enter. We listen on the whole
 * window (capture phase), so a scan works wherever the focus is - no need to click a search box first. A burst of at
 * least 4 characters typed under ~35 ms apart and ending with Enter (or Tab) is a scan; if it landed in a text field,
 * that field gets its previous text back. Slower typing is normal typing and is left alone.
 *
 * With no text field focused, every printable key is held for a moment (it may be the start of a scan) and its
 * shortcut runs only after the gap; a scan throws the held keys away. A scan while a dialog is open is not used:
 * the field gets its text back and the till gives the error beep. Scans made during a lookup wait their turn.
 *
 * Shortcuts (function keys work everywhere, the others only when the cursor is not in a text field; none while a
 * dialog is open):
 *   F1 / ?        shortcuts help            F2 / /       product search        F3   customer search
 *   F4            discount                  F7           extra charges         F8   hold bill & start a new one
 *   F9            place order               F10 / Ctrl+Enter  save & print     Alt+1..5  switch bill
 *   ↑ ↓           select cart line          + / -        quantity of the selected line
 *   Delete        remove selected line      Shift+Delete clear the bill        Esc  close / cancel
 *   5 then *      next scan or add uses quantity 5 (quantity multiplier, like supermarket tills)
 */

const SCAN_MIN_LENGTH = 4;
const SCAN_MAX_GAP_MS = 100;     // longest pause between two scanner characters (key press times, not handling times)
const SCAN_MAX_AVG_MS = 35;      // a person types slower than this on average
const SOUND_KEY = 'pos_scan_sound';   // '0' mute, '1' normal, '2' loud
const SOUND_GAIN = { normal: 0.18, loud: 0.7 };

function isTextField(el) {
    if (!el || !el.tagName) return false;
    const tag = el.tagName.toLowerCase();
    if (tag === 'textarea' || el.isContentEditable) return true;
    if (tag !== 'input') return false;
    return !['checkbox', 'radio', 'button', 'submit', 'reset', 'file', 'range', 'color'].includes((el.type || '').toLowerCase());
}

/** A field that takes typed characters itself (text fields and drop-downs): its keys are not shortcuts. */
function isFormField(el) {
    return isTextField(el) || !!(el && el.tagName && el.tagName.toLowerCase() === 'select');
}

export default {
    data() {
        let level = 'normal';
        try { const v = localStorage.getItem(SOUND_KEY); level = v === '0' ? 'mute' : (v === '2' ? 'loud' : 'normal'); } catch (e) { /* default normal */ }
        return {
            scanSound: level !== 'mute',
            soundLevel: level,        // mute | normal | loud (header sound button)
            showSoundMenu: false,
            scanBusy: false,          // a scan lookup is running
            lastScan: null,           // { code, name, ok, at }
            selectedLine: -1,         // cart line chosen with the arrow keys
            flashLine: -1,            // cart line that was just added / changed (brief highlight)
            pendingQty: 1,            // quantity multiplier for the next add ("5 *")
            qtyDigits: '',            // digits typed before "*"
            showShortcuts: false,
        };
    },
    mounted() {
        // Non-reactive scanner state: changes on every key, nothing in the page shows it directly.
        this._scan = { buf: '', start: 0, last: 0, field: null, fieldValue: '' };
        this._held = [];          // printable keys waiting for the scan gap (see posFlushHeld)
        this._heldTimer = null;
        this._scanQueue = [];     // scans waiting for the running lookup
        this._flashTimer = null;
        window.addEventListener('keydown', this.posOnKeydown, true);
    },
    beforeUnmount() {
        window.removeEventListener('keydown', this.posOnKeydown, true);
        clearTimeout(this._heldTimer);
        clearTimeout(this._flashTimer);
        this._held = [];
        this._scanQueue = [];
        this._posGone = true;
        if (this._audio) {
            try { this._audio.close(); } catch (e) { /* closed */ }
        }
    },
    watch: {
        /** Shortcuts panel (F1): focus goes to its close button, and back to where it was when the panel closes. */
        showShortcuts(open) {
            if (open) {
                this._shortcutsReturn = document.activeElement;
                this.$nextTick(() => this.posFocus('.pos-shortcuts .btn-close'));
                return;
            }
            const back = this._shortcutsReturn;
            this._shortcutsReturn = null;
            const active = document.activeElement;
            // Only when the focus is still in the panel (or nowhere): "/" or a scan may have moved it on purpose.
            if (!active || active === document.body || (active.closest && active.closest('.pos-shortcuts'))) {
                if (back && back !== document.body && back.focus && document.contains(back)) {
                    try { back.focus({ preventScroll: true }); } catch (e) { /* gone */ }
                } else if (active && active !== document.body && active.blur) {
                    active.blur();
                }
            }
        },
    },
    computed: {
        posShortcuts() {
            const t = (k, f) => this.__(k, f);
            return [
                { keys: ['F1', '?'], label: t('pos_sc_help', 'Show / hide shortcuts') },
                { keys: ['F2', '/'], label: t('pos_sc_search', 'Search products') },
                { keys: ['F3'], label: t('pos_sc_customer', 'Search customer') },
                { keys: ['F4'], label: t('add_discount', 'Add discount') },
                { keys: ['F6'], label: t('calculator', 'Calculator') },
                { keys: ['Alt', 'R'], label: t('pos_sc_return', 'Return / refund') },
                { keys: ['F7'], label: t('add_additional_charges', 'Add additional charges') },
                { keys: ['F8'], label: t('pos_sc_hold', 'Hold bill and start a new one') },
                { keys: ['Alt', '1…5'], label: t('pos_sc_switch', 'Switch bill') },
                { keys: ['F9'], label: t('place_order', 'Place order') },
                { keys: ['F10', 'Ctrl+Enter'], label: t('save_and_print_bill', 'Save & print bill') },
                { keys: ['↑', '↓'], label: t('pos_sc_select_line', 'Select a cart line') },
                { keys: ['+', '−'], label: t('pos_sc_qty', 'Change quantity of the selected line') },
                { keys: ['Del'], label: t('pos_sc_remove', 'Remove the selected line') },
                { keys: ['Shift', 'Del'], label: t('clear_cart', 'Clear cart') },
                { keys: ['5', '*'], label: t('pos_sc_multiply', 'Next scan or add uses quantity 5') },
                { keys: ['Esc'], label: t('pos_sc_escape', 'Close / cancel') },
            ];
        },
    },
    methods: {
        /**
         * A POS dialog (payment, register, cash, return, bills, product, add-ons, discount, charges, customer) is open.
         * Read from the page's own flags, so a dialog counts as open as soon as it is asked for (before it is drawn).
         * The calculator and the shortcuts panel are not included: they have their own keys (see posOnKeydown).
         */
        posDialogOpen() {
            return !!(this.showPayment || this.needsRegister || this.addonDialog || this.productDialog || this.showDiscount
                || this.showCharges || this.showCustomerDialog || this.showBills || this.showReturn || this.cashMove
                || this.closeForm || this.closedSummary || document.querySelector('.pd-backdrop, .modal.show'));
        },
        /** A scan cannot be used now: a dialog or the calculator is open (the shortcuts panel just closes on a scan). */
        posScanBlocked() {
            return this.posDialogOpen() || !!this.showCalc;
        },

        // ------------------------------------------------------------------ keyboard entry point
        posOnKeydown(e) {
            // Leave every key to SweetAlert dialogs (confirm / error pop-ups) and to IME composition.
            if (e.isComposing || document.body.classList.contains('swal2-shown')) return;

            // When the key was pressed (event time), not when we get to handle it: a page redraw after the first
            // characters of a scan can delay the next handlers, which made a fast scan look like two bursts.
            const now = e.timeStamp > 0 ? e.timeStamp : performance.now();
            const s = this._scan;
            const key = e.key;
            const printable = !!key && key.length === 1 && !e.ctrlKey && !e.metaKey && !e.altKey;

            // 1. Barcode scanner detection (first, also while a dialog is open) ---------------------------
            if (printable) {
                if (now - s.last > SCAN_MAX_GAP_MS) {
                    // A new burst begins: remember the focused field and its text, to undo what the scanner types.
                    const el = document.activeElement;
                    s.buf = '';
                    s.start = now;
                    s.field = isTextField(el) ? el : null;
                    s.fieldValue = s.field ? s.field.value : '';
                }
                s.buf += key;
                s.last = now;
            }
            if ((key === 'Enter' || key === 'Tab') && s.buf.length >= SCAN_MIN_LENGTH && now - s.last <= SCAN_MAX_GAP_MS) {
                const avg = (s.last - s.start) / Math.max(1, s.buf.length - 1);
                if (avg <= SCAN_MAX_AVG_MS) {
                    e.preventDefault();
                    e.stopImmediatePropagation();
                    const code = s.buf.trim();
                    this.posRestoreField(s.field, s.fieldValue);
                    this.posDropHeld();               // the held keys were the scan, not shortcuts
                    s.buf = '';
                    s.last = 0;
                    if (this.posScanBlocked()) {
                        this.posScanRejected(code);   // never typed into a dialog (cash amounts, quantities…)
                        return;
                    }
                    this.showShortcuts = false;
                    this.posHandleScan(code);
                    return;
                }
            }
            if (key === 'Enter' || key === 'Tab') {
                s.buf = '';
            }

            // 2. Dialogs own the keyboard ------------------------------------------------------------------
            // Payment dialog: F9 pays, F10 saves and prints.
            if (this.showPayment && (key === 'F9' || key === 'F10')) {
                e.preventDefault();
                e.stopPropagation();
                this.confirmPayment(key === 'F10');
                return;
            }
            if (this.posDialogOpen()) {
                this.posDropHeld();
                return;
            }
            // The calculator (F6) takes the keyboard while it is open; F6 still closes it.
            if (this.showCalc) {
                if (key === 'F6') { e.preventDefault(); this.showCalc = false; }
                return;
            }

            // 3. Shortcuts ----------------------------------------------------------------------------------
            if (printable && key !== ' ' && !isFormField(document.activeElement)) {
                // Maybe the first characters of a scan: hold the key, run its shortcut after the gap.
                e.preventDefault();
                e.stopPropagation();
                this._held.push(key);
                clearTimeout(this._heldTimer);
                this._heldTimer = setTimeout(() => this.posFlushHeld(), SCAN_MAX_GAP_MS + 20);
                return;
            }
            this.posFlushHeld();   // keys typed before this one run first
            this.posHandleShortcut(e);
        },

        posRestoreField(field, value) {
            if (!field || !document.contains(field) || field.value === value) return;
            field.value = value;
            if (field.closest && field.closest('.pk-scan')) {
                // The scan box: its text comes back without a new product search. The scanner's characters queued one;
                // it is dropped, unless the restored text was typed before the scan and not searched yet.
                clearTimeout(this.searchTimeout);
                this.searchTerm = value;
                if (String(value).trim() !== (this._searchedTerm || '')) this.debounceSearch();
                return;
            }
            // Tell v-model about it (other text fields).
            field.dispatchEvent(new Event('input', { bubbles: true }));
        },

        posDropHeld() {
            clearTimeout(this._heldTimer);
            this._held = [];
        },

        /** The scan gap passed: the held keys were typed by a person, run their shortcuts in order. */
        posFlushHeld() {
            clearTimeout(this._heldTimer);
            const keys = this._held || [];
            this._held = [];
            if (!keys.length || this._posGone || this.posDialogOpen() || this.showCalc) return;
            keys.forEach(k => this.posRunCharShortcut(k));
        },

        /** Shortcut of one printable key (no text field focused). */
        posRunCharShortcut(key) {
            if (key === '?') { this.showShortcuts = !this.showShortcuts; return; }
            if (key === '/') { this.showShortcuts = false; this.posFocus('.pk-scan input'); return; }
            if (this.showShortcuts) return;

            // Quantity multiplier: digits, then "*" (or "x").
            if (/^[0-9]$/.test(key)) {
                this.qtyDigits = (this.qtyDigits + key).replace(/^0+/, '').slice(0, 4);
                return;
            }
            if ((key === '*' || key === 'x' || key === 'X') && this.qtyDigits) {
                this.pendingQty = Math.max(1, parseInt(this.qtyDigits, 10) || 1);
                this.qtyDigits = '';
                return;
            }

            const count = this.cart.length;
            if (!count) return;
            const line = this.selectedLine >= 0 && this.selectedLine < count ? this.selectedLine : count - 1;
            if (key === '+' || key === '=') {
                this.selectedLine = line;
                this.increaseQuantity(line, this.cart[line]);
                this.posFlash(line);
            } else if (key === '-' || key === '_') {
                this.selectedLine = line;
                this.decreaseQuantity(line);
                this.posFlash(line);
            }
        },

        /** Function keys, Ctrl / Alt combinations, Esc, arrows and Delete (no dialog is open here). */
        posHandleShortcut(e) {
            const key = e.key;
            const typing = isFormField(document.activeElement);
            const run = (fn) => { e.preventDefault(); e.stopPropagation(); fn(); };

            if (key === 'F1') return run(() => { this.showShortcuts = !this.showShortcuts; });
            if (key === 'Escape') {
                if (this.showShortcuts) return run(() => { this.showShortcuts = false; });
                if (this.showCustomerMenu) return run(() => { this.showCustomerMenu = false; });
                if (this.showSoundMenu) return run(() => { this.showSoundMenu = false; });
                if (this.showLangMenu || this.showUserMenu) return run(() => { this.showLangMenu = false; this.showUserMenu = false; });
                if (this.pendingQty !== 1 || this.qtyDigits) return run(() => this.posResetQty());
                if (typing) {
                    const el = document.activeElement;
                    if (el.closest('.pk-scan') && this.searchTerm) {
                        return run(() => { this.searchTerm = ''; this.currentPage = 1; this.getProducts(); });
                    }
                    return run(() => el.blur());
                }
                return;
            }
            // The shortcuts panel is a dialog too: only F1 / ? / Esc while it is open; Tab stays on its close button.
            if (this.showShortcuts) {
                if (key === 'Tab') run(() => this.posFocus('.pos-shortcuts .btn-close'));
                return;
            }

            // Function keys and Ctrl / Alt combinations work everywhere (also while typing).
            switch (key) {
                case 'F2': return run(() => this.posFocus('.pk-scan input'));
                case 'F3': return run(() => { if (!this.showCustomerMenu) this.toggleCustomerMenu(); else this.posFocus('.pk-customer-menu input'); });
                case 'F4': return run(() => { if (this.cart.length) this.showDiscountModal(); });
                case 'F6': return run(() => { this.showCalc = !this.showCalc; });
                case 'F7': return run(() => { if (this.cart.length) this.showAdditionalChargeModal(); });
                case 'F8': return run(() => { if (this.tabs.length < 5) this.addNewTab(); else toastr.warning(this.__('pos_max_bills', 'You can hold up to 5 bills')); });
                case 'F9': return run(() => { if (this.cart.length && this.canSubmitBill) this.openPayment(); });
                case 'F10': return run(() => { if (this.cart.length && this.canSubmitBill) this.placeOrder(true); });
                default: break;
            }
            if (key === 'Enter' && (e.ctrlKey || e.metaKey)) {
                return run(() => { if (this.cart.length && this.canSubmitBill) this.placeOrder(true); });
            }
            if (e.altKey && !e.ctrlKey && (e.code === 'KeyR' || key === 'r' || key === 'R' || key === '®')) {
                return run(() => { if (this.canSell) this.openReturn(); });
            }
            // Alt+1..5 by key position (e.code): on macOS Option+1 types "¡", so e.key is not the digit.
            const digit = /^Digit([1-5])$/.exec(e.code || '') || /^([1-5])$/.exec(key);
            if (e.altKey && !e.ctrlKey && digit) {
                const index = Number(digit[1]) - 1;
                if (index < this.tabs.length) return run(() => this.switchTab(index));
                return;
            }

            // Everything below only when the cursor is not in a text field.
            if (typing || e.ctrlKey || e.metaKey || e.altKey) return;
            const count = this.cart.length;
            if (!count) return;
            if (key === 'ArrowDown' || key === 'ArrowUp') {
                return run(() => {
                    const cur = this.selectedLine < 0 ? (key === 'ArrowDown' ? -1 : count) : this.selectedLine;
                    this.selectedLine = Math.min(count - 1, Math.max(0, cur + (key === 'ArrowDown' ? 1 : -1)));
                    this.posScrollToLine(this.selectedLine);
                });
            }
            const line = this.selectedLine >= 0 && this.selectedLine < count ? this.selectedLine : count - 1;
            if (key === 'Delete') {
                if (e.shiftKey) return run(() => this.clearCart());
                return run(() => {
                    this.removeFromCart(line);
                    this.selectedLine = Math.min(line, this.cart.length - 1);
                });
            }
        },

        posFocus(selector) {
            const el = document.querySelector(selector);
            if (el) {
                el.focus();
                if (el.select) el.select();
            }
        },

        posResetQty() {
            this.pendingQty = 1;
            this.qtyDigits = '';
        },

        /** Quantity for the next add (multiplier), then back to 1. */
        posTakeQty() {
            const qty = this.pendingQty;
            this.posResetQty();
            return qty;
        },

        // ------------------------------------------------------------------ scan
        /** A scanned (or typed + Enter) code. fromBox: typed in the search box, so "not found" searches instead. */
        posHandleScan(code, opts = {}) {
            if (!code) return;
            this._scanQueue.push({ code, qty: this.posTakeQty(), fromBox: !!opts.fromBox });
            if (!this.scanBusy) this.posNextScan();
        },

        async posNextScan() {
            const job = this._scanQueue.shift();
            if (!job || this._posGone) return;
            if (this.posScanBlocked()) {
                // An earlier scan opened a dialog (add-ons): the waiting scans are not used.
                this.posRejectQueued(job);
                return;
            }
            this.scanBusy = true;
            try {
                const res = await axios.get('/api/seller/pos/scan', { params: { code: job.code } });
                const product = res.data && res.data.status ? res.data.data : null;
                if (this._posGone) return;
                if (this.posScanBlocked()) {
                    // A dialog opened during the lookup (e.g. add-ons of the scan before): this scan is not used.
                    this.posRejectQueued(job);
                    return;
                }
                if (product) {
                    if (job.fromBox) { this.searchTerm = ''; this.currentPage = 1; this.getProducts(); }
                    this.posAddScanned(product, job.qty, job.code);
                } else if (job.fromBox) {
                    this.posSearchInstead();
                } else {
                    this.posScanFailed(job.code, (res.data && res.data.message) || this.__('product_not_found', 'Product not found'));
                }
            } catch (err) {
                if (job.fromBox && err && err.response) {
                    this.posSearchInstead();
                } else if (err && !err.response) {
                    this.posScanFailed(job.code, this.__('pos_scan_network_error', 'Could not look up the code. Check the connection.'));
                } else {
                    this.posScanFailed(job.code, this.__('product_not_found', 'Product not found'));
                }
            } finally {
                this.scanBusy = false;
                if (this._scanQueue.length) this.posNextScan();
            }
        },

        /** The scan (and every scan waiting after it) is not used: a dialog is open. */
        posRejectQueued(job) {
            [job, ...this._scanQueue].forEach(j => this.posScanRejected(j.code));
            this._scanQueue = [];
        },

        /** A code typed in the search box matched no barcode: it is a product name (e.g. "Pepsi500ml"), search for it. */
        posSearchInstead() {
            this.currentPage = 1;
            this.getProducts();
        },

        posScanFailed(code, message) {
            this.posBeep(false);
            this.lastScan = { code, name: '', ok: false, at: Date.now() };
            toastr.error(`${message} (${code})`);
        },

        /** A scan while a dialog is open: not used (the field got its text back). */
        posScanRejected(code) {
            this.posBeep(false);
            this.lastScan = { code, name: '', ok: false, at: Date.now() };
            toastr.warning(`${this.__('pos_scan_dialog_open', 'Scan not used: close the open window first.')} (${code})`);
        },

        /** A scanned product goes straight into the bill (first available size; see posUi.quickAdd). */
        posAddScanned(product, qty, code) {
            const ok = this.quickAdd(product, qty);
            this.lastScan = { code, name: product.name, ok, at: Date.now() };   // the cart beeps when the item goes in
        },

        // ------------------------------------------------------------------ feedback
        posFlash(index) {
            if (index < 0) return;
            this.selectedLine = index;
            this.flashLine = index;
            this.posScrollToLine(index);
            clearTimeout(this._flashTimer);
            this._flashTimer = setTimeout(() => { this.flashLine = -1; }, 900);
        },

        posScrollToLine(index) {
            this.$nextTick(() => {
                const el = document.querySelectorAll('.pk-cart .pk-line')[index];
                if (el && el.scrollIntoView) el.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
            });
        },

        /** Header sound button: mute, normal or loud; plays a sample so the cashier hears the new level. */
        setSoundLevel(level) {
            this.soundLevel = level;
            this.scanSound = level !== 'mute';
            this.showSoundMenu = false;
            try { localStorage.setItem(SOUND_KEY, level === 'mute' ? '0' : (level === 'loud' ? '2' : '1')); } catch (e) { /* not remembered */ }
            if (this.scanSound) this.posBeep(true);
        },

        /** Short till beep: one high tone for OK, two low tones for an error. */
        posBeep(ok) {
            if (!this.scanSound) return;
            try {
                const Ctx = window.AudioContext || window.webkitAudioContext;
                if (!Ctx) return;
                this._audio = this._audio || new Ctx();
                const ctx = this._audio;
                if (ctx.state === 'suspended') ctx.resume();
                const tones = ok ? [[1046, 0, this.soundLevel === 'loud' ? 0.14 : 0.09]] : [[220, 0, 0.12], [180, 0.16, 0.14]];
                tones.forEach(([freq, delay, length]) => {
                    const osc = ctx.createOscillator();
                    const gain = ctx.createGain();
                    osc.type = ok ? 'sine' : 'square';
                    osc.frequency.value = freq;
                    const t0 = ctx.currentTime + delay;
                    gain.gain.setValueAtTime(0.0001, t0);
                    gain.gain.exponentialRampToValueAtTime(SOUND_GAIN[this.soundLevel] || SOUND_GAIN.normal, t0 + 0.01);
                    gain.gain.exponentialRampToValueAtTime(0.0001, t0 + length);
                    osc.connect(gain).connect(ctx.destination);
                    osc.start(t0);
                    osc.stop(t0 + length + 0.02);
                });
            } catch (e) { /* no sound available */ }
        },
    },
};
