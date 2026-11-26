<?php

namespace Tests\Feature\Load;

use App\Models\Athlete;
use App\Models\SessionParticipation;
use App\Models\TrainingSession;
use App\Support\Load\LoadCalculator;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * dailyLoadsForMany harus memberi tiap atlet deretnya sendiri, dan sama persis
 * dengan dailyLoads() satu per satu.
 */
class DailyLoadsForManyTest extends TestCase
{
    use RefreshDatabase;

    public function test_beban_tidak_tertukar_antar_atlet(): void
    {
        $a = Athlete::factory()->create();
        $b = Athlete::factory()->create();
        $kosong = Athlete::factory()->create();

        $senin = TrainingSession::factory()->create(['session_date' => '2026-11-16', 'duration_minutes' => 60]);
        $rabu = TrainingSession::factory()->create(['session_date' => '2026-11-18', 'duration_minutes' => 90]);

        // A: senin 60x5=300. B: senin 60x8=480 dan rabu 90x4=360.
        SessionParticipation::factory()->create(['training_session_id' => $senin->id, 'athlete_id' => $a->id, 'rpe' => 5]);
        SessionParticipation::factory()->create(['training_session_id' => $senin->id, 'athlete_id' => $b->id, 'rpe' => 8]);
        SessionParticipation::factory()->create(['training_session_id' => $rabu->id, 'athlete_id' => $b->id, 'rpe' => 4]);

        $dari = Carbon::parse('2026-11-16');
        $sampai = Carbon::parse('2026-11-19');

        $hasil = LoadCalculator::dailyLoadsForMany([$a->id, $b->id, $kosong->id], $dari, $sampai);

        $this->assertSame(['2026-11-16' => 300, '2026-11-17' => 0, '2026-11-18' => 0, '2026-11-19' => 0], $hasil[$a->id]);
        $this->assertSame(['2026-11-16' => 480, '2026-11-17' => 0, '2026-11-18' => 360, '2026-11-19' => 0], $hasil[$b->id]);
        $this->assertSame(['2026-11-16' => 0, '2026-11-17' => 0, '2026-11-18' => 0, '2026-11-19' => 0], $hasil[$kosong->id]);

        foreach ([$a, $b, $kosong] as $atlet) {
            $this->assertSame(LoadCalculator::dailyLoads($atlet, $dari, $sampai), $hasil[$atlet->id]);
        }
    }

    public function test_tanpa_atlet_menghasilkan_array_kosong(): void
    {
        $this->assertSame([], LoadCalculator::dailyLoadsForMany([], Carbon::parse('2026-11-16'), Carbon::parse('2026-11-19')));
    }
}
