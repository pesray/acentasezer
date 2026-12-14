<?php
/**
 * Eski adreslerden yeni adreslere kalıcı yönlendirme (301)
 * (Sezer, 2026-12-15: GSC 404 eski adresler)
 *
 * Google Search Console'da 404 veren eski adresleri doğru sayfaya taşır.
 * Yalnız aşağıdaki TAM yol eşleşmelerinde çalışır (sorgu dizesi hariç,
 * sondaki / index.php'de zaten temizleniyor). Diğer adreslerin davranışı değişmez.
 */

/**
 * Eski yol eşleşirse 301 ile yeni adrese yönlendirir ve çıkar.
 *
 * @param string $fullPath Base path çıkarılmış, / işaretleri kırpılmış yol (örn. "transferler/goynuk-transfer")
 */
function eskiAdresYonlendir($fullPath)
{
    // Eski yol => [dil kodu, yeni yol]
    static $harita = [
        'transferler'                       => ['tr', 'transferler'],
        'transferler/goynuk-transfer'       => ['tr', 'transferler/goynuk-transfer'],
        'transferler/beldibi-transfer'      => ['tr', 'transferler/beldibi-transfer'],
        'transferler/turkler-transfer'      => ['tr', 'transferler/turkler-transfer'],
        'transferler/camyuva-transfer'      => ['tr', 'transferler/camyuva-transfer'],
        'transferler/avsallar-transfer'     => ['tr', 'transferler/avsallar-transfer'],
        'de/sss'                            => ['de', 'faq'],
        'de/turlar-de/land-of-legends'      => ['de', 'touren/land-of-legends'],
    ];

    if (!isset($harita[$fullPath])) {
        return;
    }

    [$hedefDil, $hedefYol] = $harita[$fullPath];
    header('Location: ' . langUrl($hedefYol, $hedefDil), true, 301);
    exit;
}
