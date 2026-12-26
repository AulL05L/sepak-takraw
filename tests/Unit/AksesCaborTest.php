<?php

namespace Tests\Unit;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Akses per cabor: pelatih terikat satu cabor, Pengelola dan Manajemen melihat semua.
 */
class AksesCaborTest extends TestCase
{
    use RefreshDatabase;

    /** Tes ini memeriksa pembatasan, jadi sakelar KUNCI_CABOR_PELATIH dinyalakan. */
    protected function setUp(): void
    {
        parent::setUp();
        config(['app.kunci_cabor_pelatih' => true]);
    }

    public function test_pengelola_memenuhi_hak_pelatih_fisik(): void
    {
        $this->assertTrue(Role::Pengelola->managesAthletes());
        $this->assertTrue(Role::Pengelola->viewsAthleteRoster());
        $this->assertTrue(Role::Pengelola->viewsSquadSummary());
        $this->assertTrue(Role::Pengelola->mengelolaSistem());
        $this->assertFalse(Role::PelatihFisik->mengelolaSistem());
        $this->assertSame('Pengelola', Role::Pengelola->label());
    }

    public function test_pelatih_hanya_boleh_cabornya(): void
    {
        $pelatih = User::factory()->role(Role::PelatihFisik)->cabor('taekwondo')->create();

        $this->assertTrue($pelatih->bolehAksesCabor('taekwondo'));
        $this->assertFalse($pelatih->bolehAksesCabor('panahan'));
        $this->assertFalse($pelatih->bolehAksesCabor(null));
    }

    public function test_pelatih_tanpa_cabor_tidak_boleh_apa_pun(): void
    {
        $pelatih = User::factory()->role(Role::PelatihTeknik)->cabor(null)->create();

        $this->assertFalse($pelatih->bolehAksesCabor('sepak_takraw'));
    }

    public function test_pengelola_dan_manajemen_boleh_semua(): void
    {
        $this->assertTrue(User::factory()->role(Role::Pengelola)->create()->bolehAksesCabor('panahan'));
        $this->assertTrue(User::factory()->role(Role::Manajemen)->create()->bolehAksesCabor('panahan'));
    }

    public function test_pelatih_bawaan_factory_bercabor_sepak_takraw_dan_peran_lain_kosong(): void
    {
        $this->assertSame('sepak_takraw', User::factory()->role(Role::PelatihFisik)->create()->sport);
        $this->assertNull(User::factory()->role(Role::Pengelola)->create()->sport);
        $this->assertNull(User::factory()->forAthlete()->create()->sport);
    }

    public function test_daftar_cabor(): void
    {
        $this->assertSame(
            ['sepak_takraw', 'pencak_silat', 'bulu_tangkis', 'voli_pasir', 'karate', 'taekwondo', 'panahan', 'gulat', 'tarung_derajat', 'wushu'],
            array_keys(config('cabor')),
        );

        foreach (config('cabor') as $cabor) {
            $this->assertStringNotContainsString('(contoh)', $cabor['nama']);
        }
    }
}
