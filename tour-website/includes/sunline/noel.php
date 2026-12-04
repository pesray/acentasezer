<?php
/**
 * Noel / yılbaşı teması (geçici süsleme) — Sezer, 2026-12-04
 * Aç / kapat: Admin > Anasayfa & Tema > "Noel / Yılbaşı Teması" (sun_global ayarı: noel = 0|1)
 *
 * Sitenin düzeni ve renkleri aynı kalır; yalnız süs eklenir (assets/css/noel.css + assets/js/noel.js):
 * hafif kar, logoda Noel Baba şapkası, girişte kırmızı "Mutlu Yıllar" kutusu, menü altında şeker kamışı çizgisi,
 * İNDİRİM etiketinde hediye fiyonku, kart / kutu çerçevelerinde ince kar, anasayfada uçan kızak + ren geyikleri,
 * sayfa altında çam ağaçları + ren geyiği. Rezervasyon penceresine dokunulmaz.
 */

function sl_noel() {
    static $v = null;
    if ($v !== null) return $v;
    $g = sl_section('global');
    $v = !empty($g['noel']) ? 1 : 0;
    return $v;
}
