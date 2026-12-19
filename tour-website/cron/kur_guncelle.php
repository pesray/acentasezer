<?php
/**
 * Raporlar için TCMB döviz kurları → rapor_tcmb_kur tablosu (Sezer, 2026-12-19: Raporlar ilk açılışta TCMB'yi
 * bekliyordu, 2-3 tıklamada açılıyordu). Sayfa artık kuru buradan okur; cron çalışmazsa eskisi gibi TCMB'ye sorar.
 * cPanel Cron saatte bir çalıştırır (yalnız komut satırından; tarayıcıdan açılırsa 404):
 *   5 * * * *  /opt/alt/php74/usr/bin/php -q /home/ahmetkes/sunlineviptransfer.com/app/cron/kur_guncelle.php >> /home/ahmetkes/kur-cron.log 2>&1
 * Yalnız rapor_tcmb_kur tablosuna yazar (yayınlanmış kur değişmez). İş mantığı: admin/includes/rapor_ortak.php rp_kur_cron
 * Ekrana yalnız yeni kayıt ya da hata olunca yazar (günlük dosyası şişmez).
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// config.php oturum başlatır; komut satırında oturum gerekmez. Diske hiçbir şey yazmayan boş depo (bildirim_gonder.php ile aynı).
session_set_save_handler(new class implements SessionHandlerInterface {
    public function open($yol, $ad) { return true; }
    public function close() { return true; }
    public function read($id) { return ''; }
    public function write($id, $veri) { return true; }
    public function destroy($id) { return true; }
    public function gc($omur) { return true; }
}, true);
ini_set('session.use_cookies', '0');

require_once dirname(__DIR__) . '/config/config.php';
define('RAPOR_SAYFASI', 1); // rapor_ortak.php yalnız rapor sayfalarından ve bu komut satırı betiğinden yüklenir
require_once dirname(__DIR__) . '/admin/includes/rapor_ortak.php';

set_time_limit(110);

// Bir önceki çalışma hâlâ sürüyorsa ikinciyi başlatma
$kilit = @fopen(sys_get_temp_dir() . '/sunline_kur_' . md5(__DIR__) . '.lock', 'c');
if (!$kilit || !flock($kilit, LOCK_EX | LOCK_NB)) exit(0);

try {
    $sonuc = rp_kur_cron(getDB());
    if ($sonuc !== '') echo date('Y-m-d H:i:s') . ' ' . $sonuc . "\n";
} catch (Throwable $e) {
    echo date('Y-m-d H:i:s') . ' HATA ' . $e->getMessage() . "\n";
    exit(1);
}
