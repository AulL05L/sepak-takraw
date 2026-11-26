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
 * dulu, dan berat yang salah ketik bisa dikoreksi kemudian. Nilai RAST tidak
 * pernah diisi tangan: ia selalu turunan berat dan waktu, jadi menghitungnya
 * ulang membetulkan angka, bukan menimpa pekerjaan orang.
 *
 * - Antropometri baru dibuat: hanya baris RAST atlet itu pada sesi itu yang
 *   masih value null yang dihitung (sebab 'berat_baru').
 * - weight_kg berubah: SEMUA baris RAST atlet itu pada sesi itu dihitung ulang,
 *   termasuk yang sudah terisi (sebab 'berat_berubah').
 * - Selain itu (tinggi saja berubah, simpan tanpa perubahan): tidak ada apa-apa.
 *   Gerbang ini memakai wasChanged, yang tepat untuk event saved.
 *
 * Idempoten dan tidak berputar: baris hanya ditulis bila hasilnya berbeda dari
 * yang tersimpan, dan audit hanya ditulis bila ada yang berubah; observer hanya
 * menulis TestResult, yang tidak memicu kejadian Anthropometric.
 */
class AnthropometricObserver
{
    public function saved(Anthropometric $berat): void
    {
        $berubah = $berat->wasChanged('weight_kg');

        if (! $berubah && ! $berat->wasRecentlyCreated) {
            return;
        }

        DB::transaction(function () use ($berat, $berubah): void {
            $baris = TestResult::query()
                ->where('test_session_id', $berat->test_session_id)
                ->where('athlete_id', $berat->athlete_id)
                ->when(! $berubah, fn ($q) => $q->whereNull('value'))
                ->whereHas('testItem', fn ($q) => $q->where('calc_type', CalcType::Rast->value))
                ->lockForUpdate()
                ->get();

            $baruTerisi = 0;
            $dihitungUlang = 0;

            foreach ($baris as $hasil) {
                $hitung = CalculatorFactory::for(CalcType::Rast)
                    ->compute($hasil->inputs ?? [], (float) $berat->weight_kg);

                $nilai = $hitung['value'] === null ? null : round($hitung['value'], 2);
                $extra = $hitung['extra'] ?: null;
                $lama = $hasil->value === null ? null : (float) $hasil->value;

                if ($nilai === $lama && $hasil->extra === $extra) {
                    continue; // tidak ada yang berubah
                }

                $hasil->update(['value' => $nilai, 'extra' => $extra]);

                // Gagal lagi menyimpan alasan kalkulator sendiri dan tidak dihitung
                // sebagai hitung ulang berhasil; baris yang tadinya bernilai lalu
                // gagal tetap tercatat, karena angka lamanya sudah tidak berlaku.
                if ($nilai !== null && $lama === null) {
                    $baruTerisi++;
                } elseif ($lama !== null) {
                    $dihitungUlang++;
                }
            }

            if ($baruTerisi + $dihitungUlang > 0) {
                AuditLog::record(Auth::user(), 'tes.rast_dihitung_ulang', $berat, [
                    'test_session_id' => $berat->test_session_id,
                    'athlete_id' => $berat->athlete_id,
                    'sebab' => $berubah ? 'berat_berubah' : 'berat_baru',
                    'baru_terisi' => $baruTerisi,
                    'dihitung_ulang' => $dihitungUlang,
                    'jumlah_baris' => $baruTerisi + $dihitungUlang,
                ]);
            }
        });
    }
}
