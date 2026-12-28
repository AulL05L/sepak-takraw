<?php

namespace App\Enums;

/**
 * Status readiness harian seorang atlet.
 *
 * Dipakai dua kolom di readiness_entries: status (lengkap, termasuk sinyal
 * keluhan) dan status_tanpa_keluhan (untuk pelatih teknik dan manajemen).
 */
enum ReadinessStatus: string
{
    case Hijau = 'hijau';
    case Kuning = 'kuning';
    case Merah = 'merah';

    /** Baseline belum cukup, jadi z-score tidak bisa dinilai. */
    case BelumAdaBaseline = 'belum_ada_baseline';

    public function label(): string
    {
        return match ($this) {
            self::Hijau => 'Hijau',
            self::Kuning => 'Kuning',
            self::Merah => 'Merah',
            self::BelumAdaBaseline => 'Belum ada data awal',
        };
    }
}
