<?php
/**
 * Panel bildirimleri API (🔔 menüsü)
 *   GET  ?islem=durum      → onay bekleyen sayısı + son 5 bekleyen (panel 30 sn'de bir sorar)
 *   GET  ?islem=anahtar    → sunucunun bildirim anahtarı (cihaz kaydı için)
 *   POST islem=abone_ol    → bu cihazı bildirim listesine ekle (endpoint, p256dh, auth)
 *   POST islem=abone_sil   → bu cihazı listeden çıkar
 *   POST islem=deneme      → bu cihaza deneme bildirimi gönder
 * POST'lar güvenlik anahtarı (X-CSRF-Token) ister. Rezervasyon kayıtlarını yalnız okur.
 */

require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/bildirim.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function bl_api_cikis(array $veri, $kod = 200)
{
    http_response_code($kod);
    echo json_encode($veri, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if (!isAdminLoggedIn()) bl_api_cikis(['ok' => false, 'giris' => false, 'mesaj' => 'Oturum kapalı.'], 401);

$post  = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
$islem = $post ? (string)($_POST['islem'] ?? '') : (string)($_GET['islem'] ?? '');
if ($post && !validateCSRFToken($_SERVER['HTTP_X_CSRF_TOKEN'] ?? $_POST['csrf_token'] ?? '')) {
    bl_api_cikis(['ok' => false, 'mesaj' => 'Güvenlik doğrulaması başarısız. Sayfayı yenileyip tekrar deneyin.'], 403);
}
$kullaniciId = (int)$_SESSION['admin_id'];
// Bundan sonra oturuma yazılmıyor: açık bırakmak diğer panel isteklerini bekletirdi
session_write_close();

try {
    $db = getDB();

    if (!$post && $islem === 'durum') {
        bl_api_cikis(['ok' => true] + bl_durum($db));
    }

    if (!$post && $islem === 'anahtar') {
        $vapid = bl_vapid($db);
        bl_api_cikis(['ok' => true, 'anahtar' => bl_b64u($vapid['acik'])]);
    }

    if ($post && in_array($islem, ['abone_ol', 'abone_sil', 'deneme'], true)) {
        bl_tablolar($db);
        $endpoint = trim((string)($_POST['endpoint'] ?? ''));
        if (!bl_endpoint_gecerli($endpoint)) bl_api_cikis(['ok' => false, 'mesaj' => 'Bu cihazın bildirim adresi tanınmadı.'], 400);
        $hash = hash('sha256', $endpoint);

        if ($islem === 'abone_ol') {
            $p256dh = trim((string)($_POST['p256dh'] ?? ''));
            $auth   = trim((string)($_POST['auth'] ?? ''));
            $uaHam = bl_b64u_coz($p256dh);
            if (strlen($uaHam) !== 65 || $uaHam[0] !== "\x04" || strlen(bl_b64u_coz($auth)) !== 16) {
                bl_api_cikis(['ok' => false, 'mesaj' => 'Cihaz anahtarı geçersiz.'], 400);
            }
            $simdi = date('Y-m-d H:i:s');
            $cihaz = mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 250);
            $db->prepare("INSERT INTO admin_bildirim_abonelik
                              (user_id, endpoint_hash, endpoint, p256dh, auth, cihaz, hata_sayisi, created_at, updated_at)
                          VALUES (?, ?, ?, ?, ?, ?, 0, ?, ?)
                          ON DUPLICATE KEY UPDATE user_id = VALUES(user_id), p256dh = VALUES(p256dh), auth = VALUES(auth),
                              cihaz = VALUES(cihaz), hata_sayisi = 0, son_hata = NULL, updated_at = VALUES(updated_at)")
               ->execute([$kullaniciId, $hash, $endpoint, $p256dh, $auth, $cihaz, $simdi, $simdi]);
            bl_api_cikis(['ok' => true]);
        }

        if ($islem === 'abone_sil') {
            $db->prepare("DELETE FROM admin_bildirim_abonelik WHERE endpoint_hash = ?")->execute([$hash]);
            bl_api_cikis(['ok' => true]);
        }

        // deneme
        $st = $db->prepare("SELECT * FROM admin_bildirim_abonelik WHERE endpoint_hash = ?");
        $st->execute([$hash]);
        $abone = $st->fetch(PDO::FETCH_ASSOC);
        if (!$abone) bl_api_cikis(['ok' => false, 'mesaj' => 'Bu cihaz kayıtlı değil; bildirimleri kapatıp yeniden açın.'], 404);
        $yuk = json_encode([
            'title' => 'Deneme bildirimi',
            'body'  => 'Bildirimler bu cihazda açık. Yeni web rezervasyonu gelince böyle haber verilecek.',
            'url'   => ADMIN_URL . '/bookings.php?view=arrival',
            'tag'   => 'deneme',
            'sayi'  => bl_bekleyen_sayi($db),
            'icon'  => SITE_URL . '/android-chrome-192x192.png',
            'badge' => ADMIN_URL . '/assets/img/bildirim-rozet.png',
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $sonuc = bl_gonder($abone, $yuk, bl_vapid($db), 300);
        $durum = bl_sonuc_isle($db, $abone, $sonuc);
        if ($durum === 'ok') bl_api_cikis(['ok' => true, 'mesaj' => 'Gönderildi; birkaç saniye içinde gelir.']);
        bl_api_cikis(['ok' => false, 'mesaj' => 'Gönderilemedi (' . ($sonuc['hata'] ?: 'HTTP ' . $sonuc['kod']) . ').'], 502);
    }

    bl_api_cikis(['ok' => false, 'mesaj' => 'Geçersiz istek.'], 400);
} catch (Throwable $e) {
    error_log('[bildirim api] ' . $e->getMessage());
    bl_api_cikis(['ok' => false, 'mesaj' => 'Sunucu hatası: ' . $e->getMessage()], 500);
}
