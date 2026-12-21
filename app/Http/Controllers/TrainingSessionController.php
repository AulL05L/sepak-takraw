<?php

namespace App\Http\Controllers;

use App\Actions\Training\SaveTrainingSession;
use App\Enums\Attendance;
use App\Http\Requests\StoreTrainingSessionRequest;
use App\Http\Requests\UpdateOwnRpeRequest;
use App\Models\Athlete;
use App\Models\AuditLog;
use App\Models\SessionParticipation;
use App\Models\TrainingSession;
use App\Support\Cabor\Cabor;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Sesi latihan: pelatih fisik mencatat tanggal, durasi, jenis, lalu kehadiran
 * dan RPE seluruh skuad dalam satu pengiriman. Atlet hanya mengisi RPE barisnya
 * sendiri.
 */
class TrainingSessionController extends Controller
{
    /** Pilihan periode daftar sesi: kunci query => jumlah hari (null = semua). */
    private const PERIODE = ['30' => 30, '90' => 90, 'semua' => null];

    /** Kehadiran di bawah ambang ini ditandai ▲. Sementara, belum dikonfirmasi pelatih. */
    public const AMBANG_HADIR = 80;

    public function index(Request $request): View
    {
        $this->authorize('viewAny', TrainingSession::class);

        $pengguna = auth()->user();
        $hariIni = Carbon::now(config('app.timezone'))->startOfDay();

        $periode = $request->query('periode');
        $periode = is_string($periode) && array_key_exists($periode, self::PERIODE) ? $periode : 'semua';
        $jenis = $request->query('jenis');

        $dasar = fn () => TrainingSession::query()
            ->when(
                $pengguna->role->isAtlet(),
                fn ($q) => $q->whereHas('participations', fn ($p) => $p->where('athlete_id', $pengguna->athlete_id)),
                // Pelatih hanya cabornya (akses per cabor); Pengelola mengikuti cabor aktif.
                fn ($q) => Cabor::terapkan($q),
            );

        // Jenis yang tersedia diambil dari data, karena label sesi teks bebas.
        $daftarJenis = $dasar()->distinct()->orderBy('label')->pluck('label')->all();
        $jenis = is_string($jenis) && in_array($jenis, $daftarJenis, true) ? $jenis : null;

        $sesi = $dasar()
            ->withCount([
                'participations',
                'participations as hadir_count' => fn ($q) => $q->where('attendance', Attendance::Hadir->value),
            ])
            ->withAvg('participations as rpe_rerata', 'rpe')
            // Atlet: hanya baris miliknya sendiri, untuk kolom "Kamu" dan "RPE kamu".
            ->when($pengguna->role->isAtlet(), fn ($q) => $q->with([
                'participations' => fn ($p) => $p->where('athlete_id', $pengguna->athlete_id),
            ]))
            ->when($jenis !== null, fn ($q) => $q->where('label', $jenis))
            ->when(self::PERIODE[$periode] !== null, fn ($q) => $q->whereDate(
                'session_date', '>=', $hariIni->copy()->subDays(self::PERIODE[$periode] - 1)->toDateString(),
            ))
            ->orderByDesc('session_date')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        $bolehTim = ! $pengguna->role->isAtlet();

        return view('latihan.index', [
            'sesi' => $sesi,
            // Hitungannya seluruh skuad; atlet tidak boleh melihat angka tentang atlet lain.
            'bolehTim' => $bolehTim,
            'kartu' => $bolehTim ? $this->kartuLatihan($hariIni) : null,
            'daftarJenis' => $daftarJenis,
            'jenis' => $jenis,
            'periode' => $periode,
            'ambangHadir' => self::AMBANG_HADIR,
        ]);
    }

    /**
     * Tiga kartu di atas daftar sesi: menit minggu lalu (Senin-Minggu) dibanding
     * minggu sebelumnya, kehadiran tujuh hari terakhir, dan sesi terakhir.
     * Tiga query tetap, berapa pun banyaknya sesi.
     *
     * @return array<string, mixed>
     */
    private function kartuLatihan(Carbon $hariIni): array
    {
        $awalMingguLalu = $hariIni->copy()->startOfWeek(Carbon::MONDAY)->subWeek();
        $akhirMingguLalu = $awalMingguLalu->copy()->addDays(6);
        $awalSebelumnya = $awalMingguLalu->copy()->subWeek();

        // Kartu ringkas mengikuti cabor aktif, sama dengan daftar sesinya.
        $perMinggu = Cabor::terapkan(TrainingSession::query())
            ->whereDate('session_date', '>=', $awalSebelumnya->toDateString())
            ->whereDate('session_date', '<=', $akhirMingguLalu->toDateString())
            ->get(['session_date', 'duration_minutes']);

        $lalu = $perMinggu->filter(fn ($s) => $s->session_date->gte($awalMingguLalu));
        $sebelum = $perMinggu->filter(fn ($s) => $s->session_date->lt($awalMingguLalu));

        $tujuh = Cabor::terapkan(TrainingSession::query())
            ->whereDate('session_date', '>=', $hariIni->copy()->subDays(6)->toDateString())
            ->whereDate('session_date', '<=', $hariIni->toDateString())
            ->withCount([
                'participations',
                'participations as hadir_count' => fn ($q) => $q->where('attendance', Attendance::Hadir->value),
            ])
            ->orderBy('session_date')
            ->get();

        $terakhir = Cabor::terapkan(TrainingSession::query())
            ->withCount([
                'participations',
                'participations as hadir_count' => fn ($q) => $q->where('attendance', Attendance::Hadir->value),
            ])
            ->orderByDesc('session_date')
            ->orderByDesc('id')
            ->first();

        return [
            'minggu_awal' => $awalMingguLalu,
            'minggu_akhir' => $akhirMingguLalu,
            'menit_lalu' => (int) $lalu->sum('duration_minutes'),
            'sesi_lalu' => $lalu->count(),
            'menit_sebelum' => (int) $sebelum->sum('duration_minutes'),
            'sesi_sebelum' => $sebelum->count(),
            'hadir_7' => (int) $tujuh->sum('hadir_count'),
            'baris_7' => (int) $tujuh->sum('participations_count'),
            'sesi_7' => $tujuh->count(),
            'awal_7' => $tujuh->first()?->session_date,
            'akhir_7' => $tujuh->last()?->session_date,
            'terakhir' => $terakhir,
        ];
    }

    public function create(): View
    {
        $this->authorize('create', TrainingSession::class);

        return view('latihan.create', [
            'sesi' => new TrainingSession,
            'tanggal' => Carbon::now(config('app.timezone'))->toDateString(),
            'baris' => $this->barisIsian(null),
        ]);
    }

    public function store(StoreTrainingSessionRequest $request, SaveTrainingSession $aksi): RedirectResponse
    {
        $this->authorize('create', TrainingSession::class);

        $input = $request->validated();
        $sesi = $aksi->handle($input);

        AuditLog::record($request->user(), 'latihan.dibuat', $sesi, [
            'session_date' => $sesi->session_date->toDateString(),
            'jumlah_atlet' => count($input['participations']),
        ]);

        return redirect("/latihan/{$sesi->id}")->with('status', 'Sesi latihan tersimpan.');
    }

    public function show(TrainingSession $latihan): View
    {
        $this->authorize('view', $latihan);

        $pengguna = auth()->user();

        $partisipasi = $latihan->participations()
            ->with('athlete:id,code')
            ->when($pengguna->role->isAtlet(), fn ($q) => $q->where('athlete_id', $pengguna->athlete_id))
            ->get()
            ->sortBy(fn (SessionParticipation $p) => $p->athlete->code)
            ->values();

        /*
         * Ringkasan sesi hanya untuk pembaca yang memang melihat SELURUH baris.
         *
         * Atlet membuka layar ini untuk sesi yang ia ikuti, dan query di atas
         * sudah memangkasnya menjadi satu baris: miliknya. Menghitung rerata
         * skuad dari koleksi yang sudah dipangkas akan salah, dan menghitungnya
         * dari seluruh baris akan memberi atlet angka tentang atlet lain —
         * yang tidak dilakukan satu layar pun di sistem ini (bandingkan D-38
         * pada radar profil). Jadi aturannya satu kalimat: ringkasan mencakup
         * persis baris yang pembacanya sudah boleh lihat, atau tidak ada sama
         * sekali.
         */
        $bolehTim = ! $pengguna->role->isAtlet();

        return view('latihan.show', [
            'sesi' => $latihan,
            'partisipasi' => $partisipasi,
            'bolehTim' => $bolehTim,
            // Satu baris nyata untuk kartu rumus: milik pembacanya sendiri bila atlet.
            'contoh' => $partisipasi->first(
                fn (SessionParticipation $p) => $p->attendance->countsAsPresent() && $p->rpe !== null && $p->load_au !== null,
            ),
            'ringkas' => $bolehTim ? $this->ringkasSesi($latihan, $partisipasi) : null,
            'tren' => $bolehTim ? $this->trenBeban($latihan) : null,
        ]);
    }

    /** Berapa sesi terakhir yang dipakai sebagai latar belakang beban sesi ini. */
    private const SESI_TREN = 8;

    /**
     * Angka tingkat sesi, seluruhnya dihitung dari baris yang sudah dimuat —
     * tanpa satu query tambahan pun.
     *
     * Beban memakai `load_au` tersimpan, bukan dihitung ulang di sini, karena
     * `load_au` selalu sejalan dengan durasi sesi saat ini: model menghitung
     * ulangnya pada setiap penyimpanan, dan mengubah durasi menyimpan ulang
     * tiap baris yang mengirim kehadiran. Kartu rumus mencetak
     * durasi × RPE = beban sebagai persamaan dan bergantung pada kesejalanan
     * itu; kalau ada jalur tulis yang melewati model, persamaannya patah.
     *
     * @param  Collection<int, SessionParticipation>  $partisipasi
     * @return array<string, mixed>
     */
    private function ringkasSesi(TrainingSession $sesi, Collection $partisipasi): array
    {
        $hadir = $partisipasi->filter(fn (SessionParticipation $p) => $p->attendance->countsAsPresent());
        $denganRpe = $hadir->filter(fn (SessionParticipation $p) => $p->rpe !== null);

        $kehadiran = [];
        foreach (Attendance::cases() as $kasus) {
            $kehadiran[] = [
                'label' => $kasus->label(),
                'nilai' => $kasus->value,
                'jumlah' => $partisipasi->filter(fn (SessionParticipation $p) => $p->attendance === $kasus)->count(),
                'hadir' => $kasus->countsAsPresent(),
            ];
        }

        // Sebaran RPE 1..10 selalu lengkap: kolom kosong adalah informasi.
        $sebaran = [];
        foreach (range(1, 10) as $nilai) {
            $sebaran[] = [
                'rpe' => $nilai,
                'jumlah' => $denganRpe->filter(fn (SessionParticipation $p) => $p->rpe === $nilai)->count(),
            ];
        }

        return [
            'jumlah_baris' => $partisipasi->count(),
            'kehadiran' => $kehadiran,
            'hadir' => $hadir->count(),
            'terisi' => $denganRpe->count(),
            'belum_isi' => $hadir->count() - $denganRpe->count(),
            'total_beban' => (int) $denganRpe->sum('load_au'),
            'rerata_beban' => $denganRpe->isEmpty() ? null : $denganRpe->avg('load_au'),
            'rerata_rpe' => $denganRpe->isEmpty() ? null : $denganRpe->avg('rpe'),
            'sebaran' => $sebaran,
            'puncak' => max(array_column($sebaran, 'jumlah')),
        ];
    }

    /**
     * Rerata beban per atlet pada beberapa sesi terakhir, sesi ini termasuk.
     *
     * Reratanya memakai atlet yang BENAR-BENAR punya beban di sesi itu, bukan
     * seluruh skuad: sesi yang separuh RPE-nya belum masuk kalau dibagi jumlah
     * skuad akan terlihat ringan padahal hanya belum lengkap.
     *
     * @return array{baris: list<array{label: string, tanggal: Carbon, rerata: float|null, n: int, ini: bool}>, puncak: float}|null
     */
    private function trenBeban(TrainingSession $sesi): ?array
    {
        // Tren hanya sesi cabor yang sama: sesi latihan milik satu cabor.
        $sesiTerakhir = TrainingSession::query()
            ->where('sport', $sesi->sport)
            ->where('session_date', '<=', $sesi->session_date)
            ->withAvg(['participations as rerata_beban' => fn ($q) => $q->whereNotNull('load_au')], 'load_au')
            ->withCount(['participations as n_beban' => fn ($q) => $q->whereNotNull('load_au')])
            ->orderByDesc('session_date')
            ->orderByDesc('id')
            ->limit(self::SESI_TREN)
            ->get()
            ->reverse()
            ->values();

        if ($sesiTerakhir->count() < 2) {
            return null;
        }

        $baris = $sesiTerakhir->map(fn (TrainingSession $s) => [
            'label' => $s->session_date->translatedFormat('j M'),
            'tanggal' => $s->session_date,
            'rerata' => $s->rerata_beban === null ? null : (float) $s->rerata_beban,
            'n' => (int) $s->n_beban,
            'ini' => $s->id === $sesi->id,
        ])->all();

        $puncak = max(array_map(fn (array $b) => $b['rerata'] ?? 0.0, $baris));

        return $puncak <= 0.0 ? null : ['baris' => $baris, 'puncak' => $puncak];
    }

    public function edit(TrainingSession $latihan): View
    {
        $this->authorize('update', $latihan);

        return view('latihan.edit', [
            'sesi' => $latihan,
            'tanggal' => $latihan->session_date->toDateString(),
            'baris' => $this->barisIsian($latihan),
        ]);
    }

    public function update(StoreTrainingSessionRequest $request, TrainingSession $latihan, SaveTrainingSession $aksi): RedirectResponse
    {
        $this->authorize('update', $latihan);

        $input = $request->validated();
        $aksi->handle($input, $latihan);

        AuditLog::record($request->user(), 'latihan.diubah', $latihan, [
            'session_date' => $latihan->session_date->toDateString(),
            'jumlah_atlet' => count($input['participations']),
        ]);

        return redirect("/latihan/{$latihan->id}")->with('status', 'Sesi latihan diperbarui.');
    }

    /**
     * Atlet mengisi RPE-nya sendiri. Hanya kolom rpe yang disentuh; load_au
     * dihitung ulang oleh model saat disimpan.
     */
    public function updateRpe(UpdateOwnRpeRequest $request, TrainingSession $latihan, SessionParticipation $partisipasi): RedirectResponse
    {
        $this->authorize('updateRpe', [TrainingSession::class, $partisipasi]);

        // Baris milik sesi lain tidak cocok dengan alamatnya.
        abort_unless($partisipasi->training_session_id === $latihan->id, 404);

        if (! $partisipasi->attendance->countsAsPresent()) {
            return back()->withErrors(['rpe' => 'RPE hanya bisa diisi untuk sesi yang kamu hadiri.']);
        }

        $partisipasi->rpe = $request->validated('rpe');
        $partisipasi->setRelation('session', $latihan)->save();

        return redirect("/latihan/{$latihan->id}")->with('status', 'RPE tersimpan.');
    }

    /**
     * Satu baris isian per atlet aktif, ditambah atlet nonaktif yang sudah
     * punya baris pada sesi ini supaya catatannya tidak hilang saat disunting.
     * Atlet yang belum punya baris tampil tanpa kehadiran terpilih (null): kehadiran
     * tidak pernah dikarang dengan nilai bawaan.
     *
     * @return Collection<int, array{athlete: Athlete, attendance: string|null, rpe: int|null}>
     */
    private function barisIsian(?TrainingSession $sesi): Collection
    {
        $ada = $sesi?->participations()->get()->keyBy('athlete_id') ?? collect();

        return Athlete::query()
            // Atlet baru ditawarkan dari cabor sesi itu (saat mengedit) atau cabor
            // aktif (saat membuat); yang sudah tercatat di sesi tetap tampil.
            ->where(fn ($q) => $q->where(fn ($q) => $sesi === null
                ? Cabor::terapkan($q->where('is_active', true))
                : $q->where('is_active', true)->where('sport', $sesi->sport))
                ->orWhereIn('id', $ada->keys()))
            ->orderBy('code')
            ->get(['id', 'code'])
            ->map(fn (Athlete $atlet) => [
                'athlete' => $atlet,
                'attendance' => $ada->get($atlet->id)?->attendance?->value,
                'rpe' => $ada[$atlet->id]->rpe ?? null,
            ])
            ->values();
    }
}
