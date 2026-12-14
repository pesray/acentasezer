<?php
/**
 * Panelden girilen rezervasyon tarihleri (Sezer, 2026-12-15): yıl en fazla 4 hane, 01.01.2026'dan önce tarih yok.
 * Tarayıcıda tarih kutuları zaten sınırlı (min / max, bookings.php); burada sunucu da denetler (eski sayfa,
 * başka tarayıcı vb.). Boş tarih eskisi gibi serbest. Kullanan: api/bookings.php, api/inter_transfers.php.
 */

if (!defined('RZ_TARIH_EN_ERKEN')) {
    define('RZ_TARIH_EN_ERKEN', '2026-01-01');
}

/** Tarih uygunsa null, değilse kullanıcıya gösterilecek hata metni. $ad = alanın adı ("Uçuş tarihi" gibi). */
function rzTarihHatasi($deger, $ad) {
    $deger = trim((string)$deger);
    if ($deger === '') return null;
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $deger, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
        return $ad . ' geçersiz. Gün, ay ve 4 haneli yıl girin (ör. ' . date('d.m.Y') . ').';
    }
    if ($deger < RZ_TARIH_EN_ERKEN) {
        return $ad . ' ' . date('d.m.Y', strtotime(RZ_TARIH_EN_ERKEN)) . ' tarihinden önce olamaz (girilen: ' . $m[3] . '.' . $m[2] . '.' . $m[1] . ').';
    }
    return null;
}

/** Birden çok alanı denetler: [[POST alanı, ad], ...] → ilk hatada JSON hata yanıtı verip durur. */
function rzTarihleriDenetle(array $alanlar) {
    foreach ($alanlar as $a) {
        $hata = rzTarihHatasi($_POST[$a[0]] ?? '', $a[1]);
        if ($hata !== null) jsonResponse(false, $hata);
    }
}
