<?php

namespace App\Http\Controllers;

use App\Models\Athlete;
use App\Models\ReadinessEntry;
use App\Support\Laporan\LaporanAtlet;
use Illuminate\Contracts\View\View;

/**
 * Laporan satu atlet: halaman siap cetak (PDF lewat dialog cetak peramban).
 * Excel hanya untuk seluruh tim (lihat LaporanTimController). Hak akses sama dengan profil atlet: pelatih melihat semua,
 * atlet hanya dirinya sendiri (CB-3).
 */
class LaporanAtletController extends Controller
{
    public function show(Athlete $athlete): View
    {
        $this->authorize('view', $athlete);

        return view('laporan.atlet', ['l' => $this->laporan($athlete)]);
    }

    /** Laporan kesiapan harian, terpisah dari laporan kondisi fisik. */
    public function kesiapan(Athlete $athlete): View
    {
        $this->authorize('view', $athlete);

        return view('laporan.atlet-kesiapan', ['l' => $this->laporan($athlete)]);
    }

    /** @return array<string, mixed> */
    private function laporan(Athlete $athlete): array
    {
        $bolehKeluhan = request()->user()->can('viewComplaints', [ReadinessEntry::class, $athlete]);

        return LaporanAtlet::buat($athlete, $bolehKeluhan);
    }
}
