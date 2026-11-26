<?php

namespace Tests\Feature\Athletes;

use App\Enums\Role;
use App\Models\Athlete;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AthleteValidationTest extends TestCase
{
    use RefreshDatabase;

    public function test_peran_tak_berhak_dapat_403_walau_datanya_tidak_valid(): void
    {
        // Validasi FormRequest berjalan sebelum badan controller. Peran yang
        // tidak berhak harus tetap 403, bukan 422 yang membocorkan aturan validasi.
        $user = User::factory()->role(Role::PelatihTeknik)->create();

        $this->actingAs($user)
            ->post('/atlet', ['code' => 'bukan-kode', 'height_cm' => 9999])
            ->assertStatus(403);
    }

    public function test_kode_wajib_berformat_kode_bukan_nama(): void
    {
        // CB-6
        $user = User::factory()->role(Role::PelatihFisik)->create();

        $this->actingAs($user)
            ->post('/atlet', ['code' => 'Budi Santoso'])
            ->assertSessionHasErrors('code');

        $this->assertDatabaseCount('athletes', 0);
    }

    public function test_kode_tidak_boleh_kembar(): void
    {
        Athlete::factory()->create(['code' => 'A01']);
        $user = User::factory()->role(Role::PelatihFisik)->create();

        $this->actingAs($user)
            ->post('/atlet', ['code' => 'A01'])
            ->assertSessionHasErrors('code');

        $this->assertDatabaseCount('athletes', 1);
    }

    public function test_posisi_dan_gender_dibatasi_daftar_yang_sah(): void
    {
        $user = User::factory()->role(Role::PelatihFisik)->create();

        $this->actingAs($user)
            ->post('/atlet', ['code' => 'A30', 'position' => 'libero', 'gender' => 'X'])
            ->assertSessionHasErrors(['position', 'gender']);
    }

    public function test_ubah_atlet_boleh_memakai_kodenya_sendiri(): void
    {
        $user = User::factory()->role(Role::PelatihFisik)->create();
        $atlet = Athlete::factory()->create(['code' => 'A08', 'height_cm' => 170]);

        $this->actingAs($user)
            ->put("/atlet/{$atlet->id}", ['code' => 'A08', 'height_cm' => 175])
            ->assertRedirect("/atlet/{$atlet->id}");

        $this->assertSame(175, $atlet->refresh()->height_cm);
    }
}
