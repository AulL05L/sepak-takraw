<?php

namespace App\Observers;

use App\Enums\CalcType;
use App\Models\Anthropometric;
use App\Models\AuditLog;
use App\Models\TestResult;
use App\Support\Tests\CalculatorFactory;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * RAST butuh berat badan, tetapi di lapangan waktu sprint sering dicatat lebih
 * dulu. Begitu antropometri atlet pada sesi tes yang sama tersimpan, semua baris
 * RAST atlet itu yang masih tanpa nilai dihitung ulang tanpa pelatih membuka
 * layar tes lagi.
 *
 * Idempoten dan tidak berputar: hanya baris ber-value null yang disentuh, jadi
 * simpan kedua kali tidak menemukan apa pun untuk dikerjakan dan tidak mencatat
 * audit lagi; dan observer hanya menulis TestResult, yang tidak memicu kejadian
 * Anthropometric.
 */
class AnthropometricObserver
{
    public function saved(Anthropometric $berat): void
    {
        if (! $berat->wasRecentlyCreated && ! $berat->wasChanged('weight_kg')) {
            return;
        }

        DB::transaction(function () use ($berat): void {
            $baris = TestResult::query()
                ->where('test_session_id', $berat->test_session_id)
                ->where('athlete_id', $berat->athlete_id)
                ->whereNull('value')
                ->whereHas('testItem', fn ($q) => $q->where('calc_type', CalcType::Rast->value))
                ->lockForUpdate()
                ->get();

            $berhasil = 0;

            foreach ($baris as $hasil) {
                $hitung = CalculatorFactory::for(CalcType::Rast)
                    ->compute($hasil->inputs ?? [], (float) $berat->weight_kg);

                if ($hitung['value'] !== null) {
                    $hasil->update([
                        'value' => round($hitung['value'], 2),
                        'extra' => $hitung['extra'] ?: null,
                    ]);
                    $berhasil++;
                } elseif ($hasil->extra !== $hitung['extra']) {
                    // Masih gagal: simpan alasan kalkulator sendiri, bukan pesan umum.
                    $hasil->update(['extra' => $hitung['extra']]);
                }
            }

            if ($berhasil > 0) {
                AuditLog::record(Auth::user(), 'tes.rast_dihitung_ulang', $berat, [
                    'test_session_id' => $berat->test_session_id,
                    'athlete_id' => $berat->athlete_id,
                    'jumlah_baris' => $berhasil,
                ]);
            }
        });
    }
}
