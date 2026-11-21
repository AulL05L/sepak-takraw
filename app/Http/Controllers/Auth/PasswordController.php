<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\ChangePasswordRequest;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

/**
 * CB-5: sandi awal dari pelatih wajib diganti saat login pertama.
 */
class PasswordController extends Controller
{
    public function edit(): View
    {
        return view('auth.change-password');
    }

    public function update(ChangePasswordRequest $request): RedirectResponse
    {
        $user = $request->user();

        // Cast 'hashed' pada model User yang melakukan hashing.
        $user->password = $request->validated('password');
        $user->must_change_password = false;
        $user->save();

        return redirect($user->homePath())->with('status', 'Sandi berhasil diganti.');
    }
}
