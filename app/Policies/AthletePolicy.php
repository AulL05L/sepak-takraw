<?php

namespace App\Policies;

use App\Models\Athlete;
use App\Models\User;

/**
 * Satu tempat untuk seluruh hak akses master atlet. Controller memanggilnya
 * lewat authorize(), tidak ada pengecekan peran tersebar di controller.
 *
 * Matriks lengkap ada di docs/brief-p1-fondasi.md.
 */
class AthletePolicy
{
    /**
     * CB-2 dan CB-4: pelatih fisik dan pelatih teknik boleh melihat daftar,
     * atlet dan manajemen tidak.
     */
    public function viewAny(User $user): bool
    {
        return $user->role->viewsAthleteRoster();
    }

    /**
     * CB-3: atlet hanya boleh melihat dirinya sendiri.
     */
    public function view(User $user, Athlete $athlete): bool
    {
        if ($user->role->viewsAthleteRoster()) {
            return $user->bolehAksesCabor($athlete->sport);
        }

        return $user->role->isAtlet() && $user->athlete_id === $athlete->id;
    }

    /** CB-1 */
    public function create(User $user): bool
    {
        return $user->role->managesAthletes();
    }

    /** CB-1 */
    public function update(User $user, Athlete $athlete): bool
    {
        return $user->role->managesAthletes() && $user->bolehAksesCabor($athlete->sport);
    }

    /**
     * CB-1 dan CB-8: menonaktifkan, bukan menghapus.
     */
    public function delete(User $user, Athlete $athlete): bool
    {
        return $user->role->managesAthletes() && $user->bolehAksesCabor($athlete->sport);
    }

    /** CB-1 */
    public function createAccount(User $user, Athlete $athlete): bool
    {
        return $user->role->managesAthletes() && $user->bolehAksesCabor($athlete->sport);
    }
}
