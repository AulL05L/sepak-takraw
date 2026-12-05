<?php

namespace Tests\Feature\Auth;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class MustChangePasswordTest extends TestCase
{
    use RefreshDatabase;

    public function test_akun_baru_dipaksa_ganti_sandi_sebelum_membuka_halaman_lain(): void
    {
        // CB-5
        $user = User::factory()->role(Role::PelatihFisik)->create([
            'must_change_password' => true,
        ]);

        $this->actingAs($user)->get('/atlet')->assertRedirect('/ganti-sandi');
    }

    public function test_setelah_ganti_sandi_akses_normal_kembali(): void
    {
        $user = User::factory()->role(Role::PelatihFisik)->create([
            'must_change_password' => true,
        ]);

        $this->actingAs($user)->put('/ganti-sandi', [
            'current_password' => 'rahasia-uji',
            'password' => 'sandi-baru-yang-panjang',
            'password_confirmation' => 'sandi-baru-yang-panjang',
        ])->assertRedirect('/dasbor');

        $user->refresh();

        $this->assertFalse($user->must_change_password);
        $this->assertTrue(Hash::check('sandi-baru-yang-panjang', $user->password));

        $this->actingAs($user)->get('/atlet')->assertOk();
    }

    public function test_sandi_baru_tidak_boleh_sama_dengan_sandi_lama(): void
    {
        $user = User::factory()->role(Role::PelatihFisik)->create([
            'must_change_password' => true,
        ]);

        $this->actingAs($user)->put('/ganti-sandi', [
            'current_password' => 'rahasia-uji',
            'password' => 'rahasia-uji',
            'password_confirmation' => 'rahasia-uji',
        ])->assertSessionHasErrors('password');

        $this->assertTrue($user->refresh()->must_change_password);
    }

    public function test_halaman_ganti_sandi_boleh_dibuka_walau_wajib_ganti(): void
    {
        $user = User::factory()->role(Role::Atlet)->create([
            'must_change_password' => true,
        ]);

        $this->actingAs($user)->get('/ganti-sandi')->assertOk();
    }
}
