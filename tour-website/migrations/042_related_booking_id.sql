-- Migration: 042_related_booking_id
-- bookings.related_booking_id: gidiş-dönüş transferinde iki kaydı birbirine bağlar (admin ana sayfa + Rezervasyonlar bunu kullanır).
-- Canlıda bu sütun zaten var (elle eklenmişti), ama hiçbir SQL dosyasında yoktu: repodan sıfırdan kurulan veritabanında
-- admin ana sayfa ve Rezervasyonlar "Unknown column 'b2.related_booking_id'" hatası veriyordu. Bu dosya o eksiği kapatır.
-- Tanım canlıdakinin aynısı: INT NULL, en sonda; fk_bookings_related anahtarı, silinen kayda bağlıysa NULL olur.
-- Sütun varsa (canlı + test) HİÇBİR ŞEY YAPMAZ; mevcut verilere dokunmaz. Tekrar çalıştırmak zararsızdır.
-- MySQL 8 (canlı) ve MariaDB (test) ile uyumlu: "ADD COLUMN IF NOT EXISTS" MySQL 8'de yok, bu yüzden önce sütun aranır.

SET @sl_rel_var := (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bookings' AND COLUMN_NAME = 'related_booking_id');
SET @sl_sql := IF(@sl_rel_var = 0,
    'ALTER TABLE bookings ADD COLUMN related_booking_id INT NULL DEFAULT NULL, ADD KEY fk_bookings_related (related_booking_id), ADD CONSTRAINT fk_bookings_related FOREIGN KEY (related_booking_id) REFERENCES bookings (id) ON DELETE SET NULL',
    'SELECT ''bookings.related_booking_id zaten var'' AS bilgi');
PREPARE sl_stmt FROM @sl_sql;
EXECUTE sl_stmt;
DEALLOCATE PREPARE sl_stmt;
