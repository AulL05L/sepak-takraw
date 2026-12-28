<?php

namespace App\Http\Controllers;

use App\Actions\Readiness\RecordReadinessEntry;
use App\Enums\ReadinessStatus;
use App\Models\Athlete;
use App\Models\ReadinessEntry;
use App\Models\ReadinessQuestion;
use App\Models\Setting;
use App\Models\TestItem;
use App\Support\Benchmark\Asimetri;
use App\Support\Benchmark\Persentase;
use App\Support\Benchmark\Perubahan;
use App\Support\Benchmark\PetaTarget;
use App\Support\Biomotor\Sparkline;
use App\Support\Load\LoadCalculator;
use App\Support\Pemulihan\SinyalPemulihan;
use App\Support\Readiness\ReadinessScorer;
use App\Support\Tests\Bmi;
use App\Support\Tests\PresisiNilai;
use App\Support\Tests\SesiTes;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Detail satu atlet: readiness 14 hari terakhir, beban latihan 7 hari, dan hasil
 * tes dari waktu ke waktu. Halaman yang dibuka pelatih sebelum bicara dengan
 * atlet, dan oleh atlet untuk melihat datanya sendiri.
 *
 * D-1: halaman ini memuat SELURUH riwayat satu atlet, jadi kebocoran lebih
 * mudah daripada di dasbor. Kolom status yang menggerakkan grafik dipilih lewat
 * Policy (viewComplaints), bukan peran. Pembaca tanpa hak itu menerima
 * status_tanpa_keluhan untuk batang, label aria, dan teks; kalau grafiknya
 * digambar dari status penuh, ia bisa membandingkannya dengan skor di sebelahnya
 * dan menebak hari mana yang membawa keluhan. Teks dan tanda keluhan tidak
 * pernah dimasukkan ke data tampilan mereka.
 *
 * Jumlah query tetap, berapa pun banyaknya hari, sesi, dan item: atlet, entri
 * readiness, beban 7 hari (2), ACWR (3), hasil tes bergabung dengan item dan
 * sesinya (1), dan radar: item berbenchmark, nilai atlet ini, dan rerata tim
 * (3; pembaca atlet tidak memicu yang ketiga, D-38). Asimetri dan catatan
 * otomatis tidak menambah query: keduanya dihitung dari baris hasil tes yang
 * sama dengan kartu grafik, dibaca sekali.
 */
class AthleteDetailController extends Controller
{
    private const HARI_READINESS = 14;

    private const HARI_BEBAN = 7;

    private const SISI_KAKI = ['kanan', 'kiri'];

    /**
     * Batang diukur dari BATAS BAWAH kuesioner entri itu, bukan dari nol: skor
     * terendah yang mungkin harus tampak paling buruk, bukan 20% dari baik. Agar
     * ia tidak lenyap dan terbaca sebagai hari kosong, rentang [bawah, atas]
     * dipetakan ke [SISA_TERENDAH, 1] dari tinggi petak.
     */
    private const SISA_TERENDAH = 0.1;

    /** Geometri grafik batang readiness (satuan viewBox). */
    public const BATANG_SLOT = 22;

    public const BATANG_LEBAR = 16;

    public const PETAK_ATAS = 4;

    public const PETAK_TINGGI = 60;

    public function __invoke(Athlete $athlete): View
    {
        // Otorisasi sebelum satu baris pun dimuat.
        $this->authorize('view', $athlete);

        // Data diri dan akun ikut tampil di profil yang sama (lihat atlet._identitas).
        $athlete->loadMissing(['user', 'consent']);

        $hariIni = RecordReadinessEntry::hariIni();
        $pengguna = request()->user();
        $bolehKeluhan = $pengguna->can('viewComplaints', [ReadinessEntry::class, $athlete]);

        $tes = $this->barisTes($athlete);
        $beban = LoadCalculator::dailyLoads($athlete, $hariIni->copy()->subDays(self::HARI_BEBAN - 1), $hariIni);

        $kartu = $this->hasilTes($tes, $athlete->gender);
        // D-38: rerata tim hanya untuk pembaca yang bukan atlet.
        $radar = $this->radar($athlete, ! $pengguna->role->isAtlet());

        return view('atlet.detail', [
            'athlete' => $athlete,
            'tanggal' => $hariIni,
            'bolehKeluhan' => $bolehKeluhan,
            'readiness' => $this->readiness($athlete, $hariIni, $bolehKeluhan),
            'beban' => [
                'total' => array_sum($beban),
                'monotony' => LoadCalculator::monotony($beban),
                'strain' => LoadCalculator::strain($beban),
                'acwr' => LoadCalculator::acwr($athlete, $hariIni),
            ],
            'ukuran' => $this->ukuranPagi($athlete, $hariIni),
            'pemulihan' => $this->pemulihan($athlete, $hariIni, $bolehKeluhan),
            'kartu' => $kartu,
            'peta' => $this->peta($kartu, $radar),
            'rapor' => $this->rapor($tes, $athlete->gender),
            'antropometri' => $this->antropometri($athlete),
            'asimetri' => $this->asimetri($tes),
            'catatan' => $this->catatan($tes),
            'radar' => $radar,
            'ambangBerujukan' => (bool) Setting::get('readiness.ambang_berujukan', false),
        ]);
    }

    /**
     * Arah pemulihan hari ini dan riwayat tujuh hari, dihitung tanpa keluhan
     * bagi pembaca yang tidak berhak melihatnya (D-1). Tujuh hari dimuat
     * sekaligus oleh SinyalPemulihan dengan jumlah query tetap.
     *
     * @return array{hariIni: ?array<string, mixed>, riwayat: list<array<string, mixed>>}
     */
    private function pemulihan(Athlete $athlete, Carbon $hariIni, bool $bolehKeluhan): array
    {
        $sinyal = new SinyalPemulihan([$athlete->id], $hariIni->copy()->subDays(6), $hariIni);

        $riwayat = [];
        for ($i = 6; $i >= 0; $i--) {
            $tanggal = $hariIni->copy()->subDays($i);
            $arah = $sinyal->arah($athlete->id, $tanggal, $bolehKeluhan);
            $riwayat[] = ['tanggal' => $tanggal, 'arah' => $arah['arah'] ?? null, 'label' => $arah['label'] ?? 'Belum mengisi'];
        }

        return ['hariIni' => $sinyal->arah($athlete->id, $hariIni, $bolehKeluhan), 'riwayat' => $riwayat];
    }

    /**
     * Nadi istirahat dan lama tidur hari ini, berikut kebiasaan atlet itu
     * sendiri sebagai pembanding.
     *
     * Angka tunggal "nadi 58" tidak memberi tahu apa pun: 58 bisa biasa saja
     * bagi satu atlet dan tinggi bagi atlet lain. Yang bisa ditindaklanjuti
     * adalah "58, biasanya 51". Karena itu selisihnya ikut dihitung, dan
     * arahnya disebut dengan kata — nadi naik berarti memburuk, tidur
     * berkurang juga memburuk, dan keduanya tidak bisa dibedakan dari panah
     * saja.
     *
     * Tidak menentukan warna status apa pun: ambang yang berujukan untuk
     * keduanya belum ada, sama seperti ambang z kuesioner.
     *
     * @return array<string, array<string, mixed>|null>
     */
    private function ukuranPagi(Athlete $athlete, Carbon $hariIni): array
    {
        $entri = ReadinessEntry::query()
            ->where('athlete_id', $athlete->id)
            ->whereDate('entry_date', $hariIni->toDateString())
            ->first();

        $bentuk = function (string $kolom, ?float $nilai, string $satuan, bool $naikBerartiBaik) use ($athlete, $hariIni): ?array {
            if ($nilai === null) {
                return null;
            }

            $dasar = ReadinessScorer::baselineUkuran($athlete, $kolom, $hariIni);
            $selisih = $dasar['mean'] === null ? null : $nilai - $dasar['mean'];

            return [
                'nilai' => $nilai,
                'satuan' => $satuan,
                'biasanya' => $dasar['mean'],
                'n' => $dasar['n'],
                'selisih' => $selisih,
                'arah' => $selisih === null || abs($selisih) < 0.5
                    ? 'tetap'
                    : (($selisih > 0) === $naikBerartiBaik ? 'membaik' : 'memburuk'),
            ];
        };

        return [
            // Nadi istirahat naik berarti pemulihan belum selesai: naik = memburuk.
            'rhr' => $bentuk('rhr_bpm', $entri?->rhr_bpm === null ? null : (float) $entri->rhr_bpm, 'bpm', false),
            'tidur' => $bentuk('sleep_minutes', $entri?->sleep_minutes === null ? null : (float) $entri->sleep_minutes, 'menit', true),
        ];
    }

    /**
     * Empat belas hari berakhir hari ini (WIB), SELALU empat belas baris: hari
     * tanpa entri adalah celah dengan status 'belum_isi', bukan baris yang hilang.
     *
     * @return array{hari: list<array<string, mixed>>, terisi: int}
     */
    private function readiness(Athlete $athlete, Carbon $hariIni, bool $bolehKeluhan): array
    {
        $awal = $hariIni->copy()->subDays(self::HARI_READINESS - 1);

        $entri = ReadinessEntry::query()
            ->where('athlete_id', $athlete->id)
            ->whereDate('entry_date', '>=', $awal->toDateString())
            ->whereDate('entry_date', '<=', $hariIni->toDateString())
            ->get()
            ->keyBy(fn (ReadinessEntry $e) => $e->entry_date->toDateString());

        $rentang = $this->rentangSkor($entri->pluck('questionnaire_id')->unique()->all());

        $hari = [];
        for ($n = 0; $n < self::HARI_READINESS; $n++) {
            $tanggal = $awal->copy()->addDays($n);
            $e = $entri->get($tanggal->toDateString());

            // Kolom ditentukan Policy: pembaca tanpa hak keluhan tidak pernah memegang status penuh.
            $status = $e === null ? null : ($bolehKeluhan ? $e->status : $e->status_tanpa_keluhan);
            $skor = $e === null ? null : (float) $e->score;
            $tinggi = $skor === null
                ? self::PETAK_TINGGI
                : $this->tinggiBatang($skor, $rentang[$e->questionnaire_id] ?? null);

            $baris = [
                'tanggal' => $tanggal,
                'kunci' => $status?->value ?? 'belum_isi',
                'label' => $status?->label() ?? 'Belum mengisi',
                'huruf' => $this->huruf($status),
                'skor' => $skor,
                'x' => 3 + $n * self::BATANG_SLOT,
                'y' => self::PETAK_ATAS + self::PETAK_TINGGI - $tinggi,
                'tinggi' => $tinggi,
            ];

            // Kunci keluhan hanya ada bila pembaca berhak; bagi yang lain ia tidak ada sama sekali.
            if ($bolehKeluhan && $e?->complaint) {
                $baris['keluhan'] = $e->complaint_note ?: 'Melapor keluhan fisik';
            }

            $hari[] = $baris;
        }

        return ['hari' => $hari, 'terisi' => $entri->count()];
    }

    /**
     * Rentang skor yang mungkin per kuesioner. Skor adalah rata-rata nilai
     * ternormalisasi, dan normalise() hanya membalik arah di dalam skala tiap
     * pertanyaan; maka batasnya rata-rata scale_min dan rata-rata scale_max
     * pertanyaan kuesioner itu. Satu query, berapa pun jumlah kuesionernya.
     *
     * @param  list<int>  $idKuesioner
     * @return array<int, array{0: float, 1: float}> id kuesioner => [bawah, atas]
     */
    private function rentangSkor(array $idKuesioner): array
    {
        if ($idKuesioner === []) {
            return [];
        }

        return ReadinessQuestion::query()
            ->whereIn('questionnaire_id', $idKuesioner)
            ->groupBy('questionnaire_id')
            ->selectRaw('questionnaire_id, avg(scale_min) as bawah, avg(scale_max) as atas')
            ->get()
            ->mapWithKeys(fn ($r) => [(int) $r->questionnaire_id => [(float) $r->bawah, (float) $r->atas]])
            ->all();
    }

    /**
     * Tinggi batang dalam satuan viewBox. Skor di luar rentang (data tidak
     * mungkin) dijepit ke tepi, tidak pernah melewati petak.
     *
     * @param  array{0: float, 1: float}|null  $rentang
     */
    private function tinggiBatang(float $skor, ?array $rentang): float
    {
        // Rentang null berarti kuesioner entri ini tanpa pertanyaan. Sejak
        // ReadinessQuestionnaire menolak menerbitkan kuesioner kosong dan
        // active() menyaringnya, entri seperti itu tidak bisa lagi dibuat;
        // cabang ini tinggal sebagai jaring untuk data lama. Batang digambar
        // paling rendah, BUKAN penuh: tanpa rentang, tinggi apa pun adalah
        // karangan, dan batang penuh membacanya sebagai skor terbaik.
        if ($rentang === null) {
            return round(self::SISA_TERENDAH * self::PETAK_TINGGI, 1);
        }

        [$bawah, $atas] = $rentang;

        $relatif = $atas - $bawah > 0.0 ? max(0.0, min(1.0, ($skor - $bawah) / ($atas - $bawah))) : 1.0;

        return round((self::SISA_TERENDAH + (1.0 - self::SISA_TERENDAH) * $relatif) * self::PETAK_TINGGI, 1);
    }

    private function huruf(?ReadinessStatus $status): string
    {
        return match ($status) {
            ReadinessStatus::Hijau => 'H',
            ReadinessStatus::Kuning => 'K',
            ReadinessStatus::Merah => 'M',
            ReadinessStatus::BelumAdaBaseline => 'B',
            null => '–',
        };
    }

    /**
     * Radar: bentuk satu atlet terhadap benchmark, pada sesi terakhir yang
     * atlet itu punya nilainya (D-40; halaman ini tanpa pemilih sesi, jadi
     * sesinya disebut namanya di layar).
     *
     * Sumbunya sama dengan kolom heatmap tanpa BMI (D-33): item berbenchmark
     * menurut urutan `order`, dan item bilateral dua sumbu, Kanan lalu Kiri,
     * tidak dirata-rata. Urutan ini tetap untuk semua atlet supaya dua bentuk
     * bisa dibandingkan sekilas. BMI bukan sumbu: ia pita, bukan jarak ke target.
     *
     * Sumbu tanpa nilai punya persen null dan memutus garis (D-31); nilai ada
     * tetapi acuannya tidak (D-36) juga null, dengan status yang membedakannya.
     *
     * Rerata tim dihitung dari SELURUH atlet aktif yang punya nilai di sesi itu,
     * tiap atlet terhadap benchmark gendernya sendiri. Query-nya tidak dijalankan
     * sama sekali untuk pembaca atlet (D-38): angka yang tidak dibaca tidak bisa
     * bocor ke HTML.
     *
     * @return array{sumbu: list<array<string, mixed>>, sesi: ?string, bolehTim: bool}
     */
    private function radar(Athlete $athlete, bool $bolehTim): array
    {
        $kosong = ['sumbu' => [], 'sesi' => null, 'sesi_id' => null, 'bolehTim' => $bolehTim];

        $item = TestItem::query()
            ->where('is_active', true)
            ->untukCabor($athlete->sport)
            ->where(fn ($q) => $q->whereNotNull('target_l')->orWhereNotNull('target_p'))
            ->orderBy('order')
            ->orderBy('id')
            ->get();

        // Nilai kosong (null) bukan nilai: sesi yang hanya berisi baris kosong dilewati.
        $baris = DB::table('test_results as r')
            ->join('test_sessions as s', 's.id', '=', 'r.test_session_id')
            ->where('r.athlete_id', $athlete->id)
            ->whereIn('r.test_item_id', $item->modelKeys())
            ->whereNotNull('r.value')
            ->orderByDesc('s.test_date')
            ->orderByDesc('s.id')
            ->get(['r.test_item_id', 'r.side', 'r.value', 's.id as sesi_id', 's.label', 's.test_date'])
            ->each(SesiTes::rapikan(...));

        if ($baris->isEmpty()) {
            return $kosong;
        }

        $terakhir = $baris->first();
        $milik = [];
        foreach ($baris->where('sesi_id', $terakhir->sesi_id) as $r) {
            $milik[$r->test_item_id][$r->side] = (float) $r->value;
        }

        $tim = $bolehTim ? $this->nilaiTim((int) $terakhir->sesi_id, $item->keyBy('id')) : [];

        $sumbu = [];
        foreach ($item as $i) {
            foreach ($i->isBilateral() ? self::SISI_KAKI : [''] as $sisi) {
                $kunci = $i->id.'-'.$sisi;
                $nilai = $milik[$i->id][$sisi] ?? null;
                $benchmark = Persentase::benchmark($i, $athlete->gender);
                $persen = Persentase::banding($nilai, $benchmark, (bool) $i->higher_is_better);

                $sumbu[] = [
                    'item_id' => $i->id,
                    'item' => $i->name,
                    'nama' => $i->name.($sisi === '' ? '' : ' '.ucfirst($sisi)),
                    'satuan' => $i->unit,
                    'desimal' => PresisiNilai::desimal($i->unit),
                    'nilai' => $nilai,
                    'persen' => $persen,
                    'status' => match (true) {
                        $nilai === null => 'belum_diuji',
                        $benchmark === null => 'belum_ada_acuan',
                        $persen === null => 'tidak_dihitung',
                        default => 'nilai',
                    },
                    'persenTim' => isset($tim[$kunci]) ? array_sum($tim[$kunci]) / count($tim[$kunci]) : null,
                    'nTim' => count($tim[$kunci] ?? []),
                ];
            }
        }

        return [
            'sumbu' => $sumbu,
            'sesi' => SesiTes::lengkap(['label' => $terakhir->label, 'tanggal' => Carbon::parse($terakhir->test_date), 'perkiraan' => $terakhir->perkiraan]),
            // Untuk tombol tindak lanjut "Isi atau ubah hasil tes sesi ini".
            'sesi_id' => (int) $terakhir->sesi_id,
            'bolehTim' => $bolehTim,
        ];
    }

    /**
     * %Performance seluruh atlet aktif pada satu sesi, per sumbu ("itemId-sisi").
     * Atlet yang persennya tidak terhitung tidak ikut: bukan nol.
     *
     * @param  Collection<int, TestItem>  $item  menurut id
     * @return array<string, list<float>>
     */
    private function nilaiTim(int $sesiId, $item): array
    {
        $tim = [];

        foreach (DB::table('test_results as r')
            ->join('athletes as a', 'a.id', '=', 'r.athlete_id')
            ->where('r.test_session_id', $sesiId)
            ->where('a.is_active', true)
            ->whereIn('r.test_item_id', $item->keys()->all())
            ->whereNotNull('r.value')
            ->get(['r.test_item_id', 'r.side', 'r.value', 'a.gender']) as $r) {
            $i = $item[$r->test_item_id];

            // Baris dengan sisi yang bukan milik item ini (data lama) bukan sumbu mana pun.
            if (! in_array($r->side, $i->isBilateral() ? self::SISI_KAKI : [''], true)) {
                continue;
            }

            $p = Persentase::banding((float) $r->value, Persentase::benchmark($i, $r->gender), (bool) $i->higher_is_better);
            if ($p !== null) {
                $tim[$r->test_item_id.'-'.$r->side][] = $p;
            }
        }

        return $tim;
    }

    /**
     * Satu kartu per item yang pernah diuji atlet ini (K-18: satu item satu
     * grafik). Nilai kosong (kalkulator mengembalikan null) adalah celah,
     * bukan nol. Item bilateral membawa dua seri, kanan dan kiri, tidak dirata-rata.
     *
     * @return list<array<string, mixed>>
     */
    private function hasilTes(Collection $baris, ?string $gender): array
    {
        $kartu = [];
        foreach ($baris->groupBy('item_id') as $data) {
            $kartu[] = $this->kartu($data->all(), $gender);
        }

        return $kartu;
    }

    /**
     * Rapor benchmark: satu baris per item berbenchmark, satu kolom per sesi
     * tes yang atlet ini punya, isinya nilai dan %Performance-nya.
     *
     * Tata letaknya meniru lembar rekap yang dipakai klien di Excel, tetapi
     * angkanya DARI SISTEM: item dan benchmark yang dipakai adalah milik master
     * `test_items`, bukan yang tertulis di berkas klien. Tidak ada perhitungan
     * baru di sini — rumus %Performance-nya sama persis dengan yang dipakai
     * heatmap Ringkasan tim dan radar di layar ini, lewat Persentase.
     *
     * Tidak menambah query: seluruhnya dihitung dari baris tes yang sudah
     * dibaca sekali untuk kartu grafik, asimetri, dan catatan otomatis.
     *
     * Item tanpa benchmark (tujuh gerakan 1RM) TIDAK jadi baris kosong: ia
     * disebut namanya di bawah tabel. Baris berisi tanda hubung sepanjang tabel
     * membuat orang mengira atletnya belum diuji, padahal acuannya yang belum
     * ada.
     *
     * @param  Collection<int, object>  $baris
     * @return array{sesi: list<array<string, mixed>>, baris: list<array<string, mixed>>, tanpa_acuan: list<string>}
     */
    private function rapor(Collection $baris, ?string $gender): array
    {
        $aktif = $baris->filter(fn (object $r) => (bool) $r->is_active);

        $sesi = [];
        foreach ($aktif as $r) {
            $sesi[$r->sesi_id] ??= [
                'id' => (int) $r->sesi_id,
                'label' => $r->label,
                'tanggal' => Carbon::parse($r->test_date),
                'perkiraan' => $r->perkiraan,
            ];
        }
        uasort($sesi, fn (array $a, array $b) => $a['tanggal'] <=> $b['tanggal'] ?: $a['id'] <=> $b['id']);
        $sesi = array_values($sesi);

        $hasil = [];
        $tanpaAcuan = [];

        foreach ($aktif->groupBy('item_id') as $data) {
            $pertama = $data->first();
            $benchmark = Persentase::dariTarget($pertama->target_l, $pertama->target_p, $gender);

            if ($benchmark === null) {
                $tanpaAcuan[] = $pertama->name;

                continue;
            }

            $sisi = (bool) $pertama->is_bilateral ? self::SISI_KAKI : [''];

            foreach ($sisi as $k) {
                $sel = [];
                foreach ($sesi as $s) {
                    $baris1 = $data->first(
                        fn (object $r) => (int) $r->sesi_id === $s['id'] && $r->side === $k && $r->value !== null,
                    );
                    $nilai = $baris1 === null ? null : (float) $baris1->value;
                    $persen = Persentase::banding($nilai, $benchmark, (bool) $pertama->higher_is_better);

                    $sel[] = [
                        'nilai' => $nilai,
                        'persen' => $persen,
                        'warna' => $persen === null ? null : Persentase::warna($persen),
                    ];
                }

                $hasil[] = [
                    'nama' => $pertama->name.($k === '' ? '' : ' '.ucfirst($k)),
                    'satuan' => $pertama->unit,
                    'desimal' => PresisiNilai::desimal($pertama->unit),
                    'tinggi_baik' => (bool) $pertama->higher_is_better,
                    'benchmark' => $benchmark,
                    'sel' => $sel,
                ];
            }
        }

        return ['sesi' => $sesi, 'baris' => $hasil, 'tanpa_acuan' => $tanpaAcuan];
    }

    /**
     * Tinggi, berat, dan BMI atlet ini per sesi tes, plus grafik berat badan.
     *
     * Satu query, berapa pun jumlah sesinya.
     *
     * Grafik berat SENGAJA berbeda aturan dari grafik biomotor. Di sana titik
     * yang lebih tinggi selalu berarti lebih baik; pada berat badan tidak ada
     * arah yang lebih baik — naik bisa berarti massa otot bertambah, bisa juga
     * tidak — jadi titik yang lebih tinggi di sini berarti ANGKANYA lebih
     * besar, titik. Itu ditulis di layar supaya tidak terbaca dengan aturan
     * yang salah.
     *
     * @return array{terakhir: array<string, mixed>|null, tren: list<array<string, mixed>>, ruas: list<string>}
     */
    private function antropometri(Athlete $athlete): array
    {
        $baris = DB::table('anthropometrics as a')
            ->join('test_sessions as s', 's.id', '=', 'a.test_session_id')
            ->where('a.athlete_id', $athlete->id)
            ->orderBy('s.test_date')
            ->orderBy('s.id')
            ->get(['a.height_cm', 'a.weight_kg', 'a.bmi', 's.label', 's.test_date'])
            ->each(SesiTes::rapikan(...))
            ->all();

        if ($baris === []) {
            return ['terakhir' => null, 'tren' => [], 'ruas' => []];
        }

        $berat = array_map(fn (object $b) => (float) $b->weight_kg, $baris);
        $min = min($berat);
        $maks = max($berat);

        $tren = [];
        foreach ($baris as $n => $b) {
            // Sparkline::baik dengan tinggiBaik=true di sini bukan penilaian
            // baik-buruk, melainkan posisi nilai dalam rentangnya sendiri.
            $posisi = Sparkline::baik((float) $b->weight_kg, $min, $maks, true);

            $tren[] = [
                'label' => $b->label,
                'perkiraan' => $b->perkiraan,
                'tanggal' => Carbon::parse($b->test_date),
                'tinggi' => (int) $b->height_cm,
                'berat' => (float) $b->weight_kg,
                'bmi' => (float) $b->bmi,
                'kategori' => Bmi::category((float) $b->bmi),
                'x' => Sparkline::x($n, count($baris)),
                'y' => Sparkline::y($posisi),
            ];
        }

        return [
            'terakhir' => $tren[count($tren) - 1],
            'tren' => $tren,
            'ruas' => Sparkline::ruas($tren),
        ];
    }

    /**
     * Seluruh hasil tes atlet ini, satu query, dipakai bersama kartu grafik,
     * asimetri, dan catatan otomatis. Satu sumber berarti ketiganya tidak bisa
     * berselisih tentang apa yang atlet itu punya, dan jumlah query tidak ikut
     * bertambah setiap ada tampilan baru.
     *
     * @return Collection<int, object>
     */
    private function barisTes(Athlete $athlete): Collection
    {
        return DB::table('test_results as r')
            ->join('test_sessions as s', 's.id', '=', 'r.test_session_id')
            ->join('test_items as i', 'i.id', '=', 'r.test_item_id')
            ->where('r.athlete_id', $athlete->id)
            ->orderByDesc('i.is_active')
            ->orderBy('i.order')
            ->orderBy('s.test_date')
            ->orderBy('s.id')
            ->get([
                'i.id as item_id', 'i.name', 'i.biomotor', 'i.unit', 'i.higher_is_better',
                'i.is_bilateral', 'i.calc_type', 'i.is_active', 'i.target_l', 'i.target_p',
                'r.side', 'r.value', 'r.extra', 's.id as sesi_id', 's.test_date', 's.label',
            ])
            ->each(SesiTes::rapikan(...));
    }

    /**
     * Asimetri kanan-kiri item bilateral AKTIF, pada sesi terakhir yang atlet itu
     * punya nilainya untuk item itu (D-40; sesinya disebut di layar). Tidak butuh
     * benchmark: atlet dibandingkan dengan dirinya sendiri, jadi 1RM Leg Extension
     * yang tidak punya benchmark tetap masuk.
     *
     * Persen hanya dihitung bila kedua sisi ada di sesi yang SAMA; satu sisi saja
     * tetap digambar tanpa penanda, sisi lainnya "belum diuji", bukan nol (D-31).
     * Sisi yang lebih lemah: yang nilainya lebih kecil pada item "makin besar makin
     * baik", dan yang lebih besar pada item sebaliknya.
     *
     * @param  Collection<int, object>  $baris
     * @return list<array<string, mixed>>
     */
    private function asimetri(Collection $baris): array
    {
        $hasil = [];

        foreach ($baris->groupBy('item_id') as $data) {
            $i = $data[0];
            if (! $i->is_active || ! ((bool) $i->is_bilateral || $i->calc_type === 'bilateral')) {
                continue;
            }

            // Baris urut naik menurut sesi: yang terakhir ber-nilai adalah sesi terbaru.
            $ada = $data->filter(fn ($r) => $r->value !== null && in_array($r->side, self::SISI_KAKI, true));
            if ($ada->isEmpty()) {
                continue;
            }

            $sesi = $ada->last();
            $nilai = ['kanan' => null, 'kiri' => null];
            foreach ($ada->where('sesi_id', $sesi->sesi_id) as $r) {
                $nilai[$r->side] = (float) $r->value;
            }

            $persen = Asimetri::persen($nilai['kanan'], $nilai['kiri']);
            $lemah = null;
            if ($persen !== null && $persen > 0.0) {
                $lemah = (($nilai['kanan'] > $nilai['kiri']) === (bool) $i->higher_is_better) ? 'kiri' : 'kanan';
            }

            $hasil[] = [
                'nama' => $i->name,
                'satuan' => $i->unit,
                'desimal' => PresisiNilai::desimal($i->unit),
                'sesi' => $sesi->label,
                'kanan' => $nilai['kanan'],
                'kiri' => $nilai['kiri'],
                'persen' => $persen,
                'ditandai' => Asimetri::ditandai($persen),
                'lemah' => $lemah,
            ];
        }

        return $hasil;
    }

    /**
     * Catatan otomatis: perubahan tiap item antara dua sesi terakhir yang atlet itu
     * punya nilainya UNTUK ITEM ITU (D-40), bukan dua sesi terakhir menurut
     * kalender. Item bilateral dibandingkan per sisi, kanan dengan kanan. Tidak
     * pernah antar item. Nilai kosong bukan nilai, jadi sesinya dilewati.
     *
     * Hanya perubahan sebesar ambang atau lebih; yang memburuk lebih dulu, lalu
     * menurut besarnya; paling banyak MAKS_CATATAN. Sisanya dihitung supaya layar
     * bisa mengatakan ada yang tidak ditampilkan, bukan menghilangkannya diam-diam.
     * `dibandingkan` membedakan "atlet stabil" dari "belum ada dua sesi".
     *
     * @param  Collection<int, object>  $baris
     * @return array{daftar: list<array<string, mixed>>, lain: int, dibandingkan: int}
     */
    private function catatan(Collection $baris): array
    {
        $kandidat = [];
        $dibandingkan = 0;

        foreach ($baris->groupBy('item_id') as $data) {
            $i = $data[0];
            if (! $i->is_active) {
                continue;
            }

            $bilateral = (bool) $i->is_bilateral || $i->calc_type === 'bilateral';
            $tinggiBaik = (bool) $i->higher_is_better;

            foreach ($bilateral ? self::SISI_KAKI : [''] as $sisi) {
                $seri = $data->filter(fn ($r) => $r->side === $sisi && $r->value !== null)->values();
                if ($seri->count() < 2) {
                    continue;
                }

                $lama = $seri[$seri->count() - 2];
                $baru = $seri[$seri->count() - 1];
                $persen = Perubahan::persen((float) $lama->value, (float) $baru->value);
                if ($persen === null) {
                    continue;
                }

                $dibandingkan++;
                if (abs($persen) < Perubahan::AMBANG) {
                    continue;
                }

                $nama = $i->name.($sisi === '' ? '' : ' '.$sisi);
                $kandidat[] = [
                    'teks' => Perubahan::teks($nama, $persen, $tinggiBaik, $lama->label),
                    'arah' => Perubahan::arah($persen, $tinggiBaik),
                    'besar' => abs($persen),
                    'nama' => $nama,
                    'lama' => (float) $lama->value,
                    'baru' => (float) $baru->value,
                    'satuan' => $i->unit,
                    'desimal' => PresisiNilai::desimal($i->unit),
                ];
            }
        }

        usort($kandidat, fn (array $a, array $b) => [$a['arah'] === 'memburuk' ? 0 : 1, -$a['besar'], $a['nama']]
            <=> [$b['arah'] === 'memburuk' ? 0 : 1, -$b['besar'], $b['nama']]);

        return [
            'daftar' => array_slice($kandidat, 0, Perubahan::MAKS_CATATAN),
            'lain' => max(0, count($kandidat) - Perubahan::MAKS_CATATAN),
            'dibandingkan' => $dibandingkan,
        ];
    }

    /**
     * Isi grafik "Sejauh apa dari target": tes yang dinilai di sesi terakhir
     * atlet ini, sesi yang sama dengan radar. Tanpa query tambahan; semuanya
     * dari kartu yang sudah dihitung.
     *
     * `lain` adalah tes yang punya hasil tetapi tidak bisa jadi batang di sesi
     * itu. Batangnya tidak dibuat dari sesi lama: grafiknya akan mencampur
     * hasil dari waktu yang berbeda tanpa terlihat.
     *
     * @param  list<array<string, mixed>>  $kartu
     * @param  array<string, mixed>  $radar
     * @return array{baris: list<array<string, mixed>>, skala: int, lain: list<int>, belum: list<string>}
     */
    private function peta(array $kartu, array $radar): array
    {
        $baris = [];
        $lain = [];

        foreach ($kartu as $k) {
            $sisi = [];
            foreach ($k['terakhir'] as $s => $t) {
                if ($k['aktif'] && $t !== null && $t['persen'] !== null && $t['sesi']['id'] === $radar['sesi_id']) {
                    $sisi[$s] = PetaTarget::sisi($t['persen'], $t['lalu']['persen'] ?? null, $t['status'], $t['ubah']);
                }
            }

            if ($sisi === []) {
                $lain[] = $k['id'];
            } else {
                $baris[] = ['id' => $k['id'], 'nama' => $k['nama'], 'sisi' => $sisi];
            }
        }

        $pernah = array_column($kartu, 'id');

        return PetaTarget::susun($baris) + [
            'lain' => $lain,
            'belum' => collect($radar['sumbu'])->reject(fn (array $s) => in_array($s['item_id'], $pernah, true))
                ->pluck('item')->unique()->values()->all(),
        ];
    }

    /**
     * Nilai terakhir satu sisi, persennya dari target, dan nilai sebelumnya
     * milik tes itu sendiri (bisa dua sesi yang lalu bila sesi tengahnya tidak
     * diikuti). Null bila tidak pernah ada nilainya.
     *
     * @param  list<array<string, mixed>>  $seri
     * @return array<string, mixed>|null
     */
    private function terakhir(array $seri, ?float $target, bool $tinggiBaik): ?array
    {
        $ada = array_values(array_filter($seri, fn (array $t) => $t['nilai'] !== null));
        if ($ada === []) {
            return null;
        }

        $kini = $ada[count($ada) - 1];
        $lalu = $ada[count($ada) - 2] ?? null;
        $ubah = PetaTarget::ubah($lalu['nilai'] ?? null, $kini['nilai'], $tinggiBaik);

        return [
            'nilai' => $kini['nilai'],
            'sesi' => $kini['sesi'],
            'persen' => Persentase::banding($kini['nilai'], $target, $tinggiBaik),
            'lalu' => $lalu === null ? null : [
                'nilai' => $lalu['nilai'],
                'sesi' => $lalu['sesi'],
                'persen' => Persentase::banding($lalu['nilai'], $target, $tinggiBaik),
            ],
            'status' => $ubah['status'],
            'ubah' => $ubah['persen'],
        ];
    }

    /**
     * @param  list<object>  $data  baris satu item, urut menurut sesi
     * @return array<string, mixed>
     */
    private function kartu(array $data, ?string $gender): array
    {
        $i = $data[0];
        $target = Persentase::dariTarget($i->target_l, $i->target_p, $gender);
        $tinggiBaik = (bool) $i->higher_is_better;
        $bilateral = (bool) $i->is_bilateral || $i->calc_type === 'bilateral';
        $sisi = $bilateral ? self::SISI_KAKI : [''];
        $desimal = PresisiNilai::desimal($i->unit);

        $sesi = [];
        $nilai = [];
        $alasan = [];
        foreach ($data as $d) {
            if (! in_array($d->side, $sisi, true)) {
                continue;
            }
            $sesi[$d->sesi_id] ??= ['id' => (int) $d->sesi_id, 'tanggal' => Carbon::parse($d->test_date), 'label' => $d->label, 'perkiraan' => $d->perkiraan];
            $nilai[$d->side][$d->sesi_id] = $d->value === null ? null : (float) $d->value;
            if ($d->value === null) {
                $kode = json_decode((string) $d->extra, true)['alasan'] ?? null;
                $alasan[$d->side][$d->sesi_id] = $kode;
            }
        }
        $sesi = array_values($sesi);

        $seri = [];
        foreach ($sisi as $k) {
            $seri[$k] = array_map(function (array $s) use ($k, $nilai, $alasan): array {
                $v = $nilai[$k][$s['id']] ?? null;

                return [
                    'sesi' => $s,
                    'nilai' => $v,
                    'ada_baris' => array_key_exists($s['id'], $nilai[$k] ?? []),
                    'alasan' => $v === null ? ($alasan[$k][$s['id']] ?? null) : null,
                ];
            }, $sesi);
        }

        return [
            'id' => (int) $i->item_id,
            'nama' => $i->name,
            'biomotor' => $i->biomotor,
            'satuan' => $i->unit,
            'aktif' => (bool) $i->is_active,
            'tinggi_baik' => $tinggiBaik,
            'bilateral' => $bilateral,
            'sisi' => $sisi,
            'desimal' => $desimal,
            'sesi' => $sesi,
            'seri' => $seri,
            'target' => $target,
            'terakhir' => array_map(fn (array $s) => $this->terakhir($s, $target, $tinggiBaik), $seri),
        ];
    }
}
