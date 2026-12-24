<template>
    <div id="app">
        <div id="sidebar" class="active">
            <div class="sidebar-wrapper active">
                <div class="sidebar-header">
                    <div class="d-flex justify-content-between">
                        <div class="logo">
                            <router-link to="/delivery_boy"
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
                        <a href="javascript:void(0)" class="sidebar-hide"><i class="bi bi-x bi-middle"></i></a>
                    </div>
                </div>
                <div class="sidebar-menu">
                    <sidebar-nav panel="delivery_boy" :groups="menuGroups" :counts="menuCounts"
                        :default-pins="[]" @navigate="closeSideBarMenu()"></sidebar-nav>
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
        <b-modal ref="delivery-boy-blocked-modal" id="delivery-boy-blocked-modal" :title="__('account_blocked', 'Account Blocked')" :no-close-on-backdrop="true"
            :no-close-on-esc="true" :no-header-close="true" centered @ok="handleBlockedLogout">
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
import { fetchDeliveryDashboard } from '../utils/deliveryDashboard';
import { applySidebarMode, cycleSidebarMode, isDesktopSidebar } from '../utils/sidebarMode';
import TheSidebar from './TheSidebar'
import SidebarNav from '../components/SidebarNav.vue'
import { chatEvents } from '../utils/chatNotifier';

import TheFooter from './TheFooter'
import VerticalHeader from './VerticalHeader'
import Auth from "../Auth";
import { navigationState } from "../utils/loadingFeedback";
import axios from "axios";

export default {
    name: 'TheContainerDeliveryBoy',
    components: {
        TheSidebar,
        SidebarNav,

        TheFooter,
        VerticalHeader
    },
    created() {
        this.checkPermissions();
        this.checkDeliveryBoyStatus();
        this.getStats();
    },
    watch: {
        '$route': 'checkPermissions'
    },
    mounted() {
        this.offChatUnread = chatEvents.on('unread', n => { this.chatUnread = Number(n) || 0; });
        //lang
        if (window.localStorage.getItem('lang')) {
            this.lang = window.localStorage.getItem('lang');
        }

        // Start periodic status check every 30 seconds
        // Status check every 30 s, paused while the tab is hidden (checked again when it comes back).
        this.statusCheckInterval = createVisiblePoller(() => {
            this.checkDeliveryBoyStatus();
                this.getStats();
        }, 30000, { immediate: false });
        this.statusCheckInterval.start();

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
        // Clear the status check interval when component is destroyed
        if (this.statusCheckInterval) {
            this.statusCheckInterval.stop();
        }
    },
    data: function () {
        return {
            navigation: navigationState,
            lang: 'en',
            statusCheckInterval: null,
            remark: '',
            stats: {
                order_count: 0,
                pending_orders: 0,
                return_requests: 0,
                balance: 0
            },
            chatUnread: 0,
            // Side menu, in the sections shown by <sidebar-nav> (key = stable id for pins; group = section).
            sidebarItems: [
                { key: 'dashboard', group: 'overview', name: __('dashboard'), icon: 'tachometer-alt', url: '/delivery_boy', permission: 'manage_dashboard' },
                // Deliveries
                { key: 'orders', group: 'deliveries', name: __('orders'), icon: 'shopping-cart', url: '/delivery_boy/orders', permission: 'order_list', badge: 'pending_orders' },
                { key: 'my_route', group: 'deliveries', name: __('my_route', 'My Route'), icon: 'route', url: '/delivery_boy/my_route', permission: 'order_list' },
                { key: 'requested_orders', group: 'deliveries', name: __('requested_orders', 'Requested Orders'), icon: 'clipboard-list', url: '/delivery_boy/requested_orders', permission: 'order_list' },
                { key: 'return_requests', group: 'deliveries', name: __('return_requests'), icon: 'retweet', url: '/delivery_boy/return_requests', permission: 'return_request_list' },
                // every delivery boy has order_list (the menu shows items with a permission only)
                { key: 'chat', group: 'deliveries', name: __('chat', 'Chat'), icon: 'comments', url: '/delivery_boy/chat', permission: 'order_list', badge: 'chat_unread' },
                // Money
                { key: 'withdrawals', group: 'money', name: __('withdrawal_requests'), icon: 'credit-card', url: '/delivery_boy/withdrawal_requests', permission: 'order_list' }, // same permission as its route
                { key: 'fund_transfers', group: 'money', name: __('fund_transfers'), icon: 'exchange-alt', url: '/delivery_boy/fund_transfers', permission: 'order_list' },
                { key: 'cash_collection', group: 'money', name: __('delivery_boy_cash'), icon: 'money-bill-wave', url: '/delivery_boy/cash_collection', permission: 'order_list' },
                { key: 'salary', group: 'money', name: __('delivery_boy_salary'), icon: 'file-invoice-dollar', url: '/delivery_boy/salary', permission: 'salary_list' },
                // Reports (pages existed without a menu entry; their routes need order_list)
                { key: 'sales_reports', group: 'reports', name: __('sales_reports'), icon: 'chart-line', url: '/delivery_boy/sales_reports', permission: 'order_list' },
                { key: 'product_sales_reports', group: 'reports', name: __('product_sales_report'), icon: 'chart-bar', url: '/delivery_boy/product_sales_reports', permission: 'order_list' },
            ],
        }
    },
    computed: {
        // Side menu sections with only what this delivery boy may open.
        menuGroups() {
            const items = this.sidebarItems.filter(i => i.permission && this.$can(i.permission));
            const labels = { overview: __('menu_overview', 'Overview'), deliveries: __('menu_deliveries', 'Deliveries'), money: __('menu_money', 'Money'), reports: __('reports', 'Reports') };
            return Object.keys(labels).map(id => ({ id, label: labels[id], items: items.filter(i => i.group === id) }));
        },
        menuCounts() {
            // pending_orders: active deliveries (received → out for delivery) from the 30 s /dashboard poll
            return { chat_unread: this.chatUnread, pending_orders: Number(this.stats.pending_orders) || 0 };
        },
    },
    methods: {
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
            } else if (Auth.check() && permission && !this.$can(permission)) {
                this.$router.push({ path: '/delivery_boy/unauthorized' });
            }

        },
        checkDeliveryBoyStatus() {
            // Check if delivery boy is blocked
            axios.post(this.$apiUrl + '/delivery_boy/get_delivery_boy_status')
                .then((response) => {
                    if (response.data.status === 1) {
                        const deliveryBoyStatus = response.data.data.status;
                        // Status 4 means blocked
                        if (deliveryBoyStatus === 4) {
                            this.remark = response.data.data.remark || __('no_reason_provided', 'No reason provided');
                            this.$refs['delivery-boy-blocked-modal'].show();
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
            // Logout the delivery boy
            Auth.logout();
            // Redirect to login page
            this.$router.push({ path: '/delivery_boy/login' });
        },
        getStats() {
            fetchDeliveryDashboard(this.$deliveryBoyApiUrl)
                .then((response) => {
                    if (response.data.status === 1) {
                        this.stats = response.data.data;
                    }
                })
                .catch(() => { /* background poll: the badge keeps its last value */ });
        }

    }
}
</script>

<style scoped>
.logo-dark {
    display: none;
}
body.theme-dark .logo-light:has(+ .logo-dark) {
    display: none;
}
body.theme-dark .logo-dark {
    display: block;
}
.stats-panel {
    background-color: var(--ui-surface);
    border: 1px solid color-mix(in srgb, var(--theme-primary-500) 10%, transparent);
    box-shadow: 0 2px 4px rgba(0,0,0,0.04);
    transition: all 0.3s ease;
}

.stats-panel:hover {
    transform: scale(1.02);
    box-shadow: 0 4px 8px rgba(0,0,0,0.08);
}

.bg-light-primary {
    background-color: var(--theme-info-50) !important;
}

.fade-enter-active,
.fade-leave-active {
    transition: opacity 0.3s;
}

.fade-enter,
.fade-leave-to {
    opacity: 0;
}
</style>
