<?php

namespace Tests\Feature\Platform;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Prasyarat P4 dari docs/desain-p4-readiness.md bagian 10.
 */
class PlatformFoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_timezone_aplikasi_asia_jakarta(): void
    {
        // Tanpa ini, entri readiness jam 06.00 WIB tersimpan sebagai tanggal kemarin.
        $this->assertSame('Asia/Jakarta', config('app.timezone'));
        $this->assertSame('Asia/Jakarta', date_default_timezone_get());
    }

    public function test_tanggal_entri_memakai_hari_wib_bukan_utc(): void
    {
        // 2026-12-01 06:00 WIB masih 2026-11-30 23:00 UTC.
        Carbon::setTestNow(Carbon::parse('2026-11-30 23:00:00', 'UTC'));

        $this->assertSame('2026-12-01', now()->toDateString());

        Carbon::setTestNow();
    }

    public function test_setting_menyimpan_dan_mengembalikan_tipe_aslinya(): void
    {
        Setting::put('readiness.baseline_window_days', 28);
        Setting::put('readiness.sd_floor', 0.1);
        Setting::put('readiness.contoh_bool', true);

        $this->assertSame(28, Setting::get('readiness.baseline_window_days'));
        $this->assertSame(0.1, Setting::get('readiness.sd_floor'));
        $this->assertTrue(Setting::get('readiness.contoh_bool'));
    }

    public function test_setting_mengembalikan_default_bila_kunci_tidak_ada(): void
    {
        $this->assertSame(14, Setting::get('tidak.ada', 14));
        $this->assertNull(Setting::get('tidak.ada'));
    }

    public function test_setting_menimpa_nilai_lama_bukan_menambah_baris(): void
    {
        Setting::put('readiness.z_red', -1.5);
        Setting::put('readiness.z_red', -2.0);

        $this->assertSame(-2.0, Setting::get('readiness.z_red'));
        $this->assertDatabaseCount('settings', 1);
    }

    public function test_ambang_readiness_bawaan_tersedia_setelah_seeder(): void
    {
        $this->seed();

        foreach ([
            'readiness.baseline_window_days' => 28,
            'readiness.baseline_min_entries' => 14,
            'readiness.sd_floor' => 0.1,
            'readiness.z_yellow' => -1.0,
            'readiness.z_red' => -1.5,
            'readiness.rule_version' => 1,
        ] as $key => $expected) {
            $this->assertSame($expected, Setting::get($key), "Setting {$key} belum diseed.");
        }
    }

    public function test_audit_log_mencatat_pelaku_aksi_dan_konteks(): void
    {
        $user = User::factory()->role(Role::PelatihFisik)->create();

        AuditLog::record($user, 'contoh.aksi', null, ['versi' => 2]);

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $user->id,
            'action' => 'contoh.aksi',
        ]);

        $this->assertSame(['versi' => 2], AuditLog::first()->context);
    }

    public function test_audit_log_tidak_bisa_diubah_setelah_dicatat(): void
    {
        // Jejak audit hanya boleh ditambah. Lihat docs/desain-p4-readiness.md K-7.
        $user = User::factory()->role(Role::PelatihFisik)->create();
        AuditLog::record($user, 'contoh.aksi');

        $log = AuditLog::first();
        $log->action = 'diubah';

        $this->expectException(\RuntimeException::class);
        $log->save();
    }
}
