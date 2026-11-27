<?php

namespace Tests\Feature\Readiness;

use App\Enums\Role;
use App\Models\Athlete;
use App\Models\ReadinessEntry;
use App\Models\ReadinessQuestionnaire;
use App\Models\Setting;
use App\Models\User;
use App\Support\Readiness\ReadinessScorer;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Nadi istirahat dan lama tidur, diminta klien 27 November 2026.
 *
 * Keduanya sengaja BUKAN pertanyaan kuesioner: skor readiness adalah rata-rata
 * jawaban yang sudah dinormalisasi, dan nadi 52 bpm di dalam rata-rata itu akan
 * menenggelamkan enam pertanyaan lain. Test di berkas ini menjaga pemisahan itu
 * tetap utuh: ukurannya tersimpan, punya pembanding sendiri, dan tidak pernah
 * menggeser skor maupun status.
 */
class UkuranPagiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-27 07:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_baseline_ukuran_membuang_hari_yang_kolomnya_kosong(): void
    {
        $atlet = Athlete::factory()->create();
        $hariIni = Carbon::parse('2026-11-27');

        // Empat belas hari terisi 50 bpm, plus dua hari yang kosong. Kalau hari
        // kosong dihitung nol, rerata jatuh ke 43,75 dan seluruh pembanding
        // atlet ini salah selama empat minggu.
        foreach (range(1, 16) as $i) {
            ReadinessEntry::factory()->create([
                'athlete_id' => $atlet->id,
                'entry_date' => $hariIni->copy()->subDays($i)->toDateString(),
                'rhr_bpm' => $i <= 14 ? 50 : null,
            ]);
        }

        $dasar = ReadinessScorer::baselineUkuran($atlet, 'rhr_bpm', $hariIni);

        $this->assertSame(14, $dasar['n']);
        $this->assertEqualsWithDelta(50.0, $dasar['mean'], 0.001);
        $this->assertEqualsWithDelta(0.0, $dasar['sd'], 0.001);
    }

    public function test_baseline_ukuran_null_sebelum_cukup_hari(): void
    {
        $atlet = Athlete::factory()->create();
        $hariIni = Carbon::parse('2026-11-27');

        foreach (range(1, 9) as $i) {
            ReadinessEntry::factory()->create([
                'athlete_id' => $atlet->id,
                'entry_date' => $hariIni->copy()->subDays($i)->toDateString(),
                'rhr_bpm' => 50,
            ]);
        }

        $dasar = ReadinessScorer::baselineUkuran($atlet, 'rhr_bpm', $hariIni);

        $this->assertSame(9, $dasar['n']);
        $this->assertNull($dasar['mean']);
        $this->assertNull($dasar['sd']);
    }

    /**
     * Jendela yang sama dengan baseline skor: [D-28, D-1], tanpa hari D sendiri.
     */
    public function test_baseline_ukuran_tidak_memuat_hari_ini(): void
    {
        $atlet = Athlete::factory()->create();
        $hariIni = Carbon::parse('2026-11-27');

        foreach (range(1, 14) as $i) {
            ReadinessEntry::factory()->create([
                'athlete_id' => $atlet->id,
                'entry_date' => $hariIni->copy()->subDays($i)->toDateString(),
                'rhr_bpm' => 50,
            ]);
        }

        ReadinessEntry::factory()->create([
            'athlete_id' => $atlet->id,
            'entry_date' => $hariIni->toDateString(),
            'rhr_bpm' => 90,
        ]);

        $dasar = ReadinessScorer::baselineUkuran($atlet, 'rhr_bpm', $hariIni);

        $this->assertSame(14, $dasar['n']);
        $this->assertEqualsWithDelta(50.0, $dasar['mean'], 0.001);
    }

    public function test_baseline_ukuran_menolak_kolom_yang_tidak_dikenal(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        ReadinessScorer::baselineUkuran(Athlete::factory()->create(), 'score', Carbon::parse('2026-11-27'));
    }

    public function test_tidur_disimpan_dalam_menit_bukan_jam_yang_dibulatkan(): void
    {
        [$atlet, $akun, $kuesioner] = $this->siapkan();

        $this->actingAs($akun)->post('/readiness', $this->isian($kuesioner, [
            'rhr_bpm' => '54',
            'sleep_hours' => '7.5',
        ]))->assertRedirect();

        $entri = ReadinessEntry::query()->where('athlete_id', $atlet->id)->firstOrFail();

        $this->assertSame(450, $entri->sleep_minutes);
        $this->assertSame(54, $entri->rhr_bpm);
    }

    public function test_keduanya_boleh_dilewati(): void
    {
        [$atlet, $akun, $kuesioner] = $this->siapkan();

        $this->actingAs($akun)->post('/readiness', $this->isian($kuesioner))->assertRedirect();

        $entri = ReadinessEntry::query()->where('athlete_id', $atlet->id)->firstOrFail();

        $this->assertNull($entri->rhr_bpm);
        $this->assertNull($entri->sleep_minutes);
        $this->assertNotNull($entri->score);
    }

    /**
     * Inti permintaan klien: keduanya dicatat, tetapi tidak menggeser skor.
     * Dua entri dengan jawaban identik dan nadi yang jauh berbeda harus
     * menghasilkan skor dan status yang sama persis.
     */
    public function test_nadi_tidak_menggeser_skor_maupun_status(): void
    {
        [$atletA, $akunA, $kuesioner] = $this->siapkan('A01');
        [$atletB, $akunB] = $this->siapkan('A02', $kuesioner);

        $this->actingAs($akunA)->post('/readiness', $this->isian($kuesioner, ['rhr_bpm' => '45']))->assertRedirect();
        $this->actingAs($akunB)->post('/readiness', $this->isian($kuesioner, ['rhr_bpm' => '95']))->assertRedirect();

        $a = ReadinessEntry::query()->where('athlete_id', $atletA->id)->firstOrFail();
        $b = ReadinessEntry::query()->where('athlete_id', $atletB->id)->firstOrFail();

        $this->assertSame($a->score, $b->score);
        $this->assertSame($a->status, $b->status);
        $this->assertSame($a->status_tanpa_keluhan, $b->status_tanpa_keluhan);
        $this->assertNotSame($a->rhr_bpm, $b->rhr_bpm);
    }

    public function test_nadi_di_luar_rentang_wajar_ditolak(): void
    {
        [, $akun, $kuesioner] = $this->siapkan();

        $this->actingAs($akun)->post('/readiness', $this->isian($kuesioner, ['rhr_bpm' => '180']))
            ->assertSessionHasErrors('rhr_bpm');

        $this->assertDatabaseCount('readiness_entries', 0);
    }

    public function test_tidur_di_luar_rentang_wajar_ditolak(): void
    {
        [, $akun, $kuesioner] = $this->siapkan();

        $this->actingAs($akun)->post('/readiness', $this->isian($kuesioner, ['sleep_hours' => '26']))
            ->assertSessionHasErrors('sleep_hours');

        $this->assertDatabaseCount('readiness_entries', 0);
    }

    public function test_detail_atlet_menyebut_kebiasaan_sendiri_sebagai_pembanding(): void
    {
        [$atlet, , $kuesioner] = $this->siapkan();
        $hariIni = Carbon::parse('2026-11-27');

        foreach (range(1, 14) as $i) {
            ReadinessEntry::factory()->create([
                'athlete_id' => $atlet->id,
                'questionnaire_id' => $kuesioner->id,
                'entry_date' => $hariIni->copy()->subDays($i)->toDateString(),
                'rhr_bpm' => 51,
            ]);
        }

        ReadinessEntry::factory()->create([
            'athlete_id' => $atlet->id,
            'questionnaire_id' => $kuesioner->id,
            'entry_date' => $hariIni->toDateString(),
            'rhr_bpm' => 58,
        ]);

        $pelatih = User::factory()->role(Role::PelatihFisik)->create();

        $this->actingAs($pelatih)->get("/atlet/{$atlet->id}/detail")->assertOk()
            ->assertSee('58 bpm')
            ->assertSee('Biasanya 51 bpm', false)
            ->assertSee('memburuk');
    }

    /** @return array{0: Athlete, 1: User, 2: ReadinessQuestionnaire} */
    private function siapkan(string $kode = 'A01', ?ReadinessQuestionnaire $kuesioner = null): array
    {
        Setting::flushMemo();

        $atlet = Athlete::factory()->create(['code' => $kode]);
        $akun = User::factory()->role(Role::Atlet)->create(['athlete_id' => $atlet->id]);

        $kuesioner ??= ReadinessQuestionnaire::factory()->active()->create()->load('questions');

        return [$atlet, $akun, $kuesioner];
    }

    /** @param array<string, string> $tambahan */
    private function isian(ReadinessQuestionnaire $kuesioner, array $tambahan = []): array
    {
        $jawaban = [];
        foreach ($kuesioner->questions as $p) {
            $jawaban[$p->id] = 4;
        }

        return ['answers' => $jawaban] + $tambahan;
    }
}
