<?php

namespace App\Http\Controllers;

use App\Actions\Readiness\RecordReadinessEntry;
use App\Http\Requests\StoreReadinessRequest;
use App\Models\ReadinessEntry;
use App\Models\ReadinessQuestionnaire;
use App\Models\Setting;
use Illuminate\Contracts\View\View;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;

class ReadinessController extends Controller
{
    public function create(): View
    {
        $this->authorize('create', ReadinessEntry::class);

        $athleteId = auth()->user()->athlete_id;

        $entriHariIni = ReadinessEntry::query()
            ->where('athlete_id', $athleteId)
            ->whereDate('entry_date', RecordReadinessEntry::hariIni()->toDateString())
            ->first();

        return view('readiness.form', [
            'kuesioner' => ReadinessQuestionnaire::active()?->load('questions'),
            'entriHariIni' => $entriHariIni,
            'tanggal' => RecordReadinessEntry::hariIni(),
            // K-14: penanda tampil selama ambang warna belum punya rujukan.
            'ambangBerujukan' => (bool) Setting::get('readiness.ambang_berujukan', false),
        ]);
    }

    public function store(StoreReadinessRequest $request, RecordReadinessEntry $aksi): RedirectResponse
    {
        $this->authorize('create', ReadinessEntry::class);

        $kuesioner = $request->questionnaire();

        if ($kuesioner === null) {
            return back()->withErrors([
                'questionnaire' => 'Belum ada kuesioner aktif. Hubungi pelatih fisik.',
            ]);
        }

        $athlete = $request->user()->athlete;

        if (RecordReadinessEntry::sudahAdaHariIni($athlete)) {
            return $this->tolakDuplikat();
        }

        $input = $request->validated();

        try {
            $aksi->handle(
                $athlete,
                $kuesioner,
                $input['answers'],
                $request->boolean('complaint'),
                $input['complaint_note'] ?? null,
                $request->user(),
                // Layar meminta jam karena itu yang dipikirkan orang; basis data
                // menyimpan menit supaya 7,5 jam tidak dibulatkan jadi 7 atau 8.
                isset($input['rhr_bpm']) ? (int) $input['rhr_bpm'] : null,
                isset($input['sleep_hours']) ? (int) round(((float) $input['sleep_hours']) * 60) : null,
            );
        } catch (UniqueConstraintViolationException) {
            // Dua permintaan bersamaan lolos pemeriksaan di atas; kunci unik yang menolak.
            return $this->tolakDuplikat();
        }

        return redirect('/readiness')->with('status', 'Readiness hari ini tersimpan.');
    }

    private function tolakDuplikat(): RedirectResponse
    {
        return back()->withErrors([
            'entry_date' => 'Kamu sudah mengisi readiness hari ini. Satu atlet hanya punya satu entri per hari.',
        ]);
    }
}
