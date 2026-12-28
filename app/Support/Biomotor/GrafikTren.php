<?php

namespace App\Support\Biomotor;

/**
 * Grafik tren di pop-up: titik per sesi tes, plus garis skala mendatar dengan
 * angkanya. Berbeda dari Sparkline yang hanya menunjukkan bentuk, di sini
 * nilainya harus bisa dibaca dari garisnya.
 *
 * Skalanya mengikuti nilai tiap tes, bukan dipatok 0 sampai 100, karena
 * satuannya berbeda-beda (cm, detik, kg, kali). Jaraknya selalu bilangan bulat
 * yang enak dibaca: kelipatan 1, 2, atau 5. Arahnya sama dengan Sparkline:
 * titik lebih tinggi selalu lebih baik, jadi pada tes waktu angka kecil di atas.
 */
final class GrafikTren
{
    public const LEBAR = Sparkline::LEBAR;

    public const TINGGI = 64;

    private const TEPI_Y = 5;

    /**
     * @param  array<string, list<float|null>>  $seri  sisi => nilai per sesi, null bila tidak diuji
     * @param  ?float  $target  ikut dimuat di skala supaya jaraknya terlihat
     * @return array{garis: list<array{y: float, teks: string}>, titik: array<string, list<array{x: float, y: ?float}>>, ruas: array<string, list<string>>, target: ?float}
     */
    public static function susun(array $seri, bool $tinggiBaik, int $desimal, ?float $target = null): array
    {
        $nyata = array_values(array_filter(array_merge(...array_values($seri)), fn (?float $v) => $v !== null));
        $kosong = $nyata === [];
        if (! $kosong && $target !== null) {
            $nyata[] = $target;
        }

        [$bawah, $langkah, $jumlah] = $kosong ? [0.0, 1.0, 0] : self::skala(min($nyata), max($nyata), 10 ** -$desimal);
        $atas = $bawah + $jumlah * $langkah;
        $y = fn (float $v): float => round(self::TEPI_Y + (1.0 - Sparkline::baik($v, $bawah, $atas, $tinggiBaik)) * (self::TINGGI - 2 * self::TEPI_Y), 1);

        $garis = [];
        $koma = max(0, (int) -floor(log10($langkah) + 1e-9));
        for ($n = 0; ! $kosong && $n <= $jumlah; $n++) {
            $v = $bawah + $n * $langkah;
            $garis[] = ['y' => $y($v), 'teks' => number_format($v, $koma, ',', '.')];
        }

        $titik = [];
        $ruas = [];
        foreach ($seri as $sisi => $nilai) {
            $titik[$sisi] = array_map(fn (int $n, ?float $v) => [
                'x' => (float) Sparkline::x($n, count($nilai)),
                'y' => $v === null ? null : $y($v),
            ], array_keys($nilai), $nilai);
            $ruas[$sisi] = Sparkline::ruas($titik[$sisi]);
        }

        return [
            'garis' => $tinggiBaik ? array_reverse($garis) : $garis,
            'titik' => $titik,
            'ruas' => $ruas,
            'target' => $kosong || $target === null ? null : $y($target),
        ];
    }

    /**
     * Garis terbawah, jarak antargaris, dan banyaknya jarak. Paling banyak lima
     * jarak, supaya angkanya tidak berdempetan di layar HP.
     *
     * @return array{0: float, 1: float, 2: int}
     */
    private static function skala(float $min, float $maks, float $terkecil): array
    {
        $rentang = $maks > $min ? $maks - $min : abs($maks) * 0.1;
        $kasar = max($rentang / 4, $terkecil);
        $pangkat = 10 ** floor(log10($kasar) + 1e-9);
        $langkah = 10 * $pangkat;
        foreach ([1, 2, 5] as $kali) {
            if ($kasar <= $kali * $pangkat * (1 + 1e-9)) {
                $langkah = $kali * $pangkat;
                break;
            }
        }

        // round() dulu: 3,27 / 0,01 di komputer adalah 327,00000000000006.
        $dari = (int) floor(round($min / $langkah, 6));
        $sampai = (int) ceil(round($maks / $langkah, 6));
        if ($dari === $sampai) {
            $dari -= $min > 0 ? 1 : 0;
            $sampai++;
        }

        return [$dari * $langkah, $langkah, $sampai - $dari];
    }
}
