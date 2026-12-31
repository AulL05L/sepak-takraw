<?php

namespace Tests\Feature\Laporan;

use App\Enums\Role;
use App\Models\Athlete;
use App\Models\TestItem;
use App\Models\TestResult;
use App\Models\TestSession;
use App\Models\User;
use App\Support\Laporan\LaporanTim;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Visual ringkas di halaman pertama laporan tim: radar, sebaran atlet, dan perubahan. */
class VisualLaporanTimTest extends TestCase
{
    use RefreshDatabase;

    private User $pelatih;

    /** @var array<string, Athlete> */
    private array $atlet = [];

    private TestSession $lama;

    private TestSession $baru;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pelatih = User::factory()->role(Role::PelatihFisik)->create();

        $item = [];
        foreach (['Leg Power', 'Speed', 'Balance'] as $n => $k) {
            $item[$k] = TestItem::factory()->create(['name' => "Uji {$k}", 'unit' => 'cm', 'biomotor' => $k,
                'higher_is_better' => true, 'target_l' => 100, 'target_p' => 100, 'order' => $n + 1]);
        }
        foreach (['A01', 'A02', 'A03'] as $kode) {
            $this->atlet[$kode] = Athlete::factory()->create(['code' => $kode, 'name' => null, 'gender' => 'L', 'is_active' => true]);
        }
        $cabor = $this->atlet['A01']->sport;
        $this->lama = TestSession::factory()->create(['test_date' => '2026-01-10', 'label' => 'Tes lama', 'sport' => $cabor]);
        $this->baru = TestSession::factory()->create(['test_date' => '2026-03-10', 'label' => 'Tes baru', 'sport' => $cabor]);

        // A03 tidak ikut tes lama: tidak boleh ikut dihitung sebagai perubahan.
        $this->isi($this->lama, $item['Leg Power'], ['A01' => 70, 'A02' => 90]);
        $this->isi($this->baru, $item['Leg Power'], ['A01' => 80, 'A02' => 95, 'A03' => 20]);
        $this->isi($this->baru, $item['Speed'], ['A01' => 92, 'A02' => 96, 'A03' => 91]);
        $this->isi($this->baru, $item['Balance'], ['A01' => 60, 'A02' => 65]);
    }

    /** @param array<string, int> $nilai */
    private function isi(TestSession $s, TestItem $i, array $nilai): void
    {
        foreach ($nilai as $kode => $v) {
            TestResult::query()->create(['test_session_id' => $s->id, 'athlete_id' => $this->atlet[$kode]->id, 'test_item_id' => $i->id,
                'side' => '', 'inputs' => ['value' => $v], 'value' => $v]);
        }
    }

    public function test_sebaran_menghitung_atlet_per_warna(): void
    {
        $l = LaporanTim::buat($this->pelatih);

        $this->assertSame(['hijau' => 1, 'kuning' => 1, 'merah' => 1], $l['sebaran']['Leg Power']);
        $this->assertSame(['hijau' => 0, 'kuning' => 0, 'merah' => 2], $l['sebaran']['Balance']);
    }

    public function test_perubahan_hanya_dari_atlet_yang_ikut_kedua_tes(): void
    {
        $ubah = LaporanTim::buat($this->pelatih)['perubahan'];

        $this->assertSame($this->lama->id, $ubah['sesi']->id);
        $this->assertEqualsWithDelta(7.5, $ubah['komponen']['Leg Power'], 0.001);   // +10 dan +5
        $this->assertArrayNotHasKey('Speed', $ubah['komponen']);
        $this->assertEqualsWithDelta(10.0, $ubah['atlet'][$this->atlet['A01']->id], 0.001);
        $this->assertArrayNotHasKey($this->atlet['A03']->id, $ubah['atlet']);
    }

    public function test_tes_pertama_tidak_punya_perubahan(): void
    {
        $this->actingAs($this->pelatih)->get('/laporan?sesi='.$this->lama->id)
            ->assertOk()
            ->assertDontSee('Paling berubah');
    }

    public function test_atlet_dengan_satu_tes_dan_yang_belum_dites_disebut_jelas(): void
    {
        Athlete::factory()->create(['code' => 'A09', 'name' => null, 'is_active' => true, 'sport' => $this->atlet['A01']->sport]);
        TestResult::query()->where('athlete_id', $this->atlet['A02']->id)->where('test_session_id', $this->baru->id)
            ->whereRelation('testItem', 'biomotor', '!=', 'Balance')->delete();

        $this->actingAs($this->pelatih)->get('/laporan')
            ->assertOk()
            ->assertSee('baru 1 tes: Uji Balance 65%')
            ->assertSee('Belum diukur: A01, A02, A03, A09.');
    }

    public function test_halaman_memuat_radar_sebaran_dan_daftar_atlet(): void
    {
        $this->actingAs($this->pelatih)->get('/laporan')
            ->assertOk()
            ->assertSee('data-radar', false)
            ->assertSeeInOrder(['Kekuatan dan kelemahan tim', 'Berapa atlet yang tertinggal', 'Paling jauh dari target', 'A03', 'Paling berubah sejak Tes lama', 'A01']);
    }

    public function test_sesi_tanpa_persen_tidak_disebut_cabor_tanpa_target(): void
    {
        $rm = TestItem::factory()->create(['name' => '1RM Uji', 'unit' => 'kg', 'biomotor' => 'Strength', 'target_l' => null, 'target_p' => null]);
        $sesi = TestSession::factory()->create(['test_date' => '2026-04-10', 'label' => 'Tes 1RM', 'sport' => $this->atlet['A01']->sport]);
        $this->isi($sesi, $rm, ['A01' => 80]);

        $this->actingAs($this->pelatih)->get('/laporan?sesi='.$sesi->id)
            ->assertOk()
            ->assertDontSee('belum punya target')
            ->assertSee('belum ada hasil yang bisa dibandingkan')
            ->assertSee('Kekuatan maksimal 1RM');
    }
}
