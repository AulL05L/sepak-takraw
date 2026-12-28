<?php

namespace App\Support\Tampilan;

/**
 * Nomor warna tetap untuk tiap kategori biomotor. Warnanya sendiri ada di
 * app.css (data-kategori="1" dan seterusnya).
 *
 * Nomornya milik nama kategori, bukan milik urutan kolom, supaya Speed tidak
 * berganti warna hanya karena ada kolom baru di sebelahnya. Kategori yang tidak
 * dikenal mendapat 0 (abu-abu); warna baru tidak dikarang, karena susunan ini
 * sudah diperiksa agar tetangganya mudah dibedakan, juga bagi yang buta warna.
 */
final class WarnaKategori
{
    /** Urutannya sama dengan urutan tes di Excel klien. */
    private const NOMOR = [
        'flexibility' => 1,
        'balance' => 2,
        'leg power' => 3,
        'speed' => 4,
        'agility' => 5,
        'muscle endurance' => 6,
        'anaerobic endurance' => 7,
        'aerobic endurance' => 8,
        'strength' => 9,
    ];

    public static function nomor(?string $kategori): int
    {
        return self::NOMOR[mb_strtolower(trim((string) $kategori))] ?? 0;
    }
}
