-- =====================================================================
-- 037 — SEO: TikTok + TripAdvisor profil linkleri, blog "son güncelleme" tarihi onarımı
--       (Sezer, 2026-12-03 — Bing / yapay zekâ aramaları çalışması)
--
-- 1) Admin > Site Ayarları > Sosyal Medya altına 2 alan ekler:
--      social_tiktok      → TikTok profili (dolu gelir)
--      social_tripadvisor → TripAdvisor sayfası (boş gelir; ilan açılınca panelden yapıştırılır)
--    Dolu olanlar sitenin firma koduna (JSON-LD Organization "sameAs") eklenir;
--    Bing / Google / yapay zekâ aramaları firmayı bu profillerle eşleştirir.
--
-- 2) blog_posts.updated_at onarımı: okunma sayacı her sayfa açılışında bu tarihi "şimdi" yapıyordu
--    (sütun ON UPDATE CURRENT_TIMESTAMP). Kod düzeltildi (blog-detail.php); burada mevcut değerler
--    yazının gerçek son içerik değişikliğine (çevirilerin en son güncellenme tarihi, en az yayın tarihi)
--    çekilir. Sitemap lastmod + dateModified doğru olur. Yalnız çevirisi olan yazılara dokunur.
--
-- Mevcut ayar satırlarına dokunmaz. Tekrar çalıştırılabilir. MySQL 8 + MariaDB 10.4 uyumlu.
--
-- Geri alma (gerekirse):
--   DELETE FROM `settings` WHERE `setting_key` IN ('social_tiktok', 'social_tripadvisor');
--   (2. madde geri alınmaz; eski değerler zaten anlamsız "son okunma" zamanıydı.)
-- =====================================================================

SET NAMES utf8mb4;

INSERT INTO `settings` (`setting_key`, `setting_value`, `setting_type`, `setting_group`)
SELECT 'social_tiktok', 'https://www.tiktok.com/@sunlinevip', 'text', 'social' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `settings` WHERE `setting_key` = 'social_tiktok');

INSERT INTO `settings` (`setting_key`, `setting_value`, `setting_type`, `setting_group`)
SELECT 'social_tripadvisor', '', 'text', 'social' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `settings` WHERE `setting_key` = 'social_tripadvisor');

UPDATE `blog_posts` bp
JOIN (SELECT `post_id`, MAX(`updated_at`) AS `mx` FROM `blog_post_translations` GROUP BY `post_id`) t
  ON t.`post_id` = bp.`id`
SET bp.`updated_at` = GREATEST(COALESCE(bp.`published_at`, bp.`created_at`, t.`mx`), t.`mx`);
