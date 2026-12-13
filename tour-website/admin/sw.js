/*
 * Sunline Panel — bildirim çalışanı (service worker).
 * Yalnız gelen bildirimi gösterir ve dokununca paneli açar. Sayfa / istek önbelleğe ALMAZ (fetch dinleyicisi yok),
 * yani panelin çalışmasına karışmaz. Gönderen taraf: admin/includes/bildirim.php
 */
'use strict';

self.addEventListener('install', function () { self.skipWaiting(); });
self.addEventListener('activate', function (e) { e.waitUntil(self.clients.claim()); });

self.addEventListener('push', function (e) {
    var v = {};
    try { v = e.data ? e.data.json() : {}; } catch (x) { v = { body: e.data ? e.data.text() : '' }; }
    var kapsam = self.registration.scope;
    var secenek = {
        body: v.body || 'Panelde yeni bir gelişme var.',
        icon: v.icon || new URL('../android-chrome-192x192.png', kapsam).href,
        badge: v.badge || new URL('assets/img/bildirim-rozet.png', kapsam).href,
        tag: v.tag || 'sunline-panel',
        renotify: true,
        vibrate: [200, 100, 200],
        timestamp: Date.now(),
        data: { url: v.url || kapsam }
    };
    var isler = [self.registration.showNotification(v.title || 'Sunline Panel', secenek)];
    // Uygulama simgesindeki sayı (iPhone, bilgisayar). Android'de simgedeki noktayı telefon kendisi koyar.
    var nav = self.navigator;
    if (typeof v.sayi === 'number' && nav && 'setAppBadge' in nav) {
        isler.push((v.sayi > 0 ? nav.setAppBadge(v.sayi) : nav.clearAppBadge()).catch(function () {}));
    }
    e.waitUntil(Promise.all(isler));
});

self.addEventListener('notificationclick', function (e) {
    e.notification.close();
    var hedef = (e.notification.data && e.notification.data.url) || self.registration.scope;
    e.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then(function (pencereler) {
        for (var i = 0; i < pencereler.length; i++) {
            var p = pencereler[i];
            if (p.url.indexOf(self.registration.scope) === 0 && 'focus' in p) {
                return p.focus().then(function (odak) {
                    var w = odak || p;
                    return w.navigate ? w.navigate(hedef) : null;
                }).catch(function () { return self.clients.openWindow(hedef); });
            }
        }
        return self.clients.openWindow(hedef);
    }));
});
