<?php

namespace App\Support\Tests\Calculators;

/**
 * RAST (Running-based Anaerobic Sprint Test): enam lari 35 m.
 *
 * Rumus (spec bagian 9): daya sprint P_i = (berat x 35^2) / t_i^3, dalam watt.
 * Contoh: 67.8 kg, t = 5.11 s: 67.8 x 1225 / 5.11^3 = 83055 / 133.4328 = 622.448.
 *
 * `value` adalah rerata keenam daya. `extra` memuat `powers` (enam daya sesuai
 * urutan sprint), `max`, `min`, dan `fatigue_index`.
 *
 * Indeks kelelahan (FI) didefinisikan seperti di spec bagian 9:
 *   FI = (P_max - P_min) / jumlah keenam waktu   (watt per detik)
 * Definisi lain ada di literatur (misalnya dibagi waktu sprint terakhir atau
 * berbasis persen); yang dipakai di sini hanya definisi spec ini.
 *
 * Masukan: ['times' => [enam waktu dalam detik]] dan berat badan atlet (kg).
 * Pemeriksaan dilakukan berurutan dan SEBELUM aritmetika apa pun:
 * - berat null                       -> 'berat_belum_diisi'
 * - berat nol atau negatif           -> 'berat_tidak_sah'
 * - waktu bukan tepat enam angka     -> 'waktu_tidak_lengkap'
 * - ada waktu nol atau negatif       -> 'waktu_tidak_sah'
 * Waktu nol membagi dengan nol; waktu negatif menghasilkan daya negatif yang
 * tampak seperti data sungguhan, maka keduanya ditolak.
 */
class RastCalculator implements Calculator
{
    /** Jarak tiap sprint, meter. */
    private const JARAK = 35;

    /** Jumlah sprint yang disyaratkan. */
    private const JUMLAH_SPRINT = 6;

    public function compute(array $inputs, ?float $bodyWeightKg): array
    {
        if ($bodyWeightKg === null) {
            return Masukan::gagal('berat_belum_diisi');
        }

        if (! is_finite($bodyWeightKg) || $bodyWeightKg <= 0) {
            return Masukan::gagal('berat_tidak_sah');
        }

        $mentah = $inputs['times'] ?? null;

        if (! is_array($mentah) || count($mentah) !== self::JUMLAH_SPRINT) {
            return Masukan::gagal('waktu_tidak_lengkap');
        }

        $waktu = array_map(Masukan::angka(...), array_values($mentah));

        if (in_array(null, $waktu, true)) {
            return Masukan::gagal('waktu_tidak_lengkap');
        }

        foreach ($waktu as $detik) {
            if ($detik <= 0) {
                return Masukan::gagal('waktu_tidak_sah');
            }
        }

        $daya = array_map(
            fn (float $detik): float => ($bodyWeightKg * self::JARAK ** 2) / $detik ** 3,
            $waktu,
        );

        // Waktu sangat kecil (mis. 1e-200) menghasilkan INF: bukan data lapangan.
        foreach ($daya as $nilai) {
            if (! is_finite($nilai)) {
                return Masukan::gagal('waktu_tidak_sah');
            }
        }

        $maks = max($daya);
        $min = min($daya);

        return [
            'value' => array_sum($daya) / self::JUMLAH_SPRINT,
            'extra' => [
                'powers' => $daya,
                'max' => $maks,
                'min' => $min,
                'fatigue_index' => ($maks - $min) / array_sum($waktu),
            ],
        ];
    }
}
