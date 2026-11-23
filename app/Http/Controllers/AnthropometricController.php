<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreAnthropometricRequest;
use App\Models\Anthropometric;
use App\Models\AuditLog;
use App\Models\TestSession;
use Illuminate\Contracts\View\View;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;

/**
 * Tinggi, berat, dan BMI satu atlet pada satu sesi tes. Satu baris per atlet
 * per sesi tes; duplikat ditolak oleh constraint unik di database.
 */
class AnthropometricController extends Controller
{
    public function store(StoreAnthropometricRequest $request, TestSession $tes): RedirectResponse
    {
        $this->authorize('create', [Anthropometric::class, $tes]);

        $input = $request->validated();

        try {
            $baris = Anthropometric::create([
                'test_session_id' => $tes->id,
                'athlete_id' => $input['athlete_id'],
                'height_cm' => $input['height_cm'],
                'weight_kg' => $input['weight_kg'],
            ]);
        } catch (UniqueConstraintViolationException) {
            return back()->withInput()->withErrors([
                'athlete_id' => 'Atlet ini sudah punya data antropometri pada sesi tes ini. Ubah barisnya, jangan buat yang kedua.',
            ]);
        }

        // Audit mencatat siapa mengisi untuk siapa, tanpa angka ukuran tubuh.
        AuditLog::record($request->user(), 'tes.antropometri_dicatat', $baris, [
            'test_session_id' => $tes->id,
            'athlete_id' => $baris->athlete_id,
        ]);

        return redirect("/tes/{$tes->id}")->with('status', 'Antropometri tersimpan.');
    }

    public function show(TestSession $tes, Anthropometric $antropometri): View
    {
        $this->cocokkan($tes, $antropometri);
        $this->authorize('view', $antropometri);

        return view('tes.antropometri', [
            'sesi' => $tes,
            'baris' => $antropometri->load('athlete:id,code'),
        ]);
    }

    public function edit(TestSession $tes, Anthropometric $antropometri): View
    {
        $this->cocokkan($tes, $antropometri);
        $this->authorize('update', $antropometri);

        return view('tes.antropometri-edit', [
            'sesi' => $tes,
            'baris' => $antropometri->load('athlete:id,code'),
        ]);
    }

    public function update(StoreAnthropometricRequest $request, TestSession $tes, Anthropometric $antropometri): RedirectResponse
    {
        $this->cocokkan($tes, $antropometri);
        $this->authorize('update', $antropometri);

        $antropometri->update($request->safe()->only(['height_cm', 'weight_kg']));

        AuditLog::record($request->user(), 'tes.antropometri_diubah', $antropometri, [
            'test_session_id' => $tes->id,
            'athlete_id' => $antropometri->athlete_id,
        ]);

        return redirect("/tes/{$tes->id}")->with('status', 'Antropometri diperbarui.');
    }

    /** Baris milik sesi tes lain tidak cocok dengan alamatnya. */
    private function cocokkan(TestSession $tes, Anthropometric $antropometri): void
    {
        abort_unless($antropometri->test_session_id === $tes->id, 404);
    }
}
