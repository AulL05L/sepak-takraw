<?php

namespace Tests\Feature\Tests;

use App\Enums\CalcType;
use App\Enums\Role;
use App\Models\Athlete;
use App\Models\AuditLog;
use App\Models\ProcessTiming;
use App\Models\TestItem;
use App\Models\TestResult;
use App\Models\TestSession;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Isi hasil tes model tabel: atlet ke bawah, item tes ke samping, sekali simpan.
 * Dibuat untuk pelatih yang terbiasa dengan Excel. Aturan angkanya harus sama
 * persis dengan formulir per atlet, karena keduanya menulis ke tabel yang sama.
 */
class IsiTabelTest extends TestCase
{
    use RefreshDatabase;

    private User $pelatih;

    private TestSession $sesi;

    private Athlete $a;

    private Athlete $b;

    private TestItem $lompat;

    private TestItem $lari;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-27 09:00 Asia/Jakarta');

        $this->pelatih = User::factory()->role(Role::PelatihFisik)->create();
        $this->sesi = TestSession::factory()->create(['label' => 'Tes Desember']);
        [$this->a, $this->b] = [Athlete::factory()->create(['code' => 'A01']), Athlete::factory()->create(['code' => 'A02'])];
        $this->lompat = TestItem::factory()->create(['name' => 'Vertical jump', 'unit' => 'cm']);
        $this->lari = TestItem::factory()->create(['name' => 'Sprint 20 m', 'unit' => 'detik', 'biomotor' => 'Speed', 'higher_is_better' => false]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function alamat(): string
    {
        return "/tes/{$this->sesi->id}/isi-tabel";
    }

    private function simpan(array $hasil, array $tambahan = ['_akhir' => '1']): TestResponse
    {
        return $this->actingAs($this->pelatih)->from($this->alamat())->post($this->alamat(), ['hasil' => $hasil] + $tambahan);
    }

    private function galat(TestResponse $r): string
    {
        $r->assertRedirect($this->alamat())->assertSessionHasErrorsIn('hasil_tes');

        return implode(' | ', session('errors')->getBag('hasil_tes')->all());
    }

    public function test_tabel_memuat_semua_atlet_aktif_dan_semua_item_cabornya(): void
    {
        $lain = Athlete::factory()->create(['code' => 'B09', 'sport' => 'karate']);
        $berhenti = Athlete::factory()->create(['code' => 'A09', 'is_active' => false]);
        $khusus = TestItem::factory()->create(['name' => 'Tendangan karate', 'sport' => 'karate']);
        TestResult::factory()->create([
            'test_session_id' => $this->sesi->id, 'athlete_id' => $this->a->id, 'test_item_id' => $this->lari->id,
            'inputs' => ['value' => '3.36'], 'value' => 3.36,
        ]);

        $r = $this->actingAs($this->pelatih)->get($this->alamat())->assertOk()
            ->assertSee('A01')->assertSee('A02')->assertSee('Vertical jump')->assertSee('Sprint 20 m')
            ->assertDontSee('B09')->assertDontSee('A09')->assertDontSee('Tendangan karate');

        $r->assertSee("name=\"hasil[{$this->b->id}][{$this->lompat->id}][value]\"", false);
        // Angka tampil dengan koma, seperti di Excel berbahasa Indonesia.
        $r->assertSee('value="3,36"', false);
    }

    public function test_semua_jenis_item_punya_kolomnya(): void
    {
        $kaki = TestItem::factory()->bilateral()->create(['name' => '1 Leg Balance']);
        $rast = TestItem::factory()->create(['name' => 'RAST', 'unit' => 'watt', 'calc_type' => CalcType::Rast]);
        $bleep = TestItem::factory()->create(['name' => 'Bleep', 'calc_type' => CalcType::Bleep]);
        $rm = TestItem::factory()->create(['name' => '1RM Leg Extension', 'unit' => 'kg', 'calc_type' => CalcType::Epley, 'is_bilateral' => true]);

        $r = $this->actingAs($this->pelatih)->get($this->alamat())->assertOk();
        $awal = "name=\"hasil[{$this->a->id}]";
        foreach (["[{$kaki->id}][kanan][value]", "[{$kaki->id}][kiri][value]", "[{$rast->id}][times][0]", "[{$rast->id}][times][5]",
            "[{$bleep->id}][level]", "[{$bleep->id}][shuttle]", "[{$rm->id}][kiri][load]", "[{$rm->id}][kanan][reps]"] as $nama) {
            $r->assertSee($awal.$nama.'"', false);
        }
    }

    public function test_sekali_simpan_untuk_banyak_atlet_dan_nilainya_sama_dengan_formulir_per_atlet(): void
    {
        $rm = TestItem::factory()->create(['name' => '1RM Squat', 'unit' => 'kg', 'calc_type' => CalcType::Epley]);
        $isi = [$this->lompat->id => ['value' => '53,9'], $rm->id => ['load' => '62,5', 'reps' => '6']];

        $this->simpan([$this->a->id => $isi, $this->b->id => [$this->lari->id => ['value' => '3.4']]])
            ->assertRedirect($this->alamat())
            ->assertSessionHas('status', '3 hasil tes dari 2 atlet tersimpan.');

        $this->assertDatabaseCount('test_results', 3);
        // Koma disimpan sebagai titik supaya kalkulator dan formulir per atlet membacanya.
        $lompat = TestResult::query()->where(['athlete_id' => $this->a->id, 'test_item_id' => $this->lompat->id])->sole();
        $this->assertSame(['value' => '53.9'], $lompat->inputs);
        $this->assertEqualsWithDelta(53.9, (float) $lompat->value, 0.001);

        $lewatTabel = (float) TestResult::query()->where(['athlete_id' => $this->a->id, 'test_item_id' => $rm->id])->value('value');
        $this->actingAs($this->pelatih)->post("/tes/{$this->sesi->id}/atlet/{$this->b->id}", [
            'hasil' => [$rm->id => ['load' => '62.5', 'reps' => '6']],
        ]);
        $lewatFormulir = (float) TestResult::query()->where(['athlete_id' => $this->b->id, 'test_item_id' => $rm->id])->value('value');
        $this->assertGreaterThan(62.5, $lewatTabel);
        $this->assertSame($lewatFormulir, $lewatTabel);

        // Jejak audit per atlet, sama seperti formulir per atlet.
        $this->assertSame(1, AuditLog::query()->where('action', 'tes.hasil_dicatat')->where('auditable_id', $this->a->id)->count());
    }

    public function test_satu_sel_salah_tidak_ada_yang_tersimpan_dan_sel_itu_ditandai(): void
    {
        $r = $this->simpan([
            $this->a->id => [$this->lompat->id => ['value' => '53,9']],
            $this->b->id => [$this->lari->id => ['value' => '3360']],
        ]);

        $this->assertStringContainsString('A02, Sprint 20 m: nilai harus antara', $this->galat($r));
        $this->assertDatabaseCount('test_results', 0);

        $html = $this->actingAs($this->pelatih)->followingRedirects()->from($this->alamat())->post($this->alamat(), [
            'hasil' => [$this->a->id => [$this->lompat->id => ['value' => '53,9']], $this->b->id => [$this->lari->id => ['value' => '3360']]],
            '_akhir' => '1',
        ])->assertOk()->getContent();

        // Isian yang benar tidak hilang, dan hanya satu sel yang ditandai salah.
        $this->assertStringContainsString('value="53,9"', $html);
        $this->assertStringContainsString('value="3360"', $html);
        $this->assertSame(1, substr_count($html, 'aria-invalid="true"'));
    }

    public function test_setengah_terisi_dan_bukan_angka_ditolak(): void
    {
        $bleep = TestItem::factory()->create(['name' => 'Bleep', 'calc_type' => CalcType::Bleep]);

        $this->assertStringContainsString('A01, Bleep: isi level dan shuttle', $this->galat(
            $this->simpan([$this->a->id => [$bleep->id => ['level' => '9', 'shuttle' => '']]])));
        $this->assertStringContainsString('A01, Vertical jump: semua isian harus berupa angka', $this->galat(
            $this->simpan([$this->a->id => [$this->lompat->id => ['value' => 'sakit']]])));
        $this->assertStringContainsString('harus berupa angka', $this->galat(
            $this->simpan([$this->a->id => [$this->lompat->id => ['value' => '1.053,9']]])));
        $this->assertDatabaseCount('test_results', 0);
    }

    public function test_sel_kosong_dilewati_tetapi_hasil_lama_tidak_bisa_dikosongkan(): void
    {
        TestResult::factory()->create([
            'test_session_id' => $this->sesi->id, 'athlete_id' => $this->a->id, 'test_item_id' => $this->lompat->id,
            'inputs' => ['value' => '50'], 'value' => 50,
        ]);

        $this->simpan([$this->b->id => [$this->lompat->id => ['value' => '']]])
            ->assertSessionHas('status', 'Tidak ada isian yang disimpan.');

        // Diam-diam mengembalikan angka lama akan membingungkan, jadi dikatakan.
        $this->assertStringContainsString('A01, Vertical jump: hasil yang sudah tersimpan tidak bisa dikosongkan', $this->galat(
            $this->simpan([$this->a->id => [$this->lompat->id => ['value' => '']]])));
        $this->assertSame('50.00', TestResult::query()->sole()->value);
    }

    public function test_atlet_cabor_lain_dan_item_cabor_lain_ditolak(): void
    {
        $lain = Athlete::factory()->create(['code' => 'B09', 'sport' => 'karate']);
        $khusus = TestItem::factory()->create(['sport' => 'karate']);

        $pesan = $this->galat($this->simpan([$lain->id => [$this->lompat->id => ['value' => '50']]]));
        $this->assertStringContainsString('bukan bagian dari sesi tes ini', $pesan);
        $this->assertStringNotContainsString('B09', $pesan);
        $this->assertStringContainsString('tidak dikenal', $this->galat(
            $this->simpan([$this->a->id => [$khusus->id => ['value' => '50']]])));
        $this->assertDatabaseCount('test_results', 0);
    }

    public function test_atlet_nonaktif_hanya_bisa_disunting_yang_sudah_ada(): void
    {
        $this->a->update(['is_active' => false]);
        TestResult::factory()->create([
            'test_session_id' => $this->sesi->id, 'athlete_id' => $this->a->id, 'test_item_id' => $this->lompat->id,
            'inputs' => ['value' => '50'], 'value' => 50,
        ]);

        $this->simpan([$this->a->id => [$this->lompat->id => ['value' => '51']]])->assertSessionHasNoErrors();
        $this->assertStringContainsString('nonaktif', $this->galat(
            $this->simpan([$this->a->id => [$this->lari->id => ['value' => '3,4']]])));
        $this->assertDatabaseCount('test_results', 1);
        $this->assertSame('51.00', TestResult::query()->sole()->value);
    }

    /** PHP memotong isian di atas max_input_vars tanpa galat; penanda di ujung formulir ikut hilang. */
    public function test_kiriman_yang_terpotong_ditolak(): void
    {
        $this->assertStringContainsString('terlalu banyak', $this->galat(
            $this->simpan([$this->a->id => [$this->lompat->id => ['value' => '50']]], [])));
        $this->assertDatabaseCount('test_results', 0);
    }

    public function test_hanya_pelatih_fisik(): void
    {
        $atlet = User::factory()->forAthlete($this->a)->create();
        foreach ([User::factory()->role(Role::PelatihTeknik)->create(), $atlet] as $orang) {
            $this->actingAs($orang)->get($this->alamat())->assertForbidden();
            $this->actingAs($orang)->post($this->alamat(), ['hasil' => [$this->a->id => [$this->lompat->id => ['value' => '50']]], '_akhir' => '1'])->assertForbidden();
            $this->actingAs($orang)->get("/tes/{$this->sesi->id}")->assertOk()->assertDontSee('isi-tabel');
        }
        $this->assertDatabaseCount('test_results', 0);

        $this->actingAs($this->pelatih)->get("/tes/{$this->sesi->id}")->assertOk()->assertSee($this->alamat(), false);
        $this->actingAs($this->pelatih)->get('/tes')->assertOk()->assertSee($this->alamat(), false);
    }

    /** Uji efektivitas membandingkan waktu PER ATLET, jadi waktu tabel dibagi jumlah atletnya. */
    public function test_waktu_pengisian_dicatat_per_atlet(): void
    {
        $this->simpan([
            $this->a->id => [$this->lompat->id => ['value' => '50']],
            $this->b->id => [$this->lompat->id => ['value' => '51']],
        ], ['_akhir' => '1', 'waktu_mulai' => (string) (now()->getTimestampMs() - 120_000)])->assertSessionHasNoErrors();

        $catatan = ProcessTiming::query()->where('jenis', 'isi_hasil_tes')->sole();
        $this->assertEqualsWithDelta(60.0, $catatan->durasi_detik, 0.5);
    }
}
