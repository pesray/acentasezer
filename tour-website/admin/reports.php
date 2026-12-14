<?php
/**
 * Raporlar › Genel rapor — tahmini ciro, net ciro, partner hakedişi, pass
 * Kurallar ve hesap: includes/rapor_ortak.php (rp_is_hesap, rp_genel_hesapla)
 * Bu sayfa yalnız OKUR; rezervasyon verisini değiştirmez.
 *
 * Görünüm (Sezer, 2026-12-14: "açıklamalara gerek yok, grafik"; örneklerden 1'in kartları seçildi):
 *  - Üstte iş durumu çubuğu, her para birimine bir kart (net ciro büyük; kendimiz yaptık + pass çubuğu; tahmini / hakediş / bekleyen).
 *  - Ayrıntılar sayfa açılışında YÜKLENMEZ (hızlı açılsın): Gidişat grafiği (çizgi), Aylık döküm, Transfer türü, Partnerler,
 *    İşlem listesi düğmeye basınca bu sayfadan ?parca=... ile gelir.
 *  - Hakedişi başka para biriminde girilen işin pass'ı işin para biriminde (işin tarihindeki TCMB kuru, tam birime yuvarlanır).
 */

require_once __DIR__ . '/includes/auth.php';
requireAdmin();

define('RAPOR_SAYFASI', 1);
require_once __DIR__ . '/includes/rapor_ortak.php';

$db = getDB();
$rows = rp_satirlar($db, $from, $to, $tur);

if (($_GET['export'] ?? '') === 'csv') {
    rp_csv_gonder($rows, 'rapor');
}

// Kur yalnız hakedişi farklı para biriminde girilmiş iş varsa: güncel kur + işlerin tarihlerindeki kurlar
$kurGerekli = rp_kur_gerekli($rows);
$kur = $kurGerekli ? rp_kurlar() : null;
if ($kurGerekli) rp_kur_gecmis_hazirla($db, rp_kur_gecmis_tarihler($rows));
$onay = rp_onaylar($db); // "kontrol edildi" işaretli işler (kontrol kartında ve listesinde görünmez)
if (($_GET['export'] ?? '') === 'kontrol') {
    rp_kontrol_csv_gonder($rows, $kur, $onay); // kontrol edilmesi gereken işlerin Excel listesi
}
$h = rp_genel_hesapla($rows, $kur, $onay);
$say = $h['say'];

// Kontrol kartındaki "Kontrol edildi" / "Tekrar göster" düğmeleri (Sezer, 2026-12-15). Bu sayfadaki tek yazma işi:
// yalnız rapor_kontrol_onay tablosuna yazar; rezervasyonlara ve rapor rakamlarına dokunmaz.
// Sayfada görünen liste imzayla gelir; arada liste değiştiyse (yeni sorunlu iş eklendiyse) hiçbir şey işaretlenmez.
function rg_kontrol_imza(array $nolar) {
    ksort($nolar);
    return md5(json_encode($nolar));
}
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $islem  = (string)($_POST['kontrol_islem'] ?? '');
    $sorunP = (string)($_POST['sorun'] ?? '');
    $imza   = (string)($_POST['imza'] ?? '');
    $hata   = null;
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $hata = 'Güvenlik doğrulaması başarısız oldu, işlem yapılmadı. Sayfayı yenileyip tekrar deneyin.';
    } elseif ($islem === 'onayla' && isset($RP_KONTROL[$sorunP])) {
        $liste = $h['kontrolNo'][$sorunP] ?? [];
        if (!$liste || !hash_equals(rg_kontrol_imza([$sorunP => $liste]), $imza)) {
            $hata = 'Liste siz bakarken değişti, hiçbir şey işaretlenmedi. Güncel listeye bakıp tekrar deneyin.';
        } elseif (rp_onay_yaz($db, [$sorunP => $liste], true) === false) {
            $hata = 'Kaydedilemedi, tekrar deneyin.';
        }
    } elseif ($islem === 'geri' && $h['kontrolGizli']) {
        if (!hash_equals(rg_kontrol_imza($h['kontrolGizli']), $imza)) {
            $hata = 'Liste siz bakarken değişti, hiçbir şey değiştirilmedi. Güncel listeye bakıp tekrar deneyin.';
        } elseif (rp_onay_yaz($db, $h['kontrolGizli'], false) === false) {
            $hata = 'Kaydedilemedi, tekrar deneyin.';
        }
    }
    if ($hata !== null) setFlashMessage('error', $hata);
    header('Location: reports.php?' . rp_filtre_qs() . ($hata === null ? '#rpKontrol' : ''));
    exit;
}

$pbler = rp_sirala_anahtar(array_keys($h['ozet']));
$pbSayi = [];
foreach ($pbler as $pb) $pbSayi[$pb] = $h['ozet'][$pb]['tahmini']['n'];
$aktifPb = $pbler[0] ?? '';
if ($pbSayi) { $sirali = $pbSayi; arsort($sirali); $aktifPb = (string)key($sirali); } // en çok işin olduğu para birimi

$alanlar = ['tahmini' => 'Tahmini ciro', 'net' => 'Net ciro', 'hakedis' => 'Partner hakedişi', 'pass' => 'Pass'];
$AY_KISA = ['01' => 'Oca', '02' => 'Şub', '03' => 'Mar', '04' => 'Nis', '05' => 'May', '06' => 'Haz',
            '07' => 'Tem', '08' => 'Ağu', '09' => 'Eyl', '10' => 'Eki', '11' => 'Kas', '12' => 'Ara'];

function rg_sayi($n) { return number_format((int)$n, 0, ',', '.'); }
function rg_yuzde($a, $b) { return $b > 0 ? '%' . round($a * 100 / $b) : '%0'; }
/** Satır toplamı için: bir kümeyi diğerine ekle */
function rp_alan_topla(&$hedef, $set) {
    foreach ($set as $alan => $b) {
        $hedef[$alan]['n'] += $b['n'];
        $hedef[$alan]['t'] += $b['t'];
    }
}
/** Birden çok para biriminde tutar: "1.500 ₺ · 30 €" */
function rg_coklu($tutarlar) {
    $sifirsiz = array_filter($tutarlar, function ($v) { return abs($v) >= 0.005; }); // "0 £" yazmasın
    if ($sifirsiz) $tutarlar = $sifirsiz;
    if (!$tutarlar) return '<span class="text-body-secondary">—</span>';
    $p = [];
    foreach (rp_sirala_anahtar(array_keys($tutarlar)) as $pb) {
        $yazi = e(rp_para($tutarlar[$pb], $pb));
        $p[] = $tutarlar[$pb] <= -0.005 ? '<span class="text-danger">' . $yazi . '</span>' : $yazi;
    }
    return implode(' · ', $p);
}
/** Sıralama için çok para birimli tutarın yaklaşık ₺ karşılığı (yalnız sıralama; ekranda görünmez) */
function rg_sira_degeri($tutarlar) {
    global $kur;
    $t = 0.0;
    foreach ($tutarlar as $pb => $v) $t += $v * (float)($kur['kur'][$pb] ?? 1);
    return number_format($t, 2, '.', '');
}

/**
 * Bölümlü çubuk (bir bütünün parçaları). Tutar bloğa sığarsa içinde, sığmazsa göstergede yazılır (rp_js ölçer).
 * $parcalar: [['ad', 'deger', 'yazi', 'renk' (mavi|turuncu|gri), 'ipucu']]
 */
function rg_seg($parcalar, $baslik) {
    static $no = 0;
    $no++;
    $top = 0.0;
    foreach ($parcalar as $p) $top += max(0, $p['deger']);
    $aria = [];
    foreach ($parcalar as $p) $aria[] = $p['ad'] . ' ' . $p['yazi'];
    ?>
    <div class="rp-seg" role="img" aria-label="<?= e($baslik . ': ' . implode(', ', $aria)) ?>">
        <?php if ($top <= 0): ?><div class="rp-seg-bos"></div><?php endif; ?>
        <?php foreach ($parcalar as $i => $p): if ($p['deger'] <= 0 || $top <= 0) continue; ?>
        <div class="rp-seg-blok rp-r-<?= e($p['renk']) ?>" style="flex: <?= number_format($p['deger'] / $top * 100, 3, '.', '') ?> 1 0%" tabindex="0"
             data-seg="<?= $no . '-' . $i ?>" data-ipucu="<?= e($p['ipucu']) ?>"><span><?= e($p['yazi']) ?></span></div>
        <?php endforeach; ?>
    </div>
    <div class="rp-lejant">
        <?php foreach ($parcalar as $i => $p): ?>
        <span><i class="rp-r-<?= e($p['renk']) ?>"></i><?= e($p['ad']) ?><b data-seg-deger="<?= $no . '-' . $i ?>" <?= $p['deger'] > 0 ? 'hidden' : '' ?>><?= e($p['yazi']) ?></b></span>
        <?php endforeach; ?>
    </div>
    <?php
}

/**
 * Bir para biriminin zaman dizisi (net ciro, kendimiz yaptık, pass, hakediş — hepsi işin para biriminde).
 * Aralıkta 2 aydan fazla varsa ay ay, değilse gün gün. İleri tarihli ve henüz kazancı olmayan aylar, tarihsizler dışarıda.
 */
function rg_dizi($isler, $pb) {
    global $AY_KISA;
    $bos = ['net' => 0.0, 'pass' => 0.0, 'hk' => 0.0, 'yapN' => 0, 'passN' => 0];
    $gun = [];
    foreach ($isler as $x) {
        $t = (string)$x['tarih'];
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $t) || $t === '0000-00-00') continue;
        if (!isset($gun[$t])) $gun[$t] = $bos;
        if ($x['net'] && $x['net'][0] === $pb) {
            $gun[$t]['net'] += $x['net'][1];
            if ($x['k'] === 'yapildi') $gun[$t]['yapN']++;
        }
        if ($x['pass'] && $x['pass'][0] === $pb) { $gun[$t]['pass'] += $x['pass'][1]; $gun[$t]['passN']++; }
        if ($x['hakedis'] && $x['hakedis'][0] === $pb) $gun[$t]['hk'] += $x['hakedis'][1];
    }
    ksort($gun);
    $ay = [];
    foreach ($gun as $t => $g) {
        $ym = substr($t, 0, 7);
        if (!isset($ay[$ym])) $ay[$ym] = $bos;
        foreach ($g as $k => $v) $ay[$ym][$k] += $v;
    }
    $bu = date('Y-m');
    foreach ($ay as $ym => $a) {
        if ($ym > $bu && abs($a['net']) < 0.005 && abs($a['hk']) < 0.005) unset($ay[$ym]);
    }
    $nokta = function ($a, $kisa, $uzun) {
        return $a + ['yap' => $a['net'] - $a['pass'], 'kisa' => $kisa, 'uzun' => $uzun];
    };
    $o = [];
    if (count($ay) > 2) {
        foreach ($ay as $ym => $a) $o[$ym] = $nokta($a, ($AY_KISA[substr($ym, 5, 2)] ?? '') . ' ' . substr($ym, 0, 4), rp_ay_ad($ym));
        return ['tur' => 'ay', 'noktalar' => $o];
    }
    if (!$ay) return ['tur' => 'gun', 'noktalar' => []];
    // Gün gün: ilk ayın 1'inden son ayın sonuna (içinde bulunduğumuz aysa bugüne ya da son işe kadar)
    $ayAnahtar = array_keys($ay);
    $ilkAy = $ayAnahtar[0];
    $sonAy = $ayAnahtar[count($ayAnahtar) - 1];
    $bas = new DateTime($ilkAy . '-01');
    $son = new DateTime($sonAy . '-01');
    $son->modify('last day of this month');
    if ($sonAy === $bu) {
        $sonVeri = '';
        foreach ($gun as $t => $_) if (isset($ay[substr($t, 0, 7)])) $sonVeri = $t;
        $son = new DateTime(max(date('Y-m-d'), $sonVeri));
    }
    for ($d = clone $bas; $d <= $son; $d->modify('+1 day')) {
        $t = $d->format('Y-m-d');
        if (!isset($ay[substr($t, 0, 7)])) continue;
        $o[$t] = $nokta($gun[$t] ?? $bos, $d->format('j') . ' ' . ($AY_KISA[$d->format('m')] ?? ''), $d->format('j') . ' ' . rp_ay_ad(substr($t, 0, 7)));
    }
    return ['tur' => 'gun', 'noktalar' => $o];
}

/** Eksen için yuvarlak üst değer ve çizgiler (0 dahil, ~4 aralık) */
function rg_olcek($max) {
    if ($max <= 0) return [1.0, [0.0]];
    $ham = $max / 4;
    $us = pow(10, floor(log10($ham)));
    $adim = 10 * $us;
    foreach ([1, 2, 2.5, 5, 10] as $c) { if ($c * $us >= $ham) { $adim = $c * $us; break; } }
    if ($adim < 1) $adim = 1.0;
    $ust = ceil($max / $adim - 1e-9) * $adim;
    $t = [];
    for ($v = 0.0; $v <= $ust + 1e-9; $v += $adim) $t[] = $v;
    return [$ust, $t];
}

/** Çizgi grafiği (gidişat): bir ölçünün aylara / günlere göre seyri. $renk: net | mavi | turuncu | gri */
function rg_cizgi($noktalar, $alan, $baslik, $renk, $pb, $toplam) {
    $kod = ['net' => 'n', 'mavi' => 'm', 'turuncu' => 't', 'gri' => 'g'][$renk];
    $d = [];
    foreach ($noktalar as $k => $a) $d[$k] = $a[$alan];
    $n = count($d);
    $max = $n ? max(0, max($d)) : 0;
    list($ust, $tikler) = rg_olcek($max);
    $xy = [];
    $i = 0;
    foreach ($d as $v) {
        $xy[] = [round(($i + 0.5) / $n * 100, 3), round(100 - max(0, $v) / $ust * 100, 3)];
        $i++;
    }
    $cizgi = implode(' ', array_map(function ($p) { return $p[0] . ',' . $p[1]; }, $xy));
    $alanYol = $n ? 'M' . $xy[0][0] . ',100 L' . implode(' L', array_map(function ($p) { return $p[0] . ',' . $p[1]; }, $xy)) . ' L' . $xy[$n - 1][0] . ',100 Z' : '';
    $etiketler = array_values($noktalar);
    ?>
    <div class="rp-cizgi rp-c-<?= e($renk) ?>">
        <div class="rp-cizgi-ust"><span class="rp-label"><?= e($baslik) ?></span><b><?= e(rp_para($toplam, $pb)) ?></b></div>
        <?php if (!$n): ?>
        <div class="text-body-secondary py-4 small">Bu aralıkta veri yok.</div>
        <?php else: ?>
        <div class="rp-cizgi-alan" role="img" aria-label="<?= e($baslik . ': ' . $etiketler[0]['uzun'] . ' – ' . $etiketler[$n - 1]['uzun']) ?>">
            <?php foreach ($tikler as $t): ?>
            <div class="rp-cizgi-izgara <?= $t <= 0 ? 'rp-taban' : '' ?>" style="bottom: <?= round($t / $ust * 100, 3) ?>%"><?php if ($t > 0): ?><span><?= e(number_format($t, 0, ',', '.')) ?></span><?php endif; ?></div>
            <?php endforeach; ?>
            <svg viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true">
                <path d="<?= e($alanYol) ?>"/>
                <?php if ($n > 1): ?><polyline points="<?= e($cizgi) ?>"/><?php endif; ?>
            </svg>
            <div class="rp-cizgi-bantlar">
                <?php $i = 0; foreach ($noktalar as $a):
                    $ipucu = $a['uzun'] . "\n[" . $kod . ']' . $baslik . ' ' . rp_para($a[$alan], $pb);
                    if ($alan === 'net') $ipucu .= "\n[m]Kendimiz yaptık " . rp_para($a['yap'], $pb) . "\n[t]Pass " . rp_para($a['pass'], $pb);
                    if ($alan === 'yap' && $a['yapN']) $ipucu .= ' · ' . $a['yapN'] . ' iş';
                    if ($alan === 'pass' && $a['passN']) $ipucu .= ' · ' . $a['passN'] . ' iş'; ?>
                <div class="rp-cizgi-bant <?= $i === $n - 1 ? 'rp-son' : '' ?>" tabindex="0" data-ipucu="<?= e($ipucu) ?>">
                    <i class="rp-cizgi-nokta" style="bottom: <?= round(100 - $xy[$i][1], 3) ?>%"></i>
                </div>
                <?php $i++; endforeach; ?>
            </div>
        </div>
        <div class="rp-cizgi-x"><span><?= e($etiketler[0]['kisa']) ?></span><?php if ($n > 1): ?><span><?= e($etiketler[$n - 1]['kisa']) ?></span><?php endif; ?></div>
        <?php endif; ?>
    </div>
    <?php
}

/** Telefonda kart görünümü için hücre (sonradan yüklenen tablolarda sütun adı sunucuda yazılır) */
function rg_td($etiket, $icerik, $sinif = '') {
    return '<td class="' . $sinif . '" data-label="' . e($etiket) . '">' . $icerik . '</td>';
}
/** Aylık döküm ve transfer türü tabloları (aynı sütunlar) */
function rg_alan_tablosu($satirlar, $ilkBaslik, $pb) {
    global $alanlar;
    if (!$satirlar) { echo '<div class="text-center text-body-secondary py-4">Bu para biriminde transfer yok.</div>'; return; }
    $top = rp_bos_alan(); ?>
    <div class="table-responsive">
        <table class="table table-hover rp-table mb-0 mobil-kart">
            <thead class="table-light">
                <tr>
                    <th><?= e($ilkBaslik) ?></th>
                    <th class="text-end">İş</th>
                    <?php foreach ($alanlar as $ad): ?><th class="text-end"><?= e($ad) ?></th><?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($satirlar as $ad => $a): rp_alan_topla($top, $a); ?>
                <tr>
                    <?= rg_td($ilkBaslik, e($ad), 'fw-semibold mk-baslik') ?>
                    <?= rg_td('İş', (string)(int)$a['tahmini']['n'], 'text-end') ?>
                    <?php foreach ($alanlar as $alan => $baslik): ?>
                    <?= rg_td($baslik, rp_tutar($a[$alan], $pb), 'text-end' . ($alan === 'net' ? ' rp-col-gercek' : '')) ?>
                    <?php endforeach; ?>
                </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr>
                    <?= rg_td($ilkBaslik, 'TOPLAM', 'mk-baslik') ?>
                    <?= rg_td('İş', (string)(int)$top['tahmini']['n'], 'text-end') ?>
                    <?php foreach ($alanlar as $alan => $baslik): ?>
                    <?= rg_td($baslik, rp_tutar($top[$alan], $pb), 'text-end' . ($alan === 'net' ? ' rp-col-gercek' : '')) ?>
                    <?php endforeach; ?>
                </tr>
            </tfoot>
        </table>
    </div>
    <?php
}

/* ------------------------------------------------------------------ */
/*  Ayrıntılar: düğmeye basınca bu sayfadan parça olarak gelir           */
/* ------------------------------------------------------------------ */
$parca = isset($_GET['parca']) && is_string($_GET['parca']) ? $_GET['parca'] : '';
if ($parca !== '') {
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    $pb = isset($_GET['pb']) && is_string($_GET['pb']) && in_array($_GET['pb'], $pbler, true) ? $_GET['pb'] : $aktifPb;
    if (!$pbler) { echo '<div class="text-center text-body-secondary py-4">Bu aralıkta transfer yok.</div>'; exit; }

    if ($parca === 'gidisat') {
        $o = $h['ozet'][$pb];
        $dizi = rg_dizi($h['isler'][$pb] ?? [], $pb);
        $yapT = $h['kart'][$pb]['yapildi']['t'] ?? 0.0; ?>
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-1">
            <span class="fw-semibold"><?= e(($pbAd[$pb] ?? $pb)) ?> · <?= $dizi['tur'] === 'ay' ? 'aylara göre' : 'günlere göre' ?></span>
        </div>
        <div class="row row-cols-1 row-cols-md-2 g-4">
            <div class="col"><?php rg_cizgi($dizi['noktalar'], 'net', 'Net ciro', 'net', $pb, $o['net']['t']); ?></div>
            <div class="col"><?php rg_cizgi($dizi['noktalar'], 'yap', 'Kendimiz yaptık', 'mavi', $pb, $yapT); ?></div>
            <div class="col"><?php rg_cizgi($dizi['noktalar'], 'pass', 'Pass', 'turuncu', $pb, $o['pass']['t']); ?></div>
            <div class="col"><?php rg_cizgi($dizi['noktalar'], 'hk', 'Partner hakedişi', 'gri', $pb, $o['hakedis']['t']); ?></div>
        </div>
        <?php
    } elseif ($parca === 'aylik') {
        $ay = $h['aylar'][$pb] ?? [];
        krsort($ay);
        $satir = [];
        foreach ($ay as $ym => $a) $satir[rp_ay_ad($ym)] = $a;
        rg_alan_tablosu($satir, 'Ay', $pb);
    } elseif ($parca === 'tur') {
        $satir = [];
        foreach (['arrival', 'depar', 'ara'] as $tk) if (isset($h['tipler'][$pb][$tk])) $satir[$tipAd[$tk]] = $h['tipler'][$pb][$tk];
        rg_alan_tablosu($satir, 'Tür', $pb);
    } elseif ($parca === 'partner') {
        $pt = $h['partner'];
        uasort($pt, function ($a, $b) { return $b['n'] - $a['n']; });
        if (!$pt) { echo '<div class="text-center text-body-secondary py-4">Bu aralıkta dışarıya verilen iş yok.</div>'; exit; }
        $tN = 0; $tVer = []; $tPass = [];
        foreach ($pt as $p) {
            $tN += $p['n'];
            foreach ($p['verilen'] as $k => $v) $tVer[$k] = ($tVer[$k] ?? 0.0) + $v;
            foreach ($p['pass'] as $k => $v) $tPass[$k] = ($tPass[$k] ?? 0.0) + $v;
        } ?>
        <div class="table-responsive">
            <table class="table table-hover rp-table rp-dt mb-0 w-100">
                <thead class="table-light">
                    <tr>
                        <th>Partner</th>
                        <th class="text-end">Verilen iş</th>
                        <th class="text-end">Verilen tutar <small class="text-body-secondary fw-normal text-lowercase">(partnere)</small></th>
                        <th class="text-end">Pass <small class="text-body-secondary fw-normal text-lowercase">(bize kalan)</small></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($pt as $pad => $p): ?>
                    <tr>
                        <td class="fw-semibold"><?= e($pad) ?></td>
                        <td class="text-end"><?= (int)$p['n'] ?></td>
                        <td class="text-end" data-order="<?= rg_sira_degeri($p['verilen']) ?>"><?= rg_coklu($p['verilen']) ?></td>
                        <td class="text-end fw-semibold" data-order="<?= rg_sira_degeri($p['pass']) ?>"><?= rg_coklu($p['pass']) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr>
                        <td>TOPLAM (<?= count($pt) ?> partner)</td>
                        <td class="text-end"><?= (int)$tN ?></td>
                        <td class="text-end"><?= rg_coklu($tVer) ?></td>
                        <td class="text-end"><?= rg_coklu($tPass) ?></td>
                    </tr>
                </tfoot>
            </table>
        </div>
        <?php
    } elseif ($parca === 'liste') {
        $is = $h['isler'][$pb] ?? [];
        if (!$is) { echo '<div class="text-center text-body-secondary py-4">Bu para biriminde transfer yok.</div>'; exit; } ?>
        <table class="table table-hover rp-table rp-isler mb-0 w-100" data-pb="<?= e($pb) ?>">
            <thead class="table-light">
                <tr>
                    <th>Tarih</th>
                    <th>Rez. No</th>
                    <th>Tür</th>
                    <th>Müşteri</th>
                    <th>Güzergah</th>
                    <th>Durum</th>
                    <th class="text-end">İş bedeli</th>
                    <th class="text-end">Partner hakedişi</th>
                    <th class="text-end">Net ciroya giren</th>
                    <th>Partner</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($is as $x):
                    $hkBu = $x['hakedis'] ? $x['hakedis'][1] : 0.0;
                    $netBu = $x['net'] ? $x['net'][1] : 0.0;
                    $kurYazi = rp_cevrim_kur_yazi($x); ?>
                <tr data-bedel="<?= number_format($x['bedel'], 2, '.', '') ?>" data-hk="<?= number_format($hkBu, 2, '.', '') ?>" data-net="<?= number_format($netBu, 2, '.', '') ?>" data-ek="0" data-k="<?= $x['k'] ?>" data-kad="<?= e($katAd[$x['k']]) ?>">
                    <td data-order="<?= e((string)$x['tarih']) ?>"><?= $x['tarih'] ? e(date('d.m.Y', strtotime($x['tarih']))) : '—' ?></td>
                    <td><?= e($x['no']) ?></td>
                    <td><?= e($tipAd[$x['tip']]) ?></td>
                    <td><?= e($x['musteri']) ?></td>
                    <td><?= e($x['guzergah']) ?></td>
                    <td><span class="badge bg-<?= $katRenk[$x['k']] ?>-subtle text-<?= $katRenk[$x['k']] ?>-emphasis"><?= e($katAd[$x['k']]) ?></span></td>
                    <td class="text-end" data-order="<?= number_format($x['bedel'], 2, '.', '') ?>"><?= e(rp_para($x['bedel'], $pb)) ?></td>
                    <td class="text-end" data-order="<?= number_format($hkBu, 2, '.', '') ?>"<?= $kurYazi !== '' ? ' title="' . e('Kur: ' . $kurYazi) . '"' : '' ?>>
                        <?php if ($x['k'] !== 'disari'): ?>
                        <?php elseif (!$x['verilen']): ?>
                        <span class="text-warning-emphasis" title="Verilen Tutar girilmemiş">girilmemiş</span>
                        <?php else: ?>
                        <?= e(rp_para($x['verilen'][1], $x['verilen'][0])) ?>
                        <?php if ($x['cevrim']): ?><span class="rp-n">≈ <?= e(rp_para($x['cevrim'][2], $pb)) ?></span><?php elseif ($x['kurYok']): ?><span class="rp-n text-warning-emphasis">kur yok</span><?php endif; ?>
                        <?php endif; ?>
                    </td>
                    <td class="text-end fw-semibold" data-order="<?= number_format($netBu, 2, '.', '') ?>"<?= $kurYazi !== '' ? ' title="' . e('Kur: ' . $kurYazi) . '"' : '' ?>>
                        <?php if ($x['k'] === 'bekleyen'): ?>
                        <span class="text-body-secondary fw-normal">— bekliyor</span>
                        <?php elseif ($x['kurYok']): ?>
                        <span class="text-warning-emphasis fw-normal" title="Döviz kuru alınamadı">kur yok</span>
                        <?php else: ?>
                        <span class="<?= $netBu <= -0.005 ? 'text-danger' : '' ?>"><?= e(rp_para($netBu, $pb)) ?></span>
                        <?php if ($x['k'] === 'disari'): ?><span class="rp-n">pass</span><?php endif; ?>
                        <?php endif; ?>
                    </td>
                    <td><?= e($x['partner']) ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="2" class="rp-f-n"><?= count($is) ?> işlem</td>
                    <td colspan="4" class="rp-f-kat"></td>
                    <td class="text-end rp-f-bedel"></td>
                    <td class="text-end rp-f-hk"></td>
                    <td class="text-end rp-f-net"></td>
                    <td></td>
                </tr>
            </tfoot>
        </table>
        <?php
    } else {
        http_response_code(400);
        echo '<div class="alert alert-warning mb-0">Bilinmeyen bölüm.</div>';
    }
    exit;
}

$pageTitle = 'Raporlar';
require_once __DIR__ . '/includes/header.php';
rp_stil();
rp_ust('genel');
$tumN = $say['yapildi'] + $say['disari'] + $say['bekleyen'];
?>

<div class="rp-sayfa">

<?php if ($h['kurYok'] > 0): ?>
<div class="alert alert-warning d-flex gap-2 align-items-start" role="alert" id="rpKurUyari">
    <i class="bi bi-exclamation-triangle-fill mt-1"></i>
    <div><strong>Döviz kuru alınamadı</strong> (TCMB'ye ulaşılamadı). Hakedişi farklı para biriminde girilen <strong><?= (int)$h['kurYok'] ?> işin</strong> pass'ı hesaplanamadı; bu işler net ciroya eklenmedi. Birkaç dakika sonra sayfayı yenileyin.</div>
</div>
<?php endif; ?>
<?php if ($h['kurBugunle'] > 0): ?>
<div class="alert alert-warning d-flex gap-2 align-items-start" role="alert" id="rpKurBugunle">
    <i class="bi bi-exclamation-triangle-fill mt-1"></i>
    <div><strong><?= (int)$h['kurBugunle'] ?> işte işin günündeki kur henüz alınamadı</strong>; şimdilik bugünün kuru kullanıldı. Birkaç dakika sonra sayfayı yenileyince tamamlanır.</div>
</div>
<?php endif; ?>

<?php if (!$pbler): ?>
<div class="card table-card mb-4"><div class="card-body text-center text-body-secondary py-5">Bu aralıkta transfer yok.</div></div>
<?php else: ?>

<!-- İş durumu (para biriminden bağımsız sayılar) -->
<div class="card rp-kart mb-3" id="rpIsDurumu"><div class="card-body">
    <div class="d-flex justify-content-between align-items-baseline flex-wrap gap-2 mb-2">
        <div><span class="rp-orta" data-sayi="toplam"><?= rg_sayi($tumN) ?></span> <span class="rp-note">transfer</span></div>
        <span class="rp-note"><?= e(rg_yuzde($say['yapildi'] + $say['disari'], $tumN)) ?> tamamlandı</span>
    </div>
    <?php rg_seg([
        ['ad' => 'Kendimiz yaptık', 'deger' => $say['yapildi'], 'yazi' => rg_sayi($say['yapildi']), 'renk' => 'mavi',
         'ipucu' => "Kendimiz yaptık\n" . rg_sayi($say['yapildi']) . ' iş · ' . rg_yuzde($say['yapildi'], $tumN)],
        ['ad' => 'Dışarıya verildi', 'deger' => $say['disari'], 'yazi' => rg_sayi($say['disari']), 'renk' => 'turuncu',
         'ipucu' => "Dışarıya verildi\n" . rg_sayi($say['disari']) . ' iş · ' . rg_yuzde($say['disari'], $tumN)],
        ['ad' => 'Bekleyen', 'deger' => $say['bekleyen'], 'yazi' => rg_sayi($say['bekleyen']), 'renk' => 'gri',
         'ipucu' => "Bekleyen\n" . rg_sayi($say['bekleyen']) . ' iş · ' . rg_yuzde($say['bekleyen'], $tumN)],
    ], 'İş durumu'); ?>
</div></div>

<!-- Para birimi kartları: her para birimi kendi kartında, birbirine eklenmez -->
<div class="row row-cols-1 row-cols-md-2 <?= count($pbler) >= 3 ? 'row-cols-xxl-' . min(4, count($pbler)) : '' ?> g-3 mb-4" id="rpKartlar">
    <?php foreach ($pbler as $pb):
        $o = $h['ozet'][$pb];
        $yapB = $h['kart'][$pb]['yapildi'] ?? ['n' => 0, 't' => 0.0];
        $bek = $h['kart'][$pb]['bekleyen'] ?? ['n' => 0, 't' => 0.0]; ?>
    <div class="col">
        <div class="card rp-kart h-100" data-pb="<?= e($pb) ?>"><div class="card-body">
            <div class="d-flex justify-content-between align-items-center gap-2 mb-2">
                <span class="rp-pb"><span class="rp-pb-sem"><?= e($pbSem[$pb] ?? $pb) ?></span><?= e($pbAd[$pb] ?? $pb) ?></span>
                <span class="rp-note"><?= rg_sayi($o['tahmini']['n']) ?> iş</span>
            </div>
            <div class="rp-label">Net ciro</div>
            <div class="rp-hero mb-3" data-k="net" data-t="<?= number_format($o['net']['t'], 2, '.', '') ?>"><?= e(rp_para($o['net']['t'], $pb)) ?></div>
            <?php rg_seg([
                ['ad' => 'Kendimiz yaptık', 'deger' => $yapB['t'], 'yazi' => rp_para($yapB['t'], $pb), 'renk' => 'mavi',
                 'ipucu' => "Kendimiz yaptık\n" . rp_para($yapB['t'], $pb) . ' · ' . rg_sayi($yapB['n']) . ' iş'],
                ['ad' => 'Pass', 'deger' => $o['pass']['t'], 'yazi' => rp_para($o['pass']['t'], $pb), 'renk' => 'turuncu',
                 'ipucu' => "Pass (dışarıya verilenden kalan)\n" . rp_para($o['pass']['t'], $pb) . ' · ' . rg_sayi($o['pass']['n']) . ' iş'],
            ], 'Net ciro'); ?>
            <div class="rp-mini">
                <div>Tahmini ciro<b data-k="tahmini"><?= e(rp_para($o['tahmini']['t'], $pb)) ?></b></div>
                <div>Partner hakedişi<b data-k="hakedis"><?= e(rp_para($o['hakedis']['t'], $pb)) ?></b></div>
                <div>Bekleyen<b data-k="bekleyen"><?= e(rp_para($bek['t'], $pb)) ?></b></div>
            </div>
        </div></div>
    </div>
    <?php endforeach; ?>
</div>

<!-- Ayrıntılar: açılışta yüklenmez, seçilince gelir -->
<div class="card rp-kart mb-4" id="rpAyrinti" data-qs="<?= e(rp_filtre_qs()) ?>" data-pb="<?= e($aktifPb) ?>"><div class="card-body">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
        <h6 class="mb-0 fw-bold"><i class="bi bi-list-ul me-2"></i>Ayrıntılar</h6>
        <div class="nav nav-pills rp-pills rp-pills-kucuk rp-ayrinti-pb" role="tablist" aria-label="Para birimi" hidden>
            <?php foreach ($pbler as $pb): ?>
            <button type="button" class="nav-link <?= $pb === $aktifPb ? 'active' : '' ?>" data-rp-ayr-pb="<?= e($pb) ?>" role="tab" aria-selected="<?= $pb === $aktifPb ? 'true' : 'false' ?>">
                <?= e(($pbSem[$pb] ?? '') . ' ' . $pb) ?> <small>· <?= rg_sayi($pbSayi[$pb] ?? 0) ?> iş</small>
            </button>
            <?php endforeach; ?>
        </div>
    </div>
    <div class="rp-secenekler mt-3">
        <?php foreach (['gidisat' => ['bi-graph-up', 'Gidişat grafiği'], 'aylik' => ['bi-calendar3', 'Aylık döküm'], 'tur' => ['bi-signpost-split', 'Transfer türü'],
                        'partner' => ['bi-people', 'Partnerler'], 'liste' => ['bi-list-check', 'İşlem listesi']] as $bk => $b): ?>
        <button type="button" class="btn btn-sm btn-outline-secondary" data-rp-bolum-ac="<?= e($bk) ?>" aria-pressed="false"><i class="bi <?= $b[0] ?> me-1"></i><?= e($b[1]) ?></button>
        <?php endforeach; ?>
    </div>
    <div class="rp-ayrinti-icerik"></div>
</div></div>
<?php endif; ?>

<!-- Kontrol edilmesi gerekenler: yalnız sorun olanlar -->
<?php
$sorunlu = [];
foreach ($RP_KONTROL as $anahtar => $kt) {
    if (($h[$anahtar] ?? 0) > 0) $sorunlu[] = [$kt[0], $kt[1], $h[$anahtar], $kt[2], $anahtar];
}
?>
<div class="card table-card mb-4" id="rpKontrol">
    <div class="card-header bg-white py-3 d-flex flex-wrap align-items-center gap-2">
        <h6 class="mb-0 fw-bold"><i class="bi bi-clipboard-check me-2"></i>Kontrol edilmesi gerekenler</h6>
        <?php if ($sorunlu): ?><span class="badge rounded-pill bg-warning text-dark"><?= count($sorunlu) ?></span>
        <a class="btn btn-sm btn-outline-success ms-auto" href="?<?= e(rp_filtre_qs(['export' => 'kontrol'])) ?>"><i class="bi bi-file-earmark-spreadsheet me-1"></i>Listeyi Excel'e aktar</a><?php endif; ?>
    </div>
    <div class="card-body">
        <?php if (!$sorunlu): ?>
        <div class="text-success fw-semibold"><i class="bi bi-check-circle-fill me-2"></i>Kontrol edilecek bir şey yok.</div>
        <?php else: ?>
        <ul class="rp-kontrol list-unstyled mb-0">
            <?php foreach ($sorunlu as $kt): ?>
            <li data-kontrol="<?= e($kt[1]) ?>">
                <span class="badge rounded-pill bg-warning text-dark"><?= (int)$kt[2] ?></span>
                <div><span class="fw-semibold"><i class="bi <?= e($kt[0]) ?> me-1 text-body-secondary"></i><?= e($kt[1]) ?></span>
                    <span class="rp-note d-block"><?= e($kt[3]) ?></span>
                    <?php $kodlar = $h['kontrolNo'][$kt[4]] ?? []; if ($kodlar): ?>
                    <span class="rp-note d-block mt-1"><?= e(implode(' · ', array_slice($kodlar, 0, 12))) ?><?= count($kodlar) > 12 ? ' +' . (count($kodlar) - 12) . ' daha' : '' ?></span>
                    <?php endif; ?></div>
                <?php if ($kodlar): ?>
                <form method="post" action="reports.php?<?= e(rp_filtre_qs()) ?>" onsubmit="return confirm(this.dataset.soru)"
                      data-soru="<?= e(count($kodlar) . ' iş "' . $kt[1] . '" uyarısından çıkarılsın mı?' . "\n\n" . 'Rapor rakamları değişmez. Bundan sonra aynı sorunla gelen yeni işler yine burada görünür.') ?>">
                    <?= csrfField() ?>
                    <input type="hidden" name="kontrol_islem" value="onayla">
                    <input type="hidden" name="sorun" value="<?= e($kt[4]) ?>">
                    <input type="hidden" name="imza" value="<?= e(rg_kontrol_imza([$kt[4] => $kodlar])) ?>">
                    <button type="submit" class="btn btn-sm btn-outline-secondary" title="Bu uyarıyı kapat"><i class="bi bi-check2 me-1"></i>Kontrol edildi</button>
                </form>
                <?php endif; ?>
            </li>
            <?php endforeach; ?>
        </ul>
        <?php endif; ?>
        <?php if ($h['kontrolGizli']): $gizliN = 0; $gizliYazi = []; ?>
        <div class="rp-note rp-kontrol-gizli mt-3">
            <span><i class="bi bi-check2-all me-1 text-success"></i>Kontrol edildi olarak işaretli:
            <?php foreach ($RP_KONTROL as $anahtar => $kt) {
                if (empty($h['kontrolGizli'][$anahtar])) continue;
                $gizliN += count($h['kontrolGizli'][$anahtar]);
                $gizliYazi[] = $kt[1] . ' (' . count($h['kontrolGizli'][$anahtar]) . ' iş)';
            } ?><?= e(implode(' · ', $gizliYazi)) ?></span>
            <form method="post" action="reports.php?<?= e(rp_filtre_qs()) ?>" onsubmit="return confirm(this.dataset.soru)"
                  data-soru="<?= e('İşaretler kaldırılsın, bu ' . $gizliN . ' iş yeniden uyarı olarak görünsün mü?') ?>">
                <?= csrfField() ?>
                <input type="hidden" name="kontrol_islem" value="geri">
                <input type="hidden" name="imza" value="<?= e(rg_kontrol_imza($h['kontrolGizli'])) ?>">
                <button type="submit" class="btn btn-link btn-sm p-0 align-baseline">Tekrar göster</button>
            </form>
        </div>
        <?php endif; ?>
        <div class="rp-note mt-3">İptal edilen <?= (int)$say['iptal'] ?> iş hesaba katılmadı (silinen rezervasyonlar zaten hariç).</div>
    </div>
</div>

</div>

<?php
$extraJs = rp_js();
require_once __DIR__ . '/includes/footer.php';
