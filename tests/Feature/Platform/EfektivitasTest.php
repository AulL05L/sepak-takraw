<?php

namespace Tests\Feature\Platform;

use App\Enums\Role;
use App\Models\ProcessTiming;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Uji efektivitas website dibanding cara manual.
 */
class EfektivitasTest extends TestCase
{
    use RefreshDatabase;

    public function test_laporan_dicatat_waktunya_dan_tampil_dibanding_manual(): void
    {
        $fisik = User::factory()->role(Role::PelatihFisik)->create();
        ProcessTiming::query()->create(['jenis' => 'isi_kesiapan', 'durasi_detik' => 60, 'created_at' => now()]);

        $this->actingAs($fisik)->get('/laporan/kesiapan')->assertOk();
        $this->assertSame(1, ProcessTiming::query()->where('jenis', 'buat_laporan')->count());

        // Manual 3 menit (contoh), website 1 menit: 67% lebih cepat.
        $this->actingAs($fisik)->get('/efektivitas')->assertOk()->assertSee('Uji efektivitas')->assertSee('67%');
    }

    public function test_formulir_mencatat_lama_pengisian_dari_waktu_mulai(): void
    {
        $fisik = User::factory()->role(Role::PelatihFisik)->create();

        $this->actingAs($fisik)->put('/efektivitas', ['manual' => ['isi_kesiapan' => 4]])->assertRedirect('/efektivitas');
        $this->actingAs(User::factory()->role(Role::PelatihTeknik)->create())->put('/efektivitas', ['manual' => ['isi_kesiapan' => 4]])->assertForbidden();
        $this->actingAs(User::factory()->role(Role::Atlet)->create())->get('/efektivitas')->assertForbidden();
    }
}
