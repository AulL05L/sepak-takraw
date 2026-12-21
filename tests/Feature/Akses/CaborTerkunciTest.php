<?php

namespace Tests\Feature\Akses;

use App\Enums\Role;
use App\Models\Athlete;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Pelatih terkunci pada cabor akunnya. Pilihan cabor di sidebar hanya untuk
 * Pengelola (dan Manajemen), bukan untuk pelatih.
 */
class CaborTerkunciTest extends TestCase
{
    use RefreshDatabase;

    /** Tes ini memeriksa pembatasan, jadi sakelar KUNCI_CABOR_PELATIH dinyalakan. */
    protected function setUp(): void
    {
        parent::setUp();
        config(['app.kunci_cabor_pelatih' => true]);
    }

    private function atlet(string $kode, string $cabor): Athlete
    {
        return Athlete::factory()->create(['code' => $kode, 'sport' => $cabor]);
    }

    public function test_pelatih_membaca_cabor_akunnya_walau_sesi_lain(): void
    {
        $this->atlet('TKD01', 'taekwondo');
        $this->atlet('PNH01', 'panahan');
        $pelatih = User::factory()->role(Role::PelatihFisik)->cabor('taekwondo')->create();

        $this->actingAs($pelatih)->withSession(['cabor_aktif' => 'panahan'])->get('/atlet')
            ->assertOk()->assertSee('TKD01')->assertDontSee('PNH01');
    }

    public function test_pelatih_tidak_bisa_ganti_cabor(): void
    {
        $pelatih = User::factory()->role(Role::PelatihTeknik)->cabor('taekwondo')->create();

        $this->actingAs($pelatih)->post('/cabor-aktif', ['cabor' => 'panahan'])->assertForbidden();
    }

    public function test_sidebar_pelatih_tanpa_pilihan(): void
    {
        $pelatih = User::factory()->role(Role::PelatihFisik)->cabor('taekwondo')->create();

        $this->actingAs($pelatih)->get('/dasbor')
            ->assertOk()->assertDontSee('id="cabor-aktif"', false)->assertSee('Taekwondo');
    }

    public function test_ganti_cabor_akun_langsung_berlaku(): void
    {
        $this->atlet('TKD01', 'taekwondo');
        $this->atlet('PNH01', 'panahan');
        $pelatih = User::factory()->role(Role::PelatihFisik)->cabor('taekwondo')->create();

        $this->actingAs($pelatih)->get('/atlet')->assertSee('TKD01');

        $pelatih->sport = 'panahan';
        $pelatih->save();

        $this->actingAs($pelatih->fresh())->get('/atlet')->assertSee('PNH01')->assertDontSee('TKD01');
    }

    public function test_pengelola_tetap_bisa_memilih_semua_cabor(): void
    {
        $this->atlet('TKD01', 'taekwondo');
        $this->atlet('PNH01', 'panahan');
        $pengelola = User::factory()->role(Role::Pengelola)->create();

        $this->actingAs($pengelola)->get('/dasbor')->assertSee('id="cabor-aktif"', false);
        $this->actingAs($pengelola)->post('/cabor-aktif', ['cabor' => 'semua'])->assertRedirect();
        $this->actingAs($pengelola)->get('/atlet')->assertSee('TKD01')->assertSee('PNH01');
    }

    public function test_pengelola_semua_cabor_diminta_pilih_saat_membuat(): void
    {
        $pengelola = User::factory()->role(Role::Pengelola)->create();

        $this->actingAs($pengelola)->post('/cabor-aktif', ['cabor' => 'semua']);

        foreach (['/latihan/create', '/tes/create', '/atlet/create'] as $url) {
            $this->actingAs($pengelola)->get($url)->assertOk()->assertViewIs('dasbor.pilih-cabor');
        }
    }
}
