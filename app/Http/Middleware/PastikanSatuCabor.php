<?php

namespace App\Http\Middleware;

use App\Support\Cabor\Cabor;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Layar yang membandingkan atlet dengan target tes atau dengan rata-rata tim
 * (Biomotor, Kekuatan, Ringkasan, laporan tim) hanya bermakna untuk satu
 * cabor: tiap cabor punya item, target, dan posisinya sendiri. Bila pembaca
 * memilih "Semua cabor", layar ini meminta ia memilih satu cabor dulu,
 * alih-alih memeringkat atlet lintas cabor.
 */
class PastikanSatuCabor
{
    public function handle(Request $request, Closure $next, string $judul = 'Layar ini'): Response
    {
        if (Cabor::aktif() !== null || $request->user()?->role->isAtlet()) {
            return $next($request);
        }

        return response()->view('dasbor.pilih-cabor', ['judul' => str_replace('_', ' ', $judul)]);
    }
}
