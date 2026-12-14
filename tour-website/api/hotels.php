<?php
/**
 * Otel önerileri — rezervasyon sihirbazındaki "Otel / Adres" alanı için (Sezer, 2026-12-14)
 *
 * Yalnız okuma, herkese açık: Admin > Oteller'deki AKTİF otellerin yalnız ADI gönderilir
 * (bölge, telefon, mesafe gönderilmez). Müşteri listeden seçerse alana otelin adı yazılır;
 * listede yoksa adresi eskisi gibi serbest yazar. Panel, bölgeyi otel adından bulur.
 * Gösterilmeyenler (Sezer): konum kayıtları ("… KONUM", "… MERKEZ", "… OTOGAR"),
 * yalnız bölge adı olan kayıtlar ("SİDE", "KEPEZ" …), otel olmayan yerler (aşağıdaki liste)
 * ve aynı otelin ikinci yazımı. İpucu: panelde otel olmayan bir yer adına "KONUM" yazılırsa sitede çıkmaz.
 * Çıktı: {"h":["OTEL ADI", ...]}
 */

require_once dirname(__DIR__) . '/config/config.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Robots-Tag: noindex');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    http_response_code(405);
    echo '{"h":[]}';
    exit;
}

if (function_exists('header_remove')) {
    header_remove('Pragma');
    header_remove('Expires');
}
header('Cache-Control: public, max-age=600');

/** Karşılaştırma anahtarı: Türkçe harf ve büyük/küçük harf farkı yok sayılır ("SİDE" = "Side") */
function sl_hotel_key($s) {
    $s = strtr((string)$s, [
        'İ' => 'i', 'I' => 'i', 'ı' => 'i', 'Ş' => 's', 'ş' => 's', 'Ğ' => 'g', 'ğ' => 'g',
        'Ü' => 'u', 'ü' => 'u', 'Ö' => 'o', 'ö' => 'o', 'Ç' => 'c', 'ç' => 'c',
    ]);
    $s = function_exists('mb_strtolower') ? mb_strtolower($s, 'UTF-8') : strtolower($s);
    return trim((string)preg_replace('/[^a-z0-9]+/', ' ', $s));
}

// Panelde otel olarak kayıtlı ama otel olmayan yerler (Sezer, 2026-12-14) — karşılaştırma anahtarıyla
$hidden = ['anadolu hastanesi' => 1, 'land of legends' => 1, 'manavgat tur' => 1];

$out = [];
try {
    $rows = getDB()->query("SELECT name, address FROM hotels WHERE is_active = 1 ORDER BY name ASC")->fetchAll();

    $regions = [];
    foreach ($rows as $r) {
        $rk = sl_hotel_key($r['address']);
        if ($rk !== '') $regions[$rk] = 1;
    }

    $seen = [];
    foreach ($rows as $r) {
        $n = trim((string)preg_replace('/\s+/u', ' ', (string)$r['name']));
        $k = sl_hotel_key($n);
        if ($n === '' || $k === '' || isset($seen[$k])) continue;
        if (preg_match('/(^| )(konum|merkez|otogar)( |$)/', $k)) continue; // konum kayıtları
        if (isset($regions[$k])) continue;                                 // yalnız bölge adı
        if (isset($hidden[$k])) continue;                                  // otel olmayan yer
        $seen[$k] = 1;
        $out[] = $n;
    }
} catch (Exception $e) {
    $out = [];
}

echo json_encode(['h' => $out], JSON_UNESCAPED_UNICODE);
