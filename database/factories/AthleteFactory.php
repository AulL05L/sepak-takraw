<?php

namespace Database\Factories;

use App\Models\Athlete;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Data tersamar untuk test dan seeder. Tidak pernah memuat data atlet sungguhan.
 *
 * Kode dimulai dari A100 supaya tidak bertabrakan dengan A01 sampai A99 yang
 * dipakai eksplisit di test dan di seeder demo.
 *
 * @extends Factory<Athlete>
 */
class AthleteFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => 'A'.fake()->unique()->numberBetween(100, 999),
            'sport' => 'sepak_takraw',
            'gender' => fake()->randomElement(Athlete::GENDERS),
            'birth_date' => fake()->dateTimeBetween('-23 years', '-19 years')->format('Y-m-d'),
            'position' => fake()->randomElement(Athlete::POSITIONS),
            'height_cm' => fake()->numberBetween(155, 185),
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }

    /**
     * Profil belum lengkap, seperti dua belas baris di Excel klien.
     */
    public function withoutProfile(): static
    {
        return $this->state(fn () => [
            'gender' => null,
            'birth_date' => null,
            'position' => null,
        ]);
    }
}
