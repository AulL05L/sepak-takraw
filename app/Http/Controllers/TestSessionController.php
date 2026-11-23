<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreTestSessionRequest;
use App\Models\Anthropometric;
use App\Models\Athlete;
use App\Models\AuditLog;
use App\Models\TestSession;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

/**
 * Sesi tes: satu kejadian pengukuran bagi skuad. Pelatih fisik membuat dan
 * mengubah, pelatih teknik membaca, atlet hanya melihat barisnya sendiri.
 */
class TestSessionController extends Controller
{
    public function index(): View
    {
        $this->authorize('viewAny', TestSession::class);

        return view('tes.index', [
            'sesi' => TestSession::query()
                ->withCount('anthropometrics')
                ->orderByDesc('test_date')
                ->orderByDesc('id')
                ->paginate(20),
        ]);
    }

    public function create(): View
    {
        $this->authorize('create', TestSession::class);

        return view('tes.create', [
            'sesi' => new TestSession,
            'tanggal' => now(config('app.timezone'))->toDateString(),
        ]);
    }

    public function store(StoreTestSessionRequest $request): RedirectResponse
    {
        $this->authorize('create', TestSession::class);

        $sesi = TestSession::create($request->validated());

        AuditLog::record($request->user(), 'tes.sesi_dibuat', $sesi, [
            'test_date' => $sesi->test_date->toDateString(),
        ]);

        return redirect("/tes/{$sesi->id}")->with('status', 'Sesi tes tersimpan.');
    }

    public function show(TestSession $tes): View
    {
        $this->authorize('view', $tes);

        $pengguna = auth()->user();

        $baris = $tes->anthropometrics()
            ->with('athlete:id,code')
            ->when($pengguna->role->isAtlet(), fn ($q) => $q->where('athlete_id', $pengguna->athlete_id))
            ->get()
            ->sortBy(fn (Anthropometric $b) => $b->athlete->code)
            ->values();

        // Atlet yang belum diukur pada sesi ini, untuk formulir pengisian.
        $belumDiukur = $pengguna->can('create', [Anthropometric::class, $tes])
            ? Athlete::query()
                ->where('is_active', true)
                ->whereNotIn('id', $tes->anthropometrics()->select('athlete_id'))
                ->orderBy('code')
                ->get(['id', 'code'])
            : collect();

        return view('tes.show', [
            'sesi' => $tes,
            'baris' => $baris,
            'belumDiukur' => $belumDiukur,
        ]);
    }

    public function edit(TestSession $tes): View
    {
        $this->authorize('update', $tes);

        return view('tes.edit', [
            'sesi' => $tes,
            'tanggal' => $tes->test_date->toDateString(),
        ]);
    }

    public function update(StoreTestSessionRequest $request, TestSession $tes): RedirectResponse
    {
        $this->authorize('update', $tes);

        $tes->update($request->validated());

        AuditLog::record($request->user(), 'tes.sesi_diubah', $tes, [
            'test_date' => $tes->test_date->toDateString(),
        ]);

        return redirect("/tes/{$tes->id}")->with('status', 'Sesi tes diperbarui.');
    }
}
