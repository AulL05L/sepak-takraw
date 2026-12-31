<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTestSession;
use App\Support\Tests\Bmi;
use Database\Factories\AnthropometricFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tinggi dan berat satu atlet pada satu sesi tes, beserta BMI-nya.
 *
 * Satu baris per (sesi tes, atlet), dijaga constraint unik di database.
 *
 * bmi tidak fillable dan tidak pernah datang dari request: model menghitungnya
 * sendiri setiap kali baris disimpan, lewat Bmi::value, lalu menyimpannya
 * sebagai snapshot supaya angka yang pernah ditampilkan tetap bisa dijelaskan.
 */
#[Fillable(['test_session_id', 'athlete_id', 'height_cm', 'weight_kg'])]
class Anthropometric extends Model
{
    /** @use HasFactory<AnthropometricFactory> */
    use BelongsToTestSession, HasFactory;

    /** Batas wajar [min, maks] tinggi (cm) dan berat (kg), sama untuk formulir dan impor. */
    public const BATAS_TINGGI = [120, 230];

    public const BATAS_BERAT = [30, 200];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'height_cm' => 'integer',
            'weight_kg' => 'decimal:1',
            'bmi' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $baris): void {
            $baris->bmi = Bmi::value((float) $baris->weight_kg, (int) $baris->height_cm);
        });
    }

    /** Kategori klien (RENDAH, NORMAL, TINGGI) dari BMI tersimpan. */
    public function bmiCategory(): string
    {
        return Bmi::category((float) $this->bmi);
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
}
