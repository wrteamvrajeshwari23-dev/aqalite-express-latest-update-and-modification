<template>
    <!-- Switch between the admin, seller and delivery boy login pages (each tab is its own page). -->
    <nav v-if="tabs.length > 1" class="auth-panel-tabs" :aria-label="__('login', 'Login')">
        <router-link v-for="tab in tabs" :key="tab.to" :to="tab.to" class="auth-panel-tab"
            :class="{ active: isActive(tab) }" :title="tab.title || tab.label" :aria-current="isActive(tab) ? 'page' : null">
            <i :class="'bi ' + tab.icon" aria-hidden="true"></i>
            <span>{{ tab.label }}</span>
        </router-link>
    </nav>
</template>

<script>
export default {
    name: 'LoginPanelTabs',
    computed: {
        // Admin is always there; Seller / Delivery follow Store Settings > Login (window.loginPanelTabs, set in
        // welcome.blade.php). With only Admin left the whole bar is hidden.
        tabs() {
            const on = window.loginPanelTabs || { seller: 1, delivery_boy: 1 };
            return [
                { to: '/login', icon: 'bi-person-badge', label: __('admin', 'Admin') },
                Number(on.seller) === 1 && { to: '/seller/login', icon: 'bi-shop', label: __('seller', 'Seller') },
                Number(on.delivery_boy) === 1 && { to: '/delivery_boy/login', icon: 'bi-truck', label: __('delivery', 'Delivery'), title: __('delivery_boy', 'Delivery Boy') },
            ].filter(Boolean);
        },
    },
    methods: {
        isActive(tab) {
            return this.$route.path.replace(/\/+$/, '') === tab.to;
        },
    },
};
</script>
