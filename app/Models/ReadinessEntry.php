<?php

namespace App\Models;

use App\Enums\ReadinessStatus;
use Database\Factories\ReadinessEntryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Satu entri readiness harian: satu atlet, satu tanggal.
 *
 * Menyimpan dua status (D-1 di docs/desain-rilis-sempro.md): status lengkap
 * untuk pelatih fisik dan atlet, status_tanpa_keluhan untuk pelatih teknik
 * dan manajemen.
 */
#[Fillable([
    'athlete_id', 'entry_date', 'questionnaire_id',
    'complaint', 'complaint_note', 'rhr_bpm', 'sleep_minutes', 'score',
    'baseline_mean', 'baseline_sd', 'baseline_n', 'z_score',
    'status', 'status_tanpa_keluhan', 'rule_version',
    'filled_by_user_id', 'filled_by_self',
])]
class ReadinessEntry extends Model
{
    /** @use HasFactory<ReadinessEntryFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'entry_date' => 'date',
            'complaint' => 'boolean',
            'rhr_bpm' => 'integer',
            'sleep_minutes' => 'integer',
            'score' => 'decimal:2',
            'baseline_mean' => 'decimal:2',
            'baseline_sd' => 'decimal:2',
            'baseline_n' => 'integer',
            'z_score' => 'decimal:2',
            'status' => ReadinessStatus::class,
            'status_tanpa_keluhan' => ReadinessStatus::class,
            'rule_version' => 'integer',
            'filled_by_self' => 'boolean',
        ];
    }

    /** @return BelongsTo<Athlete, $this> */
    public function athlete(): BelongsTo
    {
        return $this->belongsTo(Athlete::class);
    }

    /** @return BelongsTo<ReadinessQuestionnaire, $this> */
    public function questionnaire(): BelongsTo
    {
        return $this->belongsTo(ReadinessQuestionnaire::class);
    }

    /** @return HasMany<ReadinessAnswer, $this> */
    public function answers(): HasMany
    {
        return $this->hasMany(ReadinessAnswer::class, 'entry_id');
    }

    /** @return BelongsTo<User, $this> */
    public function filledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'filled_by_user_id');
    }
}
