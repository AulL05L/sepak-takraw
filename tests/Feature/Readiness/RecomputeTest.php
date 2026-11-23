<?php

namespace Tests\Feature\Readiness;

use App\Enums\ReadinessStatus;
use App\Models\Athlete;
use App\Models\AuditLog;
use App\Models\ReadinessEntry;
use App\Models\ReadinessQuestionnaire;
use App\Models\RuleVersion;
use App\Models\Setting;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Hitung ulang hanya menyentuh hasil turunan (skor, baseline, z, status, versi aturan).
 * Jawaban dan keluhan atlet tidak boleh berubah, dan versi lama tetap tercatat.
 */
class RecomputeTest extends TestCase
{
    use RefreshDatabase;

    private Athlete $atlet;

    private ReadinessQuestionnaire $kuesioner;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-11-23 08:00 Asia/Jakarta');
        Setting::flushMemo();

        Setting::put('readiness.baseline_window_days', 28);
        Setting::put('readiness.baseline_min_entries', 3);
        Setting::put('readiness.sd_floor', 0.1);
        Setting::put('readiness.z_yellow', -1.0);
        Setting::put('readiness.z_red', -1.5);

        $this->atlet = Athlete::factory()->create();
        $this->kuesioner = ReadinessQuestionnaire::factory()->active()->create();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Setting::flushMemo();

        parent::tearDown();
    }

    /**
     * Entri lengkap dengan jawaban; semua nilai turunan sengaja basi
     * (belum ada baseline, status belum_ada_baseline, versi 1).
     * Skala 1-5, jadi jawaban dibalik (6 - nilai) pada pertanyaan berarah terbalik
     * agar skor ternormalisasi sama dengan $nilai.
     *
     * @param  array<string, mixed>  $override
     */
    private function buatEntri(string $tanggal, int $nilai, array $override = []): ReadinessEntry
    {
        $entri = ReadinessEntry::factory()->create(array_merge([
            'athlete_id' => $this->atlet->id,
            'questionnaire_id' => $this->kuesioner->id,
            'entry_date' => $tanggal,
            'score' => $nilai,
        ], $override));

        foreach ($this->kuesioner->questions as $pertanyaan) {
            $entri->answers()->create([
                'question_id' => $pertanyaan->id,
                'value' => $pertanyaan->higher_is_better ? $nilai : 6 - $nilai,
            ]);
        }

        return $entri;
    }

    /**
     * Tiga hari skor 4 membentuk baseline; hari keempat skor 1 (z sangat negatif).
     *
     * @return array<int, ReadinessEntry>
     */
    private function siapkanRiwayat(): array
    {
        return [
            $this->buatEntri('2026-11-01', 4),
            $this->buatEntri('2026-11-02', 4),
            $this->buatEntri('2026-11-03', 4),
            $this->buatEntri('2026-11-04', 1),
        ];
    }

    public function test_dry_run_tidak_mengubah_apa_pun(): void
    {
        $entri = $this->siapkanRiwayat();
        $sebelum = ReadinessEntry::query()->orderBy('id')->get()->map->getAttributes()->all();

        Setting::put('readiness.rule_version', 1);
        Setting::put('readiness.z_red', -0.5);
        $versiAwal = RuleVersion::current()->version;

        $this->artisan('readiness:recompute', ['--from' => '2026-11-01', '--to' => '2026-11-30', '--dry-run' => true])
            ->assertExitCode(0);

        $this->assertSame($sebelum, ReadinessEntry::query()->orderBy('id')->get()->map->getAttributes()->all());
        $this->assertSame(ReadinessStatus::BelumAdaBaseline, $entri[3]->fresh()->status);
        $this->assertSame(1, $entri[3]->fresh()->rule_version);
        $this->assertSame(1, RuleVersion::query()->count());
        $this->assertSame($versiAwal, RuleVersion::current()->version);
        Setting::flushMemo();
        $this->assertSame(1, Setting::get('readiness.rule_version'));
        $this->assertSame(0, AuditLog::query()->count());
    }

    public function test_hitung_ulang_menaikkan_rule_version(): void
    {
        $entri = $this->siapkanRiwayat();
        Setting::put('readiness.z_red', -0.5);
        Setting::put('readiness.z_yellow', -0.2);
        $versiLama = RuleVersion::current()->version;

        $this->artisan('readiness:recompute', ['--from' => '2026-11-01', '--to' => '2026-11-30'])
            ->assertExitCode(0);

        $baru = RuleVersion::query()->orderByDesc('version')->first();
        $this->assertGreaterThan($versiLama, $baru->version);
        $this->assertEquals(-0.5, $baru->settings['readiness.z_red']);
        $this->assertEquals(-0.2, $baru->settings['readiness.z_yellow']);

        $segar = $entri[3]->fresh();
        $this->assertGreaterThan($versiLama, $segar->rule_version);
        $this->assertSame($baru->version, $segar->rule_version);
        // Skor 1 terhadap baseline 4,4,4 (sd dilantai 0,1) jauh di bawah ambang merah.
        $this->assertSame(ReadinessStatus::Merah, $segar->status);
        $this->assertSame(3, $segar->baseline_n);
        // Baseline 4,4,4: mean 4, sd sebenarnya 0 (lantai 0,1 hanya dipakai saat membagi): z = (1-4)/0,1.
        $this->assertEqualsWithDelta(4.0, (float) $segar->baseline_mean, 0.001);
        $this->assertEqualsWithDelta(0.0, (float) $segar->baseline_sd, 0.001);
        $this->assertEqualsWithDelta(-30.0, (float) $segar->z_score, 0.001);
        // Baris versi lama tetap ada, tidak ditimpa.
        $this->assertSame(2, RuleVersion::query()->count());
    }

    public function test_hanya_rentang_tanggal_yang_diminta(): void
    {
        $entri = $this->siapkanRiwayat();
        $luar = $this->buatEntri('2026-11-10', 2);

        $this->artisan('readiness:recompute', ['--from' => '2026-11-04', '--to' => '2026-11-04'])
            ->assertExitCode(0);

        $this->assertSame(ReadinessStatus::Merah, $entri[3]->fresh()->status);
        $this->assertSame(1, $entri[0]->fresh()->rule_version);
        $this->assertSame(ReadinessStatus::BelumAdaBaseline, $entri[0]->fresh()->status);
        $this->assertSame(1, $luar->fresh()->rule_version);
        $this->assertSame(ReadinessStatus::BelumAdaBaseline, $luar->fresh()->status);
    }

    public function test_baseline_dihitung_dari_skor_yang_sudah_dikoreksi_run_ini(): void
    {
        // Skor tersimpan sengaja salah (2,00) padahal jawabannya bernilai 4: perintah harus
        // memperbaikinya lebih dulu, baru entri berikutnya memakainya sebagai baseline.
        foreach (['2026-11-01', '2026-11-02', '2026-11-03'] as $tanggal) {
            $this->buatEntri($tanggal, 4, ['score' => 2.00]);
        }
        $hariIni = $this->buatEntri('2026-11-04', 1);

        $this->artisan('readiness:recompute', ['--from' => '2026-11-01', '--to' => '2026-11-30'])
            ->assertExitCode(0);

        $segar = $hariIni->fresh();
        $this->assertEqualsWithDelta(4.0, (float) $segar->baseline_mean, 0.001);
        $this->assertEqualsWithDelta(-30.0, (float) $segar->z_score, 0.001);
        $this->assertEquals(4.0, (float) ReadinessEntry::query()->whereDate('entry_date', '2026-11-01')->value('score'));
    }

    public function test_tercatat_di_audit_log(): void
    {
        $this->siapkanRiwayat();

        $this->artisan('readiness:recompute', ['--from' => '2026-11-01', '--to' => '2026-11-30'])
            ->assertExitCode(0);

        $log = AuditLog::query()->where('action', 'readiness.hitung_ulang')->sole();
        $this->assertSame(4, $log->context['diperiksa']);
        $this->assertSame(3, $log->context['berubah']);
        $this->assertSame(0, $log->context['dilewati']);
        $this->assertSame('2026-11-01', $log->context['dari']);
        $this->assertSame('2026-11-30', $log->context['sampai']);
        $this->assertSame(RuleVersion::current()->version, $log->context['versi_aturan']);
        $this->assertSame(1, AuditLog::query()->count());
    }

    public function test_jawaban_dan_keluhan_tidak_berubah(): void
    {
        $entri = $this->buatEntri('2026-11-05', 3, ['complaint' => true, 'complaint_note' => 'Nyeri lutut kanan']);
        $jawabanSebelum = $entri->answers()->orderBy('id')->pluck('value', 'question_id')->all();

        $this->artisan('readiness:recompute', ['--from' => '2026-11-05', '--to' => '2026-11-05'])
            ->assertExitCode(0);

        $segar = $entri->fresh();
        $this->assertTrue($segar->complaint);
        $this->assertSame('Nyeri lutut kanan', $segar->complaint_note);
        $this->assertSame('2026-11-05', $segar->entry_date->toDateString());
        $this->assertSame($jawabanSebelum, $entri->answers()->orderBy('id')->pluck('value', 'question_id')->all());
    }

    public function test_keluhan_tidak_bocor_ke_keluaran_atau_audit(): void
    {
        $this->buatEntri('2026-11-05', 3, ['complaint' => true, 'complaint_note' => 'Nyeri lutut kanan']);

        $this->artisan('readiness:recompute', ['--from' => '2026-11-05', '--to' => '2026-11-05'])
            ->doesntExpectOutputToContain('lutut')
            ->assertExitCode(0);

        $this->assertStringNotContainsString('lutut', json_encode(AuditLog::query()->get()->toArray()));
    }

    public function test_entri_tanpa_jawaban_dilewati_tanpa_gagal(): void
    {
        $kosong = ReadinessEntry::factory()->create([
            'athlete_id' => $this->atlet->id,
            'questionnaire_id' => $this->kuesioner->id,
            'entry_date' => '2026-11-06',
            'complaint' => true,
            'complaint_note' => 'Rahasia kesehatan',
        ]);
        $this->buatEntri('2026-11-07', 3);

        $this->artisan('readiness:recompute', ['--from' => '2026-11-01', '--to' => '2026-11-30'])
            ->doesntExpectOutputToContain('Rahasia kesehatan')
            ->expectsOutputToContain('dilewati')
            ->assertExitCode(0);

        $this->assertSame(1, $kosong->fresh()->rule_version);
        $this->assertSame(1, AuditLog::query()->sole()->context['dilewati']);
    }

    public function test_tanpa_perubahan_tidak_membuat_versi_baru(): void
    {
        $this->siapkanRiwayat();
        $this->artisan('readiness:recompute', ['--from' => '2026-11-01', '--to' => '2026-11-30'])->assertExitCode(0);
        $versi = RuleVersion::query()->count();
        $logs = AuditLog::query()->count();

        $this->artisan('readiness:recompute', ['--from' => '2026-11-01', '--to' => '2026-11-30'])
            ->expectsOutputToContain('Tidak ada perubahan')
            ->assertExitCode(0);

        $this->assertSame($versi, RuleVersion::query()->count());
        $this->assertSame($logs, AuditLog::query()->count());
    }

    public function test_rentang_tidak_valid_ditolak_dengan_pesan(): void
    {
        $this->artisan('readiness:recompute')->expectsOutputToContain('--from')->assertExitCode(1);
        $this->artisan('readiness:recompute', ['--from' => '2026-11-10', '--to' => '2026-11-01'])
            ->expectsOutputToContain('tidak boleh')->assertExitCode(1);
        $this->artisan('readiness:recompute', ['--from' => 'kemarin'])
            ->expectsOutputToContain('YYYY-MM-DD')->assertExitCode(1);
    }
}
