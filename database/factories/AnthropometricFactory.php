<?php

namespace Database\Factories;

use App\Models\Anthropometric;
use App\Models\Athlete;
use App\Models\TestSession;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Antropometri tersamar untuk test. bmi tidak diisi di sini: model
 * menghitungnya saat disimpan.
 *
 * @extends Factory<Anthropometric>
 */
class AnthropometricFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'test_session_id' => TestSession::factory(),
            'athlete_id' => Athlete::factory(),
            'height_cm' => fake()->numberBetween(155, 185),
            'weight_kg' => fake()->randomFloat(1, 50, 85),
        ];
    }
}
