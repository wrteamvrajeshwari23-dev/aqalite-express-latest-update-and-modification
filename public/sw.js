// Minimal service worker: makes the app installable (PWA). Network-first, no offline caching.
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (e) => e.waitUntil(self.clients.claim()));
self.addEventListener('fetch', (e) => {
    if (e.request.method !== 'GET' || e.request.mode !== 'navigate') return;
    e.respondWith(fetch(e.request).catch(() => new Response('Offline', { status: 503, statusText: 'Offline' })));
});

// Chat notifications the panel shows through this worker (where new Notification() is not allowed): a tap focuses an
// open panel tab on the conversation, or opens one.
self.addEventListener('notificationclick', (event) => {
    const url = event.notification.data && event.notification.data.url;
    if (!url) return;
    event.notification.close();
    event.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((list) => {
        for (const c of list) {
            if (new URL(c.url).origin === self.location.origin && 'focus' in c) {
                return c.navigate(url).then((w) => (w || c).focus());
            }
        }
        return self.clients.openWindow(url);
    }));
});
