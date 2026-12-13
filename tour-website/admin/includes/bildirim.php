<?php
/**
 * Panel bildirimleri — siteden gelen yeni rezervasyon telefona / bilgisayara bildirim olarak düşer.
 *
 * Nasıl çalışır:
 *   - Panelde 🔔 > "Bu cihazda bildirimleri aç" → cihaz (telefon, bilgisayar) admin_bildirim_abonelik tablosuna yazılır.
 *   - cron/bildirim_gonder.php her dakika çalışır, yeni web rezervasyonlarını bulur ve kayıtlı cihazlara gönderir.
 *   - Gönderim standart "Web Push" (Google / Apple / Microsoft'un kendi bildirim sunucuları), ek kütüphane yok:
 *     VAPID imzası (RFC 8292) + içerik şifreleme aes128gcm (RFC 8291), PHP 7.4 openssl + curl ile.
 *   - Rezervasyon koduna (api/booking.php, admin rezervasyon sayfası) dokunmaz; bookings tablosunu yalnız okur.
 *
 * Tablolar ilk kullanımda kendiliğinden kurulur (migrations/039_admin_bildirim.sql ile aynı).
 */

require_once dirname(__DIR__, 2) . '/config/config.php';

/* ───────────────────────── Tablolar + küçük ayar deposu ───────────────────────── */

function bl_tablolar(PDO $db)
{
    static $tamam = false;
    if ($tamam) return;
    $db->exec("CREATE TABLE IF NOT EXISTS admin_bildirim_abonelik (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        user_id INT UNSIGNED NOT NULL,
        endpoint_hash CHAR(64) NOT NULL,
        endpoint TEXT NOT NULL,
        p256dh VARCHAR(255) NOT NULL,
        auth VARCHAR(255) NOT NULL,
        cihaz VARCHAR(255) NULL,
        hata_sayisi INT UNSIGNED NOT NULL DEFAULT 0,
        son_hata VARCHAR(255) NULL,
        son_basari DATETIME NULL,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL,
        PRIMARY KEY (id),
        UNIQUE KEY uq_endpoint (endpoint_hash),
        KEY idx_user (user_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->exec("CREATE TABLE IF NOT EXISTS admin_bildirim_ayar (
        anahtar VARCHAR(50) NOT NULL,
        deger TEXT NULL,
        updated_at DATETIME NOT NULL,
        PRIMARY KEY (anahtar)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->exec("CREATE TABLE IF NOT EXISTS admin_bildirim_gonderim (
        booking_id INT UNSIGNED NOT NULL,
        durum VARCHAR(20) NOT NULL,
        deneme INT UNSIGNED NOT NULL DEFAULT 0,
        updated_at DATETIME NOT NULL,
        PRIMARY KEY (booking_id),
        KEY idx_updated (updated_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $tamam = true;
}

function bl_ayar_al(PDO $db, $anahtar)
{
    $st = $db->prepare("SELECT deger FROM admin_bildirim_ayar WHERE anahtar = ?");
    $st->execute([$anahtar]);
    $d = $st->fetchColumn();
    return $d === false ? null : (string)$d;
}

function bl_ayar_yaz(PDO $db, $anahtar, $deger)
{
    $db->prepare("INSERT INTO admin_bildirim_ayar (anahtar, deger, updated_at) VALUES (?, ?, ?)
                  ON DUPLICATE KEY UPDATE deger = VALUES(deger), updated_at = VALUES(updated_at)")
       ->execute([$anahtar, $deger, date('Y-m-d H:i:s')]);
}

/* ───────────────────────── Kodlama + anahtar yardımcıları ───────────────────────── */

function bl_b64u($ham)
{
    return rtrim(strtr(base64_encode($ham), '+/', '-_'), '=');
}

function bl_b64u_coz($metin)
{
    $metin = strtr(trim((string)$metin), '-_', '+/');
    $eksik = strlen($metin) % 4;
    if ($eksik) $metin .= str_repeat('=', 4 - $eksik);
    $ham = base64_decode($metin, true);
    return $ham === false ? '' : $ham;
}

/** Windows'ta (test bilgisayarı) openssl ayar dosyası gerekir; Linux sunucuda boş kalır. */
function bl_openssl_ek()
{
    static $ek = null;
    if ($ek !== null) return $ek;
    $ek = [];
    if (DIRECTORY_SEPARATOR !== '\\') return $ek;
    $adaylar = [
        getenv('OPENSSL_CONF'),
        dirname(PHP_BINARY) . '/extras/openssl/openssl.cnf',
        dirname(PHP_BINARY, 2) . '/conf/openssl.cnf',
        dirname(PHP_BINARY, 2) . '/php/extras/openssl/openssl.cnf',
    ];
    foreach ($adaylar as $yol) {
        if ($yol && is_file($yol)) { $ek = ['config' => $yol]; break; }
    }
    return $ek;
}

/** Yeni P-256 anahtar çifti */
function bl_ec_yeni()
{
    $anahtar = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC] + bl_openssl_ek());
    if (!$anahtar) throw new RuntimeException('Şifreleme anahtarı üretilemedi (openssl).');
    return $anahtar;
}

/** Anahtarın açık kısmı, ham 65 bayt (0x04 + X + Y) */
function bl_ham_acik($anahtar)
{
    $d = openssl_pkey_get_details($anahtar);
    if (!$d || empty($d['ec']['x']) || empty($d['ec']['y'])) throw new RuntimeException('Anahtar okunamadı.');
    return "\x04" . str_pad($d['ec']['x'], 32, "\0", STR_PAD_LEFT) . str_pad($d['ec']['y'], 32, "\0", STR_PAD_LEFT);
}

/** Ham 65 baytlık açık anahtar → openssl'in okuduğu PEM */
function bl_acik_pem($ham)
{
    if (strlen($ham) !== 65 || $ham[0] !== "\x04") throw new RuntimeException('Cihaz anahtarı geçersiz.');
    $der = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . $ham;
    return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n";
}

/** openssl'in DER imzası → JWT'nin istediği ham 64 bayt (r + s) */
function bl_imza_ham($der)
{
    $o = 0;
    if (strlen($der) < 8 || ord($der[$o++]) !== 0x30) throw new RuntimeException('İmza biçimi beklenmedik.');
    $uzunluk = ord($der[$o++]);
    if ($uzunluk & 0x80) $o += ($uzunluk & 0x7f);
    $sonuc = '';
    for ($i = 0; $i < 2; $i++) {
        if (ord($der[$o++]) !== 0x02) throw new RuntimeException('İmza biçimi beklenmedik.');
        $l = ord($der[$o++]);
        $parca = ltrim(substr($der, $o, $l), "\0");
        $o += $l;
        if (strlen($parca) > 32) throw new RuntimeException('İmza biçimi beklenmedik.');
        $sonuc .= str_pad($parca, 32, "\0", STR_PAD_LEFT);
    }
    return $sonuc;
}

/** Sunucunun bildirim kimliği (VAPID). İlk kullanımda üretilir ve veritabanında saklanır. */
function bl_vapid(PDO $db)
{
    static $vapid = null;
    if ($vapid !== null) return $vapid;
    bl_tablolar($db);
    $pem = bl_ayar_al($db, 'vapid_ozel');
    if (!$pem) {
        $yeni = bl_ec_yeni();
        $cikti = '';
        if (!openssl_pkey_export($yeni, $cikti, null, bl_openssl_ek())) throw new RuntimeException('Anahtar kaydedilemedi.');
        // Aynı anda iki istek üretirse ilk yazılan kalır (INSERT IGNORE), ikisi de onu kullanır
        $db->prepare("INSERT IGNORE INTO admin_bildirim_ayar (anahtar, deger, updated_at) VALUES ('vapid_ozel', ?, ?)")
           ->execute([$cikti, date('Y-m-d H:i:s')]);
        $pem = bl_ayar_al($db, 'vapid_ozel');
    }
    $ozel = openssl_pkey_get_private((string)$pem);
    if (!$ozel) throw new RuntimeException('Bildirim anahtarı okunamadı.');
    $vapid = ['ozel' => $ozel, 'acik' => bl_ham_acik($ozel)];
    return $vapid;
}

/** VAPID "sub" alanı: sitenin https adresi (test bilgisayarında http olduğu için genel bir adres) */
function bl_iletisim()
{
    if (preg_match('~^(https://[^/]+)~i', SITE_URL, $m)) return $m[1];
    return 'https://example.com';
}

function bl_jwt($endpoint, array $vapid)
{
    $p = parse_url($endpoint);
    $aud = $p['scheme'] . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '');
    $bas = bl_b64u(json_encode(['typ' => 'JWT', 'alg' => 'ES256']));
    $icerik = bl_b64u(json_encode(['aud' => $aud, 'exp' => time() + 3600, 'sub' => bl_iletisim()], JSON_UNESCAPED_SLASHES));
    $girdi = $bas . '.' . $icerik;
    $der = '';
    if (!openssl_sign($girdi, $der, $vapid['ozel'], OPENSSL_ALGO_SHA256)) throw new RuntimeException('İmza atılamadı.');
    return $girdi . '.' . bl_b64u(bl_imza_ham($der));
}

/**
 * Bildirim içeriğini cihazın anahtarıyla şifreler (RFC 8291, aes128gcm).
 * $tuz / $asOzel yalnız RFC test örneğiyle doğrulama için verilir; normalde her gönderimde yenisi üretilir.
 */
function bl_sifrele($yuk, $uaAcik, $authSir, $tuz = null, $asOzel = null)
{
    if (strlen($uaAcik) !== 65 || $uaAcik[0] !== "\x04") throw new RuntimeException('Cihaz anahtarı geçersiz.');
    if (strlen($authSir) < 16) throw new RuntimeException('Cihaz doğrulama anahtarı geçersiz.');
    $as = $asOzel ?: bl_ec_yeni();
    $asAcik = bl_ham_acik($as);
    $ortak = openssl_pkey_derive(bl_acik_pem($uaAcik), $as, 32);
    if ($ortak === false || strlen($ortak) !== 32) throw new RuntimeException('Ortak anahtar hesaplanamadı.');
    $tuz = $tuz ?: random_bytes(16);

    $prkAnahtar = hash_hmac('sha256', $ortak, $authSir, true);
    $ikm   = hash_hmac('sha256', "WebPush: info\0" . $uaAcik . $asAcik . "\x01", $prkAnahtar, true);
    $prk   = hash_hmac('sha256', $ikm, $tuz, true);
    $cek   = substr(hash_hmac('sha256', "Content-Encoding: aes128gcm\0\x01", $prk, true), 0, 16);
    $nonce = substr(hash_hmac('sha256', "Content-Encoding: nonce\0\x01", $prk, true), 0, 12);

    $etiket = '';
    $sifreli = openssl_encrypt($yuk . "\x02", 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $etiket, '', 16);
    if ($sifreli === false) throw new RuntimeException('İçerik şifrelenemedi.');
    return $tuz . pack('N', 4096) . chr(65) . $asAcik . $sifreli . $etiket;
}

/** Yalnız bilinen bildirim sunucularına gönderilir (Google, Apple, Mozilla, Microsoft) */
function bl_endpoint_gecerli($endpoint)
{
    if (!is_string($endpoint) || strlen($endpoint) > 1000) return false;
    $p = parse_url($endpoint);
    if (!$p || strtolower($p['scheme'] ?? '') !== 'https' || empty($p['host'])) return false;
    $host = strtolower($p['host']);
    foreach (['googleapis.com', 'push.apple.com', 'mozilla.com', 'notify.windows.com'] as $alan) {
        if ($host === $alan || substr($host, -strlen('.' . $alan)) === '.' . $alan) return true;
    }
    return false;
}

/**
 * Tek cihaza gönder. Dönüş: ['kod' => HTTP kodu (0 = bağlantı yok), 'hata' => metin]
 */
function bl_gonder(array $abone, $yukJson, array $vapid, $omur = 86400)
{
    if (!bl_endpoint_gecerli($abone['endpoint'])) return ['kod' => 400, 'hata' => 'Geçersiz bildirim adresi'];
    $govde = bl_sifrele($yukJson, bl_b64u_coz($abone['p256dh']), bl_b64u_coz($abone['auth']));
    $ch = curl_init($abone['endpoint']);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $govde,
        CURLOPT_HTTPHEADER     => [
            'Authorization: vapid t=' . bl_jwt($abone['endpoint'], $vapid) . ', k=' . bl_b64u($vapid['acik']),
            'Content-Encoding: aes128gcm',
            'Content-Type: application/octet-stream',
            'TTL: ' . (int)$omur,
            'Urgency: high',
        ],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT        => 10,
    ]);
    $yanit = curl_exec($ch);
    $kod   = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $hata  = curl_error($ch);
    curl_close($ch);
    if ($hata === '' && ($kod < 200 || $kod >= 300)) $hata = 'HTTP ' . $kod . ' ' . trim(substr((string)$yanit, 0, 150));
    return ['kod' => $kod, 'hata' => $hata];
}

/** Gönderim sonucunu cihaz kaydına işle. Dönüş: 'ok' | 'gecici' | 'kalici' */
function bl_sonuc_isle(PDO $db, array $abone, array $sonuc)
{
    $kod = $sonuc['kod'];
    $simdi = date('Y-m-d H:i:s');
    if ($kod >= 200 && $kod < 300) {
        $db->prepare("UPDATE admin_bildirim_abonelik SET hata_sayisi = 0, son_hata = NULL, son_basari = ? WHERE id = ?")
           ->execute([$simdi, $abone['id']]);
        return 'ok';
    }
    if ($kod === 404 || $kod === 410) {
        // Cihaz bildirimi kapatmış / uygulamayı silmiş: kayıt artık geçersiz
        $db->prepare("DELETE FROM admin_bildirim_abonelik WHERE id = ?")->execute([$abone['id']]);
        return 'kalici';
    }
    $gecici = ($kod === 0 || $kod === 429 || $kod >= 500);
    $db->prepare("UPDATE admin_bildirim_abonelik SET hata_sayisi = hata_sayisi + 1, son_hata = ? WHERE id = ?")
       ->execute([mb_substr($sonuc['hata'], 0, 250), $abone['id']]);
    if (!$gecici) {
        $db->prepare("DELETE FROM admin_bildirim_abonelik WHERE id = ? AND hata_sayisi >= 10")->execute([$abone['id']]);
    }
    return $gecici ? 'gecici' : 'kalici';
}

/* ───────────────────────── Rezervasyon bilgisi (yalnız okuma) ───────────────────────── */

/** Onay bekleyen rezervasyon sayısı (geliş + dönüş çifti tek sayılır) */
function bl_bekleyen_sayi(PDO $db)
{
    return (int)$db->query("SELECT COUNT(DISTINCT LEAST(id, COALESCE(related_booking_id, id)))
                            FROM bookings WHERE booking_status = 'pending' AND is_deleted = 0")->fetchColumn();
}

function bl_satir_sql()
{
    return "SELECT b.id, b.booking_number, b.booking_status, COALESCE(b.booking_direction, 'outbound') AS yon,
                   b.related_booking_id, b.customer_name, b.flight_date, b.flight_time, b.pickup_time,
                   b.adults, b.children, b.created_at, b.admin_notes,
                   a.name AS havalimani, a.code AS havalimani_kod, d.title AS bolge
            FROM bookings b
            LEFT JOIN airports a ON a.id = b.airport_id
            LEFT JOIN destinations d ON d.id = b.destination_id";
}

/** Satırları rezervasyon olarak grupla: geliş + dönüş çifti tek kayıt */
function bl_grupla(array $satirlar)
{
    $gruplar = [];
    foreach ($satirlar as $s) {
        $anahtar = min((int)$s['id'], (int)($s['related_booking_id'] ?: $s['id']));
        if (!isset($gruplar[$anahtar])) $gruplar[$anahtar] = [];
        $gruplar[$anahtar][] = $s;
    }
    $sonuc = [];
    foreach ($gruplar as $anahtar => $grup) {
        $gelis = null; $donus = null;
        foreach ($grup as $s) {
            if ($s['yon'] === 'return') { if (!$donus) $donus = $s; } elseif (!$gelis) $gelis = $s;
        }
        $ana = $gelis ?: $donus;
        $sonuc[] = ['ana' => $ana, 'gelis' => $gelis, 'donus' => $donus,
                    'idler' => array_map('intval', array_column($grup, 'id')), 'anahtar' => (int)$anahtar];
    }
    return $sonuc;
}

function bl_tarih_kisa($tarih, $saat = null)
{
    $aylar = ['', 'Oca', 'Şub', 'Mar', 'Nis', 'May', 'Haz', 'Tem', 'Ağu', 'Eyl', 'Eki', 'Kas', 'Ara'];
    $z = $tarih ? strtotime((string)$tarih) : false;
    if (!$z) return '';
    $metin = (int)date('j', $z) . ' ' . $aylar[(int)date('n', $z)];
    if ($saat && preg_match('/^(\d{1,2}):(\d{2})/', (string)$saat, $m)) $metin .= ' ' . str_pad($m[1], 2, '0', STR_PAD_LEFT) . ':' . $m[2];
    return $metin;
}

function bl_kisi_metni(array $s)
{
    $y = (int)$s['adults']; $c = (int)$s['children'];
    $metin = $y . ' yetişkin';
    if ($c > 0) $metin .= ', ' . $c . ' çocuk';
    return $metin;
}

/** Bir rezervasyon grubunun okunur özeti (bildirim + panel listesi ortak) */
function bl_grup_ozeti(array $g)
{
    $ana = $g['ana'];
    $havalimani = trim((string)($ana['havalimani_kod'] ?: $ana['havalimani']));
    // Bölge adları "Side Transfer" biçiminde; bildirimde kısa hali yeter: "AYT → Side"
    $bolge = trim((string)preg_replace('/\s+transfer$/iu', '', trim((string)$ana['bolge'])));
    if ($g['gelis']) {
        $rota = ($havalimani ?: 'Havalimanı') . ' → ' . ($bolge ?: 'Bölge');
    } else {
        $rota = ($bolge ?: 'Bölge') . ' → ' . ($havalimani ?: 'Havalimanı');
    }
    $zaman = [];
    if ($g['gelis']) $zaman[] = 'Geliş ' . bl_tarih_kisa($g['gelis']['flight_date'], $g['gelis']['flight_time']);
    if ($g['donus']) $zaman[] = 'Dönüş ' . bl_tarih_kisa($g['donus']['flight_date'], $g['donus']['flight_time']);
    $tur = ($g['gelis'] && $g['donus']) ? 'Geliş + Dönüş' : ($g['gelis'] ? 'Geliş' : 'Dönüş');
    // Yalnız dönüş (Depar) bekleyenler rezervasyon sayfasının "Depar" görünümünde
    $sayfa = $g['gelis'] ? 'bookings.php?view=arrival' : 'bookings.php?view=return';
    return [
        'no'    => (string)$ana['booking_number'],
        'tur'   => $tur,
        'rota'  => $rota,
        'zaman' => implode(' · ', $zaman),
        'kisi'  => bl_kisi_metni($ana),
        'url'   => ADMIN_URL . '/' . $sayfa,
    ];
}

/** Panel 🔔 menüsü için durum: bekleyen sayısı, son web rezervasyonu, son 5 bekleyen */
function bl_durum(PDO $db)
{
    $sayi = bl_bekleyen_sayi($db);
    $webSon = (int)$db->query("SELECT COALESCE(MAX(id), 0) FROM bookings
                               WHERE is_deleted = 0 AND admin_notes LIKE 'Web sitesi rezervasyonu%'")->fetchColumn();
    $st = $db->query(bl_satir_sql() . " WHERE b.booking_status = 'pending' AND b.is_deleted = 0
                                        ORDER BY b.id DESC LIMIT 40");
    $liste = [];
    foreach (bl_grupla($st->fetchAll(PDO::FETCH_ASSOC)) as $g) {
        $o = bl_grup_ozeti($g);
        $ana = $g['ana'];
        $o['id'] = max($g['idler']);
        $o['ad'] = (string)$ana['customer_name'];
        $o['web'] = strpos((string)$ana['admin_notes'], 'Web sitesi rezervasyonu') === 0;
        $geldi = strtotime((string)$ana['created_at']);
        $o['dk'] = $geldi ? max(0, (int)floor((time() - $geldi) / 60)) : null;
        $liste[] = $o;
    }
    usort($liste, function ($a, $b) { return $b['id'] - $a['id']; });
    return ['sayi' => $sayi, 'web_son_id' => $webSon, 'liste' => array_slice($liste, 0, 5)];
}

/* ───────────────────────── Dakikalık görev (cron) ───────────────────────── */

/**
 * Yeni web rezervasyonlarını kayıtlı cihazlara bildirir. Ekrana (cron günlüğüne) yalnız olay olunca yazar.
 * Kural: ilk çalışmada mevcut son rezervasyon başlangıç alınır (eski rezervasyonlar bildirilmez).
 * Gönderim takılırsa (bağlantı yok, bildirim sunucusu meşgul) sonraki dakikalarda 10 kez daha dener.
 */
function bl_cron_calistir(PDO $db)
{
    bl_tablolar($db);
    $baslangic = bl_ayar_al($db, 'baslangic_id');
    if ($baslangic === null || $baslangic === '') {
        $enBuyuk = (int)$db->query("SELECT COALESCE(MAX(id), 0) FROM bookings")->fetchColumn();
        bl_ayar_yaz($db, 'baslangic_id', (string)$enBuyuk);
        return 'Başladı: ' . $enBuyuk . ' numaralı kayıttan sonraki web rezervasyonları bildirilecek.';
    }
    bl_ayar_yaz($db, 'cron_son', date('Y-m-d H:i:s'));
    $db->exec("DELETE FROM admin_bildirim_gonderim WHERE updated_at < DATE_SUB(NOW(), INTERVAL 30 DAY)");

    $st = $db->prepare(bl_satir_sql() . "
        LEFT JOIN admin_bildirim_gonderim g ON g.booking_id = b.id
        WHERE b.id > ? AND b.is_deleted = 0
          AND b.admin_notes LIKE 'Web sitesi rezervasyonu%'
          AND b.created_at >= DATE_SUB(NOW(), INTERVAL 2 DAY)
          AND (g.booking_id IS NULL OR g.durum = 'bekliyor')
        ORDER BY b.id LIMIT 40");
    $st->execute([(int)$baslangic]);
    $satirlar = $st->fetchAll(PDO::FETCH_ASSOC);
    if (!$satirlar) return '';

    $denemeSt = $db->prepare("SELECT deneme FROM admin_bildirim_gonderim WHERE booking_id = ?");
    $isaretle = $db->prepare("INSERT INTO admin_bildirim_gonderim (booking_id, durum, deneme, updated_at) VALUES (?, ?, ?, ?)
                              ON DUPLICATE KEY UPDATE durum = VALUES(durum), deneme = VALUES(deneme), updated_at = VALUES(updated_at)");
    $aboneler = $db->query("SELECT ab.* FROM admin_bildirim_abonelik ab
                            JOIN users u ON u.id = ab.user_id AND u.is_active = 1
                            ORDER BY ab.id")->fetchAll(PDO::FETCH_ASSOC);
    $vapid = $aboneler ? bl_vapid($db) : null;
    $sayi = bl_bekleyen_sayi($db);
    $simdi = date('Y-m-d H:i:s');
    $gunluk = [];

    foreach (array_slice(bl_grupla($satirlar), 0, 10) as $g) {
        $o = bl_grup_ozeti($g);
        $durum = 'gonderildi';
        $deneme = 0;
        if (!$aboneler) {
            $durum = 'cihaz_yok';
        } else {
            $denemeSt->execute([$g['idler'][0]]);
            $deneme = (int)$denemeSt->fetchColumn() + 1;
            $yuk = json_encode([
                'title' => 'Yeni rezervasyon · ' . $o['tur'],
                'body'  => $o['no'] . ' · ' . $o['kisi'] . "\n" . $o['rota'] . "\n" . $o['zaman'],
                'url'   => $o['url'],
                'tag'   => 'rz-' . $g['anahtar'],
                'sayi'  => $sayi,
                'icon'  => SITE_URL . '/android-chrome-192x192.png',
                'badge' => ADMIN_URL . '/assets/img/bildirim-rozet.png',
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $ok = 0; $gecici = 0; $kalici = 0;
            foreach ($aboneler as $abone) {
                try {
                    $s = bl_sonuc_isle($db, $abone, bl_gonder($abone, $yuk, $vapid));
                } catch (Throwable $e) {
                    $s = 'kalici';
                    $gunluk[] = '  cihaz ' . $abone['id'] . ': ' . $e->getMessage();
                }
                if ($s === 'ok') $ok++; elseif ($s === 'gecici') $gecici++; else $kalici++;
            }
            if ($ok === 0 && $gecici > 0) $durum = $deneme >= 10 ? 'basarisiz' : 'bekliyor';
            elseif ($ok === 0) $durum = 'basarisiz';
            $gunluk[] = $o['no'] . ' → ' . $ok . '/' . count($aboneler) . ' cihaz' . ($durum === 'bekliyor' ? ' (sonra tekrar denenecek)' : '');
        }
        foreach ($g['idler'] as $id) $isaretle->execute([$id, $durum, $deneme, $simdi]);
        if ($durum === 'cihaz_yok') $gunluk[] = $o['no'] . ' → kayıtlı cihaz yok';
    }
    return implode("\n", $gunluk);
}
