<?php

namespace Tests\Feature\Readiness;

use App\Enums\QuestionnaireStatus;
use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\ReadinessQuestionnaire;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Mesin status kuesioner dari docs/desain-p4-readiness.md K-2.
 *
 *   [draft] --terbitkan--> [aktif] --kunci--> [terkunci]
 *                             |                   |
 *                             +---versi baru------+--> draft berikutnya,
 *                                                      versi lama jadi arsip
 */
class QuestionnaireVersioningTest extends TestCase
{
    use RefreshDatabase;

    private function pelatih(): User
    {
        return User::factory()->role(Role::PelatihFisik)->create();
    }

    public function test_kuesioner_baru_berstatus_draft_dan_bernomor_versi_urut(): void
    {
        $pelatih = $this->pelatih();

        $this->actingAs($pelatih)->post('/kuesioner', [
            'title' => 'Versi pertama',
            'questions' => [
                ['text' => 'Kualitas tidur', 'scale_min' => 1, 'scale_max' => 5, 'higher_is_better' => 1],
            ],
        ])->assertRedirect();

        $pertama = ReadinessQuestionnaire::firstOrFail();

        $this->assertSame(1, $pertama->version);
        $this->assertSame(QuestionnaireStatus::Draft, $pertama->status());
        $this->assertFalse($pertama->is_active);
        $this->assertCount(1, $pertama->questions);
    }

    public function test_draft_masih_bisa_diubah(): void
    {
        $pelatih = $this->pelatih();
        $kuesioner = ReadinessQuestionnaire::factory()->draft()->create();

        $this->actingAs($pelatih)->put("/kuesioner/{$kuesioner->id}", [
            'title' => 'Judul baru',
            'questions' => [
                ['text' => 'Nyeri otot', 'scale_min' => 1, 'scale_max' => 5, 'higher_is_better' => 0],
                ['text' => 'Tingkat stres', 'scale_min' => 1, 'scale_max' => 5, 'higher_is_better' => 0],
            ],
        ])->assertRedirect();

        $kuesioner->refresh()->load('questions');

        $this->assertSame('Judul baru', $kuesioner->title);
        $this->assertCount(2, $kuesioner->questions);
        $this->assertFalse($kuesioner->questions->first()->higher_is_better);
    }

    public function test_draft_tanpa_pertanyaan_tidak_bisa_diterbitkan(): void
    {
        $pelatih = $this->pelatih();
        $kuesioner = ReadinessQuestionnaire::factory()->draft()->create();
        $kuesioner->questions()->delete();

        $this->actingAs($pelatih)
            ->post("/kuesioner/{$kuesioner->id}/terbitkan")
            ->assertSessionHasErrors('questions');

        $this->assertSame(QuestionnaireStatus::Draft, $kuesioner->refresh()->status());
    }

    public function test_menerbitkan_versi_baru_menonaktifkan_versi_lama(): void
    {
        $pelatih = $this->pelatih();
        $lama = ReadinessQuestionnaire::factory()->active()->create();
        $baru = ReadinessQuestionnaire::factory()->draft()->create(['version' => 2]);

        $this->actingAs($pelatih)->post("/kuesioner/{$baru->id}/terbitkan")->assertRedirect();

        $this->assertSame(QuestionnaireStatus::Aktif, $baru->refresh()->status());
        $this->assertSame(QuestionnaireStatus::Arsip, $lama->refresh()->status());

        // Invarian: hanya boleh ada satu kuesioner aktif.
        $this->assertSame(1, ReadinessQuestionnaire::where('is_active', true)->count());
    }

    public function test_kuesioner_aktif_tidak_bisa_diubah_langsung(): void
    {
        $pelatih = $this->pelatih();
        $kuesioner = ReadinessQuestionnaire::factory()->active()->create(['title' => 'Asli']);

        $this->actingAs($pelatih)->put("/kuesioner/{$kuesioner->id}", [
            'title' => 'Diubah diam diam',
            'questions' => [
                ['text' => 'Apa saja', 'scale_min' => 1, 'scale_max' => 5, 'higher_is_better' => 1],
            ],
        ])->assertStatus(403);

        $this->assertSame('Asli', $kuesioner->refresh()->title);
    }

    public function test_kuesioner_terkunci_tidak_bisa_diubah_maupun_dibuka(): void
    {
        $pelatih = $this->pelatih();
        $kuesioner = ReadinessQuestionnaire::factory()->locked()->create(['title' => 'Terkunci']);

        $this->actingAs($pelatih)->put("/kuesioner/{$kuesioner->id}", [
            'title' => 'Coba ubah',
            'questions' => [
                ['text' => 'Apa saja', 'scale_min' => 1, 'scale_max' => 5, 'higher_is_better' => 1],
            ],
        ])->assertStatus(403);

        $this->actingAs($pelatih)->delete("/kuesioner/{$kuesioner->id}")->assertStatus(403);

        $kuesioner->refresh();

        $this->assertSame('Terkunci', $kuesioner->title);
        $this->assertNotNull($kuesioner->locked_at);
        $this->assertSame(QuestionnaireStatus::Terkunci, $kuesioner->status());
    }

    public function test_draft_boleh_dihapus_tapi_yang_sudah_terbit_tidak(): void
    {
        $pelatih = $this->pelatih();
        $draft = ReadinessQuestionnaire::factory()->draft()->create();
        $aktif = ReadinessQuestionnaire::factory()->active()->create(['version' => 2]);

        $this->actingAs($pelatih)->delete("/kuesioner/{$draft->id}")->assertRedirect('/kuesioner');
        $this->actingAs($pelatih)->delete("/kuesioner/{$aktif->id}")->assertStatus(403);

        $this->assertDatabaseMissing('readiness_questionnaires', ['id' => $draft->id]);
        $this->assertDatabaseHas('readiness_questionnaires', ['id' => $aktif->id]);
    }

    public function test_versi_baru_menyalin_pertanyaan_versi_terkunci_sebagai_draft(): void
    {
        $pelatih = $this->pelatih();
        $terkunci = ReadinessQuestionnaire::factory()->locked()->create();
        $jumlahPertanyaan = $terkunci->questions()->count();

        $this->actingAs($pelatih)
            ->post("/kuesioner/{$terkunci->id}/versi-baru")
            ->assertRedirect();

        $baru = ReadinessQuestionnaire::where('version', '>', $terkunci->version)->firstOrFail();

        $this->assertSame(QuestionnaireStatus::Draft, $baru->status());
        $this->assertCount($jumlahPertanyaan, $baru->questions);
        $this->assertSame(
            $terkunci->questions()->orderBy('order')->pluck('text')->all(),
            $baru->questions()->orderBy('order')->pluck('text')->all()
        );

        // Versi terkunci tidak ikut berubah.
        $this->assertSame(QuestionnaireStatus::Terkunci, $terkunci->refresh()->status());
    }

    public function test_penerbitan_dan_penguncian_tercatat_di_audit_log(): void
    {
        $pelatih = $this->pelatih();
        $kuesioner = ReadinessQuestionnaire::factory()->draft()->create();

        $this->actingAs($pelatih)->post("/kuesioner/{$kuesioner->id}/terbitkan");
        $this->actingAs($pelatih)->post("/kuesioner/{$kuesioner->id}/kunci");

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $pelatih->id,
            'action' => 'kuesioner.diterbitkan',
            'auditable_id' => $kuesioner->id,
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $pelatih->id,
            'action' => 'kuesioner.dikunci',
            'auditable_id' => $kuesioner->id,
        ]);

        $this->assertSame(2, AuditLog::count());
    }

    public function test_draft_tidak_bisa_langsung_dikunci(): void
    {
        $pelatih = $this->pelatih();
        $kuesioner = ReadinessQuestionnaire::factory()->draft()->create();

        $this->actingAs($pelatih)->post("/kuesioner/{$kuesioner->id}/kunci")->assertStatus(403);

        $this->assertNull($kuesioner->refresh()->locked_at);
    }

    public function test_skala_pertanyaan_divalidasi(): void
    {
        $pelatih = $this->pelatih();

        $this->actingAs($pelatih)->post('/kuesioner', [
            'title' => 'Skala terbalik',
            'questions' => [
                ['text' => 'Salah skala', 'scale_min' => 5, 'scale_max' => 1, 'higher_is_better' => 1],
            ],
        ])->assertSessionHasErrors('questions.0.scale_max');

        $this->assertDatabaseCount('readiness_questionnaires', 0);
    }
}
