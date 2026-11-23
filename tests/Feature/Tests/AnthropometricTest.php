<?php

namespace Tests\Feature\Tests;

use App\Enums\Role;
use App\Models\Anthropometric;
use App\Models\Athlete;
use App\Models\TestSession;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Sesi tes dan antropometri: satu baris per atlet per sesi tes, BMI disimpan
 * saat tulis, dan akses mengikuti peran.
 */
class AnthropometricTest extends TestCase
{
    use RefreshDatabase;

    private User $pelatih;

    private TestSession $sesi;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-11-23 08:00 Asia/Jakarta');

        $this->pelatih = User::factory()->role(Role::PelatihFisik)->create();
        $this->sesi = TestSession::factory()->create(['test_date' => '2026-11-20', 'label' => 'Tes awal']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_pelatih_fisik_menyimpan_tinggi_dan_berat(): void
    {
        $atlet = Athlete::factory()->create();

        $this->actingAs($this->pelatih)
            ->post("/tes/{$this->sesi->id}/antropometri", [
                'athlete_id' => $atlet->id,
                'height_cm' => 170,
                'weight_kg' => '67.8',
            ])
            ->assertRedirect("/tes/{$this->sesi->id}");

        $baris = Anthropometric::query()->sole();
        $this->assertSame($atlet->id, $baris->athlete_id);
        $this->assertSame(170, $baris->height_cm);
        $this->assertSame('67.8', $baris->weight_kg);
        $this->assertSame('23.46', $baris->bmi);
    }

    public function test_mengubah_berat_menghitung_ulang_bmi(): void
    {
        $baris = Anthropometric::factory()->for($this->sesi, 'testSession')
            ->create(['height_cm' => 170, 'weight_kg' => 67.8]);

        $this->actingAs($this->pelatih)
            ->put("/tes/{$this->sesi->id}/antropometri/{$baris->id}", ['height_cm' => 170, 'weight_kg' => '80.0'])
            ->assertRedirect("/tes/{$this->sesi->id}");

        $this->assertSame('27.68', $baris->fresh()->bmi);
    }

    public function test_satu_baris_per_atlet_per_sesi_tes(): void
    {
        $atlet = Athlete::factory()->create();
        Anthropometric::factory()->for($this->sesi, 'testSession')->for($atlet)->create();

        // Database sendiri yang menolak, tanpa bantuan kode aplikasi.
        $this->expectException(UniqueConstraintViolationException::class);

        Anthropometric::factory()->for($this->sesi, 'testSession')->for($atlet)->create();
    }

    public function test_duplikat_lewat_formulir_ditolak_dengan_pesan_dan_tidak_menimpa(): void
    {
        $atlet = Athlete::factory()->create();
        Anthropometric::factory()->for($this->sesi, 'testSession')->for($atlet)
            ->create(['height_cm' => 170, 'weight_kg' => 67.8]);

        $this->actingAs($this->pelatih)
            ->post("/tes/{$this->sesi->id}/antropometri", [
                'athlete_id' => $atlet->id, 'height_cm' => 180, 'weight_kg' => '90.0',
            ])
            ->assertSessionHasErrors('athlete_id');

        $this->assertSame(1, Anthropometric::query()->count());
        $this->assertSame(170, Anthropometric::query()->sole()->height_cm);
    }

    public function test_dua_atlet_boleh_punya_baris_pada_sesi_yang_sama(): void
    {
        Anthropometric::factory()->for($this->sesi, 'testSession')->count(2)->create();

        $this->assertSame(2, Anthropometric::query()->count());
    }

    public function test_atlet_hanya_melihat_miliknya(): void
    {
        $milikku = Anthropometric::factory()->for($this->sesi, 'testSession')->create();
        $milikLain = Anthropometric::factory()->for($this->sesi, 'testSession')->create();
        $atlet = User::factory()->forAthlete($milikku->athlete)->create();

        $this->actingAs($atlet)->get("/tes/{$this->sesi->id}/antropometri/{$milikku->id}")->assertOk();
        $this->actingAs($atlet)->get("/tes/{$this->sesi->id}/antropometri/{$milikLain->id}")->assertForbidden();
    }

    public function test_halaman_sesi_menampilkan_hanya_baris_atlet_sendiri(): void
    {
        $milikku = Anthropometric::factory()->for($this->sesi, 'testSession')->create(['weight_kg' => 61.1]);
        Anthropometric::factory()->for($this->sesi, 'testSession')->create(['weight_kg' => 99.9]);
        $atlet = User::factory()->forAthlete($milikku->athlete)->create();

        $this->actingAs($atlet)->get("/tes/{$this->sesi->id}")
            ->assertOk()
            ->assertSee('61,1')
            ->assertDontSee('99,9');
    }

    public function test_pelatih_teknik_membaca_tetapi_tidak_menulis(): void
    {
        $baris = Anthropometric::factory()->for($this->sesi, 'testSession')->create();
        $teknik = User::factory()->role(Role::PelatihTeknik)->create();

        $this->actingAs($teknik)->get("/tes/{$this->sesi->id}")->assertOk();
        $this->actingAs($teknik)->get("/tes/{$this->sesi->id}/antropometri/{$baris->id}")->assertOk();

        // Body kosong: bila otorisasi bocor, hasilnya 422 dan test gagal.
        $this->actingAs($teknik)->post("/tes/{$this->sesi->id}/antropometri", [])->assertForbidden();
        $this->actingAs($teknik)->put("/tes/{$this->sesi->id}/antropometri/{$baris->id}", [])->assertForbidden();
        $this->actingAs($teknik)->post('/tes', [])->assertForbidden();
        $this->actingAs($teknik)->put("/tes/{$this->sesi->id}", [])->assertForbidden();
        $this->actingAs($teknik)->get("/tes/{$this->sesi->id}/antropometri/{$baris->id}/edit")->assertForbidden();
    }

    public function test_manajemen_tidak_punya_akses(): void
    {
        $baris = Anthropometric::factory()->for($this->sesi, 'testSession')->create();
        $manajemen = User::factory()->role(Role::Manajemen)->create();

        $this->actingAs($manajemen)->get('/tes')->assertForbidden();
        $this->actingAs($manajemen)->get("/tes/{$this->sesi->id}")->assertForbidden();
        $this->actingAs($manajemen)->get("/tes/{$this->sesi->id}/antropometri/{$baris->id}")->assertForbidden();
        $this->actingAs($manajemen)->post("/tes/{$this->sesi->id}/antropometri", [])->assertForbidden();
        $this->actingAs($manajemen)->post('/tes', [])->assertForbidden();
    }

    public function test_atlet_tidak_bisa_menulis(): void
    {
        $baris = Anthropometric::factory()->for($this->sesi, 'testSession')->create();
        $atlet = User::factory()->forAthlete($baris->athlete)->create();

        $this->actingAs($atlet)->post("/tes/{$this->sesi->id}/antropometri", [])->assertForbidden();
        $this->actingAs($atlet)->put("/tes/{$this->sesi->id}/antropometri/{$baris->id}", [])->assertForbidden();
        $this->actingAs($atlet)->post('/tes', [])->assertForbidden();
        $this->actingAs($atlet)->get('/tes/create')->assertForbidden();
    }

    public function test_baris_milik_sesi_lain_tidak_cocok_dengan_alamatnya(): void
    {
        $lain = TestSession::factory()->create();
        $baris = Anthropometric::factory()->for($lain, 'testSession')->create();

        $this->actingAs($this->pelatih)
            ->get("/tes/{$this->sesi->id}/antropometri/{$baris->id}")
            ->assertNotFound();
    }

    public function test_input_tidak_masuk_akal_ditolak_lewat_validasi(): void
    {
        $atlet = Athlete::factory()->create();
        $url = "/tes/{$this->sesi->id}/antropometri";

        foreach ([
            ['height_cm' => 50, 'weight_kg' => '67.8'],
            ['height_cm' => 300, 'weight_kg' => '67.8'],
            ['height_cm' => '170.5', 'weight_kg' => '67.8'],
            ['height_cm' => 170, 'weight_kg' => '5'],
            ['height_cm' => 170, 'weight_kg' => '400'],
            ['height_cm' => 170, 'weight_kg' => '67.84'],
            ['height_cm' => 170, 'weight_kg' => 'abc'],
            ['height_cm' => 170, 'weight_kg' => ''],
        ] as $buruk) {
            $this->actingAs($this->pelatih)
                ->post($url, ['athlete_id' => $atlet->id, ...$buruk])
                ->assertSessionHasErrors();
        }

        $this->assertSame(0, Anthropometric::query()->count());
    }

    public function test_pesan_validasi_berbahasa_indonesia(): void
    {
        $atlet = Athlete::factory()->create();

        $this->actingAs($this->pelatih)
            ->post("/tes/{$this->sesi->id}/antropometri", ['athlete_id' => $atlet->id, 'height_cm' => 50, 'weight_kg' => '67.8'])
            ->assertSessionHasErrors(['height_cm' => 'Tinggi badan harus antara 120 dan 230 cm.']);
    }

    public function test_pelatih_fisik_membuat_sesi_tes(): void
    {
        $this->actingAs($this->pelatih)
            ->post('/tes', ['test_date' => '2026-11-22', 'label' => 'Tes tengah'])
            ->assertRedirect();

        $this->assertDatabaseHas('test_sessions', ['label' => 'Tes tengah']);
        $this->assertSame('2026-11-22', TestSession::query()->where('label', 'Tes tengah')->sole()->test_date->toDateString());
    }

    public function test_tanggal_sesi_tes_tidak_boleh_di_masa_depan(): void
    {
        $this->actingAs($this->pelatih)
            ->post('/tes', ['test_date' => '2026-11-24', 'label' => 'Besok'])
            ->assertSessionHasErrors('test_date');
    }

    public function test_pelatih_fisik_mengubah_sesi_tes(): void
    {
        $this->actingAs($this->pelatih)
            ->put("/tes/{$this->sesi->id}", ['test_date' => '2026-11-21', 'label' => 'Tes awal (revisi)'])
            ->assertRedirect("/tes/{$this->sesi->id}");

        $this->assertSame('Tes awal (revisi)', $this->sesi->fresh()->label);
    }

    public function test_atlet_tanpa_baris_tetap_membuka_halaman_sesi(): void
    {
        $atlet = User::factory()->forAthlete()->create();

        $this->actingAs($atlet)->get("/tes/{$this->sesi->id}")
            ->assertOk()
            ->assertSee('belum diukur');
    }

    public function test_daftar_sesi_tes_terbuka_untuk_pelatih_fisik(): void
    {
        $this->actingAs($this->pelatih)->get('/tes')->assertOk()->assertSee('Tes awal');
    }
}
