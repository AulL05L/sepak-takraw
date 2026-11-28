<?php

namespace App\Support\Benchmark;

use App\Models\TestItem;

/**
 * %Performance satu nilai terhadap benchmark (spesifikasi 9.1 dan 9.2).
 *
 * Persen yang lebih besar SELALU berarti lebih baik. Itu sebabnya item "makin
 * kecil makin baik" dibalik (benchmark / nilai), berbeda dari Excel klien yang
 * memakai nilai / benchmark untuk semua item dan membuat atlet yang lebih
 * lambat tampil lebih tinggi.
 *
 * Tidak ada pembulatan di sini: pembulatan hanya saat tampil, supaya rerata
 * dan ambang warna dihitung dari angka asli. Nilai yang tidak bisa dihitung
 * dikembalikan null, bukan 0: "belum ada acuan" bukan "nol persen".
 */
final class Persentase
{
    /** Hijau mulai dari sini. Di bawah 100 karena benchmark Excel adalah sasaran cita-cita (K-26). */
    public const AMBANG_HIJAU = 90.0;

    public const AMBANG_KUNING = 75.0;

    /** Tepat di benchmark; garis acuan pada grafik. */
    public const SETARA = 100.0;

    /**
     * Persen, 100 = tepat benchmark. null bila tidak bisa dihitung.
     *
     * Nilai nol pada item tinggi-baik tetap dihitung (0%): nol repetisi adalah
     * hasil nyata. Pada item rendah-baik nol berarti pembagian nol, dan waktu
     * 0 detik bukan hasil pengukuran yang masuk akal, jadi tidak dihitung.
     */
    public static function banding(?float $nilai, ?float $benchmark, bool $tinggiBaik): ?float
    {
        if ($nilai === null || $benchmark === null || $benchmark <= 0) {
            return null;
        }

        if ($tinggiBaik) {
            return $nilai / $benchmark * 100;
        }

        return $nilai <= 0 ? null : $benchmark / $nilai * 100;
    }

    /** @return 'hijau'|'kuning'|'merah' */
    public static function warna(float $persen): string
    {
        return match (true) {
            $persen >= self::AMBANG_HIJAU => 'hijau',
            $persen >= self::AMBANG_KUNING => 'kuning',
            default => 'merah',
        };
    }

    /**
     * Benchmark untuk gender ini; null bila gender null dan L != P (D-36).
     *
     * Tanpa gender, memilih salah satu sisi berarti menebak. Hanya bila kedua
     * target sama angka itu aman dipakai.
     */
    public static function benchmark(TestItem $item, ?string $gender): ?float
    {
        return self::dariTarget($item->target_l, $item->target_p, $gender);
    }

    /**
     * Aturan yang sama untuk pemanggil yang memegang baris mentah, bukan model.
     * Dipisah supaya aturan "tanpa gender, hanya bila kedua target sama" hidup
     * di satu tempat: dua salinan akan menjawab berbeda pada atlet tanpa gender
     * dan dua layar akan berselisih atas atlet yang sama.
     */
    public static function dariTarget(mixed $targetL, mixed $targetP, ?string $gender): ?float
    {
        $putra = $targetL === null ? null : (float) $targetL;
        $putri = $targetP === null ? null : (float) $targetP;

        return match ($gender) {
            'L' => $putra,
            'P' => $putri,
            default => $putra === $putri ? $putra : null,
        };
    }
}
