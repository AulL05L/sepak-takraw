<?php

namespace App\Support\Benchmark;

/**
 * Asimetri kanan-kiri satu item bilateral (spesifikasi 9.8). Atlet dibandingkan
 * dengan dirinya sendiri, jadi tidak butuh benchmark: item tanpa benchmark
 * (1RM Leg Extension) tetap bisa diperiksa asimetrinya.
 *
 * Pembaginya sisi yang LEBIH BESAR, bukan sisi tertentu, supaya hasilnya tidak
 * bergantung pada sisi mana yang disebut dulu.
 *
 * Sisi yang tidak ada adalah null dan bukan nol (D-31): satu sisi terukur dan
 * sisi lain belum bukan asimetri 100%, melainkan belum diketahui.
 */
final class Asimetri
{
    /** Belum berujukan (D-30); ditandai di layar. */
    public const AMBANG = 10.0;

    /** |kanan − kiri| ÷ maks(kanan,kiri) × 100. null bila satu sisi hilang atau keduanya nol. */
    public static function persen(?float $kanan, ?float $kiri): ?float
    {
        if ($kanan === null || $kiri === null) {
            return null;
        }

        $maks = max($kanan, $kiri);

        // Keduanya nol: tidak ada sisi yang bisa menjadi pembagi. Nilai negatif tidak mungkin pada tes ini.
        if ($maks <= 0.0) {
            return null;
        }

        return abs($kanan - $kiri) * 100.0 / $maks;
    }

    public static function ditandai(?float $persen): bool
    {
        return $persen !== null && $persen >= self::AMBANG;
    }
}
