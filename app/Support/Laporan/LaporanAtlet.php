<?php

namespace App\Support\Laporan;

use App\Actions\Readiness\RecordReadinessEntry;
use App\Enums\Attendance;
use App\Enums\CalcType;
use App\Enums\ReadinessStatus;
use App\Models\Athlete;
use App\Models\ReadinessEntry;
use App\Models\TestItem;
use App\Models\TestResult;
use App\Models\TestSession;
use App\Support\Benchmark\DasborHasilTes;
use App\Support\Benchmark\Persentase;
use App\Support\Load\LoadCalculator;
use App\Support\Pemulihan\ArahPemulihan;
use App\Support\Pemulihan\SinyalPemulihan;
use App\Support\Readiness\ReadinessScorer;
use App\Support\Tests\Bmi;
use App\Support\Tests\SesiTes;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Isi laporan satu atlet (cetak/PDF dan Excel), sesuai rancangan tesis:
 * identitas, IMT, kesiapan, beban, arah pemulihan, hasil tes per komponen
 * biomotor, 1RM, dan arah tindak lanjut.
 *
 * Semua angka diambil dari perhitungan yang sama dengan layar aplikasi
 * (DasborHasilTes, SinyalPemulihan, LoadCalculator, Bmi), jadi laporan tidak
 * pernah berselisih dengan layar.
 *
 * Privasi (D-1): pembaca tanpa hak melihat keluhan menerima status tanpa
 * keluhan dan arah pemulihan tanpa saran keluhan.
 */
final class LaporanAtlet
{
    private const HARI_KESIAPAN = 14;

    /** Tes yang ditampilkan berdampingan; lebih dari ini kolomnya tidak muat di kertas A4 dan HP. */
    private const RIWAYAT_TES = 4;

    /** @return array<string, mixed> */
    public static function buat(Athlete $atlet, bool $bolehKeluhan): array
    {
        $hariIni = RecordReadinessEntry::hariIni();

        $laporan = [
            'atlet' => $atlet,
            'tanggal' => $hariIni,
            'identitas' => self::identitas($atlet, $hariIni),
            'kesiapan' => self::kesiapan($atlet, $hariIni, $bolehKeluhan),
            'beban' => self::beban($atlet, $hariIni),
            'pemulihan' => self::pemulihan($atlet, $hariIni, $bolehKeluhan),
            'antropometri' => self::antropometri($atlet),
            'tes' => self::tes($atlet),
        ];
        $laporan['tindakLanjut'] = self::tindakLanjut($laporan);

        return $laporan;
    }

    /**
     * Tindak lanjut disusun dari isi laporan yang sudah jadi, supaya setiap
     * kalimatnya punya angka yang terlihat di halaman yang sama.
     *
     * @param  array<string, mixed>  $l
     * @return list<string>
     */
    public static function tindakLanjut(array $l): array
    {
        $hasil = [];

        if ($l['pemulihan']['arah'] !== null) {
            $hasil[] = 'Arah pemulihan ('.$l['pemulihan']['tanggal']->translatedFormat('j F').'): '.$l['pemulihan']['arah']['label'].'. '
                .($l['pemulihan']['arah']['saran'][0]['judul'] ?? 'Tidak ada saran khusus').'.';
        }

        if ($l['tes'] !== null) {
            $komponen = collect($l['tes']['dasbor']['komponen']);
            $merah = $komponen->where('warna', 'merah')->pluck('nama')->all();
            $kuning = $komponen->where('warna', 'kuning')->pluck('nama')->all();
            if ($merah !== []) {
                $hasil[] = 'Prioritaskan latihan '.implode(', ', $merah).': masih di bawah 75% dari target.';
            }
            if ($kuning !== []) {
                $hasil[] = 'Tingkatkan '.implode(', ', $kuning).': 75 sampai 90% dari target.';
            }
            $turun = $l['tes']['dasbor']['ringkas']['arah']['memburuk'];
            if ($turun > 0) {
                $hasil[] = $turun.' hasil tes menurun dibanding tes sebelumnya; evaluasi program pada item tersebut.';
            }
        }

        $acwr = $l['beban']['acwr'];
        if ($acwr !== null && $acwr > 1.5) {
            $hasil[] = 'Beban naik cepat ('.number_format($acwr, 2, ',', '.').' kali rata-rata 4 minggu): cek kondisi atlet dan naikkan beban secara bertahap.';
        }

        $imt = $l['antropometri']['terakhir'];
        if ($imt !== null && $imt['kategori'] !== 'NORMAL') {
            $hasil[] = 'IMT '.number_format($imt['bmi'], 1, ',', '.').' ('.mb_strtolower($imt['kategori']).'): pantau berat badan dan asupan gizi.';
        }

        if ($l['kesiapan']['terisi'] < self::HARI_KESIAPAN * 0.7) {
            $hasil[] = 'Isian kesiapan baru '.$l['kesiapan']['terisi'].' dari '.self::HARI_KESIAPAN.' hari: ingatkan atlet untuk mengisi setiap pagi.';
        }

        return $hasil === [] ? ['Kondisi dan hasil tes sesuai harapan. Lanjutkan program yang berjalan.'] : $hasil;
    }

    /** @return array<string, mixed> */
    private static function identitas(Athlete $a, CarbonInterface $hari): array
    {
        return [
            'kode' => $a->code,
            'nama' => $a->label,
            'gender' => ['L' => 'Putra', 'P' => 'Putri'][$a->gender] ?? 'Belum diisi',
            'posisi' => $a->position ? ucfirst($a->position) : 'Belum diisi',
            'usia' => $a->ageOn($hari),
            'tinggi' => $a->height_cm,
            'status' => $a->is_active ? 'Aktif' : 'Nonaktif',
        ];
    }

    /** @return array<string, mixed> */
    private static function kesiapan(Athlete $a, CarbonInterface $hari, bool $bolehKeluhan): array
    {
        $awal = $hari->copy()->subDays(self::HARI_KESIAPAN - 1);
        $entri = ReadinessEntry::query()
            ->where('athlete_id', $a->id)
            ->whereDate('entry_date', '>=', $awal->toDateString())
            ->whereDate('entry_date', '<=', $hari->toDateString())
            ->orderBy('entry_date')
            ->get();

        $hitung = ['merah' => 0, 'kuning' => 0, 'hijau' => 0, 'belum_ada_baseline' => 0];
        $hari14 = [];
        foreach ($entri as $e) {
            $status = $bolehKeluhan ? $e->status : $e->status_tanpa_keluhan;
            $hitung[$status->value]++;
            $hari14[$e->entry_date->toDateString()] = [
                'status' => $status,
                'skor' => (float) $e->score,
                'nadi' => $e->rhr_bpm,
                'tidur' => $e->sleep_minutes === null ? null : $e->sleep_minutes / 60,
                // Keluhan hanya untuk pembaca yang berhak (D-1).
                'keluhan' => $bolehKeluhan && $e->complaint ? ($e->complaint_note ?: 'Melapor keluhan fisik') : null,
            ];
        }

        $deret = [];
        for ($i = self::HARI_KESIAPAN - 1; $i >= 0; $i--) {
            $t = $hari->copy()->subDays($i);
            $deret[] = ['tanggal' => $t] + ($hari14[$t->toDateString()] ?? ['status' => null, 'skor' => null, 'nadi' => null, 'tidur' => null, 'keluhan' => null]);
        }

        // Kebiasaan nadi istirahat atlet (baseline) dan SWC, sama dengan arah pemulihan.
        $nadi = ReadinessScorer::baselineUkuran($a, 'rhr_bpm', $hari);

        return [
            'terisi' => $entri->count(),
            'hari' => self::HARI_KESIAPAN,
            'rata' => $entri->isEmpty() ? null : round((float) $entri->avg('score'), 2),
            'hitung' => $hitung,
            'deret' => $deret,
            'nadiBiasa' => $nadi['mean'],
            'nadiSwc' => $nadi['mean'] === null ? null : max(ArahPemulihan::ambang('SWC_FAKTOR') * $nadi['sd'], ArahPemulihan::ambang('NADI_MINIMAL')),
            'bolehKeluhan' => $bolehKeluhan,
            'keluhan' => array_values(array_filter($deret, fn ($h) => $h['keluhan'] !== null)),
        ];
    }

    /** @return array<string, mixed> */
    private static function beban(Athlete $a, CarbonInterface $hari): array
    {
        $empatBelas = LoadCalculator::dailyLoads($a, $hari->copy()->subDays(self::HARI_KESIAPAN - 1), $hari);
        $tujuh = array_slice($empatBelas, -7, 7, true);

        // RPE yang diisi atlet pada sesi yang ia hadiri, 14 hari terakhir.
        $rpe = DB::table('session_participations as p')
            ->join('training_sessions as s', 's.id', '=', 'p.training_session_id')
            ->where('p.athlete_id', $a->id)
            ->where('p.attendance', Attendance::Hadir->value)
            ->whereNotNull('p.rpe')
            ->whereDate('s.session_date', '>=', $hari->copy()->subDays(self::HARI_KESIAPAN - 1)->toDateString())
            ->whereDate('s.session_date', '<=', $hari->toDateString())
            ->pluck('p.rpe');

        return [
            'total' => array_sum($tujuh),
            'harian' => $tujuh,
            'harian14' => $empatBelas,
            'rpeRata' => $rpe->isEmpty() ? null : (float) $rpe->avg(),
            'sesi' => $rpe->count(),
            'monotony' => LoadCalculator::monotony($tujuh),
            'strain' => LoadCalculator::strain($tujuh),
            'acwr' => LoadCalculator::acwr($a, $hari),
        ];
    }

    /**
     * Arah pemulihan hari ini; bila hari ini belum mengisi, dari isian
     * terakhir dalam tujuh hari, dengan tanggalnya ditulis jelas.
     *
     * @return array{arah: ?array<string, mixed>, tanggal: ?CarbonInterface}
     */
    private static function pemulihan(Athlete $a, CarbonInterface $hari, bool $bolehKeluhan): array
    {
        $sinyal = new SinyalPemulihan([$a->id], $hari->copy()->subDays(6), $hari);
        for ($i = 0; $i < 7; $i++) {
            $t = $hari->copy()->subDays($i);
            $arah = $sinyal->arah($a->id, $t, $bolehKeluhan);
            if ($arah !== null) {
                return ['arah' => $arah, 'tanggal' => $t];
            }
        }

        return ['arah' => null, 'tanggal' => null];
    }

    /** @return array{terakhir: ?array<string, mixed>, baris: list<array<string, mixed>>} */
    private static function antropometri(Athlete $a): array
    {
        $baris = DB::table('anthropometrics as a')
            ->join('test_sessions as s', 's.id', '=', 'a.test_session_id')
            ->where('a.athlete_id', $a->id)
            ->orderBy('s.test_date')
            ->orderBy('s.id')
            ->get(['a.height_cm', 'a.weight_kg', 'a.bmi', 's.label', 's.test_date'])
            ->each(SesiTes::rapikan(...))
            ->map(fn (object $b) => [
                'label' => $b->label,
                'perkiraan' => $b->perkiraan,
                'tanggal' => Carbon::parse($b->test_date),
                'tinggi' => (int) $b->height_cm,
                'berat' => (float) $b->weight_kg,
                'bmi' => (float) $b->bmi,
                'kategori' => Bmi::category((float) $b->bmi),
            ])
            ->all();

        return ['terakhir' => $baris === [] ? null : $baris[count($baris) - 1], 'baris' => $baris];
    }

    /**
     * Hasil sesi tes terakhir yang diikuti atlet, lewat DasborHasilTes (sama
     * dengan dasbor hasil tes di aplikasi).
     *
     * @return array{sesi: TestSession, dasbor: array<string, mixed>}|null
     */
    private static function tes(Athlete $a): ?array
    {
        $sesiId = DB::table('test_results as r')
            ->join('test_sessions as s', 's.id', '=', 'r.test_session_id')
            ->where('r.athlete_id', $a->id)
            ->where('s.sport', $a->sport)
            ->whereNotNull('r.value')
            ->orderByDesc('s.test_date')
            ->orderByDesc('s.id')
            ->value('s.id');
        $pilih = request()->integer('sesi');
        if ($pilih > 0 && TestSession::query()->whereKey($pilih)->where('sport', $a->sport)->exists()) {
            $sesiId = $pilih;
        }

        if ($sesiId === null) {
            return null;
        }

        $sesi = TestSession::query()->findOrFail($sesiId);
        $baris = TestResult::query()
            ->where('test_session_id', $sesi->id)
            ->where('athlete_id', $a->id)
            ->get()
            ->keyBy(fn (TestResult $r) => $r->test_item_id.'|'.$r->side);

        $butir = TestItem::query()->active()->untukAtlet($a)->get();

        // Peringkat di skuad aktif SECABOR pada sesi yang sama, dari rata-rata persen target.
        $skuad = Athlete::query()->where('is_active', true)->where('sport', $a->sport)->get();
        $rata = collect(LaporanTim::persenSesi($skuad, $sesi->id, $a->sport)['perAtlet'])
            ->map(fn ($p) => $p['rata'])->filter(fn ($p) => $p !== null)->sortDesc();
        $urutan = array_search($a->id, $rata->keys()->all(), true);

        // Tes turunan: RAST (daya tiap sprint) dan bleep (level, balikan, VO2max).
        $turunan = [];
        foreach ($butir as $i) {
            $r = $baris->get($i->id.'|');
            if ($r === null || $r->value === null) {
                continue;
            }
            if ($i->calc_type === CalcType::Rast) {
                $turunan['rast'] = ['nama' => $i->name, 'rata' => (float) $r->value, 'extra' => $r->extra ?? []];
            } elseif ($i->calc_type === CalcType::Bleep) {
                $turunan['bleep'] = ['nama' => $i->name, 'vo2' => (float) $r->value,
                    'level' => $r->inputs['level'] ?? null, 'balikan' => $r->inputs['shuttle'] ?? null];
            }
        }

        return [
            'sesi' => $sesi,
            'dasbor' => DasborHasilTes::buat($sesi, $a, $butir, $baris),
            'peringkat' => $urutan === false ? null : $urutan + 1,
            'jumlahPeringkat' => $rata->count(),
            'turunan' => $turunan,
            'riwayat' => self::riwayat($a, $sesi, $butir),
        ];
    }

    /**
     * Hasil atlet ini pada beberapa tes terakhir sampai sesi yang dibuka,
     * urut dari yang lama. Tes sesudah sesi itu tidak ikut, supaya laporan
     * lama tetap sama isinya.
     *
     * @param  Collection<int, TestItem>  $butir
     * @return array{sesi: list<array{id: int, nama: string}>, nilai: array<string, array<int, array<string, mixed>>>, rast: list<array<string, mixed>>, bleep: list<array<string, mixed>>}
     */
    private static function riwayat(Athlete $a, TestSession $sesi, Collection $butir): array
    {
        $tanggal = $sesi->test_date->toDateString();
        $daftar = TestSession::query()
            ->where('sport', $a->sport)
            ->where(fn ($q) => $q->whereDate('test_date', '<', $tanggal)
                ->orWhere(fn ($q) => $q->whereDate('test_date', $tanggal)->where('id', '<=', $sesi->id)))
            ->whereIn('id', TestResult::query()->select('test_session_id')->where('athlete_id', $a->id)->whereNotNull('value'))
            ->orderByDesc('test_date')->orderByDesc('id')
            ->limit(self::RIWAYAT_TES)
            ->get()->reverse()->values();

        $hasil = TestResult::query()->where('athlete_id', $a->id)->whereNotNull('value')
            ->whereIn('test_session_id', $daftar->modelKeys())->get()->groupBy('test_session_id');
        $item = $butir->keyBy('id');

        $riwayat = ['sesi' => [], 'nilai' => [], 'rast' => [], 'bleep' => []];
        foreach ($daftar as $s) {
            $nama = SesiTes::sebut($s);
            $riwayat['sesi'][] = ['id' => $s->id, 'nama' => $nama];
            foreach ($hasil->get($s->id, []) as $r) {
                $i = $item->get($r->test_item_id);
                if ($i === null) {
                    continue;
                }
                $nilai = (float) $r->value;
                $persen = Persentase::banding($nilai, Persentase::benchmark($i, $a->gender), (bool) $i->higher_is_better);
                $riwayat['nilai'][$i->id.'|'.$r->side][$s->id] = [
                    'nilai' => $nilai,
                    'persen' => $persen,
                    'warna' => $persen === null ? null : Persentase::warna($persen),
                ];
                if ($i->calc_type === CalcType::Rast && count($r->extra['powers'] ?? []) >= 2) {
                    $riwayat['rast'][] = ['nama' => $nama, 'daya' => array_map(floatval(...), array_values($r->extra['powers']))];
                } elseif ($i->calc_type === CalcType::Bleep) {
                    $riwayat['bleep'][] = ['nama' => $nama, 'vo2' => $nilai];
                }
            }
        }

        return $riwayat;
    }

    /** Label status untuk laporan; null = belum mengisi. */
    public static function labelStatus(?ReadinessStatus $s): string
    {
        return $s?->label() ?? 'Belum mengisi';
    }
}
