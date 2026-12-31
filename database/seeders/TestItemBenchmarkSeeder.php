<?php

namespace Database\Seeders;

use App\Models\TestItem;
use App\Support\Cabor\Cabor;
use Illuminate\Database\Seeder;

/**
 * Benchmark klien untuk sepuluh item tes, dibaca dari Excel klien (21 Nov 2026,
 * docs/temuan-excel-klien.md). Putra dan putri punya angka sendiri-sendiri:
 * kolom Benchmark di Excel berbeda pada baris atlet putri. (Sampai 26 Desember
 * 2026 keduanya diisi angka putra karena salah baca, D-28.) T Test sudah
 * terpisah 10 dan 11 dari TestItemSeeder (K-3) dan tidak disentuh.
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
     * Nama item => benchmark [putra, putri].
     *
     * @var array<string, array{float, float}>
     */
    private const BENCHMARK = [
        'Sit and reach' => [28.0, 30.0],
        '1 Leg Balance' => [60.0, 60.0],
        'Vertical jump' => [70.0, 60.0],
        'Sprint 20 m' => [2.8, 3.0],
        'Push up 1 menit' => [60.0, 50.0],
        'Sit up 2 menit' => [105.0, 105.0],
        '1 Leg Squat 1 menit' => [30.0, 28.0],
        'RAST 6 × 35 m' => [700.0, 500.0],
        'Bleep test' => [55.0, 50.0],
        'Y-Shaped Test' => [2.0, 2.0],
    ];

    public function run(): void
    {
        foreach (self::BENCHMARK as $nama => [$putra, $putri]) {
            $item = TestItem::query()->untukCabor(Cabor::BAWAAN)->where('name', $nama)->first();

            if ($item === null) {
                continue;
            }

            $item->target_l ??= $putra;
            $item->target_p ??= $putri;
            $item->save();
        }
    }
}
