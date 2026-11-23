<?php

namespace App\Models;

use Database\Factories\TrainingSessionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Satu sesi latihan tim: tanggal WIB, durasi dalam menit, dan jenisnya.
 *
 * Beban sesi seorang atlet (session RPE, Foster) adalah RPE dikali
 * duration_minutes. Kehadiran dan RPE per atlet ada di SessionParticipation.
 */
#[Fillable(['session_date', 'duration_minutes', 'label', 'notes'])]
class TrainingSession extends Model
{
    /** @use HasFactory<TrainingSessionFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'session_date' => 'date',
            'duration_minutes' => 'integer',
        ];
    }

    /** @return HasMany<SessionParticipation, $this> */
    public function participations(): HasMany
    {
        return $this->hasMany(SessionParticipation::class);
    }
}
