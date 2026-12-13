<?php
/**
 * Admin Authentication Helper
 */

require_once dirname(__DIR__, 2) . '/config/config.php';

/**
 * Kullanıcı girişi yap
 */
function adminLogin($username, $password) {
    try {
        $db = getDB();
        $stmt = $db->prepare("SELECT * FROM users WHERE (username = ? OR email = ?) AND is_active = 1");
        $stmt->execute([$username, $username]);
        $user = $stmt->fetch();
        
        if ($user && password_verify($password, $user['password'])) {
            $_SESSION['admin_id'] = $user['id'];
            $_SESSION['admin_username'] = $user['username'];
            $_SESSION['admin_role'] = $user['role'];
            $_SESSION['admin_name'] = $user['full_name'];
            
            // Son giriş zamanını güncelle
            $stmt = $db->prepare("UPDATE users SET last_login = NOW() WHERE id = ?");
            $stmt->execute([$user['id']]);
            
            return true;
        }
        return false;
    } catch (Exception $e) {
        return false;
    }
}

/**
 * "Beni hatırla": bu cihazda 30 gün şifresiz giriş (telefona kurulu panel her açılışta şifre sormasın).
 * Çerezde "seçici:doğrulayıcı" durur; veritabanında doğrulayıcının yalnız özeti (sha256) saklanır.
 * Geçersiz olur: 30 gün kullanılmazsa, şifre değişirse, kullanıcı pasif yapılırsa, o cihazda "Çıkış Yap" denirse.
 * Hata olursa (ör. tablo kurulamadıysa) sessizce normal girişe döner; panelin geri kalanı etkilenmez.
 */
define('ADMIN_HATIRLA_CEREZ', 'sl_panel_hatirla');
define('ADMIN_HATIRLA_GUN', 30);

function adminHatirlaTablo(PDO $db) {
    static $tamam = false;
    if ($tamam) return;
    $db->exec("CREATE TABLE IF NOT EXISTS admin_hatirla (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        user_id INT UNSIGNED NOT NULL,
        secici CHAR(24) NOT NULL,
        dogrulayici_hash CHAR(64) NOT NULL,
        sifre_iz CHAR(16) NOT NULL,
        cihaz VARCHAR(255) NULL,
        son_kullanim DATETIME NULL,
        expires_at DATETIME NOT NULL,
        created_at DATETIME NOT NULL,
        PRIMARY KEY (id),
        UNIQUE KEY uq_secici (secici),
        KEY idx_user (user_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $tamam = true;
}

function adminHatirlaSifreIz($sifreHash) {
    return substr(hash('sha256', 'hatirla|' . (string)$sifreHash), 0, 16);
}

function adminHatirlaCerezYaz($deger, $bitis) {
    if (headers_sent()) return;
    setcookie(ADMIN_HATIRLA_CEREZ, $deger, [
        'expires'  => $bitis,
        'path'     => parse_url(ADMIN_URL, PHP_URL_PATH) ?: '/',
        'secure'   => stripos(SITE_URL, 'https://') === 0,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

/** Girişte "Beni hatırla" işaretliyse çağrılır */
function adminHatirlaOlustur($userId) {
    try {
        $db = getDB();
        adminHatirlaTablo($db);
        $st = $db->prepare("SELECT password FROM users WHERE id = ? AND is_active = 1");
        $st->execute([(int)$userId]);
        $sifre = $st->fetchColumn();
        if ($sifre === false) return;
        $secici = bin2hex(random_bytes(12));
        $dogrulayici = bin2hex(random_bytes(32));
        $bitis = time() + ADMIN_HATIRLA_GUN * 86400;
        $simdi = date('Y-m-d H:i:s');
        $db->prepare("DELETE FROM admin_hatirla WHERE expires_at < ?")->execute([$simdi]);
        $db->prepare("INSERT INTO admin_hatirla (user_id, secici, dogrulayici_hash, sifre_iz, cihaz, son_kullanim, expires_at, created_at)
                      VALUES (?, ?, ?, ?, ?, ?, ?, ?)")
           ->execute([(int)$userId, $secici, hash('sha256', $dogrulayici), adminHatirlaSifreIz($sifre),
                      mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 250), $simdi, date('Y-m-d H:i:s', $bitis), $simdi]);
        adminHatirlaCerezYaz($secici . ':' . $dogrulayici, $bitis);
    } catch (Throwable $e) {
        error_log('[beni hatirla] ' . $e->getMessage());
    }
}

/** Oturum yokken geçerli "beni hatırla" çerezi varsa girişi kendiliğinden yapar (her admin isteğinde bir kez) */
function adminHatirlaGiris() {
    if (isAdminLoggedIn() || empty($_COOKIE[ADMIN_HATIRLA_CEREZ]) || !is_string($_COOKIE[ADMIN_HATIRLA_CEREZ])) return false;
    if (!preg_match('/^([a-f0-9]{24}):([a-f0-9]{64})$/', $_COOKIE[ADMIN_HATIRLA_CEREZ], $m)) {
        adminHatirlaCerezYaz('', time() - 3600);
        return false;
    }
    try {
        $db = getDB();
        $st = $db->prepare("SELECT h.id, h.user_id, h.dogrulayici_hash, h.sifre_iz, h.expires_at,
                                   u.username, u.role, u.full_name, u.password, u.is_active
                            FROM admin_hatirla h JOIN users u ON u.id = h.user_id
                            WHERE h.secici = ? LIMIT 1");
        $st->execute([$m[1]]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        $gecerli = $r
            && strtotime($r['expires_at']) > time()
            && (int)$r['is_active'] === 1
            && hash_equals($r['dogrulayici_hash'], hash('sha256', $m[2]))
            && hash_equals($r['sifre_iz'], adminHatirlaSifreIz($r['password']));
        if (!$gecerli) {
            if ($r) $db->prepare("DELETE FROM admin_hatirla WHERE id = ?")->execute([$r['id']]);
            adminHatirlaCerezYaz('', time() - 3600);
            return false;
        }
        session_regenerate_id(true);
        $_SESSION['admin_id'] = $r['user_id'];
        $_SESSION['admin_username'] = $r['username'];
        $_SESSION['admin_role'] = $r['role'];
        $_SESSION['admin_name'] = $r['full_name'];
        // Kullanıldıkça 30 gün uzar
        $bitis = time() + ADMIN_HATIRLA_GUN * 86400;
        $db->prepare("UPDATE admin_hatirla SET son_kullanim = ?, expires_at = ? WHERE id = ?")
           ->execute([date('Y-m-d H:i:s'), date('Y-m-d H:i:s', $bitis), $r['id']]);
        adminHatirlaCerezYaz($m[1] . ':' . $m[2], $bitis);
        return true;
    } catch (Throwable $e) {
        return false;
    }
}

/** Çıkışta bu cihazın "beni hatırla" kaydını siler */
function adminHatirlaSil() {
    $c = $_COOKIE[ADMIN_HATIRLA_CEREZ] ?? '';
    if (is_string($c) && preg_match('/^([a-f0-9]{24}):/', $c, $m)) {
        try {
            getDB()->prepare("DELETE FROM admin_hatirla WHERE secici = ?")->execute([$m[1]]);
        } catch (Throwable $e) {}
    }
    if ($c !== '') adminHatirlaCerezYaz('', time() - 3600);
}

/**
 * Kullanıcı çıkışı
 */
function adminLogout() {
    adminHatirlaSil();
    unset($_SESSION['admin_id']);
    unset($_SESSION['admin_username']);
    unset($_SESSION['admin_role']);
    unset($_SESSION['admin_name']);
    session_destroy();
}

/**
 * Giriş kontrolü
 */
function isAdminLoggedIn() {
    return isset($_SESSION['admin_id']) && !empty($_SESSION['admin_id']);
}

/**
 * Yetki kontrolü
 */
function hasPermission($requiredRole = 'editor') {
    if (!isAdminLoggedIn()) return false;
    
    $roles = ['author' => 1, 'editor' => 2, 'admin' => 3];
    $userRole = $_SESSION['admin_role'] ?? 'author';
    
    return ($roles[$userRole] ?? 0) >= ($roles[$requiredRole] ?? 0);
}

/**
 * Giriş gerektir
 */
function requireLogin() {
    if (!isAdminLoggedIn()) {
        header('Location: ' . ADMIN_URL . '/login.php');
        exit;
    }
}

/**
 * Admin rolü gerektir
 */
function requireAdmin() {
    requireLogin();
    if (!hasPermission('admin')) {
        header('Location: ' . ADMIN_URL . '/index.php?error=permission');
        exit;
    }
}

/**
 * CSRF token oluştur
 */
function generateCSRFToken() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * CSRF token doğrula
 */
function validateCSRFToken($token) {
    return isset($_SESSION['csrf_token']) && is_string($token) && hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Formlara eklenen gizli güvenlik anahtarı alanı: <?= csrfField() ?>
 */
function csrfField() {
    return '<input type="hidden" name="csrf_token" value="' . e(generateCSRFToken()) . '">';
}

/**
 * Silme bağlantılarına eklenen güvenlik anahtarı: href="?action=delete&id=5&<?= csrfQuery() ?>"
 */
function csrfQuery() {
    return 'csrf_token=' . urlencode(generateCSRFToken());
}

/**
 * Sayfa koruması (CSRF) — admin sayfasının en başında, header.php'den ÖNCE çağrılır.
 * Bu sayfaya gelen her form gönderimi (POST) ve her silme bağlantısı
 * (?action=delete, ?action=delete_item, ?delete=ID) geçerli güvenlik anahtarı taşımalı.
 * Taşımıyorsa hiçbir şey kaydedilmez / silinmez; uyarıyla sayfaya geri dönülür.
 * Amaç: başka bir siteden, admin'in açık oturumu kullanılarak gizlice gönderilen istekleri durdurmak.
 */
function csrfProtect() {
    requireLogin();

    $isPost   = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
    $isDelete = in_array($_GET['action'] ?? '', ['delete', 'delete_item'], true) || isset($_GET['delete']);
    if (!$isPost && !$isDelete) {
        return;
    }

    $token = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? $_GET['csrf_token'] ?? '';
    if (validateCSRFToken($token)) {
        return;
    }

    if ($isPost && empty($_POST) && empty($_FILES) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        // post_max_size aşılınca PHP bütün alanları boşaltır; anahtar da gelmez
        setFlashMessage('error', 'Gönderilen veri çok büyük (dosya boyutu sınırı aşıldı), hiçbir şey kaydedilmedi.');
    } else {
        setFlashMessage('error', 'Güvenlik doğrulaması başarısız oldu, işlem yapılmadı. Sayfayı yenileyip tekrar deneyin.');
    }

    // Geri dönüş: form → aynı ekran (ör. düzenleme), silme bağlantısı → sayfanın listesi
    $caller = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 1);
    $page   = basename($caller[0]['file'] ?? 'index.php');
    $query  = $_SERVER['QUERY_STRING'] ?? '';
    $url    = ADMIN_URL . '/' . $page . (($isPost && $query !== '' && !$isDelete) ? '?' . $query : '');

    if (!headers_sent()) {
        header('Location: ' . $url);
    } else {
        echo '<script>location.replace(' . json_encode($url) . ');</script>';
    }
    exit;
}

/**
 * Flash mesaj ayarla
 */
function setFlashMessage($type, $message) {
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

/**
 * Flash mesaj al ve temizle
 */
function getFlashMessage() {
    if (isset($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}

// Oturum kapalıysa ve bu cihazda "Beni hatırla" varsa girişi kendiliğinden yap (yukarıdaki adminHatirlaGiris)
adminHatirlaGiris();
