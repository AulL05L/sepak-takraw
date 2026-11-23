<?php

namespace App\Support\Tests\Calculators;

/**
 * Estimasi 1RM dari beban dan repetisi (Epley).
 *
 * Rumus (spec bagian 9): 1RM = beban x (1 + 0.0333 x repetisi).
 * Contoh: 80 kg x 2 = 80 x 1.0666 = 85.328; 80 kg x 1 = 82.664.
 * Tidak ada kasus khusus satu repetisi.
 *
 * JANGAN "membetulkan" 0.0333 menjadi 1/30. Rumus Epley kanonik adalah
 * beban x (1 + repetisi/30), tetapi sistem ini sengaja memakai 0.0333 karena
 * itulah yang dipakai Excel klien dan spec bagian 9; angka yang keluar harus
 * cocok dengan Excel yang sudah dipakai klien. Selisihnya muncul di desimal
 * kedua mulai sekitar satu repetisi (80 kg x 1: 82.664 vs 82.667) dan membesar
 * bersama repetisi. Mengubahnya cukup lewat konstanta KONSTANTA. Pilihan ini
 * masih menunggu konfirmasi klien.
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

        $satuRm = $beban * (1 + self::KONSTANTA * $repetisi);

        // Beban atau repetisi ekstrem meluap menjadi INF; INF tidak boleh
        // tampak sebagai hasil hitungan. Kewajaran (reps 500) bukan urusan sini.
        if (! is_finite($satuRm)) {
            return Masukan::gagal('masukan_tidak_sah');
        }

        return ['value' => $satuRm, 'extra' => []];
    }
}
