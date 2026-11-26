<?php

namespace Database\Factories;

use App\Models\Athlete;
use App\Models\TestItem;
use App\Models\TestResult;
use App\Models\TestSession;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Hasil tes tersamar untuk test. Tiap hasil membuat sesi, atlet, dan item
 * sendiri, jadi dua hasil tanpa override tidak pernah bentrok di kunci unik;
 * test yang menguji bentrokan menimpa ketiganya secara eksplisit.
 *
 * @extends Factory<TestResult>
 */
class TestResultFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'test_session_id' => TestSession::factory(),
            'athlete_id' => Athlete::factory(),
            'test_item_id' => TestItem::factory(),
            'side' => '',
            'inputs' => ['nilai' => 40],
            'value' => 40,
            'extra' => null,
        ];
    }
}
