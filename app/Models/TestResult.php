<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTestSession;
use Database\Factories\TestResultFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Hasil satu atlet pada satu item tes dalam satu sesi tes.
 *
 * Satu baris per (sesi, atlet, item, side), dijaga constraint unik di database.
 * side berisi 'kanan' atau 'kiri' untuk item bilateral dan string kosong untuk
 * item lain; jangan pernah NULL, karena kunci unik tidak menangkap dua NULL.
 */
#[Fillable(['test_session_id', 'athlete_id', 'test_item_id', 'side', 'inputs', 'value', 'extra'])]
class TestResult extends Model
{
    /** @use HasFactory<TestResultFactory> */
    use BelongsToTestSession, HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'inputs' => 'array',
            'value' => 'decimal:2',
            'extra' => 'array',
        ];
    }

    /** @return BelongsTo<TestSession, $this> */
    public function testSession(): BelongsTo
    {
        return $this->belongsTo(TestSession::class);
    }

    /** @return BelongsTo<Athlete, $this> */
    public function athlete(): BelongsTo
    {
        return $this->belongsTo(Athlete::class);
    }

    /** @return BelongsTo<TestItem, $this> */
    public function testItem(): BelongsTo
    {
        return $this->belongsTo(TestItem::class);
    }
}
