<?php

namespace Tests\Feature\Dashboard;

use App\Enums\Role;
use App\Models\Athlete;
use App\Models\TestItem;
use App\Models\TestResult;
use App\Models\TestSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Grafik jarak ke target untuk satu atlet, di profil atlet dan di pop-up Nilai
 * per atlet. Bentuknya sama dengan grafik tim (PetaTargetTest).
 */
class PetaTargetAtletTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<int, TestSession> */
    private array $sesi = [];

    protected function setUp(): void
    {
        parent::setUp();
        foreach ([1 => '2026-08-01', 2 => '2026-09-01', 3 => '2026-10-01'] as $n => $tanggal) {
            $this->sesi[$n] = TestSession::factory()->create(['test_date' => $tanggal, 'label' => 'Tes '.$n]);
        }
    }

    private function item(string $nama, ?float $target = 100, array $atribut = []): TestItem
    {
        return TestItem::factory()->create(['name' => $nama, 'target_l' => $target, 'target_p' => $target] + $atribut);
    }

    /** @param  array<int, float>  $nilai  nomor tes => nilai */
    private function isi(TestItem $item, Athlete $atlet, array $nilai, string $sisi = ''): void
    {
        foreach ($nilai as $n => $v) {
            TestResult::factory()->create([
                'test_session_id' => $this->sesi[$n]->id, 'athlete_id' => $atlet->id,
                'test_item_id' => $item->id, 'side' => $sisi, 'value' => $v,
            ]);
        }
    }

    private function buka(string $alamat, ?User $siapa = null)
    {
        return $this->actingAs($siapa ?? User::factory()->role(Role::PelatihFisik)->create())->get($alamat)->assertOk();
    }

    private function dom($r): \DOMXPath
    {
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$r->getContent());

        return new \DOMXPath($dom);
    }

    private function teks(\DOMXPath $x, string $cari): string
    {
        $n = $x->query($cari)->item(0);
        $this->assertNotNull($n, 'Tidak ditemukan: '.$cari);

        return trim(preg_replace('/\s+/u', ' ', $n->textContent));
    }

    public function test_grafik_profil_memakai_sesi_terakhir_dan_nilai_sebelumnya_milik_tes_itu(): void
    {
        $atlet = Athlete::factory()->create(['gender' => 'P']);
        $lompat = $this->item('Lompat');
        $lompat->forceFill(['target_l' => 200, 'target_p' => 100])->save();
        $lari = $this->item('Lari', 3, ['higher_is_better' => false, 'unit' => 'detik']);
        $tetap = $this->item('Tetap');
        $this->isi($lompat, $atlet, [1 => 60, 3 => 90]); // Tes 2 tidak ikut: pembandingnya Tes 1
        $this->isi($lari, $atlet, [2 => 3, 3 => 4]);
        $this->isi($tetap, $atlet, [2 => 50, 3 => 51]); // berubah 2%, di bawah batas 5%

        $peta = $this->buka("/atlet/{$atlet->id}/detail")->viewData('peta');
        $baris = collect($peta['baris'])->keyBy('nama');

        $this->assertSame(['Lompat', 'Lari', 'Tetap'], array_column($peta['baris'], 'nama'));
        $this->assertEqualsWithDelta(90.0, $baris['Lompat']['sisi']['']['kini'], 0.001);
        $this->assertEqualsWithDelta(60.0, $baris['Lompat']['sisi']['']['lalu'], 0.001);
        $this->assertSame(['hijau', 'membaik'], [$baris['Lompat']['sisi']['']['warna'], $baris['Lompat']['sisi']['']['status']]);
        $this->assertEqualsWithDelta(75.0, $baris['Lari']['sisi']['']['kini'], 0.001);
        $this->assertEqualsWithDelta(100.0, $baris['Lari']['sisi']['']['lalu'], 0.001);
        $this->assertSame('menurun', $baris['Lari']['sisi']['']['status']);
        $this->assertSame('stabil', $baris['Tetap']['sisi']['']['status']);
    }

    public function test_tiap_tes_di_profil_punya_popup_dan_yang_tidak_masuk_grafik_tetap_bisa_dibuka(): void
    {
        $atlet = Athlete::factory()->create();
        $grafik = $this->item('Lompat');
        $absen = $this->item('Lama tidak dites');
        $tanpa = $this->item('Angkat beban', null, ['unit' => 'kg']);
        $mati = $this->item('Tes pensiun', 100, ['is_active' => false]);
        $this->item('Tidak pernah dites');
        $this->isi($grafik, $atlet, [2 => 40, 3 => 80]);
        $this->isi($absen, $atlet, [1 => 70]);
        $this->isi($tanpa, $atlet, [3 => 55]);
        $this->isi($mati, $atlet, [1 => 12]);

        $x = $this->dom($this->buka("/atlet/{$atlet->id}/detail"));

        $this->assertSame(1, $x->query('//ol//a[@data-buka-rinci and @href="#tes-'.$grafik->id.'"]')->length);
        $this->assertSame(1, $x->query('//ol//a[@data-buka-rinci]')->length);
        foreach ([$absen, $tanpa, $mati] as $i) {
            $this->assertSame(1, $x->query('//*[@class="sp-peta-tanpa"]//a[@data-buka-rinci and @href="#tes-'.$i->id.'"]')->length, $i->name);
        }
        $this->assertSame(4, $x->query('//dialog')->length);
        $this->assertSame(0, $x->query('//details//dialog')->length);
        $this->assertStringContainsString('Belum pernah dites: Tidak pernah dites.', $this->teks($x, '//*[@data-bagian="peta"]'));

        $isi = $this->teks($x, '//dialog[@id="tes-'.$grafik->id.'"]');
        foreach (['Lompat', '80% dari target', 'Perubahan dari Tes 2', '100%', 'Nilai per sesi', 'Tutup'] as $kata) {
            $this->assertStringContainsString($kata, $isi);
        }
        $this->assertStringContainsString('belum punya target', $this->teks($x, '//dialog[@id="tes-'.$tanpa->id.'"]'));
    }

    /** Dua berkas Excel klien memakai radar, jadi radarnya tetap ada, hanya dilipat di bawah grafik. */
    public function test_radar_dilipat_di_bawah_grafik(): void
    {
        $atlet = Athlete::factory()->create();
        $this->isi($this->item('Lompat'), $atlet, [3 => 80]);

        $r = $this->buka("/atlet/{$atlet->id}/detail");
        $this->assertSame(1, $this->dom($r)->query('//details[@data-radar-lipat and not(@open)]//*[@data-radar]')->length);
        $r->assertSeeInOrder(['data-bagian="peta"', 'data-radar-lipat'], false);
    }

    public function test_atlet_melihat_grafiknya_sendiri_tanpa_angka_tim(): void
    {
        $atlet = Athlete::factory()->create();
        $lompat = $this->item('Lompat');
        $this->isi($lompat, $atlet, [3 => 80]);
        $this->isi($lompat, Athlete::factory()->create(), [3 => 33]);

        $this->buka("/atlet/{$atlet->id}/detail", User::factory()->forAthlete($atlet)->create())
            ->assertSee('Sejauh apa dari target')
            ->assertSee('80%')
            ->assertDontSee('ata-rata tim', false);
    }

    /** Permintaan pengguna 27 Desember 2026: judul kategori dibedakan warnanya, dan warnanya milik kategori, bukan milik urutan kolom. */
    public function test_judul_kategori_punya_warna_tetap_sampai_ke_kolomnya(): void
    {
        $atlet = Athlete::factory()->create();
        $nomor = function (): array {
            $x = $this->dom($this->buka('/dasbor/ringkasan-tim'));
            $hasil = [];
            foreach ($x->query('//thead//th[@data-kategori and contains(@class, "sp-heatmap-grup")]') as $th) {
                $hasil[trim($th->textContent)] = $th->getAttribute('data-kategori');
            }
            foreach ($hasil as $n) {
                // Judul kategori, judul tes, dan sel nilainya memakai warna yang sama.
                $this->assertGreaterThanOrEqual(2, $x->query('//thead//th[@data-kategori="'.$n.'"]')->length);
                $this->assertGreaterThanOrEqual(1, $x->query('//tbody//td[@data-kategori="'.$n.'"]')->length);
            }

            return $hasil;
        };

        $this->isi($this->item('Lari', 100, ['biomotor' => 'Speed', 'order' => 4]), $atlet, [3 => 80]);
        $this->isi($this->item('Kategori baru', 100, ['biomotor' => 'Koordinasi', 'order' => 9]), $atlet, [3 => 80]);
        $sebelum = $nomor();
        $this->assertNotSame($sebelum['Speed'], $sebelum['Koordinasi']);

        $this->isi($this->item('Kelenturan', 100, ['biomotor' => 'Flexibility', 'order' => 1]), $atlet, [3 => 80]);
        $sesudah = $nomor();
        $this->assertCount(3, array_unique($sesudah));
        $this->assertSame($sebelum['Speed'], $sesudah['Speed']);
    }

    public function test_nama_atlet_di_nilai_per_atlet_membuka_popup_dengan_angka_yang_sama(): void
    {
        $lompat = $this->item('Lompat');
        $kaki = TestItem::factory()->bilateral()->create(['name' => 'Kaki', 'target_l' => 100, 'target_p' => 100]);
        $this->item('Belum dites siapa pun');
        $ada = Athlete::factory()->create(['code' => 'A01']);
        $absen = Athlete::factory()->create(['code' => 'A02']);
        $this->isi($lompat, $ada, [2 => 50, 3 => 80]);
        $this->isi($kaki, $ada, [3 => 60], 'kiri');

        $x = $this->dom($this->buka('/dasbor/ringkasan-tim'));

        // Alamatnya tetap profil, jadi tanpa JavaScript atau dengan klik tengah tautannya tetap berguna.
        $tautan = $x->query('//table//a[@data-buka-rinci="atlet-'.$ada->id.'"]')->item(0);
        $this->assertNotNull($tautan);
        $this->assertStringEndsWith("/atlet/{$ada->id}/detail", $tautan->getAttribute('href'));

        $isi = $this->teks($x, '//dialog[@id="atlet-'.$ada->id.'"]');
        foreach (['Rata-rata 70% dari target', '1 dari 2 tes di bawah 75%', 'Lompat', '80%', '60%', 'membaik', 'Belum dites di Tes 3: Kaki Kanan, Belum dites siapa pun.'] as $kata) {
            $this->assertStringContainsString($kata, $isi);
        }

        // Tanpa hasil, pop-upnya kosong; namanya tetap menuju profil.
        $this->assertSame(0, $x->query('//dialog[@id="atlet-'.$absen->id.'"]')->length);
        $this->assertSame(0, $x->query('//a[@data-buka-rinci="atlet-'.$absen->id.'"]')->length);
    }
}
