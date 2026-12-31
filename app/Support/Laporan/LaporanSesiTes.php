<?php

namespace App\Support\Laporan;

use App\Models\Athlete;
use App\Models\TestItem;
use App\Models\TestSession;
use App\Support\Benchmark\Persentase;
use App\Support\Cabor\Cabor;
use App\Support\Tests\SesiTes;
use Illuminate\Support\Facades\DB;

/**
 * Isi laporan satu sesi tes untuk Google Sheets: satu baris per atlet aktif,
 * nilai tiap item beserta %Performance-nya.
 *
 * %Performance memakai aturan yang SAMA dengan Ringkasan tim
 * (Persentase::banding), bukan rumus Excel apa adanya: untuk Sprint dan T Test
 * persennya target ÷ nilai, supaya atlet yang lebih cepat mendapat persen
 * lebih tinggi. Laporan dan layar tidak boleh berselisih atas atlet yang sama.
 *
 * Atlet ditulis dengan nama lengkap bila sudah diisi, atau kodenya bila belum.
 * Sel kosong berarti belum diuji, bukan nol.
 */
class LaporanSesiTes
{
    private const SISI_KAKI = ['kanan', 'kiri'];

    /**
     * Judul tab: cabor, label sesi, dan tanggalnya, tanpa karakter yang ditolak
     * Sheets. Cabor wajib ada: tab berjudul sama ditimpa, dan tiap cabor punya "Tes 1".
     */
    public static function judulTab(TestSession $sesi): string
    {
        $judul = Cabor::nama($sesi->sport).' · '.SesiTes::lengkap($sesi, 'Y-m-d');

        return mb_substr(trim(preg_replace('/[\[\]\*\?\/\\\\:]/', ' ', $judul)), 0, 95);
    }

    /**
     * @return list<list<string|int|float|null>>
     */
    public static function baris(TestSession $sesi): array
    {
        // Sesi tes milik satu cabor: item dan atlet cabor sesi, bukan cabor aktif
        // pembaca, supaya kiriman Sheets tidak pernah memuat atlet cabor lain.
        $item = TestItem::query()->where('is_active', true)->untukCabor($sesi->sport)->orderBy('order')->orderBy('id')->get();
        $atlet = Athlete::query()->where('is_active', true)->where('sport', $sesi->sport)->orderBy('code')->get();

        $nilai = [];
        foreach (DB::table('test_results')
            ->where('test_session_id', $sesi->id)
            ->whereIn('athlete_id', $atlet->modelKeys())
            ->whereNotNull('value')
            ->get(['athlete_id', 'test_item_id', 'side', 'value']) as $r) {
            $nilai[$r->athlete_id][$r->test_item_id][$r->side] = (float) $r->value;
        }

        $tubuh = DB::table('anthropometrics')
            ->where('test_session_id', $sesi->id)
            ->whereIn('athlete_id', $atlet->modelKeys())
            ->get(['athlete_id', 'height_cm', 'weight_kg', 'bmi'])
            ->keyBy('athlete_id');

        // Kolom: satu per nilai (item dua sisi = dua kolom), masing-masing diikuti kolom persennya.
        $kolom = [];
        foreach ($item as $i) {
            foreach ($i->isBilateral() ? self::SISI_KAKI : [''] as $sisi) {
                $kolom[] = ['item' => $i, 'sisi' => $sisi, 'nama' => $i->name.($sisi === '' ? '' : ' '.ucfirst($sisi))];
            }
        }

        $kepala = ['Kode', 'Posisi', 'Gender', 'Tinggi (cm)', 'Berat (kg)', 'BMI'];
        foreach ($kolom as $k) {
            $kepala[] = $k['nama'].' ('.$k['item']->unit.')';
            $kepala[] = '% '.$k['nama'];
        }
        $kepala[] = 'Rerata % performance';
        $kepala[] = 'Tes di bawah '.(int) Persentase::AMBANG_KUNING.'%';

        $hasil = [
            ['Laporan '.$sesi->label, $sesi->tanggal_perkiraan ? 'Tanggal tes belum pasti' : 'Tanggal tes: '.$sesi->test_date->format('d/m/Y'), 'Dikirim: '.now(config('app.timezone'))->format('d/m/Y H:i').' WIB'],
            ['%Performance = nilai ÷ target × 100; Sprint dan T Test: target ÷ nilai × 100 (lebih cepat = persen lebih tinggi). Kosong = belum diuji atau belum ada target.'],
            [],
            $kepala,
        ];

        foreach ($atlet as $a) {
            $t = $tubuh->get($a->id);
            $baris = [
                $a->label,
                $a->position ? ucfirst($a->position) : '',
                $a->gender ?? '',
                $t?->height_cm !== null ? (int) $t->height_cm : '',
                $t?->weight_kg !== null ? (float) $t->weight_kg : '',
                $t?->bmi !== null ? (float) $t->bmi : '',
            ];

            $persen = [];
            foreach ($kolom as $k) {
                $v = $nilai[$a->id][$k['item']->id][$k['sisi']] ?? null;
                $p = Persentase::banding($v, Persentase::benchmark($k['item'], $a->gender), $k['item']->higher_is_better);
                $baris[] = $v ?? '';
                $baris[] = $p === null ? '' : round($p, 1);
                if ($p !== null) {
                    $persen[] = $p;
                }
            }

            $baris[] = $persen === [] ? '' : round(array_sum($persen) / count($persen), 1);
            $baris[] = $persen === [] ? '' : count(array_filter($persen, fn ($p) => $p < Persentase::AMBANG_KUNING)).' dari '.count($persen);

            $hasil[] = $baris;
        }

        return $hasil;
    }
}
