<?php

namespace Tests\Feature\Tests;

use App\Enums\CalcType;
use App\Enums\Role;
use App\Models\Anthropometric;
use App\Models\Athlete;
use App\Models\AuditLog;
use App\Models\TestItem;
use App\Models\TestResult;
use App\Models\TestSession;
use App\Models\User;
use App\Support\Tests\CalculatorFactory;
use App\Support\Tests\PresisiNilai;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Input hasil tes fisik per atlet dan hitung ulang RAST. Intinya urutan kerja
 * di lapangan: waktu sprint boleh dicatat sebelum atlet ditimbang.
 */
class TestResultTest extends TestCase
{
    use RefreshDatabase;

    private const WAKTU = ['5.11', '5.30', '5.45', '5.62', '5.80', '6.01'];

    private User $pelatih;

    private TestSession $sesi;

    private Athlete $atlet;

    private TestItem $rast;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-11-23 08:00 Asia/Jakarta');

        $this->pelatih = User::factory()->role(Role::PelatihFisik)->create();
        $this->sesi = TestSession::factory()->create(['test_date' => '2026-11-20', 'label' => 'Tes awal']);
        $this->atlet = Athlete::factory()->create();
        $this->rast = TestItem::factory()->create([
            'name' => 'RAST uji', 'unit' => 'watt', 'calc_type' => CalcType::Rast,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function alamat(?TestSession $sesi = null, ?Athlete $atlet = null): string
    {
        return '/tes/'.($sesi ?? $this->sesi)->id.'/atlet/'.($atlet ?? $this->atlet)->id;
    }

    private function simpanRast(array $waktu = self::WAKTU, ?Athlete $atlet = null, ?TestSession $sesi = null)
    {
        return $this->actingAs($this->pelatih)->post($this->alamat($sesi, $atlet), [
            'hasil' => [$this->rast->id => ['times' => $waktu]],
        ]);
    }

    private function beratMasuk(float $kg, ?Athlete $atlet = null, ?TestSession $sesi = null): Anthropometric
    {
        return Anthropometric::factory()->create([
            'test_session_id' => ($sesi ?? $this->sesi)->id,
            'athlete_id' => ($atlet ?? $this->atlet)->id,
            'weight_kg' => $kg,
        ]);
    }

    public function test_menyimpan_hasil_menghitung_nilai_turunan(): void
    {
        $this->beratMasuk(67.8);

        $this->simpanRast()->assertRedirect($this->alamat());

        $baris = TestResult::query()->sole();
        $this->assertSame($this->rast->id, $baris->test_item_id);
        $this->assertSame('', $baris->side);
        $this->assertSame(self::WAKTU, $baris->inputs['times']);
        $this->assertNotNull($baris->value);
        $this->assertCount(6, $baris->extra['powers']);
        $this->assertEqualsWithDelta(622.448, $baris->extra['powers'][0], 0.001);
        $this->assertArrayHasKey('fatigue_index', $baris->extra);
        $this->assertArrayNotHasKey('alasan', $baris->extra);
    }

    /**
     * Satu nilai tersimpan, satu tampilan. Layar pengisian dulu selalu dua
     * desimal sementara dasbor memakai aturan per satuan, sehingga hasil RAST
     * yang sama terbaca 622,45 W di sini dan 622,4 W di dasbor. Yang menentukan
     * sekarang hanya PresisiNilai.
     */
    public function test_nilai_tersimpan_tampil_dengan_presisi_yang_sama_dengan_dasbor(): void
    {
        $this->beratMasuk(67.8);
        $this->simpanRast();

        $nilai = (float) TestResult::query()->sole()->value;
        $satu = PresisiNilai::teks($nilai, $this->rast->unit);
        $dua = number_format($nilai, 2, ',', '.');

        $this->assertNotSame($satu, $dua);
        $this->actingAs($this->pelatih)->get($this->alamat())
            ->assertOk()
            ->assertSee($satu.' '.$this->rast->unit)
            ->assertDontSee($dua);
    }

    public function test_rast_tertunda_saat_berat_belum_ada(): void
    {
        $this->simpanRast()->assertRedirect($this->alamat());

        $baris = TestResult::query()->sole();
        $this->assertNull($baris->value);
        $this->assertSame('berat_belum_diisi', $baris->extra['alasan']);
        // Waktu sprint adalah data nyata dan tidak boleh hilang.
        $this->assertSame(self::WAKTU, $baris->inputs['times']);
    }

    public function test_berat_masuk_belakangan_memicu_hitung_ulang(): void
    {
        $this->simpanRast();
        $this->assertNull(TestResult::query()->sole()->value);

        // Langsung lewat model: layar tes tidak disentuh, jadi hanya observer yang bisa mengisinya.
        $this->beratMasuk(67.8);

        $baris = TestResult::query()->sole();
        $this->assertNotNull($baris->value);
        $this->assertArrayNotHasKey('alasan', $baris->extra);
        $this->assertEqualsWithDelta(622.448, $baris->extra['powers'][0], 0.001);
    }

    public function test_hitung_ulang_tercatat_di_audit_log(): void
    {
        $this->simpanRast();
        $berat = $this->beratMasuk(67.8);

        $log = AuditLog::query()->where('action', 'tes.rast_dihitung_ulang')->sole();
        $this->assertSame($berat->id, $log->auditable_id);
        $this->assertSame($this->sesi->id, $log->context['test_session_id']);
        $this->assertSame($this->atlet->id, $log->context['athlete_id']);
        $this->assertSame(1, $log->context['jumlah_baris']);
    }

    public function test_layar_menandai_baris_tertunda(): void
    {
        $this->simpanRast();

        $this->actingAs($this->pelatih)->get($this->alamat())
            ->assertOk()
            ->assertSee('Menunggu berat badan')
            ->assertDontSee('berat_belum_diisi');
    }

    public function test_layar_tidak_menandai_bila_tidak_ada_baris_tertunda(): void
    {
        $this->beratMasuk(67.8);
        $this->simpanRast();

        $this->actingAs($this->pelatih)->get($this->alamat())
            ->assertOk()
            ->assertDontSee('Menunggu berat badan');
    }

    public function test_item_bilateral_menyimpan_dua_baris(): void
    {
        $item = TestItem::factory()->bilateral()->create(['name' => 'Balance uji', 'unit' => 'detik']);

        $this->actingAs($this->pelatih)->post($this->alamat(), [
            'hasil' => [$item->id => ['kanan' => ['value' => '42.5'], 'kiri' => ['value' => '38']]],
        ])->assertRedirect($this->alamat());

        $baris = TestResult::query()->orderBy('side')->get();
        $this->assertSame(['kanan', 'kiri'], $baris->pluck('side')->all());
        $this->assertSame(['42.50', '38.00'], $baris->pluck('value')->all());
    }

    public function test_epley_bilateral_menyimpan_dua_baris_dengan_nilai_epley(): void
    {
        $item = TestItem::factory()->create([
            'name' => '1RM kaki uji', 'unit' => 'kg', 'calc_type' => CalcType::Epley, 'is_bilateral' => true,
        ]);

        $this->actingAs($this->pelatih)->post($this->alamat(), [
            'hasil' => [$item->id => [
                'kanan' => ['load' => '60', 'reps' => '5'],
                'kiri' => ['load' => '55', 'reps' => '6'],
            ]],
        ])->assertRedirect($this->alamat());

        $this->assertSame(['kanan', 'kiri'], TestResult::query()->orderBy('side')->pluck('side')->all());
        $this->assertNotNull(TestResult::query()->where('side', 'kanan')->sole()->value);
    }

    public function test_tipe_tunggal_bleep_dan_epley_dihitung(): void
    {
        $tunggal = TestItem::factory()->create(['name' => 'Lompat uji', 'unit' => 'cm']);
        $bleep = TestItem::factory()->create(['name' => 'Bleep uji', 'unit' => 'ml/kg/menit', 'calc_type' => CalcType::Bleep]);
        $epley = TestItem::factory()->create(['name' => '1RM uji', 'unit' => 'kg', 'calc_type' => CalcType::Epley]);

        $this->actingAs($this->pelatih)->post($this->alamat(), [
            'hasil' => [
                $tunggal->id => ['value' => '45.5'],
                $bleep->id => ['level' => '9', 'shuttle' => '4'],
                $epley->id => ['load' => '100', 'reps' => '3'],
            ],
        ])->assertRedirect($this->alamat());

        $nilai = TestResult::query()->pluck('value', 'test_item_id');
        $this->assertSame('45.50', $nilai[$tunggal->id]);
        $this->assertSame('109.99', $nilai[$epley->id]);
        $this->assertNotNull($nilai[$bleep->id]);
    }

    public function test_menyimpan_ulang_memperbarui_baris_dan_tidak_menggandakan(): void
    {
        $this->beratMasuk(67.8);
        $this->simpanRast();
        $pertama = TestResult::query()->sole()->value;

        $this->simpanRast(['5.00', '5.30', '5.45', '5.62', '5.80', '6.01']);

        $baris = TestResult::query()->sole();
        $this->assertNotSame($pertama, $baris->value);
        $this->assertSame('5.00', $baris->inputs['times'][0]);
    }

    public function test_baris_kosong_tidak_disimpan(): void
    {
        $this->actingAs($this->pelatih)->post($this->alamat(), [
            'hasil' => [$this->rast->id => ['times' => ['', '', '', '', '', '']]],
        ])->assertRedirect($this->alamat());

        $this->assertSame(0, TestResult::query()->count());
    }

    public function test_hasil_sesi_lain_tidak_tercampur(): void
    {
        $lain = TestSession::factory()->create(['test_date' => '2026-11-19', 'label' => 'Tes lain']);
        $this->beratMasuk(70.0, sesi: $lain);

        // Berat ada di sesi lain, jadi baris sesi ini tetap tertunda.
        $this->simpanRast();

        $this->assertSame($this->sesi->id, TestResult::query()->sole()->test_session_id);
        $this->assertNull(TestResult::query()->sole()->value);

        $this->actingAs($this->pelatih)->get($this->alamat($lain))
            ->assertOk()
            ->assertDontSee('Menunggu berat badan');
    }

    public function test_sesi_atau_atlet_yang_tidak_ada_404(): void
    {
        $this->actingAs($this->pelatih)->get("/tes/99999/atlet/{$this->atlet->id}")->assertNotFound();
        $this->actingAs($this->pelatih)->post("/tes/{$this->sesi->id}/atlet/99999", [])->assertNotFound();
    }

    // ---- Hak akses: badan kosong supaya kebocoran muncul sebagai 422 ----

    public function test_pelatih_teknik_tidak_bisa_menyimpan(): void
    {
        $teknik = User::factory()->role(Role::PelatihTeknik)->create();

        $this->actingAs($teknik)->post($this->alamat(), [])->assertForbidden();
        $this->actingAs($teknik)->post($this->alamat(), ['hasil' => 'bukan-array'])->assertForbidden();
        $this->assertSame(0, TestResult::query()->count());
    }

    public function test_manajemen_dan_atlet_tidak_bisa_menyimpan(): void
    {
        foreach ([Role::Manajemen, Role::Atlet] as $peran) {
            $pengguna = User::factory()->role($peran)->create(['athlete_id' => $peran === Role::Atlet ? $this->atlet->id : null]);

            // Badan tidak valid: bila authorize() FormRequest hilang, ini menjadi 422.
            $this->actingAs($pengguna)->post($this->alamat(), ['hasil' => 'bukan-array'])->assertForbidden();
        }
    }

    public function test_manajemen_tidak_bisa_membuka_layar_atlet(): void
    {
        $manajemen = User::factory()->role(Role::Manajemen)->create();

        $this->actingAs($manajemen)->get($this->alamat())->assertForbidden();
    }

    public function test_pelatih_teknik_membaca_tanpa_formulir(): void
    {
        $this->beratMasuk(67.8);
        $this->simpanRast();
        $teknik = User::factory()->role(Role::PelatihTeknik)->create();

        $this->actingAs($teknik)->get($this->alamat())
            ->assertOk()
            ->assertDontSee('Simpan hasil tes');
    }

    public function test_atlet_hanya_melihat_hasilnya_sendiri(): void
    {
        $this->simpanRast();
        $akun = User::factory()->role(Role::Atlet)->create(['athlete_id' => $this->atlet->id]);
        $lain = Athlete::factory()->create();

        $this->actingAs($akun)->get($this->alamat())->assertOk();
        $this->actingAs($akun)->get($this->alamat(atlet: $lain))->assertForbidden();
    }

    // ---- Hitung ulang: idempoten, sempit, jujur saat gagal ----

    public function test_menyimpan_ulang_berat_tanpa_perubahan_tidak_menggandakan_audit(): void
    {
        $this->simpanRast();
        $berat = $this->beratMasuk(67.8);
        $berat->save();
        Anthropometric::query()->sole()->save();

        $this->assertSame(1, AuditLog::query()->where('action', 'tes.rast_dihitung_ulang')->count());
    }

    public function test_hitung_ulang_saat_berat_baru_dibuat_tidak_menyentuh_baris_bernilai(): void
    {
        // Baris sudah bernilai (ditanam 999) sebelum antropometri ada: pembuatan
        // berat hanya mengisi baris null, jadi baris ini tidak disentuh.
        TestResult::factory()->create([
            'test_session_id' => $this->sesi->id,
            'athlete_id' => $this->atlet->id,
            'test_item_id' => $this->rast->id,
            'inputs' => ['times' => self::WAKTU],
            'value' => 999,
            'extra' => ['powers' => []],
        ]);

        $this->beratMasuk(67.8);

        $this->assertSame('999.00', TestResult::query()->sole()->value);
        $this->assertSame(0, AuditLog::query()->where('action', 'tes.rast_dihitung_ulang')->count());
    }

    public function test_berat_dikoreksi_menghitung_ulang_rast_yang_sudah_terisi(): void
    {
        $this->beratMasuk(67.8);
        $this->simpanRast();
        $sebelum = TestResult::query()->sole();
        $this->assertEqualsWithDelta(622.448, $sebelum->extra['powers'][0], 0.001);

        // Instans segar, seperti permintaan web: berat salah ketik dikoreksi.
        Anthropometric::query()->sole()->update(['weight_kg' => 76.8]);

        $sesudah = TestResult::query()->sole();
        $diharapkan = CalculatorFactory::for(CalcType::Rast)->compute(['times' => self::WAKTU], 76.8);
        $this->assertNotSame($sebelum->value, $sesudah->value);
        $this->assertSame(number_format($diharapkan['value'], 2, '.', ''), $sesudah->value);
        // 76,8 x 1225 / 5,11^3 = 705,07 (sebelumnya 622,45 dari 67,8 kg).
        $this->assertEqualsWithDelta(705.07, $sesudah->extra['powers'][0], 0.01);

        $log = AuditLog::query()->where('action', 'tes.rast_dihitung_ulang')->latest('id')->first();
        $this->assertSame('berat_berubah', $log->context['sebab']);
        $this->assertSame(1, $log->context['dihitung_ulang']);
        $this->assertSame(0, $log->context['baru_terisi']);
    }

    public function test_audit_pembuatan_berat_membedakan_baris_baru_terisi(): void
    {
        $this->simpanRast();
        $this->beratMasuk(67.8);

        $log = AuditLog::query()->where('action', 'tes.rast_dihitung_ulang')->sole();
        $this->assertSame('berat_baru', $log->context['sebab']);
        $this->assertSame(1, $log->context['baru_terisi']);
        $this->assertSame(0, $log->context['dihitung_ulang']);
    }

    public function test_mengubah_tinggi_saja_tidak_mengubah_apa_pun(): void
    {
        $this->beratMasuk(67.8);
        $this->simpanRast();
        $nilai = TestResult::query()->sole()->value;
        $audit = AuditLog::query()->count();

        Anthropometric::query()->sole()->update(['height_cm' => 181]);

        $this->assertSame($nilai, TestResult::query()->sole()->value);
        $this->assertSame($audit, AuditLog::query()->count());
    }

    public function test_gerbang_berat_berubah_baris_null_tidak_disentuh_saat_hanya_tinggi_berubah(): void
    {
        // Berat sudah ada; baris null ditanam kemudian. Hanya gerbang wasChanged
        // yang mencegah observer mengisinya saat tinggi saja yang diubah.
        $this->beratMasuk(67.8);
        TestResult::factory()->create([
            'test_session_id' => $this->sesi->id,
            'athlete_id' => $this->atlet->id,
            'test_item_id' => $this->rast->id,
            'inputs' => ['times' => self::WAKTU],
            'value' => null,
            'extra' => ['alasan' => 'berat_belum_diisi'],
        ]);

        Anthropometric::query()->sole()->update(['height_cm' => 181]);

        $this->assertNull(TestResult::query()->sole()->value);
        $this->assertSame(0, AuditLog::query()->where('action', 'tes.rast_dihitung_ulang')->count());
    }

    public function test_hitung_ulang_tidak_menyentuh_sesi_atau_atlet_lain(): void
    {
        $lain = TestSession::factory()->create(['test_date' => '2026-11-18']);
        $atletLain = Athlete::factory()->create();
        $this->simpanRast(sesi: $lain);
        $this->simpanRast(atlet: $atletLain);

        $this->beratMasuk(67.8);

        $this->assertSame(2, TestResult::query()->whereNull('value')->count());
        $this->assertSame(0, AuditLog::query()->where('action', 'tes.rast_dihitung_ulang')->count());
    }

    public function test_hitung_ulang_yang_masih_gagal_menyimpan_alasan_kalkulator_tanpa_audit(): void
    {
        // Waktu 0,5 detik tidak mungkin lolos formulir; ditanam langsung.
        TestResult::factory()->create([
            'test_session_id' => $this->sesi->id,
            'athlete_id' => $this->atlet->id,
            'test_item_id' => $this->rast->id,
            'inputs' => ['times' => ['0.5', '5', '5', '5', '5', '5']],
            'value' => null,
            'extra' => ['alasan' => 'berat_belum_diisi'],
        ]);

        $this->beratMasuk(67.8);

        $baris = TestResult::query()->sole();
        $this->assertNull($baris->value);
        $this->assertSame('waktu_tidak_sah', $baris->extra['alasan']);
        $this->assertSame(0, AuditLog::query()->where('action', 'tes.rast_dihitung_ulang')->count());
    }

    // ---- Kewajaran masukan ----

    public function test_nilai_tidak_masuk_akal_ditolak_dengan_pesan_terbaca(): void
    {
        $epley = TestItem::factory()->create(['name' => '1RM uji', 'unit' => 'kg', 'calc_type' => CalcType::Epley]);
        $bleep = TestItem::factory()->create(['name' => 'Bleep uji', 'unit' => 'ml/kg/menit', 'calc_type' => CalcType::Bleep]);

        $this->actingAs($this->pelatih)->from($this->alamat())->post($this->alamat(), [
            'hasil' => [
                $epley->id => ['load' => '100', 'reps' => '500'],
                $bleep->id => ['level' => '9', 'shuttle' => '600'],
                $this->rast->id => ['times' => ['40', '5', '5', '5', '5', '5']],
            ],
        ])->assertRedirect($this->alamat())->assertSessionHasErrors(null, null, 'hasil_tes');

        $galat = session('errors')->getBag('hasil_tes')->all();
        $this->assertContains('1RM uji: repetisi harus antara 1 dan 30.', $galat);
        $this->assertContains('Bleep uji: shuttle harus antara 0 dan 16.', $galat);
        $this->assertContains('RAST uji: setiap waktu sprint harus antara 1 dan 30 detik.', $galat);
        $this->assertSame(0, TestResult::query()->count());
    }

    public function test_isian_setengah_terisi_ditolak(): void
    {
        $this->actingAs($this->pelatih)->from($this->alamat())->post($this->alamat(), [
            'hasil' => [$this->rast->id => ['times' => ['5', '5', '', '', '', '']]],
        ])->assertSessionHasErrors(null, null, 'hasil_tes');

        $this->assertContains(
            'RAST uji: isi keenam waktu sprint, atau kosongkan semuanya.',
            session('errors')->getBag('hasil_tes')->all(),
        );
    }

    public function test_butir_nonaktif_atau_tidak_dikenal_ditolak(): void
    {
        $mati = TestItem::factory()->inactive()->create(['name' => 'Y uji']);

        $this->actingAs($this->pelatih)->from($this->alamat())->post($this->alamat(), [
            'hasil' => [$mati->id => ['value' => '5'], '99999' => ['value' => '5']],
        ])->assertSessionHasErrors(null, null, 'hasil_tes');

        $this->assertSame(0, TestResult::query()->count());
    }

    public function test_membuat_hasil_untuk_atlet_nonaktif_ditolak_tetapi_menyunting_boleh(): void
    {
        $this->beratMasuk(67.8);
        $this->simpanRast();
        $this->atlet->update(['is_active' => false]);

        // Sunting baris yang sudah ada: boleh.
        $this->simpanRast(['5.00', '5.30', '5.45', '5.62', '5.80', '6.01'])->assertRedirect($this->alamat());
        $this->assertSame('5.00', TestResult::query()->sole()->inputs['times'][0]);

        // Butir baru untuk atlet nonaktif: ditolak.
        $baru = TestItem::factory()->create(['name' => 'Lompat uji', 'unit' => 'cm']);
        $this->actingAs($this->pelatih)->from($this->alamat())->post($this->alamat(), [
            'hasil' => [$baru->id => ['value' => '40']],
        ])->assertSessionHasErrors(null, null, 'hasil_tes');
        $this->assertSame(1, TestResult::query()->count());
    }

    // ---- Dua butir di satu halaman: galat dan old() tidak bocor ----

    public function test_galat_hasil_tes_tidak_muncul_di_formulir_antropometri(): void
    {
        // Dua butir di satu halaman: POST hasil yang gagal kembali ke layar sesi,
        // tempat formulir antropometri juga berada. height_cm ikut dikirim supaya
        // kebocoran old() ke formulir antropometri akan terlihat.
        $isi = $this->actingAs($this->pelatih)
            ->from("/tes/{$this->sesi->id}")
            ->followingRedirects()
            ->post($this->alamat(), [
                'height_cm' => '999',
                'weight_kg' => '888',
                'hasil' => [$this->rast->id => ['times' => ['40', '5', '5', '5', '5', '5']]],
            ])
            ->assertOk()
            ->getContent();

        $this->assertSame(1, substr_count($isi, 'RAST uji: setiap waktu sprint harus antara 1 dan 30 detik.'));
        $this->assertStringContainsString('action="/tes/'.$this->sesi->id.'/antropometri"', $isi);
        $this->assertStringNotContainsString('value="999"', $isi);
        $this->assertStringNotContainsString('value="888"', $isi);
    }

    public function test_galat_antropometri_tidak_muncul_atau_mengisi_formulir_hasil_tes(): void
    {
        $isi = $this->actingAs($this->pelatih)
            ->from("/tes/{$this->sesi->id}")
            ->followingRedirects()
            ->post("/tes/{$this->sesi->id}/antropometri", [
                'athlete_id' => $this->atlet->id,
                'height_cm' => 50,
                'weight_kg' => '67.8',
                'hasil' => [$this->rast->id => ['times' => ['7', '7', '7', '7', '7', '7']]],
            ])
            ->assertOk()
            ->getContent();

        $this->assertSame(1, substr_count($isi, 'Tinggi badan harus antara 120 dan 230 cm.'));
        $this->assertStringContainsString('Hasil tes fisik', $isi);

        // Layar isian hasil tes tidak ikut menerima galat atau old() antropometri.
        $this->actingAs($this->pelatih)
            ->from("/tes/{$this->sesi->id}")
            ->post("/tes/{$this->sesi->id}/antropometri", [
                'athlete_id' => $this->atlet->id,
                'height_cm' => 50,
                'weight_kg' => '67.8',
                'hasil' => [$this->rast->id => ['times' => ['7', '7', '7', '7', '7', '7']]],
            ]);
        $layar = $this->actingAs($this->pelatih)->get($this->alamat())->assertOk()->getContent();
        $this->assertStringNotContainsString('Tinggi badan harus antara', $layar);
        $this->assertStringNotContainsString('value="7"', $layar);
    }

    public function test_formulir_hasil_tes_mengisi_ulang_isiannya_sendiri_setelah_galat(): void
    {
        $this->actingAs($this->pelatih)->from($this->alamat())->post($this->alamat(), [
            'hasil' => [$this->rast->id => ['times' => ['40', '5', '', '', '', '']]],
        ]);

        $this->actingAs($this->pelatih)->get($this->alamat())
            ->assertOk()
            ->assertSee('value="40"', false)
            ->assertSee('RAST uji: ');
    }

    public function test_layar_sesi_memuat_butir_hasil_tes_dan_menautkan_atlet(): void
    {
        $this->simpanRast();

        $this->actingAs($this->pelatih)->get("/tes/{$this->sesi->id}")
            ->assertOk()
            ->assertSee('Hasil tes fisik')
            ->assertSee($this->alamat())
            ->assertSee('Menunggu berat badan');
    }

    /**
     * Tiap atlet di daftar hasil tes punya status, bukan hanya yang menunggu
     * berat badan: Belum dites, Kurang N tes, atau Lengkap.
     */
    public function test_daftar_hasil_memberi_status_ke_setiap_atlet(): void
    {
        $lompat = TestItem::factory()->create(['name' => 'Lompat uji', 'unit' => 'cm', 'calc_type' => CalcType::Single]);
        $belum = Athlete::factory()->create(['code' => 'Z01']);
        $kurang = Athlete::factory()->create(['code' => 'Z02']);
        $lengkap = Athlete::factory()->create(['code' => 'Z03']);

        foreach ([[$kurang, [$lompat]], [$lengkap, [$lompat, $this->rast]]] as [$a, $item]) {
            foreach ($item as $i) {
                TestResult::factory()->create([
                    'test_session_id' => $this->sesi->id, 'athlete_id' => $a->id,
                    'test_item_id' => $i->id, 'side' => '', 'value' => 50,
                ]);
            }
        }

        $isi = preg_replace('/\s+/', ' ', strip_tags($this->actingAs($this->pelatih)->get("/tes/{$this->sesi->id}")->assertOk()->getContent()));

        $this->assertStringContainsString('Z01 0 dari 2 ○ Belum dites', $isi);
        $this->assertStringContainsString('Z02 1 dari 2 ▲ Kurang 1 tes', $isi);
        $this->assertStringContainsString('Z03 2 dari 2 ● Lengkap', $isi);
        unset($belum);
    }
}

