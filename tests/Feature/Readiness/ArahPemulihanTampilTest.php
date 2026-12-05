<?php

namespace Tests\Feature\Readiness;

use App\Enums\ReadinessStatus;
use App\Enums\Role;
use App\Models\Athlete;
use App\Models\ReadinessAnswer;
use App\Models\ReadinessEntry;
use App\Models\ReadinessQuestionnaire;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Arah pemulihan di layar: atlet setelah mengisi, kartu pelatih, dan profil.
 * Saran dari keluhan fisik hanya untuk yang berhak melihat keluhan (D-1).
 */
class ArahPemulihanTampilTest extends TestCase
{
    use RefreshDatabase;

    private Athlete $atlet;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-30 08:00 Asia/Jakarta');

        $kuesioner = ReadinessQuestionnaire::factory()->active()->create();
        $this->atlet = Athlete::factory()->create(['code' => 'A07']);

        // Merah karena keluhan bercatatan; tanpa keluhan kuning karena tidur buruk.
        $entri = ReadinessEntry::factory()->create([
            'athlete_id' => $this->atlet->id,
            'questionnaire_id' => $kuesioner->id,
            'entry_date' => '2026-11-30',
            'complaint' => true,
            'complaint_note' => 'Engkel kanan nyeri',
            'sleep_minutes' => 300,
            'status' => ReadinessStatus::Merah,
            'status_tanpa_keluhan' => ReadinessStatus::Kuning,
        ]);
        // Tidur 1 (buruk), nyeri 2, stres 2.
        foreach ($kuesioner->questions()->orderBy('order')->get() as $i => $q) {
            ReadinessAnswer::query()->create(['entry_id' => $entri->id, 'question_id' => $q->id, 'value' => [1, 2, 2][$i]]);
        }
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_atlet_melihat_arah_setelah_mengisi(): void
    {
        $akun = User::factory()->role(Role::Atlet)->create(['athlete_id' => $this->atlet->id]);

        $this->actingAs($akun)->get('/readiness')
            ->assertOk()
            ->assertSee('Arah pemulihan hari ini')
            ->assertSee('Pemulihan dulu')
            ->assertSee('Cek keluhan fisik sebelum latihan')
            ->assertSee('Utamakan tidur malam ini');

        $this->actingAs($akun)->get('/saya')->assertOk()->assertSee('Arah pemulihan hari ini');
    }

    public function test_pelatih_fisik_melihat_saran_keluhan_di_kartu(): void
    {
        $fisik = User::factory()->role(Role::PelatihFisik)->create();

        $this->actingAs($fisik)->get('/dasbor')
            ->assertOk()
            ->assertSee('Arah pemulihan')
            ->assertSee('Pemulihan dulu')
            ->assertSee('Cek keluhan fisik sebelum latihan');
    }

    public function test_pelatih_teknik_tidak_melihat_saran_dari_keluhan(): void
    {
        $teknik = User::factory()->role(Role::PelatihTeknik)->create();

        $respons = $this->actingAs($teknik)->get('/dasbor')->assertOk();
        $respons->assertSee('Kurangi beban')
            ->assertDontSee('Cek keluhan fisik')
            ->assertDontSee('Pemulihan dulu');

        $this->actingAs($teknik)->get('/atlet/'.$this->atlet->id.'/detail')
            ->assertOk()
            ->assertSee('Arah pemulihan, 7 hari terakhir')
            ->assertDontSee('Cek keluhan fisik');
    }
}
