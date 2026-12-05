<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mengeluarkan pengguna yang perannya sedang disembunyikan (lihat
 * Role::aktif), termasuk sesi yang sudah masuk sebelum peran itu ditutup.
 */
class PastikanPeranAktif
{
    public const PESAN = 'Peran manajemen belum dibuka selama uji coba.';

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null && ! $user->role->aktif()) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect('/login')->withErrors(['email' => self::PESAN]);
        }

        return $next($request);
    }
}
