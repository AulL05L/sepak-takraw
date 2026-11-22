<?php

namespace Tests\Unit\Readiness;

use App\Models\Athlete;
use App\Models\ReadinessEntry;
use App\Models\ReadinessQuestionnaire;
use App\Support\Readiness\ReadinessScorer;
use Carbon\Carbon;
use Database\Seeders\ReadinessSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BaselineTest extends TestCase
{
    use RefreshDatabase;

    private Carbon $hariIni;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ReadinessSettingsSeeder::class);
        $this->hariIni = Carbon::parse('2026-06-15', 'Asia/Jakarta');
        Carbon::setTestNow($this->hariIni);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /**
     * Membuat entri dengan tanggal eksplisit: $hariKeBelakang 1 berarti kemarin.
     */
    private function entri(Athlete $atlet, int $kuesionerId, int $hariKeBelakang, float $skor): ReadinessEntry
    {
        return ReadinessEntry::factory()->create([
            'athlete_id' => $atlet->id,
            'questionnaire_id' => $kuesionerId,
            'entry_date' => $this->hariIni->copy()->subDays($hariKeBelakang)->toDateString(),
            'score' => $skor,
        ]);
    }

    public function test_jendela_tidak_memasukkan_hari_ini(): void
    {
        $atlet = Athlete::factory()->create();
        $kuesioner = ReadinessQuestionnaire::factory()->create();

        foreach (range(1, 20) as $hari) {
            $this->entri($atlet, $kuesioner->id, $hari, 4.0);
        }
        $this->entri($atlet, $kuesioner->id, 0, 1.0);

        $baseline = ReadinessScorer::baseline($atlet, $kuesioner->id, $this->hariIni);

        $this->assertSame(20, $baseline['n']);
        $this->assertEqualsWithDelta(4.0, $baseline['mean'], 0.0001);
    }

    public function test_jendela_berhenti_di_28_hari(): void
    {
        $atlet = Athlete::factory()->create();
        $kuesioner = ReadinessQuestionnaire::factory()->create();

        // Hari ke-1 sampai ke-28 masuk jendela (inklusif); hari ke-29 dan ke-30 tidak.
        foreach (range(1, 28) as $hari) {
            $this->entri($atlet, $kuesioner->id, $hari, 4.0);
        }
        $this->entri($atlet, $kuesioner->id, 29, 1.0);
        $this->entri($atlet, $kuesioner->id, 30, 1.0);

        $baseline = ReadinessScorer::baseline($atlet, $kuesioner->id, $this->hariIni);

        $this->assertSame(28, $baseline['n']);
        $this->assertEqualsWithDelta(4.0, $baseline['mean'], 0.0001);
    }

    public function test_di_bawah_14_entri_mengembalikan_n_apa_adanya_dan_z_null(): void
    {
        $atlet = Athlete::factory()->create();
        $kuesioner = ReadinessQuestionnaire::factory()->create();

        foreach (range(1, 9) as $hari) {
            $this->entri($atlet, $kuesioner->id, $hari, 4.0);
        }

        $baseline = ReadinessScorer::baseline($atlet, $kuesioner->id, $this->hariIni);

        $this->assertSame(9, $baseline['n']);
        $this->assertNull($baseline['mean']);
        $this->assertNull($baseline['sd']);
        $this->assertNull(ReadinessScorer::zScore(3.0, $baseline));
    }

    public function test_tepat_14_entri_sudah_cukup(): void
    {
        $atlet = Athlete::factory()->create();
        $kuesioner = ReadinessQuestionnaire::factory()->create();

        foreach (range(1, 14) as $hari) {
            $this->entri($atlet, $kuesioner->id, $hari, 4.0);
        }

        $baseline = ReadinessScorer::baseline($atlet, $kuesioner->id, $this->hariIni);

        $this->assertSame(14, $baseline['n']);
        $this->assertNotNull(ReadinessScorer::zScore(3.0, $baseline));
    }

    public function test_simpangan_baku_populasi(): void
    {
        $atlet = Athlete::factory()->create();
        $kuesioner = ReadinessQuestionnaire::factory()->create();

        // 7 entri skor 3.0 dan 7 entri skor 5.0: mean 4.0, sd populasi 1.0 (sampel akan 1.0377).
        foreach (range(1, 7) as $hari) {
            $this->entri($atlet, $kuesioner->id, $hari, 3.0);
            $this->entri($atlet, $kuesioner->id, $hari + 7, 5.0);
        }

        $baseline = ReadinessScorer::baseline($atlet, $kuesioner->id, $this->hariIni);

        $this->assertEqualsWithDelta(4.0, $baseline['mean'], 0.0001);
        $this->assertEqualsWithDelta(1.0, $baseline['sd'], 0.0001);
        $this->assertEqualsWithDelta(-2.0, ReadinessScorer::zScore(2.0, $baseline), 0.0001);
    }

    public function test_lantai_simpangan_baku(): void
    {
        $atlet = Athlete::factory()->create();
        $kuesioner = ReadinessQuestionnaire::factory()->create();

        foreach (range(1, 20) as $hari) {
            $this->entri($atlet, $kuesioner->id, $hari, 4.0);
        }

        $baseline = ReadinessScorer::baseline($atlet, $kuesioner->id, $this->hariIni);

        // baseline() melaporkan sd nyata (0); lantai baru dipakai saat membagi.
        $this->assertEqualsWithDelta(0.0, $baseline['sd'], 0.0001);

        $z = ReadinessScorer::zScore(3.0, $baseline);

        $this->assertEqualsWithDelta(-10.0, $z, 0.0001);
        $this->assertTrue(is_finite($z));
    }

    public function test_entri_versi_kuesioner_lain_tidak_ikut(): void
    {
        $atlet = Athlete::factory()->create();
        $kuesionerSatu = ReadinessQuestionnaire::factory()->create();
        $kuesionerDua = ReadinessQuestionnaire::factory()->create();

        // Satu atlet hanya boleh punya satu entri per hari, jadi kedua versi berbagi jendela:
        // versi satu di hari 1-14, versi dua di hari 15-28. Masing-masing sudah cukup (14).
        foreach (range(1, 14) as $hari) {
            $this->entri($atlet, $kuesionerSatu->id, $hari, 1.0);
            $this->entri($atlet, $kuesionerDua->id, $hari + 14, 4.0);
        }

        $baseline = ReadinessScorer::baseline($atlet, $kuesionerDua->id, $this->hariIni);

        $this->assertSame(14, $baseline['n']);
        $this->assertEqualsWithDelta(4.0, $baseline['mean'], 0.0001);
    }

    public function test_entri_atlet_lain_tidak_ikut(): void
    {
        $atlet = Athlete::factory()->create();
        $lain = Athlete::factory()->create();
        $kuesioner = ReadinessQuestionnaire::factory()->create();

        foreach (range(1, 20) as $hari) {
            $this->entri($atlet, $kuesioner->id, $hari, 4.0);
            $this->entri($lain, $kuesioner->id, $hari, 1.0);
        }

        $baseline = ReadinessScorer::baseline($atlet, $kuesioner->id, $this->hariIni);

        $this->assertSame(20, $baseline['n']);
        $this->assertEqualsWithDelta(4.0, $baseline['mean'], 0.0001);
    }
}
