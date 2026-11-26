<?php

namespace Tests\Feature\Security;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Pintasan pengembangan tidak boleh ada di luar mesin pengembangan.
 *
 * Test berjalan dengan APP_ENV=testing, jadi kalau rute masuk cepat sampai
 * terdaftar di sini, berarti penjagaannya bocor dan akan ikut terbawa ke
 * produksi juga.
 */
class NoDevRoutesTest extends TestCase
{
    use RefreshDatabase;

    public function test_lingkungan_test_bukan_local(): void
    {
        $this->assertFalse(app()->environment('local'));
    }

    public function test_rute_masuk_cepat_tidak_terdaftar_di_luar_local(): void
    {
        $this->assertFalse(
            Route::has('dev.quick-login'),
            'Rute masuk cepat terdaftar padahal lingkungannya bukan local.'
        );
    }

    public function test_rute_masuk_cepat_tidak_bisa_diakses(): void
    {
        User::factory()->role(Role::PelatihFisik)->create();

        $this->post('/dev/masuk/pelatih_fisik')->assertNotFound();
        $this->post('/dev/masuk/atlet')->assertNotFound();

        $this->assertGuest();
    }

    public function test_tidak_ada_rute_dev_lain(): void
    {
        $dev = collect(Route::getRoutes()->getRoutes())
            ->map(fn ($route) => $route->uri())
            ->filter(fn (string $uri) => str_starts_with($uri, 'dev/'))
            ->values()
            ->all();

        $this->assertSame([], $dev, 'Ada rute dev yang terdaftar di luar lingkungan local.');
    }

    public function test_halaman_masuk_tidak_memuat_pintasan_pengembangan(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertDontSee('Masuk cepat')
            ->assertDontSee('/dev/masuk');
    }
}
