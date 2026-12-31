<?php

namespace App\Http\Controllers;

use App\Models\Athlete;
use App\Support\Cabor\Cabor;
use App\Support\Laporan\ExcelBiomotor;
use App\Support\Laporan\ExcelCabor;
use App\Support\Laporan\LaporanTim;
use Illuminate\Contracts\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Laporan tim: siap cetak dan Excel. Memuat data per atlet, jadi hanya
 * pembaca roster atlet (pelatih fisik dan pelatih teknik) yang boleh membuka.
 */
class LaporanTimController extends Controller
{
    public function show(): View
    {
        $this->authorize('viewAny', Athlete::class);

        return view('laporan.tim', ['l' => LaporanTim::buat(request()->user())]);
    }

    /** Laporan kesiapan harian seluruh skuad, terpisah dari laporan tes fisik. */
    public function kesiapan(): View
    {
        $this->authorize('viewAny', Athlete::class);

        return view('laporan.tim-kesiapan', ['l' => LaporanTim::buat(request()->user())]);
    }

    /**
     * Excel audit tim: meniru workbook pelatih (lembar BMI & Biomotor dan 1 RM),
     * dengan rumus yang dihitung Excel sendiri. Lihat ExcelBiomotor.
     */
    public function excel(): BinaryFileResponse
    {
        $this->authorize('viewAny', Athlete::class);

        // Workbook takraw hanya memuat kolom tes takraw; cabor lain memakai kolom dari daftar tesnya sendiri.
        [$buku, $nama] = ExcelCabor::cocok(Cabor::aktif())
            ? [(new ExcelCabor)->buat(), 'Hasil tes '.Cabor::namaAktif()]
            : [(new ExcelBiomotor)->buat(), 'Biomotor PPLM'];

        return $buku->unduh($nama.' - '.now(config('app.timezone'))->format('Y-m-d').'.xlsx');
    }
}
