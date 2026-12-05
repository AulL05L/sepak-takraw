<?php

namespace App\Support\Pemulihan;

use App\Enums\ReadinessStatus;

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
 * bahwa atlet itu melapor keluhan.
 */
final class ArahPemulihan
{
    /** Jawaban dinormalisasi yang jaraknya dari nilai terburuk <= ini dianggap rendah (1 atau 2 dari 5). */
    public const JARAK_RENDAH = 1;

    /** Lama tidur minimal (menit) sebelum tidur dianggap kurang. */
    public const TIDUR_MINIMAL = 420;

    /** Smallest worthwhile change nadi istirahat = faktor x simpangan baku baseline. */
    public const SWC_FAKTOR = 0.5;

    /** Kenaikan nadi terkecil (bpm) yang dianggap bermakna, walau SWC lebih kecil. */
    public const NADI_MINIMAL = 3.0;

    /** Monotony di atas ini: beban harian terlalu seragam (Foster, 1998). */
    public const MONOTONY_TINGGI = 2.0;

    /** ACWR di atas ini: beban naik terlalu cepat (Gabbett, 2016). */
    public const ACWR_TINGGI = 1.5;

    /** Beban 7 hari sekian persen di atas rata-rata tim, sama dengan layar Hari ini. */
    public const BEBAN_TIM_TINGGI = 35.0;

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
        'nutrisi' => 'Nutrisi dan cairan',
        'mental' => 'Kondisi mental',
    ];

    /**
     * @param  array<string, mixed>  $s  sinyal dari SinyalPemulihan
     * @return array{arah: string, label: string, kalimat: string, saran: list<array<string, mixed>>}
     */
    public static function dari(array $s, bool $denganKeluhan): array
    {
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
                true);
        }

        // --- Nadi istirahat terhadap kebiasaan atlet (baseline + SWC) ---
        $nadiNaik = false;
        if (($s['rhr'] ?? null) !== null && ($s['rhrBiasa'] ?? null) !== null) {
            $swc = max(self::SWC_FAKTOR * (float) ($s['rhrSd'] ?? 0), self::NADI_MINIMAL);
            $selisih = $s['rhr'] - $s['rhrBiasa'];
            if ($selisih > $swc) {
                $nadiNaik = true;
                $saran[] = self::saran('beban', 2, 'Nadi pagi lebih tinggi dari biasanya',
                    'Tanda pemulihan belum tuntas. Pilih sesi ringan hari ini dan ukur lagi nadi besok pagi.',
                    sprintf('Nadi %d bpm, biasanya %s bpm (naik %s, batas wajar %s).', $s['rhr'], self::angka($s['rhrBiasa']), self::angka($selisih), self::angka($swc)));
            }
        }

        // --- Kelelahan ---
        $lelah = $rendah('lelah');
        if ($lelah !== []) {
            $saran[] = self::saran('beban', 2, 'Turunkan intensitas hari ini',
                'Kurangi volume atau intensitas latihan dan perbanyak jeda istirahat antarset atau antarrepetisi.',
                $alasanJawaban($lelah).'.');
        }

        // --- Beban latihan ---
        if (($s['acwr'] ?? null) !== null && $s['acwr'] > self::ACWR_TINGGI) {
            $saran[] = self::saran('beban', 2, 'Beban naik terlalu cepat',
                'Beban minggu ini jauh di atas rata-rata empat minggu terakhir. Naikkan beban secara bertahap dan sisipkan hari ringan.',
                'Rasio beban akut dan kronis (ACWR) '.self::angka($s['acwr'], 2).', di atas '.self::angka(self::ACWR_TINGGI, 1).'.');
        }
        if (($s['bebanVsTim'] ?? null) !== null && $s['bebanVsTim'] >= self::BEBAN_TIM_TINGGI) {
            $saran[] = self::saran('beban', 1, 'Beban 7 hari tinggi',
                'Beban tujuh hari jauh di atas rata-rata tim. Pertimbangkan sesi yang lebih ringan atau satu hari istirahat.',
                'Beban 7 hari '.self::angka($s['bebanVsTim'], 0).'% di atas rata-rata tim.');
        }
        if (($s['monotony'] ?? null) !== null && $s['monotony'] > self::MONOTONY_TINGGI) {
            $saran[] = self::saran('beban', 1, 'Variasikan beban latihan',
                'Beban harian terlalu seragam. Selingi hari berat dengan hari ringan atau istirahat.',
                'Monotony 7 hari '.self::angka($s['monotony'], 2).', di atas '.self::angka(self::MONOTONY_TINGGI, 1).'.');
        }

        // --- Tidur ---
        $alasanTidur = [];
        $tidur = $rendah('tidur');
        if ($tidur !== []) {
            $alasanTidur[] = $alasanJawaban($tidur);
        }
        if (($s['tidurMenit'] ?? null) !== null && $s['tidurMenit'] < self::TIDUR_MINIMAL) {
            $alasanTidur[] = 'Tidur '.self::angka($s['tidurMenit'] / 60).' jam, kurang dari '.(self::TIDUR_MINIMAL / 60).' jam';
        }
        if ($alasanTidur !== []) {
            $saran[] = self::saran('tidur', 1, 'Utamakan tidur malam ini',
                'Tidur lebih awal dan targetkan 8 sampai 9 jam. Kurangi layar HP satu jam sebelum tidur; tidur siang singkat 20 menit boleh membantu.',
                implode('; ', $alasanTidur).'.');
        }

        // --- Otot ---
        $otot = $rendah('otot');
        if ($otot !== []) {
            $saran[] = self::saran('otot', 1, 'Pemulihan otot',
                'Lakukan pemulihan aktif ringan: jogging santai, peregangan, dan foam roller 10 sampai 15 menit. Hindari beban berat pada otot yang nyeri.',
                $alasanJawaban($otot).'.');
        }

        // --- Nutrisi ---
        $makan = $rendah('makan');
        if ($makan !== []) {
            $saran[] = self::saran('nutrisi', 1, 'Perhatikan makan dan minum',
                'Makan teratur dengan karbohidrat dan protein yang cukup, dan minum air sedikit-sedikit tetapi sering, terutama sebelum dan sesudah latihan.',
                $alasanJawaban($makan).'.');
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
                'Atlet melaporkan dirinya kurang sehat. Jangan dipaksakan berlatih berat; pastikan istirahat dan cairan cukup, dan rujuk ke tenaga medis bila ada demam, nyeri dada, atau sesak.',
                $alasanJawaban($kesehatan).'.');
        }

        // --- Mental: stres, suasana hati, semangat digabung jadi satu saran ---
        $mental = [...$rendah('stres'), ...$rendah('suasana'), ...$rendah('semangat')];
        if ($mental !== []) {
            $saran[] = self::saran('mental', 1, 'Jaga kondisi mental',
                'Sisihkan waktu istirahat dari tugas kuliah dan gawai, lakukan napas dalam beberapa menit, dan ceritakan ke pelatih bila ada yang mengganggu.',
                $alasanJawaban($mental).'.');
        }

        // --- Jawaban lain yang rendah (pertanyaan di luar tema yang dikenal) ---
        $lain = $rendah('lain');
        if ($lain !== []) {
            $saran[] = self::saran('mental', 1, 'Perhatikan jawaban yang rendah',
                'Bicarakan dengan pelatih apa yang membuat jawaban ini rendah hari ini.',
                $alasanJawaban($lain).'.');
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

    /** @return array<string, mixed> */
    private static function saran(string $tema, int $tingkat, string $judul, string $isi, string $alasan, bool $keluhan = false): array
    {
        return compact('tema', 'tingkat', 'judul', 'isi', 'alasan', 'keluhan') + ['namaTema' => self::TEMA[$tema]];
    }

    private static function angka(float $n, int $desimal = 1): string
    {
        return number_format($n, $desimal, ',', '.');
    }
}
