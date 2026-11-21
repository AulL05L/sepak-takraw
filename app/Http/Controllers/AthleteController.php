<?php

namespace App\Http\Controllers;

use App\Http\Requests\AthleteRequest;
use App\Models\Athlete;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

class AthleteController extends Controller
{
    public function index(): View
    {
        $this->authorize('viewAny', Athlete::class);

        $athletes = Athlete::query()
            ->with('user:id,athlete_id,email,must_change_password')
            ->orderBy('code')
            ->get();

        return view('athletes.index', ['athletes' => $athletes]);
    }

    public function create(): View
    {
        $this->authorize('create', Athlete::class);

        return view('athletes.create');
    }

    public function store(AthleteRequest $request): RedirectResponse
    {
        $this->authorize('create', Athlete::class);

        $athlete = Athlete::create($request->validated());

        return redirect('/atlet')->with('status', "Atlet {$athlete->code} ditambahkan.");
    }

    public function show(Athlete $athlete): View
    {
        // CB-3: atlet lain hanya bisa dibuka pelatih, bukan atlet.
        $this->authorize('view', $athlete);

        $athlete->load(['user', 'consent']);

        return view('athletes.show', ['athlete' => $athlete]);
    }

    public function edit(Athlete $athlete): View
    {
        $this->authorize('update', $athlete);

        return view('athletes.edit', ['athlete' => $athlete]);
    }

    public function update(AthleteRequest $request, Athlete $athlete): RedirectResponse
    {
        $this->authorize('update', $athlete);

        $athlete->update($request->validated());

        return redirect("/atlet/{$athlete->id}")->with('status', 'Data atlet diperbarui.');
    }

    /**
     * CB-8: menonaktifkan, bukan menghapus. Riwayat tes dan readiness tetap utuh.
     */
    public function destroy(Athlete $athlete): RedirectResponse
    {
        $this->authorize('delete', $athlete);

        $athlete->update(['is_active' => false]);

        return redirect('/atlet')->with('status', "Atlet {$athlete->code} dinonaktifkan.");
    }
}
