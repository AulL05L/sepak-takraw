<?php

namespace Tests\Unit;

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
        $this->assertContains('Beban naik terlalu cepat', $judul);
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

        $this->assertSame(['beban', 'tidur', 'nutrisi'], $this->tema($h));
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
}
