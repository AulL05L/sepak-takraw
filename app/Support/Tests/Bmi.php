<?php

namespace App\Support\Tests;

/**
 * Indeks massa tubuh (BMI) dan kategorinya, mengikuti workbook Excel klien.
 *
 * Batas kategori adalah batas klien, BUKAN pita standar WHO. Jangan diganti
 * dengan nilai baku dan jangan ditambah kategori.
 */
class Bmi
{
    /** Batas bawah NORMAL (termasuk). Di bawahnya RENDAH. */
    private const BATAS_NORMAL = 18.7;

    /** Batas bawah TINGGI (termasuk). Di bawahnya masih NORMAL. */
    private const BATAS_TINGGI = 23.9;

    /**
     * BMI = berat (kg) / tinggi (m) kuadrat, dibulatkan dua desimal.
     * 67.8 kg pada 170 cm: 67.8 / 1.70^2 = 23.4602... menjadi 23.46.
     * Tinggi diberikan dalam sentimeter dan diubah ke meter di sini.
     */
    public static function value(float $weightKg, int $heightCm): float
    {
        $tinggiMeter = $heightCm / 100;

        return round($weightKg / ($tinggiMeter * $tinggiMeter), 2);
    }

    /**
     * Kategori klien: RENDAH di bawah 18.7, NORMAL dari 18.7 sampai di bawah
     * 23.9, TINGGI dari 23.9 ke atas. Workbook hanya memberi contoh 18.6, 18.7,
     * 23.8, dan 23.9; nilai di antaranya (misalnya 23.85) dibaca bersambung:
     * batas atas NORMAL adalah "kurang dari 23.9", sehingga tidak ada BMI dua
     * desimal yang jatuh di celah. Ini perlu dikonfirmasi ke klien.
     *
     * Argumen yang dimaksud adalah BMI tersimpan (sudah dibulatkan dua desimal),
     * nilai yang sama dengan yang tampil di layar, sehingga angka yang dilihat
     * dan kategorinya selalu cocok. Kategori tidak disimpan; ia diturunkan
     * dari bmi saat ditampilkan.
     *
     * @return 'RENDAH'|'NORMAL'|'TINGGI'
     */
    public static function category(float $bmi): string
    {
        return match (true) {
            $bmi < self::BATAS_NORMAL => 'RENDAH',
            $bmi < self::BATAS_TINGGI => 'NORMAL',
            default => 'TINGGI',
        };
    }
}
