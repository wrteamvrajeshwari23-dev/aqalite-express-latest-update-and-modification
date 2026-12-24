import axios from 'axios';
import { clearIntended } from './IntendedUrl.js';
import { currentPanel, removeLegacySignIn } from './PanelStorage';
import { loadTheme } from './ThemePalette';
import { broadcast } from './utils/tabSync';
import { clearOrderFilters } from './mixins/OrderFilterStorage';

class Auth {
    constructor () {
        // The token now lives in an httpOnly cookie set by the server (JavaScript cannot read it, so a script injected
        // into the page cannot steal it). A token left in localStorage by an older version still works until the next
        // sign-in or sign-out, which removes it.
        this.token = window.localStorage.getItem('token');
        let userData = window.localStorage.getItem('user');
        this.user = userData ? JSON.parse(userData) : null;

        if (this.token) {
            axios.defaults.headers.common['Authorization'] = 'Bearer ' + this.token;
        }
    }

    login (token, user) {
        // `token` is only sent by servers that still return it in the body; the cookie does the work otherwise.
        window.localStorage.removeItem('token');
        delete axios.defaults.headers.common['Authorization'];
        window.localStorage.setItem('user', JSON.stringify(user));

        this.token = null;
        if (token) {
            // Fallback for a server that still returns the token in the body (no cookie was set): keep working.
            window.localStorage.setItem('token', token);
            axios.defaults.headers.common['Authorization'] = 'Bearer ' + token;
            this.token = token;
        }
        this.user = user;

        if (user.seller && user.seller.module_id) {
            window.localStorage.setItem('active_module_id', user.seller.module_id);
            axios.defaults.headers.common['X-Module-Id'] = user.seller.module_id;
        }

        // Always an array of names (as welcome.blade.php sets it), so $can matches whole names only.
        window.UserPermissions = Array.isArray(user.allPermissions) ? user.allPermissions : [];
        window.Role = user.role.name; //Fix Login Issue for Permission
        // Zone Super Admin: a Super Admin limited to some zones (admins.zone_ids).
        window.ZoneAdmin = user.role.name === 'Super Admin' && Array.isArray(user.zone_ids) && user.zone_ids.length > 0;
        // Seller user (a login a seller made for its people): exact permission list of its Seller role.
        window.IsSellerUser = user.is_seller_user === true;
        if (window.IsSellerUser && Array.isArray(user.permissions)) {
            window.UserPermissions = user.permissions;
        }

        // The theme was painted on the login page, before the user's module was known (a seller's
        // module is seeded just above). Repaint with the right palette now, not only after a refresh.
        loadTheme(window.baseUrl);
        this.validate();
    }

    check () {
        return !! this.user;
    }

    logout () {
        let role_id = this.user.role_id;
        // Revoke the token and clear the httpOnly cookie. keepalive lets the request finish while the page navigates.
        try {
            fetch((window.baseUrl || '') + '/api/logout', {
                method: 'POST',
                credentials: 'same-origin',
                keepalive: true,
                headers: Object.assign({ 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json', 'X-Panel': currentPanel() },
                    this.token ? { 'Authorization': 'Bearer ' + this.token } : {}),
            }).catch(() => {});
        } catch (e) { /* signing out locally still works */ }
        window.localStorage.removeItem('token');
        window.localStorage.removeItem('user');
        window.localStorage.removeItem('loginCheck');
        window.localStorage.removeItem('active_module_id');
        clearOrderFilters();
        // A sign-in saved before panels had their own keys must not come back on the next page load.
        removeLegacySignIn();
        clearIntended(); // a deliberate logout should not bounce back to the last page
        broadcast('logout'); // other open tabs of this panel sign out too

        if (role_id === 3) {
            window.location.replace('/seller/login');
        } else if (role_id === 4) {
            window.location.replace('/delivery_boy/login');
        } else {
            window.location.replace('login');
        }
        this.user = null;
    }

    validate(currentRoute=null){
        var currentPathName = window.location.pathname;
        if(currentRoute) {
            currentPathName = currentRoute;
        }
        var ignoreRoutes = ["/purchase_code","/login","/seller/login","/delivery_boy/login","/seller/register","/delivery_boy/register","/forgot-password"];
        
        if(!purchase_code && !ignoreRoutes.includes(currentPathName)){
            window.location.href = '/purchase_code';
            /*axios.get('api/validate').then((res) => {
                console.log("validate res : ",res);
                if(res.data && res.data.status===1){
                    window.location.href = '/purchase_code';
                    console.log("Redirect --> purchase_code");
                }
            });*/
        }
        
        
    }
}
export default new Auth();
