<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * CB-7: persetujuan wali untuk atlet di bawah 18 tahun (UU PDP No. 27 Tahun 2022).
 */
#[Fillable(['guardian_consent', 'consent_date'])]
class Consent extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'guardian_consent' => 'boolean',
            'consent_date' => 'date',
        ];
    }

    /** @return BelongsTo<Athlete, $this> */
    public function athlete(): BelongsTo
    {
        return $this->belongsTo(Athlete::class);
    }
}
