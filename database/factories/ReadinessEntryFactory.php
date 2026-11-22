<?php

namespace Database\Factories;

use App\Enums\ReadinessStatus;
use App\Models\Athlete;
use App\Models\ReadinessEntry;
use App\Models\ReadinessQuestionnaire;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Entri readiness tersamar untuk test. Tanpa baseline, jadi statusnya
 * belum_ada_baseline; test yang butuh status lain menimpanya.
 *
 * @extends Factory<ReadinessEntry>
 */
class ReadinessEntryFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'athlete_id' => Athlete::factory(),
            'entry_date' => fake()->unique()->dateTimeBetween('-60 days', 'now')->format('Y-m-d'),
            'questionnaire_id' => ReadinessQuestionnaire::factory(),
            'complaint' => false,
            'complaint_note' => null,
            'score' => fake()->randomFloat(2, 2, 5),
            'baseline_mean' => null,
            'baseline_sd' => null,
            'baseline_n' => 0,
            'z_score' => null,
            'status' => ReadinessStatus::BelumAdaBaseline,
            'status_tanpa_keluhan' => ReadinessStatus::BelumAdaBaseline,
            'rule_version' => 1,
            'filled_by_user_id' => null,
            'filled_by_self' => true,
        ];
    }
}
