<?php

namespace Tests\Unit\Support\Benchmark;

use App\Models\TestItem;
use App\Support\Benchmark\Persentase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * %Performance satu nilai terhadap benchmark. Persen yang lebih besar SELALU
 * berarti lebih baik, termasuk pada item "makin kecil makin baik" (spesifikasi 9.1).
 */
class PersentaseTest extends TestCase
{
    public function test_tinggi_baik_memakai_nilai_dibagi_benchmark(): void
    {
        $this->assertEqualsWithDelta(90.0, Persentase::banding(63.0, 70.0, true), 0.0001);
    }

    public function test_rendah_baik_memakai_benchmark_dibagi_nilai(): void
    {
        // Sprint 20 m: benchmark 2,8; 3,5 detik lebih lambat, jadi DI BAWAH 100%.
        $this->assertEqualsWithDelta(80.0, Persentase::banding(3.5, 2.8, false), 0.0001);
    }

    public function test_atlet_lebih_lambat_tidak_pernah_dapat_persen_lebih_tinggi(): void
    {
        $cepat = Persentase::banding(2.99, 2.8, false);
        $lambat = Persentase::banding(3.87, 2.8, false);

        $this->assertGreaterThan($lambat, $cepat);
    }

    /** @return array<string, array{float|null}> */
    public static function benchmarkTakBerlaku(): array
    {
        return ['null' => [null], 'nol' => [0.0], 'negatif' => [-5.0]];
    }

    #[DataProvider('benchmarkTakBerlaku')]
    public function test_benchmark_null_nol_atau_negatif_tidak_dihitung(?float $benchmark): void
    {
        $this->assertNull(Persentase::banding(50.0, $benchmark, true));
    }

    public function test_nilai_nol_pada_item_rendah_baik_tidak_dihitung(): void
    {
        $this->assertNull(Persentase::banding(0.0, 2.8, false));
    }

    public function test_nilai_nol_pada_item_tinggi_baik_adalah_nol_persen_bukan_kosong(): void
    {
        // Nol repetisi adalah hasil nyata yang buruk, bukan "belum diuji".
        $this->assertSame(0.0, Persentase::banding(0.0, 70.0, true));
    }

    public function test_nilai_null_tidak_dihitung(): void
    {
        $this->assertNull(Persentase::banding(null, 70.0, true));
    }

    /** @return array<string, array{float, string}> */
    public static function potonganWarna(): array
    {
        return [
            '90 tepat' => [90.0, 'hijau'],
            'tepat di bawah 90' => [89.99, 'kuning'],
            '75 tepat' => [75.0, 'kuning'],
            'tepat di bawah 75' => [74.99, 'merah'],
            'di atas benchmark' => [120.0, 'hijau'],
        ];
    }

    #[DataProvider('potonganWarna')]
    public function test_warna_memotong_di_sembilan_puluh_dan_tujuh_puluh_lima(float $persen, string $warna): void
    {
        $this->assertSame($warna, Persentase::warna($persen));
    }

    public function test_benchmark_memakai_target_gender_yang_sesuai(): void
    {
        $item = TestItem::factory()->make(['target_l' => 10, 'target_p' => 11]);

        $this->assertSame(10.0, Persentase::benchmark($item, 'L'));
        $this->assertSame(11.0, Persentase::benchmark($item, 'P'));
    }

    public function test_gender_null_tanpa_acuan_bila_target_putra_dan_putri_berbeda(): void
    {
        $item = TestItem::factory()->make(['target_l' => 10, 'target_p' => 11]);

        $this->assertNull(Persentase::benchmark($item, null));
    }

    public function test_gender_null_memakai_angka_itu_bila_target_putra_dan_putri_sama(): void
    {
        $item = TestItem::factory()->make(['target_l' => 70, 'target_p' => 70]);

        $this->assertSame(70.0, Persentase::benchmark($item, null));
    }

    public function test_item_tanpa_target_tidak_punya_acuan_untuk_gender_mana_pun(): void
    {
        // Tujuh item 1RM (D-26): null bukan nol.
        $item = TestItem::factory()->make(['target_l' => null, 'target_p' => null]);

        $this->assertNull(Persentase::benchmark($item, 'L'));
        $this->assertNull(Persentase::benchmark($item, null));
    }
}
