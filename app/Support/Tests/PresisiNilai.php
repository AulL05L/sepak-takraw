<?php

namespace App\Support\Tests;

/**
 * Satu-satunya tempat yang memutuskan berapa desimal nilai tes tersimpan
 * ditampilkan.
 *
 * Alasan ia harus satu tempat: layar pengisian dan dasbor memperlihatkan ANGKA
 * TERSIMPAN YANG SAMA. Dulu layar pengisian selalu dua desimal sementara dasbor
 * memakai aturan per satuan, sehingga satu hasil RAST terbaca 622,45 W di satu
 * layar dan 622,4 W di layar lain. Klaim pokok instrumen ini adalah bahwa ia
 * mereproduksi angka klien; dua angka berbeda untuk satu nilai merusak klaim itu
 * sebelum pertanyaan pertama diajukan.
 *
 * Aturannya: dua desimal untuk satuan detik dan meter, satu desimal untuk sisanya.
 * Itu presisi alat ukurnya, bukan presisi float. Waktu dicatat stopwatch sampai
 * seperseratus detik, jadi 3,25 detik berbeda nyata dari 3,26. Sisanya (cm, kg,
 * watt, kali, level) diukur meteran, timbangan, dan hitungan: satu desimal sudah
 * melampaui ketelitiannya, dan dua desimal menjanjikan ketelitian yang tidak
 * pernah ada pada pengukurannya. Aturan ini juga yang sudah dipakai dasbor dan
 * workbook klien, jadi yang berubah adalah layar pengisian, bukan angka.
 *
 * Pembulatan hanya terjadi saat tampil; yang disimpan tetap nilai penuh.
 */
class PresisiNilai
{
    /** Satuan yang dicatat sampai seperseratus. */
    private const SATUAN_DUA_DESIMAL = ['detik', 'm', 'm/detik'];

    public static function desimal(?string $unit): int
    {
        return in_array($unit, self::SATUAN_DUA_DESIMAL, true) ? 2 : 1;
    }

    /** Teks berformat Indonesia (koma desimal, titik ribuan). */
    public static function teks(float $nilai, ?string $unit): string
    {
        return number_format($nilai, self::desimal($unit), ',', '.');
    }
}
