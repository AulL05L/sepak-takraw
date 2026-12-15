<?php

namespace App\Support\Pemulihan;

use App\Models\Setting;

/**
 * Isi halaman Dasar ilmiah: tiap indikator pemantauan, cara menghitungnya,
 * ambang interpretasi, saran yang dipicunya, dan daftar pustaka.
 *
 * Angka ambang dibaca dari konstanta ArahPemulihan dan dari Setting, tidak
 * diketik ulang di sini, supaya halaman ini tidak pernah berbeda dari mesin
 * yang benar-benar menghasilkan saran.
 */
final class DasarIlmiah
{
    /**
     * Rantai kerja sistem, mengikuti kerangka konseptual penelitian.
     *
     * @return list<array{string, string}>
     */
    /**
     * Fakta singkat untuk slider di kepala halaman. Angka besarnya adalah
     * aturan yang benar-benar dipakai mesin, dibaca dari konstanta dan
     * pengaturan yang sama, jadi tidak bisa berbeda dari perhitungan.
     *
     * @return list<array{tema: string, aturan: string, fakta: string, sistem: string, rujukan: string}>
     */
    public static function fakta(): array
    {
        $a = fn (float $n, int $d = 1) => number_format($n, $d, ',', '.');
        $jendela = (int) Setting::get('readiness.baseline_window_days', 28);
        $kuning = (float) Setting::get('readiness.z_yellow', -1.0);

        return [
            [
                'tema' => 'Kesiapan',
                'aturan' => 'z ≤ '.str_replace('-', '−', $a($kuning)),
                'fakta' => 'Kuesioner perasaan atlet lebih peka menangkap respons terhadap beban latihan dibanding penanda objektif seperti tes darah.',
                'sistem' => "Skor pagi dibandingkan dengan $jendela hari atlet itu sendiri. Turun satu simpangan baku atau lebih, statusnya kuning.",
                'rujukan' => 'Saw dkk., 2016',
            ],
            [
                'tema' => 'Beban latihan',
                'aturan' => 'ACWR > '.$a(ArahPemulihan::ambang('ACWR_TINGGI')),
                'fakta' => 'Lonjakan beban dikaitkan dengan cedera pada studi pengamatan, tetapi rasionya tidak bisa meramal cedera seorang atlet.',
                'sistem' => 'Di atas '.$a(ArahPemulihan::ambang('ACWR_TINGGI')).', muncul pengingat untuk menahan dan menaikkan beban bertahap. Bukan vonis risiko cedera.',
                'rujukan' => 'Gabbett, 2016; Impellizzeri dkk., 2020',
            ],
            [
                'tema' => 'Beban latihan',
                'aturan' => 'Monotony > '.$a(ArahPemulihan::ambang('MONOTONY_TINGGI')),
                'fakta' => 'Latihan yang sama beratnya setiap hari, tanpa hari ringan, berkaitan dengan sakit dan penurunan performa.',
                'sistem' => 'Rata-rata beban harian seminggu dibagi simpangan bakunya. Di atas '.$a(ArahPemulihan::ambang('MONOTONY_TINGGI')).', sistem menyarankan menyelipkan hari ringan.',
                'rujukan' => 'Foster, 1998',
            ],
            [
                'tema' => 'Tidur',
                'aturan' => '< '.$a(ArahPemulihan::ambang('TIDUR_MINIMAL') / 60, 0).' jam',
                'fakta' => 'Kurang tidur menurunkan performa, mengganggu pemulihan otot, dan membuat atlet lebih mudah sakit.',
                'sistem' => 'Lama tidur di bawah '.$a(ArahPemulihan::ambang('TIDUR_MINIMAL') / 60, 0).' jam memunculkan saran tidur dengan takaran jam dan kebiasaan sebelum tidur.',
                'rujukan' => 'Fullagar dkk., 2015',
            ],
            [
                'tema' => 'Nadi pagi',
                'aturan' => $a(ArahPemulihan::ambang('SWC_FAKTOR')).' × SD',
                'fakta' => 'Nadi istirahat yang naik melebihi variasi hariannya menandakan tubuh belum pulih dari beban, sakit, atau kurang tidur.',
                'sistem' => 'Nadi pagi dibandingkan rata-rata '.$jendela.' hari ditambah '.$a(ArahPemulihan::ambang('SWC_FAKTOR')).' simpangan baku, paling kecil '.$a(ArahPemulihan::ambang('NADI_MINIMAL'), 0).' bpm.',
                'rujukan' => 'Buchheit, 2014; Plews dkk., 2013',
            ],
            [
                'tema' => 'Modalitas',
                'aturan' => '10–15 °C',
                'fakta' => 'Rendam air dingin 10 sampai 15 °C selama 10 sampai 15 menit paling efektif menurunkan nyeri otot setelah latihan.',
                'sistem' => 'Ice bath disarankan saat nyeri otot tinggi, lengkap dengan suhu, durasi, dan batas waktunya setelah latihan.',
                'rujukan' => ArahPemulihan::MODALITAS['es'][2],
            ],
            [
                'tema' => 'Periodisasi',
                'aturan' => '12 minggu',
                'fakta' => 'Ice bath rutin setelah latihan kekuatan selama 12 minggu menghambat kenaikan kekuatan dan massa otot.',
                'sistem' => 'Di fase persiapan dan prakompetisi, ice bath dan contrast bath ditahan. Menjelang pertandingan dan selama kompetisi, justru diutamakan.',
                'rujukan' => 'Roberts dkk., 2015; Malta dkk., 2021',
            ],
            [
                'tema' => 'Taper',
                'aturan' => '−41–60%',
                'fakta' => 'Menurunkan volume 41 sampai 60 persen selama sekitar dua minggu sebelum kompetisi, dengan intensitas tetap, memperbaiki performa.',
                'sistem' => 'Dua minggu sebelum pertandingan, kalender menampilkan target beban mingguan dan seberapa jauh beban tim sudah turun.',
                'rujukan' => 'Bosquet dkk., 2007',
            ],
            [
                'tema' => 'Nutrisi',
                'aturan' => '1,0–1,2 g/kg',
                'fakta' => 'Karbohidrat 1,0 sampai 1,2 g per kg berat badan per jam di 4 jam pertama mempercepat pengisian ulang glikogen otot.',
                'sistem' => 'Takaran dihitung dalam gram dari berat badan terakhir atlet di sesi tes.',
                'rujukan' => 'Thomas dkk., 2016; Kerksick dkk., 2017',
            ],
        ];
    }

    public static function alur(): array
    {
        return [
            ['Input', 'Isian pagi atlet (wellness, nadi istirahat, lama tidur, keluhan) dan RPE tiap sesi latihan.'],
            ['Analisis', 'Skor dibandingkan dengan kebiasaan atlet sendiri (baseline 28 hari), beban dihitung dari sRPE.'],
            ['Interpretasi', 'Hasil dibaca dengan ambang dari literatur: z-skor, SWC, ACWR, monotony.'],
            ['Rekomendasi', 'Arah pemulihan dan saran bertakaran, masing-masing dengan alasan dan rujukannya.'],
            ['Keputusan pelatih', 'Pelatih menyesuaikan beban latihan atau merujuk atlet; sistem tidak memutuskan sendiri.'],
            ['Evaluasi', 'Isian hari berikutnya menunjukkan apakah kondisi atlet kembali ke kebiasaannya.'],
        ];
    }

    /**
     * @return list<array{judul: string, ukur: string, rumus: string, ambang: string, makna: string, rujukan: string}>
     */
    public static function indikator(): array
    {
        $a = fn (float $n, int $d = 1) => number_format($n, $d, ',', '.');
        $jendela = (int) Setting::get('readiness.baseline_window_days', 28);
        $minimal = (int) Setting::get('readiness.baseline_min_entries', 14);
        $kuning = (float) Setting::get('readiness.z_yellow', -1.0);
        $merah = (float) Setting::get('readiness.z_red', -1.5);

        return [
            [
                'judul' => 'Kesiapan harian (wellness)',
                'ukur' => 'Persepsi atlet tentang kelelahan, tidur, nyeri otot, stres, suasana hati, dan kesehatan pada skala 1 sampai 5.',
                'rumus' => "Skor = rata-rata jawaban setelah arahnya diseragamkan. z = (skor hari ini − rata-rata $jendela hari) ÷ simpangan baku $jendela hari. Baseline baru dipakai setelah $minimal isian.",
                'ambang' => 'Kuning bila z '.$a($kuning).' atau lebih rendah, merah bila z '.$a($merah).' atau lebih rendah. Satu jawaban bernilai terburuk juga membuat merah, bernilai satu tingkat di atasnya membuat kuning. Keluhan fisik membuat kuning, keluhan bercatatan membuat merah. Status akhir adalah yang paling berat.',
                'makna' => 'Atlet dibandingkan dengan dirinya sendiri, bukan dengan atlet lain, karena cara tiap orang menilai dirinya berbeda.',
                'rujukan' => 'Hooper & Mackinnon, 1995; McLean dkk., 2010; Saw dkk., 2016',
            ],
            [
                'judul' => 'Nadi istirahat pagi',
                'ukur' => 'Denyut nadi per menit segera setelah bangun, berbaring.',
                'rumus' => 'Smallest worthwhile change (SWC) = '.$a(ArahPemulihan::ambang('SWC_FAKTOR')).' × simpangan baku nadi '.$jendela.' hari, paling kecil '.$a(ArahPemulihan::ambang('NADI_MINIMAL'), 0).' bpm.',
                'ambang' => 'Nadi hari ini lebih tinggi dari rata-rata ditambah SWC berarti pemulihan belum tuntas.',
                'makna' => 'Nadi pagi yang naik mencerminkan dominasi saraf simpatis setelah beban berat, sakit, atau kurang tidur.',
                'rujukan' => 'Buchheit, 2014; Plews dkk., 2013',
            ],
            [
                'judul' => 'Beban latihan (sRPE)',
                'ukur' => 'Seberapa berat sesi menurut atlet (RPE 0 sampai 10), 30 menit setelah latihan.',
                'rumus' => 'Beban sesi (AU) = RPE × durasi dalam menit. Beban harian = jumlah beban sesi hari itu.',
                'ambang' => 'Beban 7 hari '.$a(ArahPemulihan::ambang('BEBAN_TIM_TINGGI'), 0).' persen atau lebih di atas rata-rata tim ditandai tinggi.',
                'makna' => 'Satu angka yang menggabungkan intensitas dan volume, valid untuk berbagai cabor tanpa alat.',
                'rujukan' => 'Foster dkk., 2001',
            ],
            [
                'judul' => 'Monotony',
                'ukur' => 'Seberapa seragam beban harian dalam 7 hari.',
                'rumus' => 'Monotony = rata-rata beban harian 7 hari ÷ simpangan bakunya.',
                'ambang' => 'Di atas '.$a(ArahPemulihan::ambang('MONOTONY_TINGGI')).' berarti hampir tidak ada hari ringan.',
                'makna' => 'Beban yang tinggi dan seragam berkaitan dengan sakit dan penurunan performa; variasi memberi waktu adaptasi. Seperti ACWR, dipakai sebagai pengingat, bukan ramalan.',
                'rujukan' => 'Foster, 1998',
            ],
            [
                'judul' => 'Rasio beban akut dan kronis (ACWR)',
                'ukur' => 'Perbandingan beban minggu ini dengan rata-rata empat minggu.',
                'rumus' => 'ACWR = rata-rata beban harian 7 hari terakhir ÷ rata-rata beban harian 28 hari terakhir. Butuh riwayat sesi paling sedikit 28 hari.',
                'ambang' => 'Di atas '.$a(ArahPemulihan::ambang('ACWR_TINGGI')).' berarti beban naik terlalu cepat; 0,8 sampai 1,3 dianggap zona aman.',
                'makna' => 'Dipakai sebagai pengingat bahwa beban naik cepat, bukan sebagai ramalan cedera. Rasio ini punya kelemahan metodologis dan tidak bisa menentukan risiko cedera seorang atlet, jadi ambangnya sama di semua fase.',
                'rujukan' => 'Gabbett, 2016; Impellizzeri dkk., 2020',
            ],
            [
                'judul' => 'Lama tidur',
                'ukur' => 'Jam tidur malam sebelumnya, dari isian pagi.',
                'rumus' => 'Dibandingkan langsung dengan batas minimal.',
                'ambang' => 'Kurang dari '.(ArahPemulihan::ambang('TIDUR_MINIMAL') / 60).' jam, atau kualitas tidur dinilai 1 sampai 2 dari 5.',
                'makna' => 'Kurang tidur menurunkan performa, waktu reaksi, dan pemulihan otot.',
                'rujukan' => 'Fullagar dkk., 2015; Walsh dkk., 2021',
            ],
        ];
    }

    /**
     * Arah dan syaratnya, dalam urutan pemeriksaan mesin. Satu syarat terpenuhi cukup.
     *
     * @return list<array{string, string, list<string>}> [kunci arah, label, syarat]
     */
    public static function aturanArah(): array
    {
        return [
            ['pulihkan', ArahPemulihan::ARAH['pulihkan'][0], [
                'Status kesiapan merah.',
                'Keluhan fisik yang disertai catatan.',
                'Nadi pagi naik bersamaan dengan rasa lelah atau nyeri otot.',
            ]],
            ['kurangi', ArahPemulihan::ARAH['kurangi'][0], [
                'Status kesiapan kuning.',
                'Ada keluhan fisik.',
                'Ada tanda beban yang penting: nadi pagi naik, rasa lelah, atau ACWR tinggi.',
            ]],
            ['belum', ArahPemulihan::ARAH['belum'][0], ['Isian atlet belum cukup untuk membentuk baseline.']],
            ['lanjut', ArahPemulihan::ARAH['lanjut'][0], ['Tidak ada tanda di atas.']],
        ];
    }

    /**
     * Takaran saran per tema, sama dengan isi saran di ArahPemulihan.
     *
     * @return list<array{string, list<string>, string}> [tema, takaran, rujukan]
     */
    public static function takaran(): array
    {
        return [
            ['beban', [
                'Nadi pagi naik: sesi aerobik ringan RPE 3 ke bawah selama 30 sampai 45 menit.',
                'Lelah: volume turun 30 sampai 50 persen, atau intensitas RPE 5 ke bawah.',
                'ACWR tinggi: kenaikan beban paling banyak 10 persen per minggu.',
                'Monotony tinggi: paling sedikit dua hari ringan atau istirahat per minggu.',
            ], 'Buchheit, 2014; Gabbett, 2016; Foster, 1998'],
            ['tidur', [
                '8 sampai 9 jam di tempat tidur, dengan jam tidur yang tetap.',
                'Tanpa layar 60 menit sebelum tidur, tanpa kafein setelah pukul 14.00.',
                'Tidur siang 20 sampai 30 menit sebelum pukul 15.00.',
            ], 'Walsh dkk., 2021; Fullagar dkk., 2015'],
            ['nutrisi', [
                'Karbohidrat 1,0 sampai 1,2 g/kg per jam selama 4 jam setelah latihan.',
                'Protein 0,3 g/kg.',
                'Cairan 5 sampai 7 ml/kg, 2 sampai 4 jam sebelum latihan.',
                'Dihitung dalam gram dan ml dari berat badan terakhir atlet.',
            ], 'Thomas dkk., 2016; Kerksick dkk., 2017; Sawka dkk., 2007'],
            ['otot', [
                'Foam roller 30 sampai 60 detik per kelompok otot dan peregangan ringan.',
                'Hindari beban berat pada otot yang nyeri.',
            ], 'Dupuy dkk., 2018'],
            ['modalitas', array_map(
                fn (array $m) => $m[0].': '.lcfirst($m[1]),
                array_values(ArahPemulihan::MODALITAS),
            ), 'Machado dkk., 2016; Versey dkk., 2013; Davis dkk., 2020; Brown dkk., 2017; Dupuy dkk., 2018'],
            ['medis', [
                'Keluhan fisik dirujuk ke pelatih fisik atau fisioterapis.',
                'Sakit memakai aturan di atas leher: gejala di bawah leher berarti istirahat.',
            ], 'Clarsen dkk., 2013; Schwellnus dkk., 2016'],
            ['mental', [
                'Napas lambat sekitar 6 kali per menit selama 5 menit.',
                'Waktu lepas dari tugas kuliah dan gawai, dan bicara dengan pelatih.',
            ], 'Kellmann dkk., 2018; Lehrer & Gevirtz, 2014'],
        ];
    }

    /**
     * Cara fase periodisasi mengubah pilihan modalitas.
     *
     * @return list<array{string, string}>
     */
    public static function aturanFase(): array
    {
        return [
            ['Persiapan umum, persiapan khusus, dan prakompetisi', 'Pada hari ada sesi berjenis Fisik dan kekuatan, ice bath dan contrast bath tidak disarankan dalam 4 jam setelahnya, karena dingin menghambat adaptasi kekuatan, power, dan massa otot. Diganti massage dan pemulihan aktif. Prakompetisi termasuk karena masih memuat latihan kekuatan. (Roberts dkk., 2015; Malta dkk., 2021)'],
            ['Kompetisi', 'Pulih cepat di antara sesi dan pertandingan lebih penting daripada adaptasi, jadi ice bath atau contrast bath diutamakan. Pemulihan ikut diperiodisasi: ditahan atau ditekankan sesuai fase. (Versey dkk., 2013; Mujika dkk., 2018)'],
            ['Dua minggu menjelang pertandingan (taper)', 'Volume latihan diturunkan 41 sampai 60 persen dari rata-rata empat minggu sebelumnya; intensitas dan frekuensi tetap. Kalender menampilkan target dan capaiannya. (Bosquet dkk., 2007)'],
            ['Tiga hari menjelang sampai sehari setelah pertandingan', 'Berlaku seperti fase kompetisi di fase apa pun, ditambah pakaian kompresi. (Brown dkk., 2017)'],
            ['Transisi', 'Istirahat aktif; modalitas dipilih dari tanda kelelahan saja. (Bompa & Buzzichelli, 2019)'],
        ];
    }

    /** @return array<string, string> rujukan singkat => entri pustaka (APA) */
    public static function pustaka(): array
    {
        // Diurutkan menurut nama penulis seperti daftar pustaka APA.
        $daftar = [
            'Bosquet dkk., 2007' => 'Bosquet, L., Montpetit, J., Arvisais, D., & Mujika, I. (2007). Effects of tapering on performance: A meta-analysis. Medicine & Science in Sports & Exercise, 39(8), 1358–1365.',
            'Bompa & Buzzichelli, 2019' => 'Bompa, T. O., & Buzzichelli, C. A. (2019). Periodization: Theory and methodology of training (6th ed.). Human Kinetics.',
            'Brown dkk., 2017' => 'Brown, F., Gissane, C., Howatson, G., van Someren, K., Pedlar, C., & Hill, J. (2017). Compression garments and recovery from exercise: A meta-analysis. Sports Medicine, 47(11), 2245–2267.',
            'Buchheit, 2014' => 'Buchheit, M. (2014). Monitoring training status with HR measures: Do all roads lead to Rome? Frontiers in Physiology, 5, 73.',
            'Clarsen dkk., 2013' => 'Clarsen, B., Myklebust, G., & Bahr, R. (2013). Development and validation of a new method for the registration of overuse injuries in sports injury epidemiology: The OSTRC overuse injury questionnaire. British Journal of Sports Medicine, 47(8), 495–502.',
            'Davis dkk., 2020' => 'Davis, H. L., Alabed, S., & Chico, T. J. A. (2020). Effect of sports massage on performance and recovery: A systematic review and meta-analysis. BMJ Open Sport & Exercise Medicine, 6(1), e000614.',
            'Dupuy dkk., 2018' => 'Dupuy, O., Douzi, W., Theurot, D., Bosquet, L., & Dugué, B. (2018). An evidence-based approach for choosing post-exercise recovery techniques to reduce markers of muscle damage, soreness, fatigue, and inflammation: A systematic review with meta-analysis. Frontiers in Physiology, 9, 403.',
            'Foster, 1998' => 'Foster, C. (1998). Monitoring training in athletes with reference to overtraining syndrome. Medicine & Science in Sports & Exercise, 30(7), 1164–1168.',
            'Foster dkk., 2001' => 'Foster, C., Florhaug, J. A., Franklin, J., Gottschall, L., Hrovatin, L. A., Parker, S., Doleshal, P., & Dodge, C. (2001). A new approach to monitoring exercise training. Journal of Strength and Conditioning Research, 15(1), 109–115.',
            'Fullagar dkk., 2015' => 'Fullagar, H. H. K., Skorski, S., Duffield, R., Hammes, D., Coutts, A. J., & Meyer, T. (2015). Sleep and athletic performance: The effects of sleep loss on exercise performance, and physiological and cognitive responses to exercise. Sports Medicine, 45(2), 161–186.',
            'Gabbett, 2016' => 'Gabbett, T. J. (2016). The training-injury prevention paradox: Should athletes be training smarter and harder? British Journal of Sports Medicine, 50(5), 273–280.',
            'Impellizzeri dkk., 2020' => 'Impellizzeri, F. M., McCall, A., Ward, P., Bornn, L., & Coutts, A. J. (2020). Training load and its role in injury prevention, Part 2: Conceptual and methodologic pitfalls. Journal of Athletic Training, 55(9), 893–901.',
            'Kiely, 2012' => 'Kiely, J. (2012). Periodization paradigms in the 21st century: Evidence-led or tradition-driven? International Journal of Sports Physiology and Performance, 7(3), 242–250.',
            'Hooper & Mackinnon, 1995' => 'Hooper, S. L., & Mackinnon, L. T. (1995). Monitoring overtraining in athletes: Recommendations. Sports Medicine, 20(5), 321–327.',
            'Hulin dkk., 2016' => 'Hulin, B. T., Gabbett, T. J., Lawson, D. W., Caputi, P., & Sampson, J. A. (2016). The acute:chronic workload ratio predicts injury: High chronic workload may decrease injury risk in elite rugby league players. British Journal of Sports Medicine, 50(4), 231–236.',
            'Kellmann dkk., 2018' => 'Kellmann, M., Bertollo, M., Bosquet, L., Brink, M., Coutts, A. J., Duffield, R., Erlacher, D., Halson, S. L., Hecksteden, A., Heidari, J., Kallus, K. W., Meeusen, R., Mujika, I., Robazza, C., Skorski, S., Venter, R., & Beckmann, J. (2018). Recovery and performance in sport: Consensus statement. International Journal of Sports Physiology and Performance, 13(2), 240–245.',
            'Kerksick dkk., 2017' => 'Kerksick, C. M., Arent, S., Schoenfeld, B. J., Stout, J. R., Campbell, B., Wilborn, C. D., Taylor, L., Kalman, D., Smith-Ryan, A. E., Kreider, R. B., Willoughby, D., Arciero, P. J., VanDusseldorp, T. A., Ormsbee, M. J., Wildman, R., Greenwood, M., Ziegenfuss, T. N., Aragon, A. A., & Antonio, J. (2017). International Society of Sports Nutrition position stand: Nutrient timing. Journal of the International Society of Sports Nutrition, 14, 33.',
            'Lehrer & Gevirtz, 2014' => 'Lehrer, P. M., & Gevirtz, R. (2014). Heart rate variability biofeedback: How and why does it work? Frontiers in Psychology, 5, 756.',
            'Machado dkk., 2016' => 'Machado, A. F., Ferreira, P. H., Micheletti, J. K., de Almeida, A. C., Lemes, Í. R., Vanderlei, F. M., Netto Junior, J., & Pastre, C. M. (2016). Can water temperature and immersion time influence the effect of cold water immersion on muscle soreness? A systematic review and meta-analysis. Sports Medicine, 46(4), 503–514.',
            'Malta dkk., 2021' => 'Malta, E. S., Dutra, Y. M., Broatch, J. R., Bishop, D. J., & Zagatto, A. M. (2021). The effects of regular cold-water immersion use on training-induced changes in strength and endurance performance: A systematic review with meta-analysis. Sports Medicine, 51(1), 161–174.',
            'McLean dkk., 2010' => 'McLean, B. D., Coutts, A. J., Kelly, V., McGuigan, M. R., & Cormack, S. J. (2010). Neuromuscular, endocrine, and perceptual fatigue responses during different length between-match microcycles in professional rugby league players. International Journal of Sports Physiology and Performance, 5(3), 367–383.',
            'Mujika dkk., 2018' => 'Mujika, I., Halson, S., Burke, L. M., Balagué, G., & Farrow, D. (2018). An integrated, multifactorial approach to periodization for optimal performance in individual and team sports. International Journal of Sports Physiology and Performance, 13(5), 538–561.',
            'Plews dkk., 2013' => 'Plews, D. J., Laursen, P. B., Stanley, J., Kilding, A. E., & Buchheit, M. (2013). Training adaptation and heart rate variability in elite endurance athletes: Opening the door to effective monitoring. Sports Medicine, 43(9), 773–781.',
            'Roberts dkk., 2015' => 'Roberts, L. A., Raastad, T., Markworth, J. F., Figueiredo, V. C., Egner, I. M., Shield, A., Cameron-Smith, D., Coombes, J. S., & Peake, J. M. (2015). Post-exercise cold water immersion attenuates acute anabolic signalling and long-term adaptations in muscle to strength training. The Journal of Physiology, 593(18), 4285–4301.',
            'Saw dkk., 2016' => 'Saw, A. E., Main, L. C., & Gastin, P. B. (2016). Monitoring the athlete training response: Subjective self-reported measures trump commonly used objective measures: A systematic review. British Journal of Sports Medicine, 50(5), 281–291.',
            'Sawka dkk., 2007' => 'Sawka, M. N., Burke, L. M., Eichner, E. R., Maughan, R. J., Montain, S. J., & Stachenfeld, N. S. (2007). American College of Sports Medicine position stand: Exercise and fluid replacement. Medicine & Science in Sports & Exercise, 39(2), 377–390.',
            'Schwellnus dkk., 2016' => 'Schwellnus, M., Soligard, T., Alonso, J.-M., Bahr, R., Clarsen, B., Dijkstra, H. P., Gabbett, T. J., Gleeson, M., Hägglund, M., Hutchinson, M. R., Janse van Rensburg, C., Meeusen, R., Orchard, J. W., Pluim, B. M., Raftery, M., Budgett, R., & Engebretsen, L. (2016). How much is too much? (Part 2) International Olympic Committee consensus statement on load in sport and risk of illness. British Journal of Sports Medicine, 50(17), 1043–1052.',
            'Thomas dkk., 2016' => 'Thomas, D. T., Erdman, K. A., & Burke, L. M. (2016). American College of Sports Medicine joint position statement: Nutrition and athletic performance. Medicine & Science in Sports & Exercise, 48(3), 543–568.',
            'Versey dkk., 2013' => 'Versey, N. G., Halson, S. L., & Dawson, B. T. (2013). Water immersion recovery for athletes: Effect on exercise performance and practical recommendations. Sports Medicine, 43(11), 1101–1130.',
            'Walsh dkk., 2021' => 'Walsh, N. P., Halson, S. L., Sargent, C., Roach, G. D., Nédélec, M., Gupta, L., Leeder, J., Fullagar, H. H., Coutts, A. J., Edwards, B. J., Pullinger, S. A., Robertson, C. M., Burniston, J. G., Lastella, M., Le Meur, Y., Hausswirth, C., Bender, A. M., Grandner, M. A., & Samuels, C. H. (2021). Sleep and the athlete: Narrative review and 2021 expert consensus recommendations. British Journal of Sports Medicine, 55(7), 356–368.',
        ];
        ksort($daftar, SORT_NATURAL | SORT_FLAG_CASE);

        return $daftar;
    }
}
