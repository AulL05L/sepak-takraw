<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Request;
use RuntimeException;

/**
 * Jejak audit untuk aksi penting: penerbitan dan penguncian kuesioner,
 * pengisian atas nama atlet, dan hitung ulang readiness.
 *
 * Hanya boleh ditambah. Baris yang sudah ada tidak pernah diubah atau dihapus,
 * karena jejak yang bisa disunting bukan jejak.
 *
 * Kolom context TIDAK PERNAH memuat keluhan atau catatan keluhan atlet.
 * Jejak audit mencatat siapa melakukan apa, bukan isi data kesehatannya.
 */
class AuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::updating(function (): never {
            throw new RuntimeException('Baris audit_logs tidak boleh diubah.');
        });

        static::deleting(function (): never {
            throw new RuntimeException('Baris audit_logs tidak boleh dihapus.');
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'context' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return MorphTo<Model, $this> */
    public function auditable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public static function record(
        ?User $user,
        string $action,
        ?Model $auditable = null,
        array $context = [],
    ): self {
        return static::create([
            'user_id' => $user?->id ?? Auth::id(),
            'action' => $action,
            'auditable_type' => $auditable?->getMorphClass(),
            'auditable_id' => $auditable?->getKey(),
            'context' => $context === [] ? null : $context,
            'ip_address' => Request::ip(),
        ]);
    }
}
