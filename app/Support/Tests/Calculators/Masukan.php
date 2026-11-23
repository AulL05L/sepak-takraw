<?php

namespace App\Support\Tests\Calculators;

/**
 * Pembaca masukan mentah untuk kalkulator. Satu-satunya tempat yang memutuskan
 * apa yang dianggap "angka": int, float, atau teks numerik yang berhingga.
 * Null, teks kosong, teks bukan angka, array, INF, dan NAN semuanya bukan angka.
 */
final class Masukan
{
    /**
     * Hasil kalkulator yang gagal: nilai null beserta kode alasannya.
     *
     * @return array{value: null, extra: array{alasan: string}}
     */
    public static function gagal(string $alasan): array
    {
        return ['value' => null, 'extra' => ['alasan' => $alasan]];
    }

    /** Angka dari satu nilai mentah, atau null bila bukan angka. */
    public static function angka(mixed $nilai): ?float
    {
        if (! is_int($nilai) && ! is_float($nilai) && ! (is_string($nilai) && is_numeric($nilai))) {
            return null;
        }

        $angka = (float) $nilai;

        return is_finite($angka) ? $angka : null;
    }

    /**
     * Angka pada kunci $kunci, atau null bila kunci hilang atau bukan angka.
     *
     * @param  array<string, mixed>  $inputs
     */
    public static function ambil(array $inputs, string $kunci): ?float
    {
        return self::angka($inputs[$kunci] ?? null);
    }
}
