/**
 * POS screen behaviour (mixin for PointOfSale.vue): tap-to-add product cards, card state (discount, stock, in cart),
 * category chips, stock filter, sort, grid / list view, the customer menu and full screen.
 */
import PosCalculator from './PosCalculator.vue';
import Auth from '../../../Auth.js';
import { switchThemeWithReveal } from '../../../utils/themeTransition.js';

const VIEW_KEY = 'pos_view_mode';
const LOW_STOCK = 10;
const LAYOUT_KEY = 'pos_layout';   // cart right | left | wide

export default {
    components: { PosCalculator },
    data() {
        let view = 'grid';
        let layout = 'right';
        try { layout = ['right', 'left', 'wide'].includes(localStorage.getItem(LAYOUT_KEY)) ? localStorage.getItem(LAYOUT_KEY) : 'right'; } catch (e) { /* default */ }
        try { view = localStorage.getItem(VIEW_KEY) === 'list' ? 'list' : 'grid'; } catch (e) { /* default */ }
        return {
            viewMode: view,
            stockFilter: '',          // '' all | in | low | out
            sortBy: '',               // '' newest (API default) | name_asc | name_desc | price_asc | price_desc
            showCustomerMenu: false,
            showLangMenu: false,
            showUserMenu: false,
            posLayout: layout,
            posLanguages: [],
            showCalc: false,
            isOnline: typeof navigator === 'undefined' ? true : navigator.onLine !== false,
            isBrowserFullscreen: false,
            isDarkTheme: typeof document !== 'undefined' && document.body.classList.contains('theme-dark'),
        };
    },
    mounted() {
        window.addEventListener('online', this.posOnlineChanged);
        window.addEventListener('offline', this.posOnlineChanged);
        document.addEventListener('fullscreenchange', this.posFullscreenChanged);
        document.addEventListener('mousedown', this.posCloseMenus);
    },
    beforeUnmount() {
        window.removeEventListener('online', this.posOnlineChanged);
        window.removeEventListener('offline', this.posOnlineChanged);
        document.removeEventListener('fullscreenchange', this.posFullscreenChanged);
        document.removeEventListener('mousedown', this.posCloseMenus);
    },
    computed: {
        soundOptions() {
            return [
                { value: 'mute', icon: 'bi bi-volume-mute', label: this.__('pos_sound_mute', 'Mute') },
                { value: 'normal', icon: 'bi bi-volume-down', label: this.__('pos_sound_normal', 'Normal') },
                { value: 'loud', icon: 'bi bi-volume-up', label: this.__('pos_sound_loud', 'Loud') },
            ];
        },
        soundIcon() {
            return (this.soundOptions.find(o => o.value === this.soundLevel) || this.soundOptions[1]).icon;
        },
        layoutOptions() {
            return [
                { value: 'right', icon: 'bi bi-layout-sidebar-reverse', label: this.__('pos_layout_cart_right', 'Cart on the right') },
                { value: 'left', icon: 'bi bi-layout-sidebar', label: this.__('pos_layout_cart_left', 'Cart on the left') },
                { value: 'wide', icon: 'bi bi-layout-three-columns', label: this.__('pos_layout_cart_wide', 'Wide cart') },
            ];
        },
        userName() {
            const u = this.authUser || {};
            return u.username || u.name || this.storeName || '';
        },
        userInitial() {
            return String(this.userName || '?').trim().charAt(0).toUpperCase() || '?';
        },
        currentLangCode() {
            try { return localStorage.getItem('lang') || 'en'; } catch (e) { return 'en'; }
        },
        categoryChips() {
            const list = this.categories || [];
            // Once the API sends product counts, hide categories the store has nothing in.
            return list.some(c => c.product_count !== undefined) ? list.filter(c => c.product_count > 0) : list;
        },
        stockFilterOptions() {
            return [
                { value: '', label: this.__('all', 'All') },
                { value: 'in', label: this.__('in_stock', 'In stock') },
                { value: 'low', label: this.__('low_stock', 'Low stock') },
                { value: 'out', label: this.__('out_of_stock', 'Out of stock') },
            ];
        },
        sortOptions() {
            return [
                { value: '', label: this.__('newest_first', 'Newest first') },
                { value: 'name_asc', label: this.__('name_a_z', 'Name (A - Z)') },
                { value: 'name_desc', label: this.__('name_z_a', 'Name (Z - A)') },
                { value: 'price_asc', label: this.__('price_low_high', 'Price: low to high') },
                { value: 'price_desc', label: this.__('price_high_low', 'Price: high to low') },
            ];
        },
        paymentOptions() {
            return [
                { id: 'cash', name: this.__('cash'), icon: 'bi bi-cash-stack' },
                { id: 'card', name: this.__('card', 'Card'), icon: 'bi bi-credit-card' },
                { id: 'upi', name: this.__('upi'), icon: 'bi bi-phone' },
            ];
        },
        /** The product cards with their state, worked out once per change (not once per binding in the template). */
        productCards() {
            return (this.products || []).map(product => {
                const s = this.cardState(product);
                const plain = s.usable.length === 1 ? this.plainLineIndex[s.usable[0].id] : undefined;
                s.line = plain === undefined ? -1 : plain;        // its cart line (stepper on the card), or -1
                s.inCart = this.inCartMap[product.id] || 0;
                return { product, s };
            });
        },
    },
    methods: {
        // ------------------------------------------------------------------ card helpers
        variantLabel(v) {
            if (!v) return '';
            return `${v.measurement || ''}${v.measurement_unit_name ? ' ' + v.measurement_unit_name : ''}`.trim();
        },
        /** Variants that can be sold now (active and in stock, or unlimited stock). */
        usableVariants(product) {
            return (product.variants || []).filter(v => Number(v.status) !== 0 && (product.is_unlimited_stock || Number(v.stock) > 0));
        },
        cardState(product) {
            const usable = this.usableVariants(product);
            const variant = usable[0] || (product.variants || [])[0] || null;
            const out = !variant || usable.length === 0;
            const price = variant ? Number(variant.price) : 0;
            const sale = variant && Number(variant.discounted_price) > 0 ? Number(variant.discounted_price) : price;
            const off = variant && price > 0 && sale < price ? Math.round((1 - sale / price) * 100) : 0;
            let level = 'ok';
            let stockText = this.__('in_stock', 'In stock');
            if (out) {
                level = 'out';
                stockText = this.__('out_of_stock', 'Out of stock');
            } else if (!product.is_unlimited_stock) {
                const stock = usable.reduce((sum, v) => sum + Number(v.stock || 0), 0);
                level = stock <= LOW_STOCK ? 'low' : 'ok';
                stockText = `${stock} ${this.__('in_stock_lower', 'in stock')}`;
            }
            return { variant, usable, out, unitPrice: sale, off, level, stockText };
        },

        // ------------------------------------------------------------------ adding
        /**
         * Tap a card / scan: add straight away with the first available size. Optional add-ons are skipped (they can be
         * chosen from the ⓘ dialog); required add-ons still open the add-on dialog. Returns false when nothing was added.
         */
        quickAdd(product, qty = null) {
            const usable = this.usableVariants(product);
            if (!usable.length) {
                this.posBeep(false);
                toastr.error(`${product.name}: ${this.__('out_of_stock', 'Out of stock')}`);
                return false;
            }
            const amount = qty === null ? this.posTakeQty() : qty;
            const required = (product.addon_groups || []).some(g => g.is_required);
            if (required) {
                this.pendingQty = amount;
                this.openAddonDialog(product, usable[0]);
                return true;
            }
            if (this.pushVariantToCart(product, usable[0], [], amount) === false) {
                this.posBeep(false);
                return false;
            }
            this.posFlashVariant(usable[0].id);
            return true;
        },
        /** Highlight the cart line (without add-ons) of a size that was just added. */
        posFlashVariant(variantId) {
            this.$nextTick(() => {
                const index = this.plainLineIndex[variantId];
                this.posFlash(index === undefined ? this.cart.length - 1 : index);
            });
        },
        /** Tap on a product card: add it (the cart beeps on every add / quantity change). */
        posTapAdd(product) {
            this.quickAdd(product);
        },
        // ------------------------------------------------------------------ top bar
        /**
         * Enter / Add in the scan box: text that may be a code (one word, 4+ characters, a digit) is looked up first and
         * added; when no product has that code (e.g. "Pepsi500ml") it is searched as a name. Other text just searches.
         */
        submitScanBox() {
            const text = String(this.searchTerm || '').trim();
            if (!text) return;
            clearTimeout(this.searchTimeout);
            if (/^\S{4,}$/.test(text) && /\d/.test(text)) {
                this.posHandleScan(text, { fromBox: true });
                return;
            }
            this.currentPage = 1;
            this.getProducts();
        },
        toggleCustomerMenu() {
            this.showCustomerMenu = !this.showCustomerMenu;
            if (this.showCustomerMenu) {
                if (!this.filteredUsers || !this.filteredUsers.length) this.searchCustomers();
                this.$nextTick(() => {
                    const input = this.$refs.customerMenu && this.$refs.customerMenu.querySelector('input');
                    if (input) input.focus();
                });
            }
        },
        posCloseMenus(e) {
            if (this.showCustomerMenu && this.$refs.customerMenu && !this.$refs.customerMenu.contains(e.target)) {
                this.showCustomerMenu = false;
            }
            if (this.showLangMenu && this.$refs.langMenu && !this.$refs.langMenu.contains(e.target)) this.showLangMenu = false;
            if (this.showUserMenu && this.$refs.userMenu && !this.$refs.userMenu.contains(e.target)) this.showUserMenu = false;
            if (this.showSoundMenu && this.$refs.soundMenu && !this.$refs.soundMenu.contains(e.target)) this.showSoundMenu = false;
        },
        /** Log out from the POS (same steps as the panel header): clear the language session, sign out, seller login. */
        posLogout() {
            const ask = typeof this.$confirmAction === 'function'
                ? this.$confirmAction(this.__('pos_logout_confirm', 'Log out of the POS? Held bills stay saved on this device.'), { confirmText: this.__('logout', 'Logout') })
                : Promise.resolve(window.confirm(this.__('pos_logout_confirm', 'Log out of the POS? Held bills stay saved on this device.')));
            ask.then(ok => {
                if (!ok) return;
                const done = () => {
                    Auth.logout();
                    setTimeout(() => { window.location.href = '/seller/login'; }, 300);
                };
                axios.post(this.$apiUrl + '/clear_language_session').then(done).catch(done);
            });
        },
        setPosLayout(value) {
            this.posLayout = value;
            try { localStorage.setItem(LAYOUT_KEY, value); } catch (e) { /* this visit only */ }
        },
        toggleLangMenu() {
            this.showLangMenu = !this.showLangMenu;
            if (this.showLangMenu && !this.posLanguages.length) {
                axios.get(this.$apiUrl + '/system_languages', { params: { system_type: 4 } }).then(({ data }) => {
                    this.posLanguages = data && Array.isArray(data.data) ? data.data : [];
                }).catch(() => { this.posLanguages = []; });
            }
        },
        /** Same as the panel header: save the language for the session, then reload (direction is applied on load). */
        switchLanguage(code) {
            this.showLangMenu = false;
            if (code === this.currentLangCode) return;
            try { localStorage.setItem('lang', code); localStorage.removeItem('language'); } catch (e) { /* session only */ }
            axios.post(this.$apiUrl + '/change_language', { language: code }).finally(() => {
                window.location.href = window.location.href.split('?')[0].split('#')[0] + '?_t=' + Date.now();
            });
        },
        selectCategory(id) {
            this.selectedCategory = id;
            this.currentPage = 1;
            this.getProducts();
        },
        setStockFilter(value) {
            this.stockFilter = value;
            this.currentPage = 1;
            this.getProducts();
        },
        setViewMode(mode) {
            this.viewMode = mode;
            try { localStorage.setItem(VIEW_KEY, mode); } catch (e) { /* not remembered */ }
        },
        /** Light / dark theme, the same setting as the panel header's toggle (localStorage user-theme). */
        toggleTheme(event) {
            const theme = document.body.classList.contains('theme-dark') ? 'theme-light' : 'theme-dark';
            // Same wipe as the panel header's toggle.
            switchThemeWithReveal(() => {
                try { localStorage.setItem('user-theme', theme); } catch (e) { /* this page only */ }
                document.body.classList.remove('theme-light', 'theme-dark');
                document.body.classList.add(theme);
                this.isDarkTheme = theme === 'theme-dark';
            }, event);
        },
        toggleFullscreen() {
            try {
                if (document.fullscreenElement) document.exitFullscreen();
                else document.documentElement.requestFullscreen();
            } catch (e) { /* not allowed */ }
        },
        posFullscreenChanged() {
            this.isBrowserFullscreen = !!document.fullscreenElement;
        },
        posOnlineChanged() {
            this.isOnline = navigator.onLine !== false;
        },
        openReturn() {
            if (typeof this.openReturnModal === 'function') {
                this.openReturnModal();
            } else {
                toastr.info(this.__('coming_soon', 'Coming soon'));
            }
        },
    },
};
