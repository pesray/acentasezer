-- =====================================================================
-- Migration 041: Arapça (ar) dil — sağdan sola (RTL)
-- Tarih: 2026-12-17
--
-- Ne yapar:
--  1) Arapça dilini açar (is_active = 1, is_rtl = 1, ad: العربية)
--  2) Anasayfa bölümleri, 30 bölge, 11 tur, 3 sayfa (Hakkımızda, Gizlilik, Ücretsiz iptal),
--     liste sayfası başlıkları, rezervasyon uyarısı ve şartların Arapça çevirisini yazar
--  Kayıtlar canlı/test id farkından etkilenmesin diye İNGİLİZCE adres (slug), page_key ve
--  section_type ile eşlenir. Var olan ar satırı varsa güncellenir; başka dile dokunmaz.
--  Arapça blog yazısı yok (2. adım): blog Arapçada menüde, site haritasında ve hreflang'de çıkmaz.
--
-- Sıra: önce kod (git push + deploy), sonra bu SQL. Kod bu SQL'siz de çalışır (Arapça kapalı kalır).
-- Canlı MySQL 8 + test MariaDB 10.4 ile uyumlu (ADD COLUMN IF NOT EXISTS yok).
-- =====================================================================

SET NAMES utf8mb4;

-- 1) Dil
INSERT INTO `languages` (`code`, `name`, `native_name`, `flag`, `is_default`, `is_active`, `is_rtl`, `sort_order`)
VALUES ('ar', 'Arabic', 'العربية', '🇸🇦', 0, 1, 1, 5)
ON DUPLICATE KEY UPDATE `native_name` = VALUES(`native_name`), `flag` = VALUES(`flag`), `is_active` = 1, `is_rtl` = 1;

-- 2) Anasayfa bölümleri (anasayfanın her tipten ilk bölümü — sitedeki kuralla aynı)
INSERT INTO `section_translations` (`section_id`, `language_code`, `title`, `settings`)
SELECT MIN(s.`id`), 'ar', 'Genel', '{"promo":[{"b":"إلغاء مجاني","t":"والدفع نقدًا في السيارة!"},{"b":"استقبال مجاني:","t":"اسمك على لوحة الترحيب"},{"b":"دعم على مدار الساعة:","t":"متاحون دائمًا عبر واتساب والهاتف"},{"b":"","t":"أسعار حملة لفترة محدودة!"}],"nav":[{"l":"الرئيسية","u":"{home}"},{"l":"المناطق","u":"#bolgeler"},{"l":"الجولات","u":"{tours}"},{"l":"معلومات","u":"#bilgi"},{"l":"ضيوفنا","u":"#misafir"},{"l":"المدونة","u":"{blog}"},{"l":"اتصل بنا","u":"{contact}"}],"cta_label":"استعلام عن الحجز","cta_url":"{whatsapp}","note":"استقبال باسمك عند مخرج صالة الوصول، ومقعد الأطفال الأول مجاني","trust":[{"i":"bi-cash-stack","t":"سعر ثابت للسيارة الواحدة"},{"i":"bi-arrow-counterclockwise","t":"إلغاء مجاني"},{"i":"bi-person-arms-up","t":"مقعد الأطفال الأول مجاني"},{"i":"bi-airplane","t":"متابعة الرحلة مجانًا"},{"i":"bi-headset","t":"دعم على مدار الساعة"}],"footer_about":"Sunline VIP Transfer شركة خاصة تقدم خدمات النقل من المطار ونقل VIP في أنطاليا وما حولها.","footer_links":[{"l":"الأسئلة الشائعة","u":"{faq}"},{"l":"سياسة الخصوصية","u":"{page:kvkk}"},{"l":"الإلغاء والتعديل المجاني","u":"{page:ucretsiz-iptal-ve-degisiklik}"}],"keywords":""}' FROM `sections` s
WHERE s.`section_type` = 'sun_global' AND s.`page_id` = (SELECT p.`id` FROM `pages` p WHERE p.`is_homepage` = 1 ORDER BY p.`id` LIMIT 1)
HAVING MIN(s.`id`) IS NOT NULL
ON DUPLICATE KEY UPDATE `title` = VALUES(`title`), `settings` = VALUES(`settings`);
INSERT INTO `section_translations` (`section_id`, `language_code`, `title`, `settings`)
SELECT MIN(s.`id`), 'ar', 'نقل *VIP* في أنطاليا', '{"eyebrow":"مطار أنطاليا · نقل خاص","title":"نقل *VIP* في أنطاليا","subtitle":"من المطار إلى فندقك؛ سعر ثابت للسيارة الواحدة، استقبال باسمك والدفع في السيارة."}' FROM `sections` s
WHERE s.`section_type` = 'sun_hero' AND s.`page_id` = (SELECT p.`id` FROM `pages` p WHERE p.`is_homepage` = 1 ORDER BY p.`id` LIMIT 1)
HAVING MIN(s.`id`) IS NOT NULL
ON DUPLICATE KEY UPDATE `title` = VALUES(`title`), `settings` = VALUES(`settings`);
INSERT INTO `section_translations` (`section_id`, `language_code`, `title`, `settings`)
SELECT MIN(s.`id`), 'ar', 'أسعار النقل', '{"eyebrow":"المناطق والأسعار","title":"أسعار النقل","subtitle":"الأسعار للسيارة الواحدة وليست للشخص. لا توجد رسوم خفية."}' FROM `sections` s
WHERE s.`section_type` = 'sun_regions' AND s.`page_id` = (SELECT p.`id` FROM `pages` p WHERE p.`is_homepage` = 1 ORDER BY p.`id` LIMIT 1)
HAVING MIN(s.`id`) IS NOT NULL
ON DUPLICATE KEY UPDATE `title` = VALUES(`title`), `settings` = VALUES(`settings`);
INSERT INTO `section_translations` (`section_id`, `language_code`, `title`, `settings`)
SELECT MIN(s.`id`), 'ar', 'خدمتنا الاحترافية ومعايير الاستقبال', '{"eyebrow":"sunlinevip.com","title":"خدمتنا الاحترافية ومعايير الاستقبال","subtitle":"لا نترك شيئًا للصدفة. مركز العمليات لدينا ملتزم تمامًا بأنظمة المطار الجديدة (Fraport TAV)، ومع الاستقبال الموجَّه بالفيديو ندير كل خطوة من الحجز حتى وصولك إلى الفندق:","sign":"مع أطيب التحيات، مركز عمليات Sunline VIP Transfer","items":[{"i":"bi-whatsapp","t":"تواصل فوري","p":"بمجرد أن تحجز عبر موقعنا نتواصل معك عبر واتساب لتأكيد جميع التفاصيل."},{"i":"bi-camera-video","t":"تأكيد مزدوج ودليل بالفيديو","p":"قبل رحلتك بيومين نتواصل معك مجددًا لتأكيد النقل نهائيًا، ونرسل لك مقطع فيديو قصيرًا يوضح نقطة الاستقبال لتعرف تمامًا إلى أين تتوجه عند وصولك."},{"i":"bi-person-arms-up","t":"لوحة الترحيب — اسمك على ورقة A4","p":"وفق أنظمة المطار الجديدة تُوضع الأسماء على أوراق A4 في لوحات الترحيب الكبيرة عند مخرج صالة الوصول، ونضع اسمك هناك. توجّه إلى اللوحة الظاهرة في الفيديو وابحث عن اسمك، وسيرافقك موظف الاستقبال إلى سيارة VIP الخاصة بك."},{"i":"bi-wifi","t":"تجهيزات مميزة","p":"إنترنت عالي السرعة وتلفاز وثلاجة ومقعد للأطفال، متوفرة مجانًا في سياراتنا الحديثة."},{"i":"bi-cash-coin","t":"سعر صافٍ ودفع شفاف","p":"الأسعار للسيارة الواحدة وليست للشخص. لا رسوم مفاجئة. ادفع للسائق نقدًا عند انتهاء النقل."},{"i":"bi-shield-check","t":"ضمان قانوني","p":"رحلتك كاملة مشمولة بتأمين خاص."}]}' FROM `sections` s
WHERE s.`section_type` = 'sun_info' AND s.`page_id` = (SELECT p.`id` FROM `pages` p WHERE p.`is_homepage` = 1 ORDER BY p.`id` LIMIT 1)
HAVING MIN(s.`id`) IS NOT NULL
ON DUPLICATE KEY UPDATE `title` = VALUES(`title`), `settings` = VALUES(`settings`);
INSERT INTO `section_translations` (`section_id`, `language_code`, `title`, `settings`)
SELECT MIN(s.`id`), 'ar', 'جرّبوها ووثقوا بها. والآن جاء دورك!', '{"eyebrow":"ضيوفنا","title":"جرّبوها ووثقوا بها. والآن جاء دورك!"}' FROM `sections` s
WHERE s.`section_type` = 'sun_guests' AND s.`page_id` = (SELECT p.`id` FROM `pages` p WHERE p.`is_homepage` = 1 ORDER BY p.`id` LIMIT 1)
HAVING MIN(s.`id`) IS NOT NULL
ON DUPLICATE KEY UPDATE `title` = VALUES(`title`), `settings` = VALUES(`settings`);
INSERT INTO `section_translations` (`section_id`, `language_code`, `title`, `settings`)
SELECT MIN(s.`id`), 'ar', 'المقالات', '{"eyebrow":"المدونة","title":"المقالات"}' FROM `sections` s
WHERE s.`section_type` = 'sun_blog' AND s.`page_id` = (SELECT p.`id` FROM `pages` p WHERE p.`is_homepage` = 1 ORDER BY p.`id` LIMIT 1)
HAVING MIN(s.`id`) IS NOT NULL
ON DUPLICATE KEY UPDATE `title` = VALUES(`title`), `settings` = VALUES(`settings`);
INSERT INTO `section_translations` (`section_id`, `language_code`, `title`, `settings`)
SELECT MIN(s.`id`), 'ar', 'النقل من مطار أنطاليا — الأسئلة الشائعة', '{"eyebrow":"الأسئلة الشائعة","title":"النقل من مطار أنطاليا — الأسئلة الشائعة","items":[{"q":"هل أسعار النقل للشخص الواحد؟","a":"لا. جميع أسعارنا إجمالية للسيارة الواحدة؛ تدفع سعرًا واحدًا لكل من يسافر في السيارة نفسها. لا توجد رسوم مفاجئة."},{"q":"كيف سيتم استقبالي في مطار أنطاليا؟","a":"بعد الخروج من صالة الوصول توجّه إلى لوحة الترحيب الكبيرة؛ ستجد اسمك مكتوبًا على ورقة A4. نرسل لك مسبقًا عبر واتساب مقطع فيديو قصيرًا يوضح مكان اللوحة، وسيرافقك فريقنا إلى سيارة VIP الخاصة بك."},{"q":"ماذا يحدث إذا تأخرت رحلتي؟","a":"نتابع رحلتك مجانًا، وسيستقبلك السائق حسب موعد الهبوط الجديد."},{"q":"كيف أدفع؟","a":"لا يوجد دفع مسبق عبر الإنترنت. تدفع للسائق نقدًا عند انتهاء النقل."},{"q":"هل توفرون مقاعد للأطفال؟","a":"نعم. مقعد الأطفال الأول مجاني؛ ما عليك سوى إدخال عدد المقاعد التي تحتاجها عند الحجز."},{"q":"هل يمكنني إلغاء حجزي؟","a":"نعم، الإلغاء مجاني. راسلنا على واتساب لأي تعديل أو إلغاء."}]}' FROM `sections` s
WHERE s.`section_type` = 'sun_faq' AND s.`page_id` = (SELECT p.`id` FROM `pages` p WHERE p.`is_homepage` = 1 ORDER BY p.`id` LIMIT 1)
HAVING MIN(s.`id`) IS NOT NULL
ON DUPLICATE KEY UPDATE `title` = VALUES(`title`), `settings` = VALUES(`settings`);
INSERT INTO `section_translations` (`section_id`, `language_code`, `title`, `settings`)
SELECT MIN(s.`id`), 'ar', 'آراء العملاء', '{"eyebrow":"تقييمات Google","title":"آراء العملاء","subtitle":"تجارب حقيقية شاركها ضيوفنا على Google.","link_label":"عرض جميع التقييمات على Google"}' FROM `sections` s
WHERE s.`section_type` = 'sun_reviews' AND s.`page_id` = (SELECT p.`id` FROM `pages` p WHERE p.`is_homepage` = 1 ORDER BY p.`id` LIMIT 1)
HAVING MIN(s.`id`) IS NOT NULL
ON DUPLICATE KEY UPDATE `title` = VALUES(`title`), `settings` = VALUES(`settings`);

-- 3) Bölgeler (İngilizce adresle eşlenir — yalnız var olan bölge, yayındaki önce: silinmiş eski bölgelerin artık satırları aynı adresi taşıyabilir;
--    Arapça adres = İngilizce adres; meta boş → otomatik Arapça başlık/açıklama)
INSERT INTO `destination_translations` (`destination_id`, `language_code`, `title`, `slug`, `description`, `content`, `meta_title`, `meta_description`)
SELECT e.`destination_id`, 'ar', 'نقل إلى سيدا', 'side-transfer', 'تقع سيدا على بُعد نحو 65 كم شرق مطار أنطاليا (AYT)، وتستغرق الرحلة عادةً من 50 إلى 60 دقيقة عبر الطريق الساحلي السريع الممهَّد. تجمع المنطقة بين التاريخ العريق وعطلة الشاطئ: ففي البلدة القديمة يقف معبد أبولو والمسرح الروماني على بُعد خطوات من الميناء، بينما تصطف الفنادق على شواطئ كومكوي وسورغون وتيتريينغول الرملية الطويلة، مثل Barut Hemera وPaloma Oceana وLyra Resort وCrystal Sunrise Queen.

في رحلة تقارب الساعة تصنع الراحة الفرق. توفر جميع سياراتنا إنترنت Wi-Fi مجانيًا ومياهًا باردة، ومعظمها مزوّد بشاشة تلفاز. تسافر العائلات والأزواج في الميني فان VIP، والمجموعات حتى 17 شخصًا في سبرينتر VIP، ولرحلة فاخرة بشكل خاص يمكنك اختيار سيارة مايباخ.

بعد الهبوط ابحث عن اسمك على لوحة الترحيب في صالة الوصول؛ سيستقبلك موظفنا هناك ويرافقك إلى سيارتك مجانًا. نتابع رحلتك، لذلك ينتظرك السائق دون أي تكلفة إضافية إذا تأخرت.

تدفع نقدًا في السيارة، والإلغاء مجاني. وفي رحلة العودة نحدد موعد الاستلام من الفندق لتصل إلى المطار مرتاحًا وفي الوقت المناسب.', '<h3>كم تبعد سيدا عن مطار أنطاليا؟</h3>
<p>من المطار تتجه شرقًا على الطريق السريع D400، فتمر ببيليك وبوغازكنت ثم تدخل قضاء مانافغات. «سيدا» ليست نقطة واحدة بل شريط ساحلي يمتد نحو 30 كم، لذا تعتمد مدة رحلتك على القرية التي يقع فيها فندقك. الأوقات أدناه في حركة مرور عادية.</p>
<table>
<thead><tr><th>مكان إقامتك</th><th>المسافة من المطار</th><th>متوسط مدة الرحلة</th></tr></thead>
<tbody>
<tr><td>غوندوغدو</td><td>~52 كم</td><td>45–50 دقيقة</td></tr>
<tr><td>تشولاكلي</td><td>~56 كم</td><td>50–55 دقيقة</td></tr>
<tr><td>إفرنسكي وكومكوي</td><td>~57–62 كم</td><td>50–60 دقيقة</td></tr>
<tr><td>بلدة سيدا (حول المدينة الأثرية)</td><td>~65 كم</td><td>نحو ساعة</td></tr>
<tr><td>سورغون وتيتريينغول</td><td>~68–74 كم</td><td>ساعة – ساعة و10 دقائق</td></tr>
<tr><td>كيزيلاغاتش وكيزيلوت</td><td>~80–85 كم</td><td>ساعة و10 دقائق – ساعة و20 دقيقة</td></tr>
</tbody>
</table>
<p>لكل قرية من هذه القرى صفحة أسعار خاصة بها: النقل إلى <a href="/ar/transfers/kumkoy-transfer">كومكوي</a> و<a href="/ar/transfers/evrenseki-transfer">إفرنسكي</a> و<a href="/ar/transfers/colakli-transfer">تشولاكلي</a> و<a href="/ar/transfers/sorgun-transfer">سورغون</a> و<a href="/ar/transfers/gundogdu-transfer">غوندوغدو</a> و<a href="/ar/transfers/kizilagac-transfer">كيزيلاغاتش</a> و<a href="/ar/transfers/kizilot-transfer">كيزيلوت</a>.</p>

<h3>فنادق سيدا التي نوصل إليها أكثر</h3>
<p>سيدا هي أكثر مناطقنا ازدحامًا: في موسم 2026 نقلنا أكثر من 800 ضيف إلى فنادق سيدا في أكثر من 300 رحلة نقل. وكانت العناوين التي زرناها أكثر من غيرها Sunberk Hotel وAlegria Hotel وCats Garden Hotel وThe Sense De Luxe وSeaden Quality وSeaden Corolla. في سيدا فنادق كثيرة بأسماء متشابهة أو تابعة للسلسلة نفسها، لذا يرجى كتابة الاسم الكامل لفندقك عند الحجز. وإذا استأجرت شقة أو منزلًا فأرسل لنا الموقع عبر واتساب.</p>

<h3>النقل إلى أشهر فنادق سيدا</h3>
<p>نوصلك أيضًا مباشرة من المطار إلى أشهر الفنادق على ساحل سيدا ومانافغات، ومنها Barut Hemera وBarut Andiz وBarut Goia وAydınbey King''s Palace وRoyal Dragon وCrystal Palace Luxury Resort وCrystal Sunrise Queen وSeven Seas Hotel Blue وTrendy Verbena Beach وRamada Resort by Wyndham Side وMelas Resort وSide Star Elegance. وتحصل الفنادق الصغيرة والشقق غير المذكورة في هذه القائمة على خدمة التوصيل من الباب إلى الباب نفسها تمامًا.</p>

<h3>الوصول إلى الفنادق داخل البلدة القديمة</h3>
<p>حركة السيارات مقيدة في بلدة سيدا القديمة، ولا تستطيع السيارات دائمًا الوصول إلى باب الفنادق الصغيرة وبيوت الضيافة داخل المدينة الأثرية. إذا كنت تقيم هناك فسننزلك في أقرب نقطة ممكنة، ومنها تمشي مسافة قصيرة إلى فندقك. أما في منتجعات كومكوي وسورغون وتشولاكلي وكيزيلوت فتصل السيارة حتى مكتب الاستقبال.</p>

<h3>رحلات يومية من سيدا</h3>
<p>أكثر الرحلات اليومية التي يختارها ضيوفنا في سيدا هي رحلة بالقارب في نهر مانافغات وشلالات مانافغات والمسرح الأثري في أسبندوس والتجديف في وادي كوبرولو. للتفاصيل اطّلع على <a href="/ar/tours/manavgat-boat-trip">رحلة القارب في مانافغات</a> و<a href="/ar/tours/perge-aspendos-tour">جولة بيرجي وأسبندوس</a> و<a href="/ar/tours/koprulu-canyon-rafting-tour">جولة التجديف في وادي كوبرولو</a>.</p>

<h3>أسئلة سريعة عن النقل إلى سيدا</h3>
<p><strong>لا أعرف في أي قرية يقع فندقي. ماذا أفعل؟</strong><br>اكتب اسم فندقك في نموذج الحجز أو على واتساب، وسنتحقق من المنطقة ونخبرك بالسعر الصحيح ومدة الرحلة.</p>
<p><strong>نحن عائلة كبيرة. هل يمكننا السفر جميعًا في سيارة واحدة؟</strong><br>نعم. سياراتنا VIP الكبيرة بـ 13 و17 مقعدًا تنقل العائلات الكبيرة ومجموعات الأصدقاء معًا. والسعر للسيارة الواحدة، فكلما زاد عددكم قلّت التكلفة على كل شخص.</p>
<p><strong>هل تستلمون أيضًا لرحلات العودة في الصباح الباكر؟</strong><br>نعم، نعمل طوال الليل وفي ساعات الفجر أيضًا. نحدد موعد الاستلام حسب رحلتك وموقع فندقك، ونرسله إليك عبر واتساب قبل النقل.</p>', '', '' FROM `destination_translations` e JOIN `destinations` d ON d.`id` = e.`destination_id`
WHERE e.`language_code` = 'en' AND e.`slug` = 'side-transfer' ORDER BY (d.`status` = 'published') DESC, d.`id` LIMIT 1
ON DUPLICATE KEY UPDATE `title` = VALUES(`title`), `slug` = VALUES(`slug`), `description` = VALUES(`description`), `content` = VALUES(`content`), `meta_title` = VALUES(`meta_title`), `meta_description` = VALUES(`meta_description`);
INSERT INTO `destination_translations` (`destination_id`, `language_code`, `title`, `slug`, `description`, `content`, `meta_title`, `meta_description`)
SELECT e.`destination_id`, 'ar', 'نقل إلى كومكوي', 'kumkoy-transfer', 'كومكوي منطقة سياحية نابضة بالحياة تقع غرب سيدا مباشرة. بشاطئها الواسع ذي الرمال الناعمة وممشاها المليء بالمطاعم والمقاهي، وقربها من مدينة سيدا الأثرية سيرًا على الأقدام أو برحلة قصيرة بسيارة أجرة، تُعد كومكوي مثالية لمن يريد الشاطئ نهارًا وواجهة بحرية مفعمة بالحياة ليلًا. ومن أبرز ما يميز المنطقة غروب الشمس عند معبد أبولو ونزهة مسائية حول ميناء سيدا.

صِل إلى فندقك في كومكوي براحة من مطار أنطاليا بخدمة نقل VIP خاصة، مع استقبال شخصي وسعر ثابت للسيارة الواحدة.', '', '', '' FROM `destination_translations` e JOIN `destinations` d ON d.`id` = e.`destination_id`
WHERE e.`language_code` = 'en' AND e.`slug` = 'kumkoy-transfer' ORDER BY (d.`status` = 'published') DESC, d.`id` LIMIT 1
ON DUPLICATE KEY UPDATE `title` = VALUES(`title`), `slug` = VALUES(`slug`), `description` = VALUES(`description`), `content` = VALUES(`content`), `meta_title` = VALUES(`meta_title`), `meta_description` = VALUES(`meta_description`);
INSERT INTO `destination_translations` (`destination_id`, `language_code`, `title`, `slug`, `description`, `content`, `meta_title`, `meta_description`)
SELECT e.`destination_id`, 'ar', 'نقل إلى تشولاكلي', 'colakli-transfer', 'تقع تشولاكلي على الشريط الساحلي بين سيدا وبيليك، وتشتهر بمنتجعاتها الكبيرة الشاملة كليًا الممتدة على شواطئ رملية واسعة. قريبة من حيوية كومكوي وسيدا لكنها أهدأ بوضوح، لذا تحظى بشعبية خاصة لدى العائلات. تطل معظم الفنادق مباشرة على الشاطئ، وتنتشر فيها الحدائق المائية ونوادي الأطفال ومساحات المسابح الواسعة.

نقدّم خدمة نقل VIP خاصة من المطار إلى فندقك في تشولاكلي، مع الاستقبال وسعر ثابت للسيارة الواحدة.', '', '', '' FROM `destination_translations` e JOIN `destinations` d ON d.`id` = e.`destination_id`
WHERE e.`language_code` = 'en' AND e.`slug` = 'colakli-transfer' ORDER BY (d.`status` = 'published') DESC, d.`id` LIMIT 1
ON DUPLICATE KEY UPDATE `title` = VALUES(`title`), `slug` = VALUES(`slug`), `description` = VALUES(`description`), `content` = VALUES(`content`), `meta_title` = VALUES(`meta_title`), `meta_description` = VALUES(`meta_description`);
INSERT INTO `destination_translations` (`destination_id`, `language_code`, `title`, `slug`, `description`, `content`, `meta_title`, `meta_description`)
SELECT e.`destination_id`, 'ar', 'نقل إلى إفرنسكي', 'evrenseki-transfer', 'إفرنسكي منطقة سياحية هادئة على ساحل مانافغات بين تشولاكلي وغوندوغدو. يمنحك شاطئها الرملي الطويل ذو الانحدار اللطيف ومنتجعاتها المناسبة للعائلات وأجواؤها البعيدة عن الزحام عطلةً مريحة. وتكتمل الإقامة هنا بنزهات الصباح الباكر على الشاطئ ورحلة مسائية إلى سيدا أو مدينة مانافغات.

صِل إلى فندقك في إفرنسكي من مطار أنطاليا بخدمة نقل VIP خاصة، مع استقبال شخصي وسعر ثابت.', '', '', '' FROM `destination_translations` e JOIN `destinations` d ON d.`id` = e.`destination_id`
WHERE e.`language_code` = 'en' AND e.`slug` = 'evrenseki-transfer' ORDER BY (d.`status` = 'published') DESC, d.`id` LIMIT 1
ON DUPLICATE KEY UPDATE `title` = VALUES(`title`), `slug` = VALUES(`slug`), `description` = VALUES(`description`), `content` = VALUES(`content`), `meta_title` = VALUES(`meta_title`), `meta_description` = VALUES(`meta_description`);
INSERT INTO `destination_translations` (`destination_id`, `language_code`, `title`, `slug`, `description`, `content`, `meta_title`, `meta_description`)
SELECT e.`destination_id`, 'ar', 'نقل إلى سورغون', 'sorgun-transfer', 'تقع سورغون شرق سيدا، قرب النقطة التي يلتقي فيها نهر مانافغات بالبحر. وما يميزها غابة سورغون الصنوبرية الممتدة حتى الشاطئ: فالفنادق تقع بين أشجار الصنوبر الظليلة في بيئة خضراء هادئة تبدو أكثر انتعاشًا حتى في أيام الصيف الحارة. وتقع شلالات مانافغات ورحلات القوارب النهرية ومدينة سيدا الأثرية جميعها على مقربة.

نقدّم خدمة نقل VIP خاصة من المطار إلى فندقك في سورغون، مع الاستقبال وسعر ثابت للسيارة الواحدة.', '', '', '' FROM `destination_translations` e JOIN `destinations` d ON d.`id` = e.`destination_id`
WHERE e.`language_code` = 'en' AND e.`slug` = 'sorgun-transfer' ORDER BY (d.`status` = 'published') DESC, d.`id` LIMIT 1
ON DUPLICATE KEY UPDATE `title` = VALUES(`title`), `slug` = VALUES(`slug`), `description` = VALUES(`description`), `content` = VALUES(`content`), `meta_title` = VALUES(`meta_title`), `meta_description` = VALUES(`meta_description`);
INSERT INTO `destination_translations` (`destination_id`, `language_code`, `title`, `slug`, `description`, `content`, `meta_title`, `meta_description`)
SELECT e.`destination_id`, 'ar', 'نقل إلى غوندوغدو', 'gundogdu-transfer', 'غوندوغدو من المنتجعات الساحلية الواقعة غرب مانافغات. تشتهر بشاطئها الرملي الواسع على خلفية جبال طوروس وبفنادقها الكبيرة، وتتمتع بموقع متوسط يسهّل الوصول إلى سيدا وبيليك. وبفضل طول الشاطئ تجد مساحة واسعة حتى في ذروة الموسم، كما أن السوق الأسبوعي في مانافغات ومطاعمها المطلة على النهر قريبة منها.

صِل إلى فندقك في غوندوغدو من مطار أنطاليا بخدمة نقل VIP خاصة، مع استقبال شخصي وسعر ثابت.', '', '', '' FROM `destination_translations` e JOIN `destinations` d ON d.`id` = e.`destination_id`
WHERE e.`language_code` = 'en' AND e.`slug` = 'gundogdu-transfer' ORDER BY (d.`status` = 'published') DESC, d.`id` LIMIT 1
ON DUPLICATE KEY UPDATE `title` = VALUES(`title`), `slug` = VALUES(`slug`), `description` = VALUES(`description`), `content` = VALUES(`content`), `meta_title` = VALUES(`meta_title`), `meta_description` = VALUES(`meta_description`);
INSERT INTO `destination_translations` (`destination_id`, `language_code`, `title`, `slug`, `description`, `content`, `meta_title`, `meta_description`)
SELECT e.`destination_id`, 'ar', 'نقل إلى بيليك', 'belek-transfer', 'تقع بيليك على بُعد نحو 35 كم شرق مطار أنطاليا (AYT)، وتستغرق الرحلة إلى فندقك عادةً من 30 إلى 40 دقيقة. تُعرف بيليك بعاصمة الغولف في تركيا، وتضم ملاعب غولف للبطولات وشواطئ رملية واسعة تحيط بها غابات الصنوبر ومنتجعات كبيرة مثل Regnum Carya وMaxx Royal Belek وRixos Premium Belek وGloria Serenity. ويقع المسرح الأثري في أسبندوس ومدينة الملاهي The Land of Legends على مقربة منها.

هل تسافر مع حقائب الغولف أو عربة أطفال أو أمتعة إضافية؟ ما عليك إلا ذكر ذلك عند الحجز وسنخصص لك سيارة بمساحة كافية. توفر جميع سياراتنا إنترنت Wi-Fi مجانيًا ومياهًا باردة، ومعظمها مزوّد بشاشة تلفاز.

بعد الهبوط ابحث عن اسمك على لوحة الترحيب، حيث سيستقبلك موظفنا ويرافقك إلى سيارتك مجانًا. نتابع رحلتك، لذلك لا يكلفك التأخير شيئًا إضافيًا. تدفع نقدًا في السيارة، والإلغاء مجاني.', '<h3>كم تبعد بيليك عن مطار أنطاليا؟</h3>
<p>من المطار يتجه الطريق إلى بيليك شرقًا على الطريق الساحلي السريع D400. في حركة المرور العادية تستغرق الرحلة 35–40 دقيقة، وقد يكون الطريق أبطأ في أيام تبديل النزلاء المزدحمة في يوليو وأغسطس. ولأننا نتابع رحلتك، يستقبلك السائق في موعد هبوطك الفعلي لا الموعد المجدول.</p>
<table>
<thead><tr><th>مكان إقامتك</th><th>المسافة من المطار</th><th>متوسط مدة الرحلة</th></tr></thead>
<tbody>
<tr><td>كادرية (حول The Land of Legends)</td><td>~28 كم</td><td>30–35 دقيقة</td></tr>
<tr><td>مركز بيليك والمنتجعات المطلة على الشاطئ</td><td>~30–35 كم</td><td>35–40 دقيقة</td></tr>
<tr><td>بوغازكنت</td><td>~42 كم</td><td>45–50 دقيقة</td></tr>
</tbody>
</table>
<p>إذا كان فندقك في كادرية أو بوغازكنت فاطّلع على أسعار تلك المنطقة في صفحتي <a href="/ar/transfers/kadriye-transfer">النقل إلى كادرية</a> و<a href="/ar/transfers/bogazkent-transfer">النقل إلى بوغازكنت</a>.</p>

<h3>فنادق بيليك التي نوصل إليها أكثر</h3>
<p>في موسم 2026 نقلنا أكثر من 450 ضيفًا إلى بيليك في أكثر من 130 رحلة نقل. وكانت الفنادق التي زرناها أكثر من غيرها Granada Luxury Belek وRixos Premium Belek وLimak Arcadia Sport Belek وSelectum Luxury Resort وPaloma Grida وAydinbey Queen''s Palace وTUI Magic Life Masmavi وEthno Belek. تتوالى المنتجعات على طول الشاطئ، لذا يعرف سائقونا كل مدخل جيدًا. ما عليك إلا كتابة اسم فندقك عند الحجز.</p>

<h3>النقل إلى أشهر فنادق بيليك</h3>
<p>نوصلك أيضًا من مطار أنطاليا مباشرة إلى باب أشهر منتجعات بيليك، ومنها Maxx Royal Belek Golf Resort وRegnum Carya وRegnum The Crown وTitanic Deluxe Golf Belek وKaya Palazzo Golf Resort وGloria Serenity Resort وGloria Verde Resort وCalista Luxury Resort وSusesi Luxury Resort وCornelia Diamond Golf Resort وVoyage Belek Golf &amp; Spa وELA Excellence Resort Belek وXanadu Resort Belek وRixos Park Belek. هل تقيم في مكان غير موجود في هذه القائمة؟ لا مشكلة: نوصل إلى كل فنادق بيليك وكادرية وبوغازكنت، فقط أدخل اسم فندقك عند الحجز.</p>

<h3>حقائب الغولف وعربات الأطفال والمجموعات الكبيرة</h3>
<p>بيليك عاصمة الغولف في تركيا، ويصل كثير من ضيوفنا ومعهم حقائب الغولف. للأغراض الطويلة أو الكبيرة مثل حقائب الغولف أو الدراجات أو عربات الأطفال ننصح بالميني فان VIP بـ 5–6 مقاعد بدلًا من السيارة بـ 1–4 مقاعد، وبسياراتنا VIP الكبيرة بـ 13 أو 17 مقعدًا للمجموعات من سبعة أشخاص فأكثر. السعر للسيارة الواحدة وليس للشخص، لذا تنخفض التكلفة على الفرد كثيرًا للعائلات ومجموعات الغولف. أضف أمتعتك في ملاحظة الحجز وسنحجز لك السيارة المناسبة.</p>

<h3>متى نستلمك لرحلة العودة؟</h3>
<p>نخطط لموعد استلامك في رحلة العودة حسب موعد رحلتك وموقع فندقك في بيليك وحركة المرور في الموسم، ونختار وقتًا يوصلك إلى تسجيل الوصول براحة. نرسل لك موعد الاستلام الدقيق عبر واتساب قبل النقل. وإذا تغير موعد رحلتك فأخبرنا وسنعدّل موعد الاستلام.</p>

<h3>أماكن تستحق الزيارة من بيليك</h3>
<p>تقع مدينة الملاهي The Land of Legends في كادرية والمسرح الأثري في أسبندوس ومركز مدينة أنطاليا جميعها على مسافة قصيرة بالسيارة من بيليك. اطّلع على <a href="/ar/tours/land-of-legends">جولة أرض الأساطير</a>.</p>

<h3>أسئلة سريعة عن النقل إلى بيليك</h3>
<p><strong>هل تستقبلون الرحلات في وقت متأخر من الليل؟</strong><br>نعم. نعمل 24 ساعة في اليوم و7 أيام في الأسبوع، ولأننا نتابع رحلتك فإننا ننتظر الرحلات الليلية المتأخرة دون أي رسوم إضافية.</p>
<p><strong>لماذا أحجز خدمة نقل بدلًا من سيارة أجرة المطار؟</strong><br>تعمل سيارات الأجرة في المطار بالعدّاد، فتعتمد الأجرة على الطريق وحركة المرور. أما سعرنا فمحدد مسبقًا وللسيارة الواحدة؛ نستقبلك باسمك وتدفع في السيارة.</p>
<p><strong>هل يمكنكم نقلنا بين فندقين؟</strong><br>نعم. ننظم أيضًا النقل من فندق إلى فندق داخل بيليك أو من بيليك إلى سيدا ولارا وكيمير. ما عليك إلا مراسلتنا عبر واتساب.</p>', '', '' FROM `destination_translations` e JOIN `destinations` d ON d.`id` = e.`destination_id`
WHERE e.`language_code` = 'en' AND e.`slug` = 'belek-transfer' ORDER BY (d.`status` = 'published') DESC, d.`id` LIMIT 1
ON DUPLICATE KEY UPDATE `title` = VALUES(`title`), `slug` = VALUES(`slug`), `description` = VALUES(`description`), `content` = VALUES(`content`), `meta_title` = VALUES(`meta_title`), `meta_description` = VALUES(`meta_description`);
INSERT INTO `destination_translations` (`destination_id`, `language_code`, `title`, `slug`, `description`, `content`, `meta_title`, `meta_description`)
SELECT e.`destination_id`, 'ar', 'نقل إلى كادرية', 'kadriye-transfer', 'كادرية منطقة سياحية ملاصقة لبيليك في قضاء سيريك. تحيط بها ملاعب الغولف، ولها شاطئ طويل تظلله أشجار الصنوبر وفنادق كبيرة، فتقدم راحة على طراز بيليك في أجواء أهدأ قليلًا. وتقع في كادرية مدينة The Land of Legends، إحدى أكبر مدن الملاهي في تركيا، ما يجعل المنطقة جذابة بشكل خاص للعائلات التي لديها أطفال.

صِل إلى فندقك في كادرية من مطار أنطاليا بخدمة نقل VIP خاصة، مع استقبال شخصي وسعر ثابت للسيارة الواحدة.', '', '', '' FROM `destination_translations` e JOIN `destinations` d ON d.`id` = e.`destination_id`
WHERE e.`language_code` = 'en' AND e.`slug` = 'kadriye-transfer' ORDER BY (d.`status` = 'published') DESC, d.`id` LIMIT 1
ON DUPLICATE KEY UPDATE `title` = VALUES(`title`), `slug` = VALUES(`slug`), `description` = VALUES(`description`), `content` = VALUES(`content`), `meta_title` = VALUES(`meta_title`), `meta_description` = VALUES(`meta_description`);
INSERT INTO `destination_translations` (`destination_id`, `language_code`, `title`, `slug`, `description`, `content`, `meta_title`, `meta_description`)
SELECT e.`destination_id`, 'ar', 'نقل إلى بوغازكنت', 'bogazkent-transfer', 'بوغازكنت منطقة سياحية هادئة شرق بيليك، حيث يصب نهر كوبروتشاي في البحر، ويشير اسمها حرفيًا إلى مصب النهر. تصطف الفنادق الحديثة على شاطئها الطويل الواسع وتجذب المسافرين الباحثين عن عطلة بعيدة عن الزحام. ويمكن بسهولة القيام برحلات من بوغازكنت إلى أسبندوس، أحد أفضل المسارح الأثرية المحفوظة في العالم، وإلى وادي كوبرولو الشهير بالتجديف (الرافتينغ).

نقدّم خدمة نقل VIP خاصة من المطار إلى فندقك في بوغازكنت، مع الاستقبال وسعر ثابت للسيارة الواحدة.', '', '', '' FROM `destination_translations` e JOIN `destinations` d ON d.`id` = e.`destination_id`
WHERE e.`language_code` = 'en' AND e.`slug` = 'bogazkent-transfer' ORDER BY (d.`status` = 'published') DESC, d.`id` LIMIT 1
ON DUPLICATE KEY UPDATE `title` = VALUES(`title`), `slug` = VALUES(`slug`), `description` = VALUES(`description`), `content` = VALUES(`content`), `meta_title` = VALUES(`meta_title`), `meta_description` = VALUES(`meta_description`);
INSERT INTO `destination_translations` (`destination_id`, `language_code`, `title`, `slug`, `description`, `content`, `meta_title`, `meta_description`)
SELECT e.`destination_id`, 'ar', 'نقل إلى كيزيلاغاتش', 'kizilagac-transfer', 'كيزيلاغاتش منطقة سياحية هادئة شرق سيدا، على الشريط الساحلي بين مانافغات وألانيا. تجذب منتجعاتها الممتدة على شاطئ رملي طويل وواسع المسافرين الباحثين عن عطلة شاطئية هادئة بعيدًا عن الزحام. وتمنح جبال طوروس المرتفعة خلفها والأراضي الزراعية الخضراء حول القرية طابعًا طبيعيًا مريحًا، كما أن الرحلات اليومية إلى سيدا ومانافغات سهلة.

نقدّم خدمة نقل VIP خاصة من المطار إلى فندقك في كيزيلاغاتش، مع الاستقبال وسعر ثابت للسيارة الواحدة.', '', '', '' FROM `destination_translations` e JOIN `destinations` d ON d.`id` = e.`destination_id`
WHERE e.`language_code` = 'en' AND e.`slug` = 'kizilagac-transfer' ORDER BY (d.`status` = 'published') DESC, d.`id` LIMIT 1
ON DUPLICATE KEY UPDATE `title` = VALUES(`title`), `slug` = VALUES(`slug`), `description` = VALUES(`description`), `content` = VALUES(`content`), `meta_title` = VALUES(`meta_title`), `meta_description` = VALUES(`meta_description`);
INSERT INTO `destination_translations` (`destination_id`, `language_code`, `title`, `slug`, `description`, `content`, `meta_title`, `meta_description`)
SELECT e.`destination_id`, 'ar', 'نقل إلى كيزيلوت', 'kizilot-transfer', 'كيزيلوت منطقة سياحية هادئة شرق مانافغات، على الشريط الساحلي بين سيدا وألانيا. يمنحها شاطئها الطويل الواسع ومنتجعاتها المناسبة للعائلات والمناظر الريفية من البيوت الزراعية والبساتين حول القرية إحساسًا هادئًا وطبيعيًا. وهي مثالية لمن يريد الابتعاد عن المراكز السياحية المزدحمة والتركيز على البحر والاسترخاء.

صِل إلى فندقك في كيزيلوت من مطار أنطاليا بخدمة نقل VIP خاصة، مع استقبال شخصي وسعر ثابت.', '', '', '' FROM `destination_translations` e JOIN `destinations` d ON d.`id` = e.`destination_id`
WHERE e.`language_code` = 'en' AND e.`slug` = 'kizilot-transfer' ORDER BY (d.`status` = 'published') DESC, d.`id` LIMIT 1
ON DUPLICATE KEY UPDATE `title` = VALUES(`title`), `slug` = VALUES(`slug`), `description` = VALUES(`description`), `content` = VALUES(`content`), `meta_title` = VALUES(`meta_title`), `meta_description` = VALUES(`meta_description`);
INSERT INTO `destination_translations` (`destination_id`, `language_code`, `title`, `slug`, `description`, `content`, `meta_title`, `meta_description`)
SELECT e.`destination_id`, 'ar', 'نقل إلى تشينغر', 'cenger-transfer', 'تشينغر منطقة ساحلية صغيرة شرق مانافغات، بعد كيزيلوت مباشرة. بعيدًا عن زحام السياح، وبمنتجعاتها المطلة على الشاطئ وساحلها الرملي الواسع، تجذب المسافرين الذين يريدون قضاء عطلتهم في هدوء. ويمنح الطابع القروي والأراضي الزراعية المحيطة تشينغر أجواءً محلية ودودة، ومن السهل ترتيب رحلات يومية إلى سيدا ومانافغات.

نقدّم خدمة نقل VIP خاصة من المطار إلى فندقك في تشينغر، مع الاستقبال وسعر ثابت للسيارة الواحدة.', '', '', '' FROM `destination_translations` e JOIN `destinations` d ON d.`id` = e.`destination_id`
WHERE e.`language_code` = 'en' AND e.`slug` = 'cenger-transfer' ORDER BY (d.`status` = 'published') DESC, d.`id` LIMIT 1
ON DUPLICATE KEY UPDATE `title` = VALUES(`title`), `slug` = VALUES(`slug`), `description` = VALUES(`description`), `content` = VALUES(`content`), `meta_title` = VALUES(`meta_title`), `meta_description` = VALUES(`meta_description`);
INSERT INTO `destination_translations` (`destination_id`, `language_code`, `title`, `slug`, `description`, `content`, `meta_title`, `meta_description`)
SELECT e.`destination_id`, 'ar', 'نقل إلى أوكورجالار', 'okurcalar-transfer', 'أوكورجالار منطقة سياحية مشهورة غرب ألانيا، بين سيدا وألانيا. تشتهر بساحل تلتقي فيه الشواطئ الرملية بالخلجان الصخرية، وبمياهها الصافية وفنادقها الواسعة. ويقع على مقربة شديدة منها خان ألارا (ألاراهان) من العهد السلجوقي وقلعة ألارا، وهما من أهم المواقع التاريخية في المنطقة، كما أن المتاجر والمطاعم في مركز القرية مكان لطيف لنزهة مسائية.

صِل إلى فندقك في أوكورجالار من مطار أنطاليا بخدمة نقل VIP خاصة، مع استقبال شخصي وسعر ثابت للسيارة الواحدة.', '', '', '' FROM `destination_translations` e JOIN `destinations` d ON d.`id` = e.`destination_id`
WHERE e.`language_code` = 'en' AND e.`slug` = 'okurcalar-transfer' ORDER BY (d.`status` = 'published') DESC, d.`id` LIMIT 1
ON DUPLICATE KEY UPDATE `title` = VALUES(`title`), `slug` = VALUES(`slug`), `description` = VALUES(`description`), `content` = VALUES(`content`), `meta_title` = VALUES(`meta_title`), `meta_description` = VALUES(`meta_description`);
INSERT INTO `destination_translations` (`destination_id`, `language_code`, `title`, `slug`, `description`, `content`, `meta_title`, `meta_description`)
SELECT e.`destination_id`, 'ar', 'نقل إلى أفسالار', 'avsallar-transfer', 'أفسالار منطقة سياحية غرب ألانيا، تشتهر أكثر ما تشتهر بشاطئ إنجيكوم. تظلله غابات الصنوبر ويشتهر برماله الذهبية الناعمة، ويُعد إنجيكوم من أجمل شواطئ المنطقة. مياهه الضحلة الصافية مثالية للعائلات التي لديها أطفال، ومركز ألانيا النابض بالحياة ليس بعيدًا. ويُعد السوق والمطاعم في مركز البلدة طريقة جميلة للتعرف على الأجواء المحلية.

نقدّم خدمة نقل VIP خاصة من المطار إلى فندقك في أفسالار، مع الاستقبال وسعر ثابت للسيارة الواحدة.', '', '', '' FROM `destination_translations` e JOIN `destinations` d ON d.`id` = e.`destination_id`
WHERE e.`language_code` = 'en' AND e.`slug` = 'avsallar-transfer' ORDER BY (d.`status` = 'published') DESC, d.`id` LIMIT 1
ON DUPLICATE KEY UPDATE `title` = VALUES(`title`), `slug` = VALUES(`slug`), `description` = VALUES(`description`), `content` = VALUES(`content`), `meta_title` = VALUES(`meta_title`), `meta_description` = VALUES(`meta_description`);
INSERT INTO `destination_translations` (`destination_id`, `language_code`, `title`, `slug`, `description`, `content`, `meta_title`, `meta_description`)
SELECT e.`destination_id`, 'ar', 'نقل إلى توركلر', 'turkler-transfer', 'توركلر بلدة ساحلية هادئة غرب ألانيا، بين أفسالار وكوناكلي. تصطف المنتجعات والفنادق على شاطئها الرملي الطويل، ما يوفر خيارات كثيرة لعطلة على الشاطئ. وتمنح أجواء البلدة البسيطة والودودة إقامة مريحة، بينما تبقى قلعة ألانيا وسوقها وحياتها الليلية في متناول اليد.

صِل إلى فندقك في توركلر من مطار أنطاليا بخدمة نقل VIP خاصة، مع استقبال شخصي وسعر ثابت للسيارة الواحدة.', '', '', '' FROM `destination_translations` e JOIN `destinations` d ON d.`id` = e.`destination_id`
WHERE e.`language_code` = 'en' AND e.`slug` = 'turkler-transfer' ORDER BY (d.`status` = 'published') DESC, d.`id` LIMIT 1
ON DUPLICATE KEY UPDATE `title` = VALUES(`title`), `slug` = VALUES(`slug`), `description` = VALUES(`description`), `content` = VALUES(`content`), `meta_title` = VALUES(`meta_title`), `meta_description` = VALUES(`meta_description`);
INSERT INTO `destination_translations` (`destination_id`, `language_code`, `title`, `slug`, `description`, `content`, `meta_title`, `meta_description`)
SELECT e.`destination_id`, 'ar', 'نقل إلى كوناكلي', 'konakli-transfer', 'كوناكلي من أشهر البلدات السياحية في الجهة الغربية من ألانيا، وهي قريبة من مركز المدينة. يناسب ساحلها الطويل وممشاها البحري وتنوع فنادقها العائلات والأزواج على حد سواء. ويقدم خان شارابسا القريب من العهد السلجوقي لمحة جميلة عن تاريخ المنطقة، بينما تبعد قلعة ألانيا وشاطئ كليوباترا والسوق مسافة قصيرة بالسيارة.

نقدّم خدمة نقل VIP خاصة من المطار إلى فندقك في كوناكلي، مع الاستقبال وسعر ثابت للسيارة الواحدة.', '', '', '' FROM `destination_translations` e JOIN `destinations` d ON d.`id` = e.`destination_id`
WHERE e.`language_code` = 'en' AND e.`slug` = 'konakli-transfer' ORDER BY (d.`status` = 'published') DESC, d.`id` LIMIT 1
ON DUPLICATE KEY UPDATE `title` = VALUES(`title`), `slug` = VALUES(`slug`), `description` = VALUES(`description`), `content` = VALUES(`content`), `meta_title` = VALUES(`meta_title`), `meta_description` = VALUES(`meta_description`);
INSERT INTO `destination_translations` (`destination_id`, `language_code`, `title`, `slug`, `description`, `content`, `meta_title`, `meta_description`)
SELECT e.`destination_id`, 'ar', 'نقل إلى ألانيا', 'alanya-transfer', 'تقع ألانيا على بُعد نحو 125 كم شرق مطار أنطاليا (AYT)، وتستغرق الرحلة عادةً بين ساعة و45 دقيقة وساعتين حسب حركة المرور. وبما أنها من أطول رحلات النقل في المنطقة، فإن الراحة هنا مهمة حقًا. تشتهر ألانيا بقلعتها التاريخية والبرج الأحمر وكهف دملاطاش وشاطئ كليوباترا، وتقدم مركزًا حيويًا وشواطئ طويلة لضيوف من جميع الأعمار.

لتبقى مرتاحًا طوال الرحلة الطويلة توفر سياراتنا إنترنت Wi-Fi مجانيًا ومياهًا باردة، ومعظمها مزوّد بشاشة تلفاز للمشاهدة في الطريق. تسافر العائلات الكبيرة والمجموعات في سياراتنا VIP الواسعة ذات المساحة الكبيرة للأمتعة، وتتوفر سيارة مايباخ لرحلة فاخرة استثنائية.

بعد الهبوط ابحث عن اسمك على لوحة الترحيب، حيث سيستقبلك موظفنا ويرافقك إلى سيارتك مجانًا. نتابع رحلتك، لذلك لا يكلفك التأخير شيئًا إضافيًا. وفي رحلة العودة نحدد موعد الاستلام من الفندق مع مراعاة طول الطريق، لتصل إلى المطار بأمان وفي الوقت المحدد. تدفع نقدًا في السيارة، والإلغاء مجاني.', '<h3>كم تبعد ألانيا عن مطار أنطاليا؟</h3>
<p>يتجه الطريق إلى ألانيا شرقًا من المطار على الطريق السريع D400، مرورًا ببيليك وسيدا ومانافغات حتى يصل إلى ساحل ألانيا. منتجعات ألانيا ليست مجتمعة في مكان واحد، بل تمتد على نحو 45 كم من الساحل من أوكورجالار إلى كارغيجاك، ولهذا قد تختلف مدة الرحلة بأكثر من نصف ساعة حسب موقع فندقك:</p>
<table>
<thead><tr><th>مكان إقامتك</th><th>المسافة من المطار</th><th>متوسط مدة الرحلة</th></tr></thead>
<tbody>
<tr><td>أوكورجالار</td><td>~98 كم</td><td>ساعة و20 دقيقة – ساعة و30 دقيقة</td></tr>
<tr><td>أفسالار وتوركلر</td><td>~104–110 كم</td><td>ساعة و30 دقيقة – ساعة و40 دقيقة</td></tr>
<tr><td>كوناكلي</td><td>~117 كم</td><td>ساعة و40 دقيقة – ساعة و50 دقيقة</td></tr>
<tr><td>مدينة ألانيا</td><td>~125 كم</td><td>ساعة و45 دقيقة – ساعتان</td></tr>
<tr><td>محمودلار</td><td>~140 كم</td><td>ساعتان – ساعتان و10 دقائق</td></tr>
<tr><td>كارغيجاك</td><td>~144 كم</td><td>ساعتان – ساعتان و15 دقيقة</td></tr>
</tbody>
</table>
<p>أسعار المناطق الواقعة خارج المدينة في صفحاتها الخاصة: النقل إلى <a href="/ar/transfers/okurcalar-transfer">أوكورجالار</a> و<a href="/ar/transfers/avsallar-transfer">أفسالار</a> و<a href="/ar/transfers/turkler-transfer">توركلر</a> و<a href="/ar/transfers/konakli-transfer">كوناكلي</a> و<a href="/ar/transfers/mahmutlar-transfer">محمودلار</a> و<a href="/ar/transfers/kargicak-transfer">كارغيجاك</a>.</p>

<h3>مطار غازي باشا أم مطار أنطاليا؟</h3>
<p>لألانيا مطارها الخاص، مطار غازي باشا-ألانيا (GZP)، على بُعد نحو 40 كم من مركز المدينة. لكنه يستقبل عددًا محدودًا من الرحلات، ويهبط معظم الزوار الدوليين في مطار أنطاليا (AYT). الأسعار والأوقات في هذه الصفحة خاصة بمطار أنطاليا. إذا كنت تقارن بين المطارين عند حجز رحلاتك، فننصحك بأن تأخذ مدة النقل في الحسبان إلى جانب مواعيد الرحلات.</p>

<h3>فنادق ألانيا التي نوصل إليها</h3>
<p>في موسم 2026 نقلنا أكثر من 180 ضيفًا إلى ألانيا. ومن الفنادق التي نزورها أكثر Kaila Beach وKleopatra Dreams Beach وNuma Bay Exclusive وKleopatra Melissa وKahya Hotel. وإلى جانب الفنادق نوصل أيضًا إلى الشقق الفندقية؛ ما عليك إلا كتابة الاسم الكامل لمكان إقامتك عند الحجز.</p>

<h3>النقل إلى أشهر فنادق ألانيا</h3>
<p>على امتداد ساحل ألانيا من أوكورجالار إلى كارغيجاك نوصل الضيوف أيضًا مباشرة من المطار إلى أشهر الفنادق، ومنها Granada Luxury Beach وGranada Luxury Okurcalar وLeodikya Kirman Premium وArycanda Kirman Premium وMylome Luxury Hotel &amp; Resort وDelphin Deluxe Resort وBotanik Platinum وLong Beach Alanya وSelene Beach &amp; Spa وHaydarpasha Palace وVikingen Infinity Resort &amp; Spa وUtopia World. تقع فنادق أوكورجالار وأفسالار قبل مدينة ألانيا على الطريق القادم من أنطاليا، لذا فالطريق إليها أقصر من الطريق إلى فنادق المركز.</p>

<h3>معالم تستحق المشاهدة في ألانيا</h3>
<p>الصعود بالتلفريك إلى القلعة، ورحلة بالقارب حول شبه الجزيرة إلى الكهوف البحرية، والاستمتاع بالبرودة عند نهر ديم في الصيف من أحب الأنشطة في ألانيا.</p>

<h3>أسئلة سريعة عن النقل إلى ألانيا</h3>
<p><strong>نهبط في وقت متأخر من الليل. متى سنصل إلى ألانيا؟</strong><br>تكون الطرق خالية ليلًا، لذا تقترب مدة الرحلة عادةً من الأوقات الأقصر في الجدول. نتابع رحلتك، فإذا تأخرت ننتظرك.</p>
<p><strong>متى يجب أن نغادر ألانيا لرحلة العودة؟</strong><br>حسب موقع فندقك قد تستغرق الرحلة من ألانيا إلى المطار من ساعة ونصف إلى أكثر من ساعتين. لذلك نحدد نحن موعد الاستلام بناءً على رحلتك وموقع فندقك وحركة المرور في الموسم، ونرسله إليك عبر واتساب قبل النقل.</p>
<p><strong>نحن مجموعة كبيرة. هل تكفي سيارة واحدة؟</strong><br>تنقل سياراتنا VIP الكبيرة بـ 13 و17 مقعدًا المجموعات الكبيرة دفعة واحدة. وفي طريق طويل كهذا يكون السعر للسيارة الواحدة، فتنخفض التكلفة على الشخص كثيرًا للمجموعات الأكبر.</p>', '', '' FROM `destination_translations` e JOIN `destinations` d ON d.`id` = e.`destination_id`
WHERE e.`language_code` = 'en' AND e.`slug` = 'alanya-transfer' ORDER BY (d.`status` = 'published') DESC, d.`id` LIMIT 1
ON DUPLICATE KEY UPDATE `title` = VALUES(`title`), `slug` = VALUES(`slug`), `description` = VALUES(`description`), `content` = VALUES(`content`), `meta_title` = VALUES(`meta_title`), `meta_description` = VALUES(`meta_description`);
INSERT INTO `destination_translations` (`destination_id`, `language_code`, `title`, `slug`, `description`, `content`, `meta_title`, `meta_description`)
SELECT e.`destination_id`, 'ar', 'نقل إلى محمودلار', 'mahmutlar-transfer', 'محمودلار بلدة ساحلية نابضة بالحياة وسريعة النمو شرق مركز ألانيا. بممشى بحري يمتد لكيلومترات ومقاهٍ ومتاجر ومجمعات سكنية حديثة، تحظى بشعبية خاصة لدى المقيمين لفترات طويلة ومالكي المنازل من مختلف الجنسيات. وتُعد ضفاف نهر ديم الباردة وكهف ديم من المواقع الطبيعية القريبة من محمودلار.

صِل إلى فندقك أو شقتك أو مسكنك في محمودلار من مطار أنطاليا بخدمة نقل VIP خاصة، مع استقبال شخصي وسعر ثابت.', '', '', '' FROM `destination_translations` e JOIN `destinations` d ON d.`id` = e.`destination_id`
WHERE e.`language_code` = 'en' AND e.`slug` = 'mahmutlar-transfer' ORDER BY (d.`status` = 'published') DESC, d.`id` LIMIT 1
ON DUPLICATE KEY UPDATE `title` = VALUES(`title`), `slug` = VALUES(`slug`), `description` = VALUES(`description`), `content` = VALUES(`content`), `meta_title` = VALUES(`meta_title`), `meta_description` = VALUES(`meta_description`);
INSERT INTO `destination_translations` (`destination_id`, `language_code`, `title`, `slug`, `description`, `content`, `meta_title`, `meta_description`)
SELECT e.`destination_id`, 'ar', 'نقل إلى كارغيجاك', 'kargicak-transfer', 'كارغيجاك من المناطق الساحلية الأهدأ في ألانيا، شرق محمودلار. تمنح الفلل والمجمعات السكنية المبنية على المنحدرات الممتدة من سفوح جبال طوروس حتى البحر إطلالات بحرية واسعة وأجواءً هادئة. بعيدة عن الصخب وقريبة في الوقت نفسه من كل ما تقدمه ألانيا ومحمودلار، لذا تحظى كارغيجاك بإقبال مالكي المنازل والضيوف المقيمين لفترات طويلة الباحثين عن الهدوء.

نقدّم خدمة نقل VIP خاصة من المطار إلى فندقك أو فيلتك أو مسكنك في كارغيجاك، مع الاستقبال وسعر ثابت للسيارة الواحدة.', '', '', '' FROM `destination_translations` e JOIN `destinations` d ON d.`id` = e.`destination_id`
WHERE e.`language_code` = 'en' AND e.`slug` = 'kargicak-transfer' ORDER BY (d.`status` = 'published') DESC, d.`id` LIMIT 1
ON DUPLICATE KEY UPDATE `title` = VALUES(`title`), `slug` = VALUES(`slug`), `description` = VALUES(`description`), `content` = VALUES(`content`), `meta_title` = VALUES(`meta_title`), `meta_description` = VALUES(`meta_description`);
INSERT INTO `destination_translations` (`destination_id`, `language_code`, `title`, `slug`, `description`, `content`, `meta_title`, `meta_description`)
SELECT e.`destination_id`, 'ar', 'نقل إلى لارا', 'lara-transfer', 'لارا من أقرب المناطق الشاطئية إلى مطار أنطاليا (AYT): تستغرق المسافة البالغة 12 إلى 15 كم عادةً من 15 إلى 20 دقيقة فقط. تشتهر بشاطئها الرملي الطويل وقربها من مركز المدينة والموضع الذي تنحدر فيه شلالات دودن مباشرة إلى البحر، لذا تناسب لارا من يريد عطلة على الشاطئ والمدينة على مقربة. وتُعد فنادق مثل Lara Barut Collection وDelphin Be Grand وRoyal Seginus من أشهر العناوين في المنطقة.

في رحلة قصيرة كهذه يصنع الاستقبال الفرق. بعد الهبوط ابحث عن اسمك على لوحة الترحيب، حيث سيستقبلك موظفنا ويرافقك إلى سيارتك مجانًا. لا طوابير لسيارات الأجرة ولا مساومة؛ السعر للسيارة الواحدة ومحدد مسبقًا.

توفر جميع سياراتنا إنترنت Wi-Fi مجانيًا ومياهًا باردة، ومعظمها مزوّد بشاشة تلفاز. نتابع رحلتك، لذلك لا يكلفك التأخير شيئًا إضافيًا. تدفع نقدًا في السيارة، والإلغاء مجاني. كما نقدم خدمات النقل إلى مركز المدينة ومراكز التسوق وبين الفنادق.', '<h3>لارا أم كوندو؟ اختيار المنطقة الصحيحة لفندقك</h3>
<p>تقع لارا وكوندو جنبًا إلى جنب، لذا تُعرف فنادق كثيرة في أنطاليا بالاسمين معًا. فالفنادق التي يحمل اسمها كلمة «Lara» مثل Aska Lara وGrand Park Lara وLimak Lara Deluxe تقع فعليًا في منطقة فنادق كوندو شرق لارا. أما لارا نفسها فتعني شاطئ لارا والمنحدرات التي تنحدر منها شلالات دودن إلى البحر وحيَّي غوزل أوبا وشيرينيالي والفنادق والشقق في المدينة حول شارع لارا. إذا كان فندقك في كوندو فاطّلع على صفحة <a href="/ar/transfers/kundu-transfer">النقل إلى كوندو</a>. ومن أي صفحة حجزت فسنوصلك إلى فندقك؛ المهم أن تكتب اسم فندقك بشكل صحيح.</p>

<h3>كم دقيقة من المطار إلى لارا؟</h3>
<p>لارا من أقرب المناطق الساحلية إلى المطار، ولا تختلف مدة الرحلة إلا ببضع دقائق حسب الحي:</p>
<table>
<thead><tr><th>مكان إقامتك</th><th>المسافة من المطار</th><th>متوسط مدة الرحلة</th></tr></thead>
<tbody>
<tr><td>غوزل أوبا ومحيط شاطئ لارا</td><td>~12–15 كم</td><td>15–20 دقيقة</td></tr>
<tr><td>منطقة فنادق كوندو</td><td>~13–18 كم</td><td>20–25 دقيقة</td></tr>
<tr><td>شيرينيالي ومحيط شارع لارا</td><td>~17–19 كم</td><td>20–30 دقيقة</td></tr>
</tbody>
</table>
<p>إذا كنت تقيم في شيرينيالي فاطّلع على صفحة <a href="/ar/transfers/sirinyali-transfer">النقل إلى شيرينيالي</a>، وإذا كنت في كونيالتي غرب المدينة فاطّلع على صفحة <a href="/ar/transfers/konyaalti-transfer">النقل إلى كونيالتي</a> لمعرفة الأسعار.</p>

<h3>كم ضيفًا نقلنا إلى لارا وكوندو؟</h3>
<p>لأن معظم الفنادق المعروفة باسم «لارا» تقع في كوندو، فإن معظم ضيوفنا المتجهين «إلى لارا» يذهبون في الواقع إلى كوندو: في موسم 2026 نقلنا أكثر من 750 ضيفًا إلى فنادق لارا وكوندو في أكثر من 220 رحلة نقل. أما في لارا نفسها فنوصل غالبًا إلى فنادق المدينة مثل Awen Lara وBelmondo Suites.</p>

<h3>النقل إلى أشهر فنادق لارا</h3>
<p>نقدم أيضًا النقل من المطار من الباب إلى الباب إلى الفنادق المعروفة في غوزل أوبا وشيرينيالي: يقع Lara Barut Collection وClub Hotel Sera في غوزل أوبا، وAkra Hotel في شارع لارا بحي شيرينيالي، وFalcon Hotel في شيرينيالي أيضًا. أما المنتجعات الكبيرة مثل Titanic Mardan Palace وDelphin Imperial وConcorde De Luxe Resort فتقع في كوندو، وتجدها في صفحة <a href="/ar/transfers/kundu-transfer">النقل إلى كوندو</a>.</p>

<h3>من لارا إلى المدينة ومراكز التسوق</h3>
<p>أكبر ميزة للإقامة في لارا هي القرب من المدينة. يقع مركز التسوق TerraCity في لارا، ويقع MarkAntalya والبلدة القديمة التاريخية كاليتشي في مركز المدينة، أما Mall of Antalya فقريب من المطار. لمشاهدة المعالم والتسوق اطّلع على <a href="/ar/tours/antalya-old-town-kaleici-tour">جولة البلدة القديمة كاليتشي</a> وجولات التسوق في <a href="/ar/tours/terracity-shopping-tour">TerraCity</a> و<a href="/ar/tours/markantalya-shopping-tour">MarkAntalya</a> و<a href="/ar/tours/mall-of-antalya-shopping-tour">Mall of Antalya</a>.</p>

<h3>أسئلة سريعة عن النقل إلى لارا</h3>
<p><strong>استأجرنا شقة أو منزلًا في لارا وليس فندقًا. هل تأتون إلى العنوان؟</strong><br>نعم. نوصل أيضًا إلى الشقق والفلل والمنازل؛ ما عليك إلا كتابة العنوان الكامل عند الحجز أو إرسال الموقع عبر واتساب.</p>
<p><strong>رحلة عودتي قرابة منتصف الليل أو في ساعات الفجر. هل تستلمون في هذا الوقت؟</strong><br>نعم، نعمل 24 ساعة في اليوم و7 أيام في الأسبوع. لارا قريبة جدًا من المطار، لذا فرحلة العودة قصيرة؛ نحدد موعد الاستلام حسب رحلتك ونبلغك به مسبقًا عبر واتساب.</p>
<p><strong>هل يمكننا الانتقال من لارا إلى فندق في بيليك أو سيدا أو كيمير؟</strong><br>نعم. ننظم النقل من فندق إلى فندق من لارا إلى المناطق السياحية الأخرى؛ ما عليك إلا إرسال التاريخ وأسماء الفنادق عبر واتساب.</p>', '', '' FROM `destination_translations` e JOIN `destinations` d ON d.`id` = e.`destination_id`
WHERE e.`language_code` = 'en' AND e.`slug` = 'lara-transfer' ORDER BY (d.`status` = 'published') DESC, d.`id` LIMIT 1
ON DUPLICATE KEY UPDATE `title` = VALUES(`title`), `slug` = VALUES(`slug`), `description` = VALUES(`description`), `content` = VALUES(`content`), `meta_title` = VALUES(`meta_title`), `meta_description` = VALUES(`meta_description`);
INSERT INTO `destination_translations` (`destination_id`, `language_code`, `title`, `slug`, `description`, `content`, `meta_title`, `meta_description`)
SELECT e.`destination_id`, 'ar', 'نقل إلى كوندو', 'kundu-transfer', 'كوندو هي الشريط السياحي الواقع على شاطئ لارا مباشرة، على بُعد نحو 15 كم فقط من مطار أنطاليا (AYT). تستغرق الرحلة عادةً من 20 إلى 25 دقيقة، ما يجعل كوندو من أسرع رحلات النقل في المنطقة. وتشتهر المنطقة بمنتجعاتها الكبيرة الشاملة كليًا ذات العمارة المميزة المستوحاة من معالم شهيرة، مثل Kremlin Palace وTopkapı Palace وTitanic Beach Lara وDelphin Imperial.

ولأن الرحلة قصيرة جدًا فإن الاستقبال في المطار هو الأهم. بعد الهبوط ابحث ببساطة عن اسمك على لوحة الترحيب، حيث سيستقبلك موظفنا ويرافقك إلى سيارتك مجانًا؛ لا بحث في موقف السيارات ولا طوابير لسيارات الأجرة.

توفر جميع سياراتنا إنترنت Wi-Fi مجانيًا ومياهًا باردة، ومعظمها مزوّد بشاشة تلفاز. الميني فان VIP مثالي للأزواج والعائلات، وسيارات سبرينتر VIP حتى 17 مقعدًا تناسب المجموعات الكبيرة، وسيارة مايباخ لمن يريد راحة إضافية.

نتابع رحلتك، لذلك إذا تأخرت ينتظرك السائق دون أي تكلفة إضافية. تدفع نقدًا في السيارة، والإلغاء مجاني. وفي رحلة العودة نستلمك في الموعد من مكتب استقبال الفندق.', '<h3>من المطار إلى كوندو: من أقصر رحلات النقل</h3>
<p>تقع منطقة فنادق كوندو جنوب المطار، على طول الشاطئ بين لارا ومصب نهر آكسو. من المطار تصل إلى فندقك على طريق طوله نحو 13–18 كم دون المرور بمركز المدينة. عندما تكون حركة المرور خفيفة تستغرق الرحلة 20–25 دقيقة، وفي أوقات الذروة صيفًا قد تصل إلى 30 دقيقة. وبمجرد ركوبك السيارة تكون عادةً في فندقك خلال نصف ساعة.</p>

<h3>فنادق كوندو التي نوصل إليها أكثر</h3>
<p>كوندو من أكثر مناطقنا ازدحامًا: في موسم 2026 نقلنا أكثر من 750 ضيفًا إلى فنادق كوندو في أكثر من 220 رحلة نقل. وكانت الفنادق التي زرناها أكثر من غيرها Aska Lara وDelphin Imperial وDelphin Be Grand وGrand Park Lara وMiracle Resort وRoyal Seginus وSwandor Topkapı Palace وDelphin Palace. يحمل كثير من هذه الفنادق كلمة «Lara» في اسمه، لكنها جميعًا في كوندو. ولا فرق بين أن تحجز من صفحة <a href="/ar/transfers/lara-transfer">النقل إلى لارا</a> أو من صفحة كوندو؛ ما عليك إلا كتابة اسم فندقك.</p>

<h3>النقل إلى أشهر فنادق كوندو</h3>
<p>نوصلك مباشرة من المطار إلى جميع المنتجعات الكبيرة المصطفة على شاطئ كوندو، ومنها Titanic Mardan Palace وConcorde De Luxe Resort وIC Hotels Green Palace وLimak Lara Deluxe وKremlin Palace وRoyal Wings وRoyal Holiday Palace وDelphin Diva وNirvana Cosmopolitan وTrendy Lara وAdalya Elite Lara. ولأن عدة فنادق هنا تحمل أسماء متشابهة (مثل Delphin Imperial وDelphin Palace وDelphin Diva)، يرجى كتابة الاسم الكامل لفندقك عند الحجز.</p>

<h3>نقطة الإنزال والاستلام في المنتجعات الكبيرة</h3>
<p>معظم فنادق كوندو منتجعات كبيرة بمئات الغرف وحدائق واسعة. ينزلك السائق عند المدخل الرئيسي للفندق أمام مكتب الاستقبال. وفي رحلة العودة تكون نقطة اللقاء أيضًا أمام الاستقبال؛ يرجى أن تكون في بهو الفندق مع أمتعتك قبل موعد الاستلام الذي نرسله لك عبر واتساب ببضع دقائق. وإذا كنت تقيم في مبنى منفصل أو فيلا فأخبرنا وسنوجّه السيارة إلى أنسب مدخل.</p>

<h3>أماكن تستحق الزيارة من كوندو</h3>
<p>كوندو قريبة من المواقع التاريخية والمعالم السياحية في أنطاليا. تقع مدينة بيرجي الأثرية شمالًا في آكسو، ومدينة الملاهي The Land of Legends شرقًا في كادرية، وأكواريوم أنطاليا في كونيالتي، وكاليتشي في مركز المدينة. اطّلع على <a href="/ar/tours/perge-aspendos-tour">جولة بيرجي وأسبندوس</a> و<a href="/ar/tours/land-of-legends">جولة أرض الأساطير</a> و<a href="/ar/tours/antalya-aquarium-tour">جولة أكواريوم أنطاليا</a>.</p>

<h3>أسئلة سريعة عن النقل إلى كوندو</h3>
<p><strong>المطار قريب جدًا. هل يمكننا مغادرة الفندق متأخرين لرحلة العودة؟</strong><br>الطريق من كوندو إلى المطار قصير، لكن طوابير تسجيل الوصول والتفتيش الأمني قد تكون طويلة في الموسم. نخطط لموعد استلامك مع مراعاة ذلك، ونرسله إليك عبر واتساب قبل النقل.</p>
<p><strong>هل تنظمون نقل المجموعات لحفلات الزفاف أو المؤتمرات أو الفعاليات؟</strong><br>نعم. تنقل سياراتنا VIP الكبيرة بـ 13 و17 مقعدًا المجموعات من المطار إلى الفندق معًا. وإذا احتجت إلى أكثر من سيارة فأرسل لنا عدد الركاب وتفاصيل الرحلات عبر واتساب وسنعدّ لك خطة.</p>
<p><strong>هل يمكننا الذهاب من كوندو إلى مركز المدينة أو مراكز التسوق؟</strong><br>نعم. نوصلك إلى كاليتشي أو أي عنوان آخر في المدينة. وللتسوق اطّلع أيضًا على جولاتنا إلى <a href="/ar/tours/terracity-shopping-tour">TerraCity</a> و<a href="/ar/tours/markantalya-shopping-tour">MarkAntalya</a> و<a href="/ar/tours/mall-of-antalya-shopping-tour">Mall of Antalya</a>.</p>', '', '' FROM `destination_translations` e JOIN `destinations` d ON d.`id` = e.`destination_id`
WHERE e.`language_code` = 'en' AND e.`slug` = 'kundu-transfer' ORDER BY (d.`status` = 'published') DESC, d.`id` LIMIT 1
ON DUPLICATE KEY UPDATE `title` = VALUES(`title`), `slug` = VALUES(`slug`), `description` = VALUES(`description`), `content` = VALUES(`content`), `meta_title` = VALUES(`meta_title`), `meta_description` = VALUES(`meta_description`);
INSERT INTO `destination_translations` (`destination_id`, `language_code`, `title`, `slug`, `description`, `content`, `meta_title`, `meta_description`)
SELECT e.`destination_id`, 'ar', 'نقل إلى شيرينيالي', 'sirinyali-transfer', 'شيرينيالي حي راقٍ بين مركز مدينة أنطاليا ولارا، يقع على منحدرات صخرية تطل على البحر. تجذب الحدائق الخضراء على قمم المنحدرات والمقاهي والمطاعم المطلة على البحر والفنادق البوتيكية المسافرين الذين يريدون الجمع بين زيارة المدينة ونسيم البحر. وتقع البلدة القديمة التاريخية كاليتشي ومراكز التسوق وشواطئ لارا على مقربة، ما يجعله قاعدة عملية لإقامات العمل والترفيه على حد سواء.

صِل إلى فندقك أو عنوانك في شيرينيالي من مطار أنطاليا بخدمة نقل VIP خاصة، مع استقبال شخصي وسعر ثابت.', '', '', '' FROM `destination_translations` e JOIN `destinations` d ON d.`id` = e.`destination_id`
WHERE e.`language_code` = 'en' AND e.`slug` = 'sirinyali-transfer' ORDER BY (d.`status` = 'published') DESC, d.`id` LIMIT 1
ON DUPLICATE KEY UPDATE `title` = VALUES(`title`), `slug` = VALUES(`slug`), `description` = VALUES(`description`), `content` = VALUES(`content`), `meta_title` = VALUES(`meta_title`), `meta_description` = VALUES(`meta_description`);
INSERT INTO `destination_translations` (`destination_id`, `language_code`, `title`, `slug`, `description`, `content`, `meta_title`, `meta_description`)
SELECT e.`destination_id`, 'ar', 'نقل إلى بلديبي', 'beldibi-transfer', 'بلديبي أول منتجع على الطريق إلى كيمير، ويعكس اسمها موقعها عند سفح جبال طوروس محصورةً بين الجبل والبحر. تشكّل الشواطئ الحصوية والمياه الصافية والقمم الشاهقة خلفها مباشرة منظرًا خلابًا. وفيها أيضًا كهف بلديبي المعروف باكتشافاته من عصور ما قبل التاريخ، كما أن قربها من مدينة أنطاليا وكيمير يسهّل التخطيط للرحلات.

نقدّم خدمة نقل VIP خاصة من المطار إلى فندقك في بلديبي، مع الاستقبال وسعر ثابت للسيارة الواحدة.', '', '', '' FROM `destination_translations` e JOIN `destinations` d ON d.`id` = e.`destination_id`
WHERE e.`language_code` = 'en' AND e.`slug` = 'beldibi-transfer' ORDER BY (d.`status` = 'published') DESC, d.`id` LIMIT 1
ON DUPLICATE KEY UPDATE `title` = VALUES(`title`), `slug` = VALUES(`slug`), `description` = VALUES(`description`), `content` = VALUES(`content`), `meta_title` = VALUES(`meta_title`), `meta_description` = VALUES(`meta_description`);
INSERT INTO `destination_translations` (`destination_id`, `language_code`, `title`, `slug`, `description`, `content`, `meta_title`, `meta_description`)
SELECT e.`destination_id`, 'ar', 'نقل إلى غوينوك', 'goynuk-transfer', 'غوينوك قرية سياحية تحيط بها غابات الصنوبر بين بلديبي وكيمير. أبرز معالمها الطبيعية وادي غوينوك الشهير بالمشي ورياضة الكانيونينغ: بمياهه شديدة البرودة وبرك الصخور ومسارات الغابة، هو المكان المفضل لعشاق الطبيعة. وتجعل المنتجعات المطلة على الشاطئ وقرب مركز كيمير من غوينوك مكانًا مثاليًا لعطلة تجمع بين البحر والطبيعة.

صِل إلى فندقك في غوينوك من مطار أنطاليا بخدمة نقل VIP خاصة، مع استقبال شخصي وسعر ثابت للسيارة الواحدة.', '', '', '' FROM `destination_translations` e JOIN `destinations` d ON d.`id` = e.`destination_id`
WHERE e.`language_code` = 'en' AND e.`slug` = 'goynuk-transfer' ORDER BY (d.`status` = 'published') DESC, d.`id` LIMIT 1
ON DUPLICATE KEY UPDATE `title` = VALUES(`title`), `slug` = VALUES(`slug`), `description` = VALUES(`description`), `content` = VALUES(`content`), `meta_title` = VALUES(`meta_title`), `meta_description` = VALUES(`meta_description`);
INSERT INTO `destination_translations` (`destination_id`, `language_code`, `title`, `slug`, `description`, `content`, `meta_title`, `meta_description`)
SELECT e.`destination_id`, 'ar', 'نقل إلى كيمير', 'kemer-transfer', 'تقع كيمير على بُعد نحو 55 إلى 60 كم جنوب غرب مطار أنطاليا (AYT)، وتستغرق الرحلة عادةً من 50 إلى 60 دقيقة. بعد كونيالتي يسير الطريق على طريق ساحلي خلاب وعبر أنفاق بين جبال طوروس والبحر. وحيث تلتقي غابات الصنوبر بالماء، تجمع كيمير بين الطبيعة والشاطئ بمرساها وشاطئ مونلايت بارك وتلفريك أوليمبوس إلى قمة جبل تاهتالي ومدينة فاسيليس الأثرية القريبة. وتُعد فنادق مثل Club Med Palmiye وAkra Kemer من العناوين المعروفة في المنطقة.

يعرف سائقونا ذوو الخبرة طريق الجبل والساحل المتعرج جيدًا، لرحلة سلسة وآمنة. توفر جميع سياراتنا إنترنت Wi-Fi مجانيًا ومياهًا باردة، ومعظمها مزوّد بشاشة تلفاز.

بعد الهبوط ابحث عن اسمك على لوحة الترحيب، حيث سيستقبلك موظفنا ويرافقك إلى سيارتك مجانًا. نتابع رحلتك، لذلك لا يكلفك التأخير شيئًا إضافيًا. تدفع نقدًا في السيارة، والإلغاء مجاني. هل تقيم في بلديبي أو غوينوك أو كيريش أو تشاميوفا أو تكيروفا؟ اطّلع على صفحات النقل الخاصة بهذه المنتجعات.', '<h3>كم تستغرق الرحلة من المطار إلى كيمير؟</h3>
<p>يلتف الطريق إلى كيمير حول مدينة أنطاليا، لذا فحركة المرور هي التي تحدد مدة الرحلة. في يوليو وأغسطس، خاصة حول الظهيرة وفي أيام تبديل النزلاء في الفنادق، قد يكون المقطع المار بكونيالتي بطيئًا؛ أما ليلًا وفي الصباح الباكر فيكون الطريق عادةً خاليًا. وتمتد المنتجعات التابعة لكيمير من بلديبي شمالًا إلى تكيروفا جنوبًا:</p>
<table>
<thead><tr><th>مكان إقامتك</th><th>المسافة من المطار</th><th>متوسط مدة الرحلة</th></tr></thead>
<tbody>
<tr><td>بلديبي</td><td>~45 كم</td><td>40–50 دقيقة</td></tr>
<tr><td>غوينوك</td><td>~50–54 كم</td><td>45–55 دقيقة</td></tr>
<tr><td>مدينة كيمير</td><td>~55–63 كم</td><td>50–60 دقيقة</td></tr>
<tr><td>كيريش وتشاميوفا</td><td>~65–68 كم</td><td>ساعة – ساعة و10 دقائق</td></tr>
<tr><td>تكيروفا</td><td>~75–77 كم</td><td>ساعة و10 دقائق – ساعة و20 دقيقة</td></tr>
</tbody>
</table>
<p>إذا كان فندقك خارج مدينة كيمير فيمكنك معرفة سعر تلك المنطقة في صفحتها الخاصة: النقل إلى <a href="/ar/transfers/beldibi-transfer">بلديبي</a> و<a href="/ar/transfers/goynuk-transfer">غوينوك</a> و<a href="/ar/transfers/kiris-transfer">كيريش</a> و<a href="/ar/transfers/camyuva-transfer">تشاميوفا</a> و<a href="/ar/transfers/tekirova-transfer">تكيروفا</a>.</p>

<h3>فنادق كيمير التي نوصل إليها</h3>
<p>في موسم 2026 نقلنا أكثر من 150 ضيفًا إلى كيمير. وإلى جانب الفنادق في مدينة كيمير، تُعد Özkaymak Marina وOrange County Kemer وGravel Select وCrystal Aura وRixos Sungate وMeder Resort من العناوين التي نزورها أكثر. تنتشر فنادق كيمير على جانبي الطريق الساحلي وعلى سفوح الجبال، لذا فإن كتابة الاسم الكامل لفندقك عند الحجز تساعد السائق على إيجاد المدخل الصحيح.</p>

<h3>النقل إلى أشهر فنادق كيمير</h3>
<p>من بلديبي إلى تكيروفا نقدم النقل من الباب إلى الباب إلى أشهر فنادق كيمير، مثل Rixos Premium Tekirova وMaxx Royal Kemer وNirvana Dolce Vita (سابقًا Amara Dolce Vita) وAkra Kemer وClub Med Palmiye وLimak Limra وCrystal De Luxe وSealife Kemer Resort. وإذا غيّر فندقك اسمه مؤخرًا فأضف الاسم القديم أيضًا في ملاحظة الحجز.</p>

<h3>معالم تستحق المشاهدة حول كيمير</h3>
<p>المنطقة المحيطة بكيمير رائعة لمحبي الطبيعة والمشي: وادي غوينوك وإيكوبارك في تكيروفا ومدينة أوليمبوس الأثرية وشاطئ تشيرالي جنوبًا أماكن يزورها ضيوفنا كثيرًا. وتأخذك رحلات القوارب من ميناء كيمير إلى الخلجان على طول الساحل.</p>

<h3>أسئلة سريعة عن النقل إلى كيمير</h3>
<p><strong>هل يمكنني الوصول من المطار إلى كيمير بالمواصلات العامة؟</strong><br>يمكنك ذلك، لكن عادةً تحتاج إلى التبديل: أولًا من المطار إلى محطة حافلات أنطاليا، ثم إلى حافلة صغيرة متجهة إلى كيمير. ومع الأمتعة قد يستغرق ذلك حتى ساعتين. أما مع النقل الخاص فتنتقل من الباب إلى الباب دون تبديل في نحو ساعة.</p>
<p><strong>متى يجب أن نغادر كيمير لرحلة العودة؟</strong><br>يمر طريق كيمير بحركة المدينة، لذا عند تحديد موعد استلامك ننظر إلى وقت اليوم والموسم إلى جانب موعد رحلتك. ونرسل لك موعد الاستلام الدقيق عبر واتساب قبل النقل.</p>
<p><strong>هل يمكنكم إيصالنا إلى المرسى أو إلى منزل مستأجر بدلًا من فندق؟</strong><br>نعم. نوصل أيضًا إلى مرسى كيمير والفلل والشقق وغيرها من العناوين. ما عليك إلا كتابة العنوان عند الحجز أو إرسال الموقع عبر واتساب.</p>', '', '' FROM `destination_translations` e JOIN `destinations` d ON d.`id` = e.`destination_id`
WHERE e.`language_code` = 'en' AND e.`slug` = 'kemer-transfer' ORDER BY (d.`status` = 'published') DESC, d.`id` LIMIT 1
ON DUPLICATE KEY UPDATE `title` = VALUES(`title`), `slug` = VALUES(`slug`), `description` = VALUES(`description`), `content` = VALUES(`content`), `meta_title` = VALUES(`meta_title`), `meta_description` = VALUES(`meta_description`);
INSERT INTO `destination_translations` (`destination_id`, `language_code`, `title`, `slug`, `description`, `content`, `meta_title`, `meta_description`)
SELECT e.`destination_id`, 'ar', 'نقل إلى كيريش', 'kiris-transfer', 'كيريش منطقة سياحية هادئة جنوب مركز كيمير مباشرة، حيث تمتد غابات الصنوبر حتى البحر. توفر المياه الصافية والشواطئ المختلطة بين الحصى والرمل والمنتجعات ذات الحدائق الواسعة عطلة هادئة وسط الطبيعة. ولا يبعد مرسى كيمير وسوقها وحياتها الليلية سوى دقائق، كما أن تلفريك أوليمبوس ومدينة فاسيليس الأثرية قريبان بما يكفي لرحلات يومية.

نقدّم خدمة نقل VIP خاصة من المطار إلى فندقك في كيريش، مع الاستقبال وسعر ثابت للسيارة الواحدة.', '', '', '' FROM `destination_translations` e JOIN `destinations` d ON d.`id` = e.`destination_id`
WHERE e.`language_code` = 'en' AND e.`slug` = 'kiris-transfer' ORDER BY (d.`status` = 'published') DESC, d.`id` LIMIT 1
ON DUPLICATE KEY UPDATE `title` = VALUES(`title`), `slug` = VALUES(`slug`), `description` = VALUES(`description`), `content` = VALUES(`content`), `meta_title` = VALUES(`meta_title`), `meta_description` = VALUES(`meta_description`);
INSERT INTO `destination_translations` (`destination_id`, `language_code`, `title`, `slug`, `description`, `content`, `meta_title`, `meta_description`)
SELECT e.`destination_id`, 'ar', 'نقل إلى تشاميوفا', 'camyuva-transfer', 'تشاميوفا قرية سياحية ساحرة جنوب كيمير، بين كيريش وتكيروفا. وكما يوحي اسمها الذي يعني تقريبًا «عشّ الصنوبر»، تحتضنها غابات الصنوبر، وتمنحها شواطئها الهادئة وبساتين الحمضيات وأزقة القرية أجواءً طبيعية. وتجعل سهولة الوصول إلى مركز كيمير وتنوع الإقامة من بيوت الضيافة العائلية إلى المنتجعات الكبيرة تشاميوفا مناسبة لمختلف المسافرين.

صِل إلى فندقك في تشاميوفا من مطار أنطاليا بخدمة نقل VIP خاصة، مع استقبال شخصي وسعر ثابت.', '', '', '' FROM `destination_translations` e JOIN `destinations` d ON d.`id` = e.`destination_id`
WHERE e.`language_code` = 'en' AND e.`slug` = 'camyuva-transfer' ORDER BY (d.`status` = 'published') DESC, d.`id` LIMIT 1
ON DUPLICATE KEY UPDATE `title` = VALUES(`title`), `slug` = VALUES(`slug`), `description` = VALUES(`description`), `content` = VALUES(`content`), `meta_title` = VALUES(`meta_title`), `meta_description` = VALUES(`meta_description`);
INSERT INTO `destination_translations` (`destination_id`, `language_code`, `title`, `slug`, `description`, `content`, `meta_title`, `meta_description`)
SELECT e.`destination_id`, 'ar', 'نقل إلى تكيروفا', 'tekirova-transfer', 'تقع تكيروفا في الطرف الجنوبي من منطقة كيمير داخل حديقة أوليمبوس بي داغلاري الوطنية، وتشتهر بجمالها الطبيعي. ومن أبرز معالمها مدينة فاسيليس الأثرية الساحلية بين غابات الصنوبر، وتلفريك أوليمبوس إلى قمة جبل تاهتالي على ارتفاع 2365 مترًا، وحديقة إيكوبارك المعروفة بمجموعة الزواحف. وتجذب الخلجان الصافية والمنتجعات الكبيرة المسافرين الذين يريدون البحر والطبيعة معًا.

نقدّم خدمة نقل VIP خاصة من المطار إلى فندقك في تكيروفا، مع الاستقبال وسعر ثابت للسيارة الواحدة.', '', '', '' FROM `destination_translations` e JOIN `destinations` d ON d.`id` = e.`destination_id`
WHERE e.`language_code` = 'en' AND e.`slug` = 'tekirova-transfer' ORDER BY (d.`status` = 'published') DESC, d.`id` LIMIT 1
ON DUPLICATE KEY UPDATE `title` = VALUES(`title`), `slug` = VALUES(`slug`), `description` = VALUES(`description`), `content` = VALUES(`content`), `meta_title` = VALUES(`meta_title`), `meta_description` = VALUES(`meta_description`);
INSERT INTO `destination_translations` (`destination_id`, `language_code`, `title`, `slug`, `description`, `content`, `meta_title`, `meta_description`)
SELECT e.`destination_id`, 'ar', 'نقل إلى كونيالتي', 'konyaalti-transfer', 'كونيالتي هو شاطئ مدينة أنطاليا في الجهة الغربية منها، ويشتهر بساحله الحصوي الطويل على خلفية جبال طوروس. وتجعله حديقة الشاطئ (Beach Park) على الواجهة البحرية ومسارات الدراجات والمشي وأكواريوم أنطاليا ومتحف أنطاليا جذابًا لعطلة الشاطئ وزيارة المدينة معًا. ومن مزاياه الإضافية إطلالات الخليج من تلفريك تونكتيبي وقربه من مركز المدينة.

صِل إلى فندقك أو عنوانك في كونيالتي من مطار أنطاليا بخدمة نقل VIP خاصة، مع استقبال شخصي وسعر ثابت للسيارة الواحدة.', '', '', '' FROM `destination_translations` e JOIN `destinations` d ON d.`id` = e.`destination_id`
WHERE e.`language_code` = 'en' AND e.`slug` = 'konyaalti-transfer' ORDER BY (d.`status` = 'published') DESC, d.`id` LIMIT 1
ON DUPLICATE KEY UPDATE `title` = VALUES(`title`), `slug` = VALUES(`slug`), `description` = VALUES(`description`), `content` = VALUES(`content`), `meta_title` = VALUES(`meta_title`), `meta_description` = VALUES(`meta_description`);
INSERT INTO `destination_translations` (`destination_id`, `language_code`, `title`, `slug`, `description`, `content`, `meta_title`, `meta_description`)
SELECT e.`destination_id`, 'ar', 'نقل إلى فتحية', 'fethiye-transfer', 'تقع فتحية غرب أنطاليا في ولاية موغلا، وتُعرف بأنها من أجمل أجزاء الساحل التركي. تجعل بحيرة أولودينيز الشهيرة عالميًا، والطيران المظلي من جبل باباداغ، وقرية كاياكوي الحجرية المهجورة، ووادي ساكليكنت فتحية مكانًا مميزًا حقًا. ومن أبرز التجارب أيضًا رحلات القوارب حول خلجانها والمشي على الطريق الليكي.

نقدّم خدمة نقل VIP خاصة من مطار أنطاليا إلى فندقك في فتحية أو أولودينيز أو هيسارونو أو تشاليش، مع الاستقبال وسعر ثابت للسيارة الواحدة وسيارات مريحة للرحلة الأطول.', '', '', '' FROM `destination_translations` e JOIN `destinations` d ON d.`id` = e.`destination_id`
WHERE e.`language_code` = 'en' AND e.`slug` = 'fethiye-transfer' ORDER BY (d.`status` = 'published') DESC, d.`id` LIMIT 1
ON DUPLICATE KEY UPDATE `title` = VALUES(`title`), `slug` = VALUES(`slug`), `description` = VALUES(`description`), `content` = VALUES(`content`), `meta_title` = VALUES(`meta_title`), `meta_description` = VALUES(`meta_description`);

-- 4) Turlar (İngilizce adresle eşlenir)
INSERT INTO `tour_translations` (`tour_id`, `language_code`, `title`, `slug`, `description`, `meta_title`, `meta_description`)
SELECT e.`tour_id`, 'ar', 'جولة أرض الأساطير (Land of Legends)', 'land-of-legends', 'تُعد The Land of Legends في بيليك من أكبر منتجعات الترفيه العائلي في تركيا؛ مدينة ملاهٍ وحديقة مائية وشارع للتسوق وعروض مسائية في مكان واحد.

اقضِ يومك على الأفعوانيات وفي مناطق الأطفال، أو في الحديقة المائية بأكثر من 40 زلاجة ومسبح أمواج. ويُعد شارع التسوق (Shopping Avenue)، المجاني الدخول، ملتقى المساء بمتاجره ومقاهيه ومطاعمه.

بعد حلول الظلام شاهد موكب القوارب الموسيقي (Boat Parade) على طول القناة وعروض المياه والأضواء. نستلمك من فندقك بسيارتنا الخاصة ونعيدك في نهاية اليوم.', 'جولة أرض الأساطير | مدينة الملاهي في بيليك والعرض الليلي', 'جولة The Land of Legends في بيليك: مدينة الملاهي والحديقة المائية وشارع التسوق وعرض موكب القوارب المسائي. استلام خاص من الفندق؛ احجز عبر واتساب.' FROM `tour_translations` e JOIN `tours` x ON x.`id` = e.`tour_id`
WHERE e.`language_code` = 'en' AND e.`slug` = 'land-of-legends' ORDER BY (x.`status` = 'published') DESC, x.`id` LIMIT 1
ON DUPLICATE KEY UPDATE `title` = VALUES(`title`), `slug` = VALUES(`slug`), `description` = VALUES(`description`), `meta_title` = VALUES(`meta_title`), `meta_description` = VALUES(`meta_description`);
INSERT INTO `tour_translations` (`tour_id`, `language_code`, `title`, `slug`, `description`, `meta_title`, `meta_description`)
SELECT e.`tour_id`, 'ar', 'جولة سفاري بالباغي', 'buggy-safari-tour', 'رحلة مليئة بالأدرينالين بسيارات الباغي عبر طرق الغابات والمسارات الترابية وبرك الطين عند سفح جبال طوروس؛ مغامرة مليئة بالغبار والرذاذ وسط الطبيعة.

تقود ضمن قافلة يتقدمها مرشد، مع توقفات للتصوير عند نقاط مطلة خلابة على طول الطريق.

ارتدِ ملابس مريحة لا تمانع اتساخها وحذاءً مغلقًا. لا تناسب الحوامل أو من يعانون مشكلات في الظهر أو الرقبة. استلام وإعادة خاصان من فندقك وإليه.', 'جولة سفاري بالباغي | مغامرة على الطرق الوعرة في جبال طوروس', 'سفاري بالباغي على مسارات الغابات والطرق الترابية عند سفح جبال طوروس: غبار وطين وأدرينالين. استلام خاص من الفندق؛ احجز عبر واتساب.' FROM `tour_translations` e JOIN `tours` x ON x.`id` = e.`tour_id`
WHERE e.`language_code` = 'en' AND e.`slug` = 'buggy-safari-tour' ORDER BY (x.`status` = 'published') DESC, x.`id` LIMIT 1
ON DUPLICATE KEY UPDATE `title` = VALUES(`title`), `slug` = VALUES(`slug`), `description` = VALUES(`description`), `meta_title` = VALUES(`meta_title`), `meta_description` = VALUES(`meta_description`);
INSERT INTO `tour_translations` (`tour_id`, `language_code`, `title`, `slug`, `description`, `meta_title`, `meta_description`)
SELECT e.`tour_id`, 'ar', 'رحلة القارب في مانافغات', 'manavgat-boat-trip', 'رحلة قارب مريحة على ضفاف نهر مانافغات الخضراء حتى النقطة التي يلتقي فيها النهر بالبحر المتوسط؛ يوم سهل ومناسب للعائلات.

هناك توقف للسباحة على الشاطئ عند مصب النهر حيث تختلط المياه العذبة بالمالحة. ويُختتم اليوم بالتسوق ووقت حر في سوق مانافغات.

استلام وإعادة خاصان من فندقك وإليه؛ ما عليك إلا إرسال التاريخ عبر واتساب.', 'رحلة القارب في مانافغات | نزهة نهرية وسباحة وسوق', 'رحلة بالقارب على نهر مانافغات حتى البحر، مع توقف للسباحة عند مصب النهر ووقت حر في سوق مانافغات. استلام خاص من الفندق؛ احجز عبر واتساب.' FROM `tour_translations` e JOIN `tours` x ON x.`id` = e.`tour_id`
WHERE e.`language_code` = 'en' AND e.`slug` = 'manavgat-boat-trip' ORDER BY (x.`status` = 'published') DESC, x.`id` LIMIT 1
ON DUPLICATE KEY UPDATE `title` = VALUES(`title`), `slug` = VALUES(`slug`), `description` = VALUES(`description`), `meta_title` = VALUES(`meta_title`), `meta_description` = VALUES(`meta_description`);
INSERT INTO `tour_translations` (`tour_id`, `language_code`, `title`, `slug`, `description`, `meta_title`, `meta_description`)
SELECT e.`tour_id`, 'ar', 'جولة اليخت الخاص', 'private-yacht-tour', 'اقضِ يومك في خلجان البحر المتوسط الفيروزية على يخت محجوز لك ولأحبائك فقط. يُخطَّط المسار والمدة والتوقفات بالكامل حسب رغباتك.

توقفات للسباحة في خلجان هادئة، واستلقاء تحت الشمس على سطح اليخت، ومشاهد الغروب؛ وهو أيضًا خيار مثالي لأعياد الميلاد وطلبات الزواج والذكريات السنوية والاحتفالات العائلية.

أرسل لنا عدد أفراد مجموعتك والتاريخ وأفكارك عبر واتساب وسنختار معًا اليخت والمسار المناسبين. ويكون انتقالك من الفندق إلى الرصيف بسيارتنا الخاصة.', 'جولة اليخت الخاص | رحلة بحرية خاصة في أنطاليا وسيدا', 'يخت لمجموعتك فقط: توقفات للسباحة في خلجان المتوسط ومشاهد الغروب، بمسار ومدة تناسبك. مثالي للاحتفالات. احجز عبر واتساب.' FROM `tour_translations` e JOIN `tours` x ON x.`id` = e.`tour_id`
WHERE e.`language_code` = 'en' AND e.`slug` = 'private-yacht-tour' ORDER BY (x.`status` = 'published') DESC, x.`id` LIMIT 1
ON DUPLICATE KEY UPDATE `title` = VALUES(`title`), `slug` = VALUES(`slug`), `description` = VALUES(`description`), `meta_title` = VALUES(`meta_title`), `meta_description` = VALUES(`meta_description`);
INSERT INTO `tour_translations` (`tour_id`, `language_code`, `title`, `slug`, `description`, `meta_title`, `meta_description`)
SELECT e.`tour_id`, 'ar', 'جولة البلدة القديمة في أنطاليا (كاليتشي)', 'antalya-old-town-kaleici-tour', 'رحلة عبر الزمن في كاليتشي، القلب التاريخي لأنطاليا، من العهد الروماني إلى العهدين السلجوقي والعثماني. أزقة حجرية ضيقة، وبيوت عثمانية بشرفات خشبية، وأسوار مدينة تطل على البحر.

ومن أبرز المعالم بوابة هادريان التي شُيّدت عام 130م احتفاءً بزيارة الإمبراطور هادريان، والمئذنة المضلّعة (يفلي منارة) السلجوقية من القرن الثالث عشر رمز المدينة، والمئذنة المكسورة، وبرج الساعة، وبرج هيدرليك على حافة المنحدرات.

وتنتهي الجولة بإطلالات على الميناء التاريخي حيث ترسو اليخوت. استلام وإعادة خاصان من فندقك وإليه.', 'جولة البلدة القديمة في أنطاليا | كاليتشي وبوابة هادريان', 'بلدة كاليتشي القديمة: بوابة هادريان والمئذنة المضلّعة وبرج هيدرليك وميناء أنطاليا التاريخي. استلام خاص من الفندق؛ احجز عبر واتساب.' FROM `tour_translations` e JOIN `tours` x ON x.`id` = e.`tour_id`
WHERE e.`language_code` = 'en' AND e.`slug` = 'antalya-old-town-kaleici-tour' ORDER BY (x.`status` = 'published') DESC, x.`id` LIMIT 1
ON DUPLICATE KEY UPDATE `title` = VALUES(`title`), `slug` = VALUES(`slug`), `description` = VALUES(`description`), `meta_title` = VALUES(`meta_title`), `meta_description` = VALUES(`meta_description`);
INSERT INTO `tour_translations` (`tour_id`, `language_code`, `title`, `slug`, `description`, `meta_title`, `meta_description`)
SELECT e.`tour_id`, 'ar', 'جولة أكواريوم أنطاليا', 'antalya-aquarium-tour', 'يضم أكواريوم أنطاليا في كونيالتي أحد أطول أنفاق الأكواريوم في العالم بطول 131 مترًا، حيث تسبح الكائنات البحرية من المتوسط إلى المحيطات فوق رأسك مباشرة.

وإلى جانب الأحواض ذات الطابع الخاص، يضم المجمع نفسه عالم الثلج (Snow World) حيث يمكنك اللعب بالثلج الحقيقي في درجات حرارة تحت الصفر، وحديقة WildPark بزواحفها؛ وتتطلب هذه الأقسام تذاكر منفصلة.

خيار رائع للعائلات التي لديها أطفال وللأيام شديدة الحر أو الممطرة. استلام وإعادة خاصان من فندقك وإليه.', 'جولة أكواريوم أنطاليا | نفق بطول 131 م وعالم الثلج', 'أكواريوم أنطاليا: نفق الأكواريوم بطول 131 م وعالم الثلج وWildPark. مثالي للعائلات والأيام الحارة. استلام خاص من الفندق؛ احجز عبر واتساب.' FROM `tour_translations` e JOIN `tours` x ON x.`id` = e.`tour_id`
WHERE e.`language_code` = 'en' AND e.`slug` = 'antalya-aquarium-tour' ORDER BY (x.`status` = 'published') DESC, x.`id` LIMIT 1
ON DUPLICATE KEY UPDATE `title` = VALUES(`title`), `slug` = VALUES(`slug`), `description` = VALUES(`description`), `meta_title` = VALUES(`meta_title`), `meta_description` = VALUES(`meta_description`);
INSERT INTO `tour_translations` (`tour_id`, `language_code`, `title`, `slug`, `description`, `meta_title`, `meta_description`)
SELECT e.`tour_id`, 'ar', 'جولة مدينتي بيرجي وأسبندوس الأثريتين', 'perge-aspendos-tour', 'اكتشف مدينتين أثريتين عظيمتين من بامفيليا في يوم واحد: شوارع بيرجي ذات الأعمدة، وأسبندوس التي تضم أحد أفضل المسارح الرومانية المحفوظة في العالم.

في بيرجي تدخل من البوابة الهلنستية ذات الأبراج المستديرة من القرن الثالث قبل الميلاد، وتسير في الشارع ذي الأعمدة الذي تجري في وسطه قناة مياه، مرورًا بالحمامات والأغورا وأحد أفضل الملاعب الأثرية المحفوظة.

بُني مسرح أسبندوس على يد المعماري زينون في عهد ماركوس أوريليوس (القرن الثاني الميلادي). وبفضل صوتياته الرائعة لا يزال يستضيف الحفلات والمهرجانات حتى اليوم. استلام وإعادة خاصان من فندقك وإليه.', 'جولة بيرجي وأسبندوس | مدن أثرية ومسرح روماني', 'شارع بيرجي ذو الأعمدة وملعبها، والمسرح الروماني في أسبندوس من القرن الثاني، في يوم واحد. استلام خاص من الفندق؛ احجز عبر واتساب.' FROM `tour_translations` e JOIN `tours` x ON x.`id` = e.`tour_id`
WHERE e.`language_code` = 'en' AND e.`slug` = 'perge-aspendos-tour' ORDER BY (x.`status` = 'published') DESC, x.`id` LIMIT 1
ON DUPLICATE KEY UPDATE `title` = VALUES(`title`), `slug` = VALUES(`slug`), `description` = VALUES(`description`), `meta_title` = VALUES(`meta_title`), `meta_description` = VALUES(`meta_description`);
INSERT INTO `tour_translations` (`tour_id`, `language_code`, `title`, `slug`, `description`, `meta_title`, `meta_description`)
SELECT e.`tour_id`, 'ar', 'جولة التجديف في وادي كوبرولو', 'koprulu-canyon-rafting-tour', 'نحو 14 كم من التجديف (الرافتينغ) في مياه نهر كوبروتشاي الباردة الصافية داخل حديقة وادي كوبرولو الوطنية؛ إثارة وطبيعة معًا في الوديان الخضراء لجبال طوروس.

المسار معتدل عمومًا ومناسب للمبتدئين والعائلات. يتم التجديف بسترات النجاة والخوذات بقيادة مرشدين ذوي خبرة، وسترى في الوادي أيضًا جسر أولوك التاريخي من العهد الروماني.

توقّع أن تبتل: أحضر ملابس سباحة ومنشفة وملابس إضافية. استلام وإعادة خاصان من فندقك وإليه.', 'جولة التجديف في وادي كوبرولو | 14 كم على نهر كوبروتشاي', 'نحو 14 كم من التجديف على نهر كوبروتشاي في حديقة وادي كوبرولو الوطنية، مناسب للمبتدئين والعائلات. استلام خاص من الفندق؛ احجز عبر واتساب.' FROM `tour_translations` e JOIN `tours` x ON x.`id` = e.`tour_id`
WHERE e.`language_code` = 'en' AND e.`slug` = 'koprulu-canyon-rafting-tour' ORDER BY (x.`status` = 'published') DESC, x.`id` LIMIT 1
ON DUPLICATE KEY UPDATE `title` = VALUES(`title`), `slug` = VALUES(`slug`), `description` = VALUES(`description`), `meta_title` = VALUES(`meta_title`), `meta_description` = VALUES(`meta_description`);
INSERT INTO `tour_translations` (`tour_id`, `language_code`, `title`, `slug`, `description`, `meta_title`, `meta_description`)
SELECT e.`tour_id`, 'ar', 'جولة التسوق في Mall of Antalya', 'mall-of-antalya-shopping-tour', 'يقع Mall of Antalya مقابل مطار أنطاليا مباشرة، وهو من أكبر مراكز التسوق والترفيه في المدينة؛ علامات تجارية تركية وعالمية ومطاعم وسينما تحت سقف واحد.

افتُتح عام 2017، ويقدم الأزياء والأحذية ومستحضرات التجميل والإلكترونيات، إضافة إلى أحد أكبر مجمعات السينما على ساحل المتوسط ومنطقة ألعاب داخلية كبيرة للأطفال. وبجواره يقدم Deepo Outlet أيضًا علامات تجارية بأسعار مخفضة.

نستلمك من فندقك بسيارتنا الخاصة ونعيدك بعد التسوق. ولأنه بجوار المطار مباشرة، يمكن التخطيط له أيضًا كمحطة تسوق في يوم مغادرتك قبل رحلتك.', 'جولة التسوق في Mall of Antalya | مركز تسوق مقابل المطار', 'Mall of Antalya مقابل مطار أنطاليا: علامات تجارية كثيرة وسينما ومطاعم وDeepo Outlet بجواره. استلام خاص من الفندق؛ احجز عبر واتساب.' FROM `tour_translations` e JOIN `tours` x ON x.`id` = e.`tour_id`
WHERE e.`language_code` = 'en' AND e.`slug` = 'mall-of-antalya-shopping-tour' ORDER BY (x.`status` = 'published') DESC, x.`id` LIMIT 1
ON DUPLICATE KEY UPDATE `title` = VALUES(`title`), `slug` = VALUES(`slug`), `description` = VALUES(`description`), `meta_title` = VALUES(`meta_title`), `meta_description` = VALUES(`meta_description`);
INSERT INTO `tour_translations` (`tour_id`, `language_code`, `title`, `slug`, `description`, `meta_title`, `meta_description`)
SELECT e.`tour_id`, 'ar', 'جولة التسوق في MarkAntalya', 'markantalya-shopping-tour', 'يقع MarkAntalya في مركز المدينة، وهو من أشهر مراكز التسوق في أنطاليا؛ علامات أزياء عالمية ومطاعم ومقاهٍ وسينما ليوم سهل في المدينة.

افتُتح عام 2013، ويضم متاجر كثيرة من الملابس والأحذية إلى الإلكترونيات، إضافة إلى شرفات وأماكن لتناول الطعام. ولأنه على مسافة قريبة سيرًا من كاليتشي، يمكن الجمع بينه وبين زيارة البلدة القديمة في اليوم نفسه.

نستلمك من فندقك بسيارتنا الخاصة ونعيدك بعد التسوق. راسلنا عبر واتساب للجمع بينها وبين جولة البلدة القديمة في أنطاليا (كاليتشي).', 'جولة التسوق في MarkAntalya | مركز تسوق في قلب أنطاليا', 'MarkAntalya في مركز مدينة أنطاليا: علامات أزياء ومطاعم وسينما، على مسافة قريبة سيرًا من كاليتشي. استلام خاص من الفندق؛ احجز عبر واتساب.' FROM `tour_translations` e JOIN `tours` x ON x.`id` = e.`tour_id`
WHERE e.`language_code` = 'en' AND e.`slug` = 'markantalya-shopping-tour' ORDER BY (x.`status` = 'published') DESC, x.`id` LIMIT 1
ON DUPLICATE KEY UPDATE `title` = VALUES(`title`), `slug` = VALUES(`slug`), `description` = VALUES(`description`), `meta_title` = VALUES(`meta_title`), `meta_description` = VALUES(`meta_description`);
INSERT INTO `tour_translations` (`tour_id`, `language_code`, `title`, `slug`, `description`, `meta_title`, `meta_description`)
SELECT e.`tour_id`, 'ar', 'جولة التسوق في TerraCity', 'terracity-shopping-tour', 'يقع TerraCity على طريق لارا، وهو من أرقى مراكز التسوق في أنطاليا ويشتهر بعلاماته التجارية العالمية، في موقع مناسب بين مركز المدينة وشواطئ لارا.

يضم أكثر من 150 متجرًا ومطاعم ومقاهٍ وسينما، ويحظى بشعبية خاصة في الأزياء والأحذية والإكسسوارات.

نستلمك من فندقك بسيارتنا الخاصة ونعيدك بعد التسوق. ويقع المركز قريبًا من فنادق منطقة لارا.', 'جولة التسوق في TerraCity | علامات تجارية عالمية في لارا', 'TerraCity على طريق لارا: أكثر من 150 متجرًا وعلامات تجارية عالمية ومطاعم وسينما. استلام خاص من الفندق؛ احجز عبر واتساب.' FROM `tour_translations` e JOIN `tours` x ON x.`id` = e.`tour_id`
WHERE e.`language_code` = 'en' AND e.`slug` = 'terracity-shopping-tour' ORDER BY (x.`status` = 'published') DESC, x.`id` LIMIT 1
ON DUPLICATE KEY UPDATE `title` = VALUES(`title`), `slug` = VALUES(`slug`), `description` = VALUES(`description`), `meta_title` = VALUES(`meta_title`), `meta_description` = VALUES(`meta_description`);

-- 5) Sayfalar (Hakkımızda, Gizlilik / KVKK, Ücretsiz iptal)
INSERT INTO `page_translations` (`page_id`, `language_code`, `title`, `slug`, `content`, `excerpt`, `meta_title`, `meta_description`)
SELECT e.`page_id`, 'ar', 'من نحن', 'about-us', '<h2>من هي SunLine VIP Transfer؟</h2>
<p>SunLine VIP Transfer شركة مقرها أنطاليا تقدم خدمات نقل VIP خاصة بين مطار أنطاليا (AYT) والفنادق والمنتجعات في المنطقة، ومنها سيدا وبيليك وألانيا وكيمير ولارا وكوندو. يقع مكتبنا في سيدا (مانافغات)، واسم شركتنا المسجل Manavgat Mes Turizm Ticaret Limited Şirketi.</p>
<p>هدفنا بسيط: أن تكون رحلتك من لحظة الهبوط حتى باب فندقك هادئة وآمنة وشفافة. كل رحلة نقل خاصة؛ لا تشارك السيارة أبدًا مع ركاب آخرين.</p>
<h2>كيف نعمل</h2>
<ul>
<li><strong>سعر ثابت للسيارة الواحدة:</strong> أسعارنا للسيارة الواحدة وليست للشخص. السعر الذي تراه عند الحجز لا يتغير في نهاية الرحلة.</li>
<li><strong>متابعة الرحلة مجانًا:</strong> حتى لو تأخرت رحلتك ينتظرك السائق؛ ونستقبلك عند مخرج صالة الوصول واسمك على لوحة الترحيب.</li>
<li><strong>الدفع في السيارة:</strong> لا دفع مسبق. تدفع نقدًا في السيارة عند انتهاء النقل (باليورو أو الدولار الأمريكي أو الجنيه الإسترليني أو الليرة التركية).</li>
<li><strong>إلغاء مجاني:</strong> إذا تغيرت خططك يمكنك إلغاء حجزك أو تعديله مجانًا. التفاصيل: <a href="/ar/free-cancellation">الإلغاء المجاني</a>.</li>
<li><strong>للعائلات:</strong> مقعد الأطفال الأول مجاني.</li>
<li><strong>خدمة على مدار الساعة:</strong> ننظم النقل لكل رحلة ليلًا ونهارًا، ويمكنك التواصل معنا على مدار الساعة عبر واتساب والهاتف.</li>
</ul>
<h2>سياراتنا</h2>
<p>من سيارات Mercedes Vito VIP المريحة للعائلات إلى حافلات Sprinter وCrafter الصغيرة للمجموعات الكبيرة، جميع سياراتنا مكيّفة. تختار عند الحجز السيارة التي تناسب عدد الركاب والأمتعة.</p>
<h2>أين نعمل</h2>
<p>نوصل من مطار أنطاليا إلى سيدا وكومكوي وتشولاكلي وإفرنسكي وسورغون وبيليك وكادرية وبوغازكنت وكيزيلاغاتش وكيزيلوت وأوكورجالار وأفسالار وتوركلر وألانيا وكيمير وتكيروفا ولارا وكوندو ووجهات أخرى كثيرة. اطّلع على جميع المناطق والأسعار الحالية في صفحة <a href="/ar/transfers">خدمات النقل</a>.</p>
<h2>تواصل معنا</h2>
<p>نتحدث التركية والإنجليزية والألمانية والروسية. لأي سؤال تواصل معنا عبر واتساب أو الهاتف أو البريد الإلكتروني من صفحة <a href="/ar/contact">اتصل بنا</a>.</p>', 'نقل VIP خاص من مطار أنطاليا إلى فندقك: سعر ثابت للسيارة الواحدة، متابعة الرحلة مجانًا، استقبال في صالة الوصول والدفع في السيارة.', 'من نحن | SunLine VIP Transfer أنطاليا', 'SunLine VIP Transfer: نقل VIP خاص من مطار أنطاليا إلى سيدا وبيليك وألانيا وكيمير. سعر ثابت للسيارة الواحدة، إلغاء مجاني، على مدار الساعة.' FROM `page_translations` e JOIN `pages` x ON x.`id` = e.`page_id`
WHERE e.`language_code` = 'en' AND e.`slug` = 'about-us' ORDER BY (x.`status` = 'published') DESC, x.`id` LIMIT 1
ON DUPLICATE KEY UPDATE `title` = VALUES(`title`), `slug` = VALUES(`slug`), `content` = VALUES(`content`), `excerpt` = VALUES(`excerpt`), `meta_title` = VALUES(`meta_title`), `meta_description` = VALUES(`meta_description`);
INSERT INTO `page_translations` (`page_id`, `language_code`, `title`, `slug`, `content`, `excerpt`, `meta_title`, `meta_description`)
SELECT e.`page_id`, 'ar', 'سياسة الخصوصية', 'privacy-policy', '<p>تعالج Sunline VIP Transfer بياناتك الشخصية بصفتها المسؤولة عن البيانات وفقًا لقانون حماية البيانات الشخصية التركي (KVKK رقم 6698).</p><h2>البيانات التي نعالجها</h2><p>الاسم الكامل، ورقم الهاتف / واتساب، والبريد الإلكتروني، وتفاصيل الرحلة (التاريخ والوقت ورقم الرحلة)، والفندق / العنوان، وأسماء الركاب.</p><h2>الأغراض</h2><p>استلام حجز النقل الخاص بك وتنفيذه، والتواصل معك عبر واتساب أو الهاتف أو البريد الإلكتروني، والاستقبال وتخطيط العمليات، والالتزام بالواجبات القانونية.</p><h2>المشاركة</h2><p>لا تُشارَك بياناتك إلا مع السائق المكلّف وشركاء الخدمة بالقدر اللازم لتقديم الخدمة، ومع الجهات الرسمية عندما يقتضي القانون ذلك.</p><h2>حقوقك</h2><p>يمكنك ممارسة حقوقك المتعلقة ببياناتك الشخصية بالتواصل معنا عبر البريد الإلكتروني المذكور في صفحة الاتصال.</p><h2>ملفات تعريف الارتباط</h2><p>يحفظ موقعنا في متصفحك الإعدادات اللازمة لعمله (اللغة والمظهر واختيار ملفات تعريف الارتباط). وبموافقتك تُستخدم أيضًا ملفات تعريف الارتباط الخاصة بـ Google Analytics وGoogle Ads وYandex Metrica لإحصاءات الزيارات وقياس الإعلانات؛ وقد تعالج Google وYandex هذه البيانات على خوادم خارج تركيا. إذا لم توافق فلن تُستخدم هذه الملفات. يمكنك تغيير اختيارك في أي وقت عبر رابط «إعدادات ملفات تعريف الارتباط» أسفل الصفحة.</p>', '', '', '' FROM `page_translations` e JOIN `pages` x ON x.`id` = e.`page_id`
WHERE e.`language_code` = 'en' AND e.`slug` = 'privacy-policy' ORDER BY (x.`status` = 'published') DESC, x.`id` LIMIT 1
ON DUPLICATE KEY UPDATE `title` = VALUES(`title`), `slug` = VALUES(`slug`), `content` = VALUES(`content`), `excerpt` = VALUES(`excerpt`), `meta_title` = VALUES(`meta_title`), `meta_description` = VALUES(`meta_description`);
INSERT INTO `page_translations` (`page_id`, `language_code`, `title`, `slug`, `content`, `excerpt`, `meta_title`, `meta_description`)
SELECT e.`page_id`, 'ar', 'الإلغاء والتعديل المجاني', 'free-cancellation', '<p>لا يُطلب أي دفع مسبق عبر الإنترنت لحجوزات Sunline VIP Transfer؛ تدفع نقدًا في السيارة عند انتهاء النقل.</p><h2>الإلغاء</h2><p>يمكنك إلغاء حجزك مجانًا. ما عليك إلا إرسال طلب الإلغاء مع رقم حجزك إلى رقم واتساب أو البريد الإلكتروني الخاص بنا.</p><h2>التعديلات</h2><p>يمكنك إرسال تعديلات موعد رحلتك أو تاريخها أو الفندق أو عدد الركاب عبر واتساب. وإذا تجاوز التعديل سعة السيارة فسنقترح عليك سيارة وسعرًا مناسبين.</p><h2>تأخر الرحلات</h2><p>نتابع رحلتك مجانًا، وسيستقبلك السائق حسب موعد الهبوط الجديد.</p>', '', '', '' FROM `page_translations` e JOIN `pages` x ON x.`id` = e.`page_id`
WHERE e.`language_code` = 'en' AND e.`slug` = 'free-cancellation' ORDER BY (x.`status` = 'published') DESC, x.`id` LIMIT 1
ON DUPLICATE KEY UPDATE `title` = VALUES(`title`), `slug` = VALUES(`slug`), `content` = VALUES(`content`), `excerpt` = VALUES(`excerpt`), `meta_title` = VALUES(`meta_title`), `meta_description` = VALUES(`meta_description`);

-- 6) Liste sayfaları (Transferler / Turlar) başlık ve adres
INSERT INTO `page_setting_translations` (`page_setting_id`, `language_code`, `title`, `slug`, `subtitle`)
SELECT ps.`id`, 'ar', 'خدمات النقل', 'transfers', '' FROM `page_settings` ps WHERE ps.`page_key` = 'destinations' LIMIT 1
ON DUPLICATE KEY UPDATE `title` = VALUES(`title`), `slug` = VALUES(`slug`), `subtitle` = VALUES(`subtitle`);
INSERT INTO `page_setting_translations` (`page_setting_id`, `language_code`, `title`, `slug`, `subtitle`)
SELECT ps.`id`, 'ar', 'الجولات', 'tours', 'جولات ورحلات في أنطاليا مع نقل VIP خاص من SunLine.' FROM `page_settings` ps WHERE ps.`page_key` = 'tours' LIMIT 1
ON DUPLICATE KEY UPDATE `title` = VALUES(`title`), `slug` = VALUES(`slug`), `subtitle` = VALUES(`subtitle`);

-- 7) Rezervasyon penceresi uyarısı (İngilizce satırın simge/renk/açık-kapalı ayarı kopyalanır) ve şartlar
INSERT INTO `booking_alert_translations` (`language_code`, `icon`, `color`, `message`, `is_active`)
SELECT 'ar', e.`icon`, e.`color`, 'في النقل باتجاه واحد تدفع السعر كاملًا نقدًا للسائق، وفي رحلة الذهاب والعودة تدفع نصف السعر الإجمالي في كل اتجاه.', e.`is_active` FROM `booking_alert_translations` e WHERE e.`language_code` = 'en' LIMIT 1
ON DUPLICATE KEY UPDATE `message` = VALUES(`message`);
INSERT INTO `terms_translations` (`language_code`, `title`, `checkbox_text`, `content`)
VALUES ('ar', 'شروط الحجز', 'لقد قرأت شروط الحجز وأوافق عليها.', 'الأسعار إجمالية للسيارة الواحدة. يتم الدفع نقدًا في السيارة عند انتهاء النقل؛ وفي رحلات الذهاب والعودة يُدفع نصف المبلغ في كل اتجاه. يصبح حجزك نهائيًا بعد تأكيده عبر واتساب. يمكنك إرسال طلبات التعديل أو الإلغاء عبر رقم واتساب الخاص بنا.')
ON DUPLICATE KEY UPDATE `title` = VALUES(`title`), `checkbox_text` = VALUES(`checkbox_text`), `content` = VALUES(`content`);

-- 8) Kontrol (beklenen: dil 1/1, bölge = İngilizce bölge sayısı, tur = İngilizce tur sayısı, sayfa 3+, bölüm 8)
SELECT
  (SELECT CONCAT(`is_active`, '/', `is_rtl`) FROM `languages` WHERE `code` = 'ar') AS dil_acik_rtl,
  (SELECT COUNT(*) FROM `destination_translations` WHERE `language_code` = 'ar') AS ar_bolge,
  (SELECT COUNT(*) FROM `destination_translations` WHERE `language_code` = 'en') AS en_bolge,
  (SELECT COUNT(*) FROM `tour_translations` WHERE `language_code` = 'ar') AS ar_tur,
  (SELECT COUNT(*) FROM `tour_translations` WHERE `language_code` = 'en') AS en_tur,
  (SELECT COUNT(*) FROM `page_translations` WHERE `language_code` = 'ar') AS ar_sayfa,
  (SELECT COUNT(*) FROM `section_translations` WHERE `language_code` = 'ar') AS ar_bolum,
  (SELECT COUNT(*) FROM `page_setting_translations` WHERE `language_code` = 'ar') AS ar_liste,
  (SELECT COUNT(*) FROM `booking_alert_translations` WHERE `language_code` = 'ar') AS ar_uyari,
  (SELECT COUNT(*) FROM `terms_translations` WHERE `language_code` = 'ar') AS ar_sart;

-- =====================================================================
-- GERİ ALMA (gerekirse): yalnız Arapçayı kapatmak yeterli — site eski hâline döner:
-- UPDATE `languages` SET `is_active` = 0 WHERE `code` = 'ar';
-- Çevirileri de silmek için (diğer dillere dokunmaz):
-- DELETE FROM `destination_translations` WHERE `language_code` = 'ar';
-- DELETE FROM `tour_translations` WHERE `language_code` = 'ar';
-- DELETE FROM `page_setting_translations` WHERE `language_code` = 'ar';
-- DELETE FROM `booking_alert_translations` WHERE `language_code` = 'ar';
-- DELETE FROM `terms_translations` WHERE `language_code` = 'ar';
-- (page_translations / section_translations ar satırları Kasım'dan beri vardı; silinirse panelde Arapça sekmesi boş görünür)
-- =====================================================================
