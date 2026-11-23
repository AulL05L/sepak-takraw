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
