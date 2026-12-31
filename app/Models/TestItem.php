<?php

namespace App\Models;

use App\Enums\CalcType;
use App\Support\Cabor\Cabor;
use Database\Factories\TestItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Satu item tes fisik dari daftar klien, misalnya "Sprint 20 m".
 *
 * Item yang diganti klien tidak dihapus tetapi dinonaktifkan (is_active),
 * supaya hasil lamanya tetap terbaca. higher_is_better menentukan arah
 * perbaikan; target_l dan target_p adalah benchmark klien per gender (K-25,
 * membalik K-5), null bila belum ada acuan, dan dibaca lewat Persentase.
 *
 * Tipe hitung (calc_type) dan sifat bilateral adalah dua dimensi terpisah:
 * 1RM Leg Extension memakai Epley sekaligus diukur per sisi, sesuatu yang
 * tidak bisa dinyatakan satu nilai calc_type. Karena itu ada kolom
 * is_bilateral; isBilateral() membacanya atau calc_type Bilateral.
 */
#[Fillable(['biomotor', 'sport', 'position', 'name', 'unit', 'calc_type', 'is_bilateral', 'higher_is_better', 'target_l', 'target_p', 'is_active', 'order'])]
class TestItem extends Model
{
    /** @use HasFactory<TestItemFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'calc_type' => CalcType::class,
            'is_bilateral' => 'boolean',
            'higher_is_better' => 'boolean',
            'target_l' => 'decimal:2',
            'target_p' => 'decimal:2',
            'is_active' => 'boolean',
            'order' => 'integer',
        ];
    }

    /**
     * Item yang masih dipakai, berurutan sesuai daftar klien.
     *
     * @param  Builder<static>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true)->orderBy('order');
    }

    /**
     * Item yang berlaku untuk satu cabor: item umum ditambah item khusus cabor
     * itu. Null berarti tanpa saringan (semua item).
     */
    public function scopeUntukCabor(Builder $query, ?string $cabor): void
    {
        if ($cabor !== null) {
            $query->where(fn ($q) => $q->whereNull('sport')->orWhere('sport', $cabor));
        }
    }

    /** Apakah item ini berlaku untuk cabor tersebut. */
    public function berlakuUntuk(?string $cabor, ?string $posisi = null): bool
    {
        return ($this->sport === null || $this->sport === $cabor)
            && ($this->position === null || $posisi === null || $this->position === $posisi);
    }

    /** Item cabor atlet ini, tanpa item yang khusus nomor lain (karate kata dan kumite). */
    public function scopeUntukAtlet(Builder $query, Athlete $atlet): void
    {
        $query->untukCabor($atlet->sport)
            ->when($atlet->position !== null, fn ($q) => $q->where(fn ($q) => $q->whereNull('position')->orWhere('position', $atlet->position)));
    }

    /** Punya tes 1RM? Halaman Kekuatan dan workbook takraw hanya berguna untuk cabor yang punya. */
    public static function adaSatuRm(?string $cabor): bool
    {
        // Sepak takraw selalu punya; tidak perlu bertanya ke database.
        return $cabor === null || $cabor === Cabor::BAWAAN
            || self::query()->where('is_active', true)->where('calc_type', CalcType::Epley)->untukCabor($cabor)->exists();
    }

    /** Diukur per sisi (kanan dan kiri)? Berlaku juga untuk item epley bilateral. */
    public function isBilateral(): bool
    {
        return $this->is_bilateral || $this->calc_type->isBilateral();
    }

    /** @return HasMany<TestResult, $this> */
    public function results(): HasMany
    {
        return $this->hasMany(TestResult::class);
    }
}
