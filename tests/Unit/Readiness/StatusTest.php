<?php

namespace Tests\Unit\Readiness;

use App\Enums\ReadinessStatus;
use App\Models\ReadinessQuestion;
use App\Support\Readiness\ReadinessScorer;
use Database\Seeders\ReadinessSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Tests\TestCase;

class StatusTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ReadinessSettingsSeeder::class);
    }

    /**
     * Jawaban aman: dua pertanyaan skala 1-5 arah normal, nilai jauh di atas scale_min + 1.
     *
     * @return Collection<int, array{0: ReadinessQuestion, 1: int}>
     */
    private function jawabanAman(): Collection
    {
        return collect([
            [$this->pertanyaan(1, 5, true), 4],
            [$this->pertanyaan(1, 5, true), 5],
        ]);
    }

    private function pertanyaan(int $min, int $max, bool $arahNormal): ReadinessQuestion
    {
        return new ReadinessQuestion([
            'scale_min' => $min,
            'scale_max' => $max,
            'higher_is_better' => $arahNormal,
        ]);
    }

    public function test_z_di_atas_minus_satu_hijau(): void
    {
        $status = ReadinessScorer::statuses(-0.3, $this->jawabanAman(), false, false);

        $this->assertSame(ReadinessStatus::Hijau, $status['lengkap']);
        $this->assertSame(ReadinessStatus::Hijau, $status['tanpa_keluhan']);
    }

    public function test_z_antara_minus_satu_dan_minus_satu_setengah_kuning(): void
    {
        $status = ReadinessScorer::statuses(-1.2, $this->jawabanAman(), false, false);

        $this->assertSame(ReadinessStatus::Kuning, $status['lengkap']);
        $this->assertSame(ReadinessStatus::Kuning, $status['tanpa_keluhan']);
    }

    public function test_z_di_bawah_minus_satu_setengah_merah(): void
    {
        $status = ReadinessScorer::statuses(-1.6, $this->jawabanAman(), false, false);

        $this->assertSame(ReadinessStatus::Merah, $status['lengkap']);
        $this->assertSame(ReadinessStatus::Merah, $status['tanpa_keluhan']);
    }

    public function test_z_tepat_di_ambang_masuk_kategori_lebih_buruk(): void
    {
        $kuning = ReadinessScorer::statuses(-1.0, $this->jawabanAman(), false, false);
        $merah = ReadinessScorer::statuses(-1.5, $this->jawabanAman(), false, false);

        $this->assertSame(ReadinessStatus::Kuning, $kuning['lengkap']);
        $this->assertSame(ReadinessStatus::Merah, $merah['lengkap']);
    }

    public function test_z_null_belum_ada_baseline(): void
    {
        $jawaban = collect([[$this->pertanyaan(1, 5, true), 1]]);

        $status = ReadinessScorer::statuses(null, $jawaban, true, true);

        $this->assertSame(ReadinessStatus::BelumAdaBaseline, $status['lengkap']);
        $this->assertSame(ReadinessStatus::BelumAdaBaseline, $status['tanpa_keluhan']);
    }

    public function test_pertanyaan_di_nilai_terendah_memerahkan(): void
    {
        $jawaban = collect([
            [$this->pertanyaan(1, 5, true), 1],
            [$this->pertanyaan(1, 5, true), 5],
        ]);

        $status = ReadinessScorer::statuses(-0.1, $jawaban, false, false);

        $this->assertSame(ReadinessStatus::Merah, $status['lengkap']);
        $this->assertSame(ReadinessStatus::Merah, $status['tanpa_keluhan']);
    }

    public function test_pertanyaan_di_scale_min_plus_satu_kuning(): void
    {
        $jawaban = collect([
            [$this->pertanyaan(1, 5, true), 2],
            [$this->pertanyaan(1, 5, true), 5],
        ]);

        $status = ReadinessScorer::statuses(-0.1, $jawaban, false, false);

        $this->assertSame(ReadinessStatus::Kuning, $status['tanpa_keluhan']);
    }

    public function test_jawaban_terendah_memakai_nilai_ternormalisasi(): void
    {
        // Arah terbalik: jawaban mentah 5 berarti terburuk (normalisasi 1), mentah 1 berarti terbaik.
        $terburuk = collect([[$this->pertanyaan(1, 5, false), 5]]);
        $terbaik = collect([[$this->pertanyaan(1, 5, false), 1]]);

        $this->assertSame(
            ReadinessStatus::Merah,
            ReadinessScorer::statuses(-0.1, $terburuk, false, false)['tanpa_keluhan'],
        );
        $this->assertSame(
            ReadinessStatus::Hijau,
            ReadinessScorer::statuses(-0.1, $terbaik, false, false)['tanpa_keluhan'],
        );
    }

    public function test_jawaban_terendah_relatif_terhadap_scale_min_masing_masing(): void
    {
        // Skala 0-10: nilai 1 adalah scale_min + 1 (kuning), nilai 0 adalah scale_min (merah).
        $satu = collect([[$this->pertanyaan(0, 10, true), 1]]);
        $nol = collect([[$this->pertanyaan(0, 10, true), 0]]);

        $this->assertSame(ReadinessStatus::Kuning, ReadinessScorer::statuses(-0.1, $satu, false, false)['lengkap']);
        $this->assertSame(ReadinessStatus::Merah, ReadinessScorer::statuses(-0.1, $nol, false, false)['lengkap']);
    }

    public function test_keluhan_hanya_mengubah_status_lengkap(): void
    {
        $status = ReadinessScorer::statuses(-0.1, $this->jawabanAman(), true, true);

        $this->assertSame(ReadinessStatus::Merah, $status['lengkap']);
        $this->assertSame(ReadinessStatus::Hijau, $status['tanpa_keluhan']);
    }

    public function test_keluhan_tanpa_catatan_kuning_di_status_lengkap(): void
    {
        $status = ReadinessScorer::statuses(-0.1, $this->jawabanAman(), true, false);

        $this->assertSame(ReadinessStatus::Kuning, $status['lengkap']);
        $this->assertSame(ReadinessStatus::Hijau, $status['tanpa_keluhan']);
    }

    public function test_catatan_tanpa_keluhan_diabaikan(): void
    {
        $status = ReadinessScorer::statuses(-0.1, $this->jawabanAman(), false, true);

        $this->assertSame(ReadinessStatus::Hijau, $status['lengkap']);
    }

    public function test_terburuk_dari_tiga_sinyal_yang_menang(): void
    {
        $jawaban = collect([
            [$this->pertanyaan(1, 5, true), 1],
            [$this->pertanyaan(1, 5, true), 5],
        ]);

        $status = ReadinessScorer::statuses(-1.2, $jawaban, false, false);

        $this->assertSame(ReadinessStatus::Merah, $status['lengkap']);
        $this->assertSame(ReadinessStatus::Merah, $status['tanpa_keluhan']);
    }

    public function test_jawaban_kesehatan_hanya_mengubah_status_lengkap(): void
    {
        foreach (['Kesehatan', 'Nyeri otot'] as $teks) {
            $pertanyaan = new ReadinessQuestion([
                'text' => $teks, 'scale_min' => 1, 'scale_max' => 5, 'higher_is_better' => true,
            ]);

            $status = ReadinessScorer::statuses(0.0, collect([[$pertanyaan, 1]]), false, false);

            $this->assertSame(ReadinessStatus::Merah, $status['lengkap'], $teks);
            $this->assertSame(ReadinessStatus::Hijau, $status['tanpa_keluhan'], $teks);
        }
    }

    public function test_ambang_dibaca_dari_setting(): void
    {
        \App\Models\Setting::put('readiness.z_yellow', -0.5);

        $status = ReadinessScorer::statuses(-0.7, $this->jawabanAman(), false, false);

        $this->assertSame(ReadinessStatus::Kuning, $status['lengkap']);
    }
}
