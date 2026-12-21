<?php

namespace Tests\Feature\Akses;

use App\Enums\CalcType;
use App\Enums\Role;
use App\Models\Athlete;
use App\Models\Competition;
use App\Models\TestItem;
use App\Models\TrainingPhase;
use App\Models\TrainingSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Pelatih ditolak membuka atau mengubah satu data milik cabor lain, walau
 * lewat alamat langsung. Pelatih di sini: taekwondo. Data: panahan.
 */
class PemeriksaanCaborTest extends TestCase
{
    use RefreshDatabase;

    /** Tes ini memeriksa pembatasan, jadi sakelar KUNCI_CABOR_PELATIH dinyalakan. */
    protected function setUp(): void
    {
        parent::setUp();
        config(['app.kunci_cabor_pelatih' => true]);
    }

    private function pelatih(Role $peran = Role::PelatihFisik): User
    {
        return User::factory()->role($peran)->cabor('taekwondo')->create();
    }

    public function test_atlet_cabor_lain_ditolak(): void
    {
        $pelatih = $this->pelatih();
        $a = Athlete::factory()->create(['code' => 'A50', 'sport' => 'panahan']);

        foreach (['/atlet/'.$a->id, "/atlet/{$a->id}/detail", "/atlet/{$a->id}/edit", "/atlet/{$a->id}/laporan",
            "/atlet/{$a->id}/laporan/kesiapan", "/readiness/atlet/{$a->id}", "/api/readiness/atlet/{$a->id}/series"] as $url) {
            $this->actingAs($pelatih)->get($url)->assertForbidden();
        }

        $this->actingAs($pelatih)->put("/atlet/{$a->id}", ['code' => 'A50', 'gender' => 'L', 'sport' => 'panahan'])->assertForbidden();
        $this->actingAs($pelatih)->delete("/atlet/{$a->id}")->assertForbidden();
        $this->actingAs($pelatih)->post("/atlet/{$a->id}/akun", ['email' => 'x@pplm.test'])->assertForbidden();
        $this->actingAs($pelatih)->post("/readiness/atlet/{$a->id}", [])->assertForbidden();
        $this->actingAs($pelatih)->post("/dasbor/pemulihan/keputusan/{$a->id}", ['keputusan' => 'diikuti'])->assertForbidden();

        $this->assertTrue($a->fresh()->is_active);
        $this->assertSame(0, User::query()->where('athlete_id', $a->id)->count());
    }

    public function test_atlet_cabor_sendiri_tetap_terbuka(): void
    {
        $pelatih = $this->pelatih();
        $a = Athlete::factory()->create(['code' => 'A51', 'sport' => 'taekwondo']);

        $this->actingAs($pelatih)->get("/atlet/{$a->id}/detail")->assertOk();
    }

    public function test_atlet_baru_selalu_cabor_pelatih(): void
    {
        $pelatih = $this->pelatih();

        $this->actingAs($pelatih)->post('/atlet', [
            'code' => 'A91', 'gender' => 'L', 'sport' => 'panahan',
        ])->assertRedirect('/atlet');

        $this->assertSame('taekwondo', Athlete::query()->where('code', 'A91')->value('sport'));
    }

    public function test_ubah_atlet_tidak_bisa_memindah_ke_cabor_lain(): void
    {
        $pelatih = $this->pelatih();
        $a = Athlete::factory()->create(['code' => 'A92', 'sport' => 'taekwondo', 'gender' => 'L']);

        $this->actingAs($pelatih)->put("/atlet/{$a->id}", ['code' => 'A92', 'gender' => 'L', 'sport' => 'panahan']);

        $this->assertSame('taekwondo', $a->fresh()->sport);
    }

    public function test_sesi_latihan_cabor_lain_ditolak(): void
    {
        $pelatih = $this->pelatih();
        $sesi = TrainingSession::factory()->create(['sport' => 'panahan']);

        $this->actingAs($pelatih)->get("/latihan/{$sesi->id}")->assertForbidden();
        $this->actingAs($pelatih)->get("/latihan/{$sesi->id}/edit")->assertForbidden();
        $this->actingAs($pelatih)->put("/latihan/{$sesi->id}", [])->assertForbidden();
    }

    public function test_daftar_sesi_latihan_hanya_cabor_pelatih(): void
    {
        TrainingSession::factory()->create(['sport' => 'panahan', 'label' => 'Latihan Panahan Rahasia']);
        TrainingSession::factory()->create(['sport' => 'taekwondo', 'label' => 'Latihan Taekwondo Pagi']);

        $this->actingAs($this->pelatih())->get('/latihan')
            ->assertOk()->assertSee('Latihan Taekwondo Pagi')->assertDontSee('Latihan Panahan Rahasia');
    }

    public function test_fase_dan_pertandingan_cabor_lain_ditolak(): void
    {
        $pelatih = $this->pelatih();
        $fase = TrainingPhase::query()->create(['sport' => 'panahan', 'phase' => 'persiapan_umum', 'start_date' => '2027-01-01', 'end_date' => '2027-01-31']);
        $tanding = Competition::query()->create(['sport' => 'panahan', 'match_date' => '2027-02-01', 'name' => 'Kejurnas']);

        $this->actingAs($pelatih)->get("/periodisasi/fase/{$fase->id}")->assertForbidden();
        $this->actingAs($pelatih)->delete("/periodisasi/fase/{$fase->id}")->assertForbidden();
        $this->actingAs($pelatih)->delete("/periodisasi/pertandingan/{$tanding->id}")->assertForbidden();
        $this->assertNotNull($fase->fresh());
        $this->assertNotNull($tanding->fresh());

        $this->actingAs($pelatih)->post('/periodisasi/fase', [
            'sport' => 'panahan', 'phase' => 'persiapan_umum', 'start_date' => '2027-03-01', 'end_date' => '2027-03-31',
        ])->assertRedirect();
        $this->assertSame('taekwondo', TrainingPhase::query()->whereDate('start_date', '2027-03-01')->value('sport'));

        $this->actingAs($pelatih)->post('/periodisasi/pertandingan', [
            'sport' => 'panahan', 'match_date' => '2027-04-01', 'name' => 'Porprov',
        ])->assertRedirect();
        $this->assertSame('taekwondo', Competition::query()->where('name', 'Porprov')->value('sport'));
    }

    public function test_target_kekuatan_item_cabor_lain_atau_umum_tidak_diubah_pelatih(): void
    {
        $pelatih = $this->pelatih();
        $panahan = TestItem::factory()->create(['calc_type' => CalcType::Epley, 'sport' => 'panahan', 'target_l' => 50]);
        $umum = TestItem::factory()->create(['calc_type' => CalcType::Epley, 'sport' => null, 'target_l' => 50]);
        $sendiri = TestItem::factory()->create(['calc_type' => CalcType::Epley, 'sport' => 'taekwondo', 'target_l' => 50]);

        $kirim = fn (User $u) => $this->actingAs($u)->put('/dasbor/kekuatan/target', ['target' => [
            $panahan->id => ['l' => 99], $umum->id => ['l' => 99], $sendiri->id => ['l' => 99],
        ]]);

        $kirim($pelatih);
        $this->assertEquals(50, $panahan->fresh()->target_l);
        $this->assertEquals(50, $umum->fresh()->target_l);
        $this->assertEquals(99, $sendiri->fresh()->target_l);

        $kirim(User::factory()->role(Role::Pengelola)->create());
        $this->assertEquals(99, $panahan->fresh()->target_l);
        $this->assertEquals(99, $umum->fresh()->target_l);
    }

    public function test_pelatih_teknik_juga_dibatasi(): void
    {
        $teknik = $this->pelatih(Role::PelatihTeknik);
        $a = Athlete::factory()->create(['sport' => 'panahan']);

        $this->actingAs($teknik)->get("/atlet/{$a->id}/detail")->assertForbidden();
    }
}
