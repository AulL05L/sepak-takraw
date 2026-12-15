<?php

namespace Tests\Feature\Tests;

use App\Enums\CalcType;
use App\Models\Athlete;
use App\Models\TestItem;
use App\Models\TestResult;
use App\Models\TestSession;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\TestItemSeeder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Master 18 item tes fisik (17 aktif, 1 nonaktif) dan tabel hasil umumnya.
 */
class TestItemSeederTest extends TestCase
{
    use RefreshDatabase;

    private function seedItems(): void
    {
        $this->seed(TestItemSeeder::class);
    }

    public function test_tujuh_belas_item_aktif(): void
    {
        $this->seedItems();

        // 17 item umum dan 4 item contoh khusus cabor (16 Des 2026).
        $this->assertSame(17, TestItem::where('is_active', true)->whereNull('sport')->count());
        $this->assertSame(21, TestItem::active()->count());
        $this->assertSame(22, TestItem::count());
        $this->assertSame(19, TestItem::active()->untukCabor('pencak_silat')->count());
    }

    public function test_y_shaped_ada_tapi_nonaktif(): void
    {
        $this->seedItems();

        $baris = TestItem::where('name', 'Y-Shaped Test')->get();

        $this->assertCount(1, $baris);
        $this->assertFalse($baris->first()->is_active);
        $this->assertTrue(TestItem::where('name', 'T Test')->firstOrFail()->is_active);
    }

    public function test_kelima_tipe_hitung_terpakai(): void
    {
        $this->seedItems();

        $terpakai = TestItem::pluck('calc_type')->unique()->map->value->sort()->values()->all();
        $semua = collect(CalcType::cases())->map->value->sort()->values()->all();

        $this->assertSame($semua, $terpakai);
    }

    public function test_t_test_punya_target_putra_dan_putri(): void
    {
        $this->seedItems();

        $tTest = TestItem::where('name', 'T Test')->firstOrFail();

        $this->assertSame('10.00', $tTest->target_l);
        $this->assertSame('11.00', $tTest->target_p);
    }

    public function test_sprint_dan_t_test_arahnya_rendah_lebih_baik(): void
    {
        $this->seedItems();

        foreach (['Sprint 20 m', 'T Test'] as $nama) {
            $this->assertFalse(TestItem::where('name', $nama)->firstOrFail()->higher_is_better, $nama);
        }
    }

    public function test_hanya_tiga_item_yang_rendah_lebih_baik(): void
    {
        $this->seedItems();

        $rendahBaik = TestItem::where('higher_is_better', false)->whereNull('sport')->orderBy('order')->pluck('name')->all();

        $this->assertSame(['Sprint 20 m', 'T Test', 'Y-Shaped Test'], $rendahBaik);
    }

    public function test_item_bilateral_adalah_balance_squat_satu_kaki_dan_leg_extension(): void
    {
        $this->seedItems();

        $bilateral = TestItem::orderBy('order')->get()
            ->filter(fn (TestItem $item) => $item->isBilateral())
            ->pluck('name')->values()->all();

        $this->assertSame(['1 Leg Balance', '1 Leg Squat 1 menit', '1RM Leg Extension'], $bilateral);
        $this->assertSame(CalcType::Epley, TestItem::where('name', '1RM Leg Extension')->firstOrFail()->calc_type);
    }

    public function test_urutan_mengikuti_daftar_klien(): void
    {
        $this->seedItems();

        $urutan = TestItem::active()->pluck('name')->all();

        $this->assertSame('Sit and reach', $urutan[0]);
        $this->assertSame('1RM Lat Pull Down', $urutan[16]);
        $this->assertNotContains('Y-Shaped Test', $urutan);
    }

    public function test_seeder_dua_kali_tidak_menggandakan_baris(): void
    {
        $this->seedItems();
        $this->seedItems();

        $this->assertSame(22, TestItem::count());
    }

    public function test_seeder_dasar_mengisi_master_item_juga_di_produksi_dan_aman_diulang(): void
    {
        $this->app['env'] = 'production';

        // DatabaseSeeder menolak data contoh di produksi, tetapi master item
        // harus sudah terisi sebelum penolakan itu.
        try {
            $this->app->make(DatabaseSeeder::class)->run();
        } catch (\RuntimeException) {
        }
        $this->assertSame(22, TestItem::count());

        $this->app->make(TestItemSeeder::class)->run();
        $this->app->make(TestItemSeeder::class)->run();

        $this->assertSame(22, TestItem::count());
    }

    public function test_seeder_ulang_tidak_menimpa_ubahan_operator(): void
    {
        $this->seedItems();

        TestItem::where('name', 'Y-Shaped Test')->update(['is_active' => true]);
        TestItem::where('name', 'Sprint 20 m')->update(['target_l' => 2.8]);

        $this->seedItems();

        $this->assertTrue(TestItem::where('name', 'Y-Shaped Test')->firstOrFail()->is_active);
        $this->assertSame('2.80', TestItem::where('name', 'Sprint 20 m')->firstOrFail()->target_l);
        $this->assertSame(22, TestItem::count());
    }

    public function test_side_default_string_kosong_mencegah_baris_ganda(): void
    {
        $sesi = TestSession::factory()->create();
        $atlet = Athlete::factory()->create();
        $item = TestItem::factory()->create();

        $kunci = ['test_session_id' => $sesi->id, 'athlete_id' => $atlet->id, 'test_item_id' => $item->id];

        // side tidak diisi sama sekali: harus jatuh ke default string kosong.
        TestResult::create($kunci + ['inputs' => ['nilai' => 40], 'value' => 40]);

        $this->assertSame('', TestResult::firstOrFail()->side);

        try {
            TestResult::create($kunci + ['inputs' => ['nilai' => 45], 'value' => 45]);
            $this->fail('Baris kedua seharusnya ditolak database.');
        } catch (UniqueConstraintViolationException $e) {
            // Ditolak oleh constraint unik database, bukan oleh penjaga di aplikasi.
            $this->assertStringContainsString('test_results.side', $e->getMessage());
        }

        $this->assertSame(1, TestResult::count());
    }

    public function test_item_bilateral_menerima_satu_baris_per_sisi_tetapi_bukan_dua_kanan(): void
    {
        $sesi = TestSession::factory()->create();
        $atlet = Athlete::factory()->create();
        $item = TestItem::factory()->bilateral()->create();

        $kunci = ['test_session_id' => $sesi->id, 'athlete_id' => $atlet->id, 'test_item_id' => $item->id];

        TestResult::create($kunci + ['side' => 'kanan', 'inputs' => ['nilai' => 30], 'value' => 30]);
        TestResult::create($kunci + ['side' => 'kiri', 'inputs' => ['nilai' => 28], 'value' => 28]);

        $this->assertSame(2, TestResult::count());

        $this->expectException(UniqueConstraintViolationException::class);
        TestResult::create($kunci + ['side' => 'kanan', 'inputs' => ['nilai' => 31], 'value' => 31]);
    }
}
