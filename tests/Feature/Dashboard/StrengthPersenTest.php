<?php

namespace Tests\Feature\Dashboard;

use App\Enums\CalcType;
use App\Enums\Role;
use App\Models\Athlete;
use App\Models\TestItem;
use App\Models\TestResult;
use App\Models\TestSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Kekuatan, mode % Performance: 1RM dibanding target kg pelatih, dengan
 * warna ambang yang sama dengan Ringkasan tim, plus formulir target.
 */
class StrengthPersenTest extends TestCase
{
    use RefreshDatabase;

    private TestItem $squat;

    private TestItem $lompat;

    private TestSession $sesi;

    protected function setUp(): void
    {
        parent::setUp();

        $this->squat = TestItem::factory()->create([
            'biomotor' => 'Strength', 'name' => '1RM Squat', 'unit' => 'kg', 'calc_type' => CalcType::Epley,
            'higher_is_better' => true, 'target_l' => null, 'target_p' => null,
        ]);
        // Item non-1RM: targetnya tidak boleh tersentuh formulir kekuatan.
        $this->lompat = TestItem::factory()->create(['name' => 'Vertical jump', 'unit' => 'cm', 'target_l' => 60, 'target_p' => 50]);
        $this->sesi = TestSession::factory()->create(['test_date' => '2026-11-23', 'label' => 'Tes 5']);
    }

    private function hasil(string $kode, string $gender, float $nilai): void
    {
        $a = Athlete::factory()->create(['code' => $kode, 'gender' => $gender, 'position' => 'smash']);
        TestResult::factory()->create([
            'test_session_id' => $this->sesi->id, 'athlete_id' => $a->id,
            'test_item_id' => $this->squat->id, 'side' => '', 'value' => $nilai,
        ]);
    }

    private function pelatih(Role $peran = Role::PelatihFisik): User
    {
        return User::factory()->role($peran)->create();
    }

    public function test_tanpa_target_formulir_terbuka_dan_menyebut_belum_ada_target(): void
    {
        $this->hasil('A01', 'L', 80);

        $this->actingAs($this->pelatih())->get('/dasbor/kekuatan?tampilkan=persen')->assertOk()
            ->assertSee('Atur target 1RM (kg) · belum ada target');

        // Tanpa target, formulirnya terbuka sejak awal di tab 1RM.
        $isi = $this->actingAs($this->pelatih())->get('/dasbor/kekuatan')->getContent();
        preg_match('/<details[^>]*id="atur-target"[^>]*>/', $isi, $m);
        $this->assertNotEmpty($m, 'Formulir target tidak ditemukan.');
        $this->assertStringContainsString(' open', $m[0]);
    }

    public function test_persen_dan_warna_1rm_dibaca_di_ringkasan_tim(): void
    {
        $this->squat->forceFill(['target_l' => 100, 'target_p' => 80])->save();
        $this->hasil('A01', 'L', 95);   // 95%  hijau
        $this->hasil('A02', 'L', 80);   // 80%  kuning
        $this->hasil('A09', 'P', 56);   // 70%  merah (target putri 80)

        $respons = $this->actingAs($this->pelatih())->get('/dasbor/ringkasan-tim')->assertOk();
        $kunci = collect($respons->viewData('kolom'))->firstWhere('nama', '1RM Squat')['kunci'];
        $sel = collect($respons->viewData('baris'))->mapWithKeys(fn ($b) => [$b['atlet']->code => $b['sel'][$kunci]]);

        $this->assertSame([95.0, 'hijau'], [$sel['A01']['persen'], $sel['A01']['warna']]);
        $this->assertSame([80.0, 'kuning'], [$sel['A02']['persen'], $sel['A02']['warna']]);
        $this->assertSame([70.0, 'merah'], [$sel['A09']['persen'], $sel['A09']['warna']]);

        // Halaman Kekuatan tidak mengulang persen ini.
        $this->actingAs($this->pelatih())->get('/dasbor/kekuatan')->assertOk()->assertDontSee('95,0%');
    }

    public function test_pelatih_fisik_menyimpan_target_hanya_untuk_item_1rm(): void
    {
        // Item umum (tanpa cabor) diubah Pengelola sejak akses per cabor (20 Desember 2026).
        $this->actingAs($this->pelatih(Role::Pengelola))->put('/dasbor/kekuatan/target', ['target' => [
            $this->squat->id => ['l' => '120', 'p' => '90'],
            $this->lompat->id => ['l' => '1', 'p' => '1'],
        ]])->assertRedirect(route('dasbor.kekuatan').'#atur-target');

        $this->assertSame([120.0, 90.0], [(float) $this->squat->fresh()->target_l, (float) $this->squat->fresh()->target_p]);
        // Target Excel item lain tetap.
        $this->assertSame(60.0, (float) $this->lompat->fresh()->target_l);
        $this->assertDatabaseHas('audit_logs', ['action' => 'kekuatan.target_diubah']);
    }

    public function test_target_dikosongkan_kembali_ke_belum_ada_target(): void
    {
        $this->squat->forceFill(['target_l' => 100, 'target_p' => 80])->save();

        $this->actingAs($this->pelatih(Role::Pengelola))->put('/dasbor/kekuatan/target', ['target' => [
            $this->squat->id => ['l' => '', 'p' => ''],
        ]]);

        $this->assertNull($this->squat->fresh()->target_l);
        $this->assertNull($this->squat->fresh()->target_p);
    }

    public function test_target_tidak_sah_ditolak(): void
    {
        $this->actingAs($this->pelatih())->from('/dasbor/kekuatan')
            ->put('/dasbor/kekuatan/target', ['target' => [$this->squat->id => ['l' => 'abc']]])
            ->assertSessionHasErrors();

        $this->assertNull($this->squat->fresh()->target_l);
    }

    public function test_pelatih_teknik_tidak_bisa_mengubah_target_dan_tidak_melihat_formulir(): void
    {
        $teknik = $this->pelatih(Role::PelatihTeknik);
        $this->hasil('A01', 'L', 80);

        $this->actingAs($teknik)->put('/dasbor/kekuatan/target', ['target' => [$this->squat->id => ['l' => '100']]])
            ->assertForbidden();
        $this->actingAs($teknik)->get('/dasbor/kekuatan')->assertOk()->assertDontSee('Atur target 1RM');
        $this->actingAs($this->pelatih())->get('/dasbor/kekuatan')->assertSee('Atur target 1RM');
    }

    public function test_target_1rm_ikut_menjadi_kolom_ringkasan_tim(): void
    {
        $this->squat->forceFill(['target_l' => 100, 'target_p' => 100])->save();
        $this->hasil('A01', 'L', 90);

        $kolom = $this->actingAs($this->pelatih())->get('/dasbor/ringkasan-tim')->assertOk()->viewData('kolom');

        $this->assertContains('1RM Squat', array_column($kolom, 'nama'));
    }
}
