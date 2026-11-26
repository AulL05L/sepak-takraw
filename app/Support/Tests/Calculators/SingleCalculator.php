<?php

namespace App\Support\Tests\Calculators;

/**
 * Satu pengukuran apa adanya. Masukan: ['value' => angka].
 * Null dengan alasan 'masukan_tidak_lengkap' bila angkanya hilang atau bukan angka.
 */
class SingleCalculator implements Calculator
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
