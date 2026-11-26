<?php

namespace App\Support\Tests;

/**
 * Kode extra['alasan'] kalkulator menjadi kalimat yang dipahami pelatih.
 * Kode mentah tidak pernah tampil di layar.
 */
final class AlasanHasil
{
    /** Kode yang berarti RAST hanya menunggu berat badan, bukan salah isi. */
    public const MENUNGGU_BERAT = 'berat_belum_diisi';

    public static function kalimat(?string $kode): string
    {
        return match ($kode) {
            self::MENUNGGU_BERAT => 'Menunggu berat badan. Isi antropometri atlet ini pada sesi tes ini, nilai RAST dihitung otomatis.',
            'berat_tidak_sah' => 'Berat badan tidak sah. Periksa berat pada antropometri atlet ini.',
            'waktu_tidak_lengkap' => 'Keenam waktu sprint belum lengkap. Isi ulang waktunya.',
            'waktu_tidak_sah' => 'Ada waktu sprint di bawah 1 detik. Periksa dan isi ulang waktunya.',
            'level_tidak_sah' => 'Level atau shuttle tidak sah. Periksa dan isi ulang.',
            'masukan_tidak_sah' => 'Beban atau repetisi tidak sah. Periksa dan isi ulang.',
            'masukan_tidak_lengkap' => 'Isian belum lengkap. Isi ulang angkanya.',
            default => 'Nilai belum dapat dihitung. Periksa isiannya.',
        };
    }
}
