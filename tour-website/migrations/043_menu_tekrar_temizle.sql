-- Migration: 043_menu_tekrar_temizle
-- menu_items: Footer Menü'de aynı "Anasayfa" (/) kaydı 3 kez duruyordu (Nisan 2026'da arka arkaya 3 kayıt).
-- Bu dosya birebir aynı kayıtlardan (aynı menü, üst öğe, başlık, adres, sıra; büyük/küçük harf dahil) en eskisini bırakır, fazlalarını
-- ve onların çevirilerini siler. Kimlik numarasına bakmaz (canlı ve test numaraları farklı olabilir).
-- Alt öğesi olan kayda dokunmaz. Tekrar çalıştırmak zararsızdır (tekrar yoksa hiçbir şey silinmez).
-- Not: menu_items tablosu bugünkü sitede ve panel menüsünde kullanılmıyor; bu yalnız veri temizliğidir.
-- MySQL 8 (canlı) ve MariaDB (test) ile uyumlu.

-- 1) Fazla kayıtların çevirileri
DELETE t
FROM menu_item_translations t
JOIN menu_items d ON d.id = t.menu_item_id
JOIN menu_items k ON k.menu_id = d.menu_id
    AND k.parent_id <=> d.parent_id
    AND CAST(k.title AS BINARY) = CAST(d.title AS BINARY)
    AND CAST(k.url AS BINARY) <=> CAST(d.url AS BINARY)
    AND k.sort_order <=> d.sort_order
    AND k.id < d.id
LEFT JOIN menu_items c ON c.parent_id = d.id
WHERE c.id IS NULL;

-- 2) Fazla kayıtlar
DELETE d
FROM menu_items d
JOIN menu_items k ON k.menu_id = d.menu_id
    AND k.parent_id <=> d.parent_id
    AND CAST(k.title AS BINARY) = CAST(d.title AS BINARY)
    AND CAST(k.url AS BINARY) <=> CAST(d.url AS BINARY)
    AND k.sort_order <=> d.sort_order
    AND k.id < d.id
LEFT JOIN menu_items c ON c.parent_id = d.id
WHERE c.id IS NULL;

-- Kontrol: her menüde tekrar eden kayıt kalmamalı (boş sonuç = temiz)
SELECT menu_id, MIN(title) AS title, MIN(url) AS url, COUNT(*) AS adet
FROM menu_items
GROUP BY menu_id, parent_id, CAST(title AS BINARY), CAST(url AS BINARY), sort_order
HAVING COUNT(*) > 1;
