<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Snapshot ambang readiness per versi aturan (K-20).
 *
 * Tanpa riwayat ini, status lama tidak bisa lagi dijelaskan setelah ambang
 * diubah. Baris hanya ditambah, tidak pernah diubah, jadi tidak ada updated_at.
 */
#[Fillable(['version', 'settings', 'note', 'created_by'])]
class RuleVersion extends Model
{
    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'settings' => 'array',
        ];
    }

    /**
     * Versi aturan yang berlaku: baris dengan nomor tertinggi. Bila tabel
     * masih kosong, versi 1 dibuat dari kunci readiness.* pada settings.
     */
    public static function current(): self
    {
        $terbaru = static::query()->orderByDesc('version')->first();

        if ($terbaru !== null) {
            return $terbaru;
        }

        $settings = Setting::query()
            ->where('key', 'like', 'readiness.%')
            ->orderBy('key')
            ->get()
            ->mapWithKeys(fn (Setting $s) => [$s->key => $s->value])
            ->all();

        return static::create([
            'version' => 1,
            'settings' => $settings,
            'note' => 'Versi awal dari pengaturan saat ini',
        ]);
    }
}
