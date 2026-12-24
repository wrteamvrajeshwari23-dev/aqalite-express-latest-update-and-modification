<template>
    <div id="app">
        <!-- Announcement banner: Settings > System > Announcement Banner -->
        <div class="global-announcement-banner" role="note" v-if="announcementVisible">
            <i class="fa fa-exclamation-circle"></i>
            <div class="announcement-ticker">
                <div class="announcement-track">
                    <span>{{ announcementText }}</span>
                    <span aria-hidden="true">{{ announcementText }}</span>
                </div>
            </div>
        </div>
        <div id="sidebar" class="active">
            <div class="sidebar-wrapper active">
                <div class="sidebar-header">
                    <div class="d-flex justify-content-between">
                        <div class="logo">
                            <router-link to="/seller"
                                style="display: flex; align-items: center; justify-content: flex-start;">
                                <img class="container-logo logo-light" v-if="$appLogo != ''" :src="$storageUrl + $appLogo"
                                    :alt="__('logo', 'Logo')" srcset="" />
                                <img class="container-logo logo-light" v-else :src="$baseUrl + '/images/logo.png'" :alt="__('logo', 'Logo')"
                                    srcset="" />
                                <img class="container-logo logo-dark" v-if="$appDarkLogo" :src="$storageUrl + $appDarkLogo"
                                    :alt="__('logo', 'Logo')" srcset="" />
                            </router-link>
                        </div>
                    </div>
                    <div class="toggler" style="position: absolute; top: 0; right: 0; display: none !important;">
                        <a href="javascript:void(0)" class="sidebar-hide"><i
                                class="bi bi-x bi-middle"></i></a>
                    </div>
                </div>
                <div class="sidebar-menu">
                    <sidebar-nav panel="seller" :groups="menuGroups" :counts="menuCounts"
                        :default-pins="['orders', 'chat', 'products']" @navigate="closeSideBarMenu()"></sidebar-nav>
                </div>
                <button class="sidebar-toggler btn x"><i data-feather="x"></i></button>
            </div>
        </div>

        <div id="main">
            <vertical-header></vertical-header>
            <div class="main-content">
                <!-- while the next page's code downloads, show its skeleton instead of the old page -->
                <skeleton-page v-if="navigation.pending" :variant="navigation.variant"></skeleton-page>
                <div v-show="!navigation.pending">
                    <router-view></router-view>
                </div>
            </div>
            <the-footer></the-footer>
        </div>

        <!-- Blocked Status Modal -->
        <b-modal ref="seller-blocked-modal" id="seller-blocked-modal" :title="__('account_blocked', 'Account Blocked')" :no-close-on-backdrop="true" :no-close-on-esc="true"
            :no-header-close="true" centered @ok="handleBlockedLogout">
            <div class="text-center">
                <i class="fa fa-ban" style="font-size: 48px;"></i>
                <h5 class="mt-3">{{ __('you_are_blocked_by_admin', 'You are blocked by admin') }}</h5>
                <h6>{{ __('reason', 'Reason') }}: {{ remark }}</h6>
                <p class="text-muted">{{ __('account_blocked_by_admin_contact_admin', 'Your account has been blocked by admin. Please contact admin to unblock your account.') }}</p>
            </div>
            <template #footer="{ ok }">
                <b-button variant="primary" @click="ok()">
                    {{ __('ok', 'OK') }}
                </b-button>
            </template>
        </b-modal>
    </div>
</template>

<script>
import { createVisiblePoller } from '../utils/visiblePoller';
import { applySidebarMode, cycleSidebarMode, isDesktopSidebar } from '../utils/sidebarMode';
import TheSidebar from './TheSidebar'
import SidebarNav from '../components/SidebarNav.vue'
import { chatEvents, playChime, showDesktop } from '../utils/chatNotifier';

import TheFooter from './TheFooter'
import VerticalHeader from './VerticalHeader'
import { reportsSidebarItems } from '../views/Reports/reportsMenu.js';
import Auth from "../Auth";
import { isSellerUser, sellerUserCan } from "../SellerUser.js";
import { navigationState } from "../utils/loadingFeedback";
import axios from "axios";

export default {
    name: 'TheContainerSeller',
    components: {
        TheSidebar,
        SidebarNav,

        TheFooter,
        VerticalHeader
    },
    created() {
        // this.updateCurrency(window.localStorage.getItem('currency'));
        this.checkPermissions();
        this.checkSellerStatus();
        axios.get(this.$apiUrl + '/shiprocket/status').then(r => {
            const d = r.data && r.data.status === 1 ? r.data.data : null;
            this.shiprocketOn = !!(d && d.addon_ready && d.mode !== 'disabled');
        }).catch(() => {});
    },
    watch: {
        '$route': 'checkPermissions'
    },
    mounted() {
        this.observeBannerHeight();
        this.offChatUnread = chatEvents.on('unread', n => { this.chatUnread = Number(n) || 0; });
        window.addEventListener('panel-announcement-updated', this.onAnnouncementUpdated);
        //lang
        if (window.localStorage.getItem('lang')) {
            this.lang = window.localStorage.getItem('lang');
        }

        // Start periodic status check every 30 seconds
        // Status check every 30 s, paused while the tab is hidden (checked again when it comes back).
        this.statusCheckInterval = createVisiblePoller(() => {
            this.checkSellerStatus();
        }, 30000, { immediate: false });
        this.statusCheckInterval.start();

        // Menu badges, every 60 s while the tab is visible.
        this.menuCountsPoller = createVisiblePoller(() => this.loadMenuCounts(), 60000);
        this.menuCountsPoller.start();

        if (window.innerWidth < 1200) {
            document.getElementById('sidebar')?.classList?.remove('active');
        }
        // Update backdrop when sidebar opens/closes on small screens - click outside to close
        const updateSidebarBackdrop = () => {
            const sidebar = document.getElementById('sidebar');
            const backdrop = document.querySelector('.sidebar-backdrop');
            const isSmallScreen = window.innerWidth < 1200;
            const isActive = sidebar?.classList?.contains('active');
            if (backdrop) backdrop.remove();
            if (isSmallScreen && isActive) {
                const b = document.createElement('div');
                b.className = 'sidebar-backdrop';
                b.addEventListener('click', () => {
                    sidebar?.classList?.remove('active');
                    updateSidebarBackdrop();
                });
                document.body.appendChild(b);
            }
        };
        window.addEventListener('resize', (event) => {
            var w = window.innerWidth;
            if (w < 1200) {
                document.getElementById('sidebar')?.classList?.remove('active');
                applySidebarMode(); // small screens: drawer, no icon rail
                updateSidebarBackdrop();
            } else {
                applySidebarMode(); // desktop: the saved side menu mode (show / mini / hide)
                updateSidebarBackdrop();
            }
        });
        applySidebarMode(); // saved side menu mode for this session
        document.querySelector('.burger-btn').addEventListener('click', () => {
            // Desktop: Show -> Minimize -> Hide -> Show (kept for this session). Small screens: open / close the drawer.
            if (isDesktopSidebar()) {
                cycleSidebarMode();
            } else {
                document.getElementById('sidebar')?.classList?.toggle('active');
            }
            updateSidebarBackdrop();
        });
        document.querySelector('.sidebar-hide').addEventListener('click', () => {
            document.getElementById('sidebar')?.classList?.toggle('active');
            updateSidebarBackdrop();
        });
        // Perfect Scrollbar Init
        if (typeof PerfectScrollbar.default == 'function') {
            const container = document.querySelector(".sidebar-wrapper");
            const ps = new PerfectScrollbar.default(container, {
                wheelPropagation: false
            });
        }
        // Scroll into active sidebar
        this.scrollSidebarToActive()
    },
    beforeUnmount() {
        if (this.offChatUnread) this.offChatUnread();
        if (this.bannerObserver) this.bannerObserver.disconnect();
        window.removeEventListener('panel-announcement-updated', this.onAnnouncementUpdated);
        // Clear the status check interval when component is destroyed
        if (this.statusCheckInterval) {
            this.statusCheckInterval.stop();
        }
        if (this.menuCountsPoller) this.menuCountsPoller.stop();
    },
    data: function () {
        return {
            // { enabled, messages: { langCode: text } | null } from welcome.blade.php; null = never configured
            announcement: window.panelAnnouncement || { enabled: true, messages: null },
            // Shiprocket switched on for the store (admin's or sellers' own accounts): shows Settings > Shiprocket
            shiprocketOn: false,
            navigation: navigationState,
            lang: 'en',
            statusCheckInterval: null,
            remark: '',
            chatUnread: 0,
            // Menu badges: open return requests / pending delivery-boy join requests (loadMenuCounts, every 60 s)
            openReturns: 0,
            fleetRequests: 0,
            // New orders (Received) / self-pickup orders waiting (Pending): badges, and a chime + desktop notice on a rise
            newOrders: null,
            selfPickupPending: null,
            menuCountsPoller: null,
            // Side menu, in the sections shown by <sidebar-nav> (key = stable id for pins; group = section).
            // visibleSidebarItems drops what a seller user's role does not allow; checkPermissions() reads the urls.
            sidebarItems: [
                // Overview
                { key: 'dashboard', group: 'overview', name: __('dashboard'), icon: 'tachometer-alt', url: '/seller', permission: 'manage_dashboard' },
                // Sales
                { key: 'orders', group: 'sales', name: __('orders'), icon: 'shopping-cart', url: '/seller/orders', permission: 'order_list', badge: 'new_orders' },
                { key: 'order_groups', group: 'sales', name: __('order_groups', 'Order Groups'), icon: 'th-list', url: '/seller/order_groups', permission: 'order_list' },
                { key: 'self_pickup', group: 'sales', name: __('self_pickup_orders'), icon: 'box-open', url: '/seller/self_pickup_orders', permission: 'self_pickup_order_list', badge: 'self_pickup_pending' },
                { key: 'return_requests', group: 'sales', name: __('return_requests'), icon: 'retweet', url: '/seller/return_requests', permission: 'return_request_list', badge: 'open_returns' },
                { key: 'abandoned_carts', group: 'sales', name: __('abandoned_carts'), icon: 'cart-arrow-down', url: '/seller/carts', permission: 'seller_cart_list' },
                { key: 'chat', group: 'sales', name: __('chat', 'Chat'), icon: 'comments', url: '/seller/chat', permission: 'seller_chat', badge: 'chat_unread' },
                { key: 'pos', group: 'sales', name: __('point_of_sale'), icon: 'calculator', url: '/seller/point_of_sale', permission: ['seller_pos_view', 'seller_pos_sell', 'seller_pos_order_update'] },
                { key: 'cash_registers', group: 'sales', name: __('cash_registers', 'Cash registers'), icon: 'cash-register', url: '/seller/pos_registers', permission: ['seller_pos_register_list', 'seller_pos_register_open'] },
                // Catalog
                {
                    key: 'products', group: 'catalog', name: __('products'), icon: 'cube', permission: 'product_list', submenu: [
                        { name: __('manage_products'), url: '/seller/manage_products', permission: 'product_list' },
                        { name: __('add_product'), url: '/seller/manage_products/create', permission: 'product_create' },
                        { name: __('media'), url: '/seller/media', permission: 'manage_media' },
                        { name: __('bulk_upload'), url: '/seller/bulk_upload', permission: 'manage_product_bulk_upload' },
                        { name: __('bulk_update'), url: '/seller/bulk_update', permission: 'seller_product_bulk_update' },
                    ]
                },
                { key: 'categories', group: 'catalog', name: __('categories'), icon: 'bullseye', url: '/seller/categories', permission: 'category_list' },
                { key: 'stock', group: 'catalog', name: __('stock_management'), icon: 'cubes', url: '/seller/manage_stock', permission: 'stock_management' },
                { key: 'reels', group: 'catalog', name: __('reels', 'Scroll & Shop'), icon: 'film', url: '/seller/reels', permission: 'product_list' },
                { key: 'stock_alerts', group: 'catalog', name: __('stock_alerts', 'Stock Alerts'), icon: 'bell', url: '/seller/stock_alerts', permission: 'stock_management' },
                {
                    key: 'catalog_setup', group: 'catalog', name: __('catalog_setup', 'Catalog setup'), icon: 'sliders-h', permission: 'product_list', submenu: [
                        { name: __('brands'), url: '/seller/brands', permission: 'brands' },
                        { name: __('attributes'), url: '/seller/attributes', permission: 'attributes' },
                        { name: __('addons'), url: '/seller/addons', permission: 'addons' },
                        { name: __('taxes'), url: '/seller/taxes', permission: 'taxes' },
                    ]
                },
                { key: 'custom_fields', group: 'catalog', name: __('custom_fields'), icon: 'list-alt', url: '/seller/custom_fields', permission: 'seller_custom_field_list' },
                // Storefront: the seller's own Page Builder pages
                { key: 'store_pages', group: 'storefront', name: __('store_pages', 'Store pages'), icon: 'store', url: '/seller/store_pages', permission: 'seller_page_builder_list' },
                // Delivery
                { key: 'my_delivery_boys', group: 'delivery', name: __('my_delivery_boys', 'My Delivery Boys'), icon: 'motorcycle', url: '/seller/my_delivery_fleet', permission: 'seller_delivery_boy_list' },
                { key: 'delivery_fleet_cash', group: 'delivery', name: __('cash_collection', 'Cash Collection'), icon: 'money-bill-wave', url: '/seller/delivery_fleet/cash_collection', permission: 'seller_delivery_boy_list' },
                { key: 'delivery_requests', group: 'delivery', name: __('dlivery_boy_requests', 'Delivery Boy Requests'), icon: 'user-plus', url: '/seller/delivery_boy_requests', permission: 'seller_delivery_request_list', badge: 'fleet_requests' },
                { key: 'delivery_salary', group: 'delivery', name: __('delivery_boy_salary', 'Delivery Boy Salary'), icon: 'file-invoice-dollar', url: '/seller/delivery_boy_salary', permission: 'seller_delivery_salary_list' },
                // Finance
                { key: 'withdrawals', group: 'finance', name: __('withdrawal_requests'), icon: 'credit-card', url: '/seller/withdrawal_requests', permission: ['seller_withdrawal_list', 'seller_withdrawal_create'] },
                { key: 'wallet', group: 'finance', name: __('wallet_transactions'), icon: 'wallet', url: '/seller/seller_wallet_transactions', permission: 'seller_wallet_list' },
                {
                    key: 'reports', group: 'finance', name: __('reports'), icon: 'chart-bar', permission: ['sales_reports', 'product_sales_reports', 'seller_pos_report'], submenu: [
                        // "All reports" (grouped cards), then every report in topic order (POS last); see reportsMenu.js
                        ...reportsSidebarItems('seller'),
                    ]
                },
                // Settings
                { key: 'settings', group: 'settings', name: __('settings'), icon: 'cog', url: '/seller/invoice_settings', permission: ['seller_settings_view', 'seller_settings_update'] },
                { key: 'shiprocket', group: 'settings', name: __('shiprocket', 'Shiprocket'), icon: 'shipping-fast', url: '/seller/shiprocket', permission: ['seller_settings_view', 'seller_settings_update'], needsShiprocket: true },
                {
                    // The seller's own logins for its people and their roles: the seller (owner) only.
                    key: 'seller_users', group: 'settings', name: __('seller_users', 'Seller users'), icon: 'users', ownerOnly: true, submenu: [
                        { name: __('seller_users', 'Seller users'), url: '/seller/users', ownerOnly: true },
                        { name: __('seller_roles', 'Seller roles'), url: '/seller/roles', ownerOnly: true },
                        { name: __('activity_log', 'Activity log'), url: '/seller/activity_logs', ownerOnly: true },
                    ]
                },
            ],
        }
    },
    computed: {
        announcementVisible() {
            return !!(this.announcement && this.announcement.enabled && this.announcementText);
        },
        // Admin-entered message in the panel language, else the default language, else any; never saved = no banner
        announcementText() {
            const a = this.announcement || {};
            if (!a.messages) {
                return '';
            }
            // The active panel locale, written into the page by the server (same one that picks the language file).
            const lang = window.appLocale || localStorage.getItem('lang');
            const def = window.defaultLanguageCode || 'en';
            const values = Object.values(a.messages).filter(Boolean);
            return a.messages[lang] || a.messages[def] || values[0] || '';
        },
        // Side menu sections (visibleSidebarItems = what this seller or seller user may open).
        menuGroups() {
            const items = this.visibleSidebarItems;
            const labels = {
                overview: __('menu_overview', 'Overview'), sales: __('menu_sales', 'Sales'), catalog: __('menu_catalog', 'Catalog'),
                storefront: __('menu_storefront', 'Storefront'), delivery: __('menu_delivery', 'Delivery'), finance: __('menu_finance', 'Finance'), settings: __('settings'),
            };
            return Object.keys(labels).map(id => ({ id, label: labels[id], items: items.filter(i => i.group === id) }));
        },
        menuCounts() {
            return {
                chat_unread: this.chatUnread, open_returns: this.openReturns, fleet_requests: this.fleetRequests,
                new_orders: this.newOrders || 0, self_pickup_pending: this.selfPickupPending || 0,
            };
        },
        visibleSidebarItems() {
            // Addons only makes sense for the Food Delivery module - a seller's module is fixed
            // at seller_id creation (Auth.js seeds active_module_id from user.seller.module_id
            // at login), so this is a stable per-seller check, not a switchable one like admin.
            const activeModuleId = Number(localStorage.getItem('active_module_id')) || 1;
            // Seller user: only the items its Seller role allows (View permission), never the owner-only ones.
            // Owners: every item, as before.
            const sellerUser = isSellerUser(Auth.user);
            const allowed = entry => !sellerUser || (!entry.ownerOnly && sellerUserCan(entry.permission, Auth.user));
            return this.sidebarItems.map(item => {
                if (item.submenu) {
                    const submenu = item.submenu.filter(s => (activeModuleId === 4 || s.url !== '/seller/addons')
                        && allowed({ ...s, permission: s.permission || (sellerUser ? 'sales_reports' : null) }));
                    return { ...item, submenu };
                }
                return item;
            }).filter(item => !item.needsShiprocket || this.shiprocketOn)
                .filter(item => item.submenu ? item.submenu.length > 0 && (!sellerUser || !item.ownerOnly) : allowed(item));
        },
    },
    methods: {
        // Badge counts from the lists the seller pages already use (limit=1, only `total` is read). Each one only when
        // this login may open that page (seller users: role permission). A failed count keeps the last value quietly:
        // a badge is a hint, and an error dialog every minute would be worse than a stale number.
        loadMenuCounts() {
            const user = Auth.user;
            const owner = !isSellerUser(user);
            if (owner || sellerUserCan('return_request_list', user)) {
                axios.get(this.$apiUrl + '/seller/return_requests', { params: { is_completed: 0, limit: 1 } })
                    .then(r => { if (r.data && r.data.status === 1) this.openReturns = Number(r.data.total) || 0; })
                    .catch(() => {});
            }
            if (owner || sellerUserCan('seller_delivery_request_list', user)) {
                axios.get(this.$apiUrl + '/seller/delivery_fleet/requests', { params: { status: 0, limit: 1 } })
                    .then(r => { if (r.data && r.data.status === 1) this.fleetRequests = Number(r.data.total) || 0; })
                    .catch(() => {});
            }
            // Read-only use of the seller lists: Received orders (status 2) and Pending self-pickup orders (status 9).
            if (owner || sellerUserCan('order_list', user)) {
                axios.get(this.$apiUrl + '/seller/orders', { params: { status: 2, limit: 1, offset: 0 } })
                    .then(r => { if (r.data && r.data.status === 1) this.setOrderCount('newOrders', Number(r.data.total) || 0, '/seller/orders'); })
                    .catch(() => {});
            }
            if (owner || sellerUserCan('self_pickup_order_list', user)) {
                axios.get(this.$apiUrl + '/seller/self_pickup_orders', { params: { status: 9, per_page: 1, page: 1 } })
                    .then(r => {
                        if (r.data && r.data.status === 1) {
                            const d = r.data.data || {};
                            this.setOrderCount('selfPickupPending', Number(r.data.total ?? d.orders_total) || 0, '/seller/self_pickup_orders');
                        }
                    })
                    .catch(() => {});
            }
        },
        // A count went up since the last poll (not on the first load): chime + desktop notification (when allowed).
        setOrderCount(field, value, url) {
            const before = this[field];
            this[field] = value;
            if (before === null || value <= before) return;
            const extra = value - before;
            playChime(); // the chat chime; muted with the chat sound switch
            const isPickup = field === 'selfPickupPending';
            const title = isPickup ? this.__('new_self_pickup_orders_title', 'New self-pickup order') : this.__('new_orders_title', 'New order');
            const body = (extra === 1 ? this.__('one_new_order', '1 new order') : this.__('n_new_orders', ':count new orders').split(':count').join(extra));
            showDesktop({ conversation_id: 'orders-' + field, title, body }, url, (to) => { if (this.$route.path !== to) this.$router.push(to).catch(() => {}); });
        },
        // Phones / tablets: tapping a final menu item closes the slide-in sidebar.
        closeSideBarMenu() {
            if (window.innerWidth < 1200) {
                document.getElementById('sidebar')?.classList?.remove('active');
                const backdrop = document.querySelector('.sidebar-backdrop');
                if (backdrop) backdrop.remove();
            }
        },
        // Bring the active menu item into view by scrolling only the sidebar list. scrollIntoView()
        // also scrolled the page itself, which on phones (off-canvas sidebar) hid the top bar.
        scrollSidebarToActive() {
            const item = document.querySelector('#sidebar .sidebar-item.active');
            const wrapper = document.querySelector('#sidebar .sidebar-wrapper');
            if (!item || !wrapper) return;
            const offset = item.getBoundingClientRect().top - wrapper.getBoundingClientRect().top;
            wrapper.scrollTop += offset - wrapper.clientHeight / 2;
        },

        // The announcement banner wraps to several lines on phones, so its height is not a fixed 40/72px.
        // Publish the real height as --banner-h so the sidebar and content offsets always clear it.
        // Saved from Settings > Announcement Banner: show the change without a reload.
        onAnnouncementUpdated(event) {
            this.announcement = event.detail;
            window.panelAnnouncement = event.detail;
            this.$nextTick(() => this.observeBannerHeight());
        },
        observeBannerHeight() {
            if (this.bannerObserver) {
                this.bannerObserver.disconnect();
                this.bannerObserver = null;
            }
            const banner = document.querySelector('.global-announcement-banner');
            if (!banner) {
                // No banner: the header and sidebar sit at the very top.
                document.documentElement.style.setProperty('--banner-h', '0px');
                return;
            }
            const apply = () => document.documentElement.style.setProperty('--banner-h', banner.offsetHeight + 'px');
            apply();
            if (window.ResizeObserver) {
                this.bannerObserver = new ResizeObserver(apply);
                this.bannerObserver.observe(banner);
            } else {
                window.addEventListener('resize', apply);
            }
        },
        changeLanguage(event) {
            this.lang = event.target.value;
            window.localStorage.setItem('lang', this.lang);
            this.isLoading = true
            let data = {
                language: this.lang
            }
            axios.post(this.$apiUrl + '/change_language', data)
                .then((response) => {
                    this.isLoading = false;
                    window.location.reload();
                });
        },
        checkPermissions() {
            var current_path = this.$route.path;
            var permission = '';


            this.sidebarItems.forEach(menu => {
                //Only Main Categories
                if (menu.submenu && menu.submenu.length > 0) {

                    menu.submenu.forEach(submenu => {
                        if (submenu.url == current_path) {
                            permission = submenu.permission;
                        }
                    });

                } else {

                    if (menu.url == current_path) {
                        permission = menu.permission;
                    }
                }
            });


            if (Auth.check() && UserPermissions.length == 0) {
                //this.$router.push({path:'/login'});
                if (window.localStorage.getItem('loginCheck') == 1) {
                    Auth.logout();
                }
                window.localStorage.setItem('loginCheck', 1);
                window.location.reload();
            } else if (Auth.check() && permission && !(Array.isArray(permission) ? permission.some(p => this.$can(p)) : this.$can(permission))) {
                this.$router.push({ path: '/seller/unauthorized' });
            }

        },
        checkSellerStatus() {
            // Check if seller is blocked
            axios.post(this.$sellerApiUrl + '/get_seller_status')
                .then((response) => {
                    if (response.data.status === 1) {
                        const sellerStatus = response.data.data.status;
                        // Status 4 means blocked
                        if (sellerStatus === 4) {
                            this.remark = response.data.data.remark;
                            this.$refs['seller-blocked-modal'].show();
                            // Clear the interval to stop further checks
                            if (this.statusCheckInterval) {
                                this.statusCheckInterval.stop();
                            }
                        }
                    }
                })
                .catch((error) => {
                    // Silently fail - don't show errors for background checks
                    console.error('Status check error:', error);
                });
        },
        handleBlockedLogout() {
            // Logout the seller
            Auth.logout();
            // Redirect to login page
            this.$router.push({ path: '/seller/login' });
        }

    }
}
</script>

<style scoped>
.fade-enter-active,
.fade-leave-active {
    transition: opacity 0.3s;
}

.fade-enter,
.fade-leave-to {
    opacity: 0;
}

/* Announcement banner, sidebar/#main offsets and sticky header: shared, see custom-egrocer.scss
   ("Announcement ticker & sticky header"). */

.logo-dark {
    display: none;
}
body.theme-dark .logo-light:has(+ .logo-dark) {
    display: none;
}
body.theme-dark .logo-dark {
    display: block;
}

</style>
