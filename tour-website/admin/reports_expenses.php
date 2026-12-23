<?php
/**
 * Raporlar › Giderler (Sezer, 2026-12-24)
 * Giderler elle girilir (giderler tablosu). Sezer (24 Ara): "şu an kâr hesabı yapma, sadece giderler" — sayfa ciroya bakmaz.
 *  - Gider ₺ girilir ve bir şirkete aittir (Limited / Şahıs): vergi ve SGK şirkete göre ayrı dökülür.
 *  - Gider dönemi: "ödeme gününe" (yakıt, bakım…) ya da 1 / 3 / 6 / 12 ay (KDV, SGK, maaş ayına; geçici vergi 3 aya;
 *    sigorta 12 aya). Birden çok aya yayılan gider aylara eşit bölünür; ay aralıkta kısmen varsa gün oranıyla.
 *  - Silinen gider rapordan çıkar (silindi = 1); hemen ardından "Geri al" ile döner.
 * Rezervasyon verisine yazmaz; yalnız giderler tablosuna yazar (tablo yoksa ilk açılışta kurulur).
 */

require_once __DIR__ . '/includes/auth.php';
requireAdmin();

define('RAPOR_SAYFASI', 1);
require_once __DIR__ . '/includes/rapor_ortak.php';
$tur = 'tumu'; // bu sayfada transfer türü seçilmez (sekme bağlantılarına da taşınmasın)

$db = getDB();

/* ------------------------------------------------------------------ */
/*  Tanımlar                                                           */
/* ------------------------------------------------------------------ */
$GD_SIRKET = ['ltd' => 'Limited', 'sahis' => 'Şahıs'];
$GD_SIRKET_UZUN = ['ltd' => 'Limited şirket', 'sahis' => 'Şahıs şirketi'];
$GD_GRUP = [
    'arac'     => ['Araç giderleri', 'bi-car-front'],
    'personel' => ['Personel', 'bi-person-badge'],
    'vergi'    => ['Vergi & SGK', 'bi-bank'],
    'isletme'  => ['İşletme giderleri', 'bi-briefcase'],
];
// anahtar => [ad, grup, varsayılan süre (0 = ödeme gününe, yoksa ay sayısı), varsayılan dönem:
//             'bu' = ödeme ayı, 'onceki' = önceki ay, 'ceyrek' = önceki çeyrek, 'yil' = önceki yıl]
$GD_KAT = [
    'yakit'        => ['Yakıt', 'arac', 0, 'bu'],
    'bakim'        => ['Bakım / onarım', 'arac', 0, 'bu'],
    'lastik'       => ['Lastik', 'arac', 0, 'bu'],
    'sigorta'      => ['Trafik sigortası / kasko', 'arac', 12, 'bu'],
    'mtv'          => ['MTV (motorlu taşıtlar vergisi)', 'arac', 6, 'bu'],
    'muayene'      => ['Muayene / egzoz', 'arac', 0, 'bu'],
    'otoyol'       => ['HGS / otoyol / köprü', 'arac', 0, 'bu'],
    'yikama'       => ['Yıkama / otopark', 'arac', 0, 'bu'],
    'arac_taksit'  => ['Araç kredisi / kira taksiti', 'arac', 1, 'bu'],
    'ceza'         => ['Trafik cezası', 'arac', 0, 'bu'],
    'sofor_maasi'  => ['Şoför maaşı', 'personel', 1, 'bu'],
    'sofor_sgk'    => ['Şoför SGK primi', 'personel', 1, 'onceki'],
    'prim'         => ['Prim / harcırah / yemek', 'personel', 0, 'bu'],
    'kdv'          => ['KDV', 'vergi', 1, 'onceki'],
    'muhtasar'     => ['Muhtasar', 'vergi', 1, 'onceki'],
    'sgk'          => ['SGK primi', 'vergi', 1, 'onceki'],
    'bagkur'       => ['Bağ-Kur', 'vergi', 1, 'onceki'],
    'turizm'       => ['Turizm vergisi / turizm payı', 'vergi', 1, 'onceki'],
    'gecici_vergi' => ['Geçici vergi (3 aylık)', 'vergi', 3, 'ceyrek'],
    'yillik_vergi' => ['Kurumlar / gelir vergisi (yıllık)', 'vergi', 12, 'yil'],
    'damga'        => ['Damga vergisi', 'vergi', 0, 'bu'],
    'muhasebe'     => ['Muhasebe (mali müşavir)', 'isletme', 1, 'bu'],
    'kira'         => ['Ofis kirası', 'isletme', 1, 'bu'],
    'fatura'       => ['Telefon / internet / elektrik', 'isletme', 1, 'bu'],
    'reklam'       => ['Reklam (Instagram, Google…)', 'isletme', 0, 'bu'],
    'banka'        => ['Banka / POS komisyonu', 'isletme', 0, 'bu'],
    'aidat'        => ['Aidat (TÜRSAB, oda)', 'isletme', 12, 'bu'],
    'diger'        => ['Diğer', 'isletme', 0, 'bu'],
];
$GD_SURE = [0 => 'Ödeme gününe', 1 => '1 ay', 3 => '3 ay', 6 => '6 ay', 12 => '12 ay'];
// Aylık giriş (Sezer, 24 Ara: "muhasebeciden gelen rakamları ay ay ekleyeceğim"): tek ekranda ay seçilir, her tür için
// Limited / Şahıs tutarı yazılır. Her hücre o ayın tek kaydıdır (sure = 1, donem_bas = ayın 1'i): varsa güncellenir,
// boşaltılırsa silinir, yoksa eklenir. Aynı ay+tür+şirkette birden çok kayıt varsa hücre kilitli (listeden düzenlenir).
$GD_AYLIK = ['kdv', 'muhtasar', 'sgk', 'bagkur', 'turizm', 'sofor_maasi', 'sofor_sgk', 'muhasebe'];
$GD_GRUP_RENK = ['vergi' => 'mavi', 'arac' => 'turuncu', 'personel' => 'mor', 'isletme' => 'gri'];
// Araç dökümü sütunları
$GD_ARAC_SUTUN = ['yakit' => 'Yakıt', 'bakim' => 'Bakım & lastik', 'diger' => 'Diğer'];
$GD_ARAC_KAT = ['yakit' => 'yakit', 'bakim' => 'bakim', 'lastik' => 'bakim'];

function gd_tablo($db) {
    static $durum = null;
    if ($durum !== null) return $durum;
    try {
        $db->exec("CREATE TABLE IF NOT EXISTS giderler (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            sirket VARCHAR(10) NOT NULL,
            kategori VARCHAR(30) NOT NULL,
            tutar DECIMAL(12,2) NOT NULL,
            tarih DATE NOT NULL,
            sure TINYINT UNSIGNED NOT NULL DEFAULT 0,
            donem_bas DATE NOT NULL,
            donem_bit DATE NOT NULL,
            arac_plaka VARCHAR(20) NULL,
            sofor_ad VARCHAR(150) NULL,
            aciklama VARCHAR(255) NULL,
            silindi TINYINT(1) NOT NULL DEFAULT 0,
            created_by INT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NULL,
            PRIMARY KEY (id),
            KEY idx_giderler_donem (silindi, donem_bas, donem_bit)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        return $durum = true;
    } catch (Throwable $e) {
        error_log('[giderler] ' . $e->getMessage());
        return $durum = false;
    }
}

/** "1.250,50" / "1250,5" / "1250.50" / "12.500" → sayı; anlaşılmazsa null */
function gd_tutar_oku($s) {
    $s = preg_replace('/[^0-9.,]/', '', (string)$s);
    if ($s === '') return null;
    if (strpos($s, ',') !== false) {                       // virgül ondalık: noktalar binlik
        $s = str_replace(',', '.', str_replace('.', '', $s));
    } elseif (preg_match('/^\d{1,3}(\.\d{3})+$/', $s)) {    // yalnız binlik noktalı: 12.500
        $s = str_replace('.', '', $s);
    }
    if (!preg_match('/^\d+(\.\d{1,2})?$/', $s)) return null;
    return round((float)$s, 2);
}
function gd_ay_ekle($ym, $n) {
    $d = new DateTime($ym . '-01');
    $d->modify(($n >= 0 ? '+' : '') . (int)$n . ' month');
    return $d->format('Y-m');
}
function gd_ay_son($ym) {
    return date('Y-m-t', strtotime($ym . '-01'));
}
/** Giderin kapsadığı günler: ödeme gününe yazılan = o gün; aylara yayılan = başlangıç ayının 1'i – son ayın son günü */
function gd_donem($sure, $tarih, $ym) {
    if ($sure === 0) return [$tarih, $tarih];
    return [$ym . '-01', gd_ay_son(gd_ay_ekle($ym, $sure - 1))];
}
/**
 * Giderin [bas, bit] aralığına düşen payı, aylara göre: [Y-m => ₺]. bas = null → tüm zamanlar (tamamı).
 * Aylara yayılan gider her aya eşit bölünür; ay aralıkta kısmen varsa o ayın payı gün oranıyla.
 */
function gd_aylara($g, $bas, $bit) {
    $t = (float)$g['tutar'];
    $sure = (int)$g['sure'];
    if ($sure === 0) {
        $gun = (string)$g['donem_bas'];
        return ($bas === null || ($gun >= $bas && $gun <= $bit)) ? [substr($gun, 0, 7) => $t] : [];
    }
    $o = [];
    $ym = substr((string)$g['donem_bas'], 0, 7);
    for ($i = 0; $i < $sure; $i++, $ym = gd_ay_ekle($ym, 1)) {
        $ab = $ym . '-01';
        $as = gd_ay_son($ym);
        $kb = $bas === null ? $ab : max($ab, $bas);
        $ks = $bit === null ? $as : min($as, $bit);
        if ($kb > $ks) continue;
        $gun = round((strtotime($ks) - strtotime($kb)) / 86400) + 1;
        $o[$ym] = $t / $sure * min(1, $gun / (int)date('t', strtotime($ab)));
    }
    return $o;
}
function gd_donem_yazi($g) {
    $sure = (int)$g['sure'];
    if ($sure === 0) return 'ödeme gününe';
    $b = substr((string)$g['donem_bas'], 0, 7);
    if ($sure === 1) return rp_ay_ad($b);
    return rp_ay_ad($b) . ' – ' . rp_ay_ad(substr((string)$g['donem_bit'], 0, 7)) . ' (' . $sure . ' ay)';
}
function gd_tl($t) {
    return rp_para(round($t, 2), 'TRY');
}
/** Tutar hücresi (— = yok; eksi kırmızı) */
function gd_hucre($t) {
    if (abs($t) < 0.005) return '<span class="text-body-secondary">—</span>';
    return $t < 0 ? '<span class="text-danger">' . e(gd_tl($t)) . '</span>' : e(gd_tl($t));
}
/** Bölümlü çubuk (Genel rapordaki rg_seg ile aynı görünüm; rp_js ölçer, ipucu gösterir) */
function gd_seg($parcalar, $baslik) {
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
             data-seg="g<?= $no . '-' . $i ?>" data-ipucu="<?= e($p['ipucu']) ?>"><span><?= e($p['yazi']) ?></span></div>
        <?php endforeach; ?>
    </div>
    <div class="rp-lejant">
        <?php foreach ($parcalar as $i => $p): ?>
        <span><i class="rp-r-<?= e($p['renk']) ?>"></i><?= e($p['ad']) ?><b data-seg-deger="g<?= $no . '-' . $i ?>" <?= $p['deger'] > 0 ? 'hidden' : '' ?>><?= e($p['yazi']) ?></b></span>
        <?php endforeach; ?>
    </div>
    <?php
}

$gdHazir = gd_tablo($db);

/** Aylık giriş: bir ayın mevcut kayıtları [kategori][sirket] => [[id, tutar], ...] (yalnız aylık türler, sure = 1) */
function gd_aylik_mevcut($db, $ym) {
    global $GD_AYLIK;
    $o = [];
    $yer = implode(',', array_fill(0, count($GD_AYLIK), '?'));
    $st = $db->prepare("SELECT id, kategori, sirket, tutar FROM giderler
                        WHERE silindi = 0 AND sure = 1 AND donem_bas = ? AND kategori IN ($yer) ORDER BY id");
    $st->execute(array_merge([$ym . '-01'], $GD_AYLIK));
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) $o[$r['kategori']][$r['sirket']][] = ['id' => (int)$r['id'], 'tutar' => (float)$r['tutar']];
    return $o;
}

// Aylık giriş penceresi: seçilen ayın mevcut rakamları (JSON; yalnız okuma)
if (isset($_GET['aylik_veri'])) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    $ym = is_string($_GET['aylik_veri']) ? $_GET['aylik_veri'] : '';
    if (!$gdHazir || !preg_match('/^(20\d{2})-(0[1-9]|1[0-2])$/', $ym)) { echo json_encode(['ok' => false]); exit; }
    $veri = [];
    foreach (gd_aylik_mevcut($db, $ym) as $k => $sirketler) {
        foreach ($sirketler as $s => $liste) {
            $veri[$k][$s] = ['n' => count($liste), 't' => number_format(array_sum(array_column($liste, 'tutar')), 2, ',', '.')];
        }
    }
    echo json_encode(['ok' => true, 'veri' => (object)$veri], JSON_UNESCAPED_UNICODE);
    exit;
}

/* ------------------------------------------------------------------ */
/*  Kaydet / sil / geri al (yalnız giderler tablosu)                   */
/* ------------------------------------------------------------------ */
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $islem = (string)($_POST['gd_islem'] ?? '');
    $hata = null;
    $basari = null;
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $hata = 'Güvenlik doğrulaması başarısız oldu, işlem yapılmadı. Sayfayı yenileyip tekrar deneyin.';
    } elseif (!$gdHazir) {
        $hata = 'Gider tablosu hazırlanamadı, kaydedilemedi.';
    } elseif ($islem === 'kaydet') {
        $id      = (int)($_POST['id'] ?? 0);
        $sirket  = (string)($_POST['sirket'] ?? '');
        $kat     = (string)($_POST['kategori'] ?? '');
        $tutar   = gd_tutar_oku($_POST['tutar'] ?? '');
        $tarih   = rp_tarih_normal($_POST['tarih'] ?? '');
        $sure    = isset($_POST['sure']) && is_numeric($_POST['sure']) ? (int)$_POST['sure'] : -1;
        $yil     = (int)($_POST['donem_yil'] ?? 0);
        $ay      = (int)($_POST['donem_ay'] ?? 0);
        $ym      = sprintf('%04d-%02d', $yil, $ay);
        $tek = function ($s, $uz) { // tek satır, fazla boşluksuz, en çok $uz karakter
            $s = trim(preg_replace('/\s+/u', ' ', (string)$s));
            return mb_substr($s, 0, $uz, 'UTF-8');
        };
        $grup    = $GD_KAT[$kat][1] ?? '';
        $plaka   = $grup === 'arac' ? mb_strtoupper(preg_replace('/\s+/u', '', $tek($_POST['arac_plaka'] ?? '', 20)), 'UTF-8') : '';
        $sofor   = $grup === 'personel' ? $tek($_POST['sofor_ad'] ?? '', 150) : '';
        $aciklama = $tek($_POST['aciklama'] ?? '', 255);
        $buYil = (int)date('Y');

        if (!isset($GD_SIRKET[$sirket])) {
            $hata = 'Şirketi seçin (Limited / Şahıs).';
        } elseif (!isset($GD_KAT[$kat])) {
            $hata = 'Gider türünü seçin.';
        } elseif ($tutar === null || $tutar <= 0 || $tutar >= 100000000) {
            $hata = 'Tutar anlaşılmadı. Örnek: 1.250,50';
        } elseif (!rp_tarih_gecerli($tarih) || (int)substr($tarih, 0, 4) < 2020 || (int)substr($tarih, 0, 4) > $buYil + 1) {
            $hata = 'Ödeme tarihini seçin.';
        } elseif (!isset($GD_SURE[$sure])) {
            $hata = 'Gidere yazılacağı dönemi seçin.';
        } elseif ($sure > 0 && ($ay < 1 || $ay > 12 || $yil < 2020 || $yil > $buYil + 1)) {
            $hata = 'Dönemin ayını ve yılını seçin.';
        }
        if ($hata === null && $id > 0) {
            $st = $db->prepare("SELECT id FROM giderler WHERE id = ? AND silindi = 0");
            $st->execute([$id]);
            if (!$st->fetchColumn()) $hata = 'Düzenlenen gider bulunamadı (silinmiş olabilir).';
        }
        if ($hata === null) {
            list($dBas, $dBit) = gd_donem($sure, $tarih, $ym);
            $simdi = date('Y-m-d H:i:s');
            $deger = [$sirket, $kat, $tutar, $tarih, $sure, $dBas, $dBit, $plaka !== '' ? $plaka : null, $sofor !== '' ? $sofor : null, $aciklama !== '' ? $aciklama : null];
            try {
                if ($id > 0) {
                    $st = $db->prepare("UPDATE giderler SET sirket = ?, kategori = ?, tutar = ?, tarih = ?, sure = ?, donem_bas = ?, donem_bit = ?,
                                        arac_plaka = ?, sofor_ad = ?, aciklama = ?, updated_at = ? WHERE id = ? AND silindi = 0");
                    $st->execute(array_merge($deger, [$simdi, $id]));
                } else {
                    $st = $db->prepare("INSERT INTO giderler (sirket, kategori, tutar, tarih, sure, donem_bas, donem_bit, arac_plaka, sofor_ad, aciklama, created_by, created_at)
                                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                    $st->execute(array_merge($deger, [isset($_SESSION['admin_id']) ? (int)$_SESSION['admin_id'] : null, $simdi]));
                }
                $basari = ($id > 0 ? 'Gider güncellendi: ' : 'Gider kaydedildi: ') . $GD_KAT[$kat][0] . ' · ' . gd_tl($tutar) . ' (' . $GD_SIRKET_UZUN[$sirket] . ')';
                $kayit = ['tutar' => $tutar, 'sure' => $sure, 'donem_bas' => $dBas, 'donem_bit' => $dBit];
                if ($from !== null && !gd_aylara($kayit, $from, $to)) {
                    $basari .= '. Seçili döneme girmiyor (gider dönemi: ' . ($sure === 0 ? date('d.m.Y', strtotime($tarih)) : gd_donem_yazi($kayit)) . '); görmek için yukarıdan dönemi değiştirin.';
                }
            } catch (Throwable $e) {
                error_log('[giderler] ' . $e->getMessage());
                $hata = 'Kaydedilemedi, tekrar deneyin.';
            }
        }
    } elseif ($islem === 'aylik') {
        $yil   = (int)($_POST['donem_yil'] ?? 0);
        $ay    = (int)($_POST['donem_ay'] ?? 0);
        $tarih = rp_tarih_normal($_POST['tarih'] ?? '');
        $girdi = isset($_POST['a']) && is_array($_POST['a']) ? $_POST['a'] : [];
        $buYil = (int)date('Y');
        if ($ay < 1 || $ay > 12 || $yil < 2020 || $yil > $buYil + 1) {
            $hata = 'Hangi ayın rakamları olduğunu seçin.';
        } elseif (!rp_tarih_gecerli($tarih) || (int)substr($tarih, 0, 4) < 2020 || (int)substr($tarih, 0, 4) > $buYil + 1) {
            $hata = 'Ödeme tarihini seçin.';
        }
        $plan = [];
        if ($hata === null) {
            $ym = sprintf('%04d-%02d', $yil, $ay);
            $mevcut = gd_aylik_mevcut($db, $ym);
            foreach ($GD_AYLIK as $k) {
                foreach ($GD_SIRKET as $s => $_) {
                    // kilitli hücre (birden çok kayıt) formdan gelmez; gelmeyen hücreye dokunulmaz
                    if (!isset($girdi[$k]) || !is_array($girdi[$k]) || !array_key_exists($s, $girdi[$k])) continue;
                    $var = $mevcut[$k][$s] ?? [];
                    if (count($var) > 1) continue;
                    $ham = trim((string)$girdi[$k][$s]);
                    if ($ham === '') {
                        if ($var) $plan[] = ['sil', $var[0]['id']];
                        continue;
                    }
                    $t = gd_tutar_oku($ham);
                    if ($t === null || $t <= 0 || $t >= 100000000) {
                        $hata = $GD_KAT[$k][0] . ' (' . $GD_SIRKET_UZUN[$s] . '): tutar anlaşılmadı. Örnek: 1.250,50 — hiçbir şey kaydedilmedi.';
                        break 2;
                    }
                    if ($var) {
                        if (abs($var[0]['tutar'] - $t) >= 0.005) $plan[] = ['guncelle', $var[0]['id'], $t];
                    } else {
                        $plan[] = ['ekle', $k, $s, $t];
                    }
                }
            }
        }
        if ($hata === null) {
            $say = ['ekle' => 0, 'guncelle' => 0, 'sil' => 0];
            $simdi = date('Y-m-d H:i:s');
            try {
                $db->beginTransaction();
                $ekle = $db->prepare("INSERT INTO giderler (sirket, kategori, tutar, tarih, sure, donem_bas, donem_bit, aciklama, created_by, created_at)
                                      VALUES (?, ?, ?, ?, 1, ?, ?, 'Aylık giriş', ?, ?)");
                $guncelle = $db->prepare("UPDATE giderler SET tutar = ?, updated_at = ? WHERE id = ? AND silindi = 0");
                $sil = $db->prepare("UPDATE giderler SET silindi = 1, updated_at = ? WHERE id = ? AND silindi = 0");
                foreach ($plan as $p) {
                    if ($p[0] === 'ekle') {
                        $ekle->execute([$p[2], $p[1], $p[3], $tarih, $ym . '-01', gd_ay_son($ym), isset($_SESSION['admin_id']) ? (int)$_SESSION['admin_id'] : null, $simdi]);
                    } elseif ($p[0] === 'guncelle') {
                        $guncelle->execute([$p[2], $simdi, $p[1]]);
                    } else {
                        $sil->execute([$simdi, $p[1]]);
                    }
                    $say[$p[0]]++;
                }
                $db->commit();
                $parca = [];
                if ($say['ekle']) $parca[] = $say['ekle'] . ' yeni';
                if ($say['guncelle']) $parca[] = $say['guncelle'] . ' güncellendi';
                if ($say['sil']) $parca[] = $say['sil'] . ' silindi';
                $basari = rp_ay_ad($ym) . ' rakamları: ' . ($parca ? implode(', ', $parca) . '.' : 'değişiklik yok.');
                if ($from !== null && ($ym . '-01' > $to || gd_ay_son($ym) < $from)) {
                    $basari .= ' Bu ay seçili döneme girmiyor; görmek için yukarıdan dönemi değiştirin.';
                }
            } catch (Throwable $e) {
                if ($db->inTransaction()) $db->rollBack();
                error_log('[giderler] ' . $e->getMessage());
                $hata = 'Kaydedilemedi, hiçbir şey değişmedi. Tekrar deneyin.';
            }
        }
    } elseif ($islem === 'sil' || $islem === 'geri') {
        $id = (int)($_POST['id'] ?? 0);
        $st = $db->prepare("UPDATE giderler SET silindi = ?, updated_at = ? WHERE id = ? AND silindi = ?");
        $st->execute([$islem === 'sil' ? 1 : 0, date('Y-m-d H:i:s'), $id, $islem === 'sil' ? 0 : 1]);
        if ($st->rowCount() < 1) {
            $hata = 'Gider bulunamadı.';
        } elseif ($islem === 'sil') {
            $_SESSION['gd_geri_al'] = ['id' => $id, 't' => time()];
        } else {
            unset($_SESSION['gd_geri_al']);
            $basari = 'Silinen gider geri alındı.';
        }
    } else {
        $hata = 'Bilinmeyen işlem.';
    }
    if ($hata !== null) setFlashMessage('error', $hata);
    elseif ($basari !== null) setFlashMessage('success', $basari);
    header('Location: reports_expenses.php?' . rp_filtre_qs()); // sayfa başı: mesaj ve güncel özet görünsün
    exit;
}

/* ------------------------------------------------------------------ */
/*  Giderler (seçili aralığa düşenler)                                 */
/* ------------------------------------------------------------------ */
$giderler = [];
if ($gdHazir) {
    $sql = "SELECT * FROM giderler WHERE silindi = 0";
    $p = [];
    if ($from !== null) {
        $sql .= " AND donem_bas <= ? AND donem_bit >= ?";
        $p = [$to, $from];
    }
    $st = $db->prepare($sql . " ORDER BY tarih DESC, id DESC");
    $st->execute($p);
    $giderler = $st->fetchAll(PDO::FETCH_ASSOC);
}

$gd = ['toplam' => 0.0, 'sirket' => ['ltd' => 0.0, 'sahis' => 0.0], 'grup' => [], 'kat' => [], 'arac' => [], 'ay' => []];
foreach ($giderler as &$g) {
    $aylar = gd_aylara($g, $from, $to);
    $g['pay'] = array_sum($aylar);
    $s = isset($GD_SIRKET[$g['sirket']]) ? $g['sirket'] : 'ltd';
    $k = $g['kategori'];
    $grp = $GD_KAT[$k][1] ?? 'isletme';
    $gd['toplam'] += $g['pay'];
    $gd['sirket'][$s] += $g['pay'];
    if (!isset($gd['grup'][$grp])) $gd['grup'][$grp] = ['ltd' => 0.0, 'sahis' => 0.0];
    $gd['grup'][$grp][$s] += $g['pay'];
    if (!isset($gd['kat'][$k])) $gd['kat'][$k] = ['ltd' => 0.0, 'sahis' => 0.0];
    $gd['kat'][$k][$s] += $g['pay'];
    if ($grp === 'arac') {
        $pl = trim((string)$g['arac_plaka']) !== '' ? $g['arac_plaka'] : '(araç seçilmemiş)';
        if (!isset($gd['arac'][$pl])) $gd['arac'][$pl] = ['yakit' => 0.0, 'bakim' => 0.0, 'diger' => 0.0];
        $gd['arac'][$pl][$GD_ARAC_KAT[$k] ?? 'diger'] += $g['pay'];
    }
    foreach ($aylar as $ym => $v) {
        if (!isset($gd['ay'][$ym])) $gd['ay'][$ym] = ['ltd' => 0.0, 'sahis' => 0.0];
        $gd['ay'][$ym][$s] += $v;
    }
}
unset($g);
ksort($gd['arac']);
$sirali = []; // dökümde gider türleri tanım sırasıyla (KDV, muhtasar, SGK…); listede olmayan eski türler sona
foreach ($GD_KAT as $kk => $_) if (isset($gd['kat'][$kk])) $sirali[$kk] = $gd['kat'][$kk];
$gd['kat'] = $sirali + $gd['kat'];

// Aylık döküm: gider düşen aylar (yeniden eskiye)
$aylar = array_keys($gd['ay']);
rsort($aylar);

/* ------------------------------------------------------------------ */
/*  Excel (CSV): seçili aralığa düşen giderler                          */
/* ------------------------------------------------------------------ */
if (($_GET['export'] ?? '') === 'csv') {
    $guvenli = function ($v) { // Excel formül enjeksiyonuna karşı
        $v = (string)$v;
        return preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v;
    };
    $sayi = function ($v) { return number_format((float)$v, 2, ',', ''); };
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="giderler_' . ($from ?? 'tumu') . '_' . ($to ?? 'tumu') . '.csv"');
    header('Cache-Control: no-store');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Ödeme tarihi', 'Şirket', 'Grup', 'Gider türü', 'Dönem', 'Araç', 'Şoför', 'Açıklama', 'Tutar (TL)', 'Bu aralığa düşen (TL)'], ';');
    foreach ($giderler as $g) {
        $k = $g['kategori'];
        fputcsv($out, [
            date('d.m.Y', strtotime($g['tarih'])),
            $GD_SIRKET_UZUN[$g['sirket']] ?? $g['sirket'],
            $GD_GRUP[$GD_KAT[$k][1] ?? 'isletme'][0],
            $guvenli($GD_KAT[$k][0] ?? $k),
            (int)$g['sure'] === 0 ? date('d.m.Y', strtotime($g['tarih'])) : gd_donem_yazi($g),
            $guvenli($g['arac_plaka']),
            $guvenli($g['sofor_ad']),
            $guvenli($g['aciklama']),
            $sayi($g['tutar']),
            $sayi($g['pay']),
        ], ';');
    }
    fputcsv($out, [], ';');
    fputcsv($out, ['', '', '', 'Toplam gider', '', '', '', '', '', $sayi($gd['toplam'])], ';');
    fputcsv($out, ['', '', '', 'Limited şirket', '', '', '', '', '', $sayi($gd['sirket']['ltd'])], ';');
    fputcsv($out, ['', '', '', 'Şahıs şirketi', '', '', '', '', '', $sayi($gd['sirket']['sahis'])], ';');
    fclose($out);
    exit;
}

/* ------------------------------------------------------------------ */
/*  Form için listeler                                                  */
/* ------------------------------------------------------------------ */
$soforler = rp_soforler($db);
$plakalar = [];
foreach ($soforler as $s) if (trim((string)$s['plate']) !== '') $plakalar[strtoupper(trim($s['plate']))] = true;
$plakaSirket = []; // plaka => en son girilen şirket (araç giderinde şirket kendiliğinden seçilsin)
if ($gdHazir) {
    foreach ($db->query("SELECT arac_plaka, sirket FROM giderler WHERE silindi = 0 AND arac_plaka IS NOT NULL ORDER BY id")->fetchAll(PDO::FETCH_ASSOC) as $s) {
        $plakalar[$s['arac_plaka']] = true;
        $plakaSirket[$s['arac_plaka']] = $s['sirket'];
    }
}
ksort($plakalar);
$geriAl = null;
if (!empty($_SESSION['gd_geri_al']) && time() - (int)$_SESSION['gd_geri_al']['t'] < 300) {
    $st = $db->prepare("SELECT * FROM giderler WHERE id = ? AND silindi = 1");
    $st->execute([(int)$_SESSION['gd_geri_al']['id']]);
    $geriAl = $st->fetch(PDO::FETCH_ASSOC) ?: null;
}
unset($_SESSION['gd_geri_al']);
$buYil = (int)date('Y');
$AY_AD = [1 => 'Ocak', 'Şubat', 'Mart', 'Nisan', 'Mayıs', 'Haziran', 'Temmuz', 'Ağustos', 'Eylül', 'Ekim', 'Kasım', 'Aralık'];

$pageTitle = 'Raporlar › Giderler';
require_once __DIR__ . '/includes/header.php';
rp_stil();
rp_ust('gider');
?>
<style>
    /* Grup renkleri: vergi & SGK = mavi, araç = turuncu, personel = mor, işletme = gri (Genel rapordaki çubuklarla aynı yapı) */
    .rp-sayfa { --gd-mor: #7c3aed; }
    [data-bs-theme="dark"] .rp-sayfa { --gd-mor: #8b5cf6; }
    .rp-r-mor { background: var(--gd-mor); }
    .gd-mini4 { grid-template-columns: repeat(2, 1fr); }
    .gd-sirket-ad { display: inline-flex; align-items: center; gap: .5rem; font-weight: 700; }
    .gd-sirket-ad i { width: 2rem; height: 2rem; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center;
                      background: var(--primary-light); color: var(--primary); font-style: normal; font-size: 1rem; }
    .gd-arac-bar { display: flex; flex-wrap: wrap; gap: .5rem; justify-content: flex-end; margin-bottom: 1rem; }
    .gd-arac-bar .btn { font-weight: 600; }
    .gd-grup td { background: var(--hover-bg); font-weight: 700; }
    .gd-grup td i { color: var(--text-muted); }
    .gd-alt td:first-child { padding-left: 2rem; }
    .gd-liste td { vertical-align: middle; }
    .gd-liste .gd-dnm { display: block; font-size: .72rem; color: var(--text-muted); }
    .gd-islem { white-space: nowrap; }
    .gd-islem .btn { padding: .2rem .45rem; }
    .gd-bolum { margin-top: 1rem; }
    #gdModal .gd-sirket .btn { font-weight: 600; }
    #gdAylikModal td, #gdAylikModal th { vertical-align: middle; }
    #gdAylikModal input.form-control { text-align: right; font-variant-numeric: tabular-nums; min-width: 0; width: 100%; }
    #gdAylikModal input:disabled { background: var(--hover-bg); }
    #gdAylikModal table { table-layout: fixed; }
    #gdAylikModal thead th:first-child { width: 38%; }
    #gdAylikModal tbody td:first-child { white-space: normal; line-height: 1.2; }
    @media (max-width: 575.98px) {
        .gd-arac-bar .btn { flex: 1 1 0; }
        /* telefonda dökümler yana kaymadan sığsın: küçük yazı, gider adı alt satıra geçebilir */
        .gd-dokum td, .gd-dokum th { font-size: .74rem; padding: .4rem .25rem; letter-spacing: -.01em; }
        .gd-dokum td:first-child { white-space: normal; min-width: 5.5rem; }
        .gd-dokum .gd-alt td:first-child { padding-left: .7rem; }
        #gdAylikModal td, #gdAylikModal th { padding: .35rem .2rem; font-size: .8rem; }
        #gdAylikModal input.form-control { padding-left: .3rem; padding-right: .3rem; font-size: .85rem; }
    }
</style>
<?php
// Grup toplamları (genel ve şirkete göre) ve kayıt sayıları
$grupTop = [];
$grupSirket = ['ltd' => [], 'sahis' => []];
foreach ($gd['grup'] as $gk => $gs) {
    $grupTop[$gk] = $gs['ltd'] + $gs['sahis'];
    $grupSirket['ltd'][$gk] = $gs['ltd'];
    $grupSirket['sahis'][$gk] = $gs['sahis'];
}
$sirketSay = ['ltd' => 0, 'sahis' => 0];
foreach ($giderler as $g) if (isset($sirketSay[$g['sirket']])) $sirketSay[$g['sirket']]++;
/** Gruplara göre bölümlü çubuk (vergi & SGK · araç · personel · işletme) */
$grupSeg = function ($tutarlar, $baslik) use ($GD_GRUP, $GD_GRUP_RENK) {
    $p = [];
    foreach ($GD_GRUP_RENK as $gk => $renk) {
        $t = $tutarlar[$gk] ?? 0.0;
        $p[] = ['ad' => $GD_GRUP[$gk][0], 'deger' => $t, 'yazi' => gd_tl($t), 'renk' => $renk, 'ipucu' => $GD_GRUP[$gk][0] . "\n" . gd_tl($t)];
    }
    gd_seg($p, $baslik);
};
$mini = function ($t) { return $t > 0.005 ? e(gd_tl($t)) : '—'; };
?>

<div class="rp-sayfa">

<?php if (!$gdHazir): ?>
<div class="alert alert-danger"><i class="bi bi-exclamation-triangle-fill me-2"></i>Gider tablosu hazırlanamadı; giderler kaydedilemez. Yöneticiye haber verin.</div>
<?php endif; ?>

<?php if ($geriAl): ?>
<div class="alert alert-secondary d-flex flex-wrap align-items-center gap-2" id="gdGeriAl" role="status">
    <i class="bi bi-trash3"></i>
    <div class="flex-grow-1">Gider silindi: <strong><?= e(($GD_KAT[$geriAl['kategori']][0] ?? $geriAl['kategori']) . ' · ' . gd_tl($geriAl['tutar'])) ?></strong> (<?= e($GD_SIRKET_UZUN[$geriAl['sirket']] ?? $geriAl['sirket']) ?>, <?= e(date('d.m.Y', strtotime($geriAl['tarih']))) ?>)</div>
    <form method="post" action="reports_expenses.php?<?= e(rp_filtre_qs()) ?>" class="m-0">
        <?= csrfField() ?>
        <input type="hidden" name="gd_islem" value="geri">
        <input type="hidden" name="id" value="<?= (int)$geriAl['id'] ?>">
        <button type="submit" class="btn btn-warning btn-sm fw-bold"><i class="bi bi-arrow-counterclockwise me-1"></i>Geri al</button>
    </form>
</div>
<?php endif; ?>

<!-- Gider girişi: tek tek ya da muhasebeden gelen aylık rakamlar -->
<div class="gd-arac-bar">
    <button type="button" class="btn btn-outline-primary" data-gd-aylik <?= $gdHazir ? '' : 'disabled' ?>><i class="bi bi-calendar-plus me-1"></i>Aylık giriş (muhasebe)</button>
    <button type="button" class="btn btn-primary" data-gd-ekle <?= $gdHazir ? '' : 'disabled' ?>><i class="bi bi-plus-lg me-1"></i>Gider ekle</button>
</div>

<?php if (!$giderler): ?>
<div class="card table-card mb-4"><div class="card-body text-center text-body-secondary py-5">
    Bu aralıkta gider yok.<br>Muhasebeden gelen aylık rakamlar için <strong>Aylık giriş</strong>, yakıt / bakım gibi tek giderler için <strong>Gider ekle</strong>.
</div></div>
<?php else: ?>

<!-- Gider durumu (Genel rapordaki "İş durumu" gibi): toplam ve gruplara dağılım -->
<div class="card rp-kart mb-3" id="gdDurum"><div class="card-body">
    <div class="d-flex justify-content-between align-items-baseline flex-wrap gap-2 mb-2">
        <div><span class="rp-orta" data-gd="gider" data-t="<?= number_format($gd['toplam'], 2, '.', '') ?>"><?= e(gd_tl($gd['toplam'])) ?></span> <span class="rp-note">toplam gider</span></div>
        <span class="rp-note"><?= count($giderler) ?> kayıt</span>
    </div>
    <?php $grupSeg($grupTop, 'Giderler gruplara göre'); ?>
</div></div>

<!-- Şirket kartları (Genel rapordaki para birimi kartları gibi): her şirket kendi kartında -->
<div class="row row-cols-1 row-cols-md-2 g-3 mb-4" id="gdKartlar">
    <?php foreach ($GD_SIRKET_UZUN as $sk => $sa): $st = $gd['sirket'][$sk]; ?>
    <div class="col">
        <div class="card rp-kart h-100" data-sirket="<?= e($sk) ?>"><div class="card-body">
            <div class="d-flex justify-content-between align-items-center gap-2 mb-2">
                <span class="gd-sirket-ad"><i><?= $sk === 'ltd' ? 'L' : 'Ş' ?></i><?= e($sa) ?></span>
                <span class="rp-note"><?= (int)$sirketSay[$sk] ?> kayıt</span>
            </div>
            <div class="rp-label">Toplam gider</div>
            <div class="rp-hero mb-3" data-gd-sirket="<?= e($sk) ?>" data-t="<?= number_format($st, 2, '.', '') ?>"><?= e(gd_tl($st)) ?></div>
            <?php $grupSeg($grupSirket[$sk], $sa . ' giderleri'); ?>
            <div class="rp-mini gd-mini4">
                <?php foreach ($GD_GRUP_RENK as $gk => $_): ?>
                <div><?= e($GD_GRUP[$gk][0]) ?><b data-gd-grup="<?= e($sk . '-' . $gk) ?>"><?= $mini($grupSirket[$sk][$gk] ?? 0.0) ?></b></div>
                <?php endforeach; ?>
            </div>
        </div></div>
    </div>
    <?php endforeach; ?>
</div>

<!-- Ayrıntılar: Genel rapordaki gibi düğmeyle açılır (seçim sayfa yenilenince hatırlanır) -->
<div class="card rp-kart mb-4" id="gdAyrinti"><div class="card-body">
    <h6 class="mb-0 fw-bold"><i class="bi bi-list-ul me-2"></i>Ayrıntılar</h6>
    <div class="rp-secenekler mt-3">
        <?php foreach (['turler' => ['bi-pie-chart', 'Gider türleri'], 'aylik' => ['bi-calendar3', 'Aylık döküm'],
                        'arac' => ['bi-car-front', 'Araçlar'], 'liste' => ['bi-list-check', 'Gider listesi']] as $bk => $b): ?>
        <button type="button" class="btn btn-sm btn-outline-secondary" data-gd-bolum-ac="<?= e($bk) ?>" aria-pressed="false"><i class="bi <?= $b[0] ?> me-1"></i><?= e($b[1]) ?></button>
        <?php endforeach; ?>
    </div>

    <!-- Gider türleri: şirkete göre (vergi ve SGK ayrı ayrı) -->
    <div class="gd-bolum" data-gd-bolum="turler" hidden>
        <div class="table-responsive">
            <table class="table rp-table gd-dokum mb-0">
                <thead class="table-light">
                    <tr><th>Gider</th><th class="text-end">Limited</th><th class="text-end">Şahıs</th><th class="text-end">Toplam</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($GD_GRUP as $gk => $ga): if (empty($gd['grup'][$gk])) continue; $gs = $gd['grup'][$gk]; ?>
                    <tr class="gd-grup" data-gd-grup-satir="<?= e($gk) ?>">
                        <td><i class="bi <?= e($ga[1]) ?> me-2"></i><?= e($ga[0]) ?></td>
                        <td class="text-end"><?= gd_hucre($gs['ltd']) ?></td>
                        <td class="text-end"><?= gd_hucre($gs['sahis']) ?></td>
                        <td class="text-end"><?= gd_hucre($gs['ltd'] + $gs['sahis']) ?></td>
                    </tr>
                    <?php foreach ($gd['kat'] as $kk => $ks):
                        if (($GD_KAT[$kk][1] ?? 'isletme') !== $gk) continue; ?>
                    <tr class="gd-alt" data-gd-kat="<?= e($kk) ?>">
                        <td><?= e($GD_KAT[$kk][0] ?? $kk) ?></td>
                        <td class="text-end"><?= gd_hucre($ks['ltd']) ?></td>
                        <td class="text-end"><?= gd_hucre($ks['sahis']) ?></td>
                        <td class="text-end"><?= gd_hucre($ks['ltd'] + $ks['sahis']) ?></td>
                    </tr>
                    <?php endforeach; ?>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr>
                        <td>TOPLAM</td>
                        <td class="text-end"><?= gd_hucre($gd['sirket']['ltd']) ?></td>
                        <td class="text-end"><?= gd_hucre($gd['sirket']['sahis']) ?></td>
                        <td class="text-end"><?= gd_hucre($gd['toplam']) ?></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>

    <!-- Aylık döküm -->
    <div class="gd-bolum" data-gd-bolum="aylik" hidden>
        <div class="table-responsive">
            <table class="table rp-table gd-dokum mb-0">
                <thead class="table-light">
                    <tr><th>Ay</th><th class="text-end">Limited</th><th class="text-end">Şahıs</th><th class="text-end">Toplam gider</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($aylar as $ym): $ga = $gd['ay'][$ym]; ?>
                    <tr data-ay="<?= e($ym) ?>">
                        <td class="fw-semibold"><?= e(rp_ay_ad($ym)) ?></td>
                        <td class="text-end"><?= gd_hucre($ga['ltd']) ?></td>
                        <td class="text-end"><?= gd_hucre($ga['sahis']) ?></td>
                        <td class="text-end fw-semibold"><?= gd_hucre($ga['ltd'] + $ga['sahis']) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr>
                        <td>TOPLAM</td>
                        <td class="text-end"><?= gd_hucre($gd['sirket']['ltd']) ?></td>
                        <td class="text-end"><?= gd_hucre($gd['sirket']['sahis']) ?></td>
                        <td class="text-end"><?= gd_hucre($gd['toplam']) ?></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>

    <!-- Araçlar -->
    <div class="gd-bolum" data-gd-bolum="arac" hidden>
        <?php if (!$gd['arac']): ?>
        <div class="text-center text-body-secondary py-4">Bu aralıkta araç gideri yok.</div>
        <?php else: ?>
        <div class="table-responsive">
            <table class="table rp-table gd-dokum mb-0">
                <thead class="table-light">
                    <tr><th>Araç</th><?php foreach ($GD_ARAC_SUTUN as $sa): ?><th class="text-end"><?= e($sa) ?></th><?php endforeach; ?><th class="text-end">Toplam</th></tr>
                </thead>
                <tbody>
                    <?php $aracTop = ['yakit' => 0.0, 'bakim' => 0.0, 'diger' => 0.0];
                    foreach ($gd['arac'] as $pl => $a): foreach ($a as $kk => $v) $aracTop[$kk] += $v; ?>
                    <tr>
                        <td class="fw-semibold"><?= e($pl) ?></td>
                        <?php foreach (array_keys($GD_ARAC_SUTUN) as $kk): ?><td class="text-end"><?= gd_hucre($a[$kk]) ?></td><?php endforeach; ?>
                        <td class="text-end fw-semibold"><?= gd_hucre(array_sum($a)) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
                <?php if (count($gd['arac']) > 1): ?>
                <tfoot>
                    <tr>
                        <td>TOPLAM</td>
                        <?php foreach (array_keys($GD_ARAC_SUTUN) as $kk): ?><td class="text-end"><?= gd_hucre($aracTop[$kk]) ?></td><?php endforeach; ?>
                        <td class="text-end"><?= gd_hucre(array_sum($aracTop)) ?></td>
                    </tr>
                </tfoot>
                <?php endif; ?>
            </table>
        </div>
        <?php endif; ?>
    </div>

    <!-- Gider listesi (düzenle / kopyala / sil) -->
    <div class="gd-bolum" data-gd-bolum="liste" hidden>
        <table class="table table-hover rp-table gd-liste mb-0 w-100">
            <thead class="table-light">
                <tr>
                    <th>Ödeme tarihi</th>
                    <th>Gider</th>
                    <th>Şirket</th>
                    <th>Araç / şoför</th>
                    <th>Açıklama</th>
                    <th class="text-end">Tutar</th>
                    <th class="text-end">Bu aralığa düşen</th>
                    <th class="text-end">İşlem</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($giderler as $g):
                    $k = $g['kategori'];
                    $veri = ['id' => (int)$g['id'], 'sirket' => $g['sirket'], 'kategori' => $k, 'tutar' => number_format((float)$g['tutar'], 2, ',', '.'),
                             'tarih' => $g['tarih'], 'sure' => (int)$g['sure'], 'donem' => substr($g['donem_bas'], 0, 7),
                             'arac_plaka' => (string)$g['arac_plaka'], 'sofor_ad' => (string)$g['sofor_ad'], 'aciklama' => (string)$g['aciklama']]; ?>
                <tr data-gider="<?= e(json_encode($veri, JSON_UNESCAPED_UNICODE)) ?>">
                    <td data-order="<?= e($g['tarih'] . sprintf('%08d', (int)$g['id'])) ?>"><?= e(date('d.m.Y', strtotime($g['tarih']))) ?></td>
                    <td><span class="fw-semibold"><?= e($GD_KAT[$k][0] ?? $k) ?></span><span class="gd-dnm"><?= e($GD_GRUP[$GD_KAT[$k][1] ?? 'isletme'][0]) ?><?= (int)$g['sure'] > 0 ? ' · ' . e(gd_donem_yazi($g)) : '' ?></span></td>
                    <td><span class="badge bg-<?= $g['sirket'] === 'sahis' ? 'warning' : 'primary' ?>-subtle text-<?= $g['sirket'] === 'sahis' ? 'warning' : 'primary' ?>-emphasis"><?= e($GD_SIRKET[$g['sirket']] ?? $g['sirket']) ?></span></td>
                    <td><?= e(trim($g['arac_plaka'] . ' ' . $g['sofor_ad'])) ?></td>
                    <td class="text-wrap" style="min-width:8rem; max-width:18rem;"><?= e($g['aciklama']) ?></td>
                    <td class="text-end fw-semibold" data-order="<?= number_format((float)$g['tutar'], 2, '.', '') ?>"><?= e(gd_tl($g['tutar'])) ?></td>
                    <td class="text-end" data-order="<?= number_format($g['pay'], 2, '.', '') ?>"><?= abs($g['pay'] - (float)$g['tutar']) < 0.005 ? '<span class="text-body-secondary">tamamı</span>' : e(gd_tl($g['pay'])) ?></td>
                    <td class="text-end gd-islem">
                        <button type="button" class="btn btn-sm btn-outline-primary" data-gd-duzenle title="Düzenle" aria-label="Düzenle"><i class="bi bi-pencil"></i></button>
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-gd-kopyala title="Kopyala (sonraki dönem için)" aria-label="Kopyala"><i class="bi bi-copy"></i></button>
                        <button type="button" class="btn btn-sm btn-outline-danger" data-gd-sil title="Sil" aria-label="Sil"><i class="bi bi-trash"></i></button>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="5"><?= count($giderler) ?> gider</td>
                    <td class="text-end"></td>
                    <td class="text-end"><?= e(gd_tl($gd['toplam'])) ?></td>
                    <td></td>
                </tr>
            </tfoot>
        </table>
        <div class="rp-note mt-3">Birden çok aya yayılan gider (ör. geçici vergi 3 ay, sigorta 12 ay) her aya eşit bölünür; "Bu aralığa düşen" seçili döneme giren kısmıdır.</div>
    </div>
</div></div>
<?php endif; ?>

</div>

<!-- Sil (gizli form) -->
<form method="post" action="reports_expenses.php?<?= e(rp_filtre_qs()) ?>" id="gdSilForm" class="d-none">
    <?= csrfField() ?>
    <input type="hidden" name="gd_islem" value="sil">
    <input type="hidden" name="id" value="">
</form>

<!-- Gider ekle / düzenle -->
<div class="modal fade" id="gdModal" tabindex="-1" aria-labelledby="gdBaslik" aria-hidden="true">
    <div class="modal-dialog modal-dialog-scrollable">
        <form method="post" action="reports_expenses.php?<?= e(rp_filtre_qs()) ?>" class="modal-content" id="gdForm" novalidate>
            <?= csrfField() ?>
            <input type="hidden" name="gd_islem" value="kaydet">
            <input type="hidden" name="id" id="gdId" value="">
            <div class="modal-header">
                <h5 class="modal-title fw-bold" id="gdBaslik">Gider ekle</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Kapat"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-danger py-2 small d-none" id="gdHata" role="alert"></div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold mb-1 d-block">Şirket</label>
                    <div class="btn-group w-100 gd-sirket" role="group" aria-label="Şirket">
                        <?php foreach ($GD_SIRKET_UZUN as $sk => $sa): ?>
                        <input type="radio" class="btn-check" name="sirket" id="gdSirket_<?= e($sk) ?>" value="<?= e($sk) ?>" autocomplete="off">
                        <label class="btn btn-outline-primary" for="gdSirket_<?= e($sk) ?>"><?= e($sa) ?></label>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold mb-1" for="gdKategori">Gider türü</label>
                    <select name="kategori" id="gdKategori" class="form-select">
                        <option value="">Seçin…</option>
                        <?php foreach ($GD_GRUP as $gk => $ga): ?>
                        <optgroup label="<?= e($ga[0]) ?>">
                            <?php foreach ($GD_KAT as $kk => $ka): if ($ka[1] !== $gk) continue; ?>
                            <option value="<?= e($kk) ?>" data-grup="<?= e($ka[1]) ?>" data-sure="<?= (int)$ka[2] ?>" data-donem="<?= e($ka[3]) ?>"><?= e($ka[0]) ?></option>
                            <?php endforeach; ?>
                        </optgroup>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-6">
                        <label class="form-label small fw-semibold mb-1" for="gdTutar">Tutar (₺)</label>
                        <input type="text" name="tutar" id="gdTutar" class="form-control" inputmode="decimal" autocomplete="off" placeholder="ör. 1.250,50" maxlength="20">
                    </div>
                    <div class="col-6">
                        <label class="form-label small fw-semibold mb-1" for="gdTarih">Ödeme tarihi</label>
                        <input type="date" name="tarih" id="gdTarih" class="form-control rp-tarih" max="9999-12-31" placeholder="gg.aa.yyyy">
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold mb-1" for="gdSure">Gidere yazılacağı dönem</label>
                    <div class="row g-2">
                        <div class="col-12 col-sm-5">
                            <select name="sure" id="gdSure" class="form-select">
                                <?php foreach ($GD_SURE as $sv => $sa): ?><option value="<?= (int)$sv ?>"><?= e($sa) ?></option><?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-7 col-sm-4 gd-donem-ay">
                            <select name="donem_ay" id="gdDonemAy" class="form-select" aria-label="Dönemin ayı">
                                <?php foreach ($AY_AD as $an => $aa): ?><option value="<?= $an ?>"><?= e($aa) ?></option><?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-5 col-sm-3 gd-donem-ay">
                            <select name="donem_yil" id="gdDonemYil" class="form-select" aria-label="Dönemin yılı">
                                <?php for ($y = $buYil + 1; $y >= 2020; $y--): ?><option value="<?= $y ?>"><?= $y ?></option><?php endfor; ?>
                            </select>
                        </div>
                    </div>
                    <div class="form-text" id="gdDonemNot"></div>
                </div>
                <div class="mb-3 gd-arac-alan">
                    <label class="form-label small fw-semibold mb-1" for="gdPlaka">Araç (plaka)</label>
                    <input type="text" name="arac_plaka" id="gdPlaka" class="form-control text-uppercase" list="gdPlakalar" maxlength="20" autocomplete="off" placeholder="ör. 07BGL717">
                    <datalist id="gdPlakalar"><?php foreach (array_keys($plakalar) as $pl): ?><option value="<?= e($pl) ?>"><?php endforeach; ?></datalist>
                </div>
                <div class="mb-3 gd-sofor-alan">
                    <label class="form-label small fw-semibold mb-1" for="gdSofor">Şoför</label>
                    <input type="text" name="sofor_ad" id="gdSofor" class="form-control" list="gdSoforler" maxlength="150" autocomplete="off">
                    <datalist id="gdSoforler"><?php foreach ($soforler as $s): ?><option value="<?= e($s['ad']) ?>"><?php endforeach; ?></datalist>
                </div>
                <div class="mb-1">
                    <label class="form-label small fw-semibold mb-1" for="gdAciklama">Açıklama <span class="text-body-secondary fw-normal">(isteğe bağlı)</span></label>
                    <input type="text" name="aciklama" id="gdAciklama" class="form-control" maxlength="255" autocomplete="off" placeholder="ör. Shell, 45 lt · Kasım KDV">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Vazgeç</button>
                <button type="submit" class="btn btn-primary fw-bold" id="gdKaydet"><i class="bi bi-check2 me-1"></i>Kaydet</button>
            </div>
        </form>
    </div>
</div>

<!-- Aylık giriş: muhasebeden gelen rakamlar (seçilen ayın her türü için Limited / Şahıs) -->
<?php $oncekiAy = new DateTime('first day of last month'); ?>
<div class="modal fade" id="gdAylikModal" tabindex="-1" aria-labelledby="gdAylikBaslik" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <form method="post" action="reports_expenses.php?<?= e(rp_filtre_qs()) ?>" class="modal-content" id="gdAylikForm" novalidate>
            <?= csrfField() ?>
            <input type="hidden" name="gd_islem" value="aylik">
            <div class="modal-header">
                <h5 class="modal-title fw-bold" id="gdAylikBaslik"><i class="bi bi-calendar-plus me-2"></i>Aylık giriş · muhasebeden gelen rakamlar</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Kapat"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-danger py-2 small d-none" id="gdAHata" role="alert"></div>
                <div class="row g-2 mb-2">
                    <div class="col-12 col-sm-6">
                        <label class="form-label small fw-semibold mb-1" for="gdAAy">Hangi ayın rakamları</label>
                        <div class="d-flex gap-2">
                            <select name="donem_ay" id="gdAAy" class="form-select">
                                <?php foreach ($AY_AD as $an => $aa): ?><option value="<?= $an ?>" <?= $an === (int)$oncekiAy->format('n') ? 'selected' : '' ?>><?= e($aa) ?></option><?php endforeach; ?>
                            </select>
                            <select name="donem_yil" id="gdAYil" class="form-select" style="max-width:7rem" aria-label="Yıl">
                                <?php for ($y = $buYil + 1; $y >= 2020; $y--): ?><option value="<?= $y ?>" <?= $y === (int)$oncekiAy->format('Y') ? 'selected' : '' ?>><?= $y ?></option><?php endfor; ?>
                            </select>
                        </div>
                    </div>
                    <div class="col-12 col-sm-6">
                        <label class="form-label small fw-semibold mb-1" for="gdATarih">Ödeme tarihi <span class="text-body-secondary fw-normal">(yeni eklenenlere yazılır)</span></label>
                        <input type="date" name="tarih" id="gdATarih" class="form-control rp-tarih" max="9999-12-31" placeholder="gg.aa.yyyy" value="<?= e(date('Y-m-d')) ?>">
                    </div>
                </div>
                <div class="form-text mb-2" id="gdADurum"></div>
                <div class="table-responsive">
                    <table class="table table-sm mb-0">
                        <thead class="table-light">
                            <tr><th>Gider</th><th class="text-end">Limited<span class="d-none d-sm-inline"> şirket</span> (₺)</th><th class="text-end">Şahıs<span class="d-none d-sm-inline"> şirketi</span> (₺)</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($GD_AYLIK as $k): ?>
                            <tr>
                                <td class="fw-semibold"><?= e($GD_KAT[$k][0]) ?></td>
                                <?php foreach ($GD_SIRKET as $s => $_): ?>
                                <td><input type="text" class="form-control form-control-sm" name="a[<?= e($k) ?>][<?= e($s) ?>]" data-a-kat="<?= e($k) ?>" data-a-sirket="<?= e($s) ?>"
                                           inputmode="decimal" autocomplete="off" maxlength="20" size="8" aria-label="<?= e($GD_KAT[$k][0] . ' · ' . $GD_SIRKET_UZUN[$s]) ?>"></td>
                                <?php endforeach; ?>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <div class="rp-note mt-2">Boş kutu kaydedilmez. Geçici vergi (3 aylık), yakıt, bakım gibi tek giderler için "Gider ekle".</div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Vazgeç</button>
                <button type="submit" class="btn btn-primary fw-bold" id="gdAKaydet"><i class="bi bi-check2 me-1"></i>Kaydet</button>
            </div>
        </form>
    </div>
</div>

<?php
$gdJsVeri = json_encode([
    'plakaSirket' => $plakaSirket,
    'bugun' => date('Y-m-d'),
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
$gdJs = <<<'JS'
<script>
(function () {
    var V = window.GD_VERI || {};
    // Telefonda sekmeler yana kayar: açık sekme (Giderler, en sağda) yarım görünmesin
    var sekme = document.querySelector('.rp-tabs .nav-link.active');
    if (sekme) { var ul = sekme.closest('.rp-tabs'); if (ul && ul.scrollWidth > ul.clientWidth) ul.scrollLeft = sekme.parentNode.offsetLeft; }

    // Ayrıntılar (Genel rapordaki gibi): düğmeyle açılır, açık olana yeniden basınca kapanır; son seçim oturum boyunca hatırlanır
    var ayr = document.getElementById('gdAyrinti');
    function listeKur() {
        if (!window.jQuery || !jQuery.fn.DataTable) return;
        jQuery('table.gd-liste').each(function () {
            if (jQuery.fn.DataTable.isDataTable(this)) return;
            jQuery(this).DataTable({
                order: [[0, 'desc']],
                pageLength: 25,
                columnDefs: [
                    { targets: 7, orderable: false, responsivePriority: 1 },
                    { targets: 1, responsivePriority: 2 },
                    { targets: 5, responsivePriority: 3 },
                    { targets: 0, responsivePriority: 4 }
                ]
            });
        });
    }
    function bolumAc(b) {
        ayr.querySelectorAll('[data-gd-bolum-ac]').forEach(function (x) {
            var on = x.getAttribute('data-gd-bolum-ac') === b;
            x.classList.toggle('btn-primary', on);
            x.classList.toggle('btn-outline-secondary', !on);
            x.setAttribute('aria-pressed', on ? 'true' : 'false');
        });
        ayr.querySelectorAll('[data-gd-bolum]').forEach(function (x) { x.hidden = x.getAttribute('data-gd-bolum') !== b; });
        try { sessionStorage.setItem('gdBolum', b); } catch (e) {}
        if (b === 'liste') listeKur();
        if (window.jQuery && jQuery.fn.dataTable) {
            var t = jQuery.fn.dataTable.tables({ visible: true, api: true });
            t.columns.adjust();
            if (t.responsive) t.responsive.recalc();
        }
    }
    if (ayr) {
        ayr.querySelectorAll('[data-gd-bolum-ac]').forEach(function (x) {
            x.addEventListener('click', function () {
                var b = x.getAttribute('data-gd-bolum-ac');
                bolumAc(x.getAttribute('aria-pressed') === 'true' ? '' : b);
            });
        });
        var son = '';
        try { son = sessionStorage.getItem('gdBolum') || ''; } catch (e) {}
        if (son && ayr.querySelector('[data-gd-bolum="' + son + '"]')) bolumAc(son);
    }

    var modalEl = document.getElementById('gdModal');
    var form = document.getElementById('gdForm');
    if (!modalEl || !form || !window.bootstrap) return;
    if (modalEl.parentNode !== document.body) document.body.appendChild(modalEl); // sayfa yapısından bağımsız açılsın
    var modal = bootstrap.Modal.getOrCreateInstance(modalEl);
    var el = function (id) { return document.getElementById(id); };
    var kat = el('gdKategori'), sure = el('gdSure'), ay = el('gdDonemAy'), yil = el('gdDonemYil'), tarih = el('gdTarih'),
        plaka = el('gdPlaka'), sofor = el('gdSofor'), hata = el('gdHata'), not = el('gdDonemNot');
    var donemElle = false; // kullanıcı dönemi kendisi değiştirdiyse gider türü / tarih değişince ezilmez
    var sirketElle = false; // kullanıcı şirketi kendisi seçtiyse plaka değişince ezilmez
    var AYLAR = ['Ocak', 'Şubat', 'Mart', 'Nisan', 'Mayıs', 'Haziran', 'Temmuz', 'Ağustos', 'Eylül', 'Ekim', 'Kasım', 'Aralık'];

    function tarihDeger() { return tarih.value || V.bugun; }
    function tarihYaz(v) {
        if (tarih._flatpickr) tarih._flatpickr.setDate(v, false);
        else tarih.value = v;
    }
    function ymYaz(ym) {
        var p = ym.split('-');
        if (!yil.querySelector('option[value="' + parseInt(p[0], 10) + '"]')) return;
        yil.value = String(parseInt(p[0], 10));
        ay.value = String(parseInt(p[1], 10));
    }
    function ymEkle(ym, n) {
        var p = ym.split('-'), t = parseInt(p[0], 10) * 12 + parseInt(p[1], 10) - 1 + n;
        return Math.floor(t / 12) + '-' + ('0' + (t % 12 + 1)).slice(-2);
    }
    function secili() { return kat.options[kat.selectedIndex] || null; }
    function grup() { var o = secili(); return o ? (o.getAttribute('data-grup') || '') : ''; }

    // Gider türüne göre varsayılan dönem (ödeme tarihinden): bu ay / önceki ay / önceki çeyrek / önceki yıl
    function varsayilanDonem() {
        var o = secili();
        if (!o || !o.value) return;
        sure.value = o.getAttribute('data-sure');
        var ym = tarihDeger().slice(0, 7), d = o.getAttribute('data-donem');
        if (d === 'onceki') ym = ymEkle(ym, -1);
        else if (d === 'ceyrek') { var a = parseInt(ym.slice(5), 10); ym = ymEkle(ym.slice(0, 5) + ('0' + (a - (a - 1) % 3)).slice(-2), -3); }
        else if (d === 'yil') ym = (parseInt(ym.slice(0, 4), 10) - 1) + '-01';
        ymYaz(ym);
    }
    function alanlar() {
        var g = grup(), s = parseInt(sure.value, 10) || 0;
        document.querySelectorAll('.gd-arac-alan').forEach(function (el) { el.hidden = g !== 'arac'; });
        document.querySelectorAll('.gd-sofor-alan').forEach(function (el) { el.hidden = g !== 'personel'; });
        document.querySelectorAll('.gd-donem-ay').forEach(function (el) { el.hidden = s === 0; });
        if (s === 0) {
            not.textContent = 'Ödeme tarihindeki aya yazılır.';
        } else {
            var bas = yil.value + '-' + ('0' + ay.value).slice(-2), bit = ymEkle(bas, s - 1);
            var b = AYLAR[parseInt(bas.slice(5), 10) - 1] + ' ' + bas.slice(0, 4), e = AYLAR[parseInt(bit.slice(5), 10) - 1] + ' ' + bit.slice(0, 4);
            not.textContent = s === 1 ? b + ' ayına yazılır (KDV, SGK, muhtasar: hangi ayın vergisiyse o ay).'
                                      : b + ' – ' + e + ' arasına eşit bölünür (' + s + ' ay).';
        }
    }
    function sirketSec(v) {
        form.querySelectorAll('input[name="sirket"]').forEach(function (r) { r.checked = r.value === v; });
    }
    function hataGoster(m) {
        hata.textContent = m;
        hata.classList.toggle('d-none', !m);
        if (m) hata.scrollIntoView({ block: 'nearest' });
    }

    function ac(veri, kip) { // kip: 'yeni' | 'duzenle' | 'kopya'
        hataGoster('');
        form.reset();
        donemElle = kip !== 'yeni';
        sirketElle = kip !== 'yeni';
        el('gdId').value = kip === 'duzenle' ? veri.id : '';
        el('gdBaslik').textContent = kip === 'duzenle' ? 'Gideri düzenle' : (kip === 'kopya' ? 'Gider ekle (kopya)' : 'Gider ekle');
        if (veri) {
            sirketSec(veri.sirket);
            kat.value = veri.kategori;
            el('gdTutar').value = veri.tutar;
            plaka.value = veri.arac_plaka || '';
            sofor.value = veri.sofor_ad || '';
            el('gdAciklama').value = veri.aciklama || '';
            sure.value = String(veri.sure);
            if (kip === 'kopya') {
                tarihYaz(V.bugun);
                ymYaz(veri.sure > 0 ? ymEkle(veri.donem, veri.sure) : V.bugun.slice(0, 7));
            } else {
                tarihYaz(veri.tarih);
                ymYaz(veri.donem);
            }
        } else {
            var son = '';
            try { son = localStorage.getItem('gdSonSirket') || ''; } catch (e) {}
            sirketSec(son);
            tarihYaz(V.bugun);
            ymYaz(V.bugun.slice(0, 7));
            sure.value = '0';
        }
        alanlar();
        modal.show();
    }

    kat.addEventListener('change', function () { if (!donemElle) varsayilanDonem(); alanlar(); });
    [sure, ay, yil].forEach(function (el) { el.addEventListener('change', function () { donemElle = true; alanlar(); }); });
    tarih.addEventListener('change', function () { if (!donemElle) varsayilanDonem(); alanlar(); });
    form.querySelectorAll('input[name="sirket"]').forEach(function (r) { r.addEventListener('change', function () { sirketElle = true; }); });
    plaka.addEventListener('change', function () { // araç seçilince, o araca en son girilen şirket (şirket elle seçilmediyse)
        plaka.value = plaka.value.toUpperCase().replace(/\s+/g, '');
        var s = (V.plakaSirket || {})[plaka.value];
        if (s && !sirketElle) sirketSec(s);
    });

    // Sunucudaki gd_tutar_oku ile aynı kural: "1.250,50" / "1250,5" / "1250.50" / "12.500" → sayı; anlaşılmazsa null
    function tutarOku(s) {
        s = String(s).replace(/[^0-9.,]/g, '');
        if (!s) return null;
        if (s.indexOf(',') !== -1) s = s.replace(/\./g, '').replace(',', '.');
        else if (/^\d{1,3}(\.\d{3})+$/.test(s)) s = s.replace(/\./g, '');
        return /^\d+(\.\d{1,2})?$/.test(s) ? parseFloat(s) : null;
    }
    form.addEventListener('submit', function (ev) {
        var m = '';
        var sirket = form.querySelector('input[name="sirket"]:checked');
        var tutar = tutarOku(el('gdTutar').value);
        if (!sirket) m = 'Şirketi seçin (Limited / Şahıs).';
        else if (!kat.value) m = 'Gider türünü seçin.';
        else if (tutar === null || tutar <= 0) m = 'Tutar anlaşılmadı. Örnek: 1.250,50';
        else if (tutar >= 100000000) m = 'Tutar çok büyük, kontrol edin.';
        else if (!tarih.value) m = 'Ödeme tarihini seçin.';
        if (m) { ev.preventDefault(); hataGoster(m); return; }
        try { localStorage.setItem('gdSonSirket', sirket.value); } catch (e) {}
        el('gdKaydet').disabled = true; // çift kayıt olmasın
    });

    function satirVeri(btn) {
        var tr = btn.closest('tr[data-gider]');
        if (!tr && btn.closest('tr.child')) tr = btn.closest('tr.child').previousElementSibling; // telefonda açılan satır
        try { return tr ? JSON.parse(tr.getAttribute('data-gider')) : null; } catch (e) { return null; }
    }
    document.addEventListener('click', function (ev) {
        var b = ev.target.closest('[data-gd-ekle], [data-gd-duzenle], [data-gd-kopyala], [data-gd-sil]');
        if (!b) return;
        if (b.hasAttribute('data-gd-ekle')) { ac(null, 'yeni'); return; }
        var v = satirVeri(b);
        if (!v) return;
        if (b.hasAttribute('data-gd-duzenle')) ac(v, 'duzenle');
        else if (b.hasAttribute('data-gd-kopyala')) ac(v, 'kopya');
        else if (confirm('Bu gider silinsin mi?\n\n' + (kat.querySelector('option[value="' + v.kategori + '"]') || {}).textContent + ' · ' + v.tutar + ' ₺\n\nSildikten sonra hemen "Geri al" ile geri alabilirsiniz.')) {
            var f = document.getElementById('gdSilForm');
            f.querySelector('input[name="id"]').value = v.id;
            f.submit();
        }
    });

    // Aylık giriş (muhasebeden gelen rakamlar): ay seçilince o ayın mevcut rakamları kutulara gelir
    var aEl = el('gdAylikModal'), aForm = el('gdAylikForm');
    if (aEl && aForm) {
        if (aEl.parentNode !== document.body) document.body.appendChild(aEl);
        var aModal = bootstrap.Modal.getOrCreateInstance(aEl);
        var aAy = el('gdAAy'), aYil = el('gdAYil'), aTarih = el('gdATarih'), aHata = el('gdAHata'), aDurum = el('gdADurum'), aKaydet = el('gdAKaydet');
        var istekNo = 0;
        var hucreler = function () { return aForm.querySelectorAll('input[data-a-kat]'); };
        var aHataGoster = function (m) { aHata.textContent = m; aHata.classList.toggle('d-none', !m); if (m) aHata.scrollIntoView({ block: 'nearest' }); };
        var yukle = function () {
            var ym = aYil.value + '-' + ('0' + aAy.value).slice(-2), no = ++istekNo;
            aHataGoster('');
            hucreler().forEach(function (i) { i.value = ''; i.disabled = true; i.title = ''; });
            aDurum.textContent = 'Yükleniyor…';
            aKaydet.disabled = true;
            fetch('reports_expenses.php?aylik_veri=' + encodeURIComponent(ym), { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
                .then(function (r) { if (!r.ok || r.redirected) throw new Error(r.status); return r.json(); }) // yönlendirme = oturum kapanmış
                .then(function (j) {
                    if (no !== istekNo) return; // arada başka ay seçildi
                    if (!j || !j.ok) throw new Error('veri');
                    var dolu = 0, kilitli = 0;
                    hucreler().forEach(function (i) {
                        var v = (j.veri[i.getAttribute('data-a-kat')] || {})[i.getAttribute('data-a-sirket')];
                        i.disabled = false;
                        if (!v) return;
                        dolu++;
                        i.value = v.t;
                        if (v.n > 1) { kilitli++; i.disabled = true; i.title = 'Bu ayda ' + v.n + ' ayrı kayıt var (toplamı görünüyor); Gider listesinden düzenleyin.'; }
                    });
                    aDurum.textContent = dolu
                        ? 'Bu ay için daha önce girilen rakamlar kutularda: değiştirip kaydedebilir, kutuyu boşaltıp silebilirsiniz.' + (kilitli ? ' Gri kutularda birden çok kayıt var; onları Gider listesinden düzenleyin.' : '')
                        : 'Bu ay için henüz rakam girilmemiş.';
                    aKaydet.disabled = false;
                })
                .catch(function () {
                    if (no !== istekNo) return;
                    aDurum.textContent = '';
                    aHataGoster('Bu ayın rakamları okunamadı. Pencereyi kapatıp tekrar açın.');
                });
        };
        aAy.addEventListener('change', yukle);
        aYil.addEventListener('change', yukle);
        document.addEventListener('click', function (ev) {
            if (!ev.target.closest('[data-gd-aylik]')) return;
            if (aTarih._flatpickr) aTarih._flatpickr.setDate(V.bugun, false); else aTarih.value = V.bugun;
            yukle();
            aModal.show();
        });
        aForm.addEventListener('submit', function (ev) {
            var m = '';
            if (!aTarih.value) m = 'Ödeme tarihini seçin.';
            hucreler().forEach(function (i) {
                if (m || i.disabled || i.value.trim() === '') return;
                var t = tutarOku(i.value);
                if (t === null || t <= 0 || t >= 100000000) { m = i.getAttribute('aria-label') + ': tutar anlaşılmadı. Örnek: 1.250,50'; i.focus(); }
            });
            if (m) { ev.preventDefault(); aHataGoster(m); return; }
            aKaydet.disabled = true; // çift kayıt olmasın
        });
    }
})();
</script>
JS;
$extraJs = rp_js() . '<script>window.GD_VERI = ' . $gdJsVeri . ';</script>' . $gdJs;
require_once __DIR__ . '/includes/footer.php';
