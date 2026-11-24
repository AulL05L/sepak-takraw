<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreTestSessionRequest;
use App\Models\AuditLog;
use App\Models\TestSession;
use App\Support\Tests\Items\AnthropometricItem;
use App\Support\Tests\Items\ItemButirTes;
use App\Support\Tests\Items\TestResultItem;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

/**
 * Sesi tes: satu kejadian pengukuran bagi skuad. Pelatih fisik membuat dan
 * mengubah, pelatih teknik membaca, atlet hanya melihat barisnya sendiri.
 */
class TestSessionController extends Controller
{
    /**
     * Butir tes yang tampil di layar sesi, berurutan. Menambah butir baru berarti
     * menambah satu kelas Items\*, satu partial di tes/butir, dan satu baris di sini.
     *
     * @var list<class-string<ItemButirTes>>
     */
    public const BUTIR = [
        AnthropometricItem::class,
        TestResultItem::class,
    ];

    public function index(): View
    {
        $this->authorize('viewAny', TestSession::class);

        $sesi = TestSession::query()
            ->orderByDesc('test_date')
            ->orderByDesc('id')
            ->paginate(20);

        // Satu kolom hitungan per butir, masing-masing satu kueri untuk halaman ini.
        $ids = $sesi->pluck('id')->all();
        $kolom = array_map(fn (string $item) => [
            'judul' => $item::label(),
            'jumlah' => $item::countsFor($ids),
        ], self::BUTIR);

        return view('tes.index', ['sesi' => $sesi, 'kolom' => $kolom]);
    }

    public function create(): View
    {
        $this->authorize('create', TestSession::class);

        return view('tes.create', [
            'sesi' => new TestSession,
            'tanggal' => now(config('app.timezone'))->toDateString(),
        ]);
    }

    public function store(StoreTestSessionRequest $request): RedirectResponse
    {
        $this->authorize('create', TestSession::class);

        $sesi = TestSession::create($request->validated());

        AuditLog::record($request->user(), 'tes.sesi_dibuat', $sesi, [
            'test_date' => $sesi->test_date->toDateString(),
        ]);

        return redirect("/tes/{$sesi->id}")->with('status', 'Sesi tes tersimpan.');
    }

    public function show(TestSession $tes): View
    {
        $this->authorize('view', $tes);

        $pengguna = auth()->user();

        // Satu entri per butir tes; layar sesi tidak menyebut butir mana pun.
        $butir = array_map(fn (string $item) => [
            'partial' => $item::partial(),
            'data' => $item::data($tes, $pengguna),
        ], self::BUTIR);

        return view('tes.show', ['sesi' => $tes, 'butir' => $butir]);
    }

    public function edit(TestSession $tes): View
    {
        $this->authorize('update', $tes);

        return view('tes.edit', [
            'sesi' => $tes,
            'tanggal' => $tes->test_date->toDateString(),
        ]);
    }

    public function update(StoreTestSessionRequest $request, TestSession $tes): RedirectResponse
    {
        $this->authorize('update', $tes);

        $tes->update($request->validated());

        AuditLog::record($request->user(), 'tes.sesi_diubah', $tes, [
            'test_date' => $tes->test_date->toDateString(),
        ]);

        return redirect("/tes/{$tes->id}")->with('status', 'Sesi tes diperbarui.');
    }
}
