<?php

namespace Tests\Feature\Load;

use App\Enums\Attendance;
use App\Models\Athlete;
use App\Models\SessionParticipation;
use App\Models\TrainingSession;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TrainingSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_satu_baris_per_atlet_per_sesi(): void
    {
        $sesi = TrainingSession::factory()->create();
        $atlet = Athlete::factory()->create();

        SessionParticipation::factory()->create([
            'training_session_id' => $sesi->id,
            'athlete_id' => $atlet->id,
        ]);

        // Dibuat lewat query builder agar yang menolak pasti constraint
        // database, bukan guard di model.
        $this->expectException(QueryException::class);

        SessionParticipation::query()->insert([
            'training_session_id' => $sesi->id,
            'athlete_id' => $atlet->id,
            'attendance' => Attendance::Hadir->value,
            'rpe' => 6,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_rpe_boleh_kosong_untuk_yang_tidak_hadir(): void
    {
        $baris = SessionParticipation::factory()->create([
            'attendance' => Attendance::Sakit,
            'rpe' => null,
        ]);

        $baris = $baris->fresh();

        $this->assertSame(Attendance::Sakit, $baris->attendance);
        $this->assertNull($baris->rpe);
        $this->assertTrue($baris->session->is(TrainingSession::first()));
        $this->assertTrue($baris->athlete->is(Athlete::first()));
    }

    public function test_hanya_hadir_yang_dihitung_hadir(): void
    {
        $this->assertTrue(Attendance::Hadir->countsAsPresent());
        $this->assertFalse(Attendance::Sakit->countsAsPresent());
        $this->assertFalse(Attendance::Izin->countsAsPresent());
        $this->assertFalse(Attendance::Alfa->countsAsPresent());
    }
}
