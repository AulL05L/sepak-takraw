<?php

namespace Tests\Unit\Support;

use App\Support\Biomotor\GrafikTren;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class GrafikTrenTest extends TestCase
{
    /** @return array<string, array{list<?float>, int, ?float, list<string>}> */
    public static function deret(): array
    {
        return [
            'cm, naik turun' => [[26.0, 28.2, 24.6, 27.8], 1, null, ['29', '28', '27', '26', '25', '24']],
            'detik, rentang sempit' => [[3.30, 3.27], 2, null, ['3,30', '3,29', '3,28', '3,27']],
            'kg, sampai target' => [[80.0, 95.0], 1, 120.0, ['120', '110', '100', '90', '80']],
            'ribuan' => [[4100.0, 5200.0], 1, null, ['5.500', '5.000', '4.500', '4.000']],
            'satu nilai saja' => [[50.0], 1, null, ['52', '50', '48']],
            'nol tidak turun ke minus' => [[0.0], 1, null, ['0,1', '0,0']],
            'celah dilewati' => [[null, 10.0, null, 14.0], 1, null, ['14', '13', '12', '11', '10']],
        ];
    }

    /** @param  list<?float>  $nilai */
    #[DataProvider('deret')]
    public function test_angka_skala_bulat_dan_memuat_semua_nilai(array $nilai, int $desimal, ?float $target, array $teks): void
    {
        $g = GrafikTren::susun(['' => $nilai], true, $desimal, $target);

        $this->assertSame($teks, array_column($g['garis'], 'teks'));
        $this->assertSame(count($nilai), count($g['titik']['']));
        $y = array_filter(array_column($g['titik'][''], 'y'), fn ($v) => $v !== null);
        $this->assertGreaterThanOrEqual($g['garis'][0]['y'], min($y));
        $this->assertLessThanOrEqual(end($g['garis'])['y'], max($y));
    }

    /** Titik jatuh tepat di garis yang bernilai sama; kalau meleset, skalanya menipu. */
    public function test_titik_duduk_di_garis_yang_nilainya_sama(): void
    {
        $g = GrafikTren::susun(['kanan' => [24.0, 28.0], 'kiri' => [26.0, null]], true, 1);
        $garis = array_column($g['garis'], 'y', 'teks');

        $this->assertSame($garis['24'], $g['titik']['kanan'][0]['y']);
        $this->assertSame($garis['28'], $g['titik']['kanan'][1]['y']);
        $this->assertSame($garis['26'], $g['titik']['kiri'][0]['y']);
        $this->assertNull($g['titik']['kiri'][1]['y']);
        $this->assertSame([], $g['ruas']['kiri']);
        $this->assertCount(1, $g['ruas']['kanan']);
    }

    /** Titik lebih tinggi selalu lebih baik, jadi pada tes waktu angka kecil ada di atas. */
    public function test_makin_kecil_makin_baik_membalik_skala(): void
    {
        $g = GrafikTren::susun(['' => [4.0, 3.0]], false, 2, 3.0);

        $this->assertLessThan($g['titik'][''][0]['y'], $g['titik'][''][1]['y']);
        $this->assertSame('3,0', $g['garis'][0]['teks']);
        $this->assertSame($g['target'], $g['titik'][''][1]['y']);
    }

    public function test_tanpa_nilai_tidak_ada_skala(): void
    {
        $g = GrafikTren::susun(['' => [null, null]], true, 1);

        $this->assertSame([], $g['garis']);
        $this->assertNull($g['target']);
    }
}
