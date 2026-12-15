<?php

namespace Tests\Feature\Dashboard;

use App\Enums\KeputusanPelatih;
use App\Enums\ReadinessStatus;
use App\Enums\Role;
use App\Models\Athlete;
use App\Models\ReadinessAnswer;
use App\Models\ReadinessEntry;
use App\Models\ReadinessQuestionnaire;
use App\Models\RecoveryDecision;
use App\Models\User;
use App\Support\Pemulihan\EvaluasiKeputusan;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Langkah "keputusan pelatih" dan "evaluasi" pada kerangka konseptual.
 */
class KeputusanPelatihTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-16 07:00 Asia/Jakarta');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function isi(Athlete $a, string $tanggal, int $nilai = 3): void
    {
        $k = ReadinessQuestionnaire::query()->first() ?? ReadinessQuestionnaire::factory()->active()->create();
        $e = ReadinessEntry::factory()->create([
            'athlete_id' => $a->id, 'questionnaire_id' => $k->id, 'entry_date' => $tanggal,
            'status' => ReadinessStatus::Kuning, 'status_tanpa_keluhan' => ReadinessStatus::Kuning,
        ]);
        foreach ($k->questions as $q) {
            ReadinessAnswer::query()->create(['entry_id' => $e->id, 'question_id' => $q->id, 'value' => $nilai]);
        }
    }

    public function test_hasil_dibaca_dari_arah_keesokan_harinya(): void
    {
        $this->assertSame('membaik', EvaluasiKeputusan::hasil('pulihkan', 'kurangi'));
        $this->assertSame('tetap', EvaluasiKeputusan::hasil('kurangi', 'kurangi'));
        $this->assertSame('memburuk', EvaluasiKeputusan::hasil('kurangi', 'pulihkan'));
        $this->assertSame('belum', EvaluasiKeputusan::hasil('kurangi', null));
    }

    public function test_pelatih_fisik_mencatat_keputusan_dan_arahnya_dihitung_ulang(): void
    {
        $a = Athlete::factory()->create();
        $this->isi($a, '2026-12-16');
        $fisik = User::factory()->role(Role::PelatihFisik)->create();

        $this->actingAs($fisik)->post(route('pemulihan.keputusan', $a), ['keputusan' => 'disesuaikan', 'catatan' => 'Volume separuh', 'arah' => 'lanjut'])
            ->assertRedirect();

        $d = RecoveryDecision::query()->sole();
        $this->assertSame(KeputusanPelatih::Disesuaikan, $d->keputusan);
        $this->assertSame('Volume separuh', $d->catatan);
        $this->assertNotSame('', $d->arah);

        // Mengubah keputusan di hari yang sama memperbarui baris yang sama.
        $this->actingAs($fisik)->post(route('pemulihan.keputusan', $a), ['keputusan' => 'diikuti']);
        $this->assertSame(1, RecoveryDecision::query()->count());
    }

    public function test_hanya_pelatih_fisik_dan_hanya_bila_atlet_sudah_mengisi(): void
    {
        $a = Athlete::factory()->create();
        $teknik = User::factory()->role(Role::PelatihTeknik)->create();
        $fisik = User::factory()->role(Role::PelatihFisik)->create();

        $this->actingAs($teknik)->post(route('pemulihan.keputusan', $a), ['keputusan' => 'diikuti'])->assertForbidden();
        $this->actingAs($fisik)->post(route('pemulihan.keputusan', $a), ['keputusan' => 'diikuti'])->assertSessionHasErrors('keputusan');
        $this->assertSame(0, RecoveryDecision::query()->count());
    }

    public function test_rekap_pemulihan_menampilkan_tabel_evaluasi(): void
    {
        $a = Athlete::factory()->create();
        $this->isi($a, '2026-12-15');
        $this->isi($a, '2026-12-16');
        RecoveryDecision::query()->create(['athlete_id' => $a->id, 'decided_for' => '2026-12-15', 'arah' => 'pulihkan', 'keputusan' => 'diikuti']);

        $this->actingAs(User::factory()->role(Role::PelatihFisik)->create())->get('/dasbor/pemulihan')
            ->assertOk()->assertSee('Keputusan pelatih dan hasilnya')->assertSee('Tidak diikuti');
    }
}
