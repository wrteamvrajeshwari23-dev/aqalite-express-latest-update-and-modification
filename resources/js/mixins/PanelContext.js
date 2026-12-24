/**
 * One component per feature for the admin, seller and delivery boy panels (CLAUDE.md "One shared component per feature").
 * A shared page mixes this in and decides by panel and permission instead of being copied per panel.
 *
 *   isAdminPanel / isSellerPanel / isDeliveryBoyPanel   from the URL (/seller/..., /delivery_boy/..., else admin); not from
 *                                                       the role name (seller staff have their own role names)
 *   panel                                               'admin' | 'seller' | 'delivery_boy'
 *   panelApi                                            $apiUrl | $sellerApiUrl | $deliveryBoyApiUrl (the seller and
 *                                                       delivery boy APIs are the apps' and stay unchanged)
 *   panelPath('/orders')                                '/orders' | '/seller/orders' | '/delivery_boy/orders'
 *   panelCan(adminPerm, sellerPerm)                     admin: $can(adminPerm); seller: $sellerCan(sellerPerm || adminPerm)
 *                                                       (owner always true); delivery boy: true. Pass null to deny a panel.
 *   pick({ admin, seller, delivery_boy })               the value for the current panel (falls back to admin)
 */
export default {
    computed: {
        panel() {
            const path = (this.$route && this.$route.path) || '';
            if (path.startsWith('/seller/') || path === '/seller') return 'seller';
            if (path.startsWith('/delivery_boy/') || path === '/delivery_boy') return 'delivery_boy';
            return 'admin';
        },
        isAdminPanel() { return this.panel === 'admin'; },
        isSellerPanel() { return this.panel === 'seller'; },
        isDeliveryBoyPanel() { return this.panel === 'delivery_boy'; },
        panelApi() {
            return this.pick({ admin: this.$apiUrl, seller: this.$sellerApiUrl, delivery_boy: this.$deliveryBoyApiUrl });
        },
    },
    methods: {
        pick(values) {
            return Object.prototype.hasOwnProperty.call(values, this.panel) ? values[this.panel] : values.admin;
        },
        panelPath(path) {
            const p = path.startsWith('/') ? path : '/' + path;
            return this.pick({ admin: p, seller: '/seller' + p, delivery_boy: '/delivery_boy' + p });
        },
        panelCan(adminPermission, sellerPermission) {
            if (this.isDeliveryBoyPanel) return true;
            if (this.isSellerPanel) {
                const perm = sellerPermission === undefined ? adminPermission : sellerPermission;
                return perm === null ? false : (typeof this.$sellerCan !== 'function' || this.$sellerCan(perm));
            }
            return adminPermission === null ? false : this.$can(adminPermission);
        },
    },
};
