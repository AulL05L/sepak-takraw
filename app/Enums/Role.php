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
    case Pengelola = 'pengelola';

    public function label(): string
    {
        return match ($this) {
            self::Atlet => 'Atlet',
            self::PelatihFisik => 'Pelatih Fisik',
            self::PelatihTeknik => 'Pelatih Teknik',
            self::Manajemen => 'Manajemen',
            self::Pengelola => 'Pengelola',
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
        return $this === self::PelatihFisik || $this === self::Pengelola;
    }

    /**
     * Pelatih fisik dan pelatih teknik: terikat tepat satu cabor (users.sport)
     * dan hanya melihat cabor itu.
     */
    public function isPelatih(): bool
    {
        return $this === self::PelatihFisik || $this === self::PelatihTeknik;
    }

    /**
     * Pengelola sistem (selama uji coba: Aulia dan Ka Naufal). Melihat semua
     * cabor, membuat akun pelatih, dan memegang pengaturan global.
     */
    public function mengelolaSistem(): bool
    {
        return $this === self::Pengelola;
    }

    /**
     * CB-2 dan CB-4: pelatih fisik dan pelatih teknik melihat daftar atlet,
     * manajemen tidak punya akses ke master atlet.
     */
    public function viewsAthleteRoster(): bool
    {
        return in_array($this, [self::PelatihFisik, self::PelatihTeknik, self::Pengelola], true);
    }

    /**
     * Ringkasan tingkat skuad: pelatih fisik dan manajemen. Pelatih teknik tidak
     * (ketentuan brief Task 20). Manajemen melihatnya tanpa akses roster.
     */
    public function viewsSquadSummary(): bool
    {
        return in_array($this, [self::Manajemen, self::PelatihFisik, self::Pengelola], true);
    }
}
