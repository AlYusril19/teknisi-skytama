/* Service worker notifikasi push absensi (tahap A4). Tidak menyimpan cache halaman. */
self.addEventListener('install', function () { self.skipWaiting(); });
self.addEventListener('activate', function (e) { e.waitUntil(self.clients.claim()); });

self.addEventListener('push', function (e) {
    var d = {};
    try { d = e.data ? e.data.json() : {}; } catch (x) { d = { judul: e.data ? e.data.text() : '' }; }
    var ikon = new URL('img/pwa-192.png', self.registration.scope).href;
    e.waitUntil(self.registration.showNotification(d.judul || 'Pemberitahuan absensi', {
        body: d.isi || '',
        tag: d.tag || undefined,
        renotify: !!d.tag,
        icon: ikon,
        badge: ikon,
        data: { url: d.url || self.registration.scope }
    }));
});

self.addEventListener('notificationclick', function (e) {
    e.notification.close();
    var url = (e.notification.data && e.notification.data.url) || self.registration.scope;
    e.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then(function (jendela) {
        for (var i = 0; i < jendela.length; i++) {
            if (jendela[i].url === url && 'focus' in jendela[i]) { return jendela[i].focus(); }
        }
        return self.clients.openWindow(url);
    }));
});
