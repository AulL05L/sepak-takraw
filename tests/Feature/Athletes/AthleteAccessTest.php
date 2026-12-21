<?php

namespace Tests\Feature\Athletes;

use App\Enums\Role;
use App\Models\Athlete;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AthleteAccessTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Matriks hak akses master atlet dari brief P1.
     *
     * [peran, status daftar, status detail atlet lain, status aksi tulis]
     *
     * @return array<string, array{Role, int, int, int}>
     */
    public static function peran(): array
    {
        return [
            'pelatih fisik' => [Role::PelatihFisik, 200, 200, 200],
            'pelatih teknik' => [Role::PelatihTeknik, 200, 200, 403],
            'atlet' => [Role::Atlet, 403, 403, 403],
            'manajemen' => [Role::Manajemen, 403, 403, 403],
        ];
    }

    #[DataProvider('peran')]
    public function test_akses_daftar_atlet_sesuai_peran(Role $role, int $daftar, int $detail, int $tulis): void
    {
        $user = User::factory()->role($role)->create();

        $this->actingAs($user)->get('/atlet')->assertStatus($daftar);
    }

    #[DataProvider('peran')]
    public function test_akses_detail_atlet_lain_sesuai_peran(Role $role, int $daftar, int $detail, int $tulis): void
    {
        $user = User::factory()->role($role)->create();
        $lain = Athlete::factory()->create(['code' => 'A99']);

        $this->actingAs($user)->get("/atlet/{$lain->id}")->assertStatus($detail);
    }

    #[DataProvider('peran')]
    public function test_akses_form_tambah_atlet_sesuai_peran(Role $role, int $daftar, int $detail, int $tulis): void
    {
        // CB-1
        $user = User::factory()->role($role)->create();

        $this->actingAs($user)->get('/atlet/create')->assertStatus($tulis);
    }

    #[DataProvider('peran')]
    public function test_simpan_atlet_sesuai_peran(Role $role, int $daftar, int $detail, int $tulis): void
    {
        // CB-1
        $user = User::factory()->role($role)->create();

        $response = $this->actingAs($user)->post('/atlet', [
            'code' => 'A42',
            'gender' => 'L',
            'birth_date' => '2005-04-01',
            'position' => 'smash',
            'height_cm' => 172,
        ]);

        if ($tulis === 200) {
            $response->assertRedirect('/atlet');
            $this->assertDatabaseHas('athletes', ['code' => 'A42', 'position' => 'smash']);
        } else {
            $response->assertStatus(403);
            $this->assertDatabaseMissing('athletes', ['code' => 'A42']);
        }
    }

    #[DataProvider('peran')]
    public function test_ubah_atlet_sesuai_peran(Role $role, int $daftar, int $detail, int $tulis): void
    {
        // CB-1 dan CB-2
        $user = User::factory()->role($role)->create();
        $atlet = Athlete::factory()->create(['code' => 'A07', 'height_cm' => 170]);

        $response = $this->actingAs($user)->put("/atlet/{$atlet->id}", [
            'code' => 'A07',
            'gender' => 'L',
            'birth_date' => '2005-04-01',
            'position' => 'tekong',
            'height_cm' => 181,
        ]);

        if ($tulis === 200) {
            $response->assertRedirect("/atlet/{$atlet->id}");
            $this->assertSame(181, $atlet->refresh()->height_cm);
        } else {
            $response->assertStatus(403);
            $this->assertSame(170, $atlet->refresh()->height_cm);
        }
    }

    #[DataProvider('peran')]
    public function test_nonaktifkan_atlet_sesuai_peran(Role $role, int $daftar, int $detail, int $tulis): void
    {
        // CB-1 dan CB-8
        $user = User::factory()->role($role)->create();
        $atlet = Athlete::factory()->create(['is_active' => true]);

        $response = $this->actingAs($user)->delete("/atlet/{$atlet->id}");

        if ($tulis === 200) {
            $response->assertRedirect('/atlet');
            $this->assertFalse($atlet->refresh()->is_active);
            $this->assertDatabaseHas('athletes', ['id' => $atlet->id]);
        } else {
            $response->assertStatus(403);
            $this->assertTrue($atlet->refresh()->is_active);
        }
    }

    public function test_atlet_boleh_membuka_detail_dirinya_sendiri(): void
    {
        // CB-3
        $atlet = Athlete::factory()->create(['code' => 'A01']);
        $user = User::factory()->forAthlete($atlet)->create();

        $this->actingAs($user)->get("/atlet/{$atlet->id}")->assertOk()->assertSee('A01');
    }

    public function test_atlet_tidak_boleh_membuka_detail_atlet_lain(): void
    {
        // CB-3, uji IDOR dengan mengganti id di URL
        $atlet = Athlete::factory()->create(['code' => 'A01']);
        $lain = Athlete::factory()->create(['code' => 'A02']);
        $user = User::factory()->forAthlete($atlet)->create();

        $this->actingAs($user)->get("/atlet/{$lain->id}")->assertStatus(403);
    }

    public function test_pelatih_teknik_tidak_bisa_menulis_lewat_rute_apa_pun(): void
    {
        // CB-2, peran hanya baca dibuktikan dengan mencoba menulis
        $user = User::factory()->role(Role::PelatihTeknik)->create();
        $atlet = Athlete::factory()->create();

        $this->actingAs($user)->get('/atlet/create')->assertStatus(403);
        $this->actingAs($user)->post('/atlet', ['code' => 'A50'])->assertStatus(403);
        $this->actingAs($user)->get("/atlet/{$atlet->id}/edit")->assertStatus(403);
        $this->actingAs($user)->put("/atlet/{$atlet->id}", ['code' => 'A50'])->assertStatus(403);
        $this->actingAs($user)->delete("/atlet/{$atlet->id}")->assertStatus(403);

        $this->assertDatabaseMissing('athletes', ['code' => 'A50']);
    }

    /**
     * CB-6 lama (hanya kode) diganti atas permintaan klien, 5 Desember 2026:
     * nama lengkap boleh disimpan dan tampil di layar pelatih, kode tetap identitas.
     */
    public function test_nama_lengkap_tampil_dan_kode_tetap_identitas(): void
    {
        Athlete::factory()->create(['code' => 'A01', 'name' => 'Nama Contoh Satu']);
        Athlete::factory()->create(['code' => 'A02', 'name' => null]);
        $user = User::factory()->role(Role::PelatihFisik)->create();

        $this->actingAs($user)->get('/atlet')->assertOk()
            ->assertSee('Nama Contoh Satu')
            ->assertSee('A01')
            ->assertSee('A02');

        $this->assertTrue(Schema::hasColumn('athletes', 'name'));
    }

    public function test_pelatih_fisik_bisa_mengisi_nama_lengkap(): void
    {
        $user = User::factory()->role(Role::PelatihFisik)->create();

        $this->actingAs($user)->post('/atlet', ['code' => 'A30', 'name' => 'Nama Contoh Dua'])->assertRedirect('/atlet');

        $this->assertSame('Nama Contoh Dua', Athlete::query()->where('code', 'A30')->value('name'));
    }
}
