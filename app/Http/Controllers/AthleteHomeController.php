<?php

namespace App\Http\Controllers;

use App\Actions\Readiness\RecordReadinessEntry;
use App\Enums\Attendance;
use App\Models\ReadinessEntry;
use App\Models\SessionParticipation;
use App\Models\Setting;
use App\Support\Pemulihan\SinyalPemulihan;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Beranda atlet: tugas hari ini lebih dulu, data diri sesudahnya.
 *
 * Atlet membuka aplikasi untuk dua hal: mengisi kesiapan harian dan mengisi
 * RPE setelah latihan. Keduanya ditaruh di atas sebagai tugas yang jelas
 * selesai atau belum. Grafik lengkap tetap ada di profil.
 *
 * Hanya data milik atlet itu sendiri yang dibaca (CB-3); tidak ada angka
 * tentang atlet lain atau rerata skuad di layar ini.
 */
class AthleteHomeController extends Controller
{
    /** Jendela sesi latihan yang RPE-nya masih ditagih. */
    private const HARI_RPE = 14;

    public function __invoke(Request $request): View|RedirectResponse
    {
        $pengguna = $request->user();

        // Beranda ini hanya untuk akun atlet yang terhubung ke data atlet.
        if (! $pengguna->role->isAtlet() || $pengguna->athlete_id === null) {
            return redirect($pengguna->homePath());
        }

        $atlet = $pengguna->athlete;
        $hariIni = RecordReadinessEntry::hariIni();

        $entri = ReadinessEntry::query()
            ->where('athlete_id', $atlet->id)
            ->whereDate('entry_date', '>=', $hariIni->copy()->subDays(6)->toDateString())
            ->orderBy('entry_date')
            ->get()
            ->keyBy(fn (ReadinessEntry $e) => $e->entry_date->toDateString());

        $tujuhHari = [];
        for ($i = 6; $i >= 0; $i--) {
            $tgl = $hariIni->copy()->subDays($i);
            $e = $entri->get($tgl->toDateString());
            $tujuhHari[] = [
                'tanggal' => $tgl,
                // Atlet melihat status lengkap miliknya sendiri, termasuk karena keluhan yang ia laporkan.
                'status' => $e?->status,
                'skor' => $e?->score,
            ];
        }

        // Sesi yang ia hadiri tetapi RPE-nya belum diisi: itulah tugas kedua.
        $rpeTertunda = SessionParticipation::query()
            ->with('session:id,session_date,label,duration_minutes')
            ->where('athlete_id', $atlet->id)
            ->where('attendance', Attendance::Hadir->value)
            ->whereNull('rpe')
            ->whereHas('session', fn ($q) => $q->whereDate(
                'session_date', '>=', $hariIni->copy()->subDays(self::HARI_RPE - 1)->toDateString(),
            ))
            ->get()
            ->sortByDesc(fn (SessionParticipation $p) => $p->session->session_date)
            ->values();

        // Arah pemulihan hari ini, dari isian atlet itu sendiri (ia berhak atas keluhannya sendiri).
        $arah = $entri->has($hariIni->toDateString())
            ? (new SinyalPemulihan([$atlet->id], $hariIni, $hariIni))->arah($atlet->id, $hariIni, true)
            : null;

        return view('atlet.beranda', [
            'arah' => $arah,
            'atlet' => $atlet,
            'tanggal' => $hariIni,
            'hariIni' => $entri->get($hariIni->toDateString()),
            'tujuhHari' => $tujuhHari,
            'rpeTertunda' => $rpeTertunda,
            'hariRpe' => self::HARI_RPE,
            'ambangBerujukan' => (bool) Setting::get('readiness.ambang_berujukan', false),
        ]);
    }
}
