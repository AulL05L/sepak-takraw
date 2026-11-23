<?php

namespace App\Models;

use App\Enums\Attendance;
use App\Support\Load\LoadCalculator;
use Database\Factories\SessionParticipationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Keikutsertaan satu atlet pada satu sesi: kehadiran dan RPE-nya.
 *
 * Satu baris per (sesi, atlet), dijaga constraint unik di database. rpe
 * diharapkan 1 sampai 10 dan kosong bila atlet tidak hadir; rentangnya
 * divalidasi di FormRequest, bukan di sini.
 *
 * load_au (durasi x RPE) tidak fillable dan tidak pernah datang dari request:
 * model menghitungnya sendiri setiap kali baris disimpan, lewat
 * LoadCalculator::sessionLoad, jadi tidak ada jalur simpan yang melewatkannya.
 */
#[Fillable(['training_session_id', 'athlete_id', 'attendance', 'rpe'])]
class SessionParticipation extends Model
{
    /** @use HasFactory<SessionParticipationFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'attendance' => Attendance::class,
            'rpe' => 'integer',
            'load_au' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $baris): void {
            $baris->load_au = $baris->hitungBeban();
        });
    }

    /**
     * Beban sesi atlet ini, atau null bila ia tidak hadir atau RPE-nya belum
     * tercatat: beban yang tidak diketahui tidak dikarang menjadi nol.
     */
    public function hitungBeban(): ?int
    {
        if (! $this->attendance?->countsAsPresent() || $this->rpe === null) {
            return null;
        }

        $sesi = $this->session;

        return $sesi === null ? null : LoadCalculator::sessionLoad($sesi->duration_minutes, $this->rpe);
    }

    /** @return BelongsTo<TrainingSession, $this> */
    public function session(): BelongsTo
    {
        return $this->belongsTo(TrainingSession::class, 'training_session_id');
    }

    /** @return BelongsTo<Athlete, $this> */
    public function athlete(): BelongsTo
    {
        return $this->belongsTo(Athlete::class);
    }
}
