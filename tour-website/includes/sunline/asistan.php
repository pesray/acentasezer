<?php
/**
 * Site asistanı (sağ altta açılır / kapanır sohbet balonu) — Sezer 2026-12-16
 *
 * Panel: Anasayfa & Tema > "Site Asistanı" düğmesi (global.assistant). Kapalıyken sitede hiçbir şey basılmaz.
 * Kurallıdır (yapay zekâ / dış servis yok, ziyaretçinin yazdığı hiçbir yere gönderilmez):
 *   bölge → kişi sayısı → tek yön / gidiş-dönüş → tarih → fiyat → WhatsApp'tan devam / online rezervasyon
 * Sorulara sitedeki SSS cevaplarıyla yanıt verir (SSS sayfasıyla aynı kaynak).
 * Fiyatlar rezervasyon penceresiyle aynı veriden (window.SL) okunur; ziyaretçinin seçtiği para biriminde.
 * Ön yüz: assets/js/sl-asistan.js (+ assets/css/sl-asistan.css, betik kendisi yükler). Çağıran: includes/footer.php
 *
 * PHP 7.4 uyumlu.
 */

if (!function_exists('sl_assistant_on')) {

/** Asistan açık mı? (panel düğmesi + WhatsApp numarası olmalı) */
function sl_assistant_on() {
    $g = sl_section('global');
    return !empty($g['assistant']) && sl_whatsapp_number() !== '';
}

/** SSS: Admin > SSS kayıtları; yoksa Anasayfa & Tema > SSS bölümü (pages/faq.php ile aynı kural) */
function sl_assistant_faq() {
    $lang = sl_lang();
    $items = [];
    try {
        $st = getDB()->prepare("
            SELECT f.question, f.answer, ft.question AS t_q, ft.answer AS t_a
            FROM faqs f
            LEFT JOIN faq_translations ft ON f.id = ft.faq_id AND ft.language_code = ?
            WHERE f.is_active = 1
            ORDER BY f.sort_order, f.id
        ");
        $st->execute([$lang]);
        foreach ($st->fetchAll() as $r) {
            $q = trim((string)($r['t_q'] ?? '')) !== '' ? $r['t_q'] : ($lang === sl_default_lang_code() ? $r['question'] : '');
            $a = trim((string)($r['t_a'] ?? '')) !== '' ? $r['t_a'] : ($lang === sl_default_lang_code() ? $r['answer'] : '');
            if (trim((string)$q) !== '' && trim((string)$a) !== '') $items[] = ['q' => trim((string)$q), 'a' => trim(strip_tags((string)$a))];
        }
    } catch (Exception $e) {}
    if (!$items) {
        $faq = sl_section('faq');
        foreach ((array)($faq['items'] ?? []) as $it) {
            $q = trim((string)($it['q'] ?? ''));
            $a = trim(strip_tags((string)($it['a'] ?? '')));
            if ($q !== '' && $a !== '') $items[] = ['q' => $q, 'a' => $a];
        }
    }
    return array_slice($items, 0, 40);
}

/**
 * Sayfaya gömülen veri (window.SLA).
 * $alts: header.php'deki dil => aynı sayfanın o dildeki adresi (asistanın dil menüsü)
 */
function sl_assistant_payload($alts = []) {
    // Hızlı seçim düğmeleri: öne çıkan bölgeler (fiyatı olan), yoksa ilk bölgeler
    $pop = [];
    foreach (sl_bookable_destinations(true) as $d) {
        if (!empty($d['min'])) $pop[] = (string)$d['id'];
    }
    if (!$pop) {
        foreach (sl_bookable_destinations(false) as $d) {
            if (!empty($d['min'])) $pop[] = (string)$d['id'];
        }
    }

    // Dil menüsü: TR, EN, DE, RU, sonra diğerleri (header.php ile aynı sıra)
    $order = ['tr' => 1, 'en' => 2, 'de' => 3, 'ru' => 4, 'ar' => 5];
    $langs = getActiveLanguages();
    usort($langs, function ($a, $b) use ($order) {
        $x = ($order[$a['code']] ?? 9) <=> ($order[$b['code']] ?? 9);
        return $x !== 0 ? $x : ((int)$a['sort_order'] <=> (int)$b['sort_order']);
    });
    $lm = [];
    foreach ($langs as $l) {
        $c = (string)$l['code'];
        $u = (is_array($alts) && !empty($alts[$c])) ? (string)$alts[$c] : langUrl('', $c);
        $lm[] = ['c' => $c, 'u' => $u];
    }

    $site = trim((string)getSetting('site_name', 'Sunline VIP Transfer'));
    $brand = trim((string)strtok($site, ' ')) ?: 'Sunline';

    return [
        'lang' => sl_lang(),
        'brand' => $brand,
        'logo' => SITE_URL . '/android-chrome-192x192.png',
        'css' => ASSETS_URL . 'css/sl-asistan.css?v=' . SL_ASSET_VER,
        'pop' => array_slice($pop, 0, 8),
        'faq' => sl_assistant_faq(),
        'langs' => $lm,
        // Sitenin kendi çevirileri (Anasayfa & Tema / çeviri tablosu): asistan da aynı ifadeleri kullanır
        't' => [
            'airport' => sl_t('airport'),
            'per_vehicle' => sl_t('per_vehicle'),
            'cash' => sl_t('cash'),
            'wa_hello' => sl_t('wa_hello'),
        ],
    ];
}

}
