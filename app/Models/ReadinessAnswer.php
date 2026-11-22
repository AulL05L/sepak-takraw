<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Jawaban satu pertanyaan dalam satu entri readiness.
 */
#[Fillable(['entry_id', 'question_id', 'value'])]
class ReadinessAnswer extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['value' => 'integer'];
    }

    /** @return BelongsTo<ReadinessEntry, $this> */
    public function entry(): BelongsTo
    {
        return $this->belongsTo(ReadinessEntry::class, 'entry_id');
    }

    /** @return BelongsTo<ReadinessQuestion, $this> */
    public function question(): BelongsTo
    {
        return $this->belongsTo(ReadinessQuestion::class, 'question_id');
    }
}
