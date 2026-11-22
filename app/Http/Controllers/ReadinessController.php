<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreReadinessRequest;
use App\Models\ReadinessEntry;
use App\Models\ReadinessQuestionnaire;
use App\Models\RuleVersion;
use App\Models\Setting;
use App\Support\Readiness\ReadinessScorer;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

class ReadinessController extends Controller
{
    /**
     * Hari ini menurut WIB. Diturunkan dari now() dengan zona aplikasi, bukan
     * dari tanggal UTC, supaya isian jam 06.00 WIB tidak jatuh ke kemarin.
     */
    private function hariIni(): Carbon
    {
        return Carbon::now(config('app.timezone'))->startOfDay();
    }

    public function create(): View
    {
        $this->authorize('create', ReadinessEntry::class);

        $athleteId = auth()->user()->athlete_id;

        $entriHariIni = ReadinessEntry::query()
            ->where('athlete_id', $athleteId)
            ->whereDate('entry_date', $this->hariIni()->toDateString())
            ->first();

        return view('readiness.form', [
            'kuesioner' => ReadinessQuestionnaire::active()?->load('questions'),
            'entriHariIni' => $entriHariIni,
            'tanggal' => $this->hariIni(),
            // K-14: penanda tampil selama ambang warna belum punya rujukan.
            'ambangBerujukan' => (bool) Setting::get('readiness.ambang_berujukan', false),
        ]);
    }

    public function store(StoreReadinessRequest $request): RedirectResponse
    {
        $this->authorize('create', ReadinessEntry::class);

        $kuesioner = $request->questionnaire();

        if ($kuesioner === null) {
            return back()->withErrors([
                'questionnaire' => 'Belum ada kuesioner aktif. Hubungi pelatih fisik.',
            ]);
        }

        $athlete = $request->user()->athlete;
        $tanggal = $this->hariIni();

        $sudahAda = ReadinessEntry::query()
            ->where('athlete_id', $athlete->id)
            ->whereDate('entry_date', $tanggal->toDateString())
            ->exists();

        if ($sudahAda) {
            return $this->tolakDuplikat();
        }

        $input = $request->validated();

        // Pasangan [pertanyaan, jawaban mentah]; pembalikan arah dilakukan scorer.
        $jawaban = $kuesioner->questions->map(
            fn ($pertanyaan): array => [$pertanyaan, (int) $input['answers'][$pertanyaan->id]],
        );

        $keluhan = $request->boolean('complaint');
        $catatan = $keluhan ? trim((string) ($input['complaint_note'] ?? '')) : '';

        $skor = ReadinessScorer::score($jawaban);
        $baseline = ReadinessScorer::baseline($athlete, $kuesioner->id, $tanggal);
        $z = ReadinessScorer::zScore($skor, $baseline);
        $status = ReadinessScorer::statuses($z, $jawaban, $keluhan, $catatan !== '');

        try {
            DB::transaction(function () use ($request, $athlete, $kuesioner, $tanggal, $jawaban, $keluhan, $catatan, $skor, $baseline, $z, $status): void {
                $entri = ReadinessEntry::create([
                    'athlete_id' => $athlete->id,
                    'entry_date' => $tanggal->toDateString(),
                    'questionnaire_id' => $kuesioner->id,
                    'complaint' => $keluhan,
                    'complaint_note' => $catatan !== '' ? $catatan : null,
                    'score' => $skor,
                    'baseline_mean' => $baseline['mean'],
                    'baseline_sd' => $baseline['sd'],
                    'baseline_n' => $baseline['n'],
                    'z_score' => $z,
                    // D-1: dua status disimpan terpisah; pelatih teknik hanya melihat yang kedua.
                    'status' => $status['lengkap'],
                    'status_tanpa_keluhan' => $status['tanpa_keluhan'],
                    'rule_version' => RuleVersion::current()->version,
                    'filled_by_user_id' => $request->user()->id,
                    'filled_by_self' => true,
                ]);

                foreach ($jawaban as [$pertanyaan, $nilai]) {
                    $entri->answers()->create([
                        'question_id' => $pertanyaan->id,
                        'value' => $nilai,
                    ]);
                }
            });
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
