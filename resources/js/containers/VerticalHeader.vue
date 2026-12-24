<template>
    <header class="figma-header border-bottom">
        <!-- phones: website, chat, System Status and search at the bottom of the screen -->
        <bottom-nav :website-url="websiteUrl" :status="statusState" />
        <nav class="navbar navbar-expand-lg align-items-center py-0">
            <div class="container-fluid px-4 py-2 d-flex justify-content-between flex-nowrap">

                <!-- LEFT SIDE -->
                <div class="d-flex align-items-center gap-2">
                    <!-- Desktop: each click goes Show -> Minimize -> Hide -> Show (kept for this session; see utils/sidebarMode).
                         Small screens: opens / closes the sidebar drawer. The click is handled by the page container. -->
                    <a href="javascript:void(0)"
                        class="burger-btn header-icon-btn d-flex align-items-center justify-content-center text-decoration-none"
                        role="button" :data-mode="sidebarMode"
                        :aria-label="sidebarNextLabel">
                        <svg width="20" height="20" viewBox="0 0 20 20" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <path d="M3.5 5.5H16.5M3.5 10H16.5M3.5 14.5H16.5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>
                        </svg>
                    </a>

                    <!-- Quick search (command palette): also Ctrl+K / Cmd+K anywhere -->
                    <button type="button" class="header-cache-btn header-search-btn d-flex align-items-center"
                        @click="$eventBus.$emit('open-command-palette')" :aria-label="__('search')">
                        <i class="bi bi-search"></i>
                        <span>{{ __('search') }}</span>
                        <kbd class="header-search-kbd">{{ isMac ? '⌘K' : 'Ctrl K' }}</kbd>
                    </button>
                </div>

                <!-- RIGHT SIDE -->
                <div class="d-flex align-items-center gap-2 header-right">

                    <!-- Demo mode badge: only while DEMO_MODE is on (adding, editing and deleting is off) -->
                    <span v-if="demoMode" class="header-demo-badge" role="status" v-b-tooltip.hover.bottom
                        :title="role === $roleSuperAdmin ? __('demo_mode_badge_hint_admin') : __('demo_mode_badge_hint')">
                        <span class="header-demo-badge__dot" aria-hidden="true"></span>
                        <span class="header-demo-badge__text">{{ __('demo_mode_badge') }}</span>
                    </span>

                    <!-- Point of Sale quick action (sellers, and seller users whose role allows the POS) -->
                    <router-link v-if="showPosButton" to="/seller/point_of_sale" class="header-pos-btn"
                        :aria-label="__('point_of_sale', 'Point of Sale')" v-b-tooltip.hover.bottom :title="__('point_of_sale', 'Point of Sale')">
                        <i class="bi bi-cart3" aria-hidden="true"></i>
                        <span class="header-pos-btn__text">{{ __('pos', 'POS') }}</span>
                    </router-link>

                    <!-- Setup progress quick action (admins; hidden on the dashboard and once complete) -->
                    <setup-header-button v-if="role !== this.$roleSeller && role !== this.$roleDeliveryBoy" @state="setupState = $event" />
                    <!-- System Status quick action (admins; shown while any check has a warning or error) -->
                    <system-status-header-button v-if="role !== this.$roleSeller && role !== this.$roleDeliveryBoy" @state="statusState = $event" />

                    <!-- Module Dropdown -->
                    <div class="dropdown header-module" v-if="role !== this.$roleSeller && role !== this.$roleDeliveryBoy">
                        <button type="button" class="module-selector d-flex align-items-center justify-content-between"
                            data-bs-toggle="dropdown" aria-expanded="false" :aria-label="__('module', 'Module') + ': ' + currentModuleName">
                            <div class="d-flex align-items-center text-truncate">
                                <module-icon :src="(currentModule && currentModule.image_url) || ($baseUrl + '/images/icons/module_default.svg')"
                                    class="module-icon me-2" :size="22" :alt="currentModuleName"></module-icon>
                                <span class="module-name text-truncate">{{ currentModuleName }}</span>
                            </div>
                            <i class="bi bi-chevron-down module-chevron ms-2" aria-hidden="true"></i>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end lang-dropdown-menu shadow border mt-2">
                            <li v-for="mod in modules" :key="mod.id">
                                <a class="dropdown-item d-flex align-items-center gap-2 py-2"
                                    :class="{ 'active': currentModule && currentModule.id === mod.id }"
                                    href="javascript:void(0)"
                                    @click="selectModule(mod.id)">
                                    <module-icon :src="mod.image_url || ($baseUrl + '/images/icons/module_default.svg')"
                                        class="me-1" :size="20" :alt="moduleName(mod)"></module-icon>
                                    <span class="fw-semibold">{{ moduleName(mod) }}</span>
                                </a>
                            </li>
                        </ul>
                    </div>

                    <!-- Theme -->
                    <button class="header-icon-btn d-inline-flex theme-toggle-btn"
                        :class="[themeIconSpinning ? 'theme-toggle-btn--spin' : '']"
                        @click="toggleTheme" :title="__('toggle_theme', 'Toggle theme')" :aria-label="__('toggle_theme', 'Toggle theme')" type="button">
                        <i v-if="userTheme === 'theme-dark'" class="bi bi-sun fs-5" aria-hidden="true"></i>
                        <i v-else class="bi bi-moon fs-5" aria-hidden="true"></i>
                    </button>

                    <!-- Website Link (phones: moved into the avatar menu) -->
                    <div class="d-none d-sm-flex align-items-center">
                        <a :href="websiteUrl" target="_blank" rel="noopener"
                            class="header-icon-btn"
                            :title="__('visit_website', 'Visit Website')" :aria-label="__('visit_website', 'Visit Website')">
                            <i class="bi bi-globe fs-5" aria-hidden="true"></i>
                        </a>
                    </div>
                    <!-- Delivery boy: On duty / Off duty switch, always visible (it decides whether order offers come in) -->
                    <button v-if="role == this.$roleDeliveryBoy" type="button" class="duty-switch"
                        :class="{ 'is-on': onDuty }" role="switch" :aria-checked="onDuty ? 'true' : 'false'"
                        :aria-label="onDuty ? __('on_duty_short', 'On duty') : __('off_duty_short', 'Off duty')"
                        :disabled="onDutyLoading" @click="flipDuty"
                        :title="onDuty ? __('duty_switch_on_hint', 'You receive order offers. Tap to go off duty.') : __('duty_switch_off_hint', 'No order offers come in. Tap to go on duty.')">
                        <span class="duty-switch__track" aria-hidden="true"><span class="duty-switch__knob"></span></span>
                        <span class="duty-switch__text">{{ onDuty ? __('on_duty_short', 'On duty') : __('off_duty_short', 'Off duty') }}</span>
                        <b-spinner v-if="onDutyLoading" small class="ms-1" aria-hidden="true"></b-spinner>
                    </button>
                    <div v-if="role == this.$roleDeliveryBoy && liveOffers.length > 0"
                        class="d-flex align-items-center">
                        <button type="button" class="header-icon-btn position-relative" :title="__('active_order_offers', 'Active order offers')"
                            :aria-label="__('active_order_offers', 'Active order offers') + ' (' + liveOffers.length + ')'"
                            @click="offerPopupOpen = true">
                            <i class="bi bi-bag-check fs-5" aria-hidden="true"></i>
                            <span class="header-badge-count" aria-hidden="true">{{ liveOffers.length > 9 ? '9+' : liveOffers.length }}</span>
                        </button>
                    </div>

                    <!-- Chat: unread badge, recent chats, new-message chime and desktop notifications -->
                    <header-chat-button />

                    <!-- 1. Notifications bell -->
                    <div class="dropdown header-notification d-flex align-items-center">
                        <button type="button" class="header-icon-btn position-relative"
                            data-bs-toggle="dropdown" aria-expanded="false" :title="__('notifications', 'Notifications')"
                            :aria-label="__('notifications', 'Notifications') + (notifications_unread_count > 0 ? ' (' + notifications_unread_count + ')' : '')">
                            <i class="bi bi-bell fs-5" aria-hidden="true"></i>
                            <span v-if="notifications_unread_count > 0"
                                class="header-badge-count" aria-hidden="true">
                                {{ notifications_unread_count > 9 ? '9+' : notifications_unread_count }}
                            </span>
                        </button>
                        <!-- a <div> menu: it holds a header, a list and a footer (a <ul> may only hold <li>) -->
                        <div class="dropdown-menu dropdown-menu-end notification-dropdown ntf-popup mt-2 p-0">

                            <!-- Header -->
                            <div class="ntf-head">
                                <div class="d-flex align-items-center gap-2 min-w-0">
                                    <span class="ntf-head-title">{{ __('notifications') }}</span>
                                    <span v-if="notifications_unread_count > 0" class="ntf-new-pill">
                                        {{ notifications_unread_count > 99 ? '99+' : notifications_unread_count }} {{ __('new') === 'new' ? 'new' : __('new') }}
                                    </span>
                                </div>
                                <button v-if="notifications_unread_count > 0" type="button" class="ntf-read-all" @click.stop="confirmMarkAllAsRead">
                                    <i class="bi bi-check2-all"></i>
                                    <span>{{ __('read_all_notifications') }}</span>
                                </button>
                            </div>

                            <!-- List -->
                            <ul class="ntf-list list-unstyled mb-0">
                                <li v-for="notification of notifications.slice(0, 4)" :key="notification.id">
                                    <!-- a real button: reachable with Tab, opens with Enter / Space -->
                                    <button type="button" class="ntf-item" :class="{ 'is-unread': notification.read_at == null }"
                                        @click="handleNotificationClick(notification)">
                                        <span class="ntf-icon" :class="'ntf-tone-' + parseNotification(notification).tone" aria-hidden="true">
                                            <i :class="parseNotification(notification).icon"></i>
                                        </span>
                                        <span class="ntf-content">
                                            <span class="ntf-title d-block">{{ parseNotification(notification).title }}</span>
                                            <span class="ntf-body d-block">{{ parseNotification(notification).body }}</span>
                                            <span class="ntf-time d-flex"><i class="bi bi-clock" aria-hidden="true"></i>{{ changeDateTime(notification.created_at) }}</span>
                                        </span>
                                        <span v-if="notification.read_at == null" class="ntf-dot" aria-hidden="true"></span>
                                        <span v-if="notification.read_at == null" class="visually-hidden">{{ __('unread', 'Unread') }}</span>
                                    </button>
                                </li>
                                <li v-if="notifications.length == 0" class="ntf-empty">
                                    <span class="ntf-empty-icon" aria-hidden="true"><i class="far fa-bell-slash"></i></span>
                                    <span>{{ __('no_new_notification') }}</span>
                                </li>
                            </ul>

                            <!-- Footer -->
                            <div class="ntf-foot">
                                <router-link class="ntf-see-all"
                                    :to="isSellerRoute ? '/seller/notification_panel' : (isDeliveryBoyRoute ? '/delivery_boy/notification_panel' : '/notification_panel')">
                                    <span>{{ __('see_all_notifications') === 'see_all_notifications' ? 'See all notifications' : __('see_all_notifications') }}</span>
                                    <i class="bi bi-arrow-right ntf-arrow" aria-hidden="true"></i>
                                </router-link>
                            </div>
                        </div>
                    </div>

                    <!-- Language (phones: moved into the avatar menu) -->
                    <div class="dropdown d-none d-sm-block header-lang">
                        <button type="button" class="header-icon-btn" data-bs-toggle="dropdown" aria-expanded="false"
                            :title="currentLanguageName" :aria-label="__('language', 'Language') + ': ' + currentLanguageName">
                            <!-- translate glyph (line style, matches the other header icons) -->
                            <svg class="header-lang-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="m5 8 6 6" /><path d="m4 14 6-6 2-3" /><path d="M2 5h12" /><path d="M7 2h1" />
                                <path d="m22 22-5-10-5 10" /><path d="M14 18h6" />
                            </svg>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end lang-dropdown-menu shadow border mt-2">
                            <li v-for="language in languages" :key="language.code">
                                <a class="dropdown-item d-flex align-items-center gap-2 py-2"
                                    :class="{ 'active': lang === language.code }"
                                    href="javascript:void(0)"
                                    @click="selectLanguage(language.code)">
                                    <img :src="getFlagByCode(language.code)" class="rounded-circle"
                                        style="width: 18px; height: 18px; object-fit: cover;" :alt="__('flag', 'Flag')">
                                    <span class="fw-semibold flex-grow-1">{{ language.name }}</span>
                                    <i v-if="lang === language.code" class="bi bi-check2 text-primary"></i>
                                </a>
                            </li>
                        </ul>
                    </div>

                    <div class="header-divider d-none d-sm-block"></div>

                    <!-- USER -->
                    <div class="dropdown header-user">
                        <a href="#" data-bs-toggle="dropdown" aria-expanded="false" role="button" @click.prevent
                            :aria-label="__('account_menu', 'Account menu')"
                            class="user-dropdown-toggle d-flex align-items-center text-decoration-none">
                            <img :src="avatarUrl" class="user-avatar" width="36" height="36" :alt="__('avatar', 'Avatar')">
                            <div class="d-none d-sm-flex flex-column text-start align-items-start user-meta">
                                <div class="user-username">{{ user ? user.username : '' }}</div>
                                <span class="figma-user-role-text user-role">{{ role }}</span>
                            </div>
                            <i class="bi bi-chevron-down user-chevron ms-1"></i>
                            <!-- phones: the System Status button lives in this menu, so an error shows here -->
                            <span v-if="statusState && statusState.error" class="header-user-dot d-sm-none" aria-hidden="true"></span>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end user-dropdown-menu"
                            aria-labelledby="dropdownMenuButton">
                            <li>
                                <h6 class="dropdown-header">{{ __('hello') }}, {{ user ? user.username : '' }}!</h6>
                            </li>

                            <!-- Phones: top bar actions that have no room there -->
                            <li class="d-sm-none">
                                <button type="button" class="dropdown-item header-menu-in-footer" @click="$eventBus.$emit('open-command-palette')">
                                    <i class="icon-mid bi bi-search me-2"></i> {{ __('search') }}
                                </button>
                                <router-link v-if="statusState" class="dropdown-item d-flex align-items-center header-menu-in-footer" to="/system_status">
                                    <i class="icon-mid fas fa-heartbeat me-2"></i>
                                    <span class="flex-grow-1">{{ __('system_status', 'System Status') }}</span>
                                    <span v-if="statusState.error" class="header-menu-count is-error">{{ statusState.error }}</span>
                                    <span v-if="statusState.warn" class="header-menu-count is-warn">{{ statusState.warn }}</span>
                                </router-link>
                                <router-link v-if="setupState" class="dropdown-item d-flex align-items-center" to="/setup_checklist">
                                    <i class="icon-mid bi bi-list-check me-2"></i>
                                    <span class="flex-grow-1">{{ __('setup_progress', 'Setup progress') }}</span>
                                    <span class="header-menu-note">{{ setupState.percent }}%</span>
                                </router-link>
                            </li>

                            <li>
                                <router-link class="dropdown-item" to="/seller/profile" v-if="role == this.$roleSeller && !isSellerUserLogin">
                                    <i class="icon-mid bi bi-person me-2"></i> {{ __('my_profile') }}
                                </router-link>
                                <router-link class="dropdown-item" to="/delivery_boy/profile"
                                    v-if="role == this.$roleDeliveryBoy">
                                    <i class="icon-mid bi bi-person me-2"></i> {{ __('my_profile') }}
                                </router-link>
                            </li>
                            <li>
                                <router-link class="dropdown-item" to="/settings" v-if="role == this.$roleSuperAdmin">
                                    <i class="icon-mid bi bi-gear me-2"></i> {{ __('settings') }}
                                </router-link>
                                <router-link class="dropdown-item" to="/seller/settings"
                                    v-if="role == this.$roleSeller && !isSellerUserLogin">
                                    <i class="icon-mid bi bi-gear me-2"></i> {{ __('settings') }}
                                </router-link>
                                <router-link class="dropdown-item" to="/delivery_boy/settings"
                                    v-if="role == this.$roleDeliveryBoy">
                                    <i class="icon-mid bi bi-gear me-2"></i> {{ __('settings') }}
                                </router-link>
                            </li>
                            <!-- Install the panel as an app (hidden once it runs as the installed app) -->
                            <li v-if="!pwaStandalone">
                                <a class="dropdown-item" href="#" @click.prevent="installPwa">
                                    <i class="icon-mid bi bi-download me-2"></i> {{ __('install_emarket', 'Install eMarket') }}
                                </a>
                            </li>

                            <!-- Seller Status Toggle (the store owner only; seller users cannot change it) -->
                            <li v-if="role == this.$roleSeller && !isSellerUserLogin">
                                <div class="dropdown-item">
                                    <div class="d-flex align-items-center gap-2">
                                        <div class="form-check form-switch fs-6 mb-0">
                                            <input class="form-check-input me-0" type="checkbox" id="status"
                                                style="cursor: pointer" :true-value="1" :false-value="3"
                                                v-model="sellerStatus" :disabled="sellerStatusLoading"
                                                @change="toggleSellerStatus">
                                        </div>
                                        <span class="status-pill flex-fill" :class="sellerStatus === 1 ? 'status-pill-soft' : 'status-pill-muted'">
                                            <i class="bi bi-person-fill"></i>
                                            {{ sellerStatus === 1 ? __('active') : __('deactive') }}
                                        </span>
                                    </div>
                                </div>
                            </li>
                            <!-- Seller Status Toggle end -->

                            <!-- Delivery boy account status (the rider may switch it; admins can too). On duty / Off duty
                                 is the switch in the top bar. -->
                            <li v-if="role == this.$roleDeliveryBoy">
                                <button type="button" class="dropdown-item account-row" role="switch"
                                    :class="{ 'is-on': deliveryBoyStatus === 1 }"
                                    :aria-checked="deliveryBoyStatus === 1 ? 'true' : 'false'" :disabled="deliveryBoyStatusLoading"
                                    @click.stop="flipAccountStatus">
                                    <i class="icon-mid bi bi-person-check me-2" aria-hidden="true"></i>
                                    <span class="account-row__text">
                                        <span>{{ __('account_status', 'Account') }}</span>
                                        <small class="account-row__state">{{ deliveryBoyStatus === 1 ? __('active') : __('deactivated', 'Deactivated') }}</small>
                                    </span>
                                    <span class="account-row__track" aria-hidden="true"><span class="account-row__knob"></span></span>
                                </button>
                            </li>

                            <!-- Phones only: the header has no room for these two, so they live here (the theme toggle stays in the header) -->
                            <li class="d-sm-none">
                                <hr class="dropdown-divider">
                            </li>
                            <li class="d-sm-none" v-if="websiteUrl">
                                <a class="dropdown-item header-menu-in-footer d-flex align-items-center" :href="websiteUrl" target="_blank" rel="noopener">
                                    <i class="icon-mid bi bi-globe me-2"></i>{{ __('website') }}
                                </a>
                            </li>
                            <li class="d-sm-none" v-for="language in languages" :key="'m-' + language.code">
                                <a class="dropdown-item d-flex align-items-center gap-2"
                                    :class="{ 'active': lang === language.code }"
                                    href="javascript:void(0)" @click="selectLanguage(language.code)">
                                    <img :src="getFlagByCode(language.code)" class="rounded-circle"
                                        style="width: 18px; height: 18px; object-fit: cover;" :alt="__('flag', 'Flag')">
                                    <span class="fw-semibold">{{ language.name }}</span>
                                </a>
                            </li>
                            <!-- Sellers and seller users: own password (POST seller/change_password) -->
                            <li v-if="role == this.$roleSeller">
                                <button type="button" class="dropdown-item" @click="$refs.changePassword.show()">
                                    <i class="icon-mid bi bi-key me-2" aria-hidden="true"></i>{{ __('change_password', 'Change password') }}
                                </button>
                            </li>
                            <li>
                                <hr class="dropdown-divider">
                            </li>
                            <li>
                                <button type="button" class="dropdown-item" @click="logout()">
                                    <i class="icon-mid bi bi-box-arrow-left me-2" aria-hidden="true"></i>{{ __('logout') }}
                                </button>
                            </li>
                        </ul>
                    </div>

                </div>
            </div>
        </nav>
        <ChangePasswordModal v-if="role == this.$roleSeller" ref="changePassword" />
        <!-- Incoming order-offer popup (every open offer is shown at once, closes itself when none is left) -->
        <b-modal id="order-offer-modal" :title="__('new_order_offers', 'New Order Offers') + ' (' + liveOffers.length + ')'"
            :visible="offerPopupOpen && liveOffers.length > 0" @hidden="offerPopupOpen = false"
            no-footer centered scrollable>
            <div v-for="offer in liveOffers" :key="offer.attempt_id" class="border rounded p-3 mb-3">
                <div class="d-flex justify-content-between align-items-start mb-2">
                    <div>
                        <h5 class="mb-0">{{ __('order', 'Order') }} #{{ offer.order_id }}</h5>
                        <p class="text-muted small mb-0" v-if="offer.area || offer.city">
                            {{ offer.area }}<span v-if="offer.area && offer.city">, </span>{{ offer.city }}
                        </p>
                    </div>
                    <span class="badge bg-warning text-dark">{{ __('seconds_left_short', { count: offerSecondsLeft(offer) }) }}</span>
                </div>
                <div class="d-flex justify-content-between mb-1">
                    <span class="text-muted">{{ __('items', 'Items') }}</span>
                    <strong>{{ offer.item_count }}</strong>
                </div>
                <div class="d-flex justify-content-between mb-1">
                    <span class="text-muted">{{ __('order_value', 'Order Value') }}</span>
                    <strong>{{ $currency }}{{ $money(offer.final_total) }}</strong>
                </div>
                <div class="d-flex justify-content-between mb-3" v-if="offer.distance_km">
                    <span class="text-muted">{{ __('distance', 'Distance') }}</span>
                    <strong>{{ Number(offer.distance_km).toFixed(1) }} km</strong>
                </div>
                <!-- Reject asks once more inline (a mis-tap would lose the offer) -->
                <div v-if="offerConfirmRejectId === offer.order_id" class="offer-reject-confirm" role="group"
                    :aria-label="__('reject_offer_confirm', 'Reject this order offer?')">
                    <span class="offer-reject-confirm__text">{{ __('reject_offer_confirm', 'Reject this order offer?') }}</span>
                    <div class="d-flex gap-2">
                        <b-button variant="outline-secondary" class="flex-fill" @click="offerConfirmRejectId = null">
                            {{ __('keep_offer', 'Keep') }}
                        </b-button>
                        <b-button variant="danger" class="flex-fill" :disabled="offerRespondingId !== null"
                            @click="respondToOffer(offer, 'reject')">
                            {{ __('yes_reject', 'Yes, reject') }}
                        </b-button>
                    </div>
                </div>
                <div v-else class="d-flex gap-2">
                    <b-button variant="outline-danger" class="flex-fill" :disabled="offerRespondingId !== null"
                        @click="offerConfirmRejectId = offer.order_id">
                        {{ __('reject', 'Reject') }}
                    </b-button>
                    <b-button variant="success" class="flex-fill" :disabled="offerRespondingId !== null"
                        @click="respondToOffer(offer, 'accept')">
                        {{ __('accept', 'Accept') }}
                        <b-spinner v-if="offerRespondingId === offer.order_id" small></b-spinner>
                    </b-button>
                </div>
            </div>
        </b-modal>
        <command-palette></command-palette>
    </header>
</template>

<script>
import { switchThemeWithReveal } from '../utils/themeTransition.js';
import { broadcast } from '../utils/tabSync';
import Auth from '../Auth.js';
import { profileImageState } from '../utils/profileImage';
import axios from "axios";
import BottomNav from '../components/BottomNav.vue';
import SetupHeaderButton from '../components/SetupHeaderButton.vue';
import SystemStatusHeaderButton from '../components/SystemStatusHeaderButton.vue';
import { isDemoMode } from '../utils/demoMode';
import { applyDirection } from '../utils/direction';
import { getSidebarMode, isDesktopSidebar } from '../utils/sidebarMode';
import { sellerUserCan, POS_PERMISSIONS, isSellerUser } from '../SellerUser.js';
import ChangePasswordModal from '../components/ChangePasswordModal.vue';
import HeaderChatButton from '../components/HeaderChatButton.vue';
import { createVisiblePoller } from '../utils/visiblePoller';
import { subscribeRequestedOrders, refreshRequestedOrders, offerSecondsLeft as feedOfferSecondsLeft } from '../utils/requestedOrdersFeed';
import { playChime, askNotifyPermission, notifyPermission } from '../utils/chatNotifier';
export default {
    components: { BottomNav, SetupHeaderButton, SystemStatusHeaderButton, ChangePasswordModal, HeaderChatButton },

    data: function () {
        let cachedModules = [];
        try {
            cachedModules = JSON.parse(localStorage.getItem('modules')) || [];
        } catch (e) {
            console.error('Error parsing cached modules', e);
        }
        return {
            websiteUrl: window.websiteUrl,
            lang: window.localStorage.getItem('lang') || window.appLocale || 'en',
            user: Auth.user,
            role: Role,
            pwaPrompt: window.__pwaPrompt || null,
            pwaStandalone: !!(window.matchMedia && window.matchMedia('(display-mode: standalone)').matches) || window.navigator.standalone === true,
            profileImageState,
            profile_url:
                Role === 'Seller' ? Auth.user.seller.logo_url :
                    Role === 'Delivery Boy' ? this.$baseUrl + '/images/admin_logo.png' :
                        this.$baseUrl + '/images/admin_logo.png',
            notifications: [],

            userTheme: "theme-light",
            statusState: null,
            setupState: null,
            themeIconSpinning: false,
            isToggle: false,
            sidebarMode: getSidebarMode(),
            isDesktopWidth: isDesktopSidebar(),

            //seller status
            sellerStatus: null,
            sellerStatusLoading: false,
            // Start from what the login response (or last stored user) says about this driver, so the
            // switches are right straight after login; getDeliveryBoyStatus() then refreshes them.
            deliveryBoyStatus: Auth.user && (Auth.user.delivery_boy || Auth.user.deliveryBoy)
                ? Number((Auth.user.delivery_boy || Auth.user.deliveryBoy).status)
                : null,
            deliveryBoyStatusLoading: false,
            remark: '',

            // On Duty (auto-assign delivery boy, plan §1) - distinct from deliveryBoyStatus
            // above, which is the account approval status, not live availability.
            onDuty: !!(Auth.user && (Auth.user.delivery_boy || Auth.user.deliveryBoy)
                && (Auth.user.delivery_boy || Auth.user.deliveryBoy).is_online),
            onDutyLoading: false,
            onDutyWatchId: null,
            onDutyLastSentAt: 0,
            offerUnsubscribe: null,
            offerConfirmRejectId: null,
            offerQueue: [],
            offerPopupOpen: false,
            offerSeenIds: [],
            offerNow: Date.now(),
            offerTickInterval: null,
            offerRespondingId: null,


            windowHeight: window.innerHeight,
            windowWidth: window.innerWidth,
            languages: [],
            notifications_unread_count: 0,
            modules: cachedModules,
            activeModuleId: Number(localStorage.getItem('active_module_id')) || 1,
        };
    },
    computed: {
        // Own picture for admin-side logins; sellers keep their store logo, riders the panel logo.
        avatarUrl() {
            return (this.role !== 'Seller' && this.role !== 'Delivery Boy' && this.profileImageState.url) || this.profile_url;
        },
        demoMode() { return isDemoMode(); },
        // Offers still inside their time limit. Shrinks by itself as offers run out, which is
        // also what closes the popup at 0s.
        liveOffers() {
            return this.offerQueue.filter((o) => this.offerSecondsLeft(o) > 0);
        },
        isMac() {
            return /Mac|iPhone|iPad/.test(navigator.platform || navigator.userAgent || '');
        },
        /** Header POS button: seller panel only, when this login may use the POS, and not on the POS page itself. */
        showPosButton() {
            return this.role === this.$roleSeller && this.isSellerRoute
                && this.$route.path !== '/seller/point_of_sale' && sellerUserCan(POS_PERMISSIONS);
        },
        isSellerUserLogin() {
            return this.role === this.$roleSeller && isSellerUser(this.user);
        },
        isSellerRoute() {
            // Use this.$route to access the current route
            return this.$route.path.startsWith('/seller/') || this.$route.path === '/seller';
        },
        isDeliveryBoyRoute() {
            return this.$route.path.startsWith('/delivery_boy');
        },
        currentFlag() {
            const flags = {
                'en': 'us',
                'ar': 'sa',
                'hi': 'in',
                'es': 'es',
                'fr': 'fr',
                'de': 'de',
                'it': 'it',
                'ja': 'jp',
                'ko': 'kr',
                'gu': 'in',
                'be': 'by',
                'zh': 'cn',
                'pt': 'pt',
                'ru': 'ru',
                'tr': 'tr',
                'vi': 'vn',
                'th': 'th',
                'id': 'id',
                'ms': 'my',
                'nl': 'nl',
                'pl': 'pl',
                'uk': 'ua',
                'sv': 'se',
                'no': 'no',
                'da': 'dk',
                'fi': 'fi',
                'ro': 'ro',
                'cs': 'cz',
                'hu': 'hu',
                'sk': 'sk',
                'bg': 'bg',
                'hr': 'hr',
                'sr': 'rs',
                'sl': 'si',
                'et': 'ee',
                'lv': 'lv',
                'lt': 'lt',
                'el': 'gr',
                'he': 'il',
                'fa': 'ir',
                'ur': 'pk',
                'bn': 'bd',
                'pa': 'in',
                'ta': 'in',
                'te': 'in',
                'kn': 'in',
                'ml': 'in',
                'mr': 'in',
            };
            const code = flags[(this.lang || 'en').toLowerCase()] || 'us';
            return `https://flagcdn.com/w80/${code}.png`;
        },
        currentLanguageName() {
            const lang = this.languages.find(l => l.code === this.lang);
            // Tooltip / aria-label of the language button: the language's own display name (e.g. العربية).
            return lang ? (lang.display_name || lang.name) : (this.lang || 'en');
        },
        currentModule() {
            const stored = localStorage.getItem('active_module_id');
            if (stored) {
                const found = this.modules.find(m => m.id === Number(stored));
                if (found) return found;
            }
            // No module picked yet in this browser - show whichever module is flagged
            // default on the server instead of assuming id 1 (Grocery).
            return this.modules.find(m => m.is_default) || this.modules[0] || null;
        },
        // Tooltip of the menu button: what the next click does (desktop cycle), or "Toggle sidebar" on small screens.
        sidebarNextLabel() {
            if (!this.isDesktopWidth) return this.__('toggle_sidebar', 'Toggle sidebar');
            return {
                show: this.__('minimize_side_menu', 'Minimize side menu'),
                mini: this.__('hide_side_menu', 'Hide side menu'),
                hide: this.__('show_side_menu', 'Show side menu'),
            }[this.sidebarMode] || this.__('toggle_sidebar', 'Toggle sidebar');
        },
        currentModuleName() {
            return this.currentModule ? this.moduleName(this.currentModule) : '';
        },
    },
    beforeUnmount() {
        if (this.onNotificationsRead) window.removeEventListener('panel-notifications-read', this.onNotificationsRead);
        window.removeEventListener('beforeinstallprompt', this.onPwaPrompt);
        window.removeEventListener('appinstalled', this.onPwaGone);
        window.removeEventListener('pwa-prompt-used', this.onPwaGone);
        window.removeEventListener('sidebar-mode', this.onSidebarMode);
        window.removeEventListener('resize', this.onSidebarResize);
        window.removeEventListener('resize', this.onResize);
        window.removeEventListener('DOMContentLoaded', this.onResize);
        this.$eventBus.$off('modulesUpdated');
        this.$eventBus.$off('theme-synced', this.onThemeSynced);
        this.$eventBus.$off('languagesUpdated');
        this.stopOnDutyLocationWatch();
        this.stopOfferPolling();
        if (this.notificationPoller) this.notificationPoller.stop();
    },
    mounted: function () {
        // theme switched in another tab (utils/tabSync): keep the toggle icon in step
        this.$eventBus.$on('theme-synced', this.onThemeSynced);
        profileImageState.url = (Auth.user && Auth.user.profile_image_url) || null;
        window.addEventListener('beforeinstallprompt', this.onPwaPrompt);
        window.addEventListener('appinstalled', this.onPwaGone);
        window.addEventListener('pwa-prompt-used', this.onPwaGone);
        window.addEventListener('sidebar-mode', this.onSidebarMode);
        window.addEventListener('resize', this.onSidebarResize);
        // Fetch initial seller status if the user is a seller
        if (this.role === this.$roleSeller && !this.isSellerUserLogin)
            this.getSellerStatus();

        // Fetch initial delivery boy status if the user is a delivery boy
        if (this.role === this.$roleDeliveryBoy) {
            this.getDeliveryBoyStatus();
        }

        this.$nextTick(() => {
            window.addEventListener('resize', this.onResize);
            window.addEventListener('DOMContentLoaded', this.onResize);
        })

        const initUserTheme = this.getTheme();
        this.setTheme(initUserTheme);

        // Every 40 s, paused while the tab is hidden (refreshes at once on return). created() did the first load.
        this.notificationPoller = createVisiblePoller(() => this.getNotifications(), 40000, { immediate: false });
        this.notificationPoller.start();
        // The notifications page marks rows read ("Mark all as read"): refresh the bell at once.
        this.onNotificationsRead = () => this.getNotifications();
        window.addEventListener('panel-notifications-read', this.onNotificationsRead);

        this.getLanguage();
        if (this.role !== this.$roleSeller && this.role !== this.$roleDeliveryBoy) {
            this.getModules();
        }

        this.$eventBus.$on('modulesUpdated', () => {
            if (this.role !== this.$roleSeller && this.role !== this.$roleDeliveryBoy) {
                this.getModules();
            }
        });

        // Keep the header language dropdown in sync with Manage Languages - without this it
        // only ever fetched once on mount, so a newly added/deleted language didn't show up
        // there until a full page reload.
        this.$eventBus.$on('languagesUpdated', () => {
            this.getLanguage();
        });
    },
    created() {
        this.getNotifications();
    },
    watch: {
        'user.delivery_boy.id'(id) {
            if (id && this.role === this.$roleDeliveryBoy) {
                this.getDeliveryBoyStatus();
            }
        }
    },


    methods: {
        onSidebarMode(e) { this.sidebarMode = e.detail; },
        onSidebarResize() { this.isDesktopWidth = isDesktopSidebar(); },
        //seller status toggle
        getSellerStatus() {
            axios.post(this.$apiUrl + '/seller/get_seller_status', {
                seller_id: this.user.seller.id
            })
                .then(response => {
                    if (response.data && response.data.data) {
                        this.sellerStatus = Number(response.data.data.status);
                    }
                })
                .catch(error => {
                    console.error('Error fetching seller status:', error.response?.data || error);
                });
        },

        //delivery boy status toggle
        getDeliveryBoyStatus() {
            // The stored user may carry the driver under `delivery_boy` or `deliveryBoy`, or not yet at
            // all right after login; the API falls back to the logged-in driver when no id is sent, so
            // never let a missing id stop the status (Active / On Duty) from being restored.
            const driver = (this.user && (this.user.delivery_boy || this.user.deliveryBoy)) || null;
            axios.post(this.$apiUrl + '/delivery_boy/get_delivery_boy_status', driver && driver.id ? { id: driver.id } : {})
                .then(response => {
                    if (response.data && response.data.data) {
                        this.deliveryBoyStatus = Number(response.data.data.status);
                        this.onDuty = !!response.data.data.is_online;
                        if (this.onDuty) {
                            this.startOnDutyLocationWatch();
                            this.startOfferPolling();
                        } else {
                            this.stopOnDutyLocationWatch();
                            this.stopOfferPolling();
                        }
                    }
                })
                .catch(error => {
                    console.error('Error fetching delivery boy status:', error.response?.data || error);
                });
        },

        // On Duty toggle (auto-assign delivery boy, plan §1) - starts/stops the browser
        // geolocation watch and the incoming-offer poll. Distinct from the account
        // active/deactive status toggle above.
        // Top-bar switch: flips the state, then toggleOnDuty() sends it (it expects the new state already set).
        flipDuty() {
            if (this.onDutyLoading) return;
            this.onDuty = !this.onDuty;
            // Going on duty: ask once for notification permission (offers then also alert in a background window).
            if (this.onDuty) askNotifyPermission();
            this.toggleOnDuty();
        },
        // Avatar-menu switch for the account status (1 active / 3 deactivated), sent by toggleDeliveryBoyStatus().
        // Deactivating asks first: it stops every order (no offers, no assignments) until the rider turns it back on.
        flipAccountStatus() {
            if (this.deliveryBoyStatusLoading) return;
            const apply = () => {
                this.deliveryBoyStatus = this.deliveryBoyStatus === 1 ? 3 : 1;
                this.toggleDeliveryBoyStatus();
            };
            if (this.deliveryBoyStatus !== 1) { apply(); return; }
            const tr = (k, f) => { const v = this.__(k); return v && v !== k ? v : f; };
            this.$swal.fire({
                title: tr('deactivate_account_q', 'Deactivate your account?'),
                text: tr('deactivate_rider_account_text', 'While your account is deactivated you get no order offers and no new orders are assigned to you. Turn it back on here any time.'),
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: tr('deactivate', 'Deactivate'),
                cancelButtonText: tr('cancel', 'Cancel'),
                confirmButtonColor: 'var(--theme-error-500)',
                            }).then((result) => {
                if (result.isConfirmed) apply();
            });
        },
        toggleOnDuty() {
            if (this.onDutyLoading) return;
            this.onDutyLoading = true;
            // v-model already flipped this.onDuty to the desired new state by the time
            // @change fires - mirrors toggleDeliveryBoyStatus's optimistic-update pattern.
            const turningOn = this.onDuty;
            const previousState = !turningOn;

            const submit = (latitude, longitude) => {
                const formData = new FormData();
                formData.append('is_online', turningOn ? 1 : 0);
                if (latitude && longitude) {
                    formData.append('latitude', latitude);
                    formData.append('longitude', longitude);
                }

                axios.post(this.$deliveryBoyApiUrl + '/toggle_duty', formData)
                    .then((response) => {
                        if (response.data.status === 1) {
                            if (turningOn) {
                                this.startOnDutyLocationWatch();
                                this.startOfferPolling();
                            } else {
                                this.stopOnDutyLocationWatch();
                                this.stopOfferPolling();
                                this.offerQueue = [];
                            }
                        } else {
                            this.onDuty = previousState;
                            this.showError(response.data.message);
                        }
                    })
                    .catch((error) => {
                        this.onDuty = previousState;
                        this.showError(error.response?.data?.message || error.message || __('something_went_wrong'));
                    })
                    .finally(() => {
                        this.onDutyLoading = false;
                    });
            };

            if (turningOn && navigator.geolocation) {
                navigator.geolocation.getCurrentPosition(
                    (position) => submit(position.coords.latitude, position.coords.longitude),
                    () => submit(null, null),
                    { enableHighAccuracy: true, timeout: 8000 }
                );
            } else {
                submit(null, null);
            }
        },

        startOnDutyLocationWatch() {
            if (this.onDutyWatchId !== null || !navigator.geolocation) return;
            this.onDutyWatchId = navigator.geolocation.watchPosition(
                (position) => this.sendOnDutyLocationUpdate(position),
                (error) => console.error('On-duty location error:', error.message),
                { enableHighAccuracy: true, maximumAge: 10000 }
            );
        },
        stopOnDutyLocationWatch() {
            if (this.onDutyWatchId === null) return;
            navigator.geolocation.clearWatch(this.onDutyWatchId);
            this.onDutyWatchId = null;
        },
        sendOnDutyLocationUpdate(position) {
            // watchPosition can fire far more often than needed - send at most every 20s.
            const now = Date.now();
            if (now - this.onDutyLastSentAt < 20000) return;
            this.onDutyLastSentAt = now;

            const formData = new FormData();
            formData.append('latitude', position.coords.latitude);
            formData.append('longitude', position.coords.longitude);

            axios.post(this.$deliveryBoyApiUrl + '/update_location', formData)
                .catch((error) => {
                    console.error('Failed to send on-duty location update:', error);
                });
        },

        // Incoming-offer popup - polled, not websocket-driven (works identically on
        // shared hosting or a VPS, no Pusher/Reverb dependency). It reads the whole offer queue
        // (DeliveryBoyController::requestedOrders), so several offers can be answered one by one.
        // Uses the shared requested-orders poll (utils/requestedOrdersFeed.js): the Requested orders page reads
        // the same request instead of polling on its own, and the poll sleeps while the tab is hidden.
        startOfferPolling() {
            if (this.offerUnsubscribe) return;
            this.offerUnsubscribe = subscribeRequestedOrders((queue, error) => this.onOfferQueue(queue, error));
            // One-second clock: counts every offer down and drops it from the popup at 0s.
            if (this.offerTickInterval === null) {
                this.offerTickInterval = setInterval(() => { this.offerNow = Date.now(); }, 1000);
            }
        },
        stopOfferPolling() {
            if (this.offerUnsubscribe) {
                this.offerUnsubscribe();
                this.offerUnsubscribe = null;
            }
            if (this.offerTickInterval !== null) {
                clearInterval(this.offerTickInterval);
                this.offerTickInterval = null;
            }
        },
        pollCurrentOffer() {
            refreshRequestedOrders();
        },
        onOfferQueue(queue, error) {
            // a failed poll is retried in 6 s; an answer on its way reloads the queue itself
            if (error || this.offerRespondingId !== null) return;
            this.offerQueue = queue;
            this.offerNow = Date.now();
            if (this.offerConfirmRejectId !== null && !queue.some((o) => o.order_id === this.offerConfirmRejectId)) {
                this.offerConfirmRejectId = null;
            }

            // Open the popup when a new offer arrives. If the driver closed it, it stays
            // closed until the next new offer; the header button reopens it any time.
            const fresh = this.offerQueue.filter((o) =>
                this.offerSecondsLeft(o) > 0 && !this.offerSeenIds.includes(o.attempt_id));
            if (fresh.length) {
                this.offerSeenIds = this.offerSeenIds.concat(fresh.map((o) => o.attempt_id)).slice(-100);
                this.offerPopupOpen = true;
                this.alertNewOffer(fresh[0]);
            }
        },
        // New timed offer: chime (same sound as chat), a short vibration on phones, and a system notification
        // when the panel window is not in front (permission asked when going on duty).
        alertNewOffer(offer) {
            playChime(true);
            try { if (navigator.vibrate) navigator.vibrate([200, 100, 200]); } catch (e) { /* not supported */ }
            if (notifyPermission() === 'granted' && !document.hasFocus()) {
                try {
                    const n = new Notification(this.__('new_order_offer', 'New order offer'), {
                        body: this.__('order', 'Order') + ' #' + offer.order_id,
                        tag: 'order-offer-' + offer.attempt_id,
                        icon: (window.baseUrl || '') + '/images/favicon.png',
                    });
                    n.onclick = () => { try { window.focus(); } catch (e) { /* ignore */ } this.offerPopupOpen = true; n.close(); };
                    setTimeout(() => n.close(), 15000);
                } catch (e) { /* Android Chrome: page notifications not allowed; the chime and popup still show */ }
            }
        },
        // Counted from seconds_left + the time the list arrived (not the phone's clock), see requestedOrdersFeed.js
        offerSecondsLeft(offer) {
            return feedOfferSecondsLeft(offer, this.offerNow);
        },
        respondToOffer(offer, action) {
            if (this.offerRespondingId !== null) return;
            this.offerRespondingId = offer.order_id;
            this.offerConfirmRejectId = null;

            const formData = new FormData();
            formData.append('order_id', offer.order_id);
            formData.append('action', action);

            axios.post(this.$deliveryBoyApiUrl + '/requested_orders/respond', formData)
                .then((response) => {
                    if (response.data.status !== 1) {
                        this.showError(response.data.message);
                    } else if (action === 'accept') {
                        // Straight to the accepted order (address, Call, Navigate)
                        this.offerPopupOpen = false;
                        this.$router.push({ name: 'DeliveryBoyOrder', params: { id: offer.order_id } }).catch(() => {});
                    }
                })
                .catch((error) => {
                    this.showError(error.response?.data?.message || error.message || __('something_went_wrong'));
                })
                .finally(() => {
                    this.offerRespondingId = null;
                    // Drop it now, then reload so the remaining offers stay accurate.
                    this.offerQueue = this.offerQueue.filter((o) => o.order_id !== offer.order_id);
                    this.pollCurrentOffer();
                });
        },

        // Toggle seller status update
        toggleSellerStatus() {
            if (this.sellerStatusLoading) return;

            const previousStatus = this.sellerStatus === 1 ? 3 : 1;
            this.sellerStatusLoading = true;

            // The seller's own route (the admin one refuses seller logins). The server decides: it refuses switching
            // off while orders are open, and switching on after an admin deactivated the store.
            let formData = new FormData();
            formData.append('status', this.sellerStatus);

            axios
                .post(this.$apiUrl + '/seller/update_seller_status', formData, {
                    headers: { 'Content-Type': 'multipart/form-data' },
                })
                .then((response) => {
                    if (response.data.status !== 1) {
                        this.sellerStatus = previousStatus;
                        this.showError(response.data.message || __('something_went_wrong'));
                    }
                })
                .catch((error) => {
                    this.sellerStatus = previousStatus;
                    this.showError(error.response?.data?.message || error.message || __('something_went_wrong'));
                })
                .finally(() => {
                    this.sellerStatusLoading = false;
                });
        },

        // Toggle delivery boy status update
        toggleDeliveryBoyStatus() {
            if (this.deliveryBoyStatusLoading) return;

            const previousStatus = this.deliveryBoyStatus === 1 ? 3 : 1;
            this.deliveryBoyStatusLoading = true;

            let formData = new FormData();
            formData.append('id', this.user.delivery_boy.id);
            formData.append('status', this.deliveryBoyStatus);
            axios
                .post(this.$apiUrl + '/delivery_boys/update-status', formData, {
                    headers: { 'Content-Type': 'multipart/form-data' },
                })
                .then((response) => {
                    if (response.data.status === 1) {
                    } else {
                        this.deliveryBoyStatus = previousStatus;
                        this.showError(response.data.message);
                    }
                })
                .catch((error) => {
                    this.deliveryBoyStatus = previousStatus;
                    this.showError(error.response?.data?.message || error.message || __('something_went_wrong'));
                })
                .finally(() => {
                    this.deliveryBoyStatusLoading = false;
                });
        },

        logout() {
            let role_id = Auth.user.role_id;

            // Clear language session on server before logout
            axios.post(this.$apiUrl + '/clear_language_session')
                .then(() => {
                    // Now proceed with logout
                    Auth.logout();
                    setTimeout(() => {
                        if (role_id === 3) {
                            this.$router.push('/seller/login');
                        } else if (role_id === 4) {
                            this.$router.push('/delivery_boy/login');
                        } else {
                            this.$router.push('/login');
                        }
                        window.location.reload();
                    }, 500);
                })
                .catch(() => {
                    // If API call fails, still proceed with logout
                    Auth.logout();
                    setTimeout(() => {
                        if (role_id === 3) {
                            this.$router.push('/seller/login');
                        } else if (role_id === 4) {
                            this.$router.push('/delivery_boy/login');
                        } else {
                            this.$router.push('/login');
                        }
                        window.location.reload();
                    }, 500);
                });
        },
        getFlagByCode(langCode) {
            const flags = {
                'en': 'us',
                'ar': 'sa',
                'hi': 'in',
                'es': 'es',
                'fr': 'fr',
                'de': 'de',
                'it': 'it',
                'ja': 'jp',
                'ko': 'kr',
                'gu': 'in',
                'be': 'by',
                'zh': 'cn',
                'pt': 'pt',
                'ru': 'ru',
                'tr': 'tr',
                'vi': 'vn',
                'th': 'th',
                'id': 'id',
                'ms': 'my',
                'nl': 'nl',
                'pl': 'pl',
                'uk': 'ua',
                'sv': 'se',
                'no': 'no',
                'da': 'dk',
                'fi': 'fi',
                'ro': 'ro',
                'cs': 'cz',
                'hu': 'hu',
                'sk': 'sk',
                'bg': 'bg',
                'hr': 'hr',
                'sr': 'rs',
                'sl': 'si',
                'et': 'ee',
                'lv': 'lv',
                'lt': 'lt',
                'el': 'gr',
                'he': 'il',
                'fa': 'ir',
                'ur': 'pk',
                'bn': 'bd',
                'pa': 'in',
                'ta': 'in',
                'te': 'in',
                'kn': 'in',
                'ml': 'in',
                'mr': 'in',
            };
            const code = flags[(langCode || 'en').toLowerCase()] || 'us';
            return `https://flagcdn.com/w80/${code}.png`;
        },
        selectLanguage(code) {
            this.changeLanguage({ target: { value: code } });
        },
        changeLanguage(event) {
            // Update the selected language based on the change event
            this.lang = event.target.value;
            window.localStorage.setItem('lang', this.lang);
            this.isLoading = true;
            let data = {
                language: this.lang
            };
            axios.post(this.$apiUrl + '/change_language', data)
                .then((response) => {
                    this.isLoading = false;
                    // Apply RTL based on language type from API (any language can be RTL)
                    this.applyRtlForLanguage(this.lang);
                    // Update the default language in local state
                    this.updateDefaultLanguage(this.lang);

                    window.localStorage.removeItem('language');

                    const currentUrl = window.location.href.split('?')[0].split('#')[0];
                    const cacheBuster = '_t=' + Date.now();
                    window.location.href = currentUrl + '?' + cacheBuster;
                });
        },
        updateDefaultLanguage(newDefaultLanguage) {
            // Update the default language in the languages array
            this.languages.forEach(language => {
                if (language.code === newDefaultLanguage) {
                    language.is_default = 1;
                } else {
                    language.is_default = 0;
                }
            });
        },
        getLanguage() {
            this.isLoading = true;
            let data = {
                params: {
                    system_type: 4
                }
            };
            axios.get(this.$apiUrl + '/system_languages', data)
                .then((response) => {
                    this.isLoading = false;
                    let data = response.data;
                    if (data && Array.isArray(data.data)) {
                        this.languages = data.data;
                        this.totalRows = this.languages.length;
                    } else {
                        this.languages = [];
                        this.totalRows = 0;
                    }
                    // Apply RTL based on language type from API (any language can be RTL)
                    this.applyRtlForLanguage(window.localStorage.getItem('lang') || this.lang);
                })
                .catch((error) => {
                    this.isLoading = false;
                    console.error('Error fetching languages:', error);
                });
        },
        // Module name in the selected language (Modules > edit > language tab); falls back to the default name.
        moduleName(mod) {
            const lang = this.languages.find(l => l.code === (window.localStorage.getItem('lang') || this.lang));
            if (lang && mod && Array.isArray(mod.translations)) {
                const t = mod.translations.find(tr => Number(tr.language_id) === Number(lang.id));
                if (t && t.name && t.name.trim() !== '') {
                    return t.name;
                }
            }
            return mod ? mod.name : '';
        },
        getModules() {
            axios.get(this.$apiUrl + '/modules')
                .then(response => {
                    if (response.data && response.data.data) {
                        this.modules = response.data.data;
                        localStorage.setItem('modules', JSON.stringify(response.data.data));

                        // First time in this browser - nothing picked yet, so lock in the
                        // server's default module instead of silently sending header 1.
                        if (!localStorage.getItem('active_module_id')) {
                            const defaultModule = this.modules.find(m => m.is_default) || this.modules[0];
                            if (defaultModule) {
                                localStorage.setItem('active_module_id', defaultModule.id);
                                window.axios.defaults.headers.common['X-Module-Id'] = defaultModule.id;
                            }
                        }
                    }
                })
                .catch(error => {
                    console.error('Error fetching modules:', error);
                });
        },
        selectModule(moduleId) {
            localStorage.setItem('active_module_id', moduleId);
            broadcast('module', { moduleId });
            window.axios.defaults.headers.common['X-Module-Id'] = moduleId;
            window.location.reload();
        },
        /**
         * Apply or remove RTL class on body based on language type from API.
         * Uses language.type from supported_languages (rtl/ltr) - not hardcoded to any specific language.
         */
        applyRtlForLanguage(langCode) {
            const lang = this.languages.find(l => (l.code || '').toLowerCase() === (langCode || '').toLowerCase());
            const isRtl = lang && String(lang.type || '').toLowerCase() === 'rtl';
            // body/html "rtl" class plus <html dir lang>, so [dir=rtl] rules and native controls follow too
            applyDirection(isRtl, langCode);
            // Remembered so pages without this header (login, error pages) can apply RTL on first paint.
            try { localStorage.setItem('is_rtl', isRtl ? '1' : '0'); } catch (e) { }
        },
        getNotifications(event) {
            axios.get(this.$apiUrl + '/get_top_notifications')
                .then((response) => {
                    this.notifications = response.data.data.notifications;
                    this.notifications_unread_count = response.data.data.unread;
                })
                .catch(() => { /* background poll: the next one (40 s) retries; no toast every time the network blips */ });
        },
        markAsReadNotification(notification) {
            if (notification.read_at == null) {
                axios.post(this.$apiUrl + '/notification_read', { id: notification.id })
                    .then(() => {
                        this.getNotifications();
                    })
                    .catch(() => { /* stays unread; the list shows it again */ });
            }
        },
        confirmMarkAllAsRead() {
            // Show SweetAlert confirmation dialog before marking all notifications as read
            this.$swal.fire({
                title: __('are_you_sure'),
                text: __('do_you_want_to_mark_all_notifications_as_read'),
                icon: 'question',
                showCancelButton: true,
                confirmButtonText: __('yes_sure'),
                cancelButtonText: __('cancel'),
                confirmButtonColor: 'var(--theme-primary-500)',
                            }).then((result) => {
                // If user confirms, proceed to mark all as read
                if (result.value) {
                    this.markAllAsRead();
                }
            });
        },
        markAllAsRead() {
            // Mark all notifications as read by calling the API without id parameter
            axios.post(this.$apiUrl + '/notification_read')
                .then((response) => {
                    // Refresh notifications to update the UI
                    this.getNotifications();
                    // Show success message
                    this.showMessage("success", response.data.message || __('all_notifications_marked_as_read', 'All notifications marked as read'));
                })
                .catch((error) => {
                    // Show error message if something goes wrong
                    this.showError(__('failed_to_mark_all_notifications_as_read', 'Failed to mark all notifications as read'));
                });
        },
        changeDateTime(dateTime) {
                return moment(dateTime).fromNow();
        },
        setTheme(theme, event) {
            if (theme !== 'theme-dark' && theme !== 'theme-light') theme = this.getMediaPreference();
            const applyThemeClass = () => {
                localStorage.setItem("user-theme", theme);
                this.userTheme = theme;
                // Only swap theme classes so RTL class is preserved (sidebar stays on correct side in RTL + dark mode).
                document.body.classList.remove('theme-light', 'theme-dark');
                document.body.classList.add(theme);
                broadcast('theme', { theme });
            };

            // Vertical wipe for an actual click (utils/themeTransition).
            switchThemeWithReveal(applyThemeClass, event);
        },

        onPwaPrompt(e) { this.pwaPrompt = e; },
        onPwaGone() { this.pwaPrompt = null; },
        async installPwa() {
            const ev = this.pwaPrompt;
            if (!ev) {
                // The browser is not offering the install dialog (Incognito, already installed, Firefox, iOS Safari).
                this.showMessage('info', this.__('install_not_available', 'Install is not available in this browser window. Use the browser menu (Install app / Add to Home Screen), and not in a private window.'));
                return;
            }
            this.pwaPrompt = null;
            window.__pwaPrompt = null;
            ev.prompt();
            try { await ev.userChoice; } catch (e) { /* closed */ }
            // the bottom banner is for the same event, so it goes too
            window.dispatchEvent(new CustomEvent('pwa-prompt-used'));
        },
        getMediaPreference() {
            // light is the default; the OS preference is not followed
            return "theme-light";
        },

        getTheme() {
            let user_theme = localStorage.getItem("user-theme");
            // nothing saved yet (or an old "null" value): default to light
            if (user_theme !== 'theme-dark' && user_theme !== 'theme-light') {
                user_theme = this.getMediaPreference();
            }
            this.userTheme = user_theme;
            return user_theme;
        },
        onThemeSynced(theme) {
            this.userTheme = theme;
        },
        toggleTheme(event) {
            const activeTheme = localStorage.getItem("user-theme");
            this.themeIconSpinning = true;
            setTimeout(() => { this.themeIconSpinning = false; }, 650);
            if (activeTheme === "theme-light" || activeTheme == "" || activeTheme == "undefined" || activeTheme == "null") {
                this.setTheme("theme-dark", event);
            } else {
                this.setTheme("theme-light", event);
            }
        },
        onResize() {
            this.windowHeight = window.innerHeight;
            this.windowWidth = window.innerWidth
        },


        handleNotificationClick(notification) {
            this.markAsReadNotification(notification);

            // Seller / delivery boy request sent again after a rejection: open the matching requests list.
            if (notification.data.type === 'registration_resubmitted') {
                if (this.isSellerRoute) {
                    this.$router.push('/seller/delivery_boy_requests');
                } else {
                    this.$router.push(notification.data.subject_type === 'seller' ? '/registered_sellers' : '/registered_delivery_boys');
                }
                return;
            }
            // Low stock digest (panel:notify-low-stock): open Stock Management filtered to low stock.
            if (notification.data.type === 'low_stock') {
                if (notification.data.url) this.$router.push(notification.data.url);
                return;
            }
            // Product rejected by the admin (with a reason): open the product's edit page in the seller panel.
            if (notification.data.type === 'product_rejected') {
                if (notification.data.url) this.$router.push(notification.data.url);
                return;
            }

            const orderId = notification.data.order_id;

            if (this.isSellerRoute) {
                this.$router.push('/seller/orders/view/' + orderId);
            } else if (this.isDeliveryBoyRoute) {
                this.$router.push('/delivery_boy/orders/view/' + orderId);
            } else {
                axios.get(this.$apiUrl + '/orders/view/' + orderId)
                    .then((response) => {
                        const order = response.data.data.order;
                        if (order) {
                            if (order.order_type === 'selfpickup') {
                                this.$router.push('/self_pickup_orders/view/' + orderId);
                            } else {
                                this.$router.push('/orders/view/' + orderId);
                            }
                        } else {
                            this.$router.push('/orders/view/' + orderId);
                        }
                    })
                    .catch((error) => {
                        this.$router.push('/orders/view/' + orderId);
                    });
            }
        },
        parseNotification(notification) {
            const text = notification.data.text || '';
            let title = __('notification', 'Notification');
            let body = text;

            const type = notification.data.type || '';
            const lowerText = text.toLowerCase();

            // Body always comes from the real server-computed text - never fabricate customer/store/total data.
            // icon + tone (theme colour family) for the popup tile
            let icon = 'bi bi-truck';
            let tone = 'info';
            if (type === 'product_rejected') {
                title = __('product_rejected', 'Product rejected');
                icon = 'bi bi-x-circle'; tone = 'error';
            } else if (type === 'low_stock') {
                title = __('low_stock_alert', 'Low Stock Alert');
                icon = 'bi bi-box-seam'; tone = 'warn';
            } else if (type === 'registration_resubmitted') {
                title = __('request_resubmitted', 'Request resubmitted');
                icon = 'bi bi-arrow-repeat'; tone = 'info';
            } else if (type === 'auto_assign_failed') {
                // Checked first: its text contains "assign", which would otherwise read as "Order Assigned".
                title = __('manual_assignment_needed', 'Manual Assignment Needed');
                icon = 'bi bi-exclamation-triangle'; tone = 'warn';
            } else if (type === 'return_request_new' || type === 'return_request_sent' || type === 'return_request_status' || lowerText.includes('return')) {
                title = __('return_request_received', 'Return Request Received');
                icon = 'bi bi-arrow-counterclockwise'; tone = 'warn';
            } else if (lowerText.includes('cancel')) {
                title = __('order_cancelled', 'Order Cancelled');
                icon = 'bi bi-x-circle'; tone = 'error';
            } else if (lowerText.includes('receive') || lowerText.includes('place') || lowerText.includes('new order')) {
                title = __('new_order_placed', 'New Order Placed');
                icon = 'bi bi-bag-check'; tone = 'primary';
            } else if (lowerText.includes('assign')) {
                title = __('order_assigned', 'Order Assigned');
                icon = 'bi bi-person-check'; tone = 'info';
            } else if (lowerText.includes('picked') || lowerText.includes('pickup')) {
                title = __('order_out_for_pickup', 'Order Out for Pickup');
                icon = 'bi bi-box-seam'; tone = 'info';
            } else if (lowerText.includes('out for delivery')) {
                // Before the "deliver" test: on its way is not delivered.
                title = __('outForDelivery', 'Out For Delivery');
                icon = 'bi bi-truck'; tone = 'info';
            } else if (lowerText.includes('deliver')) {
                title = __('order_delivered', 'Order Delivered');
                icon = 'bi bi-check2-circle'; tone = 'success';
            } else {
                title = __('order_status_update', 'Order Status Update');
            }

            return {
                title,
                body,
                icon,
                tone
            };
        }
    }
}
</script>
<style scoped>
/* Demo mode badge (header): warning tone, visible in light and dark */
.header-demo-badge {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    height: 32px;
    padding: 0 12px;
    border-radius: 999px;
    border: 1px solid color-mix(in srgb, var(--theme-warn-500) 45%, transparent);
    background: color-mix(in srgb, var(--theme-warn-500) 12%, var(--ui-surface));
    color: var(--theme-warn-700);
    font-size: 12px;
    font-weight: 700;
    letter-spacing: .02em;
    white-space: nowrap;
    cursor: default;
}
.header-demo-badge__dot {
    width: 8px;
    height: 8px;
    border-radius: 50%;
    background: var(--theme-warn-500);
    box-shadow: 0 0 0 3px color-mix(in srgb, var(--theme-warn-500) 25%, transparent);
    animation: header-demo-pulse 2s ease-in-out infinite;
}
@keyframes header-demo-pulse { 50% { box-shadow: 0 0 0 5px color-mix(in srgb, var(--theme-warn-500) 10%, transparent); } }
@media (prefers-reduced-motion: reduce) { .header-demo-badge__dot { animation: none; } }
@media (max-width: 575.98px) { .header-demo-badge__text { display: none; } .header-demo-badge { padding: 0 9px; } }
body.theme-dark .header-demo-badge {
    border-color: color-mix(in srgb, var(--theme-warn-400) 50%, transparent);
    background: color-mix(in srgb, var(--theme-warn-500) 16%, var(--theme-neutral-900));
    color: var(--theme-warn-300);
}
/* Active/On-Duty pills (delivery boy dropdown) - reuse the theme's own orange tokens
   instead of Bootstrap's green/red so they don't clash with the orange toggle switch. */
.status-pill {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 6px 14px;
    border-radius: 999px;
    font-size: 0.85rem;
    font-weight: 600;
}
.status-pill-soft {
    background: var(--figma-primary-light, var(--theme-primary-50));
    color: var(--figma-primary, var(--theme-primary-500));
}
.status-pill-muted {
    background: var(--theme-neutral-100);
    color: var(--theme-neutral-400);
}
/* Dark mode: the light pill backgrounds above made the label unreadable - use a translucent tint
   with a lighter text colour so Active / Deactive / On Duty stay visible. */
body.theme-dark .status-pill.status-pill-soft {
    background: color-mix(in srgb, var(--theme-primary-500) 18%, transparent);
    color: var(--theme-warn-400);
}
body.theme-dark .status-pill.status-pill-muted {
    background: color-mix(in srgb, var(--theme-neutral-400) 18%, transparent);
    color: var(--theme-neutral-300);
}

/* .navbar {
    background: transparent;
    padding: 0.75rem 1rem;
} */
/* 
.figma-header {
    background: var(--ui-surface);
    position: sticky;
    top: 0;
    z-index: 1020;
    border-bottom: 1px solid var(--ui-border);
} */
.figma-header {
    background: var(--ui-surface);
    box-shadow: none !important;
    /* remove these */
    /* position: sticky; */
    /* top: 0; */
    /* z-index: 1020; */
}

.navbar {
    background: transparent;
    min-height: 70px;
}

.container-fluid {
    padding-left: 20px;
    padding-right: 20px;
}


.website-link {
    background: var(--theme-neutral-100);
    border-radius: 6px;
    font-size: 0.8rem;
    color: var(--theme-neutral-600);
    text-decoration: none;
    transition: all 0.2s ease;
}

.website-link:hover {
    background: var(--theme-neutral-200);
    color: var(--theme-success-500);
}

/* Point of Sale quick action (seller header) */
.header-pos-btn {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    height: 40px;
    padding: 0 14px;
    border-radius: var(--ui-radius);
    background: var(--theme-primary-500);
    border: 1px solid var(--theme-primary-500);
    color: #fff !important;
    font-weight: 600;
    font-size: 14px;
    text-decoration: none;
    white-space: nowrap;
    flex-shrink: 0;
    transition: background-color 0.15s ease, border-color 0.15s ease;

    i { font-size: 16px; line-height: 1; color: #fff; }

    &:hover {
        background: var(--theme-primary-600);
        border-color: var(--theme-primary-600);
        color: #fff !important;
    }

    &:focus-visible {
        outline: 2px solid var(--theme-primary-500);
        outline-offset: 2px;
    }
}

@media (max-width: 575.98px) {
    .header-pos-btn { width: 40px; padding: 0; justify-content: center; }
    .header-pos-btn__text { display: none; }
}

/* Header Icon Buttons & Sidebar Toggle */
.header-icon-btn {
    width: 40px;
    height: 40px;
    border: 1px solid var(--ui-border);
    border-radius: var(--ui-radius);
    background: var(--ui-surface);
    color: var(--ui-text);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    text-decoration: none;
    cursor: pointer;
    padding: 0;
    flex-shrink: 0;
    transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease;
    box-shadow: none;

    &:hover {
        background: var(--ui-surface-muted);
        border-color: var(--ui-border-strong);
        color: var(--theme-primary-500);
    }

    &:focus-visible {
        outline: none;
        box-shadow: 0 0 0 2px color-mix(in srgb, var(--theme-primary-500) 25%, transparent);
    }
}

.burger-btn {
    width: 40px;
    height: 40px;
    border: 1px solid var(--ui-border);
    border-radius: var(--ui-radius);
    background: var(--ui-surface);
    color: var(--ui-text);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    text-decoration: none;
    cursor: pointer;
    padding: 0;
    flex-shrink: 0;
    transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease;
    box-shadow: none;

    &:hover {
        background: var(--ui-surface-muted);
        border-color: var(--ui-border-strong);
        color: var(--theme-primary-500);
    }
}

/* Header pill button (Search) */
.header-cache-btn {
    height: 40px;
    padding: 0 14px;
    border: 1px solid var(--ui-border) !important;
    border-radius: var(--ui-radius) !important;
    background: var(--ui-surface) !important;
    color: var(--ui-text) !important;
    font-size: 13px !important;
    font-weight: 600 !important;
    font-family: var(--ui-font) !important;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    white-space: nowrap;
    flex-shrink: 0;
    cursor: pointer;
    box-shadow: none !important;
    transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease;

    &:hover {
        background: var(--ui-surface-muted) !important;
        border-color: var(--ui-border-strong) !important;
        color: var(--theme-primary-500) !important;
    }
}

/* Module & Language Selector */
.module-selector,
.lang-selector {
    height: 40px;
    padding: 0 12px;
    border: 1px solid var(--ui-border) !important;
    border-radius: var(--ui-radius) !important;
    background: var(--ui-surface) !important;
    color: var(--ui-text) !important;
    display: inline-flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    white-space: nowrap;
    cursor: pointer;
    user-select: none;
    transition: background-color 0.15s ease, border-color 0.15s ease;

    &:hover {
        background: var(--ui-surface-muted) !important;
        border-color: var(--ui-border-strong) !important;
    }

    .module-icon {
        width: 20px;
        height: 20px;
        object-fit: contain;
    }

    .lang-flag {
        width: 20px;
        height: 20px;
        object-fit: cover;
    }

    .module-name,
    .lang-name {
        font-size: 13px;
        font-weight: 600;
        color: var(--ui-heading);
    }

    .module-chevron,
    .lang-chevron {
        font-size: 11px;
        color: var(--ui-text-subtle);
    }
}

/* Notification badge */
.header-badge-count {
    position: absolute;
    top: -4px;
    right: -4px;
    min-width: 18px;
    height: 18px;
    padding: 0 4px;
    border-radius: 999px;
    background: var(--theme-error-500);
    color: #ffffff;
    font-size: 10px;
    font-weight: 700;
    line-height: 1;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border: 2px solid var(--ui-surface);
}

/* Divider */
.header-divider {
    width: 1px;
    height: 24px;
    background: var(--ui-border);
    margin: 0 4px;
    flex-shrink: 0;
}

/* User dropdown toggle */
/* user chip: styled with the other header controls in custom-egrocer.scss ("Header controls") */

/* Custom Language Dropdown Menu */
.lang-dropdown-menu {
    min-width: 110px !important;
    padding: 6px !important;
    border-radius: 12px !important;
    border: 1px solid var(--ui-border) !important;
    box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.05), 0 4px 6px -2px rgba(0, 0, 0, 0.02) !important;
}
.lang-dropdown-menu .dropdown-item {
    border-radius: 8px !important;
    padding: 6px 12px !important;
    color: var(--ui-text) !important;
    font-size: 0.85rem !important;
    transition: all 0.2s ease !important;
}
.lang-dropdown-menu .dropdown-item:hover,
.lang-dropdown-menu .dropdown-item.active {
    background-color: var(--ui-primary-soft) !important;
    color: var(--theme-primary-600) !important;
}
body.theme-dark .lang-dropdown-menu {
    background-color: var(--ui-surface) !important;
    border-color: var(--ui-border) !important;
}
body.theme-dark .lang-dropdown-menu .dropdown-item {
    color: var(--ui-text) !important;
}
body.theme-dark .lang-dropdown-menu .dropdown-item:hover,
body.theme-dark .lang-dropdown-menu .dropdown-item.active {
    background-color: var(--ui-primary-soft) !important;
    color: var(--theme-primary-400) !important;
}

/* User Menu */
.user-dropdown-link {
    text-decoration: none;
    padding: 2px;
    border-radius: 12px;
    transition: background 0.2s ease;
}

.user-dropdown-link:hover {
    background: var(--theme-neutral-100);
}

.avatar-md img {
    width: 38px;
    height: 38px;
    object-fit: cover;
    border: 2px solid #fff;
    box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
}

/* Dropdown styling */
.dropdown-menu {
    border-radius: 12px;
    padding: 0.5rem;
    box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05) !important;
}

.dropdown-item {
    border-radius: 8px;
    padding: 0.6rem 1rem;
    font-weight: 500;
    color: var(--theme-neutral-600);
}

.dropdown-item:hover {
    background-color: var(--theme-neutral-100);
    color: var(--theme-success-500);
}

.dropdown-header {
    font-weight: 600;
    color: var(--theme-neutral-800);
    padding: 0.5rem 1rem;
}

/* Utility */
.font-bold {
    font-weight: 700;
}

.font-medium {
    font-weight: 500;
}

.text-gray-400 {
    color: var(--theme-neutral-400);
}

.text-gray-600 {
    color: var(--theme-neutral-600);
}

.text-gray-800 {
    color: var(--theme-neutral-800);
}

.text-xs {
    font-size: 0.75rem;
}

/* Responsive adjustments */
@media (max-width: 991px) {
    .navbar-collapse {
        background: var(--ui-surface);
        border-radius: 12px;
        box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
        padding: 1rem;
        margin-top: 1rem;
    }
}

/* Phones: one row that always fits, down to 320px.
   Kept visible: burger, module chip, notification bell, avatar. The module chip is the only
   flexible item - it takes whatever room is left and truncates its name with an ellipsis.
   Language, theme and website link leave the row (the last three move into the
   avatar menu), so nothing can overflow or wrap and no inner scrolling is needed. */
@media (max-width: 575.98px) {
    .figma-header .container-fluid {
        padding-left: 0.75rem !important;
        padding-right: 0.75rem !important;
        gap: 0.4rem;
    }

    .figma-header .container-fluid>.d-flex:first-child {
        flex-shrink: 0;
    }

    .figma-header .header-right {
        flex: 1 1 auto;
        min-width: 0;
        justify-content: flex-end;
        gap: 0.25rem !important;
    }

    .header-cache-btn {
        display: none !important;
    }

    .header-module {
        flex: 0 1 auto;
        min-width: 0;
        margin-right: 0 !important;
    }

    .module-selector {
        width: auto !important;
        min-width: 0 !important;
        padding-left: 8px !important;
        padding-right: 8px !important;
    }

    .module-selector>.d-flex {
        min-width: 0;
    }

    .module-selector .module-name {
        display: block;
        flex: 1 1 auto;
        min-width: 0;
        max-width: 96px;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
        font-size: 0.8rem !important;
    }

    /* Avatar chevron adds width for no benefit on phones. */
    .header-right .dropdown>a>.bi-chevron-down {
        display: none;
    }

    /* Notifications: a fixed 400px popover is wider than the phone and anchors off-screen.
       Anchor it to the header itself (full width, small gutter) so it always opens right under
       the header - whatever sits above it (announcement banner etc.) and wherever the bell is. */
    /* sticky (not relative): it still anchors the popover, and relative + the sticky "top" offset
       pushed the header down by the banner height and over the page content */
    .figma-header {
        position: sticky;
    }

    /* The bell's wrapper is .dropdown.header-notification (not .nav-item), so both are listed:
       without it the popup stayed anchored to the bell and ran off the right edge of the phone. */
    .header-right .nav-item.dropdown,
    .header-right .header-notification {
        position: static;
    }

    .header-right .notification-dropdown {
        position: absolute !important;
        top: 100% !important;
        left: 0.75rem !important;
        right: 0.75rem !important;
        width: auto !important;
        max-width: none !important;
        transform: none !important;
        margin-top: 0 !important;
    }

    .header-right .user-dropdown-menu {
        max-height: 70vh;
        overflow-y: auto;
    }
}


.text-wrap-custom {
    word-break: break-word !important;
    overflow-wrap: break-word !important;
    white-space: normal !important;
}

</style>

<style>
body.theme-dark .notification-dropdown,
body.theme-dark .dropdown-header {
    background-color: var(--theme-neutral-900) !important;
    border-color: var(--theme-neutral-800) !important;
}

/* Module Selector Styling */
.module-selector {
    background: var(--theme-neutral-100);
    border: 1px solid var(--ui-border);
    border-radius: 8px;
    height: 40px;
    min-width: 145px !important;
    transition: all 0.2s ease;
}
.module-selector:hover {
    background: var(--theme-neutral-200);
}
body.theme-dark .module-selector {
    background: var(--theme-neutral-800);
    border-color: var(--theme-neutral-700);
}
body.theme-dark .module-selector:hover {
    background: var(--theme-neutral-800);
}

/* Header dropdown rows (avatar menu + language menu): hover and active use the theme's primary
   colour instead of the template's green / Bootstrap blue. */
html body .header-right .user-dropdown-menu .dropdown-item:hover,
html body .header-right .user-dropdown-menu .dropdown-item:focus,
html body .header-right .user-dropdown-menu .dropdown-item.active,
html body .header-right .lang-dropdown-menu .dropdown-item:hover,
html body .header-right .lang-dropdown-menu .dropdown-item.active {
    background-color: var(--figma-primary-light, var(--theme-primary-50)) !important;
    color: var(--figma-primary, var(--theme-primary-500)) !important;
}

html body.theme-dark .header-right .user-dropdown-menu .dropdown-item:hover,
html body.theme-dark .header-right .user-dropdown-menu .dropdown-item:focus,
html body.theme-dark .header-right .user-dropdown-menu .dropdown-item.active,
html body.theme-dark .header-right .lang-dropdown-menu .dropdown-item:hover,
html body.theme-dark .header-right .lang-dropdown-menu .dropdown-item.active {
    background-color: color-mix(in srgb, var(--figma-primary, var(--theme-primary-500)) 18%, var(--theme-neutral-900)) !important;
    color: var(--figma-primary, var(--theme-primary-500)) !important;
}


/* ==========================================================================
   Notifications popup (ntf-*)
   ========================================================================== */
.notification-dropdown.ntf-popup {
    width: 380px;
    max-width: calc(100vw - 24px);
    padding: 0 !important;
    overflow: hidden;
    border: 1px solid var(--ui-border) !important;
    border-radius: 14px !important;
    background: var(--ui-surface) !important;
    box-shadow: var(--ui-shadow-lg) !important;
}

.ntf-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 14px 16px 12px;
    border-bottom: 1px solid var(--ui-border);
}

.ntf-head-title {
    font-size: 15px;
    font-weight: 700;
    color: var(--ui-text);
}

.ntf-new-pill {
    padding: 2px 8px;
    border-radius: 999px;
    background: var(--ui-primary-soft);
    color: var(--theme-primary-700);
    font-size: 11px;
    font-weight: 700;
    white-space: nowrap;
}

.ntf-read-all {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    padding: 4px 8px;
    border: 0;
    border-radius: 8px;
    background: transparent;
    color: var(--theme-primary-600);
    font-size: 12px;
    font-weight: 600;
    white-space: nowrap;
    cursor: pointer;
}

.ntf-read-all:hover {
    background: var(--ui-primary-soft);
}

.ntf-read-all i {
    font-size: 15px;
}

/* Phones: the title, the "N new" pill and "Read all notifications" no longer fit on one 280px row
   (the button ran past the popup edge and was cut). The head wraps so the button drops to its own
   line, right-aligned, and long text can shrink instead of overflowing. */
@media (max-width: 575.98px) {
    .ntf-popup .ntf-head {
        flex-wrap: wrap;
        row-gap: 6px;
        padding: 12px 12px 10px;
    }

    .ntf-popup .ntf-head > div {
        min-width: 0;
    }

    .ntf-popup .ntf-read-all {
        margin-inline-start: auto;
        max-width: 100%;
    }

    .ntf-popup .ntf-list {
        overflow-x: hidden;
        padding: 6px;
    }

    .ntf-popup .ntf-item {
        padding-inline-end: 22px;
        gap: 10px;
    }

    .ntf-popup .ntf-content {
        min-width: 0;
    }

    .ntf-popup .ntf-title,
    .ntf-popup .ntf-body {
        overflow-wrap: anywhere;
    }
}

/* notification rows are buttons (keyboard): reset the button look, keep the .ntf-item look below */
:where(button).ntf-item {
    width: 100%;
    border: 0;
    background: transparent;
    color: inherit;
    font: inherit;
    text-align: start;
}
button.ntf-item:focus-visible {
    outline: 2px solid var(--theme-primary-500);
    outline-offset: -2px;
}
.ntf-list > li + li {
    margin-top: 2px;
}
button.module-selector {
    font: inherit;
    text-align: start;
}

/* Delivery boy: account status row in the avatar menu (icon, label + state, switch at the end) */
.user-dropdown-menu .account-row {
    display: flex;
    align-items: center;
    width: 100%;
}
.account-row__text {
    display: flex;
    flex: 1;
    flex-direction: column;
    align-items: flex-start;
    line-height: 1.25;
    margin-inline-end: 16px;
}
.account-row .account-row__state {
    font-size: 11px;
    color: var(--ui-text-muted) !important;
}
.account-row.is-on .account-row__state {
    color: var(--theme-success-600) !important;
}
.account-row__track {
    position: relative;
    flex: none;
    width: 34px;
    height: 20px;
    border-radius: 999px;
    border: 1px solid var(--ui-border-strong);
    background: var(--ui-surface-muted);
}
.account-row__knob {
    position: absolute;
    top: 2px;
    inset-inline-start: 2px;
    width: 14px;
    height: 14px;
    border-radius: 50%;
    background: var(--ui-text-muted);
    transition: inset-inline-start .15s ease;
}
.account-row.is-on .account-row__track {
    border-color: var(--theme-success-500);
    background: var(--theme-success-500);
}
.account-row.is-on .account-row__knob {
    inset-inline-start: 16px;
    background: #fff; /* white knob on the solid green track */
}

/* Avatar menu in dark: the theme surface (not the template's navy), greeting on the same background */
body.theme-dark .header-right .user-dropdown-menu {
    background-color: var(--ui-surface) !important;
    border: 1px solid var(--ui-border) !important;
}
body.theme-dark .header-right .user-dropdown-menu .dropdown-header {
    background-color: transparent !important;
}

/* Delivery boy: On duty / Off duty switch in the top bar */
.duty-switch {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    height: 44px;
    padding: 0 12px;
    border: 1px solid var(--ui-border);
    border-radius: 12px;
    background: var(--ui-surface-muted);
    color: var(--ui-text-muted);
    font-size: 13px;
    font-weight: 600;
    white-space: nowrap;
    cursor: pointer;
}
.duty-switch:hover:not(:disabled) {
    border-color: var(--theme-primary-300);
}
.duty-switch:focus-visible {
    outline: 2px solid var(--theme-primary-500);
    outline-offset: 2px;
}
.duty-switch:disabled {
    opacity: .7;
    cursor: wait;
}
.duty-switch.is-on {
    border-color: color-mix(in srgb, var(--theme-success-500) 45%, transparent);
    background: color-mix(in srgb, var(--theme-success-500) 12%, transparent);
    color: var(--theme-success-700);
}
.duty-switch__track {
    position: relative;
    flex: none;
    width: 30px;
    height: 18px;
    border-radius: 999px;
    border: 1px solid var(--ui-border-strong);
    background: var(--ui-surface);
    transition: background-color .15s ease;
}
.duty-switch__knob {
    position: absolute;
    top: 2px;
    inset-inline-start: 2px;
    width: 12px;
    height: 12px;
    border-radius: 50%;
    background: var(--ui-text-muted);
    transition: inset-inline-start .15s ease, background-color .15s ease;
}
.duty-switch.is-on .duty-switch__track {
    border-color: var(--theme-success-500);
    background: var(--theme-success-500);
}
.duty-switch.is-on .duty-switch__knob {
    inset-inline-start: 14px;
    background: #fff; /* white knob on the solid green track */
}
/* the global dark reset makes span text light: keep each state's own colour */
body.theme-dark .duty-switch .duty-switch__text {
    color: var(--ui-text-muted) !important;
}
body.theme-dark .duty-switch.is-on .duty-switch__text {
    color: var(--theme-success-700) !important;
}
/* Phones: the switch is as tall as the icon buttons beside it, and never squeezes them */
@media (max-width: 575.98px) {
    .duty-switch {
        flex: none;
        height: 38px;
        padding: 0 8px;
        gap: 6px;
        border-radius: 10px;
        font-size: 12px;
    }
}
/* Narrow phones: no room for the words, so only the switch shows (the button keeps its label for screen readers) */
@media (max-width: 399.98px) {
    .duty-switch {
        width: 44px;
        height: 34px;
        padding: 0;
        justify-content: center;
    }
    .duty-switch .duty-switch__text {
        display: none;
    }
}

/* Offer popup: inline "Reject this order offer?" step */
.offer-reject-confirm {
    display: flex;
    flex-direction: column;
    gap: 8px;
    padding: 10px;
    border: 1px solid color-mix(in srgb, var(--theme-error-500) 35%, transparent);
    border-radius: var(--ui-radius);
    background: color-mix(in srgb, var(--theme-error-500) 8%, transparent);
}
.offer-reject-confirm__text {
    font-size: 13px;
    font-weight: 600;
    color: var(--ui-heading);
}
body.theme-dark .offer-reject-confirm__text {
    color: var(--ui-heading) !important;
}

.ntf-list {
    max-height: min(420px, calc(100vh - 220px));
    overflow-y: auto;
    padding: 6px;
}

.ntf-item {
    position: relative;
    display: flex;
    align-items: flex-start;
    gap: 12px;
    padding: 10px;
    padding-inline-end: 24px;
    border-radius: 10px;
    list-style: none;
    cursor: pointer;
    transition: background-color 0.15s ease;
}

.ntf-item + .ntf-item {
    margin-top: 2px;
}

.ntf-item:hover {
    background: var(--ui-surface-muted);
}

.ntf-item.is-unread {
    background: color-mix(in srgb, var(--theme-primary-500) 6%, transparent);
}

.ntf-item.is-unread:hover {
    background: color-mix(in srgb, var(--theme-primary-500) 11%, transparent);
}

/* icon tile: tinted from its tone colour, so it follows the theme in light and dark mode */
.ntf-icon {
    flex: none;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 36px;
    height: 36px;
    border-radius: 10px;
    font-size: 17px;
    background: color-mix(in srgb, currentColor 14%, transparent);
}

.ntf-tone-primary { color: var(--theme-primary-600); }
.ntf-tone-info { color: var(--theme-info-600); }
.ntf-tone-success { color: var(--theme-success-600); }
.ntf-tone-warn { color: var(--theme-warn-600); }
.ntf-tone-error { color: var(--theme-error-600); }

.ntf-content {
    flex: 1;
    min-width: 0;
}

.ntf-title {
    font-size: 13.5px;
    font-weight: 700;
    line-height: 1.3;
    color: var(--ui-text);
}

.ntf-body {
    margin: 2px 0 4px;
    font-size: 12.5px;
    line-height: 1.4;
    color: var(--ui-text-muted);
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
    overflow-wrap: anywhere;
}

.ntf-time {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    font-size: 11.5px;
    color: var(--ui-text-muted);
}

.ntf-time i {
    font-size: 11px;
    line-height: 1;
}

/* Bootstrap icons sit below the baseline by default, which pushes the clock off the text's centre */
.ntf-time i::before {
    display: block;
    vertical-align: 0;
}

.ntf-dot {
    position: absolute;
    top: 16px;
    inset-inline-end: 10px;
    width: 8px;
    height: 8px;
    border-radius: 50%;
    background: var(--theme-primary-500);
}

.ntf-empty {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 8px;
    padding: 28px 16px;
    list-style: none;
    font-size: 13px;
    color: var(--ui-text-muted);
}

.ntf-empty-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 44px;
    height: 44px;
    border-radius: 12px;
    background: var(--ui-surface-muted);
    font-size: 20px;
}

.ntf-foot {
    border-top: 1px solid var(--ui-border);
}

.ntf-see-all {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    height: 44px;
    color: var(--theme-primary-600) !important;
    font-size: 13px;
    font-weight: 600;
    text-decoration: none;
    transition: background-color 0.15s ease;
}

.ntf-see-all:hover {
    background: var(--ui-primary-soft);
}

.ntf-see-all .ntf-arrow {
    transition: transform 0.15s ease;
}

.ntf-see-all:hover .ntf-arrow {
    transform: translateX(3px);
}

.rtl .ntf-see-all .ntf-arrow {
    transform: scaleX(-1);
}

.rtl .ntf-see-all:hover .ntf-arrow {
    transform: scaleX(-1) translateX(3px);
}

/* dark mode: brighter tone shades, and keep the popup on the theme surface */
body.theme-dark .notification-dropdown.ntf-popup {
    background: var(--ui-surface) !important;
    border-color: var(--ui-border-strong) !important;
}

/* the global dark-mode text reset forces span/i colours with !important, so the tone colours must too */
body.theme-dark .ntf-popup .ntf-tone-primary,
body.theme-dark .ntf-popup .ntf-tone-primary i { color: var(--theme-primary-400) !important; }
body.theme-dark .ntf-popup .ntf-tone-info,
body.theme-dark .ntf-popup .ntf-tone-info i { color: var(--theme-info-400) !important; }
body.theme-dark .ntf-popup .ntf-tone-success,
body.theme-dark .ntf-popup .ntf-tone-success i { color: var(--theme-success-400) !important; }
body.theme-dark .ntf-popup .ntf-tone-warn,
body.theme-dark .ntf-popup .ntf-tone-warn i { color: var(--theme-warn-400) !important; }
body.theme-dark .ntf-popup .ntf-tone-error,
body.theme-dark .ntf-popup .ntf-tone-error i { color: var(--theme-error-400) !important; }

/* same size and spacing as light mode (dark mode resets button font size and paragraph margins elsewhere) */
body .ntf-popup .ntf-read-all,
body .ntf-popup .ntf-read-all span {
    font-size: 12px !important;
    font-weight: 600 !important;
}

body .ntf-popup .ntf-body {
    margin: 2px 0 4px !important;
}

body .ntf-popup .ntf-time,
body .ntf-popup .ntf-time i {
    font-size: 11.5px !important;
}

body.theme-dark :is(.ntf-title, .ntf-head-title) {
    color: var(--ui-text) !important;
}

body.theme-dark :is(.ntf-body, .ntf-time) {
    color: var(--ui-text-muted) !important;
}

body.theme-dark .ntf-new-pill {
    color: var(--theme-primary-300) !important;
}

body.theme-dark :is(.ntf-read-all, .ntf-read-all span, .ntf-see-all, .ntf-see-all span) {
    color: var(--theme-primary-400) !important;
}
</style>
