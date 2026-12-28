<?php

namespace App\Actions\Tests;

use App\Models\Athlete;
use App\Models\AuditLog;
use App\Models\TestItem;
use App\Models\TestResult;
use App\Models\TestSession;
use App\Models\User;
use App\Support\Tests\CalculatorFactory;

/**
 * Hitung lalu simpan hasil tes SATU atlet pada satu sesi tes, beserta jejak
 * auditnya. Dipakai formulir per atlet dan isi model tabel, supaya angka yang
 * sama selalu menghasilkan nilai yang sama lewat pintu mana pun.
 *
 * Pemanggil yang membuka transaksi: isi tabel menyimpan banyak atlet sekaligus
 * dan semuanya harus masuk atau tidak sama sekali.
 */
class SimpanHasilTes
{
    /**
     * @param  list<array{item: TestItem, side: string, inputs: array<string, mixed>}>  $hasil
     * @return int jumlah baris yang ditulis
     */
    public function handle(User $oleh, TestSession $sesi, Athlete $atlet, array $hasil, ?float $beratKg): int
    {
        foreach ($hasil as $isian) {
            $hitung = CalculatorFactory::for($isian['item']->calc_type)->compute($isian['inputs'], $beratKg);

            // Snapshot: nilai dan extra disimpan seperti saat dihitung. RAST tanpa
            // berat tetap tersimpan dengan value null dan alasannya.
            TestResult::updateOrCreate(
                [
                    'test_session_id' => $sesi->id,
                    'athlete_id' => $atlet->id,
                    'test_item_id' => $isian['item']->id,
                    'side' => $isian['side'],
                ],
                [
                    'inputs' => $isian['inputs'],
                    'value' => $hitung['value'] === null ? null : round($hitung['value'], 2),
                    'extra' => $hitung['extra'] ?: null,
                ],
            );
        }

        if ($hasil !== []) {
            AuditLog::record($oleh, 'tes.hasil_dicatat', $atlet, [
                'test_session_id' => $sesi->id,
                'jumlah_baris' => count($hasil),
            ]);
        }

        return count($hasil);
    }
}
