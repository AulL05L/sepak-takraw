<?php

namespace App\Models;

use App\Enums\KeputusanPelatih;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['athlete_id', 'decided_for', 'arah', 'keputusan', 'catatan', 'user_id'])]
class RecoveryDecision extends Model
{
    protected function casts(): array
    {
        return [
            'decided_for' => 'date',
            'keputusan' => KeputusanPelatih::class,
        ];
    }

    public function athlete(): BelongsTo
    {
        return $this->belongsTo(Athlete::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
