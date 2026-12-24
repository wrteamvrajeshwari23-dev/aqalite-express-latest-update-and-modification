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

                    <div class="d-flex justify-content-center align-items-center" style="position: relative;">
                        <div class="logo">
                            <router-link to="/" style="display: flex; align-items: center; justify-content: center;">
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
                        <a href="javascript:void(0)" class="sidebar-hide"><i class="bi bi-x bi-middle"></i></a>
                    </div>
                </div>
                <div class="sidebar-menu">
                    <sidebar-nav panel="admin" :groups="menuGroups" :counts="menuCounts"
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
                    <router-view :key="routeViewKey"></router-view>
                </div>
            </div>
            <the-footer></the-footer>
        </div>
    </div>
</template>
<script>
import { createVisiblePoller } from '../utils/visiblePoller';
import { applySidebarMode, cycleSidebarMode, isDesktopSidebar } from '../utils/sidebarMode';
import TheSidebar from './TheSidebar'
import SidebarNav from '../components/SidebarNav.vue'
import { chatEvents } from '../utils/chatNotifier';
import TheFooter from './TheFooter'
import VerticalHeader from './VerticalHeader'
import { reportsSidebarItems, allReports } from '../views/Reports/reportsMenu.js';
import Auth from "../Auth";
import { navigationState } from "../utils/loadingFeedback";
import axios from "axios";

export default {
    name: 'TheContainer',
    components: {
        TheSidebar,
        SidebarNav,
        TheFooter,
        VerticalHeader
    },
    created() {
        this.closeSideBarMenu();
        this.checkPermissions();
        this.fetchPendingCounts();
        // Menu badge counts every 60 s, paused while the tab is hidden (refreshed when it comes back).
        this.pendingTimer = createVisiblePoller(this.fetchPendingCounts, 60000, { immediate: false });
        this.pendingTimer.start();
    },
    beforeUnmount() {
        if (this.pendingTimer) this.pendingTimer.stop();
        if (this.offChatUnread) this.offChatUnread();
        if (this.bannerObserver) this.bannerObserver.disconnect();
        window.removeEventListener('panel-announcement-updated', this.onAnnouncementUpdated);
    },
    watch: {
        '$route': function () {
            this.checkPermissions();
            this.fetchPendingCounts();
        }
    },
    mounted() {
        this.observeBannerHeight();
        window.addEventListener('panel-announcement-updated', this.onAnnouncementUpdated);
        this.offChatUnread = chatEvents.on('unread', n => { this.chatUnread = Number(n) || 0; });
        if (window.localStorage.getItem('lang')) {
            this.lang = window.localStorage.getItem('lang');
        }

        if (window.innerWidth < 1200) {
            document.getElementById('sidebar')?.classList?.remove('active');
        }
        // Update backdrop when sidebar opens/closes on small screens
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
        if (document.querySelector('.sidebar-item.active')) {
            this.scrollSidebarToActive()
        }


    },
    data: function () {
        return {
            // { enabled, messages: { langCode: text } | null } from welcome.blade.php; null = never configured
            announcement: window.panelAnnouncement || { enabled: true, messages: null },
            navigation: navigationState,
            lang: 'en',
            suspecious: null,
            pendingCounts: {},
            pendingTimer: null,
            chatUnread: 0,
            // Side menu, in the sections shown by <sidebar-nav> (key = stable id for pins; group = section).
            // badge = a /pending_counts key; tone 'warn' = waiting for a decision. checkPermissions() reads the urls.
            sidebarItems: [
                // Overview
                { key: 'dashboard', group: 'overview', name: __('dashboard'), icon: 'tachometer-alt', url: '/dashboard', permission: 'manage_dashboard' },
                { key: 'modules', group: 'overview', name: __('modules'), icon: 'th-list', url: '/modules', permission: 'module_list' },
                // Sales
                {
                    key: 'orders', group: 'sales', name: __('orders'), icon: 'shopping-cart', permission: null, submenu: [
                        { name: __('all_orders', 'All orders'), url: '/orders', permission: 'order_list', badge: 'new_orders' },
                        { name: __('order_groups', 'Order Groups'), url: '/order_groups', permission: 'order_list' },
                        { name: __('self_pickup_orders'), url: '/self_pickup_orders', permission: 'self_pickup_order_list', badge: 'self_pickup_pending' },
                    ]
                },
                { key: 'return_requests', group: 'sales', name: __('return_requests'), icon: 'retweet', url: '/return_requests', permission: 'return_request_list', badge: 'return_requests', tone: 'warn' },
                { key: 'abandoned_carts', group: 'sales', name: __('abandoned_carts', 'Abandoned Carts'), icon: 'cart-arrow-down', url: '/abandoned_carts', permission: 'order_list' },
                { key: 'chat', group: 'sales', name: __('chat', 'Chat'), icon: 'comments', url: '/chat', permission: 'chat_list', badge: 'chat_unread' },
                // Catalog
                {
                    key: 'products', group: 'catalog', name: __('products'), icon: 'cube', permission: null, submenu: [
                        { name: __('manage_products'), url: '/manage_products', permission: 'product_list' },
                        { name: __('add_product'), url: '/manage_products/create', permission: 'product_create' },
                        { name: __('approve_requests'), url: '/approve_requests', permission: 'approve_requests', badge: 'product_approvals', tone: 'warn' },
                        { name: __('product_ratings'), url: '/product_ratings', permission: 'product_ratings' },
                        { name: __('reels', 'Scroll & Shop'), url: '/reels', permission: 'manage_reels', badge: 'reel_reports', tone: 'warn' },
                        { name: __('media'), url: '/media', permission: 'manage_media' },
                        { name: __('bulk_upload'), url: '/bulk_upload', permission: 'manage_product_bulk_upload' },
                        { name: __('bulk_update'), url: '/bulk_update', permission: 'manage_product_bulk_upload' },
                        { name: __('product_order'), url: '/product_order', permission: 'manage_product_order' },
                    ]
                },
                {
                    key: 'categories', group: 'catalog', name: __('categories'), icon: 'bullseye', permission: null, submenu: [
                        { name: __('manage_categories'), url: '/manage_categories', permission: 'category_list' },
                        { name: __('add_category'), url: '/manage_categories/create', permission: 'category_create' },
                    ]
                },
                { key: 'stock', group: 'catalog', name: __('stock_management'), icon: 'cubes', url: '/manage_stock', permission: 'stock_management' },
                {
                    key: 'catalog_setup', group: 'catalog', name: __('catalog_setup', 'Catalog setup'), icon: 'sliders-h', permission: null, submenu: [
                        { name: __('brands'), url: '/brands', permission: 'brands' },
                        { name: __('attributes'), url: '/attributes', permission: 'attributes' },
                        { name: __('addons'), url: '/addons', permission: 'addons' },
                        { name: __('taxes'), url: '/settings/tax', permission: 'taxes' },
                        { name: __('custom_fields'), url: '/custom_fields/seller', permission: 'custom_field_list' },
                    ]
                },
                // People
                {
                    key: 'customers', group: 'people', name: __('customers'), icon: 'user-friends', permission: null, submenu: [
                        { name: __('customers'), url: '/users', permission: 'customer_list' },
                        { name: __('wishlists'), url: '/wishlists', permission: 'manage_wishlists' },
                        { name: __('stock_alerts', 'Stock Alerts'), url: '/stock_alerts', permission: 'manage_stock_alerts' },
                        { name: __('product_requests'), url: '/product_requests', permission: 'product_request_list', badge: 'product_requests', tone: 'warn' },
                        { name: __('customer_policies'), url: '/privacy_policy', permission: 'manage_privacy_policy' },
                    ]
                },
                {
                    key: 'sellers', group: 'people', name: __('sellers'), icon: 'store', permission: null, submenu: [
                        { name: __('manage_sellers'), url: '/sellers', permission: 'seller_list' },
                        { name: __('add_seller'), url: '/sellers/create', permission: 'seller_create' },
                        { name: __('seller_requests'), url: '/registered_sellers', permission: 'seller_requests', badge: 'seller_requests', tone: 'warn' },
                        { name: __('policies_seller'), url: '/privacy_policy_seller', permission: 'manage_privacy_policy_seller_app' },
                    ]
                },
                {
                    key: 'delivery_boys', group: 'people', name: __('delivery_boys'), icon: 'motorcycle', permission: null, submenu: [
                        { name: __('manage_delivery_boys'), url: '/delivery_boys', permission: 'delivery_boy_list' },
                        { name: __('add_delivery_boy'), url: '/delivery_boys/create', permission: 'delivery_boy_create' },
                        { name: __('dlivery_boy_requests'), url: '/registered_delivery_boys', permission: 'delivery_boy_list', badge: 'delivery_boy_requests', tone: 'warn' },
                        { name: __('Salary'), url: '/salary', permission: 'salary_list' },
                        { name: __('delivery_boy_policies'), url: '/privacy_policy_delivery_boy', permission: 'manage_privacy_policy_delivery_boy' },
                    ]
                },
                {
                    key: 'team', group: 'people', name: __('team_and_roles', 'Team & roles'), icon: 'user-shield', permission: null, submenu: [
                        { name: __('system_users'), url: '/system_users', role: 'zone' }, // zone Super Admins too (users of their zones)
                        { name: __('role'), url: '/role', role: true },
                    ]
                },
                // Finance
                { key: 'withdrawals', group: 'finance', name: __('withdrawal_requests'), icon: 'credit-card', url: '/withdrawal_requests', permission: 'withdrawal_request_list', badge: 'withdrawal_requests', tone: 'warn' },
                {
                    key: 'wallets', group: 'finance', name: __('wallets_and_transfers', 'Wallets & transfers'), icon: 'wallet', permission: null, submenu: [
                        { name: __('wallet_transactions'), url: '/wallet_transactions', permission: 'manage_customer_wallet' },
                        { name: __('transactions'), url: '/transactions', permission: 'transaction_list' },
                        { name: __('seller_wallet_transactions'), url: '/seller_wallet_transactions', permission: 'seller_wallet_transactions' },
                        { name: __('fund_transfers'), url: '/fund_transfers', permission: 'fund_transfers_list' },
                        { name: __('delivery_boy_cash'), url: '/cash_collection', permission: 'cash_collection_list' },
                    ]
                },
                {
                    key: 'reports', group: 'finance', name: __('reports'), icon: 'chart-bar', permission: null, submenu: [
                        // "All reports" (grouped cards), then every report in topic order; see reportsMenu.js
                        ...reportsSidebarItems('admin'),
                    ]
                },
                // Engage
                {
                    key: 'promo_code', group: 'engage', name: __('promo_code'), icon: 'tags', permission: 'promo_code_list', submenu: [
                        { name: __('manage_promo_code'), url: '/promo_code', permission: 'promo_code_list' },
                        { name: __('add_promo_code'), url: '/promo_code/create', permission: 'promo_code_create' },
                    ]
                },
                {
                    key: 'rewards', group: 'engage', name: __('rewards', 'Rewards'), icon: 'trophy', permission: 'manage_rewards', submenu: [
                        { name: __('spin_the_wheel', 'Spin the wheel'), url: '/rewards/spin_wheel', permission: 'manage_rewards' },
                        { name: __('scratch_cards', 'Scratch cards'), url: '/rewards/scratch_cards', permission: 'manage_rewards' },
                        { name: __('activity', 'Activity'), url: '/rewards/activity', permission: 'manage_rewards' },
                    ]
                },
                { key: 'popup', group: 'engage', name: __('popup_offer'), icon: 'gift', url: '/popup', permission: 'popup_offer' },
                {
                    key: 'notifications', group: 'engage', name: __('notifications'), icon: 'bell', permission: null, submenu: [
                        { name: __('send_notifications'), url: '/notifications/create', permission: 'send_notification' },
                        { name: __('manage_notifications'), url: '/notifications', permission: 'notification_list' },
                    ]
                },
                {
                    key: 'email', group: 'engage', name: __('email'), icon: 'envelope', permission: null, submenu: [
                        { name: __('manage_emails'), url: '/emails', permission: 'manage_emails' },
                        { name: __('email_templates'), url: '/email_templates', permission: 'email_templates' },
                    ]
                },
                {
                    key: 'subscriptions', group: 'engage', name: __('subscriptions'), icon: 'crown', permission: null, submenu: [
                        { name: __('subscription_plans'), url: '/subscriptions', permission: 'subscription_list' },
                        { name: __('subscriptions_faqs'), url: '/subscriptions_faqs', permission: 'subscription_faq_list' },
                    ]
                },
                // Storefront
                {
                    key: 'builders', group: 'storefront', name: __('home_and_page_builder', 'Home & page builder'), icon: 'th-large', permission: null, submenu: [
                        { name: __('home_builder'), url: '/home_builder', permission: 'home_builder_list' },
                        { name: __('page_builder'), url: '/page_builder', permission: 'page_builder_list' },
                    ]
                },
                { key: 'uber_direct', group: 'storefront', name: 'Uber Direct', icon: 'truck', url: '/uber_direct', permission: 'manage_store_settings' },
                { key: 'theme', group: 'storefront', name: __('theme_settings'), icon: 'paint-brush', url: '/theme-settings', permission: 'theme_settings' },
                {
                    key: 'blogs', group: 'storefront', name: __('blogs'), icon: 'pen', permission: null, submenu: [
                        { name: __('blogs'), url: '/blogs', permission: 'blog_list' },
                        { name: __('blog_categories'), url: '/blog_categories', permission: 'blog_category_list' },
                    ]
                },
                { key: 'faqs', group: 'storefront', name: __('faqs'), icon: 'question-circle', url: '/faqs', permission: 'faq_list' },
                {
                    key: 'cities', group: 'storefront', name: __('cities') !== 'cities' ? __('cities') : 'Cities', icon: 'city', permission: null, submenu: [
                        { name: __('manage_cities'), url: '/cities', permission: 'city_list' },
                        { name: __('add_city'), url: '/cities/create', permission: 'city_create' },
                    ]
                },
                // Settings: one item. Every settings page (System, Web Settings, Delivery, Languages, Countries)
                // is a card on the hub at /system_settings; the pages keep their URLs and APIs.
                { key: 'settings', group: 'settings', name: __('settings'), icon: 'cog', url: '/system_settings', permission: null, settings_hub: true },
            ],
            // Former "System" / "Web Settings" submenu pages, now reached through the Settings hub.
            // Kept here so checkPermissions() still guards them and the Settings item stays active on them.
            settingsHubPages: [
                { url: '/store_settings', permission: 'manage_store_settings' },
                { url: '/logs' }, // Super Admin only (route meta.role)
                { url: '/payment_methods', permission: 'manage_payment_methods' },
                { url: '/additional_charges', permission: 'additional_charges_list' },
                { url: '/contact_us', permission: 'manage_contact_us' },
                { url: '/about_us', permission: 'manage_about_us' },
                { url: '/firebase-settings', permission: 'manage_Notification_settings' },
                { url: '/notification-templates', permission: 'manage_Notification_settings' },
                { url: '/sms-settings', permission: 'sms_settings' },
                { url: '/external-storage', permission: 'manage_store_settings' },
                { url: '/deeplink-settings', permission: 'deeplink_settings' },
                { url: '/realtime-settings', permission: 'realtime_settings' },
                { url: '/sms-templates', permission: 'sms_templates_list' },
                { url: '/seo-settings', permission: 'seo_settings_list' },
                { url: '/purchase_code', permission: 'manage_system_registration' },
                { url: '/system_updater', permission: 'manage_system_updater' },
                { url: '/general_settings', permission: 'general_settings' },
                { url: '/social_media', permission: 'manage_social_media_list' },
                { url: '/delivery_settings', permission: 'delivery_settings' },
                { url: '/auto-assign-settings', permission: 'seller_delivery_boys' },
                { url: '/languages', permission: 'language_list' },
                { url: '/languages/create', permission: 'language_create' },
                { url: '/countries', permission: 'country_list' },
                { url: '/countries/create', permission: 'country_create' },
            ],
        }
    },
    computed: {
        // Add / Edit / Clone Product share one component. Vue Router reuses it when only the URL
        // changes, so Edit's data would stay on screen after clicking "Add Product". A new key per
        // URL remounts it with a clean state. Other pages keep the default behaviour.
        routeViewKey() {
            return ['Add Product', 'EditProduct', 'CloneProduct'].includes(this.$route.name) ? this.$route.fullPath : undefined;
        },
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
        // Side menu sections with only what this user may open. Add-ons only exist for Food Delivery (module 4).
        menuGroups() {
            const activeModuleId = Number(localStorage.getItem('active_module_id')) || 1;
            const can = e => e.role === 'zone' ? this.$role('Super Admin')
                : e.role ? this.$mainSuperAdmin()
                : e.anyReport ? allReports('admin').some(r => this.$can(r.permission))
                : e.settings_hub ? this.hasAnySettingsPermission()
                    : !!(e.permission && this.$can(e.permission));
            const items = this.sidebarItems.map(item => {
                if (!item.submenu) {
                    if (!can(item)) return null;
                    return item.settings_hub ? { ...item, activePaths: this.settingsHubPages.map(p => p.url) } : item;
                }
                if (item.permission && !this.$can(item.permission)) return null;
                const submenu = item.submenu.filter(sub => (activeModuleId === 4 || sub.url !== '/addons') && can(sub));
                return submenu.length ? { ...item, submenu } : null;
            }).filter(Boolean);
            const labels = {
                overview: __('menu_overview', 'Overview'), sales: __('menu_sales', 'Sales'), catalog: __('menu_catalog', 'Catalog'),
                people: __('menu_people', 'People'), finance: __('menu_finance', 'Finance'), engage: __('menu_engage', 'Engage'),
                storefront: __('menu_storefront', 'Storefront'), settings: __('settings'),
            };
            return Object.keys(labels).map(id => ({ id, label: labels[id], items: items.filter(i => i.group === id) }));
        },
        menuCounts() {
            return { ...this.pendingCounts, chat_unread: this.chatUnread };
        },
    },
    methods: {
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

        fetchPendingCounts() {
            axios.get(this.$apiUrl + '/pending_counts').then((response) => {
                this.pendingCounts = (response.data && response.data.data) || {};
                // Shared with open pages (Orders list: "N new orders - Refresh" notice), see utils/orderListTools.js.
                window.__panelPendingCounts = { ...this.pendingCounts };
                try { window.dispatchEvent(new CustomEvent('panel-pending-counts', { detail: { ...this.pendingCounts } })); } catch (e) { /* old browser */ }
            }).catch(() => { });
        },


        // Settings hub item: visible when the user can open at least one page listed on the hub.
        hasAnySettingsPermission() {
            const extra = ['manage_time_slots', 'manage_privacy_policy', 'manage_privacy_policy_seller_app', 'manage_privacy_policy_delivery_boy'];
            return this.settingsHubPages.some(page => page.permission && this.$can(page.permission))
                || extra.some(permission => this.$can(permission));
        },
        checkPermissions() {
            var current_path = this.$route.path;
            var permission = '';

            this.sidebarItems.forEach(menu => {
                //Only Main Categories
                if (menu.submenu && menu.submenu.length > 0) {
                    menu.submenu.forEach(submenu => {
                        if (submenu.url === current_path) {
                            permission = submenu.permission;
                        }
                    });
                } else {
                    if (menu.url === current_path) {
                        permission = menu.permission;
                    }
                }
            });

            // Pages reached through the Settings hub keep their sidebar permission guard.
            this.settingsHubPages.forEach(page => {
                if (page.url === current_path) {
                    permission = page.permission;
                }
            });

            if (Auth.check() && UserPermissions.length === 0) {
                // Signed in here but the server sent no permissions (its session does not know this user): reload once,
                // then sign out. Stop after the sign-out: reloading too cancelled its redirect to /login (a loop).
                if (window.localStorage.getItem('loginCheck') == 1) {
                    Auth.logout();
                    return;
                }
                window.localStorage.setItem('loginCheck', 1);
                window.location.reload();
                return;
            }
            if (window.localStorage.getItem('loginCheck') !== null) {
                window.localStorage.removeItem('loginCheck'); // the session is fine again
            }
            if (Auth.check() && permission && !this.$can(permission)) {
                this.$router.push({ path: '/unauthorized' });
            }
        },

        closeSideBarMenu() {
            var w = window.innerWidth;
            if (w < 1200) {
                document.getElementById('sidebar')?.classList?.remove('active');
                const backdrop = document.querySelector('.sidebar-backdrop');
                if (backdrop) backdrop.remove();
            }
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

/* Swap sidebar logo for the dark-theme variant (Store Setting > Dark Logo) while the admin
   is in dark mode - .logo-dark only renders in the DOM when that setting has a value. */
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

