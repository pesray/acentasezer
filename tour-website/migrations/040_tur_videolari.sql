-- Migration: 040_tur_videolari
-- Turlara video (Sezer, 2026-12-16): Tur Yönetimi > Turlar > Videolar
-- tours.videos: JSON dizi — Medya'dan seçilen video dosyası yolu ("general/123_ab.mp4")
-- ya da YouTube adresi ("https://www.youtube.com/watch?v=…" / ".../shorts/…"). Kurallar: includes/tour_videos.php
-- Yalnız yeni bir sütun ekler; mevcut verilere dokunmaz. Tekrar çalıştırmak zararsızdır (IF NOT EXISTS).
-- Sütun yokken site ve panel hata vermez: panelde Videolar kartı "veritabanı güncellemesi gerekli" der.

ALTER TABLE tours
    ADD COLUMN IF NOT EXISTS videos LONGTEXT NULL DEFAULT NULL AFTER gallery;
