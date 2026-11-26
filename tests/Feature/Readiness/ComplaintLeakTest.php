<?php

namespace Tests\Feature\Readiness;

use App\Enums\ReadinessStatus;
use App\Enums\Role;
use App\Models\Athlete;
use App\Models\ReadinessEntry;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * D-1: keluhan adalah data kesehatan. Pelatih fisik boleh melihatnya, pelatih
 * teknik tidak, dan tidak boleh bisa menyimpulkannya dari status.
 */
class ComplaintLeakTest extends TestCase
{
    use RefreshDatabase;

    private const CATATAN = 'Nyeri lutut kanan sejak latihan Selasa';

    private Athlete $atlet;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-11-23 08:00 Asia/Jakarta');

        $this->atlet = Athlete::factory()->create();

        // Status penuh sengaja berbeda dari status_tanpa_keluhan: inilah selisih
        // yang membocorkan keluhan jika kolom yang salah sampai ke pelatih teknik.
        ReadinessEntry::factory()->create([
            'athlete_id' => $this->atlet->id,
            'entry_date' => '2026-11-22',
            'complaint' => true,
            'complaint_note' => self::CATATAN,
            'z_score' => -0.40,
            'status' => ReadinessStatus::Merah,
            'status_tanpa_keluhan' => ReadinessStatus::Hijau,
        ]);

        ReadinessEntry::factory()->create([
            'athlete_id' => $this->atlet->id,
            'entry_date' => '2026-11-21',
            'status' => ReadinessStatus::Kuning,
            'status_tanpa_keluhan' => ReadinessStatus::Kuning,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function buka(User $user, ?Athlete $atlet = null)
    {
        return $this->actingAs($user)
            ->getJson('/api/readiness/atlet/'.($atlet ?? $this->atlet)->id.'/series');
    }

    public function test_pelatih_fisik_menerima_keluhan(): void
    {
        $respons = $this->buka(User::factory()->role(Role::PelatihFisik)->create())->assertOk();

        $respons->assertJsonPath('data.1.complaint', true)
            ->assertJsonPath('data.1.complaint_note', self::CATATAN)
            ->assertJsonPath('data.1.status', 'merah');
    }

    public function test_pelatih_teknik_tidak_menerima_keluhan(): void
    {
        $respons = $this->buka(User::factory()->role(Role::PelatihTeknik)->create())->assertOk();

        $respons->assertJsonCount(2, 'data')
            ->assertJsonMissingPath('data.0.complaint')
            ->assertJsonMissingPath('data.0.complaint_note')
            ->assertJsonMissingPath('data.1.complaint')
            ->assertJsonMissingPath('data.1.complaint_note');

        $this->assertStringNotContainsString(self::CATATAN, $respons->getContent());
    }

    public function test_pelatih_teknik_menerima_status_tanpa_keluhan(): void
    {
        $respons = $this->buka(User::factory()->role(Role::PelatihTeknik)->create())->assertOk();

        // Urut tertua dulu: indeks 1 adalah 2026-11-22, entri yang berkeluhan.
        $respons->assertJsonPath('data.1.entry_date', '2026-11-22')
            ->assertJsonPath('data.1.status', 'hijau');

        $this->assertStringNotContainsString('merah', $respons->getContent());
    }

    public function test_atlet_menerima_seri_miliknya_beserta_keluhan(): void
    {
        $user = User::factory()->role(Role::Atlet)->forAthlete($this->atlet)->create();

        $this->buka($user)->assertOk()
            ->assertJsonPath('data.1.complaint_note', self::CATATAN);
    }

    public function test_atlet_hanya_menerima_miliknya(): void
    {
        $lain = Athlete::factory()->create();
        $user = User::factory()->role(Role::Atlet)->forAthlete($lain)->create();

        $this->buka($user)->assertForbidden();
    }

    public function test_manajemen_tidak_bisa_membuka_seri_per_atlet(): void
    {
        $this->buka(User::factory()->role(Role::Manajemen)->create())->assertForbidden();
    }

    public function test_seri_urut_dari_yang_tertua(): void
    {
        $this->buka(User::factory()->role(Role::PelatihFisik)->create())
            ->assertJsonPath('data.0.entry_date', '2026-11-21')
            ->assertJsonPath('data.1.entry_date', '2026-11-22');
    }

    public function test_tamu_ditolak(): void
    {
        $this->getJson("/api/readiness/atlet/{$this->atlet->id}/series")->assertUnauthorized();
    }
}
