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

    protected static function booted(): void
    {
        // Durasi berubah: beban tersimpan semua baris ikut dihitung ulang, supaya
        // tidak ada load_au basi. Menyimpan lewat model agar rumusnya tetap satu.
        static::saved(function (self $sesi): void {
            if ($sesi->wasRecentlyCreated || ! $sesi->wasChanged('duration_minutes')) {
                return;
            }

            $sesi->participations()->get()->each(function (SessionParticipation $baris) use ($sesi): void {
                $baris->setRelation('session', $sesi)->save();
            });
        });
    }

    /** @return HasMany<SessionParticipation, $this> */
    public function participations(): HasMany
    {
        return $this->hasMany(SessionParticipation::class);
    }
}
