<?php

namespace Tests\Feature\Security;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LandingPageTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Halaman depan adalah hal pertama yang dilihat penguji saat demo dibuka,
     * jadi ia harus menyebut nama produk dari konfigurasi, bukan teks mati.
     * Sebelumnya di sini tertulis "Athlete Monitoring System", yang lolos saat
     * nama produk diganti ke PeakLab karena teksnya berbeda dari nama lama.
     */
    public function test_tamu_melihat_halaman_depan(): void
    {
        $this->get('/')->assertOk()
            ->assertSee(config('app.name'))
            ->assertSee('PPLM DKI Jakarta')
            ->assertDontSee('takraw')
            ->assertDontSee('Athlete Monitoring System');
    }

    public function test_pengguna_yang_sudah_masuk_diarahkan_ke_berandanya(): void
    {
        $user = User::factory()->role(Role::PelatihFisik)->create();

        $this->actingAs($user)->get('/')->assertRedirect('/dasbor');
    }

    /** Manajemen hanya punya /ringkasan; /beranda akan kosong bagi mereka. */
    public function test_manajemen_diarahkan_ke_ringkasan(): void
    {
        $user = User::factory()->role(Role::Manajemen)->create();

        $this->assertSame('/ringkasan', $user->homePath());
        $this->actingAs($user)->get('/')->assertRedirect('/ringkasan');
        $this->actingAs($user)->get('/ringkasan')->assertOk();
    }

    public function test_nama_produk_dan_bahasa_tanggal_dari_konfigurasi(): void
    {
        $this->assertSame('id', app()->getLocale());

        $user = User::factory()->role(Role::PelatihFisik)->create();
        $respons = $this->actingAs($user)->get('/atlet')->assertOk();

        $respons->assertSee(config('app.name'))->assertDontSee('AMS Sepaktakraw');
    }
}
