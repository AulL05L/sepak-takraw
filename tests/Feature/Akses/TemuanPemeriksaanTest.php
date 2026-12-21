<?php

namespace Tests\Feature\Akses;

use App\Enums\Attendance;
use App\Enums\Role;
use App\Models\Athlete;
use App\Models\SessionParticipation;
use App\Models\TestSession;
use App\Models\TrainingSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Temuan pemeriksaan akhir branch akses-per-cabor (21 Desember 2026).
 */
class TemuanPemeriksaanTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-21 09:00 Asia/Jakarta');
    }

    public function test_pelatih_terkunci_tanpa_cabor_tidak_melihat_data_bercabor(): void
    {
        config(['app.kunci_cabor_pelatih' => true]);
        $pelatih = User::factory()->role(Role::PelatihFisik)->cabor(null)->create();
        Athlete::factory()->create(['code' => 'A90', 'sport' => 'panahan']);
        TestSession::factory()->create(['sport' => 'panahan', 'label' => 'Tes Panahan Rahasia']);
        TrainingSession::factory()->create(['sport' => 'panahan', 'session_date' => '2026-12-20', 'duration_minutes' => 123]);

        $this->actingAs($pelatih)->get('/atlet')->assertOk()->assertDontSee('A90');
        $this->actingAs($pelatih)->get('/tes')->assertOk()->assertDontSee('Tes Panahan Rahasia');
        $this->actingAs($pelatih)->get('/latihan')->assertOk()->assertDontSee('123 menit');
    }

    public function test_sesi_latihan_menolak_atlet_cabor_lain(): void
    {
        config(['app.kunci_cabor_pelatih' => true]);
        $pelatih = User::factory()->role(Role::PelatihFisik)->cabor('taekwondo')->create();
        $lain = Athlete::factory()->create(['sport' => 'panahan']);

        $this->actingAs($pelatih)->post('/latihan', [
            'session_date' => '2026-12-21',
            'duration_minutes' => 60,
            'label' => 'fisik',
            'participations' => [['athlete_id' => $lain->id, 'attendance' => Attendance::Hadir->value, 'rpe' => 6]],
        ])->assertSessionHasErrors('participations.0.athlete_id');

        $this->assertSame(0, TrainingSession::query()->count());
    }

    public function test_kartu_latihan_hanya_cabor_aktif(): void
    {
        config(['app.kunci_cabor_pelatih' => true]);
        $pelatih = User::factory()->role(Role::PelatihFisik)->cabor('taekwondo')->create();
        TrainingSession::factory()->create(['sport' => 'taekwondo', 'session_date' => '2026-12-19', 'duration_minutes' => 45]);
        TrainingSession::factory()->create(['sport' => 'panahan', 'session_date' => '2026-12-20', 'duration_minutes' => 123]);
        TrainingSession::factory()->create(['sport' => 'panahan', 'session_date' => '2026-12-16', 'duration_minutes' => 77]);

        $this->actingAs($pelatih)->get('/latihan')->assertOk()
            ->assertDontSee('123 menit')
            ->assertDontSee('77 menit');
    }

    public function test_tren_beban_hanya_sesi_cabor_yang_sama(): void
    {
        $pelatih = User::factory()->role(Role::PelatihFisik)->create();
        $sesi = TrainingSession::factory()->create(['sport' => 'sepak_takraw', 'session_date' => '2026-12-20']);
        $karate = TrainingSession::factory()->create(['sport' => 'karate', 'session_date' => '2026-12-19']);
        foreach ([$sesi, $karate] as $s) {
            SessionParticipation::factory()->create(['training_session_id' => $s->id, 'rpe' => 6]);
        }

        // Hanya satu sesi sepak takraw: belum ada tren. Sesi karate tidak ikut dihitung.
        $this->actingAs($pelatih)->get("/latihan/{$sesi->id}")->assertOk()->assertViewHas('tren', fn ($t) => $t === null);
    }

    public function test_sunting_sesi_menawarkan_atlet_cabor_sesi_itu(): void
    {
        $pelatih = User::factory()->role(Role::PelatihFisik)->create();
        Athlete::factory()->create(['code' => 'K01', 'sport' => 'karate']);
        Athlete::factory()->create(['code' => 'S01', 'sport' => 'sepak_takraw']);
        $sesi = TrainingSession::factory()->create(['sport' => 'karate', 'session_date' => '2026-12-20']);

        // Cabor aktif sepak takraw, sesi yang disunting milik karate.
        $this->actingAs($pelatih)->post('/cabor-aktif', ['cabor' => 'sepak_takraw']);
        $this->actingAs($pelatih)->get("/latihan/{$sesi->id}/edit")->assertOk()
            ->assertSee('K01')
            ->assertDontSee('S01');
    }
}
