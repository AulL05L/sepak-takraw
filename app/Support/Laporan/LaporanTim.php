<?php

namespace App\Support\Laporan;

use App\Actions\Readiness\RecordReadinessEntry;
use App\Enums\Attendance;
use App\Models\Athlete;
use App\Models\ReadinessEntry;
use App\Models\TestItem;
use App\Models\TestSession;
use App\Models\User;
use App\Support\Benchmark\Persentase;
use App\Support\Cabor\Cabor;
use App\Support\Load\LoadCalculator;
use App\Support\Pemulihan\SinyalPemulihan;
use App\Support\Tests\Bmi;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Isi laporan tim: satu baris per atlet aktif, plus ringkasan skuad dan
 * matriks hasil tes terakhir. Jumlah query tetap, berapa pun jumlah atletnya.
 *
 * Privasi (D-1): status dan arah pemulihan mengikuti hak pembaca atas keluhan,
 * per atlet, sama seperti layar Hari ini.
 */
final class LaporanTim
{
    /** @return array<string, mixed> */
    public static function buat(User $pembaca): array
    {
        $hariIni = RecordReadinessEntry::hariIni();
        $atlet = Cabor::terapkan(Athlete::query())->where('is_active', true)->orderBy('code')->get();
        $id = $atlet->modelKeys();

        $entri = ReadinessEntry::query()
            ->whereIn('athlete_id', $id)
            ->whereDate('entry_date', '>=', $hariIni->copy()->subDays(13)->toDateString())
            ->whereDate('entry_date', '<=', $hariIni->toDateString())
            ->get()
            ->groupBy('athlete_id');

        $beban = LoadCalculator::dailyLoadsForMany($id, $hariIni->copy()->subDays(6), $hariIni);
        $total = array_map('array_sum', $beban);
        $rataBeban = $total === [] ? 0 : array_sum($total) / count($total);
        $pemulihan = new SinyalPemulihan($id, $hariIni, $hariIni);

        $imt = DB::table('anthropometrics as a')
            ->join('test_sessions as s', 's.id', '=', 'a.test_session_id')
            ->whereIn('a.athlete_id', $id)
            ->orderBy('s.test_date')->orderBy('s.id')
            ->get(['a.athlete_id', 'a.bmi', 'a.height_cm', 'a.weight_kg'])
            ->keyBy('athlete_id');

        $tes = self::tes($atlet);

        // RPE rata-rata 7 hari per atlet (sesi yang dihadiri dan sudah diberi RPE).
        $rpe = DB::table('session_participations as p')
            ->join('training_sessions as s', 's.id', '=', 'p.training_session_id')
            ->whereIn('p.athlete_id', $id)
            ->where('p.attendance', Attendance::Hadir->value)
            ->whereNotNull('p.rpe')
            ->whereDate('s.session_date', '>=', $hariIni->copy()->subDays(6)->toDateString())
            ->whereDate('s.session_date', '<=', $hariIni->toDateString())
            ->groupBy('p.athlete_id')
            ->selectRaw('p.athlete_id, avg(p.rpe) as rata')
            ->pluck('rata', 'athlete_id');

        $tanggal14 = [];
        for ($i = 13; $i >= 0; $i--) {
            $tanggal14[] = $hariIni->copy()->subDays($i);
        }

        // Komponen biomotor (tanpa Strength) dan gerakan 1RM, untuk matriks visual.
        $komponen = [];
        $gerakan = [];
        foreach ($tes['item'] as $i) {
            if ($i->biomotor === 'Strength') {
                foreach ($i->isBilateral() ? ['kanan' => ' ka', 'kiri' => ' ki'] : ['' => ''] as $sisi => $akhiran) {
                    $gerakan[$i->id.'|'.$sisi] = trim(str_replace('1RM', '', $i->name)).$akhiran;
                }
            } else {
                $komponen[$i->biomotor][] = $i->id;
            }
        }
        $kg = $tes['sesi'] === null ? collect() : DB::table('test_results')
            ->where('test_session_id', $tes['sesi']->id)
            ->whereIn('test_item_id', array_map(fn ($k) => (int) explode('|', $k)[0], array_keys($gerakan)))
            ->whereNotNull('value')
            ->get(['athlete_id', 'test_item_id', 'side', 'value'])
            ->groupBy('athlete_id');

        $baris = [];
        foreach ($atlet as $a) {
            $bolehKeluhan = $pembaca->can('viewComplaints', [ReadinessEntry::class, $a]);
            $semua = $entri->get($a->id, collect())->keyBy(fn ($e) => $e->entry_date->toDateString());
            $miliknya = $semua->filter(fn ($e) => $e->entry_date->gte($hariIni->copy()->subDays(6)->startOfDay()));
            $hari = $miliknya->first(fn ($e) => $e->entry_date->isSameDay($hariIni));
            $status = $hari === null ? null : ($bolehKeluhan ? $hari->status : $hari->status_tanpa_keluhan);
            $bmi = isset($imt[$a->id]) ? (float) $imt[$a->id]->bmi : null;

            $baris[] = [
                'id' => $a->id,
                'kode' => $a->code,
                'nama' => $a->label,
                'posisi' => $a->position ? ucfirst($a->position) : '–',
                'gender' => ['L' => 'Putra', 'P' => 'Putri'][$a->gender] ?? '–',
                'status' => $status,
                'skor7' => $miliknya->isEmpty() ? null : round((float) $miliknya->avg('score'), 2),
                'terisi7' => $miliknya->count(),
                'beban' => $total[$a->id] ?? 0,
                'arah' => $pemulihan->arah($a->id, $hariIni, $bolehKeluhan),
                'persen' => $tes['perAtlet'][$a->id]['rata'] ?? null,
                'merah' => $tes['perAtlet'][$a->id]['merah'] ?? null,
                'bmi' => $bmi,
                'kategoriBmi' => $bmi === null ? null : Bmi::category($bmi),
                'hari14' => array_map(function ($t) use ($semua, $bolehKeluhan) {
                    $e = $semua->get($t->toDateString());

                    return $e === null ? null : ($bolehKeluhan ? $e->status : $e->status_tanpa_keluhan)->value;
                }, $tanggal14),
                'terisi14' => $semua->count(),
                'rpe7' => isset($rpe[$a->id]) ? (float) $rpe[$a->id] : null,
                // Keluhan hanya dihitung untuk pembaca yang berhak (D-1).
                'keluhan14' => $bolehKeluhan ? $semua->where('complaint', true)->count() : null,
                'tinggi' => isset($imt[$a->id]) ? (int) $imt[$a->id]->height_cm : $a->height_cm,
                'berat' => isset($imt[$a->id]) ? (float) $imt[$a->id]->weight_kg : null,
                'komponen' => array_map(function (array $idItem) use ($tes, $a) {
                    $p = array_values(array_filter(array_map(fn ($i) => $tes['nilai'][$a->id][$i] ?? null, $idItem), fn ($x) => $x !== null));

                    return $p === [] ? null : array_sum($p) / count($p);
                }, $komponen),
                'rm' => collect($kg->get($a->id, []))->mapWithKeys(fn ($r) => [$r->test_item_id.'|'.$r->side => (float) $r->value])->all(),
            ];
        }

        $persen = array_values(array_filter(array_column($baris, 'persen'), fn ($p) => $p !== null));

        $rataKomponen = [];
        foreach (array_keys($komponen) as $k) {
            $p = array_values(array_filter(array_map(fn ($b) => $b['komponen'][$k], $baris), fn ($x) => $x !== null));
            $rataKomponen[$k] = $p === [] ? null : array_sum($p) / count($p);
        }
        $sebaran = [];
        foreach (array_keys($komponen) as $k) {
            $sebaran[$k] = ['hijau' => 0, 'kuning' => 0, 'merah' => 0];
            foreach ($baris as $b) {
                if ($b['komponen'][$k] !== null) {
                    $sebaran[$k][Persentase::warna($b['komponen'][$k])]++;
                }
            }
        }
        $maksRm = [];
        foreach (array_keys($gerakan) as $g) {
            $maksRm[$g] = max([0, ...array_map(fn ($b) => $b['rm'][$g] ?? 0, $baris)]);
        }

        return [
            'tanggal' => $hariIni,
            'baris' => $baris,
            'tes' => $tes,
            'tanggal14' => $tanggal14,
            'komponen' => array_keys($komponen),
            'rataKomponen' => $rataKomponen,
            'sebaran' => $sebaran,
            'perubahan' => self::perubahan($atlet, $tes, $komponen),
            // Hanya cabor tanpa satu target pun; sesi tanpa persen (misalnya hanya 1RM) bukan berarti tanpa target.
            'mentah' => collect($tes['item'])->every(fn (TestItem $i) => $i->target_l === null && $i->target_p === null) ? HasilMentah::buat($atlet, $tes['item'], $tes['sesi']?->id, self::sesiSebelum($atlet, $tes['sesi'])?->id) : null,
            'gerakan' => $gerakan,
            'maksRm' => $maksRm,
            'ringkas' => [
                'aktif' => count($baris),
                'mengisi' => count(array_filter($baris, fn ($b) => $b['status'] !== null)),
                'merah' => count(array_filter($baris, fn ($b) => $b['status']?->value === 'merah')),
                'kuning' => count(array_filter($baris, fn ($b) => $b['status']?->value === 'kuning')),
                'pulihkan' => count(array_filter($baris, fn ($b) => ($b['arah']['arah'] ?? null) === 'pulihkan')),
                'kurangi' => count(array_filter($baris, fn ($b) => ($b['arah']['arah'] ?? null) === 'kurangi')),
                'rataPersen' => $persen === [] ? null : array_sum($persen) / count($persen),
                'rataBeban' => $rataBeban,
                'dikejar' => collect($baris)->filter(fn ($b) => $b['persen'] !== null)->sortBy('persen')->take(5)->values()->all(),
            ],
        ];
    }

    /**
     * Perubahan persen (poin) dibanding tes sebelumnya. Hanya pasangan atlet
     * dan item yang ada di KEDUA tes: rata-rata tim biasa ikut bergeser saat
     * pesertanya berbeda, padahal tidak ada atlet yang berubah.
     *
     * @param  Collection<int, Athlete>  $atlet
     * @param  array<string, mixed>  $tes
     * @param  array<string, list<int>>  $komponen
     * @return array{sesi: TestSession, komponen: array<string, float>, atlet: array<int, float>}|null
     */
    private static function perubahan($atlet, array $tes, array $komponen): ?array
    {
        $lalu = self::sesiSebelum($atlet, $tes['sesi']);
        if ($lalu === null) {
            return null;
        }

        $komponenItem = [];
        foreach ($komponen as $nama => $daftar) {
            $komponenItem += array_fill_keys($daftar, $nama);
        }
        $selisihKomponen = [];
        $selisihAtlet = [];
        foreach (self::persenSesi($atlet, $lalu->id)['nilai'] as $idAtlet => $perItem) {
            foreach ($perItem as $idItem => $lama) {
                $kini = $tes['nilai'][$idAtlet][$idItem] ?? null;
                if ($lama === null || $kini === null) {
                    continue;
                }
                $selisihAtlet[$idAtlet][] = $kini - $lama;
                if (isset($komponenItem[$idItem])) {
                    $selisihKomponen[$komponenItem[$idItem]][] = $kini - $lama;
                }
            }
        }
        $rata = fn (array $x): float => array_sum($x) / count($x);

        return $selisihAtlet === [] ? null : [
            'sesi' => $lalu,
            'komponen' => array_map($rata, $selisihKomponen),
            'atlet' => array_map($rata, $selisihAtlet),
        ];
    }

    /**
     * Sesi tes berhasil terakhir sebelum sesi ini.
     *
     * @param  Collection<int, Athlete>  $atlet
     */
    private static function sesiSebelum($atlet, ?TestSession $sesi): ?TestSession
    {
        if ($sesi === null) {
            return null;
        }
        $tanggal = $sesi->test_date->toDateString();

        return Cabor::terapkan(TestSession::query())
            ->where(fn ($q) => $q->whereDate('test_date', '<', $tanggal)
                ->orWhere(fn ($q) => $q->whereDate('test_date', $tanggal)->where('id', '<', $sesi->id)))
            ->whereIn('id', DB::table('test_results')->select('test_session_id')->whereNotNull('value')->whereIn('athlete_id', $atlet->modelKeys()))
            ->orderByDesc('test_date')->orderByDesc('id')
            ->first();
    }

    /**
     * Persen dari target per atlet per item pada sesi tes terakhir yang punya
     * hasil. Item kanan-kiri memakai rerata kedua sisinya.
     *
     * @param  Collection<int, Athlete>  $atlet
     * @return array{sesi: ?TestSession, item: list<TestItem>, nilai: array<int, array<int, ?float>>, perAtlet: array<int, array{rata: ?float, merah: int}>}
     */
    private static function tes($atlet): array
    {
        $kosong = ['sesi' => null, 'item' => [], 'nilai' => [], 'perAtlet' => []];
        $sesiId = Cabor::terapkan(DB::table('test_results')->whereNotNull('value')
            ->join('test_sessions as s', 's.id', '=', 'test_results.test_session_id'), 's.sport')
            ->orderByDesc('s.test_date')->orderByDesc('s.id')->value('s.id');
        // Pemilih sesi di laporan (?sesi=), supaya Tes 3 bisa dicetak untuk dibandingkan dengan Tes 5.
        $pilih = request()->integer('sesi');
        if ($pilih > 0 && Cabor::terapkan(TestSession::query())->whereKey($pilih)->exists()) {
            $sesiId = $pilih;
        }
        if ($sesiId === null) {
            return $kosong;
        }

        return ['sesi' => TestSession::query()->find($sesiId)] + self::persenSesi($atlet, (int) $sesiId);
    }

    /**
     * Persen dari target per atlet per item pada satu sesi tes, dan rata-rata
     * per atlet. Dipakai laporan tim dan peringkat di laporan atlet, supaya
     * keduanya tidak pernah berselisih.
     *
     * @param  Collection<int, Athlete>  $atlet
     * @return array{item: list<TestItem>, nilai: array<int, array<int, ?float>>, perAtlet: array<int, array{rata: ?float, merah: int}>}
     */
    public static function persenSesi($atlet, int $sesiId, ?string $cabor = null): array
    {
        // Laporan atlet menyebut cabor atletnya: cabor yang sedang dipilih di menu bisa berbeda.
        $item = TestItem::query()->active()->untukCabor($cabor ?? Cabor::aktif())->get();
        $hasil = DB::table('test_results')
            ->where('test_session_id', $sesiId)
            ->whereIn('athlete_id', $atlet->modelKeys())
            ->whereNotNull('value')
            ->get(['athlete_id', 'test_item_id', 'value']);

        $perSisi = [];
        foreach ($hasil as $h) {
            $perSisi[$h->athlete_id][$h->test_item_id][] = (float) $h->value;
        }

        $nilai = [];
        $perAtlet = [];
        foreach ($atlet as $a) {
            $daftar = [];
            foreach ($item as $i) {
                $sisi = $perSisi[$a->id][$i->id] ?? [];
                $target = Persentase::benchmark($i, $a->gender);
                $p = array_values(array_filter(array_map(fn ($v) => Persentase::banding($v, $target, (bool) $i->higher_is_better), $sisi), fn ($x) => $x !== null));
                $nilai[$a->id][$i->id] = $p === [] ? null : array_sum($p) / count($p);
                if ($nilai[$a->id][$i->id] !== null) {
                    $daftar[] = $nilai[$a->id][$i->id];
                }
            }
            $perAtlet[$a->id] = [
                'rata' => $daftar === [] ? null : array_sum($daftar) / count($daftar),
                'merah' => count(array_filter($daftar, fn ($p) => Persentase::warna($p) === 'merah')),
            ];
        }

        return ['item' => $item->all(), 'nilai' => $nilai, 'perAtlet' => $perAtlet];
    }
}
