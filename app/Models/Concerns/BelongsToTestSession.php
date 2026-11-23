<?php

namespace App\Models\Concerns;

use App\Models\TestSession;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Pola bersama setiap butir tes: baris menempel pada satu sesi tes dan satu
 * atlet (kolom test_session_id dan athlete_id). Butir tes baru cukup memakai
 * trait ini, bukan menyalin dua aturan di bawah.
 */
trait BelongsToTestSession
{
    /**
     * Batasi ke baris yang boleh dilihat pengguna: atlet hanya barisnya sendiri
     * (atlet tanpa profil tidak melihat apa pun), peran lain tidak dibatasi.
     * Hak akses peran lain tetap diputuskan Policy; ini hanya penyaring baris.
     *
     * @param  Builder<static>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if ($user->role->isAtlet()) {
            $query->where('athlete_id', $user->athlete_id ?? 0);
        }
    }

    /** Apakah baris ini milik sesi tes yang ada di alamat? Bila tidak, rute harus 404. */
    public function isOfTestSession(TestSession $sesi): bool
    {
        return $this->test_session_id === $sesi->id;
    }
}
