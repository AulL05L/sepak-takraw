<?php

namespace App\Http\Controllers;

use App\Http\Requests\ReadinessQuestionnaireRequest;
use App\Models\AuditLog;
use App\Models\ReadinessQuestionnaire;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class ReadinessQuestionnaireController extends Controller
{
    public function index(): View
    {
        $this->authorize('viewAny', ReadinessQuestionnaire::class);

        $questionnaires = ReadinessQuestionnaire::query()
            ->withCount('questions')
            ->orderByDesc('version')
            ->get();

        // Versi yang dilihat atlet saat mengisi; kalau belum ada yang aktif, versi terbaru.
        $tampil = $questionnaires->first(fn (ReadinessQuestionnaire $q) => $q->status()->value === 'aktif')
            ?? $questionnaires->first();
        $tampil?->load(['questions' => fn ($q) => $q->orderBy('order')]);

        return view('kuesioner.index', [
            'questionnaires' => $questionnaires,
            'tampil' => $tampil,
            'aturan' => [
                'z_kuning' => (float) \App\Models\Setting::get('readiness.z_yellow', -1.0),
                'z_merah' => (float) \App\Models\Setting::get('readiness.z_red', -1.5),
                'jendela' => (int) \App\Models\Setting::get('readiness.baseline_window_days', 28),
                'minimal' => (int) \App\Models\Setting::get('readiness.baseline_min_entries', 14),
                'berujukan' => (bool) \App\Models\Setting::get('readiness.ambang_berujukan', false),
            ],
        ]);
    }

    public function create(): View
    {
        $this->authorize('create', ReadinessQuestionnaire::class);

        return view('kuesioner.create');
    }

    public function store(ReadinessQuestionnaireRequest $request): RedirectResponse
    {
        $questionnaire = new ReadinessQuestionnaire($request->safe()->only('title'));
        $questionnaire->version = ReadinessQuestionnaire::nextVersion();
        $questionnaire->created_by = $request->user()->id;
        $questionnaire->save();

        $questionnaire->replaceQuestions($request->questions());

        return redirect("/kuesioner/{$questionnaire->id}")
            ->with('status', "Draft versi {$questionnaire->version} dibuat.");
    }

    public function show(ReadinessQuestionnaire $questionnaire): View
    {
        $this->authorize('view', $questionnaire);

        $questionnaire->load('questions');

        return view('kuesioner.show', ['questionnaire' => $questionnaire]);
    }

    public function edit(ReadinessQuestionnaire $questionnaire): View
    {
        $this->authorize('update', $questionnaire);

        $questionnaire->load('questions');

        return view('kuesioner.edit', ['questionnaire' => $questionnaire]);
    }

    public function update(
        ReadinessQuestionnaireRequest $request,
        ReadinessQuestionnaire $questionnaire,
    ): RedirectResponse {
        $questionnaire->update($request->safe()->only('title'));
        $questionnaire->replaceQuestions($request->questions());

        return redirect("/kuesioner/{$questionnaire->id}")->with('status', 'Draft diperbarui.');
    }

    public function destroy(ReadinessQuestionnaire $questionnaire): RedirectResponse
    {
        $this->authorize('delete', $questionnaire);

        $questionnaire->delete();

        return redirect('/kuesioner')->with('status', 'Draft dihapus.');
    }

    public function publish(Request $request, ReadinessQuestionnaire $questionnaire): RedirectResponse
    {
        $this->authorize('publish', $questionnaire);

        if ($questionnaire->questions()->doesntExist()) {
            throw ValidationException::withMessages([
                'questions' => 'Kuesioner tanpa pertanyaan tidak bisa diterbitkan.',
            ]);
        }

        $sebelumnya = ReadinessQuestionnaire::active();

        $questionnaire->publish();

        AuditLog::record($request->user(), 'kuesioner.diterbitkan', $questionnaire, [
            'versi' => $questionnaire->version,
            'menggantikan_versi' => $sebelumnya?->version,
        ]);

        return redirect("/kuesioner/{$questionnaire->id}")
            ->with('status', "Versi {$questionnaire->version} sekarang aktif.");
    }

    public function lock(Request $request, ReadinessQuestionnaire $questionnaire): RedirectResponse
    {
        $this->authorize('lock', $questionnaire);

        $questionnaire->lock();

        AuditLog::record($request->user(), 'kuesioner.dikunci', $questionnaire, [
            'versi' => $questionnaire->version,
        ]);

        return redirect("/kuesioner/{$questionnaire->id}")
            ->with('status', "Versi {$questionnaire->version} dikunci dan tidak bisa diubah lagi.");
    }

    /**
     * Menyalin versi yang sudah terbit menjadi draft baru.
     *
     * Baseline tiap atlet dihitung per pasangan (atlet, versi kuesioner), jadi
     * menerbitkan draft ini nanti membuat baseline dihitung dari nol. Peringatan
     * itu ditampilkan di halaman draft, bukan disembunyikan.
     */
    public function newVersion(Request $request, ReadinessQuestionnaire $questionnaire): RedirectResponse
    {
        $this->authorize('newVersion', $questionnaire);

        $draft = $questionnaire->duplicateAsDraft($request->user());

        AuditLog::record($request->user(), 'kuesioner.versi_baru', $draft, [
            'disalin_dari_versi' => $questionnaire->version,
        ]);

        return redirect("/kuesioner/{$draft->id}/edit")
            ->with('status', "Draft versi {$draft->version} disalin dari versi {$questionnaire->version}.");
    }
}
