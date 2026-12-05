// Service worker : affiche les notifications push, même application fermée.
self.addEventListener('install', function () { self.skipWaiting(); });
self.addEventListener('activate', function (event) { event.waitUntil(self.clients.claim()); });

self.addEventListener('push', function (event) {
    var data = {};
    try { data = event.data.json(); } catch (e) {}
    event.waitUntil(self.registration.showNotification(data.title || 'InterTrack', {
        body: data.body || '',
        icon: data.icon || '/favicon-192.png',
        badge: data.badge,
        lang: 'fr',
        data: data.data || {}
    }));
});

self.addEventListener('notificationclick', function (event) {
    event.notification.close();
    var url = new URL((event.notification.data && event.notification.data.url) || '/notifications', self.location.origin).href;
    event.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then(function (windows) {
        if (windows.length) return windows[0].focus().then(function (w) { return w.navigate(url); }).catch(function () { return self.clients.openWindow(url); });
        return self.clients.openWindow(url);
    }));
});
