<?php

namespace App\Models;

use App\Enums\Attendance;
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
        ];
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
