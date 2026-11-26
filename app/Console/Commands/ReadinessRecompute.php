<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\ReadinessEntry;
use App\Models\ReadinessQuestion;
use App\Models\RuleVersion;
use App\Models\Setting;
use App\Support\Readiness\ReadinessScorer;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Throwable;

/**
 * Menghitung ulang nilai turunan entri readiness (skor, baseline, z-score, status)
 * setelah ambang atau aturan berubah.
 *
 * Yang dihitung ulang hanya interpretasinya. Jawaban, keluhan, tanggal, dan
 * pengisi adalah apa yang dilaporkan atlet dan tidak pernah disentuh.
 *
 * Status lama harus tetap bisa dijelaskan, maka perintah ini tidak menimpa diam-diam:
 * tiap run yang benar-benar mengubah sesuatu menambah satu baris rule_versions
 * (snapshot readiness.* saat itu) dan menandai entri yang dihitung ulang dengan
 * nomor versi baru. Baris rule_versions lama tetap utuh.
 *
 * Urutan: entri diproses dari yang terlama ke terbaru. Baseline dibaca dari kolom
 * score entri lain (jendela D-28..D-1). Skor hanya bergantung pada jawaban, tidak
 * pada ambang, sehingga baseline tidak ikut terpengaruh oleh status atau z yang
 * sudah ditulis ulang dalam run yang sama. Skor sendiri tetap dihitung ulang dari
 * jawaban dan ditulis berurutan, jadi entri yang lebih baru selalu membaca skor
 * entri sebelumnya yang sudah final untuk run ini.
 *
 * Rentang ditentukan pengguna; konsistensi entri di luar rentang (misalnya baseline
 * entri sesudah --to yang jendelanya memuat skor yang baru dikoreksi) bukan tanggung
 * jawab perintah ini.
 *
 * Tidak ada keluhan atau catatan keluhan yang dicetak atau masuk audit log.
 */
class ReadinessRecompute extends Command
{
    protected $signature = 'readiness:recompute
        {--from= : Tanggal awal (YYYY-MM-DD, WIB, inklusif)}
        {--to= : Tanggal akhir (YYYY-MM-DD, WIB, inklusif)}
        {--dry-run : Hanya tampilkan apa yang akan berubah, tanpa menulis apa pun}';

    protected $description = 'Hitung ulang status readiness pada rentang tanggal dan naikkan versi aturan';

    public function handle(): int
    {
        try {
            [$dari, $sampai] = $this->rentang();
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');

        $this->info(sprintf(
            'Rentang: %s s/d %s (WIB)%s',
            $dari?->toDateString() ?? 'awal',
            $sampai?->toDateString() ?? 'akhir',
            $dryRun ? ' [dry-run]' : '',
        ));

        $entri = ReadinessEntry::query()
            ->with('answers.question')
            ->when($dari, fn ($q) => $q->whereDate('entry_date', '>=', $dari->toDateString()))
            ->when($sampai, fn ($q) => $q->whereDate('entry_date', '<=', $sampai->toDateString()))
            ->orderBy('entry_date')
            ->orderBy('id')
            ->get();

        try {
            $hasil = $this->proses($entri, $dryRun, $dari, $sampai);
        } finally {
            // Memo harus dibuang juga saat gagal: DB di-rollback, memo tidak.
            Setting::flushMemo();
        }

        $this->line('');
        $this->line("Diperiksa : {$hasil['diperiksa']}");
        $this->line("Berubah   : {$hasil['berubah']}");
        $this->line("Dilewati  : {$hasil['dilewati']}");

        foreach ($hasil['id_dilewati'] as $id) {
            $this->warn("Entri #{$id} dilewati: jawaban tidak ada atau tidak lengkap.");
        }

        if ($hasil['berubah'] === 0) {
            $this->info('Tidak ada perubahan; tidak ada versi aturan baru dibuat.');

            return self::SUCCESS;
        }

        if ($dryRun) {
            $this->info("Dry-run: {$hasil['berubah']} entri akan berubah, versi aturan baru akan menjadi {$hasil['versi']}. Tidak ada yang ditulis.");
        } else {
            $this->info("Selesai. Versi aturan baru: {$hasil['versi']}.");
        }

        return self::SUCCESS;
    }

    /**
     * @return array{0: ?Carbon, 1: ?Carbon}
     */
    private function rentang(): array
    {
        $dari = $this->option('from');
        $sampai = $this->option('to');

        if ($dari === null && $sampai === null) {
            throw new InvalidArgumentException('Isi minimal salah satu dari --from atau --to (format YYYY-MM-DD). Perintah ini tidak memproses seluruh tabel tanpa rentang.');
        }

        $dari = $dari !== null ? $this->tanggal($dari, '--from') : null;
        $sampai = $sampai !== null ? $this->tanggal($sampai, '--to') : null;

        if ($dari !== null && $sampai !== null && $dari->gt($sampai)) {
            throw new InvalidArgumentException('--from tidak boleh setelah --to.');
        }

        return [$dari, $sampai];
    }

    private function tanggal(string $nilai, string $opsi): Carbon
    {
        $zona = config('app.timezone');
        try {
            $tanggal = Carbon::createFromFormat('!Y-m-d', $nilai, $zona);
        } catch (Throwable) {
            $tanggal = false;
        }

        if ($tanggal === false || $tanggal->format('Y-m-d') !== $nilai) {
            throw new InvalidArgumentException("Nilai {$opsi} \"{$nilai}\" tidak valid; gunakan format YYYY-MM-DD.");
        }

        return $tanggal;
    }

    /**
     * Seluruh penulisan ada di satu transaksi. Baris versi baru dibuat di awal
     * supaya entri bisa ditandai; bila tidak ada yang berubah atau ini dry-run,
     * transaksi di-rollback sehingga tidak ada versi, entri, atau audit log tersisa.
     *
     * @param  Collection<int, ReadinessEntry>  $entri
     * @return array{diperiksa: int, berubah: int, dilewati: int, versi: int, id_dilewati: list<int>}
     */
    private function proses(Collection $entri, bool $dryRun, ?Carbon $dari, ?Carbon $sampai): array
    {
        DB::beginTransaction();

        try {
            $versiBaru = RuleVersion::current()->version + 1;

            Setting::put('readiness.rule_version', $versiBaru);

            $snapshot = Setting::query()
                ->where('key', 'like', 'readiness.%')
                ->orderBy('key')
                ->get()
                ->mapWithKeys(fn (Setting $s) => [$s->key => $s->value])
                ->all();

            $rule = RuleVersion::create([
                'version' => $versiBaru,
                'settings' => $snapshot,
                'note' => 'Hitung ulang readiness lewat artisan',
            ]);

            $berubah = 0;
            $idDilewati = [];

            foreach ($entri as $e) {
                $jawaban = $this->jawaban($e);

                if ($jawaban === null) {
                    $idDilewati[] = $e->id;

                    continue;
                }

                if ($this->hitungUlang($e, $jawaban, $versiBaru)) {
                    $berubah++;
                }
            }

            $hasil = [
                'diperiksa' => $entri->count(),
                'berubah' => $berubah,
                'dilewati' => count($idDilewati),
                'versi' => $versiBaru,
                'id_dilewati' => $idDilewati,
            ];

            if ($dryRun || $berubah === 0) {
                DB::rollBack();

                return $hasil;
            }

            // Konteks hanya angka, rentang, dan versi: tidak ada data per atlet.
            AuditLog::record(null, 'readiness.hitung_ulang', $rule, [
                'diperiksa' => $hasil['diperiksa'],
                'berubah' => $berubah,
                'dilewati' => $hasil['dilewati'],
                'dari' => $dari?->toDateString(),
                'sampai' => $sampai?->toDateString(),
                'versi_aturan' => $versiBaru,
            ]);

            DB::commit();

            return $hasil;
        } catch (Throwable $e) {
            DB::rollBack();

            throw $e;
        }
    }

    /**
     * Pasangan [pertanyaan, jawaban mentah] seperti yang dipakai RecordReadinessEntry,
     * atau null bila jawaban kosong atau tidak lengkap terhadap kuesioner entri itu.
     * Skor dari sebagian jawaban akan beda dari skor yang dulu disimpan, jadi dilewati.
     *
     * @return Collection<int, array{0: ReadinessQuestion, 1: int}>|null
     */
    private function jawaban(ReadinessEntry $entri): ?Collection
    {
        if ($entri->answers->isEmpty() || $entri->answers->contains(fn ($a) => $a->question === null)) {
            return null;
        }

        $jumlahPertanyaan = $entri->questionnaire()->first()?->questions()->count();

        if ($jumlahPertanyaan !== $entri->answers->count()) {
            return null;
        }

        return $entri->answers
            ->sortBy(fn ($a) => $a->question->order)
            ->values()
            ->map(fn ($a): array => [$a->question, (int) $a->value]);
    }

    /**
     * Urutan pemanggilan scorer sama dengan RecordReadinessEntry, sehingga entri
     * hasil hitung ulang tidak bisa dibedakan dari entri yang baru ditulis.
     *
     * @param  Collection<int, array{0: ReadinessQuestion, 1: int}>  $jawaban
     * @return bool true bila ada nilai turunan yang berbeda dari yang tersimpan
     */
    private function hitungUlang(ReadinessEntry $entri, Collection $jawaban, int $versi): bool
    {
        $catatan = $entri->complaint ? trim((string) $entri->complaint_note) : '';

        $skor = ReadinessScorer::score($jawaban);
        $baseline = ReadinessScorer::baseline($entri->athlete()->first(), $entri->questionnaire_id, $entri->entry_date);
        $z = ReadinessScorer::zScore($skor, $baseline);
        $status = ReadinessScorer::statuses($z, $jawaban, (bool) $entri->complaint, $catatan !== '');

        $baru = [
            'score' => $skor,
            'baseline_mean' => $baseline['mean'],
            'baseline_sd' => $baseline['sd'],
            'baseline_n' => $baseline['n'],
            'z_score' => $z,
            'status' => $status['lengkap'],
            'status_tanpa_keluhan' => $status['tanpa_keluhan'],
        ];

        $berubah = $this->berbeda($entri, $baru);

        $entri->update($baru + ['rule_version' => $versi]);

        return $berubah;
    }

    /**
     * Perbandingan pada presisi penyimpanan (2 desimal) agar selisih float
     * tidak dihitung sebagai perubahan.
     *
     * @param  array<string, mixed>  $baru
     */
    private function berbeda(ReadinessEntry $entri, array $baru): bool
    {
        foreach (['score', 'baseline_mean', 'baseline_sd', 'z_score'] as $kolom) {
            $lama = $entri->getAttribute($kolom);
            $nilai = $baru[$kolom];

            if (($lama === null) !== ($nilai === null)) {
                return true;
            }

            if ($lama !== null && round((float) $lama, 2) !== round((float) $nilai, 2)) {
                return true;
            }
        }

        return $entri->baseline_n !== $baru['baseline_n']
            || $entri->status !== $baru['status']
            || $entri->status_tanpa_keluhan !== $baru['status_tanpa_keluhan'];
    }
}
