<?php

namespace Tests\Feature\Platform;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\RuleVersion;
use App\Models\Setting;
use App\Models\User;
use App\Support\Pemulihan\ArahPemulihan;
use Database\Seeders\ReadinessSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Ambang (di layar: "Batas warna") diubah pemegang pengaturan.
 */
class AmbangTest extends TestCase
{
    use RefreshDatabase;

    private function isian(array $ubah = []): array
    {
        return ['disetujui' => '1', 'ambang' => array_merge([
            'readiness__z_yellow' => -1.0, 'readiness__z_red' => -1.5,
            'readiness__baseline_window_days' => 28, 'readiness__baseline_min_entries' => 14,
            'pemulihan__acwr_tinggi' => 1.5, 'pemulihan__monotony_tinggi' => 2.0, 'pemulihan__beban_tim_tinggi' => 35,
            'pemulihan__tidur_minimal_menit' => 420, 'pemulihan__swc_faktor' => 0.5, 'pemulihan__nadi_minimal' => 3,
        ], $ubah)];
    }

    public function test_hanya_pelatih_fisik(): void
    {
        $this->actingAs(User::factory()->role(Role::PelatihTeknik)->create())->get('/pengaturan/ambang')->assertForbidden();
        $this->actingAs(User::factory()->role(Role::PelatihFisik)->create())->get('/pengaturan/ambang')->assertOk()->assertSee('Batas warna dan saran');
    }

    public function test_pelatih_mengubah_dan_menyetujui_ambang_tercatat_dan_versi_naik(): void
    {
        $this->seed(ReadinessSettingsSeeder::class);
        $versi = RuleVersion::current()->version;
        $fisik = User::factory()->role(Role::PelatihFisik)->create();

        $this->actingAs($fisik)->put('/pengaturan/ambang', $this->isian(['readiness__z_yellow' => -0.8, 'pemulihan__acwr_tinggi' => 1.3]))
            ->assertRedirect('/pengaturan/ambang');
        Setting::flushMemo();

        $this->assertEquals(-0.8, Setting::get('readiness.z_yellow'));
        $this->assertEquals(1.3, ArahPemulihan::ambang('ACWR_TINGGI'));
        $this->assertTrue((bool) Setting::get('readiness.ambang_berujukan'));
        $this->assertSame($versi + 1, RuleVersion::current()->version);
        $this->assertTrue(AuditLog::query()->where('action', 'ambang.diubah')->exists());
    }

    public function test_batas_merah_harus_di_bawah_kuning(): void
    {
        $this->actingAs(User::factory()->role(Role::PelatihFisik)->create())
            ->put('/pengaturan/ambang', $this->isian(['readiness__z_red' => -0.5]))
            ->assertSessionHasErrors('ambang.readiness__z_red');
    }
}
