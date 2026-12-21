<?php

namespace Tests\Feature\Akses;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Pilihan cabor juga ada di judul Ringkasan tim (permintaan Aulia, 21 Desember
 * 2026), bukan hanya di sidebar. Layar ini butuh satu cabor, jadi tanpa
 * pilihan "Semua cabor".
 */
class PilihCaborJudulTest extends TestCase
{
    use RefreshDatabase;

    public function test_ringkasan_tim_punya_pilihan_cabor_di_judul(): void
    {
        $pelatih = User::factory()->role(Role::PelatihFisik)->create();
        $this->actingAs($pelatih)->post('/cabor-aktif', ['cabor' => 'gulat']);

        $html = $this->actingAs($pelatih)->get('/dasbor/ringkasan-tim')->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<select id="cabor-judul"[^>]*>/', $html);
        preg_match('/<select id="cabor-judul".*?<\/select>/s', $html, $m);
        $this->assertStringContainsString('<option value="gulat" selected>Gulat</option>', $m[0]);
        $this->assertStringContainsString('Sepak Takraw', $m[0]);
        $this->assertStringNotContainsString('Semua cabor', $m[0]);
    }

    public function test_atlet_tes_latihan_punya_pilihan_cabor_dengan_semua_cabor(): void
    {
        $pelatih = User::factory()->role(Role::PelatihFisik)->create();
        $this->actingAs($pelatih)->post('/cabor-aktif', ['cabor' => 'karate']);

        foreach (['/atlet', '/tes', '/latihan'] as $url) {
            $html = $this->actingAs($pelatih)->get($url)->assertOk()->getContent();
            $this->assertSame(1, preg_match('/<select id="cabor-judul".*?<\/select>/s', $html, $m), $url);
            $this->assertStringContainsString('<option value="">Semua cabor</option>', $m[0], $url);
            $this->assertStringContainsString('<option value="karate" selected>Karate</option>', $m[0], $url);
        }
    }

    public function test_atlet_tidak_mendapat_pilihan_cabor_di_judul(): void
    {
        $akun = User::factory()->forAthlete()->create();

        $this->actingAs($akun)->get('/tes')->assertOk()->assertDontSee('id="cabor-judul"', false);
    }

    public function test_pelatih_terkunci_tidak_mendapat_pilihan_di_judul(): void
    {
        config(['app.kunci_cabor_pelatih' => true]);
        $pelatih = User::factory()->role(Role::PelatihFisik)->cabor('gulat')->create();

        $this->actingAs($pelatih)->get('/dasbor/ringkasan-tim')->assertOk()
            ->assertDontSee('id="cabor-judul"', false)
            ->assertSee('Gulat');
    }
}
