<?php

namespace App\Support\Tests\Calculators;

/**
 * Bleep test (lari multitahap) menjadi estimasi VO2max (ml/kg/menit).
 *
 * Rumus (spec bagian 9), L = level dan S = jumlah shuttle pada level itu:
 *   VO2max = 3.46 x (L + S / (L x 0.4325 + 7.0048)) + 12.2
 * Contoh: L 8, S 6: 3.46 x (8 + 6 / 10.4648) + 12.2 = 41.8638.
 *
 * Masukan: ['level' => angka, 'shuttle' => angka].
 * - level atau shuttle hilang atau bukan angka -> 'masukan_tidak_lengkap'
 * - level nol atau negatif, atau shuttle negatif -> 'level_tidak_sah'
 *   (level nol belum pernah dimulai; shuttle nol sah, artinya baru masuk level)
 * Dengan level positif, penyebut L x 0.4325 + 7.0048 selalu positif, jadi tidak
 * ada pembagian dengan nol.
 */
class BleepCalculator implements Calculator
{
    public function compute(array $inputs, ?float $bodyWeightKg): array
    {
        $level = Masukan::ambil($inputs, 'level');
        $shuttle = Masukan::ambil($inputs, 'shuttle');

        if ($level === null || $shuttle === null) {
            return Masukan::gagal('masukan_tidak_lengkap');
        }

        if ($level <= 0 || $shuttle < 0) {
            return Masukan::gagal('level_tidak_sah');
        }

        $vo2max = 3.46 * ($level + $shuttle / ($level * 0.4325 + 7.0048)) + 12.2;

        // Level atau shuttle ekstrem (mis. 1e308) meluap menjadi INF; INF tidak
        // boleh tampil sebagai hasil hitungan.
        if (! is_finite($vo2max)) {
            return Masukan::gagal('level_tidak_sah');
        }

        return ['value' => $vo2max, 'extra' => []];
    }
}
