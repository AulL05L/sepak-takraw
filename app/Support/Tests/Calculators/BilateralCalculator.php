<?php

namespace App\Support\Tests\Calculators;

/**
 * Pengukuran per sisi. Dipanggil sekali untuk tiap baris sisi (kanan, kiri) dan
 * nilainya sama dengan masukannya. Sengaja TIDAK merata-ratakan kedua sisi:
 * spec menggambar kanan dan kiri sebagai dua garis karena selisihnya sering
 * justru temuannya. Masukan: ['value' => angka].
 */
class BilateralCalculator implements Calculator
{
    public function compute(array $inputs, ?float $bodyWeightKg): array
    {
        $angka = Masukan::ambil($inputs, 'value');

        if ($angka === null) {
            return Masukan::gagal('masukan_tidak_lengkap');
        }

        return ['value' => $angka, 'extra' => []];
    }
}
