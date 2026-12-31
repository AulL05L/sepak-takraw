<?php

namespace App\Support\Benchmark;

/**
 * Perubahan satu item antara dua sesi yang atlet itu punya nilainya (spesifikasi
 * 9.9, D-40). Tidak pernah membandingkan antar item.
 */
final class Perubahan
{
    /** Belum berujukan (D-30); ditandai di layar. */
    public const AMBANG = 5.0;

    public const MAKS_CATATAN = 5;

    /**
     * (baru − lama) ÷ |lama| × 100. null bila lama nol atau salah satu null.
     * Nilai mutlak: sit and reach bisa negatif, dan dari -5 ke 2 cm itu naik.
     */
    public static function persen(?float $lama, ?float $baru): ?float
    {
        if ($lama === null || $baru === null || $lama === 0.0) {
            return null;
        }

        return ($baru - $lama) * 100.0 / abs($lama);
    }

    /**
     * Untuk mengurutkan dan mewarnai: SATU kosakata, mutu, apa pun itemnya.
     * Bukan pengganti teks(): teks() sengaja memakai dua kosakata.
     *
     * @return 'membaik'|'memburuk'
     */
    public static function arah(float $persen, bool $tinggiBaik): string
    {
        return ($persen >= 0.0) === $tinggiBaik ? 'membaik' : 'memburuk';
    }

    /**
     * Kalimat catatan. Dua kosakata, karena dua pekerjaan berbeda, dan jangan
     * disatukan:
     * - item "makin tinggi makin baik" memakai gerak angkanya, "turun"/"naik",
     *   karena di sana arah angka dan arah mutu sama;
     * - item "makin kecil makin baik" memakai mutunya, "membaik"/"memburuk",
     *   karena "Sprint 20 m naik 12%" terbaca sebagai kabar baik padahal
     *   atletnya melambat.
     * Persen selalu ditulis sebagai nilai mutlak; katanya yang membawa arah.
     * arah() adalah pengelompok tunggal untuk urutan dan warna, bukan untuk kalimat.
     */
    public static function teks(string $item, float $persen, bool $tinggiBaik, string $sesiLama): string
    {
        $kata = $tinggiBaik
            ? ($persen < 0.0 ? 'turun' : 'naik')
            : self::arah($persen, false);

        return $item.' '.$kata.' '.number_format(abs($persen), 1, ',', '.').'% dari '.$sesiLama;
    }
}
