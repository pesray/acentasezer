/*!
 * Sunline VIP Transfer — site asistanı (sağ altta açılır / kapanır sohbet balonu)
 * Kurallı akış: bölge → kişi sayısı → tek yön / gidiş-dönüş → tarih → fiyat → WhatsApp'tan devam / online rezervasyon.
 * Sorulara sitedeki SSS cevaplarıyla yanıt verir. Yapay zekâ / dış servis yok; yazılanlar hiçbir yere gönderilmez
 * (ziyaretçi "WhatsApp'tan devam et"e basarsa bilgiler WhatsApp mesaj taslağına yazılır).
 * Veri: window.SLA (includes/sunline/asistan.php) + window.SL (rezervasyon verisi: bölgeler, araçlar, fiyatlar)
 * Panel: Anasayfa & Tema > Site Asistanı düğmesi
 */
(function () {
  'use strict';

  var A = window.SLA, SL = window.SL || {};
  var doc = document;
  if (!A || !doc.body || doc.getElementById('sla')) return;

  /* ------------------------------------------------------------------
   * Metinler (asistan dili = sayfanın dili)
   * ------------------------------------------------------------------ */
  var DICT = {
    tr: {
      asst: 'Asistan', online: 'Çevrimiçi', open: 'Asistanı aç', close: 'Kapat', lang: 'Dil', send: 'Gönder',
      tip: 'Merhaba! Transfer fiyatı almak ister misiniz?',
      hi1: 'Merhaba! Ben {brand} Transfer Asistanı.',
      hi2: 'Transfer planlamanız için yardıma ihtiyacınız var mı?',
      yes: 'Evet, var', no: 'Hayır',
      ph: 'Mesajınızı yazın…', ph_yn: 'Evet veya hayır yazın', ph_dest: 'Bölge yazın (ör. Belek)', ph_pax: 'Kişi sayısı (ör. 4)', ph_date: 'Tarih yazın ya da seçin',
      ask_dest: "Harika! Havalimanından hangi bölgeye gideceksiniz? Aşağıdan seçin ya da yazın.",
      more: 'Diğer bölgeler', dest_many: 'Şunlardan hangisi?',
      dest_none: '"{q}" adında bir bölge bulamadım. Listeden seçebilir ya da ekibimize WhatsApp\'tan yazabilirsiniz.',
      ask_pax: 'Kaç kişisiniz? (yetişkin + çocuk)', pax_more: 'Lütfen kişi sayısını yazın.', pax_bad: 'Lütfen kişi sayısını rakamla yazın (ör. 4).',
      ask_trip: 'Tek yön mü, gidiş-dönüş mü?', rt: 'Gidiş-dönüş', ow: 'Tek yön',
      ask_date: 'Transfer tarihiniz nedir?', date_ok: 'Tamam', date_unknown: 'Henüz belli değil', date_bad: 'Lütfen bugünden sonraki bir tarih seçin.',
      quote: 'İşte fiyatınız:', q_route: 'Güzergâh', q_pax: 'Kişi', q_trip: 'Yolculuk', q_date: 'Tarih', q_veh: 'Araç', q_price: 'Fiyat',
      cap: 'en fazla {n} kişi', ppl1: '1 kişi', ppl: '{n} kişi',
      wa_cta: 'Rezervasyon ve sorularınız için ekibimiz WhatsApp\'ta. Bilgileriniz mesaja kendiliğinden eklenir.',
      wa_btn: 'WhatsApp\'tan devam et', book: 'Online rezervasyon yap', restart: 'Baştan başla',
      too_many: '{n} kişi için size özel araç ve fiyat ayarlayalım. Ekibimize WhatsApp\'tan yazın.',
      no_price: 'Bu bölge için fiyatı ekibimiz WhatsApp\'tan hemen iletir.',
      no_reply: 'Peki! Aklınıza takılan bir şey olursa buradayım. Şunlarda yardımcı olabilirim:',
      m_price: 'Fiyat öğren', m_faq: 'Sık sorulan sorular', m_wa: 'WhatsApp\'tan yaz',
      faq_pick: 'Hangi konuyu merak ediyorsunuz?', more_q: 'Başka bir konuda yardımcı olabilir miyim?',
      unknown: 'Bunu tam anlayamadım. Aşağıdan seçebilir ya da sorunuzu farklı yazabilirsiniz.',
      unknown2: 'Bu konuda ekibimiz size en doğru bilgiyi verir. WhatsApp\'tan hemen yazabilirsiniz.',
      thanks: 'Rica ederim! İyi yolculuklar dilerim.', hello: 'Merhaba! Size nasıl yardımcı olabilirim?',
      human: 'Tabii! Ekibimiz WhatsApp\'ta size yardımcı olur.', wa_price: 'Asistanın verdiği fiyat'
    },
    en: {
      asst: 'Assistant', online: 'Online', open: 'Open assistant', close: 'Close', lang: 'Language', send: 'Send',
      tip: 'Hi! Would you like a transfer price?',
      hi1: "Hello! I'm the {brand} transfer assistant.",
      hi2: 'Do you need help planning your transfer?',
      yes: 'Yes, please', no: 'No, thanks',
      ph: 'Type your message…', ph_yn: 'Type yes or no', ph_dest: 'Type your area (e.g. Belek)', ph_pax: 'Number of people (e.g. 4)', ph_date: 'Type or pick a date',
      ask_dest: 'Great! Which area are you travelling to from the airport? Pick below or type it.',
      more: 'Other areas', dest_many: 'Which one of these?',
      dest_none: 'I couldn\'t find an area called "{q}". Pick one from the list or message our team on WhatsApp.',
      ask_pax: 'How many people are travelling? (adults + children)', pax_more: 'Please type the number of people.', pax_bad: 'Please type the number of people as a number (e.g. 4).',
      ask_trip: 'One way or round trip?', rt: 'Round trip', ow: 'One way',
      ask_date: 'What is your transfer date?', date_ok: 'OK', date_unknown: 'Not sure yet', date_bad: 'Please pick a date from today onwards.',
      quote: "Here's your price:", q_route: 'Route', q_pax: 'People', q_trip: 'Trip', q_date: 'Date', q_veh: 'Vehicle', q_price: 'Price',
      cap: 'up to {n} people', ppl1: '1 person', ppl: '{n} people',
      wa_cta: 'Our team is on WhatsApp to book or answer your questions. Your details are added to the message automatically.',
      wa_btn: 'Continue on WhatsApp', book: 'Book online', restart: 'Start over',
      too_many: "For {n} people we'll arrange a suitable vehicle and a special price. Please message our team on WhatsApp.",
      no_price: 'Our team will send you the price for this area on WhatsApp right away.',
      no_reply: "No problem! I'm here if you have any questions. I can help with:",
      m_price: 'Get a price', m_faq: 'FAQ', m_wa: 'Message on WhatsApp',
      faq_pick: 'What would you like to know?', more_q: 'Is there anything else I can help with?',
      unknown: "Sorry, I didn't quite get that. Pick an option below or rephrase your question.",
      unknown2: 'Our team can answer this best. You can message them on WhatsApp right away.',
      thanks: "You're welcome! Have a great trip.", hello: 'Hello! How can I help you?',
      human: 'Of course! Our team will help you on WhatsApp.', wa_price: 'Price from the assistant'
    },
    de: {
      asst: 'Assistent', online: 'Online', open: 'Assistent öffnen', close: 'Schließen', lang: 'Sprache', send: 'Senden',
      tip: 'Hallo! Möchten Sie einen Transferpreis?',
      hi1: 'Hallo! Ich bin der {brand} Transfer-Assistent.',
      hi2: 'Brauchen Sie Hilfe bei der Planung Ihres Transfers?',
      yes: 'Ja, gerne', no: 'Nein, danke',
      ph: 'Nachricht schreiben…', ph_yn: 'Ja oder nein eingeben', ph_dest: 'Ort eingeben (z. B. Belek)', ph_pax: 'Anzahl Personen (z. B. 4)', ph_date: 'Datum eingeben oder wählen',
      ask_dest: 'Super! Wohin geht es vom Flughafen? Wählen Sie unten oder geben Sie den Ort ein.',
      more: 'Weitere Orte', dest_many: 'Welcher davon?',
      dest_none: 'Einen Ort namens „{q}“ habe ich nicht gefunden. Wählen Sie aus der Liste oder schreiben Sie unserem Team auf WhatsApp.',
      ask_pax: 'Wie viele Personen reisen? (Erwachsene + Kinder)', pax_more: 'Bitte geben Sie die Personenzahl ein.', pax_bad: 'Bitte geben Sie die Personenzahl als Zahl ein (z. B. 4).',
      ask_trip: 'Einfache Fahrt oder Hin- und Rückfahrt?', rt: 'Hin & zurück', ow: 'Einfache Fahrt',
      ask_date: 'An welchem Datum ist Ihr Transfer?', date_ok: 'OK', date_unknown: 'Noch offen', date_bad: 'Bitte wählen Sie ein Datum ab heute.',
      quote: 'Hier ist Ihr Preis:', q_route: 'Strecke', q_pax: 'Personen', q_trip: 'Fahrt', q_date: 'Datum', q_veh: 'Fahrzeug', q_price: 'Preis',
      cap: 'bis {n} Personen', ppl1: '1 Person', ppl: '{n} Personen',
      wa_cta: 'Unser Team ist auf WhatsApp für Buchung und Fragen da. Ihre Angaben werden automatisch in die Nachricht übernommen.',
      wa_btn: 'Weiter auf WhatsApp', book: 'Online buchen', restart: 'Neu starten',
      too_many: 'Für {n} Personen stellen wir ein passendes Fahrzeug und einen Sonderpreis zusammen. Schreiben Sie unserem Team auf WhatsApp.',
      no_price: 'Den Preis für diesen Ort schickt Ihnen unser Team sofort auf WhatsApp.',
      no_reply: 'Kein Problem! Bei Fragen bin ich hier. Ich helfe gern bei:',
      m_price: 'Preis anfragen', m_faq: 'Häufige Fragen', m_wa: 'Per WhatsApp schreiben',
      faq_pick: 'Was möchten Sie wissen?', more_q: 'Kann ich Ihnen sonst noch helfen?',
      unknown: 'Das habe ich leider nicht verstanden. Wählen Sie unten eine Option oder formulieren Sie die Frage anders.',
      unknown2: 'Diese Frage beantwortet unser Team am besten. Schreiben Sie uns direkt auf WhatsApp.',
      thanks: 'Gern geschehen! Gute Reise.', hello: 'Hallo! Wie kann ich Ihnen helfen?',
      human: 'Gerne! Unser Team hilft Ihnen auf WhatsApp weiter.', wa_price: 'Preis laut Assistent'
    },
    ru: {
      asst: 'Ассистент', online: 'В сети', open: 'Открыть ассистента', close: 'Закрыть', lang: 'Язык', send: 'Отправить',
      tip: 'Здравствуйте! Подсказать цену трансфера?',
      hi1: 'Здравствуйте! Я ассистент {brand} по трансферам.',
      hi2: 'Помочь вам спланировать трансфер?',
      yes: 'Да, помогите', no: 'Нет, спасибо',
      ph: 'Напишите сообщение…', ph_yn: 'Напишите да или нет', ph_dest: 'Введите район (напр. Белек)', ph_pax: 'Количество человек (напр. 4)', ph_date: 'Введите или выберите дату',
      ask_dest: 'Отлично! В какой район вы едете из аэропорта? Выберите ниже или напишите.',
      more: 'Другие районы', dest_many: 'Какой из них?',
      dest_none: 'Не нашёл район «{q}». Выберите из списка или напишите нашей команде в WhatsApp.',
      ask_pax: 'Сколько человек поедет? (взрослые + дети)', pax_more: 'Пожалуйста, напишите количество человек.', pax_bad: 'Пожалуйста, укажите количество человек цифрой (напр. 4).',
      ask_trip: 'В одну сторону или туда и обратно?', rt: 'Туда и обратно', ow: 'В одну сторону',
      ask_date: 'На какую дату нужен трансфер?', date_ok: 'Готово', date_unknown: 'Пока не знаю', date_bad: 'Пожалуйста, выберите дату не раньше сегодняшней.',
      quote: 'Вот ваша цена:', q_route: 'Маршрут', q_pax: 'Человек', q_trip: 'Поездка', q_date: 'Дата', q_veh: 'Автомобиль', q_price: 'Цена',
      cap: 'до {n} чел.', ppl1: '1 чел.', ppl: '{n} чел.',
      wa_cta: 'Наша команда на связи в WhatsApp: бронирование и ответы на вопросы. Ваши данные добавятся в сообщение автоматически.',
      wa_btn: 'Продолжить в WhatsApp', book: 'Забронировать онлайн', restart: 'Начать заново',
      too_many: 'Для {n} человек подберём подходящий автомобиль и особую цену. Напишите нашей команде в WhatsApp.',
      no_price: 'Цену для этого района наша команда сразу пришлёт в WhatsApp.',
      no_reply: 'Хорошо! Если появятся вопросы, я здесь. Могу помочь с:',
      m_price: 'Узнать цену', m_faq: 'Частые вопросы', m_wa: 'Написать в WhatsApp',
      faq_pick: 'Что вас интересует?', more_q: 'Могу ещё чем-то помочь?',
      unknown: 'Извините, не совсем понял. Выберите вариант ниже или сформулируйте вопрос иначе.',
      unknown2: 'На этот вопрос лучше ответит наша команда. Напишите нам в WhatsApp.',
      thanks: 'Пожалуйста! Хорошей поездки.', hello: 'Здравствуйте! Чем могу помочь?',
      human: 'Конечно! Наша команда поможет вам в WhatsApp.', wa_price: 'Цена от ассистента'
    },
    ar: {
      asst: 'المساعد', title: 'مساعد {brand}', online: 'متصل الآن', open: 'افتح المساعد', close: 'إغلاق', lang: 'اللغة', send: 'إرسال',
      tip: 'مرحبًا! هل تريد معرفة سعر النقل؟',
      hi1: 'مرحبًا! أنا مساعد {brand} لخدمات النقل.',
      hi2: 'هل تحتاج إلى مساعدة في التخطيط لرحلة النقل؟',
      yes: 'نعم، من فضلك', no: 'لا، شكرًا',
      ph: 'اكتب رسالتك…', ph_yn: 'اكتب نعم أو لا', ph_dest: 'اكتب المنطقة (مثال: بيليك)', ph_pax: 'عدد الأشخاص (مثال: 4)', ph_date: 'اكتب التاريخ أو اختره',
      ask_dest: 'رائع! إلى أي منطقة ستذهب من المطار؟ اختر من الأسفل أو اكتب اسمها.',
      more: 'مناطق أخرى', dest_many: 'أيٌّ من هذه؟',
      dest_none: 'لم أجد منطقة باسم "{q}". اختر من القائمة أو راسل فريقنا على واتساب.',
      ask_pax: 'كم عدد المسافرين؟ (البالغون + الأطفال)', pax_more: 'يرجى كتابة عدد الأشخاص.', pax_bad: 'يرجى كتابة عدد الأشخاص بالأرقام (مثال: 4).',
      ask_trip: 'ذهاب فقط أم ذهاب وعودة؟', rt: 'ذهاب وعودة', ow: 'ذهاب فقط',
      ask_date: 'ما تاريخ النقل؟', date_ok: 'تم', date_unknown: 'لم يتحدد بعد', date_bad: 'يرجى اختيار تاريخ من اليوم فصاعدًا.',
      quote: 'إليك السعر:', q_route: 'المسار', q_pax: 'الأشخاص', q_trip: 'الرحلة', q_date: 'التاريخ', q_veh: 'السيارة', q_price: 'السعر',
      cap: 'السعة القصوى: {n}', ppl1: 'شخص واحد', ppl2: 'شخصان', ppl: '{n} أشخاص', ppl11: '{n} شخصًا',
      wa_cta: 'فريقنا متواجد على واتساب للحجز والإجابة عن أسئلتك. تُضاف بياناتك إلى الرسالة تلقائيًا.',
      wa_btn: 'تابع عبر واتساب', book: 'احجز عبر الإنترنت', restart: 'ابدأ من جديد',
      too_many: 'لعدد {n} من الأشخاص سنرتب لك سيارة مناسبة وسعرًا خاصًا. راسل فريقنا على واتساب.',
      no_price: 'سيرسل لك فريقنا سعر هذه المنطقة عبر واتساب فورًا.',
      no_reply: 'لا مشكلة! أنا هنا إذا كان لديك أي سؤال. يمكنني مساعدتك في:',
      m_price: 'اعرف السعر', m_faq: 'الأسئلة الشائعة', m_wa: 'راسلنا على واتساب',
      faq_pick: 'ما الذي تود معرفته؟', more_q: 'هل يمكنني مساعدتك في شيء آخر؟',
      unknown: 'عذرًا، لم أفهم ذلك تمامًا. اختر من الخيارات أدناه أو أعد صياغة سؤالك.',
      unknown2: 'فريقنا هو الأقدر على الإجابة عن هذا. يمكنك مراسلتهم على واتساب الآن.',
      thanks: 'على الرحب والسعة! رحلة سعيدة.', hello: 'مرحبًا! كيف يمكنني مساعدتك؟',
      human: 'بالتأكيد! سيساعدك فريقنا عبر واتساب.', wa_price: 'السعر من المساعد'
    }
  };
  // Sayfa sağdan sola mı (Arapça): güzergâh oku ters yönde yazılır
  var RTL = String(doc.documentElement.getAttribute('dir') || '').toLowerCase() === 'rtl';
  var LANG = DICT[A.lang] ? A.lang : 'en';
  var D = DICT[LANG];
  var ST = A.t || {};
  function T(k, v) {
    var s = D[k] != null ? D[k] : (DICT.en[k] != null ? DICT.en[k] : k);
    if (v) for (var x in v) if (Object.prototype.hasOwnProperty.call(v, x)) s = s.split('{' + x + '}').join(v[x]);
    return s;
  }

  /* --- Anahtar kelimeler (normalize edilmiş: küçük harf, aksansız; "ı" → "i") --- */
  var KW = {
    yes: ['evet', 'olur', 'tamam', 'isterim', 'var', 'yes', 'yeah', 'yep', 'sure', 'ok', 'okay', 'please', 'ja', 'gerne', 'jawohl', 'да', 'конечно', 'ага', 'хорошо',
      'نعم', 'أكيد', 'تمام', 'حسنا', 'موافق', 'ايوه', 'ايوا', 'طيب', 'بالتأكيد'],
    no: ['hayir', 'yok', 'gerek yok', 'istemiyorum', 'no', 'nope', 'not now', 'nein', 'nicht', 'нет', 'не надо', 'не нужно',
      'لا شكرا', 'لا أريد', 'ليس الآن', 'لاحقا'],
    human: ['whatsapp', 'vatsap', 'canli', 'temsilci', 'yetkili', 'insan', 'operator', 'agent', 'human', 'someone', 'mensch', 'mitarbeiter', 'оператор', 'менеджер', 'человек', 'живой', 'ватсап', 'вотсап',
      'واتساب', 'واتس', 'وتساب', 'موظف', 'شخص حقيقي', 'إنسان', 'خدمة العملاء', 'مندوب', 'تواصل'],
    price: ['fiyat', 'ucret', 'ne kadar', 'kac para', 'kaca', 'price', 'cost', 'how much', 'quote', 'fare', 'preis', 'kosten', 'kostet', 'wie viel', 'wieviel', 'цен', 'стоимост', 'сколько',
      'سعر', 'السعر', 'أسعار', 'الأسعار', 'بكم', 'كم سعر', 'كم السعر', 'تكلفة', 'التكلفة', 'كم تكلف', 'كم يكلف', 'كم الثمن'],
    book: ['rezervasyon', 'rezerve', 'book', 'reserv', 'buchen', 'buchung', 'брон', 'заброн', 'حجز', 'احجز', 'الحجز'],
    thanks: ['tesekkur', 'sagol', 'sag ol', 'eyvallah', 'thank', 'thx', 'danke', 'спасибо', 'благодар', 'شكرا', 'مشكور', 'تسلم', 'يعطيك العافية'],
    hello: ['merhaba', 'selam', 'slm', 'iyi gunler', 'hello', 'hi', 'hey', 'good morning', 'hallo', 'guten tag', 'moin', 'привет', 'здравствуй', 'добрый',
      'مرحبا', 'السلام عليكم', 'سلام', 'أهلا', 'هلا', 'صباح الخير', 'مساء الخير'],
    rt: ['gidis donus', 'gidis ve donus', 'donuslu', 'cift yon', 'round', 'return', 'both ways', 'hin und zuruck', 'hin und ruck', 'ruckfahrt', 'туда и обратно', 'обратно',
      'ذهاب وعودة', 'ذهاب وإياب', 'ذهابا وإيابا', 'مع العودة', 'عودة', 'رجوع'],
    ow: ['tek yon', 'tek', 'one way', 'oneway', 'single', 'einfach', 'nur hin', 'одну сторону', 'в одну', 'ذهاب فقط', 'اتجاه واحد', 'باتجاه واحد', 'ذهاب']
  };
  // Bölge ararken / SSS eşleştirirken anlamsız sayılan kelimeler
  var STOP = ('bir ve ile icin mi mu ne nasil var yok da de ben biz siz sizin benim bu su olur olarak gibi kadar daha cok en ya veya ki ise acaba lutfen merhaba '
    + 'transfer transferi transferler antalya havalimani havalimanindan havaalani otel otele oteli bolge bolgesi '
    + 'the and or is are do does can could we you my our your to of in on at for with what how if it be will there any me please hello from '
    + 'airport hotel area transfers '
    + 'der die das und oder ist sind ich wir sie mein meine ihr ihre zu von im am auf fur mit was wie wenn es gibt ein eine einen bitte hallo kann konnen flughafen nach '
    + 'и или в на с по для как что я мы вы мой мои ваш это есть ли не а у к о пожалуйста можно аэропорт аэропорта отель трансфер '
    + 'من إلى الى في على عن مع هل ما ماذا كيف كم أنا نحن أنتم هذا هذه أو لو سمحت فضلك مرحبا نقل النقل توصيل التوصيل مطار المطار أنطاليا فندق الفندق منطقة المنطقة عندي لدي أريد ممكن يوجد هناك')
    .split(' ');

  /* ------------------------------------------------------------------
   * Yardımcılar
   * ------------------------------------------------------------------ */
  // Arapça-Hint ve Farsça rakamlar → 0-9 (ör. "٤" → "4")
  function latinDigits(s) {
    return String(s == null ? '' : s).replace(/[\u0660-\u0669]/g, function (c) { return String(c.charCodeAt(0) - 0x0660); })
      .replace(/[\u06F0-\u06F9]/g, function (c) { return String(c.charCodeAt(0) - 0x06F0); });
  }
  function norm(s) {
    s = String(s == null ? '' : s).toLowerCase().replace(/ı/g, 'i').replace(/ß/g, 'ss').replace(/ё/g, 'е');
    // Arapça: harekeler ve uzatma çizgisi silinir; elif / ye / te-merbuta / hemzeli harf biçimleri birleştirilir
    s = latinDigits(s).replace(/[\u064B-\u065F\u0670\u0640]/g, '')
      .replace(/[\u0622\u0623\u0625\u0671]/g, '\u0627').replace(/\u0649/g, '\u064A').replace(/\u0629/g, '\u0647')
      .replace(/\u0624/g, '\u0648').replace(/\u0626/g, '\u064A');
    try { s = s.normalize('NFD').replace(/[̀-ͯ]/g, ''); } catch (e) {}
    return s.replace(/[^a-z0-9Ѐ-ӿ\u0621-\u064A]+/g, ' ').replace(/\s+/g, ' ').trim();
  }
  // Anahtar kelimeler ve durak kelimeleri de aynı biçime getirilir (ör. Rusça "й" → "и")
  Object.keys(KW).forEach(function (k) { KW[k] = KW[k].map(norm); });
  var STOPSET = {};
  STOP.forEach(function (w) { STOPSET[norm(w)] = 1; });
  function toks(s) {
    return norm(s).split(' ').filter(function (w) { return w.length >= 3 && !STOPSET[w]; });
  }
  // Kelime eşleşmesi: aynı, ya da ortak kökü ≥5 harf (fiyat / fiyatları), ya da biri ötekinin başı (≥4 harf)
  function wm(a, b) {
    if (a === b) return true;
    var n = Math.min(a.length, b.length), p = 0;
    while (p < n && a.charAt(p) === b.charAt(p)) p++;
    return p >= 5 || (p >= 4 && p === n);
  }
  // Normalize metinde anahtar kelime (kelime başından) var mı?
  function has(nt, list) {
    var s = ' ' + nt + ' ';
    for (var i = 0; i < list.length; i++) if (s.indexOf(' ' + list[i]) >= 0) return true;
    return false;
  }
  function fmt(n, cur) {
    n = +n || 0;
    var d = Math.abs(n - Math.round(n)) < 0.001 ? 0 : 2;
    var parts = n.toFixed(d).split('.');
    var th = (SL.num && SL.num.th) || '.', dp = (SL.num && SL.num.dp) || ',';
    var num = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, th) + (parts[1] ? dp + parts[1] : '');
    cur = String(cur || 'EUR').toUpperCase();
    var sym = { EUR: '€', USD: '$', GBP: '£', TRY: '₺', TL: '₺', RUB: '₽' }[cur] || cur;
    if (cur === 'USD' || cur === 'GBP') return sym + num;
    if (sym.length > 1) return num + ' ' + sym;
    return num + sym;
  }
  function ymd(dt) {
    var m = dt.getMonth() + 1, d = dt.getDate();
    return dt.getFullYear() + '-' + (m < 10 ? '0' : '') + m + '-' + (d < 10 ? '0' : '') + d;
  }
  function dmy(s) {
    var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(s || '');
    return m ? m[3] + '.' + m[2] + '.' + m[1] : String(s || '');
  }
  function el(tag, cls, txt) {
    var e = doc.createElement(tag);
    if (cls) e.className = cls;
    if (txt != null) e.textContent = txt;
    return e;
  }
  function ico(name) { var i = el('i', 'bi ' + name); i.setAttribute('aria-hidden', 'true'); return i; }
  var store = {
    get: function (k) { try { return sessionStorage.getItem(k); } catch (e) { return null; } },
    set: function (k, v) { try { sessionStorage.setItem(k, v); } catch (e) {} },
    del: function (k) { try { sessionStorage.removeItem(k); } catch (e) {} }
  };
  var reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  var touch = window.matchMedia && window.matchMedia('(hover: none)').matches;

  /* --- Veri --- */
  var DESTS = SL.dests || {};
  var VEH = SL.veh || {};
  var FAQ = (A.faq || []).map(function (f) { return { q: f.q, a: f.a, tq: toks(f.q), ta: toks(f.a) }; });
  // Çok sık geçen kelimeler (soruların yarısından fazlasında) ayırt edici sayılmaz
  var DF = {};
  FAQ.forEach(function (f) {
    var seen = {};
    f.tq.concat(f.ta).forEach(function (w) { if (!seen[w]) { seen[w] = 1; DF[w] = (DF[w] || 0) + 1; } });
  });
  var DFMAX = Math.max(1, Math.floor(FAQ.length / 2));

  function place(id) { var d = DESTS[id]; return d ? (d.n || d.t || '') : ''; }
  function waLink(text) {
    var n = String(SL.wa || '').replace(/\D+/g, '');
    if (!n) return '';
    return 'https://wa.me/' + n + (text ? '?text=' + encodeURIComponent(text) : '');
  }
  function ppl(n) {
    if (n === 1) return T('ppl1');
    if (n === 2 && D.ppl2) return T('ppl2'); // Arapça ikil
    if (n > 10 && D.ppl11) return T('ppl11', { n: n }); // Arapça 11+
    return T('ppl', { n: n });
  }

  /* ------------------------------------------------------------------
   * Arayüz
   * ------------------------------------------------------------------ */
  var root, fab, tip, panel, log, form, input, langBtn, langMenu, chipsBox = null;

  function build() {
    if (doc.getElementById('sla')) return;
    root = el('div', 'sla');
    root.id = 'sla';

    fab = el('button', 'sla-fab');
    fab.type = 'button';
    fab.setAttribute('aria-label', T('open'));
    fab.setAttribute('aria-expanded', 'false');
    fab.setAttribute('aria-controls', 'slaPanel');
    fab.appendChild(ico('bi-chat-dots-fill sla-i-open'));
    fab.appendChild(ico('bi-x-lg sla-i-close'));

    tip = el('div', 'sla-tip');
    tip.hidden = true;
    var tipT = el('button', 'sla-tip-t', T('tip'));
    tipT.type = 'button';
    var tipX = el('button', 'sla-tip-x');
    tipX.type = 'button';
    tipX.setAttribute('aria-label', T('close'));
    tipX.appendChild(ico('bi-x'));
    tip.appendChild(tipT);
    tip.appendChild(tipX);

    panel = el('section', 'sla-panel');
    panel.id = 'slaPanel';
    panel.hidden = true;
    panel.setAttribute('role', 'dialog');
    panel.setAttribute('aria-labelledby', 'slaTitle');

    var hd = el('header', 'sla-hd');
    var av = el('span', 'sla-av');
    if (A.logo) {
      var img = el('img');
      img.src = A.logo;
      img.alt = '';
      img.width = 40;
      img.height = 40;
      img.onerror = function () { img.remove(); av.appendChild(ico('bi-headset')); };
      av.appendChild(img);
    } else {
      av.appendChild(ico('bi-headset'));
    }
    av.appendChild(el('i', 'sla-dot'));
    var ttl = el('div', 'sla-ttl');
    var b = el('b', '', D.title ? T('title', { brand: A.brand || 'Sunline' }) : (A.brand || 'Sunline') + ' ' + T('asst'));
    b.id = 'slaTitle';
    ttl.appendChild(b);
    ttl.appendChild(el('small', '', T('online')));
    hd.appendChild(av);
    hd.appendChild(ttl);

    // Dil menüsü: seçilen dilde aynı sayfaya gider, asistan orada açık gelir
    var langs = A.langs || [];
    if (langs.length > 1) {
      var lw = el('div', 'sla-lng');
      langBtn = el('button', 'sla-lng-b', LANG.toUpperCase());
      langBtn.type = 'button';
      langBtn.setAttribute('aria-haspopup', 'true');
      langBtn.setAttribute('aria-expanded', 'false');
      langBtn.setAttribute('aria-label', T('lang') + ': ' + LANG.toUpperCase());
      langBtn.appendChild(ico('bi-chevron-down'));
      langMenu = el('ul', 'sla-lng-m');
      langMenu.hidden = true;
      langs.forEach(function (l) {
        var li = el('li');
        var a = el('a', l.c === LANG ? 'on' : '', String(l.c).toUpperCase());
        a.href = l.u;
        a.setAttribute('hreflang', l.c);
        if (l.c === LANG) a.setAttribute('aria-current', 'true');
        a.addEventListener('click', function (e) {
          if (l.c === LANG) { e.preventDefault(); toggleLang(false); return; }
          store.set('sla-open', '1');
        });
        li.appendChild(a);
        langMenu.appendChild(li);
      });
      langBtn.addEventListener('click', function () { toggleLang(langMenu.hidden); });
      lw.appendChild(langBtn);
      lw.appendChild(langMenu);
      hd.appendChild(lw);
    }

    var x = el('button', 'sla-x');
    x.type = 'button';
    x.setAttribute('aria-label', T('close'));
    x.appendChild(ico('bi-x-lg'));
    x.addEventListener('click', function () { close(true); });
    hd.appendChild(x);

    log = el('div', 'sla-log');
    log.setAttribute('role', 'log');
    log.setAttribute('aria-live', 'polite');

    form = el('form', 'sla-ft');
    form.setAttribute('autocomplete', 'off');
    input = el('input', 'sla-in');
    input.type = 'text';
    input.maxLength = 200;
    input.setAttribute('enterkeyhint', 'send');
    input.setAttribute('aria-label', T('ph'));
    input.placeholder = T('ph');
    var send = el('button', 'sla-send');
    send.type = 'submit';
    send.setAttribute('aria-label', T('send'));
    send.appendChild(ico('bi-send-fill'));
    form.appendChild(input);
    form.appendChild(send);
    form.addEventListener('submit', function (e) {
      e.preventDefault();
      var v = input.value.replace(/\s+/g, ' ').trim();
      if (!v) { input.focus(); return; }
      input.value = '';
      onText(v);
    });

    panel.appendChild(hd);
    panel.appendChild(log);
    panel.appendChild(form);
    root.appendChild(panel);
    root.appendChild(tip);
    root.appendChild(fab);
    doc.body.appendChild(root);

    fab.addEventListener('click', function () { if (isOpen()) close(true); else open(); });
    tipT.addEventListener('click', function () { open(); });
    tipX.addEventListener('click', function () { hideTip(); });
    panel.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' || e.key === 'Esc') {
        if (langMenu && !langMenu.hidden) { toggleLang(false); langBtn.focus(); return; }
        close(true);
      }
    });
    doc.addEventListener('click', function (e) {
      if (langMenu && !langMenu.hidden && !e.target.closest('.sla-lng')) toggleLang(false);
    });

    if (store.get('sla-open') === '1') {
      store.del('sla-open');
      open();
    } else if (!store.get('sla-tip') && window.innerWidth >= 768) {
      setTimeout(function () { if (!isOpen() && !store.get('sla-tip')) { tip.hidden = false; } }, 6000);
    }
  }

  function toggleLang(show) {
    if (!langMenu) return;
    langMenu.hidden = !show;
    langBtn.setAttribute('aria-expanded', show ? 'true' : 'false');
  }
  function hideTip() { if (tip) tip.hidden = true; store.set('sla-tip', '1'); }
  function isOpen() { return root && root.classList.contains('is-open'); }
  function open() {
    hideTip();
    panel.hidden = false;
    // Bir sonraki karede sınıf eklenir: açılış geçişi çalışsın
    requestAnimationFrame(function () { root.classList.add('is-open'); });
    fab.setAttribute('aria-expanded', 'true');
    fab.setAttribute('aria-label', T('close'));
    if (!log.childNodes.length) start();
    if (!touch) setTimeout(function () { try { input.focus({ preventScroll: true }); } catch (e) { input.focus(); } }, 60);
  }
  function close(focusFab) {
    root.classList.remove('is-open');
    toggleLang(false);
    fab.setAttribute('aria-expanded', 'false');
    fab.setAttribute('aria-label', T('open'));
    setTimeout(function () { if (!isOpen()) panel.hidden = true; }, reduced ? 0 : 200);
    if (focusFab) fab.focus();
  }
  function setPh(k) { input.placeholder = T(k); }
  function scroll() { log.scrollTop = log.scrollHeight; }

  /* --- Mesajlar: bot yazıyor animasyonu ile sırayla --- */
  var queue = [], busy = false, pending = null;
  function say(items, after) {
    queue.push({ items: items.slice(), after: after });
    if (!busy) next();
  }
  function next() {
    var job = queue[0];
    if (!job) { busy = false; if (pending) { var p = pending; pending = null; handleText(p); } return; }
    busy = true;
    if (!job.items.length) {
      queue.shift();
      if (job.after) job.after();
      next();
      return;
    }
    var item = job.items.shift();
    var typing = el('div', 'sla-m sla-b sla-typing');
    typing.setAttribute('aria-hidden', 'true');
    typing.appendChild(el('span'));
    typing.appendChild(el('span'));
    typing.appendChild(el('span'));
    log.appendChild(typing);
    scroll();
    var len = typeof item === 'string' ? item.length : 60;
    setTimeout(function () {
      typing.remove();
      if (typeof item === 'string') log.appendChild(el('div', 'sla-m sla-b', item));
      else if (item && item.nodeType) log.appendChild(item);
      scroll();
      next();
    }, reduced ? 0 : Math.min(900, 350 + len * 6));
  }
  function userSay(text) {
    clearChips();
    log.appendChild(el('div', 'sla-m sla-u', text));
    scroll();
  }
  function clearChips() {
    if (chipsBox) { chipsBox.remove(); chipsBox = null; }
  }
  /**
   * Seçenek düğmeleri. list: [{t: metin, f: fonksiyon, k: 'p' (ana) | 'wa' (WhatsApp bağlantısı), href}]
   * Seçilen düğmenin metni ziyaretçinin mesajı olarak yazılır.
   */
  function chips(list) {
    clearChips();
    var box = el('div', 'sla-chips');
    list.forEach(function (c) {
      var b;
      if (c.href) {
        b = el('a', 'sla-c sla-c-wa');
        b.href = c.href;
        b.target = '_blank';
        b.rel = 'noopener';
        b.appendChild(ico('bi-whatsapp'));
        b.appendChild(doc.createTextNode(' ' + c.t));
        b.addEventListener('click', function () { if (c.f) c.f(); });
      } else {
        b = el('button', 'sla-c' + (c.k === 'p' ? ' sla-c-p' : ''));
        b.type = 'button';
        if (c.k === 'p') b.appendChild(ico('bi-check2'));
        b.appendChild(doc.createTextNode((c.k === 'p' ? ' ' : '') + c.t));
        b.addEventListener('click', function () {
          if (busy) return;
          if (c.echo !== false) userSay(c.t); else clearChips();
          c.f();
        });
      }
      box.appendChild(b);
    });
    log.appendChild(box);
    chipsBox = box;
    scroll();
  }
  function menuChips() {
    var l = [
      { t: T('m_price'), f: askDest },
      { t: T('m_faq'), f: faqMenu }
    ];
    var wa = waLink(ST.wa_hello || '');
    if (wa) l.push({ t: T('m_wa'), href: wa });
    if (!FAQ.length) l.splice(1, 1);
    chips(l);
  }

  /* ------------------------------------------------------------------
   * Akış
   * ------------------------------------------------------------------ */
  var st = {};
  function reset() { st = { step: 'start', d: '', n: 0, trip: '', date: '', miss: 0 }; }

  function start() {
    reset();
    setPh('ph_yn');
    say([T('hi1', { brand: A.brand || 'Sunline' }), T('hi2')], function () {
      chips([{ t: T('yes'), k: 'p', f: askDest }, { t: T('no'), f: onNo }]);
    });
  }
  function onNo() {
    st.step = 'free';
    setPh('ph');
    say([T('no_reply')], menuChips);
  }

  function popIds() {
    var ids = (A.pop || []).filter(function (id) { return DESTS[id]; });
    if (!ids.length) ids = Object.keys(DESTS).slice(0, 8);
    return ids;
  }
  function destChips(ids, withMore) {
    var l = ids.map(function (id) { return { t: place(id), f: function () { pickDest(id); } }; });
    if (withMore) {
      var rest = Object.keys(DESTS).filter(function (id) { return ids.indexOf(id) < 0; });
      if (rest.length) {
        l.push({ t: T('more') + ' …', echo: false, f: function () {
          rest.sort(function (a, b) { return place(a).localeCompare(place(b), LANG); });
          destChips(rest, false);
        } });
      }
    }
    chips(l);
  }
  function askDest() {
    st.step = 'dest';
    st.d = '';
    setPh('ph_dest');
    say([T('ask_dest')], function () { destChips(popIds(), true); });
  }
  // Yazılan metne göre bölge(ler): tam eşleşme varsa yalnız o
  function findDest(text) {
    var q = norm(text);
    if (q.length < 3) return [];
    var qt = toks(text);
    var exact = [], part = [];
    Object.keys(DESTS).forEach(function (id) {
      var n = norm(place(id));
      if (!n) return;
      if (n === q || (' ' + q + ' ').indexOf(' ' + n + ' ') >= 0) { exact.push(id); return; }
      var nt = toks(place(id) + ' ' + (DESTS[id].t || ''));
      var hit = qt.length && qt.every(function (w) { return nt.some(function (x) { return wm(w, x); }); });
      if (hit) part.push(id);
    });
    // Aynı metni içeren birden çok tam eşleşmede en uzun ad (ör. "Side" ve "Side Kumköy")
    if (exact.length > 1) {
      exact.sort(function (a, b) { return norm(place(b)).length - norm(place(a)).length; });
      return [exact[0]];
    }
    return exact.length ? exact : part.slice(0, 8);
  }
  function pickDest(id) {
    st.d = id;
    askPax();
  }

  function askPax() {
    st.step = 'pax';
    setPh('ph_pax');
    say([T('ask_pax')], paxChips);
  }
  function paxChips() {
    var l = [];
    for (var i = 1; i <= 7; i++) (function (n) { l.push({ t: String(n), f: function () { pickPax(n); } }); })(i);
    l.push({ t: '8+', echo: false, f: function () { setPh('ph_pax'); say([T('pax_more')]); input.focus(); } });
    chips(l);
  }
  function tripChips() {
    chips([{ t: T('rt'), k: 'p', f: function () { pickTrip('rt'); } }, { t: T('ow'), f: function () { pickTrip('ow'); } }]);
  }
  function pickPax(n) {
    st.n = n;
    askTrip();
  }

  function askTrip() {
    st.step = 'trip';
    setPh('ph');
    say([T('ask_trip')], tripChips);
  }
  function pickTrip(t) {
    st.trip = t;
    askDate();
  }

  function askDate() {
    st.step = 'date';
    setPh('ph_date');
    say([T('ask_date')], dateBox);
  }
  function dateBox() {
    (function () {
      clearChips();
      var box = el('div', 'sla-chips sla-date');
      var di = el('input', 'sla-di');
      di.type = 'date';
      di.min = ymd(new Date());
      di.setAttribute('aria-label', T('ask_date'));
      var ok = el('button', 'sla-c sla-c-p');
      ok.type = 'button';
      ok.appendChild(ico('bi-check2'));
      ok.appendChild(doc.createTextNode(' ' + T('date_ok')));
      ok.addEventListener('click', function () {
        if (busy) return;
        var v = di.value;
        if (!v) { di.focus(); return; }
        if (v < di.min) { say([T('date_bad')]); return; }
        userSay(dmy(v));
        setDate(v);
      });
      var un = el('button', 'sla-c', T('date_unknown'));
      un.type = 'button';
      un.addEventListener('click', function () {
        if (busy) return;
        userSay(T('date_unknown'));
        setDate('');
      });
      box.appendChild(di);
      box.appendChild(ok);
      box.appendChild(un);
      log.appendChild(box);
      chipsBox = box;
      scroll();
    })();
  }
  function setDate(v) {
    st.date = v;
    quote();
  }

  // Yolcu sayısına uyan en ucuz araç (rezervasyon penceresindeki fiyatlar, seçilen para biriminde)
  function bestVehicle(id, n) {
    var d = DESTS[id];
    if (!d || !d.p) return null;
    var best = null;
    Object.keys(d.p).forEach(function (vid) {
      var v = VEH[vid], pr = d.p[vid];
      if (!v || !pr || !(+pr[0] > 0) || (+v.cap || 0) < n) return;
      if (!best || +pr[0] < best.p) best = { vid: vid, p: +pr[0], c: pr[1], n: v.n, cap: +v.cap };
    });
    return best;
  }
  function routeText() {
    var ap = ST.airport || 'AYT';
    return ap + (st.trip === 'rt' ? ' ⇄ ' : (RTL ? ' ← ' : ' → ')) + place(st.d);
  }
  function waSummary(best) {
    var lines = [ST.wa_hello || ''];
    lines.push(T('q_route') + ': ' + routeText());
    lines.push(T('q_pax') + ': ' + st.n);
    lines.push(T('q_trip') + ': ' + T(st.trip === 'ow' ? 'ow' : 'rt'));
    lines.push(T('q_date') + ': ' + (st.date ? dmy(st.date) : T('date_unknown')));
    if (best) {
      lines.push(T('q_veh') + ': ' + best.n);
      lines.push(T('wa_price') + ': ' + fmt(best.p * (st.trip === 'rt' ? 2 : 1), best.c));
    }
    return lines.join('\n');
  }
  function quote() {
    st.step = 'done';
    setPh('ph');
    var best = bestVehicle(st.d, st.n);
    var wa = waLink(waSummary(best));
    var after = [{ t: T('restart'), echo: false, f: restart }];
    if (!best) {
      var any = DESTS[st.d] && DESTS[st.d].p && Object.keys(DESTS[st.d].p).length;
      say([any ? T('too_many', { n: st.n }) : T('no_price')], function () {
        chips((wa ? [{ t: T('wa_btn'), href: wa }] : []).concat(after));
      });
      return;
    }
    var total = best.p * (st.trip === 'rt' ? 2 : 1);
    var card = el('div', 'sla-m sla-b sla-q');
    card.appendChild(el('div', 'sla-q-h', T('quote')));
    var dl = el('dl');
    [[T('q_route'), routeText()], [T('q_pax'), ppl(st.n)], [T('q_trip'), T(st.trip === 'ow' ? 'ow' : 'rt')],
      [T('q_date'), st.date ? dmy(st.date) : T('date_unknown')], [T('q_veh'), best.n + ' (' + T('cap', { n: best.cap }) + ')']]
      .forEach(function (r) { dl.appendChild(el('dt', '', r[0])); dl.appendChild(el('dd', '', r[1])); });
    card.appendChild(dl);
    var pr = el('div', 'sla-q-p');
    pr.appendChild(el('span', '', T('q_price')));
    pr.appendChild(el('b', '', fmt(total, best.c)));
    card.appendChild(pr);
    var note = [ST.per_vehicle, ST.cash].filter(function (s) { return s; }).join(' · ');
    if (note) card.appendChild(el('div', 'sla-q-n', note));
    say([card, T('wa_cta')], function () {
      var l = [];
      if (wa) l.push({ t: T('wa_btn'), href: wa });
      if (typeof window.slOpenBooking === 'function' || (DESTS[st.d] && DESTS[st.d].u)) {
        l.push({ t: T('book'), echo: false, f: book });
      }
      chips(l.concat(after));
    });
  }
  function book() {
    var id = st.d, n = st.n, trip = st.trip;
    close(false);
    if (typeof window.slOpenBooking === 'function') {
      window.slOpenBooking(id, { pax: n, trip: trip === 'ow' ? 'ow' : 'rt', dir: 'arr' });
    } else if (DESTS[id] && DESTS[id].u) {
      location.href = DESTS[id].u;
    }
    // Pencere kapanınca asistan kaldığı yerden devam etsin
    menuLater();
  }
  function menuLater() {
    if (chipsBox) return;
    var wa = waLink(waSummary(bestVehicle(st.d, st.n)));
    chips((wa ? [{ t: T('wa_btn'), href: wa }] : []).concat([{ t: T('restart'), echo: false, f: restart }]));
  }
  function restart() {
    var sep = el('div', 'sla-sep');
    log.appendChild(sep);
    reset();
    st.step = 'free';
    askDest();
  }

  function faqMenu() {
    st.step = 'free';
    setPh('ph');
    say([T('faq_pick')], function () {
      chips(FAQ.slice(0, 8).map(function (f) { return { t: f.q, f: function () { answerFaq(f); } }; }));
    });
  }
  // SSS cevabı; fiyat akışının ortasındaysa cevaptan sonra aynı soruya dönülür
  function answerFaq(f) {
    st.miss = 0;
    var s = st.step;
    if (s === 'dest') say([f.a, T('ask_dest')], function () { destChips(popIds(), true); });
    else if (s === 'pax') say([f.a, T('ask_pax')], paxChips);
    else if (s === 'trip') say([f.a, T('ask_trip')], tripChips);
    else if (s === 'date') say([f.a, T('ask_date')], dateBox);
    else say([f.a, T('more_q')], menuChips);
  }
  // En uygun SSS ve puanı (soruda geçen kelime 2, cevapta geçen 1 puan)
  function faqMatch(text) {
    var ut = toks(text).filter(function (w) { return !(DF[w] > DFMAX); });
    var best = null, bs = 0;
    if (!ut.length) return { f: null, s: 0 };
    FAQ.forEach(function (f) {
      var s = 0;
      ut.forEach(function (w) {
        if (f.tq.some(function (x) { return !(DF[x] > DFMAX) && wm(w, x); })) s += 2;
        else if (f.ta.some(function (x) { return !(DF[x] > DFMAX) && wm(w, x); })) s += 1;
      });
      if (s > bs) { bs = s; best = f; }
    });
    return { f: best, s: bs };
  }

  /* --- Ziyaretçinin yazdığı metin --- */
  function onText(text) {
    if (!log.childNodes.length) start();
    userSay(text);
    if (busy) { pending = text; return; }
    handleText(text);
  }
  function handleText(text) {
    text = latinDigits(text);
    var nt = norm(text);
    var step = st.step;

    if (step === 'pax') {
      var m = /\d{1,3}/.exec(text);
      if (m && +m[0] >= 1 && +m[0] <= 99) { pickPax(+m[0]); return; }
    }
    if (step === 'trip') {
      if (has(nt, KW.rt)) { pickTrip('rt'); return; }
      if (has(nt, KW.ow)) { pickTrip('ow'); return; }
    }
    if (step === 'date') {
      var dm = /^(\d{1,2})[.\/\-](\d{1,2})(?:[.\/\-](\d{2,4}))?$/.exec(text.trim());
      if (dm || (text.length <= 40 && !has(nt, KW.human) && faqMatch(text).s < 4)) {
        setDate(dm ? text.trim() : text.slice(0, 40));
        return;
      }
    }
    if (step === 'start') {
      if ((has(nt, KW.no) || nt === 'لا') && !has(nt, KW.price)) { onNo(); return; } // Arapça "لا" (hayır) yalnız tek kelimeyse
      if (has(nt, KW.yes)) { askDest(); return; }
    }

    // WhatsApp / gerçek kişi isteği
    if (has(nt, KW.human)) {
      st.miss = 0;
      var wa = waLink(st.d ? waSummary(bestVehicle(st.d, st.n)) : (ST.wa_hello || ''));
      say([T('human')], function () { chips(wa ? [{ t: T('wa_btn'), href: wa }] : []); });
      return;
    }

    var fm = faqMatch(text);
    var dests = findDest(text);

    // Bölge sorulurken yazılan bölge adı
    if (step === 'dest') {
      if (dests.length === 1) { pickDest(dests[0]); return; }
      if (dests.length > 1) { say([T('dest_many')], function () { destChips(dests, false); }); return; }
      if (fm.s >= 4) { answerFaq(fm.f); return; }
      if (has(nt, KW.price) || has(nt, KW.book)) { say([T('ask_dest')], function () { destChips(popIds(), true); }); return; }
      var waD = waLink(ST.wa_hello || '');
      say([T('dest_none', { q: text.slice(0, 40) })], function () {
        var l = popIds().map(function (id) { return { t: place(id), f: function () { pickDest(id); } }; });
        if (waD) l.push({ t: T('m_wa'), href: waD });
        chips(l);
      });
      return;
    }

    // Belirgin bir SSS sorusu (ör. "fiyatlar kişi başı mı?")
    if (fm.s >= 4) { answerFaq(fm.f); return; }

    // Kişi sayısı / yön beklenirken anlaşılmayan cevap: aynı soruyu tekrar sor (akış bozulmasın)
    if (step === 'pax') { say([T('pax_bad')], paxChips); return; }
    if (step === 'trip') { say([T('ask_trip')], tripChips); return; }

    // Fiyat / rezervasyon isteği: metinde bölge varsa doğrudan kişi sayısına geç
    if (has(nt, KW.price) || has(nt, KW.book)) {
      st.miss = 0;
      if (dests.length === 1) { st.d = dests[0]; askPax(); return; }
      askDest();
      return;
    }
    // Yalnız bölge adı yazıldıysa (ör. "Belek")
    if (dests.length === 1 && toks(text).length <= 3) { st.d = dests[0]; askPax(); return; }

    if (fm.s >= 2) { answerFaq(fm.f); return; }
    if (has(nt, KW.thanks)) { say([T('thanks')], menuChips); return; }
    if (has(nt, KW.hello) && nt.split(' ').length <= 4) { say([T('hello')], menuChips); return; }

    // Anlaşılmadı: ikinci kez olursa doğrudan WhatsApp'a yönlendir
    st.miss++;
    if (st.miss >= 2) {
      var waU = waLink(st.d ? waSummary(bestVehicle(st.d, st.n)) : (ST.wa_hello || ''));
      say([T('unknown2')], function () { chips((waU ? [{ t: T('wa_btn'), href: waU }] : []).concat([{ t: T('m_price'), f: askDest }])); });
      return;
    }
    say([T('unknown')], menuChips);
  }

  /* ------------------------------------------------------------------
   * Başlat: önce stil dosyası, sonra balon (stilsiz görünüm olmasın)
   * ------------------------------------------------------------------ */
  var built = false;
  function go() { if (!built) { built = true; build(); } }
  if (A.css) {
    var link = doc.createElement('link');
    link.rel = 'stylesheet';
    link.href = A.css;
    link.onload = go;
    link.onerror = function () {};
    doc.head.appendChild(link);
    setTimeout(function () { if (link.sheet) go(); }, 3000);
  } else {
    go();
  }
})();
