<?php
/**
 * Raporlar — ortak parçalar (reports.php + reports_drivers.php + reports_expenses.php + reports_guests.php)
 * Filtreler, veri sorgusu (yalnız okuma), biçimlendirme, sayfa üstü, stil ve JS.
 *
 * Kurallar (Sezer, 2026-11-21):
 *  - TAHMİNİ CİRO = sisteme girilen işlerin bedeli (total_price), her iş kendi para biriminde (potansiyel kazanç;
 *    iptal edilen ve silinenler hariç; onay bekleyen site rezervasyonları dahil).
 *  - Durumlar: Dışarıya verildi = is_outsourced 1 (aynı iş "iş yapıldı" da işaretli olabilir, BİR KEZ sayılır)
 *              Kendimiz yaptık  = is_completed 1 ve dışarıya verilmemiş · Bekleyen = ikisi de değil
 *  - NET CİRO = kendimiz yaptığımız işlerin bedelinin tamamı + dışarıya verilen işlerde PASS.
 *  - PARTNER HAKEDİŞİ = işi dışarıya verdiğimiz tutar (İş Durumu'ndaki "Verilen Tutar", outsource_price).
 *  - PASS = iş bedeli − partner hakedişi (bize kalan). Örnek: 40 € iş, dışarıya 30 € → hakediş 30 €, pass 10 €.
 *    Verilen Tutar girilmemişse düşülecek tutar yok (pass = iş bedeli) ve "Kontrol edilmesi gerekenler"de listelenir.
 *  - Hakediş farklı para biriminde girildiyse (ör. € iş, ₺ hakediş; Sezer, 2026-12-14) pass İŞİN PARA BİRİMİNDE
 *    hesaplanır ve o para biriminin net cirosuna eklenir: 40 € iş, partnere 1.500 ₺, o gün 1 € = 55 ₺ →
 *    40 × 55 = 2.200 ₺ − 1.500 ₺ = 700 ₺ → 700 / 55 ≈ 12,73 € → pass 13 € (tam birime yuvarlanır), hakediş ≈ 27 €.
 *    Kur: işin tarihindeki TCMB döviz alışı (rp_kur_is). Kur alınamazsa o işlerin pass'ı hesaplanmaz, sayfada uyarı çıkar.
 *    Partnere ödenecek gerçek tutar (1.500 ₺) Partnerler listesinde, işlem listesinde ve Excel'de girildiği gibi görünür.
 *  - Para birimleri birbirine eklenmez (kur yalnız yukarıdaki pass hesabında kullanılır).
 *  - Tarih = transferin tarihi (Arrival/Depar: uçuş tarihi, Ara transfer: alış tarihi; boşsa kayıt tarihi).
 *  - Gidiş-dönüş rezervasyon 2 kayıttır (her yön kendi tutarıyla), rezervasyon ekranındaki gibi.
 *  - Şoför: booking_drivers tablosundaki atama (bir işe bir şoför).
 */

if (!defined('RAPOR_SAYFASI')) { // yalnız rapor sayfalarından (girişli + admin) çağrılır
    http_response_code(403);
    exit;
}

/* ------------------------------------------------------------------ */
/*  Filtreler                                                          */
/* ------------------------------------------------------------------ */
// Dönemler (Sezer, 2026-12-15: yalnız bu dördü kalsın; "Bu ay (bugüne kadar)", "Geçen ay", "Son 3 ay", "Geçen yıl"
// kaldırıldı). Varsayılan: Bu ay (ayın tamamı). Eski bağlantılardaki kaldırılan dönemler de varsayılana düşer.
$presets = [
    'bu_ay'     => 'Bu ay',
    'bu_yil'    => 'Bu yıl',
    'tumu'      => 'Tüm zamanlar',
    'ozel'      => 'Özel aralık',
];
$turler = [
    'tumu'    => 'Tüm transferler',
    'arrival' => 'Arrival',
    'depar'   => 'Depar',
    'ara'     => 'Ara Transfer',
];

$donem = isset($_GET['donem']) && is_string($_GET['donem']) && isset($presets[$_GET['donem']]) ? $_GET['donem'] : 'bu_ay';
$tur   = isset($_GET['tur']) && is_string($_GET['tur']) && isset($turler[$_GET['tur']]) ? $_GET['tur'] : 'tumu';

function rp_tarih_gecerli($s) {
    if (!is_string($s) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $s, $m)) return false;
    return checkdate((int)$m[2], (int)$m[3], (int)$m[1]);
}
/** gg.aa.yyyy (Türkiye) yazılmışsa yyyy-aa-gg'ye çevirir; diğerlerini olduğu gibi bırakır */
function rp_tarih_normal($s) {
    if (is_string($s) && preg_match('/^\s*(\d{1,2})[.\/-](\d{1,2})[.\/-](\d{4})\s*$/', $s, $m)) {
        return sprintf('%04d-%02d-%02d', (int)$m[3], (int)$m[2], (int)$m[1]);
    }
    return is_string($s) ? trim($s) : '';
}

$bugun = new DateTime('today');
$from = null;
$to = null;
switch ($donem) {
    case 'bu_yil':
        $from = $bugun->format('Y') . '-01-01';
        $to   = $bugun->format('Y') . '-12-31';
        break;
    case 'tumu':
        break;
    case 'ozel':
        $f = rp_tarih_normal($_GET['bas'] ?? '');
        $t = rp_tarih_normal($_GET['bit'] ?? '');
        if (rp_tarih_gecerli($f) && rp_tarih_gecerli($t)) {
            $from = $f;
            $to = $t;
            if ($from > $to) { $tmp = $from; $from = $to; $to = $tmp; }
            break;
        }
        $donem = 'bu_ay'; // geçersiz tarih → varsayılan
        // no break
    default: // bu_ay: ayın 1'i – ayın son günü (ayın tamamı)
        $from = (new DateTime('first day of this month'))->format('Y-m-d');
        $to   = (new DateTime('last day of this month'))->format('Y-m-d');
}

/* ------------------------------------------------------------------ */
/*  Veri (yalnız okuma)                                                */
/* ------------------------------------------------------------------ */
function rp_satirlar($db, $from, $to, $tur) {
    $rows = [];
    $soforSec = "sd.driver_id AS sofor_id,
                 NULLIF(TRIM(CONCAT(COALESCE(dr.name, ''), ' ', COALESCE(dr.surname, ''))), '') AS sofor,
                 dr.plate AS plaka";

    if ($tur !== 'ara') {
        $sql = "
            SELECT b.booking_number, b.booking_direction AS yon, b.booking_status, b.customer_name,
                   COALESCE(b.flight_date, DATE(b.created_at)) AS tarih,
                   b.total_price, b.currency, b.is_completed, b.is_outsourced,
                   b.outsource_price, b.outsource_currency,
                   COALESCE(NULLIF(TRIM(p.name), ''), NULLIF(TRIM(b.outsource_name), '')) AS partner,
                   d.title AS guzergah,
                   TRIM(CONCAT(COALESCE(v.brand, ''), ' ', COALESCE(v.model, ''))) AS arac,
                   $soforSec
            FROM bookings b
            LEFT JOIN outsource_partners p ON p.id = b.outsource_partner_id
            LEFT JOIN destinations d ON d.id = b.destination_id
            LEFT JOIN vehicles v ON v.id = b.vehicle_id
            LEFT JOIN (SELECT booking_id, MIN(driver_id) AS driver_id FROM booking_drivers
                       WHERE booking_id IS NOT NULL GROUP BY booking_id) sd ON sd.booking_id = b.id
            LEFT JOIN drivers dr ON dr.id = sd.driver_id
            WHERE b.is_deleted = 0 AND b.booking_type = 'transfer'";
        $params = [];
        if ($tur === 'arrival') $sql .= " AND b.booking_direction = 'outbound'";
        if ($tur === 'depar')   $sql .= " AND b.booking_direction = 'return'";
        if ($from !== null) {
            $sql .= " AND COALESCE(b.flight_date, DATE(b.created_at)) BETWEEN ? AND ?";
            $params[] = $from;
            $params[] = $to;
        }
        $st = $db->prepare($sql);
        $st->execute($params);
        foreach ($st->fetchAll() as $r) {
            $r['tip'] = $r['yon'] === 'return' ? 'depar' : 'arrival';
            $rows[] = $r;
        }
    }

    if ($tur === 'tumu' || $tur === 'ara') {
        try {
            $sql = "
                SELECT i.booking_number, 'inter' AS yon, i.booking_status, i.customer_name,
                       COALESCE(i.pickup_date, DATE(i.created_at)) AS tarih,
                       i.total_price, i.currency, i.is_completed, i.is_outsourced,
                       i.outsource_price, i.outsource_currency,
                       COALESCE(NULLIF(TRIM(p.name), ''), NULLIF(TRIM(i.outsource_name), '')) AS partner,
                       CONCAT_WS(' → ', NULLIF(i.pickup_hotel_name, ''), NULLIF(i.destination_hotel_name, '')) AS guzergah,
                       TRIM(CONCAT(COALESCE(v.brand, ''), ' ', COALESCE(v.model, ''))) AS arac,
                       $soforSec
                FROM inter_hotel_transfers i
                LEFT JOIN outsource_partners p ON p.id = i.outsource_partner_id
                LEFT JOIN vehicles v ON v.id = i.vehicle_id
                LEFT JOIN (SELECT inter_transfer_id, MIN(driver_id) AS driver_id FROM booking_drivers
                           WHERE inter_transfer_id IS NOT NULL GROUP BY inter_transfer_id) sd ON sd.inter_transfer_id = i.id
                LEFT JOIN drivers dr ON dr.id = sd.driver_id
                WHERE i.is_deleted = 0";
            $params = [];
            if ($from !== null) {
                $sql .= " AND COALESCE(i.pickup_date, DATE(i.created_at)) BETWEEN ? AND ?";
                $params[] = $from;
                $params[] = $to;
            }
            $st = $db->prepare($sql);
            $st->execute($params);
            foreach ($st->fetchAll() as $r) {
                $r['tip'] = 'ara';
                $rows[] = $r;
            }
        } catch (Exception $e) {
            // ara transfer tablosu yoksa rapor yine çalışır
        }
    }

    rp_kendi_partner_uygula($db, $rows);
    usort($rows, function ($a, $b) {
        return strcmp((string)$a['tarih'], (string)$b['tarih']);
    });
    return $rows;
}

/*
 * Kendi şoförümüz olan "partnerler" (Sezer, 2026-12-14): Yusuf Oğuz bizim şoförümüz; iş ona "dışarıya verildi" diye
 * girilse de raporda KENDİMİZ YAPTIK sayılır: işin bedeli bir kez net ciroya girer (pass / hakediş yok). Şoför
 * atanmamışsa Şoförler raporunda adı aynı olan şoförün işi olur (başka şoför atanmışsa o kalır; ciro iki kez sayılmaz).
 * Rezervasyon kaydı değişmez; yalnız rapor böyle sayar. Yeni isim eklemek için listeye yazmak yeterli.
 */
$RP_KENDI_PARTNERLER = ['Yusuf Oğuz'];

function rp_ad_normal($s) {
    $s = trim((string)$s);
    $s = function_exists('mb_strtolower') ? mb_strtolower($s, 'UTF-8') : strtolower($s);
    return preg_replace('/\s+/u', ' ', $s);
}
function rp_kendi_partner_uygula($db, array &$rows) {
    global $RP_KENDI_PARTNERLER;
    $liste = array_map('rp_ad_normal', $RP_KENDI_PARTNERLER);
    $soforAd = null; // normal ad => şoför (yalnız gerekirse bir kez okunur)
    foreach ($rows as &$r) {
        if ((int)$r['is_outsourced'] !== 1 || !in_array(rp_ad_normal($r['partner'] ?? ''), $liste, true)) continue;
        $r['kendi_partner'] = trim((string)$r['partner']);
        $r['is_outsourced'] = 0;
        $r['is_completed'] = 1;
        $r['outsource_price'] = null;
        $r['outsource_currency'] = null;
        $r['partner'] = null;
        if ((int)($r['sofor_id'] ?? 0) === 0) {
            if ($soforAd === null) {
                $soforAd = [];
                foreach (rp_soforler($db) as $s) $soforAd[rp_ad_normal($s['ad'])] = $s;
            }
            $s = $soforAd[rp_ad_normal($r['kendi_partner'])] ?? null;
            if ($s) {
                $r['sofor_id'] = (int)$s['id'];
                $r['sofor'] = $s['ad'];
                $r['plaka'] = $s['plate'];
            }
        }
    }
    unset($r);
}

function rp_soforler($db) {
    try {
        return $db->query("SELECT id, TRIM(CONCAT(COALESCE(name, ''), ' ', COALESCE(surname, ''))) AS ad, plate
                           FROM drivers ORDER BY name, surname")->fetchAll();
    } catch (Exception $e) {
        return [];
    }
}

/* ------------------------------------------------------------------ */
/*  Sınıflandırma + biçim                                              */
/* ------------------------------------------------------------------ */
function rp_kategori($r) {
    if (($r['booking_status'] ?? '') === 'cancelled') return 'iptal';
    if ((int)$r['is_outsourced'] === 1) return 'disari';
    if ((int)$r['is_completed'] === 1 || ($r['booking_status'] ?? '') === 'completed') return 'yapildi';
    return 'bekleyen';
}
function rp_pb($c) {
    $c = strtoupper(trim((string)$c));
    return $c !== '' ? $c : '—';
}
/**
 * İşin tutarları:
 *  bedel / pb = işin bedeli (total_price, currency) → tahmini ciro
 *  hk / hpb   = dışarıya verildiyse partner hakedişi (outsource_price, outsource_currency; boşsa işin para birimi)
 */
function rp_is($r, $k) {
    $o = ['bedel' => max(0, (float)$r['total_price']), 'pb' => rp_pb($r['currency']), 'hk' => 0.0, 'hpb' => ''];
    if ($k === 'disari') {
        $o['hk'] = max(0, (float)$r['outsource_price']);
        $o['hpb'] = rp_pb(trim((string)($r['outsource_currency'] ?? '')) !== '' ? $r['outsource_currency'] : $r['currency']);
    }
    return $o;
}

/* ------------------------------------------------------------------ */
/*  Döviz kuru — yalnız hakedişi farklı para biriminde girilen işlerin  */
/*  pass hesabı için. Kaynak: TCMB günlük kurlar (döviz alış).          */
/*  Sezer ileride sabit kur verirse rp_kurlar() başında kullanılır.     */
/* ------------------------------------------------------------------ */
define('RP_KUR_URL', 'https://www.tcmb.gov.tr/kurlar/today.xml');

/** TCMB today.xml → ['kur' => ['TRY' => 1, 'EUR' => .., 'USD' => .., 'GBP' => ..] (1 birim = x ₺), 'tarih' => 'gg.aa.yyyy', 'kaynak' => ..] ya da null */
function rp_kur_ayristir($xml) {
    if (!is_string($xml) || $xml === '' || !function_exists('simplexml_load_string')) return null;
    $eski = libxml_use_internal_errors(true);
    $x = simplexml_load_string($xml, 'SimpleXMLElement', LIBXML_NONET);
    libxml_clear_errors();
    libxml_use_internal_errors($eski);
    if ($x === false || !isset($x->Currency)) return null;
    $kur = ['TRY' => 1.0];
    foreach ($x->Currency as $c) {
        $kod = strtoupper((string)$c['Kod']);
        if (!in_array($kod, ['EUR', 'USD', 'GBP'], true)) continue;
        $birim = max(1, (int)$c->Unit);
        $deger = (float)str_replace(',', '.', (string)$c->ForexBuying);
        if ($deger > 0) $kur[$kod] = $deger / $birim;
    }
    if (count($kur) < 4) return null; // EUR, USD, GBP üçü de gelmeli
    $tarih = (string)$x['Tarih'];
    return ['kur' => $kur, 'tarih' => preg_match('/^\d{2}\.\d{2}\.\d{4}$/', $tarih) ? $tarih : '', 'kaynak' => 'TCMB döviz alış'];
}
function rp_kur_cek($url) {
    $govde = false;
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 12, // TCMB bazen 9-10 sn'de cevap veriyor
            CURLOPT_FOLLOWLOCATION => false, CURLOPT_USERAGENT => 'Mozilla/5.0',
        ]);
        $govde = curl_exec($ch);
        if ((int)curl_getinfo($ch, CURLINFO_HTTP_CODE) !== 200) $govde = false;
        curl_close($ch);
    } elseif (ini_get('allow_url_fopen')) {
        $govde = @file_get_contents($url, false, stream_context_create(['http' => ['timeout' => 12]]));
    }
    return $govde === false ? null : rp_kur_ayristir($govde);
}
/** Son alınan kurun saklandığı geçici dosya (sunucunun geçici klasörü; veritabanına yazılmaz, deploy'dan etkilenmez) */
function rp_kur_dosya() {
    return rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'sunline_rapor_kur_' . substr(md5(__DIR__), 0, 8) . '.json';
}
function rp_kur_gecerli($k) {
    if (!is_array($k) || !isset($k['kur']) || !is_array($k['kur'])) return false;
    foreach (['EUR', 'USD', 'GBP'] as $pb) {
        if (!isset($k['kur'][$pb]) || !is_numeric($k['kur'][$pb]) || $k['kur'][$pb] <= 0) return false;
    }
    return isset($k['tarih'], $k['kaynak']) && is_string($k['tarih']) && is_string($k['kaynak']);
}
/**
 * Güncel kurlar.
 * 1) Önce veritabanı (rapor_tcmb_kur): beklenen son bültenin kuru oradaysa TCMB'ye hiç sorulmaz, sayfa beklemez
 *    (Sezer, 2026-12-19: "Raporlar ilk açılışta 2-3 tıklamada açılıyor" — TCMB 3-10 sn'de cevap veriyordu).
 *    Tabloyu saatte bir cron/kur_guncelle.php doldurur.
 * 2) Yoksa (cron çalışmıyor / resmî tatil) eski yol: TCMB en fazla saatte bir sorulur; son alınan kur geçici dosyada
 *    saklanır (tüm oturumlar ortak) ve tabloya da yazılır. TCMB cevap vermezse son alınan kur kullanılır
 *    ('eski' => true; tarihi sayfada yazar), hiç alınmamışsa null.
 *    Başarısız denemeden sonra o oturumda 5 dk yeniden denenmez (her sayfa beklemesin).
 */
function rp_kurlar() {
    static $kur = false;
    if ($kur !== false) return $kur;
    $dbKur = rp_kur_db_son();
    if ($dbKur) return $kur = $dbKur;
    $dosya = rp_kur_dosya();
    $sakli = null;
    if (is_file($dosya)) {
        $j = json_decode((string)@file_get_contents($dosya), true);
        if (is_array($j) && isset($j['zaman']) && rp_kur_gecerli($j['veri'] ?? null)) $sakli = $j;
    }
    $simdi = time();
    if ($sakli && $simdi - (int)$sakli['zaman'] < 3600) return $kur = $sakli['veri'];
    if ($simdi - (int)($_SESSION['rp_kur_deneme'] ?? 0) >= 300) {
        $yeni = rp_kur_cek(RP_KUR_URL);
        if ($yeni) {
            @file_put_contents($dosya, json_encode(['zaman' => $simdi, 'veri' => $yeni]), LOCK_EX);
            try { rp_kur_kaydet(getDB(), $yeni); } catch (Throwable $e) { error_log('[rapor kur] ' . $e->getMessage()); }
            unset($_SESSION['rp_kur_deneme']);
            return $kur = $yeni;
        }
        if (session_status() === PHP_SESSION_ACTIVE) $_SESSION['rp_kur_deneme'] = $simdi;
    }
    return $kur = $sakli ? $sakli['veri'] + ['eski' => true] : null;
}

/**
 * TCMB'nin şu ana kadar yayınlamış olması beklenen son bülten günü (Y-m-d): iş günü 17:00'den sonra bugün, yoksa
 * önceki iş günü (bülten 15:30'da çıkar, cron saatte bir alır). Tabloda "yayın yok" (var_mi = 0) yazılı günler
 * (resmî tatil; cron işaretler) atlanır. Bugün tatilse bilinemez → o akşam eski yol (TCMB'ye sor) çalışır.
 */
function rp_kur_beklenen_yayin($db, $simdi = 'now') {
    $g = new DateTime($simdi);
    if ((int)$g->format('N') > 5 || (int)$g->format('Hi') < 1700) $g->modify('-1 day');
    $st = $db->prepare("SELECT yayin_tarihi FROM rapor_tcmb_kur WHERE var_mi = 0 AND yayin_tarihi BETWEEN ? AND ?");
    $st->execute([(clone $g)->modify('-20 days')->format('Y-m-d'), $g->format('Y-m-d')]);
    $tatil = array_flip($st->fetchAll(PDO::FETCH_COLUMN));
    for ($i = 0; $i < 20 && ((int)$g->format('N') >= 6 || isset($tatil[$g->format('Y-m-d')])); $i++) $g->modify('-1 day');
    return $g->format('Y-m-d');
}

/**
 * Veritabanındaki son bültenin kuru — beklenen son bülten ise (yoksa null → rp_kurlar eski yoldan TCMB'ye sorar).
 * Biçim rp_kur_ayristir ile aynı ('yayin' anahtarı YOK: güncel kur, işin günündeki kurlardan ayrı sayılır).
 */
function rp_kur_db_son() {
    try {
        $db = getDB();
        if (!rp_kur_tablo($db)) return null;
        $s = $db->query("SELECT yayin_tarihi, var_mi, eur, usd, gbp FROM rapor_tcmb_kur WHERE var_mi = 1 ORDER BY yayin_tarihi DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
        if (!$s || (string)$s['yayin_tarihi'] < rp_kur_beklenen_yayin($db)) return null;
        $k = rp_kur_satirdan($s);
        unset($k['yayin']);
        return rp_kur_gecerli($k) ? $k : null;
    } catch (Throwable $e) {
        error_log('[rapor kur] ' . $e->getMessage());
        return null;
    }
}

/**
 * today.xml'den gelen kuru bülten gününe yazar (yayınlanmış kur değişmez: INSERT IGNORE).
 * Döner: yeni eklenen gün (Y-m-d) ya da ''.
 */
function rp_kur_kaydet($db, $k) {
    if (!rp_kur_gecerli($k) || !preg_match('/^(\d{2})\.(\d{2})\.(\d{4})$/', $k['tarih'], $m)) return '';
    if (!checkdate((int)$m[2], (int)$m[1], (int)$m[3])) return '';
    $gun = $m[3] . '-' . $m[2] . '-' . $m[1];
    if ($gun > date('Y-m-d') || !rp_kur_tablo($db)) return '';
    $st = $db->prepare("INSERT IGNORE INTO rapor_tcmb_kur (yayin_tarihi, var_mi, eur, usd, gbp, created_at) VALUES (?, 1, ?, ?, ?, ?)");
    $st->execute([$gun, $k['kur']['EUR'], $k['kur']['USD'], $k['kur']['GBP'], date('Y-m-d H:i:s')]);
    return $st->rowCount() > 0 ? $gun : '';
}

/**
 * cron/kur_guncelle.php (saatte bir): son bülten (today.xml) + son 40 günde tabloda olmayan iş günleri (TCMB arşivi)
 * yazılır; böylece Raporlar sayfası TCMB'yi beklemez. Bugün eksik sayılmaz (bülten 15:30'da çıkar; öncesinde 404
 * "yayın yok" diye yazılmasın). Yalnız rapor_tcmb_kur tablosuna yazar.
 * Döner: günlüğe yazılacak satır ('' = yeni bir şey yok, günlük şişmesin).
 */
function rp_kur_cron($db) {
    if (!rp_kur_tablo($db)) return 'HATA rapor_tcmb_kur tablosu hazırlanamadı';
    $not = [];
    $k = rp_kur_cek(RP_KUR_URL);
    if (!$k) {
        $not[] = 'HATA TCMB today.xml alınamadı';
    } else {
        $g = rp_kur_kaydet($db, $k);
        if ($g !== '') $not[] = 'yeni bülten ' . $g;
    }
    $bugun = date('Y-m-d');
    $bas = (new DateTime('today'))->modify('-40 days');
    $st = $db->prepare("SELECT yayin_tarihi FROM rapor_tcmb_kur WHERE yayin_tarihi >= ?");
    $st->execute([$bas->format('Y-m-d')]);
    $var = array_flip($st->fetchAll(PDO::FETCH_COLUMN));
    $eksik = [];
    for ($g = clone $bas; $g->format('Y-m-d') < $bugun; $g->modify('+1 day')) {
        if ((int)$g->format('N') >= 6) continue; // hafta sonu yayın yok
        if (!isset($var[$g->format('Y-m-d')])) $eksik[] = $g->format('Y-m-d');
    }
    if ($eksik) {
        $ekle = $db->prepare("INSERT IGNORE INTO rapor_tcmb_kur (yayin_tarihi, var_mi, eur, usd, gbp, created_at) VALUES (?, ?, ?, ?, ?, ?)");
        $simdi = date('Y-m-d H:i:s');
        $sonuc = rp_kur_arsiv_cek($eksik, microtime(true) + 60);
        $eklenen = [];
        $yok = [];
        $alinan = 0;
        foreach ($sonuc as $gun => $kk) {
            if ($kk === null) continue; // ulaşılamadı: sonraki saat yeniden denenir
            $alinan++;
            $ekle->execute([$gun, $kk ? 1 : 0, $kk ? $kk['kur']['EUR'] : null, $kk ? $kk['kur']['USD'] : null, $kk ? $kk['kur']['GBP'] : null, $simdi]);
            if ($ekle->rowCount() > 0) {
                if ($kk) $eklenen[] = $gun;
                else $yok[] = $gun;
            }
        }
        $kalan = count($eksik) - $alinan;
        if ($eklenen) $not[] = 'arşivden ' . count($eklenen) . ' gün (' . implode(', ', $eklenen) . ')';
        if ($yok) $not[] = 'yayın yok (tatil): ' . implode(', ', $yok);
        if ($kalan > 0) $not[] = 'HATA ' . $kalan . ' gün alınamadı';
    }
    return implode(' · ', $not);
}
/** Kur gerekiyor mu: hakedişi işin para biriminden farklı girilmiş dışarı işi var mı */
function rp_kur_gerekli($rows) {
    return (bool)rp_kur_gecmis_tarihler($rows, true);
}

/* ------------------------------------------------------------------ */
/*  İşin tarihindeki kur (Sezer, 2026-12-14): hakedişi başka para       */
/*  biriminde girilen iş, transferin tarihindeki TCMB döviz alış kuruyla */
/*  çevrilir. O gün kur yayınlanmadıysa (hafta sonu / tatil) önceki      */
/*  yayın günü. Bugünkü ve ileri tarihli işlerde güncel kur (rp_kurlar). */
/*  Geçmiş kurlar değişmez: rapor_tcmb_kur tablosunda saklanır. 2026     */
/*  yılı hazır gelir (tcmb_kur_arsiv.json); yeni günler gerekince TCMB'den*/
/*  çekilir (sayfa başına en fazla ~8 sn, aynı anda 8 istek).            */
/* ------------------------------------------------------------------ */
define('RP_KUR_ARSIV_URL', 'https://www.tcmb.gov.tr/kurlar/%s/%s.xml'); // YYYYMM, DDMMYYYY
$rpKurGecmis = [];   // işin tarihi (Y-m-d) => kur (rp_kur_ayristir biçimi + 'yayin')

/**
 * Kurla çevrilecek işlerin tarihleri. $hepsi = true: bugün / ileri tarihliler dahil (yalnız "gerekli mi" sorusu için).
 * Döner: tarih listesi (tekrarsız).
 */
function rp_kur_gecmis_tarihler($rows, $hepsi = false) {
    $bugun = date('Y-m-d');
    $t = [];
    foreach ($rows as $r) {
        $k = rp_kategori($r);
        if ($k !== 'disari') continue;
        $is = rp_is($r, $k);
        if ($is['hk'] <= 0 || $is['hpb'] === $is['pb']) continue;
        $tarih = (string)($r['tarih'] ?? '');
        if ($hepsi) return [$tarih !== '' ? $tarih : $bugun];
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $tarih) && $tarih < $bugun) $t[$tarih] = true;
    }
    return array_keys($t);
}

function rp_kur_tablo($db) {
    static $durum = null;
    if ($durum !== null) return $durum;
    try {
        $db->exec("CREATE TABLE IF NOT EXISTS rapor_tcmb_kur (
            yayin_tarihi DATE NOT NULL,
            var_mi TINYINT(1) NOT NULL,
            eur DECIMAL(14,6) NULL,
            usd DECIMAL(14,6) NULL,
            gbp DECIMAL(14,6) NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (yayin_tarihi)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        // Hazır arşiv (2026): tabloda eksikse bir kez yüklenir. Biçim: {"2026-01-02":[EUR,USD,GBP], "2026-01-01":0 (yayın yok)}
        $dosya = __DIR__ . '/tcmb_kur_arsiv.json';
        $arsiv = is_file($dosya) ? json_decode((string)file_get_contents($dosya), true) : null;
        if (is_array($arsiv) && $arsiv && (int)$db->query("SELECT COUNT(*) FROM rapor_tcmb_kur")->fetchColumn() < count($arsiv)) {
            $st = $db->prepare("INSERT IGNORE INTO rapor_tcmb_kur (yayin_tarihi, var_mi, eur, usd, gbp, created_at) VALUES (?, ?, ?, ?, ?, ?)");
            $simdi = date('Y-m-d H:i:s');
            $db->beginTransaction();
            foreach ($arsiv as $g => $v) {
                if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$g)) continue;
                $var = is_array($v) && count($v) === 3;
                $st->execute([$g, $var ? 1 : 0, $var ? $v[0] : null, $var ? $v[1] : null, $var ? $v[2] : null, $simdi]);
            }
            $db->commit();
        }
        return $durum = true;
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('[rapor kur] ' . $e->getMessage());
        return $durum = false;
    }
}

function rp_kur_satirdan($s) {
    return ['kur' => ['TRY' => 1.0, 'EUR' => (float)$s['eur'], 'USD' => (float)$s['usd'], 'GBP' => (float)$s['gbp']],
            'tarih' => date('d.m.Y', strtotime($s['yayin_tarihi'])), 'kaynak' => 'TCMB döviz alış', 'yayin' => $s['yayin_tarihi']];
}

/**
 * TCMB arşivinden yayın günlerinin kurlarını aynı anda (en çok 8) çeker.
 * Döner: [yayın günü => kur dizisi | false (o gün yayın yok, 404) | null (ulaşılamadı)]
 */
function rp_kur_arsiv_cek(array $gunler, $sonZaman) {
    $sonuc = [];
    if (!$gunler || !function_exists('curl_multi_init')) return $sonuc;
    $mh = curl_multi_init();
    $kuyruk = array_values($gunler);
    $aktif = [];
    $anahtar = function ($ch) { return is_resource($ch) ? (int)$ch : spl_object_id($ch); };
    while (($kuyruk || $aktif) && microtime(true) < $sonZaman) {
        while ($kuyruk && count($aktif) < 8) {
            $g = array_shift($kuyruk);
            $d = new DateTime($g);
            $ch = curl_init(sprintf(RP_KUR_ARSIV_URL, $d->format('Ym'), $d->format('dmY')));
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 10,
                                    CURLOPT_FOLLOWLOCATION => false, CURLOPT_USERAGENT => 'Mozilla/5.0']);
            curl_multi_add_handle($mh, $ch);
            $aktif[$anahtar($ch)] = [$ch, $g];
        }
        do { $durum = curl_multi_exec($mh, $calisan); } while ($durum === CURLM_CALL_MULTI_PERFORM);
        while ($bilgi = curl_multi_info_read($mh)) {
            $ch = $bilgi['handle'];
            $a = $anahtar($ch);
            $g = $aktif[$a][1];
            $kod = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            if ($bilgi['result'] === CURLE_OK && $kod === 200) {
                $sonuc[$g] = rp_kur_ayristir(curl_multi_getcontent($ch)) ?: null;
            } elseif ($bilgi['result'] === CURLE_OK && $kod === 404) {
                $sonuc[$g] = false;
            } else {
                $sonuc[$g] = null;
            }
            curl_multi_remove_handle($mh, $ch);
            curl_close($ch);
            unset($aktif[$a]);
        }
        if ($aktif && curl_multi_select($mh, 0.5) === -1) usleep(100000);
    }
    foreach ($aktif as $a) { curl_multi_remove_handle($mh, $a[0]); curl_close($a[0]); }
    curl_multi_close($mh);
    return $sonuc;
}

/** İşlerin tarihlerindeki kurları hazırlar ($rpKurGecmis). Alınamayan tarihlerde rp_kur_is() güncel kura düşer. */
function rp_kur_gecmis_hazirla($db, array $tarihler) {
    global $rpKurGecmis;
    $rpKurGecmis = [];
    if (!$tarihler || !rp_kur_tablo($db)) return;
    sort($tarihler);
    $onbellek = [];
    $st = $db->prepare("SELECT yayin_tarihi, var_mi, eur, usd, gbp FROM rapor_tcmb_kur WHERE yayin_tarihi BETWEEN ? AND ?");
    $st->execute([(new DateTime($tarihler[0]))->modify('-15 days')->format('Y-m-d'), end($tarihler)]);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $s) $onbellek[$s['yayin_tarihi']] = $s;

    $sonZaman = microtime(true) + 8;
    $ulasilamayan = [];
    $kalan = $tarihler;
    $ekle = $db->prepare("INSERT IGNORE INTO rapor_tcmb_kur (yayin_tarihi, var_mi, eur, usd, gbp, created_at) VALUES (?, ?, ?, ?, ?, ?)");
    for ($tur = 0; $tur < 8 && $kalan; $tur++) {
        $istek = [];
        $sonraki = [];
        foreach ($kalan as $t) {
            $g = new DateTime($t);
            $bulunan = null;
            $eksik = null;
            for ($i = 0; $i < 15; $i++, $g->modify('-1 day')) {
                $gun = $g->format('Y-m-d');
                if ((int)$g->format('N') >= 6) continue; // hafta sonu yayın yok
                if (isset($onbellek[$gun])) {
                    if ((int)$onbellek[$gun]['var_mi'] === 1) { $bulunan = $gun; break; }
                    continue; // tatil: bir önceki gün
                }
                $eksik = $gun;
                break;
            }
            if ($bulunan !== null) {
                $rpKurGecmis[$t] = rp_kur_satirdan($onbellek[$bulunan]);
            } elseif ($eksik !== null && !isset($ulasilamayan[$eksik])) {
                $istek[$eksik] = true;
                $sonraki[] = $t;
            }
        }
        $kalan = $sonraki;
        if (!$istek || microtime(true) >= $sonZaman) break;
        $simdi = date('Y-m-d H:i:s');
        foreach (rp_kur_arsiv_cek(array_keys($istek), $sonZaman) as $gun => $k) {
            if ($k === null) { $ulasilamayan[$gun] = true; continue; }
            $satir = ['yayin_tarihi' => $gun, 'var_mi' => $k ? 1 : 0,
                      'eur' => $k ? $k['kur']['EUR'] : null, 'usd' => $k ? $k['kur']['USD'] : null, 'gbp' => $k ? $k['kur']['GBP'] : null];
            try { $ekle->execute([$gun, $satir['var_mi'], $satir['eur'], $satir['usd'], $satir['gbp'], $simdi]); } catch (Throwable $e) {}
            $onbellek[$gun] = $satir;
        }
        foreach ($istek as $gun => $_) {
            if (!isset($onbellek[$gun])) $ulasilamayan[$gun] = true; // süre doldu ya da cevap yok
        }
    }
}

/** Bu iş için kullanılacak kur: işin tarihindeki (hazırlandıysa), yoksa güncel */
function rp_kur_is($tarih, $kurBugun) {
    global $rpKurGecmis;
    $tarih = (string)$tarih;
    if ($tarih !== '' && $tarih < date('Y-m-d') && isset($rpKurGecmis[$tarih])) return $rpKurGecmis[$tarih];
    return $kurBugun;
}
/** Tutarı bir para biriminden diğerine çevirir (₺ üzerinden); kur yoksa null */
function rp_cevir($tutar, $kaynak, $hedef, $kur) {
    if ($kaynak === $hedef) return $tutar;
    if (!$kur || empty($kur['kur'][$kaynak]) || empty($kur['kur'][$hedef])) return null;
    return $tutar * $kur['kur'][$kaynak] / $kur['kur'][$hedef];
}
function rp_kur_yazi($kur, $pb) { // "1 € = 49,1234 ₺"
    global $pbSem;
    return '1 ' . ($pbSem[$pb] ?? $pb) . ' = ' . number_format($kur['kur'][$pb], 4, ',', '.') . ' ₺';
}

/**
 * Bir işin rapora girişi (Sezer, 2026-11-21; başka para biriminde hakediş: 2026-12-14). Hepsi İŞİN para biriminde:
 *  tahmini = [pb, bedel] (iptal hariç hepsi)
 *  net     = [pb, tutar] | null  — kendimiz yaptık: bedel; dışarıya verildi: pass; bekleyen: null
 *  hakedis = [pb, tutar] | null  — partnere giden, işin para biriminde (Verilen Tutar başka para birimindeyse kurla çevrilmiş)
 *  pass    = [pb, tutar] | null  — dışarıya verildi: bedel − hakediş
 *  verilen = [hpb, hk]   | null  — Verilen Tutar, girildiği para biriminde (partnere ödenecek gerçek tutar)
 *  cevrim  = [hk, hpb, işin para birimindeki hakediş, pb] | null — kurla çevrildiyse
 *  cevrimKur = kullanılan kur (işin tarihindeki ya da güncel) | null
 *  kurBugunle = true → işin tarihi geçmişte ama o günün kuru alınamadı, güncel kur kullanıldı
 *  kurYok  = true → hakediş farklı para biriminde ama kur yok; pass hesaplanmadı
 * Örnek: 40 € iş, partnere 1.500 ₺, 1 € = 55 ₺ → 40 − 1.500 / 55 = 12,73 → pass 13 €, hakediş 27 € (40 − 13).
 */
function rp_is_hesap($r, $k, $kur) {
    $is = rp_is($r, $k);
    $o = ['k' => $k, 'bedel' => $is['bedel'], 'pb' => $is['pb'], 'hk' => $is['hk'], 'hpb' => $is['hpb'],
          'tahmini' => [$is['pb'], $is['bedel']], 'net' => null, 'hakedis' => null, 'pass' => null, 'verilen' => null,
          'cevrim' => null, 'cevrimKur' => null, 'kurBugunle' => false, 'kurYok' => false];
    if ($k === 'disari' && $is['hk'] > 0 && $is['hpb'] !== $is['pb']) {
        $kurIs = rp_kur_is($r['tarih'] ?? '', $kur);
        $o['kurBugunle'] = $kurIs === $kur && (string)($r['tarih'] ?? '') !== '' && (string)$r['tarih'] < date('Y-m-d');
        $kur = $kurIs;
    }
    if ($k === 'yapildi') {
        $o['net'] = [$is['pb'], $is['bedel']];
    } elseif ($k === 'disari') {
        if ($is['hk'] <= 0) {
            $o['pass'] = [$is['pb'], $is['bedel']]; // Verilen Tutar girilmemiş: düşülecek tutar yok
        } else {
            $o['verilen'] = [$is['hpb'], $is['hk']];
            if ($is['hpb'] === $is['pb']) {
                $o['hakedis'] = [$is['pb'], $is['hk']];
                $o['pass'] = [$is['pb'], $is['bedel'] - $is['hk']];
            } else {
                $hkIs = rp_cevir($is['hk'], $is['hpb'], $is['pb'], $kur);
                if ($hkIs === null) {
                    $o['kurYok'] = true;
                } else {
                    // Pass tam birime yuvarlanır (Sezer, 2026-12-14: "küsuratlı görünmesin"); hakediş = bedel − pass,
                    // böylece her işte bedel = hakediş + pass birebir tutar (özet, liste ve Excel toplamları aynı).
                    $pass = round($is['bedel'] - $hkIs);
                    $o['hakedis'] = [$is['pb'], $is['bedel'] - $pass];
                    $o['pass'] = [$is['pb'], $pass];
                    $o['cevrim'] = [$is['hk'], $is['hpb'], $is['bedel'] - $pass, $is['pb']];
                    $o['cevrimKur'] = $kur;
                }
            }
        }
        $o['net'] = $o['pass'];
    }
    return $o;
}
/** Kurla çevrilen işin kur yazısı: "1 € = 55,2974 ₺ (TCMB döviz alış 20.11.2026)" */
function rp_cevrim_kur_yazi($x) {
    global $pbSem;
    if (!$x['cevrim'] || !$x['cevrimKur']) return '';
    $ck = $x['cevrimKur'];
    $pb = $x['cevrim'][3];
    $hpb = $x['cevrim'][1];
    return '1 ' . ($pbSem[$pb] ?? $pb) . ' = ' . number_format($ck['kur'][$pb] / $ck['kur'][$hpb], 4, ',', '.') . ' ' . ($pbSem[$hpb] ?? $hpb)
         . ' (' . $ck['kaynak'] . ($ck['tarih'] !== '' ? ' ' . $ck['tarih'] : '') . ($x['kurBugunle'] ? '; işin günündeki kur henüz alınamadı' : '') . ')';
}

function rp_bos_alan() {
    $b = ['n' => 0, 't' => 0.0];
    return ['tahmini' => $b, 'net' => $b, 'hakedis' => $b, 'pass' => $b];
}
function rp_alan_ekle(&$set, $alan, $t) {
    if (!is_array($set)) $set = rp_bos_alan();
    $set[$alan]['n']++;
    $set[$alan]['t'] += $t;
}

/* ------------------------------------------------------------------ */
/*  Kontrol edilmesi gerekenler: sayfadaki sayılar ve Excel listesi     */
/*  aynı kuraldan (rp_kontrol_sorunlari).                              */
/* ------------------------------------------------------------------ */
$RP_KONTROL = [ // anahtar => [simge, başlık, ne yapılmalı]
    'fiyatsiz'     => ['bi-currency-exchange', 'Tutarı 0 olan transfer', 'Ciroya 0 olarak girdi; rezervasyondan fiyatı girin.'],
    'verilenEksik' => ['bi-receipt', 'Dışarıya verilmiş, Verilen Tutar girilmemiş', 'Hakediş düşülemedi, pass\'a işin bedelinin tamamı girdi; İş Durumu\'ndan Verilen Tutar\'ı girin.'],
    'passEksi'     => ['bi-exclamation-triangle', 'Pass eksi çıkan iş (zarar)', 'Verilen Tutar iş bedelinden fazla. Gerçek zararsa sorun yok; değilse tutar ya da para birimi yanlış girilmiş olabilir (ör. ₺ yerine €).'],
    'partnerYok'   => ['bi-person-x', 'Dışarıya verilmiş, partner seçilmemiş', 'Partnerler listesinde "(Partner girilmemiş)" olarak görünür.'],
    'tarihSupheli' => ['bi-calendar-x', 'Tarihi şüpheli iş', 'Transfer tarihi bir yıldan daha ileride ya da çok eski; yazım hatası ya da deneme kaydı olabilir.'],
];
/** Transfer tarihi bir yıldan ileride ya da 2020'den eski mi (ör. 2323 yazılmış) */
function rp_tarih_supheli($tarih) {
    $tarih = (string)$tarih;
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tarih)) return false;
    return $tarih > date('Y-m-d', strtotime('+1 year')) || $tarih < '2020-01-01';
}
/** Bir işin kontrol sorunları (RP_KONTROL anahtarları); $r = rp_satirlar satırı, $x = rp_is_hesap sonucu */
function rp_kontrol_sorunlari($r, $k, $x) {
    $s = [];
    if ($x['bedel'] <= 0) $s[] = 'fiyatsiz';
    if ($k === 'disari' && $x['hk'] <= 0) $s[] = 'verilenEksik';
    if ($x['pass'] && $x['pass'][1] <= -0.005) $s[] = 'passEksi';
    if ($k === 'disari' && trim((string)$r['partner']) === '') $s[] = 'partnerYok';
    if (rp_tarih_supheli($r['tarih'] ?? '')) $s[] = 'tarihSupheli';
    return $s;
}

/*
 * "Kontrol edildi" işaretleri (Sezer, 2026-12-15: "kontrol edildi gibi bir buton ekle, sürekli uyarı vermesine gerek yok").
 * Bir sorun başlığında "Kontrol edildi" → o an listelenen işler (sorun + rezervasyon no) rapor_kontrol_onay tablosuna yazılır;
 * kartta ve Excel listesinde artık görünmez. Sonradan aynı sorunla gelen YENİ işler yine görünür. "Tekrar göster" işaretleri
 * kaldırır. Rezervasyon kaydı da rapor rakamları da değişmez; yalnız uyarı gizlenir. Tablo ilk işaretlemede kurulur.
 */
function rp_onay_tablo($db) {
    try {
        $db->exec("CREATE TABLE IF NOT EXISTS rapor_kontrol_onay (
            sorun VARCHAR(20) NOT NULL,
            booking_number VARCHAR(50) NOT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (sorun, booking_number)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        return true;
    } catch (Throwable $e) {
        error_log('[rapor onay] ' . $e->getMessage());
        return false;
    }
}
/** İşaretler: [sorun => [rezervasyon no => true]]. Tablo yoksa (henüz hiç işaretlenmedi) boş. */
function rp_onaylar($db) {
    $o = [];
    try {
        foreach ($db->query("SELECT sorun, booking_number FROM rapor_kontrol_onay")->fetchAll(PDO::FETCH_ASSOC) as $s) {
            $o[$s['sorun']][$s['booking_number']] = true;
        }
    } catch (Throwable $e) {
        return [];
    }
    return $o;
}
/** İşaretle ($ekle = true) ya da işareti kaldır. $nolar = [sorun => [rezervasyon no, ...]]. Döner: etkilenen iş sayısı | false */
function rp_onay_yaz($db, array $nolar, $ekle) {
    global $RP_KONTROL;
    if ($ekle && !rp_onay_tablo($db)) return false;
    $n = 0;
    try {
        $db->beginTransaction();
        $st = $ekle
            ? $db->prepare("INSERT IGNORE INTO rapor_kontrol_onay (sorun, booking_number, created_at) VALUES (?, ?, ?)")
            : $db->prepare("DELETE FROM rapor_kontrol_onay WHERE sorun = ? AND booking_number = ?");
        $simdi = date('Y-m-d H:i:s');
        foreach ($nolar as $sorun => $liste) {
            if (!isset($RP_KONTROL[$sorun])) continue;
            foreach (array_unique($liste) as $no) {
                $no = (string)$no;
                if ($no === '') continue;
                $st->execute($ekle ? [$sorun, $no, $simdi] : [$sorun, $no]);
                $n += $st->rowCount();
            }
        }
        $db->commit();
        return $n;
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('[rapor onay] ' . $e->getMessage());
        return false;
    }
}

/** Kontrol listesi Excel'i (CSV): sorunlu her iş bir satır, düzeltmek için gereken bilgilerle. header.php'den ÖNCE çağrılır.
 *  "Kontrol edildi" işaretli olanlar ($onay) listeye girmez (kartla aynı). */
function rp_kontrol_csv_gonder($rows, $kur, $onay = []) {
    global $from, $to;
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="kontrol_listesi_' . ($from ?? 'tumu') . '_' . ($to ?? 'tumu') . '.csv"');
    header('Cache-Control: no-store');
    $out = fopen('php://output', 'w');
    rp_kontrol_csv_yaz($out, $rows, $kur, $onay);
    fclose($out);
    exit;
}
function rp_kontrol_csv_yaz($out, $rows, $kur, $onay = []) {
    global $RP_KONTROL, $tipAd, $katAd;
    $guvenli = function ($v) { $v = (string)$v; return preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v; };
    $sayi = function ($v) { return $v === null || $v === '' ? '' : number_format((float)$v, 2, ',', ''); };
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Sorun', 'Ne yapılmalı', 'Tarih', 'Rezervasyon No', 'Tür', 'Durum', 'Müşteri', 'Güzergah', 'Şoför', 'İşin bedeli', 'Para Birimi', 'Partner', 'Verilen tutar', 'Verilen PB', 'Pass'], ';');
    $satirlar = [];
    foreach ($rows as $r) {
        $k = rp_kategori($r);
        if ($k === 'iptal') continue;
        $x = rp_is_hesap($r, $k, $kur);
        foreach (rp_kontrol_sorunlari($r, $k, $x) as $sorun) {
            if (isset($onay[$sorun][(string)$r['booking_number']])) continue; // kontrol edildi işaretli
            $satirlar[] = [$sorun, $r, $k, $x];
        }
    }
    $sira = array_flip(array_keys($RP_KONTROL));
    usort($satirlar, function ($a, $b) use ($sira) { return ($sira[$a[0]] <=> $sira[$b[0]]) ?: strcmp((string)$a[1]['tarih'], (string)$b[1]['tarih']); });
    foreach ($satirlar as list($sorun, $r, $k, $x)) {
        fputcsv($out, [
            $RP_KONTROL[$sorun][1], $RP_KONTROL[$sorun][2],
            $r['tarih'] ? date('d.m.Y', strtotime($r['tarih'])) : '',
            $guvenli($r['booking_number']), $tipAd[$r['tip']], $katAd[$k], $guvenli($r['customer_name']), $guvenli($r['guzergah']),
            $guvenli($r['sofor'] ?? ''), $sayi($r['total_price']), rp_pb($r['currency']),
            $k === 'disari' ? $guvenli($r['partner']) : '',
            $x['verilen'] ? $sayi($x['verilen'][1]) : '', $x['verilen'] ? $x['verilen'][0] : '',
            $x['pass'] ? $sayi($x['pass'][1]) . ' ' . $x['pass'][0] : '',
        ], ';');
    }
}

/**
 * Genel rapor hesabı (yalnız okuma). Her iş kendi para biriminde sayılır (pass ve hakediş dahil).
 * Döner: say, ozet[pb], kart[pb] (yapildi / bekleyen), aylar[pb][ym], tipler[pb][tip],
 * partner[ad] (n, verilen[hpb] = girildiği para biriminde, pass[pb], passN), isler[pb][] (işlem listesi), kontrol sayıları.
 * $onay = rp_onaylar(): "kontrol edildi" işaretli işler kontrol sayılarına / kontrolNo'ya girmez, kontrolGizli'ye girer.
 */
function rp_genel_hesapla($rows, $kur, $onay = []) {
    $h = ['say' => ['yapildi' => 0, 'disari' => 0, 'bekleyen' => 0, 'iptal' => 0],
          'ozet' => [], 'aylar' => [], 'tipler' => [], 'partner' => [], 'isler' => [],
          'fiyatsiz' => 0, 'verilenEksik' => 0, 'passEksi' => 0, 'partnerYok' => 0, 'tarihSupheli' => 0, 'cevrilen' => 0, 'kurYok' => 0,
          'kurBugunle' => 0, 'kurTarihli' => 0, 'kart' => [],
          'kontrolNo' => ['fiyatsiz' => [], 'verilenEksik' => [], 'passEksi' => [], 'partnerYok' => [], 'tarihSupheli' => []], // düzeltilecek işlerin rezervasyon kodları
          'kontrolGizli' => []]; // "kontrol edildi" işaretli olanlar: sorun => [rezervasyon no, ...]
    $kartBos = ['yapildi' => ['n' => 0, 't' => 0.0], 'bekleyen' => ['n' => 0, 't' => 0.0]];
    foreach ($rows as $r) {
        $k = rp_kategori($r);
        $h['say'][$k]++;
        if ($k === 'iptal') continue;

        $x = rp_is_hesap($r, $k, $kur);
        foreach (rp_kontrol_sorunlari($r, $k, $x) as $sorun) {
            $no = (string)$r['booking_number'];
            if (isset($onay[$sorun][$no])) { $h['kontrolGizli'][$sorun][] = $no; continue; }
            $h[$sorun]++;
            $h['kontrolNo'][$sorun][] = $no;
        }
        if (!isset($h['kart'][$x['pb']])) $h['kart'][$x['pb']] = $kartBos;
        if ($k === 'yapildi' || $k === 'bekleyen') {
            $h['kart'][$x['pb']][$k]['n']++;
            $h['kart'][$x['pb']][$k]['t'] += $x['bedel'];
        }
        $ym = $r['tarih'] ? substr($r['tarih'], 0, 7) : '0000-00';
        $tip = $r['tip'];

        $girisler = ['tahmini' => $x['tahmini'], 'net' => $x['net'], 'hakedis' => $x['hakedis'], 'pass' => $x['pass']];
        foreach ($girisler as $alan => $g) {
            if (!$g) continue;
            rp_alan_ekle($h['ozet'][$g[0]], $alan, $g[1]);
            rp_alan_ekle($h['aylar'][$g[0]][$ym], $alan, $g[1]);
            rp_alan_ekle($h['tipler'][$g[0]][$tip], $alan, $g[1]);
        }

        $pad = '';
        if ($k === 'disari') {
            if ($x['kurYok']) $h['kurYok']++;
            if ($x['cevrim']) {
                $h['cevrilen']++;
                if ($x['kurBugunle']) $h['kurBugunle']++;
                elseif (!empty($x['cevrimKur']['yayin'])) $h['kurTarihli']++;
            }
            $pad = trim((string)$r['partner']);
            if ($pad === '') $pad = '(Partner girilmemiş)';
            // Partnerler: kime kaç iş verildi; verilen tutar girildiği para biriminde, pass işin para biriminde
            if (!isset($h['partner'][$pad])) $h['partner'][$pad] = ['n' => 0, 'verilen' => [], 'pass' => [], 'passN' => 0];
            $h['partner'][$pad]['n']++;
            if ($x['verilen']) $h['partner'][$pad]['verilen'][$x['verilen'][0]] = ($h['partner'][$pad]['verilen'][$x['verilen'][0]] ?? 0.0) + $x['verilen'][1];
            if ($x['pass']) {
                $h['partner'][$pad]['pass'][$x['pass'][0]] = ($h['partner'][$pad]['pass'][$x['pass'][0]] ?? 0.0) + $x['pass'][1];
                $h['partner'][$pad]['passN']++;
            }
        }

        // İşlem listesi: her iş bir kez, kendi para biriminin dökümünde
        $h['isler'][$x['pb']][] = $x + ['ek' => false, 'tarih' => $r['tarih'], 'no' => $r['booking_number'], 'tip' => $tip,
                                        'musteri' => $r['customer_name'], 'guzergah' => $r['guzergah'], 'partner' => $pad];
    }
    return $h;
}
function rp_sirala_anahtar($keys) {
    $sira = ['EUR' => 1, 'TRY' => 2, 'USD' => 3, 'GBP' => 4];
    usort($keys, function ($a, $b) use ($sira) {
        return (($sira[$a] ?? 9) <=> ($sira[$b] ?? 9)) ?: strcmp($a, $b);
    });
    return $keys;
}
function rp_para($tutar, $pb) {
    $sem = ['EUR' => '€', 'TRY' => '₺', 'USD' => '$', 'GBP' => '£'];
    if (abs($tutar) < 0.005) $tutar = 0.0; // "-0" yazmasın
    $ond = abs($tutar - round($tutar)) < 0.005 ? 0 : 2;
    return number_format($tutar, $ond, ',', '.') . ' ' . ($sem[$pb] ?? $pb);
}
function rp_birlesik(...$bloklar) {
    $o = ['n' => 0, 't' => 0.0];
    foreach ($bloklar as $b) { $o['n'] += $b['n']; $o['t'] += $b['t']; }
    return $o;
}
/** Tek para birimli hücre: tutar (iş yoksa —; eksi tutar kırmızı) */
function rp_tutar($blok, $pb) {
    if ($blok['n'] === 0) return '<span class="text-body-secondary">—</span>';
    $yazi = e(rp_para($blok['t'], $pb));
    return $blok['t'] <= -0.005 ? '<span class="text-danger">' . $yazi . '</span>' : $yazi;
}
function rp_ay_ad($ym) {
    if ($ym === '0000-00') return 'Tarihsiz';
    $ad = ['01' => 'Ocak', '02' => 'Şubat', '03' => 'Mart', '04' => 'Nisan', '05' => 'Mayıs', '06' => 'Haziran',
           '07' => 'Temmuz', '08' => 'Ağustos', '09' => 'Eylül', '10' => 'Ekim', '11' => 'Kasım', '12' => 'Aralık'];
    return ($ad[substr($ym, 5, 2)] ?? '') . ' ' . substr($ym, 0, 4);
}

$pbAd = ['EUR' => 'Euro', 'TRY' => 'Türk Lirası', 'USD' => 'Dolar', 'GBP' => 'Sterlin'];
$pbSem = ['EUR' => '€', 'TRY' => '₺', 'USD' => '$', 'GBP' => '£'];
$tipAd = ['arrival' => 'Arrival', 'depar' => 'Depar', 'ara' => 'Ara Transfer'];
$katAd = ['yapildi' => 'Kendimiz yaptık', 'disari' => 'Dışarıya verildi', 'bekleyen' => 'Bekleyen', 'iptal' => 'İptal'];
$katRenk = ['yapildi' => 'success', 'disari' => 'info', 'bekleyen' => 'warning', 'iptal' => 'secondary'];

/** Filtre adres parçası (sekme ve CSV bağlantıları için) */
function rp_filtre_qs($ek = []) {
    global $donem, $from, $to, $tur;
    return http_build_query(array_filter(array_merge([
        'donem' => $donem,
        'bas'   => $donem === 'ozel' ? $from : null,
        'bit'   => $donem === 'ozel' ? $to : null,
        'tur'   => $tur !== 'tumu' ? $tur : null,
    ], $ek)));
}
function rp_aralik_yazi() {
    global $from, $to;
    return $from === null ? 'Tüm zamanlar' : date('d.m.Y', strtotime($from)) . ' – ' . date('d.m.Y', strtotime($to));
}

/* ------------------------------------------------------------------ */
/*  Excel (CSV) — header.php'den ÖNCE çağrılır                          */
/* ------------------------------------------------------------------ */
function rp_csv_gonder($rows, $dosyaOnEk) {
    global $from, $to, $tipAd, $katAd;
    $guvenli = function ($v) { // Excel formül enjeksiyonuna karşı (=, +, -, @ ile başlayan metin)
        $v = (string)$v;
        return preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v;
    };
    $sayi = function ($v) { return $v === null || $v === '' ? '' : number_format((float)$v, 2, ',', ''); };
    $ad = $dosyaOnEk . '_' . ($from ?? 'tumu') . '_' . ($to ?? 'tumu') . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $ad . '"');
    header('Cache-Control: no-store');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // Excel UTF-8 tanısın
    $kurGerekli = rp_kur_gerekli($rows);
    $kur = $kurGerekli ? rp_kurlar() : null;
    if ($kurGerekli) rp_kur_gecmis_hazirla(getDB(), rp_kur_gecmis_tarihler($rows)); // işin tarihindeki kur
    fputcsv($out, ['Tarih', 'Rezervasyon No', 'Tür', 'Durum', 'Müşteri', 'Güzergah', 'Araç', 'Şoför', 'İşin bedeli (tahmini ciro)', 'Para Birimi', 'Partner', 'Verilen tutar (partnere)', 'Verilen PB', 'Partner hakedişi (işin para biriminde)', 'Pass', 'Pass PB', 'Net ciro', 'Net PB', 'Not'], ';');
    foreach ($rows as $r) {
        $k = rp_kategori($r);
        $x = rp_is_hesap($r, $k, $kur);
        $not = '';
        if ($k === 'iptal') {
            $not = 'İptal — hesaba katılmadı';
        } elseif (!empty($r['kendi_partner'])) {
            $not = 'Dışarıya verildi girilmiş, partner: ' . $r['kendi_partner'] . ' (kendi şoförümüz) → kendimiz yaptık';
        } elseif ($k === 'bekleyen') {
            $not = 'Bekliyor — net ciroya girmedi';
        } elseif ($k === 'disari' && $x['hk'] <= 0) {
            $not = 'Verilen Tutar girilmemiş — hakediş düşülmedi';
        } elseif ($x['kurYok']) {
            $not = 'Kur alınamadı — pass hesaplanmadı';
        } elseif ($x['cevrim']) {
            // Pass = 40 EUR − 1500 TRY ÷ 55,2974 = 12,87 → 13 EUR (işin para biriminde, tam birime yuvarlanır)
            $ck = $x['cevrimKur'];
            $kurD = $ck['kur'][$x['pb']] / $ck['kur'][$x['hpb']];
            $not = 'Pass = ' . $sayi($x['bedel']) . ' ' . $x['pb'] . ' − ' . $sayi($x['hk']) . ' ' . $x['hpb'] . ' ÷ ' . number_format($kurD, 4, ',', '')
                 . ' = ' . $sayi($x['bedel'] - $x['hk'] / $kurD) . ' → ' . $sayi($x['pass'][1]) . ' ' . $x['pb']
                 . ' (' . $ck['kaynak'] . ($ck['tarih'] !== '' ? ' ' . $ck['tarih'] : '') . ($x['kurBugunle'] ? ', işin günündeki kur alınamadı' : '') . ')';
        }
        fputcsv($out, [
            $r['tarih'] ? date('d.m.Y', strtotime($r['tarih'])) : '',
            $guvenli($r['booking_number']),
            $tipAd[$r['tip']],
            $katAd[$k],
            $guvenli($r['customer_name']),
            $guvenli($r['guzergah']),
            $guvenli($r['arac']),
            $guvenli($r['sofor'] ?? ''),
            $sayi($r['total_price']),
            rp_pb($r['currency']),
            $k === 'disari' ? $guvenli($r['partner']) : '',
            $x['verilen'] ? $sayi($x['verilen'][1]) : '',
            $x['verilen'] ? $x['verilen'][0] : '',
            $x['hakedis'] ? $sayi($x['hakedis'][1]) : '',
            $x['pass'] ? $sayi($x['pass'][1]) : '',
            $x['pass'] ? $x['pass'][0] : '',
            $x['net'] ? $sayi($x['net'][1]) : '',
            $x['net'] ? $x['net'][0] : '',
            $not,
        ], ';');
    }
    fclose($out);
    exit;
}

/* ------------------------------------------------------------------ */
/*  Sayfa üstü: başlık + alt sekmeler + filtre                          */
/* ------------------------------------------------------------------ */
function rp_ust($aktif, $soforler = null, $soforSecili = '') {
    global $presets, $turler, $donem, $tur, $from, $to;
    $sekmeler = [
        'genel' => ['reports.php', 'bi-bar-chart-line', 'Genel rapor'],
        'sofor' => ['reports_drivers.php', 'bi-person-badge', 'Şoförler'],
        'gider' => ['reports_expenses.php', 'bi-wallet2', 'Giderler'],
        'misafir' => ['reports_guests.php', 'bi-people', 'Otel & Misafir'],
    ];
    $gider = $aktif === 'gider'; // Giderler sekmesi: transfer türü seçilmez, CSV = gider listesi
    // Otel & Misafir'in varsayılan dönemi "Tüm zamanlar", diğerlerinin "Bu ay": dönem seçilmediyse sekme kendi varsayılanıyla açılsın
    $sekmeQs = function ($k) use ($aktif, $donem) {
        global $rpDonemVerilmedi;
        $varsayilan = $aktif === 'misafir' ? !empty($rpDonemVerilmedi) : $donem === 'bu_ay';
        return rp_filtre_qs($varsayilan && ($aktif === 'misafir') !== ($k === 'misafir') ? ['donem' => null] : []);
    };
    $csvQs = rp_filtre_qs($soforSecili !== '' ? ['sofor' => $soforSecili] : []);
    ?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h3 mb-0"><i class="bi bi-graph-up-arrow me-2"></i>Raporlar</h1>
        <?php if ($gider): ?>
        <div class="rp-note mt-1"><?= e(rp_aralik_yazi()) ?> · gider = dönemine göre (KDV, SGK… hangi ayınsa)</div>
        <?php else: ?>
        <div class="rp-note mt-1"><?= e(rp_aralik_yazi()) ?> · <?= e($turler[$tur]) ?> · tarih = transfer tarihi</div>
        <?php endif; ?>
    </div>
    <a class="btn btn-outline-success" href="?<?= e($csvQs) ?>&amp;export=csv">
        <i class="bi bi-file-earmark-spreadsheet me-1"></i><?= $gider ? 'Giderleri Excel\'e aktar (CSV)' : 'Excel\'e aktar (CSV)' ?>
    </a>
</div>

<ul class="nav nav-tabs rp-tabs mb-3">
    <?php foreach ($sekmeler as $k => $s): ?>
    <li class="nav-item">
        <a class="nav-link <?= $aktif === $k ? 'active' : '' ?>" href="<?= e($s[0]) ?>?<?= e($sekmeQs($k)) ?>"<?= $aktif === $k ? ' aria-current="page"' : '' ?>>
            <i class="bi <?= $s[1] ?> me-1"></i><?= e($s[2]) ?>
        </a>
    </li>
    <?php endforeach; ?>
</ul>

<div class="card table-card mb-4">
    <div class="card-body">
        <form method="get" class="row g-2 align-items-end">
            <div class="col-12 col-md-3 col-xl-2">
                <label class="form-label small fw-semibold mb-1">Dönem</label>
                <select name="donem" class="form-select" id="rpDonem">
                    <?php foreach ($presets as $k => $ad): ?>
                    <option value="<?= e($k) ?>" <?= $donem === $k ? 'selected' : '' ?>><?= e($ad) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2 rp-ozel" <?= $donem === 'ozel' ? '' : 'hidden' ?>>
                <label class="form-label small fw-semibold mb-1">Başlangıç</label>
                <input type="date" name="bas" class="form-control rp-tarih" max="9999-12-31" placeholder="gg.aa.yyyy" value="<?= e($donem === 'ozel' ? $from : date('Y-m-01')) ?>">
            </div>
            <div class="col-6 col-md-2 rp-ozel" <?= $donem === 'ozel' ? '' : 'hidden' ?>>
                <label class="form-label small fw-semibold mb-1">Bitiş</label>
                <input type="date" name="bit" class="form-control rp-tarih" max="9999-12-31" placeholder="gg.aa.yyyy" value="<?= e($donem === 'ozel' ? $to : date('Y-m-t')) ?>">
            </div>
            <?php if (!$gider): ?>
            <div class="col-12 col-md-3 col-xl-2">
                <label class="form-label small fw-semibold mb-1">Transfer türü</label>
                <select name="tur" class="form-select">
                    <?php foreach ($turler as $k => $ad): ?>
                    <option value="<?= e($k) ?>" <?= $tur === $k ? 'selected' : '' ?>><?= e($ad) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>
            <?php if ($soforler !== null): ?>
            <div class="col-12 col-md-3 col-xl-2">
                <label class="form-label small fw-semibold mb-1">Şoför</label>
                <select name="sofor" class="form-select">
                    <option value="">Tüm şoförler</option>
                    <?php foreach ($soforler as $s): ?>
                    <option value="<?= (int)$s['id'] ?>" <?= (string)$soforSecili === (string)$s['id'] ? 'selected' : '' ?>><?= e($s['ad']) ?><?= $s['plate'] ? ' · ' . e($s['plate']) : '' ?></option>
                    <?php endforeach; ?>
                    <option value="yok" <?= $soforSecili === 'yok' ? 'selected' : '' ?>>(Şoför atanmamış işler)</option>
                </select>
            </div>
            <?php endif; ?>
            <div class="col-12 col-md-2">
                <button type="submit" class="btn btn-primary w-100"><i class="bi bi-funnel me-1"></i>Göster</button>
            </div>
        </form>
    </div>
</div>
    <?php
}

function rp_stil() {
    ?>
<link href="https://cdn.jsdelivr.net/npm/flatpickr@4.6.13/dist/flatpickr.min.css" rel="stylesheet">
<style>
    /* Özel aralık takvimi (flatpickr) — panel renkleri, açık/koyu tema */
    .flatpickr-calendar { font-family: inherit; }
    .flatpickr-day.selected, .flatpickr-day.selected:hover, .flatpickr-day.selected:focus { background: var(--primary); border-color: var(--primary); color: #fff; }
    .flatpickr-day.today { border-color: var(--primary); }
    .flatpickr-input[readonly], .flatpickr-input.form-control { background-color: var(--bs-body-bg); }
    [data-bs-theme="dark"] .flatpickr-calendar { background: var(--sidebar-bg); box-shadow: 0 6px 24px rgba(0,0,0,.5); border: 1px solid var(--sidebar-border); }
    [data-bs-theme="dark"] .flatpickr-calendar.arrowTop:before, [data-bs-theme="dark"] .flatpickr-calendar.arrowTop:after { border-bottom-color: var(--sidebar-bg); }
    [data-bs-theme="dark"] .flatpickr-calendar.arrowBottom:before, [data-bs-theme="dark"] .flatpickr-calendar.arrowBottom:after { border-top-color: var(--sidebar-bg); }
    [data-bs-theme="dark"] .flatpickr-months .flatpickr-month, [data-bs-theme="dark"] .flatpickr-months .flatpickr-prev-month, [data-bs-theme="dark"] .flatpickr-months .flatpickr-next-month { color: var(--text-base); fill: var(--text-base); }
    [data-bs-theme="dark"] .flatpickr-months .flatpickr-prev-month svg, [data-bs-theme="dark"] .flatpickr-months .flatpickr-next-month svg { fill: var(--text-base); }
    [data-bs-theme="dark"] .flatpickr-current-month .flatpickr-monthDropdown-months, [data-bs-theme="dark"] .flatpickr-current-month .flatpickr-monthDropdown-months option, [data-bs-theme="dark"] .flatpickr-current-month input.cur-year { background: var(--sidebar-bg); color: var(--text-base); }
    [data-bs-theme="dark"] .numInputWrapper span.arrowUp:after { border-bottom-color: var(--text-base); }
    [data-bs-theme="dark"] .numInputWrapper span.arrowDown:after { border-top-color: var(--text-base); }
    [data-bs-theme="dark"] span.flatpickr-weekday { color: var(--text-muted); }
    [data-bs-theme="dark"] .flatpickr-day { color: var(--text-base); }
    [data-bs-theme="dark"] .flatpickr-day:hover, [data-bs-theme="dark"] .flatpickr-day:focus { background: var(--hover-bg); border-color: var(--hover-bg); }
    [data-bs-theme="dark"] .flatpickr-day.prevMonthDay, [data-bs-theme="dark"] .flatpickr-day.nextMonthDay, [data-bs-theme="dark"] .flatpickr-day.flatpickr-disabled { color: var(--text-muted); opacity: .6; }
    [data-bs-theme="dark"] .flatpickr-day.selected, [data-bs-theme="dark"] .flatpickr-day.selected:hover { background: var(--primary); border-color: var(--primary); color: #0b1220; }
    .rp-note { font-size: .8rem; color: var(--text-muted); }
    .rp-label { font-size: .72rem; font-weight: 600; text-transform: uppercase; letter-spacing: .04em; color: var(--text-muted); }
    .rp-big { font-size: 1.75rem; font-weight: 700; line-height: 1.15; font-variant-numeric: tabular-nums; }
    .rp-table td, .rp-table th { white-space: nowrap; font-variant-numeric: tabular-nums; vertical-align: middle; }
    .rp-table thead th { font-size: .78rem; text-transform: uppercase; letter-spacing: .03em; }
    .rp-table tfoot td, .rp-table tfoot th { font-weight: 700; border-top: 2px solid var(--bs-border-color); background: var(--hover-bg); }
    .rp-table .rp-col-gercek { font-weight: 700; color: var(--bs-success-text-emphasis); }
    .rp-ozet td { font-size: 1.05rem; padding-top: .8rem; padding-bottom: .8rem; }
    .rp-ozet .rp-n, .rp-isler .rp-n { display: block; font-size: .72rem; font-weight: 500; color: var(--text-muted); }
    .rp-pb { display: inline-flex; align-items: center; gap: .5rem; font-weight: 700; }
    .rp-pb-sem { width: 2rem; height: 2rem; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center;
                 background: var(--primary-light); color: var(--primary); font-size: 1rem; }
    .rp-pills .nav-link { border: 1px solid var(--bs-border-color); margin: 0 .5rem .5rem 0; font-weight: 600; color: var(--text-base); }
    .rp-pills .nav-link.active { background: var(--primary); border-color: var(--primary); color: #fff; }
    .rp-pills .nav-link small { font-weight: 500; opacity: .8; }
    .rp-tabs .nav-link { font-weight: 600; color: var(--text-muted); }
    .rp-tabs .nav-link.active { color: var(--primary); }
    .rp-progress { height: .5rem; border-radius: 999px; }
    .dataTables_wrapper .dataTables_paginate .pagination { flex-wrap: wrap; justify-content: flex-end; } /* telefonda sayfa düğmeleri taşmasın */
    .stat-card .stat-icon { flex-shrink: 0; }
    /* Genel rapor (Sezer, 2026-12-14: kartlar + grafik; ayrıntılar istenince yüklenir).
       Renkler her yerde aynı: mavi = kendimiz yaptık, turuncu = pass / dışarıya verildi, gri = bekleyen / hakediş.
       Renk körlüğü testi (dataviz doğrulayıcı) açık ve koyu temada geçti. */
    .rp-sayfa { --rp-mavi: #257de0; --rp-turuncu: #f47230; --rp-gri: #9ca3af; --rp-gri-yazi: #111827; --rp-net: #374151;
                --rp-izgara: #eceef1; --rp-eksen: #c2c7cf; --rp-yuzey: #ffffff; }
    [data-bs-theme="dark"] .rp-sayfa { --rp-mavi: #338ced; --rp-turuncu: #e76624; --rp-gri: #4b5563; --rp-gri-yazi: #ffffff; --rp-net: #e5e7eb;
                --rp-izgara: #1f2937; --rp-eksen: #374151; --rp-yuzey: #111827; }
    .rp-r-mavi { background: var(--rp-mavi); }
    .rp-r-turuncu { background: var(--rp-turuncu); }
    .rp-r-gri { background: var(--rp-gri); }
    .rp-r-net { background: var(--rp-net); }
    .rp-kart { border-radius: 14px; }
    .rp-hero { font-size: 2.4rem; font-weight: 700; line-height: 1.1; letter-spacing: -.01em; }
    .rp-orta { font-size: 1.6rem; font-weight: 700; line-height: 1.15; }
    /* Bölümlü çubuk (bir bütünün parçaları); tutar sığmazsa göstergede yazılır */
    .rp-seg { display: flex; gap: 2px; height: 28px; }
    .rp-seg-bos { flex: 1; border-radius: 4px; background: var(--hover-bg); }
    .rp-seg-blok { min-width: 3px; border-radius: 4px; display: flex; align-items: center; padding: 0 8px; color: #fff; font-size: .78rem;
                   font-weight: 600; white-space: nowrap; cursor: default; font-variant-numeric: tabular-nums; }
    .rp-seg-blok.rp-r-gri { color: var(--rp-gri-yazi); }
    .rp-seg-blok.rp-dar span { visibility: hidden; }
    .rp-seg-blok:focus-visible { outline: 2px solid var(--text-base); outline-offset: 2px; }
    .rp-lejant { display: flex; flex-wrap: wrap; gap: .2rem 1rem; font-size: .8rem; color: var(--text-muted); margin-top: .45rem; }
    .rp-lejant i, .rp-ipucu i { display: inline-block; width: 10px; height: 10px; border-radius: 3px; margin-right: .4rem; vertical-align: -1px; }
    .rp-lejant b { color: var(--text-base); font-weight: 600; margin-left: .3rem; }
    .rp-mini { display: grid; grid-template-columns: repeat(3, 1fr); gap: .5rem; border-top: 1px solid var(--bs-border-color); padding-top: .7rem; margin-top: .9rem; }
    .rp-mini div { font-size: .72rem; color: var(--text-muted); }
    .rp-mini b { display: block; font-size: .92rem; color: var(--text-base); font-weight: 600; white-space: nowrap; }
    /* Ayrıntılar: seçenek düğmeleri, istenince yüklenen içerik */
    .rp-secenekler { display: flex; flex-wrap: wrap; gap: .5rem; }
    .rp-secenekler .btn { font-weight: 600; border-radius: 999px; }
    .rp-pills-kucuk .nav-link { margin: 0 0 0 .4rem; padding: .3rem .7rem; font-size: .85rem; }
    .rp-ayrinti-icerik:not(:empty) { margin-top: 1rem; }
    .rp-yukleniyor { padding: 2rem 0; text-align: center; color: var(--text-muted); }
    /* Çizgi grafiği (gidişat): her ölçü kendi küçük grafiğinde */
    .rp-cizgi { --rp-cizgi-renk: var(--rp-net); }
    .rp-cizgi.rp-c-mavi { --rp-cizgi-renk: var(--rp-mavi); }
    .rp-cizgi.rp-c-turuncu { --rp-cizgi-renk: var(--rp-turuncu); }
    .rp-cizgi.rp-c-gri { --rp-cizgi-renk: var(--rp-gri); }
    .rp-cizgi-ust { display: flex; justify-content: space-between; align-items: baseline; gap: .5rem; margin-bottom: .4rem; }
    .rp-cizgi-ust b { font-size: 1.15rem; font-weight: 700; white-space: nowrap; }
    .rp-cizgi-alan { position: relative; height: 130px; margin-top: 1rem; }
    .rp-cizgi-alan svg { position: absolute; inset: 0; width: 100%; height: 100%; overflow: visible; }
    .rp-cizgi-alan polyline { fill: none; stroke: var(--rp-cizgi-renk); stroke-width: 2; stroke-linejoin: round; stroke-linecap: round; vector-effect: non-scaling-stroke; }
    .rp-cizgi-alan path { fill: var(--rp-cizgi-renk); opacity: .1; stroke: none; }
    .rp-cizgi-izgara { position: absolute; left: 0; right: 0; height: 1px; background: var(--rp-izgara); }
    .rp-cizgi-izgara.rp-taban { background: var(--rp-eksen); }
    .rp-cizgi-izgara span { position: absolute; right: 0; bottom: 3px; font-size: .68rem; color: var(--text-muted); font-variant-numeric: tabular-nums; }
    .rp-cizgi-bantlar { position: absolute; inset: 0; display: flex; }
    .rp-cizgi-bant { position: relative; flex: 1 1 0; cursor: default; outline: none; }
    .rp-cizgi-bant::before { content: ""; position: absolute; top: 0; bottom: 0; left: 50%; width: 1px; background: var(--rp-eksen); opacity: 0; }
    .rp-cizgi-nokta { position: absolute; left: 50%; width: 9px; height: 9px; border-radius: 50%; background: var(--rp-cizgi-renk);
                      transform: translate(-50%, 50%); box-shadow: 0 0 0 2px var(--rp-yuzey); opacity: 0; }
    .rp-cizgi-bant:hover::before, .rp-cizgi-bant:focus-visible::before, .rp-cizgi-bant:hover .rp-cizgi-nokta, .rp-cizgi-bant:focus-visible .rp-cizgi-nokta { opacity: 1; }
    .rp-cizgi-bant.rp-son .rp-cizgi-nokta { opacity: 1; }
    .rp-cizgi-x { display: flex; justify-content: space-between; font-size: .7rem; color: var(--text-muted); margin-top: .3rem; }
    /* İpucu (grafiklerin üstüne gelince / dokununca) */
    .rp-ipucu { position: fixed; z-index: 1080; pointer-events: none; background: var(--sidebar-bg); color: var(--text-base); border: 1px solid var(--sidebar-border);
                box-shadow: 0 8px 24px rgba(0,0,0,.14); border-radius: 8px; padding: .5rem .65rem; font-size: .78rem; line-height: 1.45; max-width: 280px; font-variant-numeric: tabular-nums; }
    .rp-ipucu .bas { font-weight: 700; }
    .rp-kontrol li { display: flex; gap: .75rem; align-items: flex-start; padding: .55rem 0; border-bottom: 1px solid var(--bs-border-color); }
    .rp-kontrol li:last-child { border-bottom: 0; }
    .rp-kontrol li > div { flex: 1 1 0; min-width: 0; overflow-wrap: anywhere; }
    .rp-kontrol li > form { flex: 0 0 auto; margin: 0; }
    .rp-kontrol-gizli { display: flex; flex-wrap: wrap; align-items: center; gap: .25rem .75rem; }
    .rp-kontrol-gizli form { margin: 0; }
    @media (max-width: 575.98px) { /* telefonda düğme yazının altında */
        .rp-kontrol li { flex-wrap: wrap; row-gap: .4rem; }
        .rp-kontrol li > form { flex: 0 0 100%; padding-left: 2.1rem; }
    }
    @media (max-width: 575.98px) {
        .rp-hero { font-size: 2rem; }
        .rp-mini b { font-size: .85rem; }
        .rp-pills-kucuk { width: 100%; }
        .rp-pills-kucuk .nav-link { margin: 0 .4rem .4rem 0; }
    }
</style>
    <?php
}

/** Para birimi seçici düğmeler */
function rp_pb_secici($pbler, $aktifPb, $sayilar) {
    global $pbSem;
    ?>
<div class="d-flex flex-wrap align-items-center mb-2">
    <span class="fw-semibold me-3 mb-2"><i class="bi bi-currency-exchange me-1"></i>Döküm para birimi:</span>
    <div class="nav nav-pills rp-pills" role="tablist">
        <?php foreach ($pbler as $pb): ?>
        <button type="button" class="nav-link <?= $pb === $aktifPb ? 'active' : '' ?>" data-rp-pb="<?= e($pb) ?>" role="tab" aria-selected="<?= $pb === $aktifPb ? 'true' : 'false' ?>">
            <?= e(($pbSem[$pb] ?? '') . ' ' . $pb) ?> <small>· <?= (int)($sayilar[$pb] ?? 0) ?> iş</small>
        </button>
        <?php endforeach; ?>
    </div>
</div>
    <?php
}

/** Ortak JS: dönem kutuları, DataTables (partner + işlem listesi alt toplamları), para birimi sekmeleri */
function rp_js() {
    return <<<'JS'
<script src="https://cdn.jsdelivr.net/npm/flatpickr@4.6.13/dist/flatpickr.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/flatpickr@4.6.13/dist/l10n/tr.js"></script>
<script>
(function () {
    // Özel aralık: Türkçe takvim, ekranda gg.aa.yyyy; sunucuya yyyy-aa-gg gider.
    // Takvim kütüphanesi yüklenemezse tarayıcının kendi tarih kutusu çalışmaya devam eder.
    if (window.flatpickr) {
        document.querySelectorAll('input.rp-tarih').forEach(function (el) {
            window.flatpickr(el, {
                locale: (window.flatpickr.l10ns && window.flatpickr.l10ns.tr) ? 'tr' : 'default',
                dateFormat: 'Y-m-d',
                altInput: true,
                altFormat: 'd.m.Y',
                allowInput: true,
                disableMobile: true
            });
        });
    }

    var donem = document.getElementById('rpDonem');
    function ozelKutular() {
        var ozel = donem.value === 'ozel';
        document.querySelectorAll('.rp-ozel').forEach(function (el) {
            el.hidden = !ozel;
            el.querySelectorAll('input').forEach(function (i) { i.required = ozel; });
        });
    }
    if (donem) { donem.addEventListener('change', ozelKutular); ozelKutular(); }

    var SEM = { EUR: '€', TRY: '₺', USD: '$', GBP: '£' };
    function para(v, pb) {
        if (Math.abs(v) < 0.005) v = 0; // "-0" yazmasın
        var d = Math.abs(v - Math.round(v)) < 0.005 ? 0 : 2;
        return v.toLocaleString('tr-TR', { minimumFractionDigits: d, maximumFractionDigits: d }) + ' ' + (SEM[pb] || pb);
    }

    function tablolarHizala() {
        if (!window.jQuery || !$.fn.dataTable) return;
        var t = $.fn.dataTable.tables({ visible: true, api: true });
        t.columns.adjust();
        if (t.responsive) t.responsive.recalc();
    }

    // DataTables: verilen kapsamdaki rapor tabloları (sayfa açılışında ve sonradan yüklenen ayrıntılarda)
    function tabloKur(kapsam) {
        if (!window.jQuery || !$.fn.DataTable) return;
        $(kapsam).find('table.rp-dt').each(function () {
            if ($.fn.DataTable.isDataTable(this)) return;
            $(this).DataTable({ order: [[1, 'desc']], pageLength: 25 });
        });
        $(kapsam).find('table.rp-isler').each(function () {
            if ($.fn.DataTable.isDataTable(this)) return;
            var pb = $(this).data('pb');
            $(this).DataTable({
                order: [[0, 'asc']],
                pageLength: 25,
                footerCallback: function () {
                    // ek satır = bedeli başka para biriminde olan işin, bu para biriminde girilen hakedişi
                    // data-tutar / .rp-f-tutar: Şoförler sayfası; data-bedel/hk/net: Genel rapor
                    var api = this.api(), n = 0, ek = 0, tutar = 0, bedel = 0, hk = 0, net = 0, kat = {}, sira = [];
                    api.rows({ search: 'applied' }).every(function () {
                        var tr = this.node();
                        tutar += parseFloat(tr.getAttribute('data-tutar')) || 0;
                        bedel += parseFloat(tr.getAttribute('data-bedel')) || 0;
                        hk += parseFloat(tr.getAttribute('data-hk')) || 0;
                        net += parseFloat(tr.getAttribute('data-net')) || 0;
                        if (tr.getAttribute('data-ek') === '1') { ek++; return; }
                        n++;
                        var k = tr.getAttribute('data-kad');
                        if (!(k in kat)) { kat[k] = 0; sira.push(k); }
                        kat[k]++;
                    });
                    var f = $(api.table().footer());
                    f.find('.rp-f-n').text('TOPLAM · ' + n + ' işlem' + (ek ? ' + ' + ek + ' hakediş' : ''));
                    f.find('.rp-f-kat').text(sira.sort().map(function (k) { return k + ': ' + kat[k]; }).join(' · '));
                    f.find('.rp-f-tutar').text(para(tutar, pb));
                    f.find('.rp-f-bedel').text(para(bedel, pb));
                    f.find('.rp-f-hk').text(para(hk, pb));
                    f.find('.rp-f-net').text(para(net, pb)).toggleClass('text-danger', net <= -0.005);
                }
            });
        });
    }

    // Grafik ipucu: üstüne gelince / dokununca / klavyeyle odaklanınca. Satır başı [m]/[t]/[g]/[n] = renk kutusu.
    var kok = document.querySelector('.rp-sayfa');
    var ip = null;
    var RENK = { m: 'mavi', t: 'turuncu', g: 'gri', n: 'net' };
    function ipucuGoster(el) {
        if (!ip) {
            ip = document.createElement('div');
            ip.className = 'rp-ipucu';
            ip.setAttribute('role', 'tooltip');
            kok.appendChild(ip);
        }
        ip.textContent = '';
        el.getAttribute('data-ipucu').split('\n').forEach(function (s, i) {
            var d = document.createElement('div');
            var m = /^\[(m|t|g|n)\]/.exec(s);
            if (m) {
                var sw = document.createElement('i');
                sw.className = 'rp-r-' + RENK[m[1]];
                d.appendChild(sw);
                s = s.slice(m[0].length);
            }
            if (i === 0) d.className = 'bas';
            d.appendChild(document.createTextNode(s));
            ip.appendChild(d);
        });
        ip.hidden = false;
        var cipa = el.querySelector('.rp-cizgi-nokta') || el;
        var r = cipa.getBoundingClientRect(), w = ip.offsetWidth, hh = ip.offsetHeight;
        var x = Math.max(8, Math.min(r.left + r.width / 2 - w / 2, window.innerWidth - w - 8));
        var y = r.top - hh - 10;
        if (y < 8) y = r.bottom + 10;
        ip.style.left = x + 'px';
        ip.style.top = y + 'px';
    }
    function ipucuGizle() { if (ip) ip.hidden = true; }
    if (kok) {
        kok.addEventListener('mouseover', function (e) { var el = e.target.closest('[data-ipucu]'); if (el) ipucuGoster(el); });
        kok.addEventListener('mouseout', function (e) {
            var el = e.target.closest('[data-ipucu]');
            if (el && !el.contains(e.relatedTarget)) ipucuGizle();
        });
        kok.addEventListener('focusin', function (e) { var el = e.target.closest('[data-ipucu]'); if (el) ipucuGoster(el); });
        kok.addEventListener('focusout', ipucuGizle);
        window.addEventListener('scroll', ipucuGizle, true);
    }

    // Bölümlü çubuk: tutar bloğa sığmıyorsa bloktan kaldır, göstergede (renk kutusunun yanında) yaz
    function sigdir() {
        document.querySelectorAll('.rp-seg-blok').forEach(function (b) {
            if (!b.offsetParent) return;
            var s = b.querySelector('span');
            var dar = s.getBoundingClientRect().width + 16 > b.clientWidth;
            b.classList.toggle('rp-dar', dar);
            var lej = document.querySelector('[data-seg-deger="' + b.getAttribute('data-seg') + '"]');
            if (lej) lej.hidden = !dar;
        });
    }
    sigdir();
    var sigdirZaman;
    window.addEventListener('resize', function () { clearTimeout(sigdirZaman); sigdirZaman = setTimeout(sigdir, 120); });
    if (document.fonts && document.fonts.ready) document.fonts.ready.then(sigdir);

    $(function () {
        tabloKur(document);

        // Şoförler sayfası: para birimi dökümleri
        document.querySelectorAll('[data-rp-pb]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var pb = btn.getAttribute('data-rp-pb');
                document.querySelectorAll('[data-rp-pb]').forEach(function (b) {
                    var on = b === btn;
                    b.classList.toggle('active', on);
                    b.setAttribute('aria-selected', on ? 'true' : 'false');
                });
                document.querySelectorAll('[data-rp-pane]').forEach(function (p) {
                    p.hidden = p.getAttribute('data-rp-pane') !== pb;
                });
                tablolarHizala();
            });
        });

        // Genel rapor › Ayrıntılar: sayfa açılışında yüklenmez (hızlı açılsın); seçilince sunucudan gelir, sonra hatırlanır
        var ayr = document.getElementById('rpAyrinti');
        if (!ayr) return;
        var icerik = ayr.querySelector('.rp-ayrinti-icerik');
        var pbKutu = ayr.querySelector('.rp-ayrinti-pb');
        var durum = { bolum: '', pb: ayr.getAttribute('data-pb') };
        var parcalar = {};
        function anahtar() { return durum.bolum === 'partner' ? 'partner' : durum.bolum + '|' + durum.pb; }
        function goster() {
            ayr.querySelectorAll('[data-rp-bolum-ac]').forEach(function (b) {
                var on = b.getAttribute('data-rp-bolum-ac') === durum.bolum;
                b.classList.toggle('btn-primary', on);
                b.classList.toggle('btn-outline-secondary', !on);
                b.setAttribute('aria-pressed', on ? 'true' : 'false');
            });
            ayr.querySelectorAll('[data-rp-ayr-pb]').forEach(function (b) {
                var on = b.getAttribute('data-rp-ayr-pb') === durum.pb;
                b.classList.toggle('active', on);
                b.setAttribute('aria-selected', on ? 'true' : 'false');
            });
            if (pbKutu) pbKutu.hidden = !durum.bolum || durum.bolum === 'partner';
            var a = anahtar();
            if (parcalar[a] && parcalar[a].getAttribute('data-hata')) { parcalar[a].remove(); delete parcalar[a]; }
            Object.keys(parcalar).forEach(function (k) { parcalar[k].hidden = !durum.bolum || k !== a; });
            if (!durum.bolum) return;
            if (parcalar[a]) { tablolarHizala(); sigdir(); return; }
            var d = document.createElement('div');
            d.innerHTML = '<div class="rp-yukleniyor"><span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>Yükleniyor…</div>';
            parcalar[a] = d;
            icerik.appendChild(d);
            var qs = ayr.getAttribute('data-qs');
            var adres = 'reports.php?' + (qs ? qs + '&' : '') + 'parca=' + encodeURIComponent(durum.bolum) + '&pb=' + encodeURIComponent(durum.pb);
            fetch(adres, { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
                .then(function (r) { if (!r.ok || r.redirected) throw new Error(r.status); return r.text(); }) // yönlendirme = oturum kapanmış
                .then(function (html) {
                    d.innerHTML = html;
                    tabloKur(d);
                    if (!d.hidden) { tablolarHizala(); sigdir(); }
                })
                .catch(function () {
                    d.setAttribute('data-hata', '1');
                    d.innerHTML = '<div class="alert alert-warning mb-0"><i class="bi bi-wifi-off me-2"></i>Yüklenemedi. Düğmeye tekrar basın.</div>';
                });
        }
        ayr.querySelectorAll('[data-rp-bolum-ac]').forEach(function (b) {
            b.addEventListener('click', function () {
                var bolum = b.getAttribute('data-rp-bolum-ac');
                var hatali = parcalar[anahtar()] && parcalar[anahtar()].getAttribute('data-hata');
                durum.bolum = durum.bolum === bolum && !hatali ? '' : bolum; // açık olana yeniden basınca kapanır; hatalıysa yeniden dener
                goster();
            });
        });
        ayr.querySelectorAll('[data-rp-ayr-pb]').forEach(function (b) {
            b.addEventListener('click', function () { durum.pb = b.getAttribute('data-rp-ayr-pb'); goster(); });
        });
    });
})();
</script>
JS;
}
