<?php

namespace Tests\Feature\Athletes;

use App\Enums\Role;
use App\Models\Athlete;
use App\Models\TestItem;
use App\Models\User;
use Database\Seeders\TestItemSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Multi-cabor (revisi sempro): atlet punya cabor, posisi mengikuti cabor, dan
 * cabor aktif di sidebar menyaring semua layar tim.
 */
class CaborTest extends TestCase
{
    use RefreshDatabase;

    private function fisik(): User
    {
        return User::factory()->role(Role::PelatihFisik)->create();
    }

    /** Sejak 20 Desember 2026 hanya Pengelola yang memilih cabor; pelatih terkunci. */
    private function pengelola(): User
    {
        return User::factory()->role(Role::Pengelola)->create();
    }

    public function test_atlet_lama_tanpa_cabor_menjadi_sepak_takraw(): void
    {
        $atlet = Athlete::factory()->create(['code' => 'A01']);

        $this->assertSame('sepak_takraw', $atlet->fresh()->sport);
        $this->assertSame('Sepak Takraw', $atlet->fresh()->nama_cabor);
    }

    public function test_posisi_harus_milik_cabor_yang_dipilih(): void
    {
        // Pengelola: pelatih selalu menambah atlet ke cabornya sendiri (akses per cabor).
        $fisik = $this->pengelola();

        $this->actingAs($fisik)->post('/atlet', ['code' => 'A40', 'sport' => 'pencak_silat', 'position' => 'tanding'])
            ->assertRedirect('/atlet');
        $this->assertSame('pencak_silat', Athlete::where('code', 'A40')->value('sport'));

        $this->actingAs($fisik)->post('/atlet', ['code' => 'A41', 'sport' => 'pencak_silat', 'position' => 'tekong'])
            ->assertSessionHasErrors('position');
        $this->actingAs($fisik)->post('/atlet', ['code' => 'A42', 'sport' => 'catur', 'position' => null])
            ->assertSessionHasErrors('sport');
    }

    public function test_ubah_tanpa_mengirim_cabor_memakai_cabor_atlet_itu(): void
    {
        $atlet = Athlete::factory()->create(['code' => 'A43', 'sport' => 'bulu_tangkis', 'position' => 'ganda']);

        $this->actingAs($this->pengelola())->put("/atlet/{$atlet->id}", ['code' => 'A43', 'position' => 'tunggal'])
            ->assertRedirect("/atlet/{$atlet->id}");
        $this->assertSame(['bulu_tangkis', 'tunggal'], [$atlet->fresh()->sport, $atlet->fresh()->position]);
    }

    public function test_cabor_aktif_menyaring_daftar_atlet_dan_dasbor_hari_ini(): void
    {
        $fisik = $this->pengelola();
        Athlete::factory()->create(['code' => 'A01', 'sport' => 'sepak_takraw']);
        Athlete::factory()->create(['code' => 'A02', 'sport' => 'pencak_silat', 'position' => 'seni']);

        // Bawaan pelatih satu cabor (cabor pertama); "Semua cabor" dipilih dengan sadar.
        $this->actingAs($fisik)->get('/atlet')->assertSee('A01')->assertDontSee('>A02<', false);
        $this->actingAs($fisik)->post('/cabor-aktif', ['cabor' => '']);
        $this->actingAs($fisik)->get('/atlet')->assertSee('A01')->assertSee('A02');

        $this->actingAs($fisik)->from('/atlet')->post('/cabor-aktif', ['cabor' => 'pencak_silat'])->assertRedirect('/atlet');

        $this->actingAs($fisik)->get('/atlet')->assertDontSee('>A01<', false)->assertSee('A02');
        $this->actingAs($fisik)->get('/dasbor')->assertOk()->assertSee('A02')->assertDontSee('A01');

        // Kembali ke semua cabor.
        $this->actingAs($fisik)->post('/cabor-aktif', ['cabor' => '']);
        $this->actingAs($fisik)->get('/atlet')->assertSee('A01')->assertSee('A02');
    }

    public function test_cabor_tak_dikenal_berarti_semua_cabor(): void
    {
        $fisik = $this->pengelola();
        Athlete::factory()->create(['code' => 'A01']);

        $this->actingAs($fisik)->post('/cabor-aktif', ['cabor' => 'catur']);

        $this->actingAs($fisik)->get('/atlet')->assertSee('Semua cabor')->assertSee('A01');
    }

    public function test_atlet_tidak_memakai_cabor_aktif(): void
    {
        $atlet = User::factory()->role(Role::Atlet)->create();

        $this->actingAs($atlet)->post('/cabor-aktif', ['cabor' => 'pencak_silat'])->assertForbidden();
    }

    public function test_layar_pembanding_meminta_satu_cabor_saat_semua_cabor(): void
    {
        $fisik = $this->pengelola();
        $this->actingAs($fisik)->post('/cabor-aktif', ['cabor' => '']);

        foreach (['/dasbor/biomotor', '/dasbor/kekuatan', '/laporan', '/laporan/kesiapan'] as $url) {
            $this->actingAs($fisik)->get($url)->assertOk()->assertSee('dibaca per cabor')->assertSee('Pencak Silat');
        }

        $this->actingAs($fisik)->post('/cabor-aktif', ['cabor' => 'pencak_silat']);
        $this->actingAs($fisik)->get('/dasbor/biomotor')->assertOk()->assertDontSee('dibaca per cabor');
    }

    public function test_item_tes_khusus_cabor_hanya_untuk_atlet_cabor_itu(): void
    {
        $this->seed(TestItemSeeder::class);
        $silat = TestItem::query()->where('sport', 'pencak_silat')->first();

        $this->assertTrue($silat->berlakuUntuk('pencak_silat'));
        $this->assertFalse($silat->berlakuUntuk('sepak_takraw'));
        $this->assertSame(17, TestItem::query()->active()->untukCabor('sepak_takraw')->count());
    }
}
