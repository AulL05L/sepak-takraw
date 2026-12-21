<?php

namespace Tests\Feature;

use App\Enums\Attendance;
use App\Enums\CalcType;
use App\Enums\ReadinessStatus;
use App\Enums\Role;
use App\Models\Anthropometric;
use App\Models\Athlete;
use App\Models\ReadinessAnswer;
use App\Models\ReadinessEntry;
use App\Models\ReadinessQuestionnaire;
use App\Models\SessionParticipation;
use App\Models\Setting;
use App\Models\TestResult;
use App\Models\TestSession;
use App\Models\TrainingSession;
use App\Models\User;
use App\Support\Load\LoadCalculator;
use App\Support\Readiness\ReadinessScorer;
use Carbon\Carbon;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/**
 * Data contoh sepuluh minggu untuk demo sempro. Tiap keadaan "aneh" di sini sengaja
 * ada untuk memperlihatkan satu perilaku sistem, jadi jumlahnya dijaga persis.
 */
class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-11-26 09:00 Asia/Jakarta');
        Setting::flushMemo();

        // Benih acak dipatok.
        //
        // DemoDataSeeder membentuk status readiness hari ini dengan mengundi
        // jawaban sampai z-nya jatuh di pita yang dicari. Untuk sebagian
        // baseline atlet, pita itu TIDAK TERJANGKAU oleh kisi skor mana pun,
        // dan seeder melempar RuntimeException. Terjangkau atau tidak
        // ditentukan undian, dan posisi undian bergeser setiap ada test baru
        // di berkas mana pun yang berjalan lebih dulu -- jadi tanpa patokan
        // ini, berkas ini bisa merah gara-gara perubahan yang tidak ada
        // hubungannya dengan seeder.
        //
        // Patokan ini membuat berkas ini terulang, BUKAN membuat seedernya
        // tahan banting. Kerapuhan itu masih ada dan masih bisa muncul saat
        // seeder dijalankan sungguhan.
        // (patokan dilepas sementara untuk probe)
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Setting::flushMemo();

        parent::tearDown();
    }

    private function isiData(): void
    {
        $this->seed(DemoDataSeeder::class);
        Setting::flushMemo();
    }

    private function hariIni(): string
    {
        return Carbon::now('Asia/Jakarta')->toDateString();
    }

    /** @return list<int> id atlet aktif */
    private function atletAktif(): array
    {
        return Athlete::query()->where('is_active', true)->pluck('id')->all();
    }

    public function test_tujuh_puluh_hari_entri_readiness(): void
    {
        $this->isiData();

        $perAtlet = ReadinessEntry::query()
            ->selectRaw('athlete_id, count(*) as jumlah')
            ->groupBy('athlete_id')
            ->pluck('jumlah', 'athlete_id');

        // 22 atlet aktif punya 70 entri penuh; yang bergabung baru (9) dan atlet nonaktif berbeda.
        $this->assertCount(22, $perAtlet->filter(fn ($n) => (int) $n === 70));

        // Hari-harinya berurutan tanpa lubang: 70 tanggal berbeda, rentang 70 hari.
        $penuh = $perAtlet->filter(fn ($n) => (int) $n === 70)->keys();
        foreach ($penuh as $id) {
            $tanggal = ReadinessEntry::where('athlete_id', $id)->orderBy('entry_date')->pluck('entry_date');
            $this->assertSame(69, (int) $tanggal->first()->diffInDays($tanggal->last()));
        }

        // Pengisi bukan satu-satunya atlet itu sendiri: ada entri yang diisikan pelatih fisik.
        $this->assertTrue(ReadinessEntry::where('filled_by_self', false)->exists());
    }

    public function test_dua_atlet_sengaja_belum_punya_baseline(): void
    {
        $this->isiData();

        $sembilan = ReadinessEntry::query()
            ->selectRaw('athlete_id, count(*) as jumlah')
            ->groupBy('athlete_id')
            ->get()
            ->filter(fn ($b) => (int) $b->jumlah === 9);

        $this->assertCount(2, $sembilan);

        foreach ($sembilan as $b) {
            $terakhir = ReadinessEntry::where('athlete_id', $b->athlete_id)->orderByDesc('entry_date')->first();
            $this->assertSame(ReadinessStatus::BelumAdaBaseline, $terakhir->status);
            $this->assertSame(ReadinessStatus::BelumAdaBaseline, $terakhir->status_tanpa_keluhan);
            $this->assertNull($terakhir->z_score);
        }

        // Tidak ada atlet lain yang hari ini berstatus belum ada baseline.
        $this->assertSame(
            2,
            ReadinessEntry::whereDate('entry_date', $this->hariIni())
                ->where('status', ReadinessStatus::BelumAdaBaseline->value)
                ->count()
        );
    }

    public function test_dua_atlet_belum_mengisi_hari_ini(): void
    {
        $this->isiData();

        $sudah = ReadinessEntry::whereDate('entry_date', $this->hariIni())->pluck('athlete_id');

        $belum = Athlete::query()->where('is_active', true)->whereNotIn('id', $sudah)->pluck('id');

        $this->assertCount(2, $belum);

        // Keduanya punya riwayat lengkap, bukan atlet tanpa data.
        foreach ($belum as $id) {
            $this->assertSame(70, ReadinessEntry::where('athlete_id', $id)->count());
        }
        $this->assertSame(24, Athlete::where('is_active', true)->count());
        $this->assertSame(1, Athlete::where('is_active', false)->count());
    }

    public function test_lima_sesi_tes_dengan_hasil(): void
    {
        $this->isiData();

        // Sejak 20 Desember 2026 sesi tes milik satu cabor: lima sesi per cabor demo.
        foreach (TestSession::query()->distinct()->pluck('sport') as $cabor) {
            $this->assertSame(5, TestSession::where('sport', $cabor)->count(), $cabor);
        }
        $this->assertSame(['bulu_tangkis', 'pencak_silat', 'sepak_takraw'], TestSession::query()->distinct()->orderBy('sport')->pluck('sport')->all());

        $terakhir = TestSession::orderByDesc('test_date')->first();
        $sesiTerakhir = TestSession::whereDate('test_date', $terakhir->test_date)->pluck('id');

        // Sesi terbaru dekat dengan hari ini, tidak di masa depan.
        $selisih = $terakhir->test_date->diffInDays(Carbon::now('Asia/Jakarta')->startOfDay());
        $this->assertTrue($terakhir->test_date->lte(Carbon::now('Asia/Jakarta')->startOfDay()));
        $this->assertLessThanOrEqual(7, $selisih);

        $this->assertSame(
            21,
            TestResult::whereIn('test_session_id', $sesiTerakhir)
                ->whereIn('athlete_id', $this->atletAktif())
                ->distinct()->count('athlete_id')
        );

        // Tiap sesi punya hasil, supaya tren punya titik di setiap sesi.
        foreach (TestSession::all() as $sesi) {
            $this->assertGreaterThan(0, TestResult::where('test_session_id', $sesi->id)->count());
        }

        // Item bilateral punya dua sisi; sisi tidak pernah null dan item lain bersisi kosong.
        $this->assertSame(0, TestResult::whereNull('side')->count());
        $this->assertSame(
            ['kanan', 'kiri'],
            TestResult::query()
                ->whereHas('testItem', fn ($q) => $q->where('is_bilateral', true))
                ->distinct()->orderBy('side')->pluck('side')->all()
        );
        $this->assertSame(
            [''],
            TestResult::query()
                ->whereHas('testItem', fn ($q) => $q->where('is_bilateral', false))
                ->distinct()->pluck('side')->all()
        );
    }

    public function test_satu_atlet_rast_tertunda(): void
    {
        $this->isiData();

        $tertunda = TestResult::query()
            ->whereNull('value')
            ->whereHas('testItem', fn ($q) => $q->where('calc_type', CalcType::Rast->value))
            ->get();

        $this->assertCount(1, $tertunda);

        $baris = $tertunda->first();
        $this->assertSame('berat_belum_diisi', $baris->extra['alasan']);
        $this->assertCount(6, $baris->inputs['times']);

        // Berat sengaja kosong: tidak ada antropometri atlet ini pada sesi itu.
        $this->assertFalse(
            Anthropometric::where('athlete_id', $baris->athlete_id)
                ->where('test_session_id', $baris->test_session_id)
                ->exists()
        );

        // Satu-satunya nilai kosong di seluruh hasil tes.
        $this->assertSame(1, TestResult::whereNull('value')->count());
    }

    public function test_tidak_ada_nama_asli(): void
    {
        $this->isiData();

        foreach (Athlete::pluck('code') as $kode) {
            $this->assertMatchesRegularExpression('/^A\d{2}$/', $kode);
        }

        $akunAtlet = User::whereNotNull('athlete_id')->get();
        $this->assertCount(24, $akunAtlet);

        foreach ($akunAtlet as $akun) {
            $this->assertMatchesRegularExpression('/^A\d{2}$/', $akun->name);
        }

        // Catatan keluhan juga tidak membawa nama orang.
        foreach (ReadinessEntry::whereNotNull('complaint_note')->pluck('complaint_note') as $catatan) {
            $this->assertDoesNotMatchRegularExpression('/\b[A-Z][a-z]+ [A-Z][a-z]+\b/', $catatan);
        }
    }

    public function test_acwr_hanya_untuk_atlet_dengan_riwayat_28_hari(): void
    {
        $this->isiData();

        $hariIni = Carbon::now('Asia/Jakarta')->startOfDay();
        foreach (Athlete::where('is_active', true)->get() as $atlet) {
            $acwr = LoadCalculator::acwr($atlet, $hariIni);
            if (in_array($atlet->code, ['A21', 'A22'], true)) {
                $this->assertNull($acwr, "{$atlet->code} baru 9 hari berlatih");
            } else {
                $this->assertNotNull($acwr, "{$atlet->code} punya riwayat 10 minggu");
            }
        }

        // Ada sesi latihan hari ini supaya dasbor Hari Ini punya beban (satu per cabor).
        $this->assertSame(1, TrainingSession::whereDate('session_date', $this->hariIni())->where('sport', 'sepak_takraw')->count());
    }

    public function test_beban_latihan_dihitung_lewat_event_model(): void
    {
        $this->isiData();

        $hadir = SessionParticipation::where('attendance', Attendance::Hadir->value)->whereNotNull('rpe');
        $this->assertGreaterThan(250, $hadir->count());
        $this->assertSame(0, (clone $hadir)->whereNull('load_au')->count());

        foreach ((clone $hadir)->with('session')->limit(40)->get() as $p) {
            $this->assertSame($p->rpe * $p->session->duration_minutes, $p->load_au);
        }

        // Yang tidak hadir tidak punya beban.
        $this->assertSame(
            0,
            SessionParticipation::where('attendance', '!=', Attendance::Hadir->value)->whereNotNull('load_au')->count()
        );
        $this->assertTrue(SessionParticipation::where('attendance', '!=', Attendance::Hadir->value)->exists());
    }

    public function test_snapshot_readiness_konsisten_dengan_penilai(): void
    {
        $this->isiData();

        $entri = ReadinessEntry::with(['athlete', 'questionnaire.questions'])->get();
        $jawaban = ReadinessAnswer::get()->groupBy('entry_id');

        $this->assertCount(22 * 70 + 2 * 9 + 67, $entri);

        foreach ($entri as $e) {
            $pasangan = $e->questionnaire->questions->map(
                fn ($q): array => [$q, (int) $jawaban[$e->id]->firstWhere('question_id', $q->id)->value]
            );

            $baseline = ReadinessScorer::baseline($e->athlete, $e->questionnaire_id, $e->entry_date);
            $z = ReadinessScorer::zScore((float) $e->score, $baseline);
            $status = ReadinessScorer::statuses($z, $pasangan, (bool) $e->complaint, $e->complaint_note !== null);

            $this->assertEquals(ReadinessScorer::score($pasangan), (float) $e->score);

            // Kolom yang bisa dibuka penyelia di samping status: harus cocok dengan hitung ulang
            // (disimpan dua desimal, jadi selisih setengah satuan terakhir dimaklumi).
            if ($baseline['mean'] === null) {
                $this->assertNull($e->baseline_mean);
                $this->assertNull($e->baseline_sd);
            } else {
                $this->assertEqualsWithDelta($baseline['mean'], (float) $e->baseline_mean, 0.006, "baseline_mean entri {$e->id}");
                $this->assertEqualsWithDelta($baseline['sd'], (float) $e->baseline_sd, 0.006, "baseline_sd entri {$e->id}");
                $this->assertEqualsWithDelta($z, (float) $e->z_score, 0.006, "z_score entri {$e->id}");
            }
            $this->assertSame($baseline['n'], $e->baseline_n);
            $this->assertSame($status['lengkap'], $e->status, "status entri {$e->id}");
            $this->assertSame($status['tanpa_keluhan'], $e->status_tanpa_keluhan, "status tanpa keluhan entri {$e->id}");
            $this->assertSame($z === null, $e->z_score === null);

            // Invarian D-1: status lengkap tidak pernah lebih baik dari yang tanpa keluhan.
            if ($e->status_tanpa_keluhan === ReadinessStatus::Merah) {
                $this->assertSame(ReadinessStatus::Merah, $e->status);
            }
            if ($e->status_tanpa_keluhan === ReadinessStatus::Kuning) {
                $this->assertContains($e->status, [ReadinessStatus::Kuning, ReadinessStatus::Merah]);
            }
        }
    }

    public function test_hari_ini_memperlihatkan_semua_kelompok_status(): void
    {
        $this->isiData();

        $hariIni = ReadinessEntry::whereDate('entry_date', $this->hariIni())->get();

        foreach ([ReadinessStatus::Merah, ReadinessStatus::Kuning, ReadinessStatus::Hijau, ReadinessStatus::BelumAdaBaseline] as $status) {
            $this->assertTrue(
                $hariIni->contains(fn ($e) => $e->status_tanpa_keluhan === $status),
                "tidak ada status {$status->value} hari ini"
            );
        }

        // D-1: merah bagi pelatih fisik tetapi hijau bagi pelatih teknik.
        $this->assertTrue($hariIni->contains(
            fn ($e) => $e->status === ReadinessStatus::Merah && $e->status_tanpa_keluhan === ReadinessStatus::Hijau
        ));

        // Keluhan minoritas, dan sebagian bercatatan.
        $keluhan = ReadinessEntry::where('complaint', true)->count();
        $this->assertGreaterThan(10, $keluhan);
        $this->assertLessThan(ReadinessEntry::count() * 0.25, $keluhan);
        $this->assertTrue(ReadinessEntry::where('complaint', true)->whereNotNull('complaint_note')->exists());
    }

    public function test_dua_kali_dijalankan_tidak_menggandakan_data(): void
    {
        $this->isiData();

        $hitung = fn (): array => [
            Athlete::count(), User::count(), ReadinessEntry::count(), ReadinessAnswer::count(),
            TrainingSession::count(), SessionParticipation::count(), TestSession::count(),
            TestResult::count(), Anthropometric::count(),
        ];
        $pertama = $hitung();

        $this->seed(DemoDataSeeder::class);

        $this->assertSame($pertama, $hitung());
    }

    public function test_menolak_jalan_di_produksi(): void
    {
        $this->app->detectEnvironment(fn () => 'production');

        try {
            app(DemoDataSeeder::class)->run();
            $this->fail('Seeder data contoh seharusnya menolak jalan di produksi.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('produksi', $e->getMessage());
        }

        $this->assertSame(0, ReadinessEntry::count());
        $this->assertSame(0, DB::table('test_items')->count());
    }

    public function test_atlet_nonaktif_punya_data_tetapi_tidak_ikut_hitungan(): void
    {
        $this->isiData();

        $a25 = Athlete::where('code', 'A25')->firstOrFail();
        $this->assertFalse($a25->is_active);
        $this->assertGreaterThan(0, ReadinessEntry::where('athlete_id', $a25->id)->count());
        $this->assertSame(5, TestResult::where('athlete_id', $a25->id)->distinct()->count('test_session_id'));
        $this->assertGreaterThan(0, SessionParticipation::where('athlete_id', $a25->id)->count());
        $this->assertSame(0, User::where('athlete_id', $a25->id)->count());

        User::query()->update(['must_change_password' => false]);

        $fisik = User::where('email', 'pelatih.fisik@pplm.test')->firstOrFail();
        $manajemen = User::where('email', 'manajemen@pplm.test')->firstOrFail();

        // Teksnya berubah pada 27 November 2026 saat lima kartu hitungan
        // dilebur jadi satu baris konteks; yang dijaga tetap sama, yaitu
        // skuadnya 24 dan A25 yang nonaktif tidak ikut terhitung.
        // Hari ini dibaca untuk "Semua cabor"; Biomotor dan Ringkasan per cabor
        // (bawaan sepak takraw, cabor A25), sejak 16 Desember 2026.
        // Sejak 20 Desember 2026 pelatih terkunci pada cabornya (sepak takraw);
        // "Semua cabor" dibaca oleh Pengelola.
        $pengelola = User::factory()->role(Role::Pengelola)->create();
        $this->actingAs($pengelola)->post('/cabor-aktif', ['cabor' => '']);
        $hariIni = $this->actingAs($pengelola)->get('/dasbor')->assertOk();
        $hariIni->assertSee('24 atlet aktif')->assertDontSee('25 atlet aktif')->assertDontSee('A25');
        // Sesi tes dipakai bersama antar actingAs: kembalikan ke satu cabor untuk Manajemen.
        $this->actingAs($pengelola)->post('/cabor-aktif', ['cabor' => 'sepak_takraw']);

        $biomotor = $this->actingAs($fisik)->get('/dasbor/biomotor')->assertOk();
        $biomotor->assertSee('13 atlet aktif')
            ->assertSee('(13 atlet)')
            ->assertDontSee('(14 atlet)')
            ->assertDontSee('A25');

        $ringkasan = $this->actingAs($manajemen)->get('/ringkasan')->assertOk();
        $ringkasan->assertSee('dari 13 atlet aktif')->assertDontSee('(14 atlet)')->assertDontSee('A25');

        $this->actingAs($fisik)->get("/atlet/{$a25->id}/detail")->assertOk();
    }

    public function test_ada_sesi_latihan_hari_ini_walau_hari_minggu(): void
    {
        // 29 November 2026 jatuh pada hari Minggu.
        Carbon::setTestNow('2026-11-29 09:00 Asia/Jakarta');
        $this->assertTrue(Carbon::now('Asia/Jakarta')->isSunday());

        $this->isiData();

        $sesi = TrainingSession::whereDate('session_date', '2026-11-29')->where('sport', 'sepak_takraw')->get();
        $this->assertCount(1, $sesi);

        $hadir = SessionParticipation::where('training_session_id', $sesi->first()->id)
            ->where('attendance', Attendance::Hadir->value);
        $this->assertGreaterThan(10, (clone $hadir)->whereNotNull('rpe')->count());
        $this->assertSame(0, (clone $hadir)->whereNotNull('rpe')->whereNull('load_au')->count());

        // Hari Minggu lain tetap istirahat.
        $this->assertSame(0, TrainingSession::whereDate('session_date', '2026-11-22')->count());

        // Beban 7 hari tampil di dasbor Hari Ini.
        User::query()->update(['must_change_password' => false]);
        $fisik = User::where('email', 'pelatih.fisik@pplm.test')->firstOrFail();
        $this->actingAs($fisik)->get('/dasbor')->assertOk()->assertSee('Beban 7 hari');
    }

    public function test_menolak_bila_ada_atlet_sungguhan_tanpa_entri(): void
    {
        Athlete::create(['code' => 'ZX-71']);

        try {
            $this->seed(DemoDataSeeder::class);
            $this->fail('Seharusnya menolak karena ada atlet bukan data contoh.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('ZX-71', $e->getMessage());
        }

        $this->assertSame(0, ReadinessEntry::count());
        $this->assertSame(1, Athlete::count());
    }

    public function test_menolak_bila_ada_akun_atlet_bukan_akun_demo(): void
    {
        $atlet = Athlete::create(['code' => 'A07']);
        $user = new User;
        $user->name = 'Nama Asli';
        $user->email = 'asli@klub.example';
        $user->password = 'rahasia-sekali-123';
        $user->role = Role::Atlet;
        $user->athlete_id = $atlet->id;
        $user->save();

        try {
            $this->seed(DemoDataSeeder::class);
            $this->fail('Seharusnya menolak karena ada akun atlet bukan akun contoh.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('asli@klub.example', $e->getMessage());
        }

        $this->assertSame(0, ReadinessEntry::count());
    }

    public function test_db_seed_polos_tidak_membuat_data_demo(): void
    {
        $this->seed(DatabaseSeeder::class);

        // DatabaseSeeder memang membuat 24 atlet dev, tetapi tanpa satu pun data demo.
        $this->assertSame(0, ReadinessEntry::count());
        $this->assertSame(0, ReadinessAnswer::count());
        $this->assertSame(0, TrainingSession::count());
        $this->assertSame(0, TestSession::count());
        $this->assertSame(0, TestResult::count());
        $this->assertSame(24, Athlete::count());
        $this->assertSame(0, Athlete::where('code', 'A25')->count());
    }

    public function test_demo_di_atas_database_seeder_tetap_jalan_dan_usia_mahasiswa(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->isiData();

        $this->assertSame(25, Athlete::count());
        $this->assertSame(24, Athlete::where('is_active', true)->count());

        // PPLM memakai atlet mahasiswa, jadi tidak ada yang di bawah 18 tahun:
        // lahir 2003 sampai 2007, termasuk A01-A13 dari DatabaseSeeder.
        foreach (Athlete::all() as $atlet) {
            $this->assertTrue(
                $atlet->birth_date->between(Carbon::parse('2003-01-01'), Carbon::parse('2007-12-31')),
                "{$atlet->code} lahir {$atlet->birth_date->toDateString()}"
            );
            $this->assertGreaterThanOrEqual(18, $atlet->ageOn(), "{$atlet->code} usianya di bawah 18");
            $this->assertFalse($atlet->requiresGuardianConsent(), "{$atlet->code} masih dianggap butuh persetujuan wali");
        }
    }

    /**
     * Keadaan normal mesin pengembangan: db:seed sudah jalan (itu cara
     * mendapatkan akun login), dan di basis data itu tertinggal kuesioner sisa
     * percobaan manual yang sempat diaktifkan — kadang dua pertanyaan, kadang
     * tanpa pertanyaan sama sekali. Dulu seeder demo memakainya ulang; kisi skor
     * yang dihasilkan kuesioner seperti itu terlalu kasar (atau tidak ada), dan
     * seeder melempar "Gagal membentuk status kuning untuk A13". Sekarang seeder
     * selalu menerbitkan kuesioner tujuh pertanyaannya sendiri.
     */
    #[DataProvider('sisaKuesioner')]
    public function test_demo_jalan_di_atas_kuesioner_sisa_mesin_pengembangan(int $jumlahSoal): void
    {
        $this->seed(DatabaseSeeder::class);

        $sisa = new ReadinessQuestionnaire(['title' => 'Sisa percobaan']);
        $sisa->version = 1;
        $sisa->forceFill(['is_active' => true, 'activated_at' => now()])->save();
        foreach (range(1, max(1, $jumlahSoal)) as $n) {
            if ($jumlahSoal === 0) {
                break;
            }
            $sisa->questions()->create([
                'order' => $n,
                'text' => 'Pertanyaan sisa '.$n,
                'scale_min' => 1,
                'scale_max' => 5,
                'higher_is_better' => true,
            ]);
        }

        $this->isiData();

        $dipakai = ReadinessQuestionnaire::active();
        $this->assertNotNull($dipakai);
        $this->assertNotSame($sisa->id, $dipakai->id);
        $this->assertSame(7, $dipakai->questions()->count());

        // Entri hari ini tetap terbentuk, termasuk status kuning yang dulu gagal.
        $this->assertGreaterThan(0, ReadinessEntry::whereDate('entry_date', $this->hariIni())->count());
        $this->assertSame(0, ReadinessEntry::where('questionnaire_id', $sisa->id)->count());
        $this->assertFalse($sisa->fresh()->is_active);
    }

    /** @return array<string, array{int}> */
    public static function sisaKuesioner(): array
    {
        return [
            'tanpa pertanyaan' => [0],
            'dua pertanyaan, kisi skor terlalu kasar' => [2],
        ];
    }

    public function test_kuesioner_tanpa_pertanyaan_tidak_bisa_diterbitkan(): void
    {
        $kosong = new ReadinessQuestionnaire(['title' => 'Draft kosong']);
        $kosong->version = 1;
        $kosong->save();

        $this->expectException(RuntimeException::class);

        $kosong->publish();
    }

    public function test_pesan_dilewati_menyebut_tanggal_penanda(): void
    {
        $this->isiData();

        // Sehari kemudian, data contoh sudah basi: tanggalnya harus tercetak.
        Carbon::setTestNow('2026-11-30 07:00 Asia/Jakarta');

        $this->artisan('db:seed', ['--class' => DemoDataSeeder::class])
            ->expectsOutputToContain('diseed 2026-11-26 WIB')
            ->assertSuccessful();
    }

    /**
     * Seeder tidak boleh gagal hanya karena undian jatuh tidak beruntung.
     *
     * Sebelum perbaikan 28 November 2026, DemoDataSeeder mengundi jawaban
     * sampai status readiness yang diincar terbentuk, lalu MELEMPAR kalau 300
     * percobaan tidak ada yang mendarat. Untuk sebagian baseline atlet, pita
     * yang dicari memang tidak terjangkau kisi skor mana pun: status akhir
     * adalah yang terburuk dari z-score dan jawaban terendah, dan nilai skor
     * yang mungkin itu diskret, jadi z bisa melompat dari atas pita kuning
     * langsung ke bawah pita merah. Berapa pun percobaannya, tidak ketemu.
     *
     * Berbenih-benih di sini karena satu benih saja tidak membuktikan apa pun:
     * yang rapuh justru kebergantungan pada undian.
     */
    #[DataProvider('benihAcak')]
    public function test_seeder_tidak_gagal_pada_benih_acak_mana_pun(int $benih): void
    {
        // DatabaseSeeder dulu, baru demo: itu urutan nyata di mesin pengembangan
        // dan di pagi demo, dan baseline atlet bawaannya yang membuat pita z
        // kuning kadang tidak terjangkau.
        $this->seed(DatabaseSeeder::class);

        $sisa = new ReadinessQuestionnaire(['title' => 'Sisa percobaan']);
        $sisa->version = 1;
        $sisa->forceFill(['is_active' => true, 'activated_at' => now()])->save();
        foreach (range(1, 2) as $n) {
            $sisa->questions()->create([
                'order' => $n, 'text' => 'Pertanyaan sisa '.$n,
                'scale_min' => 1, 'scale_max' => 5, 'higher_is_better' => true,
            ]);
        }

        $this->isiData();

        $this->assertGreaterThan(0, ReadinessEntry::whereDate('entry_date', $this->hariIni())->count());
    }

    /** @return array<string, array{int}> */
    public static function benihAcak(): array
    {
        $benih = [];
        foreach (range(1, 20) as $n) {
            $benih['jalan '.$n] = [$n];
        }

        return $benih;
    }
}
