-- Panel bildirimleri (🔔) + "Beni hatırla"
-- Kod bu tabloları ilk kullanımda kendisi kurar (admin/includes/bildirim.php, admin/includes/auth.php).
-- Bu dosya kayıt ve gerekirse elle kurulum içindir; tekrar çalıştırmak zararsızdır (IF NOT EXISTS).
-- Mevcut tablolara dokunmaz.

-- Bildirim açılan cihazlar (telefon / bilgisayar)
CREATE TABLE IF NOT EXISTS admin_bildirim_abonelik (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT UNSIGNED NOT NULL,
    endpoint_hash CHAR(64) NOT NULL,
    endpoint TEXT NOT NULL,
    p256dh VARCHAR(255) NOT NULL,
    auth VARCHAR(255) NOT NULL,
    cihaz VARCHAR(255) NULL,
    hata_sayisi INT UNSIGNED NOT NULL DEFAULT 0,
    son_hata VARCHAR(255) NULL,
    son_basari DATETIME NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_endpoint (endpoint_hash),
    KEY idx_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Bildirim ayarları (sunucu bildirim anahtarı, başlangıç kaydı, son çalışma)
CREATE TABLE IF NOT EXISTS admin_bildirim_ayar (
    anahtar VARCHAR(50) NOT NULL,
    deger TEXT NULL,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (anahtar)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Hangi rezervasyon için bildirim gönderildi (aynı rezervasyon iki kez bildirilmesin)
CREATE TABLE IF NOT EXISTS admin_bildirim_gonderim (
    booking_id INT UNSIGNED NOT NULL,
    durum VARCHAR(20) NOT NULL,
    deneme INT UNSIGNED NOT NULL DEFAULT 0,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (booking_id),
    KEY idx_updated (updated_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- "Beni hatırla" anahtarları (doğrulayıcının yalnız özeti saklanır)
CREATE TABLE IF NOT EXISTS admin_hatirla (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
