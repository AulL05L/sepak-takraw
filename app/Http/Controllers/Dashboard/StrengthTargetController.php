<?php

namespace App\Http\Controllers\Dashboard;

use App\Enums\CalcType;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\TestItem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Target 1RM (kg) per gerakan, putra dan putri, diisi pelatih fisik.
 *
 * Disimpan di target_l / target_p milik test_items, kolom yang sama dengan
 * target item tes lain. Akibatnya %Performance 1RM otomatis ikut di Ringkasan
 * tim dan laporan Google Sheets, dengan aturan persen yang sama.
 *
 * Hanya item Epley (1RM) yang bisa diubah dari sini: target item tes lain
 * berasal dari Excel klien dan tidak boleh tersentuh formulir ini.
 */
class StrengthTargetController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        // Peran yang sama dengan yang boleh membuat sesi tes: pelatih fisik.
        abort_unless($request->user()->role->managesAthletes(), 403);

        $data = $request->validate([
            'target' => ['required', 'array'],
            'target.*.l' => ['nullable', 'numeric', 'min:1', 'max:999'],
            'target.*.p' => ['nullable', 'numeric', 'min:1', 'max:999'],
        ], [
            'target.*.*.numeric' => 'Target harus berupa angka kg.',
            'target.*.*.min' => 'Target minimal 1 kg.',
            'target.*.*.max' => 'Target maksimal 999 kg.',
        ]);

        $item = TestItem::query()
            ->where('calc_type', CalcType::Epley)
            ->whereIn('id', array_map('intval', array_keys($data['target'])))
            ->get();

        $berubah = [];
        foreach ($item as $i) {
            // Item umum (tanpa cabor): selama sakelar kunci cabor mati, diubah
            // seperti sebelumnya oleh pelatih fisik; bila nyala, hanya Pengelola.
            // Item bercabor oleh yang boleh mengakses cabornya. Item lain dilewati.
            $bolehUmum = $request->user()->role->mengelolaSistem() || ! config('app.kunci_cabor_pelatih');
            if ($i->sport === null ? ! $bolehUmum : ! $request->user()->bolehAksesCabor($i->sport)) {
                continue;
            }
            $baru = $data['target'][$i->id] ?? [];
            $l = isset($baru['l']) && $baru['l'] !== '' ? round((float) $baru['l'], 2) : null;
            $p = isset($baru['p']) && $baru['p'] !== '' ? round((float) $baru['p'], 2) : null;

            if ($l !== ($i->target_l === null ? null : (float) $i->target_l) || $p !== ($i->target_p === null ? null : (float) $i->target_p)) {
                $berubah[$i->name] = ['l' => $l, 'p' => $p];
                $i->forceFill(['target_l' => $l, 'target_p' => $p])->save();
            }
        }

        if ($berubah !== []) {
            AuditLog::record($request->user(), 'kekuatan.target_diubah', null, $berubah);
        }

        return redirect(route('dasbor.kekuatan').'#atur-target')
            ->with('status', $berubah === [] ? 'Tidak ada target yang berubah.' : 'Target 1RM disimpan ('.count($berubah).' gerakan).');
    }
}
