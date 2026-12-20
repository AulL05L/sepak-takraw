<?php

namespace Tests\Feature\Dashboard;

use App\Enums\FasePeriodisasi;
use App\Enums\ReadinessStatus;
use App\Enums\Role;
use App\Models\Athlete;
use App\Models\Competition;
use App\Models\ReadinessAnswer;
use App\Models\ReadinessEntry;
use App\Models\ReadinessQuestionnaire;
use App\Models\SessionParticipation;
use App\Models\TrainingPhase;
use App\Models\TrainingSession;
use App\Models\User;
use App\Support\Pemulihan\SinyalPemulihan;
use App\Support\Periodisasi\Kalender;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Kalender periodisasi per cabor dan pengaruhnya pada saran modalitas.
 */
class PeriodisasiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-15 07:00 Asia/Jakarta');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function fisik(): User
    {
        return User::factory()->role(Role::PelatihFisik)->create();
    }

    /** @return array<string, array{Role, int, int}> */
    public static function peran(): array
    {
        return [
            'pelatih fisik' => [Role::PelatihFisik, 200, 302],
            'pelatih teknik' => [Role::PelatihTeknik, 200, 403],
            'atlet' => [Role::Atlet, 403, 403],
        ];
    }

    #[DataProvider('peran')]
    public function test_akses_sesuai_peran(Role $peran, int $lihat, int $tulis): void
    {
        $u = User::factory()->role($peran)->create();

        $this->actingAs($u)->get('/periodisasi')->assertStatus($lihat);
        $this->actingAs($u)->post('/periodisasi/fase', [
            'sport' => 'sepak_takraw', 'phase' => 'kompetisi', 'start_date' => '2026-12-01', 'end_date' => '2026-12-31',
        ])->assertStatus($tulis);
    }

    public function test_menambah_fase_dan_pertandingan_lalu_tampil(): void
    {
        $fisik = $this->fisik();

        $this->actingAs($fisik)->post('/periodisasi/fase', [
            'sport' => 'sepak_takraw', 'phase' => 'persiapan_khusus', 'start_date' => '2026-12-01', 'end_date' => '2026-12-31',
        ])->assertRedirect('/periodisasi');
        $this->actingAs($fisik)->post('/periodisasi/pertandingan', [
            'sport' => 'sepak_takraw', 'match_date' => '2026-12-17', 'name' => 'Uji coba antar PPLM',
        ])->assertRedirect('/periodisasi');

        $this->actingAs($fisik)->get('/periodisasi')
            ->assertSee('Sekarang: Persiapan khusus')
            ->assertSee('Uji coba antar PPLM');

        // Strip di Hari ini: fase dan hitung mundur pertandingan.
        $this->actingAs($fisik)->post('/cabor-aktif', ['cabor' => 'sepak_takraw']);
        $this->actingAs($fisik)->get('/dasbor')->assertSee('Fase persiapan khusus')->assertSee('2 hari lagi');
    }

    public function test_fase_satu_cabor_tidak_boleh_bertumpuk(): void
    {
        TrainingPhase::create(['sport' => 'sepak_takraw', 'phase' => 'kompetisi', 'start_date' => '2026-12-01', 'end_date' => '2026-12-20']);

        // Pengelola: pelatih hanya menyusun kalender cabornya sendiri (akses per cabor).
        $pengelola = User::factory()->role(Role::Pengelola)->create();
        $this->actingAs($pengelola)->post('/periodisasi/fase', [
            'sport' => 'sepak_takraw', 'phase' => 'transisi', 'start_date' => '2026-12-20', 'end_date' => '2026-12-31',
        ])->assertSessionHasErrorsIn('fase', 'start_date');

        // Cabor lain pada tanggal yang sama boleh.
        $this->actingAs($pengelola)->post('/periodisasi/fase', [
            'sport' => 'pencak_silat', 'phase' => 'transisi', 'start_date' => '2026-12-20', 'end_date' => '2026-12-31',
        ])->assertSessionHasNoErrors();
    }

    public function test_tanggal_selesai_sebelum_mulai_ditolak(): void
    {
        $this->actingAs($this->fisik())->post('/periodisasi/fase', [
            'sport' => 'sepak_takraw', 'phase' => 'kompetisi', 'start_date' => '2026-12-20', 'end_date' => '2026-12-01',
        ])->assertSessionHasErrorsIn('fase', 'end_date');
    }

    public function test_kalender_fase_dan_jarak_pertandingan(): void
    {
        TrainingPhase::create(['sport' => 'bulu_tangkis', 'phase' => 'kompetisi', 'start_date' => '2026-12-10', 'end_date' => '2026-12-20']);
        Competition::create(['sport' => 'bulu_tangkis', 'match_date' => '2026-12-14', 'name' => 'Lewat']);
        Competition::create(['sport' => 'bulu_tangkis', 'match_date' => '2026-12-17', 'name' => 'Datang']);
        $hari = Carbon::parse('2026-12-15', 'Asia/Jakarta');

        $k = new Kalender(['bulu_tangkis', 'sepak_takraw'], $hari, $hari);

        $this->assertSame(FasePeriodisasi::Kompetisi, $k->fasePada('bulu_tangkis', $hari));
        $this->assertNull($k->fasePada('sepak_takraw', $hari));
        // Yang akan datang (2 hari lagi) didahulukan dari yang kemarin (-1).
        $this->assertSame(2, $k->hariKePertandingan('bulu_tangkis', $hari));
        $this->assertNull($k->hariKePertandingan('sepak_takraw', $hari));
    }

    public function test_sinyal_membawa_fase_cabor_atlet(): void
    {
        $kuesioner = ReadinessQuestionnaire::factory()->active()->create();
        $a = Athlete::factory()->create(['sport' => 'pencak_silat', 'position' => 'seni']);
        $e = ReadinessEntry::factory()->create([
            'athlete_id' => $a->id, 'questionnaire_id' => $kuesioner->id, 'entry_date' => '2026-12-15',
            'status' => ReadinessStatus::Hijau, 'status_tanpa_keluhan' => ReadinessStatus::Hijau,
        ]);
        foreach ($kuesioner->questions as $q) {
            ReadinessAnswer::query()->create(['entry_id' => $e->id, 'question_id' => $q->id, 'value' => 3]);
        }
        TrainingPhase::create(['sport' => 'pencak_silat', 'phase' => 'persiapan_umum', 'start_date' => '2026-12-01', 'end_date' => '2026-12-31']);
        $hari = Carbon::parse('2026-12-15', 'Asia/Jakarta');

        $s = (new SinyalPemulihan([$a->id], $hari, $hari))->untuk($a->id, $hari);

        $this->assertSame(FasePeriodisasi::PersiapanUmum, $s['fase']);
        $this->assertNull($s['hariKePertandingan']);
    }

    public function test_dasbor_fase_merangkum_beban_dan_kesiapan_dalam_rentang_fase(): void
    {
        $fase = TrainingPhase::create(['sport' => 'pencak_silat', 'phase' => 'persiapan_khusus', 'start_date' => '2026-12-01', 'end_date' => '2026-12-28']);
        TrainingPhase::create(['sport' => 'pencak_silat', 'phase' => 'prakompetisi', 'start_date' => '2026-12-29', 'end_date' => '2027-01-20']);
        $a = Athlete::factory()->create(['sport' => 'pencak_silat', 'position' => 'seni', 'code' => 'PS01']);
        Athlete::factory()->create(['sport' => 'sepak_takraw', 'code' => 'ST01']);

        $sesi = fn (string $tgl) => TrainingSession::factory()->create(['session_date' => $tgl, 'duration_minutes' => 60]);
        SessionParticipation::factory()->create(['training_session_id' => $sesi('2026-12-02')->id, 'athlete_id' => $a->id, 'attendance' => 'hadir', 'rpe' => 5]);
        SessionParticipation::factory()->create(['training_session_id' => $sesi('2026-12-10')->id, 'athlete_id' => $a->id, 'attendance' => 'hadir', 'rpe' => 7]);
        // Di luar fase: tidak dihitung.
        SessionParticipation::factory()->create(['training_session_id' => $sesi('2026-11-30')->id, 'athlete_id' => $a->id, 'attendance' => 'hadir', 'rpe' => 9]);
        $kuesioner = ReadinessQuestionnaire::factory()->active()->create();
        ReadinessEntry::factory()->create(['athlete_id' => $a->id, 'questionnaire_id' => $kuesioner->id, 'entry_date' => '2026-12-03',
            'status' => ReadinessStatus::Merah, 'status_tanpa_keluhan' => ReadinessStatus::Hijau]);

        // Fase milik pencak silat: dibaca pelatih pencak silat (akses per cabor).
        $fisik = $this->actingAs(User::factory()->role(Role::PelatihFisik)->cabor('pencak_silat')->create())->get('/periodisasi/fase/'.$fase->id)->assertOk();
        $fisik->assertSee('Fase persiapan khusus')->assertSee('Hari ke-15 dari 28')->assertSee('PS01')->assertDontSee('ST01')
            ->assertSee('2 dari 2')->assertSee('Prakompetisi');
        $r = $fisik->viewData('perAtlet')->first();
        $this->assertSame(720, $r['beban']);
        $this->assertSame(['hijau' => 0, 'kuning' => 0, 'merah' => 1], $r['status']);
        $this->assertEquals(6.0, $fisik->viewData('rpe'));

        // D-1: pelatih teknik melihat status tanpa keluhan.
        $teknik = $this->actingAs(User::factory()->role(Role::PelatihTeknik)->cabor('pencak_silat')->create())->get('/periodisasi/fase/'.$fase->id)->assertOk();
        $this->assertSame(['hijau' => 1, 'kuning' => 0, 'merah' => 0], $teknik->viewData('perAtlet')->first()['status']);

        $this->actingAs(User::factory()->role(Role::Atlet)->create())->get('/periodisasi/fase/'.$fase->id)->assertForbidden();
    }

    public function test_fase_yang_belum_mulai_tidak_menghitung_apa_pun(): void
    {
        $fase = TrainingPhase::create(['sport' => 'sepak_takraw', 'phase' => 'kompetisi', 'start_date' => '2027-01-10', 'end_date' => '2027-01-31']);

        $this->actingAs($this->fisik())->get('/periodisasi/fase/'.$fase->id)->assertOk()->assertSee('Belum mulai');
    }

    public function test_fase_di_kalender_menaut_ke_dasbornya(): void
    {
        $fase = TrainingPhase::create(['sport' => 'sepak_takraw', 'phase' => 'kompetisi', 'start_date' => '2026-12-01', 'end_date' => '2026-12-31']);

        $this->actingAs($this->fisik())->get('/periodisasi')->assertSee(route('periodisasi.fase.show', $fase), false);
    }
}
