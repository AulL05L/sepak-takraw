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

    /** Titik "x,y" sumbu ke-$i dari $n pada persen $p, dihitung dari Radar::titik. */
    private function pt(int $i, int $n, float $p): string
    {
        return implode(',', Radar::titik($i, $n, $p));
    }

    /** @return list<string> titik sebuah busur */
    private function titikBusur(string $busur): array
    {
        return explode(' ', $busur);
    }

    /** Dua belas sumbu bernilai 80 + indeks, dengan sumbu di $kosong dihilangkan. */
    private function dua12(array $kosong = []): array
    {
        $persen = [];
        foreach (range(0, 11) as $i) {
            $persen[] = in_array($i, $kosong, true) ? null : 80.0 + $i;
        }

        return $persen;
    }

    // D-31, dan sumbu radar adalah siklus: sumbu terakhir bertetangga dengan yang pertama.
    public function test_tanpa_celah_satu_poligon_yang_tertutup(): void
    {
        $ruas = Radar::ruas($this->dua12());

        $this->assertCount(1, $ruas);
        $titik = $this->titikBusur($ruas[0]);
        $this->assertCount(13, $titik);
        $this->assertSame($this->pt(0, 12, 80.0), $titik[0]);
        $this->assertSame($this->pt(11, 12, 91.0), $titik[11]);
        $this->assertSame($titik[0], $titik[12]);
    }

    public function test_celah_di_tengah_memberi_satu_busur_dan_sisi_dua_belas_ke_satu_ada(): void
    {
        $ruas = Radar::ruas($this->dua12([5]));

        $this->assertCount(1, $ruas);
        $titik = $this->titikBusur($ruas[0]);
        $this->assertCount(11, $titik);
        // Busur dimulai tepat setelah celah (sumbu 6) dan berakhir tepat sebelumnya (sumbu 4).
        $this->assertSame($this->pt(6, 12, 86.0), $titik[0]);
        $this->assertSame($this->pt(4, 12, 84.0), $titik[10]);
        // Sisi 12 -> 1 berurutan di dalam busur yang sama.
        $this->assertSame($this->pt(11, 12, 91.0), $titik[5]);
        $this->assertSame($this->pt(0, 12, 80.0), $titik[6]);
    }

    public function test_celah_hanya_di_sumbu_pertama_memutus_di_situ_saja(): void
    {
        $ruas = Radar::ruas($this->dua12([0]));

        $this->assertCount(1, $ruas);
        $titik = $this->titikBusur($ruas[0]);
        $this->assertCount(11, $titik);
        $this->assertSame($this->pt(1, 12, 81.0), $titik[0]);
        $this->assertSame($this->pt(11, 12, 91.0), $titik[10]);
    }

    public function test_celah_hanya_di_sumbu_terakhir_memutus_di_situ_saja(): void
    {
        $ruas = Radar::ruas($this->dua12([11]));

        $this->assertCount(1, $ruas);
        $titik = $this->titikBusur($ruas[0]);
        $this->assertCount(11, $titik);
        $this->assertSame($this->pt(0, 12, 80.0), $titik[0]);
        $this->assertSame($this->pt(10, 12, 90.0), $titik[10]);
    }

    public function test_dua_celah_memberi_dua_busur_dengan_ujung_yang_benar(): void
    {
        $ruas = Radar::ruas($this->dua12([2, 8]));

        $this->assertCount(2, $ruas);
        $a = $this->titikBusur($ruas[0]);
        $b = $this->titikBusur($ruas[1]);
        $semua = [$a, $b];
        usort($semua, fn (array $x, array $y) => count($x) <=> count($y));
        // Busur 3..7 (5 titik) dan busur 9..11 lalu 0..1 (5 titik) melintasi batas akhir-awal.
        $this->assertCount(5, $semua[0]);
        $this->assertCount(5, $semua[1]);
        $ujung = array_map(fn (array $t) => [$t[0], $t[4]], [$a, $b]);
        $this->assertContains([$this->pt(3, 12, 83.0), $this->pt(7, 12, 87.0)], $ujung);
        $this->assertContains([$this->pt(9, 12, 89.0), $this->pt(1, 12, 81.0)], $ujung);
    }

    public function test_celah_berdampingan_dihitung_satu_pemutusan(): void
    {
        $ruas = Radar::ruas($this->dua12([5, 6]));

        $this->assertCount(1, $ruas);
        $this->assertCount(10, $this->titikBusur($ruas[0]));
    }

    public function test_busur_satu_titik_tidak_digambar_sebagai_garis(): void
    {
        // Sumbu 1 terisi sendirian di antara dua celah.
        $this->assertSame([], Radar::ruas([null, 50.0, null, null]));
    }

    public function test_semua_sumbu_kosong_atau_hanya_satu_terisi_tanpa_ruas_dan_tanpa_galat(): void
    {
        $this->assertSame([], Radar::ruas([null, null, null, null]));
        $this->assertSame([], Radar::ruas([null, 50.0, null, null]));
        $this->assertSame([], Radar::ruas([50.0]));
        $this->assertSame([], Radar::ruas([]));
    }

    public function test_dua_sumbu_bertetangga_di_batas_akhir_awal_menyambung(): void
    {
        // Hanya sumbu 3 dan 0 dari 4 yang terisi; keduanya bertetangga pada siklus.
        $ruas = Radar::ruas([60.0, null, null, 70.0]);

        $this->assertCount(1, $ruas);
        $this->assertSame([$this->pt(3, 4, 70.0), $this->pt(0, 4, 60.0)], $this->titikBusur($ruas[0]));
    }

    public function test_sumbu_tanpa_nilai_tidak_menjadi_titik_di_pusat(): void
    {
        $pusat = (Radar::LEBAR / 2).','.(Radar::TINGGI / 2);

        foreach (Radar::ruas($this->dua12([3])) as $ruas) {
            $this->assertStringNotContainsString($pusat, $ruas);
        }
    }

    public function test_nol_tercatat_adalah_titik_di_pusat_bukan_celah(): void
    {
        // 0% (diukur dan hasilnya nol) beda dari null (tidak diukur).
        $this->assertCount(5, $this->titikBusur(Radar::ruas([0.0, 50.0, 60.0, 70.0])[0]));
        $this->assertSame([], Radar::ruas([0.0, null, null]));
        $this->assertCount(1, Radar::ruas([0.0, null, 60.0]));
    }

    public function test_nomor_sumbu_jatuh_di_luar_tepi_terluar_pada_arah_sumbunya(): void
    {
        $atas = Radar::etiket(0, 12);
        $tepi = Radar::titik(0, 12, Radar::SKALA_MAKS);

        $this->assertSame(Radar::LEBAR / 2.0, $atas['x']);
        $this->assertLessThan($tepi['y'], $atas['y']);
    }
}
