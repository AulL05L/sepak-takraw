<?php

namespace App\Enums;

/**
 * Empat peran AMS. Lihat matriks hak akses di docs/brief-p1-fondasi.md.
 */
enum Role: string
{
    case Atlet = 'atlet';
    case PelatihFisik = 'pelatih_fisik';
    case PelatihTeknik = 'pelatih_teknik';
    case Manajemen = 'manajemen';

    public function label(): string
    {
        return match ($this) {
            self::Atlet => 'Atlet',
            self::PelatihFisik => 'Pelatih Fisik',
            self::PelatihTeknik => 'Pelatih Teknik',
            self::Manajemen => 'Manajemen',
        };
    }

    /**
     * Peran yang sedang dibuka. Manajemen bisa disembunyikan selama uji coba
     * lewat PERAN_MANAJEMEN (config app.peran_manajemen).
     */
    public function aktif(): bool
    {
        return $this !== self::Manajemen || (bool) config('app.peran_manajemen');
    }

    /** @return list<self> */
    public static function tersedia(): array
    {
        return array_values(array_filter(self::cases(), fn (self $peran) => $peran->aktif()));
    }

    public function isAtlet(): bool
    {
        return $this === self::Atlet;
    }

    /**
     * CB-1: hanya pelatih fisik yang boleh mengubah master atlet.
     */
    public function managesAthletes(): bool
    {
        return $this === self::PelatihFisik;
    }

    /**
     * CB-2 dan CB-4: pelatih fisik dan pelatih teknik melihat daftar atlet,
     * manajemen tidak punya akses ke master atlet.
     */
    public function viewsAthleteRoster(): bool
    {
        return in_array($this, [self::PelatihFisik, self::PelatihTeknik], true);
    }

    /**
     * Ringkasan tingkat skuad: pelatih fisik dan manajemen. Pelatih teknik tidak
     * (ketentuan brief Task 20). Manajemen melihatnya tanpa akses roster.
     */
    public function viewsSquadSummary(): bool
    {
        return $this === self::Manajemen || $this === self::PelatihFisik;
    }
}
