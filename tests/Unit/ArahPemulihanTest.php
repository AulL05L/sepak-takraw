<?php

namespace Tests\Unit;

use App\Enums\FasePeriodisasi;
use App\Enums\ReadinessStatus;
use App\Support\Pemulihan\ArahPemulihan;
use PHPUnit\Framework\TestCase;

class ArahPemulihanTest extends TestCase
{
    /** Sinyal atlet yang baik-baik saja; tiap test mengubah satu bagian. */
    private function sinyal(array $ubah = []): array
    {
        return array_merge([
            'status' => ReadinessStatus::Hijau,
            'statusTanpaKeluhan' => ReadinessStatus::Hijau,
            'jawaban' => [
                ['tema' => 'tidur', 'teks' => 'Kualitas tidur semalam', 'nilai' => 4, 'maks' => 5, 'jarak' => 3],
                ['tema' => 'otot', 'teks' => 'Nyeri otot hari ini', 'nilai' => 2, 'maks' => 5, 'jarak' => 3],
            ],
            'keluhan' => false,
            'catatanKeluhan' => false,
            'rhr' => 56,
            'rhrBiasa' => 56.0,
            'rhrSd' => 2.0,
            'tidurMenit' => 480,
            'monotony' => 1.2,
            'acwr' => 1.0,
            'bebanVsTim' => 0.0,
        ], $ubah);
    }

    private function tema(array $hasil): array
    {
        return array_column($hasil['saran'], 'tema');
    }

    public function test_kondisi_baik_lanjut_tanpa_saran(): void
    {
        $h = ArahPemulihan::dari($this->sinyal(), true);

        $this->assertSame('lanjut', $h['arah']);
        $this->assertSame([], $h['saran']);
    }

    public function test_tidur_buruk_dari_jawaban_atau_lama_tidur(): void
    {
        $jawabanRendah = $this->sinyal(['jawaban' => [['tema' => 'tidur', 'teks' => 'Kualitas tidur semalam', 'nilai' => 2, 'maks' => 5, 'jarak' => 1]]]);
        $this->assertContains('tidur', $this->tema(ArahPemulihan::dari($jawabanRendah, true)));

        $kurangJam = ArahPemulihan::dari($this->sinyal(['tidurMenit' => 330]), true);
        $this->assertContains('tidur', $this->tema($kurangJam));
        $this->assertStringContainsString('5,5 jam', $kurangJam['saran'][0]['alasan']);
    }

    public function test_nadi_naik_melebihi_swc_menurunkan_beban(): void
    {
        $h = ArahPemulihan::dari($this->sinyal(['rhr' => 62]), true);

        $this->assertSame('kurangi', $h['arah']);
        $this->assertSame('beban', $h['saran'][0]['tema']);
        $this->assertStringContainsString('Nadi 62 bpm', $h['saran'][0]['alasan']);
    }

    public function test_kenaikan_nadi_kecil_diabaikan(): void
    {
        // SWC = max(0,5 x 2, 3) = 3 bpm: naik 2 bpm masih wajar.
        $h = ArahPemulihan::dari($this->sinyal(['rhr' => 58]), true);

        $this->assertSame('lanjut', $h['arah']);
    }

    public function test_nadi_naik_dan_lelah_berarti_pemulihan_dulu(): void
    {
        $h = ArahPemulihan::dari($this->sinyal([
            'rhr' => 63,
            'jawaban' => [['tema' => 'lelah', 'teks' => 'Tingkat kelelahan hari ini', 'nilai' => 5, 'maks' => 5, 'jarak' => 0]],
        ]), true);

        $this->assertSame('pulihkan', $h['arah']);
    }

    public function test_status_merah_berarti_pemulihan_dulu(): void
    {
        $h = ArahPemulihan::dari($this->sinyal(['status' => ReadinessStatus::Merah, 'statusTanpaKeluhan' => ReadinessStatus::Merah]), true);

        $this->assertSame('pulihkan', $h['arah']);
        $this->assertSame('Pemulihan dulu', $h['label']);
    }

    public function test_beban_acwr_dan_monotony_tinggi(): void
    {
        $h = ArahPemulihan::dari($this->sinyal(['acwr' => 1.7, 'monotony' => 2.4]), true);
        $judul = array_column($h['saran'], 'judul');

        $this->assertSame('kurangi', $h['arah']);
        $this->assertContains('Beban naik cepat', $judul);
        $this->assertContains('Variasikan beban latihan', $judul);
    }

    public function test_keluhan_hanya_untuk_pembaca_yang_berhak(): void
    {
        // Status lengkap merah karena keluhan bercatatan; tanpa keluhan tetap hijau.
        $s = $this->sinyal([
            'status' => ReadinessStatus::Merah,
            'statusTanpaKeluhan' => ReadinessStatus::Hijau,
            'keluhan' => true,
            'catatanKeluhan' => true,
        ]);

        $fisik = ArahPemulihan::dari($s, true);
        $this->assertSame('pulihkan', $fisik['arah']);
        $this->assertSame('medis', $fisik['saran'][0]['tema']);
        $this->assertTrue($fisik['saran'][0]['keluhan']);

        // Pelatih teknik: arah dari status tanpa keluhan, dan tidak ada saran keluhan.
        $teknik = ArahPemulihan::dari($s, false);
        $this->assertSame('lanjut', $teknik['arah']);
        $this->assertNotContains('medis', $this->tema($teknik));
    }

    public function test_jawaban_kesehatan_dan_otot_hanya_untuk_pembaca_yang_berhak(): void
    {
        $s = $this->sinyal(['jawaban' => [
            ['tema' => 'kesehatan', 'teks' => 'Kesehatan', 'nilai' => 2, 'maks' => 5, 'jarak' => 1],
            ['tema' => 'otot', 'teks' => 'Nyeri otot', 'nilai' => 2, 'maks' => 5, 'jarak' => 1],
            ['tema' => 'tidur', 'teks' => 'Kualitas tidur', 'nilai' => 2, 'maks' => 5, 'jarak' => 1],
        ], 'rhr' => 62]);

        $fisik = ArahPemulihan::dari($s, true);
        $this->assertSame('pulihkan', $fisik['arah']);
        $this->assertContains('medis', $this->tema($fisik));
        $this->assertContains('otot', $this->tema($fisik));

        // Nadi naik tetap terbaca, tetapi nyeri otot tidak boleh ikut memperberat arah
        // maupun muncul sebagai alasan modalitas.
        $teknik = ArahPemulihan::dari($s, false);
        $this->assertSame('kurangi', $teknik['arah']);
        $this->assertNotContains('medis', $this->tema($teknik));
        $this->assertNotContains('otot', $this->tema($teknik));
        $this->assertContains('tidur', $this->tema($teknik));
        $alasan = implode(' ', array_column($teknik['saran'], 'alasan'));
        $this->assertStringNotContainsStringIgnoringCase('nyeri otot', $alasan);
        $this->assertStringNotContainsString('Kesehatan', $alasan);
    }

    public function test_mental_digabung_jadi_satu_saran(): void
    {
        $h = ArahPemulihan::dari($this->sinyal(['jawaban' => [
            ['tema' => 'stres', 'teks' => 'Tingkat stres hari ini', 'nilai' => 5, 'maks' => 5, 'jarak' => 0],
            ['tema' => 'suasana', 'teks' => 'Suasana hati hari ini', 'nilai' => 2, 'maks' => 5, 'jarak' => 1],
        ]]), true);

        $this->assertSame(['mental'], $this->tema($h));
        $this->assertStringContainsString('Tingkat stres hari ini dinilai 5 dari 5', $h['saran'][0]['alasan']);
    }

    public function test_saran_penting_tampil_lebih_dulu(): void
    {
        $h = ArahPemulihan::dari($this->sinyal([
            'tidurMenit' => 300,
            'acwr' => 1.8,
            'jawaban' => [['tema' => 'makan', 'teks' => 'Nafsu makan hari ini', 'nilai' => 1, 'maks' => 5, 'jarak' => 0]],
        ]), true);

        // ACWR tinggi juga memicu saran modalitas (pakaian kompresi), urutannya sesudah tidur.
        $this->assertSame(['beban', 'tidur', 'modalitas', 'nutrisi'], $this->tema($h));
    }

    public function test_belum_ada_baseline_tetap_memberi_saran(): void
    {
        $h = ArahPemulihan::dari($this->sinyal([
            'status' => ReadinessStatus::BelumAdaBaseline,
            'statusTanpaKeluhan' => ReadinessStatus::BelumAdaBaseline,
            'rhrBiasa' => null,
            'tidurMenit' => 360,
        ]), true);

        $this->assertSame('belum', $h['arah']);
        $this->assertSame(['tidur'], $this->tema($h));
    }

    public function test_tema_dibaca_dari_teks_pertanyaan(): void
    {
        $this->assertSame('tidur', ArahPemulihan::tema('Kualitas tidur semalam'));
        $this->assertSame('otot', ArahPemulihan::tema('Pegal di kaki'));
        $this->assertSame('lelah', ArahPemulihan::tema('Tingkat kelelahan hari ini'));
        $this->assertSame('makan', ArahPemulihan::tema('Nafsu makan hari ini'));
        $this->assertSame('lain', ArahPemulihan::tema('Konsentrasi saat kuliah'));
    }

    public function test_setiap_saran_membawa_rujukan(): void
    {
        $h = ArahPemulihan::dari($this->sinyal([
            'keluhan' => true,
            'rhr' => 66,
            'tidurMenit' => 300,
            'monotony' => 2.5,
            'acwr' => 1.8,
            'bebanVsTim' => 50.0,
            'jawaban' => [
                ['tema' => 'lelah', 'teks' => 'Kelelahan', 'nilai' => 1, 'maks' => 5, 'jarak' => 0],
                ['tema' => 'otot', 'teks' => 'Nyeri otot', 'nilai' => 1, 'maks' => 5, 'jarak' => 0],
                ['tema' => 'makan', 'teks' => 'Nafsu makan', 'nilai' => 1, 'maks' => 5, 'jarak' => 0],
                ['tema' => 'kesehatan', 'teks' => 'Kesehatan', 'nilai' => 1, 'maks' => 5, 'jarak' => 0],
                ['tema' => 'stres', 'teks' => 'Stres', 'nilai' => 5, 'maks' => 5, 'jarak' => 0],
                ['tema' => 'lain', 'teks' => 'Konsentrasi', 'nilai' => 1, 'maks' => 5, 'jarak' => 0],
            ],
        ]), true);

        $this->assertCount(13, $h['saran']);
        foreach ($h['saran'] as $saran) {
            $this->assertMatchesRegularExpression('/\\d{4}/', $saran['rujukan'], $saran['judul']);
        }
    }

    public function test_takaran_nutrisi_dihitung_dari_berat_badan(): void
    {
        $h = ArahPemulihan::dari($this->sinyal([
            'beratKg' => 60.0,
            'jawaban' => [['tema' => 'makan', 'teks' => 'Nafsu makan', 'nilai' => 1, 'maks' => 5, 'jarak' => 0]],
        ]), true);

        // 1,0 dan 1,2 g/kg = 60 dan 72 g (dibulatkan ke 5: 70); protein 0,3 g/kg = 18 g (20); cairan 5 dan 7 ml/kg = 300 dan 420 ml.
        $isi = $h['saran'][0]['isi'];
        $this->assertStringContainsString('karbohidrat 60 sampai 70 g', $isi);
        $this->assertStringContainsString('protein sekitar 20 g', $isi);
        $this->assertStringContainsString('Minum 300 sampai 420 ml', $isi);
        $this->assertStringContainsString('60,0 kg', $isi);
    }

    public function test_takaran_nutrisi_tanpa_berat_badan_memakai_rumus_per_kg(): void
    {
        $this->assertStringContainsString('1,0 sampai 1,2 g per kg', ArahPemulihan::takaranNutrisi(null));
    }

    /** Lelah dan nyeri otot: sinyal yang memicu modalitas pendinginan. */
    private function capek(array $ubah = []): array
    {
        return $this->sinyal(array_merge([
            'jawaban' => [
                ['tema' => 'lelah', 'teks' => 'Kelelahan', 'nilai' => 1, 'maks' => 5, 'jarak' => 0],
                ['tema' => 'otot', 'teks' => 'Nyeri otot', 'nilai' => 1, 'maks' => 5, 'jarak' => 0],
            ],
        ], $ubah));
    }

    private function modalitas(array $hasil): array
    {
        $saran = array_values(array_filter($hasil['saran'], fn ($x) => $x['tema'] === 'modalitas'));

        return $saran === [] ? [] : array_column($saran[0]['rincian'], 'nama');
    }

    public function test_tanpa_tanda_tidak_ada_modalitas(): void
    {
        $this->assertSame([], $this->modalitas(ArahPemulihan::dari($this->sinyal(), true)));
    }

    public function test_nyeri_otot_tanpa_fase_memberi_ice_bath_dan_massage(): void
    {
        $this->assertSame(['Ice bath (rendam air dingin)', 'Massage'], $this->modalitas(ArahPemulihan::dari($this->capek(), true)));
    }

    public function test_fase_persiapan_menahan_ice_bath(): void
    {
        $h = ArahPemulihan::dari($this->capek(['fase' => FasePeriodisasi::PersiapanUmum]), true);

        $this->assertSame(['Pemulihan aktif', 'Massage'], $this->modalitas($h));
        $saran = array_values(array_filter($h['saran'], fn ($x) => $x['tema'] === 'modalitas'))[0];
        $this->assertStringContainsString('Roberts dkk., 2015', $saran['rujukan']);
        $this->assertStringContainsString('fase persiapan umum', $saran['alasan']);
    }

    public function test_pertandingan_dekat_mengutamakan_pulih_cepat_walau_fase_persiapan(): void
    {
        $h = ArahPemulihan::dari($this->capek(['fase' => FasePeriodisasi::PersiapanKhusus, 'hariKePertandingan' => 2]), true);

        $this->assertSame(['Ice bath (rendam air dingin)', 'Massage'], $this->modalitas($h));
    }

    public function test_pertandingan_mendekat_tanpa_tanda_tidak_memunculkan_saran(): void
    {
        $this->assertSame([], $this->modalitas(ArahPemulihan::dari($this->sinyal(['fase' => 'kompetisi', 'hariKePertandingan' => 2]), true)));
    }

    public function test_hari_setelah_pertandingan_tanpa_tanda_tetap_memberi_kompresi(): void
    {
        $h = ArahPemulihan::dari($this->sinyal(['fase' => 'kompetisi', 'hariKePertandingan' => -1]), true);

        $this->assertSame(['Pakaian kompresi'], $this->modalitas($h));
    }

    public function test_lelah_tanpa_nyeri_otot_memberi_contrast_bath(): void
    {
        $h = ArahPemulihan::dari($this->sinyal([
            'fase' => FasePeriodisasi::Kompetisi,
            'jawaban' => [['tema' => 'lelah', 'teks' => 'Kelelahan', 'nilai' => 1, 'maks' => 5, 'jarak' => 0]],
        ]), true);

        $this->assertSame(['Contrast bath'], $this->modalitas($h));
    }

    public function test_prakompetisi_menahan_ice_bath_kecuali_pertandingan_dekat(): void
    {
        $jauh = ArahPemulihan::dari($this->capek(['fase' => FasePeriodisasi::Prakompetisi]), true);
        $this->assertSame(['Pemulihan aktif', 'Massage'], $this->modalitas($jauh));

        $dekat = ArahPemulihan::dari($this->capek(['fase' => FasePeriodisasi::Prakompetisi, 'hariKePertandingan' => 2]), true);
        $this->assertSame(['Ice bath (rendam air dingin)', 'Massage'], $this->modalitas($dekat));
    }

    public function test_saran_acwr_berbingkai_pengingat_dengan_rujukan_kritik(): void
    {
        $h = ArahPemulihan::dari($this->sinyal(['acwr' => 1.8]), true);
        $s = array_values(array_filter($h['saran'], fn ($x) => $x['judul'] === 'Beban naik cepat'))[0];

        $this->assertStringContainsString('bukan ramalan cedera', $s['isi']);
        $this->assertStringContainsString('Impellizzeri dkk., 2020', $s['rujukan']);
    }

    public function test_fase_persiapan_tanpa_latihan_kekuatan_hari_itu_tidak_menahan_ice_bath(): void
    {
        $h = ArahPemulihan::dari($this->capek(['fase' => FasePeriodisasi::PersiapanUmum, 'latihanKekuatan' => false]), true);

        $this->assertSame(['Ice bath (rendam air dingin)', 'Massage'], $this->modalitas($h));
    }
}
