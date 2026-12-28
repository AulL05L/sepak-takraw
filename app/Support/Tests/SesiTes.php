<?php

namespace App\Support\Tests;

use App\Models\TestSession;
use Carbon\Carbon;

/**
 * Nama dan tanggal sesi tes untuk layar dan laporan.
 *
 * Workbook pelatih tidak menyebut tanggal tesnya, jadi impor memakai tanggal
 * perkiraan dan menandainya di nama sesi. Tanggal itu tetap disimpan karena
 * dipakai untuk mengurutkan, tetapi tidak pernah ditampilkan: pembaca akan
 * mengira itu tanggal sungguhan (permintaan pengguna 27 Desember 2026). Begitu
 * tanggal aslinya diisi lewat "Ubah sesi tes", tandanya hilang dan tanggalnya
 * tampil dengan sendirinya.
 */
final class SesiTes
{
    public const TANDA = ' (tanggal perkiraan)';

    public static function perkiraan(?string $label): bool
    {
        return str_ends_with((string) $label, self::TANDA);
    }

    public static function nama(?string $label): string
    {
        return self::perkiraan($label) ? substr((string) $label, 0, -strlen(self::TANDA)) : (string) $label;
    }

    /** Baris query mentah yang memuat kolom label: tandanya dipindah ke properti `perkiraan`. */
    public static function rapikan(object $baris): object
    {
        $baris->perkiraan = self::perkiraan($baris->label);
        $baris->label = self::nama($baris->label);

        return $baris;
    }

    /**
     * Tanggal yang boleh ditampilkan, atau null bila masih perkiraan.
     *
     * @param  TestSession|array{tanggal: Carbon, perkiraan: bool}  $sesi
     */
    public static function tanggal(TestSession|array $sesi, string $format = 'j M Y'): ?string
    {
        [$tanggal, $perkiraan] = $sesi instanceof TestSession
            ? [$sesi->test_date, $sesi->tanggal_perkiraan]
            : [$sesi['tanggal'], $sesi['perkiraan']];

        return $perkiraan ? null : $tanggal->translatedFormat($format);
    }

    /** Sebutan singkat di daftar per sesi: tanggalnya, atau namanya bila tanggalnya perkiraan. */
    public static function sebut(TestSession|array $sesi, string $format = 'j M Y'): string
    {
        return self::tanggal($sesi, $format) ?? self::label($sesi);
    }

    /** Nama beserta tanggalnya, atau namanya saja. */
    public static function lengkap(TestSession|array $sesi, string $format = 'j M Y'): string
    {
        return implode(' · ', array_filter([self::label($sesi), self::tanggal($sesi, $format)]));
    }

    private static function label(TestSession|array $sesi): string
    {
        return $sesi instanceof TestSession ? $sesi->label : $sesi['label'];
    }
}
