<?php

namespace Tests\Feature\Athletes;

use App\Enums\Role;
use App\Models\Athlete;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AthleteAccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_pelatih_fisik_membuat_akun_untuk_atlet(): void
    {
        $pelatih = User::factory()->role(Role::PelatihFisik)->create();
        $atlet = Athlete::factory()->create(['code' => 'A05']);

        $this->actingAs($pelatih)->post("/atlet/{$atlet->id}/akun", [
            'email' => 'a05@pplm.test',
        ])->assertRedirect("/atlet/{$atlet->id}");

        $this->assertDatabaseHas('users', [
            'email' => 'a05@pplm.test',
            'name' => 'A05',
            'role' => Role::Atlet->value,
            'athlete_id' => $atlet->id,
            'must_change_password' => true,
        ]);
    }

    public function test_satu_atlet_hanya_boleh_punya_satu_akun(): void
    {
        $pelatih = User::factory()->role(Role::PelatihFisik)->create();
        $atlet = Athlete::factory()->create();
        User::factory()->forAthlete($atlet)->create();

        $this->actingAs($pelatih)->post("/atlet/{$atlet->id}/akun", [
            'email' => 'kedua@pplm.test',
        ])->assertSessionHasErrors('email');

        $this->assertDatabaseMissing('users', ['email' => 'kedua@pplm.test']);
    }

    public function test_peran_lain_tidak_boleh_membuat_akun_atlet(): void
    {
        // CB-1
        $atlet = Athlete::factory()->create();

        foreach ([Role::PelatihTeknik, Role::Manajemen, Role::Atlet] as $role) {
            $user = User::factory()->role($role)->create();

            $this->actingAs($user)
                ->post("/atlet/{$atlet->id}/akun", ['email' => "tolak-{$role->value}@pplm.test"])
                ->assertStatus(403);
        }

        $this->assertDatabaseMissing('users', ['email' => 'tolak-manajemen@pplm.test']);
    }

    public function test_akun_atlet_terhubung_ke_satu_atlet(): void
    {
        $atlet = Athlete::factory()->create(['code' => 'A03']);
        $user = User::factory()->forAthlete($atlet)->create();

        $this->assertTrue($user->athlete->is($atlet));
        $this->assertSame('A03', $user->name);
        $this->assertSame(Role::Atlet, $user->role);
    }

    public function test_persetujuan_wali_hanya_wajib_untuk_atlet_di_bawah_18(): void
    {
        // CB-7
        $dewasa = Athlete::factory()->create(['birth_date' => now()->subYears(20)->toDateString()]);
        $remaja = Athlete::factory()->create(['birth_date' => now()->subYears(16)->toDateString()]);

        $this->assertFalse($dewasa->requiresGuardianConsent());
        $this->assertTrue($remaja->requiresGuardianConsent());
    }
}
