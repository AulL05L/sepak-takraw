<?php

namespace Database\Seeders;

use App\Models\TestItem;
use Illuminate\Database\Seeder;

/**
 * Benchmark klien untuk sepuluh item tes, dibaca dari Excel klien (21 Nov 2026,
 * docs/temuan-excel-klien.md). Putra dan putri diisi angka yang sama (D-28)
 * karena Excel hanya punya satu angka per item; T Test sudah terpisah 10 dan 11
 * dari TestItemSeeder (K-3) dan tidak disentuh.
 *
 * 1 Leg Balance: Excel menulis 1 (menit), sistem menyimpan detik, jadi 60.
 * Tujuh item 1RM sengaja tidak ada: Excel tidak memuat acuannya, dan angka
 * karangan di naskah tesis lebih buruk daripada sel "belum ada acuan" (D-26).
 * Y-Shaped Test (nonaktif) diisi hanya agar impor historis P7 punya acuannya;
 * tidak ada layar yang memakainya dan sparkline tetap diskalakan terhadap
 * rentang item itu sendiri (K-21).
 *
 * Data acuan, bukan data contoh: tanpa penjagaan produksi, sama seperti
 * TestItemSeeder. Idempoten, dan hanya menulis kolom yang masih null, per
 * kolom bukan per baris, supaya angka yang diubah operator tidak tertimpa
 * (D-32) dan baris yang setengah terisi tetap dilengkapi.
 */
class TestItemBenchmarkSeeder extends Seeder
{
    /**
     * Nama item => benchmark putra dan putri.
     *
     * @var array<string, float>
     */
    private const BENCHMARK = [
        'Sit and reach' => 28.0,
        '1 Leg Balance' => 60.0,
        'Vertical jump' => 70.0,
        'Sprint 20 m' => 2.8,
        'Push up 1 menit' => 60.0,
        'Sit up 2 menit' => 105.0,
        '1 Leg Squat 1 menit' => 30.0,
        'RAST 6 × 35 m' => 700.0,
        'Bleep test' => 55.0,
        'Y-Shaped Test' => 2.0,
    ];

    public function run(): void
    {
        foreach (self::BENCHMARK as $nama => $nilai) {
            $item = TestItem::query()->where('name', $nama)->first();

            if ($item === null) {
                continue;
            }

            $item->target_l ??= $nilai;
            $item->target_p ??= $nilai;
            $item->save();
        }
    }
}
