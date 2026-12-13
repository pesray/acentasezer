<?php
/**
 * Admin Login Page
 */

require_once __DIR__ . '/includes/auth.php';

// Zaten giriş yapmışsa dashboard'a yönlendir
if (isAdminLoggedIn()) {
    header('Location: ' . ADMIN_URL . '/index.php');
    exit;
}

$error = '';

// Form gönderildi mi?
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if (empty($username) || empty($password)) {
        $error = 'Kullanıcı adı ve şifre gereklidir.';
    } elseif (adminLogin($username, $password)) {
        // "Beni hatırla": bu cihazda 30 gün şifre sormadan aç (auth.php > adminHatirlaOlustur)
        if (!empty($_POST['hatirla'])) adminHatirlaOlustur((int)$_SESSION['admin_id']);
        header('Location: ' . ADMIN_URL . '/index.php');
        exit;
    } else {
        $error = 'Geçersiz kullanıcı adı veya şifre.';
    }
}

// Görünüm: panelle aynı lacivert zemin + sitenin güncel (açık zemin) logosu — panel üst-sol logosuyla aynı kaynak
// (Anasayfa & Tema > açık zemin logosu; boşsa assets/img/sunline-logo.webp). Giriş işleyişi yukarıda, değişmedi.
$siteName = function_exists('getSetting') ? getSetting('site_name', 'SunLine VIP Transfer') : 'SunLine VIP Transfer';
$girisLogo = '';
try {
    $girisGlobal = getDB()->query("SELECT settings FROM sections WHERE section_type = 'sun_global' ORDER BY id LIMIT 1")->fetchColumn();
    $girisGlobal = $girisGlobal ? json_decode((string)$girisGlobal, true) : null;
    $girisLogoAyar = is_array($girisGlobal) ? trim((string)($girisGlobal['logo_light'] ?? '')) : '';
    if ($girisLogoAyar !== '' && function_exists('getMediaUrl')) $girisLogo = getMediaUrl($girisLogoAyar);
} catch (Throwable $e) {
    $girisLogo = '';
}
if ($girisLogo === '') {
    $girisLogoDosya = ROOT_PATH . 'assets/img/sunline-logo.webp';
    $girisLogo = ASSETS_URL . 'img/sunline-logo.webp?v=' . (is_file($girisLogoDosya) ? filemtime($girisLogoDosya) : 1);
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#0f1b2d">
    <meta name="robots" content="noindex, nofollow">
    <title>Giriş — <?= htmlspecialchars($siteName) ?> Yönetim Paneli</title>
    <link rel="icon" type="image/png" sizes="192x192" href="<?= SITE_URL ?>/android-chrome-192x192.png">
    <link rel="apple-touch-icon" sizes="180x180" href="<?= SITE_URL ?>/apple-touch-icon.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        /* Renkler: panelin lacivert menüsü (#0f1b2d / #1e3c6b) + logonun laciverti (#003a63) ve turuncusu (#f8920a) */
        :root {
            --g-lacivert: #0f1b2d;
            --g-lacivert-2: #1e3c6b;
            --g-logo-lacivert: #003a63;
            --g-turuncu: #f8920a;
            --g-yazi: #0f172a;
            --g-soluk: #5b6b80;
            --g-cizgi: #e2e8f0;
        }
        html, body { height: 100%; }
        body {
            margin: 0;
            font-family: 'Inter', system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif;
            color: var(--g-yazi);
            background-color: var(--g-lacivert);
            background-image:
                radial-gradient(circle at 12% 8%, rgba(248, 146, 10, .22) 0, rgba(248, 146, 10, 0) 38%),
                radial-gradient(circle at 92% 96%, rgba(37, 99, 235, .20) 0, rgba(37, 99, 235, 0) 42%),
                linear-gradient(160deg, #0f1b2d 0%, #12294a 55%, #1e3c6b 100%);
            background-attachment: fixed;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: 1.5rem 1rem;
        }
        .giris-kart {
            position: relative;
            background: #fff;
            border-radius: 16px;
            box-shadow: 0 24px 60px rgba(2, 8, 23, .45), 0 2px 6px rgba(2, 8, 23, .2);
            max-width: 400px;
            width: 100%;
            padding: 2.25rem 2.25rem 1.75rem;
            overflow: hidden;
        }
        /* Üstte ince turuncu-lacivert şerit (logodaki güneş + yazı rengi) */
        .giris-kart::before {
            content: "";
            position: absolute;
            inset: 0 0 auto 0;
            height: 4px;
            background: linear-gradient(90deg, var(--g-turuncu) 0%, var(--g-turuncu) 35%, var(--g-logo-lacivert) 35%, var(--g-logo-lacivert) 100%);
        }
        .giris-logo { text-align: center; margin-bottom: 1.75rem; }
        .giris-logo img { display: block; height: 76px; width: auto; max-width: 100%; margin: 0 auto; object-fit: contain; }
        .giris-logo .giris-alt {
            display: inline-flex; align-items: center; gap: .55rem;
            margin-top: 1rem;
            font-size: .72rem; font-weight: 700; letter-spacing: .16em; text-transform: uppercase;
            color: var(--g-soluk);
        }
        .giris-logo .giris-alt::before,
        .giris-logo .giris-alt::after { content: ""; width: 22px; height: 1px; background: var(--g-cizgi); }
        .form-floating > .form-control { border-color: var(--g-cizgi); border-radius: 10px; }
        .form-floating > .form-control:focus {
            border-color: var(--g-logo-lacivert);
            box-shadow: 0 0 0 .2rem rgba(0, 58, 99, .14);
        }
        .form-floating > label { color: var(--g-soluk); }
        .btn-giris {
            --bs-btn-bg: var(--g-logo-lacivert);
            --bs-btn-border-color: var(--g-logo-lacivert);
            --bs-btn-hover-bg: var(--g-lacivert);
            --bs-btn-hover-border-color: var(--g-lacivert);
            --bs-btn-active-bg: var(--g-lacivert);
            --bs-btn-active-border-color: var(--g-lacivert);
            --bs-btn-focus-shadow-rgb: 0, 58, 99;
            --bs-btn-color: #fff;
            --bs-btn-hover-color: #fff;
            --bs-btn-active-color: #fff;
            padding: .8rem;
            font-weight: 600;
            border-radius: 10px;
        }
        .giris-hatirla { font-size: .9rem; color: var(--g-yazi); }
        .giris-hatirla .form-check-input { cursor: pointer; border-color: #b8c3d1; }
        .giris-hatirla .form-check-input:checked { background-color: var(--g-logo-lacivert); border-color: var(--g-logo-lacivert); }
        .giris-hatirla .form-check-input:focus { box-shadow: 0 0 0 .2rem rgba(0, 58, 99, .14); border-color: var(--g-logo-lacivert); }
        .giris-hatirla .form-check-label { cursor: pointer; user-select: none; }
        .giris-hatirla .form-check-label span { color: var(--g-soluk); font-size: .8rem; }
        .giris-don { color: var(--g-soluk); font-size: .9rem; text-decoration: none; }
        .giris-don:hover { color: var(--g-logo-lacivert); }
        .giris-alt-yazi { margin-top: 1.25rem; font-size: .75rem; color: rgba(226, 232, 240, .6); text-align: center; }
        .alert { border-radius: 10px; font-size: .9rem; }
        @media (max-width: 400px) {
            .giris-kart { padding: 2rem 1.35rem 1.5rem; }
            .giris-logo img { height: 64px; }
        }
    </style>
</head>
<body>

<div class="giris-kart">
    <div class="giris-logo">
        <img src="<?= htmlspecialchars($girisLogo) ?>" alt="<?= htmlspecialchars($siteName) ?>" width="188" height="76">
        <div class="giris-alt">Yönetim Paneli</div>
    </div>

    <?php if ($error): ?>
    <div class="alert alert-danger">
        <i class="bi bi-exclamation-circle me-2"></i><?= htmlspecialchars($error) ?>
    </div>
    <?php endif; ?>

    <form method="post" action="">
        <div class="form-floating mb-3">
            <input type="text" class="form-control" id="username" name="username" placeholder="Kullanıcı Adı" autocomplete="username" required autofocus>
            <label for="username"><i class="bi bi-person me-2"></i>Kullanıcı Adı veya E-posta</label>
        </div>

        <div class="form-floating mb-3">
            <input type="password" class="form-control" id="password" name="password" placeholder="Şifre" autocomplete="current-password" required>
            <label for="password"><i class="bi bi-lock me-2"></i>Şifre</label>
        </div>

        <div class="form-check giris-hatirla mb-4">
            <input class="form-check-input" type="checkbox" id="hatirla" name="hatirla" value="1"<?= !empty($_POST['hatirla']) ? ' checked' : '' ?>>
            <label class="form-check-label" for="hatirla">Beni hatırla <span>(bu cihazda 30 gün)</span></label>
        </div>

        <button type="submit" class="btn btn-giris w-100">
            <i class="bi bi-box-arrow-in-right me-2"></i>Giriş Yap
        </button>
    </form>

    <div class="text-center mt-4">
        <a href="<?= SITE_URL ?>" class="giris-don">
            <i class="bi bi-arrow-left me-1"></i> Siteye Dön
        </a>
    </div>
</div>

<div class="giris-alt-yazi">&copy; <?= date('Y') ?> <?= htmlspecialchars($siteName) ?></div>

</body>
</html>
