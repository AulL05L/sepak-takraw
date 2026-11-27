<?php

namespace Tests\Unit\Support\Benchmark;

use App\Support\Benchmark\Persentase;
use App\Support\Benchmark\Radar;
use PHPUnit\Framework\TestCase;

/**
 * Geometri radar profil atlet: sumbu pertama lurus ke atas, 100% di cincin
 * benchmark, dan sumbu tanpa nilai memutus poligon (D-31), bukan jatuh ke pusat.
 */
class RadarTest extends TestCase
{
    public function test_sumbu_pertama_lurus_ke_atas(): void
    {
        $t = Radar::titik(0, 12, 100.0);

        $this->assertSame(Radar::LEBAR / 2.0, $t['x']);
        $this->assertLessThan(Radar::TINGGI / 2.0, $t['y']);
    }

    public function test_sumbu_berikutnya_searah_jarum_jam(): void
    {
        // Sumbu ke-3 dari 12 menunjuk ke kanan: y di tinggi pusat, x di kanan pusat.
        $t = Radar::titik(3, 12, 100.0);

        $this->assertEqualsWithDelta(Radar::TINGGI / 2.0, $t['y'], 0.1);
        $this->assertGreaterThan(Radar::LEBAR / 2.0, $t['x']);
    }

    public function test_persen_nol_jatuh_di_pusat(): void
    {
        $t = Radar::titik(3, 12, 0.0);

        $this->assertEqualsWithDelta(Radar::LEBAR / 2.0, $t['x'], 0.1);
        $this->assertEqualsWithDelta(Radar::TINGGI / 2.0, $t['y'], 0.1);
    }

    public function test_persen_di_atas_benchmark_lebih_jauh_dari_pusat_daripada_tepat_benchmark(): void
    {
        $setara = Radar::titik(0, 12, Persentase::SETARA);
        $atas = Radar::titik(0, 12, 110.0);

        $this->assertLessThan($setara['y'], $atas['y']);
    }

    public function test_persen_di_atas_skala_maksimum_dijepit(): void
    {
        $this->assertSame(Radar::titik(0, 12, Radar::SKALA_MAKS), Radar::titik(0, 12, 500.0));
    }

    public function test_persen_negatif_dijepit_ke_pusat(): void
    {
        $this->assertSame(Radar::titik(2, 12, 0.0), Radar::titik(2, 12, -30.0));
    }

    public function test_cincin_benchmark_berjarak_seratus_per_skala_maksimum_dari_tepi(): void
    {
        $this->assertEqualsWithDelta(Radar::JARI_JARI * 100.0 / Radar::SKALA_MAKS, Radar::jarak(Persentase::SETARA), 0.0001);
        $this->assertEqualsWithDelta(Radar::JARI_JARI, Radar::jarak(Radar::SKALA_MAKS), 0.0001);
    }

    // D-31.
    public function test_sumbu_tanpa_nilai_memutus_poligon(): void
    {
        $this->assertCount(0, Radar::ruas([90.0, null, 80.0]));
        $this->assertCount(2, Radar::ruas([90.0, 85.0, null, 80.0, 75.0]));
    }

    public function test_sumbu_tanpa_nilai_tidak_menjadi_titik_di_pusat(): void
    {
        $pusat = (Radar::LEBAR / 2).','.(Radar::TINGGI / 2);

        foreach (Radar::ruas([90.0, 85.0, null, 80.0, 75.0]) as $ruas) {
            $this->assertStringNotContainsString($pusat, $ruas);
        }
    }

    public function test_deret_lengkap_ditutup_menjadi_poligon(): void
    {
        $ruas = Radar::ruas([90.0, 85.0, 80.0, 75.0]);

        $this->assertCount(1, $ruas);
        $titik = explode(' ', $ruas[0]);
        $this->assertCount(5, $titik);
        $this->assertSame($titik[0], $titik[4]);
    }

    public function test_deret_berlubang_tidak_ditutup(): void
    {
        $titik = explode(' ', Radar::ruas([90.0, 85.0, 80.0, null])[0]);

        $this->assertCount(3, $titik);
    }

    public function test_nol_tercatat_adalah_titik_di_pusat_bukan_celah(): void
    {
        // 0% (diukur dan hasilnya nol) beda dari null (tidak diukur).
        $this->assertCount(1, Radar::ruas([0.0, 50.0, 60.0, 70.0]));
        $this->assertCount(0, Radar::ruas([0.0, null, 60.0]));
    }

    public function test_nomor_sumbu_jatuh_di_luar_tepi_terluar_pada_arah_sumbunya(): void
    {
        $atas = Radar::etiket(0, 12);
        $tepi = Radar::titik(0, 12, Radar::SKALA_MAKS);

        $this->assertSame(Radar::LEBAR / 2.0, $atas['x']);
        $this->assertLessThan($tepi['y'], $atas['y']);
    }
}
