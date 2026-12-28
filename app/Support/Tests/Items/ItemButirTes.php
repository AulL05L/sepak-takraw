<?php

namespace App\Support\Tests\Items;

use App\Models\TestSession;
use App\Models\User;

/**
 * Kontrak satu butir tes pada layar sesi tes dan daftar sesi. Setiap butir
 * (antropometri, lalu butir berikutnya) mengimplementasikannya dan didaftarkan
 * di TestSessionController::BUTIR.
 *
 * Namanya sengaja bukan TestItem: nama itu disiapkan untuk model Eloquent
 * butir tes, dan dua nama yang sama akan bertabrakan.
 *
 * Tiap butir memakai error bag sendiri (sama dengan nama bag di FormRequest-nya)
 * dan awalan id bidang sendiri di partial-nya, supaya galat dan old() satu
 * butir tidak muncul di form butir lain pada halaman yang sama.
 */
interface ItemButirTes
{
    /** Nama partial Blade di resources/views/tes/butir. */
    public static function partial(): string;

    /** Judul kolom di daftar sesi; harus jujur tentang apa yang dihitung. */
    public static function label(): string;

    /**
     * Data untuk partial, sudah dibatasi sesuai pengguna (atlet hanya miliknya).
     *
     * @return array<string, mixed>
     */
    public static function data(TestSession $sesi, User $pengguna): array;

    /**
     * Jumlah atlet terukur pada butir ini per sesi tes, dalam satu kueri.
     * Hanya atlet di $atletIds: daftar sesi membaginya dengan jumlah atlet
     * aktif, jadi atlet nonaktif yang ikut terhitung menghasilkan "14 dari 13".
     *
     * @param  array<int, int>  $sesiIds
     * @param  array<int, int>  $atletIds
     * @return array<int, int> id sesi => jumlah (sesi tanpa baris boleh absen)
     */
    public static function countsFor(array $sesiIds, array $atletIds): array;
}
