<?php
/**
 * Açılış animasyonu (Sezer, 2026-12-20)
 * Seçim: Admin > Anasayfa & Tema > "Açılış Animasyonu" (sun_global ayarı: intro = '' | 'logo' | 'yol')
 *   logo : ~1,6 sn — açık (krem) zeminde renkli logo belirir, turuncu çizgi uzar, perde yukarı kalkar
 *   yol  : ~2,1 sn — lacivert yol çizilir, lacivert VIP araç geçer, logo belirir, perde yukarı kalkar
 * Renkler: zemin = panelin açık palet zemini, lacivert / turuncu = logonun kendi renkleri (Sezer 20 Ara: "logo bu şekilde görünsün").
 * Önizleme: adrese ?intro=logo ya da ?intro=yol eklenir (panelde kapalıyken de, her seferinde gösterir).
 *
 * Kurallar:
 *  - Ziyarette (tarayıcı oturumunda) yalnız BİR kez gösterilir (sessionStorage 'sl-intro').
 *  - Dokununca / tıklayınca / bir tuşa basınca hemen geçilir.
 *  - "Hareketi azalt" açık cihazlarda, arama motoru botlarında ve JavaScript kapalıyken hiç görünmez.
 *  - Arama motorundan / yapay zekâ aramasından gelen ziyaretçiye gösterilmez (Google, Bing, Yandex, ChatGPT, Perplexity…):
 *    aramadan gelen sayfayı örten perde Google'ın "araya giren ekran" kuralına takılmasın, ziyaretçi içeriği hemen görsün.
 *    O ziyaretçi sitede başka sayfaya geçince de çıkmaz (ziyaret "görüldü" sayılır).
 *  - Site perdenin arkasında normal yüklenir (bekletmez); perde yalnız üstü örter.
 *  - Metin yok (çeviri gerekmez); perde ekran okuyuculardan gizli (aria-hidden).
 */

/** Etkin açılış: '' (kapalı) | 'logo' | 'yol'. $force = önizleme mi? */
function sl_intro_mode(&$force = false) {
    $force = false;
    $q = isset($_GET['intro']) ? (string)$_GET['intro'] : '';
    if ($q === 'logo' || $q === 'yol') {
        $force = true;
        return $q;
    }
    $g = sl_section('global');
    $m = (string)($g['intro'] ?? '');
    return ($m === 'logo' || $m === 'yol') ? $m : '';
}

/** Açılış renkleri: zemin (panel açık palet), mürekkep (logo laciverti), vurgu (logo turuncusu) */
function sl_intro_colors() {
    $t = sl_theme_config();
    return ['bg' => $t['light']['bg'], 'ink' => '#003860', 'ac' => '#f89000'];
}

/** <head> içine: perde stili + "bu ziyarette gösterilsin mi" kararı (ilk boyamadan önce, sayfa görünüp kaybolmasın) */
function sl_intro_head() {
    $force = false;
    $mode = sl_intro_mode($force);
    if ($mode === '') return '';
    $css = '.sl-intro{display:none}'
        . 'html.sl-intro-on .sl-intro{display:flex}'
        . '.sl-intro{position:fixed;inset:0;z-index:2147483000;align-items:center;justify-content:center;flex-direction:column;overflow:hidden;'
        . 'background:radial-gradient(ellipse at 50% 45%,rgba(255,255,255,.75),rgba(255,255,255,0) 62%),var(--si-bg);color:var(--si-ink);cursor:pointer;'
        . '-webkit-tap-highlight-color:transparent;will-change:transform}'
        . '.sl-intro .si-logo{position:relative;z-index:2;width:min(360px,74vw);height:auto;opacity:0}'
        . '.sl-intro .si-line{position:relative;z-index:2;height:2px;width:0;margin-top:14px;border-radius:2px;'
        . 'background:linear-gradient(90deg,transparent,var(--si-ac),transparent);box-shadow:0 0 10px rgba(248,144,0,.45)}'
        . '.sl-intro .si-glow{position:absolute;left:50%;top:50%;width:min(560px,120vw);aspect-ratio:1;border-radius:50%;'
        . 'transform:translate(-50%,-50%) scale(.6);background:radial-gradient(circle,var(--si-ac) 0,rgba(0,0,0,0) 62%);opacity:0;pointer-events:none}'
        /* --- 1) logo açılışı: 0–0,6 logo · 0,35–0,8 çizgi · 1,05–1,6 perde --- */
        . '.si-m-logo{animation:siUp .55s cubic-bezier(.7,0,.3,1) 1.05s forwards}'
        . '.si-m-logo .si-logo{animation:siLogo .6s cubic-bezier(.2,.7,.2,1) .05s forwards}'
        . '.si-m-logo .si-line{animation:siLine .45s ease-out .35s forwards}'
        . '.si-m-logo .si-glow{animation:siGlow 1.1s ease-out forwards}'
        /* --- 2) yol + araç: 0–0,7 yol · 0,15–1,25 araç · 0,95–1,45 logo · 1,55–2,1 perde --- */
        . '.si-m-yol{animation:siUp .55s cubic-bezier(.7,0,.3,1) 1.55s forwards}'
        . '.si-m-yol .si-stage{position:absolute;left:0;right:0;top:61%;height:min(120px,26vw);transform:translateY(-50%);z-index:1}'
        . '.si-m-yol .si-road{position:absolute;left:0;right:0;bottom:4px;height:2.5px;border-radius:2px;transform:scaleX(0);transform-origin:0 50%;'
        . 'background:linear-gradient(90deg,rgba(0,0,0,0),var(--si-ink) 12%,var(--si-ink) 88%,rgba(0,0,0,0));'
        . 'animation:siDraw .7s ease-out forwards,siFade .5s ease-in 1.05s forwards}'
        . '.si-m-yol .si-road.si-r2{bottom:-10px;height:1px;opacity:.35;box-shadow:none;animation:siDraw .9s ease-out .1s forwards}'
        . '.si-m-yol .si-van{position:absolute;left:0;bottom:1px;width:min(280px,52vw);height:auto;overflow:visible;transform:translateX(-110%);'
        . 'animation:siDrive 1.1s cubic-bezier(.45,.05,.55,.95) .15s forwards}'
        . '.si-m-yol .si-van .si-body{animation:siBob .22s ease-in-out infinite alternate}'
        . '.si-m-yol .si-van .si-wh{transform-box:fill-box;transform-origin:center;animation:siSpin .3s linear infinite}'
        . '.si-m-yol .si-logo{animation:siLogo .5s cubic-bezier(.2,.7,.2,1) .95s forwards}'
        . '.si-m-yol .si-line{animation:siLine .4s ease-out 1.15s forwards}'
        . '.si-m-yol .si-glow{animation:siGlow 1.2s ease-out .7s forwards}'
        . '[dir=rtl] .si-m-yol .si-stage{transform:translateY(-50%) scaleX(-1)}'
        /* geç (dokununca) */
        . '.sl-intro.si-skip{animation:siOut .25s ease-out forwards!important}'
        . '@keyframes siLogo{0%{opacity:0;transform:scale(.9);filter:blur(6px)}100%{opacity:1;transform:none;filter:none}}'
        . '@keyframes siLine{to{width:min(220px,50vw)}}'
        . '@keyframes siGlow{0%{opacity:0}45%{opacity:.16}100%{opacity:.07;transform:translate(-50%,-50%) scale(1)}}'
        . '@keyframes siUp{to{transform:translateY(-100%)}}'
        . '@keyframes siOut{to{opacity:0}}'
        . '@keyframes siDraw{to{transform:scaleX(1)}}'
        . '@keyframes siFade{from{transform:scaleX(1)}to{transform:scaleX(1);opacity:.3}}'
        . '@keyframes siDrive{0%{transform:translateX(-110%)}100%{transform:translateX(calc(100vw + 10%))}}'
        . '@keyframes siBob{to{transform:translateY(-1.5px)}}'
        . '@keyframes siSpin{to{transform:rotate(360deg)}}';
    $js = '(function(){try{var d=document.documentElement;'
        . ($force ? '' : 'if(sessionStorage.getItem("sl-intro"))return;'
            . 'sessionStorage.setItem("sl-intro","1");'
            . 'if(/bot|crawl|spider|slurp|facebookexternalhit|embedly|preview/i.test(navigator.userAgent||""))return;'
            . 'if(window.matchMedia&&matchMedia("(prefers-reduced-motion: reduce)").matches)return;'
            . 'var r="";try{r=document.referrer?new URL(document.referrer).hostname:"";}catch(e){}'
            . 'if(/(^|\\.)(google|bing|yandex|yahoo|duckduckgo|baidu|ecosia|naver|seznam|qwant|brave|chatgpt|openai|perplexity|copilot|gemini|claude|you)\\./i.test(r))return;')
        . 'd.classList.add("sl-intro-on");}catch(e){}})();';
    return '<style id="sl-intro-css">' . $css . '</style>' . "\n" . '<script>' . $js . '</script>' . "\n";
}

/** <body> başına: perde (yalnız sl-intro-on sınıfı varsa görünür) + bitiş / geç betiği */
function sl_intro_body() {
    $force = false;
    $mode = sl_intro_mode($force);
    if ($mode === '') return '';
    $c = sl_intro_colors();
    $logo = sl_logo_urls();
    $style = '--si-bg:' . $c['bg'] . ';--si-ink:' . $c['ink'] . ';--si-ac:' . $c['ac'];
    $h = '<div class="sl-intro si-m-' . $mode . '" id="slIntro" aria-hidden="true" style="' . e($style) . '">';
    $h .= '<div class="si-glow"></div>';
    if ($mode === 'yol') {
        $h .= '<div class="si-stage">'
            . '<div class="si-road"></div><div class="si-road si-r2"></div>'
            . '<svg class="si-van" viewBox="0 0 210 84" focusable="false">'
            . '<defs><linearGradient id="siTr" x1="0" x2="1"><stop offset="0" stop-color="' . e($c['ac']) . '" stop-opacity="0"/><stop offset="1" stop-color="' . e($c['ac']) . '" stop-opacity=".85"/></linearGradient></defs>'
            . '<rect x="-170" y="55" width="176" height="3" rx="1.5" fill="url(#siTr)"/><rect x="-110" y="38" width="116" height="2" rx="1" fill="url(#siTr)" opacity=".55"/>'
            . '<g class="si-body">'
            . '<path fill="' . e($c['ink']) . '" d="M8 64 V30 Q8 17 22 16 L120 14 Q131 14 138 21 L160 41 L188 47 Q200 50 200 61 V66 Q200 70 196 70 H12 Q8 70 8 66 Z"/>'
            . '<path fill="' . e($c['bg']) . '" opacity=".92" d="M22 24 H62 V40 H20 V27 Q20 24 22 24 Z M68 23 H110 V40 H68 Z M116 23 Q124 23 130 29 L148 42 H116 Z"/>'
            . '<rect x="188" y="52" width="10" height="5" rx="2" fill="' . e($c['ac']) . '"/>'
            . '<rect x="8" y="44" width="4" height="9" rx="1.5" fill="#d33"/>'
            . '<path d="M14 50 H190" stroke="#ffffff" stroke-opacity=".25" stroke-width="1.2"/>'
            . '</g>'
            . '<circle cx="48" cy="68" r="15" fill="' . e($c['bg']) . '"/><circle cx="162" cy="68" r="15" fill="' . e($c['bg']) . '"/>'
            . '<g class="si-wh"><circle cx="48" cy="68" r="11.5" fill="#0b1f33" stroke="' . e($c['ac']) . '" stroke-width="2.5"/><path d="M48 59 V77 M39 68 H57" stroke="#7a8ea3" stroke-width="2"/></g>'
            . '<g class="si-wh"><circle cx="162" cy="68" r="11.5" fill="#0b1f33" stroke="' . e($c['ac']) . '" stroke-width="2.5"/><path d="M162 59 V77 M153 68 H171" stroke="#7a8ea3" stroke-width="2"/></g>'
            . '</svg>'
            . '</div>';
    }
    $h .= '<img class="si-logo" src="' . e($logo['light']) . '" alt="" width="395" height="160">';
    $h .= '<div class="si-line"></div>';
    $h .= '</div>';
    $h .= '<script>(function(){var d=document.documentElement,o=document.getElementById("slIntro");if(!o)return;'
        . 'if(!d.classList.contains("sl-intro-on")){o.parentNode.removeChild(o);return;}'
        . 'var done=0;function end(){if(done)return;done=1;d.classList.remove("sl-intro-on");if(o.parentNode)o.parentNode.removeChild(o);'
        . 'document.removeEventListener("keydown",skip,true);try{window.dispatchEvent(new Event("sl:intro-done"));}catch(e){}}'
        . 'function skip(){if(done)return;o.classList.add("si-skip");setTimeout(end,300);}'
        . 'o.addEventListener("animationend",function(e){if(e.target===o)end();});'
        . 'o.addEventListener("click",skip);o.addEventListener("touchstart",skip,{passive:true});document.addEventListener("keydown",skip,true);'
        . 'setTimeout(end,' . ($mode === 'yol' ? 3200 : 2700) . ');})();</script>' . "\n";
    return $h;
}
