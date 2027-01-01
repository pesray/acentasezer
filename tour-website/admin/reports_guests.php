<?php
/**
 * Raporlar › Otel & Misafir — en çok transfer yapılan oteller, bölgeler ve en çok gelen misafirler (Sezer, 2027-01-01)
 *
 *  - Sayılan: bugüne kadarki transferler (Arrival + Depar + Ara). İptal, silinen ve ileri tarihli olanlar sayılmaz.
 *  - Otel: rezervasyondaki "OTEL — BÖLGE" yazısı. Aynı otelin farklı yazımları (İ/I, boşluk, "Hotel" / "Resort" eki) ve
 *    bölgesi farklı girilmiş kayıtları tek otelde birleşir (Sezer, 2027-01-02: "aynı otele geldiyse tek otel yaz").
 *  - Bölge: otelin paneldeki bölgesi, yoksa rezervasyonlarda en çok yazılan; o da yoksa rezervasyonda seçilen bölge.
 *  - Ara transferde hem alınan hem bırakılan yer sayılır (bölge aynıysa bir kez).
 *  - Misafir: aynı müşteri kaydı ya da aynı telefon = tek misafir.
 *  - Geliş: aralarında 30 günden az olan transferler tek geliştir (gidiş + dönüş = 1 geliş).
 *  - Ciro (Sezer, 2027-01-01): Genel rapordaki hesabın aynısı (rp_is_hesap). Tahmini ciro = iş bedeli; net ciro = kendimiz
 *    yaptığımız işin bedeli + dışarıya verilende pass. Para birimleri birbirine eklenmez. Ara transferin cirosu iki yerde de görünür.
 * Bu sayfa rezervasyonlara yazmaz.
 */

require_once __DIR__ . '/includes/auth.php';
requireAdmin();

// Bu sekmede varsayılan dönem "Tüm zamanlar" (bir ayda tekrar gelen misafir görünmez)
$rpDonemVerilmedi = !isset($_GET['donem']);
if ($rpDonemVerilmedi) $_GET['donem'] = 'tumu';

define('RAPOR_SAYFASI', 1);
require_once __DIR__ . '/includes/rapor_ortak.php';

$db = getDB();
define('OM_GELIS_ARA', 30);   // gün: bundan uzun ara = yeni geliş
define('OM_KONAKLAMA', 90);   // gün: dönüşü beklenen misafirde Depar bu süreye kadar aynı geliştir

/* ------------------------------------------------------------------ */
/*  Yardımcılar                                                        */
/* ------------------------------------------------------------------ */
/** Karşılaştırma anahtarı: Türkçe harfler sade, yalnız a-z0-9 */
function om_anahtar($s) {
    $s = strtr((string)$s, ['İ' => 'i', 'I' => 'i', 'ı' => 'i', 'Ş' => 's', 'ş' => 's', 'Ç' => 'c', 'ç' => 'c', 'Ğ' => 'g', 'ğ' => 'g',
                            'Ü' => 'u', 'ü' => 'u', 'Ö' => 'o', 'ö' => 'o', 'Â' => 'a', 'â' => 'a', 'É' => 'e', 'é' => 'e']);
    return preg_replace('/[^a-z0-9]+/', '', strtolower($s));
}
function om_otel_anahtar($ad) {
    $a = om_anahtar(preg_replace('/\bresort\s*$/iu', '', trim(preg_replace('/\b(hotels?|otel)\b/iu', ' ', $ad))));
    if ($a === '') $a = om_anahtar($ad);
    $yazim = ['kimeresparkholidayvillaga' => 'kimerosparkholidayvillage', 'kimerosparkholidayvillaga' => 'kimerosparkholidayvillage']; // harf hataları
    return $yazim[$a] ?? $a;
}
/** "OTEL — BÖLGE" → [otel, bölge]; otel yazılmamışsa otel '' */
function om_ayir($s) {
    $s = trim(preg_replace('/\s+/u', ' ', (string)$s));
    $p = strrpos($s, '—');
    $ad = $p === false ? $s : trim(substr($s, 0, $p));
    $bolge = $p === false ? '' : trim(substr($s, $p + strlen('—')));
    if (in_array(om_anahtar($bolge), ['merkez', 'konum'], true)) { // "MANAVGAT — MERKEZ", "KUNDU KONUM — KONUM"
        $bolge = trim(preg_replace('/\s+(MERKEZ|KONUM)$/iu', '', $ad));
    }
    if (preg_match('/^[\d\s.\-]*$/', $ad)) $ad = ''; // boş ya da anlamsız rakam
    return [$ad, $bolge];
}
/** "MANAVGAT — MERKEZ", "SİDE KONUM — SİDE" gibi yalnız bölge yazılmış, otel yok */
function om_yalniz_bolge($ad, $bolge) {
    return $bolge !== '' && om_anahtar(trim(preg_replace('/\s+(MERKEZ|KONUM)$/iu', '', $ad))) === om_anahtar($bolge);
}
/** Bölge adının ekrandaki yazımı: sitedeki bölge adı, yoksa "İncekum" gibi */
function om_bolge_ad($s) {
    global $omBolgeAd;
    $k = om_anahtar($s);
    if (isset($omBolgeAd[$k])) return $omBolgeAd[$k];
    $kucuk = mb_strtolower(strtr($s, ['İ' => 'i', 'I' => 'ı']), 'UTF-8');
    $ilk = mb_substr($kucuk, 0, 1, 'UTF-8');
    return ($ilk === 'i' ? 'İ' : mb_strtoupper($ilk, 'UTF-8')) . mb_substr($kucuk, 1, null, 'UTF-8');
}
function om_telefon($t) {
    $t = preg_replace('/^00/', '', preg_replace('/\D+/', '', (string)$t));
    return strlen($t) >= 8 ? $t : '';
}
function om_sayi($n) { return number_format((int)$n, 0, ',', '.'); }
function om_tarih($t) { return $t ? date('d.m.Y', strtotime($t)) : '—'; }
/** Dizideki en sık yazım */
function om_en_sik($sayilar) { arsort($sayilar); return (string)key($sayilar); }

/* ------------------------------------------------------------------ */
/*  Veri (yalnız okuma) — tarih ve filtre kuralı rp_satirlar ile aynı    */
/* ------------------------------------------------------------------ */
$isler = [];
if ($tur !== 'ara') {
    $sql = "SELECT b.booking_number AS no, b.booking_direction AS yon, COALESCE(b.flight_date, DATE(b.created_at)) AS tarih,
                   b.customer_id, b.customer_name, b.customer_phone, b.hotel_address AS yer1, NULL AS yer2, d.title AS secilen,
                   COALESCE(b.adults, 0) + COALESCE(b.children, 0) AS yolcu
            FROM bookings b LEFT JOIN destinations d ON d.id = b.destination_id
            WHERE b.is_deleted = 0 AND b.booking_type = 'transfer' AND COALESCE(b.booking_status, '') <> 'cancelled'";
    $p = [];
    if ($tur === 'arrival') $sql .= " AND b.booking_direction = 'outbound'";
    if ($tur === 'depar')   $sql .= " AND b.booking_direction = 'return'";
    if ($from !== null) { $sql .= " AND COALESCE(b.flight_date, DATE(b.created_at)) BETWEEN ? AND ?"; $p = [$from, $to]; }
    $st = $db->prepare($sql);
    $st->execute($p);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $r['tip'] = $r['yon'] === 'return' ? 'depar' : 'arrival';
        $isler[] = $r;
    }
}
if ($tur === 'tumu' || $tur === 'ara') {
    try {
        $sql = "SELECT i.booking_number AS no, 'inter' AS yon, COALESCE(i.pickup_date, DATE(i.created_at)) AS tarih,
                       i.customer_id, i.customer_name, i.customer_phone, i.pickup_hotel_name AS yer1, i.destination_hotel_name AS yer2,
                       NULL AS secilen, COALESCE(i.adults, 0) + COALESCE(i.children, 0) AS yolcu
                FROM inter_hotel_transfers i WHERE i.is_deleted = 0 AND COALESCE(i.booking_status, '') <> 'cancelled'";
        $p = [];
        if ($from !== null) { $sql .= " AND COALESCE(i.pickup_date, DATE(i.created_at)) BETWEEN ? AND ?"; $p = [$from, $to]; }
        $st = $db->prepare($sql);
        $st->execute($p);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) { $r['tip'] = 'ara'; $isler[] = $r; }
    } catch (Exception $e) {
        // ara transfer tablosu yoksa rapor yine çalışır
    }
}
$bugunYazi = date('Y-m-d');
$toplamKayit = count($isler);
$isler = array_values(array_filter($isler, function ($r) use ($bugunYazi) { return (string)$r['tarih'] <= $bugunYazi; }));
$ileri = $toplamKayit - count($isler);
$tipSira = ['arrival' => 0, 'ara' => 1, 'depar' => 2];
usort($isler, function ($a, $b) use ($tipSira) {
    return strcmp((string)$a['tarih'], (string)$b['tarih']) ?: ($tipSira[$a['tip']] - $tipSira[$b['tip']]) ?: strcmp($a['no'], $b['no']);
});

// Bölge adları (sitedeki yazım) ve otel → bölge bilgisi (panel otel listesi + rezervasyonlardaki yazımlar)
$omBolgeAd = [];
foreach ($db->query("SELECT title FROM destinations")->fetchAll(PDO::FETCH_COLUMN) as $t) {
    $t = trim(preg_replace('/\s+transfer$/iu', '', (string)$t));
    if ($t !== '') $omBolgeAd[om_anahtar($t)] = $t;
}
$otelBolge = []; // otel anahtarı => [bölge => kaç kez]
foreach ($db->query("SELECT name, address FROM hotels WHERE COALESCE(address, '') <> ''")->fetchAll(PDO::FETCH_ASSOC) as $o) {
    list($ad, $b) = om_ayir($o['name'] . ' — ' . $o['address']);
    // Panel listesi rezervasyondaki yazımdan önce gelir
    if ($ad !== '' && $b !== '' && !om_yalniz_bolge($ad, $b)) $otelBolge[om_otel_anahtar($ad)][om_bolge_ad($b)] = 100000;
}
foreach ($isler as $r) {
    foreach ([$r['yer1'], $r['yer2']] as $y) {
        list($ad, $b) = om_ayir($y);
        if ($ad === '' || $b === '' || om_yalniz_bolge($ad, $b)) continue;
        $k = om_otel_anahtar($ad);
        $b = om_bolge_ad($b);
        $otelBolge[$k][$b] = ($otelBolge[$k][$b] ?? 0) + 1;
    }
}

/* ------------------------------------------------------------------ */
/*  Ciro: Genel raporla aynı satırlar ve aynı hesap, rezervasyon no ile  */
/* ------------------------------------------------------------------ */
$ciroSatir = array_values(array_filter(rp_satirlar($db, $from, $to, $tur), function ($r) use ($bugunYazi) { return (string)$r['tarih'] <= $bugunYazi; }));
$kurGerekli = rp_kur_gerekli($ciroSatir);
$kur = $kurGerekli ? rp_kurlar() : null;
if ($kurGerekli) rp_kur_gecmis_hazirla($db, rp_kur_gecmis_tarihler($ciroSatir));
$ciroIs = []; // rezervasyon no => rp_is_hesap sonucu
$kurYokN = 0;
foreach ($ciroSatir as $r) {
    $k = rp_kategori($r);
    if ($k === 'iptal') continue;
    $x = rp_is_hesap($r, $k, $kur);
    if ($x['kurYok']) $kurYokN++;
    $ciroIs[($r['tip'] === 'ara' ? 'a' : 'b') . $r['booking_number']] = $x;
}
unset($ciroSatir);
/** İşin cirosunu otel / bölge satırına ekler */
function om_ciro_ekle(&$hedef, $x) {
    if (!$x) return;
    foreach (['tahmini', 'net'] as $alan) {
        if ($x[$alan]) $hedef[$alan][$x[$alan][0]] = ($hedef[$alan][$x[$alan][0]] ?? 0.0) + $x[$alan][1];
    }
}
/** "1.500 € · 30.000 ₺" */
function om_ciro_yazi($tutarlar) {
    $t = array_filter($tutarlar, function ($v) { return abs($v) >= 0.005; });
    $p = [];
    foreach (rp_sirala_anahtar(array_keys($t)) as $pb) $p[] = rp_para($t[$pb], $pb);
    return $p ? implode(' · ', $p) : '—';
}
/** Sütun sıralaması için yaklaşık ₺ karşılığı (ekranda görünmez) */
function om_ciro_sira($tutarlar, $kurlar) {
    $t = 0.0;
    foreach ($tutarlar as $pb => $v) $t += $v * (float)($kurlar['kur'][$pb] ?? 1);
    return number_format($t, 2, '.', '');
}

/* ------------------------------------------------------------------ */
/*  Misafir birleştirme: aynı müşteri kaydı ya da aynı telefon          */
/* ------------------------------------------------------------------ */
$ust = [];
$bul = function ($x) use (&$ust) {
    if (!isset($ust[$x])) $ust[$x] = $x;
    while ($ust[$x] !== $x) $x = $ust[$x];
    return $x;
};
foreach ($isler as $i => $r) {
    $cid = (int)$r['customer_id'];
    $tel = om_telefon($r['customer_phone']);
    $an = [];
    if ($cid > 0) $an[] = 'c' . $cid;
    if ($tel !== '') $an[] = 't' . $tel;
    if (!$an) $an[] = 'a' . mb_strtolower(trim((string)$r['customer_name']), 'UTF-8');
    $isler[$i]['mk'] = $an[0];
    if (isset($an[1])) {
        $a = $bul($an[0]);
        $b = $bul($an[1]);
        if ($a !== $b) $ust[$b] = $a;
    }
}

/* ------------------------------------------------------------------ */
/*  Toplamlar                                                          */
/* ------------------------------------------------------------------ */
$otel = []; $bolge = []; $misafir = [];
$yolcuT = 0; $otelsiz = 0; $bolgesiz = 0;
foreach ($isler as $r) {
    $m = $bul($r['mk']);
    $yolcu = (int)$r['yolcu'];
    $yolcuT += $yolcu;
    $ciro = $ciroIs[($r['tip'] === 'ara' ? 'a' : 'b') . $r['no']] ?? null;
    if (!isset($misafir[$m])) $misafir[$m] = ['ad' => [], 'tel' => '', 'gelis' => 0, 'n' => 0, 'bolge' => [], 'otel' => [], 'son' => null, 'donusBekler' => false, 'gBolge' => []];
    $g = &$misafir[$m];

    // Yeni geliş mi?
    $fark = $g['son'] === null ? null : (int)round((strtotime($r['tarih']) - strtotime($g['son'])) / 86400);
    $ayni = $fark !== null && ($fark <= OM_GELIS_ARA || ($r['tip'] === 'depar' && $g['donusBekler'] && $fark <= OM_KONAKLAMA));
    if (!$ayni) { $g['gelis']++; $g['donusBekler'] = false; $g['gBolge'] = []; }
    if ($r['tip'] === 'arrival') $g['donusBekler'] = true;
    if ($r['tip'] === 'depar')   $g['donusBekler'] = false;
    $g['son'] = $r['tarih'];
    $g['n']++;
    $mad = trim(preg_replace('/\s+/u', ' ', (string)$r['customer_name']));
    $g['ad'][$mad] = ($g['ad'][$mad] ?? 0) + 1;
    if (trim((string)$r['customer_phone']) !== '') $g['tel'] = trim($r['customer_phone']);

    $isBolge = []; $isOtel = [];
    $yerler = $r['tip'] === 'ara' ? [$r['yer1'], $r['yer2']] : [$r['yer1']];
    foreach ($yerler as $y) {
        list($ad, $b) = om_ayir($y);
        $ok = $ad !== '' ? om_otel_anahtar($ad) : '';
        if (om_yalniz_bolge($ad, $b)) { $b = om_bolge_ad($b); $ok = 'bolge ' . om_anahtar($b); }
        elseif ($ok !== '' && isset($otelBolge[$ok])) $b = om_en_sik($otelBolge[$ok]);
        elseif ($b !== '') $b = om_bolge_ad($b);
        elseif (trim((string)$r['secilen']) !== '') $b = trim(preg_replace('/\s+transfer$/iu', '', $r['secilen']));
        if ($b !== '') $isBolge[$b] = true;
        if ($ok === '') continue;
        $isOtel[$ok] = [$ad, $b];
    }
    if (!$isOtel) $otelsiz++;
    if (!$isBolge) $bolgesiz++;
    foreach ($isOtel as $k => $o) {
        if (!isset($otel[$k])) $otel[$k] = ['ad' => [], 'bolge' => $o[1], 'n' => 0, 'yolcu' => 0, 'misafir' => [], 'son' => '', 'tahmini' => [], 'net' => []];
        om_ciro_ekle($otel[$k], $ciro);
        $otel[$k]['ad'][$o[0]] = ($otel[$k]['ad'][$o[0]] ?? 0) + 1;
        $otel[$k]['n']++;
        $otel[$k]['yolcu'] += $yolcu;
        $otel[$k]['misafir'][$m] = true;
        $otel[$k]['son'] = $r['tarih'];
        $g['otel'][$k] = ($g['otel'][$k] ?? 0) + 1;
    }
    foreach ($isBolge as $b => $_) {
        if (!isset($bolge[$b])) $bolge[$b] = ['n' => 0, 'yolcu' => 0, 'misafir' => [], 'otel' => [], 'son' => '', 'tahmini' => [], 'net' => []];
        om_ciro_ekle($bolge[$b], $ciro);
        $bolge[$b]['n']++;
        $bolge[$b]['yolcu'] += $yolcu;
        $bolge[$b]['misafir'][$m] = true;
        $bolge[$b]['son'] = $r['tarih'];
        foreach ($isOtel as $k => $o) if ($o[1] === $b) $bolge[$b]['otel'][$k] = true;
        if (!isset($g['gBolge'][$b])) { $g['gBolge'][$b] = true; $g['bolge'][$b] = ($g['bolge'][$b] ?? 0) + 1; } // bölgeye kaç gelişte gitti
    }
    unset($g);
}
foreach ($otel as $k => $o) {
    $ad = om_en_sik($o['ad']);
    $otel[$k]['ad'] = strpos((string)$k, 'bolge ') === 0 ? $o['bolge'] . ' (otel yazılmamış)' : $ad;
}
$tekrar = 0;
foreach ($misafir as $k => $g) {
    arsort($g['ad']);
    $adlar = array_keys($g['ad']);
    $misafir[$k]['ad'] = (string)$adlar[0];
    $misafir[$k]['diger'] = array_slice($adlar, 1, 3);
    arsort($misafir[$k]['bolge']);
    arsort($misafir[$k]['otel']);
    if ($g['gelis'] > 1) $tekrar++;
}
$cokSira = function ($a, $b) { return ($b['n'] - $a['n']) ?: ($b['yolcu'] - $a['yolcu']); };
uasort($otel, $cokSira);
uasort($bolge, $cokSira);
uasort($misafir, function ($a, $b) { return ($b['gelis'] - $a['gelis']) ?: ($b['n'] - $a['n']) ?: strcmp((string)$b['son'], (string)$a['son']); });
$toplam = count($isler);

/* ------------------------------------------------------------------ */
/*  Excel (CSV): üç liste alt alta                                      */
/* ------------------------------------------------------------------ */
if (($_GET['export'] ?? '') === 'csv') {
    $guvenli = function ($v) { // Excel formül enjeksiyonuna karşı (telefondaki + dahil)
        $v = (string)$v;
        return preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v;
    };
    $csvPb = []; // tablolarda geçen para birimleri
    foreach ($bolge + $otel as $o) foreach ($o['tahmini'] + $o['net'] as $pb => $_) $csvPb[$pb] = true;
    $csvPb = rp_sirala_anahtar(array_keys($csvPb));
    $ciroBas = [];
    foreach ($csvPb as $pb) { $ciroBas[] = 'Tahmini ciro ' . $pb; $ciroBas[] = 'Net ciro ' . $pb; }
    $ciroSut = function ($o) use ($csvPb) {
        $s = [];
        foreach ($csvPb as $pb) foreach (['tahmini', 'net'] as $alan) $s[] = isset($o[$alan][$pb]) ? number_format($o[$alan][$pb], 2, ',', '') : '';
        return $s;
    };
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="otel_misafir_' . ($from ?? 'tumu') . '_' . ($to ?? 'tumu') . '.csv"');
    header('Cache-Control: no-store');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['OTELLER'], ';');
    fputcsv($out, array_merge(['Otel', 'Bölge', 'Transfer', 'Yolcu', 'Misafir', 'Son transfer'], $ciroBas), ';');
    foreach ($otel as $o) fputcsv($out, array_merge([$guvenli($o['ad']), $guvenli($o['bolge']), $o['n'], $o['yolcu'], count($o['misafir']), om_tarih($o['son'])], $ciroSut($o)), ';');
    fputcsv($out, [''], ';');
    fputcsv($out, ['BÖLGELER'], ';');
    fputcsv($out, array_merge(['Bölge', 'Transfer', 'Yolcu', 'Misafir', 'Otel', 'Son transfer'], $ciroBas), ';');
    foreach ($bolge as $b => $o) fputcsv($out, array_merge([$guvenli($b), $o['n'], $o['yolcu'], count($o['misafir']), count($o['otel']), om_tarih($o['son'])], $ciroSut($o)), ';');
    fputcsv($out, [''], ';');
    fputcsv($out, ['MİSAFİRLER'], ';');
    fputcsv($out, ['Misafir', 'Telefon', 'Geliş', 'Transfer', 'Bölgeler', 'Oteller', 'Son transfer'], ';');
    foreach ($misafir as $g) {
        $ot = [];
        foreach ($g['otel'] as $k => $_) $ot[] = $otel[$k]['ad'];
        fputcsv($out, [$guvenli($g['ad']), $guvenli($g['tel']), $g['gelis'], $g['n'], $guvenli(implode(', ', array_keys($g['bolge']))), $guvenli(implode(', ', $ot)), om_tarih($g['son'])], ';');
    }
    fclose($out);
    exit;
}

/** İlk 10 sıralaması: ad + yatay çubuk + transfer sayısı */
function om_siralama($satirlar) {
    $enCok = $satirlar ? max(1, $satirlar[0]['n']) : 1;
    echo '<ol class="om-sira">';
    foreach ($satirlar as $i => $s) {
        echo '<li tabindex="0" data-ipucu="' . e($s['ipucu']) . '"><span class="om-no">' . ($i + 1) . '</span>'
           . '<div class="om-govde"><div class="om-ust"><span class="om-ad">' . e($s['ad']) . ($s['alt'] !== '' ? ' <small>' . e($s['alt']) . '</small>' : '') . '</span>'
           . '<b>' . e(om_sayi($s['n'])) . '</b></div>'
           . '<div class="om-ray"><div class="rp-r-mavi" style="width:' . number_format($s['n'] / $enCok * 100, 2, '.', '') . '%"></div></div>'
           . '<div class="om-ciro">Net ciro <b>' . e($s['ciro']) . '</b></div></div></li>';
    }
    echo '</ol>';
}
$ipucu = function ($ad, $o) use ($toplam) {
    return $ad . "\n" . om_sayi($o['n']) . ' transfer · %' . number_format($o['n'] * 100 / max(1, $toplam), 1, ',', '') . "\n"
         . om_sayi($o['yolcu']) . ' yolcu · ' . om_sayi(count($o['misafir'])) . " misafir\nTahmini ciro " . om_ciro_yazi($o['tahmini']) . "\nNet ciro " . om_ciro_yazi($o['net']) . "\nSon transfer " . om_tarih($o['son']);
};
$siraKur = $kur ?: rp_kurlar(); // yalnız ciro sütunlarının sıralaması için
$ilkOtel = [];
foreach (array_slice($otel, 0, 10, true) as $o) $ilkOtel[] = ['ad' => $o['ad'], 'alt' => $o['bolge'], 'n' => $o['n'], 'ciro' => om_ciro_yazi($o['net']), 'ipucu' => $ipucu($o['ad'], $o)];
$ilkBolge = [];
foreach (array_slice($bolge, 0, 10, true) as $b => $o) $ilkBolge[] = ['ad' => (string)$b, 'alt' => count($o['otel']) . ' otel', 'n' => $o['n'], 'ciro' => om_ciro_yazi($o['net']), 'ipucu' => $ipucu((string)$b, $o)];

$pageTitle = 'Raporlar › Otel & Misafir';
require_once __DIR__ . '/includes/header.php';
rp_stil();
rp_ust('misafir');
?>
<style>
    .om-sira { list-style: none; margin: 0; padding: 0; }
    .om-sira li { display: flex; gap: .75rem; align-items: center; padding: .45rem .35rem; border-radius: 8px; cursor: default; }
    .om-sira li:hover, .om-sira li:focus-visible { background: var(--hover-bg); outline: none; }
    .om-no { flex: 0 0 1.5rem; text-align: right; font-weight: 700; color: var(--text-muted); font-variant-numeric: tabular-nums; }
    .om-govde { flex: 1 1 0; min-width: 0; }
    .om-ust { display: flex; justify-content: space-between; align-items: baseline; gap: .75rem; }
    .om-ad { font-weight: 600; min-width: 0; overflow-wrap: anywhere; }
    .om-ad small { font-weight: 500; color: var(--text-muted); white-space: nowrap; }
    .om-ust b { font-variant-numeric: tabular-nums; }
    .om-ray { height: 8px; border-radius: 4px; background: var(--hover-bg); margin-top: .25rem; overflow: hidden; }
    .om-ray > div { height: 100%; border-radius: 4px; }
    .om-ciro { font-size: .78rem; color: var(--text-muted); margin-top: .2rem; font-variant-numeric: tabular-nums; }
    .om-ciro b { color: var(--text-base); font-weight: 600; }
    .om-tum { margin-top: 1rem; }
    .om-cip { display: inline-block; border: 1px solid var(--bs-border-color); border-radius: 999px; padding: .05rem .55rem; margin: .1rem .25rem .1rem 0; font-size: .8rem; }
    .om-alt { display: block; font-size: .75rem; color: var(--text-muted); font-weight: 400; }
    .om-tablo td.om-genis { white-space: normal; min-width: 11rem; }
</style>

<div class="rp-sayfa">

<div class="row row-cols-2 row-cols-lg-5 g-3 mb-4">
    <?php foreach ([
        ['Transfer', $toplam, om_sayi($yolcuT) . ' yolcu', 'bi-signpost-split', 'primary'],
        ['Otel', count($otel), 'farklı otel / adres', 'bi-building', 'info'],
        ['Bölge', count($bolge), 'farklı bölge', 'bi-geo-alt', 'success'],
        ['Misafir', count($misafir), 'farklı misafir', 'bi-people', 'secondary'],
        ['Tekrar gelen', $tekrar, 'birden fazla geliş', 'bi-arrow-repeat', 'warning'],
    ] as $kt): ?>
    <div class="col"><div class="card stat-card h-100"><div class="card-body"><div class="d-flex justify-content-between gap-2">
        <div>
            <div class="rp-label"><?= e($kt[0]) ?></div>
            <div class="rp-big" data-sayi="<?= e($kt[0]) ?>"><?= e(om_sayi($kt[1])) ?></div>
            <div class="rp-note"><?= e($kt[2]) ?></div>
        </div>
        <div class="stat-icon bg-<?= $kt[4] ?>-subtle text-<?= $kt[4] ?> d-none d-sm-flex"><i class="bi <?= $kt[3] ?>"></i></div>
    </div></div></div></div>
    <?php endforeach; ?>
</div>

<?php if (!$toplam): ?>
<div class="card table-card mb-4"><div class="card-body text-center text-body-secondary py-5">Bu aralıkta bugüne kadar yapılmış transfer yok.</div></div>
<?php else: ?>

<div class="row g-4 mb-4">
    <div class="col-12 col-xl-6"><div class="card rp-kart h-100"><div class="card-body">
        <h6 class="fw-bold mb-3"><i class="bi bi-building me-2"></i>En çok transfer yapılan oteller</h6>
        <?php om_siralama($ilkOtel); ?>
    </div></div></div>
    <div class="col-12 col-xl-6"><div class="card rp-kart h-100"><div class="card-body">
        <h6 class="fw-bold mb-3"><i class="bi bi-geo-alt me-2"></i>En çok transfer yapılan bölgeler</h6>
        <?php om_siralama($ilkBolge); ?>
    </div></div></div>
</div>

<div class="card rp-kart mb-4" id="omMisafir"><div class="card-body">
    <h6 class="fw-bold mb-1"><i class="bi bi-people me-2"></i>En çok gelen misafirler</h6>
    <div class="rp-note mb-3">Gidiş + dönüş = 1 geliş. Bölgenin yanındaki sayı, misafirin o bölgeye kaç kez geldiğidir.</div>
    <table class="table table-hover rp-table om-tablo mb-0 w-100" data-sira="1,2">
        <thead class="table-light"><tr><th>Misafir</th><th class="text-end">Geliş</th><th class="text-end">Transfer</th><th>Geldiği bölgeler</th><th>Otel</th><th>Son transfer</th></tr></thead>
        <tbody>
        <?php foreach ($misafir as $g): ?>
        <tr>
            <td class="fw-semibold"><?= e($g['ad']) ?><?php if ($g['diger']): ?><span class="om-alt">aynı kişi / telefon: <?= e(implode(', ', $g['diger'])) ?></span><?php endif; ?><?php if ($g['tel'] !== ''): ?><span class="om-alt"><?= e($g['tel']) ?></span><?php endif; ?></td>
            <td class="text-end fw-bold"><?= (int)$g['gelis'] ?></td>
            <td class="text-end"><?= (int)$g['n'] ?></td>
            <td class="om-genis"><?php foreach ($g['bolge'] as $b => $n): ?><span class="om-cip"><?= e($b) ?><?= $n > 1 ? ' <b>' . (int)$n . '</b>' : '' ?></span><?php endforeach; ?></td>
            <td class="om-genis"><?php $ot = []; foreach ($g['otel'] as $k => $_) $ot[] = $otel[$k]['ad']; echo e(implode(', ', $ot)); ?></td>
            <td data-order="<?= e($g['son']) ?>"><?= e(om_tarih($g['son'])) ?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div></div>

<div class="card rp-kart mb-4"><div class="card-body">
    <h6 class="fw-bold mb-3"><i class="bi bi-list-ul me-2"></i>Tam listeler</h6>
    <div class="rp-secenekler">
        <button type="button" class="btn btn-sm btn-outline-secondary" data-om-ac="omOteller" aria-expanded="false"><i class="bi bi-building me-1"></i>Tüm oteller (<?= count($otel) ?>)</button>
        <button type="button" class="btn btn-sm btn-outline-secondary" data-om-ac="omBolgeler" aria-expanded="false"><i class="bi bi-geo-alt me-1"></i>Tüm bölgeler (<?= count($bolge) ?>)</button>
    </div>
    <div class="om-tum" id="omOteller" hidden>
        <table class="table table-hover rp-table om-tablo mb-0 w-100" data-sira="2,3">
            <thead class="table-light"><tr><th>Otel</th><th>Bölge</th><th class="text-end">Transfer</th><th class="text-end">Yolcu</th><th class="text-end">Misafir</th><th class="text-end">Tahmini ciro</th><th class="text-end">Net ciro</th><th>Son transfer</th></tr></thead>
            <tbody>
            <?php foreach ($otel as $o): ?>
            <tr><td class="fw-semibold"><?= e($o['ad']) ?></td><td><?= e($o['bolge'] !== '' ? $o['bolge'] : '—') ?></td><td class="text-end fw-bold"><?= (int)$o['n'] ?></td><td class="text-end"><?= (int)$o['yolcu'] ?></td><td class="text-end"><?= count($o['misafir']) ?></td><td class="text-end om-genis" data-order="<?= om_ciro_sira($o['tahmini'], $siraKur) ?>"><?= e(om_ciro_yazi($o['tahmini'])) ?></td><td class="text-end om-genis rp-col-gercek" data-order="<?= om_ciro_sira($o['net'], $siraKur) ?>"><?= e(om_ciro_yazi($o['net'])) ?></td><td data-order="<?= e($o['son']) ?>"><?= e(om_tarih($o['son'])) ?></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <div class="om-tum" id="omBolgeler" hidden>
        <table class="table table-hover rp-table om-tablo mb-0 w-100" data-sira="1,2">
            <thead class="table-light"><tr><th>Bölge</th><th class="text-end">Transfer</th><th class="text-end">Yolcu</th><th class="text-end">Misafir</th><th class="text-end">Otel</th><th class="text-end">Tahmini ciro</th><th class="text-end">Net ciro</th><th>Son transfer</th></tr></thead>
            <tbody>
            <?php foreach ($bolge as $b => $o): ?>
            <tr><td class="fw-semibold"><?= e($b) ?></td><td class="text-end fw-bold"><?= (int)$o['n'] ?></td><td class="text-end"><?= (int)$o['yolcu'] ?></td><td class="text-end"><?= count($o['misafir']) ?></td><td class="text-end"><?= count($o['otel']) ?></td><td class="text-end om-genis" data-order="<?= om_ciro_sira($o['tahmini'], $siraKur) ?>"><?= e(om_ciro_yazi($o['tahmini'])) ?></td><td class="text-end om-genis rp-col-gercek" data-order="<?= om_ciro_sira($o['net'], $siraKur) ?>"><?= e(om_ciro_yazi($o['net'])) ?></td><td data-order="<?= e($o['son']) ?>"><?= e(om_tarih($o['son'])) ?></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <div class="rp-note mt-3">Tahmini ciro = işlerin bedeli. Net ciro = kendimiz yaptıklarımız + dışarıya verilenlerde bize kalan (pass); henüz "iş yapıldı" denmeyen işler net ciroya girmez. Para birimleri birbirine eklenmez. Ara transferde alınan ve bırakılan yer ayrı ayrı sayılır, cirosu ikisinde de görünür. İptal edilenler sayılmaz.<?php
        if ($ileri) echo ' İleri tarihli ' . (int)$ileri . ' transfer sayılmadı.';
        if ($otelsiz) echo ' ' . (int)$otelsiz . ' transferde otel yazılmamış.';
        if ($kurYokN) echo ' ' . (int)$kurYokN . ' işte döviz kuru alınamadı, net ciroya eklenmedi.';
        if ($bolgesiz) echo ' ' . (int)$bolgesiz . ' transferin bölgesi bulunamadı.'; ?></div>
</div></div>
<?php endif; ?>
</div>

<?php
$extraJs = rp_js() . <<<'JS'
<script>
$(function () {
    function kur(t) {
        if (!$.fn.DataTable || $.fn.DataTable.isDataTable(t)) return;
        var s = t.getAttribute('data-sira').split(',');
        $(t).DataTable({ order: [[+s[0], 'desc'], [+s[1], 'desc']], pageLength: 10 });
    }
    document.querySelectorAll('#omMisafir .om-tablo').forEach(kur);
    // Tam listeler: açılınca kurulur (gizliyken sütun genişliği ölçülemez)
    document.querySelectorAll('[data-om-ac]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var kutu = document.getElementById(btn.getAttribute('data-om-ac')), acik = kutu.hidden;
            document.querySelectorAll('[data-om-ac]').forEach(function (b) {
                document.getElementById(b.getAttribute('data-om-ac')).hidden = true;
                b.classList.remove('active');
                b.setAttribute('aria-expanded', 'false');
            });
            if (!acik) return;
            kutu.hidden = false;
            btn.classList.add('active');
            btn.setAttribute('aria-expanded', 'true');
            kur(kutu.querySelector('table'));
        });
    });
});
</script>
JS;
require_once __DIR__ . '/includes/footer.php';
