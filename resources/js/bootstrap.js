import _ from 'lodash';

window._ = _;

/**
 * We'll load the axios HTTP library which allows us to easily issue requests
 * to our Laravel back-end. This library automatically handles sending the
 * CSRF token as a header based on the value of the "XSRF" token cookie.
 */

import axios from 'axios';

window.axios = axios;

window.axios.defaults.headers.common['X-Requested-With'] = 'XMLHttpRequest';
// Which panel sends the request (admin / seller / delivery_boy): the server picks that panel's sign-in cookie.
import { currentPanel } from './PanelStorage';
window.axios.interceptors.request.use((config) => {
    config.headers = config.headers || {};
    config.headers['X-Panel'] = currentPanel();
    return config;
});
window.axios.defaults.headers.common['X-Module-Id'] = localStorage.getItem('active_module_id') || 1;

/**
 * Echo exposes an expressive API for subscribing to channels and listening
 * for events that are broadcast by Laravel. Echo and event broadcasting
 * allows your team to easily build robust real-time web applications.
 */


