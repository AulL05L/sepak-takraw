<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['order', 'text', 'scale_min', 'scale_max', 'label_min', 'label_max', 'higher_is_better'])]
class ReadinessQuestion extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'order' => 'integer',
            'scale_min' => 'integer',
            'scale_max' => 'integer',
            'higher_is_better' => 'boolean',
        ];
    }

    /** @return BelongsTo<ReadinessQuestionnaire, $this> */
    public function questionnaire(): BelongsTo
    {
        return $this->belongsTo(ReadinessQuestionnaire::class, 'questionnaire_id');
    }

    /**
     * Membalik jawaban pada pertanyaan yang arahnya terbalik, supaya
     * "makin besar makin siap" berlaku untuk semua pertanyaan.
     */
    public function normalise(int $value): int
    {
        return $this->higher_is_better
            ? $value
            : ($this->scale_max + $this->scale_min) - $value;
    }
}
