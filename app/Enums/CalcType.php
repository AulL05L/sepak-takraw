<?php

namespace App\Enums;

/**
 * Strategi perhitungan satu item tes fisik: dari masukan mentah menjadi nilai.
 *
 * Item 1RM Leg Extension memakai Epley tetapi diukur per sisi; sifat bilateral
 * item semacam itu dicatat di kolom is_bilateral pada TestItem, bukan di sini.
 */
enum CalcType: string
{
    /** Satu pengukuran apa adanya. */
    case Single = 'tunggal';

    /** Satu pengukuran per sisi, kanan dan kiri. */
    case Bilateral = 'bilateral';

    /** Sprint RAST: enam lari 35 m menjadi daya (watt). */
    case Rast = 'rast';

    /** Bleep test (lari multitahap) menjadi estimasi VO2max. */
    case Bleep = 'bleep';

    /** Estimasi 1RM dari beban dan repetisi (rumus Epley). */
    case Epley = 'epley';

    public function label(): string
    {
        return match ($this) {
            self::Single => 'Tunggal',
            self::Bilateral => 'Bilateral',
            self::Rast => 'RAST',
            self::Bleep => 'Bleep test',
            self::Epley => 'Epley (1RM)',
        };
    }

    /** Apakah tipe ini sendiri berarti pengukuran per sisi? */
    public function isBilateral(): bool
    {
        return $this === self::Bilateral;
    }
}
