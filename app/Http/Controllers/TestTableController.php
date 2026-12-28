<?php

namespace App\Http\Controllers;

use App\Actions\Tests\SimpanHasilTes;
use App\Http\Requests\StoreTestTableRequest;
use App\Models\Athlete;
use App\Models\TestItem;
use App\Models\TestResult;
use App\Models\TestSession;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

/**
 * Isi hasil tes model tabel: semua atlet satu sesi tes di satu layar, seperti
 * lembar Excel yang biasa dipakai pelatih. Hanya untuk yang boleh mencatat;
 * pembaca lain memakai layar hasil per atlet.
 */
class TestTableController extends Controller
{
    public function show(TestSession $tes): View
    {
        $this->authorize('create', [TestResult::class, $tes]);

        $hasil = $tes->testResults()->get(['athlete_id', 'test_item_id', 'side', 'inputs']);

        return view('tes.tabel', [
            'sesi' => $tes,
            // Atlet nonaktif tampil hanya bila punya hasil di sesi ini, untuk disunting.
            'atlet' => Athlete::query()
                ->where('sport', $tes->sport)
                ->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $hasil->pluck('athlete_id')->unique()))
                ->orderBy('code')
                ->get(),
            'butir' => TestItem::query()->active()->untukCabor($tes->sport)->get(),
            'hasil' => $hasil->keyBy(fn (TestResult $r) => "{$r->athlete_id}.{$r->test_item_id}.{$r->side}"),
            'berat' => $this->berat($tes),
        ]);
    }

    public function store(StoreTestTableRequest $request, TestSession $tes, SimpanHasilTes $simpan): RedirectResponse
    {
        $perAtlet = $request->perAtlet();
        $berat = $this->berat($tes);

        $jumlah = DB::transaction(fn (): int => array_sum(array_map(
            fn (array $p) => $simpan->handle($request->user(), $tes, $p['atlet'], $p['hasil'], $berat[$p['atlet']->id] ?? null),
            $perAtlet,
        )));

        // Uji efektivitas membandingkan waktu per atlet (lihat CatatWaktuProses).
        // request(), bukan $request: FormRequest membawa salinan atributnya sendiri.
        request()->attributes->set('catat_waktu_bagi', count($perAtlet));

        return redirect()->route('tes.tabel.show', $tes)->with('status', $jumlah === 0
            ? 'Tidak ada isian yang disimpan.'
            : "{$jumlah} hasil tes dari ".count($perAtlet).' atlet tersimpan.');
    }

    /** @return array<int, float> id atlet => berat badan pada sesi ini */
    private function berat(TestSession $tes): array
    {
        return $tes->anthropometrics()->whereNotNull('weight_kg')->pluck('weight_kg', 'athlete_id')
            ->map(fn ($kg) => (float) $kg)->all();
    }
}
