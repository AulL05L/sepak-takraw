<?php

namespace App\Support\Tests\Calculators;

/**
 * Estimasi 1RM dari beban dan repetisi (Epley).
 *
 * Rumus (spec bagian 9): 1RM = beban x (1 + 0.0333 x repetisi).
 * Konstanta 0.0333 dipakai persis seperti di spec dan Excel klien, BUKAN 1/30
 * (0.03333...). Contoh: 80 kg x 2 = 80 x 1.0666 = 85.328; 80 kg x 1 = 82.664.
 * Tidak ada kasus khusus satu repetisi.
 *
 * Masukan: ['load' => kg, 'reps' => repetisi].
 * - hilang atau bukan angka              -> 'masukan_tidak_lengkap'
 * - beban nol/negatif, repetisi negatif  -> 'masukan_tidak_sah'
 */
class EpleyCalculator implements Calculator
{
    private const KONSTANTA = 0.0333;

    public function compute(array $inputs, ?float $bodyWeightKg): array
    {
        $beban = Masukan::ambil($inputs, 'load');
        $repetisi = Masukan::ambil($inputs, 'reps');

        if ($beban === null || $repetisi === null) {
            return Masukan::gagal('masukan_tidak_lengkap');
        }

        if ($beban <= 0 || $repetisi < 0) {
            return Masukan::gagal('masukan_tidak_sah');
        }

        return [
            'value' => $beban * (1 + self::KONSTANTA * $repetisi),
            'extra' => [],
        ];
    }
}
