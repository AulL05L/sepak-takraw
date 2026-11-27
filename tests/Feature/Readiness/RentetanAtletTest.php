<?php

namespace Tests\Feature\Readiness;

use App\Enums\ReadinessStatus;
use App\Enums\Role;
use App\Models\Athlete;
use App\Models\ReadinessEntry;
use App\Models\ReadinessQuestionnaire;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Layar readiness adalah satu-satunya layar yang dibuka atlet setiap hari, dan
 * sesudah mengisi ia hanya memuat satu kartu kecil lalu kosong. Rentetan tujuh
 * hari mengisi ruang itu dengan datanya sendiri. Bukan hiasan: baseline
 * pribadi baru terbentuk setelah 14 hari terisi, jadi kesinambungan pengisian
 * menentukan datanya cukup atau tidak untuk penelitian.
 */
class RentetanAtletTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-27 07:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_hari_terlewat_tetap_satu_baris(): void
    {
        [$atlet, $akun] = $this->atlet();
        $kuesioner = ReadinessQuestionnaire::factory()->active()->create();

        // Terisi lima dari tujuh hari: 22 dan 25 November sengaja dilewati.
        foreach (['2026-11-21', '2026-11-23', '2026-11-24', '2026-11-26', '2026-11-27'] as $tgl) {
            ReadinessEntry::factory()->create([
                'athlete_id' => $atlet->id,
                'questionnaire_id' => $kuesioner->id,
                'entry_date' => $tgl,
                'status' => ReadinessStatus::Hijau,
            ]);
        }

        $respons = $this->actingAs($akun)->get('/readiness')->assertOk();

        $riwayat = $respons->viewData('riwayat');

        $this->assertCount(7, $riwayat, 'Selalu tujuh baris, termasuk hari yang terlewat.');
        $this->assertSame(5, collect($riwayat)->where('terisi', true)->count());
        $this->assertSame('2026-11-21', $riwayat[0]['tanggal']->toDateString());
        $this->assertSame('2026-11-27', $riwayat[6]['tanggal']->toDateString());
        $respons->assertSee('Terisi 5 dari 7 hari');
    }

    public function test_tujuh_hari_penuh_disebut_berturut_turut(): void
    {
        [$atlet, $akun] = $this->atlet();
        $kuesioner = ReadinessQuestionnaire::factory()->active()->create();

        foreach (range(0, 6) as $i) {
            ReadinessEntry::factory()->create([
                'athlete_id' => $atlet->id,
                'questionnaire_id' => $kuesioner->id,
                'entry_date' => Carbon::parse('2026-11-21')->addDays($i)->toDateString(),
            ]);
        }

        $this->actingAs($akun)->get('/readiness')->assertOk()
            ->assertSee('Terisi 7 dari 7 hari')
            ->assertSee('Tujuh hari berturut-turut');
    }

    /**
     * Riwayat hanya milik atlet yang membuka layarnya sendiri. Saat pelatih
     * mengisi atas nama atlet, rentetan itu bukan miliknya.
     */
    public function test_layar_isi_atas_nama_tidak_menampilkan_rentetan(): void
    {
        [$atlet] = $this->atlet();
        ReadinessQuestionnaire::factory()->active()->create();
        $pelatih = User::factory()->role(Role::PelatihFisik)->create();

        $this->actingAs($pelatih)->get("/readiness/atlet/{$atlet->id}")->assertOk()
            ->assertDontSee('Tujuh hari terakhir');
    }

    /** @return array{0: Athlete, 1: User} */
    private function atlet(): array
    {
        $atlet = Athlete::factory()->create();

        return [$atlet, User::factory()->role(Role::Atlet)->create(['athlete_id' => $atlet->id])];
    }
}
