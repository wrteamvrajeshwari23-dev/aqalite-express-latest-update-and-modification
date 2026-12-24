<script>
import Auth from '../Auth.js';
import { sellerUserCan, userPermissions } from '../SellerUser.js';

export default {
    methods: {
        // Seller panel actions: true for the seller (owner) and admins; a seller user needs the permission (a name or a
        // list, any one) in its Seller role. Use for the seller panel's View / Add / Edit / Delete operations.
        $sellerCan(permission) {
            return sellerUserCan(permission, Auth.user);
        },
        // Exact name match (the list is always read as an array, never searched as a string).
        $can(permissionName) {
            return userPermissions().indexOf(permissionName) !== -1;
        },
        $role(roleName) {
            return Role === roleName;
        },
        // The main Super Admin (not limited to zones): store-wide pages such as staff, roles, logs and credentials.
        $mainSuperAdmin() {
            return Role === 'Super Admin' && !window.ZoneAdmin;
        },
        // A Super Admin limited to some zones (admins.zone_ids).
        $zoneAdmin() {
            return Role === 'Super Admin' && !!window.ZoneAdmin;
        },
    },
};
</script>
