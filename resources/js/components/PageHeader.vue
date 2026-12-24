<template>
    <div class="page-heading d-flex flex-wrap justify-content-between align-items-center gap-2" :class="spacing">
        <div class="min-w-0">
            <!-- Settings pages: back to the Settings page, never to the dashboard -->
            <router-link v-if="inSettings" to="/system_settings" class="settings-back-link" @click="backToSettings">
                <i class="fas fa-arrow-left settings-back-link__icon" aria-hidden="true"></i>
                <span>{{ __('settings') }}</span>
            </router-link>
            <h3 class="modern-page-title mb-0">{{ title }}</h3>
            <slot name="subtitle"></slot>
        </div>
        <div class="d-flex align-items-center flex-wrap gap-2">
            <slot name="actions"></slot>
            <nav v-if="!hideBreadcrumb" :aria-label="__('breadcrumb', 'Breadcrumb')">
                <ol class="breadcrumb mb-0">
                    <li class="breadcrumb-item">
                        <router-link :to="homeTo" class="text-muted">{{ __('dashboard') }}</router-link>
                    </li>
                    <li v-for="(c, i) in trail" :key="i" class="breadcrumb-item">
                        <router-link v-if="c.to" :to="c.to" class="text-muted" @click="inSettings && backToSettings($event)">{{ c.label }}</router-link>
                        <template v-else>{{ c.label }}</template>
                    </li>
                    <li class="breadcrumb-item active text-primary" aria-current="page">{{ current || title }}</li>
                </ol>
            </nav>
        </div>
    </div>
</template>

<script>
import { isSettingsPage } from '../utils/settingsCatalog';

/**
 * Page title + breadcrumb used at the top of every panel page.
 *
 *   <page-header :title="__('brands')" />                                   Dashboard / Brands
 *   <page-header :title="__('edit_brand')" :crumbs="[{ label: __('brands'), to: '/brands' }]" />
 *   <page-header :title="__('orders')" :current="__('order_list')">
 *       <template #actions><button …>Add</button></template>
 *   </page-header>
 *
 * homeTo: where "Dashboard" links (seller / delivery boy panels pass their own dashboard).
 * Pages opened from a Settings card (settingsCatalog) always read Dashboard > Settings > page, with a "← Settings"
 * link above the title; their own crumbs are replaced so every settings page leads back to Settings.
 */
export default {
    name: 'PageHeader',
    props: {
        title: { type: String, required: true },
        current: { type: String, default: '' },
        crumbs: { type: Array, default: () => [] },
        homeTo: { type: [String, Object], default: '/dashboard' },
        hideBreadcrumb: { type: Boolean, default: false },
        spacing: { type: String, default: 'mb-3' },
    },
    methods: {
        // Opened from a Settings card: going back is a real "back", so the Settings page returns to where it was
        // (the card you opened) instead of starting at the top.
        backToSettings(event) {
            const back = window.history.state && window.history.state.back;
            if (back && String(back).split('?')[0].replace(/\/$/, '') === '/system_settings' && !event.ctrlKey && !event.metaKey && !event.shiftKey) {
                event.preventDefault();
                this.$router.back();
            }
        },
    },
    computed: {
        inSettings() {
            return !!this.$route && isSettingsPage(this.$route.path);
        },
        trail() {
            return this.inSettings ? [{ label: this.__('settings'), to: '/system_settings' }] : this.crumbs;
        },
    },
};
</script>
