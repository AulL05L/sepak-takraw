<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\ProcessTiming;
use App\Models\Setting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Uji efektivitas website dibanding cara manual (catatan Dr. Bayu dan
 * Dr. Albert): rata-rata waktu proses yang tercatat sistem, dibandingkan
 * dengan waktu cara manual. Waktu manual masih CONTOH sampai diukur di PPLM,
 * dan bisa diubah pelatih fisik.
 */
class EfektivitasController extends Controller
{
    public function show(Request $request): View
    {
        abort_if($request->user()->role->isAtlet(), 403);

        $catatan = ProcessTiming::query()
            ->select('jenis', DB::raw('count(*) as n'), DB::raw('avg(durasi_detik) as rata'))
            ->groupBy('jenis')->get()->keyBy('jenis');

        $baris = [];
        foreach (ProcessTiming::JENIS as $k => [$nama, $per, $bawaan]) {
            $manual = (float) Setting::get("efektivitas.manual.$k", $bawaan);
            $web = $catatan->has($k) ? (float) $catatan[$k]->rata : null;
            $baris[$k] = [
                'nama' => $nama, 'per' => $per, 'n' => (int) ($catatan[$k]->n ?? 0),
                'web' => $web, 'manual' => $manual, 'diubah' => $manual !== (float) $bawaan,
                'hemat' => $web !== null && $manual > 0 ? 1 - $web / $manual : null,
            ];
        }

        return view('efektivitas', ['baris' => $baris, 'boleh' => $request->user()->role->managesAthletes()]);
    }

    public function update(Request $request): RedirectResponse
    {
        abort_unless($request->user()->role->managesAthletes(), 403);

        $data = $request->validate(['manual' => ['required', 'array'], 'manual.*' => ['required', 'numeric', 'between:1,36000']]);
        foreach (array_keys(ProcessTiming::JENIS) as $k) {
            if (isset($data['manual'][$k])) {
                Setting::put("efektivitas.manual.$k", (float) $data['manual'][$k] * 60);
            }
        }
        AuditLog::record($request->user(), 'efektivitas.manual_diubah', null, ['menit' => $data['manual']]);

        return redirect()->route('efektivitas')->with('status', 'Waktu cara manual tersimpan.');
    }
}
