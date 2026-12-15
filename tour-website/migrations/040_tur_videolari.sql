-- Migration: 040_tur_videolari
-- Turlara video (Sezer, 2026-12-16): Tur Yönetimi > Turlar > Videolar
-- tours.videos: JSON dizi — Medya'dan seçilen video dosyası yolu ("general/123_ab.mp4")
-- ya da YouTube adresi ("https://www.youtube.com/watch?v=…" / ".../shorts/…"). Kurallar: includes/tour_videos.php
-- Yalnız yeni bir sütun ekler; mevcut verilere dokunmaz. Tekrar çalıştırmak zararsızdır (sütun varsa hiçbir şey yapmaz).
-- MySQL 8 (canlı) ve MariaDB (test) ile uyumlu: "ADD COLUMN IF NOT EXISTS" MySQL 8'de yok, bu yüzden önce sütun aranır.
-- Sütun yokken site ve panel hata vermez: panelde Videolar kartı "veritabanı güncellemesi gerekli" der.

SET @sl_videos_var := (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tours' AND COLUMN_NAME = 'videos');
SET @sl_sql := IF(@sl_videos_var = 0,
    'ALTER TABLE tours ADD COLUMN videos LONGTEXT NULL DEFAULT NULL AFTER gallery',
    'SELECT ''tours.videos zaten var'' AS bilgi');
PREPARE sl_stmt FROM @sl_sql;
EXECUTE sl_stmt;
DEALLOCATE PREPARE sl_stmt;
