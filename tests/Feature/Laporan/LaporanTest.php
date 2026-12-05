<?php

namespace Tests\Feature\Laporan;

use App\Enums\ReadinessStatus;
use App\Enums\Role;
use App\Models\Athlete;
use App\Models\ReadinessAnswer;
use App\Models\ReadinessEntry;
use App\Models\ReadinessQuestionnaire;
use App\Models\TestItem;
use App\Models\TestResult;
use App\Models\TestSession;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use ZipArchive;

/**
 * Laporan cetak dan Excel, per atlet dan per tim: hak akses, isi, dan berkas.
 */
class LaporanTest extends TestCase
{
    use RefreshDatabase;

    private Athlete $atlet;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-30 08:00 Asia/Jakarta');

        $this->atlet = Athlete::factory()->create(['code' => 'A05', 'gender' => 'L', 'position' => 'smash']);
        $kuesioner = ReadinessQuestionnaire::factory()->active()->create();
        $entri = ReadinessEntry::factory()->create([
            'athlete_id' => $this->atlet->id,
            'questionnaire_id' => $kuesioner->id,
            'entry_date' => '2026-11-30',
            'complaint' => true,
            'complaint_note' => 'Lutut kiri nyeri',
            'status' => ReadinessStatus::Merah,
            'status_tanpa_keluhan' => ReadinessStatus::Hijau,
        ]);
        foreach ($kuesioner->questions as $q) {
            ReadinessAnswer::query()->create(['entry_id' => $entri->id, 'question_id' => $q->id, 'value' => 3]);
        }

        $sesi = TestSession::factory()->create(['test_date' => '2026-11-20', 'label' => 'Tes November']);
        $item = TestItem::factory()->create(['name' => 'Lompat uji', 'unit' => 'cm', 'biomotor' => 'Leg Power',
            'higher_is_better' => true, 'target_l' => 60, 'target_p' => 50, 'order' => 1]);
        TestResult::query()->create(['test_session_id' => $sesi->id, 'athlete_id' => $this->atlet->id, 'test_item_id' => $item->id,
            'side' => '', 'inputs' => ['value' => 42], 'value' => 42]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function peran(Role $r, array $atribut = []): User
    {
        return User::factory()->role($r)->create($atribut);
    }

    public function test_laporan_atlet_kondisi_fisik_tanpa_kesiapan(): void
    {
        $this->actingAs($this->peran(Role::PelatihFisik))->get('/atlet/'.$this->atlet->id.'/laporan')
            ->assertOk()
            ->assertSee('Profil kondisi fisik atlet')
            ->assertSee('A05')
            ->assertSee('Item test fisik')
            ->assertSee('Lompat uji')
            ->assertSee('70%')                        // 42 / 60
            ->assertSee('Kesiapan harian')            // tombol pindah laporan
            ->assertDontSee('Monitoring harian')
            ->assertDontSee('Lutut kiri nyeri')
            ->assertDontSee('Kepala Program Pembinaan')
            ->assertSee('Cetak / Simpan PDF')
            ->assertDontSee('Unduh Excel');
    }

    public function test_laporan_kesiapan_atlet_terpisah(): void
    {
        $this->actingAs($this->peran(Role::PelatihFisik))->get('/atlet/'.$this->atlet->id.'/laporan/kesiapan')
            ->assertOk()
            ->assertSee('Laporan kesiapan harian')
            ->assertSee('Arah pemulihan: Pemulihan dulu')
            ->assertSee('Cek keluhan fisik sebelum latihan')
            ->assertSee('Monitoring harian (14 hari)')
            ->assertSee('Riwayat keluhan fisik (1)')
            ->assertSee('Lutut kiri nyeri')
            ->assertDontSee('Item test fisik');
    }

    public function test_atlet_hanya_bisa_membuka_laporannya_sendiri(): void
    {
        $akun = $this->peran(Role::Atlet, ['athlete_id' => $this->atlet->id]);
        $lain = Athlete::factory()->create();

        $this->actingAs($akun)->get('/atlet/'.$this->atlet->id.'/laporan')->assertOk();
        $this->actingAs($akun)->get('/atlet/'.$this->atlet->id.'/laporan/kesiapan')->assertOk();
        $this->actingAs($akun)->get('/atlet/'.$lain->id.'/laporan')->assertForbidden();
        $this->actingAs($akun)->get('/atlet/'.$lain->id.'/laporan/kesiapan')->assertForbidden();
        $this->actingAs($akun)->get('/laporan/excel')->assertForbidden();
        $this->actingAs($akun)->get('/laporan')->assertForbidden();
        $this->actingAs($akun)->get('/laporan/kesiapan')->assertForbidden();
    }

    public function test_pelatih_teknik_tidak_melihat_keluhan_di_laporan(): void
    {
        $teknik = $this->peran(Role::PelatihTeknik);

        $this->actingAs($teknik)->get('/atlet/'.$this->atlet->id.'/laporan/kesiapan')
            ->assertOk()
            ->assertDontSee('Cek keluhan fisik')
            ->assertDontSee('Pemulihan dulu')
            ->assertDontSee('Riwayat keluhan fisik')
            ->assertDontSee('Lutut kiri nyeri');

        $this->actingAs($teknik)->get('/laporan')
            ->assertOk()
            ->assertSee('Laporan tim · tes fisik')
            ->assertSee('Biomotor semua atlet')
            ->assertSee('IMT semua atlet')
            ->assertDontSee('Kesiapan harian 14 hari semua atlet');

        $this->actingAs($teknik)->get('/laporan/kesiapan')
            ->assertOk()
            ->assertSee('Laporan tim · kesiapan harian')
            ->assertSee('Kesiapan harian 14 hari semua atlet')
            ->assertDontSee('<th>Keluhan</th>', false)
            ->assertSee('Lanjut sesuai program')
            ->assertDontSee('Pemulihan dulu');
    }

    public function test_excel_tim_meniru_workbook_pelatih_dengan_rumus(): void
    {
        $respons = $this->actingAs($this->peran(Role::PelatihFisik))->get('/laporan/excel')->assertOk();
        $this->assertStringContainsString('spreadsheetml', $respons->headers->get('Content-Type'));

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($respons->getFile()->getPathname()) === true);
        $workbook = $zip->getFromName('xl/workbook.xml');
        foreach (['BMI &amp; Biomotor', '1 RM', 'Keterangan'] as $nama) {
            $this->assertStringContainsString('name="'.$nama.'"', $workbook);
        }

        $lembar = $zip->getFromName('xl/worksheets/sheet1.xml');
        // Kode atlet, bukan nama; judul dan rumus seperti workbook pelatih.
        $this->assertStringContainsString('A05', $lembar);
        $this->assertStringContainsString('Body Mass Index', $lembar);
        $this->assertStringContainsString('T Test', $lembar);
        $this->assertStringContainsString('<f>IF(OR(T4=&quot;&quot;,$X4=&quot;&quot;),&quot;&quot;,T4/$X4)</f>', $lembar);
        $this->assertStringContainsString('3.46*(FX4+FY4/(FX4*0.4325+7.0048))+12.2', $lembar);
        $this->assertStringContainsString('RANK(GO4,$GO$4:$GO$4,0)', $lembar);
        $zip->close();
    }

    public function test_tidak_ada_excel_per_atlet(): void
    {
        $this->actingAs($this->peran(Role::PelatihFisik))->get('/atlet/'.$this->atlet->id.'/laporan/excel')->assertNotFound();
    }
}
