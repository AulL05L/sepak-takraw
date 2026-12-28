<?php

namespace Tests\Feature\Tests;

use App\Enums\Role;
use App\Models\Athlete;
use App\Models\TestItem;
use App\Models\TestResult;
use App\Models\TestSession;
use App\Models\User;
use Database\Seeders\TestItemBenchmarkSeeder;
use Database\Seeders\TestItemSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Benchmark klien dari Excel (spesifikasi 8.1) tersimpan di target_l dan target_p.
 */
class TestItemBenchmarkSeederTest extends TestCase
{
    use RefreshDatabase;

    private function seedBenchmark(): void
    {
        $this->seed(TestItemSeeder::class);
        $this->seed(TestItemBenchmarkSeeder::class);
    }

    private function item(string $nama): TestItem
    {
        return TestItem::query()->where('name', $nama)->sole();
    }

    public function test_mengisi_benchmark_sepuluh_item_dengan_nilai_dari_excel(): void
    {
        $this->seedBenchmark();

        // [putra, putri], sama dengan kolom Benchmark di Excel klien.
        $harapan = [
            'Sit and reach' => [28.0, 30.0], '1 Leg Balance' => [60.0, 60.0], 'Vertical jump' => [70.0, 60.0],
            'Sprint 20 m' => [2.8, 3.0], 'Push up 1 menit' => [60.0, 50.0], 'Sit up 2 menit' => [105.0, 105.0],
            '1 Leg Squat 1 menit' => [30.0, 28.0], 'RAST 6 × 35 m' => [700.0, 500.0],
            'Bleep test' => [55.0, 50.0], 'Y-Shaped Test' => [2.0, 2.0],
        ];

        foreach ($harapan as $nama => [$putra, $putri]) {
            $item = $this->item($nama);
            $this->assertSame($putra, (float) $item->target_l, "target_l {$nama}");
            $this->assertSame($putri, (float) $item->target_p, "target_p {$nama}");
        }
    }

    public function test_satu_leg_balance_enam_puluh_bukan_satu(): void
    {
        // Excel menulis 1 (menit); sistem menyimpan detik.
        $this->seedBenchmark();

        $this->assertSame(60.0, (float) $this->item('1 Leg Balance')->target_l);
    }

    public function test_tujuh_item_satu_rm_tetap_tanpa_acuan(): void
    {
        // D-26: Excel tidak memuat benchmark 1RM, dan angkanya tidak ditebak.
        $this->seedBenchmark();

        $this->assertSame(7, TestItem::query()->where('calc_type', 'epley')->count());
        $this->assertSame(0, TestItem::query()->where('calc_type', 'epley')->whereNotNull('target_l')->count());
        $this->assertSame(0, TestItem::query()->where('calc_type', 'epley')->whereNotNull('target_p')->count());
    }

    public function test_t_test_tetap_sepuluh_dan_sebelas(): void
    {
        // K-3: sudah terpisah putra dan putri, tidak boleh diseragamkan.
        $this->seedBenchmark();

        $t = $this->item('T Test');
        $this->assertSame(10.0, (float) $t->target_l);
        $this->assertSame(11.0, (float) $t->target_p);
    }

    public function test_tidak_menimpa_nilai_yang_sudah_ada(): void
    {
        // D-32: perubahan operator tidak boleh hilang saat seeder dijalankan ulang.
        $this->seed(TestItemSeeder::class);
        TestItem::query()->where('name', 'Vertical jump')->update(['target_l' => 65, 'target_p' => 58]);

        $this->seed(TestItemBenchmarkSeeder::class);

        $v = $this->item('Vertical jump');
        $this->assertSame(65.0, (float) $v->target_l);
        $this->assertSame(58.0, (float) $v->target_p);
    }

    public function test_idempoten(): void
    {
        $this->seedBenchmark();
        $this->seed(TestItemBenchmarkSeeder::class);

        $this->assertSame(1, TestItem::query()->where('name', 'Sit and reach')->count());
        $this->assertSame(28.0, (float) $this->item('Sit and reach')->target_l);
    }

    public function test_mengisi_satu_kolom_saja_tetap_melengkapi_kolom_pasangannya(): void
    {
        $this->seed(TestItemSeeder::class);
        TestItem::query()->where('name', 'Sit and reach')->update(['target_l' => 26, 'target_p' => null]);

        $this->seed(TestItemBenchmarkSeeder::class);

        $s = $this->item('Sit and reach');
        $this->assertSame(26.0, (float) $s->target_l);
        $this->assertSame(30.0, (float) $s->target_p);
    }

    /** @return list<string> */
    private function titikSparkline(): array
    {
        $html = $this->actingAs(User::factory()->role(Role::PelatihFisik)->create())
            ->get('/dasbor/biomotor')
            ->assertOk()
            ->getContent();

        preg_match_all('/points="([^"]*)"/', $html, $cocok);

        return $cocok[1];
    }

    public function test_mengisi_benchmark_tidak_mengubah_sparkline_biomotor(): void
    {
        // K-21 tidak dibalik: sparkline diskalakan terhadap rentang item itu
        // sendiri, bukan terhadap benchmark. Y-Shaped diisi hanya untuk impor P7.
        $this->seed(TestItemSeeder::class);

        $sesi = [
            TestSession::factory()->create(['test_date' => '2026-09-01', 'label' => 'Tes 1']),
            TestSession::factory()->create(['test_date' => '2026-10-01', 'label' => 'Tes 2']),
            TestSession::factory()->create(['test_date' => '2026-11-01', 'label' => 'Tes 3']),
        ];
        $atlet = Athlete::factory()->create(['code' => 'A01', 'gender' => 'L']);
        $nilai = [
            'Vertical jump' => [60, 64, 62],
            'Sprint 20 m' => [3.40, 3.30, 3.35],
        ];

        foreach ($nilai as $nama => $deret) {
            foreach ($deret as $i => $angka) {
                TestResult::factory()->create([
                    'test_session_id' => $sesi[$i]->id,
                    'athlete_id' => $atlet->id,
                    'test_item_id' => $this->item($nama)->id,
                    'side' => '',
                    'value' => $angka,
                    'extra' => null,
                ]);
            }
        }

        $sebelum = $this->titikSparkline();
        $this->assertNotEmpty($sebelum, 'Sparkline harus tampil agar pembandingan ini bermakna.');

        $this->seed(TestItemBenchmarkSeeder::class);

        $this->assertSame($sebelum, $this->titikSparkline());
    }
}
