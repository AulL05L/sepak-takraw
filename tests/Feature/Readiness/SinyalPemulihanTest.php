<?php

namespace Tests\Feature\Readiness;

use App\Enums\Attendance;
use App\Enums\ReadinessStatus;
use App\Models\Anthropometric;
use App\Models\Athlete;
use App\Models\ReadinessAnswer;
use App\Models\ReadinessEntry;
use App\Models\ReadinessQuestionnaire;
use App\Models\SessionParticipation;
use App\Models\TestSession;
use App\Models\TrainingSession;
use App\Support\Pemulihan\SinyalPemulihan;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Sinyal pemulihan dari basis data: baseline nadi, jawaban, beban, dan jumlah
 * query yang tetap berapa pun jumlah atletnya.
 */
class SinyalPemulihanTest extends TestCase
{
    use RefreshDatabase;

    private ReadinessQuestionnaire $kuesioner;

    private Carbon $hari;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-30 08:00 Asia/Jakarta');
        $this->hari = Carbon::parse('2026-11-30', 'Asia/Jakarta');
        $this->kuesioner = ReadinessQuestionnaire::factory()->active()->create();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** Entri satu hari; $jawaban per urutan pertanyaan (nilai mentah). */
    private function entri(Athlete $a, string $tanggal, ?int $nadi, array $jawaban = [4, 2, 2], array $atribut = []): ReadinessEntry
    {
        $e = ReadinessEntry::factory()->create(array_merge([
            'athlete_id' => $a->id,
            'questionnaire_id' => $this->kuesioner->id,
            'entry_date' => $tanggal,
            'rhr_bpm' => $nadi,
            'status' => ReadinessStatus::Hijau,
            'status_tanpa_keluhan' => ReadinessStatus::Hijau,
        ], $atribut));
        foreach ($this->kuesioner->questions()->orderBy('order')->get() as $i => $q) {
            ReadinessAnswer::query()->create(['entry_id' => $e->id, 'question_id' => $q->id, 'value' => $jawaban[$i] ?? 3]);
        }

        return $e;
    }

    private function riwayatNadi(Athlete $a, int $nadi, int $hari = 14): void
    {
        for ($i = $hari; $i >= 1; $i--) {
            $this->entri($a, $this->hari->copy()->subDays($i)->toDateString(), $nadi);
        }
    }

    public function test_nadi_dibandingkan_dengan_baseline_atlet_sendiri(): void
    {
        $a = Athlete::factory()->create();
        $this->riwayatNadi($a, 55);
        $this->entri($a, '2026-11-30', 62);

        $s = (new SinyalPemulihan([$a->id], $this->hari, $this->hari))->untuk($a->id, $this->hari);

        $this->assertSame(62, $s['rhr']);
        $this->assertEqualsWithDelta(55.0, $s['rhrBiasa'], 0.001);

        $arah = (new SinyalPemulihan([$a->id], $this->hari, $this->hari))->arah($a->id, $this->hari, true);
        $this->assertSame('kurangi', $arah['arah']);
        $this->assertStringContainsString('Nadi 62 bpm, biasanya 55,0 bpm', $arah['saran'][0]['alasan']);
    }

    public function test_baseline_nadi_belum_cukup_tidak_dipakai(): void
    {
        $a = Athlete::factory()->create();
        $this->riwayatNadi($a, 55, 5);
        $this->entri($a, '2026-11-30', 70);

        $s = (new SinyalPemulihan([$a->id], $this->hari, $this->hari))->untuk($a->id, $this->hari);

        $this->assertNull($s['rhrBiasa']);
    }

    public function test_jawaban_diberi_tema_dan_jarak_ternormalisasi(): void
    {
        $a = Athlete::factory()->create();
        // Tidur 1 (terburuk, makin tinggi makin baik), nyeri 5 (terburuk, makin rendah makin baik).
        $this->entri($a, '2026-11-30', null, [1, 5, 2]);

        $s = (new SinyalPemulihan([$a->id], $this->hari, $this->hari))->untuk($a->id, $this->hari);
        $jawaban = collect($s['jawaban'])->keyBy('tema');

        $this->assertSame(0, $jawaban['tidur']['jarak']);
        $this->assertSame(0, $jawaban['otot']['jarak']);
        $this->assertSame(5, $jawaban['otot']['nilai']);
    }

    public function test_atlet_yang_tidak_mengisi_tidak_punya_arah(): void
    {
        $a = Athlete::factory()->create();

        $this->assertNull((new SinyalPemulihan([$a->id], $this->hari, $this->hari))->arah($a->id, $this->hari, true));
    }

    public function test_acwr_butuh_riwayat_28_hari(): void
    {
        $a = Athlete::factory()->create();
        $this->entri($a, '2026-11-30', null);
        $sesi = TrainingSession::factory()->create(['session_date' => '2026-11-28', 'duration_minutes' => 60]);
        SessionParticipation::factory()->create(['training_session_id' => $sesi->id, 'athlete_id' => $a->id, 'attendance' => Attendance::Hadir, 'rpe' => 7]);

        $s = (new SinyalPemulihan([$a->id], $this->hari, $this->hari))->untuk($a->id, $this->hari);
        $this->assertNull($s['acwr']);

        $lama = TrainingSession::factory()->create(['session_date' => '2026-10-20', 'duration_minutes' => 60]);
        SessionParticipation::factory()->create(['training_session_id' => $lama->id, 'athlete_id' => $a->id, 'attendance' => Attendance::Hadir, 'rpe' => 5]);

        $s = (new SinyalPemulihan([$a->id], $this->hari, $this->hari))->untuk($a->id, $this->hari);
        // Satu sesi 420 AU dalam 28 hari: akut 60/hari, kronis 15/hari.
        $this->assertEqualsWithDelta(4.0, $s['acwr'], 0.001);
    }

    public function test_jumlah_query_tetap_berapa_pun_jumlah_atlet(): void
    {
        $hitung = function (int $jumlah): int {
            $id = [];
            for ($i = 0; $i < $jumlah; $i++) {
                $a = Athlete::factory()->create();
                $this->riwayatNadi($a, 55, 3);
                $this->entri($a, '2026-11-30', 58);
                $id[] = $a->id;
            }
            DB::flushQueryLog();
            DB::enableQueryLog();
            $sinyal = new SinyalPemulihan($id, $this->hari, $this->hari);
            foreach ($id as $x) {
                $sinyal->arah($x, $this->hari, true);
            }
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };

        $hitung(1); // pengaturan baseline di-cache setelah panggilan pertama
        $this->assertSame($hitung(2), $hitung(5));
    }

    public function test_berat_badan_terakhir_sampai_hari_itu(): void
    {
        $a = Athlete::factory()->create();
        $this->entri($a, '2026-11-30', null);
        foreach (['2026-10-01' => 60.0, '2026-11-15' => 62.5, '2026-12-10' => 70.0] as $tanggal => $kg) {
            Anthropometric::factory()->create([
                'athlete_id' => $a->id,
                'test_session_id' => TestSession::factory()->create(['test_date' => $tanggal])->id,
                'weight_kg' => $kg,
            ]);
        }

        $s = (new SinyalPemulihan([$a->id], $this->hari, $this->hari))->untuk($a->id, $this->hari);

        // Pengukuran 10 Desember belum terjadi pada 30 November.
        $this->assertSame(62.5, $s['beratKg']);
    }

    public function test_beban_dibanding_rekan_satu_cabor_tanpa_bergantung_daftar_yang_dimuat(): void
    {
        // Dua atlet takraw berbeban 600 dan 300, satu atlet silat berbeban 3000.
        $a = Athlete::factory()->create(['sport' => 'sepak_takraw', 'is_active' => true]);
        $b = Athlete::factory()->create(['sport' => 'sepak_takraw', 'is_active' => true]);
        $c = Athlete::factory()->create(['sport' => 'pencak_silat', 'position' => 'seni', 'is_active' => true]);
        $sesi = TrainingSession::factory()->create(['session_date' => '2026-11-29', 'duration_minutes' => 100]);
        foreach ([[$a, 6], [$b, 3], [$c, 10]] as [$atlet, $rpe]) {
            SessionParticipation::factory()->create(['training_session_id' => $sesi->id, 'athlete_id' => $atlet->id, 'attendance' => Attendance::Hadir, 'rpe' => $rpe]);
        }
        $sesi2 = TrainingSession::factory()->create(['session_date' => '2026-11-28', 'duration_minutes' => 200]);
        SessionParticipation::factory()->create(['training_session_id' => $sesi2->id, 'athlete_id' => $c->id, 'attendance' => Attendance::Hadir, 'rpe' => 10]);

        // Rata-rata takraw 450: A 33% di atas, apa pun daftar atlet yang dimuat.
        $sendiri = (new SinyalPemulihan([$a->id], $this->hari, $this->hari))->bebanVsTim($a->id, $this->hari);
        $bersama = (new SinyalPemulihan([$a->id, $b->id, $c->id], $this->hari, $this->hari))->bebanVsTim($a->id, $this->hari);

        $this->assertEqualsWithDelta(33.33, $sendiri, 0.01);
        $this->assertSame($sendiri, $bersama);
    }
}
