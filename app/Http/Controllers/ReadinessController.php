<?php

namespace App\Http\Controllers;

use App\Actions\Readiness\RecordReadinessEntry;
use App\Enums\ReadinessStatus;
use App\Http\Requests\StoreReadinessRequest;
use App\Models\ReadinessEntry;
use App\Models\ReadinessQuestionnaire;
use App\Models\Setting;
use App\Support\Pemulihan\SinyalPemulihan;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;

class ReadinessController extends Controller
{
    public function create(): View
    {
        $this->authorize('create', ReadinessEntry::class);

        $athleteId = auth()->user()->athlete_id;

        $entriHariIni = ReadinessEntry::query()
            ->where('athlete_id', $athleteId)
            ->whereDate('entry_date', RecordReadinessEntry::hariIni()->toDateString())
            ->first();

        return view('readiness.form', [
            'kuesioner' => ReadinessQuestionnaire::active()?->load('questions'),
            'entriHariIni' => $entriHariIni,
            // Rancangan tesis: rekomendasi pemulihan muncul setelah formulir pagi dikirim.
            'arah' => $entriHariIni === null ? null
                : (new SinyalPemulihan([$entriHariIni->athlete_id], RecordReadinessEntry::hariIni(), RecordReadinessEntry::hariIni()))
                    ->arah($entriHariIni->athlete_id, RecordReadinessEntry::hariIni(), true),
            'riwayat' => $this->riwayatSendiri($athleteId),
            'tanggal' => RecordReadinessEntry::hariIni(),
            // K-14: penanda tampil selama ambang warna belum punya rujukan.
            'ambangBerujukan' => (bool) Setting::get('readiness.ambang_berujukan', false),
        ]);
    }

    public function store(StoreReadinessRequest $request, RecordReadinessEntry $aksi): RedirectResponse
    {
        $this->authorize('create', ReadinessEntry::class);

        $kuesioner = $request->questionnaire();

        if ($kuesioner === null) {
            return back()->withErrors([
                'questionnaire' => 'Belum ada kuesioner aktif. Hubungi pelatih fisik.',
            ]);
        }

        $athlete = $request->user()->athlete;

        if (RecordReadinessEntry::sudahAdaHariIni($athlete)) {
            return $this->tolakDuplikat();
        }

        $input = $request->validated();

        try {
            $aksi->handle(
                $athlete,
                $kuesioner,
                $input['answers'],
                $request->boolean('complaint'),
                $input['complaint_note'] ?? null,
                $request->user(),
                // Layar meminta jam karena itu yang dipikirkan orang; basis data
                // menyimpan menit supaya 7,5 jam tidak dibulatkan jadi 7 atau 8.
                isset($input['rhr_bpm']) ? (int) $input['rhr_bpm'] : null,
                isset($input['sleep_hours']) ? (int) round(((float) $input['sleep_hours']) * 60) : null,
            );
        } catch (UniqueConstraintViolationException) {
            // Dua permintaan bersamaan lolos pemeriksaan di atas; kunci unik yang menolak.
            return $this->tolakDuplikat();
        }

        return redirect('/readiness')->with('status', 'Readiness hari ini tersimpan.');
    }

    /**
     * Tujuh hari terakhir milik atlet itu sendiri, selalu tujuh baris.
     *
     * Layar ini satu-satunya yang dibuka atlet setiap hari, dan setelah mengisi
     * ia hanya menampilkan satu kartu kecil lalu kosong. Padahal kesinambungan
     * pengisian harianlah yang menentukan datanya cukup atau tidak: baseline
     * baru terbentuk setelah 14 hari. Melihat rentetan harinya sendiri adalah
     * alasan paling murah untuk kembali besok.
     *
     * Hanya data atlet itu sendiri, jadi tidak ada persoalan privasi: ia memang
     * sudah melihat skor dan statusnya hari ini di kartu di atasnya.
     *
     * @return list<array{tanggal: Carbon, terisi: bool, status: ?ReadinessStatus}>
     */
    private function riwayatSendiri(?int $athleteId): array
    {
        if ($athleteId === null) {
            return [];
        }

        $hariIni = RecordReadinessEntry::hariIni();
        $awal = $hariIni->copy()->subDays(6);

        $entri = ReadinessEntry::query()
            ->where('athlete_id', $athleteId)
            ->whereDate('entry_date', '>=', $awal->toDateString())
            ->whereDate('entry_date', '<=', $hariIni->toDateString())
            ->get()
            ->keyBy(fn (ReadinessEntry $e): string => $e->entry_date->toDateString());

        $hari = [];

        for ($i = 0; $i < 7; $i++) {
            $tanggal = $awal->copy()->addDays($i);
            $baris = $entri->get($tanggal->toDateString());

            // Hari tanpa entri tetap satu baris: deret yang hanya memuat hari
            // terisi menyembunyikan justru hari yang terlewat.
            $hari[] = [
                'tanggal' => $tanggal,
                'terisi' => $baris !== null,
                'status' => $baris?->status,
            ];
        }

        return $hari;
    }

    private function tolakDuplikat(): RedirectResponse
    {
        return back()->withErrors([
            'entry_date' => 'Kamu sudah mengisi readiness hari ini. Satu atlet hanya punya satu entri per hari.',
        ]);
    }
}
