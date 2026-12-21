<?php

namespace App\Http\Controllers;

use App\Enums\FasePeriodisasi;
use App\Models\Competition;
use App\Models\TrainingPhase;
use App\Support\Cabor\Cabor;
use App\Support\Periodisasi\RingkasanFase;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Illuminate\View\View;

/**
 * Kalender periodisasi per cabor: fase latihan dan hari pertandingan.
 * Fase menentukan pilihan modalitas pemulihan (ArahPemulihan::modalitas).
 */
class PeriodisasiController extends Controller
{
    public function index(): View
    {
        $this->authorize('viewAny', TrainingPhase::class);

        $cabor = match (true) {
            Cabor::tanpaAkses() => [],
            Cabor::aktif() === null => array_keys(Cabor::daftar()),
            default => [Cabor::aktif()],
        };

        $fase = TrainingPhase::query()->whereIn('sport', $cabor)->orderBy('start_date')->get()->groupBy('sport');
        $tanding = Competition::query()->whereIn('sport', $cabor)->orderBy('match_date')->get()->groupBy('sport');

        return view('periodisasi.index', [
            'cabor' => $cabor,
            'fase' => $fase,
            'tanding' => $tanding,
            'hariIni' => now('Asia/Jakarta')->startOfDay(),
        ]);
    }

    /** Dasbor satu fase: beban latihan dan kesiapan selama fase berjalan. */
    public function showFase(Request $request, TrainingPhase $fase): View
    {
        $this->authorize('viewRecord', [TrainingPhase::class, $fase]);

        return view('periodisasi.fase', RingkasanFase::buat($fase, $request->user(), CarbonImmutable::now('Asia/Jakarta')->startOfDay()));
    }

    public function storeFase(Request $request): RedirectResponse
    {
        $this->authorize('manage', TrainingPhase::class);
        $this->kunciCabor($request);

        $data = validator($request->all(), [
            'sport' => ['required', Rule::in(array_keys(Cabor::daftar()))],
            'phase' => ['required', Rule::enum(FasePeriodisasi::class)],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'notes' => ['nullable', 'string', 'max:200'],
        ], [
            'end_date.after_or_equal' => 'Tanggal selesai tidak boleh sebelum tanggal mulai.',
        ], [
            'sport' => 'cabor', 'phase' => 'fase', 'start_date' => 'tanggal mulai', 'end_date' => 'tanggal selesai',
        ])->after(function (Validator $v) use ($request): void {
            if ($v->errors()->isNotEmpty()) {
                return;
            }
            // Satu cabor hanya berada di satu fase pada satu hari.
            $bentrok = TrainingPhase::query()
                ->where('sport', $request->input('sport'))
                ->whereDate('start_date', '<=', $request->input('end_date'))
                ->whereDate('end_date', '>=', $request->input('start_date'))
                ->first();
            if ($bentrok !== null) {
                $v->errors()->add('start_date', sprintf(
                    'Rentang ini bertumpuk dengan fase %s (%s sampai %s).',
                    mb_strtolower($bentrok->phase->label()),
                    $bentrok->start_date->format('j/n/Y'),
                    $bentrok->end_date->format('j/n/Y'),
                ));
            }
        })->validateWithBag('fase');

        TrainingPhase::create($data);

        return redirect()->route('periodisasi.index')->with('status', 'Fase '.mb_strtolower(FasePeriodisasi::from($data['phase'])->label()).' ditambahkan.');
    }

    public function destroyFase(TrainingPhase $fase): RedirectResponse
    {
        $this->authorize('manageRecord', [TrainingPhase::class, $fase]);
        $fase->delete();

        return redirect()->route('periodisasi.index')->with('status', 'Fase dihapus.');
    }

    public function storePertandingan(Request $request): RedirectResponse
    {
        $this->authorize('manage', TrainingPhase::class);
        $this->kunciCabor($request);

        $data = validator($request->all(), [
            'sport' => ['required', Rule::in(array_keys(Cabor::daftar()))],
            'match_date' => ['required', 'date'],
            'name' => ['required', 'string', 'max:100'],
        ], [], ['sport' => 'cabor', 'match_date' => 'tanggal', 'name' => 'nama pertandingan'])
            ->validateWithBag('tanding');

        Competition::create($data);

        return redirect()->route('periodisasi.index')->with('status', 'Pertandingan ditambahkan.');
    }

    public function destroyPertandingan(Competition $pertandingan): RedirectResponse
    {
        $this->authorize('manageRecord', [TrainingPhase::class, $pertandingan]);
        $pertandingan->delete();

        return redirect()->route('periodisasi.index')->with('status', 'Pertandingan dihapus.');
    }

    /** Pelatih hanya menyusun kalender cabornya: isian cabor dari formulir diabaikan. */
    private function kunciCabor(Request $request): void
    {
        if (Cabor::terkunci()) {
            $request->merge(['sport' => Cabor::aktif()]);
        }
    }
}
