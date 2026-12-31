<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Support\Impor\ImporCabor;
use App\Support\Impor\XlsxPembaca;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Memasukkan data tes satu cabor dari berkas pelatihnya. Berkas dan database
 * hasilnya memuat nama asli, jadi keduanya tidak masuk repo, dan perintah ini
 * hanya mencetak alamat sel serta kode atlet.
 */
class ImporCaborCommand extends Command
{
    protected $signature = 'tes:impor-cabor
        {cabor : Kunci cabor di config/cabor.php, contoh voli_pasir}
        {berkas : Berkas Excel cabor itu (.xlsx)}
        {--dry-run : Hanya tampilkan hasilnya, tanpa menulis apa pun}';

    protected $description = 'Impor item, target, atlet, dan hasil tes satu cabor dari Excel pelatihnya';

    public function handle(): int
    {
        $uji = (bool) $this->option('dry-run');
        DB::beginTransaction();

        try {
            $l = (new ImporCabor($this->argument('cabor'), XlsxPembaca::buka($this->argument('berkas'))))->jalankan();
            if (! $uji) {
                AuditLog::record(null, 'tes.impor_cabor', null, ['cabor' => $this->argument('cabor'), 'atlet' => $l['atlet'], 'jumlah_baris' => $l['hasil']]);
            }
        } catch (RuntimeException $e) {
            DB::rollBack();
            $this->error($e->getMessage());

            return self::FAILURE;
        } catch (\Throwable $e) {
            DB::rollBack();

            throw $e;
        }

        $uji ? DB::rollBack() : DB::commit();
        $this->info("{$l['atlet']} atlet, {$l['sesi']} sesi tes, {$l['item']} item, {$l['hasil']} hasil".($uji ? ' [dry-run, tidak ada yang ditulis]' : ''));
        foreach ($l['catatan'] as $c) {
            $this->line('  '.$c);
        }

        return self::SUCCESS;
    }
}
