<?php

namespace App\Support\Benchmark;

use App\Http\Controllers\Dashboard\BiomotorController;
use App\Models\Athlete;
use App\Models\TestItem;
use App\Models\TestResult;
use App\Models\TestSession;
use App\Support\Tests\SesiTes;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Data dasbor visual hasil tes satu atlet pada satu sesi, untuk pembaca yang
 * hanya membaca (atlet sendiri dan pelatih teknik). Pelatih fisik tetap
 * mendapat formulir isian.
 *
 * Semua persen memakai Persentase: persen terhadap target gender atlet, dan
 * persen yang lebih besar selalu berarti lebih baik. Perubahan dibandingkan
 * dengan nilai atlet yang sama pada sesi tes sebelumnya yang punya nilai untuk
 * item dan sisi itu; di bawah AMBANG_STABIL persen dianggap tetap, sama dengan
 * layar Biomotor.
 */
final class DasborHasilTes
{
    /** Skala batang: 120% target memenuhi batang, jadi garis 100% tidak di ujung. */
    public const SKALA_MAKS = 120.0;

    private const SISI = ['kanan' => 'Kanan', 'kiri' => 'Kiri'];

    /**
     * @param  Collection<int, TestItem>  $butir  item aktif, urut
     * @param  Collection<string, TestResult>  $baris  hasil sesi ini, kunci "item|sisi"
     * @return array<string, mixed>
     */
    public static function buat(TestSession $sesi, Athlete $atlet, Collection $butir, Collection $baris): array
    {
        $sebelum = self::nilaiSebelumnya($sesi, $atlet);

        $item = [];
        foreach ($butir as $i) {
            $sisiItem = $i->isBilateral() ? self::SISI : ['' => null];
            $target = Persentase::benchmark($i, $atlet->gender);
            $sisi = [];
            foreach ($sisiItem as $kunci => $label) {
                $r = $baris->get($i->id.'|'.$kunci);
                $nilai = $r?->value === null ? null : (float) $r->value;
                $lama = $sebelum[$i->id.'|'.$kunci] ?? null;
                $persen = Persentase::banding($nilai, $target, (bool) $i->higher_is_better);
                $ubah = $lama === null ? null : Perubahan::persen($lama['nilai'], $nilai);

                $sisi[] = [
                    'label' => $label,
                    'nilai' => $nilai,
                    'persen' => $persen,
                    'warna' => $persen === null ? null : Persentase::warna($persen),
                    'lebar' => $persen === null ? 0 : min($persen, self::SKALA_MAKS) / self::SKALA_MAKS * 100,
                    'sebelum' => $lama['nilai'] ?? null,
                    'sesiSebelum' => $lama['label'] ?? null,
                    'arah' => $ubah === null ? null
                        : (abs($ubah) < BiomotorController::AMBANG_STABIL ? 'tetap' : Perubahan::arah($ubah, (bool) $i->higher_is_better)),
                ];
            }

            $persenSisi = array_values(array_filter(array_column($sisi, 'persen'), fn ($p) => $p !== null));
            $persen = $persenSisi === [] ? null : array_sum($persenSisi) / count($persenSisi);

            $item[] = [
                'id' => $i->id,
                'nama' => $i->name,
                'satuan' => $i->unit,
                'kelompok' => $i->biomotor,
                'tinggiBaik' => (bool) $i->higher_is_better,
                'target' => $target,
                'persen' => $persen,
                'warna' => $persen === null ? null : Persentase::warna($persen),
                'sisi' => $sisi,
                'diisi' => count(array_filter(array_column($sisi, 'nilai'), fn ($v) => $v !== null)) > 0,
                'extra' => $i->isBilateral() ? null : $baris->get($i->id.'|')?->extra,
            ];
        }

        return [
            'item' => $item,
            'ringkas' => self::ringkas($item),
            'komponen' => self::komponen($item),
            'skala' => self::SKALA_MAKS,
        ];
    }

    /**
     * Nilai terakhir atlet ini sebelum sesi ini, per item dan sisi.
     *
     * @return array<string, array{nilai: float, label: string}>
     */
    private static function nilaiSebelumnya(TestSession $sesi, Athlete $atlet): array
    {
        $baris = DB::table('test_results as r')
            ->join('test_sessions as s', 's.id', '=', 'r.test_session_id')
            ->where('r.athlete_id', $atlet->id)
            ->whereNotNull('r.value')
            ->where(fn ($q) => $q->whereDate('s.test_date', '<', $sesi->test_date->toDateString())
                ->orWhere(fn ($q) => $q->whereDate('s.test_date', $sesi->test_date->toDateString())->where('s.id', '<', $sesi->id)))
            ->orderByDesc('s.test_date')
            ->orderByDesc('s.id')
            ->get(['r.test_item_id', 'r.side', 'r.value', 's.label'])
            ->each(SesiTes::rapikan(...));

        $hasil = [];
        foreach ($baris as $b) {
            $hasil[$b->test_item_id.'|'.$b->side] ??= ['nilai' => (float) $b->value, 'label' => $b->label];
        }

        return $hasil;
    }

    /**
     * @param  list<array<string, mixed>>  $item
     * @return array<string, mixed>
     */
    private static function ringkas(array $item): array
    {
        $persen = array_values(array_filter(array_column($item, 'persen'), fn ($p) => $p !== null));
        $warna = ['hijau' => 0, 'kuning' => 0, 'merah' => 0];
        foreach ($item as $i) {
            if ($i['warna'] !== null) {
                $warna[$i['warna']]++;
            }
        }

        $arah = ['membaik' => 0, 'tetap' => 0, 'memburuk' => 0];
        foreach ($item as $i) {
            foreach ($i['sisi'] as $s) {
                if ($s['arah'] !== null) {
                    $arah[$s['arah']]++;
                }
            }
        }

        $rata = $persen === [] ? null : array_sum($persen) / count($persen);

        return [
            'rata' => $rata,
            'warnaRata' => $rata === null ? null : Persentase::warna($rata),
            'warna' => $warna,
            'arah' => $arah,
            'diisi' => count(array_filter($item, fn ($i) => $i['diisi'])),
            'jumlah' => count($item),
        ];
    }

    /**
     * Rata-rata persen per komponen fisik (kelompok biomotor), urut seperti daftar item.
     *
     * @param  list<array<string, mixed>>  $item
     * @return list<array<string, mixed>>
     */
    private static function komponen(array $item): array
    {
        $per = [];
        foreach ($item as $i) {
            if ($i['persen'] !== null) {
                $per[$i['kelompok']][] = $i['persen'];
            }
        }

        $hasil = [];
        foreach ($per as $nama => $p) {
            $rata = array_sum($p) / count($p);
            $hasil[] = [
                'nama' => $nama,
                'persen' => $rata,
                'warna' => Persentase::warna($rata),
                'lebar' => min($rata, self::SKALA_MAKS) / self::SKALA_MAKS * 100,
                'jumlah' => count($p),
            ];
        }

        return $hasil;
    }
}
