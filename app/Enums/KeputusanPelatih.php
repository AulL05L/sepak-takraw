<?php

namespace App\Enums;

/**
 * Keputusan pelatih fisik atas arah pemulihan seorang atlet pada satu hari.
 * Langkah "keputusan pelatih" pada kerangka konseptual: input, analisis,
 * interpretasi, rekomendasi, keputusan pelatih, evaluasi.
 */
enum KeputusanPelatih: string
{
    case Diikuti = 'diikuti';
    case Disesuaikan = 'disesuaikan';
    case TidakDiikuti = 'tidak_diikuti';

    public function label(): string
    {
        return match ($this) {
            self::Diikuti => 'Diikuti',
            self::Disesuaikan => 'Disesuaikan',
            self::TidakDiikuti => 'Tidak diikuti',
        };
    }
}
