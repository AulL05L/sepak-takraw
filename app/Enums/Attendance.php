<?php

namespace App\Enums;

/**
 * Kehadiran seorang atlet pada satu sesi latihan.
 *
 * Sakit, izin, dan alfa sama-sama tidak hadir; bedanya hanya alasan.
 */
enum Attendance: string
{
    case Hadir = 'hadir';
    case Sakit = 'sakit';
    case Izin = 'izin';
    case Alfa = 'alfa';

    public function label(): string
    {
        return match ($this) {
            self::Hadir => 'Hadir',
            self::Sakit => 'Sakit',
            self::Izin => 'Izin',
            self::Alfa => 'Alfa',
        };
    }

    /**
     * Hanya yang hadir yang menghasilkan beban latihan. Perhitungan beban
     * mengecualikan baris yang bernilai false di sini.
     */
    public function countsAsPresent(): bool
    {
        return $this === self::Hadir;
    }
}
