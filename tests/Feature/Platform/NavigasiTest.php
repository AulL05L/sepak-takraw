<?php

namespace Tests\Feature\Platform;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Kerangka navigasi: kepala yang menempel dan sidebar yang bisa ditutup di
 * layar lebar.
 *
 * Yang dijaga di sini bukan tampilannya — CSS tidak diuji PHPUnit — melainkan
 * kontrak antara browser dan server yang membuat tampilannya tidak berkedip:
 * JavaScript menulis kue `nav`, dan Blade merender keadaannya pada <html>
 * SEBELUM halaman tampil. Kalau kue itu ikut dienkripsi, atau atributnya
 * berhenti dirender, sidebar akan sempat terbuka lalu mengatup sendiri tiap
 * kali pindah halaman, dan tidak ada test lain yang akan menangkapnya.
 *
 * Laci di layar sempit sengaja TIDAK diuji di sini: ia murni kotak centang CSS
 * tanpa satu baris JavaScript, jadi tidak punya sisi server untuk diuji.
 */
class NavigasiTest extends TestCase
{
    use RefreshDatabase;

    private function pelatih(): User
    {
        return User::factory()->create(['role' => Role::PelatihFisik]);
    }

    public function test_tanpa_kue_sidebar_terbuka(): void
    {
        $respons = $this->actingAs($this->pelatih())->get('/dasbor');

        $respons->assertOk();
        $this->assertStringNotContainsString('data-nav="tutup"', $respons->getContent());
        $respons->assertSee('aria-expanded="true"', false);
    }

    public function test_kue_tutup_dirender_di_html_sebelum_halaman_tampil(): void
    {
        $respons = $this->actingAs($this->pelatih())
            ->withUnencryptedCookie('nav', 'tutup')
            ->get('/dasbor');

        $respons->assertOk();

        // Pada elemen <html>, bukan di mana pun: CSS-nya mengait ke sana.
        $this->assertMatchesRegularExpression(
            '/<html[^>]*data-nav="tutup"/',
            $respons->getContent(),
        );
        $respons->assertSee('aria-expanded="false"', false);
    }

    public function test_kue_buka_sama_dengan_tanpa_kue(): void
    {
        $respons = $this->actingAs($this->pelatih())
            ->withUnencryptedCookie('nav', 'buka')
            ->get('/dasbor');

        $respons->assertOk();
        $this->assertStringNotContainsString('data-nav="tutup"', $respons->getContent());
        $respons->assertSee('aria-expanded="true"', false);
    }

    /**
     * Nilai sembarang diperlakukan sebagai terbuka, bukan ditutup. Pelatih yang
     * kuenya rusak harus melihat navigasinya, bukan kehilangannya.
     */
    public function test_nilai_kue_tak_dikenal_dianggap_terbuka(): void
    {
        $respons = $this->actingAs($this->pelatih())
            ->withUnencryptedCookie('nav', 'entah')
            ->get('/dasbor');

        $respons->assertOk();
        $this->assertStringNotContainsString('data-nav="tutup"', $respons->getContent());
    }

    /**
     * Kue `nav` harus dikecualikan dari enkripsi kue. Kalau tidak, kue polos
     * yang ditulis JavaScript gagal didekripsi, `request()->cookie('nav')`
     * mengembalikan null, dan keadaannya tidak pernah sampai ke server.
     */
    public function test_kue_nav_dikecualikan_dari_enkripsi(): void
    {
        $middleware = app(\Illuminate\Cookie\Middleware\EncryptCookies::class);

        $this->assertTrue($middleware->isDisabled('nav'));
    }

    /**
     * Hanya `nav` yang dikecualikan. Daftar yang membengkak diam-diam adalah
     * cara kue sesi berakhir tanpa enkripsi.
     */
    public function test_tidak_ada_kue_lain_yang_dikecualikan(): void
    {
        $kelas = \Illuminate\Cookie\Middleware\EncryptCookies::class;
        $middleware = app($kelas);

        // Daftarnya sendiri yang diperiksa, bukan beberapa nama yang kita
        // duga ada di dalamnya: nama kue "ingat saya" Laravel memuat hash
        // (remember_web_<hash>), jadi memeriksanya dengan nama tetap tidak
        // pernah bisa gagal. Penambahan apa pun ke daftar harus menggagalkan ini.
        $dikecualikan = array_merge(
            (new \ReflectionProperty($kelas, 'except'))->getValue($middleware),
            (new \ReflectionProperty($kelas, 'neverEncrypt'))->getValue(),
        );

        $this->assertSame(['nav'], array_values(array_unique($dikecualikan)));
    }

    public function test_tombol_lebar_menunjuk_ke_navigasinya(): void
    {
        $respons = $this->actingAs($this->pelatih())->get('/dasbor');

        // aria-controls tanpa id yang cocok adalah penunjuk ke ketiadaan.
        $respons->assertSee('aria-controls="nav-utama"', false);
        $respons->assertSee('id="nav-utama"', false);
    }

    public function test_tombol_lebar_punya_nama_yang_terbaca_pembaca_layar(): void
    {
        $respons = $this->actingAs($this->pelatih())->get('/dasbor');

        // Tiga <span> garisnya aria-hidden, jadi tanpa ini tombolnya tak bernama.
        $respons->assertSee('Tampilkan atau sembunyikan navigasi');
    }
}
