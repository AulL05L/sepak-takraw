<?php

namespace Database\Factories;

use App\Models\TrainingSession;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Sesi latihan tersamar untuk test.
 *
 * @extends Factory<TrainingSession>
 */
class TrainingSessionFactory extends Factory
{
    /**
     * Penghitung hari berurutan, seperti ReadinessEntryFactory. Tanggal sesi
     * tidak unik di database, tetapi test beban memakai jendela 7 dan 28 hari;
     * tanggal acak bisa menjatuhkan dua sesi di hari yang sama tanpa sengaja
     * dan mengacaukan angkanya.
     */
    private static int $hariKe = 0;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'session_date' => Carbon::parse('2026-01-01')->addDays(self::$hariKe++)->toDateString(),
            'duration_minutes' => 90,
            'label' => fake()->randomElement(['teknik', 'fisik', 'taktik']),
            'notes' => null,
            // Sesi selalu punya cabor (akses per cabor); bawaannya cabor data demo.
            'sport' => 'sepak_takraw',
        ];
    }
}
