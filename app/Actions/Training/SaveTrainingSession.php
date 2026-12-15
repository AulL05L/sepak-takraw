<?php

namespace App\Actions\Training;

use App\Enums\Attendance;
use App\Models\SessionParticipation;
use App\Models\TrainingSession;
use App\Support\Cabor\Cabor;
use Illuminate\Support\Facades\DB;

/**
 * Satu-satunya jalur penyimpanan sesi latihan beserta kehadiran seluruh skuad.
 * Sesi dan semua barisnya masuk dalam satu transaksi: skuad yang tersimpan
 * separuh lebih buruk daripada simpan yang gagal.
 *
 * load_au tidak dihitung di sini; SessionParticipation menghitungnya sendiri
 * saat disimpan.
 */
class SaveTrainingSession
{
    /**
     * @param  array<string, mixed>  $input  sudah tervalidasi
     * @param  TrainingSession|null  $sesi  null untuk sesi baru
     */
    public function handle(array $input, ?TrainingSession $sesi = null): TrainingSession
    {
        return DB::transaction(function () use ($input, $sesi): TrainingSession {
            $sesi ??= new TrainingSession;
            $sesi->fill([
                'session_date' => $input['session_date'],
                'duration_minutes' => $input['duration_minutes'],
                'label' => $input['label'],
                'notes' => $input['notes'] ?? null,
            ]);
            // Sesi baru menjadi milik cabor aktif; sesi lama mempertahankan cabornya.
            if (! $sesi->exists) {
                $sesi->sport = Cabor::aktif();
            }
            $sesi->save();

            foreach ($input['participations'] as $isian) {
                // Atlet yang belum dicatat tidak mengirim kehadiran: lewati, jangan karang barisnya.
                if (blank($isian['attendance'] ?? null)) {
                    continue;
                }

                $kehadiran = Attendance::from($isian['attendance']);

                $baris = SessionParticipation::query()->firstOrNew([
                    'training_session_id' => $sesi->id,
                    'athlete_id' => $isian['athlete_id'],
                ]);

                // RPE hanya bermakna bagi yang hadir; yang lain dibuang walau formulir mengirimnya.
                // RPE kosong tidak menimpa RPE yang sudah ada: atlet bisa mengisi RPE-nya sementara
                // formulir pelatih (dimuat saat RPE masih kosong) terbuka, dan simpan oleh pelatih
                // tidak boleh menghapusnya diam-diam. Jangan "dirapikan" menjadi penimpaan langsung.
                $rpe = $kehadiran->countsAsPresent()
                    ? (blank($isian['rpe'] ?? null) ? $baris->rpe : (int) $isian['rpe'])
                    : null;

                $baris->fill(['attendance' => $kehadiran, 'rpe' => $rpe]);
                $baris->setRelation('session', $sesi)->save();
            }

            return $sesi;
        });
    }
}
