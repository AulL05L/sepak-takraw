<?php

namespace Tests\Feature\Dashboard;

use App\Enums\Attendance;
use App\Enums\ReadinessStatus;
use App\Enums\Role;
use App\Models\Anthropometric;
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
use App\Support\Benchmark\Persentase;
use App\Support\Benchmark\Radar;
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
        $this->hasil($kecil, $this->acuan('Item kecil'), '2026-09-01', 10);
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
            $item = $this->acuan('Item besar '.$n, 70.0, null, true, $n % 2 === 0);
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
        // Naik dari 11 ke 14 pada 27 November 2026 karena radar menambah tiga
        // kueri tetap: item berbenchmark, nilai atlet ini, dan rerata tim. Kedua
        // atlet di atas sama-sama punya nilai pada item berbenchmark, supaya
        // ketiganya benar-benar berjalan pada kedua pengukuran.
        // Asimetri dan catatan otomatis (28 November 2026) tidak menaikkan plafon:
        // keduanya dihitung dari baris hasil tes yang sudah dibaca untuk kartu
        // grafik, jadi tambahannya nol query. Plafon tetap 14 dan kini juga
        // menjaga agar keduanya tidak diam-diam membuka query sendiri.
        // Naik dari 14 ke 15 pada 28 November 2026 karena profil kondisi fisik
        // mengambil baris antropometri atlet ini: satu query, berapa pun jumlah
        // sesinya. Rapor benchmark TIDAK ikut menaikkan plafon -- ia dihitung
        // dari baris hasil tes yang sudah dibaca untuk kartu grafik.
        // Naik dari 15 ke 17 pada 30 November 2026: profil dan detail atlet
        // disatukan, jadi akun (users) dan persetujuan wali (consents) ikut
        // dimuat. Dua query tetap, berapa pun data atletnya.
        // Naik dari 17 ke 24 pada 5 Desember 2026: arah pemulihan tujuh hari
        // (SinyalPemulihan) memuat entri + jawaban + pertanyaan, beban harian
        // (dua query), sesi tertua, dan dua pengaturan baseline. Tujuh query
        // tetap untuk tujuh hari sekaligus, berapa pun data atletnya.
        // Naik dari 24 ke 25 pada 14 Desember 2026: SinyalPemulihan memuat berat
        // badan dari antropometri untuk takaran nutrisi per kg. Satu query tetap.
        $this->assertSame($dasar, $hitung($besar));
        // Naik dari 25 ke 28 pada 15 Desember 2026: SinyalPemulihan membaca cabor
        // atlet, fase periodisasi, dan pertandingan untuk saran modalitas. Tiga
        // query tetap.
        // Naik ke 29 pada 16 Desember 2026: rekan satu cabor dimuat untuk
        // pembanding beban tim, supaya saran sama di semua layar.
        // Naik ke 31 pada hari yang sama: hari latihan kekuatan untuk aturan
        // ice bath, dan ambang pemulihan dari pengaturan pelatih.
        $this->assertLessThanOrEqual(31, $dasar);
    }

    // ---- Radar terhadap benchmark (spesifikasi 10.2) ----

    /** Item berbenchmark: target putra 70, putri sama kecuali disebut lain. */
    private function acuan(string $nama, float $putra = 70.0, ?float $putri = null, bool $tinggiBaik = true, bool $bilateral = false, string $satuan = 'cm'): TestItem
    {
        $pabrik = TestItem::factory();
        if ($bilateral) {
            $pabrik = $pabrik->bilateral();
        }

        return $pabrik->create([
            'name' => $nama, 'higher_is_better' => $tinggiBaik, 'unit' => $satuan,
            'target_l' => $putra, 'target_p' => $putri ?? $putra,
        ]);
    }

    /**
     * Sepuluh item berbenchmark, dua di antaranya bilateral: dua belas sumbu.
     *
     * @return list<TestItem>
     */
    private function sepuluhItem(): array
    {
        $item = [];
        foreach (range(1, 10) as $n) {
            $item[] = $this->acuan('Radar '.$n, 70.0, null, true, in_array($n, [4, 7], true));
        }

        return $item;
    }

    /** @param  list<TestItem>  $item */
    private function isiSemua(Athlete $atlet, array $item, string $tanggal, float $nilai): void
    {
        foreach ($item as $i) {
            foreach ($i->isBilateral() ? ['kanan', 'kiri'] : [''] as $sisi) {
                $this->hasil($atlet, $i, $tanggal, $nilai, $sisi);
            }
        }
    }

    /** SVG radar saja, atau string kosong bila tidak ada. */
    private function svgRadar(string $isi): string
    {
        return preg_match('/<svg[^>]*data-radar.*?<\/svg>/s', $isi, $m) === 1 ? $m[0] : '';
    }

    private function judulRadar(string $isi): string
    {
        preg_match('/<title[^>]*>(.*?)<\/title>/s', $this->svgRadar($isi), $m);

        return html_entity_decode($m[1] ?? '', ENT_QUOTES);
    }

    /** @return list<string> atribut points tiap polyline dengan data-garis tertentu */
    private function ruasGaris(string $isi, string $garis): array
    {
        preg_match_all('/<polyline[^>]*data-garis="'.$garis.'"[^>]*points="([^"]*)"/', $this->svgRadar($isi), $m);

        return $m[1];
    }

    /** Jumlah query yang dijalankan satu pembaca saat membuka halaman. */
    private function hitungQuery(Athlete $atlet, Role|User $siapa): int
    {
        Setting::flushMemo();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->buka($atlet, $siapa)->assertOk();
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $n;
    }

    // D-33: dua belas sumbu, tanpa BMI.
    public function test_radar_punya_dua_belas_sumbu_dan_tidak_memuat_bmi(): void
    {
        $atlet = Athlete::factory()->create(['gender' => 'L']);
        $item = $this->sepuluhItem();
        $this->isiSemua($atlet, $item, '2026-10-01', 63.0);

        $isi = $this->buka($atlet)->assertOk()->getContent();

        $this->assertSame(12, preg_match_all('/<tr[^>]*data-sumbu=/', $isi));
        $this->assertSame(0, preg_match('/bmi/i', $this->svgRadar($isi)));
        // Urutan tetap mengikuti kolom order; sisi bilateral Kanan lalu Kiri.
        preg_match_all('/<tr[^>]*data-sumbu="([^"]*)"/', $isi, $urut);
        $this->assertSame(
            ['Radar 1', 'Radar 2', 'Radar 3', 'Radar 4 Kanan', 'Radar 4 Kiri', 'Radar 5', 'Radar 6', 'Radar 7 Kanan', 'Radar 7 Kiri', 'Radar 8', 'Radar 9', 'Radar 10'],
            array_map(fn (string $s) => html_entity_decode($s), $urut[1]),
        );
    }

    public function test_item_tanpa_benchmark_bukan_sumbu(): void
    {
        $atlet = Athlete::factory()->create(['gender' => 'L']);
        $this->hasil($atlet, $this->acuan('Punya acuan'), '2026-10-01', 63);
        $this->hasil($atlet, $this->item('Tanpa acuan sama sekali'), '2026-10-01', 63);

        $isi = $this->buka($atlet)->assertOk()->getContent();

        $this->assertSame(1, preg_match_all('/<tr[^>]*data-sumbu=/', $isi));
        $this->assertStringNotContainsString('data-sumbu="Tanpa acuan sama sekali"', $isi);
    }

    // D-38, yang paling penting di tugas ini.
    public function test_pelatih_melihat_tiga_garis_termasuk_rerata_tim(): void
    {
        $atlet = Athlete::factory()->create(['gender' => 'L']);
        $lain = Athlete::factory()->create(['gender' => 'L']);
        $item = $this->sepuluhItem();
        $this->isiSemua($atlet, $item, '2026-10-01', 63.0);
        $this->isiSemua($lain, $item, '2026-10-01', 49.0);

        $respons = $this->buka($atlet)->assertOk();
        $isi = $respons->getContent();

        $this->assertCount(1, $this->ruasGaris($isi, 'atlet'));
        $this->assertCount(1, $this->ruasGaris($isi, 'tim'));
        $this->assertSame(1, preg_match('/data-garis="benchmark"/', $this->svgRadar($isi)));
        $respons->assertSee('Rerata tim');
        // (90 + 70) / 2 = 80 pada tiap sumbu, dari dua atlet, dan jumlahnya ditulis.
        $this->assertStringContainsString('data-persen-tim="80,0"', $isi);
        $this->assertStringContainsString('dari 2 atlet', $isi);
    }

    public function test_rerata_tim_memakai_benchmark_gender_masing_masing_dan_hanya_atlet_aktif(): void
    {
        $atlet = Athlete::factory()->create(['gender' => 'L']);
        $putri = Athlete::factory()->create(['gender' => 'P']);
        $nonaktif = Athlete::factory()->inactive()->create(['gender' => 'L']);
        $item = $this->acuan('Squat', 70.0, 35.0);
        $this->hasil($atlet, $item, '2026-10-01', 63.0);   // 63/70 = 90%
        $this->hasil($putri, $item, '2026-10-01', 35.0);   // 35/35 = 100%
        $this->hasil($nonaktif, $item, '2026-10-01', 7.0); // 10%, tidak ikut

        $isi = $this->buka($atlet)->assertOk()->getContent();

        // Benchmark putra untuk semua akan memberi 70%; benchmark masing-masing memberi 95%.
        $this->assertStringContainsString('data-persen-tim="95,0"', $isi);
        $this->assertStringContainsString('dari 2 atlet', $isi);
    }

    public function test_atlet_di_profilnya_sendiri_tidak_melihat_rerata_tim(): void
    {
        $atlet = Athlete::factory()->create(['gender' => 'L']);
        $lain = Athlete::factory()->create(['gender' => 'L']);
        $item = $this->sepuluhItem();
        $this->isiSemua($atlet, $item, '2026-10-01', 63.0);
        $this->isiSemua($lain, $item, '2026-10-01', 49.0);
        $akun = User::factory()->forAthlete($atlet)->create();

        $respons = $this->buka($atlet, $akun)->assertOk();
        $isi = $respons->getContent();

        // Radarnya ada, garis atlet dan benchmark digambar...
        $this->assertCount(1, $this->ruasGaris($isi, 'atlet'));
        $this->assertSame(1, preg_match('/data-garis="benchmark"/', $this->svgRadar($isi)));
        // ...tetapi tidak ada apa pun tentang tim: di gambar, di tabel, di teks, maupun angkanya.
        $respons->assertDontSee('rerata tim', false);
        $respons->assertDontSee('Rerata tim', false);
        $this->assertSame([], $this->ruasGaris($isi, 'tim'));
        $this->assertStringNotContainsString('data-garis="tim"', $isi);
        $this->assertStringNotContainsString('data-persen-tim', $isi);
        $this->assertStringNotContainsString('80,0', $isi);
    }

    public function test_atlet_tidak_memicu_query_rerata_tim(): void
    {
        $atlet = Athlete::factory()->create(['gender' => 'L']);
        $this->hasil($atlet, $this->acuan('Squat'), '2026-10-01', 63.0);

        // Data atlet lain tidak dibaca untuk pembaca ini, jadi tidak ada yang bisa bocor.
        $this->assertLessThan(
            $this->hitungQuery($atlet, Role::PelatihFisik),
            $this->hitungQuery($atlet, User::factory()->forAthlete($atlet)->create()),
        );
    }

    public function test_teks_pembaca_layar_hanya_menyebut_garis_yang_digambar(): void
    {
        $atlet = Athlete::factory()->create(['gender' => 'L']);
        $lain = Athlete::factory()->create(['gender' => 'L']);
        $item = $this->sepuluhItem();
        $this->isiSemua($atlet, $item, '2026-10-01', 63.0);
        $this->isiSemua($lain, $item, '2026-10-01', 49.0);

        $judulAtlet = $this->judulRadar($this->buka($atlet, User::factory()->forAthlete($atlet)->create())->getContent());
        $judulPelatih = $this->judulRadar($this->buka($atlet)->getContent());

        $this->assertNotSame('', $judulAtlet);
        $this->assertStringNotContainsString('tim', mb_strtolower($judulAtlet));
        $this->assertStringContainsString('benchmark', $judulAtlet);
        $this->assertStringContainsString('90,0', $judulAtlet);
        $this->assertStringNotContainsString('80,0', $judulAtlet);
        // Tiap sumbu terbaca.
        $this->assertStringContainsString('Radar 4 Kanan', $judulAtlet);
        $this->assertStringContainsString('Radar 10', $judulAtlet);

        $this->assertStringContainsString('rerata tim', mb_strtolower($judulPelatih));
        $this->assertStringContainsString('80,0', $judulPelatih);
    }

    // D-40.
    public function test_radar_memakai_sesi_terakhir_yang_atlet_itu_punya_nilainya_dan_menyebut_namanya(): void
    {
        $atlet = Athlete::factory()->create(['gender' => 'L']);
        $lain = Athlete::factory()->create(['gender' => 'L']);
        $item = $this->acuan('Squat');
        $this->hasil($atlet, $item, '2026-08-01', 35.0);   // sesi lama: 50%
        $this->hasil($atlet, $item, '2026-10-01', 63.0);   // sesi yang dipakai: 90%
        $this->hasil($lain, $item, '2026-11-01', 70.0);    // sesi terbaru, tetapi atlet ini tidak ikut

        $respons = $this->buka($atlet)->assertOk();

        $respons->assertSee('Tes 2026-10-01');
        $respons->assertDontSee('Tes 2026-11-01');
        $this->assertStringContainsString('data-persen="90,0"', $respons->getContent());
        $this->assertStringNotContainsString('data-persen="50,0"', $respons->getContent());
    }

    public function test_sesi_terakhir_yang_hanya_berisi_nilai_kosong_dilewati(): void
    {
        $atlet = Athlete::factory()->create(['gender' => 'L']);
        $item = $this->acuan('Squat');
        $this->hasil($atlet, $item, '2026-09-01', 63.0);
        $this->hasil($atlet, $item, '2026-10-01', null);   // tidak terhitung: bukan "nilai"

        $respons = $this->buka($atlet)->assertOk();

        $respons->assertSee('Tes 2026-09-01');
        $this->assertStringContainsString('data-persen="90,0"', $respons->getContent());
    }

    // D-31.
    public function test_sumbu_tanpa_nilai_memutus_garis_atlet_dan_ditulis_belum_diuji(): void
    {
        $atlet = Athlete::factory()->create(['gender' => 'L']);
        foreach ($this->sepuluhItem() as $i) {
            if ($i->name !== 'Radar 3') { // sumbu ke-3 dibiarkan kosong
                $this->isiSemua($atlet, [$i], '2026-10-01', 63.0);
            }
        }

        $isi = $this->buka($atlet)->assertOk()->getContent();

        // Sebelas sumbu terisi. Radar adalah siklus, jadi satu celah memberi SATU busur terbuka
        // (sisi sumbu 12 ke 1 tetap digambar), yang mulai tepat setelah celah dan berakhir tepat sebelumnya.
        $ruas = $this->ruasGaris($isi, 'atlet');
        $this->assertCount(1, $ruas);
        $titik = explode(' ', $ruas[0]);
        $this->assertCount(11, $titik);
        $this->assertSame(implode(',', Radar::titik(3, 12, 90.0)), $titik[0]);
        $this->assertSame(implode(',', Radar::titik(1, 12, 90.0)), $titik[10]);
        $this->assertContains(implode(',', Radar::titik(0, 12, 90.0)), $titik);
        $this->assertNotContains((Radar::LEBAR / 2).','.(Radar::TINGGI / 2), $titik);
        $this->assertMatchesRegularExpression('/data-sumbu="Radar 3".*?belum diuji/s', $isi);
    }

    public function test_nilai_tanpa_acuan_ditulis_belum_ada_acuan_dan_bukan_nol(): void
    {
        $atlet = Athlete::factory()->create(['gender' => null]);
        $this->hasil($atlet, $this->acuan('Beda target', 70.0, 35.0), '2026-10-01', 40.0);
        $this->hasil($atlet, $this->acuan('Sama target', 70.0, 70.0), '2026-10-01', 63.0);

        $isi = $this->buka($atlet)->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/data-sumbu="Beda target".*?belum ada acuan/s', $isi);
        $this->assertStringContainsString('data-persen="90,0"', $isi);
        $this->assertStringNotContainsString('data-persen="0,0"', $isi);
    }

    public function test_nol_tercatat_adalah_nol_persen_bukan_celah(): void
    {
        $atlet = Athlete::factory()->create(['gender' => 'L']);
        foreach (['A', 'B', 'C'] as $nama) {
            $this->hasil($atlet, $this->acuan('Item '.$nama), '2026-10-01', $nama === 'A' ? 0.0 : 63.0);
        }

        $isi = $this->buka($atlet)->assertOk()->getContent();

        $this->assertStringContainsString('data-persen="0,0"', $isi);
        $this->assertCount(1, $this->ruasGaris($isi, 'atlet'));
    }

    public function test_atlet_tanpa_hasil_tes_sama_sekali_tidak_menampilkan_radar(): void
    {
        $atlet = Athlete::factory()->create(['gender' => 'L']);
        $this->sepuluhItem();

        $respons = $this->buka($atlet)->assertOk();

        $respons->assertDontSee('data-radar', false);
        $respons->assertDontSee('terhadap benchmark');
    }

    public function test_atlet_yang_hanya_punya_item_tanpa_benchmark_tidak_menampilkan_radar(): void
    {
        $atlet = Athlete::factory()->create(['gender' => 'L']);
        $this->hasil($atlet, $this->item('Tanpa acuan'), '2026-10-01', 63.0);

        $this->buka($atlet)->assertOk()->assertDontSee('data-radar', false);
    }

    public function test_radar_tidak_memakai_atribut_penanganan_peristiwa(): void
    {
        $atlet = Athlete::factory()->create(['gender' => 'L']);
        $this->hasil($atlet, $this->acuan('Squat'), '2026-10-01', 63.0);

        $svg = $this->svgRadar($this->buka($atlet)->getContent());

        $this->assertNotSame('', $svg);
        $this->assertSame(0, preg_match('/\son[a-z]+\s*=/i', $svg));
    }

    // ---- Asimetri kanan-kiri dan catatan otomatis (spesifikasi 9.8, 9.9) ----

    /** Blok asimetri satu item, atau string kosong. */
    private function blokAsimetri(string $isi, string $nama): string
    {
        return preg_match('/<(\w+)[^>]*data-asimetri="'.preg_quote($nama, '/').'".*?<\/\1>/s', $isi, $m) === 1 ? $m[0] : '';
    }

    /** @return list<string> kalimat tiap catatan, urut tampil */
    private function kalimatCatatan(string $isi): array
    {
        preg_match_all('/data-catatan-teks[^>]*>(.*?)<\/p>/s', $isi, $m);

        return array_map(fn (string $t) => trim(html_entity_decode(strip_tags($t), ENT_QUOTES)), $m[1]);
    }

    /** Nilai lama dan baru satu item, pada dua tanggal. */
    private function duaSesi(Athlete $atlet, TestItem $item, float $lama, float $baru, string $tglLama = '2026-09-01', string $tglBaru = '2026-10-01'): void
    {
        $this->hasil($atlet, $item, $tglLama, $lama);
        $this->hasil($atlet, $item, $tglBaru, $baru);
    }

    public function test_menampilkan_batang_kanan_kiri_tiga_item_bilateral(): void
    {
        $atlet = Athlete::factory()->create();
        foreach (['1 Leg Balance' => [50.0, 40.0], '1 Leg Squat 1 menit' => [30.0, 30.0], '1RM Leg Extension' => [60.0, 45.0]] as $nama => [$kanan, $kiri]) {
            $item = $this->item($nama, true, 'kg', true);
            $this->hasil($atlet, $item, '2026-10-01', $kanan, 'kanan');
            $this->hasil($atlet, $item, '2026-10-01', $kiri, 'kiri');
        }

        $isi = $this->buka($atlet)->assertOk()->getContent();

        $this->assertSame(3, preg_match_all('/data-asimetri="/', $isi));
        $blok = $this->blokAsimetri($isi, '1 Leg Balance');
        $this->assertSame(2, preg_match_all('/<rect[^>]*data-batang="/', $blok));
        // Tanpa benchmark pun tetap digambar: asimetri membandingkan atlet dengan dirinya sendiri.
        $this->assertNotSame('', $this->blokAsimetri($isi, '1RM Leg Extension'));
        // Skala dari nol dan sama untuk kedua sisi: sisi besar penuh, sisi kecil sebanding.
        preg_match('/data-batang="kanan"[^>]*width="([\d.]+)"/', $blok, $kananW);
        preg_match('/data-batang="kiri"[^>]*width="([\d.]+)"/', $blok, $kiriW);
        $this->assertEqualsWithDelta(0.8, (float) $kiriW[1] / (float) $kananW[1], 0.01);
        $this->assertStringContainsString('Kanan', $blok);
        $this->assertStringContainsString('Kiri', $blok);
    }

    public function test_menandai_asimetri_sepuluh_persen_atau_lebih(): void
    {
        $atlet = Athlete::factory()->create();
        $tanda = $this->item('Item ditandai', true, 'cm', true);
        $aman = $this->item('Item aman', true, 'cm', true);
        $this->hasil($atlet, $tanda, '2026-10-01', 100, 'kanan');
        $this->hasil($atlet, $tanda, '2026-10-01', 90, 'kiri');
        $this->hasil($atlet, $aman, '2026-10-01', 100, 'kanan');
        $this->hasil($atlet, $aman, '2026-10-01', 91, 'kiri');

        $isi = $this->buka($atlet)->assertOk()->getContent();

        $ditandai = $this->blokAsimetri($isi, 'Item ditandai');
        $this->assertStringContainsString('data-ditandai', $ditandai);
        // Terbaca sebagai kata, bukan hanya warna batang; sisi yang lebih lemah disebut.
        $this->assertStringContainsString('Asimetri 10,0%', $ditandai);
        $this->assertStringContainsString('kiri lebih lemah', $ditandai);

        $tidak = $this->blokAsimetri($isi, 'Item aman');
        $this->assertStringNotContainsString('data-ditandai', $tidak);
        $this->assertStringContainsString('Asimetri 9,0%', $tidak);
    }

    public function test_sisi_lemah_pada_item_rendah_baik_adalah_sisi_yang_nilainya_lebih_besar(): void
    {
        $atlet = Athlete::factory()->create();
        $item = $this->item('Waktu bilateral', false, 'detik', true);
        $this->hasil($atlet, $item, '2026-10-01', 3.0, 'kanan');
        $this->hasil($atlet, $item, '2026-10-01', 4.0, 'kiri');

        $isi = $this->buka($atlet)->assertOk()->getContent();

        $this->assertStringContainsString('kiri lebih lemah', $this->blokAsimetri($isi, 'Waktu bilateral'));
    }

    public function test_satu_sisi_saja_menggambar_batang_tanpa_penanda(): void
    {
        $atlet = Athlete::factory()->create();
        $item = $this->item('Satu sisi', true, 'cm', true);
        $this->hasil($atlet, $item, '2026-10-01', 80, 'kanan');

        $isi = $this->buka($atlet)->assertOk()->getContent();

        $blok = $this->blokAsimetri($isi, 'Satu sisi');
        $this->assertSame(1, preg_match_all('/<rect[^>]*data-batang="kanan"/', $blok));
        $this->assertStringNotContainsString('data-ditandai', $blok);
        $this->assertStringNotContainsString('Asimetri ', $blok);
        // Bukan 100%: satu sisi belum diukur, bukan nol (D-31).
        $this->assertStringNotContainsString('100', $blok);
        $this->assertStringContainsString('kiri belum diuji', $blok);
    }

    public function test_kedua_sisi_harus_ada_di_sesi_yang_sama(): void
    {
        $atlet = Athlete::factory()->create();
        $item = $this->item('Beda sesi', true, 'cm', true);
        $this->hasil($atlet, $item, '2026-09-01', 50, 'kiri');
        $this->hasil($atlet, $item, '2026-10-01', 100, 'kanan');

        $isi = $this->buka($atlet)->assertOk()->getContent();

        $blok = $this->blokAsimetri($isi, 'Beda sesi');
        $this->assertStringNotContainsString('data-ditandai', $blok);
        $this->assertStringNotContainsString('Asimetri ', $blok);
    }

    public function test_item_tidak_bilateral_dan_item_tidak_aktif_tidak_punya_asimetri(): void
    {
        $atlet = Athlete::factory()->create();
        $this->hasil($atlet, $this->item('Biasa'), '2026-10-01', 50);
        $mati = TestItem::factory()->bilateral()->inactive()->create(['name' => 'Bilateral mati']);
        $this->hasil($atlet, $mati, '2026-10-01', 100, 'kanan');
        $this->hasil($atlet, $mati, '2026-10-01', 50, 'kiri');

        $isi = $this->buka($atlet)->assertOk()->getContent();

        $this->assertSame(0, preg_match_all('/data-asimetri="/', $isi));
    }

    // D-40.
    public function test_catatan_membandingkan_dua_sesi_terakhir_yang_atlet_itu_punya_nilainya(): void
    {
        $atlet = Athlete::factory()->create();
        $lompat = $this->item('Vertical jump');
        $lain = $this->item('Item lain');
        $this->hasil($atlet, $lompat, '2026-09-01', 50);
        $this->hasil($atlet, $lompat, '2026-10-01', 40);
        // Sesi terakhir menurut kalender: atlet hanya diuji item lain, melewatkan lompat.
        $this->hasil($atlet, $lain, '2026-11-01', 10);

        $isi = $this->buka($atlet)->assertOk()->getContent();

        $this->assertSame(['Vertical jump turun 20,0% dari Tes 2026-09-01'], $this->kalimatCatatan($isi));
    }

    public function test_catatan_melewati_sesi_yang_nilainya_kosong(): void
    {
        $atlet = Athlete::factory()->create();
        $item = $this->item('Vertical jump');
        $this->hasil($atlet, $item, '2026-08-01', 50);
        $this->hasil($atlet, $item, '2026-09-01', null);
        $this->hasil($atlet, $item, '2026-10-01', 40);

        $isi = $this->buka($atlet)->assertOk()->getContent();

        $this->assertSame(['Vertical jump turun 20,0% dari Tes 2026-08-01'], $this->kalimatCatatan($isi));
    }

    public function test_catatan_item_rendah_baik_memakai_kata_mutu(): void
    {
        $atlet = Athlete::factory()->create();
        $this->duaSesi($atlet, $this->item('Sprint 20 m', false, 'detik'), 3.0, 2.8);
        $this->duaSesi($atlet, $this->item('T Test', false, 'detik'), 10.0, 11.0);

        $isi = $this->buka($atlet)->assertOk()->getContent();

        $kalimat = $this->kalimatCatatan($isi);
        $this->assertContains('Sprint 20 m membaik 6,7% dari Tes 2026-09-01', $kalimat);
        $this->assertContains('T Test memburuk 10,0% dari Tes 2026-09-01', $kalimat);
    }

    public function test_catatan_item_bilateral_membandingkan_tiap_sisi_sendiri_sendiri(): void
    {
        $atlet = Athlete::factory()->create();
        $item = $this->item('1 Leg Balance', true, 'detik', true);
        $this->hasil($atlet, $item, '2026-09-01', 50, 'kanan');
        $this->hasil($atlet, $item, '2026-09-01', 50, 'kiri');
        $this->hasil($atlet, $item, '2026-10-01', 50, 'kanan');
        $this->hasil($atlet, $item, '2026-10-01', 40, 'kiri');

        $isi = $this->buka($atlet)->assertOk()->getContent();

        $this->assertSame(['1 Leg Balance kiri turun 20,0% dari Tes 2026-09-01'], $this->kalimatCatatan($isi));
    }

    public function test_catatan_paling_banyak_lima_dan_yang_memburuk_lebih_dulu(): void
    {
        $atlet = Athlete::factory()->create();
        // Lama 100; nilai baru menentukan besar dan arah. Dua yang membaik terkecil tersisih.
        foreach (['A' => 80, 'B' => 85, 'C' => 90, 'D' => 94, 'E' => 130, 'F' => 120, 'G' => 110] as $nama => $baru) {
            $this->duaSesi($atlet, $this->item('Item '.$nama), 100.0, (float) $baru);
        }

        $isi = $this->buka($atlet)->assertOk()->getContent();

        $kalimat = $this->kalimatCatatan($isi);
        $this->assertCount(5, $kalimat);
        $this->assertSame(
            ['Item A turun 20,0%', 'Item B turun 15,0%', 'Item C turun 10,0%', 'Item D turun 6,0%', 'Item E naik 30,0%'],
            array_map(fn (string $k) => explode(' dari ', $k)[0], $kalimat),
        );
        // Yang tidak tampil disebut jumlahnya, bukan menghilang diam-diam.
        $this->assertStringContainsString('2 perubahan lain', $isi);
    }

    public function test_perubahan_di_bawah_lima_persen_tidak_jadi_catatan(): void
    {
        $atlet = Athlete::factory()->create();
        $this->duaSesi($atlet, $this->item('Hampir'), 100.0, 95.1);
        $this->duaSesi($atlet, $this->item('Tepat'), 100.0, 95.0);
        $this->duaSesi($atlet, $this->item('Naik kecil'), 100.0, 103.0);

        $isi = $this->buka($atlet)->assertOk()->getContent();

        $this->assertSame(['Tepat turun 5,0% dari Tes 2026-09-01'], $this->kalimatCatatan($isi));
    }

    public function test_atlet_yang_stabil_diberi_tahu_bukan_dibiarkan_kosong(): void
    {
        $atlet = Athlete::factory()->create();
        $this->duaSesi($atlet, $this->item('Stabil'), 100.0, 101.0);

        $isi = $this->buka($atlet)->assertOk()->getContent();

        $this->assertSame([], $this->kalimatCatatan($isi));
        $this->assertStringContainsString('Tidak ada perubahan', $isi);
    }

    public function test_bagian_catatan_tidak_ditampilkan_bila_baru_satu_sesi(): void
    {
        $atlet = Athlete::factory()->create();
        $this->hasil($atlet, $this->item('Sekali'), '2026-10-01', 50);

        $isi = $this->buka($atlet)->assertOk()->getContent();

        $this->assertStringNotContainsString('data-catatan-bagian', $isi);
    }

    public function test_nilai_lama_nol_tidak_menjadi_catatan(): void
    {
        $atlet = Athlete::factory()->create();
        $this->duaSesi($atlet, $this->item('Dari nol'), 0.0, 50.0);

        $this->assertSame([], $this->kalimatCatatan($this->buka($atlet)->assertOk()->getContent()));
    }

    public function test_catatan_tidak_pernah_membandingkan_antar_item(): void
    {
        $atlet = Athlete::factory()->create();
        // Dua item, masing-masing satu sesi, angkanya jauh berbeda.
        $this->hasil($atlet, $this->item('Item satu'), '2026-09-01', 100);
        $this->hasil($atlet, $this->item('Item dua'), '2026-10-01', 10);

        $isi = $this->buka($atlet)->assertOk()->getContent();

        $this->assertSame([], $this->kalimatCatatan($isi));
    }

    public function test_tiap_catatan_menyebut_tepat_satu_item(): void
    {
        $atlet = Athlete::factory()->create();
        $this->duaSesi($atlet, $this->item('Alfa'), 100.0, 70.0);
        $this->duaSesi($atlet, $this->item('Beta'), 100.0, 130.0);

        $kalimat = $this->kalimatCatatan($this->buka($atlet)->assertOk()->getContent());

        $this->assertCount(2, $kalimat);
        foreach ($kalimat as $k) {
            $this->assertSame(1, (int) str_contains($k, 'Alfa') + (int) str_contains($k, 'Beta'));
        }
    }

    // D-30.
    public function test_menandai_ambang_asimetri_dan_catatan_belum_berujukan(): void
    {
        $atlet = Athlete::factory()->create();
        $item = $this->item('Bilateral', true, 'cm', true);
        foreach (['2026-09-01', '2026-10-01'] as $tgl) {
            $this->hasil($atlet, $item, $tgl, 50, 'kanan');
            $this->hasil($atlet, $item, $tgl, 50, 'kiri');
        }

        $isi = $this->buka($atlet)->assertOk()->getContent();

        preg_match('/<section[^>]*data-asimetri-bagian.*?<\/section>/s', $isi, $asimetri);
        preg_match('/<section[^>]*data-catatan-bagian.*?<\/section>/s', $isi, $catatan);
        $this->assertStringContainsString('10%', strip_tags($asimetri[0]));
        $this->assertStringContainsString('belum berujukan', $asimetri[0]);
        $this->assertStringContainsString('5%', strip_tags($catatan[0]));
        $this->assertStringContainsString('belum berujukan', $catatan[0]);
    }

    public function test_asimetri_dan_catatan_tidak_memakai_atribut_penanganan_peristiwa(): void
    {
        $atlet = Athlete::factory()->create();
        $item = $this->item('Bilateral', true, 'cm', true);
        foreach (['2026-09-01', '2026-10-01'] as $tgl) {
            $this->hasil($atlet, $item, $tgl, 50, 'kanan');
            $this->hasil($atlet, $item, $tgl, 40, 'kiri');
        }

        $isi = $this->buka($atlet)->assertOk()->getContent();

        $this->assertStringContainsString('data-asimetri-bagian', $isi);
        $this->assertStringContainsString('data-catatan-bagian', $isi);
        $this->assertSame(0, preg_match('/<[^>]+\son\w+\s*=/i', $isi));
    }

    public function test_jumlah_query_tetap_setelah_asimetri_dan_catatan(): void
    {
        $sedikit = Athlete::factory()->create();
        $banyak = Athlete::factory()->create();
        $bilateral = $this->item('Bilateral', true, 'cm', true);
        $biasa = $this->item('Biasa');
        // Keduanya menempuh jalur asimetri dan catatan; yang satu berdata jauh lebih banyak.
        foreach (['2026-09-01', '2026-10-01'] as $tgl) {
            $this->hasil($sedikit, $bilateral, $tgl, 50, 'kanan');
            $this->hasil($sedikit, $bilateral, $tgl, 40, 'kiri');
            $this->hasil($sedikit, $biasa, $tgl, $tgl === '2026-09-01' ? 50 : 30);
        }
        foreach (range(1, 8) as $n) {
            $i = $this->item('Banyak '.$n, true, 'cm', $n % 2 === 0);
            foreach (['2026-06-01', '2026-08-01', '2026-10-01'] as $tgl) {
                foreach ($i->isBilateral() ? ['kanan', 'kiri'] : [''] as $sisi) {
                    $this->hasil($banyak, $i, $tgl, 20 + $n * ($tgl === '2026-10-01' ? 2 : 1), $sisi);
                }
            }
        }

        $kecil = $this->hitungQuery($sedikit, Role::PelatihFisik);
        $besar = $this->hitungQuery($banyak, Role::PelatihFisik);

        $this->assertSame($kecil, $besar);
    }

    // ---- Fix 1: teks pembaca layar mengikuti konstanta yang sama dengan geometri ----

    public function test_judul_radar_untuk_pembaca_layar_memakai_skala_dari_konstanta(): void
    {
        $atlet = Athlete::factory()->create(['gender' => 'L']);
        $item = $this->sepuluhItem();
        $this->isiSemua($atlet, $item, '2026-10-01', 63.0);

        $isi = $this->buka($atlet)->assertOk()->getContent();

        preg_match('/<title id="radar-judul">(.*?)<\/title>/s', $isi, $m);
        $maks = number_format(Radar::SKALA_MAKS, 0, ',', '.');
        $setara = number_format(Persentase::SETARA, 0, ',', '.');
        $this->assertStringContainsString("Skala 0 sampai {$maks} persen, cincin benchmark di {$setara} persen.", $m[1]);
        $this->assertStringContainsString("Benchmark {$setara}% (putus-putus)", $isi);
        $this->assertStringContainsString("benchmark ({$setara}%)", $isi);
    }

    // ---- Profil kondisi fisik dan rapor benchmark (meniru tata letak Excel klien) ----

    private function antropometri(Athlete $atlet, string $tanggal, int $tinggi, float $berat): void
    {
        $sesi = TestSession::query()->whereDate('test_date', $tanggal)->first()
            ?? TestSession::factory()->create(['test_date' => $tanggal, 'label' => 'Tes '.$tanggal]);

        Anthropometric::factory()->create([
            'test_session_id' => $sesi->id,
            'athlete_id' => $atlet->id,
            'height_cm' => $tinggi,
            'weight_kg' => $berat,
        ]);
    }

    /**
     * Kartu profil memakai ukuran SESI TES terakhir, bukan ukuran pagi hari ini.
     * Keduanya ada di layar yang sama dan gampang tertukar.
     */
    public function test_kartu_profil_memakai_antropometri_sesi_tes_terakhir(): void
    {
        $atlet = Athlete::factory()->create(['gender' => 'L']);
        $this->antropometri($atlet, '2026-09-01', 170, 60.0);
        $this->antropometri($atlet, '2026-10-01', 170, 64.0);

        $respons = $this->buka($atlet)->assertOk();
        $t = $respons->viewData('antropometri');

        $this->assertSame(64.0, $t['terakhir']['berat']);
        $this->assertSame(170, $t['terakhir']['tinggi']);
        // 64 / 1,70^2 = 22,145...; kategorinya lewat Bmi::category, bukan ambang tersalin.
        $this->assertEqualsWithDelta(22.15, $t['terakhir']['bmi'], 0.0001);
        $this->assertSame('NORMAL', $t['terakhir']['kategori']);
        $this->assertCount(2, $t['tren']);
        $respons->assertSee('22,15', false)->assertSee('Normal');
    }

    /**
     * Grafik berat badan TIDAK memakai aturan "makin tinggi makin baik" yang
     * berlaku di seluruh grafik biomotor. Kalimat peringatannya wajib ada:
     * tanpa itu, pelatih membacanya dengan aturan yang salah.
     */
    public function test_grafik_berat_menyatakan_tinggi_berarti_besar_bukan_baik(): void
    {
        $atlet = Athlete::factory()->create(['gender' => 'L']);
        $this->antropometri($atlet, '2026-09-01', 170, 60.0);
        $this->antropometri($atlet, '2026-10-01', 170, 64.0);

        $respons = $this->buka($atlet)->assertOk();

        $respons->assertSee('angkanya lebih besar')
            ->assertSee('pada berat badan tidak ada arah yang lebih baik')
            ->assertSee('data-sisi="berat"', false);

        // Berat terbesar duduk paling atas; y terkecil berarti paling tinggi di layar.
        $tren = $respons->viewData('antropometri')['tren'];
        $this->assertLessThan($tren[0]['y'], $tren[1]['y']);
    }

    /**
     * Rapor memakai rumus %Performance yang sama dengan heatmap: untuk item yang
     * makin kecil makin baik, benchmark DIBAGI nilai. Menukarnya membuat atlet
     * yang lebih lambat tampak lebih baik.
     */
    public function test_rapor_memakai_rumus_persentase_yang_sama_dengan_heatmap(): void
    {
        $atlet = Athlete::factory()->create(['gender' => 'L']);
        $sprint = $this->acuan('Sprint 20 m', 2.8, 2.8, false, false, 'detik');
        $this->hasil($atlet, $sprint, '2026-10-01', 3.5);

        $respons = $this->buka($atlet)->assertOk();
        $rapor = $respons->viewData('rapor');

        $this->assertCount(1, $rapor['baris']);
        $this->assertSame('Sprint 20 m', $rapor['baris'][0]['nama']);
        $this->assertSame(2.8, $rapor['baris'][0]['benchmark']);
        // 2,8 / 3,5 = 80% -> kuning. Rumus terbalik akan memberi 125% dan hijau.
        $this->assertEqualsWithDelta(80.0, $rapor['baris'][0]['sel'][0]['persen'], 0.0001);
        $this->assertSame('kuning', $rapor['baris'][0]['sel'][0]['warna']);
        $respons->assertSee('80,0%', false);
    }

    /**
     * Sesi yang atlet ini tidak ikuti jadi kotak kosong, bukan nol persen.
     */
    public function test_rapor_membedakan_belum_diuji_dari_nol(): void
    {
        $atlet = Athlete::factory()->create(['gender' => 'L']);
        $item = $this->acuan('Vertical jump', 70.0);
        $this->hasil($atlet, $item, '2026-09-01', 63.0);
        // Sesi kedua ada karena item lain diuji; Vertical jump tidak.
        $this->hasil($atlet, $this->acuan('Sit and reach', 28.0), '2026-10-01', 28.0);

        $respons = $this->buka($atlet)->assertOk();
        $rapor = $respons->viewData('rapor');

        $this->assertCount(2, $rapor['sesi']);
        $lompat = collect($rapor['baris'])->firstWhere('nama', 'Vertical jump');
        $this->assertEqualsWithDelta(90.0, $lompat['sel'][0]['persen'], 0.0001);
        $this->assertNull($lompat['sel'][1]['persen']);
        $this->assertNull($lompat['sel'][1]['warna']);
        $respons->assertSee('belum diuji');
    }

    /**
     * Item tanpa benchmark disebut namanya di bawah tabel, bukan dijadikan baris
     * berisi tanda hubung: baris kosong sepanjang tabel terbaca sebagai
     * "atletnya belum diuji", padahal acuannya yang belum ada.
     */
    public function test_item_tanpa_benchmark_disebut_bukan_jadi_baris_kosong(): void
    {
        $atlet = Athlete::factory()->create(['gender' => 'L']);
        $this->hasil($atlet, $this->acuan('Vertical jump', 70.0), '2026-10-01', 63.0);
        $this->hasil($atlet, $this->item('1RM Squat', true, 'kg'), '2026-10-01', 90.0);

        $respons = $this->buka($atlet)->assertOk();
        $rapor = $respons->viewData('rapor');

        $this->assertSame(['Vertical jump'], array_column($rapor['baris'], 'nama'));
        $this->assertSame(['1RM Squat'], $rapor['tanpa_acuan']);
        $respons->assertSee('1 item belum punya benchmark', false);
    }
}
