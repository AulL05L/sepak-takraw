<?php

namespace Tests\Feature\Auth;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Selama uji coba peran manajemen disembunyikan (PERAN_MANAJEMEN=false):
 * tidak bisa masuk, sesi lamanya dikeluarkan, dan halaman depan tidak
 * menyebutnya. Peran lain tidak terpengaruh.
 */
class PeranManajemenTersembunyiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.peran_manajemen' => false]);
    }

    public function test_peran_tersedia_tidak_memuat_manajemen(): void
    {
        $this->assertNotContains(Role::Manajemen, Role::tersedia());
        $this->assertContains(Role::PelatihFisik, Role::tersedia());
        $this->assertFalse(Role::Manajemen->aktif());
    }

    public function test_akun_manajemen_tidak_bisa_masuk(): void
    {
        $user = User::factory()->create(['role' => Role::Manajemen, 'password' => 'sandi-rahasia-1']);

        $this->from('/login')->post('/login', ['email' => $user->email, 'password' => 'sandi-rahasia-1'])
            ->assertRedirect('/login')
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_sesi_manajemen_yang_sudah_masuk_dikeluarkan(): void
    {
        $user = User::factory()->create(['role' => Role::Manajemen]);

        $this->actingAs($user)->get('/ringkasan')->assertRedirect('/login');

        $this->assertGuest();
    }

    public function test_pelatih_fisik_tetap_bisa_masuk(): void
    {
        $user = User::factory()->create(['role' => Role::PelatihFisik, 'password' => 'sandi-rahasia-1']);

        $this->post('/login', ['email' => $user->email, 'password' => 'sandi-rahasia-1']);

        $this->assertAuthenticatedAs($user);
    }

    public function test_halaman_depan_tidak_menyebut_manajemen(): void
    {
        $this->get('/')->assertOk()->assertDontSee('Manajemen');
    }

    public function test_dinyalakan_lagi_manajemen_bisa_masuk(): void
    {
        config(['app.peran_manajemen' => true]);
        $user = User::factory()->create(['role' => Role::Manajemen, 'password' => 'sandi-rahasia-1']);

        $this->post('/login', ['email' => $user->email, 'password' => 'sandi-rahasia-1']);

        $this->assertAuthenticatedAs($user);
    }
}
