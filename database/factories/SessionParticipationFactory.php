<?php

namespace Database\Factories;

use App\Enums\Attendance;
use App\Models\Athlete;
use App\Models\SessionParticipation;
use App\Models\TrainingSession;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Keikutsertaan tersamar: hadir dengan RPE 6. Test yang butuh absen
 * menimpa attendance dan rpe.
 *
 * @extends Factory<SessionParticipation>
 */
class SessionParticipationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'training_session_id' => TrainingSession::factory(),
            'athlete_id' => Athlete::factory(),
            'attendance' => Attendance::Hadir,
            'rpe' => 6,
        ];
    }
}
