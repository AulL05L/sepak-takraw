<?php

namespace Tests\Feature\Readiness;

use App\Models\Athlete;
use App\Models\ReadinessEntry;
use App\Models\RuleVersion;
use App\Models\Setting;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Skema entri readiness dan riwayat aturan perhitungan.
 */
class ReadinessSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_entri_unik_per_atlet_per_tanggal(): void
    {
        $atlet = Athlete::factory()->create();

        ReadinessEntry::factory()->create(['athlete_id' => $atlet->id, 'entry_date' => '2026-11-23']);

        $this->expectException(QueryException::class);

        ReadinessEntry::factory()->create(['athlete_id' => $atlet->id, 'entry_date' => '2026-11-23']);
    }

    public function test_status_dan_status_tanpa_keluhan_dua_kolom_terpisah(): void
    {
        $this->assertTrue(Schema::hasColumn('readiness_entries', 'status'));
        $this->assertTrue(Schema::hasColumn('readiness_entries', 'status_tanpa_keluhan'));
    }

    public function test_rule_version_menyimpan_snapshot_ambang(): void
    {
        RuleVersion::create(['version' => 1, 'settings' => ['readiness.z_red' => -1.5]]);

        $v = RuleVersion::query()->where('version', 1)->firstOrFail();

        $this->assertSame(-1.5, $v->settings['readiness.z_red']);
    }

    public function test_current_membuat_versi_satu_dari_setting_bila_tabel_kosong(): void
    {
        Setting::put('readiness.z_red', -1.5);
        Setting::put('tidak.terkait', 'x');

        $v = RuleVersion::current();

        $this->assertSame(1, $v->version);
        $this->assertSame(-1.5, $v->settings['readiness.z_red']);
        $this->assertArrayNotHasKey('tidak.terkait', $v->settings);
        $this->assertSame(1, RuleVersion::count());
    }

    public function test_current_mengembalikan_versi_tertinggi(): void
    {
        RuleVersion::create(['version' => 1, 'settings' => []]);
        RuleVersion::create(['version' => 3, 'settings' => []]);
        RuleVersion::create(['version' => 2, 'settings' => []]);

        $this->assertSame(3, RuleVersion::current()->version);
    }

    public function test_factory_membuat_banyak_entri_satu_atlet_tanpa_bentrok_tanggal(): void
    {
        $atlet = Athlete::factory()->create();

        ReadinessEntry::factory()->count(30)->create(['athlete_id' => $atlet->id]);

        $tanggal = ReadinessEntry::query()->where('athlete_id', $atlet->id)->pluck('entry_date');

        $this->assertCount(30, $tanggal);
        $this->assertCount(30, $tanggal->map(fn ($d) => $d->toDateString())->unique());
    }
}
