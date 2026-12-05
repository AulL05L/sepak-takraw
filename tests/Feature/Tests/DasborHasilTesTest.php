<?php

namespace Tests\Feature\Tests;

use App\Enums\CalcType;
use App\Enums\Role;
use App\Models\Athlete;
use App\Models\TestItem;
use App\Models\TestResult;
use App\Models\TestSession;
use App\Models\User;
use App\Support\Benchmark\DasborHasilTes;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Dasbor visual hasil tes untuk pembaca yang tidak mengisi: atlet sendiri dan
 * pelatih teknik. Pelatih fisik tetap mendapat formulir.
 */
class DasborHasilTesTest extends TestCase
{
    use RefreshDatabase;

    private TestSession $lama;

    private TestSession $kini;

    private Athlete $atlet;

    private TestItem $lompat;

    private TestItem $sprint;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-23 08:00 Asia/Jakarta');

        $this->lama = TestSession::factory()->create(['test_date' => '2026-10-01', 'label' => 'Tes Oktober']);
        $this->kini = TestSession::factory()->create(['test_date' => '2026-11-20', 'label' => 'Tes November']);
        $this->atlet = Athlete::factory()->create(['gender' => 'L']);

        $this->lompat = TestItem::factory()->create([
            'name' => 'Lompat uji', 'unit' => 'cm', 'biomotor' => 'Leg Power', 'calc_type' => CalcType::Single,
            'higher_is_better' => true, 'target_l' => 60, 'target_p' => 50, 'order' => 1,
        ]);
        $this->sprint = TestItem::factory()->create([
            'name' => 'Lari uji', 'unit' => 'detik', 'biomotor' => 'Speed', 'calc_type' => CalcType::Single,
            'higher_is_better' => false, 'target_l' => 3.0, 'target_p' => 3.4, 'order' => 2,
        ]);

        $this->hasil($this->lama, $this->lompat, 50);
        $this->hasil($this->lama, $this->sprint, 3.5);
        $this->hasil($this->kini, $this->lompat, 57);   // 95% dari 60, naik 14%
        $this->hasil($this->kini, $this->sprint, 4.0);  // 75% dari 3,0 (makin kecil makin baik), melambat
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function hasil(TestSession $sesi, TestItem $item, float $nilai): void
    {
        TestResult::query()->create([
            'test_session_id' => $sesi->id, 'athlete_id' => $this->atlet->id, 'test_item_id' => $item->id,
            'side' => '', 'inputs' => ['value' => $nilai], 'value' => $nilai,
        ]);
    }

    private function alamat(): string
    {
        return '/tes/'.$this->kini->id.'/atlet/'.$this->atlet->id;
    }

    public function test_atlet_melihat_dasbor_bukan_formulir(): void
    {
        $akun = User::factory()->role(Role::Atlet)->create(['athlete_id' => $this->atlet->id]);

        $this->actingAs($akun)->get($this->alamat())
            ->assertOk()
            ->assertSee('dari target')
            ->assertSee('Per komponen fisik')
            ->assertSee('Hasil per item')
            ->assertDontSee('Simpan hasil tes');
    }

    public function test_pelatih_teknik_melihat_dasbor_dan_pelatih_fisik_tetap_formulir(): void
    {
        $teknik = User::factory()->role(Role::PelatihTeknik)->create();
        $fisik = User::factory()->role(Role::PelatihFisik)->create();

        $this->actingAs($teknik)->get($this->alamat())->assertOk()->assertSee('Hasil per item');
        $this->actingAs($fisik)->get($this->alamat())->assertOk()->assertSee('Simpan hasil tes')->assertDontSee('Hasil per item');
    }

    public function test_persen_target_warna_dan_arah_perubahan(): void
    {
        $butir = TestItem::query()->active()->get();
        $baris = TestResult::query()->where('test_session_id', $this->kini->id)->get()
            ->keyBy(fn (TestResult $r) => $r->test_item_id.'|'.$r->side);

        $d = DasborHasilTes::buat($this->kini, $this->atlet, $butir, $baris);
        $item = collect($d['item'])->keyBy('nama');

        // Target putra dipakai karena atletnya putra.
        $this->assertEqualsWithDelta(95.0, $item['Lompat uji']['persen'], 0.01);
        $this->assertSame('hijau', $item['Lompat uji']['warna']);
        $this->assertSame('membaik', $item['Lompat uji']['sisi'][0]['arah']);
        $this->assertSame('Tes Oktober', $item['Lompat uji']['sisi'][0]['sesiSebelum']);

        // Makin kecil makin baik: 3,0 / 4,0 = 75%, dan waktu yang naik berarti memburuk.
        $this->assertEqualsWithDelta(75.0, $item['Lari uji']['persen'], 0.01);
        $this->assertSame('kuning', $item['Lari uji']['warna']);
        $this->assertSame('memburuk', $item['Lari uji']['sisi'][0]['arah']);

        $this->assertEqualsWithDelta(85.0, $d['ringkas']['rata'], 0.01);
        $this->assertSame(['hijau' => 1, 'kuning' => 1, 'merah' => 0], $d['ringkas']['warna']);
        $this->assertSame(['membaik' => 1, 'tetap' => 0, 'memburuk' => 1], $d['ringkas']['arah']);
        $this->assertSame(['Leg Power', 'Speed'], array_column($d['komponen'], 'nama'));
    }

    public function test_sesi_sesudahnya_tidak_dipakai_sebagai_pembanding(): void
    {
        $nanti = TestSession::factory()->create(['test_date' => '2026-12-20', 'label' => 'Tes Desember']);
        $this->hasil($nanti, $this->lompat, 70);

        $butir = TestItem::query()->active()->get();
        $baris = TestResult::query()->where('test_session_id', $this->kini->id)->get()
            ->keyBy(fn (TestResult $r) => $r->test_item_id.'|'.$r->side);

        $d = DasborHasilTes::buat($this->kini, $this->atlet, $butir, $baris);
        $lompat = collect($d['item'])->firstWhere('nama', 'Lompat uji');

        $this->assertSame('Tes Oktober', $lompat['sisi'][0]['sesiSebelum']);
    }
}
