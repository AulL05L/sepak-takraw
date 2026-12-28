<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\RuleVersion;
use App\Models\Setting;
use App\Support\Pemulihan\ArahPemulihan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Ambang interpretasi (di layar: "Batas warna"). Sejak 20 Des 2026 hanya
 * pemegang pengaturan yang mengubahnya (User::bolehAturSistem). Nilai bawaan
 * berujukan literatur; tiap perubahan tercatat di audit log, dan perubahan
 * ambang kesiapan menaikkan versi aturan (snapshot di rule_versions) supaya
 * status lama tetap bisa dijelaskan. Isian lama tidak dihitung ulang.
 */
class AmbangController extends Controller
{
    /**
     * [kunci setting => [label, satuan, bawaan, min, maks, langkah, rujukan]]
     *
     * @return array<string, array<string, array{string, string, float, float, float, float, string}>>
     */
    public static function daftar(): array
    {
        return [
            'Kesiapan harian' => [
                'readiness.z_yellow' => ['Batas kuning (z-skor)', 'z', -1.0, -3, 0, 0.1, 'Hooper & Mackinnon, 1995'],
                'readiness.z_red' => ['Batas merah (z-skor)', 'z', -1.5, -4, 0, 0.1, 'Hooper & Mackinnon, 1995'],
                'readiness.baseline_window_days' => ['Data kebiasaan (baseline) dari', 'hari', 28, 14, 60, 1, 'Saw dkk., 2016'],
                'readiness.baseline_min_entries' => ['Isian minimal sebelum dinilai', 'isian', 14, 7, 28, 1, 'Saw dkk., 2016'],
            ],
            'Beban dan pemulihan' => [
                'pemulihan.acwr_tinggi' => ['Beban naik cepat (ACWR)', 'rasio', ArahPemulihan::ACWR_TINGGI, 1.1, 2.5, 0.1, 'Gabbett, 2016'],
                'pemulihan.monotony_tinggi' => ['Beban terlalu seragam (monotony)', 'rasio', ArahPemulihan::MONOTONY_TINGGI, 1.2, 4, 0.1, 'Foster, 1998'],
                'pemulihan.beban_tim_tinggi' => ['Beban 7 hari di atas rata-rata cabor', '%', ArahPemulihan::BEBAN_TIM_TINGGI, 10, 100, 1, 'Foster dkk., 2001'],
                'pemulihan.tidur_minimal_menit' => ['Tidur minimal', 'menit', ArahPemulihan::TIDUR_MINIMAL, 300, 600, 10, 'Fullagar dkk., 2015'],
                'pemulihan.swc_faktor' => ['Kenaikan nadi yang berarti (SWC)', '× SD', ArahPemulihan::SWC_FAKTOR, 0.2, 1, 0.1, 'Buchheit, 2014'],
                'pemulihan.nadi_minimal' => ['Kenaikan nadi minimal', 'bpm', ArahPemulihan::NADI_MINIMAL, 1, 10, 1, 'Plews dkk., 2013'],
            ],
        ];
    }

    public function show(Request $request): View
    {
        abort_unless($request->user()->bolehAturSistem(), 403);

        return view('pengaturan.ambang', [
            'kelompok' => self::daftar(),
            'disetujui' => (bool) Setting::get('readiness.ambang_berujukan', false),
            'disetujuiOleh' => Setting::get('ambang.disetujui_oleh'),
            'disetujuiPada' => Setting::get('ambang.disetujui_pada'),
            'versi' => RuleVersion::current()->version,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        abort_unless($request->user()->bolehAturSistem(), 403);

        $aturan = ['disetujui' => ['nullable', 'boolean']];
        $nama = [];
        foreach (self::daftar() as $butir) {
            foreach ($butir as $kunci => [$label, , , $min, $maks]) {
                $aturan['ambang.'.str_replace('.', '__', $kunci)] = ['required', 'numeric', "between:$min,$maks"];
                $nama['ambang.'.str_replace('.', '__', $kunci)] = mb_strtolower($label);
            }
        }
        $data = $request->validate($aturan, [], $nama);
        $baru = collect($data['ambang'])->mapWithKeys(fn ($v, $k) => [str_replace('__', '.', $k) => (float) $v])->all();

        if ($baru['readiness.z_red'] >= $baru['readiness.z_yellow']) {
            return back()->withInput()->withErrors(['ambang.readiness__z_red' => 'Batas merah harus lebih rendah dari batas kuning.']);
        }

        DB::transaction(function () use ($baru, $data, $request): void {
            $berubah = [];
            foreach ($baru as $kunci => $nilai) {
                $lama = self::nilai($kunci);
                if ((float) $lama !== $nilai) {
                    $berubah[$kunci] = ['dari' => $lama, 'ke' => $nilai];
                    Setting::put($kunci, in_array($kunci, ['readiness.baseline_window_days', 'readiness.baseline_min_entries'], true) ? (int) $nilai : $nilai);
                }
            }

            $setuju = (bool) ($data['disetujui'] ?? false);
            if ($setuju !== (bool) Setting::get('readiness.ambang_berujukan', false) || ($setuju && $berubah !== [])) {
                Setting::put('readiness.ambang_berujukan', $setuju);
                Setting::put('ambang.disetujui_oleh', $setuju ? $request->user()->name : null);
                Setting::put('ambang.disetujui_pada', $setuju ? now('Asia/Jakarta')->toDateString() : null);
                $berubah['disetujui'] = $setuju;
            }

            if (collect($berubah)->keys()->contains(fn ($k) => str_starts_with($k, 'readiness.'))) {
                $versi = RuleVersion::current()->version + 1;
                Setting::put('readiness.rule_version', $versi);
                RuleVersion::create([
                    'version' => $versi,
                    'settings' => Setting::query()->where('key', 'like', 'readiness.%')->orderBy('key')->pluck('value', 'key')->all(),
                    'note' => 'Diubah lewat layar Batas warna',
                    'created_by' => $request->user()->id,
                ]);
            }

            if ($berubah !== []) {
                AuditLog::record($request->user(), 'ambang.diubah', null, $berubah);
            }
        });

        return redirect()->route('ambang')->with('status', 'Batas tersimpan. Berlaku untuk isian berikutnya.');
    }

    public static function nilai(string $kunci): float
    {
        foreach (self::daftar() as $butir) {
            if (isset($butir[$kunci])) {
                return (float) Setting::get($kunci, $butir[$kunci][2]);
            }
        }

        return 0.0;
    }
}
