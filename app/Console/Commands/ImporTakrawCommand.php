<?php

namespace App\Console\Commands;

use App\Models\Athlete;
use App\Models\AuditLog;
use App\Models\TestSession;
use App\Support\Impor\ImporTakraw;
use App\Support\Impor\XlsxPembaca;
use App\Support\Tests\SesiTes;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Memasukkan data awal sepak takraw dari Excel klien ke database yang masih
 * kosong. Berkasnya memuat nama asli, jadi berkas dan database hasilnya tidak
 * boleh masuk repo (keduanya sudah di-gitignore) dan perintah ini hanya
 * mencetak alamat sel serta kode atlet, tidak pernah nama.
 *
 * Database yang sudah berisi ditolak, supaya data contoh tidak tercampur dan
 * data yang sudah diperbaiki lewat web tidak tertimpa. Untuk mengulang impor,
 * pakai database baru.
 *
 * Excel klien tidak bertanggal. Tanpa --tanggal, empat tes diberi tanggal
 * perkiraan dan labelnya ditandai; tanggalnya bisa diubah lewat halaman tes.
 */
class ImporTakrawCommand extends Command
{
    protected $signature = 'tes:impor-takraw
        {berkas : Berkas Excel biomotor sepak takraw (.xlsx)}
        {--tanggal= : Tanggal tes 1 sampai 4, dipisah koma (YYYY-MM-DD,YYYY-MM-DD,...)}
        {--pasangkan=* : Pemilik tabel 1RM yang namanya ragu, contoh I18:A07}
        {--dry-run : Hanya tampilkan hasilnya, tanpa menulis apa pun}';

    protected $description = 'Impor data awal sepak takraw dari Excel klien ke database kosong';

    private const TANGGAL_PERKIRAAN = ['2026-01-15', '2026-04-15', '2026-07-15', '2026-10-15'];

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');

        DB::beginTransaction();

        try {
            if (Athlete::query()->exists() || TestSession::query()->exists()) {
                throw new RuntimeException('Database ini sudah berisi atlet atau sesi tes. Pakai database yang masih kosong.');
            }

            $impor = new ImporTakraw(XlsxPembaca::buka($this->argument('berkas')), $this->tes(), $this->pasangan());
            $laporan = $impor->jalankan();

            if (! $dryRun) {
                AuditLog::record(null, 'tes.impor_takraw', null, [
                    'atlet' => $laporan['atlet'],
                    'sesi' => $laporan['sesi'],
                    'jumlah_baris' => $laporan['hasil'],
                ]);
            }
        } catch (RuntimeException $e) {
            DB::rollBack();
            $this->error($e->getMessage());

            return self::FAILURE;
        } catch (\Throwable $e) {
            DB::rollBack();

            throw $e;
        }

        $dryRun ? DB::rollBack() : DB::commit();

        $this->info(sprintf(
            '%d atlet, %d sesi tes, %d data berat, %d hasil tes%s',
            $laporan['atlet'], $laporan['sesi'], $laporan['berat'], $laporan['hasil'],
            $dryRun ? ' [dry-run, tidak ada yang ditulis]' : '',
        ));

        if ($laporan['catatan'] !== []) {
            $this->warn(count($laporan['catatan']).' hal yang perlu dilihat:');
            foreach ($laporan['catatan'] as $catatan) {
                $this->line('  '.$catatan);
            }
        }

        return self::SUCCESS;
    }

    /** @return list<array{tanggal: string, label: string}> */
    private function tes(): array
    {
        $opsi = $this->option('tanggal');
        $tanggal = $opsi === null ? self::TANGGAL_PERKIRAAN : array_map(trim(...), explode(',', $opsi));

        foreach ($tanggal as $i => $t) {
            try {
                $sah = Carbon::createFromFormat('!Y-m-d', $t)?->format('Y-m-d') === $t;
            } catch (InvalidFormatException) {
                $sah = false;
            }

            if (! $sah || $t > now()->toDateString() || ($i > 0 && $t <= $tanggal[$i - 1])) {
                $sah = false;
                break;
            }
        }

        if (count($tanggal) !== 4 || ! $sah) {
            throw new RuntimeException('--tanggal harus empat tanggal berurutan (YYYY-MM-DD, dipisah koma) dan tidak di masa depan.');
        }

        return array_map(fn (int $i) => [
            'tanggal' => $tanggal[$i],
            'label' => 'Tes '.($i + 1).($opsi === null ? SesiTes::TANDA : ''),
        ], array_keys($tanggal));
    }

    /** @return array<string, string> */
    private function pasangan(): array
    {
        $hasil = [];

        foreach ($this->option('pasangkan') as $isi) {
            if (preg_match('/^(I\d+):(A\d{2,3})$/', $isi, $m) !== 1) {
                throw new RuntimeException('--pasangkan harus berbentuk SEL:KODE, contoh I18:A07.');
            }
            $hasil[$m[1]] = $m[2];
        }

        return $hasil;
    }
}
