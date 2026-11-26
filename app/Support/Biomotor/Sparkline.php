<?php

namespace App\Support\Biomotor;

/**
 * Geometri sparkline satu item tes. Aturan intinya satu: makin tinggi titik di
 * layar, makin BAIK nilainya, untuk setiap item. Item "rendah baik" (Sprint,
 * T Test) memetakan nilai terkecil ke puncak, sehingga pelatih membaca semua
 * grafik dengan cara yang sama tanpa mengecek arah tiap item.
 */
final class Sparkline
{
    public const LEBAR = 160;

    public const TINGGI = 56;

    private const TEPI_X = 8;

    private const TEPI_Y = 8;

    /**
     * Kebaikan relatif nilai dalam rentang item itu sendiri: 0.0 terburuk, 1.0
     * terbaik. Rentang nol (semua nilai sama) menjadi 0.5, garis datar di tengah.
     */
    public static function baik(float $nilai, float $min, float $maks, bool $tinggiBaik): float
    {
        if ($maks - $min <= 0.0) {
            return 0.5;
        }

        $relatif = ($nilai - $min) / ($maks - $min);

        return $tinggiBaik ? $relatif : 1.0 - $relatif;
    }

    /** Koordinat y di SVG: kebaikan 1.0 di tepi atas, 0.0 di tepi bawah. */
    public static function y(float $baik): float
    {
        return round(self::TEPI_Y + (1.0 - $baik) * (self::TINGGI - 2 * self::TEPI_Y), 1);
    }

    /** Koordinat x untuk sesi ke-$indeks dari $jumlah; satu sesi saja jatuh di tengah. */
    public static function x(int $indeks, int $jumlah): float
    {
        if ($jumlah <= 1) {
            return self::LEBAR / 2;
        }

        return round(self::TEPI_X + $indeks * (self::LEBAR - 2 * self::TEPI_X) / ($jumlah - 1), 1);
    }

    /**
     * Memecah deret titik menjadi ruas polyline. Titik dengan y null adalah celah
     * (tidak ada pengukuran) dan memutus garis: garis tidak pernah menyambung
     * lewat nilai yang tidak diketahui. Ruas dengan satu titik tidak digambar
     * sebagai garis (titiknya tetap digambar sebagai lingkaran oleh pemanggil).
     *
     * @param  list<array{x: float|int, y: float|int|null}>  $titik
     * @return list<string> tiap ruas berformat "x,y x,y ..."
     */
    public static function ruas(array $titik): array
    {
        $ruas = [];
        $jalan = [];

        foreach ($titik as $t) {
            if ($t['y'] === null) {
                if (count($jalan) >= 2) {
                    $ruas[] = implode(' ', $jalan);
                }
                $jalan = [];

                continue;
            }

            $jalan[] = $t['x'].','.$t['y'];
        }

        if (count($jalan) >= 2) {
            $ruas[] = implode(' ', $jalan);
        }

        return $ruas;
    }
}
