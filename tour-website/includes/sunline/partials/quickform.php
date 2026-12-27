<?php
/**
 * Hızlı fiyat formu (NEREDEN / NEREYE / YOLCU: yetişkin + çocuk) + güven rozetleri — temadaki .qf kutusu
 * İsteğe bağlı değişken: $preselect (bölge id) — transfer sayfasında "NEREYE" hazır seçili gelir
 */
$g = sl_section('global');
$dests = sl_bookable_destinations(false);
$maxPax = 1;
foreach (sl_vehicles() as $v) $maxPax = max($maxPax, (int)$v['cap']);
$maxPax = min(max($maxPax, 8), 20);
$pre = isset($preselect) ? (int)$preselect : 0;
$opts = function ($selectedAirport, $selectedDest) use ($dests) {
    $h = '<option value="">' . sl_e('sel') . '</option>';
    $h .= '<option value="ayt"' . ($selectedAirport ? ' selected' : '') . '>' . sl_e('airport') . '</option>';
    foreach ($dests as $d) {
        $h .= '<option value="' . (int)$d['id'] . '"' . ($selectedDest === (int)$d['id'] ? ' selected' : '') . '>' . e($d['place']) . '</option>';
    }
    return $h;
};
// Yolcu kutusu (Sezer, 2026-12-27): tıklanınca Yetişkin / Çocuk için − / + satırları açılır;
// sayılar rezervasyon penceresinin 1. adımına hazır gelir
$step = function ($id, $label, $val, $min) use ($maxPax) {
    $l = e($label);
    return '<div class="qst"><span class="qst-l" id="' . $id . 'L">' . $l . '</span>'
        . '<span class="qst-c" role="group" aria-labelledby="' . $id . 'L" data-min="' . (int)$min . '" data-max="' . (int)$maxPax . '">'
        . '<button type="button" data-q="-" aria-label="' . $l . ' −"' . ($val <= $min ? ' disabled' : '') . '>−</button>'
        . '<output id="' . $id . '" aria-live="polite">' . (int)$val . '</output>'
        . '<button type="button" data-q="+" aria-label="' . $l . ' +">+</button></span></div>';
};
// Kutudaki özet yazı ("2 Yetişkin, 1 Çocuk") için sayıya göre kelimeler (Intl.PluralRules sınıfları)
$paxWords = [
    'tr' => ['a' => ['other' => 'Yetişkin'], 'c' => ['other' => 'Çocuk']],
    'en' => ['a' => ['one' => 'Adult', 'other' => 'Adults'], 'c' => ['one' => 'Child', 'other' => 'Children']],
    'de' => ['a' => ['one' => 'Erwachsener', 'other' => 'Erwachsene'], 'c' => ['one' => 'Kind', 'other' => 'Kinder']],
    'ru' => ['a' => ['one' => 'взрослый', 'other' => 'взрослых'], 'c' => ['one' => 'ребёнок', 'few' => 'ребёнка', 'other' => 'детей']],
    'ar' => ['a' => ['few' => 'بالغين', 'many' => 'بالغًا', 'other' => 'بالغ'], 'c' => ['few' => 'أطفال', 'many' => 'طفلًا', 'other' => 'طفل']],
];
$pw = $paxWords[getCurrentLang()] ?? $paxWords['en'];
?>
<div class="qf">
  <div class="row g-3 align-items-end">
    <div class="col-md-6 col-lg-3"><label class="d-block" for="qFrom"><?= sl_e('from') ?></label><select class="form-select" id="qFrom"><?= $opts($pre > 0, 0) ?></select></div>
    <div class="col-md-6 col-lg-3"><label class="d-block" for="qTo"><?= sl_e('to') ?></label><select class="form-select" id="qTo"><?= $opts(false, $pre) ?></select></div>
    <div class="col-md-6 col-lg-4 qpx" id="qPx" data-w="<?= e(json_encode($pw, JSON_UNESCAPED_UNICODE)) ?>">
      <label class="d-block" id="qPxL" for="qPxB"><?= sl_e('pax') ?></label>
      <button type="button" class="qpx-b" id="qPxB" aria-expanded="false" aria-controls="qPxP" aria-labelledby="qPxL qPxT"><i class="bi bi-people"></i><span id="qPxT">1 <?= e($pw['a']['one'] ?? $pw['a']['other']) ?></span><b id="qPxN" aria-hidden="true">1</b></button>
      <div class="qpx-p" id="qPxP" hidden><?= $step('qPax', sl_t('adults'), 1, 1) ?><?= $step('qKids', sl_t('children'), 0, 0) ?></div>
    </div>
    <div class="col-md-6 col-lg-2"><button type="button" class="btn btn-cta w-100" style="padding:.72rem" id="qBtn"><?= sl_e('see') ?></button></div>
  </div>
  <?php if (trim((string)($g['note'] ?? '')) !== ''): ?>
  <div class="qf-note" id="qNote"><i class="bi bi-person-arms-up" style="color:var(--accent)"></i><span><?= e($g['note']) ?></span></div>
  <?php else: ?>
  <div class="qf-note" id="qNote"><span></span></div>
  <?php endif; ?>
  <?php if (!empty($g['trust']) && is_array($g['trust'])): ?>
  <div class="trust">
    <?php foreach ($g['trust'] as $tr): if (trim((string)($tr['t'] ?? '')) === '') continue; ?>
    <span><i class="bi <?= e($tr['i'] ?? 'bi-check2-circle') ?>"></i><?= e($tr['t']) ?></span>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</div>
