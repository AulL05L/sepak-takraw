<?php

namespace Database\Factories;

use App\Enums\CalcType;
use App\Models\TestItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Item tes tersamar untuk test. Nama memakai penghitung karena kolom name unik.
 *
 * @extends Factory<TestItem>
 */
class TestItemFactory extends Factory
{
    private static int $urutan = 0;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $urutan = ++self::$urutan;

        return [
            'biomotor' => 'Leg Power',
            'name' => 'Item tes '.$urutan,
            'unit' => 'cm',
            'calc_type' => CalcType::Single,
            'is_bilateral' => false,
            'higher_is_better' => true,
            'target_l' => null,
            'target_p' => null,
            'is_active' => true,
            'order' => $urutan,
        ];
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }

    public function bilateral(): static
    {
        return $this->state(['calc_type' => CalcType::Bilateral, 'is_bilateral' => true]);
    }
}
