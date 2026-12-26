<?php

namespace Database\Seeders;

use App\Enums\Attendance;
use App\Enums\CalcType;
use App\Enums\KeputusanPelatih;
use App\Enums\ReadinessStatus;
use App\Enums\Role;
use App\Models\Anthropometric;
use App\Models\Athlete;
use App\Models\Competition;
use App\Models\ProcessTiming;
use App\Models\ReadinessAnswer;
use App\Models\ReadinessEntry;
use App\Models\ReadinessQuestion;
use App\Models\ReadinessQuestionnaire;
use App\Models\RecoveryDecision;
use App\Models\RuleVersion;
use App\Models\SessionParticipation;
use App\Models\Setting;
use App\Models\TestItem;
use App\Models\TestResult;
use App\Models\TestSession;
use App\Models\TrainingPhase;
use App\Models\TrainingSession;
use App\Models\User;
use App\Support\Cabor\Cabor;
use App\Support\Pemulihan\ArahPemulihan;
use App\Support\Pemulihan\SinyalPemulihan;
use App\Support\Readiness\ReadinessScorer;
use App\Support\Tests\CalculatorFactory;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

/**
 * Data contoh sepuluh minggu untuk demo sempro: skuad 24 atlet aktif (A01 sampai
 * A24) ditambah satu atlet nonaktif berdata (A25), entri readiness, sesi latihan
 * dengan RPE, lima sesi tes, dan akun contoh.
 *
 * Cara menjalankan, SENGAJA eksplisit dan tidak ikut `php artisan db:seed`:
 *
 *     php artisan db:seed --class=DemoDataSeeder
 *
 * Alasannya: db:seed dijalankan tanpa banyak berpikir, dan basis data kosong yang
 * dimaksudkan untuk data atlet sungguhan tidak boleh terisi atlet palsu.
 *
 * Bukan data sungguhan. Tidak ada nama asli: atlet hanya berkode A01 dan
 * seterusnya, dan seluruh angka dibuat dengan fake() dalam rentang yang masuk
 * akal bagi tim sepak takraw remaja, bukan disalin dari workbook klien.
 * Hasilnya deterministik (fake() diberi benih tetap), jadi demo hari ini dan
 * demo besok memperlihatkan cerita yang sama; hanya tanggalnya yang bergeser
 * mengikuti hari ini.
 *
 * Tiap keadaan yang tampak ganjil di bawah ini sengaja ada, untuk memperlihatkan
 * satu perilaku sistem, dan jumlahnya dijaga persis oleh DemoSeederTest:
 *
 * - Dua atlet baru bergabung (9 entri): berstatus BelumAdaBaseline. Sistem
 *   menolak mewarnai atlet yang belum dikenalnya.
 * - Dua atlet belum mengisi hari ini: "belum isi" tampil di atas hijau.
 * - Satu baris RAST bernilai null karena berat badannya sengaja tidak diisi:
 *   jalur hitung ulang tertunda.
 * - Atlet baru baru 9 hari berlatih: ACWR mereka tidak terdefinisi, sementara
 *   atlet lama punya riwayat 10 minggu.
 * - Beberapa keluhan bercatatan yang membuat status lengkap merah sementara
 *   status tanpa keluhan hijau (D-1).
 *
 * Dua urutan yang tidak boleh dibalik:
 *
 * 1. Atlet RAST tertunda tidak pernah diberi baris antropometri pada sesi tes
 *    terakhir. AnthropometricObserver menghitung ulang RAST tiap kali berat
 *    atlet pada sesi itu disimpan, sehingga satu-satunya cara menjaga barisnya
 *    tertunda adalah tidak menyimpan berat itu sama sekali.
 * 2. Beban latihan dan snapshot readiness disimpan lewat model, bukan insert
 *    massal: load_au dihitung oleh event saving model, dan baseline entri
 *    berikutnya dibaca dari entri yang baru disimpan.
 *
 * SEED ULANG PADA PAGI HARI DEMO, di basis data bersih. Seluruh tanggal data
 * contoh dipaku ke hari ia dibuat; dijalankan ulang di basis data yang sudah
 * berpenanda, seeder ini hanya melewatinya (dan mencetak tanggal penandanya),
 * sehingga data minggu lalu membuat tiap atlet tampil "belum mengisi" dan tidak
 * ada sesi latihan hari ini.
 *
 * Idempoten lewat penanda Setting 'demo.data_contoh'. Menolak jalan di produksi,
 * dan menolak bila basis data sudah berisi data bukan-demo, supaya data sungguhan
 * tidak tercampur.
 */
class DemoDataSeeder extends Seeder
{
    private const PENANDA = 'demo.data_contoh';

    private const BENIH = 2611;

    /** Jumlah atlet aktif skuad demo: A01 sampai A24. */
    private const JUMLAH_ATLET = 24;

    /**
     * Atlet nonaktif yang tetap punya data: riwayat readiness, latihan, dan lima
     * sesi tes. Ia berhenti beberapa hari lalu; tugasnya melatih aturan bahwa atlet
     * nonaktif tidak ikut hitungan dan rerata dasbor mana pun.
     */
    private const ATLET_NONAKTIF = 'A25';

    /** Hari terakhir atlet nonaktif masih mengisi dan berlatih (selisih dari hari ini). */
    private const NONAKTIF_BERHENTI = 3;

    /** Tidak ikut sesi tes sama sekali: baru bergabung atau belum terjadwal. */
    private const BELUM_TES = ['A22', 'A23', 'A24'];

    /** Atlet baru bergabung: hanya sembilan entri, belum cukup untuk baseline. */
    private const ATLET_BARU = ['A21', 'A22'];

    /** Belum mengisi hari ini: entrinya berhenti kemarin. */
    private const BELUM_ISI_HARI_INI = ['A19', 'A20'];

    /** Berat badannya sengaja kosong pada sesi tes terakhir: RAST tertunda. */
    private const RAST_TERTUNDA = 'A15';

    /** Diisikan pelatih fisik karena tidak memegang ponsel. */
    private const DIISI_PELATIH = ['A17'];

    /**
     * Status tanpa keluhan yang dituju entri hari ini. Atlet yang tak disebut
     * di sini dan bukan A19 sampai A22 berstatus hijau.
     *
     * @var array<string, ReadinessStatus>
     */
    private const TARGET_HARI_INI = [
        'A04' => ReadinessStatus::Merah,
        'A11' => ReadinessStatus::Merah,
        'A07' => ReadinessStatus::Kuning,
        'A13' => ReadinessStatus::Kuning,
        'A16' => ReadinessStatus::Kuning,
    ];

    /**
     * Keluhan hari ini: [ada catatan]. A02 dan A09 hijau bagi pelatih teknik
     * tetapi merah bagi pelatih fisik; A06 dan A13 melapor tanpa catatan.
     *
     * @var array<string, bool>
     */
    private const KELUHAN_HARI_INI = [
        'A02' => true,
        'A09' => true,
        'A04' => true,
        'A06' => false,
        'A13' => false,
    ];

    private const CATATAN_KELUHAN = [
        'Nyeri otot paha belakang sisi kiri',
        'Pergelangan kaki kanan kaku setelah latihan',
        'Pegal di punggung bawah',
        'Lutut kanan nyeri saat mendarat',
        'Bahu kanan tegang saat servis',
        'Betis kiri terasa tegang',
        'Nyeri pangkal paha saat tendangan',
    ];

    private const BULAN = [
        1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
        'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
    ];

    /** Selisih hari sesi tes terhadap hari ini: lima sesi, jarak enam minggu, yang terakhir empat hari lalu. */
    private const SESI_TES = [-168, -126, -84, -42, -4];

    private const HARI_LATIHAN = 70;

    /**
     * Panjang riwayat isian pagi atlet lama. Sepuluh minggu, supaya dasbor fase
     * periodisasi berisi (persiapan umum dan persiapan khusus) dan ACWR atlet
     * lama terhitung. Atlet baru tetap 9 entri: ACWR dan baseline mereka
     * sengaja belum ada.
     */
    private const HARI_RIWAYAT = 70;

    /**
     * Atlet yang dua minggu sakit lalu langsung berlatih berat: contoh lonjakan
     * beban (ACWR di atas 1,5) yang memicu saran menurunkan beban.
     */
    private const LONJAKAN_BEBAN = 'A03';

    /** Dasar tiap item tes: [putra, putri, simpangan antar atlet, perubahan per sesi]. */
    private const DASAR = [
        'Sit and reach' => [24.0, 28.0, 4.5, 0.8],
        '1 Leg Balance' => [28.0, 30.0, 8.0, 2.5],
        'Vertical jump' => [58.0, 46.0, 4.5, 1.2],
        'Sprint 20 m' => [3.25, 3.5, 0.11, -0.03],
        'T Test' => [10.4, 11.3, 0.45, -0.1],
        'Push up 1 menit' => [42.0, 30.0, 6.0, 1.5],
        'Sit up 2 menit' => [52.0, 45.0, 5.5, 1.5],
        '1 Leg Squat 1 menit' => [24.0, 20.0, 4.5, 1.2],
        'RAST 6 × 35 m' => [5.0, 5.5, 0.22, -0.04],
        'Bleep test' => [10.5, 8.5, 1.1, 0.35],
        // Item khusus cabor (contoh).
        'Tendangan sabit 30 detik (contoh)' => [31.0, 27.0, 3.0, 0.8],
        'Pukulan lurus 30 detik (contoh)' => [64.0, 56.0, 5.0, 1.5],
        'Shuttle run 6 titik (contoh)' => [19.0, 21.0, 0.9, -0.25],
        'Footwork 4 sudut 1 menit (contoh)' => [25.0, 21.0, 2.5, 0.6],
    ];

    /** 1RM sebagai kelipatan berat badan: [putra, putri]. */
    private const RELATIF_1RM = [
        '1RM Squat' => [1.35, 0.95],
        '1RM Deadlift' => [1.6, 1.15],
        '1RM Hip Thrust' => [1.7, 1.3],
        '1RM Leg Extension' => [0.65, 0.5],
        '1RM Leg Curl' => [0.55, 0.4],
        '1RM Bench Press' => [0.95, 0.55],
        '1RM Lat Pull Down' => [0.85, 0.6],
    ];

    /**
     * Target 1RM contoh (kg): [putra, putri]. Di aplikasi target ini diisi pelatih
     * lewat layar Kekuatan; data contoh mengisinya supaya kolom target, capaian,
     * dan radar 1RM terlihat saat demo. Hanya mengisi target yang masih kosong.
     */
    private const TARGET_1RM = [
        '1RM Squat' => [125, 75],
        '1RM Deadlift' => [145, 90],
        '1RM Hip Thrust' => [150, 100],
        '1RM Leg Extension' => [65, 40],
        '1RM Leg Curl' => [55, 32],
        '1RM Bench Press' => [90, 45],
        '1RM Lat Pull Down' => [80, 50],
    ];

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Seeder data contoh tidak boleh dijalankan di produksi.');
        }

        // Data acuan dan pengaturan, keduanya idempoten.
        $this->call([TestItemSeeder::class, ReadinessSettingsSeeder::class]);

        // Dibaca langsung dari tabel, bukan lewat memo Setting, supaya penanda
        // dari proses lain atau test sebelumnya tidak terlewat.
        // Tanggal penanda dicetak supaya operator melihat SEBERAPA tua data yang
        // dilewati: data contoh dipaku ke hari ia diseed, jadi data minggu lalu
        // memperlihatkan "belum mengisi" di mana-mana dan tanpa sesi latihan
        // hari ini.
        $penanda = Setting::query()->where('key', self::PENANDA)->first();

        if ($penanda !== null) {
            $tanggal = is_string($penanda->value) ? $penanda->value : 'tidak tercatat';

            $this->command?->info("Data contoh sudah ada (diseed {$tanggal} WIB), dilewati."
                .' Seluruh tanggalnya dipaku ke hari itu: bila bukan hari ini, seed ulang di basis data bersih sebelum demo,'
                .' kalau tidak seluruh atlet tampil "belum mengisi" dan tidak ada sesi latihan hari ini.');

            return;
        }

        $this->tolakBilaBukanDemo();

        fake()->seed(self::BENIH);

        DB::transaction(function (): void {
            $hariIni = Carbon::now(config('app.timezone'))->startOfDay();

            $atlet = $this->skuad();
            $akun = $this->akun($atlet);

            $this->readiness($atlet, $akun, $hariIni);
            $this->latihan($atlet, $hariIni);
            $this->tes($atlet, $hariIni);
            $this->targetKekuatan();
            $this->periodisasi($hariIni);
            $this->keputusanPelatih($akun['pelatihFisik'], $hariIni);
            $this->waktuProses($akun['pelatihFisik'], $hariIni);

            Setting::put(self::PENANDA, $hariIni->toDateString());
        });

        $this->command?->info('Data contoh sepuluh minggu selesai: '.self::JUMLAH_ATLET.' atlet, '
            .ReadinessEntry::count().' entri readiness, '
            .TestResult::count().' hasil tes.');
    }

    private function targetKekuatan(): void
    {
        foreach (self::TARGET_1RM as $nama => [$putra, $putri]) {
            TestItem::query()->where('name', $nama)->whereNull('target_l')->whereNull('target_p')
                ->update(['target_l' => $putra, 'target_p' => $putri]);
        }
    }

    /**
     * Menolak bila basis data sudah memuat sesuatu yang bukan data contoh. Basis
     * data baru yang atlet aslinya sudah didaftarkan tetapi belum punya entri
     * adalah skenario yang paling mungkin, jadi atlet dan akun ikut diperiksa,
     * bukan hanya tabel data latihan, tes, dan readiness.
     */
    private function tolakBilaBukanDemo(): void
    {
        $temuan = [];

        foreach (['entri readiness' => ReadinessEntry::class, 'sesi tes' => TestSession::class, 'sesi latihan' => TrainingSession::class] as $nama => $model) {
            if ($model::query()->exists()) {
                $temuan[] = "ada {$nama}";
            }
        }

        $asing = Athlete::query()->pluck('code')->reject(fn (string $kode): bool => preg_match('/^A\d{2}$/', $kode) === 1);
        if ($asing->isNotEmpty()) {
            $temuan[] = 'atlet berkode bukan A01 dan seterusnya: '.$asing->take(5)->implode(', ');
        }

        $akunAsing = User::query()->whereNotNull('athlete_id')->with('athlete')->get()
            ->reject(fn (User $u): bool => $u->athlete !== null
                && $u->name === $u->athlete->code
                && $u->email === strtolower($u->athlete->code).'@pplm.test');
        if ($akunAsing->isNotEmpty()) {
            $temuan[] = 'akun atlet bukan akun contoh: '.$akunAsing->take(5)->pluck('email')->implode(', ');
        }

        if ($temuan !== []) {
            throw new RuntimeException('Basis data berisi data yang bukan data contoh ('.implode('; ', $temuan).'). Seeder demo menolak mencampurnya.');
        }
    }

    // ------------------------------------------------------------------
    // Skuad dan akun
    // ------------------------------------------------------------------

    /**
     * Kalender periodisasi contoh, relatif terhadap hari ini, supaya tiap
     * cabor memperlihatkan satu perilaku saran modalitas:
     * - Sepak Takraw di persiapan khusus, uji coba dua hari lagi: pulih cepat
     *   karena pertandingan dekat.
     * - Pencak Silat di persiapan umum tanpa pertandingan dekat: ice bath ditahan.
     * - Bulu Tangkis di fase kompetisi, bertanding besok: ice bath diutamakan.
     */
    private function periodisasi(Carbon $hariIni): void
    {
        $h = fn (int $n) => $hariIni->copy()->addDays($n)->toDateString();
        $fase = [
            ['sepak_takraw', 'persiapan_umum', -70, -29],
            ['sepak_takraw', 'persiapan_khusus', -28, 13],
            ['sepak_takraw', 'prakompetisi', 14, 34],
            ['sepak_takraw', 'kompetisi', 35, 49],
            ['sepak_takraw', 'transisi', 50, 63],
            ['pencak_silat', 'persiapan_umum', -21, 27],
            ['pencak_silat', 'persiapan_khusus', 28, 69],
            ['bulu_tangkis', 'prakompetisi', -35, -8],
            ['bulu_tangkis', 'kompetisi', -7, 20],
        ];
        foreach ($fase as [$cabor, $nama, $mulai, $selesai]) {
            TrainingPhase::query()->create(['sport' => $cabor, 'phase' => $nama, 'start_date' => $h($mulai), 'end_date' => $h($selesai)]);
        }
        $tanding = [
            ['sepak_takraw', 2, 'Uji coba antar PPLM'],
            ['sepak_takraw', 40, 'Kejurnas, babak grup'],
            ['sepak_takraw', 41, 'Kejurnas, babak gugur'],
            ['bulu_tangkis', 1, 'Kejurda, hari pertama'],
            ['bulu_tangkis', 2, 'Kejurda, hari kedua'],
        ];
        foreach ($tanding as [$cabor, $hari, $nama]) {
            Competition::query()->create(['sport' => $cabor, 'match_date' => $h($hari), 'name' => $nama]);
        }
    }

    /**
     * Keputusan pelatih atas arah pemulihan 13 hari terakhir (hari ini sengaja
     * kosong supaya bisa dicoba saat demo): sebagian besar diikuti, sebagian
     * disesuaikan, sedikit tidak diikuti. Arah dihitung dengan mesin yang sama.
     */
    private function keputusanPelatih(User $pelatih, Carbon $hariIni): void
    {
        $id = Athlete::query()->where('is_active', true)->pluck('id')->all();
        $awal = $hariIni->copy()->subDays(13);
        $sinyal = new SinyalPemulihan($id, $awal, $hariIni->copy()->subDay());
        $catatan = ['Volume dikurangi separuh', 'Ganti sesi pemulihan', 'Sudah bicara dengan atlet', null, null];

        for ($t = $awal->copy(); $t->lt($hariIni); $t->addDay()) {
            foreach ($id as $i) {
                $arah = $sinyal->arah($i, $t, true)['arah'] ?? null;
                if (! in_array($arah, ['pulihkan', 'kurangi'], true)) {
                    continue;
                }
                $acak = fake()->randomFloat(3, 0, 1);
                RecoveryDecision::query()->create([
                    'athlete_id' => $i,
                    'decided_for' => $t->toDateString(),
                    'arah' => $arah,
                    'keputusan' => match (true) {
                        $acak < 0.7 => KeputusanPelatih::Diikuti,
                        $acak < 0.9 => KeputusanPelatih::Disesuaikan,
                        default => KeputusanPelatih::TidakDiikuti,
                    },
                    'catatan' => fake()->randomElement($catatan),
                    'user_id' => $pelatih->id,
                ]);
            }
        }
    }

    /**
     * Catatan waktu proses contoh untuk layar Uji efektivitas: rentang waktu
     * yang wajar untuk mengisi formulir di HP dan menyusun laporan.
     */
    private function waktuProses(User $pelatih, Carbon $hariIni): void
    {
        $rentang = [
            'isi_kesiapan' => [35, 95, 120],
            'isi_sesi_latihan' => [150, 420, 30],
            'isi_hasil_tes' => [90, 240, 40],
            'buat_laporan' => [0.4, 2.5, 25],
        ];
        foreach ($rentang as $jenis => [$min, $maks, $n]) {
            for ($i = 0; $i < $n; $i++) {
                ProcessTiming::query()->create([
                    'jenis' => $jenis,
                    'durasi_detik' => round(fake()->randomFloat(2, $min, $maks), 2),
                    'user_id' => $pelatih->id,
                    'created_at' => $hariIni->copy()->subDays(fake()->numberBetween(0, 27))->setTime(7, 0),
                ]);
            }
        }
    }

    /** Cabor atlet demo menurut nomor kodenya. */
    public static function caborDemo(int $nomor): string
    {
        return match (true) {
            $nomor >= 14 && $nomor <= 19 => 'pencak_silat',
            $nomor >= 20 && $nomor <= 24 => 'bulu_tangkis',
            default => Cabor::BAWAAN,
        };
    }

    /**
     * @return Collection<string, Athlete> menurut kode
     */
    private function skuad(): Collection
    {
        $skuad = collect();

        foreach (range(1, self::JUMLAH_ATLET + 1) as $nomor) {
            $kode = $this->kode($nomor);
            $aktif = $kode !== self::ATLET_NONAKTIF;

            $atlet = Athlete::query()->firstOrCreate(['code' => $kode], ['is_active' => $aktif]);

            // Profil yang belum diisi dilengkapi dengan angka buatan; profil
            // yang sudah ada tidak diubah.
            // Skuad PPLM: atlet mahasiswa, jadi lahir 2003 sampai 2007 (sekitar
            // 19 sampai 23 tahun), rentang yang sama dengan DatabaseSeeder dan
            // AthleteFactory. Tanggal lahir yang sudah ada ikut ditulis ulang,
            // karena seluruh atlet berkode di sini memang data contoh
            // (dijaga tolakBilaBukanDemo).
            $atlet->birth_date = Carbon::instance(fake()->dateTimeBetween('2003-01-01', '2007-12-31'))->toDateString();

            // Lebih dari satu cabor (revisi sempro): A14 sampai A19 Pencak Silat
            // dan A20 sampai A24 Bulu Tangkis, keduanya cabor contoh.
            $atlet->sport = self::caborDemo($nomor);

            if ($atlet->gender === null) {
                $putra = $nomor <= 8 || ($nomor >= 14 && $nomor <= 18) || $nomor === 25;
                $atlet->gender = $putra ? 'L' : 'P';
                $atlet->position = fake()->randomElement(Cabor::posisi($atlet->sport));
                $atlet->height_cm = $putra ? fake()->numberBetween(165, 182) : fake()->numberBetween(155, 172);
            }

            // Basis data lama: posisi takraw pada atlet yang kini bercabor lain.
            $posisiCabor = Cabor::posisi($atlet->sport);
            if ($atlet->position !== null && ! in_array($atlet->position, $posisiCabor, true)) {
                $atlet->position = $posisiCabor[$nomor % count($posisiCabor)];
            }

            $atlet->is_active = $aktif;
            $atlet->save();

            $skuad->put($kode, $atlet);
        }

        return $skuad;
    }

    /**
     * @param  Collection<string, Athlete>  $atlet
     * @return array{atlet: array<string, User>, pelatihFisik: User}
     */
    private function akun(Collection $atlet): array
    {
        $sandi = Hash::make((string) env('SEED_PASSWORD', 'ubah-sandi-ini'));
        $paksaGanti = DatabaseSeeder::forcePasswordChange();

        $staf = function (string $email, string $nama, Role $peran) use ($sandi, $paksaGanti): User {
            $user = User::query()->where('email', $email)->first();

            if ($user === null) {
                $user = new User;
                $user->name = $nama;
                $user->email = $email;
                $user->password = $sandi;
                $user->role = $peran;
                $user->must_change_password = $paksaGanti;
            }

            // Akses per cabor (20 Desember 2026): pelatih demo terikat Sepak
            // Takraw, cabor data demo utama. Akun lama yang belum bercabor ikut diisi.
            if ($peran->isPelatih() && $user->sport === null) {
                $user->sport = Cabor::BAWAAN;
            }
            $user->save();

            return $user;
        };

        $pelatihFisik = $staf('pelatih.fisik@pplm.test', 'Staf Fisik', Role::PelatihFisik);
        $staf('pelatih.teknik@pplm.test', 'Staf Teknik', Role::PelatihTeknik);
        $staf('manajemen@pplm.test', 'Staf Manajemen', Role::Manajemen);

        $akunAtlet = [];
        foreach ($atlet as $kode => $a) {
            // Atlet nonaktif tidak punya akun.
            if ($kode === self::ATLET_NONAKTIF) {
                continue;
            }

            $user = $a->user()->first();

            if ($user === null) {
                $user = new User;
                $user->name = $kode;
                $user->email = strtolower($kode).'@pplm.test';
                $user->password = $sandi;
                $user->role = Role::Atlet;
                $user->athlete_id = $a->id;
                $user->must_change_password = $paksaGanti;
                $user->save();
            }

            $akunAtlet[$kode] = $user;
        }

        return ['atlet' => $akunAtlet, 'pelatihFisik' => $pelatihFisik];
    }

    // ------------------------------------------------------------------
    // Readiness
    // ------------------------------------------------------------------

    /**
     * Entri harian lewat ReadinessScorer, urut dari hari tertua: baseline entri
     * berikutnya dibaca dari entri yang baru disimpan, sama seperti di aplikasi.
     * Status tidak pernah dikarang; ia diturunkan dari skor, baseline, z-score
     * dan jawaban, lalu disimpan bersama kuesioner dan versi aturannya.
     *
     * @param  Collection<string, Athlete>  $atlet
     * @param  array{atlet: array<string, User>, pelatihFisik: User}  $akun
     */
    private function readiness(Collection $atlet, array $akun, Carbon $hariIni): void
    {
        $kuesioner = $this->kuesioner();
        $pertanyaan = $kuesioner->questions;
        $versiAturan = RuleVersion::current()->version;

        foreach ($atlet as $kode => $a) {
            [$mulai, $akhir] = match (true) {
                in_array($kode, self::ATLET_BARU, true) => [8, 0],
                in_array($kode, self::BELUM_ISI_HARI_INI, true) => [self::HARI_RIWAYAT, 1],
                $kode === self::ATLET_NONAKTIF => [self::HARI_RIWAYAT - 1, self::NONAKTIF_BERHENTI],
                default => [self::HARI_RIWAYAT - 1, 0],
            };

            $dasar = fake()->randomFloat(3, 0.62, 0.82);
            $w = $dasar;

            // Nadi istirahat dasar atlet ini. Rentang remaja terlatih, dan
            // sengaja berbeda antar atlet: layar pembanding hanya bermakna
            // kalau "biasanya" memang berbeda dari satu orang ke orang lain.
            $nadiDasar = fake()->randomFloat(1, 48, 62);
            $pengisi = in_array($kode, self::DIISI_PELATIH, true) || ! isset($akun['atlet'][$kode])
                ? $akun['pelatihFisik']
                : $akun['atlet'][$kode];

            for ($selisih = $mulai; $selisih >= $akhir; $selisih--) {
                $tanggal = $hariIni->copy()->subDays($selisih);
                $hariIniEntri = $selisih === 0;

                // Naik turun harian yang tenang di sekitar tingkat dasar atlet.
                $w = $dasar + 0.55 * ($w - $dasar) + $this->normal(0.06);

                [$keluhan, $adaCatatan] = $this->keluhan($kode, $hariIniEntri);
                $baseline = ReadinessScorer::baseline($a, $kuesioner->id, $tanggal);
                $z = null;

                $target = $hariIniEntri ? $this->targetHariIni($kode) : null;

                for ($percobaan = 0; $percobaan < 300; $percobaan++) {
                    $geser = match ($target) {
                        ReadinessStatus::Merah => -fake()->randomFloat(3, 0.35, 0.6),
                        ReadinessStatus::Kuning => -fake()->randomFloat(3, 0.08, 0.4),
                        default => 0.0,
                    };

                    // Kuning juga bisa datang dari satu jawaban yang buruk di atas
                    // skor yang masih wajar; jalur ini dipakai pada percobaan ganjil,
                    // karena kisi skor kadang tidak memuat satu pun nilai yang
                    // jatuh pada pita z kuning untuk baseline atlet tertentu.
                    $buruk = $target === ReadinessStatus::Kuning && $percobaan % 2 === 1
                        ? fake()->numberBetween(0, $pertanyaan->count() - 1)
                        : null;

                    $jawaban = $this->jawaban($pertanyaan, $w + ($buruk === null ? $geser : 0.0), $buruk);
                    $skor = ReadinessScorer::score($jawaban);
                    $z = ReadinessScorer::zScore($skor, $baseline);
                    $status = ReadinessScorer::statuses($z, $jawaban, $keluhan, $adaCatatan);

                    if ($target === null || $status['tanpa_keluhan'] === $target) {
                        break;
                    }
                }

                // Undian tidak pernah mendarat di pita yang dicari.
                //
                // Ini BUKAN nasib buruk yang bisa diperbaiki dengan menambah
                // percobaan: status akhir adalah yang terburuk dari z-score dan
                // jawaban terendah, dan skor yang mungkin itu diskret. Untuk
                // sebagian baseline, z melompat dari atas pita kuning langsung
                // ke bawah pita merah, jadi tidak ada satu pun kombinasi
                // jawaban yang jatuh di tengah. Dulu seeder melempar di sini,
                // dan kejadiannya sekitar satu dari lima puluh kali dijalankan.
                //
                // Jalan keluarnya lewat sinyal yang memang bisa dikendalikan
                // penuh: jarak jawaban terendah dari batas bawah skalanya.
                if ($target !== null) {
                    $jawaban = $this->jawabanPasti($pertanyaan, $target);
                    $skor = ReadinessScorer::score($jawaban);
                    $z = ReadinessScorer::zScore($skor, $baseline);
                    $status = ReadinessScorer::statuses($z, $jawaban, $keluhan, $adaCatatan);
                }

                if ($target !== null && $status['tanpa_keluhan'] !== $target) {
                    throw new RuntimeException("Gagal membentuk status {$target->value} untuk {$kode}.");
                }

                $entri = ReadinessEntry::query()->create([
                    'athlete_id' => $a->id,
                    'entry_date' => $tanggal->toDateString(),
                    'questionnaire_id' => $kuesioner->id,
                    'complaint' => $keluhan,
                    'complaint_note' => $keluhan && $adaCatatan ? fake()->randomElement(self::CATATAN_KELUHAN) : null,
                    /*
                     * Nadi istirahat dan lama tidur. Tiap atlet punya nadi
                     * dasarnya sendiri (remaja terlatih lazimnya 48-62 bpm),
                     * bergoyang beberapa denyut tiap hari, dan naik pada hari
                     * yang skornya rendah supaya layar pembanding punya cerita
                     * yang masuk akal untuk ditunjukkan. Sekitar satu dari
                     * sepuluh hari dibiarkan kosong: di lapangan akan selalu
                     * ada atlet yang lupa atau alatnya tidak kebagian, dan
                     * layar harus benar bahkan ketika datanya bolong.
                     */
                    'rhr_bpm' => fake()->boolean(90)
                        ? (int) round($nadiDasar + fake()->randomFloat(1, -2.5, 2.5) + max(0.0, (3.6 - $skor) * 3))
                        : null,
                    'sleep_minutes' => fake()->boolean(90)
                        ? (int) round(fake()->randomFloat(1, 6.0, 8.5) * 60)
                        : null,
                    'score' => $skor,
                    'baseline_mean' => $baseline['mean'],
                    'baseline_sd' => $baseline['sd'],
                    'baseline_n' => $baseline['n'],
                    'z_score' => $z,
                    'status' => $status['lengkap'],
                    'status_tanpa_keluhan' => $status['tanpa_keluhan'],
                    'rule_version' => $versiAturan,
                    'filled_by_user_id' => $pengisi->id,
                    'filled_by_self' => $pengisi->athlete_id === $a->id,
                ]);

                // ReadinessAnswer tidak punya event; satu insert per entri aman dan hemat.
                $sekarang = now();
                ReadinessAnswer::query()->insert($jawaban->map(fn (array $p): array => [
                    'entry_id' => $entri->id,
                    'question_id' => $p[0]->id,
                    'value' => $p[1],
                    'created_at' => $sekarang,
                    'updated_at' => $sekarang,
                ])->all());
            }
        }
    }

    /** @return array{0: bool, 1: bool} [ada keluhan, bercatatan] */
    private function keluhan(string $kode, bool $hariIni): array
    {
        if ($hariIni) {
            $ada = array_key_exists($kode, self::KELUHAN_HARI_INI);

            return [$ada, $ada && self::KELUHAN_HARI_INI[$kode]];
        }

        // Minoritas kecil hari-hari lain; sebagian tanpa catatan.
        $ada = fake()->boolean(5);

        return [$ada, $ada && fake()->boolean(65)];
    }

    private function targetHariIni(string $kode): ?ReadinessStatus
    {
        if (in_array($kode, self::ATLET_BARU, true)) {
            return null;
        }

        return self::TARGET_HARI_INI[$kode] ?? ReadinessStatus::Hijau;
    }

    /**
     * SELALU menerbitkan kuesioner tujuh pertanyaannya sendiri, tidak pernah
     * memakai ulang yang sudah ada.
     *
     * Dulu seeder ini memakai ulang kuesioner aktif. Itu yang membuatnya gagal
     * di mesin pengembangan: kuesioner di sana sisa percobaan manual (dua
     * pertanyaan, kadang tanpa pertanyaan sama sekali), dan kisi skor yang
     * dihasilkannya terlalu kasar untuk memuat pita z kuning bagi baseline
     * atlet tertentu, sehingga pembentukan status target gagal dengan
     * "Gagal membentuk status kuning untuk A13". Memakai ulang berarti cerita
     * demo bergantung pada apa pun yang tertinggal di basis data, dan itu bukan
     * sesuatu yang boleh diketahui lima menit sebelum sidang.
     *
     * Kuesioner yang sebelumnya aktif diarsipkan oleh publish(). Baseline
     * dihitung per pasangan (atlet, versi), dan seluruh entri yang dibuat seeder
     * ini memakai versi barunya, jadi baselinenya tetap konsisten. Entri lama
     * (kalau ada) tetap menunjuk versinya sendiri dan tidak berubah.
     */
    private function kuesioner(): ReadinessQuestionnaire
    {
        $aktif = new ReadinessQuestionnaire(['title' => 'Kuesioner Readiness Harian']);
        $aktif->version = ReadinessQuestionnaire::nextVersion();
        $aktif->save();

        /*
         * Tujuh butir, teks dan label persis Tabel 2.3 pada naskah klien
         * (Formulir Monitoring Harian Atlet PPLM DKI Jakarta, 2026). Butir
         * kedelapan formulir asli, sikap terhadap belajar, memang tidak dipakai.
         *
         * SELURUHNYA higher_is_better: pada tabel itu nilai 5 selalu kondisi
         * paling baik, termasuk pada nyeri, kelelahan, dan stres, yang skalanya
         * ditulis menuju "Tidak nyeri", "Sangat segar", dan "Sangat santai".
         * Dulu ketiganya di sini berarah terbalik, sehingga atlet yang menjawab
         * 5 di semua butir, yang menurut tabel berarti kondisi terbaik, hanya
         * memperoleh skor 3,29 dari 5.
         */
        $soal = [
            ['Kualitas tidur', 'Sangat sulit tidur', 'Sangat nyenyak'],
            ['Kelelahan', 'Sangat lelah', 'Sangat segar'],
            ['Nyeri otot', 'Sangat nyeri', 'Tidak nyeri'],
            ['Stres', 'Sangat stres', 'Sangat santai'],
            ['Motivasi dan antusias latihan', 'Tidak ada', 'Sangat antusias'],
            ['Kesehatan', 'Sakit berat', 'Sangat sehat'],
            ['Suasana hati (mood)', 'Sangat buruk', 'Sangat baik'],
        ];

        foreach ($soal as $i => [$teks, $labelTerendah, $labelTertinggi]) {
            $aktif->questions()->create([
                'order' => $i + 1,
                'text' => $teks,
                'scale_min' => 1,
                'scale_max' => 5,
                'label_min' => $labelTerendah,
                'label_max' => $labelTertinggi,
                'higher_is_better' => true,
            ]);
        }

        $aktif->publish();

        return $aktif->load('questions');
    }

    /**
     * Jawaban yang PASTI menghasilkan status yang diminta, dipakai saat undian
     * gagal. Tidak ada keacakan di sini; itu intinya.
     *
     * Bersandar pada sinyal jawaban terendah di ReadinessScorer::statuses,
     * yang memakai jarak nilai ternormalisasi dari scale_min pertanyaannya:
     * jarak 0 merah, jarak 1 kuning, selebihnya hijau. Status akhir adalah
     * yang TERBURUK dari sinyal itu dan z-score, jadi:
     *
     *   Merah  satu jawaban di scale_min. Merah mengalahkan apa pun, berapa
     *          pun z-nya, jadi pasti.
     *   Kuning satu jawaban di scale_min + 1, sisanya di scale_max. Sinyal
     *          jawaban kuning; skornya hampir maksimum sehingga z jauh di atas
     *          pita merah dan sinyal z hijau. Terburuk(hijau, kuning) = kuning.
     *   Hijau  semua di scale_max. Kedua sinyal hijau.
     *
     * Mengandaikan skalanya punya minimal tiga langkah (scale_max - scale_min
     * >= 2), supaya "sisanya di scale_max" benar-benar berjarak >= 2 dan tidak
     * ikut menurunkan statusnya. Kuesioner yang diterbitkan seeder ini berskala
     * 1 sampai 5, dan seeder selalu memakai kuesionernya sendiri.
     *
     * @param  Collection<int, ReadinessQuestion>  $pertanyaan
     * @return Collection<int, array{0: ReadinessQuestion, 1: int}>
     */
    private function jawabanPasti(Collection $pertanyaan, ReadinessStatus $target): Collection
    {
        // Pertanyaan mana yang dibuat buruk tidak memengaruhi jaminannya, jadi
        // tetap diundi: supaya data demo tidak selalu jelek di pertanyaan yang
        // sama persis.
        //
        // Butir kesehatan dan nyeri otot dilewati: keduanya tidak memengaruhi
        // status_tanpa_keluhan, jadi tidak bisa menjamin status yang diminta.
        $buruk = fake()->randomElement($pertanyaan->values()->reject(
            fn ($q): bool => in_array(ArahPemulihan::tema($q->text), ArahPemulihan::TEMA_KESEHATAN, true),
        )->keys()->all());

        return $pertanyaan->values()->map(function ($q, int $i) use ($target, $buruk): array {
            $normal = match (true) {
                $target === ReadinessStatus::Merah && $i === $buruk => $q->scale_min,
                $target === ReadinessStatus::Kuning && $i === $buruk => $q->scale_min + 1,
                default => $q->scale_max,
            };

            // Arah terbalik dibalik di sini juga, sama seperti jawaban biasa:
            // yang disimpan harus jawaban mentah seperti yang atlet isi.
            $mentah = $q->higher_is_better ? $normal : ($q->scale_max + $q->scale_min) - $normal;

            return [$q, $mentah];
        });
    }

    /**
     * Jawaban mentah untuk tingkat kesiapan $w (0 sampai 1). Arah pertanyaan
     * yang terbalik dibalik di sini, supaya yang disimpan memang jawaban mentah
     * yang akan diisi atlet.
     *
     * @return Collection<int, array{0: ReadinessQuestion, 1: int}>
     */
    private function jawaban(Collection $pertanyaan, float $w, ?int $buruk = null): Collection
    {
        return $pertanyaan->values()->map(function ($q, int $i) use ($w, $buruk): array {
            $tingkat = max(0.0, min(1.0, $w + $this->normal(0.08)));
            $normal = $i === $buruk
                ? $q->scale_min + 1
                : (int) round($q->scale_min + $tingkat * ($q->scale_max - $q->scale_min));
            $mentah = $q->higher_is_better ? $normal : ($q->scale_max + $q->scale_min) - $normal;

            return [$q, $mentah];
        });
    }

    // ------------------------------------------------------------------
    // Sesi latihan
    // ------------------------------------------------------------------

    /**
     * Tujuh puluh hari terakhir tanpa hari Minggu. ACWR atlet lama terhitung;
     * atlet baru (9 hari) tetap tanpa ACWR. TrainingSession dan SessionParticipation disimpan
     * lewat model supaya load_au dihitung oleh event saving.
     *
     * @param  Collection<string, Athlete>  $atlet
     */
    private function latihan(Collection $atlet, Carbon $hariIni): void
    {
        // Pola mingguan berat-sedang-ringan, seperti program sungguhan. Pola lama
        // memberi beban hampir sama tiap hari (600 sampai 700 AU), sehingga
        // monotony 7 hari selalu di atas 2,0 dan semua atlet mendapat saran
        // "Variasikan beban latihan". Dengan pola ini monotony sekitar 1,5
        // sampai 1,8. Kunci = hari ISO (1 Senin ... 6 Sabtu).
        $jenis = [
            1 => ['fisik', 7.5, 100],
            2 => ['teknik', 5.0, 90],
            3 => ['pemulihan', 3.0, 45],
            4 => ['fisik', 7.0, 100],
            5 => ['taktik', 5.0, 90],
            6 => ['uji coba', 8.0, 90],
        ];
        $tingkatAtlet = $atlet->map(fn () => $this->normal(0.9));

        for ($selisih = self::HARI_LATIHAN - 1; $selisih >= 0; $selisih--) {
            $tanggal = $hariIni->copy()->subDays($selisih);

            // Minggu istirahat, kecuali hari ini: dasbor harus punya sesi dan beban
            // pada hari apa pun seeder dijalankan. Sesi Minggu dibuat sangat ringan
            // supaya pekan itu tetap punya satu hari hampir tanpa beban.
            if ($tanggal->isSunday() && $selisih !== 0) {
                continue;
            }

            [$label, $berat, $menit] = $jenis[$tanggal->dayOfWeekIso] ?? ['pemulihan', 2.0, 30];

            // Mengikuti kalender periodisasi contoh: persiapan umum bervolume
            // tinggi dengan intensitas sedang, satu minggu ringan sebelum ganti
            // fase, lalu persiapan khusus yang lebih intens tetapi lebih pendek.
            [$tambahRpe, $kaliMenit] = match (true) {
                $selisih >= 35 => [-0.8, 1.2],
                $selisih >= 29 => [-1.8, 0.7],
                default => [0.3, 0.95],
            };
            $berat += $tambahRpe;
            $menit = (int) (round($menit * $kaliMenit / 5) * 5);

            // Sesi latihan milik satu cabor (akses per cabor): satu sesi per cabor
            // per hari, dengan jenis dan durasi yang sama.
            $sesiCabor = [];
            $sesiUntuk = function (string $cabor) use (&$sesiCabor, $tanggal, $menit, $label): TrainingSession {
                return $sesiCabor[$cabor] ??= TrainingSession::query()->create([
                    'session_date' => $tanggal->toDateString(),
                    'duration_minutes' => $menit,
                    'label' => $label,
                    'sport' => $cabor,
                    'notes' => null,
                ]);
            };

            $belumDiisi = $selisih === 0 ? fake()->randomElements($atlet->keys()->all(), 3) : [];

            foreach ($atlet as $kode => $a) {
                if (in_array($kode, self::ATLET_BARU, true) && $selisih > 8) {
                    continue;
                }

                if ($kode === self::ATLET_NONAKTIF && $selisih < self::NONAKTIF_BERHENTI) {
                    continue;
                }

                $acak = fake()->randomFloat(3, 0, 1);
                $kembaliSakit = $kode === self::LONJAKAN_BEBAN;
                $kehadiran = match (true) {
                    $kembaliSakit && $selisih >= 7 && $selisih <= 17 => Attendance::Sakit,
                    $kembaliSakit => Attendance::Hadir,
                    $acak < 0.90 => Attendance::Hadir,
                    $acak < 0.94 => Attendance::Sakit,
                    $acak < 0.98 => Attendance::Izin,
                    default => Attendance::Alfa,
                };

                $rpe = null;
                if ($kehadiran->countsAsPresent() && ! in_array($kode, $belumDiisi, true)) {
                    $rpe = (int) max(2, min(10, round($berat + $tingkatAtlet[$kode] + $this->normal(0.8) + ($kembaliSakit ? 1.5 : 0))));
                    // Bulu tangkis sedang taper menuju Kejurda besok: volume
                    // sekitar separuh sejak 12 hari lalu. Sepak takraw sengaja
                    // tidak, supaya kalender memperlihatkan "belum cukup turun".
                    if ($selisih <= 12 && self::caborDemo((int) substr($kode, 1)) === 'bulu_tangkis') {
                        $rpe = (int) max(1, round($rpe * 0.4));
                    }
                }

                $baris = new SessionParticipation([
                    'training_session_id' => ($sesi = $sesiUntuk($a->sport))->id,
                    'athlete_id' => $a->id,
                    'attendance' => $kehadiran,
                    'rpe' => $rpe,
                ]);
                // Relasi dipasang supaya event saving tidak mengambil sesi per baris.
                $baris->setRelation('session', $sesi);
                $baris->save();
            }
        }
    }

    // ------------------------------------------------------------------
    // Sesi tes
    // ------------------------------------------------------------------

    /**
     * Lima sesi tes enam mingguan; yang terakhir empat hari lalu. Nilai dan RAST,
     * Bleep, serta Epley datang dari kalkulator asli. Antropometri disimpan lebih
     * dulu daripada hasil atlet yang sama, dan tidak pernah untuk atlet RAST
     * tertunda pada sesi terakhir.
     *
     * @param  Collection<string, Athlete>  $atlet
     */
    private function tes(Collection $atlet, Carbon $hariIni): void
    {
        $butir = TestItem::query()->active()->get();

        // Ciri tetap tiap atlet: kemampuan umum, berat badan dasar, sisi dominan.
        $ciri = $atlet->map(fn (Athlete $a): array => [
            'kemampuan' => $this->normal(1.0),
            'berat' => $a->gender === 'L' ? fake()->randomFloat(1, 58, 74) : fake()->randomFloat(1, 50, 62),
            'sisi' => $this->normal(1.0),
        ]);

        foreach (self::SESI_TES as $nomor => $selisih) {
            $tanggal = $hariIni->copy()->addDays($selisih);

            // Sesi tes milik satu cabor (akses per cabor): satu sesi per cabor,
            // dengan tanggal dan nama yang sama.
            $sesiCabor = [];
            $sesiUntuk = function (string $cabor) use (&$sesiCabor, $tanggal, $nomor): TestSession {
                if (! isset($sesiCabor[$cabor])) {
                    $sesi = new TestSession([
                        'test_date' => $tanggal->toDateString(),
                        'label' => 'Tes '.($nomor + 1).', '.self::BULAN[$tanggal->month].' '.$tanggal->year,
                    ]);
                    $sesi->sport = $cabor;
                    $sesi->save();
                    $sesiCabor[$cabor] = $sesi;
                }

                return $sesiCabor[$cabor];
            };

            $terakhir = $nomor === count(self::SESI_TES) - 1;

            foreach ($atlet as $kode => $a) {
                $ikut = ! in_array($kode, self::BELUM_TES, true)
                    && ! ($kode === 'A21' && ! $terakhir);

                if (! $ikut) {
                    continue;
                }

                $sesi = $sesiUntuk($a->sport);
                $tertunda = $terakhir && $kode === self::RAST_TERTUNDA;
                $berat = null;

                if (! $tertunda) {
                    $berat = round($ciri[$kode]['berat'] + $nomor * 0.15 + $this->normal(0.4), 1);

                    Anthropometric::query()->create([
                        'test_session_id' => $sesi->id,
                        'athlete_id' => $a->id,
                        'height_cm' => $a->height_cm,
                        'weight_kg' => $berat,
                    ]);
                }

                // Berat untuk menurunkan beban 1RM, juga bagi atlet RAST tertunda.
                $beratAcuan = $berat ?? $ciri[$kode]['berat'];

                foreach ($butir->filter(fn (TestItem $i) => $i->berlakuUntuk($a->sport)) as $item) {
                    foreach ($this->masukan($item, $a, $ciri[$kode], $nomor, $beratAcuan) as $sisi => $inputs) {
                        $hitung = CalculatorFactory::for($item->calc_type)->compute($inputs, $berat);

                        TestResult::query()->create([
                            'test_session_id' => $sesi->id,
                            'athlete_id' => $a->id,
                            'test_item_id' => $item->id,
                            'side' => $sisi,
                            'inputs' => $inputs,
                            'value' => $hitung['value'] === null ? null : round($hitung['value'], 2),
                            'extra' => $hitung['extra'] ?: null,
                        ]);
                    }
                }
            }
        }
    }

    /**
     * Masukan mentah satu item untuk satu atlet pada satu sesi, per sisi ('' untuk
     * item yang tidak bilateral), dalam bentuk teks seperti yang disimpan formulir.
     *
     * @param  array{kemampuan: float, berat: float, sisi: float}  $ciri
     * @return array<string, array<string, mixed>>
     */
    private function masukan(TestItem $item, Athlete $a, array $ciri, int $nomor, float $berat): array
    {
        $putra = $a->gender === 'L';
        $teks = fn (float|int $n): string => (string) $n;

        if (isset(self::RELATIF_1RM[$item->name])) {
            [$l, $p] = self::RELATIF_1RM[$item->name];
            $satuRm = $berat * ($putra ? $l : $p) * (1 + 0.1 * $ciri['kemampuan'] + 0.04 * $nomor) * (1 + $this->normal(0.02));

            // r/30 di sini SENGAJA, dan bukan pelanggaran keputusan "Epley pakai
            // 0,0333". Baris ini MEMBUAT MASUKAN (beban dan repetisi yang akan
            // diisikan pelatih) dari 1RM yang dikarang, memakai Epley kanonis
            // sebagai pembalik; yang MENGHITUNG hasil tetap EpleyCalculator
            // dengan 0,0333 seperti workbook klien. Jadi grep 0.0333 di cabang
            // ini akan melewatkan baris ini, dan itu benar.
            $bangun = function (float $rm) use ($teks): array {
                $reps = fake()->numberBetween(3, 8);
                $beban = max(2.5, round($rm / (1 + $reps / 30) / 2.5) * 2.5);

                return ['load' => $teks($beban), 'reps' => $teks($reps)];
            };

            if ($item->is_bilateral) {
                return [
                    'kanan' => $bangun($satuRm * (1 + 0.03 * $ciri['sisi'])),
                    'kiri' => $bangun($satuRm * (1 - 0.03 * $ciri['sisi'])),
                ];
            }

            return ['' => $bangun($satuRm)];
        }

        [$dasarL, $dasarP, $simpangan, $perubahan] = self::DASAR[$item->name];

        $nilai = ($putra ? $dasarL : $dasarP)
            + $ciri['kemampuan'] * $simpangan * $this->arah($item)
            + $nomor * $perubahan
            + $this->normal($simpangan * 0.25);

        return match ($item->calc_type) {
            CalcType::Rast => ['' => ['times' => array_map(
                fn (int $sprint): string => number_format(max(3.8, $nilai + 0.07 * $sprint + $this->normal(0.04)), 2, '.', ''),
                range(0, 5),
            )]],
            CalcType::Bleep => ['' => [
                'level' => $teks(max(5, (int) floor($nilai))),
                'shuttle' => $teks(fake()->numberBetween(1, 9)),
            ]],
            CalcType::Bilateral => $this->duaSisi($nilai, $ciri['sisi'], $item, $teks),
            default => ['' => ['value' => $teks($this->bulatkan($item, $nilai))]],
        };
    }

    /**
     * @return array<string, array{value: string}>
     */
    private function duaSisi(float $nilai, float $sisi, TestItem $item, callable $teks): array
    {
        $beda = $item->unit === 'detik' ? 3.0 : 1.5;

        return [
            'kanan' => ['value' => $teks($this->bulatkan($item, $nilai + $sisi * $beda))],
            'kiri' => ['value' => $teks($this->bulatkan($item, $nilai - $sisi * $beda))],
        ];
    }

    /**
     * Pembulatan sesuai kebiasaan satuan: repetisi dan detik keseimbangan bulat,
     * detik lari dua desimal, cm satu desimal. Keseimbangan dibatasi targetnya, 60 detik.
     */
    private function bulatkan(TestItem $item, float $nilai): float|int
    {
        return match ($item->unit) {
            'repetisi' => max(1, (int) round($nilai)),
            'detik' => $item->name === '1 Leg Balance'
                ? max(5, min(60, (int) round($nilai)))
                : round(max(1.0, $nilai), 2),
            default => round(max(1.0, $nilai), 1),
        };
    }

    // ------------------------------------------------------------------
    // Pembantu
    // ------------------------------------------------------------------

    private function kode(int $nomor): string
    {
        return 'A'.str_pad((string) $nomor, 2, '0', STR_PAD_LEFT);
    }

    /**
     * Arah "lebih baik" pada angka yang disimulasikan. RAST menyimpan daya (tinggi
     * lebih baik) tetapi yang disimulasikan adalah waktu sprint, jadi arahnya terbalik.
     */
    private function arah(TestItem $item): int
    {
        if ($item->calc_type === CalcType::Rast) {
            return -1;
        }

        return $item->higher_is_better ? 1 : -1;
    }

    /** Bilangan acak berdistribusi normal (Box-Muller) dengan rerata nol. */
    private function normal(float $simpangan): float
    {
        $u = fake()->randomFloat(6, 0.000001, 1.0);
        $v = fake()->randomFloat(6, 0.0, 1.0);

        return sqrt(-2.0 * log($u)) * cos(2.0 * M_PI * $v) * $simpangan;
    }
}
