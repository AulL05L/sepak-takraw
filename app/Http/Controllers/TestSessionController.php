<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreTestSessionRequest;
use App\Models\Athlete;
use App\Models\AuditLog;
use App\Models\TestSession;
use App\Models\User;
use App\Support\Cabor\Cabor;
use App\Support\Tests\Items\AnthropometricItem;
use App\Support\Tests\Items\ItemButirTes;
use App\Support\Tests\Items\TestResultItem;
use App\Support\Tests\SesiTes;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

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

        $sesiCabor = fn () => self::sesiTerlihat(auth()->user());

        $sesi = $sesiCabor()
            ->orderByDesc('test_date')
            ->orderByDesc('id')
            ->paginate(20);

        $aktif = Cabor::terapkan(Athlete::query())->where('is_active', true)->pluck('id')->all();

        // Satu kolom hitungan per butir, masing-masing satu kueri untuk halaman ini.
        $ids = $sesi->pluck('id')->all();
        $kolom = array_map(fn (string $item) => [
            'judul' => $item::label(),
            'jumlah' => $item::countsFor($ids, $aktif),
        ], self::BUTIR);

        // Kelengkapan per sesi: atlet AKTIF yang punya pengukuran tubuh DAN
        // minimal satu hasil tes di sesi itu. Dua query untuk satu halaman.
        $punya = fn (string $tabel) => DB::table($tabel)
            ->whereIn('test_session_id', $ids)
            ->whereIn('athlete_id', $aktif)
            ->distinct()
            ->get(['test_session_id', 'athlete_id'])
            ->groupBy('test_session_id')
            ->map(fn ($g) => $g->pluck('athlete_id')->all());
        $tubuh = $punya('anthropometrics');
        $fisik = $punya('test_results');
        $lengkap = [];
        foreach ($ids as $id) {
            $lengkap[$id] = count(array_intersect($tubuh[$id] ?? [], $fisik[$id] ?? []));
        }

        // Perkiraan tes berikutnya: tanggal terakhir + rerata jarak antar sesi.
        // Hanya perkiraan; aplikasi belum punya jadwal tes. Sesi yang tanggalnya
        // sendiri masih perkiraan tidak ikut: hasilnya tebakan di atas tebakan.
        $tanggal = $sesiCabor()->orderBy('test_date')->get(['label', 'test_date'])
            ->reject(fn (TestSession $s) => $s->tanggal_perkiraan)->pluck('test_date')->values();
        $jarakHari = null;
        if ($tanggal->count() >= 2) {
            $jarakHari = (int) round($tanggal->first()->diffInDays($tanggal->last()) / ($tanggal->count() - 1));
        }

        return view('tes.index', [
            'sesi' => $sesi,
            'kolom' => $kolom,
            'jumlahAktif' => count($aktif),
            'lengkap' => $lengkap,
            'jarakHari' => $jarakHari,
            'perkiraan' => $jarakHari === null ? null : $tanggal->last()->copy()->addDays($jarakHari),
        ]);
    }

    /**
     * Sesi tes yang boleh dilihat: atlet hanya sesi cabornya, staf hanya cabor
     * aktif (pelatih: cabor akunnya, Pengelola: pilihan di sidebar).
     *
     * @return Builder<TestSession>
     */
    public static function sesiTerlihat(User $pengguna): Builder
    {
        if ($pengguna->role->isAtlet()) {
            return TestSession::query()->where('sport', $pengguna->athlete?->sport);
        }

        return Cabor::terapkan(TestSession::query());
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

        $sesi = new TestSession($request->validated());
        // Milik cabor aktif; rute ini memakai satu.cabor, jadi tidak pernah kosong.
        $sesi->sport = Cabor::aktif();
        $sesi->save();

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
        // Tiap butir jadi satu tab, supaya layar tidak memanjang ke bawah.
        $butir = array_map(fn (string $item) => [
            'kunci' => Str::slug(trim(preg_replace('/\(.*\)/', '', $item::label()))),
            'nama' => trim(preg_replace('/\(.*\)/', '', $item::label())),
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

        $data = $request->validated();
        // Nama boleh diganti tanpa mengubah status tanggalnya; begitu tanggalnya
        // diganti, ia dianggap tanggal asli dan mulai ditampilkan.
        if ($tes->tanggal_perkiraan && $data['test_date'] === $tes->test_date->toDateString()) {
            $data['label'] .= SesiTes::TANDA;
        }
        $tes->update($data);

        AuditLog::record($request->user(), 'tes.sesi_diubah', $tes, [
            'test_date' => $tes->test_date->toDateString(),
        ]);

        return redirect("/tes/{$tes->id}")->with('status', 'Sesi tes diperbarui.');
    }
}
