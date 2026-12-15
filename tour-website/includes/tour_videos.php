<?php
/**
 * Tur videoları — ortak kurallar (admin/tours.php kaydı + sitedeki tur sayfası)
 * tours.videos: JSON dizi; her öğe ya Medya'dan seçilen video dosyasının yolu ("general/123_ab.mp4")
 * ya da YouTube adresi (kayıtta tek biçime çevrilir: ".../watch?v=ID" ya da ".../shorts/ID").
 * Başka hiçbir şey kabul edilmez (yanlış/zararlı adres kaydedilmez, sitede de basılmaz).
 */

if (!defined('TOUR_VIDEOS_MAX')) define('TOUR_VIDEOS_MAX', 10);

/**
 * Tek öğeyi çözümler.
 * Dönüş: ['t' => 'yt', 'id' => YouTube kimliği, 's' => dikey (Shorts) mi, 'v' => kayıt biçimi]
 *     ya da ['t' => 'f', 'p' => dosya yolu, 'm' => MIME, 'v' => kayıt biçimi]; geçersizse null
 */
function tour_video_parse($s) {
    if (!is_string($s)) return null;
    $s = trim($s);
    if ($s === '' || strlen($s) > 500) return null;

    // Medya'dan seçilen video dosyası (uploads altındaki yol)
    if (!preg_match('~^[a-z][a-z0-9+.\-]*:~i', $s) && strpos($s, '//') !== 0) {
        if (strlen($s) <= 255 && strpos($s, '..') === false
            && preg_match('~^[A-Za-z0-9][A-Za-z0-9_\-/.]*\.(mp4|webm|ogv)$~i', $s, $m)) {
            $mime = ['mp4' => 'video/mp4', 'webm' => 'video/webm', 'ogv' => 'video/ogg'][strtolower($m[1])];
            return ['t' => 'f', 'p' => $s, 'm' => $mime, 'v' => $s];
        }
        // "youtu.be/…", "www.youtube.com/…" gibi başında https olmadan yapıştırılan adres
        if (!preg_match('~^(www\.|m\.)?(youtube\.com|youtu\.be|youtube-nocookie\.com)/~i', $s)) return null;
        $s = 'https://' . $s;
    }

    $u = parse_url($s);
    if (!$u || empty($u['host']) || !in_array(strtolower($u['scheme'] ?? ''), ['http', 'https'], true)) return null;
    $host = preg_replace('~^(www\.|m\.)~', '', strtolower($u['host']));
    $parts = explode('/', $u['path'] ?? '');
    $id = '';
    $short = false;
    if ($host === 'youtu.be') {
        $id = $parts[1] ?? '';
    } elseif ($host === 'youtube.com' || $host === 'youtube-nocookie.com') {
        $p1 = $parts[1] ?? '';
        if ($p1 === 'watch') {
            parse_str($u['query'] ?? '', $q);
            $id = is_string($q['v'] ?? null) ? $q['v'] : '';
        } elseif ($p1 === 'shorts') {
            $id = $parts[2] ?? '';
            $short = true;
        } elseif ($p1 === 'embed' || $p1 === 'live' || $p1 === 'v') {
            $id = $parts[2] ?? '';
        }
    }
    if (!preg_match('~^[A-Za-z0-9_-]{11}$~', $id)) return null;
    return [
        't' => 'yt', 'id' => $id, 's' => $short,
        'v' => $short ? 'https://www.youtube.com/shorts/' . $id : 'https://www.youtube.com/watch?v=' . $id,
    ];
}

/** Liste (JSON metni ya da dizi) → geçerli öğeler; tekrarlar atılır, en çok TOUR_VIDEOS_MAX */
function tour_videos_list($raw) {
    $list = is_array($raw) ? $raw : json_decode((string)$raw, true);
    $out = [];
    if (!is_array($list)) return $out;
    $seen = [];
    foreach ($list as $s) {
        $v = tour_video_parse($s);
        if (!$v) continue;
        $key = $v['t'] === 'yt' ? 'yt:' . $v['id'] : 'f:' . $v['p'];
        if (isset($seen[$key])) continue;
        $seen[$key] = 1;
        $out[] = $v;
        if (count($out) >= TOUR_VIDEOS_MAX) break;
    }
    return $out;
}

/** Kayıt için: geçerli öğelerin kayıt biçimleri (["general/1_a.mp4", "https://www.youtube.com/watch?v=…"]) */
function tour_videos_clean($raw) {
    return array_map(function ($v) { return $v['v']; }, tour_videos_list($raw));
}
