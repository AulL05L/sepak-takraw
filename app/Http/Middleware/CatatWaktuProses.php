<?php

namespace App\Http\Middleware;

use App\Models\ProcessTiming;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mencatat lama sebuah proses untuk uji efektivitas.
 *
 * - Formulir (POST/PUT): dari saat halaman formulir dibuka (waktu_mulai, diisi
 *   skrip data-catat-waktu) sampai tersimpan tanpa galat.
 *   Satu kiriman yang memuat banyak atlet (isi tes model tabel) menitipkan
 *   catat_waktu_bagi di atribut request, supaya yang tercatat tetap per atlet.
 * - Laporan (GET): lama server menyusun laporan.
 *
 * Gagal mencatat tidak boleh menggagalkan pekerjaan pengguna.
 */
class CatatWaktuProses
{
    /** Isian lebih lama dari ini dianggap ditinggal, bukan waktu kerja. */
    private const MAKS_DETIK = 3 * 3600;

    public function handle(Request $request, Closure $next, string $jenis): Response
    {
        $mulaiServer = microtime(true);
        $response = $next($request);

        try {
            $durasi = null;
            if ($request->isMethod('GET')) {
                $durasi = $response->isSuccessful() ? microtime(true) - $mulaiServer : null;
            } elseif ($response->isRedirection() && ! session()->has('errors')) {
                $mulai = (int) $request->input('waktu_mulai');
                $detik = $mulai > 0 ? (now()->getTimestampMs() - $mulai) / 1000 : null;
                $durasi = $detik !== null && $detik > 0 && $detik < self::MAKS_DETIK
                    ? $detik / max(1, (int) $request->attributes->get('catat_waktu_bagi', 1))
                    : null;
            }

            if ($durasi !== null) {
                ProcessTiming::query()->create([
                    'jenis' => $jenis,
                    'durasi_detik' => round($durasi, 2),
                    'user_id' => $request->user()?->id,
                    'created_at' => now(),
                ]);
            }
        } catch (\Throwable) {
            // Pencatatan hanya pelengkap penelitian.
        }

        return $response;
    }
}
