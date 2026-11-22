<?php

namespace Tests\Feature\Security;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LandingPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_tamu_melihat_halaman_depan(): void
    {
        $this->get('/')->assertOk()->assertSee('Athlete Monitoring System');
    }

    public function test_pengguna_yang_sudah_masuk_diarahkan_ke_berandanya(): void
    {
        $user = User::factory()->role(Role::PelatihFisik)->create();

        $this->actingAs($user)->get('/')->assertRedirect('/atlet');
    }
}
