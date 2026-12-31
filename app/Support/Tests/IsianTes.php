<?php

namespace App\Support\Tests;

use App\Enums\CalcType;
use App\Models\TestItem;
use App\Support\Tests\Calculators\Masukan;

/**
 * Bentuk dan aturan isian satu item tes: kotak apa saja yang diisi, dan angka
 * mana yang wajar. Satu-satunya tempat aturan ini, dipakai formulir per atlet,
 * isi model tabel, dan impor Excel, supaya angka yang diterima di satu pintu
 * tidak ditolak di pintu lain.
 *
 * Kunci per tipe hitung: tunggal/bilateral 'value'; rast 'times' (enam angka);
 * bleep 'level' dan 'shuttle'; epley 'load' dan 'reps'.
 *
 * Kalkulator hanya memeriksa kesahihan, jadi kewajaran dijaga di sini. Batas
 * dipilih longgar tetapi menolak salah ketik: waktu sprint 1-30 detik, level
 * bleep 1-21, shuttle 0-16, beban 1RM 1-500 kg, repetisi 1-30; item tunggal
 * menurut satuannya (BATAS_SATUAN).
 */
final class IsianTes
{
    /** Batas kewajaran item tunggal per satuan: [min, max, bilangan bulat?]. */
    private const BATAS_SATUAN = [
        'detik' => [0.1, 600, false],
        'cm' => [-50, 400, false],
        'm' => [0, 30, false],
        'm/detik' => [0, 10, false],
        'watt' => [0, 6000, false],
        'repetisi' => [0, 300, true],
    ];

    private const BATAS_BAWAAN = [0, 1000, false];

    /**
     * Sisi yang diukur: [''] untuk item biasa, kanan dan kiri untuk item dua sisi.
     *
     * @return list<string>
     */
    public static function sisi(TestItem $item): array
    {
        return $item->isBilateral() ? ['kanan', 'kiri'] : [''];
    }

    /**
     * Kotak isian satu sisi: jalur kunci (titik) dan judul pendeknya.
     *
     * @return list<array{kunci: string, judul: string}>
     */
    public static function kotak(TestItem $item): array
    {
        return match ($item->calc_type) {
            CalcType::Rast => array_map(fn (int $i) => ['kunci' => "times.{$i}", 'judul' => 'Lari '.($i + 1)], range(0, 5)),
            CalcType::Bleep => [['kunci' => 'level', 'judul' => 'Level'], ['kunci' => 'shuttle', 'judul' => 'Shuttle']],
            CalcType::Epley => [['kunci' => 'load', 'judul' => 'Beban (kg)'], ['kunci' => 'reps', 'judul' => 'Repetisi']],
            default => [['kunci' => 'value', 'judul' => $item->unit]],
        };
    }

    /**
     * Batas kewajaran satu item tunggal.
     *
     * @return array{int|float, int|float, bool}
     */
    public static function batas(TestItem $item): array
    {
        return self::BATAS_SATUAN[$item->unit] ?? self::BATAS_BAWAAN;
    }

    /**
     * Periksa isian satu sisi. Keduanya null berarti sisi itu kosong seluruhnya.
     *
     * @param  array<string, mixed>  $data
     * @return array{inputs: array<string, mixed>|null, galat: string|null}
     */
    public static function periksa(TestItem $item, array $data): array
    {
        $tipe = $item->calc_type;

        $mentah = match ($tipe) {
            CalcType::Rast => array_map(
                fn (int $i) => is_array($data['times'] ?? null) ? ($data['times'][$i] ?? null) : null,
                range(0, 5),
            ),
            CalcType::Bleep => ['level' => $data['level'] ?? null, 'shuttle' => $data['shuttle'] ?? null],
            CalcType::Epley => ['load' => $data['load'] ?? null, 'reps' => $data['reps'] ?? null],
            default => ['value' => $data['value'] ?? null],
        };

        $jumlahKosong = count(array_filter($mentah, fn (mixed $n) => $n === null || (is_string($n) && trim($n) === '')));

        if ($jumlahKosong === count($mentah)) {
            return ['inputs' => null, 'galat' => null];
        }

        if ($jumlahKosong > 0) {
            return self::galat(match ($tipe) {
                CalcType::Rast => 'isi keenam waktu sprint, atau kosongkan semuanya.',
                CalcType::Bleep => 'isi level dan shuttle, atau kosongkan keduanya.',
                default => 'isi beban dan repetisi, atau kosongkan keduanya.',
            });
        }

        $rapi = array_map(self::rapikan(...), $mentah);
        $angka = array_map(Masukan::angka(...), $rapi);

        if (in_array(null, $angka, true)) {
            return self::galat('semua isian harus berupa angka.');
        }

        $galat = match ($tipe) {
            CalcType::Rast => self::dalamBatas($angka, 1, 30, false, 'setiap waktu sprint', ' detik'),
            CalcType::Bleep => self::dalamBatas([$angka['level']], 1, 21, true, 'level')
                ?? self::dalamBatas([$angka['shuttle']], 0, 16, true, 'shuttle'),
            CalcType::Epley => self::dalamBatas([$angka['load']], 1, 500, false, 'beban', ' kg')
                ?? self::dalamBatas([$angka['reps']], 1, 30, true, 'repetisi'),
            default => self::dalamBatas([$angka['value']], ...[...self::batas($item), 'nilai', $item->unit === '' ? '' : ' '.$item->unit]),
        };

        if ($galat !== null) {
            return self::galat($galat);
        }

        $teks = array_map(fn (mixed $n) => (string) $n, $rapi);

        return ['inputs' => $tipe === CalcType::Rast ? ['times' => $teks] : $teks, 'galat' => null];
    }

    /**
     * "12,5" dibaca 12.5. Teks yang memuat titik DAN koma ("1.053,9") dibiarkan
     * apa adanya sehingga ditolak: menebak mana pemisah ribuannya bisa membuat
     * angka seribu kali lebih besar tersimpan tanpa ada yang tahu.
     */
    private static function rapikan(mixed $n): mixed
    {
        if (! is_string($n)) {
            return $n;
        }

        $n = trim($n);

        return str_contains($n, '.') ? $n : str_replace(',', '.', $n);
    }

    /** @return array{inputs: null, galat: string} */
    private static function galat(string $pesan): array
    {
        return ['inputs' => null, 'galat' => $pesan];
    }

    /**
     * @param  array<int|string, float>  $angka
     */
    private static function dalamBatas(array $angka, float|int $min, float|int $maks, bool $bulat, string $nama, string $satuan = ''): ?string
    {
        $tampil = fn (float|int $n): string => str_replace('.', ',', (string) $n);

        foreach ($angka as $n) {
            if ($bulat && floor($n) !== $n) {
                return "{$nama} harus bilangan bulat.";
            }

            if ($n < $min || $n > $maks) {
                return "{$nama} harus antara {$tampil($min)} dan {$tampil($maks)}{$satuan}.";
            }
        }

        return null;
    }
}
