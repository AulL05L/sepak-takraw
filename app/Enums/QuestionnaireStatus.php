<?php

namespace App\Enums;

/**
 * Status kuesioner readiness. Diturunkan dari kolom activated_at, is_active,
 * dan locked_at, bukan disimpan sendiri, supaya tidak pernah ada baris yang
 * statusnya bertentangan dengan datanya.
 *
 *   [draft] --terbitkan--> [aktif] --kunci--> [terkunci]
 *                             |                   |
 *                             +---versi baru------+--> draft berikutnya,
 *                                                      versi lama jadi arsip
 */
enum QuestionnaireStatus: string
{
    /** Belum pernah diterbitkan. Bebas diubah dan boleh dihapus. */
    case Draft = 'draft';

    /** Dipakai untuk entri harian. Perubahan harus lewat versi baru. */
    case Aktif = 'aktif';

    /** Dibekukan selama pengambilan data. Tidak bisa diubah maupun dibuka. */
    case Terkunci = 'terkunci';

    /** Pernah dipakai, lalu digantikan versi yang lebih baru. */
    case Arsip = 'arsip';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Aktif => 'Aktif',
            self::Terkunci => 'Terkunci',
            self::Arsip => 'Arsip',
        };
    }

    public function isEditable(): bool
    {
        return $this === self::Draft;
    }

    public function isDeletable(): bool
    {
        return $this === self::Draft;
    }

    /** Hanya kuesioner yang sedang aktif yang masuk akal untuk dikunci. */
    public function isLockable(): bool
    {
        return $this === self::Aktif;
    }

    /** Entri readiness baru hanya boleh memakai kuesioner yang sedang dipakai. */
    public function acceptsEntries(): bool
    {
        return in_array($this, [self::Aktif, self::Terkunci], true);
    }
}
