<?php

namespace App\Http\Controllers;

use App\Actions\Readiness\RecordReadinessEntry;
use App\Http\Requests\StoreOnBehalfReadinessRequest;
use App\Models\Athlete;
use App\Models\AuditLog;
use App\Models\ReadinessEntry;
use App\Models\ReadinessQuestionnaire;
use App\Models\Setting;
use Illuminate\Contracts\View\View;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

/**
 * Pelatih fisik mengisi readiness untuk atlet yang tidak punya ponsel.
 * Perhitungannya sama dengan isian sendiri (RecordReadinessEntry); bedanya
 * entri mencatat siapa yang mengetik dan kejadiannya masuk audit log.
 */
class ReadinessOnBehalfController extends Controller
{
    public function create(Athlete $athlete): View
    {
        $this->authorize('createOnBehalf', [ReadinessEntry::class, $athlete]);

        $entriHariIni = ReadinessEntry::query()
            ->where('athlete_id', $athlete->id)
            ->whereDate('entry_date', RecordReadinessEntry::hariIni()->toDateString())
            ->first();

        return view('readiness.form', [
            'kuesioner' => ReadinessQuestionnaire::active()?->load('questions'),
            'entriHariIni' => $entriHariIni,
            'tanggal' => RecordReadinessEntry::hariIni(),
            'ambangBerujukan' => (bool) Setting::get('readiness.ambang_berujukan', false),
            'untukAtlet' => $athlete,
        ]);
    }

    public function store(
        StoreOnBehalfReadinessRequest $request,
        Athlete $athlete,
        RecordReadinessEntry $aksi,
    ): RedirectResponse {
        $this->authorize('createOnBehalf', [ReadinessEntry::class, $athlete]);

        $tujuan = "/readiness/atlet/{$athlete->id}";
        $kuesioner = $request->questionnaire();

        if ($kuesioner === null) {
            return back()->withErrors(['questionnaire' => 'Belum ada kuesioner aktif. Terbitkan kuesioner terlebih dahulu.']);
        }

        if (RecordReadinessEntry::sudahAdaHariIni($athlete)) {
            return $this->tolakDuplikat();
        }

        $input = $request->validated();

        try {
            DB::transaction(function () use ($aksi, $athlete, $kuesioner, $input, $request): void {
                $entri = $aksi->handle(
                    $athlete,
                    $kuesioner,
                    $input['answers'],
                    $request->boolean('complaint'),
                    $input['complaint_note'] ?? null,
                    $request->user(),
                    isset($input['rhr_bpm']) ? (int) $input['rhr_bpm'] : null,
                    isset($input['sleep_hours']) ? (int) round(((float) $input['sleep_hours']) * 60) : null,
                );

                // Jejak audit mencatat siapa mengisi untuk siapa, tidak pernah
                // isi keluhan: complaint dan complaint_note sengaja tidak ikut.
                AuditLog::record($request->user(), 'readiness.diisi_atas_nama', $entri, [
                    'athlete_id' => $athlete->id,
                    'questionnaire_id' => $kuesioner->id,
                    'entry_date' => $entri->entry_date->toDateString(),
                ]);
            });
        } catch (UniqueConstraintViolationException) {
            return $this->tolakDuplikat();
        }

        return redirect($tujuan)->with('status', 'Readiness atlet tersimpan.');
    }

    private function tolakDuplikat(): RedirectResponse
    {
        return back()->withErrors([
            'entry_date' => 'Atlet ini sudah punya isian kesiapan hari ini. Satu atlet hanya punya satu entri per hari.',
        ]);
    }
}
