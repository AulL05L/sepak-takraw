<?php

namespace App\Http\Controllers;

use App\Actions\Training\SaveTrainingSession;
use App\Enums\Attendance;
use App\Http\Requests\StoreTrainingSessionRequest;
use App\Http\Requests\UpdateOwnRpeRequest;
use App\Models\Athlete;
use App\Models\AuditLog;
use App\Models\SessionParticipation;
use App\Models\TrainingSession;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;

/**
 * Sesi latihan: pelatih fisik mencatat tanggal, durasi, jenis, lalu kehadiran
 * dan RPE seluruh skuad dalam satu pengiriman. Atlet hanya mengisi RPE barisnya
 * sendiri.
 */
class TrainingSessionController extends Controller
{
    public function index(): View
    {
        $this->authorize('viewAny', TrainingSession::class);

        $pengguna = auth()->user();

        $sesi = TrainingSession::query()
            ->withCount([
                'participations',
                'participations as hadir_count' => fn ($q) => $q->where('attendance', Attendance::Hadir->value),
            ])
            ->when(
                $pengguna->role->isAtlet(),
                fn ($q) => $q->whereHas('participations', fn ($p) => $p->where('athlete_id', $pengguna->athlete_id)),
            )
            ->orderByDesc('session_date')
            ->orderByDesc('id')
            ->paginate(20);

        return view('latihan.index', ['sesi' => $sesi]);
    }

    public function create(): View
    {
        $this->authorize('create', TrainingSession::class);

        return view('latihan.create', [
            'sesi' => new TrainingSession,
            'tanggal' => Carbon::now(config('app.timezone'))->toDateString(),
            'baris' => $this->barisIsian(null),
        ]);
    }

    public function store(StoreTrainingSessionRequest $request, SaveTrainingSession $aksi): RedirectResponse
    {
        $this->authorize('create', TrainingSession::class);

        $input = $request->validated();
        $sesi = $aksi->handle($input);

        AuditLog::record($request->user(), 'latihan.dibuat', $sesi, [
            'session_date' => $sesi->session_date->toDateString(),
            'jumlah_atlet' => count($input['participations']),
        ]);

        return redirect("/latihan/{$sesi->id}")->with('status', 'Sesi latihan tersimpan.');
    }

    public function show(TrainingSession $latihan): View
    {
        $this->authorize('view', $latihan);

        $pengguna = auth()->user();

        $partisipasi = $latihan->participations()
            ->with('athlete:id,code')
            ->when($pengguna->role->isAtlet(), fn ($q) => $q->where('athlete_id', $pengguna->athlete_id))
            ->get()
            ->sortBy(fn (SessionParticipation $p) => $p->athlete->code)
            ->values();

        return view('latihan.show', ['sesi' => $latihan, 'partisipasi' => $partisipasi]);
    }

    public function edit(TrainingSession $latihan): View
    {
        $this->authorize('update', $latihan);

        return view('latihan.edit', [
            'sesi' => $latihan,
            'tanggal' => $latihan->session_date->toDateString(),
            'baris' => $this->barisIsian($latihan),
        ]);
    }

    public function update(StoreTrainingSessionRequest $request, TrainingSession $latihan, SaveTrainingSession $aksi): RedirectResponse
    {
        $this->authorize('update', $latihan);

        $input = $request->validated();
        $aksi->handle($input, $latihan);

        AuditLog::record($request->user(), 'latihan.diubah', $latihan, [
            'session_date' => $latihan->session_date->toDateString(),
            'jumlah_atlet' => count($input['participations']),
        ]);

        return redirect("/latihan/{$latihan->id}")->with('status', 'Sesi latihan diperbarui.');
    }

    /**
     * Atlet mengisi RPE-nya sendiri. Hanya kolom rpe yang disentuh; load_au
     * dihitung ulang oleh model saat disimpan.
     */
    public function updateRpe(UpdateOwnRpeRequest $request, TrainingSession $latihan, SessionParticipation $partisipasi): RedirectResponse
    {
        $this->authorize('updateRpe', [TrainingSession::class, $partisipasi]);

        // Baris milik sesi lain tidak cocok dengan alamatnya.
        abort_unless($partisipasi->training_session_id === $latihan->id, 404);

        if (! $partisipasi->attendance->countsAsPresent()) {
            return back()->withErrors(['rpe' => 'RPE hanya bisa diisi untuk sesi yang kamu hadiri.']);
        }

        $partisipasi->rpe = $request->validated('rpe');
        $partisipasi->setRelation('session', $latihan)->save();

        return redirect("/latihan/{$latihan->id}")->with('status', 'RPE tersimpan.');
    }

    /**
     * Satu baris isian per atlet aktif, ditambah atlet nonaktif yang sudah
     * punya baris pada sesi ini supaya catatannya tidak hilang saat disunting.
     * Atlet yang belum punya baris tampil tanpa kehadiran terpilih (null): kehadiran
     * tidak pernah dikarang dengan nilai bawaan.
     *
     * @return Collection<int, array{athlete: Athlete, attendance: string|null, rpe: int|null}>
     */
    private function barisIsian(?TrainingSession $sesi): Collection
    {
        $ada = $sesi?->participations()->get()->keyBy('athlete_id') ?? collect();

        return Athlete::query()
            ->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $ada->keys()))
            ->orderBy('code')
            ->get(['id', 'code'])
            ->map(fn (Athlete $atlet) => [
                'athlete' => $atlet,
                'attendance' => $ada->get($atlet->id)?->attendance?->value,
                'rpe' => $ada[$atlet->id]->rpe ?? null,
            ])
            ->values();
    }
}
