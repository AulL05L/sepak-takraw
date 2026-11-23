<?php

namespace Tests\Feature\Readiness;

use App\Enums\Role;
use App\Models\Athlete;
use App\Models\AuditLog;
use App\Models\ReadinessEntry;
use App\Models\ReadinessQuestionnaire;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Pelatih fisik mengisi readiness atas nama atlet yang tidak punya ponsel.
 */
class OnBehalfTest extends TestCase
{
    use RefreshDatabase;

    private Athlete $atlet;

    private User $pelatih;

    private ReadinessQuestionnaire $kuesioner;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-11-23 08:00 Asia/Jakarta');

        $this->atlet = Athlete::factory()->create();
        $this->pelatih = User::factory()->role(Role::PelatihFisik)->create();
        $this->kuesioner = ReadinessQuestionnaire::factory()->active()->create();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /** @return array<int, int> */
    private function jawaban(int $nilai = 4): array
    {
        return $this->kuesioner->questions->mapWithKeys(fn ($q) => [$q->id => $nilai])->all();
    }

    public function test_pelatih_fisik_mengisi_untuk_atlet(): void
    {
        $this->actingAs($this->pelatih)
            ->post("/readiness/atlet/{$this->atlet->id}", ['answers' => $this->jawaban()])
            ->assertRedirect("/readiness/atlet/{$this->atlet->id}");

        $entri = ReadinessEntry::query()->sole();

        $this->assertSame($this->atlet->id, $entri->athlete_id);
        $this->assertSame($this->pelatih->id, $entri->filled_by_user_id);
        $this->assertFalse($entri->filled_by_self);
        $this->assertSame('2026-11-23', $entri->entry_date->toDateString());
        $this->assertCount($this->kuesioner->questions->count(), $entri->answers);
    }

    public function test_pengisian_atas_nama_tercatat_di_audit_log(): void
    {
        $this->actingAs($this->pelatih)
            ->post("/readiness/atlet/{$this->atlet->id}", [
                'answers' => $this->jawaban(),
                'complaint' => '1',
                'complaint_note' => 'Nyeri lutut kanan',
            ])
            ->assertRedirect();

        $baris = AuditLog::query()->where('action', 'readiness.diisi_atas_nama')->sole();
        $entri = ReadinessEntry::query()->sole();

        $this->assertSame($this->pelatih->id, $baris->user_id);
        $this->assertSame($entri->getMorphClass(), $baris->auditable_type);
        $this->assertSame($entri->id, $baris->auditable_id);
        $this->assertSame($this->atlet->id, $baris->context['athlete_id']);

        $this->assertArrayNotHasKey('complaint', $baris->context);
        $this->assertArrayNotHasKey('complaint_note', $baris->context);
        // Tidak bocor lewat nilai maupun lewat bentuk mentah di database.
        $mentah = (string) $baris->getRawOriginal('context');
        $this->assertStringNotContainsString('lutut', $mentah);
        $this->assertStringNotContainsString('complaint', $mentah);
    }

    public function test_peran_lain_ditolak(): void
    {
        $lain = [
            'pelatih teknik' => User::factory()->role(Role::PelatihTeknik)->create(),
            'manajemen' => User::factory()->role(Role::Manajemen)->create(),
            'atlet lain' => User::factory()->forAthlete(Athlete::factory()->create())->create(),
        ];

        foreach ($lain as $nama => $akun) {
            $this->actingAs($akun)
                ->post("/readiness/atlet/{$this->atlet->id}", ['answers' => $this->jawaban()])
                ->assertForbidden("{$nama} seharusnya 403");
        }

        $this->assertSame(0, ReadinessEntry::query()->count());
        $this->assertSame(0, AuditLog::query()->count());
    }

    public function test_atlet_tidak_bisa_mengisi_untuk_atlet_lain(): void
    {
        $akunLain = User::factory()->forAthlete(Athlete::factory()->create())->create();

        // Tanpa jawaban sama sekali: harus 403, bukan 422.
        $this->actingAs($akunLain)
            ->post("/readiness/atlet/{$this->atlet->id}", [])
            ->assertForbidden();
    }

    public function test_atlet_tidak_bisa_memakai_rute_ini_untuk_dirinya_sendiri(): void
    {
        $akun = User::factory()->forAthlete($this->atlet)->create();

        $this->actingAs($akun)
            ->post("/readiness/atlet/{$this->atlet->id}", ['answers' => $this->jawaban()])
            ->assertForbidden();
    }

    public function test_entri_ganda_di_hari_yang_sama_ditolak_dengan_pesan(): void
    {
        $this->actingAs($this->pelatih)
            ->post("/readiness/atlet/{$this->atlet->id}", ['answers' => $this->jawaban()]);

        $this->actingAs($this->pelatih)
            ->post("/readiness/atlet/{$this->atlet->id}", ['answers' => $this->jawaban()])
            ->assertSessionHasErrors('entry_date');

        $this->assertSame(1, ReadinessEntry::query()->count());
        $this->assertSame(1, AuditLog::query()->count());
    }

    public function test_pelatih_fisik_melihat_form_untuk_atlet(): void
    {
        $this->actingAs($this->pelatih)
            ->get("/readiness/atlet/{$this->atlet->id}")
            ->assertOk()
            ->assertSee($this->atlet->code);
    }

    public function test_peran_lain_ditolak_di_layar_pengisian(): void
    {
        $lain = [
            'pelatih teknik' => User::factory()->role(Role::PelatihTeknik)->create(),
            'atlet' => User::factory()->forAthlete($this->atlet)->create(),
            'atlet lain' => User::factory()->forAthlete(Athlete::factory()->create())->create(),
        ];

        foreach ($lain as $nama => $akun) {
            $this->actingAs($akun)
                ->get("/readiness/atlet/{$this->atlet->id}")
                ->assertForbidden("{$nama} seharusnya 403 di layar pengisian");
        }
    }

    public function test_dua_jalur_menghasilkan_nilai_turunan_yang_sama(): void
    {
        $atletA = Athlete::factory()->create();
        $atletB = Athlete::factory()->create();
        $akunA = User::factory()->forAthlete($atletA)->create();

        // Riwayat identik: 20 hari sebelum hari pengisian, skor berpola sama.
        $pola = [2.1, 3.4, 2.8, 4.0, 3.1, 2.5, 3.9, 3.3, 2.7, 4.2, 3.0, 2.6, 3.6, 3.8, 2.9, 3.2, 4.1, 2.4, 3.5, 3.7];
        foreach ([$atletA, $atletB] as $atlet) {
            foreach ($pola as $i => $skor) {
                ReadinessEntry::factory()->create([
                    'athlete_id' => $atlet->id,
                    'questionnaire_id' => $this->kuesioner->id,
                    'entry_date' => Carbon::now()->subDays($i + 1)->toDateString(),
                    'score' => $skor,
                ]);
            }
        }

        $isian = [
            'answers' => $this->jawaban(2),
            'complaint' => '1',
            'complaint_note' => 'Nyeri bahu kiri',
        ];

        $this->actingAs($akunA)->post('/readiness', $isian)->assertRedirect('/readiness');
        $this->actingAs($this->pelatih)->post("/readiness/atlet/{$atletB->id}", $isian)->assertRedirect();

        $kolom = [
            'score', 'baseline_mean', 'baseline_sd', 'baseline_n', 'z_score',
            'status', 'status_tanpa_keluhan', 'rule_version',
        ];
        $ambil = fn (Athlete $atlet): array => (array) DB::table('readiness_entries')
            ->where('athlete_id', $atlet->id)
            ->whereDate('entry_date', Carbon::now()->toDateString())
            ->first();

        $a = $ambil($atletA);
        $b = $ambil($atletB);

        // Baseline benar-benar terhitung, bukan sama-sama kosong.
        $this->assertSame(20, (int) $a['baseline_n']);
        $this->assertNotNull($a['z_score']);

        foreach ($kolom as $nama) {
            $this->assertSame($a[$nama], $b[$nama], "kolom {$nama} berbeda antar jalur");
        }

        $this->assertTrue((bool) $a['filled_by_self']);
        $this->assertFalse((bool) $b['filled_by_self']);
        $this->assertSame($akunA->id, (int) $a['filled_by_user_id']);
        $this->assertSame($this->pelatih->id, (int) $b['filled_by_user_id']);
    }
}
