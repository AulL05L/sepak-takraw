<?php

namespace Tests\Unit\Load;

use App\Enums\Attendance;
use App\Models\Athlete;
use App\Models\SessionParticipation;
use App\Models\TrainingSession;
use App\Support\Load\LoadCalculator;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoadCalculatorTest extends TestCase
{
    use RefreshDatabase;

    private Carbon $hariIni;

    protected function setUp(): void
    {
        parent::setUp();

        $this->hariIni = Carbon::parse('2026-06-15', 'Asia/Jakarta');
        Carbon::setTestNow($this->hariIni);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /**
     * Sesi dengan tanggal eksplisit: $hariKeBelakang 0 berarti hari ini, 1 kemarin.
     */
    private function sesi(
        Athlete $atlet,
        int $hariKeBelakang,
        int $menit = 60,
        ?int $rpe = 5,
        Attendance $kehadiran = Attendance::Hadir,
    ): void {
        $sesi = TrainingSession::factory()->create([
            'session_date' => $this->hariIni->copy()->subDays($hariKeBelakang)->toDateString(),
            'duration_minutes' => $menit,
        ]);

        SessionParticipation::factory()->create([
            'training_session_id' => $sesi->id,
            'athlete_id' => $atlet->id,
            'attendance' => $kehadiran,
            'rpe' => $rpe,
        ]);
    }

    public function test_beban_sesi(): void
    {
        $this->assertSame(630, LoadCalculator::sessionLoad(90, 7));
    }

    public function test_hari_tanpa_sesi_dihitung_nol(): void
    {
        $atlet = Athlete::factory()->create();
        // Jendela 7 hari [hari ini-6, hari ini]; berlatih di hari -6, -4, -1.
        $this->sesi($atlet, 6);
        $this->sesi($atlet, 4);
        $this->sesi($atlet, 1);

        $beban = LoadCalculator::dailyLoads($atlet, $this->hariIni->copy()->subDays(6), $this->hariIni);

        $this->assertCount(7, $beban);
        $this->assertCount(4, array_filter($beban, fn (int $x): bool => $x === 0));
        $this->assertSame([300, 0, 300, 0, 0, 300, 0], array_values($beban));
        $this->assertSame('2026-06-09', array_key_first($beban));
        $this->assertSame('2026-06-15', array_key_last($beban));
    }

    public function test_sakit_izin_alfa_dihitung_nol(): void
    {
        $atlet = Athlete::factory()->create();
        // RPE sengaja terisi: database mengizinkannya, dan filter harus pada kehadiran.
        $this->sesi($atlet, 2, 90, 8, Attendance::Sakit);
        $this->sesi($atlet, 1, 90, 8, Attendance::Izin);
        $this->sesi($atlet, 0, 90, 8, Attendance::Alfa);

        $beban = LoadCalculator::dailyLoads($atlet, $this->hariIni->copy()->subDays(2), $this->hariIni);

        $this->assertSame([0, 0, 0], array_values($beban));
    }

    public function test_hadir_tanpa_rpe_dihitung_nol(): void
    {
        $atlet = Athlete::factory()->create();
        $this->sesi($atlet, 0, 90, null);

        $beban = LoadCalculator::dailyLoads($atlet, $this->hariIni, $this->hariIni);

        $this->assertSame([0], array_values($beban));
    }

    public function test_dua_sesi_sehari_dijumlahkan(): void
    {
        $atlet = Athlete::factory()->create();
        $this->sesi($atlet, 0, 90, 7);  // 630
        $this->sesi($atlet, 0, 80, 5);  // 400

        $beban = LoadCalculator::dailyLoads($atlet, $this->hariIni, $this->hariIni);

        $this->assertSame([1030], array_values($beban));
    }

    public function test_beban_atlet_lain_tidak_ikut(): void
    {
        $atlet = Athlete::factory()->create();
        $lain = Athlete::factory()->create();
        $this->sesi($atlet, 0, 60, 5);
        $this->sesi($lain, 0, 60, 9);

        $beban = LoadCalculator::dailyLoads($atlet, $this->hariIni, $this->hariIni);

        $this->assertSame([300], array_values($beban));
    }

    public function test_monotony_memakai_simpangan_baku_populasi(): void
    {
        $beban = [600, 600, 600, 0, 0, 0, 0];

        // Tangan: rerata 1800/7 = 257,14; varians populasi = 3*360000/7 - (1800/7)^2
        // = 4320000/49, sehingga sigma = 296,92 dan monotony = 257,14/296,92 = 0,87.
        // Sigma sampel (n-1) akan memberi 320,71 dan monotony 0,80.
        $this->assertSame(257.14, round(array_sum($beban) / 7, 2));
        $this->assertSame(0.87, round(LoadCalculator::monotony($beban), 2));
        $this->assertEqualsWithDelta(sqrt(3) / 2, LoadCalculator::monotony($beban), 1e-12);
    }

    public function test_monotony_saat_simpangan_baku_nol(): void
    {
        $this->assertNull(LoadCalculator::monotony([500, 500, 500, 500, 500, 500, 500]));
        $this->assertNull(LoadCalculator::monotony([0, 0, 0, 0, 0, 0, 0]));
        $this->assertNull(LoadCalculator::monotony([]));
    }

    public function test_strain(): void
    {
        $beban = [600, 600, 600, 0, 0, 0, 0];

        // Tangan: total 1800 x monotony 0,866025 = 1558,85 (bukan 1800 x 0,87 = 1566).
        $this->assertEqualsWithDelta(1558.85, LoadCalculator::strain($beban), 0.005);
        $this->assertNull(LoadCalculator::strain([500, 500, 500, 500, 500, 500, 500]));
    }

    public function test_acwr_null_sebelum_28_hari(): void
    {
        $atlet = Athlete::factory()->create();
        for ($i = 0; $i < 20; $i++) {
            $this->sesi($atlet, $i);
        }

        $this->assertNull(LoadCalculator::acwr($atlet, $this->hariIni));
    }

    public function test_acwr_null_pada_27_hari_dan_ada_pada_28_hari(): void
    {
        $atlet = Athlete::factory()->create();
        for ($i = 0; $i < 27; $i++) {
            $this->sesi($atlet, $i);
        }
        $this->assertNull(LoadCalculator::acwr($atlet, $this->hariIni));

        $this->sesi($atlet, 27);
        $this->assertSame(1.0, LoadCalculator::acwr($atlet, $this->hariIni));
    }

    public function test_acwr_rerata_harian_tujuh_banding_dua_puluh_delapan(): void
    {
        $atlet = Athlete::factory()->create();
        for ($i = 0; $i <= 6; $i++) {
            $this->sesi($atlet, $i, 60, 5);   // 300 per hari, 7 hari terakhir
        }
        for ($i = 7; $i <= 27; $i++) {
            $this->sesi($atlet, $i, 60, 4);   // 240 per hari, 21 hari sebelumnya
        }

        // Tangan: akut 2100/7 = 300; kronis (2100 + 21*240)/28 = 7140/28 = 255;
        // ACWR = 300/255 = 1,1765. Rasio total (2100/7140 = 0,29) adalah salah.
        $this->assertEqualsWithDelta(300 / 255, LoadCalculator::acwr($atlet, $this->hariIni), 1e-12);
        $this->assertSame(1.18, round(LoadCalculator::acwr($atlet, $this->hariIni), 2));
    }

    public function test_acwr_batas_jendela_memasukkan_hari_ini_dan_membuang_hari_ke_28(): void
    {
        $atlet = Athlete::factory()->create();
        for ($i = 0; $i <= 27; $i++) {
            $this->sesi($atlet, $i, 60, 5);
        }
        // Di luar jendela [D-27, D]: harus diabaikan sepenuhnya.
        $this->sesi($atlet, 28, 60, 10);
        $this->sesi($atlet, -1, 60, 10);

        $this->assertSame(1.0, LoadCalculator::acwr($atlet, $this->hariIni));

        // Sesi kedua di hari D masuk akut: hari ini 300+600 = 900, enam hari sebelumnya 300
        // -> akut (900 + 6*300)/7 = 2700/7; kronis (900 + 27*300)/28 = 9000/28.
        // ACWR = (2700/7)/(9000/28) = 2700*4/9000 = 1,2.
        $this->sesi($atlet, 0, 60, 10);
        $this->assertEqualsWithDelta(1.2, LoadCalculator::acwr($atlet, $this->hariIni), 1e-12);
    }

    public function test_acwr_null_saat_rerata_kronis_nol(): void
    {
        $atlet = Athlete::factory()->create();
        for ($i = 0; $i <= 27; $i++) {
            $this->sesi($atlet, $i, 60, null, Attendance::Alfa);
        }

        $this->assertNull(LoadCalculator::acwr($atlet, $this->hariIni));
    }

    public function test_acwr_nol_bila_minggu_ini_libur_tetapi_kronis_positif(): void
    {
        $atlet = Athlete::factory()->create();
        // Riwayat dimulai D-27 lewat satu sesi Sakit, lalu berlatih D-21..D-7; seminggu terakhir libur.
        $this->sesi($atlet, 27, 60, null, Attendance::Sakit);
        for ($i = 7; $i <= 21; $i++) {
            $this->sesi($atlet, $i, 60, 5);
        }

        $this->assertSame(0.0, LoadCalculator::acwr($atlet, $this->hariIni));
    }
}
