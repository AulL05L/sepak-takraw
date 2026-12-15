<?php

namespace App\Support\Pemulihan;

use App\Models\ReadinessEntry;
use App\Models\Setting;
use App\Models\TrainingSession;
use App\Support\Load\LoadCalculator;
use App\Support\Periodisasi\Kalender;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Menyusun sinyal pemulihan untuk banyak atlet dan banyak hari sekaligus,
 * dengan jumlah query tetap (dua belas) berapa pun jumlah atlet atau harinya.
 *
 * Satu pemanggilan memuat:
 * - entri readiness pada [awal - jendela baseline, akhir] beserta jawabannya,
 *   untuk entri hari yang dinilai sekaligus baseline nadi istirahat;
 * - beban harian pada [awal - 27, akhir], untuk monotony 7 hari dan ACWR 28 hari;
 * - tanggal sesi tertua tiap atlet, untuk aturan "riwayat kurang dari 28 hari"
 *   yang sama dengan LoadCalculator::acwr();
 * - berat badan dari antropometri, untuk takaran nutrisi per kg;
 * - cabor atlet, fase periodisasi, dan pertandingan cabornya (Kalender), untuk
 *   saran modalitas yang mengikuti fase;
 * - rekan aktif satu cabor, untuk pembanding "beban 7 hari dibanding rata-rata
 *   tim". Pembanding ini dihitung DI SINI, selalu terhadap rekan satu cabor,
 *   supaya saran seorang atlet sama di semua layar dan tidak bergantung pada
 *   cabor yang sedang dipilih di sidebar.
 *
 * Baseline nadi mengikuti aturan ReadinessScorer::baselineUkuran(): jendela
 * [D - N, D - 1], baris kosong dibuang, dan minimal entri dari Setting.
 */
final class SinyalPemulihan
{
    /** @var array<int, array<string, ReadinessEntry>> */
    private array $entri = [];

    /** @var array<int, array<string, int>> */
    private array $beban = [];

    /** @var array<int, ?string> */
    private array $sesiTertua = [];

    /** @var array<int, array<string, float>> berat badan per atlet per tanggal tes, tertua dulu */
    private array $berat = [];

    /** @var array<int, string> cabor per atlet */
    private array $cabor = [];

    private ?Kalender $kalender = null;

    /** @var array<string, list<int>> atlet aktif per cabor, pembanding beban tim */
    private array $rekan = [];

    /** @var array<int, array<string, true>> hari atlet hadir di sesi latihan kekuatan */
    private array $kekuatan = [];

    private int $jendela;

    /** @var array<string, float> ambang pemulihan yang ditetapkan pelatih */
    private array $ambang = [];

    private int $minimal;

    /**
     * @param  list<int>  $idAtlet
     */
    public function __construct(private array $idAtlet, private CarbonInterface $awal, private CarbonInterface $akhir)
    {
        $this->jendela = (int) Setting::get('readiness.baseline_window_days', 28);
        $this->minimal = (int) Setting::get('readiness.baseline_min_entries', 14);
        foreach (array_keys(ArahPemulihan::KUNCI_AMBANG) as $k) {
            $this->ambang[$k] = ArahPemulihan::ambang($k);
        }

        if ($idAtlet === []) {
            return;
        }

        ReadinessEntry::query()
            ->with('answers.question')
            ->whereIn('athlete_id', $idAtlet)
            ->whereDate('entry_date', '>=', $awal->copy()->subDays($this->jendela)->toDateString())
            ->whereDate('entry_date', '<=', $akhir->toDateString())
            ->get()
            ->each(function (ReadinessEntry $e): void {
                $this->entri[$e->athlete_id][$e->entry_date->toDateString()] = $e;
            });

        // Cabor atlet dan rekan aktif satu cabornya; beban rekan ikut dimuat dalam query yang sama.
        $this->cabor = DB::table('athletes')->whereIn('id', $idAtlet)->pluck('sport', 'id')->all();
        DB::table('athletes')->whereIn('sport', array_values(array_unique($this->cabor)))->where('is_active', true)
            ->get(['id', 'sport'])
            ->each(function ($r): void {
                $this->rekan[$r->sport][] = (int) $r->id;
            });
        $semua = array_values(array_unique(array_merge($idAtlet, ...array_values($this->rekan ?: [[]]))));

        $this->beban = LoadCalculator::dailyLoadsForMany($semua, $awal->copy()->subDays(27), $akhir);

        $this->sesiTertua = DB::table('session_participations as p')
            ->join('training_sessions as s', 's.id', '=', 'p.training_session_id')
            ->whereIn('p.athlete_id', $idAtlet)
            ->groupBy('p.athlete_id')
            ->selectRaw('p.athlete_id, min(s.session_date) as tertua')
            ->pluck('tertua', 'athlete_id')
            ->map(fn ($t) => $t === null ? null : substr((string) $t, 0, 10))
            ->all();

        // Berat badan untuk takaran nutrisi: antropometri pada sesi tes sampai hari terakhir.
        DB::table('anthropometrics as m')
            ->join('test_sessions as t', 't.id', '=', 'm.test_session_id')
            ->whereIn('m.athlete_id', $idAtlet)
            ->whereDate('t.test_date', '<=', $akhir->toDateString())
            ->orderBy('t.test_date')
            ->orderBy('t.id')
            ->get(['m.athlete_id', 'm.weight_kg', 't.test_date'])
            ->each(function ($b): void {
                $this->berat[(int) $b->athlete_id][substr((string) $b->test_date, 0, 10)] = (float) $b->weight_kg;
            });

        // Hari latihan kekuatan: ice bath ditahan setelahnya di fase membangun.
        DB::table('session_participations as p')
            ->join('training_sessions as s', 's.id', '=', 'p.training_session_id')
            ->whereIn('p.athlete_id', $idAtlet)
            ->where('p.attendance', 'hadir')
            ->whereIn('s.label', TrainingSession::JENIS_KEKUATAN)
            ->whereDate('s.session_date', '>=', $awal->toDateString())
            ->whereDate('s.session_date', '<=', $akhir->toDateString())
            ->get(['p.athlete_id', 's.session_date'])
            ->each(function ($r): void {
                $this->kekuatan[(int) $r->athlete_id][substr((string) $r->session_date, 0, 10)] = true;
            });

        // Fase periodisasi dan pertandingan cabor tiap atlet, untuk saran modalitas.
        $this->kalender = new Kalender(array_values($this->cabor), $awal, $akhir);
    }

    /** Berat badan terakhir yang diukur sampai hari itu, atau null. */
    public function beratPada(int $idAtlet, CarbonInterface $hari): ?float
    {
        $hasil = null;
        foreach ($this->berat[$idAtlet] ?? [] as $tanggal => $kg) {
            if ($tanggal > $hari->toDateString()) {
                break;
            }
            $hasil = $kg;
        }

        return $hasil;
    }

    public function entri(int $idAtlet, CarbonInterface $hari): ?ReadinessEntry
    {
        return $this->entri[$idAtlet][$hari->toDateString()] ?? null;
    }

    /**
     * Sinyal satu atlet pada satu hari; null bila atlet itu tidak mengisi hari itu.
     *
     * @return array<string, mixed>|null
     */
    public function untuk(int $idAtlet, CarbonInterface $hari): ?array
    {
        $e = $this->entri($idAtlet, $hari);
        if ($e === null) {
            return null;
        }

        $jawaban = $e->answers->map(function ($a): array {
            $q = $a->question;

            return [
                'tema' => ArahPemulihan::tema($q->text),
                'teks' => $q->text,
                'nilai' => (int) $a->value,
                'maks' => (int) $q->scale_max,
                'jarak' => $q->normalise((int) $a->value) - (int) $q->scale_min,
            ];
        })->values()->all();

        $nadi = $this->baselineNadi($idAtlet, $hari);

        // Beban: tujuh hari terakhir untuk monotony, 28 hari untuk ACWR.
        $deret = [];
        for ($i = 27; $i >= 0; $i--) {
            $deret[] = $this->beban[$idAtlet][$hari->copy()->subDays($i)->toDateString()] ?? 0;
        }
        $tujuh = array_slice($deret, -7);
        $tertua = $this->sesiTertua[$idAtlet] ?? null;
        $riwayatCukup = $tertua !== null && $tertua <= $hari->copy()->subDays(27)->toDateString();

        return [
            'status' => $e->status,
            'statusTanpaKeluhan' => $e->status_tanpa_keluhan,
            'jawaban' => $jawaban,
            'keluhan' => (bool) $e->complaint,
            'catatanKeluhan' => filled($e->complaint_note),
            'rhr' => $e->rhr_bpm,
            'rhrBiasa' => $nadi['mean'],
            'rhrSd' => $nadi['sd'],
            'tidurMenit' => $e->sleep_minutes,
            'monotony' => LoadCalculator::monotony($tujuh),
            'acwr' => $riwayatCukup ? LoadCalculator::acwrDariDeret($deret) : null,
            'bebanVsTim' => $this->bebanVsTim($idAtlet, $hari),
            'ambang' => $this->ambang,
            'latihanKekuatan' => isset($this->kekuatan[$idAtlet][$hari->toDateString()]),
            'beratKg' => $this->beratPada($idAtlet, $hari),
            'fase' => $this->kalender?->fasePada($this->cabor[$idAtlet] ?? null, $hari),
            'hariKePertandingan' => $this->kalender?->hariKePertandingan($this->cabor[$idAtlet] ?? null, $hari),
        ];
    }

    /**
     * Arah pemulihan satu atlet pada satu hari, atau null bila tidak mengisi.
     *
     * @return array<string, mixed>|null
     */
    public function arah(int $idAtlet, CarbonInterface $hari, bool $denganKeluhan): ?array
    {
        $s = $this->untuk($idAtlet, $hari);

        return $s === null ? null : ArahPemulihan::dari($s, $denganKeluhan);
    }

    /**
     * Beban 7 hari atlet dibanding rata-rata rekan aktif satu cabornya, dalam
     * persen. Null bila rata-ratanya nol.
     */
    public function bebanVsTim(int $idAtlet, CarbonInterface $hari): ?float
    {
        $tujuh = function (int $id) use ($hari): int {
            $n = 0;
            for ($i = 0; $i < 7; $i++) {
                $n += $this->beban[$id][$hari->copy()->subDays($i)->toDateString()] ?? 0;
            }

            return $n;
        };
        $rekan = $this->rekan[$this->cabor[$idAtlet] ?? ''] ?? [];
        if ($rekan === []) {
            return null;
        }
        $rata = array_sum(array_map($tujuh, $rekan)) / count($rekan);

        return $rata > 0 ? ($tujuh($idAtlet) - $rata) / $rata * 100 : null;
    }

    /** @return array{mean: ?float, sd: ?float} */
    private function baselineNadi(int $idAtlet, CarbonInterface $hari): array
    {
        $dari = $hari->copy()->subDays($this->jendela)->toDateString();
        $sampai = $hari->copy()->subDay()->toDateString();

        $nilai = [];
        foreach ($this->entri[$idAtlet] ?? [] as $tanggal => $e) {
            if ($tanggal >= $dari && $tanggal <= $sampai && $e->rhr_bpm !== null) {
                $nilai[] = (float) $e->rhr_bpm;
            }
        }

        $n = count($nilai);
        if ($n === 0 || $n < $this->minimal) {
            return ['mean' => null, 'sd' => null];
        }

        $mean = array_sum($nilai) / $n;
        $varians = array_sum(array_map(fn ($v) => ($v - $mean) ** 2, $nilai)) / $n;

        return ['mean' => $mean, 'sd' => sqrt($varians)];
    }
}
