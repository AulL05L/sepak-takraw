<?php

namespace Tests\Feature\Akses;

use App\Enums\Role;
use App\Models\Athlete;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Sakelar KUNCI_CABOR_PELATIH (config app.kunci_cabor_pelatih). Selama uji coba
 * mati (keputusan Aulia, 20 Desember 2026): pelatih memilih cabor dari sidebar
 * dan membuka data cabor mana pun, seperti sebelum akses per cabor. Bila
 * dinyalakan, pelatih terkunci pada cabor akunnya.
 */
class SakelarKunciCaborTest extends TestCase
{
    use RefreshDatabase;

    public function test_bawaannya_mati(): void
    {
        $this->assertFalse(config('app.kunci_cabor_pelatih'));
    }

    public function test_sakelar_mati_pelatih_memilih_cabor_dan_membuka_cabor_lain(): void
    {
        config(['app.kunci_cabor_pelatih' => false]);
        $pelatih = User::factory()->role(Role::PelatihFisik)->cabor('taekwondo')->create();
        $a = Athlete::factory()->create(['code' => 'A70', 'sport' => 'panahan']);

        $this->actingAs($pelatih)->get('/dasbor')->assertOk()->assertSee('id="cabor-aktif"', false);
        $this->actingAs($pelatih)->post('/cabor-aktif', ['cabor' => 'panahan'])->assertRedirect();
        $this->actingAs($pelatih)->get('/atlet')->assertSee('A70');
        $this->actingAs($pelatih)->get("/atlet/{$a->id}/detail")->assertOk();
    }

    public function test_sakelar_mati_pelatih_tanpa_cabor_tetap_bekerja(): void
    {
        config(['app.kunci_cabor_pelatih' => false]);
        $pelatih = User::factory()->role(Role::PelatihFisik)->cabor(null)->create();
        $a = Athlete::factory()->create(['code' => 'A71']);

        $this->actingAs($pelatih)->get('/atlet')->assertOk()->assertSee('A71');
        $this->actingAs($pelatih)->get("/atlet/{$a->id}/detail")->assertOk();
    }

    public function test_sakelar_nyala_pelatih_terkunci(): void
    {
        config(['app.kunci_cabor_pelatih' => true]);
        $pelatih = User::factory()->role(Role::PelatihFisik)->cabor('taekwondo')->create();
        $a = Athlete::factory()->create(['code' => 'A72', 'sport' => 'panahan']);

        $this->actingAs($pelatih)->get('/dasbor')->assertDontSee('id="cabor-aktif"', false);
        $this->actingAs($pelatih)->post('/cabor-aktif', ['cabor' => 'panahan'])->assertForbidden();
        $this->actingAs($pelatih)->get("/atlet/{$a->id}/detail")->assertForbidden();
    }
}
