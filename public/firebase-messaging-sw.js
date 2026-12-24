importScripts('https://www.gstatic.com/firebasejs/13.1.0/firebase-app-compat.js');
importScripts('https://www.gstatic.com/firebasejs/13.1.0/firebase-messaging-compat.js');

firebase.initializeApp({
    apiKey: "AIzaSyBdDqLlXGn2RXOgnfPJ8ZMjkQ1DWUD7SMM",
    projectId: "egrocer-457a9",
    messagingSenderId: "755773183987",
    appId: "1:755773183987:web:b21f893398fac9c493e486",
});

const messaging = firebase.messaging();
// Pushes with a "notification" block (web tokens always get one) are shown by Firebase itself, with the tag and the
// tap link the server set (chat: opens the conversation). Only data-only pushes are shown here.
messaging.onBackgroundMessage(function (payload) {
    if (payload.notification) {
        return;
    }
    let d = payload.data || {};
    if (typeof d.data === 'string') {
        try { d = JSON.parse(d.data); } catch (e) { /* flat data */ }
    }
    if (!d.title) {
        return;
    }
    return self.registration.showNotification(d.title, {
        body: d.body || d.message || '',
        icon: d.icon || undefined,
        tag: d.type === 'chat' && d.id ? 'chat-' + d.id : undefined,
        data: { url: d.type === 'chat' && d.id ? '/chat?c=' + encodeURIComponent(d.id) : '/' },
    });
});

// Tap on a notification shown above: focus an open panel tab (or open one) on the target page.
self.addEventListener('notificationclick', function (event) {
    const url = event.notification.data && event.notification.data.url;
    if (!url) {
        return;
    }
    event.notification.close();
    event.waitUntil(clients.matchAll({ type: 'window', includeUncontrolled: true }).then(function (list) {
        for (const c of list) {
            if (new URL(c.url).origin === self.location.origin && 'focus' in c) {
                return c.navigate(url).then(function (w) { return (w || c).focus(); });
            }
        }
        return clients.openWindow(url);
    }));
});
