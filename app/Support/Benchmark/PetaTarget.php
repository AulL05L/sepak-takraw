<?php

namespace App\Support\Benchmark;

/**
 * Isi grafik batang jarak ke target: satu baris per tes, dari yang terkuat.
 * Dipakai Perkembangan tim, profil atlet, dan pop-up Nilai per atlet, supaya
 * urutan, sumbu, dan warnanya sama di ketiganya.
 */
final class PetaTarget
{
    /**
     * @param  float  $kini  persen dari target sekarang
     * @param  ?float  $lalu  persen dari target di tes pembanding
     * @param  ?string  $status  membaik, stabil, menurun, atau null tanpa pembanding
     * @param  ?float  $persen  perubahan nilainya dalam persen
     * @return array{kini: float, lalu: ?float, warna: string, status: ?string, persen: ?float}
     */
    public static function sisi(float $kini, ?float $lalu, ?string $status, ?float $persen): array
    {
        return ['kini' => $kini, 'lalu' => $lalu, 'warna' => Persentase::warna($kini), 'status' => $status, 'persen' => $persen];
    }

    /**
     * Perubahan nilai satu atlet antara dua tes. Batas "stabil"-nya sama dengan
     * catatan perubahan di profil atlet; satu orang lebih mudah naik turun
     * daripada rata-rata tim, jadi batasnya lebih longgar dari grafik tim.
     *
     * @return array{status: ?string, persen: ?float}
     */
    public static function ubah(?float $lama, float $baru, bool $tinggiBaik): array
    {
        if ($lama === null) {
            return ['status' => null, 'persen' => null];
        }

        $persen = Perubahan::persen($lama, $baru);
        $stabil = $persen === null ? $lama === $baru : abs($persen) < Perubahan::AMBANG;

        return [
            'status' => match (true) {
                $stabil => 'stabil',
                ($baru > $lama) === $tinggiBaik => 'membaik',
                default => 'menurun',
            },
            'persen' => $persen,
        ];
    }

    /**
     * Mengurutkan dari yang terkuat dan menentukan ujung sumbu. Tes dua sisi
     * diurutkan menurut sisi yang lebih lemah, tanpa merata-ratakan keduanya.
     * Mengurutkan tes tidak melanggar K-18: persennya milik tiap tes sendiri
     * dan tidak pernah digabung.
     *
     * @param  list<array<string, mixed>>  $baris  tiap baris punya 'nama' dan 'sisi' (hasil sisi())
     * @return array{baris: list<array<string, mixed>>, skala: int}
     */
    public static function susun(array $baris): array
    {
        $maks = 0.0;
        foreach ($baris as $n => $b) {
            $baris[$n]['terlemah'] = min(array_column($b['sisi'], 'kini'));
            $maks = max($maks, ...array_column($b['sisi'], 'kini'), ...array_map(fn ($s) => $s['lalu'] ?? 0.0, array_values($b['sisi'])));
        }
        usort($baris, fn (array $a, array $b) => $b['terlemah'] <=> $a['terlemah']);

        // Sumbu selalu mulai dari nol; di atas 200% batangnya dipotong, angkanya tetap tertulis.
        return ['baris' => $baris, 'skala' => (int) min(200, max(125, ceil($maks / 25) * 25))];
    }
}
