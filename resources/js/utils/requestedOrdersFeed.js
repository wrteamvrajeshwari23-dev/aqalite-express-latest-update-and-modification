/**
 * One shared poll of GET /api/delivery_boy/requested_orders (timed order offers) for the delivery boy panel.
 * The header (offer popup) and the Requested orders page used to poll the same endpoint every 6 s each; now one
 * request every 6 s feeds both, and nothing is sent while the tab is hidden (see visiblePoller.js).
 *
 *   const off = subscribeRequestedOrders((queue, error) => { ... });   // starts the poll for the first subscriber
 *   off();                                                              // stops it after the last one leaves
 *   refreshRequestedOrders();                                           // load now (after accept / reject, Refresh button)
 *
 * `queue` is the API's `data` array (each offer has attempt_id, order_id, expires_at, seconds_left, ...); on a failed
 * request the callback gets the last queue and the axios error.
 * Each offer also gets `deadline_ms`: when it runs out on THIS device's clock (arrival time + seconds_left), so a
 * phone whose clock is off still counts down right. Read the countdown with offerSecondsLeft(offer).
 */
import axios from 'axios';
import { createVisiblePoller } from './visiblePoller';

const POLL_MS = 6000;
const subscribers = new Set();
let queue = [];
let inflight = null;

function url() {
    return (window.baseUrl || '') + '/api/delivery_boy/requested_orders';
}

function publish(error) {
    subscribers.forEach((fn) => {
        try { fn(queue, error || null); } catch (e) { /* one subscriber must not break the others */ }
    });
}

export function refreshRequestedOrders() {
    if (inflight) return inflight; // a load is already on its way: share it
    inflight = axios.get(url())
        .then((response) => {
            const arrivedAt = Date.now();
            queue = (response.data && Array.isArray(response.data.data) ? response.data.data : []).map((o) => {
                let left = Number(o.seconds_left);
                if (o.seconds_left === null || o.seconds_left === undefined || isNaN(left)) {
                    // No seconds_left: expires_at against the server's own clock (Date header) when present
                    const exp = o.expires_at ? new Date(o.expires_at).getTime() : NaN;
                    const serverNow = new Date((response.headers && response.headers.date) || arrivedAt).getTime();
                    left = isNaN(exp) ? 0 : (exp - (isNaN(serverNow) ? arrivedAt : serverNow)) / 1000;
                }
                return Object.assign({}, o, { deadline_ms: arrivedAt + Math.max(0, left) * 1000 });
            });
            publish(null);
            return queue;
        })
        .catch((error) => {
            publish(error);
            return queue;
        })
        .finally(() => { inflight = null; });
    return inflight;
}

/** Whole seconds left on an offer (0 when run out), from deadline_ms; `now` = Date.now() of the caller's ticker. */
export function offerSecondsLeft(offer, now = Date.now()) {
    if (!offer || !offer.deadline_ms) return 0;
    return Math.max(0, Math.round((offer.deadline_ms - now) / 1000));
}

const poller = createVisiblePoller(refreshRequestedOrders, POLL_MS);

export function subscribeRequestedOrders(fn) {
    subscribers.add(fn);
    if (subscribers.size === 1) {
        poller.start(); // loads at once
    } else {
        refreshRequestedOrders(); // late subscriber (e.g. the page opened while the header polls): fresh list now
    }
    return () => {
        subscribers.delete(fn);
        if (!subscribers.size) poller.stop();
    };
}
