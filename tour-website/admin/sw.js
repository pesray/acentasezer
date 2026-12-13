/*
 * Sunline Panel — bildirim çalışanı (service worker).
 * Yalnız gelen bildirimi gösterir ve dokununca paneli açar. Sayfa / istek önbelleğe ALMAZ (fetch dinleyicisi yok),
 * yani panelin çalışmasına karışmaz. Gönderen taraf: admin/includes/bildirim.php
 *
 * Uygulama simgesindeki sayı (iPhone, bilgisayar) WhatsApp gibi: görülmemiş bildirim sayısı.
 * Her bildirimde 1 artar; bildirime dokununca ya da panel açılınca sıfırlanır (admin/assets/js/bildirim.js).
 * Android'de simgedeki noktayı telefon kendisi koyar; bildirim kapanınca kalkar.
 */
'use strict';

var SAYAC_DEPO = 'sunline-bildirim-sayac';

function sayacAdresi() { return self.registration.scope + 'bildirim-sayac'; }
function sayacOku() {
    return caches.open(SAYAC_DEPO)
        .then(function (c) { return c.match(sayacAdresi()); })
        .then(function (r) { return r ? r.text() : '0'; })
        .then(function (t) { return Math.max(0, parseInt(t, 10) || 0); })
        .catch(function () { return 0; });
}
function sayacYaz(n) {
    return caches.open(SAYAC_DEPO)
        .then(function (c) { return c.put(sayacAdresi(), new Response(String(n))); })
        .catch(function () {});
}
function rozet(n) {
    var nav = self.navigator;
    if (!nav || !('setAppBadge' in nav)) return Promise.resolve();
    return (n > 0 ? nav.setAppBadge(n) : nav.clearAppBadge()).catch(function () {});
}
function hepsiGoruldu() {
    var kapat = self.registration.getNotifications
        ? self.registration.getNotifications().then(function (l) { l.forEach(function (b) { b.close(); }); }).catch(function () {})
        : Promise.resolve();
    return Promise.all([kapat, sayacYaz(0), rozet(0)]);
}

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
    e.waitUntil(Promise.all([
        self.registration.showNotification(v.title || 'Sunline Panel', secenek),
        sayacOku().then(function (n) { n += 1; return sayacYaz(n).then(function () { return rozet(n); }); })
    ]));
});

// Bildirim kaydırılıp kapatılırsa sayı 1 azalır
self.addEventListener('notificationclose', function (e) {
    e.waitUntil(sayacOku().then(function (n) { n = Math.max(0, n - 1); return sayacYaz(n).then(function () { return rozet(n); }); }));
});

self.addEventListener('notificationclick', function (e) {
    e.notification.close();
    var hedef = (e.notification.data && e.notification.data.url) || self.registration.scope;
    var ac = self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then(function (pencereler) {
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
    });
    // Bildirime dokunmak = panel açıldı = hepsi görüldü (simgedeki sayı sıfırlanır)
    e.waitUntil(Promise.all([ac, hepsiGoruldu()]));
});
