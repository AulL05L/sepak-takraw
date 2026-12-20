<?php

namespace App\Http\Controllers;

use App\Actions\Readiness\RecordReadinessEntry;
use App\Enums\KeputusanPelatih;
use App\Models\Athlete;
use App\Models\AuditLog;
use App\Models\RecoveryDecision;
use App\Support\Pemulihan\SinyalPemulihan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Pelatih fisik mencatat keputusannya atas arah pemulihan atlet hari ini.
 * Arah yang disimpan dihitung ulang di sini, bukan diambil dari formulir.
 */
class RecoveryDecisionController extends Controller
{
    public function store(Request $request, Athlete $athlete): RedirectResponse
    {
        abort_unless($request->user()->role->managesAthletes() && $request->user()->bolehAksesCabor($athlete->sport), 403);

        $data = $request->validate([
            'keputusan' => ['required', Rule::enum(KeputusanPelatih::class)],
            'catatan' => ['nullable', 'string', 'max:200'],
        ]);

        $hari = RecordReadinessEntry::hariIni();
        $arah = (new SinyalPemulihan([$athlete->id], $hari, $hari))->arah($athlete->id, $hari, true);
        if ($arah === null) {
            return back()->withErrors(['keputusan' => 'Atlet ini belum mengisi kesiapan hari ini, jadi belum ada arah pemulihan untuk diputuskan.']);
        }

        $baris = RecoveryDecision::query()->updateOrCreate(
            ['athlete_id' => $athlete->id, 'decided_for' => $hari->toDateString()],
            ['arah' => $arah['arah'], 'keputusan' => $data['keputusan'], 'catatan' => $data['catatan'] ?? null, 'user_id' => $request->user()->id],
        );
        AuditLog::record($request->user(), 'pemulihan.keputusan_dicatat', $baris, ['keputusan' => $data['keputusan'], 'arah' => $arah['arah']]);

        return back()->with('status', 'Keputusan untuk '.$athlete->label.' tersimpan.');
    }
}
