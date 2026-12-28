<?php

namespace Tests\Feature\Platform;

use App\Enums\Role;
use App\Models\Athlete;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Dua layar ringkasan, dua pembaca yang berbeda.
 *
 * "Ringkasan" memuat agregat skuad tanpa data per atlet dan terbuka untuk
 * manajemen (CB-4). "Nilai per atlet" memuat heatmap per atlet dan justru
 * TERTUTUP untuk manajemen, sementara pelatih teknik kebalikannya. Yang
 * digabung hanya pintunya.
 *
 * Berkas ini ada untuk satu alasan: membuktikan penggabungan menu tidak
 * memindahkan satu pun batas akses. Sebuah menu yang menunjuk ke layar yang
 * salah akan tampak seperti perbaikan tampilan sampai manajemen membuka data
 * per atlet.
 */
class MenuRingkasanTest extends TestCase
{
    use RefreshDatabase;

    private function sebagai(Role $peran): User
    {
        return User::factory()->create(['role' => $peran]);
    }

    /**
     * Sejak 26 Desember 2026 pelatih membuka layar per atlet lewat tab
     * "Nilai per atlet" di menu Tes fisik; butir "Ringkasan" milik manajemen.
     */
    public function test_pelatih_menjangkau_layar_per_atlet_lewat_tab_tes_fisik(): void
    {
        foreach ([Role::PelatihFisik, Role::PelatihTeknik] as $peran) {
            $html = $this->actingAs($this->sebagai($peran))->get('/dasbor/ringkasan-tim')->assertOk()->getContent();

            $this->assertMatchesRegularExpression('/<a href="\/dasbor\/ringkasan-tim"\s+aria-current="page"[^>]*>\s*Nilai per atlet\s*<\/a>/', $html);
            $this->assertDoesNotMatchRegularExpression('/class="sp-nav-item"[^>]*>\s*Ringkasan\s*<\/a>/', $html);
            // Agregat skuad tertutup untuk pelatih teknik, jadi tidak boleh disebut.
            $this->assertStringNotContainsString('href="/ringkasan"', $html);
        }
    }

    public function test_manajemen_mendarat_di_agregat_bukan_per_atlet(): void
    {
        $html = $this->actingAs($this->sebagai(Role::Manajemen))->get('/ringkasan')->getContent();

        $this->assertMatchesRegularExpression(
            '/<a href="\/ringkasan"[^>]*class="sp-nav-item"[^>]*>\s*Ringkasan\s*<\/a>/',
            $html,
        );
        $this->assertStringNotContainsString('/dasbor/ringkasan-tim', $html);
    }

    public function test_atlet_tidak_punya_menu_ringkasan_sama_sekali(): void
    {
        $atlet = Athlete::factory()->create();
        $pengguna = User::factory()->create(['role' => Role::Atlet, 'athlete_id' => $atlet->id]);

        $html = $this->actingAs($pengguna)->get('/atlet/'.$atlet->id)->getContent();

        $this->assertDoesNotMatchRegularExpression(
            '/class="sp-nav-item"[^>]*>\s*Ringkasan\s*<\/a>/',
            $html,
        );
    }

    /**
     * Tombol pindah "Per atlet | Ringkasan skuad" dihapus (30 November 2026):
     * status hari ini di Ringkasan skuad sama dengan lima kartu di Hari ini,
     * dan tombolnya mencampur hasil tes dengan readiness. Ringkasan skuad
     * tetap layar milik manajemen; pelatih fisik membaca status di Hari ini.
     */
    public function test_pelatih_fisik_tidak_lagi_melihat_tombol_pindah(): void
    {
        $pengguna = $this->sebagai(Role::PelatihFisik);

        $this->actingAs($pengguna)->get('/dasbor/ringkasan-tim')->assertOk()
            ->assertDontSee('Pilih tampilan ringkasan', false)
            ->assertDontSee('Ringkasan skuad');
        // Layarnya sendiri tetap bisa dibuka; hak akses tidak berubah.
        $this->actingAs($pengguna)->get('/ringkasan')->assertOk();
    }

    public function test_pelatih_teknik_tidak_melihat_tombol_pindah(): void
    {
        $respons = $this->actingAs($this->sebagai(Role::PelatihTeknik))->get('/dasbor/ringkasan-tim');

        $respons->assertOk();
        // Tombol yang menuju layar yang akan memberinya 403 adalah jalan buntu.
        $respons->assertDontSee('Pilih tampilan ringkasan', false);
        $respons->assertDontSee('Ringkasan skuad');
    }

    public function test_manajemen_tidak_melihat_tombol_pindah(): void
    {
        $respons = $this->actingAs($this->sebagai(Role::Manajemen))->get('/ringkasan');

        $respons->assertOk();
        $respons->assertDontSee('Pilih tampilan ringkasan', false);
        $respons->assertDontSee('Per atlet');
    }

    /**
     * Inti berkas ini. Menu digabung; batas aksesnya tidak bergeser satu pun.
     * Badan permintaan sengaja tidak sah supaya kebocoran muncul sebagai 422
     * dan terlihat, bukan lolos sebagai 200.
     */
    public function test_batas_akses_tidak_bergeser(): void
    {
        $kasus = [
            [Role::PelatihFisik, '/dasbor/ringkasan-tim', 200],
            [Role::PelatihFisik, '/ringkasan', 200],
            [Role::PelatihTeknik, '/dasbor/ringkasan-tim', 200],
            [Role::PelatihTeknik, '/ringkasan', 403],
            [Role::Manajemen, '/dasbor/ringkasan-tim', 403],
            [Role::Manajemen, '/ringkasan', 200],
            [Role::Atlet, '/dasbor/ringkasan-tim', 403],
            [Role::Atlet, '/ringkasan', 403],
        ];

        foreach ($kasus as [$peran, $jalur, $harapan]) {
            $pengguna = $peran === Role::Atlet
                ? User::factory()->create(['role' => $peran, 'athlete_id' => Athlete::factory()->create()->id])
                : $this->sebagai($peran);

            $this->actingAs($pengguna)
                ->get($jalur.'?sesi=bukan-angka&posisi=x')
                ->assertStatus($harapan, "$peran->value pada $jalur");
        }
    }
}
