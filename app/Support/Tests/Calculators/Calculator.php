<?php

namespace App\Support\Tests\Calculators;

/**
 * Kontrak kalkulator tipe hitung tes fisik: masukan mentah lapangan menjadi
 * satu angka. Kalkulator murni: tanpa basis data, tanpa config, tanpa waktu.
 *
 * Kalkulator tidak pernah melempar exception karena data lapangan yang buruk
 * dan tidak pernah mengembalikan angka tak masuk akal. Bila angka tidak dapat
 * dihitung, hasilnya `['value' => null, 'extra' => ['alasan' => '<kode>']]`.
 * Kode alasan dipakai tampilan, jadi tulisannya tidak boleh diubah sembarangan.
 * Angka dikembalikan tanpa pembulatan; pembulatan adalah urusan penyimpanan
 * dan tampilan.
 *
 * Kunci masukan ($inputs) per CalcType. Angka boleh int, float, atau teks
 * numerik; null, teks kosong, dan teks bukan angka dianggap tidak ada.
 * - Single    : 'value' (angka, wajib)
 * - Bilateral : 'value' (angka, wajib); dipanggil sekali per sisi
 * - Rast      : 'times' (array tepat enam angka, detik, wajib) dan $bodyWeightKg (wajib)
 * - Bleep     : 'level' (angka, wajib), 'shuttle' (angka, wajib)
 * - Epley     : 'load' (angka, kg, wajib), 'reps' (angka, wajib)
 *
 * Kunci extra saat value terisi:
 * - Rast : 'powers' (array<int, float>, enam daya sprint dalam watt, urutan sprint),
 *          'max' (float, daya tertinggi), 'min' (float, daya terendah),
 *          'fatigue_index' (float, watt per detik)
 * - Single, Bilateral, Bleep, Epley: extra kosong ([])
 *
 * Kalkulator hanya memeriksa kesahihan masukan, bukan kewajarannya (reps 500
 * dihitung apa adanya); batas kewajaran adalah urusan validasi formulir.
 *
 * Kode extra['alasan'] saat value null (satu-satunya kode yang boleh muncul):
 * - berat_belum_diisi    : RAST, berat badan null
 * - berat_tidak_sah      : RAST, berat nol, negatif, NAN, tak berhingga, atau daya meluap
 * - waktu_tidak_lengkap  : RAST, 'times' hilang, bukan array, bukan tepat enam, atau ada yang bukan angka
 * - waktu_tidak_sah      : RAST, ada waktu di bawah 1 detik (termasuk nol dan negatif)
 * - level_tidak_sah      : Bleep, level nol atau negatif, shuttle negatif, atau hasil meluap
 * - masukan_tidak_sah    : Epley, beban nol atau negatif, repetisi negatif, atau hasil meluap
 * - masukan_tidak_lengkap: Single, Bilateral, Bleep, Epley, kunci hilang atau bukan angka
 */
interface Calculator
{
    /**
     * @param  array<string, mixed>  $inputs  masukan mentah, kuncinya ditentukan tiap kalkulator
     * @param  float|null  $bodyWeightKg  berat badan atlet (kg); hanya RAST yang memakainya
     * @return array{value: float|null, extra: array<string, mixed>}
     */
    public function compute(array $inputs, ?float $bodyWeightKg): array;
}
