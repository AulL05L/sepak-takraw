<?php

namespace App\Support\Cabor;

use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;

/**
 * Cabang olahraga (cabor) dan cabor aktif.
 *
 * Daftar cabor ada di config/cabor.php. Cabor aktif adalah pilihan pelatih di
 * sidebar, disimpan di sesi, dan dibaca SEMUA layar tim lewat terapkan():
 * satu mekanisme, supaya tidak ada layar yang lupa menyaring. null berarti
 * semua cabor.
 */
final class Cabor
{
    public const BAWAAN = 'sepak_takraw';

    private const KUNCI_SESI = 'cabor_aktif';

    /** @return array<string, string> kunci => nama */
    public static function daftar(): array
    {
        return array_map(fn (array $c) => $c['nama'], config('cabor', []));
    }

    public static function ada(?string $kunci): bool
    {
        return $kunci !== null && array_key_exists($kunci, config('cabor', []));
    }

    public static function nama(?string $kunci): string
    {
        return self::daftar()[$kunci ?? ''] ?? 'Tanpa cabor';
    }

    /**
     * Posisi satu cabor. Tanpa cabor: gabungan posisi semua cabor, tanpa ganda.
     *
     * @return list<string>
     */
    public static function posisi(?string $kunci = null): array
    {
        if ($kunci !== null) {
            return array_values(config("cabor.$kunci.posisi", []));
        }

        $semua = [];
        foreach (config('cabor', []) as $c) {
            foreach ($c['posisi'] ?? [] as $p) {
                $semua[$p] = true;
            }
        }

        return array_keys($semua);
    }

    /** Posisi yang ditawarkan saringan: posisi cabor aktif, atau semua. */
    public static function posisiAktif(): array
    {
        return self::posisi(self::aktif());
    }

    public static function aktif(): ?string
    {
        $kunci = session(self::KUNCI_SESI);

        return is_string($kunci) && self::ada($kunci) ? $kunci : null;
    }

    public static function pilih(?string $kunci): void
    {
        self::ada($kunci)
            ? session([self::KUNCI_SESI => $kunci])
            : session()->forget(self::KUNCI_SESI);
    }

    /** Nama cabor aktif untuk judul dan laporan. */
    public static function namaAktif(): string
    {
        $k = self::aktif();

        return $k === null ? 'Semua cabor' : self::nama($k);
    }

    /**
     * Saring query atlet ke cabor aktif. $kolom bisa memakai alias, misalnya 'a.sport'.
     *
     * @template T of Builder|EloquentBuilder
     *
     * @param  T  $query
     * @return T
     */
    public static function terapkan(Builder|EloquentBuilder $query, string $kolom = 'sport'): Builder|EloquentBuilder
    {
        $k = self::aktif();

        return $k === null ? $query : $query->where($kolom, $k);
    }
}
