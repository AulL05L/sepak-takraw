<?php

namespace Tests\Feature\Readiness;

use App\Enums\ReadinessStatus;
use App\Enums\Role;
use App\Models\Athlete;
use App\Models\ReadinessEntry;
use App\Models\ReadinessQuestionnaire;
use App\Models\Setting;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\ReadinessSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Atlet mengisi readiness harian lewat satu layar.
 */
class EntryTest extends TestCase
{
    use RefreshDatabase;

    private Athlete $atlet;

    private User $akun;

    private ReadinessQuestionnaire $kuesioner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->atlet = Athlete::factory()->create();
        $this->akun = User::factory()->forAthlete($this->atlet)->create();
        $this->kuesioner = ReadinessQuestionnaire::factory()->active()->create();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /** @return array<int, int> jawaban untuk semua pertanyaan dengan nilai yang sama */
    private function jawaban(int $nilai = 4): array
    {
        return $this->kuesioner->questions->mapWithKeys(fn ($q) => [$q->id => $nilai])->all();
    }

    public function test_atlet_melihat_form_hari_ini(): void
    {
        $response = $this->actingAs($this->akun)->get('/readiness');

        $response->assertOk();

        foreach ($this->kuesioner->questions as $pertanyaan) {
            $response->assertSee($pertanyaan->text);
        }
    }

    public function test_atlet_menyimpan_entri_dan_nilai_turunan_ikut_tersimpan(): void
    {
        Carbon::setTestNow('2026-11-23 08:00 Asia/Jakarta');

        $this->actingAs($this->akun)
            ->post('/readiness', ['answers' => $this->jawaban()])
            ->assertRedirect('/readiness');

        $entri = ReadinessEntry::query()->sole();

        $this->assertSame($this->atlet->id, $entri->athlete_id);
        $this->assertSame($this->kuesioner->id, $entri->questionnaire_id);
        // Jawaban 4 pada tiga pertanyaan; dua di antaranya arah terbalik menjadi 2: (4 + 2 + 2) / 3.
        $this->assertEqualsWithDelta(2.67, (float) $entri->score, 0.01);
        $this->assertSame(ReadinessStatus::BelumAdaBaseline, $entri->status);
        $this->assertSame(ReadinessStatus::BelumAdaBaseline, $entri->status_tanpa_keluhan);
        $this->assertSame(1, $entri->rule_version);
        $this->assertTrue($entri->filled_by_self);
        $this->assertSame($this->akun->id, $entri->filled_by_user_id);
        $this->assertCount(3, $entri->answers);
    }

    public function test_keluhan_masuk_status_lengkap_tetapi_tidak_status_tanpa_keluhan(): void
    {
        Carbon::setTestNow('2026-11-23 08:00 Asia/Jakarta');
        Setting::put('readiness.baseline_min_entries', 3);

        // Baseline stabil: tiga entri berskor 3.00 pada kuesioner yang sama.
        foreach (['2026-11-20', '2026-11-21', '2026-11-22'] as $tanggal) {
            ReadinessEntry::factory()->create([
                'athlete_id' => $this->atlet->id,
                'questionnaire_id' => $this->kuesioner->id,
                'entry_date' => $tanggal,
                'score' => 3.00,
            ]);
        }

        // Semua jawaban 3 menghasilkan skor 3.00, z = 0, jadi hanya keluhan yang menaikkan status.
        $this->actingAs($this->akun)->post('/readiness', [
            'answers' => $this->jawaban(3),
            'complaint' => '1',
            'complaint_note' => 'Lutut kanan nyeri',
        ])->assertRedirect('/readiness');

        $entri = ReadinessEntry::query()->whereDate('entry_date', '2026-11-23')->sole();

        $this->assertTrue($entri->complaint);
        $this->assertSame('Lutut kanan nyeri', $entri->complaint_note);
        $this->assertSame(ReadinessStatus::Merah, $entri->status);
        $this->assertSame(ReadinessStatus::Hijau, $entri->status_tanpa_keluhan);
    }

    public function test_mengisi_dua_kali_di_hari_yang_sama_ditolak_dengan_pesan(): void
    {
        Carbon::setTestNow('2026-11-23 08:00 Asia/Jakarta');

        $this->actingAs($this->akun)->post('/readiness', ['answers' => $this->jawaban()]);

        $this->actingAs($this->akun)
            ->from('/readiness')
            ->post('/readiness', ['answers' => $this->jawaban(2)])
            ->assertRedirect('/readiness')
            ->assertSessionHasErrors('entry_date');

        $this->assertSame(1, ReadinessEntry::query()->count());
    }

    public function test_tanggal_entri_memakai_hari_wib(): void
    {
        // 23:00 UTC tanggal 30 November sudah 06:00 WIB tanggal 1 Desember.
        Carbon::setTestNow('2026-11-30 23:00 UTC');

        $this->actingAs($this->akun)->post('/readiness', ['answers' => $this->jawaban()]);

        $this->assertSame('2026-12-01', ReadinessEntry::query()->sole()->entry_date->toDateString());
    }

    public function test_jawaban_di_luar_skala_ditolak(): void
    {
        $jawaban = $this->jawaban();
        $kunci = array_key_first($jawaban);
        $jawaban[$kunci] = 9;

        $this->actingAs($this->akun)
            ->from('/readiness')
            ->post('/readiness', ['answers' => $jawaban])
            ->assertSessionHasErrors("answers.{$kunci}");

        $this->assertSame(0, ReadinessEntry::query()->count());
    }

    public function test_jawaban_yang_kurang_ditolak(): void
    {
        $jawaban = $this->jawaban();
        array_shift($jawaban);

        $this->actingAs($this->akun)
            ->from('/readiness')
            ->post('/readiness', ['answers' => $jawaban])
            ->assertSessionHasErrors();

        $this->assertSame(0, ReadinessEntry::query()->count());
    }

    public function test_peran_lain_tidak_bisa_mengisi_untuk_dirinya(): void
    {
        $teknik = User::factory()->role(Role::PelatihTeknik)->create();

        $this->actingAs($teknik)->get('/readiness')->assertForbidden();

        // Data tidak valid pun tetap 403, bukan 422.
        $this->actingAs($teknik)->post('/readiness', [])->assertForbidden();
        $this->actingAs($teknik)->post('/readiness', ['answers' => $this->jawaban()])->assertForbidden();

        $this->assertSame(0, ReadinessEntry::query()->count());
    }

    public function test_kuesioner_terkunci_tetap_bisa_diisi(): void
    {
        $this->kuesioner->lock();

        $this->actingAs($this->akun)->get('/readiness')->assertOk();

        $this->actingAs($this->akun)
            ->post('/readiness', ['answers' => $this->jawaban()])
            ->assertRedirect('/readiness');

        $this->assertSame(1, ReadinessEntry::query()->count());
    }

    public function test_tanpa_kuesioner_aktif_form_memberi_tahu_dan_simpan_ditolak(): void
    {
        $this->kuesioner->forceFill(['is_active' => false])->save();

        $this->actingAs($this->akun)
            ->get('/readiness')
            ->assertOk()
            ->assertSee('Belum ada kuesioner aktif');

        $this->actingAs($this->akun)
            ->from('/readiness')
            ->post('/readiness', ['answers' => [1 => 3]])
            ->assertRedirect('/readiness')
            ->assertSessionHasErrors('questionnaire');

        $this->assertSame(0, ReadinessEntry::query()->count());
    }

    public function test_layar_menandai_ambang_masih_sementara(): void
    {
        $this->seed(ReadinessSettingsSeeder::class);
        Setting::flushMemo();

        $this->actingAs($this->akun)->get('/readiness')
            ->assertOk()
            ->assertSee('Ambang warna masih sementara');

        Setting::put('readiness.ambang_berujukan', true);

        $this->actingAs($this->akun)->get('/readiness')
            ->assertOk()
            ->assertDontSee('Ambang warna masih sementara');
    }
}
