<?php

namespace Tests\Feature\Load;

use App\Enums\Attendance;
use App\Enums\Role;
use App\Models\Athlete;
use App\Models\SessionParticipation;
use App\Models\TrainingSession;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Ringkasan di layar satu sesi latihan.
 *
 * Satu aturan menguasai berkas ini: ringkasan mencakup persis baris yang
 * pembacanya sudah boleh lihat, atau tidak ada sama sekali. Atlet membuka
 * layar yang sama untuk sesi yang ia ikuti dan hanya memuat barisnya sendiri;
 * rerata skuad di atas satu baris akan salah, dan rerata skuad yang benar akan
 * memberinya angka tentang atlet lain — yang tidak dilakukan satu layar pun di
 * sistem ini (bandingkan D-38 pada radar profil).
 */
class RingkasSesiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-23 08:00 Asia/Jakarta');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function sesi(string $tanggal, int $menit = 90): TrainingSession
    {
        return TrainingSession::factory()->create([
            'session_date' => $tanggal,
            'duration_minutes' => $menit,
        ]);
    }

    private function baris(TrainingSession $sesi, string $kode, Attendance $hadir, ?int $rpe): SessionParticipation
    {
        return SessionParticipation::factory()->create([
            'training_session_id' => $sesi->id,
            'athlete_id' => Athlete::factory()->create(['code' => $kode])->id,
            'attendance' => $hadir,
            'rpe' => $rpe,
        ]);
    }

    /** Atlet tanpa baris di sesi mana pun, seperti yang masuk daftar sesudah sesi dicatat. */
    private function atletTanpaBaris(string $kode): Athlete
    {
        return Athlete::factory()->create(['code' => $kode]);
    }

    private function pelatih(Role $peran = Role::PelatihFisik): User
    {
        return User::factory()->role($peran)->create();
    }

    // ---- Angka ringkasan ----

    public function test_kehadiran_dan_beban_dihitung_dari_seluruh_baris(): void
    {
        $sesi = $this->sesi('2026-11-23', 90);
        $this->baris($sesi, 'A01', Attendance::Hadir, 7);   // 630 AU
        $this->baris($sesi, 'A02', Attendance::Hadir, 5);   // 450 AU
        $this->baris($sesi, 'A03', Attendance::Hadir, null); // hadir, RPE belum masuk
        $this->baris($sesi, 'A04', Attendance::Sakit, null);
        $this->baris($sesi, 'A05', Attendance::Alfa, null);

        $r = $this->actingAs($this->pelatih())->get('/latihan/'.$sesi->id)
            ->assertOk()->viewData('ringkas');

        $this->assertSame(5, $r['jumlah_baris']);
        $this->assertSame(3, $r['hadir']);
        $this->assertSame(2, $r['terisi']);
        $this->assertSame(1, $r['belum_isi'], 'Hadir tetapi RPE belum masuk.');
        $this->assertSame(1080, $r['total_beban'], '630 + 450');
        $this->assertEqualsWithDelta(540.0, $r['rerata_beban'], 0.0001, 'Dibagi 2 yang terisi, bukan 3 yang hadir.');
        $this->assertEqualsWithDelta(6.0, $r['rerata_rpe'], 0.0001);
    }

    /**
     * Daftar yang tidak hadir dirangkai dari kategori yang BENAR-BENAR ada.
     * Memakai posisi di daftar penuh meninggalkan koma menggantung, yang
     * terlihat seperti kalimat terpotong.
     */
    public function test_daftar_tidak_hadir_tidak_meninggalkan_koma_menggantung(): void
    {
        $sesi = $this->sesi('2026-11-23');
        $this->baris($sesi, 'A01', Attendance::Hadir, 7);
        $this->baris($sesi, 'A02', Attendance::Sakit, null);

        $teks = preg_replace('/\s+/', ' ', strip_tags(
            $this->actingAs($this->pelatih())->get('/latihan/'.$sesi->id)->getContent(),
        ));

        $this->assertStringContainsString('1 sakit.', $teks);
        $this->assertStringNotContainsString('1 sakit,', $teks);
    }

    public function test_dua_kategori_tidak_hadir_dipisah_koma(): void
    {
        $sesi = $this->sesi('2026-11-23');
        $this->baris($sesi, 'A01', Attendance::Hadir, 7);
        $this->baris($sesi, 'A02', Attendance::Sakit, null);
        $this->baris($sesi, 'A03', Attendance::Alfa, null);

        $teks = preg_replace('/\s+/', ' ', strip_tags(
            $this->actingAs($this->pelatih())->get('/latihan/'.$sesi->id)->getContent(),
        ));

        $this->assertStringContainsString('1 sakit, 1 alfa.', $teks);
    }

    public function test_semua_yang_tercatat_hadir_dikatakan_begitu_dan_penyebutnya_dilabeli(): void
    {
        $sesi = $this->sesi('2026-11-23');
        $this->baris($sesi, 'A01', Attendance::Hadir, 7);
        $this->baris($sesi, 'A02', Attendance::Hadir, 6);

        $teks = preg_replace('/\s+/', ' ', strip_tags(
            $this->actingAs($this->pelatih())->get('/latihan/'.$sesi->id)->assertOk()->getContent(),
        ));

        $this->assertStringContainsString('Semua atlet yang tercatat hadir.', $teks);
        $this->assertStringContainsString('2 dari 2 atlet tercatat', $teks, 'Penyebutnya harus dinamai.');
        $this->assertStringNotContainsString('Seluruh skuad', $teks);
    }

    /**
     * Baris tidak diciptakan untuk atlet yang tidak mengirim kehadiran, jadi
     * sesi bisa punya baris lebih sedikit daripada skuad aktif. Kartu tidak
     * boleh mengaku seluruh skuad hadir padahal ada atlet yang tidak punya baris.
     */
    public function test_sesi_yang_barisnya_lebih_sedikit_dari_skuad_tidak_mengaku_seluruh_skuad_hadir(): void
    {
        $sesi = $this->sesi('2026-11-23');
        $this->baris($sesi, 'A01', Attendance::Hadir, 7);
        $this->baris($sesi, 'A02', Attendance::Hadir, 6);
        $this->atletTanpaBaris('A03'); // masuk daftar setelah sesi dicatat

        $teks = preg_replace('/\s+/', ' ', strip_tags(
            $this->actingAs($this->pelatih())->get('/latihan/'.$sesi->id)->assertOk()->getContent(),
        ));

        $this->assertStringNotContainsString('Seluruh skuad', $teks);
        $this->assertStringNotContainsString('A03', $teks);
        // Yang dikatakan hanya yang bisa dihitung di tabel: dua baris, keduanya hadir.
        $this->assertStringContainsString('2 dari 2 atlet tercatat', $teks);
        $this->assertStringContainsString('Semua atlet yang tercatat hadir.', $teks);
    }

    /**
     * Rerata dicetak satu desimal. 1081 AU atas 3 atlet = 360,33: dicetak nol
     * desimal ("360") pembaca yang membagi sendiri tidak mendapat angka yang sama.
     */
    public function test_rerata_beban_yang_tidak_habis_dibagi_dicetak_satu_desimal(): void
    {
        // 47 menit x (8 + 8 + 7) = 1081 AU, seluruhnya beban yang sah dari model.
        $sesi = $this->sesi('2026-11-23', 47);
        $this->baris($sesi, 'A01', Attendance::Hadir, 8);
        $this->baris($sesi, 'A02', Attendance::Hadir, 8);
        $this->baris($sesi, 'A03', Attendance::Hadir, 7);

        $respons = $this->actingAs($this->pelatih())->get('/latihan/'.$sesi->id)->assertOk();
        $this->assertSame(1081, $respons->viewData('ringkas')['total_beban']);

        $teks = preg_replace('/\s+/', ' ', strip_tags($respons->getContent()));

        $this->assertStringContainsString('1.081 AU', $teks);
        $this->assertStringContainsString('Rata-rata 360,3 AU per atlet, dari 3 atlet', $teks);
    }

    /**
     * Rerata membagi dengan yang RPE-nya MASUK, bukan dengan yang hadir.
     * Membagi dengan yang hadir membuat sesi yang datanya belum lengkap
     * terlihat lebih ringan daripada yang sebenarnya.
     */
    public function test_rerata_tidak_dilemahkan_oleh_yang_belum_mengisi(): void
    {
        $sesi = $this->sesi('2026-11-23', 100);
        $this->baris($sesi, 'A01', Attendance::Hadir, 8); // 800 AU
        foreach (['A02', 'A03', 'A04'] as $kode) {
            $this->baris($sesi, $kode, Attendance::Hadir, null);
        }

        $r = $this->actingAs($this->pelatih())->get('/latihan/'.$sesi->id)->viewData('ringkas');

        $this->assertEqualsWithDelta(800.0, $r['rerata_beban'], 0.0001);
        $this->assertSame(3, $r['belum_isi']);
    }

    public function test_sebaran_rpe_selalu_sepuluh_kolom_termasuk_yang_kosong(): void
    {
        $sesi = $this->sesi('2026-11-23');
        $this->baris($sesi, 'A01', Attendance::Hadir, 7);
        $this->baris($sesi, 'A02', Attendance::Hadir, 7);

        $r = $this->actingAs($this->pelatih())->get('/latihan/'.$sesi->id)->viewData('ringkas');

        // Kolom kosong adalah informasi: tidak ada yang merasa seberat itu.
        $this->assertSame(range(1, 10), array_column($r['sebaran'], 'rpe'));
        $this->assertSame(2, collect($r['sebaran'])->firstWhere('rpe', 7)['jumlah']);
        $this->assertSame(0, collect($r['sebaran'])->firstWhere('rpe', 3)['jumlah']);
        $this->assertSame(2, $r['puncak']);
    }

    public function test_tanpa_satu_rpe_pun_rerata_null_bukan_nol(): void
    {
        $sesi = $this->sesi('2026-11-23');
        $this->baris($sesi, 'A01', Attendance::Hadir, null);

        $r = $this->actingAs($this->pelatih())->get('/latihan/'.$sesi->id)->viewData('ringkas');

        $this->assertNull($r['rerata_beban'], 'Belum diisi bukan nol.');
        $this->assertNull($r['rerata_rpe']);
        $this->assertSame(0, $r['total_beban']);

        // Tanpa RPE tidak ada baris contoh; kalimat yang tampil menyatakannya.
        $this->actingAs($this->pelatih())->get('/latihan/'.$sesi->id)
            ->assertSee('Belum ada RPE yang masuk di sesi ini')
            ->assertDontSee('Dari sesi ini:');
    }

    // ---- Rumus di layar ----

    public function test_contoh_rumus_memakai_baris_nyata_dan_aritmetikanya_cocok(): void
    {
        $sesi = $this->sesi('2026-11-23', 90);
        $this->baris($sesi, 'A01', Attendance::Hadir, 7);

        $respons = $this->actingAs($this->pelatih())->get('/latihan/'.$sesi->id)->assertOk();

        $respons->assertSee('Beban (AU) = durasi sesi (menit) × RPE atlet', false);
        // 90 x 7 = 630: ketiga angkanya ada di layar dan bisa dicek satu sama lain.
        $respons->assertSee('90 × 7 =', false);
        $respons->assertSee('630 AU', false);
    }

    // ---- Tren beberapa sesi ----

    public function test_tren_memakai_atlet_yang_punya_beban_bukan_seluruh_skuad(): void
    {
        $lama = $this->sesi('2026-11-20', 100);
        $this->baris($lama, 'A01', Attendance::Hadir, 6);   // 600
        $this->baris($lama, 'A02', Attendance::Hadir, null); // tidak dihitung
        $kini = $this->sesi('2026-11-23', 100);
        $this->baris($kini, 'A03', Attendance::Hadir, 4);   // 400

        $tren = $this->actingAs($this->pelatih())->get('/latihan/'.$kini->id)->viewData('tren');

        $this->assertCount(2, $tren['baris']);
        $this->assertEqualsWithDelta(600.0, $tren['baris'][0]['rerata'], 0.0001, 'Dibagi 1, bukan 2.');
        $this->assertSame(1, $tren['baris'][0]['n']);
        $this->assertTrue($tren['baris'][1]['ini'], 'Sesi yang dibuka adalah yang paling kanan.');
    }

    public function test_tren_tidak_memuat_sesi_setelah_sesi_ini(): void
    {
        $kini = $this->sesi('2026-11-20', 100);
        $this->baris($kini, 'A01', Attendance::Hadir, 6);
        $nanti = $this->sesi('2026-11-25', 100);
        $this->baris($nanti, 'A02', Attendance::Hadir, 9);

        $tren = $this->actingAs($this->pelatih())->get('/latihan/'.$kini->id)->viewData('tren');

        // Layar sesi 20 Nov tidak boleh membocorkan apa yang terjadi 25 Nov.
        $this->assertNull($tren, 'Hanya satu sesi sampai tanggal ini, jadi belum ada tren.');
    }

    public function test_satu_sesi_saja_belum_jadi_tren(): void
    {
        $sesi = $this->sesi('2026-11-23');
        $this->baris($sesi, 'A01', Attendance::Hadir, 7);

        $this->assertNull(
            $this->actingAs($this->pelatih())->get('/latihan/'.$sesi->id)->viewData('tren'),
        );
    }

    // ---- Batas peran: inti berkas ini ----

    public function test_atlet_tidak_melihat_satu_pun_angka_tingkat_tim(): void
    {
        $sesi = $this->sesi('2026-11-23', 90);
        $milikku = $this->baris($sesi, 'A01', Attendance::Hadir, 7);
        $this->baris($sesi, 'A02', Attendance::Hadir, 9);
        $this->baris($sesi, 'A03', Attendance::Sakit, null);

        $saya = User::factory()->role(Role::Atlet)->create(['athlete_id' => $milikku->athlete_id]);
        $respons = $this->actingAs($saya)->get('/latihan/'.$sesi->id)->assertOk();

        $this->assertFalse($respons->viewData('bolehTim'));
        $this->assertNull($respons->viewData('ringkas'));
        $this->assertNull($respons->viewData('tren'));

        $respons->assertDontSee('Ringkasan sesi');
        $respons->assertDontSee('Sebaran RPE');
        $respons->assertDontSee('RPE rata-rata');
        $respons->assertDontSee('Rata-rata beban');

        // Dan tidak ada jejak atlet lain, baik kodenya maupun angkanya.
        $respons->assertDontSee('A02');
        $respons->assertDontSee('A03');
        $respons->assertDontSee('810');
    }

    public function test_atlet_tetap_melihat_rumus_dengan_angkanya_sendiri(): void
    {
        $sesi = $this->sesi('2026-11-23', 90);
        $milikku = $this->baris($sesi, 'A01', Attendance::Hadir, 7);
        $this->baris($sesi, 'A02', Attendance::Hadir, 9);

        $saya = User::factory()->role(Role::Atlet)->create(['athlete_id' => $milikku->athlete_id]);
        $respons = $this->actingAs($saya)->get('/latihan/'.$sesi->id)->assertOk();

        // Contohnya barisnya sendiri, bukan baris atlet pertama yang kebetulan ada.
        $respons->assertSee('Cara beban dihitung');
        $respons->assertSee('90 × 7 =', false);
        $respons->assertDontSee('× 9 =', false);
    }

    public function test_pelatih_teknik_melihat_ringkasan_seperti_pelatih_fisik(): void
    {
        $sesi = $this->sesi('2026-11-23');
        $this->baris($sesi, 'A01', Attendance::Hadir, 7);

        $respons = $this->actingAs($this->pelatih(Role::PelatihTeknik))->get('/latihan/'.$sesi->id);

        $respons->assertOk();
        $this->assertTrue($respons->viewData('bolehTim'));
        $respons->assertSee('Ringkasan sesi');
    }

    public function test_manajemen_tetap_403(): void
    {
        $sesi = $this->sesi('2026-11-23');
        $this->baris($sesi, 'A01', Attendance::Hadir, 7);

        $this->actingAs($this->pelatih(Role::Manajemen))
            ->get('/latihan/'.$sesi->id)
            ->assertForbidden();
    }

    // ---- Biaya ----

    public function test_jumlah_query_tetap_berapa_pun_atlet(): void
    {
        $hitung = function (int $jumlahAtlet, int $jumlahSesi): int {
            $sesiKini = null;
            for ($s = 0; $s < $jumlahSesi; $s++) {
                $sesi = $this->sesi(Carbon::parse('2026-10-01')->addDays($s)->toDateString(), 90);
                for ($a = 0; $a < $jumlahAtlet; $a++) {
                    SessionParticipation::factory()->create([
                        'training_session_id' => $sesi->id,
                        'athlete_id' => Athlete::factory()->create()->id,
                        'attendance' => Attendance::Hadir,
                        'rpe' => 7,
                    ]);
                }
                $sesiKini = $sesi;
            }

            $pelatih = $this->pelatih();
            DB::enableQueryLog();
            DB::flushQueryLog();
            $this->actingAs($pelatih)->get('/latihan/'.$sesiKini->id)->assertOk();
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };

        $dasar = $hitung(1, 2);
        $besar = $hitung(20, 9);

        // Kesetaraan inilah invariannya: ringkasan dihitung dari baris yang
        // sudah dimuat, dan tren satu query agregat berapa pun sesinya.
        $this->assertSame($dasar, $besar, 'Jumlah query tidak boleh tumbuh bersama data.');

        // Yang menjaga dari N+1 adalah kesamaan di atas; plafon hanya mencegah
        // jumlahnya merayap naik tanpa disadari (misalnya eager load yang selalu
        // menyala). Terukur 4: pengguna, sesi, baris, tren. Pembagian tugas sama dengan StrengthTest.
        $this->assertLessThanOrEqual(5, $dasar);
    }
}
