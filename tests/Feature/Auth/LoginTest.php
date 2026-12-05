<?php

namespace Tests\Feature\Auth;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_halaman_login_bisa_dibuka_tamu(): void
    {
        $this->get('/login')->assertOk()->assertSee('Masuk');
    }

    public function test_tidak_ada_rute_registrasi_publik(): void
    {
        // CB-5
        $this->get('/register')->assertNotFound();
        $this->post('/register')->assertNotFound();
    }

    public function test_pelatih_fisik_bisa_masuk_dan_diarahkan_ke_hari_ini(): void
    {
        $user = User::factory()->role(Role::PelatihFisik)->create();

        // Pelatih mendarat di Hari ini: pertanyaan paginya "siapa yang perlu dilihat".
        $this->post('/login', [
            'email' => $user->email,
            'password' => 'rahasia-uji',
        ])->assertRedirect('/dasbor');

        $this->assertAuthenticatedAs($user);
    }

    public function test_sandi_salah_ditolak_tanpa_membuat_sesi(): void
    {
        $user = User::factory()->role(Role::PelatihFisik)->create();

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'salah',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_sesi_diregenerasi_setelah_login(): void
    {
        $user = User::factory()->role(Role::PelatihFisik)->create();

        $this->get('/login');
        $sebelum = session()->getId();

        $this->post('/login', ['email' => $user->email, 'password' => 'rahasia-uji']);

        $this->assertNotSame($sebelum, session()->getId());
    }

    public function test_login_dibatasi_lima_percobaan_per_menit(): void
    {
        // CB-9
        RateLimiter::clear('login|'.strtolower('coba@example.test').'|127.0.0.1');

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => 'coba@example.test', 'password' => 'salah']);
        }

        $this->post('/login', ['email' => 'coba@example.test', 'password' => 'salah'])
            ->assertSessionHasErrors('email');

        $this->assertStringContainsString(
            'percobaan',
            implode(' ', session('errors')->get('email'))
        );
    }

    public function test_logout_mengakhiri_sesi(): void
    {
        $user = User::factory()->role(Role::PelatihFisik)->create();

        $this->actingAs($user)->post('/logout')->assertRedirect('/login');

        $this->assertGuest();
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        $this->get('/atlet')->assertRedirect('/login');
    }
}
