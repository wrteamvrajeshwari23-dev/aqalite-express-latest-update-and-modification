import axios from 'axios';

/**
 * Delivery boy GET /dashboard, shared by the side menu (badge poll every 30 s) and the Dashboard page: a request in
 * flight, or one answered in the last few seconds, is reused, so opening the dashboard sends one request, not two.
 * Resolves to the axios response (callers read response.data as before).
 */
const FRESH_MS = 5000;
let pending = null;
let last = null; // { at, response }

export function fetchDeliveryDashboard(apiUrl) {
    if (last && Date.now() - last.at < FRESH_MS) return Promise.resolve(last.response);
    if (pending) return pending;
    pending = axios.get(apiUrl + '/dashboard')
        .then((response) => { last = { at: Date.now(), response }; return response; })
        .finally(() => { pending = null; });
    return pending;
}
