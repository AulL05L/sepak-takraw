<?php

namespace App\Models;

use App\Support\Tests\SesiTes;
use Database\Factories\TestSessionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Satu kejadian pengukuran bagi skuad, misalnya "Tes awal, Januari 2026".
 * Tiap butir tes (antropometri dan seterusnya) menempel di sini dengan satu
 * baris per atlet per sesi tes.
 *
 * Sesi milik satu cabor (kolom sport, tidak fillable: diisi dari cabor aktif
 * di server). Hanya atlet cabor itu yang diukur di sesi ini.
 */
#[Fillable(['test_date', 'label'])]
class TestSession extends Model
{
    /** @use HasFactory<TestSessionFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'test_date' => 'date',
            'completed_at' => 'datetime',
            'sheets_sent_at' => 'datetime',
        ];
    }

    /**
     * Nama sesi tanpa tanda tanggal perkiraan. Tandanya tetap ada di database
     * (lihat SesiTes) dan dibaca lewat `tanggal_perkiraan`.
     *
     * @return Attribute<string, string>
     */
    protected function label(): Attribute
    {
        return Attribute::get(fn (?string $nilai) => $nilai === null ? null : SesiTes::nama($nilai));
    }

    /** @return Attribute<bool, never> */
    protected function tanggalPerkiraan(): Attribute
    {
        return Attribute::get(fn (mixed $_, array $atribut) => SesiTes::perkiraan($atribut['label'] ?? null));
    }

    /** @return HasMany<TestResult, $this> */
    public function testResults(): HasMany
    {
        return $this->hasMany(TestResult::class);
    }

    /** @return HasMany<Anthropometric, $this> */
    public function anthropometrics(): HasMany
    {
        return $this->hasMany(Anthropometric::class);
    }
}
