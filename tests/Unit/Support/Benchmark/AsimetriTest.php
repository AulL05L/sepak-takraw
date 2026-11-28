<?php

namespace Tests\Unit\Support\Benchmark;

use App\Support\Benchmark\Asimetri;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Asimetri kanan-kiri: atlet dibandingkan dengan dirinya sendiri, jadi tidak
 * butuh benchmark (spesifikasi 9.8).
 */
class AsimetriTest extends TestCase
{
    public function test_pembagi_adalah_sisi_yang_lebih_besar(): void
    {
        $this->assertEqualsWithDelta(10.0, Asimetri::persen(100.0, 90.0), 0.0001);
        // Simetris: menukar sisi tidak mengubah hasil.
        $this->assertEqualsWithDelta(10.0, Asimetri::persen(90.0, 100.0), 0.0001);
    }

    public function test_pembagi_bukan_sisi_yang_lebih_kecil(): void
    {
        // Dengan pembagi sisi kecil hasilnya 11,11; dengan sisi besar 10.
        $this->assertEqualsWithDelta(10.0, Asimetri::persen(45.0, 50.0), 0.0001);
    }

    public function test_dua_sisi_sama_besar_tidak_asimetris(): void
    {
        $this->assertEqualsWithDelta(0.0, Asimetri::persen(42.0, 42.0), 0.0001);
    }

    /** @return array<string, array{float|null, float|null}> */
    public static function sisiTakLengkap(): array
    {
        return [
            'kiri hilang' => [100.0, null],
            'kanan hilang' => [null, 100.0],
            'keduanya hilang' => [null, null],
            // Pembagian nol: tidak ada sisi yang bisa dijadikan acuan.
            'keduanya nol' => [0.0, 0.0],
        ];
    }

    #[DataProvider('sisiTakLengkap')]
    public function test_asimetri_tidak_dihitung_bila_tidak_ada_sisi_pembanding(?float $kanan, ?float $kiri): void
    {
        $this->assertNull(Asimetri::persen($kanan, $kiri));
    }

    public function test_satu_sisi_nol_dan_sisi_lain_ada_adalah_asimetri_penuh(): void
    {
        // Nol yang tercatat adalah hasil ukur, bukan nilai hilang (D-31).
        $this->assertEqualsWithDelta(100.0, Asimetri::persen(40.0, 0.0), 0.0001);
    }

    public function test_ditandai_pada_sepuluh_persen_tepat(): void
    {
        $this->assertTrue(Asimetri::ditandai(10.0));
        $this->assertFalse(Asimetri::ditandai(9.99));
        $this->assertFalse(Asimetri::ditandai(null));
    }
}
