<?php

namespace Tests\Feature\Laporan;

use App\Enums\Role;
use App\Models\Athlete;
use App\Models\TestItem;
use App\Models\TestResult;
use App\Models\TestSession;
use App\Models\User;
use App\Support\Laporan\LaporanAtlet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Laporan atlet menampilkan hasil beberapa tes berdampingan, bukan hanya tes terakhir. */
class RiwayatLaporanTest extends TestCase
{
    use RefreshDatabase;

    private Athlete $atlet;

    /** @var list<TestSession> */
    private array $sesi = [];

    private TestItem $lompat;

    protected function setUp(): void
    {
        parent::setUp();

        $this->atlet = Athlete::factory()->create(['gender' => 'L']);
        $this->lompat = TestItem::factory()->create(['name' => 'Lompat uji', 'unit' => 'cm', 'biomotor' => 'Leg Power',
            'higher_is_better' => true, 'target_l' => 50, 'target_p' => 50, 'order' => 1]);
        $lari = TestItem::factory()->create(['name' => 'Lari uji', 'unit' => 'detik', 'biomotor' => 'Speed',
            'higher_is_better' => false, 'target_l' => 3, 'target_p' => 3, 'order' => 2]);
        TestItem::factory()->create(['name' => 'Tes kosong', 'biomotor' => 'Balance', 'order' => 3]);

        foreach ([1 => 20, 2 => 25, 3 => 30, 4 => 40, 5 => 45] as $n => $nilai) {
            $this->sesi[$n] = TestSession::factory()->create(['test_date' => "2026-0{$n}-10", 'label' => "Tes ke {$n}", 'sport' => $this->atlet->sport]);
            $this->isi($this->sesi[$n], $this->atlet, $this->lompat, $nilai);
        }
        $this->isi($this->sesi[5], $this->atlet, $lari, 6);
    }

    private function isi(TestSession $s, Athlete $a, TestItem $i, float $nilai): void
    {
        TestResult::query()->create(['test_session_id' => $s->id, 'athlete_id' => $a->id, 'test_item_id' => $i->id,
            'side' => '', 'inputs' => ['value' => $nilai], 'value' => $nilai]);
    }

    public function test_riwayat_memuat_empat_tes_terakhir_beserta_persennya(): void
    {
        $riwayat = LaporanAtlet::buat($this->atlet, true)['tes']['riwayat'];

        $this->assertSame(array_map(fn (int $n) => $this->sesi[$n]->id, [2, 3, 4, 5]), array_column($riwayat['sesi'], 'id'));
        $lompat = $riwayat['nilai'][$this->lompat->id.'|'];
        $this->assertSame([50.0, 60.0, 80.0, 90.0], array_values(array_column($lompat, 'persen')));
        $this->assertSame(['merah', 'merah', 'kuning', 'hijau'], array_values(array_column($lompat, 'warna')));
    }

    public function test_memilih_tes_lama_tidak_menampilkan_tes_sesudahnya(): void
    {
        $this->actingAs(User::factory()->role(Role::PelatihFisik)->create())
            ->get("/atlet/{$this->atlet->id}/laporan?sesi={$this->sesi[2]->id}")
            ->assertOk()
            ->assertSee('40%')           // tes 1: 20 dari 50
            ->assertSee('50%')           // tes 2: 25 dari 50
            ->assertDontSee('80%');      // tes 4 belum terjadi
    }

    public function test_hasil_atlet_lain_tidak_masuk_riwayat(): void
    {
        $lain = Athlete::factory()->create(['gender' => 'L', 'sport' => $this->atlet->sport]);
        $sesi = TestSession::factory()->create(['test_date' => '2026-05-09', 'label' => 'Tes lain', 'sport' => $this->atlet->sport]);
        $this->isi($sesi, $lain, $this->lompat, 48.5);

        $this->actingAs(User::factory()->forAthlete($this->atlet)->create())
            ->get("/atlet/{$this->atlet->id}/laporan")
            ->assertOk()
            ->assertDontSee('48,5')
            ->assertDontSee('97%');
    }

    public function test_ringkasan_di_atas_dan_tes_kosong_disebut_terpisah(): void
    {
        $this->actingAs(User::factory()->forAthlete($this->atlet)->create())
            ->get("/atlet/{$this->atlet->id}/laporan")
            ->assertOk()
            ->assertSeeInOrder(['Paling dekat target', 'Lompat uji', '90%', 'Paling perlu dikejar', 'Lari uji', '50%', 'Item test fisik'])
            ->assertSee('Belum dites: Tes kosong.');
    }
}
