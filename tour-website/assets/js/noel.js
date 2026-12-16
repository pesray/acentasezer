/* =====================================================================
   Noel / yılbaşı teması (geçici süsleme) — Sezer, 2026-12-04
   <html data-noel="1"> varken yüklenir (includes/sunline/noel.php;
   aç / kapat: Admin > Anasayfa & Tema > Noel / Yılbaşı Teması).
   Yalnız süs ekler: hafif kar, Noel Baba şapkası, "Mutlu Yıllar" kutusu, anasayfada kızak + ren geyikleri,
   sayfa altında çam ağaçları + ren geyiği.
   Sayfadaki hiçbir bağlantıyı, formu ya da rezervasyon penceresini değiştirmez.
   ===================================================================== */
(function () {
  var d = document, h = d.documentElement;
  if (!h.hasAttribute('data-noel')) return;
  var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  var lang = (h.getAttribute('lang') || 'en').slice(0, 2);
  var GREET = {
    tr: 'Mutlu Yıllar!',
    en: 'Merry Christmas & Happy New Year',
    de: 'Frohe Weihnachten & guten Rutsch',
    ru: 'С Новым годом и Рождеством!',
    ar: 'سنة جديدة سعيدة'
  };

  function el(tag, cls, html) {
    var e = d.createElement(tag);
    e.className = cls;
    e.setAttribute('aria-hidden', 'true');
    if (html) e.innerHTML = html;
    return e;
  }

  /* ---- ren geyiği (sağa bakar). standing: ayakta, değilse uçarken ---- */
  function deer(standing) {
    var legs = standing
      ? 'M64 44 L66 68 M59 46 L59 68 M31 44 L29 68 M36 46 L37 68'
      : 'M62 44 L74 52 L83 50 M58 46 L66 57 L75 58 M30 42 L18 50 L8 49 M34 45 L26 56 L16 58';
    return '<g fill="currentColor"><ellipse cx="46" cy="38" rx="24" ry="10"/><path d="M60 33 L73 15 L81 19 L70 41 Z"/>'
      + '<ellipse cx="80" cy="16" rx="8.5" ry="5" transform="rotate(18 80 16)"/><ellipse cx="88" cy="20" rx="4.2" ry="3"/>'
      + '<path d="M74 12 l-7 -3 l4 6 z"/><path d="M24 34 l-8 -5 l3 8 z"/></g>'
      + '<g fill="none" stroke="currentColor" stroke-width="3.4" stroke-linecap="round" stroke-linejoin="round"><path d="' + legs + '"/></g>'
      + '<g fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round"><path d="M77 11 L72 1 M74.5 6 L68 4 M72.5 3 L74 -4"/><path d="M81 10 L83 0 M82 5 L88 2 M83 1 L80 -5"/></g>';
  }

  /* ---- Noel Baba kızağı + 3 ren geyiği (öndeki kırmızı burunlu) ---- */
  function sleighSvg() {
    var trail = '';
    var dots = [[4, 44, 1.4, .25], [16, 38, 2, .4], [28, 46, 1.5, .5], [40, 36, 2.3, .6], [50, 44, 1.7, .75]];
    for (var i = 0; i < dots.length; i++) trail += '<circle cx="' + dots[i][0] + '" cy="' + dots[i][1] + '" r="' + dots[i][2] + '" fill="currentColor" opacity="' + dots[i][3] + '"/>';
    var sleigh = '<g transform="translate(60 10)"><g fill="currentColor"><circle cx="34" cy="20" r="11"/><circle cx="58" cy="22" r="11"/>'
      + '<circle cx="59" cy="7" r="6.5"/><path d="M53 5 Q58 -7 69 -2 L65 3 Z"/>'
      + '<path d="M8 50 Q4 32 12 26 L22 32 Q46 36 76 30 L92 24 Q98 40 84 50 Z"/></g>'
      + '<g fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round"><path d="M2 60 H96 Q108 60 108 50"/><path d="M24 50 V60 M72 50 V60"/></g></g>';
    var reins = '<path d="M150 38 Q270 22 432 30" fill="none" stroke="currentColor" stroke-width="1.3" opacity=".8"/>';
    var herd = '<g transform="translate(170 2)">' + deer(false) + '</g><g transform="translate(265 -2)">' + deer(false) + '</g><g transform="translate(360 2)">' + deer(false) + '</g>'
      + '<circle cx="452" cy="24" r="3.6" fill="#ff3b3b"/><circle cx="452" cy="24" r="7" fill="#ff3b3b" opacity=".3"/>';
    return '<svg viewBox="0 -12 470 92" xmlns="http://www.w3.org/2000/svg" focusable="false">' + trail + reins + sleigh + herd + '</svg>';
  }

  /* ---- footer: çam ağaçları + ayakta ren geyiği ---- */
  function footerSvg() {
    function tree(x, y, s) {
      return '<g transform="translate(' + x + ' ' + y + ') scale(' + s + ')"><path fill="#1d6b3f" d="M20 0 L34 20 H27 L38 36 H29 L40 52 H0 L11 36 H2 L13 20 H6 Z"/><rect x="17" y="52" width="6" height="8" fill="#5b3a1e"/><circle cx="20" cy="-1" r="2.6" fill="#FFD700"/></g>';
    }
    return '<svg viewBox="0 0 230 76" xmlns="http://www.w3.org/2000/svg" focusable="false">'
      + tree(4, 7, 1.15) + '<g transform="translate(56 16) scale(.85)">' + deer(true) + '</g>' + tree(150, 22, .9) + tree(182, 4, 1.2)
      + '<path d="M0 74 Q60 68 115 73 T230 72 V76 H0 Z" fill="#fff" opacity=".9"/></svg>';
  }

  function decorate() {
    // Noel Baba şapkası (menüdeki logo)
    var lg = d.querySelector('.hdr .logo');
    if (lg) lg.appendChild(el('span', 'nl-hat'));

    // girişte bayram selamı
    var hin = d.querySelector('.hero .hero-in');
    if (hin) {
      var g = el('div', 'nl-greet', '<i class="bi bi-gift-fill"></i><span></span>');
      g.removeAttribute('aria-hidden');
      g.lastChild.textContent = GREET[lang] || GREET.en;
      hin.insertBefore(g, hin.firstChild);
    }

    // kızak yalnız anasayfanın büyük girişinde (iç sayfalardaki hero-xs / hero-sm'de başlığın üstünden geçmesin)
    var hero = d.querySelector('.hero');
    if (hero) {
      if (!/\bhero-(xs|sm)\b/.test(hero.className)) hero.appendChild(el('div', 'nl-sleigh', sleighSvg()));
    }
    var ftr = d.querySelector('.ftr');
    if (ftr) ftr.appendChild(el('div', 'nl-ftr', footerSvg()));
  }

  /* ---- kar yağışı (tuval; tıklamayı engellemez, sekme gizliyken durur) ---- */
  function snow(k) {
    if (reduce) return;
    var c = el('canvas', 'nl-snow');
    d.body.appendChild(c);
    var x = c.getContext('2d');
    if (!x) return;
    var W = 0, H = 0, dpr = Math.min(window.devicePixelRatio || 1, 2), F = [], last = 0, run = true, col = '#fff', n = 0;
    function mk(anyY) {
      return { x: Math.random() * W, y: anyY ? Math.random() * H : -8, r: Math.random() * 2.8 + 1, s: Math.random() * .6 + .35, w: Math.random() * 6.283, o: Math.random() * .45 + .5 };
    }
    function size() {
      W = window.innerWidth; H = window.innerHeight;
      c.width = Math.round(W * dpr); c.height = Math.round(H * dpr);
      x.setTransform(dpr, 0, 0, dpr, 0, 0);
      var want = Math.round(Math.min(170, W * H / 8500) * k);
      while (F.length < want) F.push(mk(true));
      F.length = want;
    }
    function color() {
      // açık zeminde beyaz kar görünmez → buz mavisi
      var m = (getComputedStyle(d.body).backgroundColor || '').match(/\d+(\.\d+)?/g);
      var lum = m ? (0.299 * m[0] + 0.587 * m[1] + 0.114 * m[2]) / 255 : 0;
      col = lum > .6 ? '#9fb6cf' : '#ffffff';
    }
    function tick(t) {
      if (!run) return;
      var dt = last ? Math.min(50, t - last) / 16.7 : 1;
      last = t;
      if (++n % 60 === 1) color();
      x.clearRect(0, 0, W, H);
      x.fillStyle = col;
      for (var i = 0; i < F.length; i++) {
        var f = F[i];
        f.y += f.s * (f.r * .45 + .6) * dt;
        f.w += .013 * dt;
        f.x += Math.sin(f.w) * .45 * dt;
        if (f.y > H + 6 || f.x < -10 || f.x > W + 10) { var nf = mk(false); f.x = nf.x; f.y = nf.y; f.r = nf.r; f.s = nf.s; f.o = nf.o; }
        x.globalAlpha = f.o;
        x.beginPath();
        x.arc(f.x, f.y, f.r, 0, 6.283);
        x.fill();
      }
      x.globalAlpha = 1;
      window.requestAnimationFrame(tick);
    }
    window.addEventListener('resize', size);
    d.addEventListener('visibilitychange', function () {
      var was = run;
      run = !d.hidden;
      if (run && !was) { last = 0; window.requestAnimationFrame(tick); }
    });
    size();
    window.requestAnimationFrame(tick);
  }

  function start() {
    decorate();
    snow(.55);
  }
  if (d.readyState === 'loading') d.addEventListener('DOMContentLoaded', start); else start();
})();
