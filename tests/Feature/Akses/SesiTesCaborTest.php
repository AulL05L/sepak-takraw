<?php

namespace Tests\Feature\Akses;

use App\Enums\Role;
use App\Models\Anthropometric;
use App\Models\Athlete;
use App\Models\TestSession;
use App\Models\User;
use App\Support\Laporan\LaporanSesiTes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Sesi tes milik satu cabor, seperti sesi latihan. Pelatih: taekwondo.
 */
class SesiTesCaborTest extends TestCase
{
    use RefreshDatabase;

    /** Tes ini memeriksa pembatasan, jadi sakelar KUNCI_CABOR_PELATIH dinyalakan. */
    protected function setUp(): void
    {
        parent::setUp();
        config(['app.kunci_cabor_pelatih' => true]);
    }

    private function pelatih(): User
    {
        return User::factory()->role(Role::PelatihFisik)->cabor('taekwondo')->create();
    }

    public function test_daftar_tes_hanya_cabor_pelatih(): void
    {
        TestSession::factory()->create(['label' => 'Tes Taekwondo Januari', 'sport' => 'taekwondo']);
        TestSession::factory()->create(['label' => 'Tes Panahan Rahasia', 'sport' => 'panahan']);

        $this->actingAs($this->pelatih())->get('/tes')
            ->assertOk()->assertSee('Tes Taekwondo Januari')->assertDontSee('Tes Panahan Rahasia');
    }

    public function test_sesi_tes_cabor_lain_ditolak(): void
    {
        $pelatih = $this->pelatih();
        $sesi = TestSession::factory()->create(['sport' => 'panahan']);
        $a = Athlete::factory()->create(['code' => 'A60', 'sport' => 'panahan']);

        $this->actingAs($pelatih)->get("/tes/{$sesi->id}")->assertForbidden();
        $this->actingAs($pelatih)->get("/tes/{$sesi->id}/edit")->assertForbidden();
        $this->actingAs($pelatih)->put("/tes/{$sesi->id}", ['test_date' => '2026-12-01', 'label' => 'X'])->assertForbidden();
        $this->actingAs($pelatih)->post("/tes/{$sesi->id}/selesai")->assertForbidden();
        $this->actingAs($pelatih)->post("/tes/{$sesi->id}/antropometri", ['athlete_id' => $a->id])->assertForbidden();
        $this->actingAs($pelatih)->get("/tes/{$sesi->id}/atlet/{$a->id}")->assertForbidden();
        $this->actingAs($pelatih)->post("/tes/{$sesi->id}/atlet/{$a->id}", ['hasil' => []])->assertForbidden();
    }

    public function test_hasil_atlet_beda_cabor_dengan_sesi_ditolak(): void
    {
        $pengelola = User::factory()->role(Role::Pengelola)->create();
        $sesi = TestSession::factory()->create(['sport' => 'taekwondo']);
        $panahan = Athlete::factory()->create(['code' => 'A61', 'sport' => 'panahan']);

        $this->actingAs($pengelola)->get("/tes/{$sesi->id}/atlet/{$panahan->id}")->assertNotFound();
        $this->actingAs($pengelola)->post("/tes/{$sesi->id}/atlet/{$panahan->id}", ['hasil' => []])->assertNotFound();
        $this->actingAs($pengelola)->post("/tes/{$sesi->id}/antropometri", [
            'athlete_id' => $panahan->id, 'height_cm' => 170, 'weight_kg' => 60,
        ])->assertSessionHasErrorsIn('antropometri', 'athlete_id');
        $this->assertSame(0, Anthropometric::query()->count());
    }

    public function test_daftar_atlet_di_sesi_hanya_cabor_sesi(): void
    {
        Athlete::factory()->create(['code' => 'A62', 'sport' => 'taekwondo']);
        Athlete::factory()->create(['code' => 'A63', 'sport' => 'panahan']);
        $sesi = TestSession::factory()->create(['sport' => 'taekwondo']);

        $this->actingAs(User::factory()->role(Role::Pengelola)->create())->get("/tes/{$sesi->id}")
            ->assertOk()->assertSee('A62')->assertDontSee('A63');
    }

    public function test_kiriman_sheets_hanya_atlet_cabor_sesi(): void
    {
        Athlete::factory()->create(['code' => 'A64', 'sport' => 'taekwondo']);
        Athlete::factory()->create(['code' => 'A65', 'sport' => 'panahan']);
        $sesi = TestSession::factory()->create(['sport' => 'taekwondo']);

        $kode = array_map(fn ($baris) => $baris[0] ?? null, LaporanSesiTes::baris($sesi));

        $this->assertContains('A64', $kode);
        $this->assertNotContains('A65', $kode);
    }

    public function test_sesi_baru_milik_cabor_aktif(): void
    {
        $this->actingAs($this->pelatih())->post('/tes', ['test_date' => '2026-12-01', 'label' => 'Tes Desember'])
            ->assertRedirect();

        $this->assertSame('taekwondo', TestSession::query()->where('label', 'Tes Desember')->value('sport'));
    }

    public function test_atlet_hanya_melihat_sesi_cabornya(): void
    {
        $atlet = User::factory()->forAthlete(Athlete::factory()->create(['sport' => 'taekwondo']))->create();
        $sendiri = TestSession::factory()->create(['sport' => 'taekwondo']);
        $lain = TestSession::factory()->create(['sport' => 'panahan', 'label' => 'Tes Panahan Rahasia']);

        $this->actingAs($atlet)->get("/tes/{$sendiri->id}")->assertOk();
        $this->actingAs($atlet)->get("/tes/{$lain->id}")->assertForbidden();
        $this->actingAs($atlet)->get('/tes')->assertDontSee('Tes Panahan Rahasia');
    }
}
