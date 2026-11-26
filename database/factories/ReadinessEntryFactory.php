<?php

namespace Database\Factories;

use App\Enums\ReadinessStatus;
use App\Models\Athlete;
use App\Models\ReadinessEntry;
use App\Models\ReadinessQuestionnaire;
use Carbon\Carbon;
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
     * Penghitung hari berurutan. Faker unique() hanya menjamin keunikan objek
     * DateTime lengkap dengan jam, bukan string tanggalnya, sehingga dua entri
     * satu atlet bisa jatuh di hari yang sama. Penghitung ini menjamin tiap
     * entri yang dibuat tanpa override mendapat tanggal berbeda.
     */
    private static int $hariKe = 0;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'athlete_id' => Athlete::factory(),
            'entry_date' => Carbon::parse('2026-01-01')->addDays(self::$hariKe++)->toDateString(),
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
