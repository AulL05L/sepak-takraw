<?php

namespace Tests\Feature\Security;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Aplikasi ini menolak peran di banyak layar, dan penolakan itu disengaja.
 * Karena itu halaman galatnya ikut menjelaskan aturannya, berbahasa Indonesia,
 * dan memakai sistem desain yang sama. Kalau berkas di resources/views/errors
 * terhapus, Laravel diam-diam kembali ke halaman bawaannya yang putih dan
 * berbahasa Inggris, tanpa satu pun test lain gagal. Test ini yang menjaganya.
 */
class ErrorPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_403_menjelaskan_pembatasan_peran_dan_bukan_halaman_bawaan(): void
    {
        $user = User::factory()->role(Role::Manajemen)->create();

        $respons = $this->actingAs($user)->get('/atlet')->assertForbidden();

        $respons->assertSee('Layar ini tidak terbuka untuk peran Anda')
            ->assertSee('Manajemen')
            ->assertSee('Kembali ke layar saya')
            ->assertDontSee('This action is unauthorized');
    }

    public function test_403_mengarahkan_tamu_ke_layar_masuk(): void
    {
        $this->get('/atlet')->assertRedirect('/login');
    }

    public function test_404_memakai_halaman_khusus(): void
    {
        $user = User::factory()->role(Role::PelatihFisik)->create();

        $this->actingAs($user)->get('/alamat-yang-tidak-ada')
            ->assertNotFound()
            ->assertSee('Halaman ini tidak ada')
            ->assertDontSee('Not Found');
    }


    /**
     * Yang paling penting di layar 419 bukan penyebabnya, melainkan nasib isian
     * yang barusan diketik: pelatih yang baru mengisi kehadiran 24 atlet perlu
     * tahu bahwa isiannya tidak terkirim.
     */
    public function test_419_memberi_tahu_isian_tidak_tersimpan(): void
    {
        // Dirender langsung: memancing kegagalan token CSRF yang sungguhan
        // membutuhkan middleware yang justru dimatikan oleh TestCase.
        $html = view('errors.419')->render();

        $this->assertStringContainsString('Sesi Anda sudah berakhir', $html);
        $this->assertStringContainsString('tidak tersimpan', $html);
    }

    public function test_429_menjelaskan_pembatasan_percobaan(): void
    {
        $html = view('errors.429')->render();

        $this->assertStringContainsString('Terlalu banyak percobaan', $html);
    }

    /**
     * 500 dan 503 tampil justru ketika ada yang rusak, jadi keduanya tidak boleh
     * bergantung pada basis data, sesi, maupun berkas aset hasil build.
     */
    public function test_500_dan_503_berdiri_sendiri_tanpa_basis_data(): void
    {
        foreach (['errors.500' => 'Ada yang salah di sistem', 'errors.503' => 'Sedang dirawat sebentar'] as $view => $judul) {
            $html = view($view)->render();

            $this->assertStringContainsString($judul, $html);
            $this->assertStringNotContainsString('@vite', $html);
            $this->assertStringNotContainsString('/build/assets/', $html);
        }
    }
}
