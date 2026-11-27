<?php

namespace App\Support\Benchmark;

/**
 * Geometri radar profil atlet, saudara Sparkline: fungsi statis murni, tanpa
 * pustaka grafik. Sumbu pertama lurus ke atas dan sumbu berikutnya searah
 * jarum jam, urutannya tetap untuk semua atlet supaya dua bentuk bisa
 * dibandingkan sekilas.
 *
 * Skala 0 sampai SKALA_MAKS persen dari pusat ke tepi. Persen 100 (benchmark,
 * Persentase::SETARA) jatuh di cincin tersendiri, jadi yang melampaui
 * benchmark tampak di luar cincin, bukan terpotong di tepi.
 */
final class Radar
{
    public const LEBAR = 320;

    public const TINGGI = 320;

    /** Persen yang jatuh di tepi terluar; nilai lebih besar dijepit ke sini. */
    public const SKALA_MAKS = 120.0;

    /** Jari-jari tepi terluar; sisanya ruang nomor sumbu di luar cincin. */
    public const JARI_JARI = 124;

    /** Sudut sumbu dalam radian, searah jarum jam dari atas: sumbu pertama 0. */
    public static function sudut(int $indeks, int $jumlah): float
    {
        return 2 * M_PI * $indeks / $jumlah;
    }

    /** Jarak dari pusat (satuan viewBox) untuk persen ini; persen negatif atau di atas skala dijepit. */
    public static function jarak(float $persen): float
    {
        return max(0.0, min($persen, self::SKALA_MAKS)) / self::SKALA_MAKS * self::JARI_JARI;
    }

    /**
     * Titik pada sumbu ke-$indeks dari $jumlah. Sumbu pertama memakai sin(0)
     * sehingga x-nya persis di pusat, tanpa sisa pembulatan bilangan titik
     * mengambang.
     *
     * @return array{x: float, y: float}
     */
    public static function titik(int $indeks, int $jumlah, float $persen): array
    {
        $sudut = self::sudut($indeks, $jumlah);
        $jarak = self::jarak($persen);

        return [
            'x' => round(self::LEBAR / 2 + $jarak * sin($sudut), 1),
            'y' => round(self::TINGGI / 2 - $jarak * cos($sudut), 1),
        ];
    }

    /**
     * Pusat nomor sumbu: sedikit di luar tepi terluar, supaya nomor tidak
     * menimpa garis data yang mencapai 120%.
     *
     * @return array{x: float, y: float}
     */
    public static function etiket(int $indeks, int $jumlah): array
    {
        $sudut = self::sudut($indeks, $jumlah);
        $jarak = self::JARI_JARI + 14;

        return [
            'x' => round(self::LEBAR / 2 + $jarak * sin($sudut), 1),
            'y' => round(self::TINGGI / 2 - $jarak * cos($sudut), 1),
        ];
    }

    /**
     * Memecah deret persen per sumbu menjadi busur polyline. null adalah sumbu
     * tanpa nilai (D-31) dan memutus garis: poligon tidak pernah menyambung
     * lewat nilai yang tidak diketahui, apalagi turun ke pusat seolah nol.
     * Busur dengan satu titik tidak digambar sebagai garis; pemanggil
     * menggambar penandanya.
     *
     * Berbeda dari Sparkline::ruas(), sumbu radar adalah SIKLUS, bukan garis:
     * sumbu terakhir bertetangga dengan yang pertama, dan sisi di antaranya
     * sama bermaknanya dengan sisi lain. Karena itu busur boleh melintasi
     * batas akhir-awal; memperlakukannya seperti garis menciptakan celah
     * semu di antara sumbu terakhir dan pertama. Tanpa celah sama sekali,
     * poligon tertutup penuh (titik terakhir kembali ke titik pertama).
     *
     * @param  list<float|null>  $persen
     * @return list<string> tiap busur "x,y x,y ..."
     */
    public static function ruas(array $persen): array
    {
        $jumlah = count($persen);
        $titik = fn (int $i): string => implode(',', self::titik($i, $jumlah, $persen[$i]));

        $celah = array_search(null, $persen, true);

        if ($celah === false) {
            if ($jumlah < 2) {
                return [];
            }
            $jalan = array_map($titik, array_keys($persen));
            if ($jumlah >= 3) {
                $jalan[] = $jalan[0];
            }

            return [implode(' ', $jalan)];
        }

        // Mulai tepat setelah satu celah, sehingga tiap busur utuh tanpa terbelah di batas.
        $ruas = [];
        $jalan = [];
        for ($n = 1; $n <= $jumlah; $n++) {
            $i = ($celah + $n) % $jumlah;

            if ($persen[$i] === null) {
                if (count($jalan) >= 2) {
                    $ruas[] = implode(' ', $jalan);
                }
                $jalan = [];

                continue;
            }

            $jalan[] = $titik($i);
        }

        return $ruas;
    }
}
