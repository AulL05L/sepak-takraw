<?php

namespace Database\Factories;

use App\Enums\Role;
use App\Models\Athlete;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * Sandi yang dipakai seluruh test. Bukan sandi nyata dan tidak dipakai di seeder produksi.
     */
    public const PASSWORD = 'rahasia-uji';

    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make(self::PASSWORD),
            'remember_token' => Str::random(10),
            'role' => Role::PelatihFisik,
            'sport' => 'sepak_takraw',
            'athlete_id' => null,
            'must_change_password' => false,
        ];
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    public function role(Role $role): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => $role,
            'sport' => $role->isPelatih() ? ($attributes['sport'] ?? 'sepak_takraw') : null,
        ]);
    }

    /**
     * Cabor akun pelatih. null untuk menguji pelatih yang belum punya cabor.
     */
    public function cabor(?string $sport): static
    {
        return $this->state(fn () => ['sport' => $sport]);
    }

    /**
     * Akun atlet: peran atlet, name berisi kode atlet (CB-6).
     */
    public function forAthlete(?Athlete $athlete = null): static
    {
        return $this->state(function () use ($athlete) {
            $athlete ??= Athlete::factory()->create();

            return [
                'role' => Role::Atlet,
                'sport' => null,
                'athlete_id' => $athlete->id,
                'name' => $athlete->code,
            ];
        });
    }

    public function mustChangePassword(): static
    {
        return $this->state(fn () => ['must_change_password' => true]);
    }
}
