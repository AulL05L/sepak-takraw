<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Http\Requests\StoreAthleteAccountRequest;
use App\Models\Athlete;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;

class AthleteAccountController extends Controller
{
    /**
     * Membuat akun untuk satu atlet.
     *
     * role, athlete_id, dan must_change_password diisi di sini, bukan dari
     * request, supaya tidak bisa dinaikkan lewat mass assignment.
     */
    public function store(StoreAthleteAccountRequest $request, Athlete $athlete): RedirectResponse
    {
        $initialPassword = Str::password(12, symbols: false);

        $user = new User;
        $user->name = $athlete->code;          // CB-6: kode, bukan nama asli
        $user->email = $request->validated('email');
        $user->password = $initialPassword;    // di-hash oleh cast 'hashed'
        $user->role = Role::Atlet;
        $user->athlete_id = $athlete->id;
        $user->must_change_password = true;    // CB-5
        $user->save();

        // Ditampilkan sekali di halaman detail supaya pelatih bisa menyerahkannya.
        // Tidak dicatat ke log dan tidak disimpan dalam bentuk terbaca.
        return redirect("/atlet/{$athlete->id}")
            ->with('status', "Akun untuk {$athlete->code} dibuat.")
            ->with('initial_password', $initialPassword);
    }
}
