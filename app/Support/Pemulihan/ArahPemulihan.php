<?php

namespace App\Support\Pemulihan;

use App\Enums\FasePeriodisasi;
use App\Enums\ReadinessStatus;
use App\Models\Setting;

/**
 * Arah pemulihan otomatis dari pemantauan harian satu atlet pada satu hari.
 *
 * Murni perhitungan: menerima sinyal yang sudah disusun (SinyalPemulihan) dan
 * mengembalikan arah ringkas beserta daftar saran. Tidak menyentuh basis data.
 *
 * Fondasi pemulihan mengikuti rancangan tesis: tidur, nutrisi, dan pengaturan
 * beban (Kellmann et al., 2018), ditambah kondisi otot, mental, dan keluhan
 * fisik. Setiap saran membawa alasannya, supaya atlet dan pelatih tahu dari
 * mana saran itu datang.
 *
 * Ambang di kelas ini SEMENTARA untuk uji coba (demo): belum ditetapkan klien
 * dan validator. Ambang yang sudah dipakai layar lain tidak diulang di sini:
 * nadi memakai baseline dan SWC, beban memakai monotony dan ACWR yang dihitung
 * LoadCalculator.
 *
 * Privasi (D-1): saran yang berasal dari keluhan fisik ditandai 'keluhan'.
 * Pembaca tanpa hak melihat keluhan (pelatih teknik) menerima arah yang
 * dihitung TANPA keluhan, dari status_tanpa_keluhan, bukan sekadar daftar yang
 * saran keluhannya dibuang; kalau tidak, arah yang lebih berat akan membocorkan
 * bahwa atlet itu melapor keluhan. Hal yang sama berlaku untuk jawaban bertema
 * kesehatan dan otot (TEMA_KESEHATAN): dibuang sebelum menghitung, jadi tidak
 * muncul sebagai saran, alasan modalitas, maupun arah yang lebih berat.
 */
final class ArahPemulihan
{
    /** Jawaban dinormalisasi yang jaraknya dari nilai terburuk <= ini dianggap rendah (1 atau 2 dari 5). */
    public const JARAK_RENDAH = 1;

    /** Tema jawaban yang termasuk data kesehatan: hanya untuk pembaca yang berhak melihat keluhan. */
    public const TEMA_KESEHATAN = ['kesehatan', 'otot'];

    /** Lama tidur minimal (menit) sebelum tidur dianggap kurang. */
    public const TIDUR_MINIMAL = 420;

    /** Smallest worthwhile change nadi istirahat = faktor x simpangan baku baseline. */
    public const SWC_FAKTOR = 0.5;

    /** Kenaikan nadi terkecil (bpm) yang dianggap bermakna, walau SWC lebih kecil. */
    public const NADI_MINIMAL = 3.0;

    /** Monotony di atas ini: beban harian terlalu seragam (Foster, 1998). */
    public const MONOTONY_TINGGI = 2.0;

    /**
     * ACWR di atas ini: beban naik cepat (Gabbett, 2016). Dipakai sebagai
     * PENGINGAT, bukan ambang risiko cedera: rasio ini tidak bisa meramal
     * cedera (Impellizzeri dkk., 2020).
     */
    public const ACWR_TINGGI = 1.5;

    /** Beban 7 hari sekian persen di atas rata-rata tim, sama dengan layar Hari ini. */
    public const BEBAN_TIM_TINGGI = 35.0;

    /** Kunci Setting untuk tiap ambang; nilainya bawaan dari konstanta di atas. */
    public const KUNCI_AMBANG = [
        'ACWR_TINGGI' => 'pemulihan.acwr_tinggi',
        'MONOTONY_TINGGI' => 'pemulihan.monotony_tinggi',
        'TIDUR_MINIMAL' => 'pemulihan.tidur_minimal_menit',
        'SWC_FAKTOR' => 'pemulihan.swc_faktor',
        'NADI_MINIMAL' => 'pemulihan.nadi_minimal',
        'BEBAN_TIM_TINGGI' => 'pemulihan.beban_tim_tinggi',
    ];

    /**
     * Ambang yang berlaku: yang ditetapkan pelatih di layar pengaturan, atau
     * konstanta bawaan bila belum pernah diubah.
     */
    public static function ambang(string $nama): float
    {
        Setting::muat(array_values(self::KUNCI_AMBANG));

        return (float) Setting::get(self::KUNCI_AMBANG[$nama], constant(self::class.'::'.$nama));
    }

    public const ARAH = [
        'pulihkan' => ['Pemulihan dulu', 'Kondisi jauh di bawah kebiasaan. Utamakan sesi pemulihan atau latihan sangat ringan, dan bicarakan dengan pelatih sebelum latihan.'],
        'kurangi' => ['Kurangi beban', 'Ada tanda kelelahan. Latihan tetap jalan dengan volume atau intensitas yang diturunkan.'],
        'lanjut' => ['Lanjut sesuai program', 'Kondisi sesuai kebiasaan. Latihan bisa berjalan seperti rencana.'],
        'belum' => ['Belum ada data awal', 'Data awal atlet belum cukup untuk dibandingkan. Ikuti saran di bawah bila ada.'],
    ];

    /** Tema saran dan judulnya. Urutan ini juga urutan tampil bila tingkatnya sama. */
    public const TEMA = [
        'medis' => 'Keluhan fisik',
        'beban' => 'Pengaturan beban',
        'tidur' => 'Tidur',
        'otot' => 'Pemulihan otot',
        'modalitas' => 'Cara pemulihan',
        'nutrisi' => 'Nutrisi dan cairan',
        'mental' => 'Kondisi mental',
    ];

    /**
     * Modalitas pemulihan: nama, takaran, dan rujukannya.
     *
     * @var array<string, array{string, string, string}>
     */
    public const MODALITAS = [
        'es' => ['Ice bath (rendam air dingin)', 'Rendam sampai pinggang di air 10 sampai 15 °C selama 10 sampai 15 menit, paling lambat 1 jam setelah latihan.', 'Machado dkk., 2016'],
        'kontras' => ['Contrast bath', 'Bergantian air hangat 38 sampai 40 °C selama 1 sampai 2 menit dan air dingin 10 sampai 15 °C selama 1 menit, 3 sampai 5 putaran, diakhiri air dingin.', 'Versey dkk., 2013'],
        'massage' => ['Massage', '10 sampai 20 menit pada otot yang paling terbebani, dalam 2 jam setelah latihan. Tekanan sedang, tidak menimbulkan nyeri.', 'Davis dkk., 2020'],
        'kompresi' => ['Pakaian kompresi', 'Kenakan celana atau kaus kaki kompresi 12 sampai 24 jam setelah latihan berat atau pertandingan.', 'Brown dkk., 2017'],
        'aktif' => ['Pemulihan aktif', 'Jogging, bersepeda, atau berenang santai 10 sampai 20 menit pada intensitas rendah (RPE 2 sampai 3).', 'Dupuy dkk., 2018'],
    ];

    /**
     * @param  array<string, mixed>  $s  sinyal dari SinyalPemulihan
     * @return array{arah: string, label: string, kalimat: string, saran: list<array<string, mixed>>}
     */
    public static function dari(array $s, bool $denganKeluhan): array
    {
        if (! $denganKeluhan) {
            $s['jawaban'] = array_values(array_filter(
                $s['jawaban'] ?? [],
                fn (array $j) => ! in_array($j['tema'], self::TEMA_KESEHATAN, true),
            ));
        }

        $saran = [];
        $rendah = fn (string $tema): array => array_values(array_filter(
            $s['jawaban'] ?? [],
            fn (array $j) => $j['tema'] === $tema && $j['jarak'] <= self::JARAK_RENDAH,
        ));
        $alasanJawaban = fn (array $daftar): string => implode('; ', array_map(
            fn (array $j) => $j['teks'].' dinilai '.$j['nilai'].' dari '.$j['maks'],
            $daftar,
        ));

        // --- Keluhan fisik: hanya bila pembaca berhak melihatnya ---
        $keluhan = $denganKeluhan && ($s['keluhan'] ?? false);
        if ($keluhan) {
            $saran[] = self::saran('medis', 2, 'Cek keluhan fisik sebelum latihan',
                'Temui pelatih fisik atau fisioterapis. Jangan memaksakan bagian tubuh yang sakit sampai diperiksa.',
                ($s['catatanKeluhan'] ?? false) ? 'Atlet melaporkan keluhan fisik dengan catatan.' : 'Atlet melaporkan keluhan fisik.',
                'Clarsen dkk., 2013', true);
        }

        // --- Nadi istirahat terhadap kebiasaan atlet (baseline + SWC) ---
        $nadiNaik = false;
        if (($s['rhr'] ?? null) !== null && ($s['rhrBiasa'] ?? null) !== null) {
            $swc = max(self::ambangDari($s, 'SWC_FAKTOR') * (float) ($s['rhrSd'] ?? 0), self::ambangDari($s, 'NADI_MINIMAL'));
            $selisih = $s['rhr'] - $s['rhrBiasa'];
            if ($selisih > $swc) {
                $nadiNaik = true;
                $saran[] = self::saran('beban', 2, 'Nadi pagi lebih tinggi dari biasanya',
                    'Tanda sistem saraf otonom belum pulih. Hari ini sesi aerobik ringan RPE 3 atau kurang selama 30 sampai 45 menit, atau istirahat aktif. Ukur lagi besok pagi segera setelah bangun, dalam posisi berbaring.',
                    sprintf('Nadi %d bpm, biasanya %s bpm (naik %s, batas wajar %s).', $s['rhr'], self::angka($s['rhrBiasa']), self::angka($selisih), self::angka($swc)),
                    'Buchheit, 2014; Plews dkk., 2013');
            }
        }

        // --- Kelelahan ---
        $lelah = $rendah('lelah');
        if ($lelah !== []) {
            $saran[] = self::saran('beban', 2, 'Turunkan intensitas hari ini',
                'Turunkan volume 30 sampai 50 persen, atau intensitas sampai RPE 5 ke bawah, dan perpanjang jeda antarset atau antarrepetisi.',
                $alasanJawaban($lelah).'.',
                'Hooper & Mackinnon, 1995; McLean dkk., 2010');
        }

        // --- Beban latihan ---
        if (($s['acwr'] ?? null) !== null && $s['acwr'] > self::ambangDari($s, 'ACWR_TINGGI')) {
            $saran[] = self::saran('beban', 2, 'Beban naik cepat',
                'Beban minggu ini jauh di atas rata-rata empat minggu terakhir. Ini pengingat, bukan ramalan cedera: tanyakan kondisi atlet, tahan beban minggu depan, lalu naikkan bertahap dan sisipkan satu hari ringan (RPE 3 ke bawah).',
                'Beban 7 hari '.self::angka($s['acwr'], 2).' kali rata-rata 4 minggu (ACWR), di atas '.self::angka(self::ambangDari($s, 'ACWR_TINGGI'), 1).'.',
                'Gabbett, 2016; Impellizzeri dkk., 2020');
        }
        if (($s['bebanVsTim'] ?? null) !== null && $s['bebanVsTim'] >= self::ambangDari($s, 'BEBAN_TIM_TINGGI')) {
            $saran[] = self::saran('beban', 1, 'Beban 7 hari tinggi',
                'Beban tujuh hari jauh di atas rata-rata tim. Jadikan sesi berikutnya paling banyak 60 persen beban harian biasanya, atau beri satu hari istirahat.',
                'Beban 7 hari '.self::angka($s['bebanVsTim'], 0).'% di atas rata-rata tim.',
                'Foster dkk., 2001');
        }
        if (($s['monotony'] ?? null) !== null && $s['monotony'] > self::ambangDari($s, 'MONOTONY_TINGGI')) {
            $saran[] = self::saran('beban', 1, 'Variasikan beban latihan',
                'Beban harian terlalu seragam. Buat pola berat dan ringan: paling sedikit dua hari ringan atau istirahat per minggu, sampai angka keseragaman turun di bawah '.self::angka(self::ambangDari($s, 'MONOTONY_TINGGI'), 1).'.',
                'Keseragaman beban 7 hari (monotony) '.self::angka($s['monotony'], 2).', di atas '.self::angka(self::ambangDari($s, 'MONOTONY_TINGGI'), 1).'.',
                'Foster, 1998');
        }

        // --- Tidur ---
        $alasanTidur = [];
        $tidur = $rendah('tidur');
        if ($tidur !== []) {
            $alasanTidur[] = $alasanJawaban($tidur);
        }
        if (($s['tidurMenit'] ?? null) !== null && $s['tidurMenit'] < self::ambangDari($s, 'TIDUR_MINIMAL')) {
            $alasanTidur[] = 'Tidur '.self::angka($s['tidurMenit'] / 60).' jam, kurang dari '.(self::ambangDari($s, 'TIDUR_MINIMAL') / 60).' jam';
        }
        if ($alasanTidur !== []) {
            $saran[] = self::saran('tidur', 1, 'Utamakan tidur malam ini',
                'Targetkan 8 sampai 9 jam di tempat tidur dengan jam tidur yang tetap. Jauhkan layar HP 60 menit sebelum tidur dan hindari kafein setelah pukul 14.00. Tidur siang 20 sampai 30 menit sebelum pukul 15.00 boleh membantu.',
                implode('; ', $alasanTidur).'.',
                'Fullagar dkk., 2015; Walsh dkk., 2021');
        }

        // --- Otot ---
        $otot = $rendah('otot');
        if ($otot !== []) {
            $saran[] = self::saran('otot', 1, 'Pemulihan otot',
                'Foam roller 30 sampai 60 detik per kelompok otot dan peregangan ringan. Hindari beban berat pada otot yang nyeri. Pilihan lain ada di saran Cara pemulihan.',
                $alasanJawaban($otot).'.',
                'Dupuy dkk., 2018; Machado dkk., 2016');
        }

        // --- Nutrisi ---
        $makan = $rendah('makan');
        if ($makan !== []) {
            $saran[] = self::saran('nutrisi', 1, 'Perhatikan makan dan minum',
                self::takaranNutrisi($s['beratKg'] ?? null),
                $alasanJawaban($makan).'.',
                'Thomas dkk., 2016; Kerksick dkk., 2017');
        }

        /*
         * --- Kesehatan ---
         *
         * Butir "Kesehatan" pada Tabel 2.3 berjalan dari "Sakit berat" ke
         * "Sangat sehat". Tanpa tema sendiri ia jatuh ke keranjang 'lain' dan
         * memperoleh saran umum "bicarakan dengan pelatih" bertema mental,
         * padahal atlet yang melaporkan dirinya sakit adalah hal paling medis
         * di seluruh kuesioner. Tingkat 2, setara nadi tinggi dan kelelahan.
         */
        $kesehatan = $rendah('kesehatan');
        if ($kesehatan !== []) {
            $saran[] = self::saran('medis', 2, 'Periksa kondisi kesehatan',
                'Atlet melaporkan dirinya kurang sehat. Pakai aturan di atas leher: gejala hanya di atas leher (pilek, hidung tersumbat) boleh latihan ringan; gejala di bawah leher (demam, nyeri otot menyeluruh, batuk berdahak, sesak, nyeri dada) berarti istirahat dan rujuk ke tenaga medis.',
                $alasanJawaban($kesehatan).'.',
                'Schwellnus dkk., 2016');
        }

        // --- Mental: stres, suasana hati, semangat digabung jadi satu saran ---
        $mental = [...$rendah('stres'), ...$rendah('suasana'), ...$rendah('semangat')];
        if ($mental !== []) {
            $saran[] = self::saran('mental', 1, 'Jaga kondisi mental',
                'Lakukan napas lambat sekitar 6 kali per menit selama 5 menit, sisihkan waktu lepas dari tugas kuliah dan gawai, dan ceritakan ke pelatih bila ada yang mengganggu.',
                $alasanJawaban($mental).'.',
                'Kellmann dkk., 2018; Lehrer & Gevirtz, 2014');
        }

        // --- Jawaban lain yang rendah (pertanyaan di luar tema yang dikenal) ---
        $lain = $rendah('lain');
        if ($lain !== []) {
            $saran[] = self::saran('mental', 1, 'Perhatikan jawaban yang rendah',
                'Bicarakan dengan pelatih apa yang membuat jawaban ini rendah hari ini.',
                $alasanJawaban($lain).'.',
                'Kellmann dkk., 2018');
        }

        // --- Modalitas: dipilih dari tanda kelelahan, lalu disesuaikan fase ---
        $modalitas = self::modalitas($s, $lelah !== [], $otot !== [], $nadiNaik);
        if ($modalitas !== null) {
            $saran[] = $modalitas;
        }

        // --- Arah ringkas ---
        $status = $denganKeluhan ? ($s['status'] ?? null) : ($s['statusTanpaKeluhan'] ?? null);
        $bebanPenting = count(array_filter($saran, fn ($x) => $x['tema'] === 'beban' && $x['tingkat'] === 2));

        $arah = match (true) {
            $status === ReadinessStatus::Merah,
            $keluhan && ($s['catatanKeluhan'] ?? false),
            $nadiNaik && ($lelah !== [] || $otot !== []) => 'pulihkan',
            $status === ReadinessStatus::Kuning,
            $keluhan,
            $bebanPenting > 0 => 'kurangi',
            $status === ReadinessStatus::BelumAdaBaseline => 'belum',
            default => 'lanjut',
        };

        // Urutan: tingkat penting dulu, lalu menurut urutan tema.
        $urutanTema = array_flip(array_keys(self::TEMA));
        usort($saran, fn ($a, $b) => [$b['tingkat'], $urutanTema[$a['tema']]] <=> [$a['tingkat'], $urutanTema[$b['tema']]]);

        return [
            'arah' => $arah,
            'label' => self::ARAH[$arah][0],
            'kalimat' => self::ARAH[$arah][1],
            'saran' => $saran,
        ];
    }

    /**
     * Tema satu pertanyaan kuesioner, dari teksnya. Kuesioner boleh diubah
     * pelatih lewat versi baru, jadi tema dibaca dari kata kunci, bukan dari
     * nomor urut. Pertanyaan yang tidak dikenali bertema 'lain'.
     */
    public static function tema(string $teks): string
    {
        $t = mb_strtolower($teks);

        return match (true) {
            str_contains($t, 'tidur') => 'tidur',
            str_contains($t, 'nyeri') || str_contains($t, 'pegal') || str_contains($t, 'otot') => 'otot',
            str_contains($t, 'lelah') || str_contains($t, 'capek') || str_contains($t, 'fatigue') => 'lelah',
            str_contains($t, 'stres') || str_contains($t, 'stress') => 'stres',
            str_contains($t, 'suasana') || str_contains($t, 'mood') => 'suasana',
            str_contains($t, 'semangat') || str_contains($t, 'motivasi') => 'semangat',
            str_contains($t, 'makan') || str_contains($t, 'nafsu') => 'makan',
            str_contains($t, 'sehat') || str_contains($t, 'sakit') => 'kesehatan',
            default => 'lain',
        };
    }

    /**
     * Saran modalitas: daftar modalitas bertakaran yang dipilih dari tanda
     * pada atlet, lalu disaring menurut fase periodisasi cabornya.
     *
     * - Fase membangun (persiapan umum dan khusus): rendam air dingin setelah
     *   latihan kekuatan menghambat adaptasi otot (Roberts dkk., 2015), jadi ice
     *   bath dan contrast bath diganti massage dan pemulihan aktif.
     * - Fase bertanding, atau pertandingan dalam tiga hari: pulih cepat lebih
     *   penting daripada adaptasi, jadi ice bath atau contrast bath diutamakan.
     *
     * @param  array<string, mixed>  $s
     * @return array<string, mixed>|null
     */
    private static function modalitas(array $s, bool $lelah, bool $otot, bool $nadiNaik): ?array
    {
        $fase = $s['fase'] ?? null;
        $fase = is_string($fase) ? FasePeriodisasi::tryFrom($fase) : $fase;
        $keTanding = $s['hariKePertandingan'] ?? null;
        $dekatTanding = $keTanding !== null && $keTanding >= -1 && $keTanding <= 3;
        $bebanTinggi = (($s['acwr'] ?? null) !== null && $s['acwr'] > self::ambangDari($s, 'ACWR_TINGGI'))
            || (($s['bebanVsTim'] ?? null) !== null && $s['bebanVsTim'] >= self::ambangDari($s, 'BEBAN_TIM_TINGGI'));

        // Pertandingan yang mendekat hanya mengubah PILIHAN modalitas; tanpa
        // tanda kelelahan ia tidak memunculkan saran, kecuali pada hari
        // pertandingan dan sehari sesudahnya.
        $hariTanding = $keTanding !== null && $keTanding <= 0 && $dekatTanding;
        if (! $lelah && ! $otot && ! $nadiNaik && ! $bebanTinggi && ! $hariTanding) {
            return null;
        }

        $kunci = [];
        $alasan = [];
        // Prakompetisi masih memuat latihan kekuatan, jadi pendinginan baru
        // diutamakan bila pertandingan sudah dekat (Malta dkk., 2021; Mujika dkk., 2018).
        $pulihCepat = $dekatTanding || $fase === FasePeriodisasi::Kompetisi;
        // Hanya pada hari latihan kekuatan; bila tidak diketahui, dianggap ada.
        $jagaAdaptasi = ! $pulihCepat && ($fase?->adaLatihanKekuatan() ?? false) && ($s['latihanKekuatan'] ?? true);

        if ($lelah || $otot || $nadiNaik) {
            if ($jagaAdaptasi) {
                $kunci[] = 'aktif';
            } else {
                $kunci[] = $otot ? 'es' : 'kontras';
            }
        }
        if ($otot) {
            $kunci[] = 'massage';
        }
        if ($bebanTinggi || $hariTanding) {
            $kunci[] = 'kompresi';
        }
        if ($kunci === []) {
            $kunci[] = 'aktif';
        }
        $kunci = array_values(array_unique($kunci));

        $tanda = array_filter([
            $lelah ? 'lelah' : null,
            $otot ? 'nyeri otot' : null,
            $nadiNaik ? 'nadi pagi naik' : null,
            $bebanTinggi ? 'beban tinggi' : null,
        ]);
        if ($tanda !== []) {
            $alasan[] = 'ada tanda '.implode(', ', $tanda);
        }
        if ($dekatTanding) {
            $alasan[] = match (true) {
                $keTanding < 0 => 'sehari setelah pertandingan',
                $keTanding === 0 => 'hari pertandingan',
                $keTanding === 1 => 'pertandingan besok',
                default => 'pertandingan '.$keTanding.' hari lagi',
            };
        }
        if ($fase !== null) {
            $alasan[] = 'fase '.mb_strtolower($fase->label());
        }

        $rincian = array_map(fn (string $k) => ['nama' => self::MODALITAS[$k][0], 'takaran' => self::MODALITAS[$k][1]], $kunci);
        $rujukan = array_map(fn (string $k) => self::MODALITAS[$k][2], $kunci);

        $isi = match (true) {
            $jagaAdaptasi => 'Hari ini ada latihan kekuatan di fase yang masih membangun kekuatan: hindari ice bath dan contrast bath dalam 4 jam setelahnya, karena dingin menghambat adaptasi otot. Pilih yang berikut.',
            $pulihCepat => 'Mendekati atau dalam masa pertandingan, pulih cepat diutamakan. Lakukan setelah latihan atau pertandingan.',
            default => 'Lakukan setelah latihan hari ini.',
        };
        if ($jagaAdaptasi) {
            $rujukan[] = 'Roberts dkk., 2015';
            $rujukan[] = 'Malta dkk., 2021';
        }

        return self::saran('modalitas', 1, 'Modalitas pemulihan', $isi, ucfirst(implode('; ', $alasan)).'.',
            implode('; ', array_unique($rujukan))) + ['rincian' => $rincian];
    }

    /** @return array<string, mixed> */
    private static function saran(string $tema, int $tingkat, string $judul, string $isi, string $alasan, string $rujukan, bool $keluhan = false): array
    {
        return compact('tema', 'tingkat', 'judul', 'isi', 'alasan', 'rujukan', 'keluhan') + ['namaTema' => self::TEMA[$tema]];
    }

    /**
     * Takaran nutrisi dan cairan, dalam gram dan mililiter bila berat badan
     * atlet diketahui, dalam rumus per kg bila belum.
     *
     * Karbohidrat 1,0 sampai 1,2 g/kg per jam selama 4 jam pertama setelah
     * latihan dan protein 0,3 g/kg (Thomas dkk., 2016; Kerksick dkk., 2017);
     * cairan 5 sampai 7 ml/kg 2 sampai 4 jam sebelum latihan (Sawka dkk., 2007).
     */
    public static function takaranNutrisi(?float $beratKg): string
    {
        if ($beratKg === null || $beratKg <= 0) {
            return 'Setelah latihan: karbohidrat 1,0 sampai 1,2 g per kg berat badan per jam selama 4 jam pertama, dan protein 0,3 g per kg. '
                .'Minum 5 sampai 7 ml per kg 2 sampai 4 jam sebelum latihan, lalu sedikit-sedikit tetapi sering. Isi berat badan di sesi tes supaya takarannya dihitung dalam gram.';
        }

        $g = fn (float $faktor) => self::angka(round($beratKg * $faktor / 5) * 5, 0);

        return sprintf(
            'Setelah latihan: karbohidrat %s sampai %s g per jam selama 4 jam pertama (nasi, roti, buah), dan protein sekitar %s g (telur, ayam, susu). '
            .'Minum %s sampai %s ml 2 sampai 4 jam sebelum latihan, lalu sedikit-sedikit tetapi sering. Dihitung dari berat badan %s kg.',
            $g(1.0), $g(1.2), $g(0.3), $g(5), $g(7), self::angka($beratKg)
        );
    }

    /** Ambang dari sinyal (diisi SinyalPemulihan dari pengaturan pelatih), atau bawaan. */
    private static function ambangDari(array $s, string $nama): float
    {
        return (float) ($s['ambang'][$nama] ?? constant(self::class.'::'.$nama));
    }

    private static function angka(float $n, int $desimal = 1): string
    {
        return number_format($n, $desimal, ',', '.');
    }
}
