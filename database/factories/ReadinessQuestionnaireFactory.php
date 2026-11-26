<?php

namespace Database\Factories;

use App\Models\ReadinessQuestionnaire;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ReadinessQuestionnaire>
 */
class ReadinessQuestionnaireFactory extends Factory
{
    protected $model = ReadinessQuestionnaire::class;

    /**
     * Pertanyaan contoh. Isi kuesioner sebenarnya masih menunggu jawaban klien
     * (T-1 di docs/desain-p4-readiness.md), jadi ini hanya bahan test.
     *
     * @var list<array{string, bool}>
     */
    private const SAMPLE_QUESTIONS = [
        ['Kualitas tidur semalam', true],
        ['Nyeri otot hari ini', false],
        ['Tingkat stres hari ini', false],
    ];

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'version' => fn () => ReadinessQuestionnaire::nextVersion(),
            'title' => 'Kuesioner Readiness',
            'is_active' => false,
            'activated_at' => null,
            'locked_at' => null,
        ];
    }

    public function draft(): static
    {
        return $this->state(fn () => [
            'is_active' => false,
            'activated_at' => null,
            'locked_at' => null,
        ]);
    }

    public function active(): static
    {
        return $this->state(fn () => [
            'is_active' => true,
            'activated_at' => now(),
            'locked_at' => null,
        ]);
    }

    public function locked(): static
    {
        return $this->state(fn () => [
            'is_active' => true,
            'activated_at' => now(),
            'locked_at' => now(),
        ]);
    }

    public function configure(): static
    {
        return $this->afterCreating(function (ReadinessQuestionnaire $questionnaire): void {
            if ($questionnaire->questions()->exists()) {
                return;
            }

            foreach (self::SAMPLE_QUESTIONS as $index => [$text, $higherIsBetter]) {
                $questionnaire->questions()->create([
                    'order' => $index + 1,
                    'text' => $text,
                    'scale_min' => 1,
                    'scale_max' => 5,
                    'higher_is_better' => $higherIsBetter,
                ]);
            }
        });
    }
}
