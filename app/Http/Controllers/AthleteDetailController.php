<?php

namespace App\Http\Controllers;

use App\Actions\Readiness\RecordReadinessEntry;
use App\Enums\ReadinessStatus;
use App\Models\Athlete;
use App\Models\ReadinessEntry;
use App\Models\ReadinessQuestion;
use App\Models\Setting;
use App\Support\Biomotor\Sparkline;
use App\Support\Load\LoadCalculator;
use App\Support\Readiness\ReadinessScorer;
use App\Support\Tests\PresisiNilai;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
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
 * readiness, beban 7 hari (2), ACWR (3), dan hasil tes bergabung dengan item dan
 * sesinya (1).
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

        $hariIni = RecordReadinessEntry::hariIni();
        $pengguna = request()->user();
        $bolehKeluhan = $pengguna->can('viewComplaints', [ReadinessEntry::class, $athlete]);

        $beban = LoadCalculator::dailyLoads($athlete, $hariIni->copy()->subDays(self::HARI_BEBAN - 1), $hariIni);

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
            'kartu' => $this->hasilTes($athlete),
            'ambangBerujukan' => (bool) Setting::get('readiness.ambang_berujukan', false),
        ]);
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
     * Satu kartu per item yang pernah diuji atlet ini (K-18: satu item satu
     * grafik). Nilai kosong (kalkulator mengembalikan null) adalah celah,
     * bukan nol. Item bilateral membawa dua seri, kanan dan kiri, tidak dirata-rata.
     *
     * @return list<array<string, mixed>>
     */
    private function hasilTes(Athlete $athlete): array
    {
        $baris = DB::table('test_results as r')
            ->join('test_sessions as s', 's.id', '=', 'r.test_session_id')
            ->join('test_items as i', 'i.id', '=', 'r.test_item_id')
            ->where('r.athlete_id', $athlete->id)
            ->orderByDesc('i.is_active')
            ->orderBy('i.order')
            ->orderBy('s.test_date')
            ->orderBy('s.id')
            ->get([
                'i.id as item_id', 'i.name', 'i.biomotor', 'i.unit', 'i.higher_is_better',
                'i.is_bilateral', 'i.calc_type', 'i.is_active',
                'r.side', 'r.value', 'r.extra', 's.id as sesi_id', 's.test_date', 's.label',
            ]);

        $kartu = [];
        foreach ($baris->groupBy('item_id') as $data) {
            $kartu[] = $this->kartu($data->all());
        }

        return $kartu;
    }

    /**
     * @param  list<object>  $data  baris satu item, urut menurut sesi
     * @return array<string, mixed>
     */
    private function kartu(array $data): array
    {
        $i = $data[0];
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
            $sesi[$d->sesi_id] ??= ['id' => (int) $d->sesi_id, 'tanggal' => Carbon::parse($d->test_date), 'label' => $d->label];
            $nilai[$d->side][$d->sesi_id] = $d->value === null ? null : (float) $d->value;
            if ($d->value === null) {
                $kode = json_decode((string) $d->extra, true)['alasan'] ?? null;
                $alasan[$d->side][$d->sesi_id] = $kode;
            }
        }
        $sesi = array_values($sesi);

        // Skala satu item, dipakai bersama kanan dan kiri supaya selisihnya terbaca.
        $nyata = [];
        foreach ($nilai as $perSesi) {
            foreach ($perSesi as $v) {
                if ($v !== null) {
                    $nyata[] = $v;
                }
            }
        }
        $min = $nyata === [] ? 0.0 : min($nyata);
        $maks = $nyata === [] ? 0.0 : max($nyata);

        $seri = [];
        $ruas = [];
        foreach ($sisi as $k) {
            $seri[$k] = [];

            foreach ($sesi as $n => $s) {
                $v = $nilai[$k][$s['id']] ?? null;
                $x = Sparkline::x($n, count($sesi));
                $ada = array_key_exists($s['id'], $nilai[$k] ?? []);

                $seri[$k][] = $v === null
                    ? ['sesi' => $s, 'nilai' => null, 'x' => $x, 'y' => null, 'ada_baris' => $ada, 'alasan' => $alasan[$k][$s['id']] ?? null]
                    : ['sesi' => $s, 'nilai' => $v, 'x' => $x, 'y' => Sparkline::y(Sparkline::baik($v, $min, $maks, $tinggiBaik)), 'ada_baris' => true, 'alasan' => null];
            }

            $ruas[$k] = Sparkline::ruas($seri[$k]);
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
            'ruas' => $ruas,
        ];
    }
}
