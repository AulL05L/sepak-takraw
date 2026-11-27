<?php

namespace Tests\Feature\Dashboard;

use App\Enums\Attendance;
use App\Enums\ReadinessStatus;
use App\Enums\Role;
use App\Models\Athlete;
use App\Models\ReadinessEntry;
use App\Models\ReadinessQuestionnaire;
use App\Models\SessionParticipation;
use App\Models\Setting;
use App\Models\TestItem;
use App\Models\TestResult;
use App\Models\TestSession;
use App\Models\TrainingSession;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Detail atlet: 14 hari readiness, beban latihan, dan hasil tes dari waktu ke waktu.
 * Halaman ini memuat seluruh riwayat satu atlet, jadi D-1 dijaga di setiap saluran:
 * warna batang, label aria, hitungan, dan teks.
 */
class AthleteDetailTest extends TestCase
{
    use RefreshDatabase;

    private const CATATAN = 'Nyeri lutut kanan sejak latihan Selasa';

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-11-23 06:00 Asia/Jakarta');
        Setting::flushMemo();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Setting::flushMemo();

        parent::tearDown();
    }

    private function entri(Athlete $atlet, string $tanggal, ReadinessStatus $status, ?ReadinessStatus $tanpaKeluhan = null, array $atribut = []): ReadinessEntry
    {
        return ReadinessEntry::factory()->create(array_merge([
            'athlete_id' => $atlet->id,
            'entry_date' => $tanggal,
            'score' => 3.4,
            'status' => $status,
            'status_tanpa_keluhan' => $tanpaKeluhan ?? $status,
        ], $atribut));
    }

    private function item(string $nama, bool $tinggiBaik = true, string $satuan = 'cm', bool $bilateral = false): TestItem
    {
        $pabrik = TestItem::factory();
        if ($bilateral) {
            $pabrik = $pabrik->bilateral();
        }

        return $pabrik->create(['name' => $nama, 'higher_is_better' => $tinggiBaik, 'unit' => $satuan]);
    }

    private function hasil(Athlete $atlet, TestItem $item, string $tanggal, ?float $nilai, string $sisi = ''): TestResult
    {
        $sesi = TestSession::query()->whereDate('test_date', $tanggal)->first()
            ?? TestSession::factory()->create(['test_date' => $tanggal, 'label' => 'Tes '.$tanggal]);

        return TestResult::factory()->create([
            'test_session_id' => $sesi->id,
            'athlete_id' => $atlet->id,
            'test_item_id' => $item->id,
            'side' => $sisi,
            'value' => $nilai,
            'extra' => $nilai === null ? ['alasan' => 'masukan_tidak_lengkap'] : null,
        ]);
    }

    private function buka(Athlete $atlet, Role|User $siapa = Role::PelatihFisik)
    {
        $pengguna = $siapa instanceof User ? $siapa : User::factory()->role($siapa)->create();

        return $this->actingAs($pengguna)->get('/atlet/'.$atlet->id.'/detail');
    }

    /** @return array<int, array{tanggal: string, status: string, kelas: string, tinggi: string}> */
    private function batang(string $isi): array
    {
        preg_match_all('/<rect\b[^>]*>/', $isi, $cocok);

        return array_map(function (string $tag): array {
            preg_match('/data-tanggal="([^"]*)"/', $tag, $t);
            preg_match('/data-status="([^"]*)"/', $tag, $s);
            preg_match('/class="([^"]*)"/', $tag, $k);
            preg_match('/height="([^"]*)"/', $tag, $h);

            return ['tanggal' => $t[1] ?? '', 'status' => $s[1] ?? '', 'kelas' => $k[1] ?? '', 'tinggi' => $h[1] ?? ''];
        }, $cocok[0]);
    }

    public function test_grafik_readiness_empat_belas_hari(): void
    {
        $atlet = Athlete::factory()->create();
        $this->entri($atlet, '2026-11-23', ReadinessStatus::Hijau);

        $isi = $this->buka($atlet)->assertOk()->getContent();

        $this->assertSame(14, substr_count($isi, '<rect'));
        $this->assertMatchesRegularExpression('/<svg[^>]*data-grafik="readiness"[^>]*>.*?<line[^>]*sp-grafik-dasar/s', $isi);

        $tanggal = array_column($this->batang($isi), 'tanggal');
        $this->assertSame('2026-11-10', $tanggal[0]);
        $this->assertSame('2026-11-23', $tanggal[13]);
    }

    public function test_empat_belas_hari_dihitung_menurut_hari_wib_bukan_utc(): void
    {
        // 00:30 WIB tanggal 23 = 17:30 UTC tanggal 22. Hari ini tetap tanggal 23.
        Carbon::setTestNow('2026-11-23 00:30 Asia/Jakarta');
        $atlet = Athlete::factory()->create();
        $this->entri($atlet, '2026-11-23', ReadinessStatus::Hijau);
        $this->entri($atlet, '2026-11-09', ReadinessStatus::Merah); // hari ke-15, di luar jendela

        $batang = $this->batang($this->buka($atlet)->assertOk()->getContent());

        $this->assertSame('2026-11-10', $batang[0]['tanggal']);
        $this->assertSame('2026-11-23', $batang[13]['tanggal']);
        $this->assertSame('hijau', $batang[13]['status']);
        $this->assertNotContains('merah', array_column($batang, 'status'));
    }

    public function test_hari_tanpa_entri_digambar_sebagai_celah_bukan_batang_nol(): void
    {
        $atlet = Athlete::factory()->create();
        // Skor terendah sah (1) pada hari buruk; hari 22 tidak diisi sama sekali.
        $this->entri($atlet, '2026-11-23', ReadinessStatus::Merah, null, ['score' => 1.0]);

        $batang = collect($this->batang($this->buka($atlet)->assertOk()->getContent()))->keyBy('tanggal');

        $buruk = $batang['2026-11-23'];
        $celah = $batang['2026-11-22'];

        $this->assertSame('merah', $buruk['status']);
        $this->assertStringContainsString('sp-batang', $buruk['kelas']);
        $this->assertStringNotContainsString('sp-batang-kosong', $buruk['kelas']);
        $this->assertGreaterThan(0.0, (float) $buruk['tinggi'], 'Hari buruk tetap punya batang yang terlihat.');

        $this->assertSame('belum_isi', $celah['status']);
        $this->assertStringContainsString('sp-batang-kosong', $celah['kelas']);
        // Celah mengisi tinggi petak penuh, bukan 0: ia bukan "sangat buruk".
        $this->assertGreaterThan((float) $buruk['tinggi'], (float) $celah['tinggi']);
    }

    private function kuesioner(int $min, int $maks): ReadinessQuestionnaire
    {
        $kuesioner = ReadinessQuestionnaire::factory()->create();
        $kuesioner->questions()->update(['scale_min' => $min, 'scale_max' => $maks]);

        return $kuesioner;
    }

    public function test_tinggi_batang_mengikuti_skala_kuesioner_entri_itu_sendiri(): void
    {
        $skala10 = $this->kuesioner(1, 10);
        $skala5 = $this->kuesioner(1, 5);
        $atlet = Athlete::factory()->create();

        // Skor tinggi pada skala 1-10, dan titik tengah pada kedua skala.
        $this->entri($atlet, '2026-11-23', ReadinessStatus::Hijau, null, ['score' => 8.0, 'questionnaire_id' => $skala10->id]);
        $this->entri($atlet, '2026-11-22', ReadinessStatus::Hijau, null, ['score' => 5.5, 'questionnaire_id' => $skala10->id]);
        $this->entri($atlet, '2026-11-21', ReadinessStatus::Hijau, null, ['score' => 3.0, 'questionnaire_id' => $skala5->id]);
        $this->entri($atlet, '2026-11-20', ReadinessStatus::Merah, null, ['score' => 1.0, 'questionnaire_id' => $skala10->id]);
        $this->entri($atlet, '2026-11-19', ReadinessStatus::Hijau, null, ['score' => 10.0, 'questionnaire_id' => $skala10->id]);

        $batang = collect($this->batang($this->buka($atlet)->assertOk()->getContent()))->keyBy('tanggal');
        $tinggi = fn (string $tgl): float => (float) $batang[$tgl]['tinggi'];

        foreach ($batang as $b) {
            $this->assertLessThanOrEqual(60.0, (float) $b['tinggi'], 'Batang tidak boleh melewati petak.');
        }
        $this->assertLessThan(60.0, $tinggi('2026-11-23'), 'Skor 8 dari 10 bukan batang penuh.');
        $this->assertSame($tinggi('2026-11-22'), $tinggi('2026-11-21'), 'Titik tengah skala 1-10 dan skala 1-5 sama tinggi.');
        $this->assertSame(60.0, $tinggi('2026-11-19'), 'Skor tertinggi yang mungkin mengisi petak.');
        $this->assertGreaterThan(0.0, $tinggi('2026-11-20'), 'Skor terendah yang mungkin tetap terlihat.');
        $this->assertLessThan($tinggi('2026-11-22'), $tinggi('2026-11-20'));
    }

    public function test_skor_terendah_adalah_batang_terpendek_dan_lebih_pendek_dari_hari_kosong(): void
    {
        $atlet = Athlete::factory()->create();
        $this->entri($atlet, '2026-11-23', ReadinessStatus::Merah, null, ['score' => 1.0]); // skala 1-5
        $this->entri($atlet, '2026-11-22', ReadinessStatus::Kuning, null, ['score' => 2.0]);

        $batang = collect($this->batang($this->buka($atlet)->assertOk()->getContent()))->keyBy('tanggal');

        $this->assertLessThan((float) $batang['2026-11-22']['tinggi'], (float) $batang['2026-11-23']['tinggi']);
        $this->assertGreaterThan(0.0, (float) $batang['2026-11-23']['tinggi']);
        $this->assertLessThan((float) $batang['2026-11-21']['tinggi'], (float) $batang['2026-11-23']['tinggi']);
    }

    public function test_label_aria_grafik_readiness_menyebut_angka_dan_celah(): void
    {
        $atlet = Athlete::factory()->create();
        $this->entri($atlet, '2026-11-23', ReadinessStatus::Kuning, null, ['score' => 3.4]);

        $respons = $this->buka($atlet)->assertOk();
        preg_match('/<svg[^>]*data-grafik="readiness"[^>]*aria-label="([^"]*)"/', $respons->getContent(), $m);

        $this->assertNotEmpty($m, 'Grafik readiness harus punya aria-label.');
        $this->assertStringContainsString('role="img"', $respons->getContent());
        $this->assertStringContainsString('3,40', $m[1]);
        $this->assertStringContainsString('Kuning', $m[1]);
        $this->assertStringContainsString('belum mengisi', $m[1]);
        // Angka juga ada sebagai teks di halaman, bukan hanya di dalam SVG.
        $respons->assertSee('3,40');
    }

    public function test_grafik_tes_satu_item_satu_grafik(): void
    {
        $atlet = Athlete::factory()->create();
        $lompat = $this->item('Lompat jauh', true, 'cm');
        $sprint = $this->item('Sprint 20 m', false, 'detik');
        $this->hasil($atlet, $lompat, '2026-09-01', 210);
        $this->hasil($atlet, $sprint, '2026-09-01', 3.4);

        $isi = $this->buka($atlet)->assertOk()->getContent();

        $this->assertSame(2, preg_match_all('/<svg[^>]*data-grafik="tes"/', $isi));
        $this->assertSame(1, preg_match_all('/<svg[^>]*data-grafik="readiness"/', $isi));
        $this->assertSame(3, substr_count($isi, '<svg'));
    }

    public function test_tujuh_item_satu_rm_tetap_tujuh_grafik_terpisah(): void
    {
        $atlet = Athlete::factory()->create();
        foreach (range(1, 7) as $n) {
            $this->hasil($atlet, $this->item('1RM Latihan '.$n, true, 'kg'), '2026-09-01', 50 + $n);
        }

        $isi = $this->buka($atlet)->assertOk()->getContent();

        $this->assertSame(7, preg_match_all('/<svg[^>]*data-grafik="tes"/', $isi));
    }

    public function test_item_bilateral_digambar_dua_garis(): void
    {
        $atlet = Athlete::factory()->create();
        $item = $this->item('1 Leg Balance', true, 'detik', true);
        $this->hasil($atlet, $item, '2026-08-01', 10, 'kanan');
        $this->hasil($atlet, $item, '2026-08-01', 20, 'kiri');
        $this->hasil($atlet, $item, '2026-09-01', 14, 'kanan');
        $this->hasil($atlet, $item, '2026-09-01', 26, 'kiri');

        $isi = $this->buka($atlet)->assertOk()->getContent();

        preg_match_all('/<polyline[^>]*data-sisi="(kanan|kiri)"[^>]*points="([^"]*)"/', $isi, $m, PREG_SET_ORDER);
        $this->assertCount(2, $m, 'Satu polyline per sisi, bukan satu garis rata-rata.');
        $this->assertEqualsCanonicalizing(['kanan', 'kiri'], array_column($m, 1));
        $this->assertNotSame($m[0][2], $m[1][2], 'Kanan dan kiri punya bentuk garis berbeda.');
        $this->assertSame(4, substr_count($isi, '<circle'));

        // Tidak ada nilai rata-rata kanan-kiri (15 pada sesi pertama, 20 pada sesi kedua).
        preg_match('/<svg[^>]*data-grafik="tes"[^>]*aria-label="([^"]*)"/', $isi, $a);
        $this->assertStringContainsString('Kanan', $a[1]);
        $this->assertStringContainsString('Kiri', $a[1]);
        $this->assertStringContainsString('10,0', $a[1]);
        $this->assertStringContainsString('20,0', $a[1]);
        $this->assertStringNotContainsString('15,0', $a[1]);
    }

    public function test_item_rendah_baik_digambar_naik_ketika_membaik(): void
    {
        $atlet = Athlete::factory()->create();
        $sprint = $this->item('Sprint 20 m', false, 'detik');
        $this->hasil($atlet, $sprint, '2026-08-01', 3.8);
        $this->hasil($atlet, $sprint, '2026-09-01', 3.2); // lebih cepat = lebih baik

        $isi = $this->buka($atlet)->assertOk()->getContent();

        preg_match('/<polyline[^>]*points="([\d.]+),([\d.]+) ([\d.]+),([\d.]+)"/', $isi, $p);
        $this->assertNotEmpty($p);
        $this->assertLessThan((float) $p[2], (float) $p[4], 'y lebih kecil berarti lebih tinggi di layar: waktu turun harus tampak naik.');
        $this->assertStringContainsString('makin kecil makin baik', $isi);
    }

    public function test_nilai_null_adalah_celah_bukan_nol(): void
    {
        $atlet = Athlete::factory()->create();
        $item = $this->item('RAST', false, 'watt');
        $this->hasil($atlet, $item, '2026-07-01', 5.0);
        $this->hasil($atlet, $item, '2026-08-01', null);
        $this->hasil($atlet, $item, '2026-09-01', 6.0);

        $respons = $this->buka($atlet)->assertOk();
        $isi = $respons->getContent();

        $this->assertSame(2, substr_count($isi, '<circle'), 'Hanya dua titik nyata; null tidak digambar.');
        $this->assertSame(0, substr_count($isi, '<polyline'), 'Garis terputus oleh celah, tidak menyambung lewat nol.');
        $respons->assertSee('tidak terhitung', false);
        $respons->assertSee('Isian belum lengkap');
    }

    /**
     * Sumbu batang readiness dimulai dari batas bawah kuesioner, bukan nol.
     * Sumbu terpotong yang tidak dinyatakan membuat selisih kecil tampak besar,
     * dan "dihitung aplikasi" bukan jawaban untuk "angka ini dari mana".
     */
    public function test_halaman_menyatakan_sumbu_batang_tidak_dimulai_dari_nol(): void
    {
        $atlet = Athlete::factory()->create();
        $this->entri($atlet, '2026-11-23', ReadinessStatus::Hijau);

        $this->buka($atlet)->assertOk()
            ->assertSee('skor terendah yang mungkin')
            ->assertSee('bukan dari nol')
            ->assertSee('jendela [D&minus;13, D]', false);
    }

    /** Tanda hubung terbaca sebagai nol; item yang tak terhitung harus dikatakan. */
    public function test_item_yang_seluruh_nilainya_null_ditulis_tidak_terhitung_bukan_tanda_hubung(): void
    {
        $atlet = Athlete::factory()->create();
        $item = $this->item('RAST', false, 'watt');
        $this->hasil($atlet, $item, '2026-09-01', null);

        $respons = $this->buka($atlet)->assertOk();

        $this->assertStringContainsString('<span class="sp-nilai">tidak terhitung</span>', $respons->getContent());
        $this->assertStringNotContainsString('<span class="sp-nilai">-</span>', $respons->getContent());
    }

    public function test_item_tanpa_hasil_atlet_ini_tidak_digambar(): void
    {
        $atlet = Athlete::factory()->create();
        $lain = Athlete::factory()->create();
        $item = $this->item('Lompat jauh');
        $this->hasil($lain, $item, '2026-09-01', 200);

        $respons = $this->buka($atlet)->assertOk();

        $this->assertSame(0, preg_match_all('/<svg[^>]*data-grafik="tes"/', $respons->getContent()));
        $respons->assertSee('Belum ada hasil tes');
    }

    public function test_atlet_hanya_bisa_membuka_miliknya(): void
    {
        $a = Athlete::factory()->create();
        $b = Athlete::factory()->create();
        $akunA = User::factory()->forAthlete($a)->create();

        $this->actingAs($akunA)->get('/atlet/'.$b->id.'/detail')->assertForbidden();
        $this->actingAs($akunA)->get('/atlet/'.$a->id.'/detail')->assertOk();
    }

    public function test_pelatih_boleh_manajemen_ditolak_403(): void
    {
        $atlet = Athlete::factory()->create();

        $this->buka($atlet, Role::PelatihFisik)->assertOk();
        $this->buka($atlet, Role::PelatihTeknik)->assertOk();
        $this->buka($atlet, Role::Manajemen)->assertForbidden();
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        $atlet = Athlete::factory()->create();

        $this->get('/atlet/'.$atlet->id.'/detail')->assertRedirect('/login');
    }

    public function test_pelatih_teknik_tidak_melihat_catatan_keluhan(): void
    {
        $atlet = Athlete::factory()->create();
        $this->entri($atlet, '2026-11-23', ReadinessStatus::Merah, ReadinessStatus::Hijau, [
            'complaint' => true, 'complaint_note' => self::CATATAN,
        ]);

        $respons = $this->buka($atlet, Role::PelatihTeknik)->assertOk();
        $isi = $respons->getContent();

        $this->assertStringNotContainsString(self::CATATAN, $isi);
        $this->assertStringNotContainsString('Nyeri lutut', $isi);
        $this->assertStringNotContainsStringIgnoringCase('keluhan', $isi);
    }

    public function test_pelatih_teknik_menerima_status_tanpa_keluhan_di_setiap_saluran(): void
    {
        // Status penuh merah karena keluhan, tanpa keluhan hijau: selisihnya adalah bocoran.
        $atlet = Athlete::factory()->create();
        $this->entri($atlet, '2026-11-23', ReadinessStatus::Merah, ReadinessStatus::Hijau, [
            'complaint' => true, 'complaint_note' => self::CATATAN,
        ]);

        $isi = $this->buka($atlet, Role::PelatihTeknik)->assertOk()->getContent();

        $batang = collect($this->batang($isi))->keyBy('tanggal');
        $this->assertSame('hijau', $batang['2026-11-23']['status']);
        $this->assertStringNotContainsString('data-status="merah"', $isi);
        // Label aria dan daftar harian juga memakai status tanpa keluhan.
        preg_match('/<svg[^>]*data-grafik="readiness"[^>]*aria-label="([^"]*)"/', $isi, $a);
        $this->assertStringContainsString('23 Nov: Hijau', $a[1]);
        $this->assertStringNotContainsString('Merah', $a[1]);
        $this->assertSame(0, preg_match('/<li[^>]*data-status="merah"/', $isi));
    }

    public function test_pelatih_fisik_melihat_catatan_keluhan(): void
    {
        $atlet = Athlete::factory()->create();
        $this->entri($atlet, '2026-11-23', ReadinessStatus::Merah, ReadinessStatus::Hijau, [
            'complaint' => true, 'complaint_note' => self::CATATAN,
        ]);

        $respons = $this->buka($atlet, Role::PelatihFisik)->assertOk();

        $respons->assertSee(self::CATATAN);
        $batang = collect($this->batang($respons->getContent()))->keyBy('tanggal');
        $this->assertSame('merah', $batang['2026-11-23']['status']);
    }

    public function test_atlet_pemilik_melihat_catatan_keluhannya_sendiri(): void
    {
        $atlet = Athlete::factory()->create();
        $this->entri($atlet, '2026-11-23', ReadinessStatus::Merah, ReadinessStatus::Hijau, [
            'complaint' => true, 'complaint_note' => self::CATATAN,
        ]);

        $this->buka($atlet, User::factory()->forAthlete($atlet)->create())->assertOk()->assertSee(self::CATATAN);
    }

    public function test_beban_tidak_terdefinisi_ditulis_kata_bukan_angka(): void
    {
        $atlet = Athlete::factory()->create(); // tanpa riwayat latihan

        $respons = $this->buka($atlet)->assertOk();

        $this->assertSame(3, substr_count($respons->getContent(), 'tidak terdefinisi'), 'Monotony, strain, dan ACWR.');
    }

    public function test_beban_tujuh_hari_dihitung_dari_latihan(): void
    {
        $atlet = Athlete::factory()->create();
        foreach ([[17, 60, 5], [18, 60, 7], [19, 90, 6], [21, 60, 8]] as [$hari, $menit, $rpe]) {
            $sesi = TrainingSession::factory()->create(['session_date' => '2026-11-'.$hari, 'duration_minutes' => $menit]);
            SessionParticipation::factory()->create([
                'training_session_id' => $sesi->id, 'athlete_id' => $atlet->id,
                'attendance' => Attendance::Hadir, 'rpe' => $rpe,
            ]);
        }

        // 300 + 420 + 540 + 480 = 1740
        $this->buka($atlet)->assertOk()->assertSee('1.740');
    }

    public function test_ambang_sementara_ditampilkan_memakai_partial_bersama(): void
    {
        $atlet = Athlete::factory()->create();

        $this->buka($atlet)->assertOk()->assertSee('Ambang warna masih sementara');
    }

    public function test_jumlah_query_tetap_berapa_pun_data(): void
    {
        $hitung = function (Athlete $atlet): int {
            // Setting memoises per proses; kosongkan supaya kedua pengukuran sama-sama membaca settings.
            Setting::flushMemo();
            $akun = User::factory()->role(Role::PelatihFisik)->create();
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->buka($atlet, $akun)->assertOk();
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };

        $kecil = Athlete::factory()->create();
        $this->entri($kecil, '2026-11-23', ReadinessStatus::Hijau);
        $this->hasil($kecil, $this->item('Item kecil'), '2026-09-01', 10);
        // Riwayat lebih dari 28 hari membuat ACWR menempuh jalur query penuh.
        $lama = TrainingSession::factory()->create(['session_date' => '2026-09-01', 'duration_minutes' => 60]);
        SessionParticipation::factory()->create(['training_session_id' => $lama->id, 'athlete_id' => $kecil->id, 'attendance' => Attendance::Hadir, 'rpe' => 6]);
        $baru = TrainingSession::factory()->create(['session_date' => '2026-11-20', 'duration_minutes' => 60]);
        SessionParticipation::factory()->create(['training_session_id' => $baru->id, 'athlete_id' => $kecil->id, 'attendance' => Attendance::Hadir, 'rpe' => 6]);
        $dasar = $hitung($kecil);

        $besar = Athlete::factory()->create();
        foreach (range(0, 13) as $n) {
            $this->entri($besar, Carbon::parse('2026-11-10')->addDays($n)->toDateString(), ReadinessStatus::Hijau);
        }
        foreach (range(1, 6) as $n) {
            $item = $this->item('Item besar '.$n, true, 'cm', $n % 2 === 0);
            foreach (['2026-06-01', '2026-08-01', '2026-10-01'] as $tgl) {
                foreach ($item->isBilateral() ? ['kanan', 'kiri'] : [''] as $sisi) {
                    $this->hasil($besar, $item, $tgl, 10 + $n, $sisi);
                }
            }
        }
        SessionParticipation::factory()->create(['training_session_id' => $lama->id, 'athlete_id' => $besar->id, 'attendance' => Attendance::Hadir, 'rpe' => 6]);
        SessionParticipation::factory()->create(['training_session_id' => $baru->id, 'athlete_id' => $besar->id, 'attendance' => Attendance::Hadir, 'rpe' => 6]);

        // Yang menjaga dari N+1 adalah baris di atas: jumlahnya sama persis
        // untuk atlet berdata sedikit dan berdata banyak. Plafon di bawah hanya
        // mencegah jumlahnya merayap naik tanpa disadari. Naik dari 10 ke 11
        // pada 27 November 2026 karena layar ini menambah satu kueri untuk
        // mengambil entri hari ini (nadi istirahat dan lama tidur).
        $this->assertSame($dasar, $hitung($besar));
        $this->assertLessThanOrEqual(11, $dasar);
    }
}
