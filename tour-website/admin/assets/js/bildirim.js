/*
 * Panel bildirimleri (üst çubuktaki 🔔)
 *  - Onay bekleyen rezervasyon sayısı: zil, sol menüdeki Rezervasyonlar, sekme başlığı "(2) …"
 *  - Uygulama simgesindeki sayı ise WhatsApp gibi görülmemiş bildirim sayısıdır; panel açılınca sıfırlanır (sw.js)
 *  - Panel açıkken yeni web rezervasyonu gelince "ding" + küçük uyarı (30 sn'de bir kontrol)
 *  - "Bu cihazda bildirimleri aç": telefona / bilgisayara bildirim (panel kapalıyken de) — gönderen: cron/bildirim_gonder.php
 * Sunucu: admin/api/bildirim.php. Rezervasyon sayfasının işleyişine karışmaz.
 */
(function () {
    'use strict';
    var A = window.PANEL_BILDIRIM;
    if (!A || !window.fetch) return;

    var csrfMeta = document.querySelector('meta[name="csrf-token"]');
    var csrf = csrfMeta ? csrfMeta.getAttribute('content') : '';
    var temelBaslik = document.title.replace(/^\(\d+\+?\)\s*/, '');
    var depo = {
        al: function (k) { try { return localStorage.getItem(k); } catch (e) { return null; } },
        yaz: function (k, v) { try { localStorage.setItem(k, v); } catch (e) {} }
    };
    function bos() {}
    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    /* ── Sayı ─────────────────────────────────────────── */
    function sayiGoster(n) {
        n = Math.max(0, parseInt(n, 10) || 0);
        var els = document.querySelectorAll('[data-bildirim-sayi]');
        for (var i = 0; i < els.length; i++) {
            els[i].textContent = n > 99 ? '99+' : String(n);
            els[i].hidden = n <= 0;
        }
        document.title = (n > 0 ? '(' + n + ') ' : '') + temelBaslik;
    }

    /* ── Uygulama simgesindeki sayı: WhatsApp gibi "görülmemiş bildirim" ──
       Bildirim gelince çalışan (sw.js) 1 artırır; panel açık ve önündeyken hepsi görülmüş sayılır:
       simgedeki sayı sıfırlanır, bildirim alanındaki panel bildirimleri kapanır. (Zildeki sayı = onay bekleyen, ayrı.) */
    var kayit = null;
    function goruldu() {
        if (document.hidden) return;
        try { if ('clearAppBadge' in navigator) navigator.clearAppBadge().catch(bos); } catch (e) {}
        if (!kayit) return;
        if (kayit.getNotifications) {
            kayit.getNotifications().then(function (l) { l.forEach(function (b) { b.close(); }); }).catch(bos);
        }
        if (window.caches) {
            caches.open('sunline-bildirim-sayac')
                .then(function (c) { return c.put(kayit.scope + 'bildirim-sayac', new Response('0')); })
                .catch(bos);
        }
    }

    /* ── Liste (zil menüsü) ───────────────────────────── */
    function onceMetni(dk) {
        dk = parseInt(dk, 10);
        if (isNaN(dk)) return '';
        if (dk < 1) return 'az önce';
        if (dk < 60) return dk + ' dk önce';
        var sa = Math.floor(dk / 60);
        if (sa < 24) return sa + ' sa önce';
        return Math.floor(sa / 24) + ' gün önce';
    }
    function listeCiz(liste) {
        var el = document.getElementById('blListe');
        if (!el) return;
        if (!liste.length) {
            el.innerHTML = '<div class="bl-bos"><i class="bi bi-check2-circle"></i> Onay bekleyen rezervasyon yok</div>';
            return;
        }
        var h = '';
        for (var i = 0; i < liste.length; i++) {
            var o = liste[i];
            h += '<a class="bl-oge" href="' + esc(o.url) + '">'
               + '<span class="bl-oge-ust"><strong>' + esc(o.no) + '</strong>'
               + '<span class="bl-etiket">' + esc(o.tur) + '</span>'
               + '<span class="bl-once">' + esc(onceMetni(o.dk)) + '</span></span>'
               + '<span class="bl-oge-ad">' + esc(o.ad) + ' · ' + esc(o.kisi) + '</span>'
               + '<span class="bl-oge-rota">' + esc(o.rota) + (o.zaman ? ' · ' + esc(o.zaman) : '') + '</span>'
               + '</a>';
        }
        el.innerHTML = h;
    }

    /* ── Ses (panel açıkken) ──────────────────────────── */
    var ses = null;
    function sesAc() {
        try {
            if (!ses) {
                var C = window.AudioContext || window.webkitAudioContext;
                if (!C) return;
                ses = new C();
            }
            if (ses.state === 'suspended') ses.resume().catch(bos);
        } catch (e) {}
    }
    // Tarayıcılar sesi ancak sayfaya bir kez dokunulduktan sonra açar
    document.addEventListener('pointerdown', sesAc, { passive: true });
    document.addEventListener('keydown', sesAc);
    function ding() {
        if (!ses || ses.state !== 'running') return;
        var t = ses.currentTime;
        [[880, 0], [1318.5, 0.17]].forEach(function (p) {
            var o = ses.createOscillator(), g = ses.createGain();
            o.type = 'sine';
            o.frequency.value = p[0];
            g.gain.setValueAtTime(0.0001, t + p[1]);
            g.gain.exponentialRampToValueAtTime(0.3, t + p[1] + 0.02);
            g.gain.exponentialRampToValueAtTime(0.0001, t + p[1] + 0.6);
            o.connect(g);
            g.connect(ses.destination);
            o.start(t + p[1]);
            o.stop(t + p[1] + 0.65);
        });
    }

    /* ── Yeni rezervasyon uyarısı ─────────────────────── */
    function uyariKutusu() {
        var k = document.getElementById('blUyarilar');
        if (!k) {
            k = document.createElement('div');
            k.id = 'blUyarilar';
            k.setAttribute('aria-live', 'polite');
            document.body.appendChild(k);
        }
        return k;
    }
    function yeniGeldi(yeniler) {
        if (depo.al('blSes') !== '0') ding();
        var o = yeniler[0] || null;
        var u = document.createElement('div');
        u.className = 'bl-uyari';
        u.setAttribute('role', 'status');
        u.innerHTML = '<i class="bi bi-bell-fill bl-uyari-ikon"></i>'
            + '<div class="bl-uyari-metin"><strong>' + (yeniler.length > 1 ? yeniler.length + ' yeni rezervasyon' : 'Yeni rezervasyon') + '</strong>'
            + (o ? '<span>' + esc(o.no) + ' · ' + esc(o.rota) + '</span><span>' + esc(o.zaman) + '</span>' : '')
            + '</div>'
            + '<a class="btn btn-sm btn-primary" href="' + esc(o ? o.url : A.liste) + '">Gör</a>'
            + '<button type="button" class="btn-close" aria-label="Kapat"></button>';
        u.querySelector('.btn-close').addEventListener('click', function () { u.remove(); });
        uyariKutusu().appendChild(u);
        setTimeout(function () { u.classList.add('bl-gidiyor'); setTimeout(function () { u.remove(); }, 400); }, 20000);
    }

    /* ── Durum (30 sn'de bir) ─────────────────────────── */
    function durumIsle(d) {
        if (!d || !d.ok) return;
        sayiGoster(d.sayi);
        var liste = d.liste || [];
        listeCiz(liste);
        var onceki = parseInt(depo.al('blWebSonId') || '0', 10) || 0;
        var son = parseInt(d.web_son_id, 10) || 0;
        if (son > onceki) {
            depo.yaz('blWebSonId', String(son)); // diğer açık sekmeler aynı rezervasyon için ikinci kez çalmasın
            if (onceki > 0) {
                var yeniler = liste.filter(function (o) { return o.web && o.id > onceki; });
                yeniGeldi(yeniler);
            }
        }
        // Panel önündeyken gelen bildirimler de görülmüş sayılır (simgedeki sayı sıfır kalır)
        if (document.hasFocus && document.hasFocus()) goruldu();
    }
    var yoklaniyor = false;
    function yokla(zorla) {
        if (yoklaniyor || (document.hidden && !zorla)) return;
        yoklaniyor = true;
        fetch(A.api + '?islem=durum', { credentials: 'same-origin', cache: 'no-store' })
            .then(function (r) { return r.ok ? r.json() : null; })
            .then(durumIsle)
            .catch(bos)
            .then(function () { yoklaniyor = false; });
    }
    setTimeout(yokla, 1500);
    setInterval(yokla, 30000);
    document.addEventListener('visibilitychange', function () { if (!document.hidden) { yokla(); goruldu(); } });

    /* ── Bu cihazda bildirim (telefon / bilgisayar) ───── */
    var destek = ('serviceWorker' in navigator) && ('PushManager' in window) && ('Notification' in window);
    var ios = /iPad|iPhone|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    var kurulu = (window.matchMedia && window.matchMedia('(display-mode: standalone)').matches) || navigator.standalone === true;
    var abone = null, anahtar = null;

    function b64Coz(s) {
        var dolgu = '===='.slice(0, (4 - s.length % 4) % 4);
        var b = atob((s + dolgu).replace(/-/g, '+').replace(/_/g, '/'));
        var u = new Uint8Array(b.length);
        for (var i = 0; i < b.length; i++) u[i] = b.charCodeAt(i);
        return u;
    }
    function b64Yaz(buf) {
        var b = new Uint8Array(buf), s = '';
        for (var i = 0; i < b.length; i++) s += String.fromCharCode(b[i]);
        return btoa(s).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
    }
    function mesaj(metin, tur) {
        var el = document.getElementById('blMesaj');
        if (!el) return;
        el.className = 'bl-mesaj' + (tur ? ' bl-mesaj-' + tur : '');
        el.textContent = metin || '';
    }
    function anahtarAl() {
        if (anahtar) return Promise.resolve(anahtar);
        return fetch(A.api + '?islem=anahtar', { credentials: 'same-origin', cache: 'no-store' })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (!d || !d.ok) throw new Error((d && d.mesaj) || 'Anahtar alınamadı');
                anahtar = d.anahtar;
                return anahtar;
            });
    }
    function sunucuya(islem, s) {
        var fd = new FormData();
        fd.append('islem', islem);
        fd.append('endpoint', s.endpoint);
        var j = s.toJSON ? s.toJSON() : {};
        if (j.keys) {
            fd.append('p256dh', j.keys.p256dh || '');
            fd.append('auth', j.keys.auth || '');
        }
        return fetch(A.api, { method: 'POST', credentials: 'same-origin', headers: { 'X-CSRF-Token': csrf }, body: fd })
            .then(function (r) { return r.json().catch(function () { return { ok: false, mesaj: 'HTTP ' + r.status }; }); });
    }
    function abonelikIste(k) {
        return kayit.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: b64Coz(k) });
    }

    function cihazCiz() {
        var el = document.getElementById('blCihaz');
        if (!el) return;
        var h;
        if (!destek) {
            h = (ios && !kurulu)
                ? '<p class="bl-not">iPhone / iPad\'de bildirim için önce paneli ana ekrana ekleyin: Safari\'de <b>Paylaş</b> <i class="bi bi-box-arrow-up"></i> → <b>Ana Ekrana Ekle</b>. Sonra paneli ana ekrandaki simgeden açıp buradan bildirimleri açın.</p>'
                : '<p class="bl-not">Bu tarayıcı bildirim desteklemiyor. Chrome, Edge, Samsung Internet ya da iPhone\'da ana ekrana eklenmiş panel kullanın.</p>';
        } else if (Notification.permission === 'denied') {
            h = '<p class="bl-not">Bu cihazda bildirim izni kapalı. Telefonun / tarayıcının ayarlarından bu site için bildirimlere izin verip sayfayı yenileyin.</p>';
        } else if (abone) {
            h = '<p class="bl-acik"><i class="bi bi-check-circle-fill"></i> Bu cihazda bildirimler açık</p>'
              + '<div class="bl-dugmeler">'
              + '<button type="button" class="btn btn-sm btn-outline-secondary" data-bl="deneme"><i class="bi bi-send"></i> Deneme gönder</button>'
              + '<button type="button" class="btn btn-sm btn-outline-danger" data-bl="kapat">Kapat</button>'
              + '</div>';
        } else {
            h = '<button type="button" class="btn btn-sm btn-primary w-100" data-bl="ac"><i class="bi bi-bell"></i> Bu cihazda bildirimleri aç</button>'
              + '<p class="bl-not">Siteden rezervasyon gelince bu cihaza sesli bildirim gelir; panel kapalıyken de.</p>';
        }
        h += '<label class="form-check form-switch bl-ses"><input class="form-check-input" type="checkbox" data-bl="ses"'
           + (depo.al('blSes') !== '0' ? ' checked' : '') + '> <span class="form-check-label">Panel açıkken sesli uyarı</span></label>';
        el.innerHTML = h;
    }

    function ac(dugme) {
        mesaj('');
        if (!kayit) { mesaj('Bildirim hazırlanıyor, birkaç saniye sonra tekrar deneyin.', 'hata'); return; }
        dugme.disabled = true;
        // Anahtar önceden alındıysa izin isteği dokunuşla aynı anda yapılır (iPhone bunu şart koşar)
        var is = anahtar ? abonelikIste(anahtar) : anahtarAl().then(abonelikIste);
        is.then(function (s) { abone = s; return sunucuya('abone_ol', s); })
          .then(function (d) {
              if (!d || !d.ok) throw new Error((d && d.mesaj) || 'Kaydedilemedi');
              depo.yaz('blSenk', String(Date.now()));
              cihazCiz();
              mesaj('Bildirimler açıldı. "Deneme gönder" ile kontrol edebilirsiniz.', 'ok');
          })
          .catch(function (e) {
              cihazCiz();
              if (Notification.permission === 'denied') mesaj('İzin verilmedi. Ayarlardan bu site için bildirime izin verin.', 'hata');
              else mesaj('Açılamadı: ' + ((e && e.message) || e), 'hata');
          });
    }
    function kapat(dugme) {
        var s = abone;
        if (!s) return;
        dugme.disabled = true;
        mesaj('');
        sunucuya('abone_sil', s).catch(bos)
            .then(function () { return s.unsubscribe().catch(bos); })
            .then(function () { abone = null; cihazCiz(); mesaj('Bu cihazda bildirimler kapatıldı.', 'ok'); });
    }
    function deneme(dugme) {
        if (!abone) return;
        dugme.disabled = true;
        mesaj('Gönderiliyor…');
        sunucuya('deneme', abone)
            .then(function (d) { mesaj((d && d.mesaj) || 'Gönderilemedi.', d && d.ok ? 'ok' : 'hata'); })
            .catch(function () { mesaj('Gönderilemedi (bağlantı).', 'hata'); })
            .then(function () { dugme.disabled = false; });
    }

    var cihazEl = document.getElementById('blCihaz');
    if (cihazEl) {
        cihazEl.addEventListener('click', function (e) {
            var d = e.target.closest('[data-bl]');
            if (!d) return;
            var is = d.getAttribute('data-bl');
            if (is === 'ac') ac(d);
            else if (is === 'kapat') kapat(d);
            else if (is === 'deneme') deneme(d);
        });
        cihazEl.addEventListener('change', function (e) {
            if (e.target.getAttribute('data-bl') !== 'ses') return;
            depo.yaz('blSes', e.target.checked ? '1' : '0');
            if (e.target.checked) { sesAc(); setTimeout(ding, 50); }
        });
    }
    var zil = document.getElementById('blZil');
    if (zil) {
        // Menü açılınca listeyi tazele ve (gerekirse) anahtarı önceden al
        zil.addEventListener('show.bs.dropdown', function () {
            yokla(true);
            if (destek && !abone) anahtarAl().catch(bos);
        });
    }

    cihazCiz();
    if (destek) {
        navigator.serviceWorker.register(A.sw, { scope: A.kapsam, updateViaCache: 'none' })
            .then(function (r) { kayit = r; goruldu(); return r.pushManager.getSubscription(); })
            .then(function (s) {
                abone = s;
                cihazCiz();
                // Günde bir kez: cihaz kaydı sunucuda dursun; sunucu anahtarı değiştiyse yeniden kaydol
                if (!s || Notification.permission !== 'granted') return;
                var son = parseInt(depo.al('blSenk') || '0', 10) || 0;
                if (Date.now() - son < 86400000) return;
                return anahtarAl().then(function (k) {
                    var eski = s.options && s.options.applicationServerKey;
                    if (!eski || b64Yaz(eski) === k) return s;
                    return s.unsubscribe().then(function () { abone = null; return abonelikIste(k); });
                }).then(function (s2) {
                    abone = s2;
                    return sunucuya('abone_ol', s2);
                }).then(function (d) {
                    if (d && d.ok) depo.yaz('blSenk', String(Date.now()));
                    cihazCiz();
                }).catch(function () { cihazCiz(); });
            })
            .catch(function () { cihazCiz(); });
    }
})();
