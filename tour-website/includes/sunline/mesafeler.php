<?php
/**
 * Antalya Havalimanı (AYT) → bölge mesafe + tahmini süre
 * Kaynak: claudesidian/01_Projects/SunLine-VIP-Transfer/mesafeler.md (OSM/OSRM, 2026-12-04)
 * Anahtar: destinations.id (panel Yeni Rezervasyon > Transfer bölge id'si — mesafeler.md ile doğrulandı)
 * Değer: 'km' => [alt, üst] (yol km) · 'min' => [alt, üst] (tahmini sürüş dakikası, aralıklı)
 * Not: süreler trafiğe göre değişebilir; müşteriye aralık + "trafiğe göre değişebilir" olarak gösterilir.
 * Değer güncellemesi gerekirse yalnız bu dosya düzenlenir (kod/çeviri değişmez).
 */
return [
    1  => ['km' => [61, 68],   'min' => [60, 70]],    // Side
    2  => ['km' => [60, 62],   'min' => [55, 65]],    // Kumköy
    6  => ['km' => [54, 58],   'min' => [50, 60]],    // Çolaklı
    7  => ['km' => [57, 61],   'min' => [55, 65]],    // Evrenseki
    8  => ['km' => [68, 74],   'min' => [60, 70]],    // Sorgun
    11 => ['km' => [80, 85],   'min' => [65, 80]],    // Kızılağaç
    12 => ['km' => [122, 130], 'min' => [105, 120]],  // Alanya (merkez)
    13 => ['km' => [13, 18],   'min' => [25, 35]],    // Kundu
    14 => ['km' => [15, 17],   'min' => [20, 30]],    // Lara
    15 => ['km' => [80, 85],   'min' => [65, 80]],    // Kızılot
    16 => ['km' => [95, 100],  'min' => [75, 90]],    // Okurcalar
    17 => ['km' => [100, 108], 'min' => [80, 95]],    // Avsallar
    18 => ['km' => [105, 110], 'min' => [85, 100]],   // Türkler
    19 => ['km' => [30, 35],   'min' => [35, 45]],    // Belek
    20 => ['km' => [55, 63],   'min' => [55, 70]],    // Kemer
    21 => ['km' => [75, 78],   'min' => [65, 80]],    // Tekirova
    22 => ['km' => [65, 68],   'min' => [60, 75]],    // Çamyuva
    23 => ['km' => [65, 67],   'min' => [60, 70]],    // Kiriş
    24 => ['km' => [43, 47],   'min' => [45, 55]],    // Beldibi
    25 => ['km' => [40, 44],   'min' => [45, 55]],    // Boğazkent
    26 => ['km' => [50, 54],   'min' => [45, 55]],    // Gündoğdu
    27 => ['km' => [18, 20],   'min' => [20, 30]],    // Şirinyalı
    28 => ['km' => [27, 30],   'min' => [30, 40]],    // Kadriye
    29 => ['km' => [205, 215], 'min' => [180, 210]],  // Fethiye (Muğla)
    30 => ['km' => [140, 148], 'min' => [115, 135]],  // Kargıcak
    31 => ['km' => [50, 54],   'min' => [50, 60]],    // Göynük
    36 => ['km' => [22, 25],   'min' => [25, 35]],    // Konyaaltı
    38 => ['km' => [113, 120], 'min' => [90, 105]],   // Konaklı
    39 => ['km' => [86, 92],   'min' => [70, 85]],    // Çenger
    40 => ['km' => [137, 144], 'min' => [110, 130]],  // Mahmutlar
];
