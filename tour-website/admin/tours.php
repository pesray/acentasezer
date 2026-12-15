<?php
/**
 * Tur Yönetimi
 */

require_once __DIR__ . '/includes/auth.php';
requireLogin();
csrfProtect(); // form gönderimi + silme bağlantısı güvenlik anahtarı ister (CSRF)

$db = getDB();
$action = $_GET['action'] ?? 'list';
$id = $_GET['id'] ?? null;

// Aktif dilleri al
$languages = $db->query("SELECT * FROM languages WHERE is_active = 1 ORDER BY sort_order")->fetchAll();
$defaultLang = array_filter($languages, fn($l) => $l['is_default']);
$defaultLang = reset($defaultLang) ?: $languages[0] ?? ['code' => 'tr'];

// Turlarda fiyat / araç yok (sitede kart + WhatsApp rezervasyon). tour_vehicles kayıtları kaydette temizlenir.

// Tur galerisi (tours.gallery, JSON dizi): formdaki gizli alandan gelen listeyi temizler — boş/tekrar atılır, en çok 30 resim
const TOUR_GALLERY_MAX = 30;
function tourGalleryClean($raw) {
    $list = is_array($raw) ? $raw : json_decode((string)$raw, true);
    $out = [];
    if (!is_array($list)) return $out;
    foreach ($list as $p) {
        if (!is_string($p)) continue;
        $p = trim($p);
        if ($p === '' || strlen($p) > 255 || in_array($p, $out, true)) continue;
        $out[] = $p;
        if (count($out) >= TOUR_GALLERY_MAX) break;
    }
    return $out;
}

// Tur videoları (tours.videos, JSON dizi: Medya'dan video dosyası ya da YouTube adresi) — kurallar includes/tour_videos.php
// Sütun migrations/040_tur_videolari.sql ile eklenir; yoksa Videolar kartı uyarı gösterir, kayıt videolara dokunmaz
require_once INCLUDES_PATH . 'tour_videos.php';
try {
    $hasVideoCol = (bool)$db->query("SHOW COLUMNS FROM tours LIKE 'videos'")->fetch();
} catch (Exception $e) {
    $hasVideoCol = false;
}
// Videolar kartındaki "en çok X MB" bilgisi: Medya yükleme sınırı (50 MB) ve sunucu php.ini sınırlarının küçüğü
function tourIniBytes($v) {
    $v = trim((string)$v);
    if ($v === '') return 0;
    $n = (float)$v;
    switch (strtolower(substr($v, -1))) {
        case 'g': $n *= 1024; // devam (bilerek)
        case 'm': $n *= 1024;
        case 'k': $n *= 1024;
    }
    return (int)$n;
}
$tourVideoMaxMb = 50;
foreach (['upload_max_filesize', 'post_max_size'] as $iniKey) {
    $b = tourIniBytes(ini_get($iniKey));
    if ($b > 0) $tourVideoMaxMb = min($tourVideoMaxMb, (int)floor($b / 1048576));
}

// Sayfa ayarları işlemleri
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_page_settings'])) {
    $bgImage = $_POST['background_image'] ?? '';
    $featuresVisible = isset($_POST['features_visible']) ? 1 : 0;
    
    // Sayfa ayarlarını güncelle
    $pageSettingId = $db->query("SELECT id FROM page_settings WHERE page_key = 'tours'")->fetchColumn();
    if ($pageSettingId) {
        $stmt = $db->prepare("UPDATE page_settings SET background_image = ?, features_visible = ? WHERE id = ?");
        $stmt->execute([$bgImage, $featuresVisible, $pageSettingId]);
        
        // Çevirileri kaydet
        foreach ($_POST['page_translations'] ?? [] as $langCode => $trans) {
            $stmt = $db->prepare("
                INSERT INTO page_setting_translations (page_setting_id, language_code, title, slug, subtitle)
                VALUES (?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE title = VALUES(title), slug = VALUES(slug), subtitle = VALUES(subtitle)
            ");
            $stmt->execute([$pageSettingId, $langCode, $trans['title'] ?? '', $trans['slug'] ?? '', $trans['subtitle'] ?? '']);
        }
        
        setFlashMessage('success', 'Sayfa ayarları kaydedildi.');
    }
    header('Location: ' . ADMIN_URL . '/tours.php');
    exit;
}

// Form işlemleri (Tur ekleme/düzenleme)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['save_page_settings'])) {
    $isFeatured = isset($_POST['is_featured']) ? 1 : 0;
    $status = $_POST['status'] ?? 'draft';
    $sortOrder = (int)($_POST['sort_order'] ?? 0);
    $image = $_POST['image'] ?? '';
    // Galeri: alan formda yoksa (eski açık sekme vb.) mevcut galeri korunur
    $galleryPosted = array_key_exists('gallery', $_POST);
    $galleryList = tourGalleryClean($_POST['gallery'] ?? '');
    $galleryJson = $galleryList ? json_encode($galleryList, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : null;
    // Videolar: alan formda yoksa (eski açık sekme / sütun henüz yok) mevcut videolar korunur
    $videosPosted = $hasVideoCol && array_key_exists('videos', $_POST);
    $videoList = tour_videos_clean($_POST['videos'] ?? '');
    $videosJson = $videoList ? json_encode($videoList, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : null;

    // Çeviriler
    $translations = $_POST['translations'] ?? [];

    // Varsayılan dil kontrolü
    $defaultTitle = trim($translations[$defaultLang['code']]['title'] ?? '');
    // Adres yalnız a-z 0-9 - olabilir (site bu kalıbı tanıyor); boşsa başlıktan üretilir
    $defaultSlug = createSlug(trim($translations[$defaultLang['code']]['slug'] ?? '') ?: $defaultTitle);
    $defaultTrans = $translations[$defaultLang['code']] ?? [];
    
    if (empty($defaultTitle) || empty($defaultSlug)) {
        setFlashMessage('error', 'Varsayılan dil için başlık ve slug gereklidir.');
    } else {
        try {
            $db->beginTransaction();
            
            if ($id) {
                // Güncelle
                $stmt = $db->prepare("
                    UPDATE tours SET
                        title = ?, slug = ?, description = ?, content = ?,
                        image = ?, is_featured = ?, status = ?, sort_order = ?,
                        meta_title = ?, meta_description = ?
                    WHERE id = ?
                ");
                $stmt->execute([
                    $defaultTitle, $defaultSlug,
                    $defaultTrans['description'] ?? '',
                    $defaultTrans['content'] ?? '',
                    $image, $isFeatured, $status, $sortOrder,
                    $defaultTrans['meta_title'] ?? '', $defaultTrans['meta_description'] ?? '',
                    $id
                ]);
                if ($galleryPosted) {
                    $db->prepare("UPDATE tours SET gallery = ? WHERE id = ?")->execute([$galleryJson, $id]);
                }
                $tourId = $id;
            } else {
                // Ekle (price tabloda zorunlu ve varsayılansız → turlarda fiyat yok, 0 yazılır)
                $stmt = $db->prepare("
                    INSERT INTO tours (title, slug, description, content, image, gallery, is_featured, status, sort_order, meta_title, meta_description, price)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0)
                ");
                $stmt->execute([
                    $defaultTitle, $defaultSlug,
                    $defaultTrans['description'] ?? '',
                    $defaultTrans['content'] ?? '',
                    $image, $galleryJson, $isFeatured, $status, $sortOrder,
                    $defaultTrans['meta_title'] ?? '', $defaultTrans['meta_description'] ?? ''
                ]);
                $tourId = $db->lastInsertId();
            }
            if ($videosPosted) {
                $db->prepare("UPDATE tours SET videos = ? WHERE id = ?")->execute([$videosJson, $tourId]);
            }

            // Çevirileri kaydet
            foreach ($translations as $langCode => $trans) {
                if ($langCode === $defaultLang['code']) continue;
                if (trim($trans['title'] ?? '') === '') continue;
                // Adres: girilen ya da başlıktan; Kiril vb. başlıkta boş kalırsa varsayılan dilin adresi
                $trans['slug'] = createSlug(trim($trans['slug'] ?? '') ?: $trans['title']) ?: $defaultSlug;

                $stmt = $db->prepare("
                    INSERT INTO tour_translations (tour_id, language_code, title, slug, description, content, meta_title, meta_description)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE 
                        title = VALUES(title), slug = VALUES(slug), description = VALUES(description),
                        content = VALUES(content), meta_title = VALUES(meta_title), meta_description = VALUES(meta_description)
                ");
                $stmt->execute([
                    $tourId, $langCode, $trans['title'], $trans['slug'] ?? '',
                    $trans['description'] ?? '', $trans['content'] ?? '',
                    $trans['meta_title'] ?? '', $trans['meta_description'] ?? ''
                ]);
            }
            
            // Turlarda araç yok: eski araç seçimleri temizlenir
            $db->prepare("DELETE FROM tour_vehicles WHERE tour_id = ?")->execute([$tourId]);

            $db->commit();
            require_once INCLUDES_PATH . 'indexnow.php';
            setFlashMessage('success', ($id ? 'Tur güncellendi.' : 'Tur eklendi.') . indexnow_ping('tour', $tourId));
            header('Location: ' . ADMIN_URL . '/tours.php');
            exit;
        } catch (Exception $e) {
            $db->rollBack();
            setFlashMessage('error', 'Hata: ' . $e->getMessage());
        }
    }
}

// Silme işlemi
if ($action === 'delete' && $id) {
    try {
        $db->prepare("DELETE FROM tours WHERE id = ?")->execute([$id]);
        setFlashMessage('success', 'Tur silindi.');
    } catch (Exception $e) {
        setFlashMessage('error', 'Hata: ' . $e->getMessage());
    }
    header('Location: ' . ADMIN_URL . '/tours.php');
    exit;
}

// Düzenleme için veri al
$editData = null;
$editTranslations = [];
if ($action === 'edit' && $id) {
    $stmt = $db->prepare("SELECT * FROM tours WHERE id = ?");
    $stmt->execute([$id]);
    $editData = $stmt->fetch();

    // Çevirileri al
    $stmt = $db->prepare("SELECT * FROM tour_translations WHERE tour_id = ?");
    $stmt->execute([$id]);
    while ($row = $stmt->fetch()) {
        $editTranslations[$row['language_code']] = $row;
    }
}

// Galeri listesi (form için)
$editGallery = tourGalleryClean($editData['gallery'] ?? '');
$editVideos = tour_videos_clean($editData['videos'] ?? '');

// Sayfa ayarlarını al
$pageSettings =$db->query("SELECT * FROM page_settings WHERE page_key = 'tours'")->fetch();
$pageSettingTranslations = [];
if ($pageSettings) {
    $stmt = $db->prepare("SELECT * FROM page_setting_translations WHERE page_setting_id = ?");
    $stmt->execute([$pageSettings['id']]);
    while ($row = $stmt->fetch()) {
        $pageSettingTranslations[$row['language_code']] = $row;
    }
}

// Tüm turları al
$tours = $db->query("
    SELECT t.*
    FROM tours t
    ORDER BY t.sort_order, t.created_at DESC
")->fetchAll();

$pageTitle = 'Tur Yönetimi';
require_once __DIR__ . '/includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h1 class="h3 mb-0">Tur Yönetimi</h1>
    <?php if ($action === 'list'): ?>
    <div>
        <button type="button" class="btn btn-outline-secondary me-2" data-bs-toggle="modal" data-bs-target="#pageSettingsModal">
            <i class="bi bi-gear me-1"></i> Sayfa Ayarları
        </button>
        <a href="?action=add" class="btn btn-primary">
            <i class="bi bi-plus-lg me-1"></i> Yeni Tur Ekle
        </a>
    </div>
    <?php endif; ?>
</div>

<?php if ($action === 'add' || $action === 'edit'): ?>
<!-- Tur Formu - destinations.php ile birebir aynı yapı -->
<form method="post" action="?action=<?= $action ?><?= $id ? '&id=' . $id : '' ?>" enctype="multipart/form-data"><?= csrfField() ?>
    <div class="row">
        <div class="col-lg-8">
            <!-- Dil Tabları -->
            <div class="card mb-4">
                <div class="card-header bg-white py-2">
                    <ul class="nav nav-tabs lang-tabs card-header-tabs" role="tablist">
                        <?php foreach ($languages as $i => $lang): ?>
                        <li class="nav-item">
                            <button type="button" class="nav-link <?= $i === 0 ? 'active' : '' ?>" 
                                    data-bs-toggle="tab" data-bs-target="#lang-<?= $lang['code'] ?>">
                                <?= e($lang['flag']) ?> <?= e($lang['native_name']) ?>
                                <?php if ($lang['is_default']): ?><span class="text-danger">*</span><?php endif; ?>
                            </button>
                        </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
                <div class="card-body">
                    <div class="tab-content">
                        <?php foreach ($languages as $i => $lang): 
                            $trans = $editTranslations[$lang['code']] ?? [];
                            $isDefault = $lang['is_default'];
                            if ($isDefault && $editData) {
                                $trans = [
                                    'title' => $editData['title'],
                                    'slug' => $editData['slug'],
                                    'description' => $editData['description'],
                                    'meta_title' => $editData['meta_title'] ?? '',
                                    'meta_description' => $editData['meta_description'] ?? ''
                                ];
                            }
                        ?>
                        <div class="tab-pane fade <?= $i === 0 ? 'show active' : '' ?>" id="lang-<?= $lang['code'] ?>">
                            <div class="mb-3">
                                <label class="form-label">Başlık <?php if ($isDefault): ?><span class="text-danger">*</span><?php endif; ?></label>
                                <input type="text" name="translations[<?= $lang['code'] ?>][title]" 
                                       class="form-control title-input" data-lang="<?= $lang['code'] ?>"
                                       value="<?= e($trans['title'] ?? '') ?>" <?= $isDefault ? 'required' : '' ?>>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Slug <?php if ($isDefault): ?><span class="text-danger">*</span><?php endif; ?></label>
                                <input type="text" name="translations[<?= $lang['code'] ?>][slug]" 
                                       class="form-control slug-input" id="slug-<?= $lang['code'] ?>"
                                       value="<?= e($trans['slug'] ?? '') ?>" <?= $isDefault ? 'required' : '' ?>>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Kısa Açıklama</label>
                                <textarea name="translations[<?= $lang['code'] ?>][description]" class="form-control" rows="6"><?= e($trans['description'] ?? '') ?></textarea>
                                <small class="text-muted">Sitede tur kartında (ilk 3 satır) ve tur sayfasında görünür. Paragraf için araya boş satır bırakın. Fiyat/araç yok; "Rezervasyon" düğmesi WhatsApp'a tur adıyla mesaj açar.</small>
                            </div>

                            <div class="row">
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="form-label">Meta Başlık</label>
                                        <input type="text" name="translations[<?= $lang['code'] ?>][meta_title]" 
                                               class="form-control" value="<?= e($trans['meta_title'] ?? '') ?>">
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="form-label">Meta Açıklama</label>
                                        <textarea name="translations[<?= $lang['code'] ?>][meta_description]" class="form-control" rows="2"><?= e($trans['meta_description'] ?? '') ?></textarea>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <!-- Galeri: tur sayfasında mini resim galerisi (tıklayınca büyür) -->
            <div class="card mb-4">
                <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                    <h6 class="mb-0 fw-bold"><i class="bi bi-images me-1"></i> Galeri <span class="text-muted fw-normal small" id="tgCount"></span></h6>
                    <button type="button" class="btn btn-sm btn-primary" id="tgAdd">
                        <i class="bi bi-plus-lg me-1"></i> Resim Ekle
                    </button>
                </div>
                <div class="card-body">
                    <input type="hidden" name="gallery" id="tour_gallery" value="<?= e(json_encode($editGallery, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) ?>">
                    <div id="tgGrid" class="tg-admin-grid"></div>
                    <div id="tgEmpty" class="text-muted small py-2">
                        Henüz resim yok. <b>Resim Ekle</b>'ye basın: Kütüphane'den birden fazla resmi tıklayarak seçebilir ya da <b>Yükle</b> sekmesinden yeni resimleri toplu yükleyebilirsiniz (yüklenenler otomatik seçili gelir).
                    </div>
                    <small class="text-muted d-block mt-2">Resimler tur sayfasında bu sırayla görünür, misafir tıklayınca büyür. Sırayı oklarla değiştirin; <i class="bi bi-x-lg"></i> resmi yalnız galeriden çıkarır (Medya'dan silinmez). En çok <?= TOUR_GALLERY_MAX ?> resim. Değişiklikler <b>Kaydet</b>'e basınca geçerli olur.</small>
                </div>
            </div>

            <!-- Videolar: tur sayfasında video bölümü (Medya'dan video dosyası ya da YouTube linki; tıklayınca oynar) -->
            <div class="card mb-4">
                <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                    <h6 class="mb-0 fw-bold"><i class="bi bi-camera-video me-1"></i> Videolar <span class="text-muted fw-normal small" id="tvCount"></span></h6>
                    <?php if ($hasVideoCol): ?>
                    <button type="button" class="btn btn-sm btn-primary" id="tvAdd">
                        <i class="bi bi-plus-lg me-1"></i> Medya'dan Video
                    </button>
                    <?php endif; ?>
                </div>
                <div class="card-body">
                    <?php if (!$hasVideoCol): ?>
                    <div class="alert alert-warning mb-0 small">Video eklemek için önce veritabanı güncellemesi gerekiyor (<code>migrations/040_tur_videolari.sql</code>). Güncelleme yapılana kadar turlar videosuz görünür, başka hiçbir şey değişmez.</div>
                    <?php else: ?>
                    <input type="hidden" name="videos" id="tour_videos" value="<?= e(json_encode($editVideos, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) ?>">
                    <label class="form-label small fw-semibold mb-1" for="tvYt">YouTube linki</label>
                    <div class="input-group mb-1">
                        <input type="text" id="tvYt" class="form-control" placeholder="https://www.youtube.com/watch?v=… · youtu.be/… · youtube.com/shorts/…" autocomplete="off">
                        <button type="button" class="btn btn-outline-primary" id="tvYtAdd"><i class="bi bi-plus-lg me-1"></i> Ekle</button>
                    </div>
                    <div id="tvErr" class="text-danger small mb-2" role="alert" hidden></div>
                    <div id="tvGrid" class="tg-admin-grid mt-3"></div>
                    <div id="tvEmpty" class="text-muted small py-2">
                        Henüz video yok. Telefondaki videoyu eklemek için <b>Medya'dan Video</b>'ya basın → <b>Yükle</b> sekmesinden videoyu seçin (yüklenen otomatik seçili gelir) → <b>Seç</b>. YouTube'daki bir video için linkini yukarıya yapıştırıp <b>Ekle</b>'ye basın.
                    </div>
                    <small class="text-muted d-block mt-2">Videolar tur sayfasında bu sırayla görünür, misafir tıklayınca oynar. Dosya: mp4 / webm, en çok <?= (int)$tourVideoMaxMb ?> MB. Daha büyük videolar ve iPhone'un .mov videoları için videoyu YouTube'a yükleyip linkini ekleyin. <i class="bi bi-x-lg"></i> videoyu yalnız turdan çıkarır (Medya'dan silinmez). En çok <?= (int)TOUR_VIDEOS_MAX ?> video. Değişiklikler <b>Kaydet</b>'e basınca geçerli olur.</small>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card mb-4">
                <div class="card-header bg-white py-3">
                    <h6 class="mb-0 fw-bold">Tur Ayarları</h6>
                </div>
                <div class="card-body">
                    <div class="mb-3">
                        <label class="form-label">Görsel</label>
                        <div class="input-group">
                            <input type="text" name="image" id="tour_image" class="form-control" value="<?= e($editData['image'] ?? '') ?>">
                            <button type="button" class="btn btn-outline-secondary" onclick="openMediaPicker('tour_image', 'image')">
                                <i class="bi bi-folder2-open"></i> Seç
                            </button>
                        </div>
                        <?php if (!empty($editData['image'])): ?>
                        <div class="mt-2">
                              <img src="<?= e(getMediaUrl($editData['image'])) ?>" alt="Önizleme" class="img-thumbnail" style="max-height: 120px;">
                        </div>
                        <?php endif; ?>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Durum</label>
                        <select name="status" class="form-select">
                            <?php $currentStatus = $editData['status'] ?? 'published'; ?>
                            <option value="published" <?= $currentStatus === 'published' ? 'selected' : '' ?>>Yayında</option>
                            <option value="draft" <?= $currentStatus === 'draft' ? 'selected' : '' ?>>Taslak</option>
                        </select>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Sıralama</label>
                        <input type="number" name="sort_order" class="form-control" value="<?= (int)($editData['sort_order'] ?? 0) ?>">
                    </div>
                    
                    <div class="form-check mb-2">
                        <input type="checkbox" name="is_featured" class="form-check-input" id="is_featured" value="1"
                               <?= ($editData['is_featured'] ?? 0) ? 'checked' : '' ?>>
                        <label class="form-check-label" for="is_featured">Öne Çıkan Tur</label>
                    </div>
                </div>
            </div>
            
            <div class="d-grid gap-2">
                <button type="submit" class="btn btn-primary btn-lg">
                    <i class="bi bi-check-lg me-1"></i> Kaydet
                </button>
                <a href="<?= ADMIN_URL ?>/tours.php" class="btn btn-outline-secondary">İptal</a>
            </div>
        </div>
    </div>
</form>

<?php else: ?>

<!-- Tur Listesi -->
<div class="card table-card">
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover datatable">
                <thead>
                    <tr>
                        <th width="60">Sıra</th>
                        <th width="80">Görsel</th>
                        <th>Başlık</th>
                        <th width="80">Durum</th>
                        <th width="120">İşlemler</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($tours as $tour): ?>
                    <tr>
                        <td><?= (int)$tour['sort_order'] ?></td>
                        <td>
                            <?php if (!empty($tour['image'])): ?>
                            <img src="<?= e(getMediaUrl($tour['image'])) ?>" class="rounded" style="width:60px;height:40px;object-fit:cover;">
                            <?php else: ?>
                            <div class="bg-light rounded d-flex align-items-center justify-content-center" style="width:60px;height:40px;">
                                <i class="bi bi-image text-muted"></i>
                            </div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <strong><?= e($tour['title']) ?></strong>
                            <?php if ($tour['is_featured']): ?>
                            <span class="badge bg-warning text-dark ms-1">Öne Çıkan</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($tour['status'] === 'published'): ?>
                            <span class="badge bg-success">Yayında</span>
                            <?php else: ?>
                            <span class="badge bg-secondary">Taslak</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <a href="?action=edit&id=<?= $tour['id'] ?>" class="btn btn-sm btn-outline-primary">
                                <i class="bi bi-pencil"></i>
                            </a>
                            <button type="button" class="btn btn-sm btn-outline-danger" 
                                    data-delete data-entity="tours" data-id="<?= $tour['id'] ?>">
                                <i class="bi bi-trash"></i>
                            </button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Sayfa Ayarları Modal -->
<div class="modal fade" id="pageSettingsModal" tabindex="-1" aria-labelledby="pageSettingsModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="pageSettingsModalLabel">
                    <i class="bi bi-gear me-2"></i>Tur Sayfası Ayarları
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Kapat"></button>
            </div>
            <div class="modal-body">
                <form method="post" id="pageSettingsForm"><?= csrfField() ?>
                    <input type="hidden" name="save_page_settings" value="1">
                    
                    <div class="mb-4">
                        <label class="form-label fw-bold">Sayfa Arka Plan Görseli</label>
                        <div class="input-group">
                            <input type="text" name="background_image" id="page_bg_image" class="form-control" 
                                   value="<?= e($pageSettings['background_image'] ?? '') ?>" placeholder="Görsel seçin...">
                            <button type="button" class="btn btn-outline-secondary" onclick="openMediaPicker('page_bg_image', 'image')">
                                <i class="bi bi-folder2-open"></i> Seç
                            </button>
                        </div>
                        <?php if (!empty($pageSettings['background_image'])): ?>
                        <div class="mt-2">
                            <img src="<?= SITE_URL ?>/<?= e($pageSettings['background_image']) ?>" alt="Önizleme" class="img-thumbnail" style="max-height: 100px;">
                        </div>
                        <?php endif; ?>
                        <small class="text-muted">Boş bırakılırsa varsayılan görsel kullanılır.</small>
                    </div>
                    
                    <div class="mb-4">
                        <div class="form-check">
                            <input type="checkbox" name="features_visible" class="form-check-input" id="features_visible" value="1"
                                   <?= ($pageSettings['features_visible'] ?? 1) ? 'checked' : '' ?>>
                            <label class="form-check-label" for="features_visible">Özellikler bölümünü göster</label>
                        </div>
                    </div>
                    
                    <hr>
                    
                    <h6 class="fw-bold mb-3"><i class="bi bi-translate me-2"></i>Dil Bazlı Ayarlar</h6>
                    
                    <ul class="nav nav-tabs" role="tablist">
                        <?php foreach ($languages as $i => $lang): ?>
                        <li class="nav-item">
                            <button class="nav-link <?= $i === 0 ? 'active' : '' ?>" type="button" 
                                    data-bs-toggle="tab" data-bs-target="#page-lang-<?= $lang['code'] ?>">
                                <?= e($lang['flag']) ?> <?= e($lang['native_name']) ?>
                            </button>
                        </li>
                        <?php endforeach; ?>
                    </ul>
                    
                    <div class="tab-content border border-top-0 rounded-bottom p-3">
                        <?php foreach ($languages as $i => $lang): 
                            $pageTrans = $pageSettingTranslations[$lang['code']] ?? [];
                        ?>
                        <div class="tab-pane fade <?= $i === 0 ? 'show active' : '' ?>" id="page-lang-<?= $lang['code'] ?>">
                            <div class="mb-3">
                                <label class="form-label">Sayfa Başlığı</label>
                                <input type="text" name="page_translations[<?= $lang['code'] ?>][title]" class="form-control" 
                                       value="<?= e($pageTrans['title'] ?? '') ?>" placeholder="Turlar">
                            </div>
                            <div class="mb-3">
                                <label class="form-label">URL Slug</label>
                                <input type="text" name="page_translations[<?= $lang['code'] ?>][slug]" class="form-control" 
                                       value="<?= e($pageTrans['slug'] ?? '') ?>" placeholder="turlar">
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Sayfa Alt Başlığı / Açıklaması</label>
                                <textarea name="page_translations[<?= $lang['code'] ?>][subtitle]" class="form-control" rows="2" 
                                          placeholder="En iyi turlarımızı keşfedin..."><?= e($pageTrans['subtitle'] ?? '') ?></textarea>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    
                    <div class="mt-4 text-end">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">İptal</button>
                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-check-lg me-1"></i> Kaydet
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<style>
.tg-admin-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(130px,1fr));gap:10px}
.tg-admin-item{position:relative;aspect-ratio:4/3;border-radius:8px;overflow:hidden;background:#f1f5f9;border:1px solid #e2e8f0}
.tg-admin-item img{width:100%;height:100%;object-fit:cover;display:block}
.tg-admin-n{position:absolute;top:6px;left:6px;background:rgba(0,0,0,.6);color:#fff;font-size:11px;padding:1px 7px;border-radius:10px}
.tg-admin-bar{position:absolute;left:0;right:0;bottom:0;display:flex;gap:4px;justify-content:center;padding:6px;background:linear-gradient(transparent,rgba(0,0,0,.55))}
.tg-admin-bar .btn{padding:2px 8px;line-height:1.2}
.tg-admin-item video{width:100%;height:100%;object-fit:cover;display:block;background:#000}
.tv-admin-badge{position:absolute;top:6px;right:6px;background:rgba(0,0,0,.6);color:#fff;font-size:11px;padding:1px 7px;border-radius:10px}
.tv-admin-badge.yt{background:#d00}
</style>

<script>
// Türkçe karakter çevrimi ve slug oluşturma
function generateSlug(text) {
    const turkishMap = {
        'ç': 'c', 'Ç': 'c', 'ğ': 'g', 'Ğ': 'g', 'ı': 'i', 'I': 'i', 'İ': 'i',
        'ö': 'o', 'Ö': 'o', 'ş': 's', 'Ş': 's', 'ü': 'u', 'Ü': 'u',
        'ä': 'a', 'Ä': 'a', 'ß': 'ss', 'é': 'e', 'è': 'e', 'ê': 'e', 'ë': 'e',
        'à': 'a', 'â': 'a', 'î': 'i', 'ï': 'i', 'ô': 'o', 'û': 'u', 'ù': 'u',
        'ñ': 'n', 'Ñ': 'n', 'ý': 'y', 'ÿ': 'y', 'æ': 'ae', 'œ': 'oe'
    };
    
    let slug = text.toLowerCase();
    
    // Türkçe ve özel karakterleri çevir
    for (let key in turkishMap) {
        slug = slug.split(key).join(turkishMap[key]);
    }
    
    // Alfanumerik olmayan karakterleri tire ile değiştir
    slug = slug.replace(/[^a-z0-9]+/g, '-');
    
    // Baştaki ve sondaki tireleri kaldır
    slug = slug.replace(/^-+|-+$/g, '');
    
    return slug;
}

// Başlık alanlarına event listener ekle
document.querySelectorAll('input[name*="[title]"]').forEach(function(titleInput) {
    titleInput.addEventListener('input', function() {
        // Aynı dil için slug alanını bul
        const langMatch = this.name.match(/\[([a-z]{2})\]/);
        if (langMatch) {
            const langCode = langMatch[1];
            const slugInput = document.querySelector('input[name="translations[' + langCode + '][slug]"]');
            if (slugInput && !slugInput.dataset.manualEdit) {
                slugInput.value = generateSlug(this.value);
            }
        }
    });
});

// Slug alanı manuel düzenlenirse otomatik doldurmayı durdur
document.querySelectorAll('input[name*="[slug]"]').forEach(function(slugInput) {
    slugInput.addEventListener('input', function() {
        this.dataset.manualEdit = 'true';
    });
});

// Tur galerisi (Galeri kartı): liste gizli alanda JSON olarak tutulur, Kaydet ile yazılır
(function () {
    const input = document.getElementById('tour_gallery');
    if (!input) return;
    const grid = document.getElementById('tgGrid');
    const empty = document.getElementById('tgEmpty');
    const count = document.getElementById('tgCount');
    const MAX = <?= (int)TOUR_GALLERY_MAX ?>;
    const UP = <?= json_encode(UPLOADS_URL, JSON_HEX_TAG) ?>, AS = <?= json_encode(ASSETS_URL, JSON_HEX_TAG) ?>;
    let list = [];
    try { list = JSON.parse(input.value || '[]'); } catch (e) { list = []; }
    if (!Array.isArray(list)) list = [];

    function url(p) {
        if (/^https?:\/\//i.test(p)) return p;
        if (p.indexOf('img/') === 0 || p.indexOf('video/') === 0) return AS + p;
        return UP + p;
    }
    function button(icon, title, disabled, fn, danger) {
        const b = document.createElement('button');
        b.type = 'button';
        b.className = 'btn btn-sm ' + (danger ? 'btn-danger' : 'btn-light');
        b.title = title;
        b.setAttribute('aria-label', title);
        b.disabled = disabled;
        b.innerHTML = '<i class="bi ' + icon + '"></i>';
        b.addEventListener('click', fn);
        return b;
    }
    function move(i, dir) {
        const j = i + dir;
        if (j < 0 || j >= list.length) return;
        const t = list[i]; list[i] = list[j]; list[j] = t;
        render();
    }
    function render() {
        input.value = JSON.stringify(list);
        count.textContent = list.length ? '(' + list.length + ' resim)' : '';
        empty.style.display = list.length ? 'none' : '';
        grid.innerHTML = '';
        list.forEach(function (p, i) {
            const item = document.createElement('div');
            item.className = 'tg-admin-item';
            const img = document.createElement('img');
            img.src = url(p); img.alt = ''; img.loading = 'lazy';
            const no = document.createElement('span');
            no.className = 'tg-admin-n'; no.textContent = i + 1;
            const bar = document.createElement('div');
            bar.className = 'tg-admin-bar';
            bar.appendChild(button('bi-arrow-left', 'Öne al', i === 0, function () { move(i, -1); }));
            bar.appendChild(button('bi-arrow-right', 'Arkaya al', i === list.length - 1, function () { move(i, 1); }));
            bar.appendChild(button('bi-x-lg', 'Galeriden çıkar', false, function () { list.splice(i, 1); render(); }, true));
            item.appendChild(img); item.appendChild(no); item.appendChild(bar);
            grid.appendChild(item);
        });
    }
    document.getElementById('tgAdd').addEventListener('click', function () {
        openMediaPickerMulti('image', function (items) {
            let full = false;
            items.forEach(function (m) {
                if (!m || typeof m.file_path !== 'string' || m.file_path === '' || list.indexOf(m.file_path) !== -1) return;
                if (list.length >= MAX) { full = true; return; }
                list.push(m.file_path);
            });
            render();
            if (full) alert('Galeride en çok ' + MAX + ' resim olabilir; fazlası eklenmedi.');
        });
    });
    render();
})();

// Tur videoları (Videolar kartı): liste gizli alanda JSON (video dosyası yolu ya da YouTube adresi), Kaydet ile yazılır.
// Kurallar includes/tour_videos.php ile aynı; sunucu kayıtta yeniden denetler.
(function () {
    const input = document.getElementById('tour_videos');
    if (!input) return;
    const grid = document.getElementById('tvGrid');
    const empty = document.getElementById('tvEmpty');
    const count = document.getElementById('tvCount');
    const yt = document.getElementById('tvYt');
    const err = document.getElementById('tvErr');
    const MAX = <?= (int)TOUR_VIDEOS_MAX ?>;
    const UP = <?= json_encode(UPLOADS_URL, JSON_HEX_TAG) ?>, AS = <?= json_encode(ASSETS_URL, JSON_HEX_TAG) ?>;
    let list = [];
    try { list = JSON.parse(input.value || '[]'); } catch (e) { list = []; }
    if (!Array.isArray(list)) list = [];

    // YouTube adresi → kayıt biçimi ("…/watch?v=ID" ya da "…/shorts/ID"); YouTube video adresi değilse ''
    function ytNorm(s) {
        s = String(s || '').trim();
        if (!s) return '';
        if (!/^https?:\/\//i.test(s)) {
            if (!/^(www\.|m\.)?(youtube\.com|youtu\.be|youtube-nocookie\.com)\//i.test(s)) return '';
            s = 'https://' + s;
        }
        let u;
        try { u = new URL(s); } catch (e) { return ''; }
        const h = u.hostname.toLowerCase().replace(/^(www\.|m\.)/, '');
        const p = u.pathname.split('/');
        let id = '', short = false;
        if (h === 'youtu.be') id = p[1] || '';
        else if (h === 'youtube.com' || h === 'youtube-nocookie.com') {
            if (p[1] === 'watch') id = u.searchParams.get('v') || '';
            else if (p[1] === 'shorts') { id = p[2] || ''; short = true; }
            else if (p[1] === 'embed' || p[1] === 'live' || p[1] === 'v') id = p[2] || '';
        }
        if (!/^[A-Za-z0-9_-]{11}$/.test(id)) return '';
        return short ? 'https://www.youtube.com/shorts/' + id : 'https://www.youtube.com/watch?v=' + id;
    }
    // Medya'dan seçilen video dosyası yolu (sunucudaki kuralla aynı)
    function fileOk(p) {
        return typeof p === 'string' && p.length <= 255 && p.indexOf('..') === -1 && /^[A-Za-z0-9][A-Za-z0-9_\-\/.]*\.(mp4|webm|ogv)$/i.test(p);
    }
    function ytId(v) { const m = /^https:\/\/www\.youtube\.com\/(?:watch\?v=|shorts\/)([A-Za-z0-9_-]{11})$/.exec(v); return m ? m[1] : ''; }
    function key(v) { const id = ytId(v); return id ? 'yt:' + id : 'f:' + v; }
    function has(v) { const k = key(v); return list.some(function (x) { return key(x) === k; }); }
    function url(p) {
        if (/^https?:\/\//i.test(p)) return p;
        if (p.indexOf('img/') === 0 || p.indexOf('video/') === 0) return AS + p;
        return UP + p;
    }
    function showErr(msg) { err.textContent = msg || ''; err.hidden = !msg; }
    function button(icon, title, disabled, fn, danger) {
        const b = document.createElement('button');
        b.type = 'button';
        b.className = 'btn btn-sm ' + (danger ? 'btn-danger' : 'btn-light');
        b.title = title;
        b.setAttribute('aria-label', title);
        b.disabled = disabled;
        b.innerHTML = '<i class="bi ' + icon + '"></i>';
        b.addEventListener('click', fn);
        return b;
    }
    function move(i, dir) {
        const j = i + dir;
        if (j < 0 || j >= list.length) return;
        const t = list[i]; list[i] = list[j]; list[j] = t;
        render();
    }
    function render() {
        input.value = JSON.stringify(list);
        count.textContent = list.length ? '(' + list.length + ' video)' : '';
        empty.style.display = list.length ? 'none' : '';
        grid.innerHTML = '';
        list.forEach(function (v, i) {
            const item = document.createElement('div');
            item.className = 'tg-admin-item';
            const id = ytId(v);
            const badge = document.createElement('span');
            if (id) {
                const img = document.createElement('img');
                img.src = 'https://i.ytimg.com/vi/' + id + '/hqdefault.jpg'; img.alt = ''; img.loading = 'lazy';
                item.appendChild(img);
                badge.className = 'tv-admin-badge yt';
                badge.textContent = v.indexOf('/shorts/') !== -1 ? 'Shorts' : 'YouTube';
            } else {
                const vid = document.createElement('video');
                vid.muted = true; vid.preload = 'metadata'; vid.playsInline = true;
                vid.src = url(v) + '#t=0.1';
                item.appendChild(vid);
                badge.className = 'tv-admin-badge';
                badge.textContent = 'Dosya';
            }
            const no = document.createElement('span');
            no.className = 'tg-admin-n'; no.textContent = i + 1;
            const bar = document.createElement('div');
            bar.className = 'tg-admin-bar';
            bar.appendChild(button('bi-arrow-left', 'Öne al', i === 0, function () { move(i, -1); }));
            bar.appendChild(button('bi-arrow-right', 'Arkaya al', i === list.length - 1, function () { move(i, 1); }));
            bar.appendChild(button('bi-play-fill', 'İzle (yeni sekme)', false, function () { window.open(id ? v : url(v), '_blank', 'noopener'); }));
            bar.appendChild(button('bi-x-lg', 'Turdan çıkar', false, function () { list.splice(i, 1); showErr(''); render(); }, true));
            item.appendChild(no); item.appendChild(badge); item.appendChild(bar);
            grid.appendChild(item);
        });
    }
    function addYt() {
        if (!yt.value.trim()) { showErr('Önce YouTube linkini yapıştırın.'); yt.focus(); return; }
        const v = ytNorm(yt.value);
        if (!v) { showErr('Bu bir YouTube video linki değil. Örnek: https://www.youtube.com/watch?v=… · https://youtu.be/… · https://www.youtube.com/shorts/…'); return; }
        if (has(v)) { showErr('Bu video zaten listede.'); return; }
        if (list.length >= MAX) { showErr('En çok ' + MAX + ' video eklenebilir.'); return; }
        list.push(v);
        yt.value = '';
        showErr('');
        render();
    }
    document.getElementById('tvYtAdd').addEventListener('click', addYt);
    // Enter tur formunu kaydetmesin, linki eklesin
    yt.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); addYt(); } });
    yt.addEventListener('input', function () { showErr(''); });
    document.getElementById('tvAdd').addEventListener('click', function () {
        showErr('');
        openMediaPickerMulti('video', function (items) {
            let full = false, bad = false;
            items.forEach(function (m) {
                if (!m || typeof m.file_path !== 'string' || m.file_path === '') return;
                if (m.file_type !== 'video' || !fileOk(m.file_path)) { bad = true; return; }
                if (has(m.file_path)) return;
                if (list.length >= MAX) { full = true; return; }
                list.push(m.file_path);
            });
            render();
            if (full) showErr('En çok ' + MAX + ' video eklenebilir; fazlası eklenmedi.');
            else if (bad) showErr('Yalnız mp4 / webm video dosyaları eklenebilir; uymayan seçim eklenmedi.');
        });
    });
    render();
})();

</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
