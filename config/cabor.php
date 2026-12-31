<?php

/*
 * Daftar cabang olahraga (cabor) PPLM yang dipantau.
 *
 * Kunci disimpan di athletes.sport, users.sport (cabor pelatih), dan kolom
 * sport lain, jadi JANGAN diganti setelah dipakai; nama dan posisi boleh
 * diubah kapan saja. Posisi boleh kosong untuk cabor yang tidak mengenal
 * posisi, atau yang posisinya belum diketahui.
 *
 * Sumber (20 Desember 2026): data tes fisik dari Ka Naufal untuk voli pasir,
 * badminton, karate, taekwondo, panahan, dan pencak silat; gulat menyusul 21
 * Desember 2026, tarung derajat dan wushu 23 Desember 2026. Cabor lain menyusul
 * setelah pelatihnya mengirim data: cukup ditambahkan di sini. Sepak takraw
 * adalah cabor awal sistem ini, bukan cabor contoh.
 */
return [
    'sepak_takraw' => [
        'nama' => 'Sepak Takraw',
        'posisi' => ['smash', 'umpan', 'tekong'],
    ],
    'pencak_silat' => [
        'nama' => 'Pencak Silat',
        'posisi' => ['tanding', 'seni'],
    ],
    'bulu_tangkis' => [
        'nama' => 'Bulu Tangkis',
        'posisi' => ['tunggal', 'ganda'],
    ],
    'voli_pasir' => [
        'nama' => 'Voli Pasir',
        'posisi' => [],
    ],
    'karate' => [
        'nama' => 'Karate',
        'posisi' => ['kata', 'kumite'],
    ],
    'taekwondo' => [
        'nama' => 'Taekwondo',
        'posisi' => [],
    ],
    'panahan' => [
        'nama' => 'Panahan',
        'posisi' => ['compound', 'recurve'],
    ],
    // Data profil atlet gulat diterima 21 Desember 2026.
    'gulat' => [
        'nama' => 'Gulat',
        'posisi' => [],
    ],
    // Data tes fisik keduanya diterima 23 Desember 2026.
    'tarung_derajat' => [
        'nama' => 'Tarung Derajat',
        'posisi' => [],
    ],
    'wushu' => [
        'nama' => 'Wushu',
        'posisi' => [],
    ],
];
