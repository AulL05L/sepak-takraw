<?php

namespace App\Support\Laporan;

use App\Models\Athlete;
use App\Models\TestItem;
use App\Support\Benchmark\Perubahan;
use App\Support\Tests\PresisiNilai;
use Illuminate\Support\Facades\DB;

/**
 * Hasil tes apa adanya untuk cabor yang belum punya target: angka asli tiap
 * atlet, terbaik di tim ditandai, dan arah dibanding tes sebelumnya. Tanpa
 * target tidak ada persen maupun warna merah, kuning, hijau; keduanya akan
 * terbaca sebagai penilaian yang tidak pernah dibuat pelatihnya.
 */
final class HasilMentah
{
    /**
     * @param  iterable<Athlete>  $atlet
     * @param  iterable<TestItem>  $item
     * @return array{kolom: array<string, array{nama: string, satuan: string}>, baris: array<int, array<string, array{teks: string, arah: ?string, terbaik: bool}>>, membaik: int, menurun: int, dibandingkan: bool}|null
     */
    public static function buat(iterable $atlet, iterable $item, ?int $sesiId, ?int $sesiLaluId): ?array
    {
        $id = collect($atlet)->pluck('id')->all();
        $perItem = collect($item)->keyBy('id');
        if ($sesiId === null || $id === [] || $perItem->isEmpty()) {
            return null;
        }

        $nilai = [];
        foreach (DB::table('test_results')
            ->whereIn('test_session_id', array_filter([$sesiId, $sesiLaluId]))
            ->whereIn('athlete_id', $id)->whereIn('test_item_id', $perItem->keys())->whereNotNull('value')
            ->get(['athlete_id', 'test_session_id', 'test_item_id', 'side', 'value']) as $r) {
            $nilai[$r->test_session_id][$r->test_item_id.'|'.$r->side][$r->athlete_id] = (float) $r->value;
        }
        if (! isset($nilai[$sesiId])) {
            return null;
        }

        $hasil = ['kolom' => [], 'baris' => [], 'membaik' => 0, 'menurun' => 0, 'dibandingkan' => false];
        foreach ($perItem as $i) {
            foreach ($i->isBilateral() ? ['kanan', 'kiri'] : [''] as $sisi) {
                $kunci = $i->id.'|'.$sisi;
                $kini = $nilai[$sesiId][$kunci] ?? [];
                if ($kini === []) {
                    continue;
                }
                $hasil['kolom'][$kunci] = ['nama' => trim($i->name.' '.$sisi), 'satuan' => $i->unit];
                $terbaik = $i->higher_is_better ? max($kini) : min($kini);
                foreach ($kini as $idAtlet => $v) {
                    $persen = $sesiLaluId === null ? null : Perubahan::persen($nilai[$sesiLaluId][$kunci][$idAtlet] ?? null, $v);
                    $arah = $persen === null || abs($persen) < Perubahan::AMBANG ? null : Perubahan::arah($persen, $i->higher_is_better);
                    $hasil['dibandingkan'] = $hasil['dibandingkan'] || $persen !== null;
                    $hasil['membaik'] += $arah === 'membaik' ? 1 : 0;
                    $hasil['menurun'] += $arah === 'memburuk' ? 1 : 0;
                    $hasil['baris'][$idAtlet][$kunci] = [
                        'teks' => $i->unit === 'repetisi' ? (string) (int) $v : PresisiNilai::teks($v, $i->unit),
                        'arah' => $arah,
                        'terbaik' => count($kini) > 1 && $v === $terbaik,
                    ];
                }
            }
        }

        return $hasil;
    }
}
