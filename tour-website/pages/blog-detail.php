<?php
/**
 * Blog yazısı detay
 */

require_once dirname(__DIR__) . '/config/config.php';
require_once INCLUDES_PATH . 'sunline/core.php';
require_once INCLUDES_PATH . 'schema.php';

if (!function_exists('sl_blog_sales')) {
    /**
     * Blog → satış: yazının bahsettiği bölgeler, yazının link verdiği transfer sayfalarından bulunur
     * (sl_dest_guides'ın tersi; elle eşleştirme yok). Yalnız fiyatı olan bölgeler.
     *  'one'  → tek bölge: başlıkta geçen tek bölge ya da açıkça en çok link verilen
     *  'list' → birden çok bölge (en fazla 6, sitedeki sırayla)
     * Hiç bölge linki yoksa (genel yazı): blogda en çok yazının link verdiği bölgeler.
     */
    function sl_blog_sales($html, $title, $lang) {
        $dests = [];
        foreach (sl_bookable_destinations() as $i => $d) {
            if (empty($d['min'])) continue;
            $path = (string)parse_url((string)$d['url'], PHP_URL_PATH);
            if ($path === '' || $path === '/') continue;
            $d['_o'] = $i;
            $d['_rx'] = '#' . preg_quote($path, '#') . '(?=[\'"\#?])#u';
            $dests[] = $d;
        }
        if (!$dests) return ['mode' => 'none', 'items' => []];
        $strip = function ($x) { return $x['d']; };
        $byOrder = function ($a, $b) { return $a['d']['_o'] <=> $b['d']['_o']; };

        $linked = [];
        foreach ($dests as $d) {
            $n = preg_match_all($d['_rx'], (string)$html);
            if (!$n) continue;
            $pos = -1;
            if ($d['place'] !== '' && preg_match('/(?<!\pL)' . preg_quote($d['place'], '/') . '/iu', (string)$title, $m, PREG_OFFSET_CAPTURE)) {
                $pos = $m[0][1];
            }
            $linked[] = ['d' => $d, 'n' => $n, 'pos' => $pos];
        }

        if ($linked) {
            $own = array_values(array_filter($linked, function ($x) { return $x['pos'] >= 0; }));
            if (count($own) === 1) return ['mode' => 'one', 'items' => [$own[0]['d']]];
            if ($own) {
                usort($own, function ($a, $b) { return $a['pos'] <=> $b['pos']; });
                return ['mode' => 'list', 'items' => array_map($strip, array_slice($own, 0, 6))];
            }
            usort($linked, function ($a, $b) { return $a['n'] !== $b['n'] ? $b['n'] <=> $a['n'] : $a['d']['_o'] <=> $b['d']['_o']; });
            if (count($linked) === 1 || $linked[0]['n'] > $linked[1]['n']) return ['mode' => 'one', 'items' => [$linked[0]['d']]];
            usort($linked, $byOrder);
            return ['mode' => 'list', 'items' => array_map($strip, array_slice($linked, 0, 6))];
        }

        // Genel yazı: blogda en çok yazının link verdiği bölgeler
        $cnt = [];
        try {
            $st = getDB()->prepare("
                SELECT bp.content, bpt.content AS t_content
                FROM blog_posts bp
                LEFT JOIN blog_post_translations bpt ON bpt.post_id = bp.id AND bpt.language_code = ?
                WHERE bp.status = 'published' AND " . blogYayindaSql() . "
            ");
            $st->execute([$lang]);
            $isDef = ($lang === sl_default_lang_code());
            foreach ($st->fetchAll() as $r) {
                $c = trim((string)$r['t_content']) !== '' ? (string)$r['t_content'] : ($isDef ? (string)$r['content'] : '');
                if ($c === '') continue;
                foreach ($dests as $k => $d) {
                    if (preg_match($d['_rx'], $c)) $cnt[$k] = ($cnt[$k] ?? 0) + 1;
                }
            }
        } catch (Exception $e) {}
        $top = [];
        foreach ($cnt as $k => $c) $top[] = ['d' => $dests[$k], 'n' => $c];
        usort($top, function ($a, $b) { return $a['n'] !== $b['n'] ? $b['n'] <=> $a['n'] : $a['d']['_o'] <=> $b['d']['_o']; });
        $top = array_slice($top, 0, 6);
        usort($top, $byOrder);
        $items = $top ? array_map($strip, $top) : array_slice($dests, 0, 6);
        return ['mode' => 'list', 'items' => $items];
    }

    /** Yazıyı ortadaki kutu için ikiye böler: ilk bölümden sonra, metnin ~%45'ine en yakın <h2>'nin önünden */
    function sl_blog_split($html) {
        $html = (string)$html;
        if (!preg_match_all('/<h2[\s>]/i', $html, $m, PREG_OFFSET_CAPTURE) || count($m[0]) < 2) return [$html, ''];
        $target = strlen($html) * 0.45;
        $best = -1;
        $bestD = PHP_INT_MAX;
        foreach ($m[0] as $k => $hit) {
            if ($k === 0) continue;
            $dist = abs($hit[1] - $target);
            if ($dist < $bestD) { $bestD = $dist; $best = $hit[1]; }
        }
        return [substr($html, 0, $best), substr($html, $best)];
    }
}

if (!function_exists('sl_blog_faq')) {
    /** Çeviriler'de anahtar yoksa dile göre yedek metin */
    function sl_blog_txt($key, $map, $lang) {
        $t = sl_t($key);
        return $t !== $key ? $t : ($map[$lang] ?? $map['en']);
    }

    /** "Kısaca" kutusu metni: özetin başındaki "Kısa cevap:" vb. ön eki kutu başlığıyla tekrar etmesin */
    function sl_blog_quick($excerpt) {
        $t = trim((string)$excerpt);
        $t = preg_replace('/^(kısa cevap|kısaca|short answer|in short|kurz gesagt|kurze antwort|коротко|кратко|краткий ответ)\s*[:：]\s*/iu', '', $t);
        return $t === '' ? '' : mb_strtoupper(mb_substr($t, 0, 1)) . mb_substr($t, 1);
    }

    /** HTML parçasını düz metne çevirir; tablo satırları "hücre – hücre; ", liste maddeleri "; " ile ayrılır */
    function sl_blog_plain($h) {
        $h = preg_replace('/<(script|style)[^>]*>.*?<\/\1>/isu', ' ', (string)$h);
        $h = preg_replace(['/<\/t[dh]>/iu', '/<\/tr>/iu', '/<\/li>/iu', '/<br\s*\/?>|<\/p>|<\/h\d>/iu'], ["\x1F", "\x1E", "\x1E", ' '], $h);
        $t = html_entity_decode(strip_tags($h), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $t = preg_replace(['/[\s\x1F]*\x1E[\s\x1E]*/u', '/\s*\x1F\s*/u', '/\s+/u'], ['; ', ' – ', ' '], $t);
        return trim(preg_replace('/(^[;\s]+|[;\s]+$)/u', '', $t));
    }

    /** Yazının soru biçimindeki ara başlıklarından (h2/h3, "?" / "？" / Arapça "؟" ile biten) SSS listesi — FAQPage şeması için.
     *  Cevap: başlıktan bir sonraki h2/h3'e kadarki metin, en çok ~900 karakter (cümle sonundan kesilir). */
    function sl_blog_faq($html) {
        $parts = preg_split('/(<h[23][^>]*>.*?<\/h[23]>)/isu', (string)$html, -1, PREG_SPLIT_DELIM_CAPTURE);
        $out = [];
        for ($i = 1, $n = count($parts); $i < $n; $i += 2) {
            $q = sl_blog_plain($parts[$i]);
            if (!preg_match('/[?？؟]$/u', $q)) continue;
            $a = sl_blog_plain($parts[$i + 1] ?? '');
            if (mb_strlen($a) < 20) continue;
            if (mb_strlen($a) > 900) {
                $cut = mb_substr($a, 0, 900);
                $p = max((int)mb_strrpos($cut, '. '), (int)mb_strrpos($cut, '! '), (int)mb_strrpos($cut, '? '));
                $a = $p > 300 ? mb_substr($cut, 0, $p + 1) : preg_replace('/\s+\S*$/u', '', $cut) . '…';
            }
            $out[] = ['q' => $q, 'a' => $a];
        }
        return $out;
    }
}

$slug = $_GET['slug'] ?? '';
$lang = sl_lang();
$db = getDB();

$stmt = $db->prepare("
    SELECT bp.*, bpt.title AS t_title, bpt.slug AS t_slug, bpt.content AS t_content, bpt.excerpt AS t_excerpt,
           bpt.meta_title AS t_mt, bpt.meta_description AS t_md, bpt.id AS t_id, bpt.updated_at AS t_upd,
           u.full_name AS author_name
    FROM blog_posts bp
    LEFT JOIN blog_post_translations bpt ON bp.id = bpt.post_id AND bpt.language_code = ?
    LEFT JOIN users u ON bp.author_id = u.id
    WHERE (bpt.slug = ? OR bp.slug = ?) AND bp.status = 'published' AND " . blogYayindaSql() . "
    LIMIT 1
");
$stmt->execute([$lang, $slug, $slug]);
$post = $stmt->fetch();

if (!$post) {
    http_response_code(404);
    include __DIR__ . '/404.php';
    exit;
}

$hasT = !empty($post['t_id']) && trim((string)$post['t_title']) !== '';
$title = $hasT ? $post['t_title'] : $post['title'];
$content = $hasT && trim((string)$post['t_content']) !== '' ? $post['t_content'] : (string)$post['content'];
$excerpt = $hasT && trim((string)$post['t_excerpt']) !== '' ? $post['t_excerpt'] : (string)$post['excerpt'];
$postSlug = $hasT && trim((string)$post['t_slug']) !== '' ? $post['t_slug'] : $post['slug'];
$blogSlug = getPageSlugByKey('blog');
$postUrl = langUrl($blogSlug . '/' . $postSlug);

if ($postSlug !== $slug) {
    header('Location: ' . $postUrl, true, 301);
    exit;
}

try {
    // updated_at = updated_at: okunma sayacı yazının "son güncelleme" tarihini (sitemap lastmod, dateModified) değiştirmesin
    $db->prepare("UPDATE blog_posts SET view_count = view_count + 1, updated_at = updated_at WHERE id = ?")->execute([$post['id']]);
} catch (Exception $e) {}

$blogSec = sl_section('blog');
$blogTitle = trim((string)($blogSec['title'] ?? '')) !== '' ? $blogSec['title'] : sl_t('blog_t');
$img = !empty($post['featured_image']) ? getMediaUrl($post['featured_image']) : '';
$mt = $hasT ? (string)$post['t_mt'] : (string)$post['meta_title'];
$md = $hasT ? (string)$post['t_md'] : (string)$post['meta_description'];

$seoTitle = trim($mt) !== '' ? $mt : $title . ' · ' . getSetting('site_name', 'Sunline VIP Transfer');
$metaDescription = trim($md) !== '' ? $md : ($excerpt !== '' ? $excerpt : mb_substr(trim(strip_tags($content)), 0, 160));
$canonicalUrl = $postUrl;
$ogType = 'article';
if ($img !== '') $ogImage = $img;
$bodyClass = 'sl-post';
// Yazıdaki geniş tablolar telefonda sayfayı yana taşırmasın: tablo kendi içinde kayar
$extraCss = '<style>@media(max-width:767.98px){.sl-post .prose table{display:block;overflow-x:auto;-webkit-overflow-scrolling:touch}}'
    // Blog → satış kutusu (yazının ortası); renkler temadan, transfer sayfasındaki fiyat kutusuyla aynı
    . '.bcta{--accent:var(--acc-c,#FFD700);margin:2rem 0;padding:20px 22px;border-radius:18px;background:linear-gradient(135deg,var(--card),var(--card2));border:1px solid color-mix(in oklab,var(--accent) 35%,transparent);color:var(--ctext);box-shadow:0 14px 40px rgba(0,0,0,.18);line-height:1.45}'
    . '.prose .bcta a{text-decoration:none}'
    . '.bcta-h{display:flex;align-items:center;gap:.55rem;font-family:var(--ff-d);font-weight:700;font-size:1.15rem;margin-bottom:14px}'
    . '.bcta-h i{color:var(--accent)}'
    . '.bcta-in{display:flex;gap:16px;align-items:center;flex-wrap:wrap}'
    . '.bcta-in .rc-row{flex:1 1 300px;max-width:440px}'
    . '.bcta .rc-rt-p del{color:var(--red);font-weight:700;opacity:.85;text-decoration-thickness:2px}'
    . '.bcta .rc-rt-h{white-space:normal}' // dar ekranda uzun başlık (DE "Hin- und Rückfahrt") kutudan taşmasın
    . '.bcta-act{display:flex;flex-direction:column;gap:8px;flex:1 1 200px}'
    . '.bcta-act .btn{padding:12px 16px}'
    . '.bcta .btn-ghost{color:var(--accent);border-color:var(--accent)}'
    . '.bcta-s{font-size:.85rem;color:var(--cmuted);margin-top:12px}'
    . '.bcta-grid{display:grid;grid-template-columns:repeat(var(--n,3),minmax(0,1fr));gap:10px}'
    . '.bcta .bcta-it{display:flex;flex-direction:column;gap:2px;min-width:0;padding:12px 14px;border-radius:14px;border:1px solid var(--cline);background:color-mix(in oklab,var(--ctext) 3%,transparent);color:var(--ctext);transition:border-color .15s,transform .15s}'
    . '.bcta .bcta-it:hover{border-color:var(--accent);transform:translateY(-1px)}'
    . '.bcta-n{font-weight:700;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}'
    . '.bcta-p{font-size:.8rem;color:var(--cmuted)}'
    . '.bcta-p b{font-size:1.15rem;color:var(--accent);font-weight:800;margin-left:.3rem}'
    . '.bcta-foot{display:flex;align-items:center;justify-content:space-between;gap:10px 16px;flex-wrap:wrap;margin-top:14px}'
    . '.bcta .bcta-foot a:not(.btn){color:var(--accent);font-weight:700}'
    . '.cta-band .bcta-pl{color:var(--accent);font-weight:800;font-size:1.15rem;margin-bottom:.3rem}'
    . '@media(max-width:575.98px){.bcta{padding:16px}.bcta-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.bcta-act{flex-basis:100%}}'
    // "Kısaca" kutusu (yazının başı): kısa net cevap + güncelleme tarihi — okur ve yapay zekâ aramaları önce bunu görür
    . '.qa-box{--accent:var(--acc-c,#FFD700);margin:0 0 2rem;padding:16px 20px;border-radius:16px;border:1px solid color-mix(in oklab,var(--accent) 35%,transparent);border-left:4px solid var(--accent);background:color-mix(in oklab,var(--accent) 7%,transparent)}'
    . '.qa-h{display:flex;align-items:center;gap:.45rem;font-family:var(--ff-d);font-weight:700;font-size:1.05rem;margin-bottom:6px}'
    . '.qa-h i{color:var(--accent)}'
    . '.qa-box .lead-in{color:var(--text);margin:0}'
    . '.qa-d{font-size:.8rem;color:var(--muted);margin-top:8px}'
    . '</style>';
$date = $post['published_at'] ?: $post['created_at'];
// Son içerik değişikliği: çevirisi olan dilde çeviri satırının tarihi (okunma sayacından etkilenmez), yoksa yazınınki
$modified = $hasT && !empty($post['t_upd']) ? $post['t_upd'] : ($post['updated_at'] ?: $date);
if (strtotime($modified) < strtotime($date)) $modified = $date;
$quick = sl_blog_quick($excerpt);
$quickT = sl_blog_txt('blog_quick_t', ['tr' => 'Kısaca', 'en' => 'In short', 'de' => 'Kurz gesagt', 'ru' => 'Коротко'], $lang);
$updT = sl_blog_txt('blog_updated', ['tr' => 'Güncellendi', 'en' => 'Updated', 'de' => 'Aktualisiert', 'ru' => 'Обновлено'], $lang);
$blogFaq = sl_blog_faq($content);
// Bu dilde çevirisi olmayan yazı: kopya içerik olmasın diye dizine eklenmez
if (!$hasT && $lang !== sl_default_lang_code()) $metaRobots = 'noindex, follow';
// hreflang: yalnız yazının çevirisi olan diller (+ varsayılan dil) — çevirisi olmayan dile (ör. ar) bağlantı verilmez
$alternateUrls = [];
try {
    $altSt = $db->prepare("SELECT language_code, slug, title FROM blog_post_translations WHERE post_id = ?");
    $altSt->execute([$post['id']]);
    $altT = [];
    foreach ($altSt->fetchAll() as $altR) {
        if (trim((string)$altR['title']) !== '') $altT[$altR['language_code']] = trim((string)$altR['slug']);
    }
    foreach (getActiveLanguages() as $altL) {
        $altC = $altL['code'];
        if (!isset($altT[$altC]) && $altC !== sl_default_lang_code()) continue;
        $alternateUrls[$altC] = langUrl(getPageSlugByKey('blog', $altC) . '/' . (($altT[$altC] ?? '') !== '' ? $altT[$altC] : $post['slug']), $altC);
    }
} catch (Exception $e) {
    $alternateUrls = [];
}

// Blog → satış: yazının bahsettiği bölgenin fiyatı + rezervasyon/WhatsApp (yazının ortası ve sonu)
$sales = sl_blog_sales($content, $title, $lang);
list($bodyA, $bodyB) = $sales['mode'] !== 'none' ? sl_blog_split($content) : [$content, ''];
$salesOne = $sales['mode'] === 'one' ? $sales['items'][0] : null;
$salesPP = $salesOne ? sl_price_pair($salesOne) : null;
$salesWa = sl_wa_link($salesOne ? $salesOne['title'] : sl_t('wa_hello'));
$salesListT = sl_t('blog_prices_t'); // Çeviriler'den değiştirilebilir; yoksa aşağıdaki metin
if ($salesListT === 'blog_prices_t') {
    $tt = ['tr' => 'Antalya Havalimanı transfer fiyatları', 'en' => 'Antalya Airport transfer prices',
           'de' => 'Transferpreise ab Flughafen Antalya', 'ru' => 'Цены на трансфер из аэропорта Анталии'];
    $salesListT = $tt[$lang] ?? $tt['en'];
}

$pageSchema = [
    getBreadcrumbSchema([
        ['name' => $blogTitle, 'url' => sl_page_url('blog')],
        ['name' => $title, 'url' => $postUrl],
    ]),
    [
        '@context' => 'https://schema.org',
        '@type' => 'BlogPosting',
        'headline' => mb_substr($title, 0, 110),
        'description' => trim(strip_tags($metaDescription)),
        'image' => $img !== '' ? sl_abs_url($img) : sl_logo_urls()['png'],
        'datePublished' => date('c', strtotime($date)),
        'dateModified' => date('c', strtotime($modified)),
        'inLanguage' => $lang,
        'mainEntityOfPage' => $postUrl,
        'author' => ['@type' => 'Organization', 'name' => getSetting('site_name', 'Sunline VIP Transfer')],
        'publisher' => ['@id' => SITE_URL . '/#organization'],
    ],
    // Yazıdaki soru başlıkları + cevapları (Bing/Copilot ve yapay zekâ aramaları soru-cevap olarak okur)
    count($blogFaq) >= 2 ? getFaqSchema($blogFaq) : null,
];

require_once INCLUDES_PATH . 'header.php';
sl_partial('page-hero', [
    'h1' => $title,
    'crumbs' => [[$blogTitle, sl_page_url('blog')], [$title, $postUrl]],
    'eyebrow' => date('d.m.Y', strtotime($date)),
    'img' => $img,
    'size' => 'sm',
]);
?>
<section class="page-body">
  <div class="container" style="max-width:860px">
    <?php if ($img !== ''): ?>
    <figure class="post-cover"><img src="<?= e($img) ?>" alt="<?= e($title) ?>" width="1200" height="630" fetchpriority="high"></figure>
    <?php endif; ?>
    <?php if ($quick !== ''): ?>
    <div class="qa-box">
      <div class="qa-h"><i class="bi bi-lightning-charge-fill" aria-hidden="true"></i><?= e($quickT) ?></div>
      <p class="lead-in"><?= e($quick) ?></p>
      <div class="qa-d"><?= e($updT) ?>: <time datetime="<?= e(date('Y-m-d', strtotime($modified))) ?>"><?= e(date('d.m.Y', strtotime($modified))) ?></time></div>
    </div>
    <?php endif; ?>
    <article class="prose"><?= $bodyA ?>
<?php if ($bodyB !== ''): ?>
<?php if ($salesOne): ?>
<aside class="bcta" aria-label="<?= e(sl_t('dest_prices_t', ['place' => $salesOne['place']])) ?>">
  <div class="bcta-h"><i class="bi bi-car-front-fill" aria-hidden="true"></i><?= e(sl_t('dest_prices_t', ['place' => $salesOne['place']])) ?></div>
  <div class="bcta-in">
    <div class="rc-row">
      <div class="rc-box rc-rt">
        <div class="rc-rt-h"><?= sl_e('rt') ?></div>
        <div class="rc-rt-p"><?php if ($salesPP['rt_old']): ?><del><?= e(sl_money($salesPP['rt_old'], $salesPP['c'])) ?></del><?php endif; ?><span class="rc-now"><?= e(sl_money($salesPP['rt'], $salesPP['c'])) ?></span></div>
      </div>
      <div class="rc-box rc-ow">
        <div class="rc-rt-h"><?= sl_e('ow') ?></div>
        <div class="rc-rt-p"><?php if ($salesPP['ow_old']): ?><del><?= e(sl_money($salesPP['ow_old'], $salesPP['c'])) ?></del><?php endif; ?><span class="rc-now"><?= e(sl_money($salesPP['ow'], $salesPP['c'])) ?></span></div>
      </div>
    </div>
    <div class="bcta-act">
      <a class="btn btn-cta" href="<?= e($salesOne['url']) ?>#fiyatlar" data-book="<?= (int)$salesOne['id'] ?>"><i class="bi bi-calendar2-check me-2" aria-hidden="true"></i><?= sl_e('book') ?></a>
      <?php if ($salesWa !== ''): ?><a class="btn btn-ghost" href="<?= e($salesWa) ?>" target="_blank" rel="noopener"><i class="bi bi-whatsapp me-2" aria-hidden="true"></i><?= sl_e('wa_write') ?></a><?php endif; ?>
    </div>
  </div>
  <div class="bcta-s"><?= sl_e('dest_prices_s') ?></div>
</aside>
<?php else: ?>
<aside class="bcta" aria-label="<?= e($salesListT) ?>">
  <div class="bcta-h"><i class="bi bi-car-front-fill" aria-hidden="true"></i><?= e($salesListT) ?></div>
  <div class="bcta-grid" style="--n:<?= min(3, count($sales['items'])) ?>">
    <?php foreach ($sales['items'] as $sd): ?>
    <a class="bcta-it" href="<?= e($sd['url']) ?>#fiyatlar" data-book="<?= (int)$sd['id'] ?>"><span class="bcta-n"><?= e($sd['place']) ?></span><span class="bcta-p"><?= sl_e('ow') ?><b><?= e(sl_money($sd['min']['p'], $sd['min']['c'])) ?></b></span></a>
    <?php endforeach; ?>
  </div>
  <div class="bcta-foot">
    <a href="<?= e(sl_page_url('destinations')) ?>"><?= sl_e('all_transfers_link') ?></a>
    <?php if ($salesWa !== ''): ?><a class="btn btn-wa" href="<?= e($salesWa) ?>" target="_blank" rel="noopener"><i class="bi bi-whatsapp me-2" aria-hidden="true"></i>WhatsApp</a><?php endif; ?>
  </div>
  <div class="bcta-s"><?= sl_e('dest_prices_s') ?></div>
</aside>
<?php endif; ?>
<?= $bodyB ?>
<?php endif; ?>
</article>
    <p class="mt-5"><a href="<?= e(sl_page_url('blog')) ?>"><?= sl_e('blog_back') ?></a></p>
  </div>
</section>
<section class="sec pt-0">
  <div class="container">
    <div class="cta-band">
      <?php if ($salesOne && $salesPP): ?>
      <div>
        <h2><?= e(sl_t('dest_cta_t', ['place' => $salesOne['place']])) ?></h2>
        <p class="bcta-pl"><?= e(sl_t('from_price', ['price' => sl_money($salesPP['ow'], $salesPP['c'])])) ?> · <?= sl_e('rt') ?> <?= e(sl_money($salesPP['rt'], $salesPP['c'])) ?></p>
        <p><?= sl_e('dest_cta_s') ?></p>
      </div>
      <div class="acts">
        <a class="btn btn-cta" href="<?= e($salesOne['url']) ?>#fiyatlar" data-book="<?= (int)$salesOne['id'] ?>"><?= sl_e('book') ?></a>
        <?php if ($salesWa !== ''): ?><a class="btn btn-wa" href="<?= e($salesWa) ?>" target="_blank" rel="noopener"><i class="bi bi-whatsapp me-2" aria-hidden="true"></i>WhatsApp</a><?php endif; ?>
      </div>
      <?php else: ?>
      <div>
        <h2><?= sl_e('all_transfers') ?></h2>
        <p><?= sl_e('dest_cta_s') ?></p>
      </div>
      <div class="acts">
        <a class="btn btn-cta" href="<?= e(sl_page_url('destinations')) ?>"><?= sl_e('see') ?></a>
        <?php if ($salesWa !== ''): ?><a class="btn btn-wa" href="<?= e($salesWa) ?>" target="_blank" rel="noopener"><i class="bi bi-whatsapp me-2" aria-hidden="true"></i>WhatsApp</a><?php endif; ?>
      </div>
      <?php endif; ?>
    </div>
  </div>
</section>
<?php require_once INCLUDES_PATH . 'footer.php'; ?>
