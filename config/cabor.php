<?php

/*
 * Daftar cabang olahraga (cabor) PPLM yang dipantau.
 *
 * Kunci disimpan di athletes.sport, jadi JANGAN diganti setelah ada atlet
 * yang memakainya; nama dan posisi boleh diubah kapan saja. Posisi boleh
 * kosong untuk cabor yang tidak mengenal posisi.
 *
 * Cabor bertanda "(contoh)" hanya untuk uji coba sampai daftar cabor PPLM
 * yang sebenarnya diterima dari klien.
 */
return [
    'sepak_takraw' => [
        'nama' => 'Sepak Takraw',
        'posisi' => ['smash', 'umpan', 'tekong'],
    ],
    'pencak_silat' => [
        'nama' => 'Pencak Silat (contoh)',
        'posisi' => ['tanding', 'seni'],
    ],
    'bulu_tangkis' => [
        'nama' => 'Bulu Tangkis (contoh)',
        'posisi' => ['tunggal', 'ganda'],
    ],
];
