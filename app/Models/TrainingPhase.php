<?php

namespace App\Models;

use App\Enums\FasePeriodisasi;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Satu fase periodisasi satu cabor, dari start_date sampai end_date (inklusif).
 */
#[Fillable(['sport', 'phase', 'start_date', 'end_date', 'notes'])]
class TrainingPhase extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'phase' => FasePeriodisasi::class,
            'start_date' => 'date',
            'end_date' => 'date',
        ];
    }
}
