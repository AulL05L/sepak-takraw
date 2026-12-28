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
 * Grafik "Sejauh apa tim dari target" di Perkembangan tim: sekali lihat ketahuan
 * tes mana yang sudah kuat, mana yang jauh dari target, dan mana yang bergerak.
 */
class PetaTargetTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, TestSession> */
    private array $sesi;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sesi = [
            'lalu' => TestSession::factory()->create(['test_date' => '2026-10-01', 'label' => 'Tes 1']),
            'kini' => TestSession::factory()->create(['test_date' => '2026-11-01', 'label' => 'Tes 2']),
        ];
    }

    /** @param  array<string, float>  $nilai  sesi => nilai */
    private function isi(TestItem $item, Athlete $atlet, array $nilai, string $sisi = ''): void
    {
        foreach ($nilai as $sesi => $v) {
            TestResult::factory()->create([
                'test_session_id' => $this->sesi[$sesi]->id, 'athlete_id' => $atlet->id,
                'test_item_id' => $item->id, 'side' => $sisi, 'value' => $v,
            ]);
        }
    }

    private function buka(Role $peran = Role::PelatihFisik)
    {
        return $this->actingAs(User::factory()->role($peran)->create())->get('/dasbor/biomotor')->assertOk();
    }

    /** @return array<string, mixed> */
    private function baris($r, string $nama): array
    {
        return collect($r->viewData('peta')['baris'])->firstWhere('nama', $nama) ?? $this->fail("{$nama} tidak ada di grafik.");
    }

    public function test_persen_tiap_atlet_memakai_target_gendernya_sendiri(): void
    {
        $lompat = TestItem::factory()->create(['name' => 'Lompat', 'target_l' => 70, 'target_p' => 50]);
        $this->isi($lompat, Athlete::factory()->create(['gender' => 'L']), ['kini' => 63]); // 90%
        $this->isi($lompat, Athlete::factory()->create(['gender' => 'P']), ['kini' => 40]); // 80%

        $sisi = $this->baris($this->buka(), 'Lompat')['sisi'][''];
        $this->assertEqualsWithDelta(85.0, $sisi['kini'], 0.001);
        $this->assertNull($sisi['lalu']);
        $this->assertSame('kuning', $sisi['warna']);
    }

    /** Posisi lama ditarik mundur dari perubahan yang tertulis di layar, supaya garis dan angkanya tidak pernah berselisih. */
    public function test_garis_tes_sebelumnya_searah_dengan_perubahannya(): void
    {
        $kuat = TestItem::factory()->create(['name' => 'Angkat', 'target_l' => 100, 'target_p' => 100]);
        $lari = TestItem::factory()->create(['name' => 'Lari', 'unit' => 'detik', 'target_l' => 3, 'target_p' => 3, 'higher_is_better' => false]);
        foreach (Athlete::factory()->count(2)->create() as $a) {
            $this->isi($kuat, $a, ['lalu' => 80, 'kini' => 100]);
            $this->isi($lari, $a, ['lalu' => 3.75, 'kini' => 4]);
        }

        $r = $this->buka();
        $angkat = $this->baris($r, 'Angkat')['sisi'][''];
        $this->assertEqualsWithDelta(100.0, $angkat['kini'], 0.001);
        $this->assertEqualsWithDelta(80.0, $angkat['lalu'], 0.001);
        $this->assertSame('membaik', $angkat['status']);

        // Waktu lari bertambah berarti memburuk, jadi posisi lamanya lebih dekat ke target.
        $hasil = $this->baris($r, 'Lari')['sisi'][''];
        $this->assertEqualsWithDelta(75.0, $hasil['kini'], 0.001);
        $this->assertEqualsWithDelta(80.0, $hasil['lalu'], 0.1);
        $this->assertSame('menurun', $hasil['status']);
    }

    public function test_diurutkan_dari_yang_terkuat_dan_kalimatnya_menyebut_kedua_ujung(): void
    {
        $a = Athlete::factory()->create();
        foreach (['Sedang' => 80, 'Lemah' => 50, 'Kuat' => 110] as $nama => $nilai) {
            $this->isi(TestItem::factory()->create(['name' => $nama, 'target_l' => 100, 'target_p' => 100]), $a, ['kini' => $nilai]);
        }

        $r = $this->buka();
        $this->assertSame(['Kuat', 'Sedang', 'Lemah'], array_column($r->viewData('peta')['baris'], 'nama'));
        $teks = preg_replace('/\s+/', ' ', strip_tags($r->getContent()));
        $this->assertStringContainsString('Paling kuat: Kuat, 110% dari target.', $teks);
        $this->assertStringContainsString('Paling jauh dari target: Lemah, 50%.', $teks);
    }

    /** Item dua sisi tidak dirata-ratakan; urutannya mengikuti sisi yang lebih lemah. */
    public function test_item_dua_sisi_punya_dua_batang(): void
    {
        $a = Athlete::factory()->create();
        $kaki = TestItem::factory()->bilateral()->create(['name' => 'Kaki', 'target_l' => 100, 'target_p' => 100]);
        $this->isi($kaki, $a, ['kini' => 95], 'kanan');
        $this->isi($kaki, $a, ['kini' => 60], 'kiri');
        $this->isi(TestItem::factory()->create(['name' => 'Lain', 'target_l' => 100, 'target_p' => 100]), $a, ['kini' => 70]);

        $r = $this->buka();
        $kaki = $this->baris($r, 'Kaki');
        $this->assertSame(['hijau', 'merah'], [$kaki['sisi']['kanan']['warna'], $kaki['sisi']['kiri']['warna']]);
        $this->assertSame(['Lain', 'Kaki'], array_column($r->viewData('peta')['baris'], 'nama'));
        $this->assertSame(3, substr_count($r->getContent(), 'class="sp-peta-batang"'));
    }

    public function test_item_tanpa_target_disebut_dan_tanpa_target_sama_sekali_grafiknya_tidak_ada(): void
    {
        $a = Athlete::factory()->create();
        $tanpa = TestItem::factory()->create(['name' => 'Belum bertarget']);
        $this->isi($tanpa, $a, ['kini' => 40]);
        $this->buka()->assertDontSee('Sejauh apa tim dari target');

        $this->isi(TestItem::factory()->create(['name' => 'Bertarget', 'target_l' => 100, 'target_p' => 100]), $a, ['kini' => 40]);
        $r = $this->buka(Role::PelatihTeknik)->assertSee('Sejauh apa tim dari target');
        $this->assertSame([$tanpa->id], $r->viewData('peta')['tanpa_target']);
        $this->assertStringContainsString('Belum bertarget 40', $this->teks($this->dom($r)->query('//*[@class="sp-peta-tanpa"]//a[@href="#kartu-'.$tanpa->id.'"]')->item(0)));
    }

    private function dom($r): \DOMXPath
    {
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$r->getContent());

        return new \DOMXPath($dom);
    }

    private function teks(?\DOMNode $n): string
    {
        $this->assertNotNull($n);

        return trim(preg_replace('/\s+/', ' ', $n->textContent));
    }

    /** Permintaan pengguna 27 Desember 2026: rincian muncul sebagai pop-up saat tes ditekan, tidak menumpuk di bawah halaman. */
    public function test_rincian_tiap_tes_ada_di_popup_dan_tabelnya_dilipat(): void
    {
        $a = Athlete::factory()->create();
        $lompat = TestItem::factory()->create(['name' => 'Lompat', 'target_l' => 100, 'target_p' => 100]);
        $lama = TestItem::factory()->create(['name' => 'Tes lama', 'is_active' => false]);
        $kosong = TestItem::factory()->create(['name' => 'Belum pernah']);
        $this->isi($lompat, $a, ['lalu' => 60, 'kini' => 80]);
        $this->isi($lama, $a, ['kini' => 7]);

        $x = $this->dom($this->buka());

        // Satu pop-up per tes yang punya data, di luar lipatan tabel supaya bisa tampil saat tabelnya tertutup.
        $this->assertSame(['kartu-'.$lompat->id, 'kartu-'.$lama->id], array_map(fn ($n) => $n->nodeValue, iterator_to_array($x->query('//dialog/@id'))));
        $this->assertSame(0, $x->query('//details//dialog')->length);
        $isi = $this->teks($x->query('//dialog[@id="kartu-'.$lompat->id.'"]')->item(0));
        foreach (['Lompat', '80,0', '80% dari target', 'Analisis', 'Nilai per sesi', 'Rata-rata per posisi', 'Tutup'] as $kata) {
            $this->assertStringContainsString($kata, $isi);
        }

        // Dibuka dari grafik, dari tabel, dan juga untuk tes yang sudah tidak dipakai.
        $this->assertSame(1, $x->query('//ol//a[@data-buka-rinci and @href="#kartu-'.$lompat->id.'"]')->length);
        $tabel = '//details[@data-tabel-lengkap and not(@open)]';
        $this->assertSame(1, $x->query($tabel.'//a[@data-buka-rinci and @href="#kartu-'.$lompat->id.'"]')->length);
        $this->assertSame(1, $x->query($tabel.'//a[@data-buka-rinci and @href="#kartu-'.$lama->id.'"]')->length);
        $this->assertStringNotContainsString('Analisis', $this->teks($x->query($tabel)->item(0)));

        // Tes tanpa hasil tetap tercantum, tetapi tidak menawarkan pop-up kosong.
        $this->assertSame(1, $x->query($tabel.'//div[@data-item="'.$kosong->id.'"]')->length);
        $this->assertSame(0, $x->query('//a[@href="#kartu-'.$kosong->id.'"]')->length);
    }

    /** Cabor yang belum punya target tidak punya grafik, jadi tabelnya langsung terbuka. */
    public function test_tanpa_grafik_tabelnya_terbuka(): void
    {
        $this->isi(TestItem::factory()->create(['name' => 'Tanpa target']), Athlete::factory()->create(), ['kini' => 40]);

        $this->assertSame(1, $this->dom($this->buka())->query('//details[@data-tabel-lengkap and @open]')->length);
    }

    /** Rincian di pop-up memakai angka yang sama dengan grafik, bukan hitungan kedua. */
    public function test_rincian_dan_grafik_memakai_angka_yang_sama(): void
    {
        $lari = TestItem::factory()->create(['name' => 'Lari', 'unit' => 'detik', 'target_l' => 3, 'target_p' => 3, 'higher_is_better' => false]);
        $this->isi($lari, Athlete::factory()->create(), ['kini' => 3]);
        $this->isi($lari, Athlete::factory()->create(), ['kini' => 6]);

        $r = $this->buka();
        $kartu = collect($r->viewData('kartu'))->firstWhere('nama', 'Lari');
        $this->assertEqualsWithDelta(75.0, $kartu['target'][''], 0.001);
        $this->assertSame($kartu['target'][''], $this->baris($r, 'Lari')['sisi']['']['kini']);
    }
}
