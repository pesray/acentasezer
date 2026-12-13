<?php
/**
 * Yeni web rezervasyonu → panel bildirimi (telefon / bilgisayar).
 * cPanel Cron her dakika çalıştırır (yalnız komut satırından; tarayıcıdan açılırsa 404):
 *   * * * * *  php /home/ahmetkes/sunlineviptransfer.com/app/cron/bildirim_gonder.php >> /home/ahmetkes/bildirim-cron.log 2>&1
 * Rezervasyon koduna dokunmaz; bookings tablosunu yalnız okur. İş mantığı: admin/includes/bildirim.php
 * Ekrana yalnız olay olunca yazar (günlük dosyası şişmez).
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// config.php oturum başlatır; komut satırında oturum gerekmez. Diske hiçbir şey yazmayan boş depo:
// sunucuda oturum klasörüne yazma izni olmasa da günlüğe her dakika uyarı düşmesin.
session_set_save_handler(new class implements SessionHandlerInterface {
    public function open($yol, $ad) { return true; }
    public function close() { return true; }
    public function read($id) { return ''; }
    public function write($id, $veri) { return true; }
    public function destroy($id) { return true; }
    public function gc($omur) { return true; }
}, true);
ini_set('session.use_cookies', '0');

require_once dirname(__DIR__) . '/admin/includes/bildirim.php';

set_time_limit(55);

// Bir önceki dakika hâlâ çalışıyorsa ikinciyi başlatma
$kilit = @fopen(sys_get_temp_dir() . '/sunline_bildirim_' . md5(__DIR__) . '.lock', 'c');
if (!$kilit || !flock($kilit, LOCK_EX | LOCK_NB)) exit(0);

try {
    $sonuc = bl_cron_calistir(getDB());
    if ($sonuc !== '') echo date('Y-m-d H:i:s') . ' ' . str_replace("\n", "\n                    ", $sonuc) . "\n";
} catch (Throwable $e) {
    echo date('Y-m-d H:i:s') . ' HATA ' . $e->getMessage() . "\n";
    exit(1);
}
