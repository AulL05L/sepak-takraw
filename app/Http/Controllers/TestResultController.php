<?php

namespace App\Http\Controllers;

use App\Actions\Tests\SimpanHasilTes;
use App\Http\Requests\StoreTestResultRequest;
use App\Models\Anthropometric;
use App\Models\Athlete;
use App\Models\TestItem;
use App\Models\TestResult;
use App\Models\TestSession;
use App\Support\Benchmark\DasborHasilTes;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

/**
 * Hasil tes fisik satu atlet pada satu sesi tes. Satu layar memuat semua butir
 * aktif; satu simpan menulis semua baris atlet itu dalam satu transaksi.
 *
 * Rute dialamatkan per sesi dan atlet, bukan per baris hasil, jadi tidak ada
 * baris yang bisa "milik sesi lain": baris selalu dicari lewat kedua kunci itu.
 */
class TestResultController extends Controller
{
    public function show(TestSession $tes, Athlete $athlete): View
    {
        $this->authorize('view', $tes);
        $this->authorize('view', [TestResult::class, $athlete]);
        // Sesi tes milik satu cabor: atlet cabor lain tidak punya baris di sini.
        abort_unless($athlete->sport === $tes->sport, 404);

        $baris = TestResult::query()
            ->where('test_session_id', $tes->id)
            ->where('athlete_id', $athlete->id)
            ->get()
            ->keyBy(fn (TestResult $r) => $r->test_item_id.'|'.$r->side);

        $butir = TestItem::query()->active()->untukCabor($athlete->sport)->get();
        $bisaUbah = auth()->user()->can('create', [TestResult::class, $tes]);

        return view('tes.atlet', [
            'sesi' => $tes,
            'atlet' => $athlete,
            'butir' => $butir,
            'baris' => $baris,
            'berat' => $this->berat($tes, $athlete),
            'bisaUbah' => $bisaUbah,
            // Pembaca yang tidak mengisi (atlet, pelatih teknik) mendapat dasbor visual, bukan formulir.
            'dasbor' => $bisaUbah ? null : DasborHasilTes::buat($tes, $athlete, $butir, $baris),
        ]);
    }

    public function store(StoreTestResultRequest $request, TestSession $tes, Athlete $athlete, SimpanHasilTes $simpan): RedirectResponse
    {
        $this->authorize('create', [TestResult::class, $tes]);
        $this->authorize('view', [TestResult::class, $athlete]);
        abort_unless($athlete->sport === $tes->sport, 404);

        $jumlah = DB::transaction(fn (): int => $simpan->handle(
            $request->user(), $tes, $athlete, $request->hasil(), $this->berat($tes, $athlete),
        ));

        return redirect("/tes/{$tes->id}/atlet/{$athlete->id}")
            ->with('status', $jumlah > 0 ? 'Hasil tes tersimpan.' : 'Tidak ada isian yang disimpan.');
    }

    private function berat(TestSession $tes, Athlete $athlete): ?float
    {
        $kg = Anthropometric::query()
            ->where('test_session_id', $tes->id)
            ->where('athlete_id', $athlete->id)
            ->value('weight_kg');

        return $kg === null ? null : (float) $kg;
    }
}
