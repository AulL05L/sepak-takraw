<?php

namespace Tests\Unit\Readiness;

use App\Models\ReadinessQuestion;
use App\Support\Readiness\ReadinessScorer;
use Illuminate\Support\Collection;
use PHPUnit\Framework\TestCase;

class ScoreTest extends TestCase
{
    /**
     * Membuat pertanyaan tanpa menyimpannya ke basis data.
     */
    private function pertanyaan(int $min, int $max, bool $arahNormal): ReadinessQuestion
    {
        return new ReadinessQuestion([
            'scale_min' => $min,
            'scale_max' => $max,
            'higher_is_better' => $arahNormal,
        ]);
    }

    /**
     * Setiap jawaban berbentuk pasangan [pertanyaan, nilai].
     *
     * @param  array<int, array{0: ReadinessQuestion, 1: int}>  $pasangan
     * @return Collection<int, array{0: ReadinessQuestion, 1: int}>
     */
    private function jawaban(array $pasangan): Collection
    {
        return collect($pasangan);
    }

    public function test_semua_pertanyaan_arah_normal(): void
    {
        $jawaban = $this->jawaban([
            [$this->pertanyaan(1, 5, true), 4],
            [$this->pertanyaan(1, 5, true), 4],
            [$this->pertanyaan(1, 5, true), 5],
        ]);

        $this->assertSame(4.33, ReadinessScorer::score($jawaban));
    }

    public function test_pertanyaan_arah_terbalik_dibalik_dulu(): void
    {
        $jawaban = $this->jawaban([
            [$this->pertanyaan(1, 5, false), 2],
        ]);

        $this->assertSame(4.0, ReadinessScorer::score($jawaban));
    }

    public function test_campuran_arah(): void
    {
        $jawaban = $this->jawaban([
            [$this->pertanyaan(1, 5, true), 4],
            [$this->pertanyaan(1, 5, false), 2],
        ]);

        $this->assertSame(4.0, ReadinessScorer::score($jawaban));
    }

    public function test_kuesioner_tanpa_jawaban_melempar_exception(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        ReadinessScorer::score(collect());
    }

    public function test_skala_selain_satu_sampai_lima(): void
    {
        $jawaban = $this->jawaban([
            [$this->pertanyaan(0, 10, false), 3],
        ]);

        $this->assertSame(7.0, ReadinessScorer::score($jawaban));
    }
}
