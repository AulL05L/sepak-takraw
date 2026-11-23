<?php

namespace App\Actions\Training;

use App\Enums\Attendance;
use App\Models\SessionParticipation;
use App\Models\TrainingSession;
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
            ])->save();

            foreach ($input['participations'] as $isian) {
                $kehadiran = Attendance::from($isian['attendance']);

                $baris = SessionParticipation::query()->firstOrNew([
                    'training_session_id' => $sesi->id,
                    'athlete_id' => $isian['athlete_id'],
                ]);

                $baris->fill([
                    'attendance' => $kehadiran,
                    // RPE hanya bermakna bagi yang hadir; yang lain dibuang
                    // walau formulir mengirimnya.
                    'rpe' => $kehadiran->countsAsPresent() ? ($isian['rpe'] ?? null) : null,
                ]);
                $baris->setRelation('session', $sesi)->save();
            }

            return $sesi;
        });
    }
}
